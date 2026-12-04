/**
 * X-01: the confidence profile of the values real calculations used, by the engine's own function (src/quality/data-quality.ts). The Laravel app
 * counts its usage records in SQL (one count per group, calculation, confidence and status) and calls this from App\Support\Engine\EngineRunner;
 * it only shows the answer.
 *
 * stdin : JSON `{ "rows": [{ group, calc, confidence: string|null, status: "known"|"unknown"|"missing", count: "<whole number>" }] }`
 * stdout: Result JSON: `{ ok: true, value: DataQualityReport, warnings }` or `{ ok: false, missing, warnings }`
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/data-quality.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or has no `rows`.
 */
import { dataQualityShares, type UsageCount } from '../src/quality/data-quality';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let input: { rows?: unknown };
try {
  input = JSON.parse(await readStdin()) as { rows?: unknown };
} catch {
  console.error('data-quality: stdin is not valid JSON.');
  process.exit(2);
}
if (typeof input !== 'object' || input === null || !Array.isArray(input.rows)) {
  console.error('data-quality: expected {"rows": [...]} on stdin.');
  process.exit(2);
}

process.stdout.write(JSON.stringify(dataQualityShares(input.rows as UsageCount[])));
