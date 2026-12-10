/**
 * Electron main process (S-09). Opens the local SQLite file, answers the renderer's calls from the local API, and keeps the
 * window OFFLINE: every request that is not a local file is cancelled, popups and navigation away are refused, and no code in this
 * app opens a connection by itself. The only ways data enters or leaves are file dialogs the user triggers (pull a snapshot file,
 * save the push batch, load the server's answer, install a license file).
 */
import { app, BrowserWindow, dialog, ipcMain, session } from 'electron';
import { chmodSync, copyFileSync, existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { LocalApi } from '../api/local-api';
import { MIRROR_SCHEMA } from '../db/mirror';
import { getMeta, openDatabase } from '../db/database';
import { NetworkPermission } from '../network/permission';
import updateConfigFile from '../../db/update-config.json' with { type: 'json' };
import { parseUpdateConfig, type UpdateConfig } from '../update/config';
import { UpdateService, type UpdateFetch } from '../update/service';
import { secureRedirectFetch, type RawFetch } from '../update/redirect-fetch';
import { ReleaseInstaller } from '../update/release-installer';
import { backupDatabase } from '../update/safety';
import syncConfigFile from '../../db/sync-config.json' with { type: 'json' };
import { parseSyncConfig, type SyncConfig } from '../sync/sync-config';
import { SyncService } from '../sync/service';
import { createTransport, type FetchLike } from '../sync/transport';
import plans from '../../db/plans.json' with { type: 'json' };
import licensePublicKeyText from '../../db/license-public-key.txt';
import { CHANNELS, IPC_PREFIX, type Channel } from './channels';

const dataDir = process.env.FL_DESKTOP_DATA_DIR ?? app.getPath('userData');
mkdirSync(dataDir, { recursive: true });
const licensePath = join(dataDir, 'license.lic');

// The public key is baked into the build. Only an unpackaged (development/test) run may override it from the environment.
const bundledKey = licensePublicKeyText.trim() === '' ? null : licensePublicKeyText.trim();
const licensePublicKey = !app.isPackaged && process.env.FL_LICENSE_PUBLIC_KEY ? process.env.FL_LICENSE_PUBLIC_KEY : bundledKey;

const clock = { now: () => new Date().toISOString().replace(/\.\d{3}Z$/, 'Z'), newId: () => randomUUID() };

let api: LocalApi;
let updates: UpdateService;
let sync: SyncService;
const network = new NetworkPermission();

// The update feed comes from the bundled config; only an unpackaged (development/test) run may override it from the environment.
const updateConfig: UpdateConfig = parseUpdateConfig(!app.isPackaged && process.env.FL_UPDATE_CONFIG ? JSON.parse(process.env.FL_UPDATE_CONFIG) : updateConfigFile);

// Sync: the server address and the (opt-in) timer come from the bundled config; only an unpackaged (development/test) run may override it from the environment.
const syncConfig: SyncConfig = parseSyncConfig(!app.isPackaged && process.env.FL_SYNC_CONFIG ? JSON.parse(process.env.FL_SYNC_CONFIG) : syncConfigFile);
const readLicense = (): string | null => (existsSync(licensePath) ? readFileSync(licensePath, 'utf8') : null);
const syncFetch: FetchLike = (url, init) => fetch(url, { ...init, redirect: 'error' });

// The main process may talk to the network only through these two clients, and only while `network.allowed()`; the window itself stays offline.
// GitHub Releases answers with redirects to its CDN: followed by hand, https only, every hop re-checked (secureRedirectFetch).
const updateFetch: UpdateFetch = secureRedirectFetch((url, init) => fetch(url, { redirect: init.redirect }) as ReturnType<RawFetch>);
const releaseInstaller = new ReleaseInstaller(
  join(dataDir, 'updates'),
  { platform: process.platform, packaged: app.isPackaged, appImagePath: process.env.APPIMAGE ?? null },
  {
    spawnDetached: (command, args) => spawn(command, args, { detached: true, stdio: 'ignore' }).unref(),
    replaceExecutable: (source, target) => {
      const next = `${target}.new`;
      copyFileSync(source, next);
      chmodSync(next, 0o755);
      renameSync(next, target);
    },
  },
);

function isLocal(url: string): boolean {
  return url.startsWith('file://') || url.startsWith('devtools://') || url.startsWith('data:');
}

async function pickFile(title: string, filters: Electron.FileFilter[]): Promise<string | null> {
  const result = await dialog.showOpenDialog({ title, properties: ['openFile'], filters });
  return result.canceled || result.filePaths[0] === undefined ? null : result.filePaths[0];
}

const handlers: Record<Channel, (...args: never[]) => unknown> = {
  status: () => api.status(),
  materials: (search: string) => api.materials(search),
  formulas: (search: string) => api.formulas(search),
  formula: (id: string) => api.formula(id),
  costReport: (versionId: string) => api.costReport(versionId),
  weighing: (versionId: string, batchKg: string, resolutionG: string) => api.weighing(versionId, batchKg, resolutionG),
  createFormula: (input: Parameters<LocalApi['createFormula']>[0]) => api.createFormula(input),
  addDraftVersion: (formulaId: string, lines: Parameters<LocalApi['addDraftVersion']>[1], reason: string) => api.addDraftVersion(formulaId, lines, reason),
  addPrice: (input: Parameters<LocalApi['addPrice']>[0]) => api.addPrice(input),
  updateStatus: () => updates.status(),
  updateCheck: () => updates.check(),
  updateStage: () => updates.stage(),
  updateInstall: (acknowledgeOutbox: boolean) => updates.installOnRestart({ acknowledgeOutbox }),
  networkSet: (allowed: boolean) => {
    network.set(allowed === true);
    return { networkAllowed: network.allowed() };
  },
  syncStatus: () => sync.status(),
  syncNow: () => sync.syncNow(),
  conflicts: () => api.conflicts(),
  resolve: (id: number, choice: 'keep_server' | 'keep_local') => api.resolve(id, choice),
  pullFromFile: async () => {
    const path = await pickFile('snapshot', [{ name: 'JSON', extensions: ['json'] }]);
    return path === null ? null : api.pull(JSON.parse(readFileSync(path, 'utf8')));
  },
  exportPushBatch: async () => {
    const batch = api.pushBatch();
    if (batch === null) {
      return null;
    }
    const target = await dialog.showSaveDialog({ title: 'push batch', defaultPath: `formula-lab-push-${batch.batch_key.slice(0, 8)}.json`, filters: [{ name: 'JSON', extensions: ['json'] }] });
    if (target.canceled || target.filePath === undefined) {
      return null;
    }
    writeFileSync(target.filePath, `${JSON.stringify(batch, null, 2)}\n`);
    return { path: target.filePath, items: batch.items.length };
  },
  importPushResults: async () => {
    const path = await pickFile('push results', [{ name: 'JSON', extensions: ['json'] }]);
    return path === null ? null : api.recordPushResults((JSON.parse(readFileSync(path, 'utf8')) as { results: Parameters<LocalApi['recordPushResults']>[0] }).results);
  },
  installLicense: async () => {
    const path = await pickFile('license', [{ name: 'License', extensions: ['lic', 'json'] }]);
    if (path === null) {
      return null;
    }
    copyFileSync(path, licensePath);
    return api.license();
  },
};

function createWindow(): BrowserWindow {
  const win = new BrowserWindow({
    width: 1280,
    height: 860,
    show: process.env.FL_DESKTOP_HIDDEN !== '1',
    webPreferences: { preload: join(__dirname, 'preload.cjs'), contextIsolation: true, nodeIntegration: false, sandbox: true },
  });
  win.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
  win.webContents.on('will-navigate', (event, url) => {
    if (!isLocal(url)) {
      event.preventDefault();
    }
  });
  void win.loadFile(join(__dirname, 'renderer', 'index.html'));
  return win;
}

app.whenReady().then(() => {
  // Offline by construction: nothing but local files may be requested.
  session.defaultSession.webRequest.onBeforeRequest((details, callback) => callback({ cancel: !isLocal(details.url) }));

  const dbPath = join(dataDir, 'formula-lab.sqlite');
  const db = openDatabase(dbPath);
  const stateFile = join(dataDir, 'update-state.json');
  updates = new UpdateService({
    config: () => updateConfig,
    currentVersion: __APP_VERSION__,
    networkAllowed: network.allowed,
    fetch: updateFetch,
    now: clock.now,
    installer: releaseInstaller,
    target: app.isPackaged ? `${process.platform}-${process.arch}` : null,
    database: {
      pendingOutbox: () => Number((db.prepare("SELECT COUNT(*) AS n FROM outbox WHERE status = 'pending'").get() as { n: number }).n),
      schemaVersion: () => Number(getMeta(db, 'schema_version')),
      appSchemaVersion: MIRROR_SCHEMA.schemaVersion,
      backup: (from, to) => backupDatabase(db, dbPath, from, to),
    },
    store: {
      load: () => (existsSync(stateFile) ? { lastCheckAt: (JSON.parse(readFileSync(stateFile, 'utf8')) as { lastCheckAt?: string }).lastCheckAt ?? null } : { lastCheckAt: null }),
      save: (state) => writeFileSync(stateFile, `${JSON.stringify(state)}\n`),
    },
  });
  if (updateConfig.enabled && updateConfig.intervalSeconds !== null) {
    setInterval(() => void updates.autoCheckTick(), updateConfig.intervalSeconds * 1000).unref();
  }
  api = new LocalApi(db, clock, {
    licensePublicKey,
    knownPlans: plans.plans,
    readLicense,
    deviceId: null,
  });
  sync = new SyncService({
    db,
    now: clock.now,
    config: () => syncConfig,
    networkAllowed: network.allowed,
    createTransport: (baseUrl) => createTransport({
      baseUrl,
      licence: readLicense,
      deviceId: () => getMeta(db, 'device_id') as string,
      networkAllowed: network.allowed,
      fetch: syncFetch,
      encodeBase64: (text) => Buffer.from(text, 'utf8').toString('base64'),
    }),
    confirmOnlineTime: (trustedNow) => api.confirmOnlineTime(trustedNow),
    onChange: () => BrowserWindow.getAllWindows().forEach((w) => w.webContents.send(`${IPC_PREFIX}syncChanged`)),
    schedule: (tick, ms) => {
      const timer = setInterval(tick, ms);
      timer.unref();
      return () => clearInterval(timer);
    },
  });
  sync.start();

  for (const channel of CHANNELS) {
    ipcMain.handle(IPC_PREFIX + channel, async (_event, ...args: unknown[]) => (handlers[channel] as (...a: unknown[]) => unknown)(...args));
  }
  createWindow();
  app.on('activate', () => {
    if (BrowserWindow.getAllWindows().length === 0) {
      createWindow();
    }
  });
}).catch((error: unknown) => {
  console.error(error);
  if (String((error as Error)?.message).startsWith('schema_newer_than_supported')) {
    dialog.showErrorBox('Formula Lab', String((error as Error).message));
  }
  app.exit(1);
});

app.on('window-all-closed', () => app.quit());
// An install the person scheduled (after the outbox warning and the database backup) runs only once the app has really quit.
app.on('will-quit', () => releaseInstaller.applyPendingOnQuit());
