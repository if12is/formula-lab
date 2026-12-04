/**
 * The network side of sync (V-07), kept apart from the outbox so every rule about WHAT is sent stays testable without a network. The licence is
 * the credential (U-09): `Authorization: Licence <base64 of the .lic file>` plus `X-Device-Id`; it is a bearer secret, so the base URL must be
 * https (plain http is refused except for localhost, which a developer uses).
 *
 * Nothing here opens a connection unless the caller said the user allowed the network (`networkAllowed()`), and `fetch` is injected, so tests
 * never touch a socket.
 */
import type { ChangesPage, PushBatch, PushResponse } from './types';

export class TransportError extends Error {
  constructor(public readonly code: string, public readonly status: number | null = null, detail = '') {
    super(detail === '' ? code : `${code}: ${detail}`);
    this.name = 'TransportError';
  }
}

export type FetchLike = (url: string, init: { method: string; headers: Record<string, string>; body?: string }) => Promise<{ ok: boolean; status: number; json(): Promise<unknown> }>;

export interface TransportConfig {
  baseUrl: string;
  /** The text of the .lic file. */
  licence: () => string | null;
  deviceId: () => string;
  /** The user's permission to use the network right now. */
  networkAllowed: () => boolean;
  fetch: FetchLike;
  encodeBase64: (text: string) => string;
}

export interface SyncTransport {
  push(batch: PushBatch): Promise<PushResponse>;
  pull(since: number): Promise<ChangesPage>;
}

export function createTransport(config: TransportConfig): SyncTransport {
  const base = config.baseUrl.replace(/\/+$/, '');
  if (!/^https:\/\//.test(base) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?(\/|$)/.test(base)) {
    throw new TransportError('insecure_base_url', null, 'the licence is a bearer secret: use https');
  }

  async function call(method: 'GET' | 'POST', path: string, body?: unknown): Promise<unknown> {
    if (!config.networkAllowed()) {
      throw new TransportError('network_not_allowed');
    }
    const licence = config.licence();
    if (licence === null) {
      throw new TransportError('no_licence');
    }
    const response = await config.fetch(`${base}${path}`, {
      method,
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Licence ${config.encodeBase64(licence)}`, 'X-Device-Id': config.deviceId() },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
      throw new TransportError('http_error', response.status);
    }
    return response.json();
  }

  return {
    push: async (batch) => (await call('POST', '/api/sync/push', batch)) as PushResponse,
    pull: async (since) => (await call('GET', `/api/sync/pull?since=${since}`)) as ChangesPage,
  };
}
