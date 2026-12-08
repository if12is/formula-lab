/**
 * PILOT cases (no chemist needed). Every number is a FICTIONAL test input chosen so the arithmetic is exact by hand.
 *
 * INDEPENDENCE: the Excel formulas below are written from the plan (plan/00-research/04-deterministic-formulas.md,
 * 06-cost-drivers.md §1-8) and plain arithmetic. Nothing here imports or reads engine code. The hand-computed
 * values (`expected`) were derived with exact rational arithmetic and are asserted against BOTH Excel and engine.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { f, type SpecRow } from './build-case.ts';

export interface PilotCase {
  sheet: string;
  name: string;
  rows: SpecRow[];
  /** key -> hand-computed value, already rounded to the key's display step (half-even). */
  expected: Record<string, string>;
}

const mat = (n: number, pct: number, price: number): SpecRow[] => [
  { key: `in.mat.${n}.pct`, label: `خامة ${n}: النسبة %`, value: pct },
  { key: `in.mat.${n}.price_egp_per_kg`, label: `خامة ${n}: السعر جنيه/كجم`, value: price },
];

const sumPct = (n: number): string => Array.from({ length: n }, (_, i) => `{in.mat.${i + 1}.pct}`).join('+');
const sumCost = (n: number): string => Array.from({ length: n }, (_, i) => `{in.mat.${i + 1}.pct}/100*{in.mat.${i + 1}.price_egp_per_kg}`).join('+');
const massRows = (n: number): SpecRow[] =>
  Array.from({ length: n }, (_, i) => ({ key: `out.mat.${i + 1}.mass_kg`, label: `خامة ${i + 1}: الوزن كجم`, value: f(`={in.batch_mass_kg}*{in.mat.${i + 1}.pct}/100`) }));
const sumMass = (n: number): string => Array.from({ length: n }, (_, i) => `{out.mat.${i + 1}.mass_kg}`).join('+');

const waterfallRows = (basis: 'markup_on_cost' | 'margin_on_price', unitCost: SpecRow['value'], p: { fm: number; dist: number; wm: number; rm: number; vat: number }): SpecRow[] => {
  const ap = (x: string, m: string): string => (basis === 'markup_on_cost' ? `${x}*(1+${m}/100)` : `${x}/(1-${m}/100)`);
  return [
    { key: '', label: 'سلّم السعر' },
    { key: 'in.wf.unit_cost_egp', label: 'تكلفة الوحدة', value: unitCost },
    { key: 'in.wf.basis', label: 'أساس الهامش', value: basis },
    { key: 'in.wf.factory_margin_pct', label: 'هامش المصنع %', value: p.fm },
    { key: 'in.wf.distribution_egp', label: 'التوزيع للوحدة', value: p.dist },
    { key: 'in.wf.wholesaler_margin_pct', label: 'هامش الجملة %', value: p.wm },
    { key: 'in.wf.retailer_margin_pct', label: 'هامش التجزئة %', value: p.rm },
    { key: 'in.wf.vat_pct', label: 'الضريبة %', value: p.vat },
    { key: 'out.wf.factory_price', label: 'سعر المصنع', value: f(`=${ap('{in.wf.unit_cost_egp}', '{in.wf.factory_margin_pct}')}`) },
    { key: 'out.wf.wholesaler_purchase_price', label: 'سعر شراء الجملة', value: f('={out.wf.factory_price}+{in.wf.distribution_egp}') },
    { key: 'out.wf.retailer_purchase_price', label: 'سعر شراء التجزئة', value: f(`=${ap('{out.wf.wholesaler_purchase_price}', '{in.wf.wholesaler_margin_pct}')}`) },
    { key: 'out.wf.price_ex_vat', label: 'السعر بدون ضريبة', value: f(`=${ap('{out.wf.retailer_purchase_price}', '{in.wf.retailer_margin_pct}')}`) },
    { key: 'out.wf.vat_amount', label: 'قيمة الضريبة', value: f('={out.wf.price_ex_vat}*{in.wf.vat_pct}/100') },
    { key: 'out.wf.shelf_price', label: 'سعر الرف', value: f('={out.wf.price_ex_vat}+{out.wf.vat_amount}') },
  ];
};

/**
 * P1 "lotion-economy": full chain on one sheet. 200 kg batch of four materials.
 *  cost/kg = .725*.2 + .2*30 + .05*60 + .025*120 = .145 + 6 + 3 + 3 = 12.145 (a rounding TIE at 2 dp: half-even -> 12.14)
 *  net/kg  = 12.145 / .975 = 12.4564102...      product/unit = .5 kg * net = 6.2282051...
 *  packaging = 4/(1-.2) + 1/(1-0) = 5 + 1 = 6   conversion = .5*240/400 + 2*.05 = .3 + .1 = .4
 *  unit cost = 6.2282051 + 6 + .4 = 12.6282051 (= 985/78)
 *  markup waterfall: *1.2 = 15.1538, +1.5 = 16.6538, *1.1 = 18.3192, *1.25 = 22.8990, VAT 14% = 3.2059, shelf 26.1049
 */
const p1: PilotCase = {
  sheet: 'P1-lotion-economy',
  name: 'P1 lotion economy: formula, net cost, unit cost, markup waterfall',
  rows: [
    { key: '', label: 'التركيبة' },
    { key: 'in.batch_mass_kg', label: 'حجم الدفعة كجم', value: 200 },
    ...mat(1, 72.5, 0.2), ...mat(2, 20, 30), ...mat(3, 5, 60), ...mat(4, 2.5, 120),
    { key: 'out.formula_total_pct', label: 'مجموع النسب', value: f(`=${sumPct(4)}`) },
    ...massRows(4),
    { key: 'out.total_mass_kg', label: 'مجموع الأوزان', value: f(`=${sumMass(4)}`) },
    { key: 'out.cost_per_kg', label: 'تكلفة الخامات/كجم', value: f(`=${sumCost(4)}`) },
    { key: 'in.wastage_pct', label: 'الهالك %', value: 2.5 },
    { key: 'out.cost_per_net_kg', label: 'التكلفة/كجم صافي', value: f('={out.cost_per_kg}/(1-{in.wastage_pct}/100)') },
    { key: '', label: 'تكلفة الوحدة' },
    { key: 'in.unit.product_cost_per_kg_egp', label: 'تكلفة المنتج/كجم (مربوطة)', value: f('={out.cost_per_net_kg}') },
    { key: 'in.unit.fill_kg', label: 'التعبئة كجم', value: 0.5 },
    { key: 'in.pack.1.price_egp', label: 'زجاجة: السعر', value: 4 },
    { key: 'in.pack.1.qty', label: 'زجاجة: الكمية', value: 1 },
    { key: 'in.pack.1.reject_pct', label: 'زجاجة: الرفض %', value: 20 },
    { key: 'in.pack.2.price_egp', label: 'غطاء: السعر', value: 1 },
    { key: 'in.pack.2.qty', label: 'غطاء: الكمية', value: 1 },
    { key: 'in.pack.2.reject_pct', label: 'غطاء: الرفض %', value: 0 },
    { key: 'in.unit.units_per_batch', label: 'وحدات الدفعة', value: f('={in.batch_mass_kg}/{in.unit.fill_kg}') },
    { key: 'in.unit.labour_rate_egp_per_min', label: 'أجر العمالة جنيه/دقيقة', value: 0.5 },
    { key: 'in.unit.labour_min_per_batch', label: 'دقائق العمالة للدفعة', value: 240 },
    { key: 'in.unit.energy_rate_egp_per_kwh', label: 'سعر الطاقة', value: 2 },
    { key: 'in.unit.energy_kwh_per_unit', label: 'طاقة الوحدة', value: 0.05 },
    { key: 'out.unit.product', label: 'تكلفة المنتج/وحدة', value: f('={in.unit.fill_kg}*{in.unit.product_cost_per_kg_egp}') },
    { key: 'out.unit.packaging', label: 'التغليف/وحدة', value: f('={in.pack.1.price_egp}*{in.pack.1.qty}/(1-{in.pack.1.reject_pct}/100)+{in.pack.2.price_egp}*{in.pack.2.qty}/(1-{in.pack.2.reject_pct}/100)') },
    { key: 'out.unit.conversion', label: 'التحويل/وحدة', value: f('={in.unit.labour_rate_egp_per_min}*{in.unit.labour_min_per_batch}/{in.unit.units_per_batch}+{in.unit.energy_rate_egp_per_kwh}*{in.unit.energy_kwh_per_unit}') },
    { key: 'out.unit_cost', label: 'تكلفة الوحدة', value: f('={out.unit.product}+{out.unit.packaging}+{out.unit.conversion}') },
    ...waterfallRows('markup_on_cost', f('={out.unit_cost}'), { fm: 20, dist: 1.5, wm: 10, rm: 25, vat: 14 }),
  ],
  expected: {
    'out.formula_total_pct': '100.000',
    'out.mat.1.mass_kg': '145.0000', 'out.mat.2.mass_kg': '40.0000', 'out.mat.3.mass_kg': '10.0000', 'out.mat.4.mass_kg': '5.0000',
    'out.total_mass_kg': '200.0000',
    'out.cost_per_kg': '12.14', 'out.cost_per_net_kg': '12.46',
    'out.unit.product': '6.23', 'out.unit.packaging': '6.00', 'out.unit.conversion': '0.40', 'out.unit_cost': '12.63',
    'out.wf.factory_price': '15.15', 'out.wf.wholesaler_purchase_price': '16.65', 'out.wf.retailer_purchase_price': '18.32',
    'out.wf.price_ex_vat': '22.90', 'out.wf.vat_amount': '3.21', 'out.wf.shelf_price': '26.10',
  },
};

/**
 * P2 "margin-on-price and conversions": unit cost 18 typed.
 *  margin on price: 18/(1-.25) = 24 ; +2 = 26 ; 26/(1-.2) = 32.5 ; 32.5/(1-.2) = 40.625 (TIE at 2 dp -> 40.62)
 *  VAT 14% of 40.625 = 5.6875 -> 5.69 ; shelf = 46.3125 -> 46.31 ; price by margin 18/(1-.25) = 24
 *  conversions: .45 kg = 450 g ; 2.5 L = 2500 mL ; 450 g / .96 = 468.75 mL -> 469 ; 2500 mL * .96 = 2400 g
 */
const p2: PilotCase = {
  sheet: 'P2-margin-on-price',
  name: 'P2 margin on price waterfall, price by margin, unit conversions',
  rows: [
    ...waterfallRows('margin_on_price', 18, { fm: 25, dist: 2, wm: 20, rm: 20, vat: 14 }),
    { key: '', label: 'سعر بالهامش' },
    { key: 'in.pm.unit_cost_egp', label: 'تكلفة الوحدة', value: 18 },
    { key: 'in.pm.margin_pct', label: 'هامش على السعر %', value: 25 },
    { key: 'out.pm.price', label: 'السعر', value: f('={in.pm.unit_cost_egp}/(1-{in.pm.margin_pct}/100)') },
    { key: '', label: 'تحويل وحدات' },
    { key: 'in.conv.mass_kg', label: 'كتلة كجم', value: 0.45 },
    { key: 'in.conv.volume_l', label: 'حجم لتر', value: 2.5 },
    { key: 'in.conv.density_g_per_ml', label: 'كثافة جم/مل', value: 0.96 },
    { key: 'out.conv.mass_g', label: 'الكتلة جم', value: f('={in.conv.mass_kg}*1000') },
    { key: 'out.conv.volume_ml', label: 'الحجم مل', value: f('={in.conv.volume_l}*1000') },
    { key: 'out.conv.volume_from_mass_ml', label: 'حجم الكتلة مل', value: f('={in.conv.mass_kg}*1000/{in.conv.density_g_per_ml}') },
    { key: 'out.conv.mass_from_volume_g', label: 'كتلة الحجم جم', value: f('={in.conv.volume_l}*1000*{in.conv.density_g_per_ml}') },
  ],
  expected: {
    'out.wf.factory_price': '24.00', 'out.wf.wholesaler_purchase_price': '26.00', 'out.wf.retailer_purchase_price': '32.50',
    'out.wf.price_ex_vat': '40.62', 'out.wf.vat_amount': '5.69', 'out.wf.shelf_price': '46.31',
    'out.pm.price': '24.00',
    'out.conv.mass_g': '450.0', 'out.conv.volume_ml': '2500', 'out.conv.volume_from_mass_ml': '469', 'out.conv.mass_from_volume_g': '2400.0',
  },
};

/**
 * P3 "cream with fractional percentages": 80 kg batch, wastage 1.5 %, three packaging items, labour only.
 *  cost/kg = .605*8.4 + .3925*14 + .0025*200 = 5.082 + 5.495 + .5 = 11.077 ; masses 48.4 / 31.4 / .2 kg
 *  net/kg = 11.077/.985 = 11.2456853 ; product/unit (.25 kg) = 2.8114213
 *  packaging = 3.9/.95 + .8/1 + .35/.98 = 4.1052632 + .8 + .3571429 = 5.2624060
 *  conversion = .4 * 96 / 320 = .12 (320 units = 80/.25) ; unit cost = 2.8114213 + 5.2624060 + .12 = 8.1938273
 */
const p3: PilotCase = {
  sheet: 'P3-cream-fractional',
  name: 'P3 cream with fractional percentages and three packaging items',
  rows: [
    { key: 'in.batch_mass_kg', label: 'حجم الدفعة كجم', value: 80 },
    ...mat(1, 60.5, 8.4), ...mat(2, 39.25, 14), ...mat(3, 0.25, 200),
    { key: 'out.formula_total_pct', label: 'مجموع النسب', value: f(`=${sumPct(3)}`) },
    ...massRows(3),
    { key: 'out.total_mass_kg', label: 'مجموع الأوزان', value: f(`=${sumMass(3)}`) },
    { key: 'out.cost_per_kg', label: 'تكلفة الخامات/كجم', value: f(`=${sumCost(3)}`) },
    { key: 'in.wastage_pct', label: 'الهالك %', value: 1.5 },
    { key: 'out.cost_per_net_kg', label: 'التكلفة/كجم صافي', value: f('={out.cost_per_kg}/(1-{in.wastage_pct}/100)') },
    { key: 'in.unit.product_cost_per_kg_egp', label: 'تكلفة المنتج/كجم (مربوطة)', value: f('={out.cost_per_net_kg}') },
    { key: 'in.unit.fill_kg', label: 'التعبئة كجم', value: 0.25 },
    { key: 'in.pack.1.price_egp', label: 'برطمان: السعر', value: 3.9 },
    { key: 'in.pack.1.qty', label: 'برطمان: الكمية', value: 1 },
    { key: 'in.pack.1.reject_pct', label: 'برطمان: الرفض %', value: 5 },
    { key: 'in.pack.2.price_egp', label: 'غطاء: السعر', value: 0.8 },
    { key: 'in.pack.2.qty', label: 'غطاء: الكمية', value: 1 },
    { key: 'in.pack.2.reject_pct', label: 'غطاء: الرفض %', value: 0 },
    { key: 'in.pack.3.price_egp', label: 'ليبل: السعر', value: 0.35 },
    { key: 'in.pack.3.qty', label: 'ليبل: الكمية', value: 1 },
    { key: 'in.pack.3.reject_pct', label: 'ليبل: الرفض %', value: 2 },
    { key: 'in.unit.units_per_batch', label: 'وحدات الدفعة', value: f('={in.batch_mass_kg}/{in.unit.fill_kg}') },
    { key: 'in.unit.labour_rate_egp_per_min', label: 'أجر العمالة جنيه/دقيقة', value: 0.4 },
    { key: 'in.unit.labour_min_per_batch', label: 'دقائق العمالة للدفعة', value: 96 },
    { key: 'out.unit.product', label: 'تكلفة المنتج/وحدة', value: f('={in.unit.fill_kg}*{in.unit.product_cost_per_kg_egp}') },
    { key: 'out.unit.packaging', label: 'التغليف/وحدة', value: f('={in.pack.1.price_egp}*{in.pack.1.qty}/(1-{in.pack.1.reject_pct}/100)+{in.pack.2.price_egp}*{in.pack.2.qty}/(1-{in.pack.2.reject_pct}/100)+{in.pack.3.price_egp}*{in.pack.3.qty}/(1-{in.pack.3.reject_pct}/100)') },
    { key: 'out.unit.conversion', label: 'التحويل/وحدة', value: f('={in.unit.labour_rate_egp_per_min}*{in.unit.labour_min_per_batch}/{in.unit.units_per_batch}') },
    { key: 'out.unit_cost', label: 'تكلفة الوحدة', value: f('={out.unit.product}+{out.unit.packaging}+{out.unit.conversion}') },
  ],
  expected: {
    'out.formula_total_pct': '100.000',
    'out.mat.1.mass_kg': '48.4000', 'out.mat.2.mass_kg': '31.4000', 'out.mat.3.mass_kg': '0.2000', 'out.total_mass_kg': '80.0000',
    'out.cost_per_kg': '11.08', 'out.cost_per_net_kg': '11.25',
    'out.unit.product': '2.81', 'out.unit.packaging': '5.26', 'out.unit.conversion': '0.12', 'out.unit_cost': '8.19',
  },
};

/**
 * Self-review pilots P4 and P5 (F-11/T-03, `self_reviewed`): the same chain built by one generic builder. Their `expected`
 * values are NOT typed here: they come from python/pilot-recompute.json, produced by python/pilot_recompute.py with exact
 * Fractions (no engine, no Excel). The test then requires Python == Excel (live formulas, no ROUND) == engine.
 */
interface ChainSpec {
  sheet: string;
  name: string;
  batch: number;
  mats: [number, number][];
  wastage: number;
  fill: number;
  packs: [string, number, number, number][];
  labour: [number, number];
  energy?: [number, number];
  wf: { basis: 'markup_on_cost' | 'margin_on_price'; fm: number; dist: number; wm: number; rm: number; vat: number };
}

function chain(c: ChainSpec, expected: Record<string, string>): PilotCase {
  const n = c.mats.length;
  const packRows = c.packs.flatMap(([label, price, q, rej], i): SpecRow[] => [
    { key: `in.pack.${i + 1}.price_egp`, label: `${label}: السعر`, value: price },
    { key: `in.pack.${i + 1}.qty`, label: `${label}: الكمية`, value: q },
    { key: `in.pack.${i + 1}.reject_pct`, label: `${label}: الرفض %`, value: rej },
  ]);
  const packFormula = c.packs.map((_, i) => `{in.pack.${i + 1}.price_egp}*{in.pack.${i + 1}.qty}/(1-{in.pack.${i + 1}.reject_pct}/100)`).join('+');
  const energyRows: SpecRow[] = c.energy
    ? [
        { key: 'in.unit.energy_rate_egp_per_kwh', label: 'سعر الطاقة', value: c.energy[0] },
        { key: 'in.unit.energy_kwh_per_unit', label: 'طاقة الوحدة', value: c.energy[1] },
      ]
    : [];
  const conv = `{in.unit.labour_rate_egp_per_min}*{in.unit.labour_min_per_batch}/{in.unit.units_per_batch}${c.energy ? '+{in.unit.energy_rate_egp_per_kwh}*{in.unit.energy_kwh_per_unit}' : ''}`;
  return {
    sheet: c.sheet,
    name: c.name,
    rows: [
      { key: 'in.batch_mass_kg', label: 'حجم الدفعة كجم', value: c.batch },
      ...c.mats.flatMap(([pct, price], i) => mat(i + 1, pct, price)),
      { key: 'out.formula_total_pct', label: 'مجموع النسب', value: f(`=${sumPct(n)}`) },
      ...massRows(n),
      { key: 'out.total_mass_kg', label: 'مجموع الأوزان', value: f(`=${sumMass(n)}`) },
      { key: 'out.cost_per_kg', label: 'تكلفة الخامات/كجم', value: f(`=${sumCost(n)}`) },
      { key: 'in.wastage_pct', label: 'الهالك %', value: c.wastage },
      { key: 'out.cost_per_net_kg', label: 'التكلفة/كجم صافي', value: f('={out.cost_per_kg}/(1-{in.wastage_pct}/100)') },
      { key: 'in.unit.product_cost_per_kg_egp', label: 'تكلفة المنتج/كجم (مربوطة)', value: f('={out.cost_per_net_kg}') },
      { key: 'in.unit.fill_kg', label: 'التعبئة كجم', value: c.fill },
      ...packRows,
      { key: 'in.unit.units_per_batch', label: 'وحدات الدفعة', value: f('={in.batch_mass_kg}/{in.unit.fill_kg}') },
      { key: 'in.unit.labour_rate_egp_per_min', label: 'أجر العمالة جنيه/دقيقة', value: c.labour[0] },
      { key: 'in.unit.labour_min_per_batch', label: 'دقائق العمالة للدفعة', value: c.labour[1] },
      ...energyRows,
      { key: 'out.unit.product', label: 'تكلفة المنتج/وحدة', value: f('={in.unit.fill_kg}*{in.unit.product_cost_per_kg_egp}') },
      { key: 'out.unit.packaging', label: 'التغليف/وحدة', value: f(`=${packFormula}`) },
      { key: 'out.unit.conversion', label: 'التحويل/وحدة', value: f(`=${conv}`) },
      { key: 'out.unit_cost', label: 'تكلفة الوحدة', value: f('={out.unit.product}+{out.unit.packaging}+{out.unit.conversion}') },
      ...waterfallRows(c.wf.basis, f('={out.unit_cost}'), c.wf),
    ],
    expected,
  };
}

const recomputed = JSON.parse(readFileSync(fileURLToPath(new URL('../python/pilot-recompute.json', import.meta.url)), 'utf8')) as {
  specs: Record<string, ChainSpec>;
  values: Record<string, Record<string, string>>;
};

/** P4 / P5: spec and expected both come from the Python recomputation file (see python/pilot_recompute.py). */
const selfReviewPilots: PilotCase[] = Object.entries(recomputed.specs).map(([sheet, spec]) => chain(spec, recomputed.values[sheet] as Record<string, string>));

export const PILOT_CASES: readonly PilotCase[] = [p1, p2, p3, ...selfReviewPilots];
