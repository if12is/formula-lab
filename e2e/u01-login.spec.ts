import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { E2E_OWNER_EMAIL, E2E_OWNER_PASSWORD } from './support/e2e-env';
import { expectNoHorizontalScroll, pickOption, setTheme, settle, stamp } from './support/kit';

/**
 * U-01: sign-in and the four roles, through the REAL screens, in Arabic RTL, light and dark, on a desktop and a 390px phone. Each combination is a visitor
 * (no saved state) who is sent to sign in, fails once (the same message for a wrong password and an unknown address), signs in as the e2e owner, creates a
 * user of the production role on the Users screen, signs out, signs in AS that user and finds the weighing view without a price, a cost or a percentage,
 * and a 403 screen where the formula library would be. Users it creates are its own (unique e-mail); no shared row is changed.
 * Screenshots go to orchestration/evidence/U-01/.
 */
const OUT = 'orchestration/evidence/U-01';
const ORDER = 'PO-2026-0002';
const PASSWORD = 'e2e-production-pass-1';

async function signIn(page: Page, email: string, password: string): Promise<void> {
  await page.goto('/login');
  await page.getByTestId('login-email').fill(email);
  await page.getByTestId('login-password').fill(password);
  await page.getByTestId('login-submit').click();
}

async function signOut(page: Page, name: string): Promise<void> {
  await page.getByRole('button', { name, exact: true }).click();
  await page.getByTestId('sign-out').click();
  await expect(page.getByTestId('login-page')).toBeVisible();
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      // A visitor: no saved owner state.
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 30_000, storageState: { cookies: [], origins: [] } });

      test('a visitor signs in, the owner adds a production user, and that user sees weights only', async ({ page }) => {
        test.setTimeout(240_000);
        const run = `${stamp()}-${theme}-${device}`;
        const email = `u01-production-${run}@example.test`;
        const name = `U01 Production ${run}`;
        const shot = async (shotName: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${shotName}-${theme}-${device}.png`, fullPage: true });
        };

        // ---- a visitor is sent to sign in --------------------------------------------------------------------------------------------
        await page.goto('/formulas');
        await expect(page).toHaveURL(/\/login$/);
        await expect(page.getByTestId('login-form')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await shot('login');

        // ---- one failure message, whether the password or the address is wrong (no user enumeration) -------------------------------------
        await page.getByTestId('login-email').fill(E2E_OWNER_EMAIL);
        await page.getByTestId('login-password').fill('not-the-password');
        await page.getByTestId('login-submit').click();
        await expect(page.getByTestId('login-error')).toBeVisible();
        const wrongPassword = (await page.getByTestId('login-error').innerText()).trim();
        await page.getByTestId('login-email').fill(`nobody-${run}@example.test`);
        await page.getByTestId('login-password').fill('not-the-password');
        await page.getByTestId('login-submit').click();
        await expect(page.getByTestId('login-error')).toHaveText(wrongPassword);
        await expect(page.getByTestId('login-password')).toHaveValue('');
        await shot('login-failed');

        // ---- the owner signs in and lands where they were going ---------------------------------------------------------------------------
        await page.getByTestId('login-email').fill(E2E_OWNER_EMAIL);
        await page.getByTestId('login-password').fill(E2E_OWNER_PASSWORD);
        await page.getByTestId('login-submit').click();
        await page.waitForURL((url) => url.pathname === '/formulas');
        await expect(page.locator('#main')).toBeVisible();

        // ---- the Users screen: add a production user ----------------------------------------------------------------------------------------
        await page.goto('/users');
        await expect(page.getByTestId('users-page')).toBeVisible();
        await expect(page.getByTestId('role-guide').locator('[data-role]')).toHaveCount(4);
        await page.getByTestId('add-user').click();
        await page.getByTestId('user-name').fill(name);
        await page.getByTestId('user-email').fill(email);
        await pickOption(page, page.getByTestId('user-role'), 'إنتاج');
        await page.getByTestId('user-password').fill(PASSWORD);
        await page.getByTestId('user-password-confirmation').fill(PASSWORD);
        await shot('users-new-user');
        await page.getByTestId('user-submit').click();
        // The unfiltered list is paginated and other specs add users too, so the new row is checked through the search below.
        await expect(page.getByTestId('user-submit')).toHaveCount(0);
        await page.goto(`/users?search=${encodeURIComponent(run)}`);
        await expect(page.locator(`[data-user="${email}"]`)).toBeVisible();
        await shot('users-list');

        // ---- sign out ---------------------------------------------------------------------------------------------------------------------------
        await signOut(page, 'E2E Owner');
        await expect(page.getByTestId('login-signed-out')).toBeVisible();
        await page.goto('/users');
        await expect(page).toHaveURL(/\/login$/);

        // ---- the production user: weights only ----------------------------------------------------------------------------------------------
        await signIn(page, email, PASSWORD);
        await page.waitForURL((url) => url.pathname === '/users' || url.pathname === '/');
        await page.goto(`/production/orders?search=${encodeURIComponent(ORDER)}`);
        await page.getByText(ORDER).first().click();
        await page.waitForURL(/\/production\/orders\/[0-9a-f-]{36}$/);
        await page.getByTestId('open-weighing').click();
        await expect(page.getByTestId('weighing-sheet')).toBeVisible();
        await expect(page.getByTestId('weighing-sheet').locator('[data-weigh]').first()).toContainText('2162');
        await expect(page.getByText('18.4573')).toHaveCount(0);
        await shot('weighing-view-production-role');

        // ---- and a 403 screen, not a redirect, where the formula library would be ------------------------------------------------------------
        const forbidden = await page.goto('/formulas');
        expect(forbidden?.status()).toBe(403);
        await expect(page.getByTestId('forbidden')).toBeVisible();
        await shot('forbidden-production-role');
        const users = await page.goto('/users');
        expect(users?.status()).toBe(403);
      });
    });
  }
}

test.describe('the signed-in owner state every other spec starts from', () => {

  test('the default page is the owner', async ({ page }) => {
    await page.goto('/users');
    await expect(page.getByTestId('users-page')).toBeVisible();
  });
});
