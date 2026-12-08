import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { E2E_GATE_PORT, E2E_LICENSE_PORT } from './support/e2e-env';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * W-05: the public landing page (/welcome). Open on the three servers: the default one (terms gate off, no contact channel set), the terms-gate one
 * (gate ON, a TEST-FIXTURE WhatsApp number set so the configured call-to-action can be seen) and the plan-enforcing one with no license. Arabic RTL
 * by default, English too, light and dark, desktop and 390px mobile, with screenshots in orchestration/evidence/W-05/.
 */
const OUT = 'orchestration/evidence/W-05';
const GATED = `http://127.0.0.1:${E2E_GATE_PORT}`;
const LICENSED = `http://127.0.0.1:${E2E_LICENSE_PORT}`;
const COMPETITOR = /formula[\s_-]*studio|formulastudio|pages\.dev|workers\.dev/i;

const DEVICES = [
  { name: 'desktop', viewport: { width: 1440, height: 900 } },
  { name: 'mobile', viewport: { width: 390, height: 844 } },
];

const watchConsole = (page: Page): string[] => {
  const problems: string[] = [];
  page.on('console', (message) => {
    if (message.type() === 'error' && !/fonts\.(googleapis|gstatic)|api\.iconify|ERR_(NAME_NOT_RESOLVED|CONNECTION|INTERNET|TUNNEL|PROXY)|Failed to load resource/i.test(message.text())) problems.push(message.text());
  });
  page.on('pageerror', (error) => problems.push(String(error)));
  return problems;
};

const shots = async (page: Page, name: string): Promise<void> => {
  for (const device of DEVICES) {
    await page.setViewportSize(device.viewport);
    for (const theme of ['light', 'dark'] as const) {
      await setTheme(page, theme);
      await settle(page);
      await expectNoHorizontalScroll(page);
      await page.screenshot({ path: `${OUT}/${name}-${theme}-${device.name}.png`, fullPage: true });
    }
  }
  await setTheme(page, 'light');
};

test.describe('landing page, Arabic by default', () => {
  test('the page renders every section from lang files, prices from the plan config, with no gate in the way', async ({ page }) => {
    const problems = watchConsole(page);
    const response = await page.goto('/welcome');
    expect(response?.status()).toBe(200);
    expect(response?.headers()['content-security-policy']).toContain("'nonce-");

    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('تركيباتك وتكلفتها الحقيقية');
    for (const section of ['problem', 'features', 'plans', 'compare', 'contact']) {
      await expect(page.locator(`section#${section}`)).toBeVisible();
    }

    // The features: every one but the offline apps is available, the offline apps say "coming soon".
    const features = page.getByTestId('landing-features').locator('li[data-feature]');
    await expect(features).toHaveCount(10);
    await expect(page.locator('[data-feature="offline"]')).toHaveAttribute('data-status', 'coming_soon');
    await expect(page.locator('[data-feature="offline"]')).toContainText('قريبًا');
    await expect(page.locator('[data-feature="offline"]')).toContainText('لسه ماتبنيش');
    await expect(page.locator('[data-feature="engine"]')).toContainText('متاح');

    // The plans: the figures are the ones in config/plans.php (annual shown by default), the monthly toggle swaps them.
    const plans = page.getByTestId('landing-plans');
    await expect(plans.locator('[data-plan="free"]')).toContainText('مجاني');
    await expect(plans.locator('[data-plan="professional"]')).toContainText('1990');
    await expect(plans.locator('[data-plan="professional"]')).toContainText('398');
    await expect(plans.locator('[data-plan="factory"]')).toContainText('3990');
    await expect(plans.locator('[data-plan="factory"]')).toContainText('قريبًا');
    await page.getByTestId('landing-period').getByRole('button', { name: 'شهري' }).click();
    await expect(plans.locator('[data-plan="professional"]')).toContainText('199');
    await expect(plans.locator('[data-plan="factory"]')).toContainText('399');
    await expect(page.getByTestId('landing-pricing-notes')).toContainText('من غير ضريبة القيمة المضافة');
    await expect(page.getByTestId('landing-pricing-notes')).toContainText('مش معروض للبيع لسه');

    // The comparison: computed gaps, an honest "what we lack" and the dated footnote; no competitor name anywhere.
    const compare = page.getByTestId('landing-comparison');
    await expect(compare.getByTestId('ours-price_monthly')).toContainText('199');
    await expect(compare.getByTestId('theirs-price_monthly')).toContainText('249');
    await expect(compare.getByTestId('gap-price_monthly')).toContainText('20.08');
    await expect(compare.getByTestId('gap-price_annual')).toContainText('11.516');
    await expect(compare).toContainText('مش مذكور في وصف باقاتهم ولا في صفحتهم العامة');
    await expect(compare).toContainText('مكتبة تركيبات عامة للمشتركين');
    await expect(compare).toContainText('مالناش مكتبة عامة');
    await expect(page.getByTestId('landing-comparison-footnote')).toContainText('2026-12-04');
    await expect(page.getByTestId('landing-comparison-footnote')).toContainText('معلومات عامة متاحة لحد');
    expect(await page.locator('body').innerText()).not.toMatch(COMPETITOR);
    expect(await page.content()).not.toMatch(COMPETITOR);

    // No contact channel is configured on this server: the button says so instead of going anywhere.
    await expect(page.getByTestId('landing-contact-unset')).toContainText('قناة التواصل لسه ما اتحددتش');
    await expect(page.getByTestId('landing-closing').getByTestId('landing-cta')).toBeDisabled();
    await expectNoHorizontalScroll(page);
    expect(problems).toEqual([]);
  });

  test('the section links scroll to their section, the app root is untouched and the terms link works', async ({ page }) => {
    await page.goto('/welcome');
    await page.getByRole('navigation', { name: 'أقسام الصفحة' }).first().getByRole('link', { name: 'الباقات' }).click();
    await expect(page).toHaveURL(/\/welcome#plans$/);
    await expect(page.locator('section#plans')).toBeInViewport();
    expect((await page.goto('/'))?.status()).toBe(200);
    await expect(page.locator('#kit-sidebar')).toBeVisible();
    await page.goto('/welcome');
    await page.getByTestId('landing-open-app').click();
    await expect(page).toHaveURL(/\/$/);
  });

  test('screenshots: Arabic RTL, light and dark, desktop and 390px mobile', async ({ page }) => {
    await page.goto('/welcome');
    await settle(page);
    await shots(page, 'landing-ar');
  });
});

test.describe('landing page, English', () => {
  test('switching to English flips to left to right and rewords every section from the same lang files', async ({ page }) => {
    await page.goto('/welcome');
    const saved = page.waitForResponse((r) => r.url().endsWith('/settings/locale') && r.request().method() === 'PUT');
    await page.getByRole('button', { name: /العربية|AR|ع/ }).first().click();
    await page.getByRole('menuitemradio', { name: 'English' }).click();
    expect((await saved).status()).toBeLessThan(400);
    await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
    await expect(page.getByRole('heading', { level: 1 })).toContainText('Your formulas, their true cost');
    await expect(page.getByTestId('landing-comparison')).toContainText('Not listed in their plan descriptions or on their public page');
    await expect(page.getByTestId('landing-comparison-footnote')).toContainText('based on public information available as of');
    await expect(page.locator('[data-feature="offline"]')).toContainText('Coming soon');
    await expectNoHorizontalScroll(page);
    expect(await page.locator('body').innerText()).not.toMatch(COMPETITOR);
    await settle(page);
    for (const device of DEVICES) {
      await page.setViewportSize(device.viewport);
      await settle(page);
      await expectNoHorizontalScroll(page);
      await page.screenshot({ path: `${OUT}/landing-en-light-${device.name}.png`, fullPage: true });
    }
    const back = page.waitForResponse((r) => r.url().endsWith('/settings/locale') && r.request().method() === 'PUT');
    await page.getByRole('button', { name: /English|EN/ }).first().click();
    await page.getByRole('menuitemradio', { name: 'العربية' }).click();
    expect((await back).status()).toBeLessThan(400);
  });
});

test.describe('landing page behind the other gates', () => {
  test('with the terms gate ON the page is still open (the app root is sent to the terms), and the configured WhatsApp channel is a real link', async ({ page }) => {
    const root = await page.goto(`${GATED}/`);
    await expect(page).toHaveURL(/\/terms$/);
    expect(root?.status()).toBe(200);

    const response = await page.goto(`${GATED}/welcome`);
    expect(response?.status()).toBe(200);
    await expect(page).toHaveURL(/\/welcome$/);
    await expect(page.getByTestId('landing-contact-unset')).toHaveCount(0);
    const cta = page.getByTestId('landing-hero').getByTestId('landing-cta');
    await expect(cta).toHaveAttribute('data-channel', 'whatsapp');
    await expect(cta).toHaveAttribute('href', /^https:\/\/wa\.me\/201000000000\?text=/);
    await expect(cta).toHaveAttribute('target', '_blank');
    await expect(cta).toHaveAttribute('rel', /noopener/);
    await expect(page.getByTestId('landing-closing').getByTestId('landing-cta')).toBeEnabled();
    await settle(page);
    await page.screenshot({ path: `${OUT}/landing-ar-configured-contact-light-desktop.png`, fullPage: true });
  });

  // The license file of this server belongs to w01-u09-license.spec (it rewrites it between scenarios), so this test does not touch it: the page must
  // be open whatever license is installed. The "no license at all" case is the PHPUnit test test_it_is_open_past_the_terms_gate_and_the_plan_gate.
  test('with the plan enforced the page is open whatever license is installed', async ({ page }) => {
    const response = await page.goto(`${LICENSED}/welcome`);
    expect(response?.status()).toBe(200);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('تركيباتك');
    expect((await page.goto(`${LICENSED}/production/orders`))?.status()).not.toBe(500);
  });
});
