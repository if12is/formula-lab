/**
 * The data-quality checks of the material data assistant (P-06), by the engine's own function: conflicts between sourced values the app already
 * stores (a SAP outside its stored range, a percentage outside 0..100, a composition that does not add up, a purchase price whose unit cannot be
 * converted). It only reports; a person decides and the app applies any fix through its own services.
 * The Laravel app calls this from App\Support\Engine\EngineRunner.
 *
 * stdin : JSON `{ "materials": [QaMaterialInput], "options": { "unitSlipTolerancePct": string | null } }`
 * stdout: JSON `{ "findings": [QaFinding], "skipped": [{ check, reason }] }`
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/data-qa.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or has no `materials`.
 */
import { checkMaterialData, type QaMaterialInput, type QaOptions } from '../src/data-qa';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let input: { materials?: unknown; options?: Partial<QaOptions> };
try {
  input = JSON.parse(await readStdin()) as typeof input;
} catch {
  console.error('data-qa: stdin is not valid JSON.');
  process.exit(2);
}
if (typeof input !== 'object' || input === null || !Array.isArray(input.materials)) {
  console.error('data-qa: expected {"materials": [...]} on stdin.');
  process.exit(2);
}

process.stdout.write(JSON.stringify(checkMaterialData(input.materials as QaMaterialInput[], { unitSlipTolerancePct: input.options?.unitSlipTolerancePct ?? null })));
