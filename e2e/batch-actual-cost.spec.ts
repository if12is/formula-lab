import { execSync } from 'node:child_process';
import { expect, type Locator } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';
import { signInAs } from './support/sign-in';

/**
 * Q-06, end to end, in Arabic RTL, light and dark, on a desktop and a 390px phone: the actual cost of a closed batch at the actual purchase prices
 * against the cost approved for the formula. Every run seeds a formula of its own (BatchCostDemoSeeder, unique code) so nothing shared is touched.
 * Hand-computed (TEST-FIXTURE, same as BatchActualCostTest): surfactant 17000 / 200 kg = 85 EGP/kg -> 0.3 kg = 25.5; salt delivered 12 EGP/kg -> 0.038 kg = 0.456;
 * water 2 EGP/kg -> 2.162 kg = 4.324; + conversion 10 = 40.28 against the approved 40: +0.28 = +0.700 %. The second batch is older than the approval and
 * every purchase: its lines are named gaps and it has no total. The deviation threshold is NOT set in this run (null): the variance has no verdict.
 * Screenshots go to orchestration/evidence/Q-06/.
 */
const OUT = 'orchestration/evidence/Q-06';
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 30_000 });

      test('the cost of a batch from its prices, the variance, its gaps, the list and the operator who sees none of it', async ({ page, context, browser }) => {
        test.setTimeout(300_000);
        const run = `${stamp()}-${theme}-${device}`;
        const code = `E2E-BC-${run}`;
        /** The page scrolls inside its own container, so a full-page shot is one screen: bring the part to show to the top first. */
        const shot = async (name: string, target?: Locator): Promise<void> => {
          await target?.evaluate((element) => element.scrollIntoView({ block: 'start' }));
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        execSync('php artisan db:seed --class=BatchCostDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe', env: { ...process.env, BATCH_COST_DEMO_CODE: code } });
        const batchId = (started: 'new' | 'old'): string => tinker(
          `echo App\\Models\\ProductionBatch::query()->whereHas("formulaVersion.formula", fn ($q) => $q->where("code", "${code}"))->orderBy("started_at", "${started === 'new' ? 'desc' : 'asc'}")->value("id");`,
        );
        await signInAs(context, run, 'owner', 'Owner');

        // ---- the batch priced from its sources ----------------------------------------------------------------------------
        await page.goto(`/production/batches/${batchId('new')}`);
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        const card = page.getByTestId('actual-cost-card');
        await expect(card).toBeVisible();
        const total = card.getByTestId('actual-cost-variance').getByTestId('variance');
        await expect(card.locator('[data-result="batch_total"]')).toContainText('40.28');
        await expect(total).toHaveAttribute('data-direction', 'over');
        await expect(total).toContainText('0.28');
        await expect(total).toContainText('0.7');
        await expect(total).toHaveAttribute('data-verdict', 'none-set');
        await expect(card.getByTestId('no-verdict')).toBeVisible();
        await expect(card.getByTestId('actual-cost-gaps')).toHaveCount(0);
        await expect(card.locator('[data-source-kind="purchases"]')).toHaveCount(2);
        await expect(card.locator('[data-source-kind="delivered"]')).toHaveCount(1);
        await expect(card.locator('[data-source-kind="delivered"]')).toContainText(`SH-${code}`);
        await expect(card.getByTestId('actual-cost-hashes')).toContainText(/[0-9a-f]{12}/);
        await expect(card.getByTestId('method-threshold')).toBeVisible();
        await shot('batch-actual-cost', card);

        // ---- the explanation of a figure ------------------------------------------------------------------------------------
        await card.locator('[data-result="batch_total"] button, [data-result="batch_total"] [role="button"]').first().click();
        await expect(page.getByRole('dialog')).toBeVisible();
        await shot('batch-actual-cost-explain');
        await page.keyboard.press('Escape');

        // ---- the older batch: named gaps, no total ---------------------------------------------------------------------------
        await page.goto(`/production/batches/${batchId('old')}`);
        await expect(page.getByTestId('actual-cost-gaps')).toBeVisible();
        await expect(page.getByTestId('actual-cost-card').locator('[data-result="batch_total"]')).toHaveCount(0);
        await shot('batch-actual-cost-gaps', page.getByTestId('actual-cost-card'));

        // ---- the list with its filters kept in the address ------------------------------------------------------------------
        await page.goto(`/production/batch-costs?search=${encodeURIComponent(code)}`);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        await expect(page.getByTestId('threshold-not-set')).toBeVisible();
        await expect(page.getByTestId('variance')).toHaveCount(1);
        await shot('variance-list');
        await page.goto(`/production/batch-costs?search=${encodeURIComponent(code)}&has_gaps=1`);
        await expect(page.getByTestId('variance')).toHaveCount(0);
        await expect(page).toHaveURL(/has_gaps=1/);
        await shot('variance-list-gaps');
        await page.goto(`/production/batch-costs?search=${encodeURIComponent(code)}&direction=over`);
        await expect(page.getByTestId('variance')).toHaveCount(1);
        await page.goto(`/production/batch-costs?search=${encodeURIComponent(code)}&direction=under`);
        await expect(page.getByTestId('variance')).toHaveCount(0);

        // ---- the operator: no cost on the batch page, no variance list --------------------------------------------------------
        const operator = await browser.newContext({ viewport });
        const operatorPage = await operator.newPage();
        await signInAs(operator, run, 'production', 'Operator');
        await operatorPage.goto(`/production/batches/${batchId('new')}`);
        await expect(operatorPage.getByTestId('actual-cost-card')).toHaveCount(0);
        await expect(operatorPage.getByText('40.28')).toHaveCount(0);
        const denied = await operatorPage.goto('/production/batch-costs');
        expect(denied?.status()).toBe(403);
        await operator.close();
      });
    });
  }
}
