/**
 * Q-06: the ACTUAL cost of a production batch from actual purchase prices, against the calculated (approved) cost. Pure, decimal.js only, EGP.
 *
 * Costing method (a fixed, documented choice the owner may overturn, orchestration/HUMAN-TODO.md Q-06): the price of each material line is the
 * WEIGHTED AVERAGE of the actual Sanad purchases (G-06 `weightedAveragePurchasePrice`) over a look-back window ending at the batch date; FIFO
 * would need stock-consumption layers that live only in Sanad. The caller hands in, per line, the price each SOURCE offers; this function picks
 * ONE by a fixed order and records which, so a figure is never silently priced from a different source:
 *
 *   1. delivered   the delivered cost per unit of a complete G-07 shipment dated on or before the batch
 *   2. purchases   the G-06 weighted-average purchase price
 *   3. recorded    the unit cost the batch itself recorded for the line (packaging, whose unit is the piece, which G-06 does not price)
 *   4. quote       the stored price quote, ONLY when `allowQuoteFallback` is true; the line is then flagged `fallback`
 *
 * A line no source can price is a named gap (`missing[]`), never a zero, and the batch has no total until every gap is closed.
 *
 *   line cost    = actual quantity (in the unit the price is per) x price
 *   total        = Σ materials + Σ packaging + actual conversion cost;  per unit = total / units produced
 *   calculated   = planned quantity x the price the approved cost was built on (per line);  total = approved unit cost x units produced
 *   variance     = actual - calculated (positive = the batch cost MORE than calculated), amount and % of calculated
 *   per line     = price variance (price - calculated price) x actual quantity  +  quantity variance (actual - planned quantity) x calculated price
 *
 * The deviation threshold is an INPUT, null until the owner decides: with null the variance is shown without a verdict.
 */
import type { Confidence, MissingData } from '../contract';
import { ENGINE_VERSION } from '../contract';
import { dec, isDecimalString, type Dec } from '../core/decimal';
import { Quantity } from '../core/quantity';
import { roundPercent } from '../core/round';
import { canonicalJson, sha256Hex } from '../hash';
import { dedupeMissing, inputLeaf, referenceLeaf, traced, type Traced } from '../trace/trace';
import { ACTUAL_COST_REASONS } from './actual-cost';

export const BATCH_COST_REASONS = {
  PRICE_MISSING: 'production.batch_price_missing',
  QUOTE_FALLBACK_OFF: 'production.batch_quote_fallback_off',
  NO_CALCULATED_PRICE: 'production.batch_no_calculated_price',
  NO_CALCULATED_COST: 'production.batch_no_calculated_cost',
  CALCULATED_ZERO: 'production.batch_calculated_zero',
  THRESHOLD_INVALID: 'production.batch_threshold_invalid',
  /** Reasons the caller gives for a source that offered no price (kept here so every text exists in lang/engine.php). */
  DELIVERED_NONE: 'production.batch_delivered_none',
  DELIVERED_AFTER_BATCH: 'production.batch_delivered_after_batch',
  NOT_LINKED: 'production.batch_material_not_linked',
  RECORDED_NONE: 'production.batch_recorded_none',
  QUOTE_NOT_FOR_PACKAGING: 'production.batch_quote_not_for_packaging',
} as const;

/** The fixed order in which a price source is tried. */
export const COST_SOURCE_ORDER = ['delivered', 'purchases', 'recorded', 'quote'] as const;
export type CostSource = (typeof COST_SOURCE_ORDER)[number];

export interface CostPriceCandidate {
  /** EGP per `costUnit` of the line. */
  value: string;
  sourceId: string;
  confidence?: Confidence;
  /** ISO date the price stands for (the shipment date, the newest purchase used). */
  date?: string;
  /** A human reference the screen can show (a shipment reference, a purchase window). */
  ref?: string;
}

export interface BatchCostLineInput {
  id: string;
  label: string;
  kind: 'material' | 'packaging';
  /** Quantity actually weighed / used, in `qtyUnit`; absent = not recorded. */
  actual?: string | null;
  /** Quantity planned for the batch, in `qtyUnit`; absent = no planned figure to compare with. */
  planned?: string | null;
  qtyUnit: 'g' | 'kg' | 'pc';
  /** What the prices are per ('kg' for a material, 'pc' for a packaging piece). */
  costUnit: 'kg' | 'pc';
  prices: Partial<Record<CostSource, CostPriceCandidate | null>>;
  /** Why a source offered no price (a reason key), shown in the line's trail. */
  absent?: Partial<Record<CostSource, string>>;
  /** The price (EGP per costUnit) the approved cost was calculated with; absent = this line has no calculated side. */
  calculatedUnitCost?: string | null;
}

export interface BatchActualCostInput {
  lines: readonly BatchCostLineInput[];
  /** The owner's switch: may the stored quote price a line no actual source can (default off). */
  allowQuoteFallback: boolean;
  /** Actual conversion cost of the batch, EGP. */
  conversion: string | null | undefined;
  /** Finished units the batch produced. */
  units: string | null | undefined;
  /** The approved unit cost (EGP per finished unit) the batch is compared with; absent = no total comparison. */
  calculatedUnitCost?: string | null;
  /** % of the calculated cost above which a variance is flagged; null/absent = no verdict is given. */
  thresholdPct?: string | null;
}

export type VarianceDirection = 'over' | 'under' | 'equal';
export type VarianceVerdict = 'within' | 'exceeds' | 'none';

export interface CostVariance {
  calculated: string;
  actual: string;
  /** actual - calculated, EGP. */
  amount: Traced;
  /** amount / calculated x 100, rounded for display; null when the calculated cost is zero. */
  pctDisplay: string | null;
  pct: Traced | null;
  direction: VarianceDirection;
  /** null while no threshold is set (or no percentage exists): shown without a verdict. */
  verdict: VarianceVerdict | null;
}

export interface LineVariance extends CostVariance {
  /** (price - calculated price) x actual quantity: what the rate moved the cost by. */
  rateVariance: string;
  /** (actual - planned quantity) x calculated price. */
  quantityVariance: string;
}

export interface BatchCostLineResult {
  id: string;
  label: string;
  kind: 'material' | 'packaging';
  ok: boolean;
  /** The source the price came from; null for a gap. */
  source: CostSource | null;
  /** true when the price is the stored-quote fallback the owner enabled. */
  fallback: boolean;
  /** Sources tried before the chosen one (or all of them, for a gap) and why each had no price. */
  skipped: { source: CostSource; reason: string }[];
  unitCost: string | null;
  costUnit: 'kg' | 'pc';
  sourceId: string | null;
  confidence: Confidence | null;
  pricedOn: string | null;
  ref: string | null;
  /** Actual quantity in `costUnit`. */
  quantity: string | null;
  cost: Traced | null;
  variance: LineVariance | null;
  /** Why the line has no variance (a reason key); null when it has one or is a gap. */
  varianceReason: string | null;
}

export interface BatchActualCostReport {
  ok: boolean;
  lines: BatchCostLineResult[];
  totals: { materials: Traced; packaging: Traced; conversion: Traced; total: Traced; perUnit: Traced } | null;
  calculated: { total: Traced; perUnit: string } | null;
  variance: CostVariance | null;
  varianceReason: string | null;
  allowQuoteFallback: boolean;
  thresholdPct: string | null;
  missing: MissingData[];
  warnings: string[];
  inputHash: string;
  outputHash: string;
  engineVersion: string;
}

const unitOf = (unit: 'g' | 'kg' | 'pc'): 'g' | 'kg' | 'pc' => unit;

/** A quantity in the unit the price is per; a weight in g costed per kg is converted by the engine's own exact conversion. */
function inCostUnit(value: string, from: BatchCostLineInput['qtyUnit'], to: BatchCostLineInput['costUnit']): Dec {
  return from === 'g' && to === 'kg' ? new Quantity(value, 'g').to('kg').value : dec(value);
}

function direction(amount: Dec): VarianceDirection {
  return amount.isZero() ? 'equal' : amount.gt(0) ? 'over' : 'under';
}

function compare(actual: Traced, calculated: Traced, threshold: Dec | null): CostVariance {
  const amount = traced('sub', 'Variance = actual - calculated', dec(actual.value).minus(calculated.value), 'EGP', [actual, calculated]);
  const calc = dec(calculated.value);
  if (calc.isZero()) {
    return { calculated: calculated.value, actual: actual.value, amount, pctDisplay: null, pct: null, direction: direction(dec(amount.value)), verdict: null };
  }
  const pct = traced('div', 'Variance % = (actual - calculated) / calculated x 100', dec(amount.value).div(calc).mul(100), '%', [amount, calculated]);
  const exact = dec(pct.value);
  const verdict: VarianceVerdict | null = exact.isZero() ? 'none' : threshold === null ? null : exact.abs().gt(threshold) ? 'exceeds' : 'within';

  return { calculated: calculated.value, actual: actual.value, amount, pctDisplay: roundPercent(exact), pct, direction: direction(dec(amount.value)), verdict };
}

function pickSource(line: BatchCostLineInput, allowQuote: boolean): { source: CostSource | null; candidate: CostPriceCandidate | null; skipped: BatchCostLineResult['skipped'] } {
  const skipped: BatchCostLineResult['skipped'] = [];
  for (const source of COST_SOURCE_ORDER) {
    const candidate = line.prices[source] ?? null;
    const usable = candidate !== null && isDecimalString(candidate.value) && !dec(candidate.value).isNegative();
    if (source === 'quote' && usable && !allowQuote) {
      skipped.push({ source, reason: BATCH_COST_REASONS.QUOTE_FALLBACK_OFF });
      continue;
    }
    if (usable) {
      return { source, candidate, skipped };
    }
    // A source that gave no price is listed with the reason the caller gave for it (a source the caller never asked, such as the delivered cost of a packaging line, is not).
    const reason = line.absent?.[source] ?? (candidate !== null ? BATCH_COST_REASONS.PRICE_MISSING : undefined);
    if (reason !== undefined) {
      skipped.push({ source, reason });
    }
  }
  return { source: null, candidate: null, skipped };
}

function priceLeaf(line: BatchCostLineInput, candidate: CostPriceCandidate, source: CostSource): Traced {
  const label = `${line.label} price (${source}${candidate.ref ? `: ${candidate.ref}` : ''})`;
  return referenceLeaf(label, candidate.value, 'EGP', candidate.sourceId, candidate.confidence);
}

function evaluateLine(line: BatchCostLineInput, allowQuote: boolean, threshold: Dec | null, gaps: MissingData[]): BatchCostLineResult {
  const base: BatchCostLineResult = {
    id: line.id, label: line.label, kind: line.kind, ok: false, source: null, fallback: false, skipped: [], unitCost: null, costUnit: line.costUnit,
    sourceId: null, confidence: null, pricedOn: null, ref: null, quantity: null, cost: null, variance: null, varianceReason: null,
  };
  const property = `line.${line.id}`;
  const picked = pickSource(line, allowQuote);
  let blocked = false;
  if (!isDecimalString(line.actual ?? undefined) || dec(line.actual as string).isNegative()) {
    gaps.push({ materialId: line.id, property: `${property}.quantity`, reason: ACTUAL_COST_REASONS.QUANTITY_INVALID });
    blocked = true;
  }
  if (picked.candidate === null || picked.source === null) {
    gaps.push({ materialId: line.id, property: `${property}.price`, reason: BATCH_COST_REASONS.PRICE_MISSING });
    blocked = true;
  }
  if (blocked || picked.candidate === null || picked.source === null) {
    return { ...base, skipped: picked.skipped };
  }

  const quantity = inCostUnit(line.actual as string, line.qtyUnit, line.costUnit);
  const quantityLeaf = line.qtyUnit === 'g' && line.costUnit === 'kg'
    ? traced('div', `${line.label} actual quantity (g to kg)`, quantity, 'kg', [inputLeaf('Weighed', line.actual as string, 'g')])
    : inputLeaf(`${line.label} actual quantity`, quantity, unitOf(line.costUnit));
  const price = priceLeaf(line, picked.candidate, picked.source);
  const cost = traced('mul', `${line.label} cost = actual quantity x price`, quantity.mul(picked.candidate.value), 'EGP', [quantityLeaf, price]);

  const result: BatchCostLineResult = {
    ...base,
    ok: true,
    source: picked.source,
    fallback: picked.source === 'quote',
    skipped: picked.skipped,
    unitCost: dec(picked.candidate.value).toFixed(),
    sourceId: picked.candidate.sourceId,
    confidence: picked.candidate.confidence ?? null,
    pricedOn: picked.candidate.date ?? null,
    ref: picked.candidate.ref ?? null,
    quantity: quantity.toFixed(),
    cost,
  };

  const calcPrice = line.calculatedUnitCost;
  if (!isDecimalString(calcPrice ?? undefined) || dec(calcPrice as string).isNegative() || !isDecimalString(line.planned ?? undefined) || dec(line.planned as string).isNegative()) {
    return { ...result, varianceReason: BATCH_COST_REASONS.NO_CALCULATED_PRICE };
  }
  const planned = inCostUnit(line.planned as string, line.qtyUnit, line.costUnit);
  const calcLeaf = referenceLeaf(`${line.label} calculated price (approved cost)`, calcPrice as string, 'EGP', 'approved-cost');
  const plannedLeaf = inputLeaf(`${line.label} planned quantity`, planned, unitOf(line.costUnit));
  const calculatedCost = traced('mul', `${line.label} calculated cost = planned quantity x calculated price`, planned.mul(calcPrice as string), 'EGP', [plannedLeaf, calcLeaf]);
  const variance = compare(cost, calculatedCost, threshold);
  const rateVariance = dec(picked.candidate.value).minus(calcPrice as string).mul(quantity);
  const quantityVariance = quantity.minus(planned).mul(calcPrice as string);

  return { ...result, variance: { ...variance, rateVariance: rateVariance.toFixed(), quantityVariance: quantityVariance.toFixed() } };
}

function leafOf(label: string, value: string, unit: 'EGP' | 'pc'): Traced {
  return inputLeaf(label, value, unit);
}

export function batchActualCost(input: BatchActualCostInput): BatchActualCostReport {
  const gaps: MissingData[] = [];
  const thresholdGiven = input.thresholdPct !== undefined && input.thresholdPct !== null;
  const threshold = thresholdGiven && isDecimalString(input.thresholdPct as string) && !dec(input.thresholdPct as string).isNegative() ? dec(input.thresholdPct as string) : null;
  if (thresholdGiven && threshold === null) {
    gaps.push({ property: 'thresholdPct', reason: BATCH_COST_REASONS.THRESHOLD_INVALID });
  }
  if (input.lines.length === 0) {
    gaps.push({ property: 'lines', reason: ACTUAL_COST_REASONS.NO_LINES });
  }

  const lines = input.lines.map((line) => evaluateLine(line, input.allowQuoteFallback, threshold, gaps));
  const conversionOk = isDecimalString(input.conversion ?? undefined) && dec(input.conversion as string).gte(0);
  if (!conversionOk) {
    gaps.push({ property: 'conversion', reason: ACTUAL_COST_REASONS.CONVERSION_MISSING });
  }
  const unitsOk = isDecimalString(input.units ?? undefined) && dec(input.units as string).gt(0);
  if (!unitsOk) {
    gaps.push({ property: 'units', reason: ACTUAL_COST_REASONS.UNITS_INVALID });
  }
  const missing = dedupeMissing(gaps);

  const finish = (body: Omit<BatchActualCostReport, 'inputHash' | 'outputHash' | 'engineVersion'>): BatchActualCostReport => ({
    ...body,
    inputHash: sha256Hex(canonicalJson({ engineVersion: ENGINE_VERSION, input })),
    outputHash: sha256Hex(canonicalJson(body)),
    engineVersion: ENGINE_VERSION,
  });
  const common = { lines, allowQuoteFallback: input.allowQuoteFallback, thresholdPct: threshold === null ? null : threshold.toFixed(), missing, warnings: [] as string[] };

  if (missing.length > 0) {
    return finish({ ok: false, totals: null, calculated: null, variance: null, varianceReason: null, ...common });
  }

  const sum = (kind: 'material' | 'packaging', label: string): Traced => {
    const parts = lines.filter((l) => l.kind === kind).map((l) => l.cost as Traced);
    return traced('sum', label, parts.reduce((acc, part) => acc.plus(part.value), dec('0')), 'EGP', parts);
  };
  const materials = sum('material', 'Σ materials');
  const packaging = sum('packaging', 'Σ packaging');
  const conversion = leafOf('Actual conversion cost', input.conversion as string, 'EGP');
  const total = traced('sum', 'Actual batch cost', dec(materials.value).plus(packaging.value).plus(conversion.value), 'EGP', [materials, packaging, conversion]);
  const units = leafOf('Units produced', input.units as string, 'pc');
  const perUnit = traced('div', 'Actual cost per unit = total / units', dec(total.value).div(units.value), 'EGP', [total, units]);
  const totals = { materials, packaging, conversion, total, perUnit };

  if (!isDecimalString(input.calculatedUnitCost ?? undefined) || dec(input.calculatedUnitCost as string).isNegative()) {
    return finish({ ok: true, totals, calculated: null, variance: null, varianceReason: BATCH_COST_REASONS.NO_CALCULATED_COST, ...common });
  }
  const calcUnit = referenceLeaf('Approved unit cost (calculated)', input.calculatedUnitCost as string, 'EGP', 'approved-cost');
  const calcTotal = traced('mul', 'Calculated batch cost = approved unit cost x units', dec(input.calculatedUnitCost as string).mul(units.value), 'EGP', [calcUnit, units]);
  const variance = compare(total, calcTotal, threshold);

  return finish({
    ok: true,
    totals,
    calculated: { total: calcTotal, perUnit: dec(input.calculatedUnitCost as string).toFixed() },
    variance,
    varianceReason: variance.pct === null ? BATCH_COST_REASONS.CALCULATED_ZERO : null,
    ...common,
  });
}
