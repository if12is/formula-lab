/** Builds a layout-v1 case sheet from rows whose formulas use {key} placeholders (resolved to absolute B cells). */
import { FIRST_DATA_ROW, MARKER } from './layout.ts';
import type { Cell, SheetSpec } from './xlsx-write.ts';

export type SpecValue = number | string | { formula: string } | null;

export interface SpecRow {
  /** '' makes a section title row. */
  key: string;
  label: string;
  kind?: 'in' | 'out';
  value?: SpecValue;
}

/** `f('={in.a}*{in.b}')` */
export const f = (formula: string): { formula: string } => ({ formula });

export function caseSheet(sheetName: string, caseName: string, rows: readonly SpecRow[], opts: { forTemplate?: boolean } = {}): SheetSpec {
  const rowOf = new Map<string, number>();
  rows.forEach((r, i) => {
    if (r.key !== '') {
      rowOf.set(r.key, FIRST_DATA_ROW + i);
    }
  });
  const resolve = (formula: string): string =>
    formula.replace(/\{([a-z0-9_.]+)\}/g, (_, k: string) => {
      const row = rowOf.get(k);
      if (row === undefined) {
        throw new Error(`formula refers to unknown key ${k}: ${formula}`);
      }
      return `$B$${row}`;
    });
  const sheetRows: (Cell | undefined)[][] = [];
  sheetRows[0] = [{ value: MARKER, style: 'title' }, { value: caseName, style: 'title' }];
  sheetRows[1] = [{ value: 'key', style: 'header' }, { value: 'قيمة / معادلة', style: 'header' }, { value: 'الوصف', style: 'header' }, { value: 'النوع', style: 'header' }];
  rows.forEach((r, i) => {
    const idx = FIRST_DATA_ROW - 1 + i;
    if (r.key === '') {
      sheetRows[idx] = [{ value: r.label, style: 'header' }, { value: null, style: 'header' }, { value: null, style: 'header' }, { value: null, style: 'header' }];
      return;
    }
    const kind = r.kind ?? (r.key.startsWith('out.') ? 'out' : 'in');
    const v = r.value ?? null;
    const value = v !== null && typeof v === 'object' ? { formula: resolve(v.formula) } : v;
    sheetRows[idx] = [
      { value: r.key },
      { value, style: kind === 'in' ? 'input' : 'output' },
      { value: r.label, style: 'note' },
      { value: kind },
    ];
  });
  void opts;
  return { name: sheetName, rows: sheetRows, colWidths: [38, 22, 56, 8], rtl: true };
}
