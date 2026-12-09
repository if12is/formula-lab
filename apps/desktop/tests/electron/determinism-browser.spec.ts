/**
 * T-04 (browser part): the SAME corpus, bundled for the browser (dist/determinism-browser.js, no Node APIs), runs in a plain Playwright
 * Chromium page under several time zones and locales. Every digest must equal the pinned file and the Node run, so the engine hash is
 * the same on Node, in the Electron main/renderer (tests/electron-determinism.test.ts) and in a stock browser.
 * Only Chromium is installed here; Firefox and WebKit are NOT exercised (HUMAN-TODO T-04).
 */
import { chromium, expect, test } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../..');
const pinned = JSON.parse(readFileSync(join(root, '../../packages/engine/tests/determinism/corpus.hashes.json'), 'utf8')) as Record<string, string>;

interface Report { report: { corpus: Record<string, string>; calculate: { inputHash: string; outputHash: string } }; runtime: { hasProcess: boolean; locale: string; timeZone: string; userAgent: string } }

const environments = [
  { name: 'UTC / en-US', locale: 'en-US', timezoneId: 'UTC' },
  { name: 'Kiritimati (+14) / ar-EG', locale: 'ar-EG', timezoneId: 'Pacific/Kiritimati' },
  { name: 'St Johns (-3:30) / tr-TR', locale: 'tr-TR', timezoneId: 'America/St_Johns' },
  { name: 'Cairo / ar-EG', locale: 'ar-EG', timezoneId: 'Africa/Cairo' },
];

test.beforeAll(() => {
  // `pnpm build` (test:electron runs it first) produces dist/; rebuilding here would wipe the renderer the other specs need.
  expect(existsSync(join(root, 'dist/determinism-browser.js')), 'run `pnpm --filter @fl/desktop build` first').toBe(true);
});

for (const env of environments) {
  test(`browser bundle in Chromium (${env.name}) yields the pinned digests`, async () => {
    const browser = await chromium.launch();
    try {
      const context = await browser.newContext({ locale: env.locale, timezoneId: env.timezoneId });
      const page = await context.newPage();
      await page.goto(`file://${join(root, 'dist/determinism.html')}`);
      const got = (await page.evaluate(() => (window as unknown as { __DETERMINISM__: unknown }).__DETERMINISM__)) as Report;
      // the environment really changed inside the page, and there is no Node
      expect(got.runtime.hasProcess).toBe(false);
      expect(got.runtime.timeZone).toBe(env.timezoneId);
      expect(got.runtime.locale.toLowerCase().startsWith(env.locale.slice(0, 2))).toBe(true);
      for (const name of Object.keys(pinned)) {
        expect(got.report.corpus[name], name).toBe(pinned[name]);
      }
      expect(Object.keys(got.report.corpus).sort()).toEqual(Object.keys(pinned).sort());
    } finally {
      await browser.close();
    }
  });
}

test('browser calculate() hashes equal the Node ones', async () => {
  const nodeOut = JSON.parse(
    execFileSync(process.execPath, ['--experimental-transform-types', '--no-warnings', '--import', join(root, '../../packages/engine/tests/determinism/register.mjs'), join(root, '../../packages/engine/tests/determinism/run-corpus.ts')], { cwd: join(root, '../../packages/engine'), encoding: 'utf8' }),
  ) as { calculate: { inputHash: string; outputHash: string } };
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    await page.goto(`file://${join(root, 'dist/determinism.html')}`);
    const got = (await page.evaluate(() => (window as unknown as { __DETERMINISM__: unknown }).__DETERMINISM__)) as Report;
    expect(got.report.calculate).toEqual(nodeOut.calculate);
  } finally {
    await browser.close();
  }
});
