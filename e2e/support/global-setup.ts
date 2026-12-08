import { execSync } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { dirname } from 'node:path';
import { chromium } from '@playwright/test';
import { E2E_DATABASE, E2E_DEMO_SEEDERS, E2E_OWNER_EMAIL, E2E_OWNER_PASSWORD, E2E_OWNER_STATE, E2E_PORT, e2eServerEnv } from './e2e-env';

/**
 * Every `pnpm e2e` starts from the same database: migrate:fresh --seed, then the demo seeders. It only ever touches the
 * disposable E2E database (never the dev one): the name is forced here and checked against what Laravel really connected to.
 */
export default async function globalSetup(): Promise<void> {
  const env = { ...process.env, ...e2eServerEnv(), APP_ENV: 'local' };
  const artisan = (command: string): string => execSync(`php artisan ${command}`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8', env });

  const connected = artisan(`tinker --execute='echo DB::connection()->getDatabaseName();'`).trim();
  if (connected !== E2E_DATABASE || !connected.endsWith('_e2e')) {
    throw new Error(`Refusing to wipe "${connected}": the e2e run only resets ${E2E_DATABASE}.`);
  }

  artisan('migrate:fresh --seed --force');
  for (const seeder of E2E_DEMO_SEEDERS) {
    artisan(`db:seed --class=${seeder} --force`);
  }

  // U-01: every screen is behind sign-in. The app seeds no account, so the run makes its owner the way a real installation does (the password goes through an
  // environment variable, not the command line), then signs in ONCE through the real screen and keeps the browser state every spec starts from.
  execSync(`php artisan user:create-owner --name="E2E Owner" --email=${E2E_OWNER_EMAIL} --password-env=E2E_OWNER_PASSWORD_ARG`, {
    cwd: 'apps/api',
    stdio: 'pipe',
    env: { ...env, E2E_OWNER_PASSWORD_ARG: E2E_OWNER_PASSWORD },
  });
  mkdirSync(dirname(E2E_OWNER_STATE), { recursive: true });
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage({ baseURL: `http://127.0.0.1:${E2E_PORT}` });
    await page.goto('/login');
    await page.getByTestId('login-email').fill(E2E_OWNER_EMAIL);
    await page.getByTestId('login-password').fill(E2E_OWNER_PASSWORD);
    await page.getByTestId('login-submit').click();
    await page.waitForURL((url) => url.pathname === '/');
    await page.context().storageState({ path: E2E_OWNER_STATE });
  } finally {
    await browser.close();
  }
}
