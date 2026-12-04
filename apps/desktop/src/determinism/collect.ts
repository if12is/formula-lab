/**
 * T-04 (Electron part): the SAME corpus the Node test pins (packages/engine/tests/determinism/corpus.ts), bundled unchanged and
 * run inside Electron's main process (Node 24 / V8), inside an Electron renderer page (Chromium / V8, no Node) and, in the tests, in a
 * plain Chromium page. Every digest must equal packages/engine/tests/determinism/corpus.hashes.json.
 */
import { calculateHashes, computeCorpus } from '../../../../packages/engine/tests/determinism/corpus';

export interface DeterminismReport {
  corpus: Record<string, string>;
  calculate: { inputHash: string; outputHash: string };
}

export function collect(): DeterminismReport {
  return { corpus: computeCorpus(), calculate: calculateHashes() };
}
