/**
 * T-03 Excel cross-check. Run with `pnpm test:crosscheck`.
 *  - pilot: three hand-computed cases, Excel built by an engine-independent generator, compared with @fl/engine
 *  - harness self-tests: a wrong Excel formula MUST be reported, a typed number MUST be rejected, a gap MUST not be zero
 *  - chemist inbox: every .xlsx dropped in chemist-inbox/ is compared too (none yet: A-08 is a human task)
 * Reports are written to $XCHECK_REPORT_DIR (default tests/excel-crosscheck/out).
 */
import { existsSync, mkdirSync, readdirSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { caseSheet } from './src/build-case.ts';
import { compareFile, renderMarkdown, roundHalfEven, summarise, type FileReport } from './src/compare.ts';
import { evaluateSheet } from './src/evaluator.ts';
import { exampleWorkbook, pilotWorkbook, templateWorkbook } from './src/generate.ts';
import { findSoffice, computeWorkbook } from './src/recalc.ts';
import { PILOT_CASES } from './src/pilot-cases.ts';
import { buildXlsx } from './src/xlsx-write.ts';
import { readXlsx } from './src/xlsx-read.ts';
import { readZip, writeZip } from './src/zip.ts';

const here = fileURLToPath(new URL('.', import.meta.url));
const reportDir = resolve(process.env.XCHECK_REPORT_DIR ?? join(here, 'out'));
const work = join(reportDir, 'workbooks');
mkdirSync(work, { recursive: true });

function save(name: string, buf: Buffer): string {
  const p = join(work, name);
  writeFileSync(p, buf);
  return p;
}
function writeReport(name: string, reports: FileReport[]): void {
  writeFileSync(join(reportDir, `${name}.md`), renderMarkdown(reports, `Excel cross-check: ${name}`));
  writeFileSync(join(reportDir, `${name}.json`), `${JSON.stringify({ summary: summarise(reports), reports }, null, 2)}\n`);
}

describe('zip and xlsx plumbing', () => {
  it('zip round-trips arbitrary entries', () => {
    const files = readZip(writeZip([{ name: 'a.txt', data: Buffer.from('hello') }, { name: 'dir/b.bin', data: Buffer.alloc(5000, 7) }]));
    expect(files.get('a.txt')?.toString()).toBe('hello');
    expect(files.get('dir/b.bin')?.length).toBe(5000);
  });

  it('xlsx writer output is read back with formulas and text intact', () => {
    const sheets = readXlsx(buildXlsx([{ name: 'S', rows: [[{ value: 'x & <y>' }, { value: { formula: '=1+2' } }, { value: 4.5 }]] }]));
    expect(sheets[0]?.cells.get('A1')?.value).toBe('x & <y>');
    expect(sheets[0]?.cells.get('B1')?.formula).toBe('1+2');
    expect(sheets[0]?.cells.get('C1')?.value).toBe('4.5');
  });

  it('rounding rule: half-even, once (0.125 -> 0.12, 0.135 -> 0.14, 40.625 -> 40.62)', () => {
    expect([roundHalfEven('0.125', 2), roundHalfEven('0.135', 2), roundHalfEven('40.625', 2), roundHalfEven('12.145', 2)]).toEqual(['0.12', '0.14', '40.62', '12.14']);
  });
});

describe('pilot: Excel (live formulas) vs engine vs hand arithmetic', () => {
  const file = save('pilot.xlsx', pilotWorkbook());
  const report = compareFile(file);
  writeReport('pilot', [report]);

  it('every formula cell of every output is a live Excel formula', () => {
    expect(report.rows.filter((r) => r.status === 'NOT_FORMULA')).toEqual([]);
    const sheets = readXlsx(pilotWorkbook());
    const outs = sheets.flatMap((s) => [...s.cells.values()].filter((c) => c.formula !== undefined));
    expect(outs.length).toBeGreaterThan(40);
  });

  it('difference = 0 after rounding on every compared key, no problems', () => {
    expect(report.problems).toEqual([]);
    expect(report.rows.filter((r) => r.status !== 'OK').map((r) => [r.sheet, r.key, r.excelRounded, r.engineRounded, r.note])).toEqual([]);
    expect(summarise([report]).pass).toBe(true);
    expect(report.rows.length).toBeGreaterThanOrEqual(40);
  });

  it('strict (9 dp) agreement too: the pilot arithmetic is exact, display rounding hides nothing', () => {
    expect(report.rows.filter((r) => r.strictDiff !== '0')).toEqual([]);
  });

  for (const c of PILOT_CASES) {
    it(`${c.sheet}: Excel and engine both equal the hand-computed values`, () => {
      const rows = report.rows.filter((r) => r.sheet === c.sheet);
      const got = Object.fromEntries(rows.map((r) => [r.key, [r.excelRounded, r.engineRounded]]));
      const want = Object.fromEntries(Object.entries(c.expected).map(([k, v]) => [k, [v, v]]));
      expect(got).toEqual(want);
    });
  }

  it('rounding ties are visible (P1 cost/kg 12.145 and P2 ex-VAT 40.625), and resolved half-even on both sides', () => {
    const ties = report.rows.filter((r) => r.nearTie).map((r) => [r.sheet, r.key, r.excelRounded]);
    expect(ties).toEqual(expect.arrayContaining([['P1-lotion-economy', 'out.cost_per_kg', '12.14'], ['P2-margin-on-price', 'out.wf.price_ex_vat', '40.62']]));
  });

  const hasSoffice = findSoffice() !== undefined;
  it.skipIf(!hasSoffice)('LibreOffice recalculation and the fallback evaluator give the same cell values (9 dp)', () => {
    const lo = computeWorkbook(file, 'libreoffice');
    expect(lo.method).toBe('libreoffice');
    const original = readXlsx(pilotWorkbook());
    for (const sheet of original) {
      const fb = evaluateSheet(sheet);
      const loSheet = lo.sheets.find((s) => s.name === sheet.name);
      for (const [ref, v] of fb) {
        const a = roundHalfEven(v, 9);
        const b = roundHalfEven(loSheet?.cells.get(ref)?.value ?? 'NaN', 9);
        expect([sheet.name, ref, a]).toEqual([sheet.name, ref, b]);
      }
    }
  });

  it('works without LibreOffice: fallback evaluator mode passes the same comparison', () => {
    const fb = compareFile(file, { recalc: 'fallback' });
    expect(fb.method).toBe('fallback-evaluator');
    expect(summarise([fb]).pass).toBe(true);
  });
});

describe('harness self-tests (the checker must be able to fail)', () => {
  const p3 = PILOT_CASES[2]!;

  it('a wrong Excel formula (packaging ignores reject %) is reported as a DIFF with the exact difference', () => {
    const rows = p3.rows.map((r) =>
      r.key === 'out.unit.packaging' ? { ...r, value: { formula: '={in.pack.1.price_egp}*{in.pack.1.qty}+{in.pack.2.price_egp}*{in.pack.2.qty}+{in.pack.3.price_egp}*{in.pack.3.qty}' } } : r,
    );
    const file = save('mutant-formula.xlsx', buildXlsx([caseSheet('mutant', 'mutant', rows)]));
    const rep = compareFile(file);
    const bad = rep.rows.filter((r) => r.status === 'DIFF').map((r) => r.key);
    expect(bad).toEqual(expect.arrayContaining(['out.unit.packaging', 'out.unit_cost']));
    expect(rep.rows.find((r) => r.key === 'out.unit.packaging')?.diff).toBe('0.21');
    expect(summarise([rep]).pass).toBe(false);
    writeReport('self-test-mutant', [rep]);
  });

  it('an output typed as a number (not a formula) is rejected', () => {
    const rows = p3.rows.map((r) => (r.key === 'out.unit_cost' ? { ...r, value: 8.19 } : r));
    const rep = compareFile(save('typed-value.xlsx', buildXlsx([caseSheet('typed', 'typed', rows)])));
    expect(rep.rows.find((r) => r.key === 'out.unit_cost')?.status).toBe('NOT_FORMULA');
    expect(summarise([rep]).pass).toBe(false);
  });

  it('a missing input is an ERROR naming the gap, never a silent zero', () => {
    const rows = p3.rows.map((r) => (r.key === 'in.mat.2.price_egp_per_kg' ? { ...r, value: null } : r));
    const rep = compareFile(save('missing-input.xlsx', buildXlsx([caseSheet('gap', 'gap', rows)])));
    const row = rep.rows.find((r) => r.key === 'out.cost_per_kg');
    expect(row?.status).toBe('ERROR');
    expect(row?.note).toContain('price');
    expect(summarise([rep]).pass).toBe(false);
  });

  it('an invalid formula percentage sum is a DIFF/ERROR, not a pass (sum 99)', () => {
    const rows = p3.rows.map((r) => (r.key === 'in.mat.3.pct' ? { ...r, value: -0.75 + 0 } : r));
    const rep = compareFile(save('bad-sum.xlsx', buildXlsx([caseSheet('badsum', 'badsum', rows)])));
    expect(summarise([rep]).pass).toBe(false);
  });

  it('the empty template compares nothing and never reports PASS', () => {
    const rep = compareFile(save('template.xlsx', templateWorkbook()));
    expect(rep.rows).toEqual([]);
    expect(rep.problems.join(' ')).toContain('nothing to compare');
    expect(summarise([rep]).pass).toBe(false);
  });

  it('the shipped example workbook (instructions sheet + pilot) passes', () => {
    const rep = compareFile(save('example.xlsx', exampleWorkbook()));
    expect(summarise([rep]).pass).toBe(true);
  });
});

describe('chemist inbox (A-08, human): every dropped workbook must show difference = 0', () => {
  const inbox = join(here, 'chemist-inbox');
  const files = existsSync(inbox) ? readdirSync(inbox).filter((f) => /\.xlsx$/i.test(f) && !f.startsWith('~$')) : [];
  it.skipIf(files.length === 0)('compares all workbooks in chemist-inbox/', () => {
    const reports = files.map((f) => compareFile(join(inbox, f)));
    writeReport('chemist-inbox', reports);
    expect(reports.flatMap((r) => r.problems)).toEqual([]);
    expect(reports.flatMap((r) => r.rows).filter((r) => r.status !== 'OK').map((r) => [r.sheet, r.key, r.excelRounded, r.engineRounded, r.note])).toEqual([]);
  });
  it(`inbox status: ${files.length} chemist workbook(s)`, () => {
    expect(files.length).toBeGreaterThanOrEqual(0);
  });
});
