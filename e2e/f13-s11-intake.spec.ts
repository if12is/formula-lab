import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';

/**
 * S-11 (intake of Sanad purchases: landed cost + certificate of analysis per lot) and F-13 (the tier optimizer's price basis), end to end, in Arabic
 * RTL, light and dark, on a desktop and a 390px phone. Each combination seeds rows of its own (LandedCostDemoSeeder + IntakeDemoSeeder take the same
 * LANDED_DEMO_CODE) and never touches a shared row or the global exchange_rates table.
 * Hand-computed (TEST-FIXTURE numbers, the same shipment as the G-07 specs): delivered A 112, B 222, C 332 EGP per kg on the complete shipment.
 * Sanad's batch_number is an internal receipt id, never the supplier's lot: a certificate is tied to a line by the supplier's lot (only ever "probable") or
 * by a person's recorded link (verified). Purchase 1 = lines A (supplier lot, equal confirmed certificate: probable), B (equal certificate waiting for review:
 * probable), C (no supplier lot: unlinked; a person links its certificate here) + the complete shipment; purchase 2 = line A + the incomplete shipment
 * (no figure, never a zero); purchase 3 = line B, no shipment, a rejected certificate; a draft shipment is made from it at the end.
 * Screenshots go to orchestration/evidence/S-11-followup/.
 */
const OUT = 'orchestration/evidence/S-11-followup';
const artisan = (command: string, env: Record<string, string> = {}): string => execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8', env: { ...process.env, ...env } });
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('intake list, purchase page with landed cost and certificates, record a shipment, upload a certificate', async ({ page }) => {
        test.setTimeout(240_000);
        const code = `E2E-IN-${stamp()}-${theme}-${device}`;
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        artisan('db:seed --class=LandedCostDemoSeeder --force', { LANDED_DEMO_CODE: code });
        artisan('db:seed --class=IntakeDemoSeeder --force', { LANDED_DEMO_CODE: code });
        const purchaseId = (number: number): string => tinker(`echo App\\Models\\SanadPurchaseLine::query()->where("invoice_number", "INV-${code}-${number}")->value("sanad_purchase_uuid");`);

        // ---- the list: three purchases, each with its landed state and certificate count; the filters live in the URL ---------------
        await page.goto(`/shipments/intake?search=${encodeURIComponent(code)}`);
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByRole('heading', { level: 1, name: 'استلام الخامات' })).toBeVisible();
        const rowOf = (number: number) => page.getByTestId(`intake-row-${purchaseId(number)}`);
        await expect(rowOf(1)).toBeVisible();
        await expect(rowOf(2)).toBeVisible();
        await expect(rowOf(3)).toBeVisible();
        await shot('list');

        await page.goto(`/shipments/intake?search=${encodeURIComponent(code)}&landed=none`);
        await expect(rowOf(3)).toBeVisible();
        await expect(rowOf(1)).toHaveCount(0);
        // Nothing is verified yet, so no purchase is "partial" or "pending"; a probable lot match is its own filter.
        await page.goto(`/shipments/intake?search=${encodeURIComponent(code)}&coa=partial`);
        await expect(rowOf(1)).toHaveCount(0);
        await page.goto(`/shipments/intake?search=${encodeURIComponent(code)}&coa=probable&sort=date&dir=asc`);
        await expect(rowOf(1)).toBeVisible();
        await expect(rowOf(2)).toHaveCount(0);
        await expect(rowOf(3)).toHaveCount(0);
        // The certificates column is not one of the phone's card columns.
        if (device === 'desktop') {
          await expect(page.getByTestId('intake-probable-count')).toContainText('2');
        }
        await shot('list-filtered');

        // ---- purchase 1: the engine's delivered cost per line and each lot's certificate --------------------------------------------
        await page.goto(`/shipments/intake?search=${encodeURIComponent(code)}`);
        await rowOf(1).click();
        await page.waitForURL(/\/shipments\/intake\/[0-9a-f-]{36}$/);
        await expect(page.getByTestId('intake-landed')).toContainText('مكتملة');
        await expect(page.getByTestId('intake-shipment-link')).toContainText(`SH-${code}-OK`);
        // The lines are listed by material name (Landed A, B, C).
        const lineOf = async (letter: string, field: 'delivered' | 'coa') => page.locator(`[data-testid^="intake-${field}-"]`).nth(['A', 'B', 'C'].indexOf(letter));
        await expect(await lineOf('A', 'delivered')).toContainText('112.00');
        await expect(await lineOf('B', 'delivered')).toContainText('222.00');
        await expect(await lineOf('C', 'delivered')).toContainText('332.00');
        // The lot column is the SUPPLIER's lot; Sanad's receipt id is shown apart and never compared.
        // (a phone's card shows the lot under the material name; the receipt id is a desktop column)
        const lotTestId = device === 'desktop' ? 'intake-lot-' : 'intake-mlot-';
        await expect(page.locator(`[data-testid^="${lotTestId}"]`).nth(0)).toContainText(`L-${code}-A`);
        await expect(page.locator(`[data-testid^="${lotTestId}"]`).nth(2)).toContainText('سند لم يرسل تشغيلة المورد');
        if (device === 'desktop') {
          await expect(page.getByText('رقم الاستلام في سند').first()).toBeVisible();
        }
        await expect(await lineOf('A', 'coa')).toContainText('ربط محتمل');
        await expect(await lineOf('A', 'coa')).toContainText('مؤكدة');
        await expect(await lineOf('B', 'coa')).toContainText('ربط محتمل');
        await expect(await lineOf('B', 'coa')).toContainText('مستنية مراجعة');
        await expect(await lineOf('A', 'coa')).not.toContainText('مربوطة بواسطة شخص');
        await expect(await lineOf('C', 'coa')).toContainText('غير مربوطة');
        await shot('purchase-complete');

        // A person links the waiting certificate of material C to line C: search, reason, then a confirm step before anything is recorded.
        await page.locator('[data-testid^="intake-link-"]').nth(2).click();
        const linkModal = page.getByRole('dialog');
        await expect(linkModal).toBeVisible();
        await expect(linkModal.getByTestId('intake-link-continue')).toBeDisabled();
        await linkModal.getByRole('combobox').fill(`L-${code}-C`);
        await page.getByRole('option').first().click();
        await linkModal.getByTestId('intake-link-reason').fill('راجعت رقم التشغيلة على العبوة وطابق الشهادة');
        await shot('link-modal');
        await linkModal.getByTestId('intake-link-continue').click();
        await expect(linkModal.getByTestId('intake-link-confirm')).toBeVisible();
        await shot('link-confirm');
        await linkModal.getByTestId('intake-link-confirm-submit').click();
        await expect(linkModal).toHaveCount(0);
        await expect(await lineOf('C', 'coa')).toContainText('مربوطة بواسطة شخص');
        await expect(await lineOf('C', 'coa')).toContainText('راجعت رقم التشغيلة على العبوة وطابق الشهادة');
        await expect(await lineOf('C', 'coa')).toContainText('مستنية مراجعة');
        await shot('purchase-linked');
        await page.goto(`/shipments/intake?search=${encodeURIComponent(code)}&coa=pending`);
        await expect(rowOf(1)).toBeVisible();
        await rowOf(1).click();
        await page.waitForURL(/\/shipments\/intake\/[0-9a-f-]{36}$/);

        // the shipment link leads to the landed-cost editor of that shipment
        await page.getByTestId('intake-shipment-link').click();
        await page.waitForURL(/\/shipments\/[0-9a-f-]{36}$/);
        await expect(page.getByText(`SH-${code}-OK`).first()).toBeVisible();

        // ---- purchase 2: an incomplete shipment shows no figure, never a zero; a lot without a certificate offers the upload ---------------
        await page.goto(`/shipments/intake/${purchaseId(2)}`);
        await expect(page.getByTestId('intake-landed')).toContainText('شحنة ناقصة');
        await expect(page.getByTestId('intake-draft-shipment')).toHaveCount(0);
        await expect(page.getByTestId('intake-landed')).toContainText('لا يظهر رقم حتى تكتمل');
        await expect(page.locator('[data-testid^="intake-delivered-"]').first()).toContainText('الشحنة ناقصة');
        await expect(page.locator('[data-testid^="intake-delivered-"]').first()).not.toContainText('0.00');
        await shot('purchase-incomplete');
        await page.getByRole('link', { name: 'ارفع شهادة' }).click();
        await page.waitForURL(/\/coa\?.*upload=1/);
        const modal = page.getByRole('dialog');
        await expect(modal).toBeVisible();
        await expect(modal.getByRole('combobox')).toHaveValue(`Landed A ${code}`);
        // The supplier's lot of the line fills the expected-lot field of the upload form.
        await expect(modal.getByTestId('coa-expected-lot')).toHaveValue(`L-${code}-X`);
        await shot('coa-upload-preset');
        await page.keyboard.press('Escape');

        // ---- purchase 3: no shipment recorded; the button opens the shipment form already linked to the purchase --------------------------
        await page.goto(`/shipments/intake/${purchaseId(3)}`);
        await expect(page.getByTestId('intake-landed')).toContainText('بلا شحنة');
        await expect(page.locator('[data-testid^="intake-coa-"]').first()).toContainText('ربط محتمل');
        await expect(page.locator('[data-testid^="intake-coa-"]').first()).toContainText('مرفوضة');
        await shot('purchase-no-shipment');
        await page.getByTestId('intake-record-shipment').click();
        await page.waitForURL(/\/shipments\?purchase=/);
        const form = page.getByRole('dialog');
        await expect(form).toBeVisible();
        await expect(form.getByLabel(/مرجع المورد|رقم فاتورة المورد/).first()).toHaveValue(`INV-${code}-3`);
        await shot('record-shipment-prefilled');
        await page.keyboard.press('Escape');

        // ---- a draft shipment from purchase 3: a confirm step, then a header-only shipment to fill in (human confirms) ------------------------
        await page.goto(`/shipments/intake/${purchaseId(3)}`);
        await page.getByTestId('intake-draft-shipment').click();
        await expect(page.getByTestId('intake-draft-note')).toContainText('لا بنود ولا مصاريف');
        await shot('draft-confirm');
        await page.getByTestId('intake-draft-confirm').click();
        await page.waitForURL(/\/shipments\/[0-9a-f-]{36}$/);
        await expect(page.getByText(`DRAFT-INV-${code}-3`).first()).toBeVisible();
        await shot('draft-shipment');
        await page.goto(`/shipments/intake/${purchaseId(3)}`);
        await expect(page.getByTestId('intake-landed')).toContainText('شحنة ناقصة');
        await expect(page.getByTestId('intake-draft-shipment')).toHaveCount(0);

        // ---- the shipments screen links to the intake screen -------------------------------------------------------------------------
        await page.goto('/shipments');
        await expect(page.getByTestId('intake-link')).toBeVisible();
      });
    });
  }
}

test.describe('tiers price basis (F-13)', () => {
  test.use({ viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 });

  test('the optimizer offers the price basis, defaults to the stored quotes, and on the delivered basis a material with no landed cost is not priced', async ({ page }) => {
    test.setTimeout(120_000);
    const formulaId = tinker('echo App\\Models\\Formula::query()->where("code", "DEMO-TIER")->value("id");');
    await page.goto(`/tiers?formula=${formulaId}`);
    await expect(page.getByTestId('tier-price-basis')).toBeVisible();
    await expect(page.getByRole('combobox', { name: /أساس السعر/ })).toContainText('عروض الأسعار المخزنة');

    await page.getByRole('combobox', { name: /أساس السعر/ }).click();
    await page.getByRole('option', { name: /التكلفة الواصلة للشحنات/ }).click();
    await page.getByTestId('solve').click();
    await expect(page.getByTestId('result-price-basis')).toContainText('التكلفة الواصلة للشحنات');
    // The demo materials have no shipment: nothing is priced from its stored quote, so there is no optimal formula to show.
    await expect(page.getByTestId('tier-result')).not.toHaveAttribute('data-status', 'optimal');
    await expect(page.getByTestId('result-cost')).toHaveCount(0);
    await settle(page);
    await expectNoHorizontalScroll(page);
    await page.screenshot({ path: `${OUT}/tiers-delivered-basis-light-desktop.png`, fullPage: true });
  });
});

for (const [theme, device, viewport] of [['light', 'desktop', { width: 1280, height: 900 }], ['dark', 'mobile', { width: 390, height: 844 }]] as const) {
  test.describe(`delivered coverage ${theme} ${device}`, () => {
    test.use({ viewport, deviceScaleFactor: 2 });

    test('data quality shows what share of the materials in approved formulas has a complete delivered cost, and the switch-over note', async ({ page }) => {
      test.setTimeout(120_000);
      await page.goto('/data-quality');
      if (theme === 'dark') {
        await setTheme(page, 'dark');
      }
      const card = page.getByTestId('delivered-coverage');
      await expect(card).toBeVisible();
      await expect(card).toContainText('COSTING_DEFAULT_PRICE_BASIS=delivered');
      await settle(page);
      await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
      await expectNoHorizontalScroll(page);
      await card.scrollIntoViewIfNeeded();
      await card.screenshot({ path: `${OUT}/delivered-coverage-${theme}-${device}.png` });
    });
  });
}
