/**
 * Reads db/update-config.json. Anything missing or malformed means "off": updating is opt-in, there is no default feed and no default interval
 * (the owner decides: orchestration/HUMAN-TODO.md, V-06).
 */
export type UpdateChannel = 'stable' | 'beta';

export interface UpdateConfig {
  enabled: boolean;
  channel: UpdateChannel;
  /** Base URL of the feed; the manifest of a channel is `<feedUrl>/<channel>.json`. */
  feedUrl: string | null;
  /** Seconds between automatic checks; null = no automatic checks (manual "check now" only). */
  intervalSeconds: number | null;
}

export function parseUpdateConfig(raw: unknown): UpdateConfig {
  const root = (typeof raw === 'object' && raw !== null ? raw : {}) as Record<string, unknown>;
  const interval = root.intervalSeconds;
  return {
    enabled: root.enabled === true,
    channel: root.channel === 'beta' ? 'beta' : 'stable',
    feedUrl: typeof root.feedUrl === 'string' && root.feedUrl.trim() !== '' ? root.feedUrl.trim().replace(/\/+$/, '') : null,
    intervalSeconds: typeof interval === 'number' && Number.isFinite(interval) && interval > 0 ? interval : null,
  };
}
