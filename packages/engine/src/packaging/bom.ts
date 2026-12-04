/**
 * H-03: packaging BOM cost per unit (plan/00-research/06-cost-drivers.md §3).
 *
 *   per item = price × qty ÷ pieces per level ÷ (1 − reject%/100)
 *   packaging per unit = Σ items
 *
 * `level` says what one BOM quantity is counted against: a piece (`unit`), a shipping carton (`carton`, divided
 * by units per carton) or a pallet (`pallet`, divided by cartons per pallet × units per carton). The packing
 * configuration is explicit; a carton or pallet item without it is `missing`. Reject % is sourced input
 * (H-04) and there is no default: an explicit 0 is a value, an absent one is a gap. Every gap of every
 * item is listed at once.
 */
import type { MissingData, SourcedValue } from '../contract';
import { cartonsToPieces, palletsToPieces, type PackingConfig } from '../core/count-units';
import { dec } from '../core/decimal';
import type { SourcedScalar } from '../core/parse';
import { all, missing, ok, type Result } from '../core/result';
import type { MoneyContext } from '../cost/money';
import { sourcedEgp } from '../cost/money';
import { duplicateIds, lineCurrency, resolveScalar, sumTraced, type CostLine } from '../costing/line';
import { checkPackagingCompatibility, COMPAT_REASONS, type CompatPair, type CompatPolicy } from '../packaging-check/compat';
import { decOf, inputLeaf, traced, type Traced } from '../trace/trace';

export type PackLevel = 'unit' | 'carton' | 'pallet';

export interface PackagingBomItem {
  itemId: string;
  /** Item kind (container, closure, label, shipping_carton, ...), used by the share report. */
  kind?: string;
  level: PackLevel;
  /** Price of ONE item (piece, carton or pallet), dated and sourced; EGP or another currency with a dated rate. */
  price?: SourcedValue;
  /** Items of this kind per level-unit (1 bottle per unit, 1 carton per carton, 0.5 divider per carton ...). */
  qtyPerUnit?: SourcedScalar;
  /** Reject / breakage %, 0 <= r < 100. */
  rejectPct?: SourcedScalar;
  /** The neck finish recorded in the packaging library; read by the compatibility check (H-02) for containers and closures. */
  neckFinish?: string | null;
}

export interface PackagingBomInput extends MoneyContext {
  items: readonly PackagingBomItem[];
  /** Units per carton / cartons per pallet. Only needed when a carton or pallet item exists. */
  packing?: PackingConfig;
  /**
   * The compatibility pairs people declared (H-02). When given, a BOM whose closure or pump has no declared pair with the
   * container's neck finish is refused (missing), exactly as an unpriced item is. The BOM editor always passes it.
   */
  compatibility?: { pairs: readonly CompatPair[]; policy?: CompatPolicy };
}

/**
 * A stored BOM (one SKU's packaging list) is costed through `packagingBomCost`, whose input must carry the compatibility pairs:
 * the type says so, and the function refuses at run time too, for a caller that is not type checked.
 */
export interface CheckedPackagingBomInput extends PackagingBomInput {
  compatibility: { pairs: readonly CompatPair[]; policy?: CompatPolicy };
}

export interface PackagingCost {
  lines: CostLine[];
  /** EGP per selling unit. */
  total: Traced;
}

export const PACKAGING_REASONS = {
  DUPLICATE_ITEM: 'packaging.duplicate_item',
  REJECT_OUT_OF_RANGE: 'packaging.reject_out_of_range',
  INVALID_PACKING: 'packaging.invalid_packing_config',
  /** A stored BOM was sent without the declared pairs: its closures cannot be checked, so it is not costed. */
  COMPATIBILITY_NOT_SUPPLIED: 'packaging_compat.not_supplied',
  /** An item without its kind could be a closure the check would skip, so a stored BOM is refused. */
  ITEM_KIND_MISSING: 'packaging_compat.item_kind_missing',
} as const;

/** Pieces per level as a trace leaf; `unit` needs nothing. */
function piecesPerLevel(item: PackagingBomItem, packing: PackingConfig | undefined): Result<Traced | undefined> {
  if (item.level === 'unit') {
    return ok(undefined);
  }
  let pieces: Result<string>;
  try {
    pieces = item.level === 'carton' ? cartonsToPieces('1', packing ?? {}) : palletsToPieces('1', packing ?? {});
  } catch {
    // count-units throws RangeError for a non-positive or non-integer configuration.
    return missing([{ materialId: item.itemId, property: 'packing', reason: PACKAGING_REASONS.INVALID_PACKING }]);
  }
  if (!pieces.ok) {
    return missing(pieces.missing.map((m) => ({ ...m, materialId: item.itemId })));
  }
  return ok(inputLeaf(`Pieces per ${item.level}`, pieces.value, 'pc'));
}

function itemLine(item: PackagingBomItem, input: PackagingBomInput): Result<CostLine> {
  const id = item.itemId;
  const parts = all([
    sourcedEgp(id, 'price', `${id} price (EGP per item)`, item.price, input),
    resolveScalar(id, 'qtyPerUnit', `${id} qty per ${item.level}`, item.qtyPerUnit, 'pc', input, { minExclusive: true }),
    resolveScalar(id, 'rejectPct', `${id} reject %`, item.rejectPct, '%w/w', input, { max: '100' }),
    piecesPerLevel(item, input.packing),
  ] as const);
  if (!parts.ok) {
    return parts;
  }
  const [price, qty, reject, pieces] = parts.value;
  if (reject.value.gte(100)) {
    return missing([{ materialId: id, property: 'rejectPct', reason: PACKAGING_REASONS.REJECT_OUT_OF_RANGE }], parts.warnings);
  }
  let cost = traced('mul', `${id} price × qty`, decOf(price).mul(qty.value), 'EGP', [price, qty.leaf]);
  if (pieces !== undefined) {
    cost = traced('div', `${id} ÷ pieces per ${item.level}`, decOf(cost).div(pieces.value), 'EGP', [cost, pieces]);
  }
  const yieldLeaf = traced('sub', `${id} yield = 1 − reject/100`, dec('1').minus(reject.value.div(100)), '%w/w', [reject.leaf]);
  const perUnit = traced('div', `${id} per unit = ÷ yield (reject allowance)`, decOf(cost).div(yieldLeaf.value), 'EGP', [cost, yieldLeaf]);
  const line: CostLine = { key: `packaging:${id}`, label: `${id} (${item.level})`, perUnit, currency: lineCurrency(item.price as SourcedValue) };
  if (item.kind !== undefined) {
    line.kind = item.kind;
  }
  return ok(line, parts.warnings);
}

/** Packaging cost per selling unit. Gaps of all items are collected; nothing is costed as zero. */
export function packagingCostPerUnit(input: PackagingBomInput): Result<PackagingCost> {
  const dups = duplicateIds(input.items.map((i) => i.itemId), 'itemId', PACKAGING_REASONS.DUPLICATE_ITEM);
  const lines = input.items.map((item) => itemLine(item, input));
  const warnings = lines.flatMap((l) => l.warnings);
  const gaps = [...dups, ...lines.flatMap((l) => (l.ok ? [] : l.missing))];
  if (input.compatibility !== undefined) {
    const compat = checkPackagingCompatibility(
      input.items.filter((i) => i.kind !== undefined).map((i) => ({ itemId: i.itemId, kind: i.kind as string, neckFinish: i.neckFinish ?? null })),
      input.compatibility.pairs,
      input.compatibility.policy,
    );
    warnings.push(...compat.warnings);
    gaps.push(...compat.missing);
    for (const check of compat.checks.filter((c) => c.status === 'FAIL')) {
      gaps.push({ materialId: check.closureId, property: 'compatibility', reason: COMPAT_REASONS.NO_PAIR });
    }
  }
  if (gaps.length > 0) {
    return missing(gaps, warnings);
  }
  const okLines = lines.map((l) => (l as { ok: true; value: CostLine }).value);
  const total = sumTraced('Packaging cost per unit = Σ items', okLines.map((l) => l.perUnit));
  return ok({ lines: okLines, total }, warnings);
}

/**
 * Packaging cost per selling unit of a STORED BOM (H-02 acceptance: no BOM with a closure that does not fit is costed).
 * Same arithmetic as `packagingCostPerUnit`, but the compatibility check cannot be skipped: the declared pairs are required
 * (an empty list is a declaration that none exist, so every closure fails) and every item must say what kind it is, because an
 * item of unknown kind could be a closure the check would pass over. Ad-hoc calculators that hold no neck finishes keep using
 * `packagingCostPerUnit`.
 */
export function packagingBomCost(input: CheckedPackagingBomInput): Result<PackagingCost> {
  const gaps: MissingData[] = [];
  if ((input as PackagingBomInput).compatibility === undefined) {
    gaps.push({ property: 'compatibility', reason: PACKAGING_REASONS.COMPATIBILITY_NOT_SUPPLIED });
  }
  for (const item of input.items) {
    if (item.kind === undefined || item.kind === '') {
      gaps.push({ materialId: item.itemId, property: 'kind', reason: PACKAGING_REASONS.ITEM_KIND_MISSING });
    }
  }
  const core = gaps.length > 0 && (input as PackagingBomInput).compatibility === undefined ? undefined : packagingCostPerUnit(input);
  if (gaps.length === 0 && core !== undefined) {
    return core;
  }
  return missing([...gaps, ...(core === undefined || core.ok ? [] : core.missing)], core?.warnings ?? []);
}
