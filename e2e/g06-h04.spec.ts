import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';

/**
 * G-06 actual purchase prices (Material tab) and H-04 observed packaging reject %, end to end, in Arabic RTL, light and dark, on a desktop
 * and a 390px phone. Each combination seeds its own materials (the seeder takes the code), so runs never share rows.
 * Hand-computed (TEST-FIXTURE numbers, the same as the engine tests): 2 drums x 25 kg @ 1287.50 + 100 kg @ 56.00 = 8175 / 150 kg = 54.5 EGP/kg;
 * a window from 1 Nov keeps only the loose 100 kg @ 56.00 = 56; the cancelled purchase never counts; reject: (1020 + 510 - 1000 - 500) / 1530 = 1.961 %.
 * Screenshots go to orchestration/evidence/G-06-H-04/.
 */
const OUT = 'orchestration/evidence/G-06-H-04';
const artisan = (command: string, env: Record<string, string> = {}): string => execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8', env: { ...process.env, ...env } });

async function openMaterial(page: Page, name: string): Promise<void> {
  await page.goto(`/materials?search=${encodeURIComponent(name)}`);
  await page.getByText(name).first().click();
  await page.waitForURL(/\/materials\/[0-9a-f-]{36}/);
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('purchase prices tab and observed reject', async ({ page }) => {
        test.setTimeout(180_000);
        const code = `E2E-PUR-${stamp()}-${theme}-${device}`;
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        artisan('db:seed --class=PurchasePriceDemoSeeder --force', { PURCHASE_DEMO_CODE: code });

        // ---- G-06: the weighted average over every received purchase --------------------------------------------------
        await openMaterial(page, `Purchased glycerin ${code}`);
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await page.getByRole('tab', { name: 'أسعار الشراء الفعلية' }).click();
        const panel = page.getByTestId('purchase-prices');
        await expect(panel.getByTestId('purchase-average')).toContainText(/54[.,]5/);
        await expect(panel.getByTestId('line-verdict')).toHaveCount(3);
        await expect(panel.locator('[data-verdict="used"]')).toHaveCount(2);
        await expect(panel.locator('[data-verdict="excluded"]')).toHaveCount(1);
        await shot('purchase-tab');

        // The window is the date filter and lives in the URL: from 1 Nov only the loose 100 kg at 56.00 is left.
        await page.goto(page.url().split('?')[0] + '?tab=purchase_prices&purchase_date_from=2026-11-01');
        await expect(page.getByTestId('purchase-average')).toContainText('56');
        await expect(page.locator('[data-verdict="used"]')).toHaveCount(1);
        await shot('purchase-window');

        // A unit with no declared conversion is a named gap, never a zero.
        await openMaterial(page, `Purchased no conversion ${code}`);
        await page.getByRole('tab', { name: 'أسعار الشراء الفعلية' }).click();
        await expect(page.locator('[data-verdict="missing"]')).toHaveCount(1);
        await expect(page.getByTestId('purchase-average')).toHaveText('—');
        await shot('purchase-missing-conversion');

        // No purchase yet: the empty state says what to expect.
        await openMaterial(page, `Purchased none yet ${code}`);
        await page.getByRole('tab', { name: 'أسعار الشراء الفعلية' }).click();
        await expect(page.getByTestId('purchase-empty')).toContainText('سند لسه مفيهوش مشتريات للخامة دي');
        await shot('purchase-empty');

        // ---- H-04: reject % read off the completed batches ------------------------------------------------------------
        await page.goto(`/packaging/boms?search=${encodeURIComponent(`Reject BOM ${code}`)}`);
        await page.getByText(`Reject BOM ${code}`).first().click();
        await page.waitForURL(/\/packaging\/boms\/[0-9a-f-]{36}/);
        const observed = page.locator('[data-testid^="observed-reject-"][data-state="ok"]').first();
        await expect(observed).toContainText(/1[.,]961/);
        await shot('observed-reject');
        await page.locator('[data-testid^="observed-reject-use-"]').first().click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await shot('observed-reject-use');
      });
    });
  }
}
