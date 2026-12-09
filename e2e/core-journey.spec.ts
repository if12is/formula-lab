import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { expect, type Locator, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, pickRecord, setTheme, settle, stamp } from './support/kit';
import { signInAsQualityManager } from './support/sign-in';

/**
 * T-05, the core journey end to end, in Arabic RTL, light and dark, on a desktop and a 390px phone: one user follows ONE product through the real
 * screens: formula -> its cost -> tier (optimizer) -> compliance -> label -> production order and batch -> print preview and PDF. Every run seeds a
 * product of its own (CoreJourneyDemoSeeder with a unique code: own materials, sources, product type and published rule set), so nothing shared is
 * touched and the four runs never collide (the surfactant costs 130, above the 110 of TiersDemoSeeder and its +10 % scenario of 121 and the water above its 1, so the tiers specs' own optimum is unchanged;
 * this run forbids TiersDemoSeeder's cheaper surfactant in its profile so the optimizer offers it ONLY its own). Every figure on screen is checked against a value computed by hand below (TEST-FIXTURE numbers):
 *
 *   surfactant 130 EGP/kg (50 % active; TEST-0001 2 %, a surfactant 48 %, water 50 %), water 2 EGP/kg (0 % active). Approved version 1: 25 % + 75 %.
 *   cost            0.25 x 130 + 0.75 x 2                  = 32.5 + 1.5  = 34.00 EGP/kg
 *   tier            active matter >= 10 %: 20 % surfactant x 50 % = 10 %, 80 % water: 0.20 x 130 + 0.80 x 2 = 26 + 1.6 = 27.60 EGP/kg  (34.00 - 27.60 = 6.40 cheaper)
 *   compliance      TEST-0001 (at most 0.5 %): v1 25 % x 2 % = 0.5 % (at the limit: PASS); the tier draft 20 % x 2 % = 0.4 % (margin 0.1)
 *   label (INCI)    water 0.25 x 50 + 0.75 x 100 = 87.5 ; surfactant 0.25 x 48 = 12 ; TEST INGREDIENT 0.25 x 2 = 0.5 (below 1 %)
 *   order 2.5 kg    surfactant 2500 x 0.25 = 625 g ; water 2500 x 0.75 = 1875 g ; total 2500 g
 *
 * The approval of a version needs a completed lab trial (covered by the lab and workflow specs), so the production leg uses the approved version 1;
 * the tier result is saved as the draft version 2 and checked for compliance. The PDF is the browser's own print-to-PDF of the print preview (the app
 * has no server-side PDF): the file is saved next to the screenshots and its text is read back with pdftotext.
 * Screenshots and the two PDFs go to orchestration/evidence/T-05-T-06-P-09/. The weighing-sheet PDF holds both lines (625 g and 1875 g) from the desktop and the phone alike (BF-2:
 * the kit's row slide animation was caught mid-flight when the phone's print layout swapped its cards for the table; see PreviewShell.vue).
 */
const OUT = 'orchestration/evidence/T-05-T-06-P-09';
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();
const pdfText = (path: string): string => execSync(`pdftotext -layout ${path} -`, { encoding: 'utf8' });

/**
 * The optimizer picks from every active material of the database, and the four runs of this spec seed identical prices: they run one after the other, and
 * each retires its own materials (back to draft: the optimizer offers active ones only) so the next run's cheapest surfactant is its own.
 */
test.describe.configure({ mode: 'serial' });
let seededCode: string | null = null;
test.afterEach(() => {
  if (seededCode !== null) {
    tinker(`App\\Models\\TradeMaterial::query()->where("trade_name", "like", "%${seededCode}")->update(["status" => "draft"]);`);
    seededCode = null;
  }
});

async function printCalls(page: Page): Promise<number> {
  return page.evaluate(() => (window as unknown as { __printCalls?: number }).__printCalls ?? 0);
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 30_000 });

      test('formula, cost, tier, compliance, label, order, batch, print preview and PDF: the numbers on screen are the hand-computed ones', async ({ page, context }) => {
        test.setTimeout(420_000);
        const run = `${stamp()}-${theme}-${device}`;
        const code = `E2E-CJ-${run}`.toUpperCase();
        const surfactantName = `Journey Surfactant ${code}`;
        const waterName = `Journey Water ${code}`;
        const shot = async (name: string, target?: Locator): Promise<void> => {
          await target?.evaluate((element) => element.scrollIntoView({ block: 'start' }));
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        const confirm = async (name: string): Promise<void> => {
          await page.getByRole('alertdialog').getByRole('button', { name, exact: true }).click();
        };

        seededCode = code;
        execSync('php artisan db:seed --class=CoreJourneyDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe', env: { ...process.env, CORE_JOURNEY_CODE: code } });
        await signInAsQualityManager(context, run);
        await page.addInitScript(() => {
          (window as unknown as { __printCalls: number }).__printCalls = 0;
          window.print = () => { (window as unknown as { __printCalls: number }).__printCalls += 1; };
        });

        // ---- 1. the formula: found in the list, opened on its approved version 1 -----------------------------------------------------
        await page.goto(`/formulas?search=${encodeURIComponent(code)}`);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await page.getByText(code).first().click();
        await expect(page).toHaveURL(/\/formulas\/[0-9a-f-]{36}\/versions\/1\/edit/);
        const formulaId = page.url().match(/\/formulas\/([0-9a-f-]{36})\//)![1];
        await expect(page.getByTestId('workflow-panel')).toHaveAttribute('data-status', 'approved');
        await shot('1-formula');

        // ---- 2. its cost: 0.25 x 130 + 0.75 x 2 = 34.00 -------------------------------------------------------------------------------
        await page.goto(`/formulas/${formulaId}/cost-report`);
        await expect(page.getByTestId('report-total')).toContainText('34.00');
        await expect(page.getByTestId(`report-line-${surfactantName}`).getByTestId('line-price')).toContainText('130');
        await expect(page.getByTestId(`report-line-${waterName}`).getByTestId('line-price')).toContainText('2');
        await expect(page.getByTestId('report-incomplete')).toHaveCount(0);
        await shot('2-cost-report');

        // ---- 3. the tier: the cheapest formula with at least 10 % active matter is 20 / 80 at 27.60 --------------------------------------
        await page.goto(`/tiers?formula=${formulaId}&tier=economy`);
        await expect(page.getByTestId('profile-empty')).toBeVisible();
        await page.getByLabel(/^الحد الأدنى للمادة الفعالة/).first().fill('10');
        await pickRecord(page, page.getByRole('combobox', { name: /^مصدر الأرقام/ }), `Journey tier sheet ${code}`);
        // Each pick re-mounts the selector, so wait for its chip before the next pick and before saving: a save that goes out with the
        // forbidden list still empty leaves the seeded Zz Tier materials (100 and 1 EGP/kg) in the pool and gives 20.80 instead of 27.60.
        const forbiddenChips = page.getByTestId('forbidden-list').locator('li');
        await pickRecord(page, page.getByTestId('add-forbidden').getByRole('combobox'), 'Zz Tier Surfactant', /Zz Tier Surfactant/);
        await expect(forbiddenChips).toHaveCount(1);
        await pickRecord(page, page.getByTestId('add-forbidden').getByRole('combobox'), 'Zz Tier Water', /Zz Tier Water/);
        await expect(forbiddenChips).toHaveCount(2);
        await page.getByTestId('profile-save').click();
        await expect(page.getByTestId('profile-empty')).toHaveCount(0);
        await pickRecord(page, page.getByRole('combobox', { name: /^خامة الإكمال/ }), waterName, new RegExp(waterName));
        await page.getByTestId('solve').click();
        await expect(page.getByTestId('result-status')).toContainText('حل أمثل');
        await expect(page.getByTestId('result-cost')).toContainText('27.60');
        await expect(page.locator(`[data-material="${surfactantName}"] [data-testid="line-percent"]`)).toContainText('20.000');
        await expect(page.locator(`[data-material="${waterName}"] [data-testid="line-percent"]`)).toContainText('80.000');
        await shot('3-tier-result', page.getByTestId('tier-result'));

        // The result is a draft version 2 of the same formula (a draft until a lab trial approves it).
        await page.getByTestId('save-draft-button').click();
        const saved = page.getByTestId('draft-saved');
        await expect(saved).toHaveAttribute('data-version', '2');
        await expect(saved).toHaveAttribute('data-status', 'draft');
        await shot('3-tier-draft-saved', saved);

        // ---- 4. compliance: version 1 sits exactly on the 0.5 % limit, the tier draft is 0.1 under it -----------------------------------------
        await page.goto(`/formulas/${formulaId}/versions/1/edit`);
        const panel = page.getByTestId('compliance-card');
        await expect(panel.getByTestId(`ruleset-cj-${code}-1.0.0`)).toBeVisible();
        await expect(panel.getByTestId('compliance-overall')).toContainText('نجح');
        const rule = panel.locator('[data-rule-result="journey-test-0001-max"]');
        // The one rule of this run's own set: scoped to the set, so the same lines hold for the desktop table and the phone cards.
        const ruleSet = panel.getByTestId(`ruleset-cj-${code}-1.0.0`);
        await expect(rule).toHaveAttribute('data-status', 'PASS');
        await expect(ruleSet.getByTestId('rule-value')).toContainText('0.5');
        await expect(ruleSet.getByTestId('rule-limit')).toContainText('0.5');
        await shot('4-compliance-v1', panel);

        await page.goto(`/formulas/${formulaId}/versions/2/edit`);
        await expect(page.getByTestId('workflow-panel')).toHaveAttribute('data-status', 'draft');
        await expect(panel.getByTestId('compliance-overall')).toContainText('نجح');
        await expect(ruleSet.getByTestId('rule-value')).toContainText('0.4');
        if (device === 'desktop') {
          // The margin (0.5 - 0.4 = 0.1) is a table column; on the phone it is inside "view details".
          await expect(ruleSet).toContainText('0.1');
        }
        await shot('4-compliance-tier-draft', panel);

        // ---- 5. the label: INCI in descending order with the 1 % marker -----------------------------------------------------------------------
        await page.goto(`/formulas/${formulaId}/versions/1/label`);
        const items = page.locator('[data-testid="inci-list"] [data-inci]');
        await expect(items).toHaveCount(3);
        await expect(items.nth(0)).toHaveAttribute('data-inci', 'AQUA');
        await expect(items.nth(0)).toContainText('87.5');
        await expect(items.nth(1)).toHaveAttribute('data-inci', 'SODIUM LAURETH SULFATE');
        await expect(items.nth(1)).toContainText('12');
        await expect(items.nth(2)).toHaveAttribute('data-inci', 'TEST INGREDIENT');
        await expect(items.nth(2)).toContainText('0.5');
        await expect(items.nth(2)).toHaveAttribute('data-below-one', 'true');
        await expect(page.getByTestId('inci-string')).toHaveText('AQUA, SODIUM LAURETH SULFATE, TEST INGREDIENT');
        await shot('5-label');

        // ---- 6. production: an order for 2.5 kg of the approved version, its weighing sheet, the batch ------------------------------------------
        await page.goto('/production/orders/create');
        await settle(page);
        await pickRecord(page, page.getByRole('combobox', { name: /^نسخة التركيبة المعتمدة/ }), code, new RegExp(code));
        await page.getByLabel(/^حجم الدفعة/).fill('2.5');
        await page.getByTestId('order-submit').click();
        await expect(page).toHaveURL(/\/production\/orders\/[0-9a-f-]{36}$/);
        const orderUrl = page.url();
        const sheet = page.getByTestId('sheet-card');
        await expect(sheet.locator('[data-weigh="1"]')).toContainText('625');
        await expect(sheet.locator('[data-weigh="2"]')).toContainText('1875');
        await expect(page.getByTestId('sheet-total')).toContainText('2500');
        await shot('6-order-sheet');

        await page.getByTestId('approve-order').click();
        await confirm('اعتماد الأمر');
        await expect(page.getByText('تم اعتماد أمر الإنتاج.').first()).toBeVisible();
        await page.getByTestId('start-batch').click();
        await page.getByTestId('batch-operator').fill('أحمد');
        await page.getByTestId('batch-submit').click();
        await expect(page).toHaveURL(/\/production\/batches\/[0-9a-f-]{36}$/);
        const weigh = async (lineNo: number, actual: string): Promise<void> => {
          await page.getByTestId(`weigh-${lineNo}`).click();
          const dialog = page.getByRole('dialog');
          await dialog.getByLabel(/^الكمية الفعلية/).fill(actual);
          await dialog.getByTestId('weigh-submit').click();
          await expect(dialog).toHaveCount(0);
          await expect(page.locator(`[data-actual="${lineNo}"]`)).toContainText(actual);
        };
        await weigh(1, '625');
        await weigh(2, '1875');
        await expect(page.locator('[data-verdict="1"]')).toHaveAttribute('data-state', 'none');
        await expect(page.locator('[data-verdict="2"]')).toHaveAttribute('data-state', 'none');
        await shot('6-batch-weighed');

        // ---- 7. print preview and PDF of the weighing sheet and of the cost report ------------------------------------------------------------
        await page.goto(`${orderUrl}/weighing?preview=1`);
        await expect(page.getByTestId('preview-toolbar')).toBeVisible();
        await expect(page.getByTestId('watermark')).toBeVisible();
        await expect(page.getByTestId('weighing-sheet').locator('[data-weigh]').first()).toContainText('625');
        const sheetHash = (await page.getByTestId('paper-hash').innerText()).trim();
        expect(sheetHash).toMatch(/^[0-9a-f]{64}$/);
        await shot('7-weighing-preview');
        await page.getByTestId('print-document').click();
        await expect(page.getByTestId('paper-reference')).toHaveText(/^[0-9A-F]{8}$/);
        expect(await printCalls(page)).toBe(1);
        const weighingPdf = `${OUT}/weighing-sheet-${theme}-${device}.pdf`;
        writeFileSync(weighingPdf, await page.pdf({ format: 'A4', printBackground: true }));
        const weighingText = pdfText(weighingPdf);
        // Every line of the sheet is on the paper, from a desktop AND from a 390px phone (BF-2: a phone's PDF used to lose every line after the first).
        expect(weighingText).toContain('625');
        expect(weighingText).toContain('1875');
        expect(weighingText).toContain('2500');
        expect(weighingText).toContain(sheetHash.slice(0, 32));

        await page.goto(`/formulas/${formulaId}/cost-report?preview=1`);
        await expect(page.getByTestId('preview-toolbar')).toBeVisible();
        await expect(page.getByTestId('report-total')).toContainText('34.00');
        const costHash = (await page.getByTestId('paper-hash').innerText()).trim();
        await shot('7-cost-report-preview');
        const costPdf = `${OUT}/cost-report-${theme}-${device}.pdf`;
        writeFileSync(costPdf, await page.pdf({ format: 'A4', printBackground: true }));
        const costText = pdfText(costPdf);
        expect(costText).toContain('34.00');
        expect(costText).toContain(costHash.slice(0, 32));

        // The prints of this run are in the export log, under the hash printed on the paper.
        const logged = tinker(`echo App\\Models\\ExportLog::query()->where("subject_label", "like", "%${code}%")->count();`);
        expect(Number(logged)).toBeGreaterThanOrEqual(1);
      });
    });
  }
}
