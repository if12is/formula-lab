/**
 * Writes the FICTIONAL costing fixture (tests/support/fixture.ts costingRows) as a desktop snapshot file, for the Electron end-to-end
 * test: `node --experimental-transform-types --no-warnings --import ../../packages/engine/scripts/node-ts/register.mjs scripts/make-demo-snapshot.ts <out.json>`
 */
import { writeFileSync } from 'node:fs';
import { costingRows, snapshotOf } from '../tests/support/fixture';

const out = process.argv[2];
if (out === undefined) {
  throw new Error('usage: make-demo-snapshot.ts <out.json>');
}
writeFileSync(out, `${JSON.stringify(snapshotOf(costingRows()), null, 2)}\n`);
