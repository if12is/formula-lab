import { _electron as electron, expect, test, type ElectronApplication, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '../..');
const evidence = join(root, '../../orchestration/evidence/S-09-D-08');
mkdirSync(evidence, { recursive: true });

const workDir = mkdtempSync(join(tmpdir(), 'fl-desktop-e2e-'));
const dataDir = join(workDir, 'data');
const snapshotPath = join(workDir, 'snapshot.json');
const batchPath = join(workDir, 'batch.json');
const resultsPath = join(workDir, 'results.json');
const licensePath = join(root, 'tests/fixtures/license/long.lic');
const publicKey = readFileSync(join(root, 'tests/fixtures/license/public-key.txt'), 'utf8').trim();

const MAT_A = '00000000-0000-4000-8000-000000000020';

test.beforeAll(() => {
  execFileSync(process.execPath, ['--experimental-transform-types', '--no-warnings', '--import', join(root, '../../packages/engine/scripts/node-ts/register.mjs'), join(root, 'scripts/make-demo-snapshot.ts'), snapshotPath], { cwd: root });
});

async function launch(): Promise<{ app: ElectronApplication; page: Page; requests: string[] }> {
  const app = await electron.launch({
    executablePath: join(root, 'node_modules/electron/dist/electron'),
    args: ['--no-sandbox', '--disable-gpu', join(root, 'dist/main.cjs')],
    env: { ...process.env, NODE_OPTIONS: '', FL_DESKTOP_DATA_DIR: dataDir, FL_LICENSE_PUBLIC_KEY: publicKey } as Record<string, string>,
  });
  const page = await app.firstWindow();
  const requests: string[] = [];
  page.on('request', (r) => requests.push(r.url()));
  await page.waitForSelector('[data-testid="offline-badge"]');
  return { app, page, requests };
}

/** Stubs the native open/save dialog in the main process: the "user" picks this file. */
async function pick(app: ElectronApplication, kind: 'open' | 'save', path: string): Promise<void> {
  await app.evaluate(({ dialog }, { kind: k, path: p }) => {
    if (k === 'open') {
      dialog.showOpenDialog = (async () => ({ canceled: false, filePaths: [p] })) as typeof dialog.showOpenDialog;
    } else {
      dialog.showSaveDialog = (async () => ({ canceled: false, filePath: p })) as typeof dialog.showSaveDialog;
    }
  }, { kind, path });
}

const shot = (page: Page, name: string) => page.screenshot({ path: join(evidence, `${name}.png`) });

test.describe.serial('S-09 Electron offline app', () => {
  test('first run: Arabic RTL shell, offline badge, nothing pulled yet, no node in the renderer', async () => {
    const { app, page, requests } = await launch();
    try {
      await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
      await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
      await expect(page.getByTestId('offline-badge')).toContainText('بدون إنترنت');
      await expect(page.getByTestId('license-status')).toContainText('مفيش ترخيص');
      await expect(page.getByTestId('stat-formulas')).toContainText('0');
      expect(await page.evaluate(() => typeof (globalThis as { process?: unknown }).process)).toBe('undefined');
      expect(await page.evaluate(() => typeof (globalThis as { require?: unknown }).require)).toBe('undefined');
      expect(await page.evaluate(() => Object.keys((window as unknown as { fl: object }).fl))).toEqual(['channels', 'call', 'subscribe']);
      await shot(page, '01-overview-empty-light-desktop');
      expect(requests.every((u) => u.startsWith('file://'))).toBe(true);
    } finally {
      await app.close();
    }
  });

  test('the app makes no network request, even when the page tries (the main process cancels everything that is not a local file)', async () => {
    const { app, page } = await launch();
    try {
      const outcome = await page.evaluate(async () => {
        try {
          await fetch('https://example.com/');
          return 'reached';
        } catch {
          return 'blocked';
        }
      });
      expect(outcome).toBe('blocked');
      const img = await page.evaluate(() => new Promise<string>((resolve) => {
        const i = new Image();
        i.onload = () => resolve('loaded');
        i.onerror = () => resolve('blocked');
        i.src = 'https://example.com/x.png';
      }));
      expect(img).toBe('blocked');
    } finally {
      await app.close();
    }
  });

  test('pull a snapshot file, install the signed license, cost a formula, weigh a batch, create a formula offline', async () => {
    const { app, page } = await launch();
    try {
      await pick(app, 'open', snapshotPath);
      await page.getByTestId('pull').click();
      await expect(page.getByTestId('stat-formulas')).toContainText('1');
      await expect(page.getByTestId('stat-materials')).toContainText('3');
      await expect(page.getByTestId('stat-prices')).toContainText('3');

      await pick(app, 'open', licensePath);
      await page.getByTestId('install-license').click();
      await expect(page.getByTestId('license-status')).toContainText('ساري');
      await shot(page, '02-overview-pulled-license-valid-light-desktop');

      // formulas list with filters kept in the URL
      await page.getByRole('link', { name: 'التركيبات' }).first().click();
      await expect(page.getByTestId('formulas-table')).toContainText('F-001');
      await page.getByPlaceholder('بحث').fill('zzz');
      await expect(page.getByTestId('formulas-table')).not.toContainText('F-001');
      expect(page.url()).toContain('search=zzz');
      await shot(page, '03-formulas-filtered-empty-light-desktop');
      await page.getByTestId('clear-filters').click();
      await expect(page.getByTestId('formulas-table')).toContainText('F-001');
      expect(page.url()).not.toContain('search=');

      // the cost report: 0.5 x 20 + 0.3 x (1.5 x 40) + 0.2 x 0.5 = 28.1
      await page.getByTestId('formulas-table').getByText('F-001').click();
      await expect(page.getByTestId('cost-total')).toContainText('28.1');
      await expect(page.getByTestId('version-status')).toContainText('معتمدة');
      await shot(page, '04-formula-cost-report-light-desktop');

      // weighing needs a balance resolution
      await page.getByTestId('batch-kg').fill('100');
      await page.getByTestId('weigh').click();
      await expect(page.getByTestId('weighing-missing')).toBeVisible();
      await page.getByTestId('resolution-g').fill('1');
      await page.getByTestId('weigh').click();
      await expect(page.getByTestId('weighing-table')).toContainText('50000');
      await expect(page.getByTestId('weighing-table')).toContainText('30000');
      await expect(page.getByTestId('weighing-table')).toContainText('20000');
      await shot(page, '05-formula-weighing-light-desktop');

      // dark
      await page.evaluate(() => { document.documentElement.dataset.mode = 'dark'; });
      await shot(page, '06-formula-dark-desktop');
      await page.evaluate(() => { document.documentElement.dataset.mode = 'light'; });

      // a new draft version of the approved formula (the approved one stays untouched)
      await page.getByTestId('new-version').click();
      await page.getByTestId('save').click();
      await expect(page.getByText('لازم تكتب سبب التعديل').first()).toBeVisible();
      await page.getByTestId('reason').fill('تعديل تجريبي');
      // keep one line: Material A at 100 % (20 EGP/kg)
      await page.getByTestId('line-1').getByRole('button', { name: 'حذف' }).click();
      await page.getByTestId('line-1').getByRole('button', { name: 'حذف' }).click();
      await page.getByTestId('line-0').locator('input[inputmode="decimal"]').fill('100');
      await page.getByTestId('save').click();
      await expect(page.getByTestId('version-status')).toContainText('مسودة');
      await expect(page.getByTestId('cost-total')).toContainText('20');
      await shot(page, '07-formula-new-draft-version-light-desktop');

      // a refused percentage is explained, nothing is saved
      await page.getByTestId('new-version').click();
      await page.getByTestId('reason').fill('نسبة غلط');
      await page.getByTestId('line-0').locator('input[inputmode="decimal"]').fill('150');
      await page.getByTestId('save').click();
      await expect(page.getByText('النسبة لازم تكون رقم عشري').first()).toBeVisible();
    } finally {
      await app.close();
    }
  });

  test('restart: the data and the pending change survive; export the batch, answer it, resolve a conflict by choosing', async () => {
    const { app, page } = await launch();
    try {
      await expect(page.getByTestId('stat-formulas')).toContainText('1');
      await expect(page.getByTestId('license-status')).toContainText('ساري');
      const pending = Number((await page.getByTestId('stat-pending').innerText()).replace(/\D/g, ''));
      expect(pending).toBeGreaterThan(0);

      await pick(app, 'save', batchPath);
      await page.getByTestId('export').click();
      const batch = JSON.parse(readFileSync(batchPath, 'utf8')) as { items: { idempotency_key: string; table: string; record_id: string; payload: Record<string, unknown> | null }[]; device_id: string };
      expect(batch.items.length).toBe(pending);
      expect(batch.items.every((i) => /^[0-9a-f]{64}$/.test(i.idempotency_key))).toBe(true);
      expect(batch.items.map((i) => i.table).sort()).toEqual(['formula_lines', 'formula_versions']);

      // the "server" answers: the version row conflicts (changed there), the line applies
      const versionItem = batch.items.find((i) => i.table === 'formula_versions')!;
      const results = batch.items.map((i) => (i === versionItem
        ? { idempotency_key: i.idempotency_key, status: 'conflict', server_row: { ...i.payload, reason: 'changed on the server' }, server_version: 'f'.repeat(64), message: 'record changed' }
        : { idempotency_key: i.idempotency_key, status: 'applied', server_version: 'a'.repeat(64) }));
      writeFileSync(resultsPath, JSON.stringify({ results }));
      await pick(app, 'open', resultsPath);
      await page.getByTestId('import').click();
      await expect(page.getByTestId('stat-pending')).toContainText('0');
      await expect(page.getByTestId('stat-conflicts')).toContainText('1');

      await page.getByRole('link', { name: 'التعارضات' }).first().click();
      await expect(page.getByText('نسخة السيرفر').first()).toBeVisible();
      await expect(page.getByText('changed on the server').first()).toBeVisible();
      await shot(page, '08-conflicts-light-desktop');
      await page.getByTestId('keep-server').click();
      await expect(page.getByTestId('no-conflicts')).toBeVisible();
      await shot(page, '09-conflicts-resolved-light-desktop');
    } finally {
      await app.close();
    }
  });

  test('mobile width (390) and the materials list with filters', async () => {
    const { app, page } = await launch();
    try {
      await app.evaluate(({ BrowserWindow }) => { BrowserWindow.getAllWindows()[0]!.setSize(390, 844); });
      await page.goto(`${page.url().split('#')[0]}#/materials`);
      await expect(page.getByTestId('materials-table')).toContainText('Material A');
      await shot(page, '10-materials-light-mobile-390');
      await page.goto(`${page.url().split('#')[0]}#/materials?search=Material%20B`);
      await expect(page.getByTestId('materials-table')).not.toContainText('Material A');
      await expect(page.getByTestId('materials-table')).toContainText('Material B');
      expect(MAT_A).toHaveLength(36);
    } finally {
      await app.close();
    }
  });
});
