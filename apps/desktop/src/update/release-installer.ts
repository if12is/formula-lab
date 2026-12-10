/**
 * The installer this build ships (V-06). The files it receives were already downloaded and hash-verified by `UpdateService`; this class only
 * keeps them and applies them when the app quits, so there is ONE update mechanism (the service) and no second downloader.
 *
 *  - Windows (NSIS, per-user): runs the staged setup silently after the app has quit (`/S --updated --force-run`), which relaunches the new version.
 *  - Linux (AppImage): replaces the running AppImage file with the staged one.
 *  - macOS, and any unpackaged run: `available = false`. The macOS build is unsigned (no Developer ID), and an unsigned app cannot update
 *    itself in place, so the verified dmg stays in the staging folder for the person to open by hand.
 * Every effect (spawn, file replacement) is injected so the behaviour is tested without an installer.
 */
import { mkdirSync, readdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { UpdateError } from './manifest';
import type { StagedFile, UpdateInstaller } from './service';

export interface InstallerEnvironment {
  platform: NodeJS.Platform;
  packaged: boolean;
  /** `process.env.APPIMAGE`: the path of the running AppImage, set only when launched from one. */
  appImagePath: string | null;
}

export interface InstallerEffects {
  spawnDetached(command: string, args: string[]): void;
  /** Atomically replaces `target` with `source` (and keeps the executable bit). */
  replaceExecutable(source: string, target: string): void;
}

interface Pending {
  file: string;
}

export function installerSuffix(platform: NodeJS.Platform): string | null {
  return platform === 'win32' ? '.exe' : platform === 'linux' ? '.appimage' : null;
}

export class ReleaseInstaller implements UpdateInstaller {
  private pending: Pending | null = null;

  constructor(
    private readonly updatesDir: string,
    private readonly env: InstallerEnvironment,
    private readonly effects: InstallerEffects,
  ) {}

  get available(): boolean {
    if (!this.env.packaged) {
      return false;
    }
    return this.env.platform === 'win32' || (this.env.platform === 'linux' && this.env.appImagePath !== null);
  }

  async stage(version: string, files: StagedFile[]): Promise<string> {
    const dir = join(this.updatesDir, version);
    mkdirSync(dir, { recursive: true });
    for (const file of files) {
      writeFileSync(join(dir, file.name), file.bytes);
    }
    return dir;
  }

  /** Remembers which staged file to apply; nothing runs until `applyPendingOnQuit`. The service has already taken the database backup. */
  async scheduleInstall(version: string, stagedAt: string): Promise<void> {
    if (!this.available) {
      throw new UpdateError('installer_not_available');
    }
    const suffix = installerSuffix(this.env.platform) as string;
    const matches = readdirSync(stagedAt).filter((name) => name.toLowerCase().endsWith(suffix));
    if (matches.length !== 1) {
      throw new UpdateError('installer_file_missing', `${version}: expected exactly one ${suffix} file, found ${matches.length}`);
    }
    this.pending = { file: join(stagedAt, matches[0] as string) };
  }

  hasPending(): boolean {
    return this.pending !== null;
  }

  /** Call from the app's `will-quit`: runs the scheduled install, once. */
  applyPendingOnQuit(): void {
    const pending = this.pending;
    if (pending === null) {
      return;
    }
    this.pending = null;
    if (this.env.platform === 'win32') {
      this.effects.spawnDetached(pending.file, ['--updated', '/S', '--force-run']);
    } else if (this.env.platform === 'linux' && this.env.appImagePath !== null) {
      this.effects.replaceExecutable(pending.file, this.env.appImagePath);
    }
  }
}
