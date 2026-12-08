import { mkdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { test as base } from '@playwright/test';
import { E2E_OWNER_EMAIL, E2E_OWNER_PASSWORD, E2E_OWNER_STATE, E2E_PORT } from './e2e-env';

/**
 * The `test` every spec imports (instead of the one from '@playwright/test'): the same, except that each parallel worker is signed in as the e2e owner on
 * its OWN server session. One browser state file shared by every worker is one server session shared by every worker, and a flash message or a validation
 * error lives in the session only until the next request: a request of another worker between a POST and the page it redirects to used it up, so a spec
 * that waited for "saved" or "this field is required" failed at random once several specs ran side by side (U-01 made every screen session-bound).
 *
 * A spec that asks for another state (`test.use({ storageState: ... })`, a visitor) keeps it; only the default owner state is swapped for the worker's own.
 */
export const test = base.extend<object, { workerOwnerState: string }>({
  workerOwnerState: [
    async ({ browser }, use, workerInfo) => {
      const path = E2E_OWNER_STATE.replace(/\.json$/, `-w${workerInfo.parallelIndex}.json`);
      mkdirSync(dirname(path), { recursive: true });
      const context = await browser.newContext({ baseURL: `http://127.0.0.1:${E2E_PORT}`, storageState: { cookies: [], origins: [] } });
      try {
        const page = await context.newPage();
        await page.goto('/login');
        await page.getByTestId('login-email').fill(E2E_OWNER_EMAIL);
        await page.getByTestId('login-password').fill(E2E_OWNER_PASSWORD);
        await page.getByTestId('login-submit').click();
        await page.waitForURL((url) => url.pathname === '/');
        await context.storageState({ path });
      } finally {
        await context.close();
      }
      await use(path);
    },
    { scope: 'worker', timeout: 120_000 },
  ],
  storageState: async ({ storageState, workerOwnerState }, use) => {
    await use(typeof storageState === 'string' && resolve(storageState) === resolve(E2E_OWNER_STATE) ? workerOwnerState : storageState);
  },
});

export { expect } from '@playwright/test';
