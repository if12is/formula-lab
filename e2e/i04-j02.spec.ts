import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, expectRtlAndFits, pickOption, pickRecord, seedFormulationDemo, setTheme, settle } from './support/kit';

/**
 * I-04 (dated tax regime per product family: VAT 14 % as the owner's decision, self-reviewed, never "verified"; the schedule tax stays undecided and
 * is added to no price) and J-02 (the shipped tier profiles of the 5 MVP products: only the sourced HERA fragrance range 0.2-1 %, self-reviewed).
 * Hand-computed: price before tax 100.00 at 14 % -> tax 14.00, 114.00. Fragrance bound 0.2 to 1 % w/w (HERA, PDF page 8).
 * Screenshots (Arabic RTL, light + dark, desktop + 390px) go to orchestration/evidence/I04-J02/.
 */
const OUT = 'orchestration/evidence/I04-J02';
const CODE = 'I04J02-DISH';

test.beforeAll(() => {
  seedFormulationDemo();
  execSync(
    `php artisan tinker --execute='$t = app(App\\Actions\\Tenancy\\EnsureDefaultTenantAction::class)(); App\\Models\\Formula::query()->firstOrCreate(["code" => "${CODE}", "tenant_id" => $t->getKey()], ["name" => "I04J02 dish liquid", "product_type" => "dish_liquid", "tier" => "economy"]);'`,
    { cwd: 'apps/api', stdio: 'pipe' },
  );
});

async function openTaxPanel(page: Page): Promise<void> {
  await page.goto('/formulas?search=DEMO-SHAMPOO');
  await page.getByText('DEMO-SHAMPOO').first().click();
  await expect(page.getByTestId('tax-panel')).toBeVisible();
}

test('tax panel: VAT 14 % is a self-reviewed owner decision, the schedule tax is undecided and never added', async ({ page }) => {
  await openTaxPanel(page);
  await pickOption(page, page.getByTestId('tax-panel').getByRole('combobox', { name: 'إعداد الضريبة' }), 'ضريبة بنسبة 14٪');
  await page.getByLabel('السعر قبل الضريبة', { exact: true }).fill('100.00');
  await expect(page.getByTestId('tax-amount')).toContainText('14.00');
  await expect(page.getByTestId('tax-price-after')).toContainText('114.00');
  await expect(page.getByTestId('tax-verification')).toHaveAttribute('data-verification', 'self_reviewed');
  await expect(page.getByTestId('tax-verification')).toContainText('مراجعة ذاتية');
  await expect(page.getByTestId('tax-pending')).toContainText('ليست توقيع محاسب');
  await expect(page.getByTestId('tax-schedule-undecided')).toContainText('غير محدّدة');
  await expect(page.getByTestId('tax-regime')).toContainText('كل العائلات');
});

test('family page lists the dated VAT of the family and the undecided schedule tax', async ({ page }) => {
  await page.goto('/families/shampoo');
  const vat = page.getByTestId('family-vat');
  await expect(vat).toContainText('14%');
  await expect(vat).toContainText('2026-11-21');
  await expect(vat).toContainText('مراجعة ذاتية');
  await expect(page.getByTestId('family-schedule-tax')).toContainText('غير محدّدة');
});

test('tiers screen: the shipped dish_liquid profile shows the sourced fragrance range, self-reviewed, and every other figure empty', async ({ page }) => {
  await page.goto('/tiers');
  await pickRecord(page, page.getByRole('combobox', { name: /^المنتج/ }), CODE, new RegExp(CODE));
  await expect(page).toHaveURL(/\/tiers\?formula=/);
  await expect(page.getByTestId('profile-verification')).toHaveAttribute('data-verification', 'self_reviewed');
  await expect(page.getByTestId('function-bound')).toContainText('0.2');
  await expect(page.getByTestId('function-bound')).toContainText('1');
  await expect(page.getByLabel(/^الحد الأدنى للمادة الفعالة/).first()).toHaveValue('');
  await expect(page.getByLabel(/^حد التكلفة/).first()).toHaveValue('');
  // No active-matter minimum was sourced: the optimizer says so instead of solving.
  await page.getByTestId('solve').click();
  await expect(page.getByTestId('tier-result')).toHaveAttribute('data-status', 'missing');
  await expect(page.getByTestId('missing-item').first()).toContainText('الحد الأدنى للمادة الفعالة');
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectRtlAndFits(page);
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };

        await page.goto('/families/shampoo');
        await expect(page.getByTestId('family-vat')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await shot('family-vat');

        await openTaxPanel(page);
        await pickOption(page, page.getByTestId('tax-panel').getByRole('combobox', { name: 'إعداد الضريبة' }), 'ضريبة بنسبة 14٪');
        await page.getByTestId('tax-regime').scrollIntoViewIfNeeded();
        await shot('tax-panel');

        await page.goto('/tiers');
        await pickRecord(page, page.getByRole('combobox', { name: /^المنتج/ }), CODE, new RegExp(CODE));
        await expect(page.getByTestId('function-bounds')).toBeVisible();
        await shot('tier-profile');
      });
    });
  }
}
