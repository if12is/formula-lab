/**
 * The installer this build ships: it STAGES verified files on disk and nothing more. It is deliberately not an installer: replacing the running
 * app needs a code-signing certificate and a packaging decision that belong to the owner (orchestration/HUMAN-TODO.md, V-06). `available` is false,
 * so the UI never offers "install on restart" through it. electron-updater (or a custom one) replaces this class by implementing `UpdateInstaller`.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { UpdateError } from './manifest';
import type { StagedFile, UpdateInstaller } from './service';

export class StagingOnlyInstaller implements UpdateInstaller {
  readonly available = false;

  constructor(private readonly updatesDir: string) {}

  async stage(version: string, files: StagedFile[]): Promise<string> {
    const dir = join(this.updatesDir, version);
    mkdirSync(dir, { recursive: true });
    for (const file of files) {
      writeFileSync(join(dir, file.name), file.bytes);
    }
    return dir;
  }

  async scheduleInstall(): Promise<void> {
    throw new UpdateError('installer_not_available');
  }
}
