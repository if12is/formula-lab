import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * E-02 / E-05 / E-11 / E-12 / V-03: the new tabs of the reference-data screen (Codex ranges, DID list, import quality reports, run history, licence
 * register) on clearly SYNTHETIC rows (ReferenceDataExtensionsDemoSeeder). The real Codex and DID sources could not be opened, so nothing real is shown.
 * Walks filters kept in the URL, the quality drawer and the register export, then saves review screenshots (Arabic RTL, light and dark, desktop and a
 * 390px phone) to orchestration/evidence/E-02-E-05-E-11-E-12-V-03/screens/.
 */
const OUT = 'orchestration/evidence/E-02-E-05-E-11-E-12-V-03/screens';

/** Every worker seeds; the seeders are idempotent, but two running at the same moment can collide, so a failed run is tried again. */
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

test('the tabs of the screen include the new ones and switch without losing the page', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing');
  for (const [tab, testId] of [['زيوت Codex', 'codex-table'], ['قايمة DID', 'did-table'], ['جودة الاستيراد', 'quality-table'], ['سجل التشغيل', 'runs-table'], ['التراخيص', 'licences-table']] as const) {
    await page.getByRole('tab', { name: new RegExp(tab) }).click();
    await expect(page.getByTestId(testId)).toBeVisible();
  }
});

test('Codex: a missing range is a dash, never zero; review flag and source page are shown; filters live in the URL', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/codex?search=Synthetic%20demo%20oil');
  const table = page.getByTestId('codex-table');
  await expect(table).toContainText('Synthetic demo oil');
  await expect(table).toContainText('100');
  await expect(table).toContainText('110');
  await expect(table).toContainText('p. 7');
  await expect(table).toContainText('اتراجع');
  await expect(table).toContainText('محتاج مراجعة');
  await expect(table).not.toContainText('Synthetic demo fat');

  await page.goto('/reference-data/codex?range=without&search=Synthetic%20demo');
  const withoutRange = page.getByTestId('codex-table');
  await expect(withoutRange).toContainText('حمض دهني C12:0');
  await expect(withoutRange).toContainText('max: ND');
  await expect(withoutRange).not.toContainText(/(^|\s)0(\.0+)?(\s|$)/);

  await page.goto('/reference-data/codex?standard=cxs_211&search=Synthetic%20demo');
  await expect(page.getByTestId('codex-table')).toContainText('Synthetic demo fat');
  await expect(page.getByTestId('codex-table')).not.toContainText('Synthetic demo oil');
});

test('DID: parameters keep their text as written, a missing CAS is a dash', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/did?search=Synthetic%20demo%20ingredient%20one');
  const table = page.getByTestId('did-table');
  await expect(table).toContainText('SYN-DEMO-1');
  await expect(table).toContainText('12.5');
  await expect(table).toContainText('<1');
  await page.goto('/reference-data/did?cas=without&search=Synthetic%20demo');
  await expect(page.getByTestId('did-table')).toContainText('SYN-DEMO-2');
  await expect(page.getByTestId('did-table')).not.toContainText('SYN-DEMO-1');
});

test('quality: the report drawer lists conflicts, empty fields and gaps; the attention filter narrows the list', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/quality?dataset=did_list&attention=yes');
  const table = page.getByTestId('quality-table');
  await expect(table).toContainText('قايمة DID 2023 الجزء A');
  await table.getByTestId('open-row').first().click();
  const drawer = page.getByTestId('quality-drawer');
  await expect(drawer).toBeVisible();
  await expect(page.getByTestId('quality-conflicts')).toContainText('50-00-0 (SYN-DEMO-1)');
  await expect(page.getByTestId('quality-conflicts')).toContainText('CosIng Annex II #1');
  await expect(page.getByTestId('quality-nulls')).toContainText('cas_raw');
  await expect(page.getByTestId('quality-gaps')).toContainText('without_cas');
});

test('runs: the schedule is shown, failed and skipped runs are not shown as successes, filters work', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/runs');
  await expect(page.getByTestId('schedule-etl:cosing')).toContainText('كل أسبوع يوم الأحد');
  await expect(page.getByTestId('schedule-etl:prices')).toContainText('كل يوم');
  await page.goto('/reference-data/runs?status=failed');
  const failed = page.getByTestId('runs-table');
  await expect(failed).toContainText('SYNTHETIC DEMO: Sanad did not answer');
  await expect(failed.getByTestId('run-status-succeeded')).toHaveCount(0);
  await page.goto('/reference-data/runs?status=skipped');
  await expect(page.getByTestId('runs-table')).toContainText('تشغيلة تانية من نفس المهمة كانت ماسكة القفل');
});

test('licences: every dataset and the planned ODbL sources are listed; unread licences are flagged; the export downloads', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/licences');
  const table = page.getByTestId('licences-table');
  await expect(table).toContainText('CosIng');
  await expect(table).toContainText('Open Beauty Facts');
  await expect(table).toContainText('ماتقراش');

  await page.goto('/reference-data/licences?share_alike=yes');
  await expect(page.getByTestId('licences-table')).toContainText('ODbL');
  await expect(page.getByTestId('licences-table')).not.toContainText('CosIng');

  for (const format of ['csv', 'md', 'json']) {
    await expect(page.getByTestId(`export-${format}`)).toBeVisible();
  }
  const csv = await page.request.get('/reference-data/licences/export/csv');
  expect(csv.status()).toBe(200);
  expect(await csv.text()).toContain('obf_products');
  const download = page.waitForEvent('download');
  await page.getByTestId('export-csv').click();
  expect((await download).suggestedFilename()).toBe('licence-register.csv');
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

        await page.goto('/reference-data/codex?search=Synthetic%20demo');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('codex-table')).toBeVisible();
        await shot('codex');

        await page.goto('/reference-data/did?search=Synthetic%20demo');
        await expect(page.getByTestId('did-table')).toBeVisible();
        await shot('did');

        await page.goto('/reference-data/quality?dataset=did_list&attention=yes');
        await expect(page.getByTestId('quality-table')).toBeVisible();
        await shot('quality');
        await page.getByTestId('quality-table').getByTestId('open-row').first().click();
        await expect(page.getByTestId('quality-drawer')).toBeVisible();
        await shot('quality-drawer');

        await page.goto('/reference-data/runs');
        await expect(page.getByTestId('runs-table')).toBeVisible();
        await shot('runs');

        await page.goto('/reference-data/licences');
        await expect(page.getByTestId('licences-table')).toBeVisible();
        await shot('licences');
      });
    });
  }
}
