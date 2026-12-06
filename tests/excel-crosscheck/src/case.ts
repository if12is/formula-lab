/** Reads one case sheet (layout v1) into keyed rows. */
import Decimal from 'decimal.js';
import { FIRST_DATA_ROW, MARKER, NORMALISE_DECIMALS } from './layout.ts';
import type { ReadCell, ReadSheet } from './xlsx-read.ts';

export interface CaseRow {
  key: string;
  row: number;
  cell: ReadCell | undefined;
}

export interface CaseData {
  sheetName: string;
  caseName: string;
  rows: Map<string, CaseRow>;
  problems: string[];
}

export function isCaseSheet(sheet: ReadSheet): boolean {
  return sheet.cells.get('A1')?.value === MARKER;
}

export function parseCase(sheet: ReadSheet): CaseData {
  const rows = new Map<string, CaseRow>();
  const problems: string[] = [];
  for (let r = FIRST_DATA_ROW; r < 2000; r++) {
    const keyCell = sheet.cells.get(`A${r}`);
    const key = keyCell?.value?.trim();
    if (key === undefined || key === '') {
      continue;
    }
    if (!/^(in|out)\.[a-z0-9_.]+$/.test(key)) {
      continue; // free text / section titles are allowed
    }
    if (rows.has(key)) {
      problems.push(`duplicate key ${key} (row ${r})`);
      continue;
    }
    rows.set(key, { key, row: r, cell: sheet.cells.get(`B${r}`) });
  }
  return { sheetName: sheet.name, caseName: sheet.cells.get('B1')?.value ?? sheet.name, rows, problems };
}

/** A filled cell: has a value (constant or computed) or a formula. */
export function isFilled(c: ReadCell | undefined): boolean {
  return c !== undefined && ((c.value !== undefined && c.value !== '') || c.formula !== undefined);
}

/**
 * Normalises an Excel number (an IEEE double printed with up to 17 significant digits) to NORMALISE_DECIMALS
 * decimals, ROUND_HALF_EVEN, as a plain decimal string without trailing zeros. Returns undefined for text.
 */
export function normalise(text: string | undefined): string | undefined {
  if (text === undefined || text.trim() === '') {
    return undefined;
  }
  try {
    const D = Decimal.clone({ rounding: Decimal.ROUND_HALF_EVEN });
    return new D(text.trim()).toDecimalPlaces(NORMALISE_DECIMALS).toFixed();
  } catch {
    return undefined;
  }
}
