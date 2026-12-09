import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { CONFIDENCE_TDS, DEMO_SOURCE, expectRtlAndFits, pickOption, pickRecord, seedFormulationDemo, setTheme, settle } from './support/kit';

/**
 * Wave 10a review screens, Arabic RTL, light and dark, desktop and 390 px, saved to orchestration/evidence/:
 *  - F-07 (F-05-F-07/): the iodine value map from the fatty-acid profile. Hand-computed olive oil of the opened source:
 *    69 oleic x 0.860 + 12.3 linoleic x 1.732 + 0.6 linolenic x 2.616 + 1.9 palmitoleic x 0.950 + 0 ricinoleic = 59.34 + 21.3036 + 1.5696 + 1.805 = 84.0182, shown as 84.02.
 *  - N-09 (E-13-N-09-M-05/): the methanol rule is the CosIng 5 % limit with its source, PASS on the demo ethanol (no methanol).
 *  - E-13 (E-13-N-09-M-05/): a family the guidance does not name (sunscreen) gets the stricter candidate (5B, other candidate 5A) as an inferred hint.
 */
test.beforeAll(() => {
  seedFormulationDemo();
  execSync('php artisan db:seed --class=IfraCategoryDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

async function openFormula(page: Page, code: string): Promise<void> {
  await page.goto(`/formulas?search=${code}`);
  await page.getByText(code, { exact: true }).first().click();
  await expect(page).toHaveURL(/\/versions\/1\/edit/);
}

async function hideFloating(page: Page, keep: string): Promise<void> {
  await page.evaluate((selector) => {
    for (const el of document.querySelectorAll<HTMLElement>('body *')) {
      const position = getComputedStyle(el).position;
      if ((position === 'fixed' || position === 'sticky') && !el.querySelector(selector) && !el.closest('aside')) {
        el.style.visibility = 'hidden';
      }
    }
  }, keep);
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('F-07 iodine value map', async ({ page }) => {
        await page.goto('/calculators/saponification');
        await expect(page.getByRole('heading', { level: 1, name: 'التصبن' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        const block = page.getByTestId('soap-properties');
        await pickOption(page, block.getByRole('combobox', { name: 'مصدر خريطة الخواص' }), 'رقم اليود من التركيب الدهني');
        await expect(block.getByTestId('soap-map-self-reviewed')).toBeVisible();
        await expect(block.getByTestId('soap-map-terms')).toContainText('الأوليك × 0.860 + اللينوليك × 1.732 + اللينولينيك × 2.616 + البالمتوليك × 0.950 + الريسينوليك × 0.816');
        await expect(block.getByTestId('soap-not-mapped')).toContainText('مؤشر INS');

        await page.getByLabel('كتلة الزيت 1', { exact: true }).fill('1000');
        const acids: Record<string, string> = { الأوليك: '69', اللينوليك: '12.3', اللينولينيك: '0.6', البالمتوليك: '1.9', الريسينوليك: '0' };
        for (const [acid, value] of Object.entries(acids)) {
          await block.getByLabel(`${acid} في الزيت 1`, { exact: true }).fill(value);
        }
        await expect(block.getByTestId('soap-properties-missing')).toBeVisible();
        await pickRecord(page, block.getByRole('combobox', { name: /مصدر التركيب الدهني للزيت 1/ }), DEMO_SOURCE);
        await pickOption(page, block.getByRole('combobox', { name: /ثقة التركيب الدهني للزيت 1/ }), CONFIDENCE_TDS);
        await expect(block.locator('[data-indicator="iodine"]')).toContainText('84.02');
        await settle(page);
        await expectRtlAndFits(page);
        await hideFloating(page, '[data-testid="soap-properties"]');
        await block.screenshot({ path: `orchestration/evidence/F-05-F-07/f07-iodine-map-${theme}-${device}.png` });
      });

      test('N-09 methanol rule and E-13 inferred IFRA hint', async ({ page }) => {
        await openFormula(page, 'CMPL-FRAGRANCE');
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        const methanol = page.getByTestId('compliance-card').getByTestId('ruleset-methanol-fragrance-0.2.0');
        await expect(methanol.locator('[data-rule-result="methanol-cosing-annex-iii-52"]')).toHaveAttribute('data-status', 'PASS');
        await expectRtlAndFits(page);
        await methanol.scrollIntoViewIfNeeded();
        await hideFloating(page, '[data-testid="ruleset-methanol-fragrance-0.2.0"]');
        await methanol.screenshot({ path: `orchestration/evidence/E-13-N-09-M-05/n09-methanol-rule-${theme}-${device}.png` });

        await openFormula(page, 'L09-SUNSCREEN');
        await expect(page.getByTestId('ifra-block')).toBeVisible();
        await expect(page.getByTestId('ifra-suggestion')).toHaveAttribute('data-basis', 'inferred');
        await expectRtlAndFits(page);
        await page.getByTestId('ifra-block').scrollIntoViewIfNeeded();
        await hideFloating(page, '[data-testid="ifra-block"]');
        await page.getByTestId('ifra-block').screenshot({ path: `orchestration/evidence/E-13-N-09-M-05/e13-ifra-hint-sunscreen-${theme}-${device}.png` });
      });
    });
  }
}
