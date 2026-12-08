import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, pickOption, setTheme, settle, stamp } from './support/kit';

/**
 * The cost report's price-basis selector (quote | delivered | purchases), end to end, in Arabic RTL. The purchases basis (G-06) had PHPUnit tests only.
 * Each combination seeds rows of its own with a unique code (LandedCostDemoSeeder: formula 60 % A + 40 % B, stored quotes 10 and 25, delivered 112 and 222;
 * PurchasePriceDemoSeeder: glycerin bought at 54.5 EGP/kg), then points ONLY its own material A at the glycerin product, so A has purchases and B has none.
 * No shared row and no exchange rate of the global table is touched.
 * Hand-computed (TEST-FIXTURE numbers): quotes 0.6 x 10 + 0.4 x 25 = 16; delivered 0.6 x 112 + 0.4 x 222 = 156; purchases A = 54.5 and B missing, so no total.
 * Screenshots go to orchestration/evidence/G-06-G-07-price-basis/.
 */
const OUT = 'orchestration/evidence/G-06-G-07-price-basis';
const artisan = (command: string, env: Record<string, string> = {}): string => execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8', env: { ...process.env, ...env } });
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();

async function pickBasis(page: Page, name: RegExp): Promise<void> {
  await pickOption(page, page.getByRole('combobox', { name: /أساس سعر الخامات/ }), name);
}

for (const [theme, device, viewport] of [['light', 'desktop', { width: 1280, height: 900 }], ['dark', 'mobile', { width: 390, height: 844 }]] as const) {
  test.describe(`${theme} ${device}`, () => {
    test.use({ viewport, deviceScaleFactor: 2 });

    test('the stored quotes stay the default; delivered shows its shipment; purchases names the gap and cannot be approved', async ({ page }) => {
      test.setTimeout(180_000);
      const code = `E2E-PB-${stamp()}-${theme}-${device}`;
      const shot = async (name: string): Promise<void> => {
        await settle(page);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expectNoHorizontalScroll(page);
        await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
      };
      artisan('db:seed --class=LandedCostDemoSeeder --force', { LANDED_DEMO_CODE: code });
      artisan('db:seed --class=PurchasePriceDemoSeeder --force', { PURCHASE_DEMO_CODE: code });
      tinker(`$uuid = App\\Models\\TradeMaterial::query()->where("trade_name", "Purchased glycerin ${code}")->value("sanad_product_uuid"); App\\Models\\TradeMaterial::query()->where("trade_name", "Landed A ${code}")->update(["sanad_product_uuid" => $uuid]);`);
      const formulaId = tinker(`echo App\\Models\\Formula::query()->where("code", "LC-${code}")->value("id");`);

      // ---- default: the stored quotes, exactly as before the other bases existed ---------------------------------------------
      await page.goto(`/formulas/${formulaId}/cost-report`);
      if (theme === 'dark') {
        await setTheme(page, 'dark');
      }
      await expect(page.getByRole('combobox', { name: /أساس سعر الخامات/ })).toContainText('عروض الأسعار المخزنة');
      await expect(page.getByTestId('report-total')).toContainText('16');
      await expect(page.getByTestId('delivered-basis-note')).toHaveCount(0);
      await expect(page.getByTestId('purchases-basis-note')).toHaveCount(0);
      await expect(page.getByTestId('purchase-window')).toHaveCount(0);
      await expect(page.getByTestId('line-shipment')).toHaveCount(0);
      await expect(page.getByTestId('approve-cost')).toBeVisible();
      await shot('quote-default');

      // ---- delivered: each line links to the shipment its price came from; approval is off ------------------------------------
      await pickBasis(page, /التكلفة الواصلة للشحنات/);
      await page.waitForURL(/price_basis=delivered/);
      await expect(page.getByTestId('delivered-basis-note')).toBeVisible();
      await expect(page.getByTestId('report-total')).toContainText('156');
      const link = page.getByTestId('line-shipment').first();
      await expect(link).toContainText(`SH-${code}-OK`);
      await expect(link).toHaveAttribute('href', /\/shipments\/[0-9a-f-]{36}$/);
      await expect(page.getByTestId('approve-cost')).toHaveCount(0);
      await expect(page.getByTestId('approval-quote-only')).toBeVisible();
      await shot('delivered');

      // ---- purchases: A is priced from the Sanad purchases, B has none and is a named gap, never priced from its quote -------------
      await pickBasis(page, /متوسط سعر الشراء الفعلي/);
      await page.waitForURL(/price_basis=purchases/);
      await expect(page.getByTestId('purchases-basis-note')).toBeVisible();
      await expect(page.getByTestId('purchase-window')).toBeVisible();
      await expect(page.getByTestId(`report-line-Landed A ${code}`).getByTestId('line-price')).toContainText('54.5');
      await expect(page.getByTestId('report-incomplete')).toBeVisible();
      await expect(page.getByTestId('report-total')).toHaveText(/—/);
      const gaps = page.getByTestId('report-gaps');
      await expect(gaps).toContainText(`Landed B ${code}`);
      await expect(gaps).toContainText('لا توجد مشتريات مستلمة صالحة');
      await expect(gaps).not.toContainText(`Landed A ${code}`);
      await expect(page.getByTestId('approve-cost')).toHaveCount(0);
      await expect(page.getByTestId('approval-quote-only')).toBeVisible();
      await shot('purchases-gap');

      // ---- the selector is the way back: quotes again, approval available ------------------------------------------------------
      await pickBasis(page, /عروض الأسعار المخزنة/);
      await expect(page.getByTestId('report-total')).toContainText('16');
      await expect(page.getByTestId('approve-cost')).toBeVisible();
    });
  });
}
