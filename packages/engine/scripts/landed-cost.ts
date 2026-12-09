/**
 * The landed ("delivered") cost of the materials of one shipment (G-07 + G-08), by the engine's own buildLandedCost. The Laravel app calls
 * this from App\Support\Engine\EngineRunner for the shipment editor's live preview and to offer a delivered unit cost to the cost report;
 * PHP and the browser never allocate, convert or round a cost.
 *
 * stdin : NDJSON, one ShipmentInput per line `{ shipmentDate, currency, lines, charges, fxRates?, vat?, places?, policy? }` (src/landed/landed-cost.ts).
 *         One shipment is one line; the delivered-cost views (tier optimizer, cost report) send every shipment in ONE run instead of one Node process each.
 * stdout: NDJSON, one LandedCostReport `{ ok, lines, charges, vat, totals, missing, warnings, inputHash, outputHash }` per input line, in the same order
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/landed-cost.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or lacks `lines` and `charges`.
 */
import { buildLandedCost, type ShipmentInput } from '../src/landed/landed-cost';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

const lines = (await readStdin()).split('\n').filter((line) => line.trim() !== '');
const reports: string[] = [];

for (const [index, line] of lines.entries()) {
  let input: unknown;
  try {
    input = JSON.parse(line);
  } catch {
    console.error(`landed-cost: line ${index + 1} is not valid JSON.`);
    process.exit(2);
  }

  const given = input as Partial<ShipmentInput> | null;
  if (typeof given !== 'object' || given === null || !Array.isArray(given.lines) || !Array.isArray(given.charges)) {
    console.error(`landed-cost: line ${index + 1} must be {"shipmentDate": "...", "currency": "...", "lines": [...], "charges": [...]}.`);
    process.exit(2);
  }

  reports.push(JSON.stringify(buildLandedCost(given as ShipmentInput)));
}

if (reports.length === 0) {
  console.error('landed-cost: stdin holds no shipment.');
  process.exit(2);
}

process.stdout.write(`${reports.join('\n')}\n`);
