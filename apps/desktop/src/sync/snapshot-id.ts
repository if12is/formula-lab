import { sha256Hex } from '@fl/engine';
import type { Snapshot } from './types';

/** SHA-256 over the "table:id:version" lines of every row, sorted by code unit and joined with "\n" (the server computes the same). */
export function snapshotId(s: Pick<Snapshot, 'tables'>): string {
  const lines: string[] = [];
  for (const [table, rows] of Object.entries(s.tables)) {
    for (const { row, version } of rows) {
      lines.push(`${table}:${String(row.id)}:${version}`);
    }
  }
  lines.sort((a, b) => (a < b ? -1 : a > b ? 1 : 0));
  return sha256Hex(lines.join('\n'));
}
