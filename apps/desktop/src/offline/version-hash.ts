/**
 * The hash of a formula version, as the server computes it for a version without process steps
 * (App\Models\FormulaVersion::hashLines over FormulaLine::canonical()): SHA-256 of the canonical JSON of the lines.
 * Process steps are not in the offline slice, so a version made offline never has any; a golden vector asserts PHP and TS agree.
 */
import { canonicalJson, sha256Hex } from '@fl/engine';
import { normalizeDecimal } from './decimal';

export interface HashableLine {
  line_no: number;
  trade_material_id: string;
  percent_ww: string | null;
  is_qs: boolean;
  phase: string | null;
  addition_temp_c: string | null;
}

export function canonicalLine(line: HashableLine): Record<string, string | boolean | null> {
  const canonical: Record<string, string | boolean | null> = {
    lineNo: String(line.line_no),
    tradeMaterialId: line.trade_material_id,
    percentWw: line.percent_ww === null ? null : normalizeDecimal(line.percent_ww),
    isQs: line.is_qs,
    phase: line.phase,
  };
  if (line.addition_temp_c !== null) {
    canonical.additionTempC = normalizeDecimal(line.addition_temp_c);
  }
  return canonical;
}

/** `lines` must be in line_no order. */
export function versionHash(lines: readonly HashableLine[]): string {
  return sha256Hex(canonicalJson(lines.map(canonicalLine)));
}
