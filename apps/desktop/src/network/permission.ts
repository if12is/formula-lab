/**
 * The user's permission to use the network (one source for sync transport and the update service). Nothing in this app opens a connection
 * unless `allowed()` is true at that moment. It lives in memory only: every launch starts with the network NOT allowed.
 */
export class NetworkPermission {
  private value = false;

  allowed = (): boolean => this.value;

  set(allowed: boolean): void {
    this.value = allowed;
  }
}

/** True for https, and for http only on localhost / 127.0.0.1 (developers and tests). Shared by every network client in the app. */
export function isSecureOrLocalUrl(url: string): boolean {
  return /^https:\/\/[^/\s]/.test(url) || /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?(\/|$)/.test(url);
}
