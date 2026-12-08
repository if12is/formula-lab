import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * SP-2 / E-06: the reported usage ranges screen (EPA CPDat, min / median / max per substance and product category) on a handful of
 * clearly SYNTHETIC rows (UsageRangeDemoSeeder), and the starting-points coverage after SP-2. Review screenshots in Arabic RTL, light and dark,
 * desktop and 390px, to orchestration/evidence/SP-2-E-03-E-06/.
 */
const OUT = 'orchestration/evidence/SP-2-E-03-E-06';

test.beforeAll(() => {
  execSync('php artisan db:seed --class=UsageRangeDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

test('the starting points header opens the usage ranges, with the not-a-limit notice and the source panel', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/starting-points');
  await page.getByTestId('open-usage-ranges').click();
  await expect(page).toHaveURL(/\/starting-points\/usage-ranges$/);
  await expect(page.getByTestId('usage-notice')).toBeVisible();
  await expect(page.getByTestId('usage-rows')).toBeVisible();
  await expect(page.getByTestId('usage-table')).toContainText('Synthetic demo salt');
});

test('search narrows the rows, the filters live in the URL and a median is shown as stored', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/starting-points/usage-ranges?search=Synthetic%20demo%20solvent');
  const table = page.getByTestId('usage-table');
  await expect(table).toContainText('Synthetic demo solvent');
  await expect(table).not.toContainText('Synthetic demo salt');
  await expect(table.getByRole('row', { name: /Synthetic demo solvent/ })).toContainText('4');
  await page.goto('/starting-points/usage-ranges?search=nothing-matches-this');
  await expect(page.getByTestId('usage-table')).not.toContainText('Synthetic demo');
});

test('coverage tab shows the SP-2 numbers', async ({ page }) => {
  await page.goto('/starting-points');
  await page.getByRole('tab', { name: /التغطية/ }).click();
  const coverage = page.getByTestId('coverage-table');
  await expect(coverage.getByRole('row', { name: /سائل أطباق/ })).toContainText('5 / 8');
  await expect(coverage.getByRole('row', { name: /شامبو/ })).toContainText('6 / 9');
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

        await page.goto('/starting-points/usage-ranges');
        await expect(page.getByTestId('usage-notice')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('usage-table')).toContainText('Synthetic demo salt');
        await shot('usage-ranges');
        await page.getByTestId('usage-table').scrollIntoViewIfNeeded();
        await page.getByText('Synthetic demo thickener').first().scrollIntoViewIfNeeded();
        await shot('usage-table');

        await page.goto('/starting-points');
        await page.getByRole('tab', { name: /التغطية/ }).click();
        await expect(page.getByTestId('coverage-table')).toBeVisible();
        await shot('coverage');

        await page.goto('/starting-points?search=cpdat');
        await expect(page.getByTestId('ranges-table')).toBeVisible();
        await shot('ranges');
      });
    });
  }
}
