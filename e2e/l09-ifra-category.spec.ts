import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectRtlAndFits, seedFormulationDemo, setTheme, settle } from './support/kit';

/**
 * L-09: the IFRA check is the same for every category of the imported IFRA guidance, and the editor helps to choose the category.
 * The data is FICTIONAL (database/seeders/IfraCategoryDemoSeeder.php): a fragrance oil, 2 % of each formula, whose certificate says
 * "5a" (lower case, as typed on it) = 2 and "10A" = 10; categories 4, 5A, 5B, 10A imported by the N-03 demo seeder. Hand-computed:
 *   category 5A ("Cat 5a" is read as 5A)  limit 2,  oil 2 %  -> PASS, margin 2 - 2 = 0
 *   category 10A                           limit 10, oil 2 %  -> PASS, margin 10 - 2 = 8
 *   category 4                             no limit on the certificate -> UNKNOWN, never PASS
 * Families (IFRA guidance, E-13): lotion = named 5A; glass_cleaner = inferred 10A (10B possible; the registry carries 10A since E-13); sunscreen = not named, inferred 5B as the stricter of 5A / 5B (E-13 self-review).
 * Screenshots (light and dark, desktop and 390 px, RTL) go to orchestration/evidence/CL1/.
 */
const OUT = 'orchestration/evidence/CL1';

test.describe.configure({ mode: 'serial' });

test.beforeAll(() => {
  seedFormulationDemo();
  execSync('php artisan db:seed --class=IfraCategoryDemoSeeder --force', { cwd: 'apps/api', stdio: 'pipe' });
});

async function openFormula(page: Page, code: string): Promise<void> {
  await page.goto(`/formulas?search=${code}`);
  await page.getByText(code, { exact: true }).first().click();
  await expect(page).toHaveURL(/\/versions\/1\/edit/);
  await expect(page.getByTestId('ifra-block')).toBeVisible();
}

const category = (page: Page) => page.getByTestId('ifra-category');
const row = (page: Page) => page.locator('[data-ifra-result]').first();

test.describe('choosing the IFRA category', () => {
  test('a family the guidance names gets its category as a hint, used with one click and saved on the formula', async ({ page }) => {
    await openFormula(page, 'L09-LOTION');
    const hint = page.getByTestId('ifra-suggestion');
    await expect(hint).toHaveAttribute('data-basis', 'named');
    await expect(hint).toContainText('5A');
    await expect(hint).toContainText('صراحة');
    await expect(page.getByTestId('ifra-suggestion-disagrees')).toHaveCount(0);
    await expect(category(page)).toHaveValue('');
    await expect(row(page)).toHaveAttribute('data-status', 'UNKNOWN');

    await page.getByTestId('ifra-use-suggestion').click();
    await expect(category(page)).toHaveValue('5A');
    await expect(page.getByTestId('ifra-use-suggestion')).toHaveCount(0);
    // The certificate says "5a": the spelling does not matter. 2 % against 2: PASS, margin 0.
    await expect(row(page)).toHaveAttribute('data-status', 'PASS');
    await expect(row(page).getByTestId('ifra-margin')).toContainText('0');

    await page.getByTestId('ifra-save').click();
    await expect(page.getByText('تم حفظ فئة IFRA على التركيبة.').first()).toBeVisible();
    await page.reload();
    await expect(category(page)).toHaveValue('5A');
  });

  test('every category is checked against its own limit, whatever the spelling; one the certificate does not give is UNKNOWN', async ({ page }) => {
    await openFormula(page, 'L09-LOTION');
    await category(page).fill('Cat 5a');
    await expect(row(page)).toHaveAttribute('data-status', 'PASS');
    await expect(page.getByTestId('ifra-unrecognised')).toHaveCount(0);

    await category(page).fill('10A');
    await expect(row(page)).toHaveAttribute('data-status', 'PASS');
    await expect(row(page).getByTestId('ifra-margin')).toContainText('8');

    await category(page).fill('4');
    await expect(row(page)).toHaveAttribute('data-status', 'UNKNOWN');
    await expect(row(page).getByTestId('ifra-gaps')).toBeVisible();

    await category(page).fill('Z9');
    await expect(page.getByTestId('ifra-unrecognised')).toContainText('Z9');
    await expect(row(page)).toHaveAttribute('data-status', 'UNKNOWN');
  });

  test('the picker offers the imported categories by number or wording', async ({ page }) => {
    await openFormula(page, 'L09-LOTION');
    await category(page).fill('5');
    await expect(page.getByRole('option', { name: /5A/ }).first()).toBeVisible();
    await expect(page.getByRole('option', { name: /5B/ }).first()).toBeVisible();
    await page.getByRole('option', { name: /5B/ }).first().click();
    await expect(category(page)).toHaveValue('5B');
  });

  test('an inferred family shows its basis and the other candidates; the registry agrees with the map since E-13, and a family the guidance does not name gets the stricter candidate as an inferred hint', async ({ page }) => {
    await openFormula(page, 'L09-GLASS');
    const hint = page.getByTestId('ifra-suggestion');
    await expect(hint).toHaveAttribute('data-basis', 'inferred');
    await expect(hint).toContainText('10A');
    await expect(hint).toContainText('10B');
    await expect(page.getByTestId('ifra-suggestion-disagrees')).toHaveCount(0);
    await expect(page.getByTestId('ifra-use-suggestion')).toBeVisible();

    await openFormula(page, 'L09-SUNSCREEN');
    const sunscreen = page.getByTestId('ifra-suggestion');
    await expect(sunscreen).toHaveAttribute('data-basis', 'inferred');
    await expect(sunscreen).toContainText('5B');
    await expect(sunscreen).toContainText('5A');
    await expect(page.getByTestId('ifra-use-suggestion')).toBeVisible();
  });
});

for (const theme of ['light', 'dark'] as const) {
  for (const [device, viewport] of [['desktop', { width: 1280, height: 900 }], ['mobile', { width: 390, height: 844 }]] as const) {
    test.describe(`${theme} ${device}`, () => {
      test.use({ viewport, deviceScaleFactor: 2 });

      test('screenshots of the IFRA block', async ({ page }) => {
        await openFormula(page, 'L09-GLASS');
        await setTheme(page, theme);
        await category(page).fill('Cat 10a');
        await expect(row(page)).toHaveAttribute('data-status', 'PASS');
        await expectRtlAndFits(page);
        await category(page).press('Escape');
        await settle(page);
        // Element shot: the sticky totals bar and the saved toast float over the block, so they are hidden for the picture only.
        await page.evaluate(() => {
          for (const el of document.querySelectorAll<HTMLElement>('body *')) {
            const position = getComputedStyle(el).position;
            if ((position === 'fixed' || position === 'sticky') && !el.querySelector('[data-testid="ifra-block"]') && !el.closest('aside')) {
              el.style.visibility = 'hidden';
            }
          }
        });
        await page.getByTestId('ifra-block').screenshot({ path: `${OUT}/l09-ifra-block-glass-${theme}-${device}.png` });

        await openFormula(page, 'L09-LOTION');
        await category(page).fill('5');
        await expect(page.getByRole('option', { name: /5A/ }).first()).toBeVisible();
        await settle(page);
        await category(page).evaluate((el) => el.scrollIntoView({ block: 'start' }));
        await page.evaluate(() => window.scrollBy(0, -140));
        await page.screenshot({ path: `${OUT}/l09-ifra-picker-lotion-${theme}-${device}.png`, fullPage: false });
      });
    });
  }
}
