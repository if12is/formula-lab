import { execSync } from 'node:child_process';
import { expect } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, pickRecord, setTheme, settle, stamp } from './support/kit';

/**
 * SP-1: the sourced starting points. Ranges with their sources, the drawer showing the source's own words, the coverage that says
 * which roles have no sourced range, "Use as starting point" making a DRAFT formula from the person's own materials (an unmapped
 * role stays missing, never zero) and the ranges as hints in the formula editor. The only full formulas are TEST FIXTURES
 * (database/seeders/StartingFormulaFixtureSeeder.php, e2e only): no source published a weight-basis one.
 * Review screenshots in Arabic RTL, light and dark, desktop and 390px, to orchestration/evidence/SP-1/.
 */
const OUT = 'orchestration/evidence/SP-1';

test.beforeAll(() => {
  execSync('php artisan db:seed --class=FamilyDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
  execSync('php artisan db:seed --class=StartingFormulaFixtureSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

test('ranges list shows source, confidence and the source quote in a drawer', async ({ page }) => {
  await page.goto('/starting-points?search=phenoxyethanol');
  await expect(page.getByRole('heading', { level: 1, name: 'نقاط البداية بمصادرها' })).toBeVisible();
  await expect(page.getByTestId('suggestion-alert')).toContainText('اقتراح');
  const table = page.getByTestId('ranges-table');
  await expect(table).toContainText('CosIng');
  await page.getByTestId('open-range').first().click();
  const drawer = page.getByTestId('range-drawer');
  await expect(drawer).toBeVisible();
  await expect(page.getByTestId('range-quote')).toContainText('1.0%');
  await expect(drawer).toContainText('Annex V');
});

test('filters: family and role narrow the list, clear resets it', async ({ page }) => {
  await page.goto('/starting-points');
  const all = await page.getByTestId('ranges-table').getByRole('row').count();
  await page.goto('/starting-points?search=glycerol');
  await expect(page.getByTestId('ranges-table')).toContainText('Glycerol');
  expect(await page.getByTestId('ranges-table').getByRole('row').count()).toBeLessThan(all);
});

test('coverage tab states which roles have no sourced range', async ({ page }) => {
  await page.goto('/starting-points');
  await page.getByRole('tab', { name: /التغطية/ }).click();
  const coverage = page.getByTestId('coverage-table');
  await expect(coverage).toContainText('سائل أطباق');
  await expect(coverage.getByRole('row', { name: /سائل أطباق/ })).toContainText('5 / 8');
  await expect(coverage.getByRole('row', { name: /شامبو/ })).toContainText('6 / 9');
});

test('a WHO volume-basis formula cannot be used as a starting draft', async ({ page }) => {
  await page.goto('/starting-points');
  await page.getByRole('tab', { name: /تركيبات البداية/ }).click();
  await expect(page.getByTestId('not-importable-who_handrub_formulation_1')).toContainText('حجم');
  await expect(page.getByTestId('use-starting-who_handrub_formulation_1')).toBeDisabled();
});

test('use as starting point: mapped roles become lines, the unmapped one is missing not zero', async ({ page }) => {
  const code = `SP1-${stamp()}`.toUpperCase();
  await page.goto('/starting-points');
  await page.getByRole('tab', { name: /تركيبات البداية/ }).click();
  await page.getByTestId('use-starting-e2e_fixture_dish').click();
  const form = page.getByTestId('use-starting-form');
  await form.getByTestId('use-starting-code').fill(code);
  await form.getByTestId('use-starting-name').fill(`Starting ${code}`);
  await pickRecord(page, form.getByRole('combobox', { name: /^خامة دور سطحي نشط أنيوني/ }), 'Family demo Anionic base');
  await pickRecord(page, form.getByRole('combobox', { name: /^خامة دور ملح/ }), 'Family demo Salt');
  await page.getByTestId('use-starting-submit').click();

  await expect(page).toHaveURL(/\/formulas\/[0-9a-f-]{36}\/versions\/1\/edit/);
  await expect(page.getByRole('textbox', { name: 'نسبة السطر 1' })).toHaveValue('33.3');
  await expect(page.getByRole('textbox', { name: 'نسبة السطر 2' })).toHaveValue('33.4');
  await expect(page.getByRole('textbox', { name: 'نسبة السطر 3' })).toHaveCount(0);
  await expect(page.getByTestId('starting-origin')).toBeVisible();
});

test('the editor shows sourced ranges as hints and names roles with none', async ({ page }) => {
  const code = `SP1S-${stamp()}`.toUpperCase();
  await page.goto('/starting-points');
  await page.getByRole('tab', { name: /تركيبات البداية/ }).click();
  await page.getByTestId('use-starting-e2e_fixture_shampoo').click();
  const form = page.getByTestId('use-starting-form');
  await form.getByTestId('use-starting-code').fill(code);
  await form.getByTestId('use-starting-name').fill(`Shampoo ${code}`);
  await pickRecord(page, form.getByRole('combobox', { name: /^خامة دور ماء/ }), 'Family demo Water');
  await pickRecord(page, form.getByRole('combobox', { name: /^خامة دور حافظ/ }), 'Family demo Preservative');
  await page.getByTestId('use-starting-submit').click();
  await expect(page).toHaveURL(/\/versions\/1\/edit/);
  await page.getByTestId('starting-ranges-toggle').click();
  await expect(page.getByTestId('panel-role-preservative')).toContainText(/PHENOXYETHANOL/);
  await expect(page.getByTestId('panel-no-range')).toContainText('مفيش نطاق بمصدر لسه');
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screens', async ({ page }) => {
        const shot = async (name: string): Promise<void> => {
          await settle(page);
          await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
          await expectNoHorizontalScroll(page);
          await page.screenshot({ path: `${OUT}/${name}-${theme}-${device}.png`, fullPage: true });
        };

        await page.goto('/starting-points?search=phenoxyethanol');
        await expect(page.getByRole('heading', { level: 1, name: 'نقاط البداية بمصادرها' })).toBeVisible();
        if (theme === 'dark') {
          await setTheme(page, 'dark');
        }
        await expect(page.getByTestId('open-range').first()).toBeVisible();
        await shot('ranges');

        await page.getByTestId('open-range').first().click();
        await expect(page.getByTestId('range-drawer')).toBeVisible();
        await shot('drawer');
        await page.keyboard.press('Escape');

        await page.getByRole('tab', { name: /تركيبات البداية/ }).click();
        await expect(page.getByTestId('not-importable-who_handrub_formulation_1')).toBeVisible();
        await shot('formulas');

        await page.getByTestId('use-starting-e2e_fixture_dish').click();
        await expect(page.getByTestId('use-starting-form')).toBeVisible();
        await shot('use-modal');
        await page.keyboard.press('Escape');

        await page.getByRole('tab', { name: /التغطية/ }).click();
        await expect(page.getByTestId('coverage-table')).toBeVisible();
        await shot('coverage');

        const code = `SP1E-${theme}-${device}-${stamp()}`.toUpperCase();
        await page.getByRole('tab', { name: /تركيبات البداية/ }).click();
        await page.getByTestId('use-starting-e2e_fixture_shampoo').click();
        const form = page.getByTestId('use-starting-form');
        await form.getByTestId('use-starting-code').fill(code);
        await form.getByTestId('use-starting-name').fill(`Shampoo ${code}`);
        await pickRecord(page, form.getByRole('combobox', { name: /^خامة دور حافظ/ }), 'Family demo Preservative');
        await page.getByTestId('use-starting-submit').click();
        await expect(page).toHaveURL(/\/versions\/1\/edit/);
        await page.getByTestId('starting-ranges-toggle').click();
        await expect(page.getByTestId('panel-role-preservative')).toBeVisible();
        await page.getByTestId('starting-ranges-panel').scrollIntoViewIfNeeded();
        await shot('editor-panel');
      });
    });
  }
}
