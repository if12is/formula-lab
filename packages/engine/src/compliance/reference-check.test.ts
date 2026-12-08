import { describe, expect, it } from 'vitest';
import { normalizeIfraCategory } from './ifra-category';
import { evaluateReferenceCompliance, referenceCandidateCas, type ReferenceCheckInput, type ReferenceReport } from './reference-check';
import {
  buildReferenceRules,
  REFERENCE_REASONS,
  type BasisDecision,
  type CosingRow,
  type IfraLimitCell,
  type IfraRow,
  type ReferenceOptions,
} from './reference-rules';
import { COMPOSITION_REASONS, type FormulaComposition } from './composition';
import { comp, formula, lines, materials } from './test-fixtures';

/*
 * TEST INPUTS ONLY: fictional substances (CAS "TEST-000x"), fictional limits. The shipped data is the imported tables, never this.
 * Formula (test-fixtures): M-A 5%, M-B 10%, M-C 85%.
 *   TEST-0001 = 5 x 10/100 + 10 x 2/100 = 0.5 + 0.2 = 0.7
 *   TEST-0003 = 10 x 98/100 = 9.8        TEST-0002 = 5 x 90/100 + 85 = 89.5
 */
const WW: BasisDecision = { basis: 'w/w', reference: 'TEST owner decision' };
const FROM = { documentVersion: 'TEST v1', sourceUrl: 'https://example.test/ref', retrievedAt: '2026-12-04', confidence: 'L4_regulatory_db' } as const;

const cosing = (over: Partial<CosingRow> & { annex: CosingRow['annex']; refNumber: string }): CosingRow => ({
  entryKey: `${over.refNumber}:key`,
  chemicalName: 'Test substance',
  inciName: null,
  casNumbers: ['TEST-0001'],
  productType: null,
  maxConcentrationRaw: null,
  maxPercent: null,
  other: null,
  conditions: null,
  ...FROM,
  ...over,
});

const cell = (category: string, kind: IfraLimitCell['kind'], limitPercent: string | null = null, rawText: string | null = null): IfraLimitCell => ({
  category,
  kind,
  limitPercent,
  rawText,
});

const ifra = (over: Partial<IfraRow> & { standardKey: string }): IfraRow => ({
  name: 'Test ifra substance',
  casNumbers: ['TEST-0001'],
  types: ['restriction'],
  amendment: 51,
  prohibitionNotes: null,
  restrictionNotes: null,
  limits: [],
  ...FROM,
  ...over,
});

const CATEGORIES = ['4', '5A', '10A'];
const OPTIONS: Omit<ReferenceOptions, 'productType'> = { cosingApplies: true, cosingPercentBasis: WW, ifraPercentBasis: { basis: 'w/w', reference: 'TEST guidance 1.3' } };

const run = (rows: { cosing?: CosingRow[]; ifra?: IfraRow[] }, over: Partial<ReferenceCheckInput> = {}): ReferenceReport => {
  const r = evaluateReferenceCompliance({
    formula: formula(),
    rows: { cosing: rows.cosing ?? [], ifra: rows.ifra ?? [] },
    productType: 'test_product',
    ifraCategories: CATEGORIES,
    options: OPTIONS,
    ...over,
  });
  if (!r.ok) {
    throw new Error(JSON.stringify(r.missing));
  }
  return r.value;
};
const only = (report: ReferenceReport) => {
  expect(report.verdicts).toHaveLength(1);
  return report.verdicts[0]!;
};

describe('Annex II prohibited -> forbidden', () => {
  it('FAILs a prohibited substance that is in the formula (0.7 % > 0)', () => {
    const r = run({ cosing: [cosing({ annex: 'II', refNumber: '12', chemicalName: 'Fictional banned' })] });
    const v = only(r);
    expect(v.status).toBe('FAIL');
    expect(v.kind).toBe('cosing_prohibited');
    expect(v.value?.value).toBe('0.7');
    expect(v.limit).toBeNull();
    expect(v.provenance).toMatchObject({ annex: 'II', refNumber: '12', documentVersion: 'TEST v1', confidence: 'L4_regulatory_db', basis: null });
    expect(r.overall).toBe('FAIL');
  });

  it('gives no verdict for a prohibited substance that is not in the formula, and the overall is PASS (complete compositions)', () => {
    const r = run({ cosing: [cosing({ annex: 'II', refNumber: '13', casNumbers: ['TEST-0099'] })] });
    expect(r.verdicts).toEqual([]);
    expect(r.overall).toBe('PASS');
    expect(r.missing).toEqual([]);
  });

  it('makes one rule per CAS of an entry; only the CAS in the formula gets a verdict', () => {
    const r = run({ cosing: [cosing({ annex: 'II', refNumber: '14', casNumbers: ['TEST-0099', 'TEST-0003'] })] });
    const v = only(r);
    expect(v.cas).toEqual(['TEST-0003']);
    expect(v.value?.value).toBe('9.8');
    expect(v.id).toBe('cosing-II-14-TEST-0003');
  });

  it('does not turn an entry without CAS or a "Moved or deleted" entry into a rule (gap / retired, counted)', () => {
    const rows = { cosing: [cosing({ annex: 'II', refNumber: '15', casNumbers: [] }), cosing({ annex: 'II', refNumber: '16', chemicalName: 'Moved or deleted' }), cosing({ annex: 'II', refNumber: '17', casNumbers: ['TEST-0005'] })], ifra: [] };
    const b = buildReferenceRules(rows, { ...OPTIONS, productType: 'test_product' });
    expect(b.rules.map((x) => x.id)).toEqual(['cosing-II-17-TEST-0005']);
    expect(b.gaps.map((g) => g.reason)).toEqual([REFERENCE_REASONS.NO_IDENTIFIER]);
    expect(b.tally).toEqual([{ dataset: 'cosing', group: 'II', rows: 3, enforceable: 1, noRestriction: 0, retired: 1, cannotEvaluate: { 'reference.no_cas_identifier': 1 } }]);
    expect(b.substances).toEqual([
      { dataset: 'cosing', enforceable: 1, cannotEvaluateOnly: 0 },
      { dataset: 'ifra', enforceable: 0, cannotEvaluateOnly: 0 },
    ]);
  });
});

describe('Annex III restricted: limit as stored, compared only with a known basis', () => {
  it.each([
    ['1', 'PASS', '0.3'],
    ['0.7', 'PASS', '0'],
    ['0.5', 'FAIL', '-0.2'],
  ] as const)('0.7 %% <= %s %% => %s (margin %s)', (limit, status, margin) => {
    const r = run({ cosing: [cosing({ annex: 'III', refNumber: '3', maxPercent: limit, maxConcentrationRaw: `${limit} %` })] });
    const v = only(r);
    expect(v.status).toBe(status);
    expect(v.value?.value).toBe('0.7');
    expect(v.margin?.value).toBe(margin);
    expect(v.limit).toBe(limit);
    expect(v.provenance).toMatchObject({ annex: 'III', refNumber: '3', basis: 'w/w', basisReference: 'TEST owner decision', rawLimit: `${limit} %` });
    expect(v.limitTraced?.trace).toMatchObject({ sourceId: 'cosing-annex-iii', confidence: 'L4_regulatory_db' });
  });

  it('an owner-decided basis is carried into the provenance as unverified, with who and when (hand-computed: 0.7 <= 1 PASS, margin 0.3)', () => {
    const owner: BasisDecision = { basis: 'w/w', reference: 'TEST owner decision', origin: 'owner_decision', decidedAt: '2026-12-07', decidedBy: 'owner', verified: false };
    const r = run({ cosing: [cosing({ annex: 'III', refNumber: '3', maxPercent: '1', maxConcentrationRaw: '1 %' })] }, { options: { ...OPTIONS, cosingPercentBasis: owner } });
    const v = only(r);
    expect(v.status).toBe('PASS');
    expect(v.margin?.value).toBe('0.3');
    expect(v.provenance).toMatchObject({ basis: 'w/w', basisOrigin: 'owner_decision', basisDecidedAt: '2026-12-07', basisDecidedBy: 'owner', basisVerified: false });
  });

  it('a basis with no origin stated counts as source text (verified); an Annex II prohibition carries no basis at all', () => {
    const v = only(run({ cosing: [cosing({ annex: 'III', refNumber: '3', maxPercent: '1', maxConcentrationRaw: '1 %' })] }));
    expect(v.provenance).toMatchObject({ basisOrigin: 'source_text', basisVerified: true, basisDecidedAt: null });
    const p = only(run({ cosing: [cosing({ annex: 'II', refNumber: '12' })] }));
    expect(p.provenance).toMatchObject({ basis: null, basisOrigin: null, basisVerified: null });
  });

  it('with the basis undecided the limit is NOT compared: UNKNOWN "basis unknown", the value is still shown, never PASS', () => {
    const r = run({ cosing: [cosing({ annex: 'III', refNumber: '4', maxPercent: '1', maxConcentrationRaw: '1 %' })] }, { options: { ...OPTIONS, cosingPercentBasis: null } });
    const v = only(r);
    expect(v.status).toBe('UNKNOWN');
    expect(v.cannotEvaluate).toBe(REFERENCE_REASONS.BASIS_UNKNOWN);
    expect(v.value?.value).toBe('0.7');
    expect(v.limit).toBe('1 %');
    expect(v.margin).toBeUndefined();
    expect(r.overall).toBe('UNKNOWN');
    expect(r.missing).toContainEqual({ property: 'referenceLimit', reason: REFERENCE_REASONS.BASIS_UNKNOWN });
  });

  it('a limit that only applies to a product type / function text has no mapping to our families: gap, even with the basis decided', () => {
    const r = run({ cosing: [cosing({ annex: 'III', refNumber: '5', maxPercent: '5', maxConcentrationRaw: '5%', productType: 'Hair products' })] });
    const v = only(r);
    expect(v.cannotEvaluate).toBe(REFERENCE_REASONS.PRODUCT_SCOPE_UNMAPPED);
    expect(v.status).toBe('UNKNOWN');
    expect(v.provenance.productTypeText).toBe('Hair products');
  });

  it('keeps the conditions and other text as stored on the verdict', () => {
    const r = run({ cosing: [cosing({ annex: 'III', refNumber: '6', maxPercent: '1', maxConcentrationRaw: '1 %', other: 'Not to be used in aerosol dispensers', conditions: 'Contains X' })] });
    expect(only(r).provenance).toMatchObject({ other: 'Not to be used in aerosol dispensers', conditions: 'Contains X' });
  });

  it('skips CosIng entirely for a family that is not a cosmetic (cosingApplies=false)', () => {
    const r = run({ cosing: [cosing({ annex: 'II', refNumber: '1' })] }, { options: { ...OPTIONS, cosingApplies: false } });
    expect(r.verdicts).toEqual([]);
  });
});

describe('Annex V preservatives and Annex VI UV filters', () => {
  it('Annex V: 9.8 % TEST-0003 against 0.5 % => FAIL, margin -9.3, kind preservative', () => {
    const r = run({ cosing: [cosing({ annex: 'V', refNumber: '11', casNumbers: ['TEST-0003'], maxPercent: '0.5', maxConcentrationRaw: '0.5%' })] });
    const v = only(r);
    expect(v.status).toBe('FAIL');
    expect(v.kind).toBe('cosing_preservative');
    expect(v.margin?.value).toBe('-9.3');
  });

  it.each([
    ['2% (acid)', REFERENCE_REASONS.BASIS_QUALIFIED],
    ['0,15 % calculated as F.', REFERENCE_REASONS.BASIS_QUALIFIED],
    ['(a) 1% (b) 2%', REFERENCE_REASONS.LIMIT_CONDITIONAL],
    ['As from 3 September 2017: 0,5 %', REFERENCE_REASONS.LIMIT_CONDITIONAL],
    ['', REFERENCE_REASONS.NO_LIMIT_STATED],
  ] as const)('limit text %j with no plain number => cannot evaluate (%s)', (raw, reason) => {
    const r = run({ cosing: [cosing({ annex: 'V', refNumber: '12', maxConcentrationRaw: raw === '' ? null : raw })] });
    const v = only(r);
    expect(v.cannotEvaluate).toBe(reason);
    expect(v.status).toBe('UNKNOWN');
  });

  it('an entry listing several CAS numbers shares one limit: sum(c_i / limit) <= 1 (0.7/10 + 9.8/10 = 1.05 => FAIL)', () => {
    const r = run({ cosing: [cosing({ annex: 'V', refNumber: '20', casNumbers: ['TEST-0001', 'TEST-0003'], maxPercent: '10', maxConcentrationRaw: '10 %' })] });
    expect(r.verdicts).toHaveLength(2);
    expect(r.verdicts.every((v) => v.status === 'FAIL')).toBe(true);
    expect(r.verdicts.map((v) => v.group)).toEqual([{ id: 'cosing-V-20', sumRatio: '1.05' }, { id: 'cosing-V-20', sumRatio: '1.05' }]);
    expect(r.verdicts[0]!.provenance.groupReading).toBe('cas_list_summed');
  });

  it('the same group passes with limit 20 (0.7/20 + 9.8/20 = 0.525)', () => {
    const r = run({ cosing: [cosing({ annex: 'V', refNumber: '21', casNumbers: ['TEST-0001', 'TEST-0003'], maxPercent: '20', maxConcentrationRaw: '20 %' })] });
    expect(r.verdicts.map((v) => v.status)).toEqual(['PASS', 'PASS']);
    expect(r.verdicts[0]!.group?.sumRatio).toBe('0.525');
    expect(r.overall).toBe('PASS');
  });

  it.each([
    ['1', 'PASS', '0.3'],
    ['0.6', 'FAIL', '-0.1'],
    ['0.7', 'PASS', '0'],
  ] as const)('Annex VI UV filter 0.7 %% <= %s %% => %s', (limit, status, margin) => {
    const r = run({ cosing: [cosing({ annex: 'VI', refNumber: '2', maxPercent: limit, maxConcentrationRaw: `${limit}%` })] });
    const v = only(r);
    expect(v.kind).toBe('cosing_uv_filter');
    expect(v.status).toBe(status);
    expect(v.margin?.value).toBe(margin);
  });
});

describe('IFRA limit per substance x category', () => {
  const standard = (limits: IfraLimitCell[], over: Partial<IfraRow> = {}) => ifra({ standardKey: 'IFRA_STD_900', limits, ...over });

  it.each([
    ['4', '1', 'PASS', '0.3'],
    ['4', '0.5', 'FAIL', '-0.2'],
    ['5A', '0.7', 'PASS', '0'],
  ] as const)('formula category %s, 0.7 %% <= %s %% => %s', (category, limit, status, margin) => {
    const r = run({ ifra: [standard([cell(category, 'limit', limit, limit)])] }, { ifraCategory: category });
    const v = only(r);
    expect(v.status).toBe(status);
    expect(v.margin?.value).toBe(margin);
    expect(v.kind).toBe('ifra_limit');
    expect(v.provenance).toMatchObject({ standardKey: 'IFRA_STD_900', amendment: 51, ifraCategory: category, confidence: 'L4_regulatory_db', basisReference: 'TEST guidance 1.3' });
  });

  it('uses only the cell of the formula category (the spelling "Cat 5a" is normalised, nothing else)', () => {
    const r = run({ ifra: [standard([cell('4', 'limit', '0.1'), cell('5A', 'limit', '2')])] }, { ifraCategory: 'Cat 5a' });
    expect(only(r).limit).toBe('2');
    expect(normalizeIfraCategory(' category 10a ')).toBe('10A');
    expect(normalizeIfraCategory('   ')).toBeNull();
  });

  it('no category on the formula => one UNKNOWN per standard, never a pass', () => {
    const r = run({ ifra: [standard([cell('4', 'limit', '1'), cell('5A', 'limit', '2')])] });
    const v = only(r);
    expect(v.status).toBe('UNKNOWN');
    expect(v.cannotEvaluate).toBe(REFERENCE_REASONS.IFRA_CATEGORY_MISSING);
    expect(r.overall).toBe('UNKNOWN');
  });

  it('a category the imported table does not list => UNKNOWN "unrecognised"', () => {
    const r = run({ ifra: [standard([cell('4', 'limit', '1')])] }, { ifraCategory: 'Z9' });
    expect(only(r).cannotEvaluate).toBe(REFERENCE_REASONS.IFRA_CATEGORY_UNRECOGNISED);
  });

  it.each([
    ['see_notebox', 'See Notebox', REFERENCE_REASONS.IFRA_SEE_NOTEBOX],
    ['qualified', '0.0015 (5-MOP)', REFERENCE_REASONS.IFRA_QUALIFIED],
    ['not_stated', null, REFERENCE_REASONS.IFRA_NOT_STATED],
  ] as const)('a %s cell is not a number: cannot evaluate', (kind, raw, reason) => {
    const r = run({ ifra: [standard([cell('4', kind, null, raw)])] }, { ifraCategory: '4' });
    const v = only(r);
    expect(v.cannotEvaluate).toBe(reason);
    expect(v.provenance.rawLimit).toBe(raw);
  });

  it('"No restriction" is no rule and no verdict, but it is counted', () => {
    const rows = { cosing: [], ifra: [standard([cell('4', 'no_restriction', null, 'No restriction')])] };
    const r = run(rows, { ifraCategory: '4' });
    expect(r.verdicts).toEqual([]);
    const b = buildReferenceRules(rows, { ...OPTIONS, productType: 'test_product' });
    expect(b.tally).toEqual([{ dataset: 'ifra', group: 'limits', rows: 1, enforceable: 0, noRestriction: 1, retired: 0, cannotEvaluate: {} }]);
  });

  it('the IFRA source states the basis; with none given nothing is compared (basis unknown)', () => {
    const r = run({ ifra: [standard([cell('4', 'limit', '1')])] }, { ifraCategory: '4', options: { ...OPTIONS, ifraPercentBasis: null } });
    expect(only(r).cannotEvaluate).toBe(REFERENCE_REASONS.BASIS_UNKNOWN);
  });

  it('a standard with several CAS numbers is one group per category (0.7 + 9.8 = 10.5 > 10)', () => {
    const r = run({ ifra: [standard([cell('4', 'limit', '10')], { casNumbers: ['TEST-0001', 'TEST-0003'] })] }, { ifraCategory: '4' });
    expect(r.verdicts.map((v) => v.status)).toEqual(['FAIL', 'FAIL']);
    expect(r.verdicts[0]!.group).toEqual({ id: 'ifra-IFRA_STD_900-4', sumRatio: '1.05' });
  });

  it('a "prohibited" cell is forbidden for that category only', () => {
    const rows = { ifra: [standard([cell('4', 'prohibited', null, '0.0 (Prohibited)'), cell('5A', 'limit', '5')])] };
    expect(only(run(rows, { ifraCategory: '4' })).status).toBe('FAIL');
    expect(only(run(rows, { ifraCategory: '5A' })).status).toBe('PASS');
  });
});

describe('IFRA prohibition standards', () => {
  it('a prohibition-only standard FAILs whatever the category (even with none given)', () => {
    const r = run({ ifra: [ifra({ standardKey: 'IFRA_STD_901', types: ['prohibition'], prohibitionNotes: 'Banned as a fragrance ingredient' })] });
    const v = only(r);
    expect(v.status).toBe('FAIL');
    expect(v.kind).toBe('ifra_prohibition');
    expect(v.provenance.notes).toBe('Banned as a fragrance ingredient');
  });

  it('prohibition + specification (no restriction table) is also a ban', () => {
    expect(only(run({ ifra: [ifra({ standardKey: 'IFRA_STD_902', types: ['prohibition', 'specification'] })] }, { ifraCategory: '4' })).status).toBe('FAIL');
  });

  it('a specification-only standard is not a concentration limit: cannot evaluate when its CAS is present', () => {
    const r = run({ ifra: [ifra({ standardKey: 'IFRA_STD_903', types: ['specification'] })] }, { ifraCategory: '4' });
    expect(only(r).cannotEvaluate).toBe(REFERENCE_REASONS.IFRA_SPECIFICATION_ONLY);
  });
});

describe('missing data is never a pass', () => {
  const ban = [cosing({ annex: 'II', refNumber: '30', casNumbers: ['TEST-0099'] })];

  it('a material with no composition leaves the overall UNKNOWN and names the material in missing[]', () => {
    const f: FormulaComposition = { lines: lines(), materials: materials().map((m) => (m.materialId === 'M-C' ? { materialId: 'M-C' } : m)) };
    const r = run({ cosing: ban }, { formula: f });
    expect(r.overall).toBe('UNKNOWN');
    expect(r.missing).toEqual([{ materialId: 'M-C', property: 'composition', reason: COMPOSITION_REASONS.MISSING }]);
  });

  it('a prohibited substance already known to be in the formula is still a FAIL when another material is unknown', () => {
    const f: FormulaComposition = { lines: lines(), materials: materials().map((m) => (m.materialId === 'M-C' ? { materialId: 'M-C' } : m)) };
    const r = run({ cosing: [cosing({ annex: 'II', refNumber: '31' })] }, { formula: f });
    expect(r.overall).toBe('FAIL');
    expect(only(r).valueComplete).toBe(false);
  });

  it('an incomplete composition (the listed part is not the whole material) cannot rule listed substances out', () => {
    const f: FormulaComposition = { lines: lines(), materials: materials().map((m) => (m.materialId === 'M-C' ? { materialId: 'M-C', composition: comp([{ cas: 'TEST-0002', pctWW: '60' }], { complete: false }) } : m)) };
    const r = run({ cosing: ban }, { formula: f });
    expect(r.overall).toBe('UNKNOWN');
    expect(r.missing).toEqual([{ materialId: 'M-C', property: 'composition', reason: COMPOSITION_REASONS.INCOMPLETE }]);
  });

  it('a component without a CAS number cannot be screened by CAS: ambiguous gap', () => {
    const f: FormulaComposition = { lines: lines(), materials: materials().map((m) => (m.materialId === 'M-C' ? { materialId: 'M-C', composition: comp([{ inci: 'AQUA', pctWW: '100' }]) } : m)) };
    const r = run({ cosing: ban }, { formula: f });
    expect(r.overall).toBe('UNKNOWN');
    expect(r.missing[0]).toMatchObject({ materialId: 'M-C', reason: COMPOSITION_REASONS.AMBIGUOUS });
  });

  it('an invalid formula line gives missing, no report', () => {
    const r = evaluateReferenceCompliance({ formula: { lines: [{ materialId: 'M-A', percentWW: 'abc' }], materials: materials() }, rows: { cosing: ban, ifra: [] }, productType: 't', ifraCategories: [], options: OPTIONS });
    expect(r.ok).toBe(false);
  });
});

describe('candidates, coverage and determinism', () => {
  it('lists the CAS numbers of the formula materials (sorted) to ask the reference tables about', () => {
    expect(referenceCandidateCas(formula())).toEqual(['TEST-0001', 'TEST-0002', 'TEST-0003']);
  });

  it('does not list CAS of a material that cannot be used (no composition)', () => {
    const f: FormulaComposition = { lines: lines(), materials: materials().filter((m) => m.materialId !== 'M-B') };
    expect(referenceCandidateCas(f)).toEqual(['TEST-0001', 'TEST-0002']);
  });

  it('counts enforceable rows and the reasons the rest cannot be evaluated (hand-counted)', () => {
    const rows = {
      cosing: [
        cosing({ annex: 'II', refNumber: '1', casNumbers: ['A-1', 'A-2'] }),
        cosing({ annex: 'III', refNumber: '1', casNumbers: ['B-1'], maxPercent: '1', maxConcentrationRaw: '1 %' }),
        cosing({ annex: 'III', refNumber: '2', casNumbers: ['B-2'], maxPercent: '2', maxConcentrationRaw: '2 %', productType: 'Hair products' }),
        cosing({ annex: 'III', refNumber: '3', casNumbers: ['B-3'], maxConcentrationRaw: '(a) 1% (b) 2%' }),
        cosing({ annex: 'V', refNumber: '1', casNumbers: ['C-1'], maxConcentrationRaw: '2% (acid)' }),
      ],
      ifra: [
        ifra({ standardKey: 'S1', casNumbers: ['D-1'], limits: [cell('4', 'limit', '1'), cell('5A', 'limit', '2'), cell('10A', 'no_restriction'), cell('12', 'see_notebox')] }),
        ifra({ standardKey: 'S2', casNumbers: ['E-1'], types: ['prohibition'] }),
      ],
    };
    const withBasis = buildReferenceRules(rows, { ...OPTIONS, productType: 'p' });
    const g = (dataset: string, group: string) => withBasis.tally.find((t) => t.dataset === dataset && t.group === group)!;
    expect(g('cosing', 'II')).toMatchObject({ rows: 1, enforceable: 1 });
    expect(g('cosing', 'III')).toMatchObject({ rows: 3, enforceable: 1, cannotEvaluate: { 'reference.product_scope_unmapped': 1, 'reference.limit_conditional': 1 } });
    expect(g('cosing', 'V')).toMatchObject({ rows: 1, enforceable: 0, cannotEvaluate: { 'reference.basis_qualified': 1 } });
    expect(g('ifra', 'limits')).toMatchObject({ rows: 4, enforceable: 2, noRestriction: 1, cannotEvaluate: { 'reference.ifra_see_notebox': 1 } });
    expect(g('ifra', 'standards')).toMatchObject({ rows: 1, enforceable: 1 });
    // Distinct CAS: cosing enforceable A-1, A-2, B-1 = 3; gap-only B-2, B-3, C-1 = 3. ifra enforceable D-1, E-1 = 2.
    expect(withBasis.substances).toEqual([
      { dataset: 'cosing', enforceable: 3, cannotEvaluateOnly: 3 },
      { dataset: 'ifra', enforceable: 2, cannotEvaluateOnly: 0 },
    ]);
    // Rules: II 2 CAS + III 1 + IFRA limits 2 + prohibition 1 = 6.
    expect(withBasis.rules).toHaveLength(6);

    const undecided = buildReferenceRules(rows, { ...OPTIONS, cosingPercentBasis: null, productType: 'p' });
    expect(undecided.tally.find((t) => t.dataset === 'cosing' && t.group === 'III')).toMatchObject({ enforceable: 0, cannotEvaluate: { 'reference.basis_unknown': 1, 'reference.product_scope_unmapped': 1, 'reference.limit_conditional': 1 } });
  });

  it('is deterministic: the same input gives the same JSON', () => {
    const rows = { cosing: [cosing({ annex: 'V', refNumber: '20', casNumbers: ['TEST-0001', 'TEST-0003'], maxPercent: '10', maxConcentrationRaw: '10 %' })] };
    expect(JSON.stringify(run(rows))).toBe(JSON.stringify(run(rows)));
  });
});
