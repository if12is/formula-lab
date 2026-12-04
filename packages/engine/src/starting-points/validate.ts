/**
 * Sourced starting points (SP-1): permissible ranges per role and suggested starting formulas, each with a source, a locator, the
 * source's own words and an L1-L6 confidence. The validator refuses what would pass a guess off as a sourced number: an L7 estimate,
 * a bound without a quote, a range that is not ordered, a formula that does not sum to exactly 100 (w/w) or whose roles are not the
 * family template's roles, and a derived value that does not match the engine's own recomputation.
 */
import type { MissingData } from '../contract';
import { dec, isDecimalString, type Dec } from '../core/decimal';
import { wwFromVV } from '../core/alcohol';
import { missing, ok, type Result } from '../core/result';
import { CONFIDENCE_LEVELS } from '../families/registry';
import type { FormulaTemplate, ProductFamilyRegistry } from '../families/types';
import type { StartingFormula, StartingPointsData, StartingRange } from './types';

export const STARTING_REASONS = {
  NOT_OBJECT: 'starting_points.not_object',
  SOURCE_INVALID: 'starting_points.source_invalid',
  SOURCE_DUPLICATE: 'starting_points.source_duplicate',
  ID_INVALID: 'starting_points.id_invalid',
  ID_DUPLICATE: 'starting_points.id_duplicate',
  ROLE_UNKNOWN: 'starting_points.role_unknown',
  SCOPE_INVALID: 'starting_points.scope_invalid',
  SCOPE_UNKNOWN: 'starting_points.scope_unknown',
  BASIS_INVALID: 'starting_points.basis_invalid',
  BOUND_INVALID: 'starting_points.bound_invalid',
  BOUNDS_EMPTY: 'starting_points.bounds_empty',
  BOUNDS_UNORDERED: 'starting_points.bounds_unordered',
  SOURCE_UNKNOWN: 'starting_points.source_unknown',
  CONFIDENCE_INVALID: 'starting_points.confidence_invalid',
  CONFIDENCE_ESTIMATE: 'starting_points.confidence_estimate',
  CONFIDENCE_ABOVE_SOURCE: 'starting_points.confidence_above_source',
  PROVENANCE_MISSING: 'starting_points.provenance_missing',
  DERIVED_MISMATCH: 'starting_points.derived_mismatch',
  DERIVED_BASE_UNKNOWN: 'starting_points.derived_base_unknown',
  FORMULA_FAMILY_UNKNOWN: 'starting_points.formula_family_unknown',
  FORMULA_NO_LINES: 'starting_points.formula_no_lines',
  FORMULA_ROLE_NOT_IN_TEMPLATE: 'starting_points.formula_role_not_in_template',
  FORMULA_PERCENT_INVALID: 'starting_points.formula_percent_invalid',
  FORMULA_QS_MULTIPLE: 'starting_points.formula_qs_multiple',
  FORMULA_SUM_NOT_100: 'starting_points.formula_sum_not_100',
  FORMULA_SUM_OVER_100: 'starting_points.formula_sum_over_100',
  FORMULA_VOLUME_IMPORTABLE: 'starting_points.formula_volume_importable',
  FORMULA_REASON_MISSING: 'starting_points.formula_reason_missing',
  ROLE_UNMAPPED: 'starting_points.role_unmapped',
  MAPPING_ROLE_UNKNOWN: 'starting_points.mapping_role_unknown',
  NOT_IMPORTABLE: 'starting_points.not_importable',
} as const;

const KEY = /^[a-z][a-z0-9_]*$/;
const RANGE_ID = /^[a-z][a-z0-9_-]*$/;
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;
const isRecord = (x: unknown): x is Record<string, unknown> => typeof x === 'object' && x !== null && !Array.isArray(x);
const isText = (x: unknown): x is string => typeof x === 'string' && x.trim() !== '';
/** The best confidence first: a row can never claim more than the source it was read from. */
const rank = (level: unknown): number => (CONFIDENCE_LEVELS as readonly unknown[]).indexOf(level);

/** The family codes a scope names (families listed, plus every family of the listed groups), in registry order. */
export function familiesOfScope(scope: StartingRange['scope'], registry: ProductFamilyRegistry): string[] {
  const named = new Set(scope.families ?? []);
  const groups = new Set(scope.groups ?? []);
  return registry.families.filter((f) => named.has(f.code) || groups.has(f.group)).map((f) => f.code);
}

function boundIssue(value: unknown): boolean {
  if (value === null) {
    return false;
  }
  return !isDecimalString(value) || dec(value).lt(0) || dec(value).gt(100);
}

/** The engine's recomputation of a derived bound: OIML R 22 % v/v to % w/w, rounded to the stated decimals. */
function derivedBound(pctVV: string | null, decimals: number): string | null {
  if (pctVV === null) {
    return null;
  }
  const converted = wwFromVV(pctVV);
  return converted.ok ? converted.value.toDecimalPlaces(decimals).toFixed(decimals) : null;
}

export function validateStartingPoints(input: unknown, registry: ProductFamilyRegistry, templates: readonly FormulaTemplate[]): Result<StartingPointsData> {
  if (!isRecord(input) || !Array.isArray(input.sources) || !Array.isArray(input.ranges) || !Array.isArray(input.formulas)) {
    return missing([{ property: '$', reason: STARTING_REASONS.NOT_OBJECT }]);
  }
  const gaps: MissingData[] = [];
  const sources = input.sources as Array<Record<string, unknown>>;
  const ranges = input.ranges as Array<Record<string, unknown>>;
  const formulas = input.formulas as Array<Record<string, unknown>>;
  const sourceById = new Map<string, Record<string, unknown>>();

  sources.forEach((s, index) => {
    const at = `sources[${index}]`;
    const valid = isText(s.id) && KEY.test(s.id.replace(/-/g, '_')) && isText(s.title) && isText(s.publisher)
      && typeof s.url === 'string' && /^https:\/\//.test(s.url)
      && typeof s.retrievedOn === 'string' && ISO_DATE.test(s.retrievedOn)
      && (CONFIDENCE_LEVELS as readonly unknown[]).includes(s.confidence) && s.confidence !== 'L7_estimate';
    if (!valid) {
      gaps.push({ property: at, reason: STARTING_REASONS.SOURCE_INVALID });
    } else if (sourceById.has(s.id as string)) {
      gaps.push({ property: `${at}.id`, reason: STARTING_REASONS.SOURCE_DUPLICATE });
    } else {
      sourceById.set(s.id as string, s);
    }
  });

  const rangeById = new Map<string, Record<string, unknown>>();
  ranges.forEach((r) => {
    if (typeof r.id === 'string') {
      rangeById.set(r.id, r);
    }
  });
  const familyCodes = registry.families.map((f) => f.code);
  const groups = registry.vocabulary.groups;
  const roles = registry.vocabulary.roles;

  const provenance = (item: Record<string, unknown>, at: string): void => {
    const source = typeof item.sourceId === 'string' ? sourceById.get(item.sourceId) : undefined;
    if (source === undefined) {
      gaps.push({ property: `${at}.sourceId`, reason: STARTING_REASONS.SOURCE_UNKNOWN });
    }
    if (!(CONFIDENCE_LEVELS as readonly unknown[]).includes(item.confidence)) {
      gaps.push({ property: `${at}.confidence`, reason: STARTING_REASONS.CONFIDENCE_INVALID });
    } else if (item.confidence === 'L7_estimate') {
      // Own judgement or memory is not a source (owner decision SP-1): an estimate has no place in this layer.
      gaps.push({ property: `${at}.confidence`, reason: STARTING_REASONS.CONFIDENCE_ESTIMATE });
    } else if (source !== undefined && rank(item.confidence) < rank(source.confidence)) {
      gaps.push({ property: `${at}.confidence`, reason: STARTING_REASONS.CONFIDENCE_ABOVE_SOURCE });
    }
    if (!isText(item.locator) || !isText(item.quote)) {
      gaps.push({ property: `${at}.quote`, reason: STARTING_REASONS.PROVENANCE_MISSING });
    }
  };

  ranges.forEach((r, index) => {
    const at = `ranges[${index}]`;
    if (typeof r.id !== 'string' || !RANGE_ID.test(r.id)) {
      gaps.push({ property: `${at}.id`, reason: STARTING_REASONS.ID_INVALID });
    } else if (ranges.findIndex((x) => x.id === r.id) !== index) {
      gaps.push({ property: `${at}.id`, reason: STARTING_REASONS.ID_DUPLICATE });
    }
    if (typeof r.role !== 'string' || !roles.includes(r.role)) {
      gaps.push({ property: `${at}.role`, reason: STARTING_REASONS.ROLE_UNKNOWN });
    }
    const scope = r.scope;
    if (!isRecord(scope) || (scope.families === undefined && scope.groups === undefined)) {
      gaps.push({ property: `${at}.scope`, reason: STARTING_REASONS.SCOPE_INVALID });
    } else {
      const named = (scope.families ?? []) as unknown[];
      const namedGroups = (scope.groups ?? []) as unknown[];
      if (!Array.isArray(named) || !Array.isArray(namedGroups) || named.some((c) => !familyCodes.includes(c as string)) || namedGroups.some((g) => !groups.includes(g as string))) {
        gaps.push({ property: `${at}.scope`, reason: STARTING_REASONS.SCOPE_UNKNOWN });
      }
    }
    if (r.basis !== 'w/w' && r.basis !== 'v/v') {
      gaps.push({ property: `${at}.basis`, reason: STARTING_REASONS.BASIS_INVALID });
    }
    if (typeof r.context !== 'string' || !KEY.test(r.context)) {
      gaps.push({ property: `${at}.context`, reason: STARTING_REASONS.ID_INVALID });
    }
    for (const bound of ['min', 'typical', 'max'] as const) {
      if (r[bound] === undefined || boundIssue(r[bound])) {
        gaps.push({ property: `${at}.${bound}`, reason: STARTING_REASONS.BOUND_INVALID });
      }
    }
    const present = (['min', 'typical', 'max'] as const).filter((b) => isDecimalString(r[b])).map((b) => dec(r[b] as string));
    if (present.length === 0) {
      gaps.push({ property: at, reason: STARTING_REASONS.BOUNDS_EMPTY });
    } else if (present.some((value, i) => i > 0 && value.lt(present[i - 1]!))) {
      gaps.push({ property: at, reason: STARTING_REASONS.BOUNDS_UNORDERED });
    }
    provenance(r, at);

    if (r.derivedFrom !== undefined) {
      const d = r.derivedFrom as Record<string, unknown>;
      const base = typeof d.rangeId === 'string' ? rangeById.get(d.rangeId) : undefined;
      if (!isRecord(d) || base === undefined || base.basis !== 'v/v' || d.via !== 'oiml_r22_ww_from_vv' || typeof d.decimals !== 'number') {
        gaps.push({ property: `${at}.derivedFrom`, reason: STARTING_REASONS.DERIVED_BASE_UNKNOWN });
      } else {
        for (const bound of ['min', 'typical', 'max'] as const) {
          const expected = derivedBound(base[bound] as string | null, d.decimals);
          if (r[bound] !== expected) {
            gaps.push({ property: `${at}.${bound}`, reason: STARTING_REASONS.DERIVED_MISMATCH });
          }
        }
      }
    }
  });

  formulas.forEach((f, index) => {
    const at = `formulas[${index}]`;
    if (typeof f.code !== 'string' || !KEY.test(f.code)) {
      gaps.push({ property: `${at}.code`, reason: STARTING_REASONS.ID_INVALID });
    } else if (formulas.findIndex((x) => x.code === f.code) !== index) {
      gaps.push({ property: `${at}.code`, reason: STARTING_REASONS.ID_DUPLICATE });
    }
    if (typeof f.familyCode !== 'string' || !familyCodes.includes(f.familyCode)) {
      gaps.push({ property: `${at}.familyCode`, reason: STARTING_REASONS.FORMULA_FAMILY_UNKNOWN });
    }
    provenance(f, at);
    if (f.basis !== 'w/w' && f.basis !== 'v/v') {
      gaps.push({ property: `${at}.basis`, reason: STARTING_REASONS.BASIS_INVALID });
    }
    const lines = Array.isArray(f.lines) ? (f.lines as Array<Record<string, unknown>>) : [];
    if (lines.length === 0) {
      gaps.push({ property: `${at}.lines`, reason: STARTING_REASONS.FORMULA_NO_LINES });
    }
    const templateRoles = new Set(templates.filter((t) => t.familyCode === f.familyCode).flatMap((t) => t.lines.map((l) => l.role)));
    let qsCount = 0;
    lines.forEach((l, i) => {
      const lineAt = `${at}.lines[${i}]`;
      if (typeof l.role !== 'string' || !roles.includes(l.role)) {
        gaps.push({ property: `${lineAt}.role`, reason: STARTING_REASONS.ROLE_UNKNOWN });
      } else if (templateRoles.size > 0 && !templateRoles.has(l.role)) {
        gaps.push({ property: `${lineAt}.role`, reason: STARTING_REASONS.FORMULA_ROLE_NOT_IN_TEMPLATE });
      }
      if (l.qs === true) {
        qsCount += 1;
      }
      const stated = l.percent !== null && l.percent !== undefined;
      if (l.qs === true ? stated : !stated || !isDecimalString(l.percent) || dec(l.percent).lte(0) || dec(l.percent).gt(100)) {
        gaps.push({ property: `${lineAt}.percent`, reason: STARTING_REASONS.FORMULA_PERCENT_INVALID });
      }
    });
    if (qsCount > 1) {
      gaps.push({ property: `${at}.lines`, reason: STARTING_REASONS.FORMULA_QS_MULTIPLE });
    }
    const total = startingFormulaTotal(lines as unknown as StartingFormula['lines']);
    if (f.basis === 'w/w') {
      if (qsCount === 0 && !total.eq(100)) {
        gaps.push({ property: `${at}.lines`, reason: STARTING_REASONS.FORMULA_SUM_NOT_100 });
      } else if (qsCount === 1 && total.gt(100)) {
        gaps.push({ property: `${at}.lines`, reason: STARTING_REASONS.FORMULA_SUM_OVER_100 });
      }
    } else if (f.basis === 'v/v') {
      // Volumes are not additive, so a volume formula never gets a sum check and never becomes a % w/w draft.
      if (f.importable !== false || !isText(f.notImportableReason)) {
        gaps.push({ property: `${at}.importable`, reason: STARTING_REASONS.FORMULA_VOLUME_IMPORTABLE });
      }
      if (total.gt(100)) {
        gaps.push({ property: `${at}.lines`, reason: STARTING_REASONS.FORMULA_SUM_OVER_100 });
      }
    }
    if (f.importable === false && !isText(f.notImportableReason)) {
      gaps.push({ property: `${at}.notImportableReason`, reason: STARTING_REASONS.FORMULA_REASON_MISSING });
    }
  });

  return gaps.length === 0 ? ok(input as unknown as StartingPointsData) : missing(gaps);
}

/** The sum of the stated shares of a formula (a q.s. line carries none). Exact: decimal strings only. */
export function startingFormulaTotal(lines: readonly { percent: string | null }[]): Dec {
  return lines.reduce((sum, line) => (line.percent === null ? sum : sum.plus(dec(line.percent))), dec('0'));
}

export interface StartingDraftLine {
  role: string;
  materialId: string;
  percentWW: string;
}

export interface StartingDraft {
  lines: StartingDraftLine[];
  /** Sum of the shares of the mapped lines: below 100 when a role is unmapped. */
  mappedTotal: string;
  /** What the roles left without a material would have carried, so the person sees how far from 100 the draft is. */
  unmappedRoles: string[];
}

/**
 * A suggested w/w formula as draft lines: each role takes the material the person mapped to it. A role with no material is not a
 * line and not a zero: it is reported in `missing[]`, and the draft total says honestly how far from 100 it is.
 */
export function buildStartingDraft(formula: StartingFormula, mapping: Readonly<Record<string, string | null | undefined>>): Result<StartingDraft> {
  if (!formula.importable || formula.basis !== 'w/w') {
    return missing([{ property: `formula:${formula.code}`, reason: STARTING_REASONS.NOT_IMPORTABLE }]);
  }
  const roles = new Set(formula.lines.map((l) => l.role));
  const gaps: MissingData[] = Object.keys(mapping)
    .filter((role) => !roles.has(role))
    .map((role) => ({ property: `mapping:${role}`, reason: STARTING_REASONS.MAPPING_ROLE_UNKNOWN }));
  if (gaps.length > 0) {
    return missing(gaps);
  }
  const lines: StartingDraftLine[] = [];
  const unmapped: string[] = [];
  for (const line of formula.lines) {
    const materialId = mapping[line.role];
    if (materialId === undefined || materialId === null || materialId === '') {
      unmapped.push(line.role);
    } else if (line.percent !== null) {
      lines.push({ role: line.role, materialId, percentWW: line.percent });
    }
  }
  if (lines.length === 0) {
    return missing(unmapped.map((role) => ({ property: `role:${role}`, reason: STARTING_REASONS.ROLE_UNMAPPED })));
  }
  return ok(
    { lines, mappedTotal: startingFormulaTotal(lines.map((l) => ({ percent: l.percentWW }))).toString(), unmappedRoles: unmapped },
    unmapped.map((role) => `${STARTING_REASONS.ROLE_UNMAPPED}:${role}`),
  );
}

export interface FamilyCoverage {
  familyCode: string;
  /** Distinct roles of the family's templates. */
  roles: string[];
  sourcedRoles: string[];
  /** Roles of the templates with no sourced range: "no sourced range yet". */
  unsourcedRoles: string[];
  /** Ranges of roles that are not in a template of the family (a family with no template, or a role the template lacks). */
  extraRoles: string[];
  hasSourcedFormula: boolean;
}

/** Per family: how many template roles have a sourced range and which have none. Nothing is filled in. */
export function startingPointCoverage(data: StartingPointsData, registry: ProductFamilyRegistry, templates: readonly FormulaTemplate[]): FamilyCoverage[] {
  return registry.families.map((family) => {
    const roles = [...new Set(templates.filter((t) => t.familyCode === family.code).flatMap((t) => t.lines.map((l) => l.role)))];
    const covered = new Set(
      data.ranges.filter((r) => familiesOfScope(r.scope, registry).includes(family.code)).map((r) => r.role),
    );
    return {
      familyCode: family.code,
      roles,
      sourcedRoles: roles.filter((role) => covered.has(role)),
      unsourcedRoles: roles.filter((role) => !covered.has(role)),
      extraRoles: [...covered].filter((role) => !roles.includes(role)),
      hasSourcedFormula: data.formulas.some((f) => f.familyCode === family.code),
    };
  });
}
