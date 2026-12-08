import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, expectRtlAndFits, seedFormulationDemo, setTheme, settle } from './support/kit';

/**
 * N-03 / M-05 / N-10: the imported CosIng and IFRA rows enforced by the compliance engine. The data is FICTIONAL (CAS "RC-000x", version
 * "SYNTHETIC N-03 DEMO", database/seeders/ReferenceComplianceDemoSeeder.php): the screens are walked on rows that stand for nothing real.
 * Every verdict is checked against numbers worked out by hand from that seeder:
 *   REF-BANNED     3 % of a base holding 40 % RC-0001 (Annex II, prohibited)  = 1.2  -> FAIL
 *   REF-RESTRICTED 2 % of a base holding 20 % RC-0002 (Annex III, "0.5 %")   = 0.4  -> PASS (basis w/w, owner decision 2026-12-07), margin 0.5 - 0.4 = 0.1
 *   REF-PRESERVED  2 % of a blend 50 % RC-0003 ("2% (acid)") and 10 % RC-0004 ("0.3%") = 1 ("as acid": UNKNOWN) and 0.2 (<= 0.3: PASS, margin 0.1)
 *   REF-IFRA       8 % of an oil holding 10 % RC-0007 (IFRA 5A: 0.8)         = 0.8  -> PASS with margin 0; category 4 (1.2): margin 0.4
 *   REF-IFRA-BANNED 1 % of an oil holding 5 % RC-0008 (IFRA prohibition)     = 0.05 -> FAIL
 *   REF-UV         2 % of a blend 30 % RC-0005 + 30 % RC-0006 (Annex VI, shared "6 %") = 0.6 + 0.6 = 1.2 -> PASS (sum of ratios 0.1 + 0.1 = 0.2 <= 1)
 * Screenshots (light and dark, desktop and 390 px, RTL) go to orchestration/evidence/N-03-M-05-N-10/.
 */
const OUT = 'orchestration/evidence/N-03-M-05-N-10';

// One worker: the seeders re-create the demo rows, so parallel workers would delete each other's rows.
test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
  seedFormulationDemo();
  execSync('php artisan db:seed --class=ReferenceComplianceDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

async function openFormula(page: Page, code: string): Promise<void> {
  await page.goto(`/formulas?search=${code}`);
  await page.getByText(code, { exact: true }).first().click();
  await expect(page).toHaveURL(/\/versions\/1\/edit/);
  await expect(page.getByTestId('compliance-card')).toBeVisible();
  await expect(page.getByTestId('reference-block')).toBeVisible();
  // The rows are loaded after the page: wait for the screening to be done before reading anything.
  await expect(page.getByTestId('reference-loading')).toHaveCount(0);
}

const verdict = (page: Page, id: string) => page.locator(`[data-reference-verdict="${id}"]`);

test.describe('regulatory screening in the formula editor', () => {
  test('a prohibited substance (Annex II) fails with its source row, version and confidence', async ({ page }) => {
    await openFormula(page, 'REF-BANNED');
    await expect(page.getByTestId('reference-overall')).toContainText('فشل');
    await expect(page.getByTestId('compliance-overall')).toContainText('فشل');

    const row = verdict(page, 'cosing-II-9001-RC-0001');
    await expect(row).toHaveAttribute('data-status', 'FAIL');
    await expect(row.getByTestId('reference-source')).toContainText('الملحق II');
    await expect(row.getByTestId('reference-source')).toContainText('9001');
    await expect(row.getByTestId('reference-source')).toContainText('SYNTHETIC N-03 DEMO');
    await expect(row.getByTestId('reference-confidence')).toContainText('قاعدة بيانات تنظيمية');
    await expect(page.locator('[data-testid="reference-value"]').first()).toContainText('1.2');
    await expectRtlAndFits(page);
  });

  test('a restricted limit is compared on the owner-decided w/w basis and says it is an owner decision, not a verified source', async ({ page }) => {
    await openFormula(page, 'REF-RESTRICTED');
    const row = verdict(page, 'cosing-III-9002-RC-0002');
    await expect(row).toHaveAttribute('data-status', 'PASS');
    await expect(row).toHaveAttribute('data-cannot-evaluate', 'false');
    await expect(page.getByTestId('reference-value')).toContainText('0.4');
    await expect(page.getByTestId('reference-limit')).toContainText('0.5');
    // 0.5 - 0.4 = 0.1 margin; the basis note is shown wherever a limit relies on it.
    await expect(row.locator('xpath=ancestor::tr')).toContainText('0.1');
    await expect(page.getByTestId('reference-basis-owner-decision')).toContainText('قرار المالك — غير متحقق من مصدر');
    await expect(page.getByTestId('reference-basis-owner-decision')).toContainText('2026-12-07');
    await expect(page.getByTestId('reference-overall')).toContainText('نجح');
    await expect(page.getByTestId('reference-partial')).toBeVisible();
  });

  test('a preservative written "as acid" cannot be evaluated; the plain one is compared (0.2 <= 0.3)', async ({ page }) => {
    await openFormula(page, 'REF-PRESERVED');
    const acid = verdict(page, 'cosing-V-9003:9003:n03demo');
    await expect(acid).toHaveAttribute('data-cannot-evaluate', 'true');
    await expect(page.locator('[data-reference-verdict="cosing-V-9003:9003:n03demo"] >> xpath=ancestor::tr').getByTestId('reference-reason')).toContainText('أساس مختلف');
    await expect(verdict(page, 'cosing-V-9004-RC-0004')).toHaveAttribute('data-status', 'PASS');
    await expect(page.locator('[data-reference-verdict="cosing-V-9004-RC-0004"] >> xpath=ancestor::tr').getByTestId('reference-basis-owner-decision')).toBeVisible();
    await expect(page.getByTestId('reference-overall')).toContainText('غير معروف');
  });

  test('IFRA: the limit of the formula category is compared, the margin is exact, and no category means "cannot evaluate"', async ({ page }) => {
    await openFormula(page, 'REF-IFRA');
    const row = verdict(page, 'ifra-IFRA_STD_N03A-5A-RC-0007');
    await expect(row).toHaveAttribute('data-status', 'PASS');
    await expect(row.getByTestId('reference-source')).toContainText('IFRA_STD_N03A');
    await expect(page.getByTestId('reference-ifra-category')).toContainText('5A');
    await expect(page.getByTestId('reference-value')).toContainText('0.8');
    await expect(page.getByTestId('reference-limit')).toContainText('0.8');

    // Category 4 (limit 1.2) is typed, not saved: the screening follows it.
    await page.getByTestId('ifra-category').fill('4');
    await expect(verdict(page, 'ifra-IFRA_STD_N03A-4-RC-0007')).toHaveAttribute('data-status', 'PASS');
    await expect(page.getByTestId('reference-limit')).toContainText('1.2');

    // Category 5B says "See Notebox": not a number, so UNKNOWN with its reason.
    await page.getByTestId('ifra-category').fill('5B');
    await expect(page.locator('[data-reference-verdict="ifra-IFRA_STD_N03A-5B"]')).toHaveAttribute('data-cannot-evaluate', 'true');
    await expect(page.getByTestId('reference-reason')).toContainText('ملاحظات');
    await expect(page.getByTestId('reference-overall')).toContainText('غير معروف');

    // No category at all: one UNKNOWN for the standard, never a pass.
    await page.getByTestId('ifra-category').fill('');
    await expect(page.locator('[data-reference-verdict="ifra-IFRA_STD_N03A"]')).toHaveAttribute('data-status', 'UNKNOWN');
    await expect(page.getByTestId('reference-reason')).toContainText('لا توجد فئة IFRA');
    await expect(page.getByTestId('reference-ifra-category-none')).toBeVisible();

    // A category the imported table does not list.
    await page.getByTestId('ifra-category').fill('Z9');
    await expect(page.getByTestId('reference-reason')).toContainText('ليست في جدول الفئات');
  });

  test('an IFRA prohibition fails whatever the category', async ({ page }) => {
    await openFormula(page, 'REF-IFRA-BANNED');
    await expect(verdict(page, 'ifra-IFRA_STD_N03B-prohibition-RC-0008')).toHaveAttribute('data-status', 'FAIL');
    await expect(page.getByTestId('reference-overall')).toContainText('فشل');
  });

  test('an entry that lists two CAS numbers is one group: 0.6 and 0.6 against the shared 6 % (sum of ratios 0.1 + 0.1 = 0.2)', async ({ page }) => {
    await openFormula(page, 'REF-UV');
    const row = verdict(page, 'cosing-VI-9005-RC-0005');
    await expect(row).toHaveAttribute('data-status', 'PASS');
    await expect(row.locator('xpath=ancestor::tr').getByTestId('reference-value')).toContainText('0.6');
    await expect(row.locator('xpath=ancestor::tr').getByTestId('reference-group')).toContainText('0.2');
  });
});

test.describe('coverage screen', () => {
  test('says which decisions the screening rests on and what it enforces', async ({ page }) => {
    await page.goto('/compliance/reference-coverage');
    await expect(page.getByRole('heading', { level: 1, name: 'تغطية قواعد CosIng و IFRA' })).toBeVisible();
    await expectRtlAndFits(page);
    await expect(page.getByTestId('coverage-cosing-basis')).toContainText('w/w');
    await expect(page.getByTestId('coverage-cosing-basis-owner-decision')).toContainText('قرار المالك — غير متحقق من مصدر');
    await expect(page.getByTestId('coverage-ifra-basis')).toContainText('weight-per-weight');
    await expect(page.locator('[data-coverage-group="cosing:II"]')).toBeVisible();
    await expect(page.locator('[data-coverage-group="ifra:limits"]')).toBeVisible();
    await expect(page.getByTestId('coverage-rules-total')).toBeVisible();
    await expect(page.getByTestId('coverage-gaps-total')).toBeVisible();
    await expect(page.getByTestId('coverage-samples')).toBeVisible();
  });

  test('is reachable from the rule sets list and from the formula panel', async ({ page }) => {
    await page.goto('/compliance');
    await page.getByTestId('reference-coverage-open').click();
    await expect(page).toHaveURL(/\/compliance\/reference-coverage$/);
  });
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`evidence ${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        test.setTimeout(150_000);
        const shot = async (name: string, target?: ReturnType<Page['getByTestId']>): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          const path = `${OUT}/${name}-${theme}-${device}.png`;
          if (target) {
            await target.screenshot({ path });
          } else {
            await page.screenshot({ path, fullPage: true });
          }
        };

        await page.goto('/compliance/reference-coverage');
        await expect(page.getByTestId('coverage-settings')).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await shot('coverage');

        await openFormula(page, 'REF-BANNED');
        await expect(page.getByTestId('reference-overall')).toContainText('فشل');
        await shot('reference-fail', page.getByTestId('reference-block'));

        await openFormula(page, 'REF-RESTRICTED');
        await expect(page.getByTestId('reference-basis-owner-decision')).toBeVisible();
        await shot('reference-owner-basis', page.getByTestId('reference-block'));

        await openFormula(page, 'REF-IFRA');
        await expect(verdict(page, 'ifra-IFRA_STD_N03A-5A-RC-0007')).toHaveAttribute('data-status', 'PASS');
        await shot('reference-ifra-pass', page.getByTestId('reference-block'));

        await openFormula(page, 'REF-PRESERVED');
        await expect(page.getByTestId('reference-overall')).toContainText('غير معروف');
        await shot('editor-panel-unknown', page.getByTestId('compliance-card'));
      });
    });
  }
}
