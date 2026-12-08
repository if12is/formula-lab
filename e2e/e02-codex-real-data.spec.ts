import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * E-02 (real data): the Codex tab and the soap-vs-Codex conflict report with the REAL rows of ALINORM 99/17 (database/data/codex-alinorm-99-17.csv) and the
 * real soapformulator.com records. Importing the real file marks the SYNTHETIC demo Codex rows of the other specs as removed, so this spec runs only on
 * request, in a run of its own on a disposable database: `E2E_REAL_CODEX=1 E2E_DATABASE=<x>_e2e E2E_PORT=<p> pnpm e2e e02-codex-real-data.spec.ts --no-deps`.
 * The soapformulator.com import needs the open host (owner decision 4); without it the soap checks are skipped, the Codex ones still run.
 */
const OUT = 'orchestration/evidence/E-02-real/screens';

test.describe.configure({ mode: 'serial' });
test.skip(process.env.E2E_REAL_CODEX !== '1', 'imports real data over the synthetic demo rows; run on its own');

let soapImported = false;

test.beforeAll(() => {
  execSync('php artisan etl:codex --file=database/data/codex-alinorm-99-17.csv --force', { cwd: 'apps/api', stdio: 'pipe' });
  try {
    execSync('php artisan etl:soap-oils --force', { cwd: 'apps/api', stdio: 'pipe' });
    soapImported = true;
  } catch {
    soapImported = false;
  }
});

test('the Codex tab shows the real rows with page, review flag and an unreadable cell as text, never zero', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/codex?search=Arachis');
  const table = page.getByTestId('codex-table');
  await expect(table).toContainText('Arachis oil');
  await expect(table).toContainText('187');
  await expect(table).toContainText('196');
  await expect(table).toContainText('pdf p.43');
  await expect(table).toContainText('محتاج مراجعة');
  await expect(table).not.toContainText('Synthetic demo');

  await page.goto('/reference-data/codex?range=without&search=Palm%20olein');
  await expect(page.getByTestId('codex-table')).toContainText('3.5-.5.0');
});

test('the licence register quotes the FAO terms that were read', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/licences?search=Codex');
  const table = page.getByTestId('licences-table');
  await expect(table).toContainText('FAO');
  await expect(table).toContainText('non-commercial');
});

test('the conflict report compares real soap records with the real Codex rows', async ({ page }) => {
  test.skip(!soapImported, 'soapformulator.com was not reachable from this run');
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/soap?search=Arachis');
  await expect(page.getByTestId('soap-codex-empty')).toHaveCount(0);
  await expect(page.getByTestId('soap-table')).toContainText('Arachis');
  await expect(page.getByTestId('soap-count-conflict')).toHaveText('0');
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

        await page.goto('/reference-data/codex?search=Lard');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('codex-table')).toBeVisible();
        await shot('codex');

        if (soapImported) {
          await page.goto('/reference-data/soap?codex=partial');
          await expect(page.getByTestId('soap-codex-report')).toBeVisible();
          await shot('soap-partial');
        }

        await page.goto('/reference-data/licences?search=Codex');
        await expect(page.getByTestId('licences-table')).toBeVisible();
        await shot('licence');
      });
    });
  }
}
