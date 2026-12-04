import { createPrivateKey, createPublicKey, sign } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

/**
 * TEST-FIXTURE license key pair (U-09) for the disposable e2e run only: the seed is a throwaway value in the same spirit as E2E_MASTER_KEY, it
 * signs nothing but fixture licenses and its public half is the only key the e2e license server trusts. The owner's real private key lives
 * outside the repository (`php artisan license:generate-keys`); nothing here can issue a license for a real install.
 * Signing is done with Node's own Ed25519, so every e2e run also proves the PHP (libsodium) verifier accepts what another implementation signed.
 */
const SEED = Buffer.from('e2e-only-license-seed-32-bytes!!');
const PKCS8_ED25519_PREFIX = Buffer.from('302e020100300506032b657004220420', 'hex');

const privateKey = createPrivateKey({ key: Buffer.concat([PKCS8_ED25519_PREFIX, SEED]), format: 'der', type: 'pkcs8' });

/** Base64 of the 32 raw public key bytes (what LICENSE_PUBLIC_KEY holds). */
export const E2E_LICENSE_PUBLIC_KEY = createPublicKey(privateKey).export({ format: 'der', type: 'spki' }).subarray(-32).toString('base64');

/** The file the e2e license server reads; the spec rewrites it between scenarios (that server is used by that spec only). */
export const E2E_LICENSE_DIR = join(tmpdir(), 'fl-e2e-license');
export const E2E_LICENSE_PATH = join(E2E_LICENSE_DIR, 'active.lic');

const urlSafe = (bytes: Buffer): string => bytes.toString('base64url');

export interface E2eLicenseClaims {
  tenant: string;
  plan: string;
  features: string[];
  issued_at: string;
  expires_at: string;
  device?: string;
}

/** The text of a signed license (the documented envelope: payload + detached Ed25519 signature over the exact payload bytes). */
export function signedLicenseText(claims: E2eLicenseClaims): string {
  const ordered = Object.fromEntries(Object.entries(claims).sort(([a], [b]) => a.localeCompare(b)));
  const payload = Buffer.from(JSON.stringify(ordered));

  return JSON.stringify({ format: 'fl-license', version: 1, alg: 'Ed25519', payload: urlSafe(payload), signature: urlSafe(sign(null, payload, privateKey)) });
}

/** Installs the license text the e2e license server reads; null or empty means no license (an empty file counts as none). */
export function installLicenseText(text: string | null): void {
  mkdirSync(E2E_LICENSE_DIR, { recursive: true });
  writeFileSync(E2E_LICENSE_PATH, text ?? '');
}
