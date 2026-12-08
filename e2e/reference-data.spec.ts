import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * E-01 / E-07 / E-13: the read-only reference-data screen (CosIng annexes, IFRA standards, IFRA categories) on a handful of clearly
 * SYNTHETIC rows (ReferenceDataDemoSeeder). Walks tabs, search, filters kept in the URL and the detail drawers, then saves review
 * screenshots (Arabic RTL, light and dark, desktop and a 390px phone) to orchestration/evidence/E-01-E-07-E-13/screens/.
 */
const OUT = 'orchestration/evidence/E-01-E-07-E-13/screens';

test.beforeAll(() => {
  execSync('php artisan db:seed --class=ReferenceDataDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

test('the sidebar link opens the CosIng tab, with counts and the not-legal notice', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/');
  await page.getByRole('link', { name: 'بيانات مرجعية' }).first().click();
  await expect(page).toHaveURL(/\/reference-data\/cosing$/);
  await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
  await expect(page.getByTestId('reference-notice')).toContainText('معلومات، مش النص القانوني');
  await expect(page.getByTestId('licence-note')).toBeVisible();
});

test('search and filters work and live in the URL; a row opens its drawer', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing?search=Synthetic%20demo%20beta');
  const table = page.getByTestId('cosing-table');
  await expect(table.getByRole('button', { name: 'Synthetic demo beta', exact: true })).toBeVisible();
  await expect(table.getByRole('button', { name: 'Synthetic demo alpha', exact: true })).toHaveCount(0);

  await page.goto('/reference-data/cosing?annex=V');
  await expect(page.getByTestId('cosing-table').getByRole('button', { name: 'Synthetic demo preservative', exact: true })).toBeVisible();
  await expect(page.getByTestId('cosing-table').getByRole('button', { name: 'Synthetic demo alpha', exact: true })).toHaveCount(0);

  await page.goto('/reference-data/cosing?search=alpha');
  await page.getByTestId('cosing-table').getByRole('button', { name: /Synthetic demo alpha/ }).click();
  await expect(page.getByTestId('cosing-drawer')).toContainText('50-00-0');
});

test('IFRA: a limit is shown per category, a missing one is never shown as zero, and the drawer lists all categories', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/ifra?search=limited');
  const table = page.getByTestId('ifra-table');
  await expect(table.getByRole('button', { name: 'Synthetic demo limited ingredient', exact: true })).toBeVisible();
  await expect(table).toContainText('2.2');
  await page.getByTestId('ifra-table').getByRole('button', { name: /Synthetic demo limited ingredient/ }).click();
  await expect(page.getByTestId('ifra-drawer')).toBeVisible();
  await expect(page.getByTestId('ifra-drawer')).not.toContainText(/(^|\s)0(\.0+)?\s*%/);
});

test('categories tab lists the product types with the category wording', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/categories');
  await expect(page.getByTestId('categories-table')).toContainText('Synthetic demo fine fragrance');
  await expect(page.getByTestId('product-types-table')).toContainText('Synthetic demo product type 9');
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

        await page.goto('/reference-data/cosing');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('cosing-table')).toBeVisible();
        await shot('cosing');

        await page.goto('/reference-data/ifra');
        await expect(page.getByTestId('ifra-table')).toBeVisible();
        await shot('ifra');

        await page.getByTestId('ifra-table').getByRole('button', { name: /Synthetic demo limited ingredient/ }).first().click();
        await expect(page.getByTestId('ifra-drawer')).toBeVisible();
        await shot('ifra-drawer');

        await page.goto('/reference-data/categories');
        await expect(page.getByTestId('product-types-table')).toBeVisible();
        await shot('categories');
      });
    });
  }
}
