/**
 * F-13 follow-up: the share of the materials used in the approved formulas that have a complete delivered cost, by the engine's own function
 * (src/landed/coverage.ts). The Laravel app lists the materials and whether each has a delivered cost (App\Support\Engine\EngineRunner); it only
 * shows the answer.
 *
 * stdin : JSON `{ "items": [{ materialId: string, hasDelivered: boolean }], "thresholdPct"?: "80" }` (the threshold adds thresholdPct + thresholdExceeded)
 * stdout: Result JSON: `{ ok: true, value: DeliveredCoverage, warnings }` or `{ ok: false, missing, warnings }`
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/delivered-coverage.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or has no `items`.
 */
import { deliveredCoverage, type CoverageItem } from '../src/landed/coverage';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let input: { items?: unknown; thresholdPct?: unknown };
try {
  input = JSON.parse(await readStdin()) as { items?: unknown; thresholdPct?: unknown };
} catch {
  console.error('delivered-coverage: stdin is not valid JSON.');
  process.exit(2);
}
if (typeof input !== 'object' || input === null || !Array.isArray(input.items)) {
  console.error('delivered-coverage: expected {"items": [...]} on stdin.');
  process.exit(2);
}

process.stdout.write(JSON.stringify(deliveredCoverage(input.items as CoverageItem[], input.thresholdPct === undefined ? undefined : (input.thresholdPct as string))));
