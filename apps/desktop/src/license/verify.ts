/**
 * Offline license verification for the desktop app (U-09 on the client). TypeScript twin of App\Support\License\LicenseVerifier:
 * the same envelope, the same Ed25519 detached signature over the EXACT payload bytes, the same checks in the same order, the
 * same status names. Only the PUBLIC key is ever present. Ed25519 comes from node:crypto (libsodium-compatible: both are RFC 8032);
 * a cross-language test verifies licenses issued by `php artisan license:issue`. "Now" is passed in; nothing here reads the clock.
 */
import { createPublicKey, verify } from 'node:crypto';

export type LicenseStatus =
  | 'valid' | 'missing' | 'no_public_key' | 'unreadable' | 'bad_signature' | 'unknown_plan'
  | 'not_yet_valid' | 'expired' | 'wrong_tenant' | 'wrong_device' | 'clock_rolled_back';

export interface LicenseClaims {
  tenant: string;
  plan: string;
  features: string[];
  issued_at: string;
  expires_at: string;
  device: string | null;
}

export interface LicenseCheck {
  status: LicenseStatus;
  license?: LicenseClaims;
}

export interface VerifyOptions {
  contents: string | null;
  /** 32-byte Ed25519 public key, base64 (LICENSE_PUBLIC_KEY of the server). */
  publicKeyBase64: string | null;
  now: Date;
  knownPlans: readonly string[];
  expectedTenant?: string | null;
  deviceId?: string | null;
  /** The latest time this install has seen (U-09 clock guard, kept by the caller); null = none yet. */
  highWater?: Date | null;
  /** Hours of clock set-back tolerated below `highWater`; default CLOCK_TOLERANCE_HOURS. */
  clockToleranceHours?: number;
}

/** Provisional owner default (OWNER-DECISIONS 24): a clock set back by more than this invalidates an offline licence until it is verified online. Mirrors config/license.php. */
export const CLOCK_TOLERANCE_HOURS = 24;

const FORMAT = 'fl-license';
const VERSION = 1;
const ALGORITHM = 'Ed25519';
const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/;
/** DER prefix of an Ed25519 SubjectPublicKeyInfo; the 32 raw key bytes follow. */
const SPKI_PREFIX = Buffer.from('302a300506032b6570032100', 'hex');
const STD_B64 = /^[A-Za-z0-9+/]+={0,2}$/;
const URL_B64 = /^[A-Za-z0-9_-]*$/;

function decodeUrlSafe(text: string): Buffer | null {
  return URL_B64.test(text) && text.length % 4 !== 1 ? Buffer.from(text, 'base64url') : null;
}

/** Strict `Y-m-dTH:i:sZ` UTC date (round-trips, so 2026-02-31 is refused). */
export function parseLicenseDate(value: string): Date | null {
  if (!DATE_PATTERN.test(value)) {
    return null;
  }
  const d = new Date(value);
  return Number.isNaN(d.getTime()) || d.toISOString().replace('.000Z', 'Z') !== value ? null : d;
}

function publicKey(base64: string | null): Buffer | null {
  if (base64 === null || base64.trim() === '') {
    return null;
  }
  const text = base64.trim();
  if (!STD_B64.test(text)) {
    return null;
  }
  const raw = Buffer.from(text, 'base64');
  return raw.length === 32 ? raw : null;
}

function claimsOf(payload: Buffer): LicenseClaims | null {
  let data: unknown;
  try {
    data = JSON.parse(payload.toString('utf8'));
  } catch {
    return null;
  }
  if (typeof data !== 'object' || data === null || Array.isArray(data)) {
    return null;
  }
  const d = data as Record<string, unknown>;
  if (
    typeof d.tenant !== 'string' || d.tenant === '' || typeof d.plan !== 'string' ||
    !Array.isArray(d.features) || !d.features.every((f) => typeof f === 'string') ||
    typeof d.issued_at !== 'string' || typeof d.expires_at !== 'string' ||
    (d.device !== undefined && d.device !== null && typeof d.device !== 'string')
  ) {
    return null;
  }
  if (parseLicenseDate(d.issued_at) === null || parseLicenseDate(d.expires_at) === null) {
    return null;
  }
  return { tenant: d.tenant, plan: d.plan, features: d.features as string[], issued_at: d.issued_at, expires_at: d.expires_at, device: (d.device as string | null | undefined) ?? null };
}

export function verifyLicense(o: VerifyOptions): LicenseCheck {
  if (o.contents === null || o.contents.trim() === '') {
    return { status: 'missing' };
  }
  const key = publicKey(o.publicKeyBase64);
  if (key === null) {
    return { status: 'no_public_key' };
  }
  let envelope: unknown;
  try {
    envelope = JSON.parse(o.contents);
  } catch {
    return { status: 'unreadable' };
  }
  const e = envelope as Record<string, unknown> | null;
  if (typeof e !== 'object' || e === null || e.format !== FORMAT || e.version !== VERSION || e.alg !== ALGORITHM || typeof e.payload !== 'string' || typeof e.signature !== 'string') {
    return { status: 'unreadable' };
  }
  const payload = decodeUrlSafe(e.payload);
  const signature = decodeUrlSafe(e.signature);
  if (payload === null || signature === null || signature.length !== 64) {
    return { status: 'unreadable' };
  }
  const keyObject = createPublicKey({ key: Buffer.concat([SPKI_PREFIX, key]), format: 'der', type: 'spki' });
  if (!verify(null, payload, keyObject, signature)) {
    return { status: 'bad_signature' };
  }
  const license = claimsOf(payload);
  if (license === null) {
    return { status: 'unreadable' };
  }
  const issued = parseLicenseDate(license.issued_at) as Date;
  const expires = parseLicenseDate(license.expires_at) as Date;
  const t = o.now.getTime();
  let status: LicenseStatus = 'valid';
  if (!o.knownPlans.includes(license.plan)) {
    status = 'unknown_plan';
  } else if (o.expectedTenant != null && o.expectedTenant !== license.tenant) {
    status = 'wrong_tenant';
  } else if (license.device !== null && license.device !== (o.deviceId ?? null)) {
    status = 'wrong_device';
  } else if (t < issued.getTime()) {
    status = 'not_yet_valid';
  } else if (t >= expires.getTime()) {
    status = 'expired';
  } else if (o.highWater != null && t < o.highWater.getTime() - (o.clockToleranceHours ?? CLOCK_TOLERANCE_HOURS) * 3_600_000) {
    status = 'clock_rolled_back';
  }
  return { status, license };
}
