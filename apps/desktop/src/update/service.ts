/**
 * The update service (V-06): check -> stage (download + verify) -> install on restart, with every network and filesystem effect injected so
 * the rules are testable without a socket, a certificate or an installer.
 *
 * Rules enforced here (each has a test):
 *  - off unless db/update-config.json says `enabled` AND has a feed URL; the feed (and every file URL in a manifest) must be https, or http on localhost;
 *  - never touches the network without the user's permission (the same NetworkPermission the sync transport uses);
 *  - never installs a version that is not strictly newer (no downgrade); a manifest for another channel is refused;
 *  - a file is hash- and size-verified BEFORE the installer sees it;
 *  - install: the outbox warning must be acknowledged, an incompatible (newer) database schema refuses, and a backup of the database is taken first
 *    when the release may change the mirror schema;
 *  - no staged rollout, no forced update: `minSupportedVersion` is only REPORTED (policy is the owner's decision).
 * Nothing here installs anything: that is the `UpdateInstaller` plugged in from outside (see "Update contract" in plan/02-specs/desktop-offline.md).
 */
import { isSecureOrLocalUrl } from '../network/permission';
import type { UpdateConfig } from './config';
import { parseManifest, UpdateError, verifyFile, type UpdateManifest } from './manifest';
import { checkSchemaCompat, needsBackup, outboxGate } from './safety';
import { compareSemver } from './version';

export interface UpdateFetchResponse {
  ok: boolean;
  status: number;
  json(): Promise<unknown>;
  arrayBuffer(): Promise<ArrayBuffer>;
}
/**
 * `redirect: 'secure-only'`: the transport may follow redirects (GitHub Releases always answers with a redirect to its CDN) but only to
 * https (or local) URLs, each hop re-checked; see `secureRedirectFetch`.
 */
export type UpdateFetch = (url: string, init: { redirect: 'secure-only' }) => Promise<UpdateFetchResponse>;

export interface StagedFile {
  name: string;
  bytes: Uint8Array;
}

/** The plug-in point for the installer (the one that ships is `ReleaseInstaller`). `available` must be false for anything that cannot really install. */
export interface UpdateInstaller {
  readonly available: boolean;
  /** Keeps already-verified files; returns where. */
  stage(version: string, files: StagedFile[]): Promise<string>;
  /** Arranges for the staged version to be applied on the next restart. */
  scheduleInstall(version: string, stagedAt: string): Promise<void>;
}

export interface UpdateDatabase {
  pendingOutbox(): number;
  /** The schema version stored in the local database, and the one this app supports. */
  schemaVersion(): number;
  readonly appSchemaVersion: number;
  /** Writes a backup copy and returns its path. */
  backup(fromVersion: string, toVersion: string): string;
}

export interface UpdateState {
  lastCheckAt: string | null;
}
export interface StateStore {
  load(): UpdateState;
  save(state: UpdateState): void;
}

export interface UpdateDeps {
  config: () => UpdateConfig;
  currentVersion: string;
  networkAllowed: () => boolean;
  fetch: UpdateFetch;
  now: () => string;
  installer: UpdateInstaller;
  /** `<platform>-<arch>` of a packaged build (the feed has one manifest per target: `<channel>-<target>.json`); null = the single `<channel>.json` (development and tests). */
  target?: string | null;
  database: UpdateDatabase;
  store: StateStore;
}

export type UpdatePhase = 'idle' | 'up_to_date' | 'available' | 'staged' | 'install_scheduled';

export interface UpdateStatus {
  currentVersion: string;
  channel: UpdateConfig['channel'];
  enabled: boolean;
  feedConfigured: boolean;
  networkAllowed: boolean;
  lastCheckAt: string | null;
  lastError: string | null;
  phase: UpdatePhase;
  available: { version: string; releasedAt: string; belowMinSupported: boolean; mirrorSchemaChange: boolean } | null;
  installerAvailable: boolean;
  pendingOutbox: number;
  backupPath: string | null;
}

export type AutoCheckOutcome = 'checked' | 'failed' | 'skipped_disabled' | 'skipped_no_interval' | 'skipped_no_permission';

export class UpdateService {
  private phase: UpdatePhase = 'idle';
  private manifest: UpdateManifest | null = null;
  private stagedAt: string | null = null;
  private lastError: string | null = null;
  private backupPath: string | null = null;
  private lastCheckAt: string | null;

  constructor(private readonly deps: UpdateDeps) {
    this.lastCheckAt = deps.store.load().lastCheckAt;
  }

  status(): UpdateStatus {
    const config = this.deps.config();
    const m = this.manifest;
    return {
      currentVersion: this.deps.currentVersion,
      channel: config.channel,
      enabled: config.enabled,
      feedConfigured: config.feedUrl !== null,
      networkAllowed: this.deps.networkAllowed(),
      lastCheckAt: this.lastCheckAt,
      lastError: this.lastError,
      phase: this.phase,
      available: m === null ? null : {
        version: m.version,
        releasedAt: m.releasedAt,
        belowMinSupported: compareSemver(this.deps.currentVersion, m.minSupportedVersion) < 0,
        mirrorSchemaChange: needsBackup(m.mirrorSchemaVersion, this.deps.database.appSchemaVersion),
      },
      installerAvailable: this.deps.installer.available,
      pendingOutbox: this.deps.database.pendingOutbox(),
      backupPath: this.backupPath,
    };
  }

  /** Fetches the channel's manifest. Throws UpdateError; the code is also kept in `lastError`. */
  async check(): Promise<UpdateStatus> {
    return this.record(async () => {
      const config = this.deps.config();
      if (!config.enabled) {
        throw new UpdateError('update_disabled');
      }
      if (config.feedUrl === null) {
        throw new UpdateError('no_feed_url');
      }
      if (!isSecureOrLocalUrl(config.feedUrl)) {
        throw new UpdateError('insecure_feed_url');
      }
      this.requireNetwork();
      const response = await this.get(`${config.feedUrl}/${config.channel}${this.deps.target ? `-${this.deps.target}` : ''}.json`);
      const manifest = parseManifest(await response.json());
      if (manifest.channel !== config.channel) {
        throw new UpdateError('channel_mismatch', `${manifest.channel} != ${config.channel}`);
      }
      this.lastCheckAt = this.deps.now();
      this.deps.store.save({ lastCheckAt: this.lastCheckAt });
      const order = compareSemver(manifest.version, this.deps.currentVersion);
      if (order < 0) {
        throw new UpdateError('downgrade_refused', `${manifest.version} < ${this.deps.currentVersion}`);
      }
      if (order === 0) {
        this.manifest = null;
        this.phase = 'up_to_date';
      } else if (this.manifest?.version !== manifest.version || this.phase === 'up_to_date' || this.phase === 'idle') {
        this.manifest = manifest;
        this.phase = 'available';
        this.stagedAt = null;
      }
    });
  }

  /** Downloads every file of the available release and verifies each one BEFORE the installer receives any. */
  async stage(): Promise<UpdateStatus> {
    return this.record(async () => {
      const manifest = this.manifest;
      if (manifest === null || this.phase !== 'available') {
        throw new UpdateError('nothing_to_stage');
      }
      this.requireNetwork();
      const files: StagedFile[] = [];
      for (const file of manifest.files) {
        const response = await this.get(file.url);
        const bytes = new Uint8Array(await response.arrayBuffer());
        verifyFile(file, bytes);
        files.push({ name: fileName(file.url), bytes });
      }
      if (new Set(files.map((f) => f.name)).size !== files.length) {
        throw new UpdateError('manifest_invalid', 'duplicate file names');
      }
      this.stagedAt = await this.deps.installer.stage(manifest.version, files);
      this.phase = 'staged';
    });
  }

  /** Back-up, then hand the staged release to the installer to apply on restart. */
  async installOnRestart(options: { acknowledgeOutbox: boolean }): Promise<UpdateStatus> {
    return this.record(async () => {
      const manifest = this.manifest;
      if (manifest === null || this.phase !== 'staged' || this.stagedAt === null) {
        throw new UpdateError('nothing_staged');
      }
      if (!this.deps.installer.available) {
        throw new UpdateError('installer_not_available');
      }
      const db = this.deps.database;
      if (checkSchemaCompat(db.schemaVersion(), db.appSchemaVersion) === 'database_newer') {
        throw new UpdateError('schema_newer_than_supported', `${db.schemaVersion()} > ${db.appSchemaVersion}`);
      }
      outboxGate(db.pendingOutbox(), options.acknowledgeOutbox);
      if (needsBackup(manifest.mirrorSchemaVersion, db.appSchemaVersion)) {
        this.backupPath = db.backup(this.deps.currentVersion, manifest.version);
      }
      await this.deps.installer.scheduleInstall(manifest.version, this.stagedAt);
      this.phase = 'install_scheduled';
    });
  }

  /** One tick of the optional automatic check; the caller owns the timer and starts none while the interval is null. */
  async autoCheckTick(): Promise<AutoCheckOutcome> {
    const config = this.deps.config();
    if (!config.enabled || config.feedUrl === null) {
      return 'skipped_disabled';
    }
    if (config.intervalSeconds === null) {
      return 'skipped_no_interval';
    }
    if (!this.deps.networkAllowed()) {
      return 'skipped_no_permission';
    }
    try {
      await this.check();
      return 'checked';
    } catch {
      return 'failed';
    }
  }

  private requireNetwork(): void {
    if (!this.deps.networkAllowed()) {
      throw new UpdateError('network_not_allowed');
    }
  }

  private async get(url: string): Promise<UpdateFetchResponse> {
    if (!isSecureOrLocalUrl(url)) {
      throw new UpdateError('insecure_url', url);
    }
    const response = await this.deps.fetch(url, { redirect: 'secure-only' });
    if (!response.ok) {
      throw new UpdateError('http_error', String(response.status));
    }
    return response;
  }

  private async record(action: () => Promise<void>): Promise<UpdateStatus> {
    try {
      await action();
      this.lastError = null;
    } catch (error) {
      this.lastError = error instanceof UpdateError ? error.code : 'update_failed';
      throw error;
    }
    return this.status();
  }
}

function fileName(url: string): string {
  const name = decodeURIComponent(new URL(url).pathname.split('/').pop() ?? '');
  if (name === '' || name === '.' || name === '..' || /[\\/\0]/.test(name)) {
    throw new UpdateError('manifest_invalid', `file name of ${url}`);
  }
  return name;
}
