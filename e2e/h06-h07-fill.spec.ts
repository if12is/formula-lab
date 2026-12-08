import { execSync } from 'node:child_process';
import { expect, type Locator } from '@playwright/test';
import { test } from './support/session';
import { CONFIDENCE_COA, DEMO_SOURCE, expectRtlAndFits, pickOption, pickRecord, seedFormulationDemo, setTheme, settle, stamp } from './support/kit';

/**
 * H-06 / H-07: the fill card on the packaging BOM screen, end to end, in Arabic RTL, light and dark, on a desktop and a 390px phone. Each
 * combination seeds a SKU and a bottle of its own (a stamped name), so runs never share a row.
 * Hand-computed (TEST-FIXTURE numbers, not standard values): nominal 100 mL + 3 % overfill = 103 mL; 103 mL x 1.02 g/mL = 105.06 g; bottle brimful
 * 120 mL with 10 % headspace = 12 mL, usable 108, margin +5 => fits. Overfill 10 % = 110 mL => margin -2 => does not fit. No overfill typed => the
 * actual fill, the mass and the check are gaps (no zero, no 1.0 g/mL, no pass). Screenshots go to orchestration/evidence/H-06/.
 */
const OUT = 'orchestration/evidence/H-06';

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 15_000 });

      test('overfill, mL <-> g and the headspace check of a SKU', async ({ page }) => {
        test.setTimeout(240_000);
        const run = `${stamp()}${theme[0]}${device[0]}`;
        const sku = `Fill SKU ${run}`;
        const bottle = `Fill bottle ${run}`;
        // The page scrolls inside the app shell, so a card is captured on its own (scrolled into view); dialogs use the page.
        const shot = async (name: string, element?: Locator): Promise<void> => {
          await settle(page);
          await expectRtlAndFits(page);
          if (element) {
            // A tall viewport shows the whole card (the shell scrolls inside the viewport); the success toast is given time to leave.
            await page.setViewportSize({ width: viewport.width, height: 2600 });
            await page.waitForTimeout(4500);
            await element.scrollIntoViewIfNeeded();
            await element.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png` });
            await page.setViewportSize(viewport);
          } else {
            await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
          }
        };

        seedFormulationDemo();
        const id = execSync(
          `php artisan tinker --execute='$s = App\\Models\\Source::query()->where("title", "Demo supplier data sheet")->firstOrFail(); $m = App\\Models\\TradeMaterial::query()->create(["trade_name" => "${bottle}", "item_kind" => "container", "status" => "active", "brimful_capacity_ml" => "120", "packaging_source_id" => $s->id, "packaging_confidence" => "L2_supplier_tds"]); $b = App\\Models\\PackagingBom::query()->create(["name" => "${sku}"]); App\\Models\\PackagingBomLine::query()->create(["packaging_bom_id" => $b->id, "trade_material_id" => $m->id, "level" => "unit"]); echo "BOM=".$b->id;'`,
          { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' },
        ).match(/BOM=([0-9a-f-]{36})/)![1];

        await page.goto(`/packaging/boms/${id}`);
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        const card = page.getByTestId('bom-fill');

        // Nothing recorded: the card says what is missing, it shows no figure.
        await expect(card).toHaveAttribute('data-state', 'empty');
        await expect(page.getByTestId('bom-fill-incomplete')).toContainText('الحجم الاسمي');
        await shot('fill-empty', card);

        // A density typed without its source is refused, with the way to fix it.
        await page.getByTestId('bom-fill-edit').click();
        const dialog = page.getByRole('dialog');
        await dialog.getByLabel(/^الحجم الاسمي \(مل\)/).fill('100');
        await dialog.getByLabel(/^نسبة الزيادة \(overfill\) %/).fill('3');
        await dialog.getByLabel(/^نسبة الـ headspace %/).fill('10');
        await dialog.getByLabel(/^كثافة المنتج المقاسة \(جم\/مل\)/).fill('1.02');
        await dialog.getByTestId('bom-fill-submit').click();
        await expect(dialog).toContainText('الرقم محتاج مصدره ودرجة ثقته.');
        await shot('fill-form-source-required');

        // With the source and confidence of the measurement: 103 mL, 105.06 g, fits with +5 mL to spare.
        await pickRecord(page, dialog.getByRole('combobox', { name: /^مصدر القياس/ }), DEMO_SOURCE);
        await pickOption(page, dialog.getByRole('combobox', { name: /^درجة الثقة/ }), CONFIDENCE_COA);
        await dialog.getByTestId('bom-fill-submit').click();
        await expect(dialog).toHaveCount(0);
        await expect(page.getByTestId('bom-fill-volume')).toContainText('103');
        await expect(page.getByTestId('bom-fill-mass')).toContainText('105.06');
        await expect(page.getByTestId('bom-fill-check')).toHaveAttribute('data-status', 'PASS');
        await expect(page.getByTestId('bom-fill-check')).toContainText('5');
        await expect(page.getByTestId('bom-fill-density-source')).toContainText(DEMO_SOURCE);
        await expect(page.getByTestId('bom-fill-container')).toContainText(bottle);
        await expect(card).toHaveAttribute('data-state', 'ok');
        await shot('fill-fits', card);

        // The mass explains itself from the engine's trace down to the density and its source (desktop light is enough to prove it).
        if (theme === 'light' && device === 'desktop') {
          await page.getByTestId('bom-fill-mass').getByTestId('explain-trigger').click();
          await expect(page.getByRole('dialog')).toContainText('1.02');
          await shot('fill-explain');
          await page.keyboard.press('Escape');
        }

        // Overfill 10 % => 110 mL, more than the 108 mL usable: the check fails with margin -2.
        await page.getByTestId('bom-fill-edit').click();
        await dialog.getByLabel(/^نسبة الزيادة \(overfill\) %/).fill('10');
        await dialog.getByTestId('bom-fill-submit').click();
        await expect(page.getByTestId('bom-fill-volume')).toContainText('110');
        await expect(page.getByTestId('bom-fill-check')).toHaveAttribute('data-status', 'FAIL');
        await expect(page.getByTestId('bom-fill-check')).toContainText('2');
        await shot('fill-does-not-fit', card);

        // No overfill typed: no actual fill, no mass and no pass, only the named gap.
        await page.getByTestId('bom-fill-edit').click();
        await dialog.getByLabel(/^نسبة الزيادة \(overfill\) %/).fill('');
        await dialog.getByTestId('bom-fill-submit').click();
        await expect(page.getByTestId('bom-fill-incomplete')).toContainText('نسبة الزيادة (overfill)');
        await expect(page.getByTestId('bom-fill-actual')).toHaveCount(0);
        await expect(page.getByTestId('bom-fill-check')).toHaveCount(0);
        await shot('fill-overfill-missing', card);
      });
    });
  }
}
