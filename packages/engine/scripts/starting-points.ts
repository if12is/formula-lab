/**
 * Sourced starting points (SP-1) through the engine's own functions. The Laravel app calls this from App\Support\Engine\EngineRunner
 * so PHP never sums a formula, converts a basis or judges a range itself.
 *
 * stdin : JSON `{ "op": "validate", "data", "registry", "templates" }`
 *         or `{ "op": "draft", "formula": StartingFormula, "mapping": { role: materialId|null } }`
 * stdout: `{ "ok": true, "value": ... }` or `{ "ok": false, "missing": [{ property, reason }] }`; the draft op also echoes `warnings`.
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/starting-points.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or names no known op.
 */
import type { FormulaTemplate, ProductFamilyRegistry } from '../src/families';
import { buildStartingDraft, startingFormulaTotal, startingPointCoverage, validateStartingPoints, type StartingFormula } from '../src/starting-points';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let input: Record<string, unknown>;
try {
  input = JSON.parse(await readStdin());
} catch {
  console.error('starting-points: stdin is not valid JSON.');
  process.exit(2);
}

if (input.op === 'validate') {
  const registry = input.registry as ProductFamilyRegistry;
  const templates = input.templates as FormulaTemplate[];
  const result = validateStartingPoints(input.data, registry, templates);
  process.stdout.write(JSON.stringify(result.ok
    ? {
      ok: true,
      value: {
        coverage: startingPointCoverage(result.value, registry, templates),
        formulaTotals: Object.fromEntries(result.value.formulas.map((f) => [f.code, startingFormulaTotal(f.lines).toString()])),
      },
    }
    : { ok: false, missing: result.missing }));
} else if (input.op === 'draft') {
  const result = buildStartingDraft(input.formula as StartingFormula, (input.mapping ?? {}) as Record<string, string | null>);
  process.stdout.write(JSON.stringify(result.ok ? { ok: true, value: result.value, warnings: result.warnings } : { ok: false, missing: result.missing }));
} else {
  console.error('starting-points: expected {"op": "validate" | "draft", ...} on stdin.');
  process.exit(2);
}
