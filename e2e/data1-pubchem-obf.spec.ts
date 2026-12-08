import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * DATA-1 (E-04 + E-09 real): the PubChem tab of the reference-data screen on the importer's own snapshot of five REAL lookups read on 2026-12-08
 * (tests/fixtures/pubchem/real-2026-12-08-snapshot-5-cas.json, imported through `etl:pubchem --file`, the same path as a live run), and, when
 * DATA1_OBF_DUMP names the real Open Beauty Facts dump, the Open Beauty Facts tab on the real Egypt products. Review screenshots (Arabic RTL,
 * light and dark, desktop and a 390px phone) go to orchestration/evidence/DATA-1/.
 */
const OUT = 'orchestration/evidence/DATA-1';
const OBF_DUMP = process.env.DATA1_OBF_DUMP;

function artisan(command: string): void {
  execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe' });
}

test.beforeAll(() => {
  artisan('etl:pubchem --file=tests/fixtures/pubchem/real-2026-12-08-snapshot-5-cas.json');
  if (OBF_DUMP) {
    artisan(`etl:obf --file=${OBF_DUMP}`);
  }
});

test('the PubChem tab lists the lookups with their result, the compound page and the licence note', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing');
  await page.getByRole('tab', { name: /PubChem/ }).click();
  await expect(page).toHaveURL(/\/reference-data\/pubchem$/);
  await expect(page.getByTestId('reference-notice')).toContainText('مرجع للمقارنة');
  await expect(page.getByTestId('licence-note')).toContainText('NCBI');
  const table = page.getByTestId('pubchem-table');
  const glycerol = table.getByRole('row', { name: /56-81-5/ });
  await expect(glycerol).toContainText('Glycerol');
  await expect(glycerol).toContainText('C3H8O3');
  await expect(glycerol).toContainText('92.09');
  await expect(glycerol.getByTestId('pubchem-source-link')).toHaveAttribute('href', 'https://pubchem.ncbi.nlm.nih.gov/compound/753');
  await expect(table.getByRole('row', { name: /9004-82-4/ })).toContainText('CID 23665884');
  await expect(table.getByRole('row', { name: /68585-34-2/ })).toContainText('—');
});

test('search and the result filter live in the URL and clearing brings every row back', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/pubchem?search=C3H8O3');
  await expect(page.getByTestId('pubchem-table')).toContainText('56-81-5');
  await expect(page.getByTestId('pubchem-table')).not.toContainText('64-17-5');

  await page.goto('/reference-data/pubchem?status=not_found');
  await expect(page.getByTestId('pubchem-table')).toContainText('68585-34-2');
  await expect(page.getByTestId('pubchem-table')).not.toContainText('56-81-5');

  await page.getByRole('button', { name: /مسح/ }).first().click();
  await expect(page).toHaveURL(/\/reference-data\/pubchem$/);
  await expect(page.getByTestId('pubchem-table')).toContainText('56-81-5');
});

test('the licence register lists PubChem', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/licences?search=pubchem');
  await expect(page.getByTestId('licences-table')).toContainText('PubChem');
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

        await page.goto('/reference-data/pubchem');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('pubchem-table')).toBeVisible();
        await shot('pubchem');
        await page.getByTestId('pubchem-table').scrollIntoViewIfNeeded();
        await page.getByTestId('pubchem-table').screenshot({ path: `${OUT}/pubchem-table-${theme}-${device}.png` });

        await page.goto('/reference-data/quality');
        await expect(page.getByTestId('reference-notice')).toBeVisible();
        await shot('quality');

        if (OBF_DUMP) {
          await page.goto('/reference-data/obf');
          await expect(page.getByTestId('obf-table')).toBeVisible();
          await shot('obf-real');
          await page.getByTestId('obf-table').screenshot({ path: `${OUT}/obf-real-table-${theme}-${device}.png` });
        }
      });
    });
  }
}
