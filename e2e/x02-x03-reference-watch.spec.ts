import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * X-02 / X-03: the announcement watch tab of the reference-data screen, on clearly SYNTHETIC looks (ReferenceWatchDemoSeeder: every row has synthetic = true and no
 * address): the sources card, the flagged changes nobody has read, the filters kept in the URL and the "mark as read" drawer, then review screenshots (Arabic RTL, light
 * and dark, desktop and a 390px phone) to orchestration/evidence/X-02-X-03/screens/. No real page is read by this spec.
 */
const OUT = 'orchestration/evidence/X-02-X-03/screens';

test.beforeAll(() => {
  for (let attempt = 1; ; attempt++) {
    try {
      execSync('php artisan db:seed --class=ReferenceWatchDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
      return;
    } catch (error) {
      if (attempt === 4) {
        throw error;
      }
    }
  }
});

test('the tab lists the watched sources, flags changes nobody has read and says what it does not do', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/cosing');
  await page.getByRole('tab', { name: /متابعة الإعلانات/ }).click();
  await expect(page).toHaveURL(/\/reference-data\/watch$/);

  await expect(page.getByTestId('reference-notice')).toContainText('مفيش حاجة بتتستورد أو بتتطبّق');
  await expect(page.getByTestId('watch-open-alert')).toContainText('تغيير اتعلّم');
  for (const source of ['cosing_page', 'ifra_amendments', 'wto_tbt_egypt', 'egypt_standards']) {
    await expect(page.getByTestId(`watch-source-${source}`)).toBeVisible();
  }
  // The two sources with no address say so; nothing is guessed.
  await expect(page.getByTestId('watch-source-egypt_standards')).toContainText('مفيش عنوان متظبط');
  await expect(page.getByTestId('watch-source-ifra_amendments')).toContainText('اتغيّر من آخر نظرة');
  // A look from a test file is labelled as such.
  await expect(page.getByTestId('watch-table').getByTestId('watch-synthetic').first()).toBeVisible();
  await expect(page.getByTestId('watch-table')).toContainText('تعديل جديد مذكور: 52');
});

test('filters live in the URL: by review state, by result and by source', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/watch?state=open&per=100');
  const table = page.getByTestId('watch-table');
  await expect(table.getByTestId('watch-outcome-changed').first()).toBeVisible();
  await expect(table.getByTestId('watch-outcome-unchanged')).toHaveCount(0);
  await expect(table.getByTestId('watch-outcome-first_seen')).toHaveCount(0);

  await page.goto('/reference-data/watch?outcome=unreachable&per=100');
  await expect(page.getByTestId('watch-table').getByTestId('watch-outcome-unreachable').first()).toBeVisible();
  await expect(page.getByTestId('watch-table')).toContainText('connection timed out');
  await expect(page.getByTestId('watch-table').getByTestId('watch-outcome-changed')).toHaveCount(0);

  await page.goto('/reference-data/watch?source=ifra_amendments&per=100');
  await expect(page.getByTestId('watch-table')).toContainText('التعديلات المذكورة: 49, 50, 51, 52');
  await expect(page.getByTestId('watch-table')).not.toContainText('connection timed out');
});

test('a person marks a flagged change as read: who and when are shown, and the flag goes', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/watch?source=wto_tbt_egypt&per=100');
  const open = page.getByTestId('watch-table').locator('[data-testid^="watch-review-"]');

  if ((await open.count()) > 0) {
    await open.first().click();
    await expect(page.getByTestId('watch-panel')).toContainText('مابيستورد ولا بيغيّر أي داتا');
    await page.getByTestId('watch-note').fill('قريت الإشعار، مفيش تأثير على التركيبات.');
    await page.getByTestId('watch-confirm').click();
    await expect(page.getByText('اتعلّم إنه اتقرا.')).toBeVisible();
  }
  await expect(page.getByTestId('watch-table').locator('[data-testid^="watch-review-"]')).toHaveCount(0);
  await expect(page.getByTestId('watch-reviewed').first()).toContainText(/قراه .+ في/);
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

        await page.goto('/reference-data/watch?per=100');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('watch-table')).toBeVisible();
        await shot('watch');

        await page.goto('/reference-data/watch?state=open&per=100');
        const open = page.getByTestId('watch-table').locator('[data-testid^="watch-review-"]');
        if ((await open.count()) > 0) {
          await open.first().click();
          await expect(page.getByTestId('watch-panel')).toBeVisible();
          await shot('watch-acknowledge');
        }
      });
    });
  }
}
