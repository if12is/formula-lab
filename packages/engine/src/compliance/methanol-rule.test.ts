import { describe, expect, it } from 'vitest';
import methanolJson from '../../data/rules/methanol-fragrance.json';
import { validateRuleSet, type RuleSet } from './dsl';
import { evaluateCompliance } from './evaluate';
import { comp } from './test-fixtures';

describe('N-09 methanol rule (owner decision 17: the CosIng Annex III entry 52 limit of 5 %, no automatic ban)', () => {
  it('is a valid draft rule set: a <= 5 limit on CAS 67-56-1 with the CosIng source and no pendingSource', () => {
    expect(validateRuleSet(methanolJson).ok).toBe(true);
    const rule = (methanolJson as RuleSet).rules[0]!;
    expect(rule).toMatchObject({ target: { substanceCas: '67-56-1' }, operator: '<=', limit: '5', unit: '%w/w', scope: { productTypes: ['fine_fragrance'] } });
    expect(rule.source?.sourceId).toBe('cosing-annex-iii-52');
    expect(rule.source?.ref).toContain('as a % of ethanol and isopropyl alcohol');
    expect(rule.pendingSource).toBeUndefined();
    expect((methanolJson as RuleSet).status).toBe('draft');
  });

  it('never ships a ban without a source: a forbidden rule with no source is still refused in a published set', () => {
    expect(validateRuleSet({ ...methanolJson, status: 'published', rules: [{ ...(methanolJson as RuleSet).rules[0], operator: 'forbidden', limit: null, source: null }] }).ok).toBe(false);
  });

  // Hand-computed: 80 % ethanol grade carrying x % methanol + 20 % oil => methanol in the product = 0.8 x x.
  const formula = (methanolPctInEthanol: string, complete = true) => ({
    lines: [{ materialId: 'ETOH', percentWW: '80' }, { materialId: 'OIL', percentWW: '20' }],
    materials: [
      { materialId: 'ETOH', composition: comp([{ cas: '64-17-5', pctWW: String(100 - Number(methanolPctInEthanol)) }, { cas: '67-56-1', pctWW: methanolPctInEthanol }], { complete }) },
      { materialId: 'OIL', composition: comp([{ cas: 'TEST-0003', pctWW: '100' }]) },
    ],
  });
  const run = (f: ReturnType<typeof formula>, productType: string) => {
    const r = evaluateCompliance(f, methanolJson as RuleSet, { productType });
    if (!r.ok) {
      throw new Error('invalid');
    }
    return r.value;
  };

  it('case 1: 1 % methanol in the 80 % ethanol = 0.8 % of the product <= 5: PASS with margin 4.2 (the rule has a source, so PASS is allowed)', () => {
    const report = run(formula('1'), 'fine_fragrance');
    expect(report.overall).toBe('PASS');
    expect(report.results[0]?.value?.value).toBe('0.8');
    expect(report.results[0]?.margin?.value).toBe('4.2');
    expect(report.warnings).not.toContain('compliance.rule_pending_source:methanol-cosing-annex-iii-52');
  });

  it('case 2: 10 % methanol in the 80 % ethanol = 8 % of the product > 5: FAIL, by the limit and not by a blanket ban', () => {
    const report = run(formula('10'), 'fine_fragrance');
    expect(report.overall).toBe('FAIL');
    expect(report.results[0]?.value?.value).toBe('8');
    expect(report.results[0]?.limit).toBe('5');
    expect(report.results[0]?.margin?.value).toBe('-3');
  });

  it('case 3: exactly 6.25 % methanol in the ethanol = 5 % of the product is on the limit: PASS (<=)', () => {
    expect(run(formula('6.25'), 'fine_fragrance').results[0]?.value?.value).toBe('5');
    expect(run(formula('6.25'), 'fine_fragrance').overall).toBe('PASS');
  });

  it('methanol absent from a composition that is not marked complete gives UNKNOWN (never PASS); a listed breach stays FAIL', () => {
    const absent = {
      lines: [{ materialId: 'ETOH', percentWW: '100' }],
      materials: [{ materialId: 'ETOH', composition: comp([{ cas: '64-17-5', pctWW: '99' }], { complete: false }) }],
    };
    expect(run(absent, 'fine_fragrance').overall).toBe('UNKNOWN');
    expect(run(formula('10', false), 'fine_fragrance').overall).toBe('FAIL');
  });

  it('air fresheners and other products are outside the rule (CosIng limits cosmetics): NOT_APPLICABLE, so no methanol claim is made for them', () => {
    expect(run(formula('10'), 'air_freshener').results[0]?.status).toBe('NOT_APPLICABLE');
    expect(run(formula('10'), 'shampoo').results[0]?.status).toBe('NOT_APPLICABLE');
  });
});
