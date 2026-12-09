import { execSync } from 'node:child_process';
import { expect, type Locator, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, pickRecord, setTheme, settle, stamp } from './support/kit';

/**
 * K-09: using a template goes through the engine and the compliance check first, and a check that cannot decide blocks the use and says why.
 * Owner decision 18 (2026-12-07): UNKNOWN blocks with the reason. Three outcomes on the dish liquid template, each hand-checked:
 *  - a water with no composition: the check is UNKNOWN (never PASS), the use is refused and the form names the material and the reason;
 *  - 1.5 % of a salt that is 100 % of a substance the published demo rule limits to 0.5 %: FAIL, refused;
 *  - the same formula with a salt that holds nothing limited: PASS, and the draft formula is created with the water balanced (100 - 14.2 = 85.8).
 * Screenshots (Arabic RTL, light and dark, desktop and 390 px) go to orchestration/evidence/K-02-K-06-K-09/.
 */
const OUT = 'orchestration/evidence/K-02-K-06-K-09';

test.beforeAll(() => {
  execSync('php artisan db:seed --class=FamilyDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
  execSync('php artisan db:seed --class=TemplateUseDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

async function fillUse(page: Page, form: Locator, code: string, water: string, salt: string): Promise<void> {
  await form.getByLabel(/^كود التركيبة/).fill(code);
  await form.getByLabel(/^اسم التركيبة/).fill('K09 dish liquid');
  const pick = async (role: string, material: string): Promise<void> => {
    await pickRecord(page, form.getByRole('combobox', { name: new RegExp(`^خامة سطر ${role}`) }), material);
  };
  await pick('ماء', water);
  await pick('سطحي نشط أنيوني', 'Family demo Anionic base');
  await pick('ملح \\(للزوجة\\)', salt);
  await pick('ضابط pH', 'Family demo Acid');
  await pick('حافظ', 'Family demo Preservative');
  await form.getByRole('textbox', { name: /^نسبة سطر سطحي نشط أنيوني/ }).fill('12');
  await form.getByRole('textbox', { name: /^نسبة سطر ملح/ }).fill('1.5');
  await form.getByRole('textbox', { name: /^نسبة سطر ضابط pH/ }).fill('0.2');
  await form.getByRole('textbox', { name: /^نسبة سطر حافظ/ }).fill('0.5');
}

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('UNKNOWN blocks with the reason, FAIL blocks, PASS creates the draft', async ({ page }) => {
        const code = `K09-${theme}-${device}-${stamp()}`.toUpperCase();
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };

        await page.goto('/templates/dish_liquid_basic');
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await page.getByTestId('use-template').click();
        const form = page.getByTestId('use-template-form');

        // 1. UNKNOWN: the water has no composition.
        await fillUse(page, form, code, 'K09 Unknown water', 'Family demo Salt');
        await page.getByTestId('use-template-submit').click();
        const error = page.getByTestId('use-template-error');
        await expect(error).toBeVisible();
        await expect(error).toContainText('غير معروف');
        await expect(error).toContainText('K09 Unknown water');
        await expect(error).toContainText('تركيب الخامة غير مسجل');
        await expect(error).not.toContainText(':reasons');
        await expect(page).toHaveURL(/\/templates\/dish_liquid_basic/);
        await error.scrollIntoViewIfNeeded();
        await shot('use-blocked-unknown');

        // 2. FAIL: 1.5 % of a 100 % limited substance against a 0.5 % limit.
        await pickRecord(page, form.getByRole('combobox', { name: /^خامة سطر ماء/ }), 'Family demo Water');
        await pickRecord(page, form.getByRole('combobox', { name: /^خامة سطر ملح/ }), 'K09 Limited salt');
        await page.getByTestId('use-template-submit').click();
        await expect(error).toContainText('قاعدة مطابقة بتفشل');
        await expect(error).not.toContainText('غير معروف');
        await error.scrollIntoViewIfNeeded();
        await shot('use-blocked-fail');

        // 3. PASS: a salt with nothing limited. The draft exists, with the water balanced to 85.8.
        await pickRecord(page, form.getByRole('combobox', { name: /^خامة سطر ملح/ }), 'Family demo Salt');
        await page.getByTestId('use-template-submit').click();
        await expect(page).toHaveURL(/\/formulas\/[0-9a-f-]{36}\/versions\/1\/edit/);
        await expect(page.getByRole('textbox', { name: 'نسبة السطر 1' })).toHaveValue('85.8');
        await expect(page.getByTestId('sum')).toContainText('100');
        await shot('use-created-draft');
      });
    });
  }
}
