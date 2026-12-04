/**
 * W-03: the measurement calculations (src/quality/measurements.ts), for the Laravel app (App\Support\Engine\EngineRunner). The app records what
 * happened (cost reports, batch figures, durations measured by its monotonic clock at the time) and asks the engine for the comparison and the
 * description; it calculates nothing itself and the engine reads no clock.
 *
 * stdin : JSON `{ "op": "cost-comparison" | "batch-outcome" | "describe", "items": [ ...argument object of the function... ] }`
 * stdout: JSON `{ "results": [ Result, ... ] }`, one per item, in order
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/measurements.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or the op is unknown.
 */
import { batchOutcome, costComparison, describeValues } from '../src/quality/measurements';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let request: { op?: unknown; items?: unknown };
try {
  request = JSON.parse(await readStdin()) as { op?: unknown; items?: unknown };
} catch {
  console.error('measurements: stdin is not valid JSON.');
  process.exit(2);
}
if (typeof request !== 'object' || request === null || !Array.isArray(request.items)) {
  console.error('measurements: expected {"op": "...", "items": [...]} on stdin.');
  process.exit(2);
}

const items = request.items as never[];
let results: unknown[];
switch (request.op) {
  case 'cost-comparison':
    results = items.map((item) => costComparison(item));
    break;
  case 'batch-outcome':
    results = items.map((item) => batchOutcome(item));
    break;
  case 'describe':
    results = items.map((item) => describeValues(item));
    break;
  default:
    console.error(`measurements: unknown op ${JSON.stringify(request.op)}.`);
    process.exit(2);
}
process.stdout.write(JSON.stringify({ results }));
