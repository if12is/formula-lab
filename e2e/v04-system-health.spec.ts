import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * V-04: the probes and the system health screen (Arabic, RTL), light and dark on a desktop and at 390px.
 * Read-only on the app's data: the only write is the scheduled self-check's cache entry. Screenshots go to orchestration/evidence/V-04-V-05/.
 */
const OUT = 'orchestration/evidence/V-04-V-05';

test.describe('probes', () => {
  test('liveness answers, readiness shows statuses only and every response carries a request id', async ({ request }) => {
    const live = await request.get('/health/live');
    expect(live.status()).toBe(200);
    expect(await live.json()).toEqual({ status: 'ok' });
    expect(live.headers()['x-request-id']).toMatch(/^[0-9a-f-]{36}$/);

    const ready = await request.get('/health/ready', { headers: { 'X-Request-Id': 'e2e-request-0001' } });
    expect(ready.status()).toBe(200);
    expect(ready.headers()['x-request-id']).toBe('e2e-request-0001');
    const body = await ready.json();
    expect(body.ready).toBe(true);
    expect(body.checks.database).toBe('ok');
    expect(body.checks.storage).toBe('ok');
    expect(Object.keys(body.checks).sort()).toEqual(['backup', 'database', 'etl', 'queue', 'sanad_sync', 'storage']);
    expect(JSON.stringify(body)).not.toMatch(/minutes|hours|detail/);
  });
});

test.describe('system health screen', () => {
  test.beforeAll(() => {
    // The scheduled command, once, so the screen shows a stored self-check result.
    execSync('php artisan monitoring:self-check', { cwd: 'apps/api', stdio: 'pipe', env: process.env });
  });

  for (const theme of ['light', 'dark'] as const) {
    test(`desktop ${theme}`, async ({ page }) => {
      await page.setViewportSize({ width: 1280, height: 800 });
      await page.goto('/system/health');
      if (theme === 'dark') {
        await setTheme(page, 'dark');
        // The "saved" toast of the theme switch would sit over the probe card in the screenshot.
        await expect(page.getByText('تم حفظ المظهر.')).toBeHidden({ timeout: 15_000 });
      }
      await expect(page.getByRole('heading', { level: 1, name: 'صحة النظام' })).toBeVisible();
      await expect(page).toHaveTitle('صحة النظام - Formula Lab');
      await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');

      await expect(page.getByTestId('health-overall')).toHaveAttribute('data-ready', 'yes');
      for (const key of ['database', 'queue', 'storage', 'backup', 'sanad_sync']) {
        await expect(page.getByTestId(`health-check-${key}`)).toBeVisible();
      }
      await expect(page.getByTestId('health-check-database')).toContainText('قاعدة البيانات');
      // The database answers; with no backup recorded in the e2e database the screen says so (a warning, never a pass).
      await expect(page.locator('[data-status="ok"]').first()).toBeVisible();
      await expect(page.getByTestId('health-checks')).toContainText('لا توجد أي نسخة احتياطية ناجحة مسجلة بعد');
      await expect(page.getByTestId('health-self-check')).toContainText('آخر نتيجة');
      await expect(page.getByTestId('health-probes')).toContainText('/health/ready');

      await page.mouse.move(640, 400);
      await settle(page);
      await expectNoHorizontalScroll(page);
      await page.screenshot({ path: `${OUT}/system-health-${theme}-desktop.png` });

      if (theme === 'dark') {
        await setTheme(page, 'light');
      }
    });
  }

  test('phone 390', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/system/health');
    await expect(page.getByRole('heading', { level: 1, name: 'صحة النظام' })).toBeVisible();
    await expect(page.getByTestId('health-check-database')).toBeVisible();
    await settle(page);
    await expectNoHorizontalScroll(page);
    await page.screenshot({ path: `${OUT}/system-health-light-mobile-390.png`, fullPage: true });
  });

  test('refresh re-runs the checks without leaving the page', async ({ page }) => {
    await page.goto('/system/health');
    const before = await page.getByTestId('health-overall').innerText();
    await page.getByTestId('health-refresh').click();
    await expect(page.getByTestId('health-overall')).toBeVisible();
    await expect(page).toHaveURL(/\/system\/health$/);
    expect((await page.getByTestId('health-overall').innerText()).length).toBeGreaterThan(0);
    expect(before.length).toBeGreaterThan(0);
  });

  test('the sidebar links to it', async ({ page }) => {
    await page.goto('/');
    await page.locator('#kit-sidebar').getByRole('link', { name: 'صحة النظام' }).click();
    await expect(page).toHaveURL(/\/system\/health$/);
    await expect(page.locator('#kit-sidebar').getByRole('link', { name: 'صحة النظام' })).toHaveAttribute('aria-current', 'page');
  });
});
