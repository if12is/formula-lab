/**
 * F-12: the signed batch report of a formula version made in one production batch, from the same inputs the cost report takes (lines,
 * price quotes, exchange rates) plus the batch (net size, planned wastage) and the identity of the record. Prices are picked by the
 * engine's own rule, `calculate` costs and plans, `buildBatchReport` freezes the document and hashes it. Nothing is computed outside the
 * engine; a gap stops the report unless a draft is allowed (then the document says so and the flag is hashed).
 */
import { calculate } from '../calculate';
import { ENGINE_VERSION, type EngineInput, type SourcedValue } from '../contract';
import { resolveLinePrices, type CostReportInput } from '../costing/cost-report';
import type { FxRate } from '../core/fx';
import type { QuantityJSON } from '../core/quantity';
import type { Result } from '../core/result';
import { buildBatchReport, computeReportHash, type BatchReport, type BatchReportMeta } from './batch-report';

export interface BatchReportRequest extends Pick<CostReportInput, 'lines' | 'quotes' | 'datasetVersion'> {
  fxRates?: readonly FxRate[];
  /** Net batch size (kg or L) and the planned wastage in percent; both required to plan masses, omitted for a cost-only report. */
  batch?: { size: QuantityJSON; wastagePct: string };
  /** The density measured on this product (batch check, lab): without it the batch plan reports it missing and the report is a draft. */
  productDensity?: SourcedValue;
  meta: BatchReportMeta;
  allowDraft?: boolean;
}

/** The engine input a request stands for (also what its inputHash is taken over). */
export function engineInputOf(request: BatchReportRequest): EngineInput {
  const { resolved, prices } = resolveLinePrices(request);
  return {
    engineVersion: ENGINE_VERSION,
    datasetVersion: request.datasetVersion,
    formula: {
      lines: resolved.map((r) => ({ materialId: r.line.materialId, percentWW: r.percent ?? '' })),
      ...(request.productDensity === undefined ? {} : { productDensity: request.productDensity }),
    },
    ...(request.batch === undefined ? {} : { batch: { size: request.batch.size, wastagePct: request.batch.wastagePct } }),
    prices,
    fxRates: [...(request.fxRates ?? [])],
    policy: { rounding: 'default' },
  };
}

/** Runs the whole chain: resolve prices, calculate, build the report. */
export function batchReportFromRequest(request: BatchReportRequest): Result<BatchReport> {
  const input = engineInputOf(request);
  return buildBatchReport(input, calculate(input), request.meta, { allowDraft: request.allowDraft === true });
}

export interface BatchReportCheck {
  /** The hash stored with the document matches the document body. */
  bodyMatches: boolean;
  /** Rebuilding the report from the stored request gives the same hash. */
  recomputedMatches: boolean;
  storedHash: string;
  /** Hash of the stored body, recomputed now. */
  bodyHash: string;
  /** Hash of the report rebuilt from the request, or null when the rebuild refused. */
  recomputedHash: string | null;
}

/** Verifies a stored report two ways: its own body, and a full re-computation from the request it was built from. */
export function checkBatchReport(report: BatchReport, request: BatchReportRequest): BatchReportCheck {
  const bodyHash = computeReportHash(report);
  const rebuilt = batchReportFromRequest({ ...request, allowDraft: report.draft || request.allowDraft === true });
  const recomputedHash = rebuilt.ok ? rebuilt.value.reportHash : null;
  return {
    bodyMatches: bodyHash === report.reportHash,
    recomputedMatches: recomputedHash === report.reportHash,
    storedHash: report.reportHash,
    bodyHash,
    recomputedHash,
  };
}
