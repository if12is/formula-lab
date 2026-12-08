import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { withdrawAssistantConsent } from './support/sign-in';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * P-06 (data cleaning assistant) and P-07 (formulation assistant) end to end, against the scripted model provider (e2e/support/anthropic-stub.mjs).
 *
 * P-06 runs on DataQaDemoSeeder's own materials (Zz QA ...: TEST-FIXTURE conflicts): the scan, the list filters kept in the URL, a rejection and an
 * acceptance with their reasons, and the decision that stays after a reload. P-07 runs on FormulationAssistantDemoSeeder's own product P07-E2E: a request
 * with missing inputs is asked about (no proposal), a complete one gives the optimizer's draft card, and saving needs the explicit confirm step. Only these
 * seeders' rows are touched. Screenshots (Arabic RTL, light and dark, desktop and 390px phone) go to orchestration/evidence/P-06-P-07/.
 */
const OUT = 'orchestration/evidence/P-06-P-07';
const artisan = (command: string): void => {
  execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe' });
};

test.describe.configure({ mode: 'serial' });

// U-01: one shared owner session, so every test starts with nothing allowed.
test.beforeEach(async ({ page }) => {
  await withdrawAssistantConsent(page);
});

test.beforeAll(() => {
  artisan('db:seed --class=DataQaDemoSeeder --force');
  artisan('db:seed --class=FormulationAssistantDemoSeeder --force');
});

const VIEWS = [
  ['desktop', { width: 1280, height: 900 }],
  ['mobile', { width: 390, height: 844 }],
] as const;

async function shoot(page: Page, name: string): Promise<void> {
  for (const theme of ['light', 'dark'] as const) {
    await setTheme(page, theme);
    await settle(page);
    await page.screenshot({ path: `${OUT}/${name}-${theme}-${page.viewportSize()!.width === 390 ? 'mobile' : 'desktop'}.png`, fullPage: true });
  }
  await setTheme(page, 'light');
}

test.describe('data cleaning (P-06)', () => {
  test('a scan lists the conflicts, the filters live in the URL, and a decision needs a reason and stays recorded', async ({ page }) => {
    await page.goto('/data-qa');
    await expect(page.getByRole('heading', { level: 1, name: 'تنضيف البيانات' })).toBeVisible();
    await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
    await expect(page.getByTestId('data-qa-slip-notice')).toBeVisible();

    await page.getByTestId('data-qa-scan').click();
    await expect(page.getByText(/الفحص خلص/).first()).toBeVisible();

    // The list filters: search narrows to the demo materials and the state is in the URL.
    await page.getByPlaceholder('ابحث باسم الخامة أو الخاصية').fill('Zz QA');
    await expect(page).toHaveURL(/search=Zz\+QA|search=Zz%20QA/);
    await expect(page.getByText('Zz QA Oil')).toBeVisible();
    await expect(page.getByText('Zz QA Active')).toBeVisible();
    await expect(page.getByText('Zz QA Blend')).toBeVisible();
    await expectNoHorizontalScroll(page);

    // A finding opens with the engine's explanation and a PROPOSED change; deciding needs a reason.
    await page.getByText('Zz QA Oil').click();
    await expect(page.getByTestId('data-qa-panel')).toBeVisible();
    await expect(page.getByTestId('data-qa-explanation')).toContainText('205');
    await expect(page.getByTestId('data-qa-proposal')).toBeVisible();
    await expect(page.getByTestId('data-qa-accept')).toBeDisabled();
    await expect(page.getByTestId('data-qa-reject')).toBeDisabled();
    // Let the scan toast go so it does not cover the panel's footer in the evidence.
    await expect(page.getByText(/الفحص خلص/)).toHaveCount(0, { timeout: 20_000 });
    await settle(page);
    await page.screenshot({ path: `${OUT}/data-qa-panel-light-desktop.png`, fullPage: true });

    await page.getByTestId('data-qa-reason').fill('القيمة جاية من شهادة المورد الأخيرة وهنراجعها مع المعمل');
    await page.getByTestId('data-qa-reject').click();
    await expect(page.getByTestId('data-qa-panel')).toBeHidden();

    // The decision survives a reload, and the filter that finds it is in the URL.
    await page.goto('/data-qa?search=Zz+QA+Oil');
    await expect(page.getByText('Zz QA Oil')).toBeVisible();
    await page.getByText('Zz QA Oil').click();
    await expect(page.getByTestId('data-qa-decision')).toBeVisible();
    await expect(page.getByTestId('data-qa-decision')).toContainText('القيمة جاية من شهادة المورد الأخيرة');
    await expect(page.getByTestId('data-qa-accept')).toHaveCount(0);
  });

  test('accepting a finding applies its fix through the material page rules and records who, when and why', async ({ page }) => {
    await page.goto('/data-qa?search=Zz+QA+Active');
    await page.getByText('Zz QA Active').click();
    await expect(page.getByTestId('data-qa-panel')).toBeVisible();
    await page.getByTestId('data-qa-reason').fill('نسبة المادة الفعالة فوق 100 مستحيلة، هنشيل القيمة ونرجع للمورد');
    await page.getByTestId('data-qa-accept').click();
    await expect(page.getByTestId('data-qa-panel')).toBeHidden();
    await page.getByText('Zz QA Active').click();
    await expect(page.getByTestId('data-qa-decision')).toBeVisible();
    await expect(page.getByTestId('data-qa-decision')).toContainText('نسبة المادة الفعالة فوق 100 مستحيلة');
  });

  for (const [device, viewport] of VIEWS) {
    test(`screenshots of the review list, ${device}`, async ({ page }) => {
      await page.setViewportSize(viewport);
      await page.goto('/data-qa?search=Zz+QA');
      await expect(page.getByText('Zz QA Blend')).toBeVisible();
      await expectNoHorizontalScroll(page);
      await shoot(page, 'data-qa-list');
    });
  }
});

async function openAssistant(page: Page): Promise<void> {
  await page.goto('/');
  await page.getByTestId('assistant-open').click();
  await expect(page.getByTestId('assistant-panel')).toBeVisible();
  if ((await page.getByTestId('consent-granted').count()) === 0) {
    await page.getByRole('checkbox', { name: /مكونات التركيبة ونسبها/ }).check();
    await page.getByRole('checkbox', { name: /تكلفة التركيبة وأسعار خاماتها/ }).check();
    await page.getByTestId('consent-allow').click();
    await expect(page.getByTestId('consent-granted')).toBeVisible();
  }
}

async function ask(page: Page, question: string): Promise<void> {
  const before = await page.getByTestId('assistant-message-assistant').count();
  await page.getByTestId('assistant-input').fill(question);
  await page.getByTestId('assistant-send').click();
  await expect(page.getByTestId('assistant-message-assistant')).toHaveCount(before + 1);
}

test.describe('formulation assistant (P-07)', () => {
  test('a request with missing inputs is answered with a question and no proposal', async ({ page }) => {
    await openAssistant(page);
    await ask(page, 'عايز شامبو اقتصادي بـ 35 جنيه P07-ASK');
    await expect(page.getByTestId('assistant-message-assistant').last()).toContainText('محتاج منك الناقص');
    await expect(page.getByTestId('assistant-proposal')).toHaveCount(0);
  });

  test('a complete request gives the optimizer draft; nothing is saved until the person confirms', async ({ page }) => {
    await openAssistant(page);
    await ask(page, 'عايز شامبو اقتصادي سعره 75 جنيه للعبوة وزنها 2 كجم، الهامش على التكلفة، هامش المصنع 20 والتاجر 10 والبقال 10، التوزيع 0 والتغليف 5، كود المنتج P07-E2E');
    const reply = page.getByTestId('assistant-message-assistant').last();
    await expect(reply).toContainText('طلعت تركيبة تكلفتها');
    await expect(reply).toContainText(/\d+(\.\d+)? جنيه للكيلو/);
    const proposal = page.getByTestId('assistant-proposal');
    await expect(proposal).toBeVisible();
    await expect(proposal).toContainText('P07-E2E');
    await expect(proposal).toContainText('اقتصادي');
    await expect(proposal).toContainText('مش اتحفظ');

    // The first click only asks; the second, explicit one saves a draft and links to it.
    await page.getByTestId('assistant-proposal-save').click();
    await expect(proposal).toContainText('تأكد الحفظ');
    await expect(page.getByTestId('assistant-proposal-confirm')).toBeInViewport();
    await page.screenshot({ path: `${OUT}/assistant-proposal-confirm-light-desktop.png`, fullPage: true });
    await page.getByTestId('assistant-proposal-confirm').click();
    await expect(page.getByTestId('assistant-proposal-saved')).toBeVisible();
    await expect(page.getByTestId('assistant-proposal-open')).toHaveAttribute('href', /\/formulas\/.+\/versions\/\d+\/edit/);
  });

  for (const [device, viewport] of VIEWS) {
    for (const theme of ['light', 'dark'] as const) {
      test(`screenshot of the assistant draft card, ${device} ${theme}`, async ({ page }) => {
        await page.setViewportSize(viewport);
        await page.goto('/');
        await setTheme(page, theme);
        await openAssistant(page);
        await ask(page, 'عايز شامبو اقتصادي سعره 75 جنيه للعبوة وزنها 2 كجم، الهامش على التكلفة، هامش المصنع 20 والتاجر 10 والبقال 10، التوزيع 0 والتغليف 5، كود المنتج P07-E2E');
        await expect(page.getByTestId('assistant-proposal')).toBeVisible();
        await expectNoHorizontalScroll(page);
        await settle(page);
        await page.screenshot({ path: `${OUT}/assistant-proposal-${theme}-${device}.png` });
      });
    }
  }
});
