import type { Confidence } from '../contract';

/** % w/w is the formula editor's basis; % v/v appears where a source states volume percent (alcohol-based products). */
export type StartingBasis = 'w/w' | 'v/v';

/** Which families a range applies to: named families, or every family of the named groups. */
export interface StartingScope {
  families?: string[];
  groups?: string[];
}

export interface StartingSource {
  id: string;
  title: string;
  publisher: string;
  /** A page or file that was opened in the session that recorded the numbers. */
  url: string;
  retrievedOn: string;
  confidence: Confidence;
}

/** A value derived from another range by an engine conversion: recomputed by the validator, never trusted. */
export interface StartingDerivation {
  rangeId: string;
  via: 'oiml_r22_ww_from_vv';
  decimals: number;
}

/**
 * A permissible range for one role (and, where a source names one, one material class) in one use context. Every bound is a decimal
 * string copied from the source or null when the source does not state it. A suggestion, never a limit this system enforces.
 */
export interface StartingRange {
  id: string;
  scope: StartingScope;
  /** A role of the family vocabulary (the template roles). */
  role: string;
  materialClass: string | null;
  /** Free key for the source's own use context (rinse_off, leave_on, all...); shown with the source's wording in `note`. */
  context: string;
  basis: StartingBasis;
  min: string | null;
  typical: string | null;
  max: string | null;
  sourceId: string;
  confidence: Confidence;
  /** Where in the source (annex and row, page, section). */
  locator: string;
  /** The source's own words or figures the numbers were read from. */
  quote: string;
  note: string | null;
  derivedFrom?: StartingDerivation;
}

export interface StartingFormulaLine {
  role: string;
  materialClass: string | null;
  /** The share as the source states it in the formula's basis; null only on the q.s. line. */
  percent: string | null;
  qs: boolean;
}

export interface StartingFormulaExtraLine {
  name: string;
  percent: string;
  basis: StartingBasis;
  note: string;
}

export interface StartingFormula {
  code: string;
  familyCode: string;
  name: { ar: string; en: string };
  basis: StartingBasis;
  /** false = it cannot become a draft in the % w/w editor (a volume basis, say). */
  importable: boolean;
  notImportableReason: string | null;
  lines: StartingFormulaLine[];
  extraLines: StartingFormulaExtraLine[];
  sourceId: string;
  confidence: Confidence;
  locator: string;
  quote: string;
  note: string | null;
}

export interface StartingPointsData {
  id: string;
  version: string;
  status: string;
  sources: StartingSource[];
  ranges: StartingRange[];
  formulas: StartingFormula[];
}
