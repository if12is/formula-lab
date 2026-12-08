import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, fillDate, pickOption, pickRecord, setTheme, settle, stamp } from './support/kit';

/**
 * G-07 / G-08 the landed-cost overlay, end to end, in Arabic RTL, light and dark, on a desktop and a 390px phone. Each combination seeds a
 * shipment set of its own (LandedCostDemoSeeder takes the code), so runs never share a row, and records one more shipment through the screens.
 * Hand-computed (TEST-FIXTURE numbers, the same as the engine tests): A 1000 kg x 2 USD, B 500 kg x 4, C 500 kg x 6 at a typed 50 EGP/USD,
 * freight 4000 EGP by weight and duty 700 USD by value, no input VAT: 112 / 222 / 332 EGP per kg, 389000 EGP delivered in all.
 * The shipment typed in the screens: 100 kg x 2 USD at 50 + freight 500 EGP by weight = (10000 + 500) / 100 = 105 EGP per kg.
 * The formula is 60 % A + 40 % B: 16 EGP on the stored quotes (10 and 25), 156 on the delivered cost (0.6 x 112 + 0.4 x 222).
 * It uses no row of the global exchange_rates table (the rate is typed on the shipment). Screenshots go to orchestration/evidence/G-07-G-08/.
 */
const OUT = 'orchestration/evidence/G-07-G-08';
const artisan = (command: string, env: Record<string, string> = {}): string => execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8', env: { ...process.env, ...env } });
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();

async function openShipment(page: Page, reference: string): Promise<void> {
  await page.goto(`/shipments?search=${encodeURIComponent(reference)}`);
  await page.getByText(reference, { exact: true }).first().click();
  await page.waitForURL(/\/shipments\/[0-9a-f-]{36}$/);
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('shipments, landed cost, gaps, the delivered cost report and the material link', async ({ page }) => {
        test.setTimeout(240_000);
        const code = `E2E-LC-${stamp()}-${theme}-${device}`;
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        artisan('db:seed --class=LandedCostDemoSeeder --force', { LANDED_DEMO_CODE: code });

        // ---- the list: filters live in the URL ----------------------------------------------------------------------
        await page.goto(`/shipments?search=${encodeURIComponent(code)}`);
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByText(`SH-${code}-OK`, { exact: true })).toBeVisible();
        await expect(page.getByText(`SH-${code}-GAP`, { exact: true })).toBeVisible();
        await shot('list');
        await page.goto(`/shipments?search=${encodeURIComponent(code)}&currency=EGP`);
        await expect(page.getByText(`SH-${code}-OK`, { exact: true })).toHaveCount(0);

        // ---- a complete shipment: the engine's delivered cost per kg, with each charge's share ----------------------------
        await openShipment(page, `SH-${code}-OK`);
        const cost = page.getByTestId('shipment-cost');
        await expect(cost).toHaveAttribute('data-state', 'ok');
        await expect(cost.getByTestId('shipment-delivered-total')).toContainText(/389[,٬]?000/);
        const delivered = cost.getByTestId('shipment-delivered-unit');
        await expect(delivered).toHaveCount(3);
        await expect(delivered.nth(0)).toContainText('112');
        await expect(delivered.nth(1)).toContainText('222');
        await expect(delivered.nth(2)).toContainText('332');
        await expect(page.getByTestId('shipment-vat-text')).toBeVisible();
        await shot('shipment-ok');

        // The delivered cost opens its whole calculation (each charge's share with the basis it was spread by).
        await delivered.nth(0).getByTestId('explain-trigger').click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await shot('shipment-trace');
        await page.keyboard.press('Escape');

        // ---- an incomplete shipment: every gap listed, no cost, never a zero ---------------------------------------------
        await openShipment(page, `SH-${code}-GAP`);
        await expect(page.getByTestId('shipment-cost')).toHaveAttribute('data-state', 'incomplete');
        await expect(page.getByTestId('shipment-cost-incomplete')).toBeVisible();
        await expect(page.getByTestId('shipment-delivered-unit')).toHaveCount(0);
        await shot('shipment-gaps');

        // ---- record a shipment through the screens: a typed dated rate, a line, a charge --------------------------------
        const sourceTitle = `Typed invoice ${code}`;
        const rateTitle = `Typed rate sheet ${code}`;
        const materialName = `Landed A ${code}`;
        tinker(`App\\Models\\Source::factory()->create(["title" => "${sourceTitle}", "retrieved_at" => "2026-03-09"]); App\\Models\\Source::factory()->create(["title" => "${rateTitle}", "retrieved_at" => "2026-03-09"]);`);
        const reference = `SH-${code}-NEW`;
        await page.goto('/shipments');
        await page.getByTestId('shipment-new').click();
        const form = page.getByTestId('shipment-form');
        await form.getByTestId('shipment-reference').fill(reference);
        await fillDate(form, /تاريخ الشحنة/, '2026-03-10');
        await pickRecord(page, form.getByRole('combobox', { name: /المستند الذي جاءت منه الأرقام/ }), sourceTitle);
        await pickOption(page, form.getByRole('combobox', { name: /عملة الفاتورة/ }), /USD/);
        await pickOption(page, form.getByRole('combobox', { name: /^سعر الصرف/ }), /سعر يُكتب على هذه الشحنة/);
        await form.getByLabel(/^السعر \(جنيه لكل وحدة\)/).fill('50');
        await fillDate(form, /تاريخ السعر/, '2026-03-10');
        await pickRecord(page, form.getByRole('combobox', { name: /مصدر السعر/ }), rateTitle);
        await pickOption(page, form.getByRole('combobox', { name: /درجة ثقة السعر/ }), /معيار|مواصفة|قياسي/);
        await pickOption(page, form.getByRole('combobox', { name: /^ضريبة المدخلات/ }), /معطّلة/);
        await shot('shipment-form');
        await page.getByTestId('shipment-submit').click();
        await page.waitForURL(/\/shipments\/[0-9a-f-]{36}$/);
        await expect(page.getByTestId('shipment-cost')).toHaveAttribute('data-state', 'empty');

        await page.getByTestId('shipment-line-add').click();
        const lineForm = page.getByTestId('shipment-line-form');
        await pickRecord(page, lineForm.getByRole('combobox', { name: /^الخامة/ }), materialName);
        await lineForm.getByLabel(/^الكمية/).fill('100');
        await lineForm.getByLabel(/^سعر الوحدة في الفاتورة/).fill('2');
        await pickOption(page, lineForm.getByRole('combobox', { name: /درجة ثقة أرقام الفاتورة/ }), /نشرة|مورد/);
        await shot('line-form');
        await page.getByTestId('shipment-line-submit').click();
        await expect(page.getByTestId('shipment-cost')).toHaveAttribute('data-state', /ok|incomplete/);

        await page.getByTestId('shipment-charge-add').click();
        const chargeForm = page.getByTestId('shipment-charge-form');
        await chargeForm.getByLabel(/^المبلغ/).fill('500');
        // The charge currency starts as the shipment's (USD): this freight was paid in EGP.
        await pickOption(page, chargeForm.getByRole('combobox', { name: /^العملة/ }), /EGP|جنيه/);
        await pickOption(page, chargeForm.getByRole('combobox', { name: /^الدرجة|درجة الثقة/ }), /نشرة|مورد/);
        await shot('charge-form');
        await page.getByTestId('shipment-charge-submit').click();
        await expect(page.getByTestId('shipment-cost')).toHaveAttribute('data-state', 'ok');
        await expect(page.getByTestId('shipment-delivered-unit')).toContainText('105');
        await shot('shipment-new-ok');

        // ---- the cost report: the stored quotes by default, the delivered cost only when chosen ------------------------------
        const formulaId = tinker(`echo App\\Models\\Formula::query()->where("code", "LC-${code}")->value("id");`);
        await page.goto(`/formulas/${formulaId}/cost-report`);
        await expect(page.getByTestId('report-total')).toContainText('16');
        await expect(page.getByTestId('delivered-basis-note')).toHaveCount(0);
        await shot('cost-report-quotes');

        await page.goto(`/formulas/${formulaId}/cost-report`);
        await pickOption(page, page.getByRole('combobox', { name: /أساس سعر الخامات/ }), /التكلفة الواصلة للشحنات/);
        await page.waitForURL(/price_basis=delivered/);
        await expect(page.getByTestId('delivered-basis-note')).toBeVisible();
        await expect(page.getByTestId('report-total')).toContainText('156');
        await expect(page.getByTestId('line-shipment').first()).toContainText(`SH-${code}-OK`);
        await expect(page.getByTestId('approval-quote-only')).toBeVisible();
        await shot('cost-report-delivered');

        // ---- the link from the material's price area -----------------------------------------------------------------------
        await page.goto(`/materials?search=${encodeURIComponent(`Landed C ${code}`)}`);
        await page.getByText(`Landed C ${code}`).first().click();
        await page.waitForURL(/\/materials\/[0-9a-f-]{36}/);
        await page.goto(`${page.url().split('?')[0]}?tab=prices`);
        const panel = page.getByTestId('material-shipments');
        await expect(panel).toContainText(`SH-${code}-OK`);
        await expect(panel).toContainText('332');
        await shot('material-price-area');
        await panel.getByTestId('material-shipments-all').click();
        await page.waitForURL(/\/shipments\?.*material=/);
        await expect(page.getByText(`SH-${code}-OK`, { exact: true })).toBeVisible();
      });
    });
  }
}
