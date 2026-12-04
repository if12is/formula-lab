/**
 * P-06: deterministic data-quality checks over what is already stored about a material (sourced property values, composition, reference
 * price, purchase lines). Pure Decimal. A check only COMPARES: it never creates a limit. A range that is not on file is reported as
 * "range unknown" (an information line), never as a violation; the only bounds used are the ones a percentage cannot leave (0 and 100)
 * and the exact sum a complete composition must make (100). The price slip tolerance is an input (null = that check is skipped and
 * the answer says so).
 *
 * Each finding names the stored rows it is about (`refs`), the figures it compared (`facts`) and, when a stored row can be corrected through
 * the app's own services, the one proposed fix. A fix is only a proposal: a person decides, and nothing here writes anything.
 */
import { canonicalJson, sha256Hex } from '../hash';
import { dec, isDecimalString, type Dec } from '../core/decimal';

export type DataQaSeverity = 'error' | 'warning' | 'info';

export const DATA_QA_CHECKS = [
  'sap_outside_range',
  'sap_range_unknown',
  'sap_unit_mismatch',
  'percent_out_of_bounds',
  'composition_over_100',
  'composition_complete_not_100',
  'price_unit_conversion_missing',
  'price_unit_slip',
] as const;
export type DataQaCheck = (typeof DATA_QA_CHECKS)[number];

/** Percent-like units whose values cannot leave 0..100. */
export const PERCENT_UNITS = ['%w/w', '%v/v'] as const;

/** The purchase verdicts that mean "the price per kg cannot be derived because the unit conversion is not on file". */
export const PURCHASE_CONVERSION_REASONS = ['purchase.conversion_missing', 'purchase.base_unit_not_mass'] as const;

export interface QaProperty {
  id: string;
  property: string;
  value: string | null;
  min: string | null;
  max: string | null;
  unit: string;
  sourceId: string;
  confidence: string;
  validFrom: string;
}

export interface QaMaterialInput {
  materialId: string;
  name: string;
  properties: QaProperty[];
  composition: { complete: boolean; components: Array<{ id: string; pctWW: string }> };
  referencePrice: { id: string; perKg: string; sourceId: string; confidence: string; quotedOn: string } | null;
  purchaseLines: Array<{ lineId: string; verdict: 'used' | 'excluded' | 'missing'; reason: string | null; pricePerKg: string | null }>;
}

export interface QaOptions {
  /** Percent within which two prices count as a power-of-ten apart (x1000 or /1000). null = the slip check is skipped. */
  unitSlipTolerancePct: string | null;
}

export type ProposedFix =
  | { kind: 'remove_property_value'; propertyValueId: string }
  | { kind: 'mark_composition_incomplete' }
  | { kind: 'remove_price'; priceId: string };

export interface QaRef {
  kind: 'property_value' | 'composition' | 'price' | 'purchase_line';
  id: string;
  sourceId?: string;
  confidence?: string;
}

export interface QaFinding {
  check: DataQaCheck;
  severity: DataQaSeverity;
  materialId: string;
  /** The property key the finding is about, or null (composition, price). */
  property: string | null;
  /** Hash of what was compared: the same facts give the same fingerprint, a changed row gives a new one. */
  fingerprint: string;
  facts: Record<string, string | null>;
  refs: QaRef[];
  fix: ProposedFix | null;
}

export interface QaReport {
  findings: QaFinding[];
  /** Checks that could not run, and why (a reason key), so the screen can say it instead of staying silent. */
  skipped: Array<{ check: DataQaCheck; reason: string }>;
}

const SEVERITY_ORDER: Record<DataQaSeverity, number> = { error: 0, warning: 1, info: 2 };

function norm(x: Dec): string {
  return x.isZero() ? '0' : x.toFixed();
}

function usable(x: string | null): x is string {
  return x !== null && isDecimalString(x);
}

function make(check: DataQaCheck, severity: DataQaSeverity, materialId: string, property: string | null, facts: QaFinding['facts'], refs: QaRef[], fix: ProposedFix | null): QaFinding {
  const fingerprint = sha256Hex(canonicalJson({ check, materialId, property, facts, refs: refs.map((r) => r.id).sort(), fix }));
  return { check, severity, materialId, property, fingerprint, facts, refs, fix };
}

function ref(p: QaProperty): QaRef {
  return { kind: 'property_value', id: p.id, sourceId: p.sourceId, confidence: p.confidence };
}

/** The newest stored range of the registry's `sap_range` (by `validFrom`, then id, so the pick never depends on row order). */
function newestRange(rows: QaProperty[]): QaProperty | null {
  const withBounds = rows.filter((r) => usable(r.min) || usable(r.max));
  if (withBounds.length === 0) {
    return null;
  }
  return [...withBounds].sort((a, b) => (a.validFrom === b.validFrom ? (a.id < b.id ? 1 : -1) : a.validFrom < b.validFrom ? 1 : -1))[0] as QaProperty;
}

function checkSap(m: QaMaterialInput): QaFinding[] {
  const values = m.properties.filter((p) => p.property === 'sap' && usable(p.value));
  if (values.length === 0) {
    return [];
  }
  const range = newestRange(m.properties.filter((p) => p.property === 'sap_range'));
  if (range === null) {
    return [make('sap_range_unknown', 'info', m.materialId, 'sap', { sapValues: String(values.length) }, values.map(ref), null)];
  }
  const out: QaFinding[] = [];
  for (const v of values) {
    const facts = { value: v.value, unit: v.unit, rangeMin: range.min, rangeMax: range.max, rangeUnit: range.unit };
    const refs = [ref(v), ref(range)];
    if (v.unit !== range.unit) {
      out.push(make('sap_unit_mismatch', 'info', m.materialId, 'sap', facts, refs, null));
      continue;
    }
    const x = dec(v.value as string);
    const below = usable(range.min) && x.lt(dec(range.min));
    const above = usable(range.max) && x.gt(dec(range.max));
    if (below || above) {
      out.push(make('sap_outside_range', 'error', m.materialId, 'sap', { ...facts, side: below ? 'below' : 'above' }, refs, { kind: 'remove_property_value', propertyValueId: v.id }));
    }
  }
  return out;
}

function checkPercents(m: QaMaterialInput): QaFinding[] {
  const out: QaFinding[] = [];
  for (const p of m.properties) {
    if (!(PERCENT_UNITS as readonly string[]).includes(p.unit)) {
      continue;
    }
    const bad = (['value', 'min', 'max'] as const).filter((field) => {
      const raw = p[field];
      if (!usable(raw)) {
        return false;
      }
      const x = dec(raw);
      return x.lt(0) || x.gt(100);
    });
    if (bad.length > 0) {
      out.push(make('percent_out_of_bounds', 'error', m.materialId, p.property, { value: p.value, min: p.min, max: p.max, unit: p.unit, fields: bad.join(',') }, [ref(p)], { kind: 'remove_property_value', propertyValueId: p.id }));
    }
  }
  return out;
}

function checkComposition(m: QaMaterialInput): QaFinding[] {
  const parts = m.composition.components.filter((c) => usable(c.pctWW));
  if (parts.length === 0) {
    return [];
  }
  const sum = parts.reduce((acc, c) => acc.plus(dec(c.pctWW)), dec('0'));
  const refs: QaRef[] = parts.map((c) => ({ kind: 'composition', id: c.id }));
  const facts = { sum: norm(sum), components: String(parts.length), complete: m.composition.complete ? 'true' : 'false' };
  if (sum.gt(100)) {
    return [make('composition_over_100', 'error', m.materialId, null, facts, refs, null)];
  }
  if (m.composition.complete && !sum.eq(100)) {
    return [make('composition_complete_not_100', 'warning', m.materialId, null, facts, refs, { kind: 'mark_composition_incomplete' })];
  }
  return [];
}

function checkPrices(m: QaMaterialInput, options: QaOptions): { findings: QaFinding[]; skippedSlip: boolean } {
  const findings: QaFinding[] = [];
  const noFactor = m.purchaseLines.filter((l) => l.verdict === 'missing' && l.reason !== null && (PURCHASE_CONVERSION_REASONS as readonly string[]).includes(l.reason));
  if (noFactor.length > 0) {
    findings.push(make('price_unit_conversion_missing', 'warning', m.materialId, null, { lines: String(noFactor.length) }, noFactor.map((l) => ({ kind: 'purchase_line', id: l.lineId })), null));
  }

  const price = m.referencePrice;
  const used = m.purchaseLines.filter((l) => l.verdict === 'used' && usable(l.pricePerKg));
  if (price === null || used.length === 0) {
    return { findings, skippedSlip: false };
  }
  if (options.unitSlipTolerancePct === null) {
    return { findings, skippedSlip: true };
  }
  const tolerance = dec(options.unitSlipTolerancePct);
  const ref0 = dec(price.perKg);
  const slipped = used.filter((l) => {
    const purchase = dec(l.pricePerKg as string);
    if (purchase.isZero() || ref0.isZero()) {
      return false;
    }
    // |ref / (purchase x 1000) - 1| and |ref x 1000 / purchase - 1|, in percent.
    const down = ref0.div(purchase.mul(1000)).minus(1).abs().mul(100);
    const up = ref0.mul(1000).div(purchase).minus(1).abs().mul(100);
    return down.lte(tolerance) || up.lte(tolerance);
  });
  if (slipped.length > 0) {
    findings.push(
      make(
        'price_unit_slip',
        'warning',
        m.materialId,
        null,
        { referencePerKg: price.perKg, tolerancePct: options.unitSlipTolerancePct, lines: String(slipped.length), firstPurchasePerKg: slipped[0]?.pricePerKg ?? null },
        [{ kind: 'price', id: price.id, sourceId: price.sourceId, confidence: price.confidence }, ...slipped.map((l): QaRef => ({ kind: 'purchase_line', id: l.lineId }))],
        { kind: 'remove_price', priceId: price.id },
      ),
    );
  }
  return { findings, skippedSlip: false };
}

/** Every finding for the given materials, most serious first, then by material and check, so the order never depends on input order. */
export function checkMaterialData(materials: QaMaterialInput[], options: QaOptions): QaReport {
  const findings: QaFinding[] = [];
  let skippedSlip = false;
  for (const m of materials) {
    findings.push(...checkSap(m), ...checkPercents(m), ...checkComposition(m));
    const prices = checkPrices(m, options);
    findings.push(...prices.findings);
    skippedSlip = skippedSlip || prices.skippedSlip;
  }
  findings.sort((a, b) => SEVERITY_ORDER[a.severity] - SEVERITY_ORDER[b.severity] || (a.materialId < b.materialId ? -1 : a.materialId > b.materialId ? 1 : 0) || (a.check < b.check ? -1 : a.check > b.check ? 1 : 0) || ((a.property ?? '') < (b.property ?? '') ? -1 : (a.property ?? '') > (b.property ?? '') ? 1 : 0) || (a.fingerprint < b.fingerprint ? -1 : 1));
  return { findings, skipped: skippedSlip ? [{ check: 'price_unit_slip', reason: 'data_qa.slip_tolerance_unknown' }] : [] };
}
