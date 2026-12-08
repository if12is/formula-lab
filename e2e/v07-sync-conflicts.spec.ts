import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';

/**
 * V-07: the desktop sync conflicts screen. The conflicts are raised through the real push pipeline (SyncConflictDemoSeeder, FICTIONAL SYNC-DEMO-* data).
 * The spec only decides conflicts it created itself (SYNC-X-<tag>-*, a fresh tag per run), so the shared SYNC-DEMO-* rows stay as other runs and the
 * screenshots expect them. Saves review screenshots (Arabic RTL, light and dark, desktop and a 390px phone) to orchestration/evidence/V-07/.
 */
const OUT = 'orchestration/evidence/V-07';
const tag = stamp();

function seed(extra?: string): void {
  for (let attempt = 1; ; attempt++) {
    try {
      execSync('php artisan db:seed --class=SyncConflictDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe', env: { ...process.env, ...(extra === undefined ? {} : { SYNC_DEMO_EXTRA: extra }) } });
      return;
    } catch (error) {
      if (attempt === 4) {
        throw error;
      }
    }
  }
}

test.beforeAll(() => seed(tag));

async function openRow(page: Page, text: string | RegExp): Promise<void> {
  await page.getByText(text).first().click();
  await expect(page.getByTestId('sync-panel')).toBeVisible();
}

test('the list shows the open and the decided conflicts, and its filters live in the URL', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/sync/conflicts');
  await expect(page.getByTestId('sync-conflicts')).toBeVisible();
  await expect(page.getByText('SYNC-DEMO-DUP').first()).toBeVisible();
  await expect(page.getByText('SYNC-DEMO-DONE').first()).toBeVisible();

  await page.goto('/sync/conflicts?state=resolved&search=SYNC-DEMO-DONE');
  await expect(page.getByText('SYNC-DEMO-DONE').first()).toBeVisible();
  await expect(page.getByText('SYNC-DEMO-DUP')).toHaveCount(0);
  await expect(page).toHaveURL(/state=resolved/);

  await page.goto('/sync/conflicts?state=open&search=SYNC-DEMO-EDIT');
  await expect(page.getByText('SYNC-DEMO-EDIT').first()).toBeVisible();
  await expect(page.getByText('SYNC-DEMO-DONE')).toHaveCount(0);
});

test('the drawer shows the device and the server side by side with the differing columns marked, and nothing is decided without a reason', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/sync/conflicts?search=SYNC-DEMO-EDIT');
  await openRow(page, 'SYNC-DEMO-EDIT');
  const panel = page.getByTestId('sync-panel');
  await expect(panel).toContainText('Name typed on the device');
  await expect(panel).toContainText('Server name after the change');
  await expect(panel.locator('[data-changed="true"]').first()).toBeVisible();

  const submit = page.getByTestId('sync-submit');
  await expect(submit).toBeDisabled();
  await page.getByTestId('sync-reason').fill('x');
  await expect(submit).toBeEnabled();
  await page.getByTestId('sync-reason').fill('   ');
  await expect(submit).toBeDisabled();
});

test('keeping the server changes no data and the decision is shown with its reason, who and when', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto(`/sync/conflicts?search=SYNC-X-${tag}-K`);
  await openRow(page, `SYNC-X-${tag}-K`);
  await page.getByTestId('sync-reason').fill('The server formula is right');
  await page.getByTestId('sync-submit').click();
  await expect(page.getByText('اتسجل قرارك').first()).toBeVisible();

  await page.goto(`/sync/conflicts?search=SYNC-X-${tag}-K`);
  await openRow(page, `SYNC-X-${tag}-K`);
  await expect(page.getByTestId('sync-decision')).toContainText('The server formula is right');
  await expect(page.getByTestId('sync-submit')).toHaveCount(0);
  await page.goto(`/formulas?search=SYNC-X-${tag}-K`);
  await expect(page.getByText(`Server SYNC-X-${tag}-K`).first()).toBeVisible();
});

test('a merge by hand writes the values the person typed through the formula service', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto(`/sync/conflicts?search=SYNC-X-${tag}-M`);
  await openRow(page, `SYNC-X-${tag}-M`);
  await page.getByTestId('sync-decision-choice').getByText('دمج يدوي').click();
  await expect(page.getByTestId('sync-merge')).toBeVisible();
  await page.getByTestId('sync-merge-code').fill(`SYNC-X-${tag}-MERGED`);
  await page.getByTestId('sync-merge-name').fill(`Merged by hand ${tag}`);
  await page.getByTestId('sync-reason').fill('Renamed so both formulas can live side by side');
  await page.getByTestId('sync-submit').click();
  await expect(page.getByText('اتسجل قرارك').first()).toBeVisible();

  await page.goto(`/formulas?search=SYNC-X-${tag}-MERGED`);
  await expect(page.getByText(`Merged by hand ${tag}`).first()).toBeVisible();
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        await page.goto('/sync/conflicts');
        await expect(page.getByTestId('sync-conflicts')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await settle(page);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expectNoHorizontalScroll(page);
        await page.screenshot({ path: `${OUT}/conflicts-list-${theme}-${device}.png`, fullPage: true });

        await openRow(page, 'SYNC-DEMO-EDIT');
        await settle(page);
        await page.screenshot({ path: `${OUT}/conflicts-drawer-${theme}-${device}.png` });

        await page.keyboard.press('Escape');
        await page.goto('/sync/conflicts?search=SYNC-DEMO-DONE');
        await openRow(page, 'SYNC-DEMO-DONE');
        await settle(page);
        await page.screenshot({ path: `${OUT}/conflicts-decided-${theme}-${device}.png` });
      });
    });
  }
}
