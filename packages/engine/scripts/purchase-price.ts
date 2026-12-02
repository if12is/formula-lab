/**
 * G-06 / H-04: the engine's answers about actual purchases and production, for the Laravel app (App\Support\Engine\EngineRunner).
 *
 * stdin : JSON `{ "kind": "purchase-price", "items": [PurchasePriceInput] }` -> `{ "reports": [PurchasePriceReport] }`
 *         or `{ "kind": "reject-observed", "items": [RejectObservedInput] }` -> `{ "reports": [RejectObservedReport] }`
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/purchase-price.ts
 * Exit 0 for any answer; non-zero only when the input is not JSON or has no `items`.
 */
import { observedRejectPct, type RejectObservedInput } from '../src/packaging/reject-observed';
import { weightedAveragePurchasePrice, type PurchasePriceInput } from '../src/purchase/weighted-price';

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
  console.error('purchase-price: stdin is not valid JSON.');
  process.exit(2);
}

const body = input as { kind?: string; items?: unknown[] } | null;
if (typeof body !== 'object' || body === null || !Array.isArray(body.items) || (body.kind !== 'purchase-price' && body.kind !== 'reject-observed')) {
  console.error('purchase-price: expected {"kind": "purchase-price" | "reject-observed", "items": [...]} on stdin.');
  process.exit(2);
}

const reports = body.kind === 'purchase-price' ? (body.items as PurchasePriceInput[]).map(weightedAveragePurchasePrice) : (body.items as RejectObservedInput[]).map(observedRejectPct);
process.stdout.write(JSON.stringify({ reports }));
