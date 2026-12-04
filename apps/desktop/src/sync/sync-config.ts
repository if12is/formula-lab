/** Reads db/sync-config.json (V-07). Anything missing or malformed means "off": automatic sync is opt-in and has no default interval. */
import type { AutoSyncConfig } from './auto-sync';

export interface SyncConfig {
  autoSync: AutoSyncConfig;
  pushBatchLimit: number;
}

export function parseSyncConfig(raw: unknown): SyncConfig {
  const root = (typeof raw === 'object' && raw !== null ? raw : {}) as Record<string, unknown>;
  const auto = (typeof root.autoSync === 'object' && root.autoSync !== null ? root.autoSync : {}) as Record<string, unknown>;
  const interval = auto.intervalSeconds;
  const limit = root.pushBatchLimit;
  return {
    autoSync: {
      enabled: auto.enabled === true,
      intervalSeconds: typeof interval === 'number' && Number.isFinite(interval) && interval > 0 ? interval : null,
    },
    pushBatchLimit: typeof limit === 'number' && Number.isInteger(limit) && limit > 0 ? limit : 100,
  };
}
