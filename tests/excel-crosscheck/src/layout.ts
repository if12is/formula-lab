/**
 * Sheet layout v1 ("FLX-CASE-V1"), shared by the generator, the template and the comparer.
 *
 *   A1 = FLX-CASE-V1 (marker)      B1 = case name
 *   row 2 = headers
 *   rows 3.. : A = key (machine, English, never edit)   B = value   C = label (Arabic)   D = kind ("in" / "out")
 *
 * `in.*`  : an input; a constant OR a formula (the comparer reads its computed value).
 * `out.*` : the chemist's own Excel result; it MUST be a live formula (a typed number is rejected).
 * Rows whose B is empty are ignored, so unused template rows cost nothing.
 */
export const MARKER = 'FLX-CASE-V1';
export const FIRST_DATA_ROW = 3;
export const MAX_MATERIALS = 12;
export const MAX_PACK_ITEMS = 6;

/** Decimal places both sides are rounded to before comparing (plan/02-specs/rounding-policy.md display steps). */
export interface RoundingRule {
  decimals: number;
  note: string;
}

const RULES: { test: RegExp; rule: RoundingRule }[] = [
  { test: /_pct$/, rule: { decimals: 3, note: 'percent 0.001' } },
  { test: /mass_kg$/, rule: { decimals: 4, note: 'mass in kg 0.0001 (= 0.1 g)' } },
  { test: /_g$/, rule: { decimals: 1, note: 'mass in g 0.1' } },
  { test: /_ml$/, rule: { decimals: 0, note: 'volume mL 1' } },
];
const MONEY: RoundingRule = { decimals: 2, note: 'money 0.01' };

export function roundingFor(key: string): RoundingRule {
  return RULES.find((r) => r.test.test(key))?.rule ?? MONEY;
}

/** Strict decimals: a second, informational (or --strict) comparison to catch drift hidden by display rounding. */
export const STRICT_DECIMALS = 9;
/** Excel stores doubles; cached values are normalised to this many decimals before any comparison. */
export const NORMALISE_DECIMALS = 12;

export interface KeyDef {
  key: string;
  label: string;
  kind: 'in' | 'out';
  group: string;
  unit?: string;
}

function n(k: string, i: number): string {
  return k.replace('N', String(i));
}

/** Every key the template offers, in sheet order. Arabic labels are the chemist's guide. */
export function templateKeys(): KeyDef[] {
  const defs: KeyDef[] = [];
  const add = (key: string, label: string, kind: 'in' | 'out', group: string, unit?: string): void => {
    defs.push({ key, label, kind, group, unit });
  };
  add('in.batch_mass_kg', 'حجم الدفعة (كجم)', 'in', 'formula', 'kg');
  for (let i = 1; i <= MAX_MATERIALS; i++) {
    add(n('in.mat.N.pct', i), `خامة ${i}: النسبة % وزن/وزن`, 'in', 'formula', '%');
    add(n('in.mat.N.price_egp_per_kg', i), `خامة ${i}: السعر (جنيه/كجم)`, 'in', 'formula', 'EGP/kg');
  }
  add('out.formula_total_pct', 'مجموع النسب %', 'out', 'formula', '%');
  for (let i = 1; i <= MAX_MATERIALS; i++) {
    add(n('out.mat.N.mass_kg', i), `خامة ${i}: الوزن في الدفعة (كجم)`, 'out', 'formula', 'kg');
  }
  add('out.total_mass_kg', 'مجموع أوزان الدفعة (كجم)', 'out', 'formula', 'kg');
  add('out.cost_per_kg', 'تكلفة الخامات لكل كجم (جنيه)', 'out', 'formula', 'EGP/kg');
  add('in.wastage_pct', 'الهالك %', 'in', 'net');
  add('out.cost_per_net_kg', 'التكلفة لكل كجم صافي بعد الهالك (جنيه)', 'out', 'net', 'EGP/kg');
  add('in.unit.product_cost_per_kg_egp', 'تكلفة المنتج لكل كجم (جنيه) - اربطها بخلية النتيجة', 'in', 'unit', 'EGP/kg');
  add('in.unit.fill_kg', 'وزن التعبئة الفعلي للوحدة (كجم)', 'in', 'unit', 'kg');
  for (let i = 1; i <= MAX_PACK_ITEMS; i++) {
    add(n('in.pack.N.price_egp', i), `تغليف ${i}: سعر القطعة (جنيه)`, 'in', 'unit', 'EGP');
    add(n('in.pack.N.qty', i), `تغليف ${i}: الكمية لكل وحدة`, 'in', 'unit');
    add(n('in.pack.N.reject_pct', i), `تغليف ${i}: نسبة الرفض %`, 'in', 'unit', '%');
  }
  add('in.unit.units_per_batch', 'عدد الوحدات في الدفعة', 'in', 'unit');
  add('in.unit.labour_rate_egp_per_min', 'أجر العمالة (جنيه/دقيقة)', 'in', 'unit', 'EGP/min');
  add('in.unit.labour_min_per_batch', 'دقائق العمالة للدفعة', 'in', 'unit', 'min');
  add('in.unit.energy_rate_egp_per_kwh', 'سعر الطاقة (جنيه/كيلوواط ساعة)', 'in', 'unit', 'EGP/kWh');
  add('in.unit.energy_kwh_per_unit', 'الطاقة لكل وحدة (كيلوواط ساعة)', 'in', 'unit', 'kWh');
  add('out.unit.product', 'تكلفة المنتج في الوحدة (جنيه)', 'out', 'unit', 'EGP');
  add('out.unit.packaging', 'تكلفة التغليف في الوحدة (جنيه)', 'out', 'unit', 'EGP');
  add('out.unit.conversion', 'تكلفة التحويل في الوحدة (جنيه)', 'out', 'unit', 'EGP');
  add('out.unit_cost', 'تكلفة الوحدة الكاملة (جنيه)', 'out', 'unit', 'EGP');
  add('in.wf.unit_cost_egp', 'تكلفة الوحدة (جنيه) - اربطها بخلية النتيجة', 'in', 'waterfall', 'EGP');
  add('in.wf.basis', 'أساس الهامش: markup_on_cost أو margin_on_price', 'in', 'waterfall');
  add('in.wf.factory_margin_pct', 'هامش المصنع %', 'in', 'waterfall', '%');
  add('in.wf.distribution_egp', 'تكلفة التوزيع للوحدة (جنيه)', 'in', 'waterfall', 'EGP');
  add('in.wf.wholesaler_margin_pct', 'هامش تاجر الجملة %', 'in', 'waterfall', '%');
  add('in.wf.retailer_margin_pct', 'هامش تاجر التجزئة %', 'in', 'waterfall', '%');
  add('in.wf.vat_pct', 'ضريبة القيمة المضافة %', 'in', 'waterfall', '%');
  add('out.wf.factory_price', 'سعر المصنع (جنيه)', 'out', 'waterfall', 'EGP');
  add('out.wf.wholesaler_purchase_price', 'سعر شراء تاجر الجملة (جنيه)', 'out', 'waterfall', 'EGP');
  add('out.wf.retailer_purchase_price', 'سعر شراء تاجر التجزئة (جنيه)', 'out', 'waterfall', 'EGP');
  add('out.wf.price_ex_vat', 'السعر بدون ضريبة (جنيه)', 'out', 'waterfall', 'EGP');
  add('out.wf.vat_amount', 'قيمة الضريبة (جنيه)', 'out', 'waterfall', 'EGP');
  add('out.wf.shelf_price', 'سعر الرف شامل الضريبة (جنيه)', 'out', 'waterfall', 'EGP');
  add('in.pm.unit_cost_egp', 'تكلفة الوحدة (جنيه) للسعر بالهامش', 'in', 'margin', 'EGP');
  add('in.pm.margin_pct', 'هامش على السعر %', 'in', 'margin', '%');
  add('out.pm.price', 'السعر = التكلفة ÷ (1 − الهامش) (جنيه)', 'out', 'margin', 'EGP');
  add('in.conv.mass_kg', 'كتلة للتحويل (كجم)', 'in', 'conv', 'kg');
  add('in.conv.volume_l', 'حجم للتحويل (لتر)', 'in', 'conv', 'L');
  add('in.conv.density_g_per_ml', 'الكثافة (جم/مل)', 'in', 'conv', 'g/mL');
  add('out.conv.mass_g', 'الكتلة بالجرام', 'out', 'conv', 'g');
  add('out.conv.volume_ml', 'الحجم بالمللي', 'out', 'conv', 'mL');
  add('out.conv.volume_from_mass_ml', 'حجم الكتلة بالمللي = الكتلة ÷ الكثافة', 'out', 'conv', 'mL');
  add('out.conv.mass_from_volume_g', 'كتلة الحجم بالجرام = الحجم × الكثافة', 'out', 'conv', 'g');
  return defs;
}

export function isOutKey(key: string): boolean {
  return key.startsWith('out.');
}
export function isInKey(key: string): boolean {
  return key.startsWith('in.');
}
