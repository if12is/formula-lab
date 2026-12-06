/** Obtains computed values for a workbook: cached values if present, else LibreOffice headless, else the fallback evaluator. */
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, join } from 'node:path';
import { evaluateSheet } from './evaluator.ts';
import { readXlsx, type ReadSheet } from './xlsx-read.ts';

export type RecalcMethod = 'cached' | 'libreoffice' | 'fallback-evaluator';
export type RecalcMode = 'auto' | 'libreoffice' | 'fallback';

export interface Computed {
  method: RecalcMethod;
  /** Sheets whose formula cells all carry a `value` (cached or evaluated). */
  sheets: ReadSheet[];
}

export function findSoffice(): string | undefined {
  for (const bin of ['soffice', 'libreoffice']) {
    const r = spawnSync(bin, ['--version'], { encoding: 'utf8', timeout: 60_000 });
    if (r.status === 0) {
      return bin;
    }
  }
  return undefined;
}

function hasUncached(sheets: readonly ReadSheet[]): boolean {
  return sheets.some((s) => [...s.cells.values()].some((c) => c.formula !== undefined && c.value === undefined));
}

/** Merges the formulas of `original` with the values LibreOffice computed (same sheet order/refs). */
function recalcWithLibreOffice(file: string, soffice: string): ReadSheet[] {
  const work = mkdtempSync(join(tmpdir(), 'flx-lo-'));
  try {
    const src = join(work, 'in', basename(file));
    const outDir = join(work, 'out');
    // LibreOffice refuses to overwrite its own input, so convert from a copy in a private directory.
    mkdirSync(join(work, 'in'));
    mkdirSync(outDir);
    writeFileSync(src, readFileSync(file));
    const r = spawnSync(
      soffice,
      ['--headless', '--norestore', `-env:UserInstallation=file://${join(work, 'profile')}`, '--convert-to', 'xlsx:Calc MS Excel 2007 XML', '--outdir', outDir, src],
      { encoding: 'utf8', timeout: 180_000 },
    );
    const produced = join(outDir, basename(file));
    if (r.status !== 0 || !existsSync(produced)) {
      throw new Error(`LibreOffice conversion failed (status ${String(r.status)}): ${r.stderr}${r.stdout}`);
    }
    return readXlsx(readFileSync(produced));
  } finally {
    rmSync(work, { recursive: true, force: true });
  }
}

export function computeWorkbook(file: string, mode: RecalcMode = 'auto'): Computed {
  const original = readXlsx(readFileSync(file));
  if (mode === 'auto' && !hasUncached(original)) {
    return { method: 'cached', sheets: original };
  }
  if (mode !== 'fallback') {
    const soffice = findSoffice();
    if (soffice !== undefined) {
      const recalculated = recalcWithLibreOffice(file, soffice);
      // Keep the ORIGINAL formulas (the file under test); take values from the recalculated copy.
      const merged = original.map((sheet) => {
        const calc = recalculated.find((s) => s.name === sheet.name);
        const cells = new Map(sheet.cells);
        for (const [ref, c] of sheet.cells) {
          if (c.formula !== undefined) {
            const cv = calc?.cells.get(ref);
            cells.set(ref, { ...c, value: cv?.value, isText: cv?.isText ?? false });
          }
        }
        return { name: sheet.name, cells };
      });
      return { method: 'libreoffice', sheets: merged };
    }
    if (mode === 'libreoffice') {
      throw new Error('LibreOffice (soffice) is not available');
    }
  }
  const sheets = original.map((sheet) => {
    const values = evaluateSheet(sheet);
    const cells = new Map(sheet.cells);
    for (const [ref, v] of values) {
      const c = sheet.cells.get(ref);
      if (c !== undefined) {
        cells.set(ref, { ...c, value: v, isText: Number.isNaN(Number(v)) });
      }
    }
    return { name: sheet.name, cells };
  });
  return { method: 'fallback-evaluator', sheets };
}
