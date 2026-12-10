import { _electron as electron, expect, test, type ElectronApplication, type Page } from '@playwright/test';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync } from 'node:fs';
import { createServer, type Server } from 'node:http';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const evidence = join(root, '../../orchestration/evidence/V-06');
mkdirSync(evidence, { recursive: true });

const payload = Buffer.from('fixture-installer-bytes-for-v-06');
const sha512 = (b: Buffer): string => createHash('sha512').update(b).digest('hex');

let server: Server;
let base = '';
let served: Buffer = payload;
const hits: string[] = [];

test.beforeAll(async () => {
  server = createServer((req, res) => {
    hits.push(req.url ?? '');
    if (req.url === '/feed/stable.json') {
      res.setHeader('content-type', 'application/json');
      res.end(JSON.stringify({ version: '0.2.0', channel: 'stable', releasedAt: '2026-12-01T00:00:00Z', minSupportedVersion: '0.1.0', files: [{ url: `${base}/files/app-0.2.0.bin`, sha512: sha512(payload), size: payload.length }] }));
    } else if (req.url === '/files/app-0.2.0.bin') {
      res.end(served);
    } else {
      res.statusCode = 404;
      res.end();
    }
  });
  await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
  base = `http://127.0.0.1:${(server.address() as { port: number }).port}`;
});
test.afterAll(() => server.close());

async function launch(dataDir: string, updateConfig?: object): Promise<{ app: ElectronApplication; page: Page }> {
  const env = { ...process.env, NODE_OPTIONS: '', FL_DESKTOP_DATA_DIR: dataDir } as Record<string, string>;
  if (updateConfig) {
    env.FL_UPDATE_CONFIG = JSON.stringify(updateConfig);
  }
  const app = await electron.launch({ executablePath: join(root, 'node_modules/electron/dist/electron'), args: ['--no-sandbox', '--disable-gpu', join(root, 'dist/main.cjs')], env });
  const page = await app.firstWindow();
  await page.waitForSelector('[data-testid="offline-badge"]');
  await page.getByText('التحديثات', { exact: true }).first().click();
  await page.waitForSelector('[data-testid="updates-panel"]');
  return { app, page };
}

const shot = (page: Page, name: string) => page.screenshot({ path: join(evidence, `${name}.png`) });

test.describe.serial('V-06 updates panel', () => {
  test('default config: the channel is on but nothing can be checked until the user allows the network, the panel is Arabic RTL', async () => {
    const { app, page } = await launch(mkdtempSync(join(tmpdir(), 'fl-upd-a-')));
    try {
      await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
      await expect(page.getByTestId('updates-disabled')).toHaveCount(0);
      await expect(page.getByTestId('updates-check')).toBeDisabled();
      await expect(page.getByTestId('updates-phase')).toContainText('لم يتم الفحص');
      await expect(page.getByTestId('updates-panel')).toContainText('0.1.0');
      await shot(page, '01-updates-disabled-rtl');
      expect(hits).toEqual([]);
    } finally {
      await app.close();
    }
  });

  test('with a localhost feed: no request before the user allows the network; check, download + verify, no installer to install with', async () => {
    const dataDir = mkdtempSync(join(tmpdir(), 'fl-upd-b-'));
    const { app, page } = await launch(dataDir, { enabled: true, channel: 'stable', feedUrl: `${base}/feed`, intervalSeconds: null });
    try {
      await expect(page.getByTestId('updates-check')).toBeDisabled();
      expect(hits).toEqual([]);
      await page.getByRole('switch').click();
      await expect(page.getByTestId('updates-check')).toBeEnabled();
      await page.getByTestId('updates-check').click();
      await expect(page.getByTestId('updates-phase')).toContainText('فيه نسخة جديدة');
      await expect(page.getByTestId('updates-panel')).toContainText('0.2.0');
      await shot(page, '02-updates-available-rtl');
      await page.getByTestId('updates-stage').click();
      await expect(page.getByTestId('updates-phase')).toContainText('تم التنزيل والتحقق');
      await expect(page.getByTestId('updates-no-installer')).toBeVisible();
      await expect(page.getByTestId('updates-install')).toBeDisabled();
      expect(readFileSync(join(dataDir, 'updates', '0.2.0', 'app-0.2.0.bin'))).toEqual(payload);
      await shot(page, '03-updates-staged-no-installer');
    } finally {
      await app.close();
    }
    // the last check time survives a restart
    const again = await launch(dataDir, { enabled: true, channel: 'stable', feedUrl: `${base}/feed`, intervalSeconds: null });
    try {
      await expect(again.page.getByTestId('updates-panel')).not.toContainText('لم يتم بعد');
    } finally {
      await again.app.close();
    }
  });

  test('a tampered file is refused and nothing is written to the staging folder', async () => {
    served = Buffer.from('fixture-installer-bytes-for-v-06'.replace('fixture', 'tampere'));
    const dataDir = mkdtempSync(join(tmpdir(), 'fl-upd-c-'));
    const { app, page } = await launch(dataDir, { enabled: true, channel: 'stable', feedUrl: `${base}/feed`, intervalSeconds: null });
    try {
      await page.getByRole('switch').click();
      await page.getByTestId('updates-check').click();
      await expect(page.getByTestId('updates-phase')).toContainText('فيه نسخة جديدة');
      await page.getByTestId('updates-stage').click();
      await expect(page.getByTestId('updates-error')).toContainText('بصمة الملف');
      expect(existsSync(join(dataDir, 'updates', '0.2.0'))).toBe(false);
      await shot(page, '04-updates-hash-mismatch');
    } finally {
      served = payload;
      await app.close();
    }
  });

  test('a non-https remote feed is refused without a request', async () => {
    const { app, page } = await launch(mkdtempSync(join(tmpdir(), 'fl-upd-d-')), { enabled: true, channel: 'stable', feedUrl: 'http://updates.example.test/feed', intervalSeconds: null });
    try {
      await page.getByRole('switch').click();
      await page.getByTestId('updates-check').click();
      await expect(page.getByTestId('updates-error')).toContainText('https');
    } finally {
      await app.close();
    }
  });
});
