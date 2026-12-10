/**
 * GitHub Releases serves every asset through a redirect to its CDN, so the update transport must follow redirects. It does so by hand, so
 * that EVERY hop is re-checked with the same rule as the first URL (https, or http on localhost): a redirect can never downgrade to plain http.
 */
import { isSecureOrLocalUrl } from '../network/permission';
import { UpdateError } from './manifest';
import type { UpdateFetch, UpdateFetchResponse } from './service';

export interface RawResponse extends UpdateFetchResponse {
  headers: { get(name: string): string | null };
}
export type RawFetch = (url: string, init: { redirect: 'manual' }) => Promise<RawResponse>;

const REDIRECT_STATUSES = new Set([301, 302, 303, 307, 308]);
const MAX_HOPS = 5;

export function secureRedirectFetch(raw: RawFetch): UpdateFetch {
  return async (url) => {
    let current = url;
    for (let hop = 0; hop <= MAX_HOPS; hop += 1) {
      const response = await raw(current, { redirect: 'manual' });
      if (!REDIRECT_STATUSES.has(response.status)) {
        return response;
      }
      const location = response.headers.get('location');
      if (location === null || location === '') {
        throw new UpdateError('redirect_invalid', current);
      }
      const next = new URL(location, current).toString();
      if (!isSecureOrLocalUrl(next)) {
        throw new UpdateError('insecure_url', next);
      }
      current = next;
    }
    throw new UpdateError('too_many_redirects', url);
  };
}
