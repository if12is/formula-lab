/**
 * G-06: the actual weighted-average purchase price of a material, from the purchase lines Sanad holds (read-only mirror).
 *
 *   price (EGP per kg) = Σ net cost of the lines used ÷ Σ kg of the lines used
 *   net cost of a line = invoiced quantity × unit cost − line discount          (ex VAT: contract section 5 example, tax is on top)
 *   kg of a line       = invoiced quantity × declared factor to the base unit × declared base-unit-to-kg factor
 *
 * A line counts only when its purchase is `received`, falls inside the window (inclusive, either end may be open) and has every figure
 * it needs. A cancelled or returned purchase, an unreceived one and one outside the window are EXCLUDED and listed with the reason;
 * a received line that lacks a unit conversion, a cost, a quantity or is not in EGP makes the whole price MISSING (never a silent
 * zero, never an average over only the lines that happened to be complete). Quantities are the invoiced ones: the received quantity
 * only decides the confidence (contract gap, see sanad-contract-v1.md "requested from Sanad").
 *
 * Confidence follows the evidence: L2 (a commercial document of the supplier) when every line used was received in full, L3 when
 * any line used has no, or a shorter, received quantity. The owner may change this mapping (HUMAN-TODO G-06).
 */
import type { Confidence, MissingData, SourcedValue, TraceNode } from '../contract';
import { ENGINE_VERSION } from '../contract';
import { dec, type Dec } from '../core/decimal';
import { isIsoDate } from '../core/fx';
import { parseDec } from '../core/parse';
import { roundToStep } from '../core/round';
import { canonicalJson, sha256Hex } from '../hash';
import { dedupeMissing, inputLeaf, traced, type Traced } from '../trace/trace';

export interface PurchaseLineInput {
  /** Sanad purchase item uuid. */
  lineId: string;
  /** Sanad purchase uuid. */
  purchaseId: string;
  /** Supplier label for the trace only. */
  supplier?: string;
  /** ISO date YYYY-MM-DD. */
  purchaseDate: string;
  /** Sanad purchase status. Only `received` is used. */
  status: string;
  /** The unit the line was bought in (a Sanad unit name, e.g. a 25 kg drum). */
  uom?: string;
  /** Invoiced quantity in `uom`, decimal string. */
  quantity?: string;
  /** Received quantity in `uom`, decimal string. */
  receivedQuantity?: string;
  /** Sanad's own base quantity of the line, used only to warn when it disagrees with the declared factor. */
  baseQuantity?: string;
  /** EGP per `uom`, ex VAT. */
  unitCost?: string;
  /** Line discount in EGP. */
  discountAmount?: string;
  /** Defaults to EGP when absent (the contract carries no currency on a purchase). */
  currency?: string;
}

export interface PurchasePriceInput {
  materialId: string;
  /** Sanad name of the product's base unit (e.g. `كجم`). */
  baseUom?: string;
  /** Declared kg in ONE base unit (`1` for kg). Absent: the base unit is not a known mass and nothing can be converted. */
  baseUomKg?: string;
  /** Declared factors: unit name => base units in one of it (Sanad product units). The base unit itself needs no entry. */
  conversions: Readonly<Record<string, string>>;
  /** Inclusive window on the purchase date; an absent end is open. */
  window: { from?: string; to?: string };
  lines: readonly PurchaseLineInput[];
  /** The source row that stands for "Sanad purchases" in the cost report. */
  sourceId: string;
}

export type LineVerdict = 'used' | 'excluded' | 'missing';

export const PURCHASE_REASONS = {
  CANCELLED: 'purchase.excluded_cancelled',
  RETURNED: 'purchase.excluded_returned',
  NOT_RECEIVED: 'purchase.excluded_not_received',
  OUTSIDE_WINDOW: 'purchase.excluded_outside_window',
  NO_PURCHASES: 'purchase.no_purchases',
  BASE_UOM_UNKNOWN: 'purchase.base_unit_not_mass',
  CONVERSION_MISSING: 'purchase.conversion_missing',
  QUANTITY_MISSING: 'purchase.quantity_missing',
  COST_MISSING: 'purchase.unit_cost_missing',
  DISCOUNT_MISSING: 'purchase.discount_missing',
  NOT_DATED: 'purchase.not_dated',
  CURRENCY: 'purchase.currency_not_egp',
  WINDOW_INVALID: 'purchase.window_invalid',
  BASE_QUANTITY_DISAGREES: 'purchase.base_quantity_disagrees',
} as const;

const CANCELLED = new Set(['cancelled', 'canceled', 'void', 'voided']);
const RETURNED = new Set(['returned', 'return', 'refunded']);

export interface PurchaseLineVerdict {
  lineId: string;
  purchaseId: string;
  verdict: LineVerdict;
  /** Reason key of an excluded or missing line. */
  reason: string | null;
  /** kg and net EGP of a used line, decimal strings. */
  kg: string | null;
  net: string | null;
  /** This line alone, EGP per kg. */
  pricePerKg: string | null;
}

export interface PurchasePriceReport {
  ok: boolean;
  materialId: string;
  /** EGP per kg as a SourcedValue the cost engine accepts; null while anything is missing. */
  price: SourcedValue | null;
  /** The price rounded for display only (0.01 EGP, half-even); the cost uses `price`. */
  displayPrice: string | null;
  totals: { kg: string; net: string; linesUsed: string } | null;
  trace: TraceNode | null;
  lines: PurchaseLineVerdict[];
  missing: MissingData[];
  warnings: string[];
  inputHash: string;
  outputHash: string;
  engineVersion: string;
}

interface Evaluated {
  verdict: PurchaseLineVerdict;
  kg?: Traced;
  net?: Traced;
  full?: boolean;
  gaps: MissingData[];
  warnings: string[];
}

function gap(materialId: string, line: PurchaseLineInput, property: string, reason: string): MissingData {
  return { materialId, property: `purchase:${line.lineId}:${property}`, reason };
}

function exclusion(line: PurchaseLineInput, input: PurchasePriceInput): string | null {
  const status = line.status.trim().toLowerCase();
  if (CANCELLED.has(status)) {
    return PURCHASE_REASONS.CANCELLED;
  }
  if (RETURNED.has(status)) {
    return PURCHASE_REASONS.RETURNED;
  }
  if (status !== 'received') {
    return PURCHASE_REASONS.NOT_RECEIVED;
  }
  if (isIsoDate(line.purchaseDate)) {
    const { from, to } = input.window;
    if ((from !== undefined && line.purchaseDate < from) || (to !== undefined && line.purchaseDate > to)) {
      return PURCHASE_REASONS.OUTSIDE_WINDOW;
    }
  }
  return null;
}

function evaluate(line: PurchaseLineInput, input: PurchasePriceInput): Evaluated {
  const base: PurchaseLineVerdict = { lineId: line.lineId, purchaseId: line.purchaseId, verdict: 'used', reason: null, kg: null, net: null, pricePerKg: null };
  const excluded = exclusion(line, input);
  if (excluded !== null) {
    return { verdict: { ...base, verdict: 'excluded', reason: excluded }, gaps: [], warnings: [] };
  }

  const m = input.materialId;
  const gaps: MissingData[] = [];
  if (!isIsoDate(line.purchaseDate)) {
    gaps.push(gap(m, line, 'date', PURCHASE_REASONS.NOT_DATED));
  }
  if ((line.currency ?? 'EGP') !== 'EGP') {
    gaps.push(gap(m, line, 'currency', PURCHASE_REASONS.CURRENCY));
  }
  const quantity = parseDec(line.quantity);
  if (quantity === null || !quantity.gt(0)) {
    gaps.push(gap(m, line, 'quantity', PURCHASE_REASONS.QUANTITY_MISSING));
  }
  const unitCost = parseDec(line.unitCost);
  if (unitCost === null || unitCost.isNegative()) {
    gaps.push(gap(m, line, 'unit_cost', PURCHASE_REASONS.COST_MISSING));
  }
  const discount = parseDec(line.discountAmount);
  if (discount === null || discount.isNegative()) {
    gaps.push(gap(m, line, 'discount', PURCHASE_REASONS.DISCOUNT_MISSING));
  }

  let factor: Dec | null = null;
  let unitsInBase: Dec | null = null;
  const baseKg = parseDec(input.baseUomKg);
  if (baseKg === null || !baseKg.gt(0)) {
    gaps.push(gap(m, line, 'base_unit', PURCHASE_REASONS.BASE_UOM_UNKNOWN));
  } else {
    const declared = line.uom !== undefined && Object.prototype.hasOwnProperty.call(input.conversions, line.uom) ? parseDec(input.conversions[line.uom]) : null;
    const toBase = declared ?? (line.uom !== undefined && line.uom === input.baseUom ? dec('1') : null);
    if (toBase === null || !toBase.gt(0)) {
      gaps.push(gap(m, line, 'conversion', PURCHASE_REASONS.CONVERSION_MISSING));
    } else {
      factor = toBase.mul(baseKg);
      unitsInBase = toBase;
    }
  }

  if (gaps.length > 0 || quantity === null || unitCost === null || discount === null || factor === null || unitsInBase === null) {
    return { verdict: { ...base, verdict: 'missing', reason: gaps[0]?.reason ?? PURCHASE_REASONS.QUANTITY_MISSING }, gaps, warnings: [] };
  }

  const gross = quantity.mul(unitCost);
  const netValue = gross.minus(discount);
  const kgValue = quantity.mul(factor);
  const netNode = traced('sub', `${line.lineId} net = qty × unit cost − discount`, netValue, 'EGP', [
    inputLeaf(`${line.lineId} quantity (${line.uom ?? ''})`, quantity, 'pc'),
    inputLeaf(`${line.lineId} unit cost (EGP per ${line.uom ?? 'unit'}, ex VAT)`, unitCost, 'EGP'),
    inputLeaf(`${line.lineId} discount`, discount, 'EGP'),
  ]);
  const kgNode = traced('mul', `${line.lineId} kg = qty × factor to kg`, kgValue, 'kg', [
    inputLeaf(`${line.lineId} quantity`, quantity, 'pc'),
    inputLeaf(`${line.lineId} kg in one ${line.uom ?? 'unit'}`, factor, 'pc'),
  ]);

  const warnings: string[] = [];
  const declaredBase = parseDec(line.baseQuantity);
  if (declaredBase !== null && !declaredBase.eq(quantity.mul(unitsInBase))) {
    warnings.push(`${PURCHASE_REASONS.BASE_QUANTITY_DISAGREES}:${line.lineId}`);
  }
  const received = parseDec(line.receivedQuantity);
  const full = received !== null && received.gte(quantity);

  return {
    verdict: { ...base, kg: kgNode.value, net: netNode.value, pricePerKg: netValue.div(kgValue).toFixed() },
    kg: kgNode,
    net: netNode,
    full,
    gaps: [],
    warnings,
  };
}

/** The evidence grade of a price built from these lines: see the file comment. */
export function purchaseConfidence(allFullyReceived: boolean): Confidence {
  return allFullyReceived ? 'L2_supplier_tds' : 'L3_standard';
}

export function weightedAveragePurchasePrice(input: PurchasePriceInput): PurchasePriceReport {
  const evaluated = input.lines.map((line) => evaluate(line, input));
  const windowGaps: MissingData[] = [];
  const { from, to } = input.window;
  if ((from !== undefined && !isIsoDate(from)) || (to !== undefined && !isIsoDate(to)) || (from !== undefined && to !== undefined && from > to)) {
    windowGaps.push({ materialId: input.materialId, property: 'purchase:window', reason: PURCHASE_REASONS.WINDOW_INVALID });
  }

  const used = evaluated.filter((e) => e.verdict.verdict === 'used');
  const gaps = [...windowGaps, ...evaluated.flatMap((e) => e.gaps)];
  if (gaps.length === 0 && used.length === 0) {
    gaps.push({ materialId: input.materialId, property: 'purchase_price', reason: PURCHASE_REASONS.NO_PURCHASES });
  }
  const warnings = [...new Set(evaluated.flatMap((e) => e.warnings))];
  const lines = evaluated.map((e) => e.verdict);

  const hashBase = { engineVersion: ENGINE_VERSION, input: { ...input, conversions: { ...input.conversions }, lines: [...input.lines] } };
  const inputHash = sha256Hex(canonicalJson(hashBase));
  const done = (price: SourcedValue | null, totals: PurchasePriceReport['totals'], trace: TraceNode | null, missingItems: MissingData[]): PurchasePriceReport => {
    const body = { ok: missingItems.length === 0, price, displayPrice: price === null ? null : roundToStep(price.value, '0.01'), totals, trace, lines, missing: missingItems, warnings };
    return { ...body, materialId: input.materialId, inputHash, outputHash: sha256Hex(canonicalJson(body)), engineVersion: ENGINE_VERSION };
  };

  if (gaps.length > 0) {
    return done(null, null, null, dedupeMissing(gaps));
  }

  const sumKg = used.reduce((acc, e) => acc.plus(dec((e.kg as Traced).value)), dec('0'));
  const sumNet = used.reduce((acc, e) => acc.plus(dec((e.net as Traced).value)), dec('0'));
  const kgTotal = traced('sum', 'Σ kg of the lines used', sumKg, 'kg', used.map((e) => e.kg as Traced));
  const netTotal = traced('sum', 'Σ net cost of the lines used', sumNet, 'EGP', used.map((e) => e.net as Traced));
  const average = traced('div', 'Weighted average purchase price (EGP/kg) = Σ net cost ÷ Σ kg', sumNet.div(sumKg), 'EGP', [netTotal, kgTotal]);
  const usedIds = new Set(used.map((e) => e.verdict.lineId));
  const newest = input.lines.filter((l) => usedIds.has(l.lineId)).map((l) => l.purchaseDate).sort().pop() as string;
  const confidence = purchaseConfidence(used.every((e) => e.full === true));
  const price: SourcedValue = { value: average.value, unit: 'EGP', sourceId: input.sourceId, confidence, validFrom: newest };
  const trace: TraceNode = { ...average.trace, sourceId: input.sourceId, confidence };

  return done(price, { kg: kgTotal.value, net: netTotal.value, linesUsed: String(used.length) }, trace, []);
}
