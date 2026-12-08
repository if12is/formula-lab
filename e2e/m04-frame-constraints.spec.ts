import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * M-04: the constraints-per-product-type panel on the frame tab (cream, lotion, gel, butter), on clearly SYNTHETIC limits for 1.1 and 1.3 and none for
 * 1.5 (FrameConstraintsDemoSeeder). Saves review screenshots (Arabic RTL, light and dark, desktop and a 390px phone) to orchestration/evidence/M-04/screens/.
 */
const OUT = 'orchestration/evidence/M-04/screens';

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
  seed('FrameConstraintsDemoSeeder');
});

test('each product type lists its stored candidates and a missing one says it is not imported', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/reference-data/frame');
  const panel = page.getByTestId('frame-constraints');
  await expect(panel).toContainText('مش حكم سلامة ولا مطابقة');
  const gel = page.getByTestId('frame-constraint-gel');
  await expect(gel).toContainText('Synthetic M04 thickener class');
  await expect(gel).toContainText('see note');
  await expect(page.getByTestId('frame-constraint-cream')).toContainText('12.5');
  await expect(page.getByTestId('frame-constraint-cream')).toContainText('باقي التركيبة');
  const butter = page.getByTestId('frame-constraint-butter');
  await expect(page.getByTestId('frame-missing-butter-1.5')).toBeVisible();
  await expect(butter).not.toContainText('Synthetic M04');
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        await page.goto('/reference-data/frame');
        await expect(page.getByRole('heading', { level: 1, name: 'بيانات مرجعية' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('frame-constraints')).toBeVisible();
        await settle(page);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expectNoHorizontalScroll(page);
        for (const type of ['cream', 'gel', 'butter']) {
          const section = page.getByTestId(`frame-constraint-${type}`);
          await section.scrollIntoViewIfNeeded();
          await section.screenshot({ path: `${OUT}/constraints-${type}-${theme}-${device}.png` });
        }
      });
    });
  }
}
