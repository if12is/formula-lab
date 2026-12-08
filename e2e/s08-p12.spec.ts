import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { withdrawAssistantConsent } from './support/sign-in';
import { expectNoHorizontalScroll, pickOption, setTheme, settle, stamp } from './support/kit';

/**
 * S-08 and P-12 against the scripted stand-in for the model (e2e/support/anthropic-stub.mjs; no key exists, so nothing here was read by a real Claude).
 *
 * S-08: the assistant panel shows every figure of a tool answer as a chip (value, unit, confidence level, link to where it comes from) and its
 * own text holds no figure. P-12: an invented invoice (tests/fixtures/shipping, TEST FIXTURE) is uploaded under the supplier-document consent, the
 * draft shows each value with its quote and what the checks emptied, a person decides every row and confirms: only then a shipment exists.
 * Hand-computed from the fixture: 2000 kg x 1.15 USD = 2300 USD and 1000 kg x 0.98 USD = 980 USD, 3280 USD of goods; freight 450 + insurance 60 = 510 USD.
 * Screenshots (Arabic RTL, light and dark, desktop and 390px phone) go to orchestration/evidence/S-08-P-12/.
 */
const OUT = 'orchestration/evidence/S-08-P-12';
const FIXTURES = 'apps/api/tests/fixtures/shipping';

const artisan = (command: string): string => execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' });
const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();

test.describe.configure({ mode: 'serial' });

// U-01: one shared owner session, so every test starts with nothing allowed.
test.beforeEach(async ({ page }) => {
  await withdrawAssistantConsent(page);
});

test.beforeAll(() => {
  artisan('db:seed --class=FormulationDemoSeeder --force');
  artisan('db:seed --class=ShippingDocumentDemoSeeder --force');
});

const COMPOSITION = /مكونات التركيبة ونسبها/;
const COST = /تكلفة التركيبة وأسعار خاماتها/;
const SUPPLIER_DOCUMENTS = /فواتير الموردين وبوالص الشحن/;

/** The latest version of a seeded demo formula (read only here). DEMO-COST has a price for every material; DEMO-SHAMPOO lacks one. */
const formulaVersionId = (code: string): string => tinker(`echo App\\Models\\FormulaVersion::query()->whereHas("formula", fn ($q) => $q->where("code", "${code}"))->orderByDesc("created_at")->value("id");`);

async function allow(page: Page, labels: RegExp[]): Promise<void> {
  for (const label of labels) {
    await page.getByRole('checkbox', { name: label }).check();
  }
  await page.getByTestId('consent-allow').click();
  await expect(page.getByTestId('consent-granted')).toBeVisible();
}

/** Uploads the fixture invoice through the screen (consenting for the session first) and lands on its draft. */
async function uploadInvoice(page: Page): Promise<void> {
  await page.goto('/shipping-documents');
  await page.getByTestId('ship-docs-upload-open').click();
  await page.getByTestId('ship-docs-file-input').locator('input[type=file]').setInputFiles(`${FIXTURES}/sample-invoice.pdf`);
  await allow(page, [SUPPLIER_DOCUMENTS]);
  await page.getByTestId('ship-docs-upload-submit').click();
  await page.waitForURL(/\/shipping-documents\/[0-9a-f-]{36}$/);
  await expect(page.getByTestId('ship-docs-unconfirmed')).toBeVisible();
}

async function askForChips(page: Page, code = 'DEMO-COST'): Promise<void> {
  await page.goto('/');
  await page.getByTestId('assistant-open').click();
  await expect(page.getByTestId('consent-prompt')).toBeVisible();
  // The prompt first shows the choices, then the consent the server reports: wait for that answer before deciding what to do.
  await page.waitForLoadState('networkidle');
  // A session that already consented to something else (the invoice upload) starts the chat from a clean consent.
  if (await page.getByTestId('consent-revoke').isVisible()) {
    await page.getByTestId('consent-revoke').click();
    await expect(page.getByTestId('consent-prompt')).toHaveAttribute('data-granted', 'no');
  }
  await allow(page, [COMPOSITION, COST]);
  await page.getByTestId('assistant-input').fill(`S08-CHIPS ${formulaVersionId(code)}`);
  await page.getByTestId('assistant-send').click();
  await expect(page.getByTestId('assistant-message-assistant').last()).toContainText('الأرقام قدامك في الشرائح');
  await expect(page.getByTestId('assistant-chips')).toBeVisible();
}

test('S-08: the figures of a tool answer are chips with unit, confidence and a link, and the reply text holds none', async ({ page }) => {
  await askForChips(page);

  // The model's own words carry no digit: every figure is in a chip.
  const reply = await page.getByTestId('assistant-message-assistant').last().locator('> p').innerText();
  expect(reply).not.toMatch(/[0-9٠-٩]/);

  const total = page.getByTestId('assistant-chip-formula_cost');
  await expect(total).toHaveCount(1);
  await expect(total.getByTestId('assistant-chip-value')).toContainText(/\d/);
  await expect(total).toContainText('EGP');

  // One chip per material price, each with its unit, confidence level, source and a link to the material.
  const prices = page.getByTestId('assistant-chip-material_price');
  expect(await prices.count()).toBeGreaterThan(0);
  await expect(prices.first()).toContainText('EGP/kg');
  await expect(prices.first()).toContainText(/L[1-7]/);
  // The chip is the link: it points at the material the price belongs to.
  await expect(prices.first()).toHaveAttribute('href', /\/materials\/[0-9a-f-]{36}/);

  // The call itself is listed with its status.
  await expect(page.getByTestId('assistant-calls')).toContainText('حساب تكلفة التركيبة');
  await expect(page.getByTestId('assistant-call-calculate_formula')).toHaveAttribute('data-status', 'ok');
});

test('S-08: a formula with a price missing gets no total chip: the engine stops and the call says it is missing', async ({ page }) => {
  await askForChips(page, 'DEMO-SHAMPOO');
  await expect(page.getByTestId('assistant-chip-formula_cost')).toHaveCount(0);
  await expect(page.getByTestId('assistant-call-calculate_formula')).toHaveAttribute('data-status', 'missing');
  // The prices the engine did find are still chips with their level.
  await expect(page.getByTestId('assistant-chip-material_price').first()).toContainText(/L[1-7]/);
});

test('P-12: the seeded drafts show quotes and what the checks emptied, and confirming is blocked until every row is decided', async ({ page }) => {
  await page.goto('/shipping-documents');
  await expect(page.getByTestId('ship-docs-list')).toBeVisible();
  await expect(page.getByRole('row').filter({ hasText: 'e2e-demo-bill-of-lading.pdf' })).toHaveCount(1);

  await page.getByRole('row').filter({ hasText: 'e2e-demo-bill-of-lading.pdf' }).getByText('e2e-demo-bill-of-lading.pdf').click();
  await expect(page.getByTestId('ship-docs-review')).toHaveAttribute('data-status', 'extracted');
  await expect(page.getByTestId('ship-docs-unconfirmed')).toBeVisible();
  // The freight figure 480.00 is not in the quoted line and the currency EUR is not on the document: both are listed as missing, not kept.
  await expect(page.getByTestId('ship-docs-missing')).toBeVisible();
  // The gaps are named for a person (the field and its row), never as raw paths into the draft.
  await expect(page.getByTestId('ship-docs-missing')).not.toContainText('charges.1.amount');
  await expect(page.getByTestId('ship-docs-missing')).toContainText('مصروف 1');
  await expect(page.getByTestId('ship-docs-charge-1-amount')).toHaveValue('');
  await expect(page.getByTestId('ship-docs-confirm')).toBeDisabled();
  await expect(page.getByTestId('ship-docs-confirm-hint')).toBeVisible();
});

test('P-12: upload asks for the supplier-document consent, reads the invoice, and a person confirms it into a shipment', async ({ page }) => {
  test.setTimeout(120_000);
  const reference = `E2E-INV-${stamp()}`;
  await page.goto('/shipping-documents');
  await page.getByTestId('ship-docs-upload-open').click();
  await page.getByTestId('ship-docs-file-input').locator('input[type=file]').setInputFiles(`${FIXTURES}/sample-invoice.pdf`);
  // No consent yet: reading is blocked.
  await expect(page.getByTestId('consent-prompt')).toBeVisible();
  await expect(page.getByTestId('ship-docs-upload-submit')).toBeDisabled();
  await allow(page, [SUPPLIER_DOCUMENTS]);
  await expect(page.getByTestId('ship-docs-upload-submit')).toBeEnabled();
  await page.getByTestId('ship-docs-upload-submit').click();

  await page.waitForURL(/\/shipping-documents\/[0-9a-f-]{36}$/);
  await expect(page.getByTestId('ship-docs-review')).toHaveAttribute('data-status', 'extracted');
  // Everything the model read is a draft: no shipment yet, the figures are as printed, each with its quote.
  await expect(page.getByTestId('ship-docs-unconfirmed')).toBeVisible();
  await expect(page.getByTestId('ship-docs-line-1-quantity')).toHaveValue('2000');
  await expect(page.getByTestId('ship-docs-line-1-price')).toHaveValue('1.15');
  await expect(page.getByTestId('ship-docs-line-2-quantity')).toHaveValue('1000');
  await expect(page.getByTestId('ship-docs-line-2-price')).toHaveValue('0.98');
  await expect(page.getByTestId('ship-docs-charge-1-amount')).toHaveValue('450.00');
  await expect(page.getByTestId('ship-docs-charge-2-amount')).toHaveValue('60.00');
  await expect(page.getByTestId('draft-evidence').first()).toBeVisible();
  await expect(page.getByTestId('ship-docs-confirm')).toBeDisabled();

  // The person types a unique reference, decides every row and chooses what the document does not state.
  await page.getByTestId('ship-docs-reference').fill(reference);
  await pickOption(page, page.getByRole('combobox', { name: /مستوى ثقة الأرقام/ }), /معيار|مواصفة|قياسي/);
  for (const row of ['line-1', 'line-2', 'charge-1', 'charge-2']) {
    await page.getByTestId(`ship-docs-${row}-decision`).getByRole('button', { name: 'تأكيد', exact: true }).click();
  }
  await pickOption(page, page.getByTestId('ship-docs-charge-1-basis'), 'الوزن');
  await pickOption(page, page.getByTestId('ship-docs-charge-2-basis'), 'قيمة الفاتورة');
  await expect(page.getByTestId('ship-docs-confirm')).toBeEnabled();
  await page.getByTestId('ship-docs-confirm').click();

  // Now a shipment exists: its landed cost is the engine's, on the shipment screen.
  await page.waitForURL(/\/shipments\/[0-9a-f-]{36}$/);
  await expect(page.getByText(reference, { exact: true }).first()).toBeVisible();
  await expect(page.getByTestId('shipment-cost')).toBeVisible();
  expect(tinker(`echo App\\Models\\Shipment::query()->where("reference", "${reference}")->count();`)).toBe('1');
});

test('P-12: rejecting a draft keeps the reason and creates no shipment', async ({ page }) => {
  await uploadInvoice(page);
  const shipmentsBefore = tinker('echo App\\Models\\Shipment::query()->count();');
  await page.getByTestId('ship-docs-reject-all').click();
  await page.getByTestId('ship-docs-reject-reason').fill('E2E: a fixture bill of lading, not a real shipment.');
  await page.getByTestId('ship-docs-reject-submit').click();
  await expect(page.getByTestId('ship-docs-review')).toHaveAttribute('data-status', 'rejected');
  await expect(page.getByTestId('ship-docs-rejected')).toBeVisible();
  await expect(page.getByTestId('ship-docs-history')).toContainText('E2E: a fixture bill of lading');
  expect(tinker('echo App\\Models\\Shipment::query()->count();')).toBe(shipmentsBefore);
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`screens ${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        test.setTimeout(120_000);
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };

        await page.goto('/shipping-documents');
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('ship-docs-list')).toBeVisible();
        await shot('list');

        await page.getByTestId('ship-docs-upload-open').click();
        await expect(page.getByTestId('consent-prompt')).toBeVisible();
        await shot('upload-consent');
        await page.keyboard.press('Escape');

        // The invoice draft (a fresh reading each run: the stub answers like a model that read the fixture).
        await uploadInvoice(page);
        await shot('review-invoice-draft');

        // A draft with fields the checks emptied: the seeded bill of lading (or its rejected record once the reject test ran).
        await page.goto('/shipping-documents?search=e2e-demo-bill-of-lading');
        await page.getByText('BL-778812').first().click();
        await expect(page.getByTestId('ship-docs-review')).toBeVisible();
        await shot('review-bill-of-lading');

        // The assistant panel with its chips.
        await askForChips(page);
        await shot('assistant-chips');
        await page.getByTestId('consent-revoke').click();
      });
    });
  }
}
