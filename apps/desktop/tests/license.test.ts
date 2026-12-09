/**
 * U-09 on the desktop: the TypeScript verifier against licenses issued by `php artisan license:issue` with a THROWAWAY key.
 * (a) committed fixtures issued once with that throwaway key (tests/fixtures/license/*; the private key was never stored);
 * (b) when `php` is available, a fresh key pair and fresh licenses are generated and verified in the same run.
 */
import { spawnSync } from 'node:child_process';
import { generateKeyPairSync, sign } from 'node:crypto';
import { mkdtempSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { parseLicenseDate, verifyLicense } from '../src/license/verify';

const fx = (name: string): string => readFileSync(new URL(`./fixtures/license/${name}`, import.meta.url), 'utf8');
const PUBLIC = fx('public-key.txt').trim();
const PLANS = JSON.parse(readFileSync(new URL('../db/plans.json', import.meta.url), 'utf8')).plans as string[];
const base = { publicKeyBase64: PUBLIC, knownPlans: PLANS, now: new Date('2026-12-04T00:00:00Z') };

describe('license verification (fixtures issued by PHP)', () => {
  it('a license issued by PHP verifies: valid, professional, tenant, features, dates', () => {
    const check = verifyLicense({ ...base, contents: fx('valid.lic') });
    expect(check.status).toBe('valid');
    expect(check.license).toMatchObject({ tenant: 'Test Tenant', plan: 'professional', issued_at: '2026-12-01T00:00:00Z', expires_at: '2027-12-01T00:00:00Z', device: null });
    expect(check.license?.features).toContain('tiers');
    expect(check.license?.features).not.toContain('production');
  });

  it('expiry is exclusive: valid one second before expires_at, expired at expires_at; not yet valid before issued_at', () => {
    const c = fx('valid.lic');
    expect(verifyLicense({ ...base, contents: c, now: new Date('2027-11-30T23:59:59Z') }).status).toBe('valid');
    expect(verifyLicense({ ...base, contents: c, now: new Date('2027-12-01T00:00:00Z') }).status).toBe('expired');
    expect(verifyLicense({ ...base, contents: c, now: new Date('2026-11-30T23:59:59Z') }).status).toBe('not_yet_valid');
    expect(verifyLicense({ ...base, contents: c, now: new Date('2026-12-01T00:00:00Z') }).status).toBe('valid');
    expect(verifyLicense({ ...base, contents: fx('expired.lic') }).status).toBe('expired');
  });

  it('highWater: 0h, 23h and exactly 24h back are tolerated, 25h back is clock_rolled_back (default margin 24h, configurable)', () => {
    const c = fx('valid.lic');
    const mark = new Date('2026-12-05T12:00:00Z');
    const at = (iso: string, extra: object = {}) => verifyLicense({ ...base, contents: c, now: new Date(iso), highWater: mark, ...extra }).status;
    expect(at('2026-12-05T12:00:00Z')).toBe('valid');
    expect(at('2026-12-04T13:00:00Z')).toBe('valid');
    expect(at('2026-12-04T12:00:00Z')).toBe('valid');
    expect(at('2026-12-04T11:00:00Z')).toBe('clock_rolled_back');
    expect(at('2026-12-05T10:59:00Z', { clockToleranceHours: 1 })).toBe('clock_rolled_back');
    expect(at('2026-12-05T11:00:00Z', { clockToleranceHours: 1 })).toBe('valid');
  });

  it('tenant and device bindings', () => {
    expect(verifyLicense({ ...base, contents: fx('valid.lic'), expectedTenant: 'Test Tenant' }).status).toBe('valid');
    expect(verifyLicense({ ...base, contents: fx('valid.lic'), expectedTenant: 'Other' }).status).toBe('wrong_tenant');
    expect(verifyLicense({ ...base, contents: fx('device.lic'), deviceId: 'device-1' }).status).toBe('valid');
    expect(verifyLicense({ ...base, contents: fx('device.lic'), deviceId: 'device-2' }).status).toBe('wrong_device');
    expect(verifyLicense({ ...base, contents: fx('device.lic') }).status).toBe('wrong_device');
  });

  it('an unknown plan, a missing/garbled public key and a missing/unreadable file', () => {
    expect(verifyLicense({ ...base, contents: fx('valid.lic'), knownPlans: ['free'] }).status).toBe('unknown_plan');
    expect(verifyLicense({ ...base, contents: fx('valid.lic'), publicKeyBase64: null }).status).toBe('no_public_key');
    expect(verifyLicense({ ...base, contents: fx('valid.lic'), publicKeyBase64: 'AAAA' }).status).toBe('no_public_key');
    expect(verifyLicense({ ...base, contents: null }).status).toBe('missing');
    expect(verifyLicense({ ...base, contents: '  \n' }).status).toBe('missing');
    expect(verifyLicense({ ...base, contents: 'not json' }).status).toBe('unreadable');
    expect(verifyLicense({ ...base, contents: '{"format":"x"}' }).status).toBe('unreadable');
  });

  it('a payload edited after signing (plan upgraded to factory) is a bad signature; so is a license under another key', () => {
    const env = JSON.parse(fx('valid.lic')) as { payload: string };
    const claims = JSON.parse(Buffer.from(env.payload, 'base64url').toString('utf8')) as Record<string, unknown>;
    claims.plan = 'factory';
    const tampered = { ...env, payload: Buffer.from(JSON.stringify(claims)).toString('base64url') };
    expect(verifyLicense({ ...base, contents: JSON.stringify(tampered) }).status).toBe('bad_signature');
    const other = generateKeyPairSync('ed25519').publicKey.export({ format: 'der', type: 'spki' }).subarray(-32).toString('base64');
    expect(verifyLicense({ ...base, contents: fx('valid.lic'), publicKeyBase64: other }).status).toBe('bad_signature');
  });

  it('a validly signed payload with broken claims is unreadable (signature is checked first, claims after)', () => {
    const { privateKey, publicKey } = generateKeyPairSync('ed25519');
    const payload = Buffer.from(JSON.stringify({ tenant: '', plan: 'free', features: [], issued_at: '2026-12-01T00:00:00Z', expires_at: '2027-12-01T00:00:00Z' }));
    const contents = JSON.stringify({ format: 'fl-license', version: 1, alg: 'Ed25519', payload: payload.toString('base64url'), signature: sign(null, payload, privateKey).toString('base64url') });
    const pub = publicKey.export({ format: 'der', type: 'spki' }).subarray(-32).toString('base64');
    expect(verifyLicense({ ...base, contents, publicKeyBase64: pub }).status).toBe('unreadable');
  });

  it('dates are strict: 2026-02-31 and a missing Z are refused', () => {
    expect(parseLicenseDate('2026-12-01T00:00:00Z')).not.toBeNull();
    expect(parseLicenseDate('2026-02-31T00:00:00Z')).toBeNull();
    expect(parseLicenseDate('2026-12-01T00:00:00')).toBeNull();
  });
});

const php = spawnSync('php', ['-v'], { encoding: 'utf8' });
const apiDir = new URL('../../api/', import.meta.url).pathname;

describe.skipIf(php.status !== 0)('license verification (fresh licenses issued by PHP in this run)', () => {
  it('a fresh throwaway key pair + license:issue round trip verifies in TypeScript,', () => {
    const dir = mkdtempSync(join(tmpdir(), 'fl-lic-'));
    try {
      const env = { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', LICENSE_PRIVATE_KEY_PATH: join(dir, 'owner.key') };
      const run = (args: string[]) => spawnSync('php', ['artisan', ...args], { cwd: apiDir, env, encoding: 'utf8' });
      const keys = run(['license:generate-keys', join(dir, 'owner.key')]);
      expect(keys.status, keys.stderr + keys.stdout).toBe(0);
      const pub = /LICENSE_PUBLIC_KEY=(\S+)/.exec(keys.stdout)![1]!;
      const out = join(dir, 'fresh.lic');
      const issued = run(['license:issue', '--tenant=Fresh Co', '--plan=factory', '--issued-at=2026-12-01T00:00:00Z', '--expires-at=2027-12-01T00:00:00Z', `--out=${out}`]);
      expect(issued.status, issued.stderr + issued.stdout).toBe(0);
      const check = verifyLicense({ ...base, publicKeyBase64: pub, contents: readFileSync(out, 'utf8') });
      expect(check.status).toBe('valid');
      expect(check.license).toMatchObject({ tenant: 'Fresh Co', plan: 'factory' });
      // the fixture's key does not verify this fresh license
      expect(verifyLicense({ ...base, contents: readFileSync(out, 'utf8') }).status).toBe('bad_signature');
    } finally {
      rmSync(dir, { recursive: true, force: true });
    }
  }, 60_000);
});
