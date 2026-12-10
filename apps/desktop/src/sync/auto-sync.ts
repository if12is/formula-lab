/**
 * Automatic sync (V-07): the timer logic, with no timer of its own. It is OFF unless the config says so AND has an interval (there is no basis
 * for a default: db/sync-config.json keeps `intervalSeconds` null until the owner sets one), and a cycle never starts without the user's network
 * permission. Cycles never overlap: a tick that finds one running is skipped, not queued. A failed cycle is reported and the next tick tries again
 * (no backoff is invented here). The clock, the scheduler and the cycle are injected, so tests drive it with a fake clock.
 */
import type { CycleReport } from './runner';

export interface AutoSyncConfig {
  enabled: boolean;
  intervalSeconds: number | null;
}

export type TickOutcome = 'ran' | 'failed' | 'skipped_disabled' | 'skipped_no_interval' | 'skipped_no_permission' | 'skipped_running';

export interface AutoSyncDeps {
  config: () => AutoSyncConfig;
  networkAllowed: () => boolean;
  /** Runs one cycle; null means another cycle (a manual one) is already running, so this tick does nothing. */
  cycle: () => Promise<CycleReport | null>;
  /** Starts a repeating call every `ms`; returns the function that stops it. */
  schedule: (tick: () => void, ms: number) => () => void;
  onResult?: (outcome: TickOutcome, detail: CycleReport | Error | null) => void;
}

/** True when a timer may exist at all. */
export function autoSyncActive(config: AutoSyncConfig): boolean {
  return config.enabled && config.intervalSeconds !== null && Number.isFinite(config.intervalSeconds) && config.intervalSeconds > 0;
}

export class AutoSync {
  private stop: (() => void) | null = null;
  private running = false;

  constructor(private readonly deps: AutoSyncDeps) {}

  get started(): boolean {
    return this.stop !== null;
  }

  /** Starts the timer when the config allows one; returns whether it did. Starting twice keeps the first timer. */
  start(): boolean {
    const config = this.deps.config();
    if (this.stop !== null) {
      return true;
    }
    if (!autoSyncActive(config)) {
      return false;
    }
    this.stop = this.deps.schedule(() => void this.tick(), (config.intervalSeconds as number) * 1000);
    return true;
  }

  halt(): void {
    this.stop?.();
    this.stop = null;
  }

  /** One timer tick (also what a manual "sync now" can call). The config and the permission are read again every time, so turning either off takes effect at once. */
  async tick(): Promise<TickOutcome> {
    return this.guarded(this.deps.config());
  }

  private async guarded(config: AutoSyncConfig): Promise<TickOutcome> {
    if (!config.enabled) {
      return this.report('skipped_disabled');
    }
    if (config.intervalSeconds === null) {
      return this.report('skipped_no_interval');
    }
    if (!this.deps.networkAllowed()) {
      return this.report('skipped_no_permission');
    }
    if (this.running) {
      return this.report('skipped_running');
    }
    this.running = true;
    try {
      const result = await this.deps.cycle();
      if (result === null) {
        return this.report('skipped_running');
      }
      this.deps.onResult?.('ran', result);
      return 'ran';
    } catch (error) {
      this.deps.onResult?.('failed', error instanceof Error ? error : new Error(String(error)));
      return 'failed';
    } finally {
      this.running = false;
    }
  }

  private report(outcome: TickOutcome): TickOutcome {
    this.deps.onResult?.(outcome, null);
    return outcome;
  }
}
