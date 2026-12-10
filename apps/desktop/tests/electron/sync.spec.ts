import { _electron as electron, expect, test, type ElectronApplication, type Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { DatabaseSync } from 'node:sqlite';
import { mkdirSync, mkdtempSync, readFileSync } from 'node:fs';
import { createServer, type IncomingMessage, type Server } from 'node:http';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

/**
 * V-07 in the real Electron app: the server sync (manual button + automatic timer) against a stub server on 127.0.0.1 that speaks the contract of
 * plan/02-specs/desktop-offline.md (no PHP here: the real endpoints are covered by PHPUnit). Nothing leaves the machine.
 */
const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const evidence = join(root, '../../orchestration/evidence/V-07-desktop');
mkdirSync(evidence, { recursive: true });

const workDir = mkdtempSync(join(tmpdir(), 'fl-desktop-sync-'));
const dataDir = join(workDir, 'data');
const snapshotPath = join(workDir, 'snapshot.json');
const licensePath = join(root, 'tests/fixtures/license/long.lic');
const publicKey = readFileSync(join(root, 'tests/fixtures/license/public-key.txt'), 'utf8').trim();

interface Hit { method: string; url: string; authorization: string | undefined; device: string | undefined }
const hits: Hit[] = [];
let server: Server;
let base = '';
/** What the stub does with a push: 'conflict' answers the formula version as changed on the server, 'applied' accepts everything. */
let pushMode: 'conflict' | 'applied' = 'conflict';
/** The stub server's clock: this machine's real time, in the exact shape the real server sends. */
const serverTime = (): string => new Date().toISOString().replace(/\.\d{3}Z$/, 'Z');

const readBody = (req: IncomingMessage): Promise<string> => new Promise((resolve) => {
  let data = '';
  req.on('data', (c: Buffer) => { data += c.toString(); });
  req.on('end', () => resolve(data));
});

test.beforeAll(async () => {
  execFileSync(process.execPath, ['--experimental-transform-types', '--no-warnings', '--import', join(root, '../../packages/engine/scripts/node-ts/register.mjs'), join(root, 'scripts/make-demo-snapshot.ts'), snapshotPath], { cwd: root });
  server = createServer((req, res) => {
    void readBody(req).then((body) => {
      hits.push({ method: req.method ?? '', url: req.url ?? '', authorization: req.headers.authorization, device: req.headers['x-device-id'] as string | undefined });
      res.setHeader('content-type', 'application/json');
      if (req.url?.startsWith('/api/sync/push')) {
        const batch = JSON.parse(body) as { items: { idempotency_key: string; table: string; payload: Record<string, unknown> | null }[] };
        res.end(JSON.stringify({
          server_time: serverTime(),
          results: batch.items.map((i) => (pushMode === 'conflict' && i.table === 'formula_versions'
            ? { idempotency_key: i.idempotency_key, status: 'conflict', server_row: { ...i.payload, reason: 'changed on the server' }, server_version: 'f'.repeat(64), message: 'record changed' }
            : { idempotency_key: i.idempotency_key, status: 'applied', server_version: 'a'.repeat(64) })),
        }));
      } else if (req.url?.startsWith('/api/sync/pull')) {
        const since = Number(new URL(req.url, base).searchParams.get('since'));
        res.end(JSON.stringify({ since, cursor: since, has_more: false, schema_version: 1, changes: [], resolutions: [], server_time: serverTime() }));
      } else {
        res.statusCode = 404;
        res.end('{}');
      }
    });
  });
  await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
  base = `http://127.0.0.1:${(server.address() as { port: number }).port}`;
});
test.afterAll(() => server.close());

async function launch(syncConfig: object): Promise<{ app: ElectronApplication; page: Page }> {
  const app = await electron.launch({
    executablePath: join(root, 'node_modules/electron/dist/electron'),
    args: ['--no-sandbox', '--disable-gpu', join(root, 'dist/main.cjs')],
    env: { ...process.env, NODE_OPTIONS: '', FL_DESKTOP_DATA_DIR: dataDir, FL_LICENSE_PUBLIC_KEY: publicKey, FL_SYNC_CONFIG: JSON.stringify(syncConfig) } as Record<string, string>,
  });
  const page = await app.firstWindow();
  await page.waitForSelector('[data-testid="offline-badge"]');
  return { app, page };
}

async function pick(app: ElectronApplication, path: string): Promise<void> {
  await app.evaluate(({ dialog }, p) => { dialog.showOpenDialog = (async () => ({ canceled: false, filePaths: [p] })) as typeof dialog.showOpenDialog; }, path);
}

/** Screenshots start at the sync card, which is what the evidence is about. */
const shot = async (page: Page, name: string, target = 'sync-card') => {
  await page.getByTestId(target).scrollIntoViewIfNeeded().catch(() => undefined);
  return page.screenshot({ path: join(evidence, `${name}.png`) });
};

test.describe.serial('V-07 server sync in Electron', () => {
  test('manual: no request before the user allows the network; then a cycle sends the licence, the conflict is shown, and the person resolves it', async () => {
    const { app, page } = await launch({ serverUrl: base, autoSync: { enabled: false, intervalSeconds: null } });
    try {
      await pick(app, snapshotPath);
      await page.getByTestId('pull').click();
      await pick(app, licensePath);
      await page.getByTestId('install-license').click();
      await expect(page.getByTestId('license-status')).toContainText('ساري');

      // a pending local change: a new draft version of the approved formula
      await page.getByRole('link', { name: 'التركيبات' }).first().click();
      await page.getByTestId('formulas-table').getByText('F-001').click();
      await page.getByTestId('new-version').click();
      await page.getByTestId('reason').fill('تعديل للمزامنة');
      await page.getByTestId('line-1').getByRole('button', { name: 'حذف' }).click();
      await page.getByTestId('line-1').getByRole('button', { name: 'حذف' }).click();
      await page.getByTestId('line-0').locator('input[inputmode="decimal"]').fill('100');
      await page.getByTestId('save').click();
      await expect(page.getByTestId('version-status')).toContainText('مسودة');

      await page.getByRole('link', { name: 'نظرة عامة' }).first().click();
      await expect(page.getByTestId('sync-card')).toBeVisible();
      await expect(page.getByTestId('sync-now')).toBeDisabled(); // network not allowed at launch
      expect(hits).toEqual([]);
      await shot(page, '01-sync-card-network-off-light-desktop');

      await page.getByTestId('network-switch').getByRole('switch').click();
      await expect(page.getByTestId('sync-now')).toBeEnabled();
      expect(hits).toEqual([]); // allowing the network is not a request
      await page.getByTestId('sync-now').click();

      await expect(page.getByTestId('sync-conflicts')).toBeVisible();
      await expect(page.getByTestId('stat-conflicts')).toContainText('1');
      await expect(page.getByTestId('stat-pending')).toContainText('0');
      expect(hits.map((h) => `${h.method} ${h.url.split('?')[0]}`)).toEqual(['POST /api/sync/push', 'GET /api/sync/pull']);
      expect(hits[0]!.authorization).toMatch(/^Licence [A-Za-z0-9+/=]+$/);
      expect(hits[0]!.device).toMatch(/^[0-9a-f-]{36}$/);
      await shot(page, '02-sync-conflict-found-light-desktop');
      await page.evaluate(() => { document.documentElement.dataset.mode = 'dark'; });
      await shot(page, '03-sync-conflict-found-dark-desktop');
      await page.evaluate(() => { document.documentElement.dataset.mode = 'light'; });
      await app.evaluate(({ BrowserWindow }) => { BrowserWindow.getAllWindows()[0]!.setSize(390, 844); });
      await shot(page, '04-sync-conflict-found-light-mobile');
      await app.evaluate(({ BrowserWindow }) => { BrowserWindow.getAllWindows()[0]!.setSize(1280, 860); });

      // the conflict is shown with both sides and is only resolved by a click
      await page.getByTestId('sync-open-conflicts').click();
      await expect(page.getByText('changed on the server').first()).toBeVisible();
      await expect(page.getByTestId('conflict-1')).toBeVisible();
      await shot(page, '05-conflicts-from-sync-light-desktop');
      await page.getByTestId('keep-server').click();
      await expect(page.getByTestId('no-conflicts')).toBeVisible();
    } finally {
      await app.close();
    }
  });

  test('a server error is shown on the card in Arabic and the app keeps working', async () => {
    const { app, page } = await launch({ serverUrl: 'http://127.0.0.1:9', autoSync: { enabled: false, intervalSeconds: null } });
    try {
      await page.getByTestId('network-switch').getByRole('switch').click();
      await page.getByTestId('sync-now').click();
      await expect(page.getByTestId('sync-error')).toContainText('مش قادر أوصل للسيرفر');
      await shot(page, '06-sync-unreachable-light-desktop');
    } finally {
      await app.close();
    }
  });

  test('no server address: the card says so and the button stays off', async () => {
    const { app, page } = await launch({ serverUrl: null, autoSync: { enabled: false, intervalSeconds: null } });
    try {
      await expect(page.getByTestId('sync-not-configured')).toBeVisible();
      await page.getByTestId('network-switch').getByRole('switch').click();
      await expect(page.getByTestId('sync-now')).toBeDisabled();
    } finally {
      await app.close();
    }
  });

  test('automatic: with a timer configured nothing is requested until the network is allowed, then cycles run by themselves and the card updates', async () => {
    pushMode = 'applied';
    const before = hits.length;
    const { app, page } = await launch({ serverUrl: base, autoSync: { enabled: true, intervalSeconds: 1 } });
    try {
      await expect(page.getByTestId('sync-card')).toContainText('تلقائية');
      await page.waitForTimeout(2500);
      expect(hits.length).toBe(before); // the timer ticks, but the network is not allowed
      await page.getByTestId('network-switch').getByRole('switch').click();
      await expect.poll(() => hits.length, { timeout: 10_000 }).toBeGreaterThan(before);
      await expect(page.getByTestId('sync-card')).not.toContainText('لسه ما حصلتش');
      await shot(page, '07-sync-auto-ran-light-desktop');
    } finally {
      await app.close();
    }
  });

  test('the server time clears a licence locked by a clock set-back (U-09)', async () => {
    // The stored mark is 3 days AHEAD of this machine's clock (as if a wrong clock had pushed it forward): the licence reads as rolled back.
    // The stub reports the real time; after a successful sync that trusted time becomes the mark and the licence is valid again.
    const mark = new Date(Date.now() + 3 * 86_400_000).toISOString().replace(/\.\d{3}Z$/, 'Z');
    const db = new DatabaseSync(join(dataDir, 'formula-lab.sqlite'));
    db.prepare("INSERT INTO sync_meta (key, value) VALUES ('license_high_water', ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value").run(mark);
    db.close();
    const { app, page } = await launch({ serverUrl: base, autoSync: { enabled: false, intervalSeconds: null } });
    try {
      await expect(page.getByTestId('license-status')).toContainText('ساعة الجهاز اتأخرت');
      await shot(page, '08-license-clock-locked-light-desktop', 'license-status');
      await page.getByTestId('network-switch').getByRole('switch').click();
      await page.getByTestId('sync-now').click();
      await expect(page.getByTestId('license-status')).toContainText('ساري');
      await shot(page, '09-license-recovered-after-sync-light-desktop', 'license-status');
    } finally {
      await app.close();
    }
  });
});
