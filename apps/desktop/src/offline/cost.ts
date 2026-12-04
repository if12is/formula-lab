/**
 * The offline cost report: the SAME engine call the server makes (packages/engine buildCostReport via scripts/cost-report.ts),
 * fed from the local SQLite mirror. This file only shapes inputs, exactly as App\Services\Costing\CostReportEngineService and
 * App\Services\Currency\ExchangeRateLookupService do; nothing is costed here. A price with no usable exchange rate, a material
 * with no price, an unbalanced formula: the engine reports `missing[]`, never a zero.
 */
import { buildCostReport, type CostReport, type FxRate } from '@fl/engine';
import { getMeta, type Db } from '../db/database';
import { normalizeDecimal } from './decimal';

interface LineRow {
  trade_material_id: string;
  percent_ww: string | null;
  is_qs: number;
}
interface PriceRow {
  id: string;
  trade_material_id: string;
  amount: string;
  currency: string;
  quoted_on: string;
  source_id: string;
  confidence: string;
}
interface RateRow {
  from_currency: string;
  rate: string;
  rate_date: string;
  source_id: string;
  confidence: string;
  source_title: string;
}

type EngineInputLines = Parameters<typeof buildCostReport>[0]['lines'];
type EngineQuotes = Parameters<typeof buildCostReport>[0]['quotes'];

export interface OfflineCostReport {
  report: CostReport;
  /** material id -> trade name, for display. */
  materialNames: Record<string, string>;
}

/**
 * The rate that applies to a price: the latest global rate dated on or before the quote day; on one day the better confidence
 * (L1 < L2 ...), then the newer entry, then the lower id. Same rule as ExchangeRateLookupService::rateOn without a tenant.
 */
function rateOn(db: Db, currency: string, date: string): RateRow | undefined {
  return db
    .prepare(
      `SELECT r.from_currency, r.rate, r.rate_date, r.source_id, r.confidence, s.title AS source_title
         FROM exchange_rates r JOIN sources s ON s.id = r.source_id
        WHERE r.from_currency = ? AND r.to_currency = ? AND r.rate_date <= ? AND r.tenant_id IS NULL
        ORDER BY r.rate_date DESC, r.confidence ASC, r.created_at DESC, r.id ASC LIMIT 1`,
    )
    .get(currency, getMeta(db, 'base_currency') ?? '', date) as RateRow | undefined;
}

export function offlineCostReport(db: Db, formulaVersionId: string): OfflineCostReport {
  const base = getMeta(db, 'base_currency');
  const datasetVersion = getMeta(db, 'dataset_version');
  if (base === null || datasetVersion === null) {
    throw new Error('no snapshot pulled yet: the base currency and dataset version come from the server snapshot');
  }
  const supported = JSON.parse(getMeta(db, 'supported_currencies') ?? '[]') as string[];

  const lines = db.prepare('SELECT trade_material_id, percent_ww, is_qs FROM formula_lines WHERE formula_version_id = ? ORDER BY line_no').all(formulaVersionId) as unknown as LineRow[];

  const quotes: Record<string, EngineQuotes[string]> = {};
  const fxRates: FxRate[] = [];
  const materialNames: Record<string, string> = {};
  for (const { trade_material_id: materialId } of lines) {
    if (quotes[materialId] !== undefined) {
      continue;
    }
    const name = db.prepare('SELECT trade_name FROM trade_materials WHERE id = ?').get(materialId) as { trade_name: string } | undefined;
    materialNames[materialId] = name?.trade_name ?? materialId;
    const prices = db.prepare('SELECT id, trade_material_id, amount, currency, quoted_on, source_id, confidence FROM prices WHERE trade_material_id = ? ORDER BY created_at, id').all(materialId) as unknown as PriceRow[];
    quotes[materialId] = prices.map((p) => ({ value: p.amount, unit: p.currency as never, sourceId: p.source_id, confidence: p.confidence as never, validFrom: p.quoted_on }));
    for (const p of prices) {
      if (p.currency === base || !supported.includes(p.currency)) {
        continue;
      }
      const rate = rateOn(db, p.currency, p.quoted_on);
      if (rate !== undefined) {
        fxRates.push({
          from: p.currency as never,
          to: base as never,
          rate: rate.rate,
          date: rate.rate_date,
          sourceId: rate.source_id,
          source: rate.source_title,
          confidence: rate.confidence as never,
          forDate: p.quoted_on,
        });
      }
    }
  }

  const engineLines: EngineInputLines = lines.map((l) => ({
    materialId: l.trade_material_id,
    ...(l.percent_ww === null ? {} : { percentWW: normalizeDecimal(l.percent_ww) }),
    ...(l.is_qs === 1 ? { qs: true } : {}),
  }));

  return { report: buildCostReport({ datasetVersion, lines: engineLines, quotes, fxRates }), materialNames };
}
