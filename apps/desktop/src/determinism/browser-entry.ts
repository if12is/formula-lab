import { collect } from './collect';

// Runs in a page with no Node: the result is left on `window` for the host (Electron or Playwright) to read.
(window as unknown as { __DETERMINISM__: unknown }).__DETERMINISM__ = {
  report: collect(),
  runtime: { userAgent: navigator.userAgent, hasProcess: typeof (globalThis as { process?: unknown }).process !== 'undefined', locale: Intl.DateTimeFormat().resolvedOptions().locale, timeZone: Intl.DateTimeFormat().resolvedOptions().timeZone },
};
