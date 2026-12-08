/**
 * Imported regulatory reference data (CosIng Annex II/III/V/VI, IFRA 51st Amendment standards) as rules of the existing compliance DSL
 * (N-03, M-05, N-10). Nothing is added here: a rule exists only for a row that is in the imported tables, with the limit as stored.
 *
 *   Annex II            prohibited                      -> `forbidden` per CAS number of the entry
 *   Annex III / V / VI  plain "N %" limit, no product   -> `<=` per CAS, IF the percent basis is known (owner decision), else a gap
 *   IFRA standard       numeric limit of one category   -> `<=` per CAS scoped to the category (basis: the IFRA guidance, w/w)
 *   IFRA prohibition    standard that only prohibits    -> `forbidden` per CAS, every category
 *
 * Everything else is a GAP, never a pass: the row cannot be turned into a limit the engine may compare (basis unknown, "as acid", several
 * conditional limits, a product-type scope with no mapping, no CAS number, ...). A gap keeps the row, its text and its source, so the
 * check can say "cannot evaluate: <reason>" when the substance is in the formula.
 * Entries that list several CAS numbers share one group (sum of c_i / limit <= 1): the limit is read as applying to them together.
 */
import type { Confidence } from '../contract';
import { dec, isDecimalString } from '../core/decimal';
import type { Rule, RuleSet } from './dsl';

export const REFERENCE_REASONS = {
  NO_IDENTIFIER: 'reference.no_cas_identifier',
  NO_LIMIT_STATED: 'reference.no_limit_stated',
  BASIS_QUALIFIED: 'reference.basis_qualified',
  LIMIT_CONDITIONAL: 'reference.limit_conditional',
  PRODUCT_SCOPE_UNMAPPED: 'reference.product_scope_unmapped',
  BASIS_UNKNOWN: 'reference.basis_unknown',
  IFRA_SEE_NOTEBOX: 'reference.ifra_see_notebox',
  IFRA_QUALIFIED: 'reference.ifra_qualified',
  IFRA_NOT_STATED: 'reference.ifra_not_stated',
  IFRA_SPECIFICATION_ONLY: 'reference.ifra_specification_only',
  IFRA_CATEGORY_MISSING: 'reference.ifra_category_missing',
  IFRA_CATEGORY_UNRECOGNISED: 'reference.ifra_category_unrecognised',
} as const;

export type ReferenceReason = (typeof REFERENCE_REASONS)[keyof typeof REFERENCE_REASONS];

export const REFERENCE_MESSAGE_KEYS = {
  cosing_prohibited: 'compliance.reference.cosing_prohibited',
  cosing_restricted: 'compliance.reference.cosing_restricted',
  cosing_preservative: 'compliance.reference.cosing_preservative',
  cosing_uv_filter: 'compliance.reference.cosing_uv_filter',
  ifra_limit: 'compliance.reference.ifra_limit',
  ifra_prohibition: 'compliance.reference.ifra_prohibition',
} as const;

export type ReferenceKind = keyof typeof REFERENCE_MESSAGE_KEYS;
export type CosingAnnexCode = 'II' | 'III' | 'IV' | 'V' | 'VI';
/** The annexes this module turns into rules (IV is the colourant positive list: no limit to compare). */
export const RULE_ANNEXES = ['II', 'III', 'V', 'VI'] as const;

export type IfraLimitKindCode = 'limit' | 'no_restriction' | 'see_notebox' | 'prohibited' | 'qualified' | 'not_stated';
export type PercentBasis = 'w/w';

/** Where a reference row was read from. */
export interface ReferenceRowSource {
  documentVersion: string | null;
  sourceUrl: string;
  /** ISO date. */
  retrievedAt: string;
  confidence: Confidence;
}

/** One imported CosIng annex entry (table `cosing_entries`). */
export interface CosingRow extends ReferenceRowSource {
  annex: CosingAnnexCode;
  refNumber: string;
  entryKey: string;
  chemicalName: string;
  inciName: string | null;
  casNumbers: string[];
  /** The "product type, body parts" column as stored. */
  productType: string | null;
  maxConcentrationRaw: string | null;
  /** Set by the import only for a plain "N %" cell. */
  maxPercent: string | null;
  other: string | null;
  conditions: string | null;
  removed?: boolean;
}

export interface IfraLimitCell {
  category: string;
  kind: IfraLimitKindCode;
  limitPercent: string | null;
  rawText: string | null;
}

/** One imported IFRA standard with its category cells (tables `ifra_standards`, `ifra_standard_limits`). */
export interface IfraRow extends ReferenceRowSource {
  standardKey: string;
  name: string;
  casNumbers: string[];
  types: string[];
  amendment: number | null;
  prohibitionNotes: string | null;
  restrictionNotes: string | null;
  limits: IfraLimitCell[];
  removed?: boolean;
}

export interface ReferenceRows {
  cosing: CosingRow[];
  ifra: IfraRow[];
}

/** Statement of where the percent basis comes from (shown with every limit that uses it). */
export interface BasisDecision {
  basis: PercentBasis;
  /** Citation: the owner's decision, or the sentence of the imported source that states the basis. */
  reference: string;
  /**
   * Where the basis comes from. 'owner_decision' = decided by the owner, NOT verified against a source text (L4 stays);
   * 'source_text' = a sentence of the imported/official source states it. Absent = treated as 'source_text'.
   */
  origin?: 'owner_decision' | 'source_text';
  /** ISO date (YYYY-MM-DD) of an owner decision, as configured (never read from a clock). */
  decidedAt?: string | null;
  /** Who decided (e.g. 'owner'). */
  decidedBy?: string | null;
  /** True only when a source text was actually read and quoted. */
  verified?: boolean;
}

export interface ReferenceOptions {
  /** The product family code the rules are scoped to. */
  productType: string;
  /** CosIng is a cosmetics regulation: false skips every CosIng row (the family is not configured as a cosmetic). */
  cosingApplies: boolean;
  /** The owner's decision on what the CosIng "%" means; null = undecided, so no CosIng limit is compared. */
  cosingPercentBasis: BasisDecision | null;
  /** The basis the IFRA source itself states; null = not stated, so no IFRA limit is compared. */
  ifraPercentBasis: BasisDecision | null;
}

export interface ReferenceProvenance {
  dataset: 'cosing' | 'ifra';
  kind: ReferenceKind;
  sourceId: string;
  /** The substance as the row names it. */
  substance: string;
  annex?: CosingAnnexCode;
  refNumber?: string;
  entryKey?: string;
  standardKey?: string;
  amendment?: number | null;
  ifraCategory?: string;
  documentVersion: string | null;
  confidence: Confidence;
  sourceUrl: string;
  retrievedAt: string;
  /** The limit text exactly as stored. */
  rawLimit: string | null;
  productTypeText: string | null;
  other: string | null;
  conditions: string | null;
  /** The stored notes of an IFRA standard that bear on the rule. */
  notes: string | null;
  basis: PercentBasis | null;
  basisReference: string | null;
  /** Provenance of the basis: an owner decision that no source verifies is flagged so the UI can say so. */
  basisOrigin: 'owner_decision' | 'source_text' | null;
  basisDecidedAt: string | null;
  basisDecidedBy: string | null;
  basisVerified: boolean | null;
  groupId: string | null;
  /** How the CAS numbers of the entry were read: all listed CAS numbers share one limit (summed). */
  groupReading: 'cas_list_summed' | null;
}

export interface ReferenceGap {
  id: string;
  dataset: 'cosing' | 'ifra';
  kind: ReferenceKind;
  cas: string[];
  /** IFRA cell the gap belongs to; absent for a gap of the whole standard or a CosIng entry. */
  category?: string;
  reason: ReferenceReason;
  provenance: ReferenceProvenance;
}

export interface ReferenceTally {
  dataset: 'cosing' | 'ifra';
  /** `II`, `III`, `V`, `VI` for CosIng; `limits` (standard x category cells) and `standards` (whole-standard rows) for IFRA. */
  group: string;
  /** Source rows (a CosIng entry, an IFRA standard x category cell, an IFRA prohibition standard). */
  rows: number;
  enforceable: number;
  /** IFRA only: the cell says "No restriction". */
  noRestriction: number;
  /** A CosIng entry marked as moved/deleted, or a row removed by a later import: no rule. */
  retired: number;
  cannotEvaluate: Partial<Record<ReferenceReason, number>>;
}

export interface ReferenceBuild {
  rules: Rule[];
  provenance: Record<string, ReferenceProvenance>;
  gaps: ReferenceGap[];
  tally: ReferenceTally[];
  /** Distinct CAS numbers per dataset with at least one rule, and with a gap only. */
  substances: { dataset: 'cosing' | 'ifra'; enforceable: number; cannotEvaluateOnly: number }[];
}

export const COSING_SOURCE_IDS: Record<CosingAnnexCode, string> = {
  II: 'cosing-annex-ii',
  III: 'cosing-annex-iii',
  IV: 'cosing-annex-iv',
  V: 'cosing-annex-v',
  VI: 'cosing-annex-vi',
};
export const IFRA_SOURCE_ID = 'ifra-standards';

const COSING_KIND: Record<'II' | 'III' | 'V' | 'VI', ReferenceKind> = {
  II: 'cosing_prohibited',
  III: 'cosing_restricted',
  V: 'cosing_preservative',
  VI: 'cosing_uv_filter',
};

const MOVED_OR_DELETED = /^\s*moved or deleted/i;
// "0,15 % calculated as F", "2% (acid)", "0,5 % (as phenol)": the % is not the % of the listed substance itself.
const QUALIFIED_BASIS = /\(\s*(as|acid)\b|\b(calculated as|expressed as|as free|as acid|as phenol)\b|\(acid\)/i;

const clean = (value: string | null | undefined): string | null => {
  const text = value?.trim() ?? '';
  return text === '' ? null : text;
};

/** The decimal text of a stored limit, normalised (no trailing zeros); null when it is not a positive decimal. */
export function normalizedLimit(value: string | null | undefined): string | null {
  if (value === null || value === undefined || !isDecimalString(value)) {
    return null;
  }
  const d = dec(value);
  return d.gt(0) ? d.toFixed() : null;
}

class Tally {
  private readonly rows = new Map<string, ReferenceTally>();
  private readonly enforceableCas = { cosing: new Set<string>(), ifra: new Set<string>() };
  private readonly gapCas = { cosing: new Set<string>(), ifra: new Set<string>() };

  private of(dataset: 'cosing' | 'ifra', group: string): ReferenceTally {
    const key = `${dataset}:${group}`;
    let t = this.rows.get(key);
    if (t === undefined) {
      t = { dataset, group, rows: 0, enforceable: 0, noRestriction: 0, retired: 0, cannotEvaluate: {} };
      this.rows.set(key, t);
    }
    return t;
  }

  enforceable(dataset: 'cosing' | 'ifra', group: string, cas: string[]): void {
    const t = this.of(dataset, group);
    t.rows += 1;
    t.enforceable += 1;
    cas.forEach((c) => this.enforceableCas[dataset].add(c));
  }

  gap(dataset: 'cosing' | 'ifra', group: string, reason: ReferenceReason, cas: string[]): void {
    const t = this.of(dataset, group);
    t.rows += 1;
    t.cannotEvaluate[reason] = (t.cannotEvaluate[reason] ?? 0) + 1;
    cas.forEach((c) => this.gapCas[dataset].add(c));
  }

  noRestriction(group: string): void {
    const t = this.of('ifra', group);
    t.rows += 1;
    t.noRestriction += 1;
  }

  retired(dataset: 'cosing' | 'ifra', group: string): void {
    const t = this.of(dataset, group);
    t.rows += 1;
    t.retired += 1;
  }

  result(): { tally: ReferenceTally[]; substances: ReferenceBuild['substances'] } {
    const order = (t: ReferenceTally): string => `${t.dataset}:${t.group}`;
    return {
      tally: [...this.rows.values()].sort((a, b) => (order(a) < order(b) ? -1 : 1)),
      substances: (['cosing', 'ifra'] as const).map((dataset) => ({
        dataset,
        enforceable: this.enforceableCas[dataset].size,
        cannotEvaluateOnly: [...this.gapCas[dataset]].filter((c) => !this.enforceableCas[dataset].has(c)).length,
      })),
    };
  }
}

function cosingProvenance(row: CosingRow, kind: ReferenceKind, basis: BasisDecision | null, groupId: string | null): ReferenceProvenance {
  return {
    dataset: 'cosing',
    kind,
    sourceId: COSING_SOURCE_IDS[row.annex],
    substance: row.chemicalName,
    annex: row.annex,
    refNumber: row.refNumber,
    entryKey: row.entryKey,
    documentVersion: row.documentVersion,
    confidence: row.confidence,
    sourceUrl: row.sourceUrl,
    retrievedAt: row.retrievedAt,
    rawLimit: clean(row.maxConcentrationRaw),
    productTypeText: clean(row.productType),
    other: clean(row.other),
    conditions: clean(row.conditions),
    notes: null,
    basis: basis?.basis ?? null,
    basisReference: basis?.reference ?? null,
    basisOrigin: basis === null ? null : (basis.origin ?? 'source_text'),
    basisDecidedAt: basis?.decidedAt ?? null,
    basisDecidedBy: basis?.decidedBy ?? null,
    basisVerified: basis === null ? null : (basis.verified ?? basis.origin !== 'owner_decision'),
    groupId,
    groupReading: groupId === null ? null : 'cas_list_summed',
  };
}

function ifraProvenance(
  row: IfraRow,
  kind: ReferenceKind,
  category: string | undefined,
  cell: IfraLimitCell | undefined,
  basis: BasisDecision | null,
  groupId: string | null,
): ReferenceProvenance {
  return {
    dataset: 'ifra',
    kind,
    sourceId: IFRA_SOURCE_ID,
    substance: row.name,
    standardKey: row.standardKey,
    amendment: row.amendment,
    ...(category !== undefined && { ifraCategory: category }),
    documentVersion: row.documentVersion,
    confidence: row.confidence,
    sourceUrl: row.sourceUrl,
    retrievedAt: row.retrievedAt,
    rawLimit: clean(cell?.rawText),
    productTypeText: null,
    other: null,
    conditions: null,
    notes: clean(kind === 'ifra_prohibition' ? row.prohibitionNotes : row.restrictionNotes),
    basis: basis?.basis ?? null,
    basisReference: basis?.reference ?? null,
    basisOrigin: basis === null ? null : (basis.origin ?? 'source_text'),
    basisDecidedAt: basis?.decidedAt ?? null,
    basisDecidedBy: basis?.decidedBy ?? null,
    basisVerified: basis === null ? null : (basis.verified ?? basis.origin !== 'owner_decision'),
    groupId,
    groupReading: groupId === null ? null : 'cas_list_summed',
  };
}

const ruleSourceOfCosing = (row: CosingRow): Rule['source'] => ({
  sourceId: COSING_SOURCE_IDS[row.annex],
  title: `CosIng Annex ${row.annex}${row.documentVersion === null ? '' : ` (${row.documentVersion})`}`,
  ref: `Annex ${row.annex}, ref ${row.refNumber}`,
});

const ruleSourceOfIfra = (row: IfraRow, category: string | undefined): Rule['source'] => ({
  sourceId: IFRA_SOURCE_ID,
  title: `IFRA Standards${row.amendment === null ? '' : `, ${row.amendment}th Amendment`}`,
  ref: `${row.standardKey}${category === undefined ? '' : `, category ${category}`}`,
});

/** Why a CosIng limit text (no plain number) cannot be compared. */
function textReason(raw: string | null): ReferenceReason {
  if (raw === null) {
    return REFERENCE_REASONS.NO_LIMIT_STATED;
  }
  return QUALIFIED_BASIS.test(raw) && !/^\s*as from\b/i.test(raw) ? REFERENCE_REASONS.BASIS_QUALIFIED : REFERENCE_REASONS.LIMIT_CONDITIONAL;
}

const sortedCas = (cas: readonly string[]): string[] => [...new Set(cas.map((c) => c.trim()).filter((c) => c !== ''))];

/**
 * Turns the imported rows into DSL rules plus the gaps that stay gaps. Pure and deterministic: rows are processed in the order given,
 * rule ids are built from the row keys, limits are normalised decimal strings.
 */
export function buildReferenceRules(rows: ReferenceRows, options: ReferenceOptions): ReferenceBuild {
  const rules: Rule[] = [];
  const provenance: Record<string, ReferenceProvenance> = {};
  const gaps: ReferenceGap[] = [];
  const tally = new Tally();
  const scope = { productTypes: [options.productType] };

  const addRule = (rule: Rule, prov: ReferenceProvenance): void => {
    rules.push(rule);
    provenance[rule.id] = prov;
  };

  if (options.cosingApplies) {
    for (const row of rows.cosing) {
      if (!(RULE_ANNEXES as readonly string[]).includes(row.annex)) {
        continue;
      }
      const annex = row.annex as 'II' | 'III' | 'V' | 'VI';
      const kind = COSING_KIND[annex];
      if (row.removed === true || MOVED_OR_DELETED.test(row.chemicalName)) {
        tally.retired('cosing', annex);
        continue;
      }
      const cas = sortedCas(row.casNumbers);
      const gap = (reason: ReferenceReason): void => {
        gaps.push({ id: `cosing-${annex}-${row.refNumber}:${row.entryKey}`, dataset: 'cosing', kind, cas, reason, provenance: cosingProvenance(row, kind, null, null) });
        tally.gap('cosing', annex, reason, cas);
      };
      if (cas.length === 0) {
        gap(REFERENCE_REASONS.NO_IDENTIFIER);
        continue;
      }
      if (annex === 'II') {
        for (const c of cas) {
          addRule(
            {
              id: `cosing-II-${row.refNumber}-${c}`,
              version: row.documentVersion ?? 'unversioned',
              scope,
              target: { substanceCas: c },
              operator: 'forbidden',
              limit: null,
              unit: '%w/w',
              source: ruleSourceOfCosing(row),
              messageKey: REFERENCE_MESSAGE_KEYS[kind],
            },
            cosingProvenance(row, kind, null, null),
          );
        }
        tally.enforceable('cosing', annex, cas);
        continue;
      }
      const limit = normalizedLimit(row.maxPercent);
      if (limit === null) {
        gap(textReason(clean(row.maxConcentrationRaw)));
        continue;
      }
      if (clean(row.productType) !== null) {
        gap(REFERENCE_REASONS.PRODUCT_SCOPE_UNMAPPED);
        continue;
      }
      if (options.cosingPercentBasis === null) {
        gap(REFERENCE_REASONS.BASIS_UNKNOWN);
        continue;
      }
      const groupId = cas.length > 1 ? `cosing-${annex}-${row.refNumber}` : null;
      for (const c of cas) {
        addRule(
          {
            id: `cosing-${annex}-${row.refNumber}-${c}`,
            version: row.documentVersion ?? 'unversioned',
            scope,
            target: { substanceCas: c },
            operator: '<=',
            limit,
            unit: '%w/w',
            ...(groupId !== null && { group: groupId }),
            source: ruleSourceOfCosing(row),
            messageKey: REFERENCE_MESSAGE_KEYS[kind],
          },
          cosingProvenance(row, kind, options.cosingPercentBasis, groupId),
        );
      }
      tally.enforceable('cosing', annex, cas);
    }
  }

  for (const row of rows.ifra) {
    if (row.removed === true) {
      tally.retired('ifra', 'standards');
      continue;
    }
    const cas = sortedCas(row.casNumbers);
    const hasRestriction = row.types.includes('restriction');
    const hasProhibition = row.types.includes('prohibition');
    const standardGap = (reason: ReferenceReason, group: string, category?: string, cell?: IfraLimitCell): void => {
      gaps.push({
        id: `ifra-${row.standardKey}${category === undefined ? '' : `-${category}`}`,
        dataset: 'ifra',
        kind: 'ifra_limit',
        cas,
        ...(category !== undefined && { category }),
        reason,
        provenance: ifraProvenance(row, 'ifra_limit', category, cell, null, null),
      });
      tally.gap('ifra', group, reason, cas);
    };

    if (!hasRestriction && hasProhibition) {
      // Prohibition only: the ban applies to every product application (guidance 1.3), whatever the category.
      if (cas.length === 0) {
        standardGap(REFERENCE_REASONS.NO_IDENTIFIER, 'standards');
        continue;
      }
      for (const c of cas) {
        addRule(
          {
            id: `ifra-${row.standardKey}-prohibition-${c}`,
            version: row.documentVersion ?? `${row.amendment ?? 'unversioned'}`,
            scope,
            target: { substanceCas: c },
            operator: 'forbidden',
            limit: null,
            unit: '%w/w',
            source: ruleSourceOfIfra(row, undefined),
            messageKey: REFERENCE_MESSAGE_KEYS.ifra_prohibition,
          },
          ifraProvenance(row, 'ifra_prohibition', undefined, undefined, null, null),
        );
      }
      tally.enforceable('ifra', 'standards', cas);
      continue;
    }

    if (!hasRestriction) {
      standardGap(REFERENCE_REASONS.IFRA_SPECIFICATION_ONLY, 'standards');
      continue;
    }

    const groupId = cas.length > 1 ? `ifra-${row.standardKey}` : null;
    for (const cell of row.limits) {
      const category = cell.category;
      if (cell.kind === 'no_restriction') {
        tally.noRestriction('limits');
        continue;
      }
      if (cas.length === 0) {
        standardGap(REFERENCE_REASONS.NO_IDENTIFIER, 'limits', category, cell);
        continue;
      }
      if (cell.kind === 'prohibited') {
        for (const c of cas) {
          addRule(
            {
              id: `ifra-${row.standardKey}-${category}-${c}`,
              version: row.documentVersion ?? `${row.amendment ?? 'unversioned'}`,
              scope: { ...scope, ifraCategory: category },
              target: { substanceCas: c },
              operator: 'forbidden',
              limit: null,
              unit: '%w/w',
              source: ruleSourceOfIfra(row, category),
              messageKey: REFERENCE_MESSAGE_KEYS.ifra_prohibition,
            },
            ifraProvenance(row, 'ifra_prohibition', category, cell, null, null),
          );
        }
        tally.enforceable('ifra', 'limits', cas);
        continue;
      }
      if (cell.kind !== 'limit') {
        const reason = cell.kind === 'see_notebox' ? REFERENCE_REASONS.IFRA_SEE_NOTEBOX : cell.kind === 'qualified' ? REFERENCE_REASONS.IFRA_QUALIFIED : REFERENCE_REASONS.IFRA_NOT_STATED;
        standardGap(reason, 'limits', category, cell);
        continue;
      }
      const limit = normalizedLimit(cell.limitPercent);
      if (limit === null) {
        standardGap(REFERENCE_REASONS.IFRA_NOT_STATED, 'limits', category, cell);
        continue;
      }
      if (options.ifraPercentBasis === null) {
        standardGap(REFERENCE_REASONS.BASIS_UNKNOWN, 'limits', category, cell);
        continue;
      }
      // One group per standard and category: the CAS numbers of the standard are one substance for the limit.
      const cellGroup = groupId === null ? null : `${groupId}-${category}`;
      for (const c of cas) {
        addRule(
          {
            id: `ifra-${row.standardKey}-${category}-${c}`,
            version: row.documentVersion ?? `${row.amendment ?? 'unversioned'}`,
            scope: { ...scope, ifraCategory: category },
            target: { substanceCas: c },
            operator: '<=',
            limit,
            unit: '%w/w',
            ...(cellGroup !== null && { group: cellGroup }),
            source: ruleSourceOfIfra(row, category),
            messageKey: REFERENCE_MESSAGE_KEYS.ifra_limit,
          },
          ifraProvenance(row, 'ifra_limit', category, cell, options.ifraPercentBasis, cellGroup),
        );
      }
      tally.enforceable('ifra', 'limits', cas);
    }
  }

  const { tally: tallies, substances } = tally.result();
  return { rules, provenance, gaps, tally: tallies, substances };
}

/** The rules as one rule set the existing evaluator takes. `draft`: the rows are imported data (L4) nobody has reviewed as rules yet. */
export function referenceRuleSet(rules: Rule[], version: string): RuleSet {
  return { id: 'reference-screening', version, status: 'draft', rules };
}
