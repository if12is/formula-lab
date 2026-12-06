/**
 * Fallback formula evaluator, used ONLY when LibreOffice (soffice) is not available and a workbook has no cached
 * values. It supports the subset the cross-check layout needs: numbers, same-sheet cell refs ($ allowed),
 * + - * / ^, unary minus, %, parentheses, comparisons, and SUM / MIN / MAX / ABS / IF / ROUND / PRODUCT / SUMPRODUCT.
 * Arithmetic is exact decimal (decimal.js), so it is a stricter reference than Excel's IEEE doubles.
 * It does not import anything from @fl/engine.
 */
import Decimal from 'decimal.js';
import type { ReadSheet } from './xlsx-read.ts';

const D = Decimal.clone({ precision: 40, rounding: Decimal.ROUND_HALF_UP });
type V = InstanceType<typeof D> | string | boolean;

type Tok = { t: 'num' | 'ref' | 'id' | 'op' | 'str'; v: string };

function tokenize(src: string): Tok[] {
  const out: Tok[] = [];
  let i = 0;
  while (i < src.length) {
    const ch = src[i] as string;
    if (/\s/.test(ch)) {
      i++;
    } else if (/[0-9.]/.test(ch)) {
      const m = /^(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/.exec(src.slice(i));
      if (m === null) {
        throw new Error(`bad number at ${i} in ${src}`);
      }
      out.push({ t: 'num', v: m[0] });
      i += m[0].length;
    } else if (ch === '"') {
      const end = src.indexOf('"', i + 1);
      out.push({ t: 'str', v: src.slice(i + 1, end) });
      i = end + 1;
    } else if (/[A-Za-z$_]/.test(ch)) {
      const m = /^\$?[A-Za-z]+\$?\d+(?::\$?[A-Za-z]+\$?\d+)?(?![A-Za-z0-9_(])/.exec(src.slice(i));
      if (m !== null) {
        out.push({ t: 'ref', v: m[0].replace(/\$/g, '').toUpperCase() });
        i += m[0].length;
      } else {
        const id = /^[A-Za-z_][A-Za-z0-9_.]*/.exec(src.slice(i));
        if (id === null) {
          throw new Error(`bad token at ${i} in ${src}`);
        }
        out.push({ t: 'id', v: id[0].toUpperCase() });
        i += id[0].length;
      }
    } else {
      const two = src.slice(i, i + 2);
      if (two === '<=' || two === '>=' || two === '<>') {
        out.push({ t: 'op', v: two });
        i += 2;
      } else {
        out.push({ t: 'op', v: ch });
        i++;
      }
    }
  }
  return out;
}

function colToIndex(col: string): number {
  let n = 0;
  for (const c of col) {
    n = n * 26 + (c.charCodeAt(0) - 64);
  }
  return n;
}
function indexToCol(n: number): string {
  let s = '';
  while (n > 0) {
    s = String.fromCharCode(65 + ((n - 1) % 26)) + s;
    n = Math.floor((n - 1) / 26);
  }
  return s;
}

export function evaluateSheet(sheet: ReadSheet): Map<string, string> {
  const cache = new Map<string, V>();
  const stack = new Set<string>();

  const cellValue = (ref: string): V => {
    const hit = cache.get(ref);
    if (hit !== undefined) {
      return hit;
    }
    const cell = sheet.cells.get(ref);
    let v: V;
    if (cell === undefined || (cell.formula === undefined && cell.value === undefined)) {
      v = new D(0);
    } else if (cell.formula !== undefined && cell.formula !== '') {
      if (stack.has(ref)) {
        throw new Error(`circular reference at ${ref}`);
      }
      stack.add(ref);
      v = evalFormula(cell.formula);
      stack.delete(ref);
    } else if (cell.formula !== undefined) {
      throw new Error(`shared formula without text at ${ref}: needs LibreOffice or cached values`);
    } else if (cell.isText) {
      v = cell.value ?? '';
    } else {
      v = new D(cell.value ?? '0');
    }
    cache.set(ref, v);
    return v;
  };

  const rangeValues = (r: string): V[] => {
    const [a, b] = r.split(':') as [string, string];
    const ma = /^([A-Z]+)(\d+)$/.exec(a) as RegExpExecArray;
    const mb = /^([A-Z]+)(\d+)$/.exec(b) as RegExpExecArray;
    const out: V[] = [];
    for (let c = colToIndex(ma[1] as string); c <= colToIndex(mb[1] as string); c++) {
      for (let row = Number(ma[2]); row <= Number(mb[2]); row++) {
        out.push(cellValue(`${indexToCol(c)}${row}`));
      }
    }
    return out;
  };

  const num = (v: V): InstanceType<typeof D> => {
    if (v instanceof D) {
      return v;
    }
    if (typeof v === 'boolean') {
      return new D(v ? 1 : 0);
    }
    throw new Error(`#VALUE: ${String(v)} is not a number`);
  };

  const evalFormula = (src: string): V => {
    const toks = tokenize(src);
    let p = 0;
    const peek = (): Tok | undefined => toks[p];
    const eat = (v?: string): Tok => {
      const t = toks[p++];
      if (t === undefined || (v !== undefined && t.v !== v)) {
        throw new Error(`parse error in "${src}" expecting ${v ?? 'token'}`);
      }
      return t;
    };
    const flat = (args: V[][]): V[] => args.flat();

    const parseCompare = (): V => {
      let l = parseSum();
      for (let t = peek(); t !== undefined && t.t === 'op' && ['=', '<', '>', '<=', '>=', '<>'].includes(t.v); t = peek()) {
        eat();
        const r = parseSum();
        const c = l instanceof D && r instanceof D ? l.cmp(r) : String(l) === String(r) ? 0 : 1;
        l = t.v === '=' ? c === 0 : t.v === '<>' ? c !== 0 : t.v === '<' ? c < 0 : t.v === '>' ? c > 0 : t.v === '<=' ? c <= 0 : c >= 0;
      }
      return l;
    };
    const parseSum = (): V => {
      let l = parseTerm();
      for (let t = peek(); t !== undefined && t.t === 'op' && (t.v === '+' || t.v === '-'); t = peek()) {
        eat();
        const r = parseTerm();
        l = t.v === '+' ? num(l).plus(num(r)) : num(l).minus(num(r));
      }
      return l;
    };
    const parseTerm = (): V => {
      let l = parsePow();
      for (let t = peek(); t !== undefined && t.t === 'op' && (t.v === '*' || t.v === '/'); t = peek()) {
        eat();
        const r = parsePow();
        if (t.v === '/' && num(r).isZero()) {
          throw new Error('#DIV/0!');
        }
        l = t.v === '*' ? num(l).mul(num(r)) : num(l).div(num(r));
      }
      return l;
    };
    const parsePow = (): V => {
      const base = parseUnary();
      if (peek()?.v === '^') {
        eat();
        return num(base).pow(num(parsePow()));
      }
      return base;
    };
    const parseUnary = (): V => {
      if (peek()?.v === '-') {
        eat();
        return num(parseUnary()).neg();
      }
      if (peek()?.v === '+') {
        eat();
        return parseUnary();
      }
      let v = parsePrimary();
      while (peek()?.v === '%') {
        eat();
        v = num(v).div(100);
      }
      return v;
    };
    const parsePrimary = (): V => {
      const t = eat();
      if (t.t === 'num') {
        return new D(t.v);
      }
      if (t.t === 'str') {
        return t.v;
      }
      if (t.t === 'ref') {
        if (t.v.includes(':')) {
          throw new Error(`range ${t.v} outside a function`);
        }
        return cellValue(t.v);
      }
      if (t.t === 'op' && t.v === '(') {
        const v = parseCompare();
        eat(')');
        return v;
      }
      if (t.t === 'id') {
        eat('(');
        const args: V[][] = [];
        if (peek()?.v !== ')') {
          do {
            if (peek()?.v === ',') {
              eat();
            }
            const nx = peek();
            if (nx?.t === 'ref' && nx.v.includes(':')) {
              eat();
              args.push(rangeValues(nx.v));
            } else {
              args.push([parseCompare()]);
            }
          } while (peek()?.v === ',');
        }
        eat(')');
        return callFn(t.v, args);
      }
      throw new Error(`unexpected token ${t.v} in "${src}"`);
    };
    const callFn = (name: string, args: V[][]): V => {
      const nums = (): InstanceType<typeof D>[] => flat(args).filter((v): v is InstanceType<typeof D> => v instanceof D);
      switch (name) {
        case 'SUM':
          return nums().reduce((a, b) => a.plus(b), new D(0));
        case 'PRODUCT':
          return nums().reduce((a, b) => a.mul(b), new D(1));
        case 'MIN':
          return D.min(...nums());
        case 'MAX':
          return D.max(...nums());
        case 'ABS':
          return num(args[0]?.[0] as V).abs();
        case 'IF': {
          const cond = args[0]?.[0];
          return (cond === true || (cond instanceof D && !cond.isZero()) ? args[1]?.[0] : args[2]?.[0]) as V;
        }
        case 'ROUND': {
          const digits = num(args[1]?.[0] as V).toNumber();
          return num(args[0]?.[0] as V).toDecimalPlaces(digits, Decimal.ROUND_HALF_UP);
        }
        case 'SUMPRODUCT': {
          const [a, b] = args as [V[], V[]];
          return a.reduce<InstanceType<typeof D>>((acc, x, i) => acc.plus(num(x).mul(num(b[i] as V))), new D(0));
        }
        default:
          throw new Error(`function ${name} is not supported by the fallback evaluator`);
      }
    };
    const v = parseCompare();
    if (p !== toks.length) {
      throw new Error(`trailing tokens in "${src}"`);
    }
    return v;
  };

  const result = new Map<string, string>();
  for (const [ref, cell] of sheet.cells) {
    if (cell.formula !== undefined) {
      const v = cellValue(ref);
      result.set(ref, v instanceof D ? v.toFixed() : String(v));
    }
  }
  return result;
}
