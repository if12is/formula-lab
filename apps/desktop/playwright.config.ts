import { defineConfig } from '@playwright/test';

/**
 * Electron end-to-end (S-09): drives the REAL built app (dist/main.cjs) with Playwright's _electron launcher.
 * Needs a display: on a headless Linux box run `xvfb-run -a pnpm --filter @fl/desktop test:electron`.
 * NODE_OPTIONS must not carry Node-only flags such as --use-openssl-ca (Electron refuses them): the spec clears it for the app it starts.
 */
export default defineConfig({
  testDir: 'tests/electron',
  workers: 1,
  timeout: 120_000,
  reporter: [['list']],
  use: { trace: 'off' },
});
