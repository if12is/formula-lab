/**
 * The per-record version token: SHA-256 (hex) of the canonical JSON of the record's mirrored columns. The server computes the same
 * token for every row it exports (apps/api App\Support\Desktop\RecordVersion); a shared golden vector in tests/fixtures/record-version.json
 * is asserted on both sides. Canonical JSON = keys sorted, no whitespace; integers are written as strings (the engine's canonicalJson
 * refuses JS numbers on purpose), booleans stay booleans, null stays null.
 */
import { canonicalJson, sha256Hex } from '@fl/engine';
import type { WireRow } from '../db/mirror';

export function recordVersion(row: WireRow): string {
  const normalised: Record<string, string | boolean | null> = {};
  for (const [key, value] of Object.entries(row)) {
    normalised[key] = typeof value === 'number' ? String(value) : value;
  }
  return sha256Hex(canonicalJson(normalised));
}
