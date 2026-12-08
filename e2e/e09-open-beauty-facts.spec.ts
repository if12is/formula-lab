import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * E-09: the Open Beauty Facts tab of the reference-data screen (products sold in Egypt with their ingredients in pack order) on clearly SYNTHETIC rows
 * (ObfDemoSeeder). The real dump could not be reached, so nothing real is shown. Walks the notice, search, filters kept in the URL, the ingredient
 * position filter and the empty state, then saves review screenshots (Arabic RTL, light and dark, desktop and a 390px phone) to
 * orchestration/evidence/E-09/screens/.
 */
const OUT = 'orchestration/evidence/E-09/screens';

/** Every worker seeds; the seeder is idempotent and locked, but a failed run is tried again. */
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
  seed('ObfDemoSeeder');
});

test('the tab says it is market analysis only, shows the licence note and lists the products in pack order', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing');
  await page.getByRole('tab', { name: /Open Beauty Facts/ }).click();
  await expect(page).toHaveURL(/\/reference-data\/obf$/);
  await expect(page.getByTestId('reference-notice')).toContainText('لتحليل السوق بس، مش مصدر مطابقة');
  await expect(page.getByTestId('licence-note')).toContainText('ODbL');
  const table = page.getByTestId('obf-table');
  await expect(table).toContainText('Synthetic demo shampoo');
  const shampoo = table.getByRole('row', { name: /Synthetic demo shampoo/ });
  await expect(shampoo.getByTestId('obf-ingredients').getByRole('listitem').first()).toContainText('Aqua');
  await expect(shampoo.getByTestId('obf-ingredients').getByRole('listitem').nth(2)).toContainText('Glycerin');
  await expect(table.getByRole('row', { name: /soap with no list/ })).toContainText('مفيش قايمة مكوّنات');
});

test('search reaches the ingredients; brand, category and status filters live in the URL', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/obf?search=cetyl');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo body lotion');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo shampoo');

  await page.goto('/reference-data/obf?brand=Synthetic%20Alpha');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo hair oil');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo shampoo');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo body lotion');

  await page.goto('/reference-data/obf?category=en:synthetic-soaps');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo soap with no list');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo shampoo');
});

test('an ingredient and the position it must hold narrow the products; clearing the filters brings them back', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/obf?ingredient=Parfum&position=1');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo shampoo');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo hair oil');

  await page.goto('/reference-data/obf?ingredient=Parfum&position=3');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo hair oil');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo body lotion');
  await expect(page.getByTestId('obf-table')).not.toContainText('Synthetic demo shampoo');

  await page.goto('/reference-data/obf?ingredient=Parfum&position=5');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo shampoo');
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo body lotion');

  await page.getByRole('button', { name: /مسح/ }).first().click();
  await expect(page).toHaveURL(/\/reference-data\/obf$/);
  await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo shampoo');
});

test('a search with no match shows the filtered-empty state, not the import hint', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/obf?search=zzzz-nothing');
  await expect(page.getByTestId('obf-table')).toContainText('لا توجد نتائج تطابق هذه الفلاتر');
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

        await page.goto('/reference-data/obf');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('obf-table')).toBeVisible();
        await shot('obf');
        await page.getByTestId('obf-table').scrollIntoViewIfNeeded();
        await page.getByTestId('obf-table').screenshot({ path: `${OUT}/obf-table-${theme}-${device}.png` });

        await page.goto('/reference-data/obf?ingredient=Glycerin&position=3');
        await expect(page.getByTestId('obf-table')).toContainText('Synthetic demo body lotion');
        await shot('obf-filtered');
        await page.getByTestId('obf-table').screenshot({ path: `${OUT}/obf-filtered-table-${theme}-${device}.png` });

        await page.goto('/reference-data/licences?search=open%20beauty');
        await expect(page.getByTestId('licences-table')).toContainText('Open Beauty Facts');
        await shot('obf-licence');
      });
    });
  }
}
