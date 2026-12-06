/** Runs @fl/engine on the INPUT cells of a case. This is the only file of the harness that imports the engine. */
import {
  computeUnitCost,
  costPerNetKg,
  forwardWaterfall,
  inputLeaf,
  massToVolume,
  materialCostPerKg,
  priceByMargin,
  qty,
  scaleFormula,
  validateFormula,
  volumeToMass,
  type FormulaLine,
  type PackagingBomItem,
  type SourcedValue,
  type Traced,
  type UnitCostInput,
} from '@fl/engine';
import { MAX_MATERIALS, MAX_PACK_ITEMS } from './layout.ts';

export type EngineOut = { ok: true; value: string } | { ok: false; reason: string };

type ConvLine = NonNullable<NonNullable<UnitCostInput['conversion']>['lines']>[number];

const SRC = 'CROSSCHECK-INPUT';
const sv = (value: string, unit: SourcedValue['unit']): SourcedValue => ({ value, unit, sourceId: SRC, confidence: 'L2_supplier_tds', validFrom: '2026-01-01' });
const scalar = (value: string): { value: string; sourceId: string; confidence: 'L2_supplier_tds'; validFrom: string } => ({ value, sourceId: SRC, confidence: 'L2_supplier_tds', validFrom: '2026-01-01' });

function why(r: { ok: false; missing: { property: string; reason: string }[] } | { ok: false; errors: { code: string }[] }): string {
  return 'missing' in r ? r.missing.map((m) => `${m.property}:${m.reason}`).join(', ') : r.errors.map((e) => e.code).join(', ');
}

/** `inputs`: normalised decimal strings (or text for in.wf.basis) keyed by `in.*` key. Returns outputs keyed by `out.*`. */
export function runEngine(inputs: ReadonlyMap<string, string>): Map<string, EngineOut> {
  const out = new Map<string, EngineOut>();
  const has = (...keys: string[]): boolean => keys.every((k) => inputs.has(k));
  const val = (k: string): string => inputs.get(k) as string;
  const fail = (keys: string[], reason: string): void => {
    for (const k of keys) {
      out.set(k, { ok: false, reason });
    }
  };

  // ---- formula: totals, masses, cost per kg
  let costPerKg: Traced | undefined;
  const lines: FormulaLine[] = [];
  const present: number[] = [];
  for (let i = 1; i <= MAX_MATERIALS; i++) {
    if (inputs.has(`in.mat.${i}.pct`)) {
      lines.push({ materialId: `M${i}`, percentWW: val(`in.mat.${i}.pct`) });
      present.push(i);
    }
  }
  if (lines.length > 0) {
    const summary = validateFormula(lines);
    out.set('out.formula_total_pct', { ok: true, value: summary.ok ? summary.value.sum : ((summary as { errors: { detail?: { sum?: string } }[] }).errors.find((e) => e.detail?.sum !== undefined)?.detail?.sum ?? '') });
    if (has('in.batch_mass_kg')) {
      const scaled = scaleFormula(lines, qty(val('in.batch_mass_kg'), 'kg'));
      if (scaled.ok) {
        scaled.value.lines.forEach((l, idx) => out.set(`out.mat.${present[idx]}.mass_kg`, { ok: true, value: l.mass.value }));
        out.set('out.total_mass_kg', { ok: true, value: scaled.value.total.value });
      } else {
        fail([...present.map((i) => `out.mat.${i}.mass_kg`), 'out.total_mass_kg'], why(scaled));
      }
    } else {
      fail([...present.map((i) => `out.mat.${i}.mass_kg`), 'out.total_mass_kg'], 'in.batch_mass_kg is empty');
    }
    if (present.every((i) => inputs.has(`in.mat.${i}.price_egp_per_kg`))) {
      const prices: Record<string, SourcedValue> = {};
      for (const i of present) {
        prices[`M${i}`] = sv(val(`in.mat.${i}.price_egp_per_kg`), 'EGP');
      }
      const c = materialCostPerKg({ lines, prices, policy: {} });
      if (c.ok) {
        costPerKg = c.value;
        out.set('out.cost_per_kg', { ok: true, value: c.value.value });
      } else {
        fail(['out.cost_per_kg'], why(c));
      }
    } else {
      fail(['out.cost_per_kg'], 'a material price (in.mat.N.price_egp_per_kg) is empty');
    }
  }

  // ---- cost per net kg
  if (has('in.wastage_pct')) {
    if (costPerKg === undefined) {
      fail(['out.cost_per_net_kg'], 'needs formula percentages and prices');
    } else {
      const r = costPerNetKg(costPerKg, val('in.wastage_pct'));
      out.set('out.cost_per_net_kg', r.ok ? { ok: true, value: r.value.value } : { ok: false, reason: why(r) });
    }
  }

  // ---- unit cost (product + packaging + conversion; quality / regulatory / one-time are explicitly none)
  const unitOuts = ['out.unit.product', 'out.unit.packaging', 'out.unit.conversion', 'out.unit_cost'];
  if (has('in.unit.product_cost_per_kg_egp', 'in.unit.fill_kg')) {
    const items: PackagingBomItem[] = [];
    for (let i = 1; i <= MAX_PACK_ITEMS; i++) {
      if (inputs.has(`in.pack.${i}.price_egp`)) {
        items.push({
          itemId: `P${i}`,
          level: 'unit',
          price: sv(val(`in.pack.${i}.price_egp`), 'EGP'),
          qtyPerUnit: scalar(inputs.get(`in.pack.${i}.qty`) ?? ''),
          rejectPct: scalar(inputs.get(`in.pack.${i}.reject_pct`) ?? ''),
        });
      }
    }
    const convLines: ConvLine[] = [];
    if (has('in.unit.labour_rate_egp_per_min', 'in.unit.labour_min_per_batch')) {
      convLines.push({ id: 'labour', kind: 'labour', rate: sv(val('in.unit.labour_rate_egp_per_min'), 'EGP'), qtyPerBatch: scalar(val('in.unit.labour_min_per_batch')) });
    }
    if (has('in.unit.energy_rate_egp_per_kwh', 'in.unit.energy_kwh_per_unit')) {
      convLines.push({ id: 'energy', kind: 'energy', rate: sv(val('in.unit.energy_rate_egp_per_kwh'), 'EGP'), qtyPerUnit: scalar(val('in.unit.energy_kwh_per_unit')) });
    }
    const r = computeUnitCost({
      policy: {},
      product: { costPerKg: inputLeaf('Product cost per kg (sheet input)', val('in.unit.product_cost_per_kg_egp'), 'EGP') },
      fillActual: sv(val('in.unit.fill_kg'), 'kg'),
      packaging: { items },
      conversion: { ...(inputs.has('in.unit.units_per_batch') && { unitsPerBatch: scalar(val('in.unit.units_per_batch')) }), lines: convLines, overheads: [] },
      quality: { batchTests: [], regulatory: [] },
      oneTime: [],
    });
    if (r.ok) {
      out.set('out.unit.product', { ok: true, value: r.value.sections.product.value });
      out.set('out.unit.packaging', { ok: true, value: r.value.sections.packaging.value });
      out.set('out.unit.conversion', { ok: true, value: r.value.sections.conversion.value });
      out.set('out.unit_cost', { ok: true, value: r.value.total.value });
    } else {
      fail(unitOuts, why(r));
    }
  } else {
    fail(unitOuts, 'in.unit.product_cost_per_kg_egp / in.unit.fill_kg is empty');
  }

  // ---- price waterfall
  const wfOuts = ['out.wf.factory_price', 'out.wf.wholesaler_purchase_price', 'out.wf.retailer_purchase_price', 'out.wf.price_ex_vat', 'out.wf.vat_amount', 'out.wf.shelf_price'];
  if (has('in.wf.unit_cost_egp', 'in.wf.basis', 'in.wf.factory_margin_pct', 'in.wf.distribution_egp', 'in.wf.wholesaler_margin_pct', 'in.wf.retailer_margin_pct', 'in.wf.vat_pct')) {
    const basis = val('in.wf.basis');
    if (basis !== 'markup_on_cost' && basis !== 'margin_on_price') {
      fail(wfOuts, `in.wf.basis must be markup_on_cost or margin_on_price, got "${basis}"`);
    } else {
      const r = forwardWaterfall({
        unitCost: inputLeaf('Unit cost (sheet input)', val('in.wf.unit_cost_egp'), 'EGP'),
        marginBasis: basis,
        factoryMarginPct: val('in.wf.factory_margin_pct'),
        distributionCostPerUnit: val('in.wf.distribution_egp'),
        wholesalerMarginPct: val('in.wf.wholesaler_margin_pct'),
        retailerMarginPct: val('in.wf.retailer_margin_pct'),
        tax: { setting: { mode: 'rate', ratePct: val('in.wf.vat_pct') }, regimes: [{ productFamilyId: 'XCHECK', taxType: 'vat', ratePct: val('in.wf.vat_pct'), validFrom: '2026-01-01', sourceId: SRC, confidence: 'L4_regulatory_db' }], productFamilyId: 'XCHECK', taxType: 'vat', asOf: '2026-06-01' },
        policy: {},
      });
      if (r.ok) {
        out.set('out.wf.factory_price', { ok: true, value: r.value.factoryPrice.value });
        out.set('out.wf.wholesaler_purchase_price', { ok: true, value: r.value.wholesalerPurchasePrice.value });
        out.set('out.wf.retailer_purchase_price', { ok: true, value: r.value.retailerPurchasePrice.value });
        out.set('out.wf.price_ex_vat', { ok: true, value: r.value.priceExVat.value });
        out.set('out.wf.vat_amount', r.value.vatAmount === null ? { ok: false, reason: 'engine returned no tax line' } : { ok: true, value: r.value.vatAmount.value });
        out.set('out.wf.shelf_price', r.value.shelfPriceInclVat === null ? { ok: false, reason: 'engine returned no shelf price' } : { ok: true, value: r.value.shelfPriceInclVat.value });
      } else {
        fail(wfOuts, why(r));
      }
    }
  } else {
    fail(wfOuts, 'a waterfall input (in.wf.*) is empty');
  }

  // ---- price by margin
  if (has('in.pm.unit_cost_egp', 'in.pm.margin_pct')) {
    const r = priceByMargin(inputLeaf('Unit cost (sheet input)', val('in.pm.unit_cost_egp'), 'EGP'), val('in.pm.margin_pct'));
    out.set('out.pm.price', r.ok ? { ok: true, value: r.value.value } : { ok: false, reason: why(r) });
  } else {
    fail(['out.pm.price'], 'in.pm.unit_cost_egp / in.pm.margin_pct is empty');
  }

  // ---- unit conversions
  const density = has('in.conv.density_g_per_ml') ? { value: val('in.conv.density_g_per_ml'), unit: 'g/mL' as const, sourceId: SRC, confidence: 'L2_supplier_tds' as const } : undefined;
  if (has('in.conv.mass_kg')) {
    const m = qty(val('in.conv.mass_kg'), 'kg');
    out.set('out.conv.mass_g', { ok: true, value: m.to('g').value.toFixed() });
    const v = massToVolume(m, density, 'mL');
    out.set('out.conv.volume_from_mass_ml', v.ok ? { ok: true, value: v.value.value.toFixed() } : { ok: false, reason: why(v) });
  } else {
    fail(['out.conv.mass_g', 'out.conv.volume_from_mass_ml'], 'in.conv.mass_kg is empty');
  }
  if (has('in.conv.volume_l')) {
    const v = qty(val('in.conv.volume_l'), 'L');
    out.set('out.conv.volume_ml', { ok: true, value: v.to('mL').value.toFixed() });
    const m = volumeToMass(v, density, 'g');
    out.set('out.conv.mass_from_volume_g', m.ok ? { ok: true, value: m.value.value.toFixed() } : { ok: false, reason: why(m) });
  } else {
    fail(['out.conv.volume_ml', 'out.conv.mass_from_volume_g'], 'in.conv.volume_l is empty');
  }
  return out;
}
