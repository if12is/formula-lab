import { expect, type Page } from '@playwright/test';
import { test } from './support/session';
import { expectNoHorizontalScroll, setTheme, settle } from './support/kit';

/**
 * U-06: the Content-Security-Policy and the other response headers do not break a single screen. Every screen is opened with a listener for the
 * browser's `securitypolicyviolation` event and a console watcher: no violation may be reported (a blocked inline script, style, font or frame would show
 * here), and the page must still render its content. Read only; Arabic RTL, light and dark, desktop and a 390px phone, screenshots in orchestration/evidence/U-06/.
 */
const OUT = 'orchestration/evidence/U-06';
const SCREENS = ['/', '/formulas', '/materials', '/coa', '/packaging/boms', '/eda', '/production/orders', '/exports'];

async function watchViolations(page: Page): Promise<string[]> {
  const violations: string[] = [];
  page.on('console', (message) => {
    if (message.type() === 'error' && /content security policy/i.test(message.text())) {
      violations.push(message.text());
    }
  });
  await page.addInitScript(() => {
    document.addEventListener('securitypolicyviolation', (event) => {
      (window as unknown as { __csp: string[] }).__csp = [...((window as unknown as { __csp?: string[] }).__csp ?? []), `${event.violatedDirective} ${event.blockedURI}`];
    });
  });

  return violations;
}

const reported = (page: Page): Promise<string[]> => page.evaluate(() => (window as unknown as { __csp?: string[] }).__csp ?? []);

test.describe('U-06 security headers', () => {
  test('every screen loads under the CSP with no violation, and the headers are on the page response', async ({ page }) => {
    const violations = await watchViolations(page);

    for (const path of SCREENS) {
      const response = await page.goto(path);
      expect(response?.status(), path).toBe(200);
      const headers = response!.headers();
      expect(headers['x-content-type-options']).toBe('nosniff');
      expect(headers['referrer-policy']).toBe('strict-origin-when-cross-origin');
      expect(headers['x-frame-options']).toBe('SAMEORIGIN');
      expect(headers['content-security-policy']).toContain("frame-ancestors 'self'");
      expect(headers['content-security-policy']).toMatch(/script-src 'self' 'nonce-[^']+'/);
      await expect(page.locator('main, [role="main"], #app').first()).toBeVisible();
      await settle(page);
      expect(await reported(page), `CSP violations on ${path}`).toEqual([]);
    }

    expect(violations).toEqual([]);
  });

  test('the inline theme script and the routes script run (they carry the nonce), and a form post still works', async ({ page }) => {
    await watchViolations(page);
    await page.goto('/');
    await expect(page.locator('html')).toHaveAttribute('data-mode', /light|dark/);
    // `const Ziggy` of the routes script is a script-scope binding, not a window property.
    expect(await page.evaluate('typeof Ziggy')).toBe('object');
    expect(await page.evaluate(() => Array.from(document.scripts).filter((script) => !script.src && script.nonce !== '').length)).toBeGreaterThan(0);

    await setTheme(page, 'dark');
    await setTheme(page, 'light');
    expect(await reported(page)).toEqual([]);
  });

  for (const device of [
    { name: 'desktop', viewport: { width: 1440, height: 900 } },
    { name: 'mobile', viewport: { width: 390, height: 844 } },
  ]) {
    for (const theme of ['light', 'dark'] as const) {
      test(`evidence screenshot ${device.name} ${theme}`, async ({ page }) => {
        await page.setViewportSize(device.viewport);
        await watchViolations(page);
        await page.goto('/coa');
        await setTheme(page, theme);
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
        await settle(page);
        await expectNoHorizontalScroll(page);
        expect(await reported(page)).toEqual([]);
        await page.screenshot({ path: `${OUT}/coa-csp-${theme}-${device.name}.png`, fullPage: true });
      });
    }
  }
});
