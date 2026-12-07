import { resolveServerUrl } from './server-url.ts';

/** Application id placeholder: the owner has not chosen the Play Store id yet (HUMAN-TODO S-10), so this is a development id, not a product decision. */
export const DEV_APP_ID = 'app.formulalab.mobile.dev';
export const APP_NAME = 'Formula Lab';
/** Appended to the WebView user agent so server logs can tell the shell from a browser (no behaviour changes on it). */
export const USER_AGENT_SUFFIX = 'FormulaLabMobile/0.1';
/** The local page the WebView shows when the server cannot be reached (built by scripts/build-www.mjs). */
export const OFFLINE_PAGE = 'offline.html';

export interface Env {
  FL_SERVER_URL?: string;
  FL_APP_ID?: string;
}

/**
 * The Capacitor configuration as plain data (capacitor.config.ts only hands it over): the server URL comes from the environment and is validated
 * by resolveServerUrl; the id comes from FL_APP_ID until the owner decides it.
 */
export function buildCapacitorSettings(env: Env) {
  const server = resolveServerUrl(env.FL_SERVER_URL);

  return {
    appId: env.FL_APP_ID?.trim() || DEV_APP_ID,
    appName: APP_NAME,
    webDir: 'www',
    appendUserAgent: USER_AGENT_SUFFIX,
    server: {
      url: server.url,
      cleartext: server.cleartext,
      errorPath: OFFLINE_PAGE,
      // The shell may only ever navigate inside the configured origin: a link to another host opens outside the app.
      allowNavigation: [server.hostname],
    },
    android: {
      allowMixedContent: false,
      webContentsDebuggingEnabled: false,
      // Android 15+ draws edge to edge: let Capacitor inset the WebView by the system bars (the kit's 100dvh shell then needs no safe-area padding of its own).
      adjustMarginsForEdgeToEdge: 'auto' as const,
    },
  };
}
