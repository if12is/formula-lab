/**
 * Cross-language check helper (used by apps/api tests): reads `{ "snapshot": <desktop snapshot>, "versionId": "<uuid>" }` from stdin,
 * applies the snapshot to an in-memory SQLite mirror exactly as the desktop app does, and prints the offline cost report as JSON.
 * Run: node --experimental-transform-types --no-warnings --import ../../packages/engine/scripts/node-ts/register.mjs scripts/cost-from-snapshot.ts
 */
import { openDatabase } from '../src/db/database';
import { offlineCostReport } from '../src/offline/cost';
import { applyPull } from '../src/sync/pull';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

const input = JSON.parse(await readStdin()) as { snapshot: unknown; versionId: string };
const db = openDatabase(':memory:');
applyPull(db, input.snapshot, '2026-12-04T00:00:00Z');
process.stdout.write(JSON.stringify(offlineCostReport(db, input.versionId).report));
