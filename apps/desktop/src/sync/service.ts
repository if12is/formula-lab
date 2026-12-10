/**
 * The sync service of the Electron app (V-07): the one object the main process and the screens go through, for the manual button and the automatic
 * timer alike. It owns no sync logic: the cycle is `runner.syncOnce`, the schedule is `AutoSync`, the network gate is `NetworkPermission` (through the
 * transport), the data rules are the outbox and the conflicts code. What it adds is: one cycle at a time, the last result for the screen, and U-09:
 * after a cycle that reached the server, the server's own time becomes the licence clock's trusted time (`confirmOnlineTime`), which is how a device
 * locked by a clock set-back recovers without support.
 */
import { getMeta, setMeta, type Db } from '../db/database';
import { parseLicenseDate } from '../license/verify';
import { AutoSync, autoSyncActive, type AutoSyncConfig, type TickOutcome } from './auto-sync';
import { syncOnce, type CycleReport } from './runner';
import { TransportError, type SyncTransport } from './transport';

export type SyncTrigger = 'manual' | 'auto';

export interface SyncServiceDeps {
  db: Db;
  now: () => string;
  config: () => { serverUrl: string | null; autoSync: AutoSyncConfig; pushBatchLimit: number };
  networkAllowed: () => boolean;
  /** Builds the transport for a server address (it refuses an insecure one). */
  createTransport: (baseUrl: string) => SyncTransport;
  /** U-09: hands the server's time to the licence check (LocalApi.confirmOnlineTime). */
  confirmOnlineTime: (trustedNow: string) => void;
  /** Called after every cycle, ok or not, so the screens refresh their counters. */
  onChange?: () => void;
  schedule: (tick: () => void, ms: number) => () => void;
}

export interface SyncStatus {
  /** A server address is set (https or localhost). Without one only the file-based sync exists. */
  configured: boolean;
  networkAllowed: boolean;
  running: boolean;
  autoActive: boolean;
  autoIntervalSeconds: number | null;
  lastRunAt: string | null;
  lastTrigger: SyncTrigger | null;
  /** A code under `errors.*` of the last cycle, or null when it succeeded (or none ran yet). */
  lastError: string | null;
  last: Pick<CycleReport, 'pushed' | 'pulled' | 'settled'> | null;
  /** The trusted time the last successful cycle gave the licence check, or null when the server sent none. */
  lastServerTime: string | null;
  pendingChanges: number;
  openConflicts: number;
}

/** The error code a person can act on, from whatever a cycle threw. */
export function syncErrorCode(error: unknown): string {
  if (error instanceof TransportError) {
    if (error.code === 'http_error') {
      return ({ 401: 'sync_licence_rejected', 403: 'sync_licence_rejected', 409: 'sync_restart_needed' } as Record<number, string>)[error.status ?? 0] ?? 'http_error';
    }
    return error.code;
  }
  const message = error instanceof Error ? error.message : String(error);
  // fetch rejects with a TypeError ("fetch failed") when the server cannot be reached
  return error instanceof TypeError || /fetch failed|ECONN|ENOTFOUND|ETIMEDOUT|EAI_AGAIN/.test(message) ? 'sync_unreachable' : /^[a-z][a-z_]+$/.test(message) ? message : 'sync_failed';
}

export class SyncService {
  private running = false;
  private lastError: string | null = null;
  private lastTrigger: SyncTrigger | null = null;
  private last: SyncStatus['last'] = null;
  private lastServerTime: string | null = null;
  private readonly auto: AutoSync;

  constructor(private readonly deps: SyncServiceDeps) {
    this.auto = new AutoSync({
      config: () => deps.config().autoSync,
      networkAllowed: deps.networkAllowed,
      cycle: () => this.runCycle('auto'),
      schedule: deps.schedule,
    });
  }

  /** Starts the automatic timer when the config allows one (enabled + an interval). Returns whether it started. */
  start(): boolean {
    return this.auto.start();
  }

  stop(): void {
    this.auto.halt();
  }

  /** One automatic tick (what the timer calls). Exposed for tests; the outcome says whether it ran or why not. */
  tick(): Promise<TickOutcome> {
    return this.auto.tick();
  }

  status(): SyncStatus {
    const count = (sql: string): number => Number((this.deps.db.prepare(sql).get() as { n: number }).n);
    const config = this.deps.config();
    return {
      configured: config.serverUrl !== null,
      networkAllowed: this.deps.networkAllowed(),
      running: this.running,
      autoActive: autoSyncActive(config.autoSync),
      autoIntervalSeconds: config.autoSync.intervalSeconds,
      lastRunAt: getMeta(this.deps.db, 'last_sync_at'),
      lastTrigger: this.lastTrigger,
      lastError: this.lastError,
      last: this.last,
      lastServerTime: this.lastServerTime,
      pendingChanges: count("SELECT COUNT(*) AS n FROM outbox WHERE status = 'pending'"),
      openConflicts: count('SELECT COUNT(*) AS n FROM conflicts WHERE resolution IS NULL'),
    };
  }

  /** The "sync now" button: a failure is recorded for the screen and thrown (as its code) for the toast. */
  async syncNow(): Promise<SyncStatus> {
    const report = await this.runCycle('manual');
    if (report === null) {
      throw new Error('sync_running');
    }
    return this.status();
  }

  /**
   * One cycle, never two at once (null when one is already running). Whatever the cycle applied before a failure stays applied (the runner's
   * contract), and the failure is kept as `lastError` and rethrown with a code the screens translate.
   */
  async runCycle(trigger: SyncTrigger): Promise<CycleReport | null> {
    if (this.running) {
      return null;
    }
    this.running = true;
    this.lastTrigger = trigger;
    try {
      const { serverUrl, pushBatchLimit } = this.deps.config();
      if (serverUrl === null) {
        throw new Error('sync_not_configured');
      }
      const report = await syncOnce(this.deps.db, this.deps.createTransport(serverUrl), this.deps.now, pushBatchLimit);
      this.last = { pushed: report.pushed, pulled: report.pulled, settled: report.settled };
      this.lastError = null;
      setMeta(this.deps.db, 'last_sync_at', this.deps.now());
      this.confirmTime(report.serverTime);
      return report;
    } catch (error) {
      const code = syncErrorCode(error);
      this.lastError = code;
      throw new Error(code);
    } finally {
      this.running = false;
      this.deps.onChange?.();
    }
  }

  /** The server answered, so its time is trusted (https is required by the transport). A malformed or missing value is ignored, never guessed. */
  private confirmTime(serverTime: string | null): void {
    if (serverTime !== null && parseLicenseDate(serverTime) !== null) {
      this.deps.confirmOnlineTime(serverTime);
      this.lastServerTime = serverTime;
    }
  }
}
