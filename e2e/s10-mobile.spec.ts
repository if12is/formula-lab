import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle, stamp } from './support/kit';
import { signInAsOperator, signInAsQualityManager } from './support/sign-in';

/**
 * S-10, the Android app's three read-only views in a phone viewport. The Capacitor shell is a WebView over this same web app (apps/mobile), so
 * what has to hold is the web app itself at 390px: the formulas list and detail, the approved production orders, and the operator's weighing sheet
 * each (a) fit the width with no sideways scroll, (b) keep every control a thumb can hit at 44 CSS px or more, and (c) stay RTL with safe-area
 * padding available (viewport-fit=cover). Reads the seeded DEMO-PROD data (ProductionDemoSeeder) and changes nothing.
 * Screenshots go to orchestration/evidence/S-10/.
 */
const OUT = 'orchestration/evidence/S-10';
const MIN_TARGET = 44;

/**
 * Visible controls of the page whose box is smaller than 44 x 44 CSS px. Inline links inside running text are exempt (WCAG 2.5.8 inline exception);
 * a control that is a block of its own (button, field, row link, tab, menu item) is not. The thumb-hit area is the element's own box.
 */
async function smallTargets(page: Page): Promise<string[]> {
  return page.evaluate((min) => {
    const selector = 'a[href], button, input:not([type=hidden]), select, textarea, [role=button], [role=tab], [role=combobox], [role=menuitem], [role=checkbox], [role=switch], summary';
    const small: string[] = [];
    document.querySelectorAll<HTMLElement>(selector).forEach((element) => {
      const style = getComputedStyle(element);
      const box = element.getBoundingClientRect();
      if (style.visibility === 'hidden' || style.display === 'none' || box.width === 0 || box.height === 0) {
        return;
      }
      // sr-only skip links, and anything clipped away from the screen
      if (element.closest('[aria-hidden="true"]') || box.right < 0 || box.left > window.innerWidth) {
        return;
      }
      // the keyboard skip link is not a touch target
      if (element.matches('a[href^="#"]')) {
        return;
      }
      if (element.matches('a') && element.closest('p, h1, h2, h3, h4') && style.display === 'inline') {
        return;
      }
      if (box.width + 0.5 < min || box.height + 0.5 < min) {
        const label = (element.getAttribute('aria-label') || element.textContent || element.getAttribute('name') || '').trim().replace(/\s+/g, ' ').slice(0, 40);
        small.push(`${element.tagName.toLowerCase()}[${label}] ${Math.round(box.width)}x${Math.round(box.height)}`);
      }
    });

    return small;
  }, MIN_TARGET);
}

for (const theme of ['light', 'dark'] as const) {
  test.describe(`${theme} phone 390px`, () => {
    test.use({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true, actionTimeout: 30_000 });

    test('formulas list and detail, approved production orders and the weighing sheet fit a phone with thumb-sized controls', async ({ page, context }) => {
      test.setTimeout(240_000);
      const run = `${stamp()}-s10-${theme}`;
      const check = async (name: string): Promise<void> => {
        await settle(page);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await expectNoHorizontalScroll(page);
        expect(await smallTargets(page), `controls under ${MIN_TARGET}px on ${name}`).toEqual([]);
        await page.screenshot({ path: `${OUT}/${name}-${theme}-390.png`, fullPage: true });
      };

      await signInAsQualityManager(context, run);

      // the viewport meta is what lets the shell's notch / gesture bar insets reach the page
      await page.goto('/formulas');
      await expect(page.locator('meta[name="viewport"]')).toHaveAttribute('content', /viewport-fit=cover/);
      if (theme === 'dark') {
        await setTheme(page, 'dark');
      }

      // ---- formulas: list, search, detail ---------------------------------------------------------------------------------
      await page.goto('/formulas?search=DEMO-PROD');
      await expect(page.getByRole('heading', { level: 1, name: 'التركيبات' })).toBeVisible();
      await expect(page.getByText('DEMO-PROD').first()).toBeVisible();
      await check('formulas-list');

      await page.getByText('DEMO-PROD', { exact: true }).first().click();
      await expect(page).toHaveURL(/\/formulas\/[0-9a-f-]{36}(\/versions\/\d+\/edit)?$/);
      await check('formula-detail');

      // ---- production orders: only the approved ones ----------------------------------------------------------------------
      await page.goto('/production/orders?search=PO-2026');
      await expect(page.getByRole('heading', { level: 1, name: 'أوامر الإنتاج' })).toBeVisible();
      await expect(page.getByText('PO-2026-0002').first()).toBeVisible();
      await check('orders-list');

      await page.getByText('PO-2026-0002').first().click();
      await expect(page).toHaveURL(/\/production\/orders\/[0-9a-f-]{36}$/);
      await expect(page.getByTestId('sheet-card')).toBeVisible();
      await check('order-detail');

      // ---- the weighing sheet, as the operator (weights only, no prices) ---------------------------------------------------
      await page.getByTestId('open-weighing').click();
      const sheet = page.getByTestId('weighing-sheet');
      await expect(sheet).toBeVisible();
      await expect(sheet.locator('[data-weigh]').first()).toContainText('2162');
      await check('weighing-sheet');
      await expect(page.getByText('ج.م')).toHaveCount(0);
    });
  });
}

test('the weighing sheet shows an operator weights and no prices on a phone', async ({ page, context }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signInAsOperator(context, `${stamp()}-s10-op`);
  await page.goto('/production/orders?search=PO-2026');
  await page.getByText('PO-2026-0002').first().click();
  await page.getByTestId('open-weighing').click();
  await expect(page.getByTestId('weighing-sheet').locator('[data-weigh]').first()).toContainText('2162');
  await expect(page.getByText('18.4573')).toHaveCount(0);
  await expect(page.getByText('ج.م')).toHaveCount(0);
  await expectNoHorizontalScroll(page);
});
