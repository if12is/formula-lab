/**
 * Imported regulatory reference data as compliance rules (N-03, M-05, N-10) through the engine's own functions, for the Laravel app
 * (App\Support\Engine\EngineRunner): PHP never reads a limit, a basis or a percent itself.
 *
 * stdin : JSON `{ "op": "coverage", "rows": { cosing: CosingRow[], ifra: IfraRow[] }, "options": ReferenceOptions, "sampleLimit"?: number }`
 * stdout: `{ "ok": true, "value": { tally, substances, rules, gaps, samples } }` (rules and gaps are counts, samples are the first rows of each reason; the rows stay in the database)
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/reference-rules.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or names no known op.
 */
import { buildReferenceRules, type ReferenceOptions, type ReferenceRows } from '../src/compliance/reference-rules';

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
  console.error('reference-rules: stdin is not valid JSON.');
  process.exit(2);
}

if (input.op === 'coverage') {
  const build = buildReferenceRules(input.rows as ReferenceRows, input.options as ReferenceOptions);
  const limit = typeof input.sampleLimit === 'number' ? input.sampleLimit : 5;
  const samples = new Map<string, { dataset: string; reason: string; examples: unknown[] }>();
  for (const gap of build.gaps) {
    const key = `${gap.dataset}:${gap.reason}`;
    const entry = samples.get(key) ?? { dataset: gap.dataset, reason: gap.reason, examples: [] };
    if (entry.examples.length < limit) {
      const p = gap.provenance;
      entry.examples.push({
        id: gap.id,
        substance: p.substance,
        cas: gap.cas,
        reference: p.dataset === 'cosing' ? `${p.annex}:${p.refNumber}` : `${p.standardKey}${p.ifraCategory === undefined ? '' : `:${p.ifraCategory}`}`,
        rawLimit: p.rawLimit,
        productTypeText: p.productTypeText,
      });
    }
    samples.set(key, entry);
  }
  process.stdout.write(
    JSON.stringify({
      ok: true,
      value: { tally: build.tally, substances: build.substances, rules: build.rules.length, gaps: build.gaps.length, samples: [...samples.values()] },
    }),
  );
} else {
  console.error('reference-rules: expected {"op": "coverage", ...} on stdin.');
  process.exit(2);
}
