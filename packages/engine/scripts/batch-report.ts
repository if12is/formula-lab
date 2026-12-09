/**
 * The signed batch report of a production batch (F-12), by the engine. The Laravel app calls this from App\Support\Engine\EngineRunner.
 *
 * stdin : JSON `{ "op": "build", "request": BatchReportRequest }` -> `{ ok, report?, missing, warnings }`
 *         or `{ "op": "check", "request": BatchReportRequest, "report": BatchReport }` -> `{ ok: true, check: BatchReportCheck }`
 * Run   : node --experimental-transform-types --import ./scripts/node-ts/register.mjs scripts/batch-report.ts
 * Exit 0 for any answer; non-zero only when stdin is not JSON or not shaped like the above.
 */
import type { BatchReport } from '../src/report/batch-report';
import { batchReportFromRequest, checkBatchReport, type BatchReportRequest } from '../src/report/from-quotes';

async function readStdin(): Promise<string> {
  const chunks: Buffer[] = [];
  for await (const chunk of process.stdin) {
    chunks.push(chunk as Buffer);
  }
  return Buffer.concat(chunks).toString('utf8');
}

let body: { op?: string; request?: BatchReportRequest; report?: BatchReport } | null;
try {
  body = JSON.parse(await readStdin()) as typeof body;
} catch {
  console.error('batch-report: stdin is not valid JSON.');
  process.exit(2);
}

if (body === null || typeof body !== 'object' || body.request === undefined || !Array.isArray(body.request.lines)) {
  console.error('batch-report: expected {"op": "build"|"check", "request": {...}} on stdin.');
  process.exit(2);
}

if (body.op === 'build') {
  const result = batchReportFromRequest(body.request);
  process.stdout.write(JSON.stringify(result.ok ? { ok: true, report: result.value, missing: [], warnings: result.warnings } : { ok: false, missing: result.missing, warnings: result.warnings }));
} else if (body.op === 'check' && body.report !== undefined) {
  process.stdout.write(JSON.stringify({ ok: true, check: checkBatchReport(body.report, body.request) }));
} else {
  console.error('batch-report: unknown op.');
  process.exit(2);
}
