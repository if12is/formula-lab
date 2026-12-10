/**
 * V-07 wiring + U-09 follow-up: the SyncService that the Electron main process uses for the manual button and the automatic timer, driven against the
 * reference server with a fake clock and a fake scheduler. All data here is fictional test data.
 */
import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it } from 'vitest';
import { LocalApi } from '../src/api/local-api';
import { openDatabase, type Db } from '../src/db/database';
import { NetworkPermission } from '../src/network/permission';
import { createFormula } from '../src/offline/formulas';
import { toWire } from '../src/db/mirror';
import { ensureDeviceId, saveRecord } from '../src/sync/outbox';
import { applyPull } from '../src/sync/pull';
import { SyncService, syncErrorCode, type SyncServiceDeps } from '../src/sync/service';
import { createTransport, TransportError, type SyncTransport } from '../src/sync/transport';
import { costingRows, ReferenceServer, testClock } from './support/fixture';

const fixture = (name: string): string => readFileSync(new URL(`./fixtures/license/${name}`, import.meta.url), 'utf8');
const PLANS = (JSON.parse(readFileSync(new URL('../db/plans.json', import.meta.url), 'utf8')) as { plans: string[] }).plans;

let db: Db;
let server: ReferenceServer;
let network: NetworkPermission;
let nowIso: string;
let api: LocalApi;
let confirmed: string[];
let config: ReturnType<SyncServiceDeps['config']>;
let ticks: (() => void)[];
let changed: number;
let fail: Error | null;

function service(over: Partial<SyncServiceDeps> = {}): SyncService {
  return new SyncService({
    db,
    now: () => nowIso,
    config: () => config,
    networkAllowed: network.allowed,
    createTransport: (): SyncTransport => ({
      push: async (batch) => { if (fail) { throw fail; } return server.push(batch); },
      pull: async (since) => { if (fail) { throw fail; } return server.pull(since); },
    }),
    confirmOnlineTime: (t) => { confirmed.push(t); api.confirmOnlineTime(t); },
    onChange: () => { changed += 1; },
    schedule: (tick) => { ticks.push(tick); return () => { ticks = ticks.filter((t) => t !== tick); }; },
    ...over,
  });
}

beforeEach(() => {
  db = openDatabase(':memory:');
  nowIso = '2026-12-05T12:00:00Z';
  ensureDeviceId(db, () => 'device-1');
  server = new ReferenceServer();
  server.load(costingRows());
  server.serverTime = '2026-12-05T12:00:30Z';
  applyPull(db, server.snapshot(), nowIso);
  db.prepare('UPDATE tenants SET name = ?').run('Test Tenant');
  api = new LocalApi(db, { ...testClock(), now: () => nowIso }, { licensePublicKey: fixture('public-key.txt').trim(), knownPlans: PLANS, readLicense: () => fixture('valid.lic') });
  network = new NetworkPermission();
  network.set(true);
  confirmed = [];
  ticks = [];
  changed = 0;
  fail = null;
  config = { serverUrl: 'https://sync.example.test', autoSync: { enabled: false, intervalSeconds: null }, pushBatchLimit: 100 };
});

const newFormula = (code: string): void => {
  createFormula(db, { code, name: code, product_type: 'liquid_soap', tier: null, lines: [{ trade_material_id: '00000000-0000-4000-8000-000000000020', percent_ww: '100', is_qs: false, phase: null, addition_temp_c: null }] as never }, { ...testClock(), now: () => nowIso });
};

describe('manual sync', () => {
  it('pushes the pending changes, pulls the rest, remembers the time and tells the screens', async () => {
    newFormula('F-NEW');
    const status = await service().syncNow();
    expect(status.pendingChanges).toBe(0);
    expect(status.last?.pushed.applied).toBeGreaterThan(0);
    expect(status.lastRunAt).toBe(nowIso);
    expect(status.lastError).toBeNull();
    expect(server.rows.size).toBeGreaterThan(costingRows().formulas!.length);
    expect(changed).toBe(1);
  });

  it('a conflict found by the cycle is kept open for the person (never resolved by the sync)', async () => {
    const formulaId = costingRows().formulas![0]!.id as string;
    const row = toWire('formulas', db.prepare('SELECT * FROM formulas WHERE id = ?').get(formulaId) as Record<string, unknown>);
    saveRecord(db, 'formulas', { ...row, name: 'Local edit' } as never, nowIso);
    server.edit('formulas', formulaId, { name: 'Server edit' });
    const status = await service().syncNow();
    expect(status.openConflicts).toBe(1);
    expect(status.pendingChanges).toBe(0);
    expect(api.conflicts()[0]).toMatchObject({ table_name: 'formulas', record_id: formulaId }); // still open: only a person's click resolves it
  });

  it('refuses without a server address, without network permission, and while another cycle runs, each with its code', async () => {
    config = { ...config, serverUrl: null };
    await expect(service().syncNow()).rejects.toThrow('sync_not_configured');
    config = { ...config, serverUrl: 'https://sync.example.test' };
    network.set(false);
    const real = service({ createTransport: (baseUrl) => createTransport({ baseUrl, licence: () => 'L', deviceId: () => 'd', networkAllowed: network.allowed, fetch: async () => { throw new Error('must not be called'); }, encodeBase64: (t) => t }) });
    await expect(real.syncNow()).rejects.toThrow('network_not_allowed');
    expect(real.status().lastError).toBe('network_not_allowed');

    network.set(true);
    let release: () => void = () => undefined;
    const slow = service({ createTransport: () => ({ push: async (b) => server.push(b), pull: async (s) => { await new Promise<void>((r) => { release = r; }); return server.pull(s); } }) });
    const first = slow.syncNow();
    await expect(slow.syncNow()).rejects.toThrow('sync_running');
    expect(slow.status().running).toBe(true);
    release();
    await first;
    expect(slow.status().running).toBe(false);
  });

  it('maps what a cycle throws to a code the person can act on', () => {
    expect(syncErrorCode(new TransportError('http_error', 401))).toBe('sync_licence_rejected');
    expect(syncErrorCode(new TransportError('http_error', 403))).toBe('sync_licence_rejected');
    expect(syncErrorCode(new TransportError('http_error', 409))).toBe('sync_restart_needed');
    expect(syncErrorCode(new TransportError('http_error', 500))).toBe('http_error');
    expect(syncErrorCode(new TransportError('no_licence'))).toBe('no_licence');
    expect(syncErrorCode(new TypeError('fetch failed'))).toBe('sync_unreachable');
    expect(syncErrorCode(new Error('something odd happened'))).toBe('sync_failed');
  });

  it('a failed cycle is recorded, keeps what it applied, does not touch the licence mark, and the next cycle continues', async () => {
    newFormula('F-NEW');
    fail = new TransportError('http_error', 500);
    const svc = service();
    await expect(svc.syncNow()).rejects.toThrow('http_error');
    expect(svc.status()).toMatchObject({ lastError: 'http_error', lastRunAt: null, pendingChanges: 3, lastServerTime: null });
    expect(confirmed).toEqual([]);
    fail = null;
    await svc.syncNow();
    expect(svc.status()).toMatchObject({ lastError: null, pendingChanges: 0 });
  });
});

describe('automatic sync', () => {
  it('stays off by default and with no interval; with both it starts one timer, and a tick syncs only while the network is allowed', async () => {
    const off = service();
    expect(off.start()).toBe(false);
    expect(ticks).toEqual([]);

    config = { ...config, autoSync: { enabled: true, intervalSeconds: 60 } };
    const on = service();
    expect(on.start()).toBe(true);
    expect(ticks).toHaveLength(1);
    expect(on.status()).toMatchObject({ autoActive: true, autoIntervalSeconds: 60 });

    newFormula('F-AUTO');
    network.set(false);
    expect(await on.tick()).toBe('skipped_no_permission');
    expect(on.status().pendingChanges).toBe(3);
    expect(server.rows.size).toBe(Object.values(costingRows()).flat().length);

    network.set(true);
    expect(await on.tick()).toBe('ran');
    expect(on.status()).toMatchObject({ pendingChanges: 0, lastTrigger: 'auto' });
    on.stop();
    expect(ticks).toEqual([]);
  });

  it('a failed automatic cycle does not throw out of the timer and is shown as the last error; a tick during a manual cycle is skipped', async () => {
    config = { ...config, autoSync: { enabled: true, intervalSeconds: 60 } };
    fail = new TransportError('http_error', 503);
    const svc = service();
    expect(await svc.tick()).toBe('failed');
    expect(svc.status().lastError).toBe('http_error');

    fail = null;
    let release: () => void = () => undefined;
    const slow = service({ createTransport: () => ({ push: async (b) => server.push(b), pull: async (s) => { await new Promise<void>((r) => { release = r; }); return server.pull(s); } }) });
    const manual = slow.syncNow();
    expect(await slow.tick()).toBe('skipped_running');
    release();
    await manual;
  });
});

describe('U-09: the server time recovers a device locked by a clock set-back', () => {
  /** The real LocalApi check, with the device clock at `iso`. */
  const statusAt = (iso: string): string => {
    nowIso = iso;
    return api.license().status;
  };

  it('0h / 23h / 24h back stay valid, 25h back locks, and a successful sync with the server time unlocks it once the clock is right', async () => {
    expect(statusAt('2026-12-05T12:00:00Z')).toBe('valid'); // the mark is 12-05 12:00
    expect(statusAt('2026-12-05T12:00:00Z')).toBe('valid'); // 0h
    expect(statusAt('2026-12-04T13:00:00Z')).toBe('valid'); // 23h
    expect(statusAt('2026-12-04T12:00:00Z')).toBe('valid'); // 24h
    expect(statusAt('2026-12-04T11:00:00Z')).toBe('clock_rolled_back'); // 25h

    // the clock was wrong forward earlier and is right now (12-01); the server says the real time is 12-01 09:00:30
    server.serverTime = '2026-12-01T09:00:30Z';
    nowIso = '2026-12-01T09:00:00Z';
    const svc = service();
    await svc.syncNow();

    expect(confirmed).toEqual(['2026-12-01T09:00:30Z']);
    expect(svc.status().lastServerTime).toBe('2026-12-01T09:00:30Z');
    expect(statusAt('2026-12-01T09:01:00Z')).toBe('valid');
  });

  it('the server time is only accepted from a cycle that succeeded, and a missing or malformed value changes nothing', async () => {
    expect(statusAt('2026-12-05T12:00:00Z')).toBe('valid');
    expect(statusAt('2026-12-01T00:00:00Z')).toBe('clock_rolled_back');

    server.serverTime = undefined; // an older server
    await service().syncNow();
    server.serverTime = '2026-12-01 00:00:00'; // not the Y-m-dTH:i:sZ shape
    await service().syncNow();
    server.serverTime = '2026-12-01T00:00:00Z';
    fail = new TransportError('http_error', 500);
    await expect(service().syncNow()).rejects.toThrow();
    expect(confirmed).toEqual([]);
    expect(statusAt('2026-12-01T00:00:00Z')).toBe('clock_rolled_back');

    fail = null;
    await service().syncNow();
    expect(confirmed).toEqual(['2026-12-01T00:00:00Z']);
    expect(statusAt('2026-12-01T00:00:00Z')).toBe('valid');
  });

  it('a device whose clock is still wrong stays locked after syncing: the server time moves the mark, it does not forgive the clock', async () => {
    expect(statusAt('2026-12-05T12:00:00Z')).toBe('valid');
    server.serverTime = '2026-12-05T12:00:30Z';
    nowIso = '2026-12-01T00:00:00Z'; // still set back
    await service().syncNow();
    expect(statusAt('2026-12-01T00:00:00Z')).toBe('clock_rolled_back');
  });

  it('the licence still reaches the server when the device is locked (the sync is how it recovers), over the real transport headers', async () => {
    expect(statusAt('2026-12-05T12:00:00Z')).toBe('valid');
    expect(statusAt('2026-12-01T00:00:00Z')).toBe('clock_rolled_back');
    const seen: Record<string, string>[] = [];
    const svc = service({
      createTransport: (baseUrl) => createTransport({
        baseUrl,
        licence: () => fixture('valid.lic'),
        deviceId: () => 'device-1',
        networkAllowed: network.allowed,
        fetch: async (url, init) => {
          seen.push(init.headers);
          const body = url.includes('/push') ? server.push(JSON.parse(init.body as string)) : server.pull(Number(new URL(url).searchParams.get('since')));
          return { ok: true, status: 200, json: async () => body };
        },
        encodeBase64: (t) => Buffer.from(t).toString('base64'),
      }),
    });
    await svc.syncNow();
    expect(seen.length).toBeGreaterThan(0);
    expect(seen[0]!.Authorization).toBe(`Licence ${Buffer.from(fixture('valid.lic')).toString('base64')}`);
    expect(seen[0]!['X-Device-Id']).toBe('device-1');
  });
});
