/**
 * The one place that decides which server the Android shell may talk to. The app is a thin WebView over the same web app, so the only
 * setting is the server URL, and it is read at sync time from the environment (FL_SERVER_URL): never from a file in the bundle.
 *
 * Rules (no secrets in the bundle, no clear text over a network):
 *  - https is required; plain http only for loopback hosts (localhost, 127.0.0.1, [::1]) and 10.0.2.2, the Android emulator's alias for the
 *    developer machine's loopback;
 *  - no user:password in the URL, no query string and no fragment (a token there would be baked into the APK);
 *  - the result is the bare origin plus an optional path prefix, without a trailing slash.
 */
export class ServerUrlError extends Error {
  readonly code: 'missing' | 'invalid' | 'insecure' | 'credentials' | 'query';

  // No constructor parameter property: scripts/build-www.mjs runs this file with Node's type stripping, which does not support them.
  constructor(code: 'missing' | 'invalid' | 'insecure' | 'credentials' | 'query', message: string) {
    super(message);
    this.name = 'ServerUrlError';
    this.code = code;
  }
}

/** Hosts where clear-text http is allowed: this machine only (the Android emulator reaches the host's loopback as 10.0.2.2). */
const LOOPBACK_HOSTS = new Set(['localhost', '127.0.0.1', '[::1]', '10.0.2.2']);

export interface ResolvedServer {
  /** Normalised URL the WebView loads (no trailing slash). */
  url: string;
  hostname: string;
  /** True only for a loopback http URL: the Android manifest must then allow clear text (Capacitor `server.cleartext`). */
  cleartext: boolean;
}

export function resolveServerUrl(raw: string | undefined | null): ResolvedServer {
  const value = (raw ?? '').trim();
  if (value === '') {
    throw new ServerUrlError('missing', 'FL_SERVER_URL is not set');
  }

  let parsed: URL;
  try {
    parsed = new URL(value);
  } catch {
    throw new ServerUrlError('invalid', `FL_SERVER_URL is not a URL: ${value}`);
  }

  if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') {
    throw new ServerUrlError('invalid', `FL_SERVER_URL must be http(s): ${parsed.protocol}`);
  }
  if (parsed.username !== '' || parsed.password !== '') {
    throw new ServerUrlError('credentials', 'FL_SERVER_URL must not carry a user name or password');
  }
  if (parsed.search !== '' || parsed.hash !== '') {
    throw new ServerUrlError('query', 'FL_SERVER_URL must not carry a query string or fragment');
  }

  const loopback = LOOPBACK_HOSTS.has(parsed.hostname);
  if (parsed.protocol === 'http:' && !loopback) {
    throw new ServerUrlError('insecure', `FL_SERVER_URL must be https (http is allowed for localhost only): ${parsed.hostname}`);
  }

  return {
    url: `${parsed.origin}${parsed.pathname.replace(/\/+$/, '')}`,
    hostname: parsed.hostname,
    cleartext: parsed.protocol === 'http:',
  };
}
