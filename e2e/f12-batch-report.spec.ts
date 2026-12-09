import { execFileSync, execSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { expect, type Locator } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';
import { signInAs } from './support/sign-in';

/**
 * F-12, end to end, in Arabic RTL, light and dark, on a desktop and a 390px phone: a closed batch gets a signed report; its hash is printed on a real PDF
 * (Chromium's own print of the page; the app has no server-side PDF) and the PDF's hash is VERIFIED BY RE-COMPUTATION: the text is read back from the PDF with
 * pdftotext, the report is rebuilt from the stored request by the engine in a separate Node process, and the two hashes must be equal; an edited request
 * must give another one. Every run seeds a formula of its own (BatchReportDemoSeeder, unique code). Hand-computed (TEST-FIXTURE): quotes 80 / 10 / 2 EGP/kg
 * on 12 % / 1.5 % / 86.5 % => 9.60 + 0.15 + 1.73 = 11.48 EGP/kg; a 2.5 kg batch = 300 + 37.5 + 2162.5 = 2500 g; at 1.25 g/mL the net volume is 2000 mL.
 * Screenshots and the PDFs go to orchestration/evidence/F-12/.
 */
const OUT = 'orchestration/evidence/F-12';
mkdirSync(OUT, { recursive: true });
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();
const pdfText = (path: string): string => execFileSync('pdftotext', ['-layout', path, '-'], { encoding: 'utf8' });

/** The engine, in a fresh Node process: the report rebuilt from a stored request (the same script the server runs). */
function rebuild(request: unknown): { ok: boolean; report?: { reportHash: string } } {
  return JSON.parse(
    execFileSync('node', ['--experimental-transform-types', '--no-warnings', '--import', './scripts/node-ts/register.mjs', 'scripts/batch-report.ts'], {
      cwd: 'packages/engine',
      input: JSON.stringify({ op: 'build', request }),
      encoding: 'utf8',
    }),
  ) as { ok: boolean; report?: { reportHash: string } };
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2, actionTimeout: 30_000 });

      test('issue the signed report, print it to PDF and verify the PDF hash by re-computation, the draft, the hash lookup and the operator who cannot', async ({ page, context, browser }) => {
        test.setTimeout(300_000);
        const run = `${stamp()}-${theme}-${device}`;
        const code = `E2E-BR-${run}`;
        const shot = async (name: string, target?: Locator): Promise<void> => {
          await target?.evaluate((element) => element.scrollIntoView({ block: 'start' }));
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };
        execSync('php artisan db:seed --class=BatchReportDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe', env: { ...process.env, BATCH_REPORT_DEMO_CODE: code } });
        const batchId = (complete: boolean): string => tinker(
          `echo App\\Models\\ProductionBatch::query()->whereHas("formulaVersion.formula", fn ($q) => $q->where("code", "${code}"))->whereHas("checks", fn ($q) => $q->where("property", "density"), "${complete ? '>' : '='}", 0)->value("id");`,
        );
        await signInAs(context, run, 'owner', 'Owner');

        // ---- issue from the batch page ---------------------------------------------------------------------------------------
        await page.goto(`/production/batches/${batchId(true)}`);
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        const card = page.getByTestId('batch-report-card');
        await expect(card).toBeVisible();
        await expect(page.getByTestId('report-list')).toHaveCount(0);
        await shot('batch-card-empty', card);
        await page.getByTestId('report-issue').click();
        await expect(page).toHaveURL(/\/production\/batch-reports\//);

        // ---- the report: hand-computed figures --------------------------------------------------------------------------------
        const report = page.getByTestId('batch-report');
        await expect(report).toHaveAttribute('data-draft', 'no');
        const hash = (await report.getAttribute('data-hash')) as string;
        expect(hash).toMatch(/^[0-9a-f]{64}$/);
        await expect(page.getByTestId('report-cost').locator('[data-key="cost.materialPerKg"]')).toContainText('11.48');
        await expect(page.getByTestId('total-mass')).toContainText('2500.0');
        await expect(page.getByTestId('percent-sum')).toContainText('100');
        await expect(page.getByTestId('report-batch').locator('[data-key="batch.netVolume"]')).toContainText('2000');
        await expect(page.getByTestId('report-draft')).toHaveCount(0);
        await expect(page.getByTestId('report-verification')).toHaveAttribute('data-verified', 'yes');
        await expect(page.getByTestId('verify-recomputed')).toHaveText(hash);
        await expect(page.getByTestId('report-sources')).toContainText('L2');
        await shot('report', report);
        await shot('report-verification', page.getByTestId('report-verification'));

        // ---- the PDF carries the hash, and the hash re-computes ---------------------------------------------------------------
        await page.goto(`${page.url().split('?')[0]}?preview=1`);
        await expect(page.getByTestId('batch-report')).toBeVisible();
        await shot('report-preview');
        const pdfPath = `${OUT}/batch-report-${theme}-${device}.pdf`;
        writeFileSync(pdfPath, await page.pdf({ format: 'A4', printBackground: true }));
        const text = pdfText(pdfPath);
        expect(text).toContain('11.48');
        expect(text).toContain('2500.0');
        // the paper wraps a long hash over lines: read it back with the line breaks removed
        expect(text.replace(/\s+/g, ''), 'the report hash is printed on the PDF').toContain(hash);
        await expect(page.getByTestId('paper-hash')).toHaveText(hash);

        const stored = JSON.parse(tinker(`$r = App\\Models\\BatchReport::query()->where("report_hash", "${hash}")->sole(); echo json_encode(["request" => $r->request, "reportHash" => $r->report["reportHash"]]);`)) as { request: Record<string, unknown>; reportHash: string };
        const rebuilt = rebuild(stored.request);
        expect(rebuilt.ok).toBe(true);
        expect(rebuilt.report?.reportHash, 'the PDF hash equals the hash re-computed by the engine from the stored inputs').toBe(hash);
        const edited = structuredClone(stored.request) as { quotes: Record<string, { value: string }[]> };
        const first = Object.keys(edited.quotes)[0] as string;
        (edited.quotes[first] as { value: string }[])[0]!.value = '1.00';
        expect(rebuild(edited).report?.reportHash, 'a changed price gives another hash').not.toBe(hash);

        // ---- a hash read off the PDF opens the report -------------------------------------------------------------------------
        await page.goto('/production/orders');
        await page.goto(`/production/batch-reports/${tinker(`echo App\\Models\\BatchReport::query()->where("report_hash", "${hash}")->value("id");`)}`);
        await page.getByTestId('verify-hash').fill(hash.toUpperCase());
        await page.getByTestId('verify-lookup').getByRole('button').click();
        await expect(page.getByTestId('batch-report')).toHaveAttribute('data-hash', hash);
        await page.getByTestId('verify-hash').fill('a'.repeat(64));
        await page.getByTestId('verify-lookup').getByRole('button').click();
        await expect(page.getByTestId('batch-report')).toHaveAttribute('data-hash', hash);

        // ---- the batch page lists it; issuing again is the same document ------------------------------------------------------
        await page.goto(`/production/batches/${batchId(true)}`);
        await expect(page.getByTestId('report-list').locator('li')).toHaveCount(1);
        await page.getByTestId('report-issue').click();
        await expect(page.getByTestId('batch-report')).toHaveAttribute('data-hash', hash);
        await page.goto(`/production/batches/${batchId(true)}`);
        await expect(page.getByTestId('report-list').locator('li')).toHaveCount(1);
        await shot('batch-card-issued', page.getByTestId('batch-report-card'));

        // ---- the batch with no measured density: refused with the gap named, then a flagged draft ---------------------------
        await page.goto(`/production/batches/${batchId(false)}`);
        await page.getByTestId('report-issue').click();
        await expect(page.getByText(/الكثافة|density/i).first()).toBeVisible();
        await expect(page.getByTestId('report-list')).toHaveCount(0);
        await page.getByTestId('report-issue-draft').click();
        await expect(page).toHaveURL(/\/production\/batch-reports\//);
        await expect(page.getByTestId('batch-report')).toHaveAttribute('data-draft', 'yes');
        await expect(page.getByTestId('report-draft')).toBeVisible();
        await expect(page.getByTestId('missing')).toBeVisible();
        await expect(page.getByTestId('total-mass')).toContainText('2500.0');
        await expect(page.getByTestId('report-verification')).toHaveAttribute('data-verified', 'yes');
        await shot('report-draft');

        // ---- the operator sees no recipe and no cost: no card, no page ----------------------------------------------------------
        const reportUrl = `/production/batch-reports/${tinker(`echo App\\Models\\BatchReport::query()->where("report_hash", "${hash}")->value("id");`)}`;
        const operator = await browser.newContext({ viewport });
        const operatorPage = await operator.newPage();
        await signInAs(operator, run, 'production', 'Operator');
        await operatorPage.goto(`/production/batches/${batchId(true)}`);
        await expect(operatorPage.getByTestId('batch-report-card')).toHaveCount(0);
        expect((await operatorPage.goto(reportUrl))?.status()).toBe(403);
        await operator.close();
      });
    });
  }
}
