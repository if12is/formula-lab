/**
 * The update manifest and its verification. Format (see plan/02-specs/desktop-offline.md, "Update contract"):
 *   { version, channel, files: [{ url, sha512, size }], releasedAt, minSupportedVersion, mirrorSchemaVersion? }
 * `sha512` is lowercase HEX of the file's bytes. `mirrorSchemaVersion` is OPTIONAL: when the release changes the local SQLite mirror's schema it
 * must say so, and the app then takes a backup first; when absent the app cannot know and backs up anyway.
 * A file is verified (size and hash) BEFORE it is handed to any installer; a mismatch means it is never staged.
 */
import { createHash, timingSafeEqual } from 'node:crypto';
import { isSecureOrLocalUrl } from '../network/permission';
import type { UpdateChannel } from './config';
import { parseSemver } from './version';

export class UpdateError extends Error {
  constructor(public readonly code: string, detail = '') {
    super(detail === '' ? code : `${code}: ${detail}`);
    this.name = 'UpdateError';
  }
}

export interface ManifestFile {
  url: string;
  sha512: string;
  size: number;
}

export interface UpdateManifest {
  version: string;
  channel: UpdateChannel;
  files: ManifestFile[];
  releasedAt: string;
  minSupportedVersion: string;
  mirrorSchemaVersion: number | null;
}

const HEX512 = /^[0-9a-f]{128}$/;

export function parseManifest(raw: unknown): UpdateManifest {
  if (typeof raw !== 'object' || raw === null) {
    throw new UpdateError('manifest_invalid', 'not an object');
  }
  const m = raw as Record<string, unknown>;
  const fail = (field: string): never => {
    throw new UpdateError('manifest_invalid', field);
  };
  if (typeof m.version !== 'string' || parseSemver(m.version) === null) {
    fail('version');
  }
  if (m.channel !== 'stable' && m.channel !== 'beta') {
    fail('channel');
  }
  if (typeof m.minSupportedVersion !== 'string' || parseSemver(m.minSupportedVersion) === null) {
    fail('minSupportedVersion');
  }
  if (typeof m.releasedAt !== 'string' || Number.isNaN(Date.parse(m.releasedAt))) {
    fail('releasedAt');
  }
  if (!Array.isArray(m.files) || m.files.length === 0) {
    fail('files');
  }
  const files = (m.files as unknown[]).map((entry, i): ManifestFile => {
    const f = (typeof entry === 'object' && entry !== null ? entry : {}) as Record<string, unknown>;
    if (typeof f.url !== 'string' || !isSecureOrLocalUrl(f.url)) {
      return fail(`files[${i}].url`);
    }
    if (typeof f.sha512 !== 'string' || !HEX512.test(f.sha512)) {
      return fail(`files[${i}].sha512`);
    }
    if (typeof f.size !== 'number' || !Number.isSafeInteger(f.size) || f.size <= 0) {
      return fail(`files[${i}].size`);
    }
    return { url: f.url, sha512: f.sha512, size: f.size };
  });
  const schema = m.mirrorSchemaVersion;
  if (schema !== undefined && schema !== null && (typeof schema !== 'number' || !Number.isInteger(schema) || schema < 1)) {
    fail('mirrorSchemaVersion');
  }
  return {
    version: m.version as string,
    channel: m.channel as UpdateChannel,
    files,
    releasedAt: m.releasedAt as string,
    minSupportedVersion: m.minSupportedVersion as string,
    mirrorSchemaVersion: typeof schema === 'number' ? schema : null,
  };
}

export function sha512Hex(bytes: Uint8Array): string {
  return createHash('sha512').update(bytes).digest('hex');
}

/** Throws `size_mismatch` or `hash_mismatch` (constant-time compare); returns normally only for bytes that match the manifest entry exactly. */
export function verifyFile(file: ManifestFile, bytes: Uint8Array): void {
  if (bytes.byteLength !== file.size) {
    throw new UpdateError('size_mismatch', `${bytes.byteLength} != ${file.size}`);
  }
  const actual = Buffer.from(sha512Hex(bytes), 'hex');
  const expected = Buffer.from(file.sha512, 'hex');
  if (actual.length !== expected.length || !timingSafeEqual(actual, expected)) {
    throw new UpdateError('hash_mismatch', file.url);
  }
}
