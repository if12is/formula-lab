/**
 * H-06 / H-07: the actual fill of one SKU (nominal + overfill), its mL <-> g conversion by the MEASURED density, and the check that it fits the
 * container with the required headspace, by the engine's own actualFill, fillBothWays and headspaceCheck. The Laravel app calls this from
 * App\Support\Engine\EngineRunner for the BOM editor's fill card; PHP and the browser never add, multiply or convert a fill.
 *
 * stdin : JSON `{ "nominal": { value, unit }, "overfillPct"?: "3", "productDensity"?: SourcedValue, "brimfulMl"?: SourcedScalar,
 *                 "headspace"?: { kind: "pct"|"mL", value }, "containerId"?: string, "policy"?: ConfidencePolicy }`
 * stdout: JSON `{ "actual": Result<ActualFill>, "both": Result<{ mL, g }> | null, "check": FillCheck | null }`
 *         `both` and `check` are null while the actual fill itself is a gap (no overfill % typed): nothing is then guessed.
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/packaging-fill.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or lacks `nominal`.
 */
import { Quantity, isUnit } from '../src/core/quantity';
import { actualFill, fillBothWays, headspaceCheck, type HeadspaceCheckInput } from '../src/packaging/fill';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let input: unknown;
try {
  input = JSON.parse(await readStdin());
} catch {
  console.error('packaging-fill: stdin is not valid JSON.');
  process.exit(2);
}

const given = input as {
  nominal?: { value?: unknown; unit?: unknown };
  overfillPct?: string;
  productDensity?: HeadspaceCheckInput['productDensity'];
  brimfulMl?: HeadspaceCheckInput['brimfulMl'];
  headspace?: HeadspaceCheckInput['headspace'];
  containerId?: string;
  policy?: HeadspaceCheckInput['policy'];
};
const nominal = given?.nominal;
if (typeof input !== 'object' || input === null || typeof nominal?.value !== 'string' || typeof nominal.unit !== 'string' || !isUnit(nominal.unit)) {
  console.error('packaging-fill: expected {"nominal": {"value": "100", "unit": "mL"}} on stdin.');
  process.exit(2);
}

const policy = given.policy ?? {};
const actual = actualFill({ containerId: given.containerId, nominal: new Quantity(nominal.value, nominal.unit), overfillPct: given.overfillPct ?? undefined });
let both = null;
let check = null;
if (actual.ok) {
  const fill = new Quantity(actual.value.actual.value, actual.value.actual.unit);
  both = fillBothWays(fill, given.productDensity ?? undefined, policy, given.containerId);
  check = headspaceCheck({
    containerId: given.containerId,
    fill,
    productDensity: given.productDensity ?? undefined,
    brimfulMl: given.brimfulMl ?? undefined,
    headspace: given.headspace ?? undefined,
    policy,
  });
}
process.stdout.write(JSON.stringify({ actual, both, check }));
