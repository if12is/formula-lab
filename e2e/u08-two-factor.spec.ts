import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { E2E_PASSWORD, signInAs } from './support/sign-in';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';
import { totpCode } from './support/totp';

/**
 * U-08: optional two-step verification (TOTP) and the session list, through the REAL screens, Arabic RTL, light and dark, desktop and a 390px phone. Each combination is its own
 * chemist account (unique e-mail, so no shared row is changed): it turns the second factor on from its own security screen (QR + key, a wrong code first, then the right one,
 * recovery codes shown once), signs out and in again through the code step (a wrong code first), a second browser signs in with a recovery code, the first lists both sessions
 * and ends the other one (which is then sent to sign in), and finally turns the second factor off with the password (a wrong password first).
 * The app plays no part in the codes: this spec computes them from the setup key with its own TOTP (support/totp.ts). Screenshots go to orchestration/evidence/U-08/.
 */
const OUT = 'orchestration/evidence/U-08';

async function signIn(page: Page, email: string): Promise<void> {
  await page.goto('/login');
  await page.getByTestId('login-email').fill(email);
  await page.getByTestId('login-password').fill(E2E_PASSWORD);
  await page.getByTestId('login-submit').click();
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 30_000 });

      test('a person turns two-step verification on, signs in with it, manages sessions and turns it off', async ({ page, context, browser }) => {
        test.setTimeout(300_000);
        const run = `${stamp()}-${theme}-${device}`;
        const label = `TwoFactor ${run}`;
        const shot = async (name: string, target: Page = page): Promise<void> => {
          await settle(target);
          await expect(target.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(target);
          await target.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };

        // The account: a chemist with a fabricated session (the real sign-in screen is covered below and by u01-login.spec.ts).
        const email = await signInAs(context, run, 'chemist', label);

        // ---- off by default: nothing asked at sign-in, the card offers to start ---------------------------------------------------------
        await page.goto('/');
        await page.getByRole('banner').getByRole('button', { name: /^E2E / }).click();
        await page.getByTestId('user-menu-security').click();
        await expect(page).toHaveURL(/\/account\/security$/);
        await expect(page.getByTestId('account-security-page')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('two-factor-status')).toHaveText('غير مفعّل');
        await shot('security-off');

        // ---- set up: QR + key, a wrong code, then the right one ----------------------------------------------------------------------------
        await page.getByTestId('two-factor-start').click();
        await expect(page.getByTestId('two-factor-setup')).toBeVisible();
        await expect(page.getByTestId('two-factor-qr').locator('svg')).toBeVisible();
        const secret = (await page.getByTestId('two-factor-secret').innerText()).trim();
        expect(secret).toMatch(/^[A-Z2-7]{32}$/);
        await shot('setup');

        await page.getByTestId('two-factor-code').fill('000000');
        await page.getByTestId('two-factor-confirm').click();
        await expect(page.getByTestId('two-factor-confirm-form')).toContainText('الرمز غير صحيح');
        await expect(page.getByTestId('two-factor-status')).toHaveText('غير مفعّل');
        await shot('setup-wrong-code');

        await page.getByTestId('two-factor-code').fill(totpCode(secret));
        await page.getByTestId('two-factor-confirm').click();
        await expect(page.getByTestId('two-factor-status')).toHaveText('مفعّل');
        const codes = await page.getByTestId('recovery-code').allInnerTexts();
        expect(codes).toHaveLength(8);
        for (const code of codes) {
          expect(code).toMatch(/^[a-z0-9]{5}-[a-z0-9]{5}$/);
        }
        await shot('enabled-recovery-codes');
        await page.getByTestId('recovery-saved').click();
        await expect(page.getByTestId('recovery-codes')).toHaveCount(0);
        await expect(page.getByTestId('recovery-status')).toContainText('8');
        // A reload never shows the codes again.
        await page.reload();
        await expect(page.getByTestId('recovery-codes')).toHaveCount(0);
        await shot('enabled');

        // ---- sign out; the password alone no longer signs in; a wrong code, then the right one ------------------------------------------------
        await page.getByRole('banner').getByRole('button', { name: /^E2E / }).click();
        await page.getByTestId('sign-out').click();
        await expect(page.getByTestId('login-page')).toBeVisible();
        await signIn(page, email);
        await expect(page).toHaveURL(/\/two-factor-challenge$/);
        await expect(page.getByTestId('two-factor-challenge-page')).toBeVisible();
        await shot('challenge');
        await page.goto('/formulas');
        await expect(page).toHaveURL(/\/login$/);
        await signIn(page, email);
        await expect(page).toHaveURL(/\/two-factor-challenge$/);

        await page.getByTestId('two-factor-pin').locator('input').first().click();
        await page.keyboard.type('000000');
        await expect(page.getByTestId('two-factor-error')).toBeVisible();
        await shot('challenge-wrong-code');
        await page.getByTestId('two-factor-pin').locator('input').first().click();
        // The next time step: the setup used the current one, and each step works once.
        await page.keyboard.type(totpCode(secret, 1));
        await page.waitForURL((url) => !/login|two-factor/.test(url.pathname));
        await expect(page.locator('#main')).toBeVisible();

        // ---- a second browser signs in with a recovery code ---------------------------------------------------------------------------------
        const other = await browser.newContext({ viewport, storageState: { cookies: [], origins: [] } });
        const second = await other.newPage();
        await signIn(second, email);
        await expect(second).toHaveURL(/\/two-factor-challenge$/);
        await second.getByTestId('two-factor-toggle').click();
        await second.getByTestId('two-factor-recovery-input').fill(codes[0]);
        await second.getByTestId('two-factor-submit').click();
        await second.waitForURL((url) => !/login|two-factor/.test(url.pathname));

        // ---- the first lists both sessions and ends the other --------------------------------------------------------------------------------
        await page.goto('/account/security');
        await expect(page.getByTestId('recovery-status')).toContainText('7');
        await expect(page.getByTestId('session-current')).toHaveCount(1);
        await expect(page.getByTestId('revoke-session')).toHaveCount(1);
        await shot('sessions');
        await page.getByTestId('revoke-others').click();
        await expect(page.getByTestId('revoke-session')).toHaveCount(0);
        await expect(page.getByTestId('revoke-others')).toBeDisabled();
        await shot('sessions-others-ended');

        // The ended session is sent to sign in on its next request.
        await second.goto('/formulas');
        await expect(second).toHaveURL(/\/login$/);
        await other.close();

        // ---- turn it off: a wrong password, then the right one ----------------------------------------------------------------------------------
        await page.getByTestId('two-factor-disable-open').click();
        await page.getByTestId('two-factor-disable-password').fill('not-my-password');
        await page.getByTestId('two-factor-disable-submit').click();
        await expect(page.getByTestId('two-factor-disable-error')).toBeVisible();
        await shot('disable-wrong-password');
        await page.getByTestId('two-factor-disable-password').fill(E2E_PASSWORD);
        await page.getByTestId('two-factor-disable-submit').click();
        await expect(page.getByTestId('two-factor-status')).toHaveText('غير مفعّل');
        await shot('disabled');
      });
    });
  }
}
