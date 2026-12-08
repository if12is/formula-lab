import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { E2E_LICENSE_PORT } from './support/e2e-env';
import { E2E_LICENSE_PATH, installLicenseText, signedLicenseText, type E2eLicenseClaims } from './support/e2e-license';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * W-01 / U-09: the plan map and the signed license, end to end. The main server runs with enforcement OFF (the default: every other spec is
 * unchanged); the license server (E2E_LICENSE_PORT) enforces the plan, trusts the fixture public key and reads the file this spec rewrites
 * between scenarios (so the scenarios run in order, in one worker). The licenses are signed by Node's own Ed25519, which also proves the
 * PHP (libsodium) verifier accepts a signature made by another implementation. Arabic RTL, light and dark, desktop and 390px mobile.
 */
const OUT = 'orchestration/evidence/W-01-U-09';
const OUT_PRICING = 'orchestration/evidence/W-01-pricing';
const LICENSED = `http://127.0.0.1:${E2E_LICENSE_PORT}`;

const base = { tenant: 'مصنع الاختبار', issued_at: '2026-12-01T00:00:00Z', expires_at: '2099-01-01T00:00:00Z' };
const PRO = ['calculators', 'formulas', 'costing', 'tiers', 'compliance', 'lab', 'data_quality', 'assistant'];
const licenses: Record<string, E2eLicenseClaims> = {
  professional: { ...base, plan: 'professional', features: PRO },
  factory: { ...base, plan: 'factory', features: [...PRO, 'lot_trace', 'production', 'multi_user'] },
  expired: { ...base, plan: 'factory', features: [...PRO, 'lot_trace', 'production', 'multi_user'], issued_at: '2020-01-01T00:00:00Z', expires_at: '2020-12-31T00:00:00Z' },
};

test.describe.configure({ mode: 'serial' });

const shots = async (page: Page, name: string, out: string = OUT): Promise<void> => {
  for (const device of [
    { name: 'desktop', viewport: { width: 1440, height: 900 } },
    { name: 'mobile', viewport: { width: 390, height: 844 } },
  ]) {
    await page.setViewportSize(device.viewport);
    for (const theme of ['light', 'dark'] as const) {
      await setTheme(page, theme);
      await settle(page);
      await expectNoHorizontalScroll(page);
      await page.screenshot({ path: `${out}/${name}-${theme}-${device.name}.png`, fullPage: true });
    }
  }
  await setTheme(page, 'light');
};

test.describe('plan enforcement and the signed license', () => {
  test('the default server enforces nothing: every screen opens and the license screen says enforcement is off', async ({ page }) => {
    for (const path of ['/production/orders', '/tiers', '/formulas']) {
      expect((await page.goto(path))?.status(), path).toBe(200);
    }
    await page.goto('/settings/license');
    await expect(page.getByRole('heading', { level: 1, name: 'الترخيص' })).toBeVisible();
    await expect(page.getByTestId('license-status')).toContainText('مفيش ترخيص مثبّت');
    await expect(page.getByTestId('license-status')).toContainText('تطبيق الباقة مقفول');
    await expect(page.locator('#kit-sidebar').getByRole('link', { name: 'الترخيص' })).toHaveAttribute('aria-current', 'page');
  });

  test('no license on the enforcing server: calculators open, formulas show the upgrade page, the license screen explains', async ({ page }) => {
    installLicenseText(null);
    expect((await page.goto(`${LICENSED}/calculators`))?.status()).toBe(200);

    const response = await page.goto(`${LICENSED}/formulas`);
    expect(response?.status()).toBe(403);
    const upgrade = page.getByTestId('upgrade-required');
    await expect(upgrade).toBeVisible();
    await expect(upgrade.getByRole('heading', { level: 1, name: 'الميزة دي محتاجة ترقية' })).toBeVisible();
    await expect(upgrade).toContainText('ميزة «التركيبات والخامات والتغليف» مش مشمولة في الترخيص الحالي.');
    await expect(upgrade).toContainText('احترافي');
    await expect(upgrade).toContainText('مجاني');
    await shots(page, 'upgrade-required');

    await page.goto(`${LICENSED}/settings/license`);
    await expect(page.getByTestId('license-none')).toBeVisible();
    await expect(page.getByTestId('license-status')).toContainText('تطبيق الباقة شغال');
    await expect(page.getByTestId('effective-plan')).toHaveText('مجاني');
    await shots(page, 'license-none');
  });

  test('a professional license opens formulas, tiers and compliance and keeps production locked', async ({ page }) => {
    installLicenseText(signedLicenseText(licenses.professional));
    for (const path of ['/formulas', '/tiers', '/compliance']) {
      expect((await page.goto(`${LICENSED}${path}`))?.status(), path).toBe(200);
    }
    const locked = await page.goto(`${LICENSED}/production/orders`);
    expect(locked?.status()).toBe(403);
    await expect(page.getByTestId('upgrade-required')).toHaveAttribute('data-feature', 'production');
    await expect(page.getByTestId('upgrade-required')).toContainText('مصنع');

    await page.goto(`${LICENSED}/settings/license`);
    await expect(page.getByTestId('license-page')).toHaveAttribute('data-status', 'valid');
    await expect(page.getByTestId('license-status')).toContainText('ساري');
    await expect(page.getByTestId('license-details')).toContainText('مصنع الاختبار');
    await expect(page.getByTestId('license-details')).toContainText('احترافي');
    await expect(page.getByTestId('license-details')).toContainText('2099');
    await expect(page.getByTestId('license-details')).toContainText('غير مربوط بجهاز');
    await expect(page.locator('[data-feature="tiers"]')).toBeVisible();
    await expect(page.locator('tr', { has: page.locator('[data-feature="production"]') }).locator('[data-included]')).toHaveText('مقفولة');
    await expect(page.locator('tr', { has: page.locator('[data-feature="tiers"]') }).locator('[data-included]')).toHaveText('مفتوحة');
    // W-01 pricing: owner-delegated proposal in EGP, excluding VAT; the savings come from the server (PlanPricing), the view only prints them.
    const plans = page.getByTestId('plans');
    const pro = plans.locator('[data-plan="professional"]');
    await expect(pro.locator('[data-period="monthly"]')).toContainText('199');
    await expect(pro.locator('[data-period="monthly"]')).toContainText('EGP');
    await expect(pro.locator('[data-period="annual"]')).toContainText('1,990');
    await expect(pro.locator('[data-period="annual"] [data-testid="plan-saving"]')).toContainText('398');
    await expect(pro.locator('[data-period="annual"] [data-testid="plan-saving"]')).toContainText('16.667');
    await expect(pro.getByTestId('plan-trial')).toContainText('14');
    const factory = plans.locator('[data-plan="factory"]');
    await expect(factory.locator('[data-period="monthly"]')).toContainText('399');
    await expect(factory.locator('[data-period="annual"]')).toContainText('3,990');
    await expect(factory.locator('[data-period="annual"] [data-testid="plan-saving"]')).toContainText('798');
    await expect(factory.locator('[data-period="annual"] [data-testid="plan-saving"]')).toContainText('16.667');
    await expect(plans.locator('[data-plan="free"]')).toContainText('مجاني');
    await expect(plans.locator('[data-plan="free"] [data-testid="plan-saving"]')).toHaveCount(0);
    await expect(page.getByTestId('vat-note')).toContainText('من غير ضريبة القيمة المضافة');
    await expect(page.getByTestId('first-year-lock')).toBeVisible();
    await expect(page.getByTestId('review-date')).toContainText('لسه ما اتحددش');
    await expect(page.getByTestId('planned-offer')).toContainText('S-09');
    await shots(page, 'license-professional');
    await page.getByTestId('plans').scrollIntoViewIfNeeded();
    await shots(page, 'plans-pricing', OUT_PRICING);
  });

  test('a factory license opens production and lot trace', async ({ page }) => {
    installLicenseText(signedLicenseText(licenses.factory));
    for (const path of ['/production/orders', '/production/trace', '/formulas']) {
      expect((await page.goto(`${LICENSED}${path}`))?.status(), path).toBe(200);
    }
    await page.goto(`${LICENSED}/settings/license`);
    await expect(page.getByTestId('effective-plan')).toHaveText('مصنع');
    await shots(page, 'license-factory');
  });

  test('an expired license says so and drops to the free plan', async ({ page }) => {
    installLicenseText(signedLicenseText(licenses.expired));
    expect((await page.goto(`${LICENSED}/production/orders`))?.status()).toBe(403);
    await page.goto(`${LICENSED}/settings/license`);
    await expect(page.getByTestId('license-page')).toHaveAttribute('data-status', 'expired');
    await expect(page.getByTestId('license-status')).toContainText('الترخيص منتهي');
    await expect(page.getByTestId('license-details')).toContainText('مصنع');
    await expect(page.getByTestId('effective-plan')).toHaveText('مجاني');
    await shots(page, 'license-expired');
  });

  test('a license edited after signing (plan raised by hand) is refused', async ({ page }) => {
    const envelope = JSON.parse(signedLicenseText(licenses.professional));
    const claims = JSON.parse(Buffer.from(envelope.payload, 'base64url').toString());
    claims.plan = 'factory';
    claims.features = [...claims.features, 'production'];
    envelope.payload = Buffer.from(JSON.stringify(claims)).toString('base64url');
    installLicenseText(JSON.stringify(envelope));

    expect((await page.goto(`${LICENSED}/production/orders`))?.status()).toBe(403);
    await page.goto(`${LICENSED}/settings/license`);
    await expect(page.getByTestId('license-page')).toHaveAttribute('data-status', 'bad_signature');
    await expect(page.getByTestId('license-status')).toContainText('التوقيع غير صحيح');
    await expect(page.getByTestId('license-none')).toBeVisible();
  });

  test('the license file path is the one the server reads', () => {
    expect(E2E_LICENSE_PATH).toContain('fl-e2e-license');
  });
});
