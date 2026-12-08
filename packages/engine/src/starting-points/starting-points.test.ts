/* eslint-disable @typescript-eslint/no-explicit-any */
import { describe, expect, it } from 'vitest';
import registryJson from '../../data/product-families.json';
import templatesJson from '../../data/formula-templates/formula-templates.json';
import dataJson from '../../data/starting-points/starting-points.json';
import { wwFromVV } from '../core/alcohol';
import { validateFormulaTemplates, validateProductFamilyRegistry } from '../families';
import type { FormulaTemplate, ProductFamilyRegistry } from '../families';
import { STARTING_REASONS, buildStartingDraft, familiesOfScope, startingFormulaTotal, startingPointCoverage, validateStartingPoints } from './validate';
import type { StartingFormula, StartingPointsData } from './types';

const clone = <T>(x: T): T => JSON.parse(JSON.stringify(x)) as T;
const registryResult = validateProductFamilyRegistry(registryJson);
const registry = (registryResult.ok ? registryResult.value : (undefined as never)) as ProductFamilyRegistry;
const templatesResult = validateFormulaTemplates(templatesJson, registry);
const templates = (templatesResult.ok ? templatesResult.value.templates : (undefined as never)) as FormulaTemplate[];
const reasons = (r: { ok: boolean; missing?: Array<{ reason: string }> }): string[] => (r.ok ? [] : (r.missing ?? []).map((m) => m.reason));

/** A w/w formula for the dish_liquid template whose lines sum to exactly 100 (33.3 + 33.3 + 33.4). */
const fixtureFormula = (): StartingFormula => ({
  code: 'fixture_dish', familyCode: 'dish_liquid', name: { ar: 'اختبار', en: 'Fixture' }, basis: 'w/w', importable: true, notImportableReason: null,
  lines: [
    { role: 'anionic_surfactant', materialClass: null, percent: '33.3', qs: false },
    { role: 'water', materialClass: null, percent: '33.3', qs: false },
    { role: 'electrolyte', materialClass: null, percent: '33.4', qs: false },
  ],
  extraLines: [], sourceId: 'cosing-annex-v', confidence: 'L4_regulatory_db', locator: 'fixture', quote: 'fixture', note: null,
});

const withFormula = (f: StartingFormula): StartingPointsData => ({ ...(clone(dataJson) as unknown as StartingPointsData), formulas: [f] });

describe('the shipped starting points (SP-1)', () => {
  it('validate against the registry and the template library', () => {
    expect(registryResult.ok && templatesResult.ok).toBe(true);
    const result = validateStartingPoints(dataJson, registry, templates);
    expect(reasons(result)).toEqual([]);
    expect(result.ok).toBe(true);
  });

  it('carry no estimate and every number a quote, a locator and a source retrieved on a date', () => {
    const data = dataJson as unknown as StartingPointsData;
    for (const row of [...data.ranges, ...data.formulas]) {
      expect(row.confidence).not.toBe('L7_estimate');
      expect(row.quote.length).toBeGreaterThan(0);
      expect(row.locator.length).toBeGreaterThan(0);
    }
    for (const source of data.sources) {
      expect(source.retrievedOn).toMatch(/^\d{4}-\d{2}-\d{2}$/);
      expect(source.url.startsWith('https://')).toBe(true);
    }
  });

  it('WHO ethanol 75/80/85 % v/v as % w/w equals the hand interpolation between the printed OIML R 22 rows', () => {
    // Printed OIML R 22 Table IIIb (also in alcohol.test.ts): 66 %mass = 73.35 %vol, 68 = 75.16; 72 = 78.71, 74 = 80.45; 78 = 83.84, 80 = 85.49.
    // 75 %vol: 66 + 2 * (75 - 73.35) / (75.16 - 73.35) = 66 + 2 * 1.65 / 1.81 = 67.82
    // 80 %vol: 72 + 2 * (80 - 78.71) / (80.45 - 78.71) = 72 + 2 * 1.29 / 1.74 = 73.48
    // 85 %vol: 78 + 2 * (85 - 83.84) / (85.49 - 83.84) = 78 + 2 * 1.16 / 1.65 = 79.41 (the engine's 0.1 % grid gives 79.40)
    const ww = (dataJson as unknown as StartingPointsData).ranges.find((r) => r.id === 'who-handrub-ethanol-ww')!;
    expect([ww.min, ww.typical, ww.max]).toEqual(['67.82', '73.48', '79.40']);
    expect(Math.abs(66 + (2 * 1.65) / 1.81 - 67.82)).toBeLessThan(0.01);
    expect(Math.abs(72 + (2 * 1.29) / 1.74 - 73.48)).toBeLessThan(0.01);
    expect(Math.abs(78 + (2 * 1.16) / 1.65 - 79.4)).toBeLessThan(0.02);
    const engine = wwFromVV('80');
    expect(engine.ok && engine.value.toDecimalPlaces(2).toFixed(2)).toBe('73.48');
  });

  it('refuse a derived value that does not match the engine recomputation', () => {
    const bad = clone(dataJson) as any;
    bad.ranges.find((r: any) => r.id === 'who-handrub-ethanol-ww').typical = '73.5';
    expect(reasons(validateStartingPoints(bad, registry, templates))).toContain(STARTING_REASONS.DERIVED_MISMATCH);
  });
});

describe('what the validator refuses', () => {
  it('an L7 estimate, a range with no bound, bounds out of order, a missing quote, a role outside the vocabulary', () => {
    const bad = clone(dataJson) as any;
    bad.ranges[0].confidence = 'L7_estimate';
    bad.ranges[1].min = null; bad.ranges[1].typical = null; bad.ranges[1].max = null;
    bad.ranges[2].min = '5'; bad.ranges[2].max = '1';
    bad.ranges[3].quote = '';
    bad.ranges[4].role = 'unobtainium';
    const found = reasons(validateStartingPoints(bad, registry, templates));
    for (const reason of [STARTING_REASONS.CONFIDENCE_ESTIMATE, STARTING_REASONS.BOUNDS_EMPTY, STARTING_REASONS.BOUNDS_UNORDERED, STARTING_REASONS.PROVENANCE_MISSING, STARTING_REASONS.ROLE_UNKNOWN]) {
      expect(found).toContain(reason);
    }
  });

  it('a row that claims a better confidence than its source', () => {
    const bad = clone(dataJson) as any;
    bad.ranges.find((r: any) => r.sourceId === 'who-handrub-guide').confidence = 'L3_standard';
    expect(reasons(validateStartingPoints(bad, registry, templates))).toContain(STARTING_REASONS.CONFIDENCE_ABOVE_SOURCE);
  });
});

describe('starting formula sum check (hand-computed)', () => {
  it('33.3 + 33.3 + 33.4 = 100 exactly, with no float residue', () => {
    expect(startingFormulaTotal(fixtureFormula().lines).toString()).toBe('100');
    expect(reasons(validateStartingPoints(withFormula(fixtureFormula()), registry, templates))).toEqual([]);
  });

  it('40 + 30 + 20 = 90 is refused as not summing to 100', () => {
    const f = fixtureFormula();
    f.lines[0]!.percent = '40'; f.lines[1]!.percent = '30'; f.lines[2]!.percent = '20';
    expect(startingFormulaTotal(f.lines).toString()).toBe('90');
    expect(reasons(validateStartingPoints(withFormula(f), registry, templates))).toContain(STARTING_REASONS.FORMULA_SUM_NOT_100);
  });

  it('0.1 + 0.2 + 99.7 = 100 (the classic float trap is exact in decimal)', () => {
    const f = fixtureFormula();
    f.lines[0]!.percent = '0.1'; f.lines[1]!.percent = '0.2'; f.lines[2]!.percent = '99.7';
    expect(startingFormulaTotal(f.lines).toString()).toBe('100');
    expect(reasons(validateStartingPoints(withFormula(f), registry, templates))).toEqual([]);
  });

  it('a role that is not a role of the family template is refused', () => {
    const f = fixtureFormula();
    f.lines[0]!.role = 'propellant';
    expect(reasons(validateStartingPoints(withFormula(f), registry, templates))).toContain(STARTING_REASONS.FORMULA_ROLE_NOT_IN_TEMPLATE);
  });

  it('a volume-basis formula must be marked not importable and is never sum-checked to 100', () => {
    const f = clone(dataJson) as any;
    f.formulas[0].importable = true;
    expect(reasons(validateStartingPoints(f, registry, templates))).toContain(STARTING_REASONS.FORMULA_VOLUME_IMPORTABLE);
    // 80 + 1.45 = 81.45 volume percent, the q.s. water is the rest: accepted, because volumes are not additive.
    expect(reasons(validateStartingPoints(dataJson, registry, templates))).toEqual([]);
  });
});

describe('building a draft from a suggestion', () => {
  it('maps each role to a material; an unmapped role is a gap, never a zero line', () => {
    // 33.3 (surfactant) + 33.4 (electrolyte) = 66.7 mapped; the 33.3 water line is unmapped.
    const draft = buildStartingDraft(fixtureFormula(), { anionic_surfactant: 'm1', electrolyte: 'm2', water: null });
    expect(draft.ok).toBe(true);
    if (draft.ok) {
      expect(draft.value.lines).toEqual([
        { role: 'anionic_surfactant', materialId: 'm1', percentWW: '33.3' },
        { role: 'electrolyte', materialId: 'm2', percentWW: '33.4' },
      ]);
      expect(draft.value.mappedTotal).toBe('66.7');
      expect(draft.value.unmappedRoles).toEqual(['water']);
      expect(draft.warnings).toEqual([`${STARTING_REASONS.ROLE_UNMAPPED}:water`]);
    }
  });

  it('with every role mapped the draft sums to 100', () => {
    const draft = buildStartingDraft(fixtureFormula(), { anionic_surfactant: 'a', water: 'b', electrolyte: 'c' });
    expect(draft.ok && draft.value.mappedTotal).toBe('100');
    expect(draft.ok && draft.value.unmappedRoles).toEqual([]);
  });

  it('nothing mapped, an unknown role in the mapping and a volume formula are all reported, not guessed', () => {
    expect(reasons(buildStartingDraft(fixtureFormula(), {}))).toEqual([STARTING_REASONS.ROLE_UNMAPPED, STARTING_REASONS.ROLE_UNMAPPED, STARTING_REASONS.ROLE_UNMAPPED]);
    expect(reasons(buildStartingDraft(fixtureFormula(), { propellant: 'x' }))).toEqual([STARTING_REASONS.MAPPING_ROLE_UNKNOWN]);
    const who = (dataJson as unknown as StartingPointsData).formulas[0]!;
    expect(reasons(buildStartingDraft(who, { alcohol_active: 'x' }))).toEqual([STARTING_REASONS.NOT_IMPORTABLE]);
  });
});

describe('coverage per family (hand-counted)', () => {
  const coverage = startingPointCoverage(dataJson as unknown as StartingPointsData, registry, templates);
  const of = (code: string) => coverage.find((c) => c.familyCode === code)!;

  it('shampoo template roles: 6 of 9 have a sourced range (HERA + CPDat + CosIng), water, fragrance and colorant do not', () => {
    // shampoo_basic lines: water, anionic, amphoteric, electrolyte, ph_adjuster, preservative, chelating_agent, fragrance, colorant = 9 roles
    expect(of('shampoo').roles).toHaveLength(9);
    expect([...of('shampoo').sourcedRoles].sort()).toEqual(['amphoteric_surfactant', 'anionic_surfactant', 'chelating_agent', 'electrolyte', 'ph_adjuster', 'preservative']);
    expect([...of('shampoo').unsourcedRoles].sort()).toEqual(['colorant', 'fragrance', 'water']);
  });

  it('alcohol_disinfectant: alcohol_active and humectant sourced (WHO), water, fragrance and colorant not; one sourced formula', () => {
    expect(of('alcohol_disinfectant').sourcedRoles).toEqual(['alcohol_active', 'humectant']);
    expect(of('alcohol_disinfectant').unsourcedRoles).toEqual(['water', 'fragrance', 'colorant']);
    expect(of('alcohol_disinfectant').hasSourcedFormula).toBe(true);
  });

  it('dish_liquid has 5 of 8 roles sourced, and a scope by group expands to its families', () => {
    expect([...of('dish_liquid').sourcedRoles].sort()).toEqual(['amphoteric_surfactant', 'anionic_surfactant', 'electrolyte', 'fragrance', 'ph_adjuster']);
    expect(of('dish_liquid').unsourcedRoles).toHaveLength(3);
    const preservative = (dataJson as unknown as StartingPointsData).ranges.find((r) => r.id === 'cosing-annex-v-29-all')!;
    const scoped = familiesOfScope(preservative.scope, registry);
    expect(scoped).toContain('shampoo');
    expect(scoped).toContain('face_cream');
    expect(scoped).not.toContain('dish_liquid');
  });

  describe('X-04: chlorine bleach and quaternary disinfectant coverage (CPDat, read from the 2026-12-04 download)', () => {
    const range = (id: string) => (dataJson as unknown as StartingPointsData).ranges.find((r) => r.id === id)!;

    it('chlorine_bleach: chlorine_active and alkali sourced, water not', () => {
      expect([...of('chlorine_bleach').sourcedRoles].sort()).toEqual(['alkali', 'chlorine_active']);
      expect(of('chlorine_bleach').unsourcedRoles).toEqual(['water']);
    });

    it('sodium hypochlorite in bleach: 155 reported records, median 5.25, highest 79, lowest 0 left empty', () => {
      const r = range('cpdat-chlorine_bleach-chlorine_active-7681-52-9');
      expect([r.min, r.typical, r.max]).toEqual([null, '5.25', '79']);
      expect(r.quote).toContain('155 reported records');
      expect(r.sourceId).toBe('cpdat-chemexpo');
    });

    it('quat_disinfectant: quaternary_active, nonionic_surfactant and chelating_agent sourced; water, fragrance, colorant not', () => {
      expect([...of('quat_disinfectant').sourcedRoles].sort()).toEqual(['chelating_agent', 'nonionic_surfactant', 'quaternary_active']);
      expect([...of('quat_disinfectant').unsourcedRoles].sort()).toEqual(['colorant', 'fragrance', 'water']);
    });

    it('didecyldimethylammonium chloride in disinfectants: lowest 0.015, median 0.682, highest 22', () => {
      const r = range('cpdat-quat_disinfectant-quaternary_active-7173-51-5');
      expect([r.min, r.typical, r.max]).toEqual(['0.015', '0.682', '22']);
    });
  });
});
