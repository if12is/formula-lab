import { defineConfig, devices } from '@playwright/test';
import { E2E_GATE_PORT, E2E_LICENSE_PORT, E2E_OWNER_STATE, E2E_PORT, E2E_PROVIDER_PORT, e2eServerEnv } from './e2e/support/e2e-env';
import { E2E_LICENSE_PATH, E2E_LICENSE_PUBLIC_KEY } from './e2e/support/e2e-license';

const EXCLUSIVE = [/j09-n08-evidence\.spec\.ts/, /currency\.spec\.ts/, /core-journey\.spec\.ts/];

// The spec workers shell out to artisan (seeders, tinker) too: they must hit the same disposable database as the server.
Object.assign(process.env, e2eServerEnv());

export default defineConfig({
  testDir: 'e2e',
  globalSetup: './e2e/support/global-setup.ts',
  fullyParallel: true,
  reporter: 'list',
  // U-01: every spec starts signed in as the owner (the state global-setup saved after one real sign-in); a spec that needs a visitor or another role says so.
  use: { baseURL: `http://127.0.0.1:${E2E_PORT}`, trace: 'off', storageState: E2E_OWNER_STATE },
  // One database serves every worker. A spec that rewrites rows other specs read runs alone, after everything else, in a chain:
  // currency.spec wipes and re-adds every exchange rate (the tiers/ladder/home numbers read the USD rate), and j09-n08-evidence
  // clears and rewrites the EDA checklist entries that j09-n08.spec walks through. Run in parallel they gave wrong costs and missing validation.
  projects: [
    { name: 'chromium', use: { ...devices['Desktop Chrome'] }, testIgnore: EXCLUSIVE },
    { name: 'exclusive-eda', use: { ...devices['Desktop Chrome'] }, testMatch: /j09-n08-evidence\.spec\.ts/, dependencies: ['chromium'] },
    { name: 'exclusive-rates', use: { ...devices['Desktop Chrome'] }, testMatch: /currency\.spec\.ts/, dependencies: ['exclusive-eda'] },
    // core-journey seeds active, priced materials with an active matter: they join the optimizer's pool, which tiers-ladder-dashboard reads,
    // so the journey runs alone, last. (The tie-break failure that used to come with a larger pool was fixed in BF-1.)
    { name: 'exclusive-journey', use: { ...devices['Desktop Chrome'] }, testMatch: /core-journey\.spec\.ts/, dependencies: ['exclusive-rates'] },
  ],
  webServer: [
    {
      // The scripted model provider the assistant specs talk to (P-08, P-10).
      command: `node e2e/support/anthropic-stub.mjs ${E2E_PROVIDER_PORT}`,
      url: `http://127.0.0.1:${E2E_PROVIDER_PORT}/up`,
      reuseExistingServer: false,
      timeout: 30_000,
    },
    {
      command: `pnpm --filter @fl/api build && php artisan serve --host 127.0.0.1 --port ${E2E_PORT}`,
      cwd: 'apps/api',
      url: `http://127.0.0.1:${E2E_PORT}`,
      // A reused server could point at another database: the clean-DB run always starts its own.
      reuseExistingServer: false,
      env: e2eServerEnv(),
      timeout: 180_000,
    },
    {
      // Same app and database with the terms-of-use gate on (S-16). The build above has finished before it is needed.
      command: `php artisan serve --host 127.0.0.1 --port ${E2E_GATE_PORT}`,
      cwd: 'apps/api',
      url: `http://127.0.0.1:${E2E_GATE_PORT}/up`,
      reuseExistingServer: false,
      // LANDING_WHATSAPP is a TEST-FIXTURE (W-05): an obviously fake number, so the landing page's configured call-to-action can be exercised; the product ships none.
      env: { ...e2eServerEnv(), TERMS_GATE_ENFORCED: 'true', LANDING_WHATSAPP: '201000000000' },
      timeout: 180_000,
    },
    {
      // Same app and database with the plan enforced (W-01/U-09), trusting the fixture public key and reading the license file e2e/w01-u09-license.spec.ts rewrites.
      command: `php artisan serve --host 127.0.0.1 --port ${E2E_LICENSE_PORT}`,
      cwd: 'apps/api',
      url: `http://127.0.0.1:${E2E_LICENSE_PORT}/up`,
      reuseExistingServer: false,
      env: { ...e2eServerEnv(), LICENSE_ENFORCE: 'true', LICENSE_PUBLIC_KEY: E2E_LICENSE_PUBLIC_KEY, LICENSE_PATH: E2E_LICENSE_PATH },
      timeout: 180_000,
    },
  ],
});
