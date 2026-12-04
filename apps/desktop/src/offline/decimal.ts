/** Canonical text of a plain decimal string (no trailing fractional zeros, no "-0"): the TS twin of App\Support\DecimalNormalizer::normalize. */
const PLAIN = /^-?\d+(\.\d+)?$/;

export function isPlainDecimal(value: string): boolean {
  return PLAIN.test(value);
}

export function normalizeDecimal(value: string): string {
  if (!isPlainDecimal(value)) {
    throw new Error(`Not a plain decimal string: '${value}'`);
  }
  const negative = value.startsWith('-');
  const [intPart, fracPart = ''] = value.replace(/^-/, '').split('.') as [string, string?];
  const int = intPart.replace(/^0+/, '') || '0';
  const frac = fracPart.replace(/0+$/, '');
  const text = frac === '' ? int : `${int}.${frac}`;
  return negative && text !== '0' ? `-${text}` : text;
}
