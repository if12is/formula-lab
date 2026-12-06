/** Minimal .xlsx reader: per sheet, every cell's text/number, formula (if any) and cached value. */
import { readZip } from './zip.ts';

export interface ReadCell {
  ref: string;
  /** Raw formula text without '=' (undefined for a constant cell). */
  formula?: string;
  /** Cached/constant value as written in the file: a number as its decimal text, or a string. */
  value?: string;
  /** true when `value` is text (not a number). */
  isText: boolean;
}

export interface ReadSheet {
  name: string;
  cells: Map<string, ReadCell>;
}

function unesc(s: string): string {
  return s.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&apos;/g, "'").replace(/&#(\d+);/g, (_, n: string) => String.fromCodePoint(Number(n))).replace(/&amp;/g, '&');
}

function textOf(xml: string): string {
  const parts = [...xml.matchAll(/<t(?:\s[^>]*)?>([\s\S]*?)<\/t>/g)].map((m) => unesc(m[1] ?? ''));
  return parts.join('');
}

export function readXlsx(buf: Buffer): ReadSheet[] {
  const files = readZip(buf);
  const get = (name: string): string => {
    const f = files.get(name);
    if (f === undefined) {
      throw new Error(`missing part ${name} in xlsx`);
    }
    return f.toString('utf8');
  };
  const shared: string[] = [];
  if (files.has('xl/sharedStrings.xml')) {
    for (const m of get('xl/sharedStrings.xml').matchAll(/<si>([\s\S]*?)<\/si>/g)) {
      shared.push(textOf(m[1] ?? ''));
    }
  }
  const rels = new Map<string, string>();
  for (const m of get('xl/_rels/workbook.xml.rels').matchAll(/<Relationship\b([^>]*)\/?>/g)) {
    const attrs = m[1] ?? '';
    const id = /Id="([^"]*)"/.exec(attrs)?.[1];
    const target = /Target="([^"]*)"/.exec(attrs)?.[1];
    if (id !== undefined && target !== undefined) {
      rels.set(id, target.startsWith('/') ? target.slice(1) : `xl/${target}`);
    }
  }
  const sheets: ReadSheet[] = [];
  for (const m of get('xl/workbook.xml').matchAll(/<sheet\b([^>]*)\/?>/g)) {
    const attrs = m[1] ?? '';
    const name = unesc(/name="([^"]*)"/.exec(attrs)?.[1] ?? '');
    const rid = /r:id="([^"]*)"/.exec(attrs)?.[1] ?? '';
    const path = rels.get(rid);
    if (path === undefined) {
      continue;
    }
    const xml = get(path);
    const cells = new Map<string, ReadCell>();
    for (const cm of xml.matchAll(/<c\b([^>]*?)(?:\/>|>([\s\S]*?)<\/c>)/g)) {
      const attrs2 = cm[1] ?? '';
      const body = cm[2] ?? '';
      const ref = /\br="([A-Z]+\d+)"/.exec(attrs2)?.[1];
      if (ref === undefined) {
        continue;
      }
      const t = /\bt="([^"]*)"/.exec(attrs2)?.[1] ?? 'n';
      const fm = /<f\b[^>]*?(?:\/>|>([\s\S]*?)<\/f>)/.exec(body);
      const formula = fm === null ? undefined : unesc(fm[1] ?? '');
      const vm = /<v>([\s\S]*?)<\/v>/.exec(body);
      let value: string | undefined;
      let isText = false;
      if (t === 's' && vm !== null) {
        value = shared[Number(vm[1])] ?? '';
        isText = true;
      } else if (t === 'inlineStr') {
        value = textOf(/<is>([\s\S]*?)<\/is>/.exec(body)?.[1] ?? '');
        isText = true;
      } else if (t === 'str' && vm !== null) {
        value = unesc(vm[1] ?? '');
        isText = true;
      } else if (t === 'e' && vm !== null) {
        value = unesc(vm[1] ?? '');
        isText = true;
      } else if (vm !== null) {
        value = (vm[1] ?? '').trim();
      }
      cells.set(ref, { ref, formula, value, isText });
    }
    sheets.push({ name, cells });
  }
  return sheets;
}
