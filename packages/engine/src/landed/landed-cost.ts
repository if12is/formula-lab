/**
 * G-07 + G-08: the landed ("delivered", خامات واصلة) cost of the materials of ONE shipment.
 *
 *   delivered value of a line = invoice value (qty × unit price × dated FX)
 *                             + its share of every shipment charge (freight, duty, clearance, financing, insurance, port, other)
 *                             + input VAT on the line, ONLY when that VAT is not recoverable
 *   delivered unit cost       = delivered value ÷ quantity (kg)
 *
 * Rules (owner decision 2026-12-02, plan/02-specs and CLAUDE.md):
 * - The shipment is Formula Lab's own record. Sanad purchases are referenced by id outside the engine; nothing here reads Sanad.
 * - Every charge is allocated over the lines by ITS OWN basis (value, weight, volume or quantity), exactly (largest remainder, allocate.ts):
 *   the shares of a charge add up to its total to the last minor unit. The default basis per charge type is the caller's configuration.
 * - FX is the dated rate of the SHIPMENT date, given explicitly (`fxRates`); a rate dated after the shipment, or none, is a gap, never 1.
 * - A customs duty is either an amount paid (allocated like any charge) or `line_rates`: each line's own duty rate % × its invoice value.
 *   The rate comes from the line; without it the engine reports a gap and never invents one (HS table: E-14).
 * - Input VAT follows the tax regime in force on the shipment date (resolveProductTax: no regime => gap). Whether it is recoverable is an
 *   input; undecided is a gap while the rate is above zero, and a regime still `pending` verification is flagged on every result.
 * - Every figure is a sourced input (source + confidence), gated by the confidence policy; a missing figure stops the delivered cost and is
 *   listed in `missing`, never counted as zero. All gaps of all lines and charges are returned together.
 * - Every delivered unit cost carries its trace: invoice value, each charge's share (with its basis figure), VAT, and the confidence of the
 *   WORST input that fed it (a delivered cost is never more trustworthy than its weakest figure).
 * - Decimal only, no clock, no float. Nothing is rounded here except the allocation of a charge into minor units; the unit cost is exact.
 */
import type { Confidence, MissingData, SourcedValue, TraceNode } from '../contract';
import { D, dec, isDecimalString, type Dec } from '../core/decimal';
import { isIsoDate, type FxRate } from '../core/fx';
import { CONFIDENCE_RANK } from '../core/parse';
import { CURRENCIES, currencyOf, dimensionOf, isUnit, Quantity, type Currency } from '../core/quantity';
import { resolveSourcedNumber } from '../sourced-input';
import { canonicalJson, sha256Hex } from '../hash';
import { resolveProductTax, type ProductTax, type TaxRegime, type TaxSetting } from '../pricing/tax';
import { dedupeMissing, decOf, inputLeaf, referenceLeaf, traced, type Traced } from '../trace/trace';
import type { ConfidencePolicy } from '../trace/sourced';
import { ALLOCATION_REASONS, allocateExact, DEFAULT_ALLOCATION_PLACES } from './allocate';

export const CHARGE_TYPES = ['freight', 'duty', 'clearance', 'financing', 'insurance', 'port', 'other'] as const;
export type ChargeType = (typeof CHARGE_TYPES)[number];

export const ALLOCATION_BASES = ['value', 'weight', 'volume', 'quantity'] as const;
export type AllocationBasis = (typeof ALLOCATION_BASES)[number];

export type ChargeMode = 'amount' | 'line_rates';

export const LANDED_REASONS = {
  NO_LINES: 'landed.no_lines',
  DATE_INVALID: 'landed.shipment_date_invalid',
  CURRENCY_INVALID: 'landed.currency_invalid',
  QUANTITY_NOT_MASS: 'landed.quantity_not_mass',
  VOLUME_NOT_VOLUME: 'landed.volume_not_volume',
  PACKAGES_NOT_COUNT: 'landed.packages_not_count',
  VOLUME_MISSING: 'landed.volume_missing',
  PACKAGES_MISSING: 'landed.packages_missing',
  CHARGE_AMOUNT_MISSING: 'landed.charge_amount_missing',
  CHARGE_CURRENCY_INVALID: 'landed.charge_currency_invalid',
  LINE_RATES_ONLY_DUTY: 'landed.line_rates_only_duty',
  DUTY_RATE_MISSING: 'landed.duty_rate_missing',
  CHARGE_TYPE_INVALID: 'landed.charge_type_invalid',
  BASIS_INVALID: 'landed.allocation_basis_invalid',
  FX_AFTER_SHIPMENT: 'landed.fx_rate_after_shipment',
  FX_INVALID: 'landed.fx_rate_invalid',
  FX_REQUIRED: 'cost.fx_rate_required',
  VAT_RECOVERABILITY: 'tax.input_vat_recoverability_missing',
} as const;

export const LANDED_WARNINGS = {
  NO_CHARGES: 'landed.no_charges',
  DUTY_BASE_INVOICE: 'landed.duty_base_invoice_value',
  FX_NOT_ON_SHIPMENT_DATE: 'landed.fx_rate_not_on_shipment_date',
  VAT_REGIME_PENDING: 'tax.input_vat_regime_pending',
  VAT_NOT_RECOVERABLE_ADDED: 'tax.input_vat_added_to_cost',
} as const;

export interface ShipmentLineInput {
  /** Stable key of the line (its row id); allocations are reported against it. */
  lineId: string;
  materialId: string;
  /** Quantity invoiced, in a mass unit (kg, g, mg). */
  quantity: SourcedValue;
  /** Invoice price per ONE `quantity.unit`, in the shipment currency. */
  unitPrice: SourcedValue;
  /** Total volume of the line (L, mL): needed only by a charge allocated by volume. */
  volume?: SourcedValue;
  /** Number of packages (drums, bags) of the line, unit `pc`: needed only by a charge allocated by quantity. */
  packages?: SourcedValue;
  /** Customs duty rate of this line in percent (unit `%`): needed only by a duty in `line_rates` mode. */
  dutyRatePct?: SourcedValue;
}

export interface ShipmentChargeInput {
  chargeId: string;
  type: ChargeType;
  /** How the charge is spread over the lines. Ignored in `line_rates` mode (each line's own duty). */
  basis: AllocationBasis;
  /** `amount` (default): a paid amount, allocated by `basis`. `line_rates`: duty only, line value × the line's duty rate. */
  mode?: ChargeMode;
  /** The amount in its own currency (unit = the currency). Absent in `line_rates` mode. */
  amount?: SourcedValue;
  /** True when VAT is charged on this charge as well (the VAT base = goods + these charges). */
  vatBase: boolean;
}

export interface ShipmentVatInput {
  /** The choice made on the shipment: tax switched off, or a rate. Absent = not chosen = gap. */
  setting?: TaxSetting;
  regimes?: readonly TaxRegime[];
  productFamilyId: string;
  taxType: string;
  /** True: the input VAT is recovered (not part of the cost). False: it is a cost. Absent = undecided = gap (while the rate is above zero). */
  recoverable?: boolean;
  /** Verification state of the regime in force (config/tax.php): anything but `verified` (pending, self_reviewed) is flagged on the result. */
  regimeVerification?: 'pending' | 'self_reviewed' | 'verified';
}

export interface ShipmentInput {
  shipmentId?: string;
  /** ISO date; the dated rate and the tax regime are those of this day. */
  shipmentDate: string;
  /** Invoice currency. */
  currency: Currency;
  lines: readonly ShipmentLineInput[];
  charges: readonly ShipmentChargeInput[];
  /** Dated rates to EGP, one per foreign currency used by the invoice or a charge. The engine never picks a rate by date: it checks it. */
  fxRates?: readonly FxRate[];
  vat?: ShipmentVatInput;
  /** Minor-unit precision of an allocated charge (default 2). */
  places?: number;
  policy?: ConfidencePolicy;
}

export interface LandedShare {
  chargeId: string;
  type: ChargeType;
  basis: AllocationBasis;
  mode: ChargeMode;
  vatBase: boolean;
  /** The line's share in the charge currency (exact minor units) and in EGP. */
  amount: string;
  currency: Currency;
  amountEgp: string;
  trace: TraceNode;
}

export interface LandedLine {
  lineId: string;
  materialId: string;
  quantityKg: string | null;
  invoiceValue: string | null;
  invoiceValueEgp: string | null;
  shares: LandedShare[];
  chargesEgp: string | null;
  vatBaseEgp: string | null;
  vatEgp: string | null;
  /** invoice + charges, before any VAT. */
  exVatValueEgp: string | null;
  /** invoice + charges + VAT when it is not recoverable. */
  deliveredValueEgp: string | null;
  /** EGP per kg before VAT (unit EGP, basis kg in the label). */
  exVatUnitCostPerKg: Traced | null;
  /** EGP per kg, the figure the cost engine may use as a material price. */
  deliveredUnitCostPerKg: Traced | null;
  /** The weakest confidence among the figures that fed this line. */
  confidence: Confidence | null;
}

export interface LandedChargeSummary {
  chargeId: string;
  type: ChargeType;
  basis: AllocationBasis;
  mode: ChargeMode;
  currency: Currency | null;
  /** The total in its currency (the allocated shares add up to it exactly). */
  amount: string | null;
  amountEgp: string | null;
  shares: { lineId: string; amount: string }[];
}

export interface LandedVatSummary {
  state: 'disabled' | 'applied';
  ratePct: string | null;
  recoverable: boolean | null;
  regimeVerification: 'pending' | 'self_reviewed' | 'verified' | null;
}

export interface LandedCostReport {
  ok: boolean;
  shipmentDate: string;
  currency: Currency;
  lines: LandedLine[];
  charges: LandedChargeSummary[];
  vat: LandedVatSummary | null;
  totals: { invoiceValueEgp: string; chargesEgp: string; vatEgp: string; deliveredValueEgp: string } | null;
  missing: MissingData[];
  warnings: string[];
  inputHash: string;
  outputHash: string;
}

type FxPick = { rate: Dec; leaf: Traced; confidence: Confidence | undefined } | null;

const worst = (items: readonly (Confidence | undefined)[]): Confidence | null => {
  let result: Confidence | null = null;
  for (const c of items) {
    if (c !== undefined && (result === null || CONFIDENCE_RANK[c] > CONFIDENCE_RANK[result])) {
      result = c;
    }
  }
  return result;
};

const isCurrency = (x: unknown): x is Currency => typeof x === 'string' && (CURRENCIES as readonly string[]).includes(x);

interface PreparedLine {
  input: ShipmentLineInput;
  qtyKg?: Dec;
  qtyKgNode?: Traced;
  valueEgpNode?: Traced;
  value?: Dec;
  weights: Partial<Record<AllocationBasis, { value: Dec; leaf: Traced }>>;
  duty?: { rate: Dec; leaf: Traced };
  confidences: (Confidence | undefined)[];
}

export function buildLandedCost(input: ShipmentInput): LandedCostReport {
  const gaps: MissingData[] = [];
  const warnings: string[] = [];
  const policy: ConfidencePolicy = input.policy ?? {};
  const places = input.places ?? DEFAULT_ALLOCATION_PLACES;
  const finish = (partial: Omit<LandedCostReport, 'inputHash' | 'outputHash' | 'missing' | 'warnings' | 'ok'>): LandedCostReport => {
    const missing = dedupeMissing(gaps);
    const uniqueWarnings = [...new Set(warnings)];
    const body = { ok: missing.length === 0, ...partial, missing, warnings: uniqueWarnings };
    return { ...body, inputHash: sha256Hex(canonicalJson({ ...input, places: String(places) })), outputHash: sha256Hex(canonicalJson(body)) };
  };
  const empty = (): LandedLine[] => input.lines.map((l) => blankLine(l));

  if (!isIsoDate(input.shipmentDate)) {
    gaps.push({ property: 'shipmentDate', reason: LANDED_REASONS.DATE_INVALID });
    return finish({ shipmentDate: input.shipmentDate, currency: input.currency, lines: empty(), charges: [], vat: null, totals: null });
  }
  if (!isCurrency(input.currency)) {
    gaps.push({ property: 'currency', reason: LANDED_REASONS.CURRENCY_INVALID });
    return finish({ shipmentDate: input.shipmentDate, currency: input.currency, lines: empty(), charges: [], vat: null, totals: null });
  }
  if (input.lines.length === 0) {
    gaps.push({ property: 'lines', reason: LANDED_REASONS.NO_LINES });
    return finish({ shipmentDate: input.shipmentDate, currency: input.currency, lines: [], charges: [], vat: null, totals: null });
  }
  if (input.charges.length === 0) {
    warnings.push(LANDED_WARNINGS.NO_CHARGES);
  }

  // ---- FX: the dated rate of the shipment day, for the invoice currency and each charge currency -----------------------------------------
  const fxCache = new Map<string, FxPick>();
  const rateOf = (currency: Currency, materialId?: string): FxPick => {
    if (currency === 'EGP') {
      return null;
    }
    if (fxCache.has(currency)) {
      return fxCache.get(currency) ?? null;
    }
    const found = (input.fxRates ?? []).find((r) => r.from === currency && r.to === 'EGP' && (r.forDate === undefined || r.forDate === input.shipmentDate));
    let pick: FxPick = null;
    const property = `fx:${currency}->EGP`;
    if (found === undefined) {
      gaps.push({ materialId, property, reason: LANDED_REASONS.FX_REQUIRED });
    } else if (!isDecimalString(found.rate) || dec(found.rate).lte(0)) {
      gaps.push({ materialId, property, reason: LANDED_REASONS.FX_INVALID });
    } else if (!isIsoDate(found.date) || found.date > input.shipmentDate) {
      gaps.push({ materialId, property, reason: LANDED_REASONS.FX_AFTER_SHIPMENT });
    } else {
      if (found.date !== input.shipmentDate) {
        warnings.push(`${LANDED_WARNINGS.FX_NOT_ON_SHIPMENT_DATE}:${currency}:${found.date}`);
      }
      pick = {
        rate: dec(found.rate),
        leaf: referenceLeaf(`FX ${currency}->EGP ${found.date} (${found.source})`, found.rate, 'EGP', found.sourceId, found.confidence),
        confidence: found.confidence,
      };
    }
    fxCache.set(currency, pick);
    return pick;
  };
  const invoiceFx = rateOf(input.currency);
  const invoiceRate = input.currency === 'EGP' ? dec('1') : invoiceFx?.rate;

  // ---- lines ------------------------------------------------------------------------------------------------------------------------------
  const prepared: PreparedLine[] = input.lines.map((line): PreparedLine => {
    const p: PreparedLine = { input: line, weights: {}, confidences: [] };
    const id = line.materialId;
    const gap = (property: string, reason: string): void => {
      gaps.push({ materialId: id, property, reason });
    };

    // quantity (mass)
    if (!isUnit(line.quantity?.unit) || dimensionOf(line.quantity.unit) !== 'mass') {
      gap('quantity', LANDED_REASONS.QUANTITY_NOT_MASS);
    } else {
      const q = resolveSourcedNumber(line.quantity, { materialId: id, property: 'quantity', label: `${id} quantity (${line.quantity.unit})`, unit: line.quantity.unit, min: '0', minExclusive: true }, policy);
      warnings.push(...q.warnings);
      if (!q.ok) {
        gaps.push(...q.missing);
      } else {
        const kg = new Quantity(q.value.value, line.quantity.unit).to('kg').value;
        p.qtyKg = kg;
        p.qtyKgNode = traced('convert', `${id} quantity (kg)`, kg, 'kg', [q.value.leaf]);
        p.confidences.push(line.quantity.confidence);
        // price
        const pr = resolveSourcedNumber(line.unitPrice, { materialId: id, property: 'unitPrice', label: `${id} invoice price per ${line.quantity.unit} (${input.currency})`, unit: input.currency, min: '0' }, policy);
        warnings.push(...pr.warnings);
        if (!pr.ok) {
          gaps.push(...pr.missing);
        } else {
          p.confidences.push(line.unitPrice.confidence);
          p.value = q.value.value.mul(pr.value.value);
          const valueNode = traced('mul', `${id} invoice value (${input.currency}) = quantity × unit price`, p.value, input.currency, [q.value.leaf, pr.value.leaf]);
          if (input.currency === 'EGP') {
            p.valueEgpNode = valueNode;
          } else if (invoiceRate !== undefined && invoiceFx !== null) {
            p.valueEgpNode = traced('fx', `${id} invoice value in EGP`, p.value.mul(invoiceRate), 'EGP', [valueNode, invoiceFx.leaf]);
            p.confidences.push(invoiceFx.confidence);
          }
          p.weights.value = { value: p.value, leaf: inputLeaf(`${id} invoice value`, p.value, input.currency) };
        }
        p.weights.weight = { value: kg, leaf: inputLeaf(`${id} weight`, kg, 'kg') };
      }
    }

    // volume and packages are optional figures: read when present, reported as a gap only when a charge needs them (below)
    if (line.volume !== undefined) {
      if (!isUnit(line.volume.unit) || dimensionOf(line.volume.unit) !== 'volume') {
        gap('volume', LANDED_REASONS.VOLUME_NOT_VOLUME);
      } else {
        const v = resolveSourcedNumber(line.volume, { materialId: id, property: 'volume', label: `${id} volume (${line.volume.unit})`, unit: line.volume.unit, min: '0', minExclusive: true }, policy);
        warnings.push(...v.warnings);
        if (!v.ok) {
          gaps.push(...v.missing);
        } else {
          const litres = new Quantity(v.value.value, line.volume.unit).to('L').value;
          p.weights.volume = { value: litres, leaf: inputLeaf(`${id} volume`, litres, 'L') };
        }
      }
    }
    if (line.packages !== undefined) {
      if (line.packages.unit !== 'pc') {
        gap('packages', LANDED_REASONS.PACKAGES_NOT_COUNT);
      } else {
        const n = resolveSourcedNumber(line.packages, { materialId: id, property: 'packages', label: `${id} packages`, unit: 'pc', min: '0', minExclusive: true }, policy);
        warnings.push(...n.warnings);
        if (!n.ok) {
          gaps.push(...n.missing);
        } else {
          p.weights.quantity = { value: n.value.value, leaf: inputLeaf(`${id} packages`, n.value.value, 'pc') };
        }
      }
    }
    if (line.dutyRatePct !== undefined) {
      const d = resolveSourcedNumber(line.dutyRatePct, { materialId: id, property: 'dutyRatePct', label: `${id} customs duty rate (%)`, unit: '%', min: '0', max: '1000' }, policy);
      warnings.push(...d.warnings);
      if (!d.ok) {
        gaps.push(...d.missing);
      } else {
        p.duty = { rate: d.value.value, leaf: d.value.leaf };
      }
    }
    return p;
  });

  // ---- charges ----------------------------------------------------------------------------------------------------------------------------
  const sharesByLine: LandedShare[][] = prepared.map(() => []);
  const summaries: LandedChargeSummary[] = [];
  const chargeConfidences: (Confidence | undefined)[][] = prepared.map(() => []);

  for (const charge of input.charges) {
    const mode: ChargeMode = charge.mode ?? 'amount';
    const property = `charge:${charge.chargeId}`;
    const summary: LandedChargeSummary = { chargeId: charge.chargeId, type: charge.type, basis: charge.basis, mode, currency: null, amount: null, amountEgp: null, shares: [] };
    summaries.push(summary);
    if (!(CHARGE_TYPES as readonly string[]).includes(charge.type)) {
      gaps.push({ property, reason: LANDED_REASONS.CHARGE_TYPE_INVALID });
      continue;
    }
    if (mode === 'line_rates') {
      if (charge.type !== 'duty') {
        gaps.push({ property, reason: LANDED_REASONS.LINE_RATES_ONLY_DUTY });
        continue;
      }
      warnings.push(LANDED_WARNINGS.DUTY_BASE_INVOICE);
      summary.currency = 'EGP';
      let total = new D(0);
      let complete = true;
      prepared.forEach((p, i) => {
        if (p.duty === undefined) {
          if (p.input.dutyRatePct === undefined) {
            gaps.push({ materialId: p.input.materialId, property: 'dutyRatePct', reason: LANDED_REASONS.DUTY_RATE_MISSING });
          }
          complete = false;
          return;
        }
        if (p.valueEgpNode === undefined) {
          complete = false;
          return;
        }
        const egp = decOf(p.valueEgpNode).mul(p.duty.rate).div(100);
        total = total.plus(egp);
        chargeConfidences[i]?.push(p.input.dutyRatePct?.confidence);
        const node = traced('mul', `Customs duty (EGP) = invoice value × duty rate ÷ 100`, egp, 'EGP', [p.valueEgpNode, p.duty.leaf]);
        sharesByLine[i]?.push({ chargeId: charge.chargeId, type: charge.type, basis: charge.basis, mode, vatBase: charge.vatBase, amount: egp.toFixed(), currency: 'EGP', amountEgp: egp.toFixed(), trace: node.trace });
        summary.shares.push({ lineId: p.input.lineId, amount: egp.toFixed() });
      });
      if (complete) {
        summary.amount = total.toFixed();
        summary.amountEgp = total.toFixed();
      }
      continue;
    }

    if (!(ALLOCATION_BASES as readonly string[]).includes(charge.basis)) {
      gaps.push({ property, reason: LANDED_REASONS.BASIS_INVALID });
      continue;
    }
    const sv = charge.amount;
    if (sv === undefined) {
      gaps.push({ property, reason: LANDED_REASONS.CHARGE_AMOUNT_MISSING });
      continue;
    }
    const currency = isUnit(sv.unit) ? currencyOf(sv.unit) : undefined;
    if (currency === undefined) {
      gaps.push({ property, reason: LANDED_REASONS.CHARGE_CURRENCY_INVALID });
      continue;
    }
    summary.currency = currency;
    const amount = resolveSourcedNumber(sv, { property, label: `${charge.type} charge (${currency})`, unit: currency, min: '0' }, policy);
    warnings.push(...amount.warnings);
    if (!amount.ok) {
      gaps.push(...amount.missing);
      continue;
    }
    const fx = rateOf(currency);
    const rate = currency === 'EGP' ? dec('1') : fx?.rate;

    // The figure each line contributes to this charge's basis.
    const weights: string[] = [];
    let weightsComplete = true;
    prepared.forEach((p) => {
      const w = p.weights[charge.basis];
      if (w === undefined) {
        weightsComplete = false;
        if (charge.basis === 'volume' && p.input.volume === undefined) {
          gaps.push({ materialId: p.input.materialId, property: 'volume', reason: LANDED_REASONS.VOLUME_MISSING });
        } else if (charge.basis === 'quantity' && p.input.packages === undefined) {
          gaps.push({ materialId: p.input.materialId, property: 'packages', reason: LANDED_REASONS.PACKAGES_MISSING });
        }
        // value / weight gaps were reported with the line's own quantity and price.
        return;
      }
      weights.push(w.value.toFixed());
    });
    if (!weightsComplete) {
      continue;
    }
    const split = allocateExact(amount.value.value.toFixed(), weights, places);
    if (!split.ok) {
      gaps.push(...split.missing.map((m) => ({ ...m, property })));
      continue;
    }
    summary.amount = amount.value.value.toFixed();
    const basisUnit = charge.basis === 'value' ? input.currency : charge.basis === 'weight' ? 'kg' : charge.basis === 'volume' ? 'L' : 'pc';
    const totalWeight = prepared.reduce((acc, p) => acc.plus((p.weights[charge.basis] as { value: Dec }).value), new D(0));
    const totalLeaf = inputLeaf(`Total ${charge.basis} of the shipment`, totalWeight, basisUnit);
    let totalEgp = new D(0);
    prepared.forEach((p, i) => {
      const share = split.value[i] as string;
      const w = p.weights[charge.basis] as { leaf: Traced };
      const inCurrency = traced('alloc', `${charge.type} share (${currency}) = charge × ${charge.basis} share, largest remainder`, share, currency, [amount.value.leaf, w.leaf, totalLeaf]);
      let egpNode: Traced;
      if (currency === 'EGP') {
        egpNode = inCurrency;
      } else if (rate !== undefined && fx !== null) {
        egpNode = traced('fx', `${charge.type} share in EGP`, dec(share).mul(rate), 'EGP', [inCurrency, fx.leaf]);
        chargeConfidences[i]?.push(fx.confidence);
      } else {
        egpNode = inCurrency; // unreachable together with a gap; never used for a result
      }
      totalEgp = totalEgp.plus(decOf(egpNode));
      chargeConfidences[i]?.push(sv.confidence);
      sharesByLine[i]?.push({ chargeId: charge.chargeId, type: charge.type, basis: charge.basis, mode, vatBase: charge.vatBase, amount: share, currency, amountEgp: egpNode.value, trace: egpNode.trace });
      summary.shares.push({ lineId: p.input.lineId, amount: share });
    });
    if (currency === 'EGP' || fx !== null) {
      summary.amountEgp = totalEgp.toFixed();
    }
  }

  // ---- input VAT (G-08): the regime in force on the shipment date -------------------------------------------------------------------------
  let tax: ProductTax | undefined;
  let vatSummary: LandedVatSummary | null = null;
  if (input.vat === undefined) {
    gaps.push({ property: `tax:shipment:vat`, reason: 'tax.setting_missing' });
  } else {
    const resolved = resolveProductTax(input.vat.setting, input.vat.regimes, { productFamilyId: input.vat.productFamilyId, taxType: input.vat.taxType, asOf: input.shipmentDate }, policy);
    warnings.push(...resolved.warnings);
    if (!resolved.ok) {
      gaps.push(...resolved.missing);
    } else {
      tax = resolved.value;
      const rate = tax.state === 'applied' ? dec(tax.regime.ratePct) : null;
      if (rate !== null && rate.gt(0) && input.vat.recoverable === undefined) {
        gaps.push({ property: 'inputVat:recoverable', reason: LANDED_REASONS.VAT_RECOVERABILITY });
      }
      if (tax.state === 'applied' && input.vat.regimeVerification !== undefined && input.vat.regimeVerification !== 'verified') {
        warnings.push(LANDED_WARNINGS.VAT_REGIME_PENDING);
      }
      vatSummary = {
        state: tax.state,
        ratePct: tax.state === 'applied' ? tax.regime.ratePct : null,
        recoverable: rate !== null && rate.gt(0) ? (input.vat.recoverable ?? null) : null,
        regimeVerification: tax.state === 'applied' ? (input.vat.regimeVerification ?? null) : null,
      };
    }
  }

  // ---- assemble: a delivered cost needs every gap closed ----------------------------------------------------------------------------------
  const complete = dedupeMissing(gaps).length === 0 && tax !== undefined;
  if (!complete) {
    const lines = prepared.map((p, i): LandedLine => ({
      ...blankLine(p.input),
      quantityKg: p.qtyKg?.toFixed() ?? null,
      invoiceValue: p.value?.toFixed() ?? null,
      invoiceValueEgp: p.valueEgpNode?.value ?? null,
      shares: sharesByLine[i] ?? [],
    }));
    return finish({ shipmentDate: input.shipmentDate, currency: input.currency, lines, charges: summaries, vat: vatSummary, totals: null });
  }

  const recoverable = input.vat?.recoverable;
  const applied = tax as ProductTax;
  const vatRate = applied.state === 'applied' ? dec(applied.regime.ratePct) : null;
  let tInvoice = new D(0);
  let tCharges = new D(0);
  let tVat = new D(0);
  let tDelivered = new D(0);

  const lines = prepared.map((p, i): LandedLine => {
    const shares = sharesByLine[i] as LandedShare[];
    const valueNode = p.valueEgpNode as Traced;
    const qtyNode = p.qtyKgNode as Traced;
    const shareNodes = shares.map((s): Traced => ({ value: s.amountEgp, unit: 'EGP', trace: s.trace }));
    const chargesEgp = shares.reduce((acc, s) => acc.plus(s.amountEgp), new D(0));
    const exVat = decOf(valueNode).plus(chargesEgp);
    const exVatNode = traced('sum', `${p.input.materialId} landed value excl. VAT (EGP) = invoice + charges`, exVat, 'EGP', [valueNode, ...shareNodes]);
    const exVatPerKg = traced('div', `${p.input.materialId} landed unit cost excl. VAT (EGP/kg) = value ÷ kg`, exVat.div(decOf(qtyNode)), 'EGP', [exVatNode, qtyNode]);

    let vatBase: Dec | null = null;
    let vat: Dec | null = null;
    let deliveredNode = exVatNode;
    if (vatRate !== null && applied.state === 'applied') {
      const baseShares = shares.filter((s) => s.vatBase);
      vatBase = baseShares.reduce((acc, s) => acc.plus(s.amountEgp), decOf(valueNode));
      const baseNode = traced('sum', `${p.input.materialId} VAT base (EGP) = invoice + charges subject to VAT`, vatBase, 'EGP', [valueNode, ...baseShares.map((s): Traced => ({ value: s.amountEgp, unit: 'EGP', trace: s.trace }))]);
      vat = vatBase.mul(vatRate).div(100);
      const vatNode = traced('mul', `${p.input.materialId} input VAT (EGP) = base × rate ÷ 100`, vat, 'EGP', [baseNode, applied.leaf]);
      if (recoverable === false && vatRate.gt(0)) {
        deliveredNode = traced('add', `${p.input.materialId} delivered value (EGP) = landed value + non-recoverable VAT`, exVat.plus(vat), 'EGP', [exVatNode, vatNode]);
        warnings.push(LANDED_WARNINGS.VAT_NOT_RECOVERABLE_ADDED);
      }
    }
    const delivered = decOf(deliveredNode);
    const perKg = deliveredNode === exVatNode ? exVatPerKg : traced('div', `${p.input.materialId} delivered unit cost (EGP/kg) = delivered value ÷ kg`, delivered.div(decOf(qtyNode)), 'EGP', [deliveredNode, qtyNode]);
    tInvoice = tInvoice.plus(decOf(valueNode));
    tCharges = tCharges.plus(chargesEgp);
    tVat = tVat.plus(vat ?? 0);
    tDelivered = tDelivered.plus(delivered);

    return {
      lineId: p.input.lineId,
      materialId: p.input.materialId,
      quantityKg: decOf(qtyNode).toFixed(),
      invoiceValue: (p.value as Dec).toFixed(),
      invoiceValueEgp: valueNode.value,
      shares,
      chargesEgp: chargesEgp.toFixed(),
      vatBaseEgp: vatBase?.toFixed() ?? null,
      vatEgp: vat?.toFixed() ?? null,
      exVatValueEgp: exVat.toFixed(),
      deliveredValueEgp: delivered.toFixed(),
      exVatUnitCostPerKg: exVatPerKg,
      deliveredUnitCostPerKg: perKg,
      confidence: worst([...p.confidences, ...(chargeConfidences[i] ?? []), vatRate !== null && vatRate.gt(0) && applied.state === 'applied' ? applied.leaf.trace.confidence : undefined]),
    };
  });

  return finish({
    shipmentDate: input.shipmentDate,
    currency: input.currency,
    lines,
    charges: summaries,
    vat: vatSummary,
    totals: { invoiceValueEgp: tInvoice.toFixed(), chargesEgp: tCharges.toFixed(), vatEgp: tVat.toFixed(), deliveredValueEgp: tDelivered.toFixed() },
  });
}

function blankLine(line: ShipmentLineInput): LandedLine {
  return {
    lineId: line.lineId,
    materialId: line.materialId,
    quantityKg: null,
    invoiceValue: null,
    invoiceValueEgp: null,
    shares: [],
    chargesEgp: null,
    vatBaseEgp: null,
    vatEgp: null,
    exVatValueEgp: null,
    deliveredValueEgp: null,
    exVatUnitCostPerKg: null,
    deliveredUnitCostPerKg: null,
    confidence: null,
  };
}

export { ALLOCATION_REASONS };
