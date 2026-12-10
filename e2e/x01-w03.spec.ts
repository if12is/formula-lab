import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';
import { signInAs } from './support/sign-in';

/**
 * X-01 + W-03, end to end, in Arabic RTL, light and dark, on a desktop and a 390px phone.
 * X-01: the data-quality page shows the share of each confidence level among the values real calculations used, per product family, with the values behind
 * it and a link that fixes each. W-03: the cost per kg before and after the optimizer, the waste and yield of a closed batch and how long its cost calculation took.
 * Every run seeds a formula of its own (BatchCostDemoSeeder / MeasurementDemoSeeder with unique codes), so nothing shared is touched.
 * Hand-computed (TEST-FIXTURE, same as MeasurementDemoSeeder): 30 % surfactant at 100 + 70 % water at 1 = 30.7 EGP/kg before, the optimizer's 20 % + 80 % = 20.8 after:
 * -9.9 = -32.248 %. The batch weighed 2500 g with no waste recorded (so waste is a named gap, not zero) and made 500 of 500 units = 100 % yield (stored 100.000).
 * The operator role sees no cost: the optimizer page is 403 and the cost calculations are not on the data-quality page.
 * Screenshots go to orchestration/evidence/X-01-W-03/.
 */
const OUT = 'orchestration/evidence/X-01-W-03';
/** The first load of each page after a build can take longer than the default 5 s on a busy machine. */
const expectLoaded = expect.configure({ timeout: 30_000 });

/**
 * MeasurementDemoSeeder's materials are ACTIVE and cheap (surfactant 100, water 1 EGP/kg, 50 % active matter), so they stay in the tier optimizer's pool for
 * every later spec: core-journey (runs last) then found them cheaper than its own 130 / 2 and got 20.80 instead of 27.60. Each run retires its own materials
 * (back to draft: the optimizer offers active ones only) once it is done, the same way core-journey does for its own.
 */
let seededCode: string | null = null;
test.afterEach(() => {
  if (seededCode !== null) {
    execSync(`php artisan tinker --execute='App\\Models\\TradeMaterial::query()->where("trade_name", "like", "% ${seededCode}%")->update(["status" => "draft"]);'`, { cwd: 'apps/api', stdio: 'pipe' });
    seededCode = null;
  }
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 30_000 });

      test('the shares of each level with the values behind them, and the measurements of the optimizer and the batches', async ({ page, context, browser }) => {
        test.setTimeout(300_000);
        const run = `${stamp()}-${theme}-${device}`;
        const code = `E2E-XW-${run}`;
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expectLoaded(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        const seed = (seeder: string, variable: string, value: string): void => {
          execSync(`php artisan db:seed --class=${seeder} --force`, { cwd: 'apps/api', stdio: 'pipe', env: { ...process.env, [variable]: value } });
        };
        const measuredCode = `${code}-M`;
        seededCode = code;
        seed('BatchCostDemoSeeder', 'BATCH_COST_DEMO_CODE', code);
        seed('MeasurementDemoSeeder', 'MEASUREMENT_DEMO_CODE', measuredCode);
        await signInAs(context, run, 'owner', 'Owner');

        // ---- X-01 --------------------------------------------------------------------------------------------------------
        await page.goto('/data-quality');
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await page.getByTestId('take-snapshot').click();
        await expectLoaded(page.getByTestId('snapshot-meta')).toBeVisible({ timeout: 90_000 });
        await expectLoaded(page.getByTestId('overall-card')).toBeVisible();
        await expectLoaded(page.getByTestId('dq-stats')).toBeVisible();
        await expectLoaded(page.getByTestId('by-family')).toBeVisible();
        await shot('01-data-quality');

        await page.goto(`/data-quality?search=${encodeURIComponent(code)}`);
        await expectLoaded(page.getByTestId('values-list')).toBeVisible();
        await expectLoaded(page.getByTestId('fix-link').first()).toBeVisible();
        await expectLoaded(page).toHaveURL(/search=/);
        // The page scrolls inside its own container: bring the values to the top of the shot.
        await page.getByTestId('values-list').evaluate((element) => element.scrollIntoView({ block: 'start' }));
        await shot('02-data-quality-values');

        // ---- W-03 --------------------------------------------------------------------------------------------------------
        await page.goto(`/measurements/optimizer?search=${encodeURIComponent(measuredCode)}`);
        const optimized = page.locator(`[data-formula="${measuredCode}"]`).first();
        await expectLoaded(optimized).toBeVisible();
        const row = page.locator('tr, article').filter({ has: optimized }).first();
        await expectLoaded(row.locator('[data-col="before"]')).toContainText('30.7');
        await expectLoaded(row.locator('[data-col="after"]')).toContainText('20.8');
        await shot('03-optimizer');
        // The phone summary shows three columns; the change is in the row's details, on a desktop it is in the row.
        if (device === 'mobile') {
          await row.getByRole('button', { name: /عرض التفاصيل/ }).click();
        }
        const scope = device === 'mobile' ? page.getByRole('dialog') : row;
        await expectLoaded(scope.locator('[data-col="delta"]')).toHaveAttribute('data-direction', 'lower');
        await expectLoaded(scope.locator('[data-col="delta"]')).toContainText('-9.9');
        await expectLoaded(scope.locator('[data-col="delta"]')).toContainText('-32.248');
        await shot('03b-optimizer-change');
        if (device === 'mobile') {
          await page.keyboard.press('Escape');
        }

        await page.goto(`/measurements/batches?search=${encodeURIComponent(code)}`);
        await expectLoaded(page.getByTestId('batches-stats')).toBeVisible();
        await expectLoaded(page.locator('[data-col="yield"]').first()).toContainText('100%');
        await expectLoaded(page.getByTestId('waste-reason').first()).toBeVisible();
        await shot('04-batches');

        await page.goto('/measurements/timing');
        await expectLoaded(page.getByTestId('timing-stats')).toBeVisible();
        await shot('05-timing');

        // ---- an operator sees no cost -------------------------------------------------------------------------------------
        const operator = await browser.newContext({ viewport });
        await signInAs(operator, `${run}-op`, 'production', 'Operator');
        const opPage = await operator.newPage();
        expect((await opPage.goto('/measurements/optimizer'))?.status()).toBe(403);
        await opPage.goto('/data-quality');
        await expectLoaded(opPage.locator('body')).not.toContainText('20.8');
        // The page's data (not the word list the page carries): no cost calculation among the choices, none in the shares.
        const data = JSON.parse((await opPage.locator('script[data-page]').textContent()) ?? '{}').props;
        expect(data.calcs.map((calc: { value: string }) => calc.value)).toEqual(['compliance']);
        expect(JSON.stringify(data.summary ?? {})).not.toMatch(/formula_version|cost_report|batch_actual_cost/);
        await operator.close();
      });
    });
  }
}
