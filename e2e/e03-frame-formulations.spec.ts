import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * E-03: the UK frame formulations tab of the reference-data screen on clearly SYNTHETIC rows (ReferenceDataExtensionsDemoSeeder; the real service's
 * values are not committed because its terms forbid reproducing its data without permission). Walks the filters kept in the URL, the balance and
 * unreadable value display, the basis dash and the coverage panel, then saves review screenshots (Arabic RTL, light and dark, desktop and a 390px
 * phone) to orchestration/evidence/FU3/screens/.
 */
const OUT = 'orchestration/evidence/FU3/screens';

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
  seed('ReferenceDataExtensionsDemoSeeder');
});

test('the frame tab shows each value as stored: number with basis, balance, unreadable as printed, no basis as a dash', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing');
  await page.getByRole('tab', { name: /frame formulations/ }).click();
  const table = page.getByTestId('frame-table');
  await expect(table).toBeVisible();
  await expect(table).toContainText('Synthetic alpha class');
  await expect(table).toContainText('2.5');
  await expect(table).toContainText('to 100');
  await expect(table).toContainText('3,');
  await expect(table.getByTestId('frame-source-link').first()).toHaveAttribute('href', /example\.test/);

  await page.goto('/reference-data/frame?search=gamma');
  await expect(page.getByTestId('frame-table')).toContainText('Synthetic gamma class');
  await expect(page.getByTestId('frame-table')).not.toContainText('Synthetic alpha class');
  await expect(page.getByTestId('frame-table')).toContainText('—');
});

test('filters live in the URL: value type narrows the list', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/frame?kind=balance');
  await expect(page.getByTestId('frame-table')).toContainText('Synthetic water');
  await expect(page.getByTestId('frame-table')).not.toContainText('Synthetic alpha class');
});

test('coverage: read of listed formulations and the per-category counts are shown', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/frame');
  const coverage = page.getByTestId('frame-coverage');
  await expect(coverage).toBeVisible();
  await expect(page.getByTestId('frame-coverage-summary')).toContainText('2');
  await expect(page.getByTestId('frame-coverage-categories')).toContainText('Synthetic category B');
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        await page.goto('/reference-data/frame');
        await expect(page.getByTestId('frame-table')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await settle(page);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expectNoHorizontalScroll(page);
        await page.screenshot({ path: `${OUT}/frame-${theme}-${device}.png`, fullPage: true });
        // The app shell scrolls inside its own container, so the page shot stops at the first screen: a tall viewport lets the table and the coverage panel be captured whole as elements.
        await page.setViewportSize({ width: viewport.width, height: 4500 });
        await settle(page);
        await page.getByTestId('frame-coverage').screenshot({ path: `${OUT}/frame-coverage-${theme}-${device}.png` });
        await page.getByTestId('frame-table').screenshot({ path: `${OUT}/frame-table-${theme}-${device}.png` });
      });
    });
  }
}
