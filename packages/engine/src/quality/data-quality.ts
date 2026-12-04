/**
 * X-01: the confidence profile of the values that real calculations used. The app gathers one count per (group, calculation, confidence,
 * status) from its usage records (SQL `count(*) group by`, exact integers) and the engine says what share each level is. Pure Decimal, no clock,
 * no defaults, no targets: a share that cannot be worked out (nothing was used) is `null` with the reason, never 0.
 *
 * A usage row is one value a calculation read:
 *   known    the value carried a confidence level L1..L7
 *   unknown  the value was used but nothing records how trustworthy it is (confidence null)
 *   missing  the calculation needed a value and there was none (it stopped on it); never counted as a used value
 *
 * Shares are percentages of the USED values (known + unknown). `missing` is reported as a count beside them, because a value that was not
 * there cannot have a level. L1 + L2 together are reported as `l1l2` (the phase's exit measure is stated on that pair).
 */
import { ENGINE_VERSION, type Confidence, type MissingData } from '../contract';
import { canonicalJson, sha256Hex } from '../hash';
import { D, dec, type Dec } from '../core/decimal';
import { missing, ok, type Result } from '../core/result';
import { roundPercent } from '../core/round';
import { CONFIDENCE_ORDER } from '../trace/sourced';

export const DATA_QUALITY_REASONS = {
  COUNT_INVALID: 'data_quality.count_invalid',
  STATUS_INVALID: 'data_quality.status_invalid',
  CONFIDENCE_INVALID: 'data_quality.confidence_invalid',
  CONFIDENCE_NOT_ALLOWED: 'data_quality.confidence_not_allowed',
  NOTHING_USED: 'data_quality.nothing_used',
} as const;

export type UseStatus = 'known' | 'unknown' | 'missing';

export interface UsageCount {
  /** The product family (or free product type) the calculation was about. */
  group: string;
  /** Which calculation read the value (cost_report, compliance, formula_version, batch_actual_cost). */
  calc: string;
  confidence: Confidence | null;
  status: UseStatus;
  /** A non-negative whole number as a decimal string. */
  count: string;
}

export interface LevelShare {
  confidence: Confidence;
  count: string;
  /** Percent of the used values, to the display step; null when nothing was used. */
  sharePct: string | null;
}

export interface QualityShares {
  /** known + unknown: the values the shares are percentages of. */
  used: string;
  known: string;
  unknown: string;
  missing: string;
  levels: LevelShare[];
  unknownSharePct: string | null;
  /** L1 + L2 (batch COA and supplier TDS) together. */
  l1l2Count: string;
  l1l2SharePct: string | null;
  /** The share of used values that are NOT L1 or L2 (everything else, unknown included): what is left to improve. */
  belowL2SharePct: string | null;
}

export interface DataQualityReport {
  overall: QualityShares;
  byGroup: Record<string, QualityShares>;
  byCalc: Record<string, QualityShares>;
  cells: Record<string, QualityShares>;
  inputHash: string;
  engineVersion: string;
}

const STATUSES: readonly UseStatus[] = ['known', 'unknown', 'missing'];
const WHOLE = /^\d+$/;

interface Tally {
  levels: Map<Confidence, Dec>;
  unknown: Dec;
  missing: Dec;
}

const emptyTally = (): Tally => ({ levels: new Map(CONFIDENCE_ORDER.map((level) => [level, new D(0)])), unknown: new D(0), missing: new D(0) });

function pct(part: Dec, whole: Dec): string | null {
  return whole.isZero() ? null : roundPercent(part.mul(100).div(whole));
}

function shares(tally: Tally): QualityShares {
  let known = new D(0);
  for (const count of tally.levels.values()) {
    known = known.plus(count);
  }
  const used = known.plus(tally.unknown);
  const l1l2 = (tally.levels.get('L1_coa_batch') as Dec).plus(tally.levels.get('L2_supplier_tds') as Dec);
  return {
    used: used.toFixed(0),
    known: known.toFixed(0),
    unknown: tally.unknown.toFixed(0),
    missing: tally.missing.toFixed(0),
    levels: CONFIDENCE_ORDER.map((confidence) => {
      const count = tally.levels.get(confidence) as Dec;
      return { confidence, count: count.toFixed(0), sharePct: pct(count, used) };
    }),
    unknownSharePct: pct(tally.unknown, used),
    l1l2Count: l1l2.toFixed(0),
    l1l2SharePct: pct(l1l2, used),
    belowL2SharePct: pct(used.minus(l1l2), used),
  };
}

function add(tally: Tally, row: UsageCount, count: Dec): void {
  if (row.status === 'missing') {
    tally.missing = tally.missing.plus(count);
  } else if (row.status === 'unknown') {
    tally.unknown = tally.unknown.plus(count);
  } else {
    const level = row.confidence as Confidence;
    tally.levels.set(level, (tally.levels.get(level) as Dec).plus(count));
  }
}

/** The confidence profile of the counted usage rows, overall and per group, per calculation and per (group, calculation) cell. */
export function dataQualityShares(rows: readonly UsageCount[]): Result<DataQualityReport> {
  const gaps: MissingData[] = [];
  const overall = emptyTally();
  const byGroup = new Map<string, Tally>();
  const byCalc = new Map<string, Tally>();
  const cells = new Map<string, Tally>();
  rows.forEach((row, index) => {
    const at = `rows[${index}]`;
    if (!WHOLE.test(row.count ?? '')) {
      gaps.push({ property: `${at}.count`, reason: DATA_QUALITY_REASONS.COUNT_INVALID });
      return;
    }
    if (!STATUSES.includes(row.status)) {
      gaps.push({ property: `${at}.status`, reason: DATA_QUALITY_REASONS.STATUS_INVALID });
      return;
    }
    if (row.status === 'known' && (row.confidence === null || !CONFIDENCE_ORDER.includes(row.confidence))) {
      gaps.push({ property: `${at}.confidence`, reason: DATA_QUALITY_REASONS.CONFIDENCE_INVALID });
      return;
    }
    if (row.status !== 'known' && row.confidence !== null) {
      gaps.push({ property: `${at}.confidence`, reason: DATA_QUALITY_REASONS.CONFIDENCE_NOT_ALLOWED });
      return;
    }
    const count = dec(row.count);
    const cellKey = `${row.group}|${row.calc}`;
    for (const [map, key] of [[byGroup, row.group], [byCalc, row.calc], [cells, cellKey]] as const) {
      const tally = map.get(key) ?? emptyTally();
      map.set(key, tally);
      add(tally, row, count);
    }
    add(overall, row, count);
  });
  if (gaps.length > 0) {
    return missing(gaps);
  }
  const out = (map: Map<string, Tally>): Record<string, QualityShares> => Object.fromEntries([...map.entries()].sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0)).map(([key, tally]) => [key, shares(tally)]));
  const sorted = [...rows].map((row) => ({ group: row.group, calc: row.calc, confidence: row.confidence, status: row.status, count: dec(row.count).toFixed(0) }));
  sorted.sort((a, b) => canonicalJson(a).localeCompare(canonicalJson(b)));
  const report: DataQualityReport = { overall: shares(overall), byGroup: out(byGroup), byCalc: out(byCalc), cells: out(cells), inputHash: sha256Hex(canonicalJson(sorted)), engineVersion: ENGINE_VERSION };
  return ok(report, report.overall.used === '0' ? [DATA_QUALITY_REASONS.NOTHING_USED] : []);
}
