/**
 * Min / median / max of reported usage amounts (E-06) through the engine's own summariseScaledUsage, for the Laravel CPDat importer
 * (App\Support\Engine\EngineRunner::runLines). PHP never works out a statistic itself.
 *
 * stdin : NDJSON, one GROUP per line: `{ "key": string, "scale": 17, "amounts": [["low", "high", "central" | null], ...] }`
 *         (central null = the product states only a range: its mid-point is used). Every value is a non-negative integer STRING: a weight fraction as a whole number of 10^-scale units (no float crosses the pipe).
 * stdout: NDJSON, one answer per input line, in the same order:
 *         `{ "key", "ok": true, "records", "min", "median", "max" }` (percent, exact decimal text) or `{ "key", "ok": false, "missing": [{ property, reason }] }`.
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/usage-stats.ts
 * Exit 0 for any answer; 2 when a line is not valid JSON of that shape. The caller sends a bounded batch of groups per run.
 */
import { createInterface } from 'node:readline';
import { summariseScaledUsage, type ScaledAmount } from '../src/starting-points';

interface GroupLine {
  readonly key: string;
  readonly scale: number;
  readonly amounts: readonly (readonly [string, string, string | null])[];
}

function parseLine(line: string): GroupLine | null {
  try {
    const value = JSON.parse(line) as Partial<GroupLine>;
    if (typeof value.key !== 'string' || typeof value.scale !== 'number' || !Array.isArray(value.amounts)) {
      return null;
    }
    return value as GroupLine;
  } catch {
    return null;
  }
}

const out: string[] = [];
let lineNumber = 0;

for await (const line of createInterface({ input: process.stdin, crlfDelay: Infinity })) {
  if (line.trim() === '') {
    continue;
  }
  lineNumber++;
  const group = parseLine(line);
  if (group === null) {
    console.error(`usage-stats: line ${lineNumber} is not {"key", "scale", "amounts"} JSON.`);
    process.exit(2);
  }
  const amounts: ScaledAmount[] = group.amounts.map((triple) => ({ low: triple[0], high: triple[1], central: triple[2] }));
  const result = summariseScaledUsage(amounts, group.scale);
  out.push(JSON.stringify(result.ok ? { key: group.key, ok: true, ...result.value } : { key: group.key, ok: false, missing: result.missing }));
}

process.stdout.write(out.length === 0 ? '' : `${out.join('\n')}\n`);
