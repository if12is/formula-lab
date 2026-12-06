/**
 * Compares an Excel workbook (layout v1) with @fl/engine.
 *
 * ROUNDING RULE (documented in README.md):
 *  1. Excel's cached value is an IEEE double. It is normalised to 12 decimals (ROUND_HALF_EVEN) to drop binary noise.
 *  2. Engine value (exact decimal string) and normalised Excel value are both rounded to the key's display step
 *     (money 0.01, percent 0.001, kg 0.0001, g 0.1, mL 1) with ROUND_HALF_EVEN, ONCE, at the end.
 *  3. PASS iff the two rounded decimal strings are equal ("difference = 0 after rounding").
 *  4. Informational: the same comparison at 9 decimals ("strict"); failing only with strict mode.
 *  5. A value within 1e-9 of a rounding tie is flagged `nearTie` (a pass/fail there is rule-dependent).
 */
import Decimal from 'decimal.js';
import { isCaseSheet, isFilled, normalise, parseCase, type CaseData } from './case.ts';
import { runEngine, type EngineOut } from './engine-run.ts';
import { roundingFor, STRICT_DECIMALS, isInKey, isOutKey, templateKeys } from './layout.ts';
import { computeWorkbook, type RecalcMethod, type RecalcMode } from './recalc.ts';

const HE = Decimal.clone({ precision: 60, rounding: Decimal.ROUND_HALF_EVEN });

export type RowStatus = 'OK' | 'DIFF' | 'ERROR' | 'NOT_FORMULA';

export interface RowResult {
  sheet: string;
  caseName: string;
  key: string;
  label: string;
  excelRaw: string;
  engineRaw: string;
  decimals: number;
  excelRounded: string;
  engineRounded: string;
  /** engineRounded − excelRounded ("0" when equal). */
  diff: string;
  strictDiff: string;
  nearTie: boolean;
  status: RowStatus;
  note: string;
}

export interface FileReport {
  file: string;
  method: RecalcMethod;
  cases: string[];
  rows: RowResult[];
  problems: string[];
}

export interface CompareOptions {
  recalc?: RecalcMode;
  strict?: boolean;
}

const LABELS = new Map(templateKeys().map((d) => [d.key, d.label]));

function labelOf(key: string): string {
  return LABELS.get(key) ?? key.replace(/\.\d+\./, '.N.') ;
}

export function roundHalfEven(value: string, decimals: number): string {
  return new HE(value).toDecimalPlaces(decimals).toFixed(decimals);
}

function nearTie(value: string, decimals: number): boolean {
  const scaled = new HE(value).mul(new HE(10).pow(decimals));
  const frac = scaled.minus(scaled.floor()).minus('0.5').abs();
  return frac.lte('1e-9') && !scaled.isInteger();
}

function inputsOf(c: CaseData, computed: Map<string, { value?: string; isText: boolean; formula?: string }>, problems: string[]): Map<string, string> {
  const inputs = new Map<string, string>();
  for (const row of c.rows.values()) {
    if (!isInKey(row.key) || !isFilled(row.cell)) {
      continue;
    }
    const cv = computed.get(row.key);
    if (cv?.value === undefined) {
      problems.push(`${c.sheetName}: input ${row.key} (B${row.row}) has no computed value`);
      continue;
    }
    if (row.key === 'in.wf.basis') {
      inputs.set(row.key, cv.value.trim());
      continue;
    }
    const n = normalise(cv.value);
    if (n === undefined || cv.isText) {
      problems.push(`${c.sheetName}: input ${row.key} (B${row.row}) is not a number: "${cv.value}"`);
      continue;
    }
    inputs.set(row.key, n);
  }
  return inputs;
}

export function compareFile(file: string, options: CompareOptions = {}): FileReport {
  const { method, sheets } = computeWorkbook(file, options.recalc ?? 'auto');
  const report: FileReport = { file, method, cases: [], rows: [], problems: [] };
  for (const sheet of sheets) {
    if (!isCaseSheet(sheet)) {
      continue;
    }
    const c = parseCase(sheet);
    report.cases.push(c.sheetName);
    report.problems.push(...c.problems.map((p) => `${c.sheetName}: ${p}`));
    const computed = new Map<string, { value?: string; isText: boolean; formula?: string }>();
    for (const row of c.rows.values()) {
      if (row.cell !== undefined) {
        computed.set(row.key, row.cell);
      }
    }
    const inputs = inputsOf(c, computed, report.problems);
    const engine: Map<string, EngineOut> = runEngine(inputs);
    let compared = 0;
    for (const row of c.rows.values()) {
      if (!isOutKey(row.key) || !isFilled(row.cell)) {
        continue;
      }
      compared++;
      const cell = row.cell;
      const base = { sheet: c.sheetName, caseName: c.caseName, key: row.key, label: labelOf(row.key) };
      const rule = roundingFor(row.key);
      const excelRaw = normalise(cell?.value) ?? (cell?.value ?? '');
      const eng = engine.get(row.key);
      const blank = { excelRaw, engineRaw: '', decimals: rule.decimals, excelRounded: '', engineRounded: '', diff: '', strictDiff: '', nearTie: false };
      if (cell?.formula === undefined) {
        report.rows.push({ ...base, ...blank, status: 'NOT_FORMULA', note: 'output cell is a typed value, not a live Excel formula' });
        continue;
      }
      if (eng === undefined) {
        report.rows.push({ ...base, ...blank, status: 'ERROR', note: 'unknown out.* key: the engine has no counterpart' });
        continue;
      }
      if (!eng.ok) {
        report.rows.push({ ...base, ...blank, status: 'ERROR', note: `engine did not compute it: ${eng.reason}` });
        continue;
      }
      if (normalise(cell.value) === undefined || cell.isText) {
        report.rows.push({ ...base, ...blank, engineRaw: eng.value, status: 'ERROR', note: `Excel value is not a number: "${cell.value ?? ''}"` });
        continue;
      }
      const ex = excelRaw;
      const er = roundHalfEven(ex, rule.decimals);
      const gr = roundHalfEven(eng.value, rule.decimals);
      const diff = new HE(gr).minus(er).toFixed();
      const strictDiff = new HE(roundHalfEven(eng.value, STRICT_DECIMALS)).minus(roundHalfEven(ex, STRICT_DECIMALS)).toFixed();
      const tie = nearTie(ex, rule.decimals) || nearTie(eng.value, rule.decimals);
      const failedStrict = options.strict === true && strictDiff !== '0';
      report.rows.push({
        ...base,
        excelRaw: ex,
        engineRaw: eng.value,
        decimals: rule.decimals,
        excelRounded: er,
        engineRounded: gr,
        diff,
        strictDiff,
        nearTie: tie,
        status: diff === '0' && !failedStrict ? 'OK' : 'DIFF',
        note: `${rule.note}${strictDiff !== '0' ? `; strict(${STRICT_DECIMALS}dp) diff ${strictDiff}` : ''}${tie ? '; near a rounding tie' : ''}`,
      });
    }
    if (compared === 0) {
      report.problems.push(`${c.sheetName}: no out.* cell is filled, nothing to compare`);
    }
  }
  if (report.cases.length === 0) {
    report.problems.push(`${file}: no case sheet (A1 = FLX-CASE-V1) found`);
  }
  return report;
}

export function summarise(reports: readonly FileReport[]): { compared: number; ok: number; failed: number; problems: number; pass: boolean } {
  const rows = reports.flatMap((r) => r.rows);
  const ok = rows.filter((r) => r.status === 'OK').length;
  const problems = reports.reduce((n, r) => n + r.problems.length, 0);
  return { compared: rows.length, ok, failed: rows.length - ok, problems, pass: rows.length > 0 && ok === rows.length && problems === 0 };
}

export function renderMarkdown(reports: readonly FileReport[], title = 'Excel cross-check report'): string {
  const s = summarise(reports);
  const lines: string[] = [`# ${title}`, '', `Result: **${s.pass ? 'PASS' : 'FAIL'}** | compared ${s.compared} | equal ${s.ok} | different/error ${s.failed} | problems ${s.problems}`, ''];
  lines.push('Rule: Excel cached double normalised to 12 dp; engine decimal and Excel rounded half-even to the key display step; PASS = equal after rounding.', '');
  for (const r of reports) {
    lines.push(`## ${r.file}`, '', `Values from: ${r.method} | cases: ${r.cases.join(', ') || '(none)'}`, '');
    for (const p of r.problems) {
      lines.push(`- PROBLEM: ${p}`);
    }
    if (r.problems.length > 0) {
      lines.push('');
    }
    lines.push('| case | key | excel (raw) | engine (raw) | dp | excel rounded | engine rounded | diff | status | note |', '| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |');
    for (const x of r.rows) {
      lines.push(`| ${x.sheet} | \`${x.key}\` | ${x.excelRaw} | ${x.engineRaw} | ${x.decimals} | ${x.excelRounded} | ${x.engineRounded} | ${x.diff} | ${x.status} | ${x.note} |`);
    }
    lines.push('');
  }
  return lines.join('\n');
}
