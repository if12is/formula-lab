/**
 * The regulatory screening of one formula against the imported reference rules (N-03, M-05, N-10). It composes the existing
 * pieces and decides nothing new: the rules come from `buildReferenceRules`, concentrations and the group sum (c_i / limit_i <= 1)
 * from `evaluateCompliance`, the composition checks from `compositionProblem`.
 *
 * What it answers per substance that IS in the formula (a substance that is not in it needs no verdict):
 *   PASS / FAIL  an enforceable rule, with the value, the limit, the margin and the source row;
 *   UNKNOWN      the row exists but cannot be compared ("cannot evaluate: <reason>"), or the IFRA category is missing / not recognised.
 * A material whose composition is missing, invalid, not dated, too weak for the policy, incomplete or without CAS numbers can hide a
 * listed substance: it is a gap in `missing[]` and the overall status can never be PASS while one is open.
 */
import type { MissingData } from '../contract';
import type { CheckStatus } from '../core/check-status';
import { dec, type Dec } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';
import type { ConfidencePolicy } from '../trace/sourced';
import { referenceLeaf, traced, type Traced } from '../trace/trace';
import {
  COMPOSITION_REASONS,
  compositionProblem,
  substanceConcentration,
  validFormulaLines,
  type FormulaComposition,
  type SourcedComposition,
} from './composition';
import { evaluateCompliance, overallStatus, type ComplianceReport, type RuleResult } from './evaluate';
import {
  buildReferenceRules,
  referenceRuleSet,
  REFERENCE_MESSAGE_KEYS,
  REFERENCE_REASONS,
  type ReferenceBuild,
  type ReferenceGap,
  type ReferenceKind,
  type ReferenceOptions,
  type ReferenceProvenance,
  type ReferenceReason,
  type ReferenceRows,
} from './reference-rules';

export const REFERENCE_CHECK_REASONS = {
  LINES_INVALID: 'reference.formula_line_invalid',
} as const;

export interface ReferenceCheckInput {
  formula: FormulaComposition;
  rows: ReferenceRows;
  productType: string;
  /** The IFRA category as the person wrote it on the formula. */
  ifraCategory?: string;
  /** The category codes the imported IFRA categories table lists. */
  ifraCategories: string[];
  options: Omit<ReferenceOptions, 'productType'>;
  policy?: ConfidencePolicy;
}

export interface ReferenceVerdict {
  id: string;
  kind: ReferenceKind;
  status: CheckStatus;
  /** The CAS number(s) of the row that are in the formula. */
  cas: string[];
  /** Concentration (% w/w of the product) of those CAS numbers; a lower bound when `valueComplete` is false. */
  value?: Traced;
  valueComplete: boolean;
  limit: string | null;
  /** The limit as a sourced leaf (source row, level L4) for the explain popover. */
  limitTraced?: Traced;
  margin?: Traced;
  /** Set when the row cannot be compared: why. */
  cannotEvaluate: ReferenceReason | null;
  group: { id: string; sumRatio: string } | null;
  provenance: ReferenceProvenance;
  messageKey: string;
  missing: MissingData[];
}

export interface ReferenceReport {
  overall: CheckStatus;
  verdicts: ReferenceVerdict[];
  /** Composition gaps and what stops a verdict (never empty when a status is UNKNOWN). */
  missing: MissingData[];
  warnings: string[];
  /** The CAS numbers that were screened and how many rules / gaps matched them. */
  screened: { cas: string[]; rules: number; cannotEvaluate: number };
  ifraCategory: string | null;
  ruleSetHash: string | null;
}

/** "Cat 4", "category 4", " 5a " -> "4", "5A": only spelling is normalised; the code must still be one the imported table lists. */
export function normalizeIfraCategory(text: string | undefined): string | null {
  const trimmed = (text ?? '').trim().toUpperCase().replace(/^(CATEGORY|CAT)\b\.?\s*/, '').trim();
  return trimmed === '' ? null : trimmed;
}

interface ScreenedMaterial {
  cas: Set<string>;
  gaps: MissingData[];
  warnings: string[];
}

/** CAS numbers of the usable compositions of the formula's materials, and the materials that cannot be screened. */
function screenMaterials(formula: FormulaComposition, policy: ConfidencePolicy): ScreenedMaterial {
  const byId = new Map<string, SourcedComposition | undefined>();
  for (const m of formula.materials) {
    if (!byId.has(m.materialId)) {
      byId.set(m.materialId, m.composition);
    }
  }
  const cas = new Set<string>();
  const gaps: MissingData[] = [];
  const warnings: string[] = [];
  const seen = new Set<string>();
  for (const line of formula.lines) {
    if (dec(line.percentWW).isZero() || seen.has(line.materialId)) {
      continue;
    }
    seen.add(line.materialId);
    const comp = byId.get(line.materialId);
    const problem = compositionProblem(line.materialId, comp, policy);
    if (problem.reason !== null || comp === undefined) {
      gaps.push({ materialId: line.materialId, property: 'composition', reason: problem.reason ?? COMPOSITION_REASONS.MISSING });
      continue;
    }
    warnings.push(...problem.warnings);
    if (!comp.complete) {
      gaps.push({ materialId: line.materialId, property: 'composition', reason: COMPOSITION_REASONS.INCOMPLETE });
    }
    for (const component of comp.components) {
      const c = component.cas?.trim() ?? '';
      if (c === '') {
        gaps.push({ materialId: line.materialId, property: 'composition', reason: COMPOSITION_REASONS.AMBIGUOUS });
      } else {
        cas.add(c);
      }
    }
  }
  return { cas, gaps: dedupe(gaps), warnings };
}

function dedupe(items: MissingData[]): MissingData[] {
  const seen = new Set<string>();
  return items.filter((m) => {
    const key = `${m.materialId ?? ''}|${m.property}|${m.reason}`;
    if (seen.has(key)) {
      return false;
    }
    seen.add(key);
    return true;
  });
}

/** The CAS numbers the formula's materials contain: what to ask the reference tables about. */
export function referenceCandidateCas(formula: FormulaComposition, policy: ConfidencePolicy = {}): string[] {
  return [...screenMaterials(formula, policy).cas].sort();
}

function sumConcentration(formula: FormulaComposition, cas: string[], policy: ConfidencePolicy): { pct: Traced; complete: boolean; missing: MissingData[] } {
  const parts = cas.map((c) => substanceConcentration(formula, { kind: 'cas', value: c }, policy));
  const total = parts.reduce((acc: Dec, p) => acc.plus(p.pct.value), dec('0'));
  return {
    pct: parts.length === 1 ? parts[0]!.pct : traced('add', 'Sum of the listed CAS numbers in product (%)', total, '%w/w', parts.map((p) => p.pct)),
    complete: parts.every((p) => p.complete),
    missing: dedupe(parts.flatMap((p) => p.missing)),
  };
}

function ruleVerdict(result: RuleResult, build: ReferenceBuild, groupSums: Map<string, string>): ReferenceVerdict {
  const provenance = build.provenance[result.ruleId]!;
  const cas = result.target.substanceCas === undefined ? [] : [result.target.substanceCas];
  const groupId = result.group ?? null;
  return {
    id: result.ruleId,
    kind: provenance.kind,
    status: result.status === 'NOT_APPLICABLE' ? 'UNKNOWN' : result.status,
    cas,
    ...(result.value !== undefined && { value: result.value }),
    valueComplete: result.valueComplete,
    limit: result.limit,
    ...(result.limit !== null && {
      limitTraced: referenceLeaf(`${provenance.substance}: limit (${provenance.sourceId})`, result.limit, '%w/w', provenance.sourceId, provenance.confidence),
    }),
    ...(result.margin !== undefined && { margin: result.margin }),
    cannotEvaluate: null,
    group: groupId === null ? null : { id: groupId, sumRatio: groupSums.get(groupId) ?? '0' },
    provenance,
    messageKey: result.messageKey,
    missing: result.missing,
  };
}

function gapVerdict(gap: ReferenceGap, presentCas: string[], formula: FormulaComposition, policy: ConfidencePolicy, reason: ReferenceReason = gap.reason): ReferenceVerdict {
  const conc = sumConcentration(formula, presentCas, policy);
  return {
    id: gap.id,
    kind: gap.kind,
    status: 'UNKNOWN',
    cas: presentCas,
    value: conc.pct,
    valueComplete: conc.complete,
    limit: gap.provenance.rawLimit,
    cannotEvaluate: reason,
    group: null,
    provenance: gap.provenance,
    messageKey: REFERENCE_MESSAGE_KEYS[gap.kind],
    missing: [{ property: 'referenceLimit', reason }, ...conc.missing],
  };
}

/**
 * Screens a formula. `rows` only needs the entries whose CAS numbers are in the formula (see `referenceCandidateCas`); rows for other
 * substances are ignored. A formula line that is not a valid share gives `missing`, never a report.
 */
export function evaluateReferenceCompliance(input: ReferenceCheckInput): Result<ReferenceReport> {
  const policy = input.policy ?? {};
  const bad = validFormulaLines(input.formula.lines);
  if (bad !== null) {
    return missing([{ materialId: bad.materialId, property: 'percentWW', reason: REFERENCE_CHECK_REASONS.LINES_INVALID }]);
  }
  const screened = screenMaterials(input.formula, policy);
  const present = (cas: readonly string[]): string[] => cas.filter((c) => screened.cas.has(c));

  const build = buildReferenceRules(input.rows, { ...input.options, productType: input.productType });
  const category = normalizeIfraCategory(input.ifraCategory);
  const categoryKnown = category !== null && input.ifraCategories.includes(category);

  const verdicts: ReferenceVerdict[] = [];
  const warnings = [...screened.warnings];

  // Rules: the CAS is in the formula; an IFRA category rule only for the formula's category.
  const rules = build.rules.filter((rule) => {
    const cas = rule.target.substanceCas as string;
    if (!screened.cas.has(cas)) {
      return false;
    }
    return rule.scope.ifraCategory === undefined || (categoryKnown && rule.scope.ifraCategory === category);
  });
  let report: ComplianceReport | null = null;
  if (rules.length > 0) {
    const evaluated = evaluateCompliance(input.formula, referenceRuleSet(rules, 'generated'), {
      productType: input.productType,
      ...(categoryKnown && { ifraCategory: category as string }),
      policy,
    });
    if (!evaluated.ok) {
      return missing(evaluated.missing);
    }
    report = evaluated.value;
    const groupSums = new Map(report.groups.map((g) => [g.group, g.sumRatio]));
    for (const result of report.results) {
      if (result.status !== 'NOT_APPLICABLE') {
        verdicts.push(ruleVerdict(result, build, groupSums));
      }
    }
  }

  // Gaps: a row that matches a CAS in the formula says "cannot evaluate" (never a pass).
  for (const gap of build.gaps) {
    const hit = present(gap.cas);
    if (hit.length === 0) {
      continue;
    }
    if (gap.category !== undefined && (!categoryKnown || gap.category !== category)) {
      continue;
    }
    verdicts.push(gapVerdict(gap, hit, input.formula, policy));
  }

  // IFRA rows with a category scope but no usable category on the formula: one UNKNOWN per standard, not one per category.
  if (!categoryKnown) {
    const reason = category === null ? REFERENCE_REASONS.IFRA_CATEGORY_MISSING : REFERENCE_REASONS.IFRA_CATEGORY_UNRECOGNISED;
    const byStandard = new Map<string, ReferenceGap>();
    for (const rule of build.rules) {
      const prov = build.provenance[rule.id]!;
      if (rule.scope.ifraCategory !== undefined && present([rule.target.substanceCas as string]).length > 0 && prov.standardKey !== undefined && !byStandard.has(prov.standardKey)) {
        byStandard.set(prov.standardKey, {
          id: `ifra-${prov.standardKey}`,
          dataset: 'ifra',
          kind: 'ifra_limit',
          cas: build.rules.filter((r) => build.provenance[r.id]!.standardKey === prov.standardKey).map((r) => r.target.substanceCas as string),
          reason,
          provenance: withoutCategory(prov),
        });
      }
    }
    for (const gap of [...byStandard.values()].sort((a, b) => (a.id < b.id ? -1 : 1))) {
      verdicts.push(gapVerdict(gap, present([...new Set(gap.cas)]), input.formula, policy, reason));
    }
  }

  const cannotEvaluate = verdicts.filter((v) => v.cannotEvaluate !== null).length;
  const verdictGaps = verdicts.flatMap((v) => v.missing);
  const allMissing = dedupe([...screened.gaps, ...verdictGaps]);
  const statuses: CheckStatus[] = verdicts.map((v) => v.status);
  if (screened.gaps.length > 0) {
    statuses.push('UNKNOWN');
  }
  return ok({
    overall: overallStatus(statuses),
    verdicts: verdicts.sort(compareVerdicts),
    missing: allMissing,
    warnings: [...new Set([...warnings, ...(report?.warnings ?? [])])],
    screened: { cas: [...screened.cas].sort(), rules: rules.length, cannotEvaluate },
    ifraCategory: categoryKnown ? category : null,
    ruleSetHash: report?.ruleSetHash ?? null,
  });
}

/** The provenance of a whole standard: the category it was found under is not part of it. */
function withoutCategory(prov: ReferenceProvenance): ReferenceProvenance {
  const rest: ReferenceProvenance = { ...prov, rawLimit: null };
  delete rest.ifraCategory;
  return rest;
}

const STATUS_ORDER: Record<CheckStatus, number> = { FAIL: 0, UNKNOWN: 1, PASS: 2 };

function compareVerdicts(a: ReferenceVerdict, b: ReferenceVerdict): number {
  return STATUS_ORDER[a.status] - STATUS_ORDER[b.status] || (a.id < b.id ? -1 : a.id > b.id ? 1 : 0);
}
