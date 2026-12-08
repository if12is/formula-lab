import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * E-08: the soapformulator.com tab of the reference-data screen (soap oils with SAP, iodine and fatty acids) and its conflict report against the Codex
 * ranges, on clearly SYNTHETIC rows (SoapOilsDemoSeeder). Saves review screenshots (Arabic RTL, light and dark, desktop and a 390px phone) to
 * orchestration/evidence/E-08/screens/.
 */
const OUT = 'orchestration/evidence/E-08/screens';

function seed(seeder: string): void {
  for (let attempt = 1; ; attempt++) {
    try {
      execSync(`php artisan db:seed --class=${seeder} --force`, { cwd: 'apps/api', stdio: 'pipe' });
      return;
    } catch (error) {
      if (attempt === 4) {
        throw error;
      }
    }
  }
}

test.beforeAll(() => {
  seed('ReferenceDataDemoSeeder');
  seed('SoapOilsDemoSeeder');
});

test('the tab shows the licence note, each record with its Codex verdict and the conflict report', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing');
  await page.getByRole('tab', { name: /soapformulator/i }).click();
  await expect(page).toHaveURL(/\/reference-data\/soap$/);
  await expect(page.getByTestId('licence-note')).toContainText('ODbL');
  const table = page.getByTestId('soap-table');
  await expect(table).toContainText('Synthetic demo oil (agrees)');
  await expect(table.getByRole('row', { name: /clashes/ })).toBeVisible();
  const report = page.getByTestId('soap-codex-report');
  await expect(report).toBeVisible();
  await expect(page.getByTestId('soap-codex-empty')).toHaveCount(0);
  await expect(page.getByTestId('soap-count-conflict')).toHaveText('1');
  await expect(page.getByTestId('soap-count-partial')).toHaveText('1');
  await expect(page.getByTestId('soap-count-consistent')).toHaveText('1');
  await expect(page.getByTestId('soap-count-no_codex')).toHaveText('1');
  await expect(page.getByTestId('soap-codex-disagreements')).toContainText('Synthetic demo oil (clashes)');
});

test('filters live in the URL and a search with no match shows the filtered-empty state', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/soap?codex=conflict&search=soap-demo');
  await expect(page.getByTestId('soap-table')).toContainText('Synthetic demo oil (clashes)');
  await expect(page.getByTestId('soap-table')).not.toContainText('Synthetic demo oil (agrees)');

  await page.goto('/reference-data/soap?category=butter&search=soap-demo');
  await expect(page.getByTestId('soap-table')).toContainText('Synthetic demo butter (partial)');
  await expect(page.getByTestId('soap-table')).not.toContainText('Synthetic demo oil (clashes)');

  await page.goto('/reference-data/soap?search=zzzz-nothing');
  await expect(page.getByTestId('soap-table')).toContainText('لا توجد نتائج تطابق هذه الفلاتر');
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };

        await page.goto('/reference-data/soap?search=soap-demo');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('soap-table')).toBeVisible();
        await shot('soap');
        await page.getByTestId('soap-codex-report').scrollIntoViewIfNeeded();
        await page.getByTestId('soap-codex-report').screenshot({ path: `${OUT}/soap-report-${theme}-${device}.png` });
        await page.getByTestId('soap-table').scrollIntoViewIfNeeded();
        await page.getByTestId('soap-table').screenshot({ path: `${OUT}/soap-table-${theme}-${device}.png` });

        await page.goto('/reference-data/soap?codex=conflict&search=soap-demo');
        await expect(page.getByTestId('soap-table')).toContainText('clashes');
        await shot('soap-conflict');
        await page.getByTestId('soap-table').screenshot({ path: `${OUT}/soap-conflict-table-${theme}-${device}.png` });

        await page.goto('/reference-data/licences?search=soapformulator');
        await expect(page.getByTestId('licences-table')).toContainText('soapformulator');
        await shot('soap-licence');
      });
    });
  }
}
