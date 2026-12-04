import { describe, expect, it } from 'vitest';
import { checkIfraCompliance, ifraCategoryForFamily, ifraLimitsByCategory, IFRA_REASONS, type IfraCertificate, type IfraInput } from './ifra';
import { fixture } from '../test-fixtures';
import categoriesJson from '../../data/ifra-categories.json';

/* Fictional certificates: oil F-1 limits {4: 20, 5A: 0.5, 9: 1.5}; oil F-2 limits {4: 8}. All TEST inputs. */
const cert = (limits: Record<string, string>): IfraCertificate => ({
  limitsByCategory: Object.fromEntries(Object.entries(limits).map(([k, v]) => [k, fixture(v, '%w/w', 'L4_regulatory_db')])),
});
const input = (over: Partial<IfraInput> = {}): IfraInput => ({
  ifraCategory: '4',
  lines: [
    { materialId: 'F-1', percentWW: '15' },
    { materialId: 'F-2', percentWW: '5' },
    { materialId: 'ETOH', percentWW: '80' },
  ],
  fragrances: [
    { materialId: 'F-1', certificate: cert({ '4': '20', '5A': '0.5', '9': '1.5' }) },
    { materialId: 'F-2', certificate: cert({ '4': '8' }) },
  ],
  ...over,
});

describe('checkIfraCompliance (N-04 / L-09)', () => {
  it('checks each fragrance oil against its own certificate for the product category', () => {
    const r = checkIfraCompliance(input());
    expect(r.results.map((x) => [x.materialId, x.category, x.status])).toEqual([['F-1', '4', 'PASS'], ['F-2', '4', 'PASS']]);
    expect(r.results[0]?.check?.marginPct?.value).toBe('5'); // 20 - 15
    expect(r.results[1]?.check?.marginPct?.value).toBe('3'); // 8 - 5
    expect(r.results[0]?.params).toEqual({ materialId: 'F-1', category: '4', value: '15', limit: '20', margin: '5' });
    expect(r.overall).toBe('PASS');
    expect(r.missing).toEqual([]);
  });

  it('one oil over its own limit fails the whole check even if the other passes', () => {
    const r = checkIfraCompliance(input({ lines: [{ materialId: 'F-1', percentWW: '15' }, { materialId: 'F-2', percentWW: '9' }] }));
    expect(r.results.map((x) => x.status)).toEqual(['PASS', 'FAIL']);
    expect(r.results[1]?.check?.marginPct?.value).toBe('-1');
    expect(r.overall).toBe('FAIL');
  });

  it('limit boundary passes; the same formula in another category uses that category limit (L-09)', () => {
    expect(checkIfraCompliance(input({ lines: [{ materialId: 'F-1', percentWW: '20' }] })).results[0]?.status).toBe('PASS');
    const in5A = checkIfraCompliance(input({ ifraCategory: '5A', fragrances: [input().fragrances[0]!] }));
    expect(in5A.results[0]?.status).toBe('FAIL'); // 15 > 0.5
    expect(in5A.results[0]?.params.limit).toBe('0.5');
    const in9 = checkIfraCompliance(input({ ifraCategory: '9', lines: [{ materialId: 'F-1', percentWW: '1.5' }], fragrances: [input().fragrances[0]!] }));
    expect(in9.results[0]?.status).toBe('PASS');
  });

  it('repeated lines of the same oil add up', () => {
    const r = checkIfraCompliance(input({ lines: [{ materialId: 'F-1', percentWW: '12' }, { materialId: 'F-1', percentWW: '9' }], fragrances: [input().fragrances[0]!] }));
    expect(r.results[0]?.status).toBe('FAIL');
    expect(r.results[0]?.params.value).toBe('21');
  });

  it('missing category, certificate or category limit => UNKNOWN, never PASS', () => {
    const noCat = checkIfraCompliance(input({ ifraCategory: undefined }));
    expect(noCat.overall).toBe('UNKNOWN');
    expect(noCat.results[0]?.missing).toEqual([{ materialId: 'F-1', property: 'ifraCategory', reason: IFRA_REASONS.CATEGORY_MISSING }]);
    expect(noCat.results[0]?.category).toBeNull();

    const noCert = checkIfraCompliance(input({ fragrances: [{ materialId: 'F-1' }, input().fragrances[1]!] }));
    expect(noCert.results.map((x) => x.status)).toEqual(['UNKNOWN', 'PASS']);
    expect(noCert.results[0]?.missing[0]?.reason).toBe(IFRA_REASONS.CERTIFICATE_MISSING);
    expect(noCert.overall).toBe('UNKNOWN');

    const noLimit = checkIfraCompliance(input({ ifraCategory: '12' }));
    expect(noLimit.results.map((x) => x.missing[0]?.reason)).toEqual([IFRA_REASONS.LIMIT_MISSING_FOR_CATEGORY, IFRA_REASONS.LIMIT_MISSING_FOR_CATEGORY]);
    expect(noLimit.overall).toBe('UNKNOWN');
    // prototype keys are not categories
    expect(checkIfraCompliance(input({ ifraCategory: 'toString' })).overall).toBe('UNKNOWN');
  });

  it('known FAIL wins over UNKNOWN for another oil', () => {
    const r = checkIfraCompliance(input({ lines: [{ materialId: 'F-1', percentWW: '25' }, { materialId: 'F-2', percentWW: '5' }], fragrances: [input().fragrances[0]!, { materialId: 'F-2' }] }));
    expect(r.overall).toBe('FAIL');
  });

  it('invalid limit values, unit mismatch and L7 limits are UNKNOWN (via checkIfraLimit)', () => {
    const bad = (limit: ReturnType<typeof fixture>) => checkIfraCompliance(input({ fragrances: [{ materialId: 'F-1', certificate: { limitsByCategory: { '4': limit } } }] })).results[0]!;
    expect(bad(fixture('abc', '%w/w')).status).toBe('UNKNOWN');
    expect(bad(fixture('20', 'g')).status).toBe('UNKNOWN');
    expect(bad({ ...fixture('20', '%w/w'), validFrom: 'x' }).status).toBe('UNKNOWN');
    expect(bad(fixture('20', '%w/w', 'L7_estimate')).missing[0]?.reason).toBe('confidence.l7_requires_signed_override');
    const warned = checkIfraCompliance(input({ policy: { allowConfidenceBelow: 'L3_standard' }, fragrances: [{ materialId: 'F-1', certificate: { limitsByCategory: { '4': fixture('20', '%w/w', 'L6_community') } } }] }));
    expect(warned.warnings).toEqual(['confidence.below_policy:F-1:ifraLimitPct:L6_community']);
    expect(warned.results[0]?.status).toBe('PASS');
  });

  it('a listed fragrance that is not in the formula is NOT_APPLICABLE; an invalid line makes UNKNOWN', () => {
    const r = checkIfraCompliance(input({ lines: [{ materialId: 'F-1', percentWW: '15' }] }));
    expect(r.results.map((x) => x.status)).toEqual(['PASS', 'NOT_APPLICABLE']);
    expect(r.overall).toBe('PASS');
    const bad = checkIfraCompliance(input({ lines: [{ materialId: 'F-1', percentWW: '1,5' }] }));
    expect(bad.overall).toBe('UNKNOWN');
    expect(bad.results[0]?.missing[0]?.reason).toBe(IFRA_REASONS.FORMULA_LINE_INVALID);
  });

  it('no fragrances => PASS with nothing to check', () => {
    expect(checkIfraCompliance(input({ fragrances: [] })).overall).toBe('PASS');
  });
});

describe('ifraCategoryForFamily', () => {
  it('maps through supplied data; unmapped family is undefined (-> UNKNOWN downstream)', () => {
    const mapping = { test_family_a: '4', test_family_b: '9' };
    expect(ifraCategoryForFamily('test_family_a', mapping)).toBe('4');
    expect(ifraCategoryForFamily('unmapped', mapping)).toBeUndefined();
    expect(ifraCategoryForFamily('constructor', mapping)).toBeUndefined();
  });
});

describe('ifraLimitsByCategory (picks the limit the check uses, S-15)', () => {
  const row = (category: string, value: string | null, confidence: 'L1_coa_batch' | 'L2_supplier_tds' | 'L5_reference', validFrom = '2026-01-01') => ({ category, value, unit: '%w/w' as const, sourceId: 'TEST-FIXTURE', confidence, validFrom });

  it('takes the best-confidence limit of a category (L2 1.2 beats L5 0.8) and leaves out a category without a value', () => {
    const limits = ifraLimitsByCategory([row('4', '1.2', 'L2_supplier_tds'), row('4', '0.8', 'L5_reference', '2026-06-01'), row('5A', null, 'L1_coa_batch')]);
    expect(Object.keys(limits)).toEqual(['4']);
    expect(limits['4']).toMatchObject({ value: '1.2', confidence: 'L2_supplier_tds' });
  });

  it('at the same confidence the newer date wins: 0.9 (2026-06-01) over 1.1 (2026-01-01)', () => {
    expect(ifraLimitsByCategory([row('4', '1.1', 'L2_supplier_tds'), row('4', '0.9', 'L2_supplier_tds', '2026-06-01')])['4']?.value).toBe('0.9');
  });
});

/*
 * L-09: the same check for EVERY product category of the imported IFRA guidance (18 codes). Fictional certificate (TEST inputs):
 * the limit of every category is 0.5 % w/w. Hand-computed per category: 0.5 % of the oil in the product passes with margin 0,
 * 0.6 % fails with margin 0.5 - 0.6 = -0.1.
 */
describe('checkIfraCompliance per IFRA category (L-09)', () => {
  const codes = (categoriesJson.categories as Array<{ code: string }>).map((c) => c.code);
  const certAll = cert(Object.fromEntries(codes.map((c) => [c, '0.5'])));
  const oil = (pct: string, category: string) => checkIfraCompliance({ ifraCategory: category, lines: [{ materialId: 'F-1', percentWW: pct }], fragrances: [{ materialId: 'F-1', certificate: certAll }] });

  it('covers the 18 categories of the imported guidance', () => {
    expect(codes).toHaveLength(18);
  });

  it.each(codes)('category %s: 0.5 passes (margin 0) and 0.6 fails (margin -0.1)', (code) => {
    const pass = oil('0.5', code);
    expect([pass.results[0]?.status, pass.results[0]?.category, pass.results[0]?.check?.marginPct?.value]).toEqual(['PASS', code, '0']);
    const fail = oil('0.6', code);
    expect([fail.results[0]?.status, fail.results[0]?.check?.marginPct?.value, fail.overall]).toEqual(['FAIL', '-0.1', 'FAIL']);
  });

  it('only the product category decides: a certificate with 5A = 0.5 and 10A = 3 gives 2 % a FAIL in 5A and a PASS in 10A', () => {
    const twoLimits = { materialId: 'F-1', certificate: cert({ '5A': '0.5', '10A': '3' }) };
    const run = (category: string) => checkIfraCompliance({ ifraCategory: category, lines: [{ materialId: 'F-1', percentWW: '2' }], fragrances: [twoLimits] });
    expect(run('5A').results[0]?.status).toBe('FAIL');
    expect(run('10A').results[0]?.status).toBe('PASS');
    expect(run('10A').results[0]?.check?.marginPct?.value).toBe('1'); // 3 - 2
  });

  it('the spelling of the category does not matter, on the formula or on the certificate: "Cat 5a" meets the limit written "5A"', () => {
    const r = checkIfraCompliance({ ifraCategory: ' Cat 5a ', lines: [{ materialId: 'F-1', percentWW: '0.5' }], fragrances: [{ materialId: 'F-1', certificate: cert({ 'category 5A': '0.5' }) }] });
    expect([r.results[0]?.status, r.results[0]?.category, r.results[0]?.params.category]).toEqual(['PASS', '5A', '5A']);
  });

  it('two certificate entries that spell one category are ambiguous: UNKNOWN, never a pick', () => {
    const r = checkIfraCompliance({ ifraCategory: '5A', lines: [{ materialId: 'F-1', percentWW: '0.1' }], fragrances: [{ materialId: 'F-1', certificate: cert({ '5a': '0.5', '5A': '3' }) }] });
    expect([r.overall, r.results[0]?.status, r.results[0]?.missing[0]?.reason]).toEqual(['UNKNOWN', 'UNKNOWN', IFRA_REASONS.LIMIT_AMBIGUOUS_FOR_CATEGORY]);
  });

  it('limit rows typed "5a" and "5A" are one category for ifraLimitsByCategory: the better source wins (L2 0.4 over L5 0.9)', () => {
    const base = { unit: '%w/w' as const, sourceId: 'TEST-FIXTURE', validFrom: '2026-01-01' };
    const limits = ifraLimitsByCategory([{ ...base, category: '5a', value: '0.9', confidence: 'L5_reference' }, { ...base, category: '5A', value: '0.4', confidence: 'L2_supplier_tds' }]);
    expect(Object.keys(limits)).toEqual(['5A']);
    expect(limits['5A']?.value).toBe('0.4');
  });
});
