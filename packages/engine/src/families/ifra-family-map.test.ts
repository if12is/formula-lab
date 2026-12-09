import { describe, expect, it } from 'vitest';
import categoriesJson from '../../data/ifra-categories.json';
import registryJson from '../../data/product-families.json';
import mapJson from '../../data/ifra-family-map.json';

/** E-13: the product family to IFRA category map must agree with the imported guidance and the family registry. */
describe('ifra-family-map (E-13)', () => {
  const families = registryJson.families as Array<{ code: string; ifraCategory: string | null }>;
  const categories = categoriesJson.categories as Array<{ code: string; productTypes: string[] }>;
  const codes = categories.map((c) => c.code);

  it('has the 18 IFRA categories with their source, hash and confidence, and every category has product types', () => {
    expect(codes).toEqual(['1', '2', '3', '4', '5A', '5B', '5C', '5D', '6', '7A', '7B', '8', '9', '10A', '10B', '11A', '11B', '12']);
    expect(categoriesJson.source.fileSha256).toMatch(/^[0-9a-f]{64}$/);
    expect(categoriesJson.source.confidence).toBe('L4_regulatory_db');
    for (const c of categories) expect(c.productTypes.length).toBeGreaterThan(0);
  });

  it('has exactly one entry per registry family, in registry order', () => {
    expect(mapJson.mappings.map((m) => m.familyCode)).toEqual(families.map((f) => f.code));
  });

  it('uses only categories that exist in the imported guidance', () => {
    for (const m of mapJson.mappings) {
      if (m.ifraCategory !== null) expect(codes).toContain(m.ifraCategory);
      for (const c of m.otherCandidates) expect(codes).toContain(c);
    }
  });

  it('E-13 acceptance: every family has an IFRA category, and each cites a product type really listed under that category in the guidance', () => {
    for (const m of mapJson.mappings) {
      expect(m.ifraCategory, m.familyCode).not.toBeNull();
      expect(['named', 'inferred']).toContain(m.basis);
      expect(m.guidanceProductTypes.length).toBeGreaterThan(0);
      for (const g of m.guidanceProductTypes) {
        expect(g.category).toBe(m.ifraCategory);
        expect(categories.find((c) => c.code === g.category)?.productTypes).toContain(g.productType);
      }
    }
  });

  it('the family registry carries the map category (one source of truth), so nothing disagrees any more', () => {
    for (const m of mapJson.mappings) {
      const family = families.find((f) => f.code === m.familyCode);
      expect(family?.ifraCategory, m.familyCode).toBe(m.ifraCategory);
      expect(m.familyFileCategory).toBe(family?.ifraCategory);
      expect(m.agreesWithFamilyFile).toBe(true);
    }
  });

  it('is self reviewed (not a regulatory expert) and every resolved family says how it was resolved', () => {
    expect(mapJson.status).toBe('self_reviewed');
    expect(mapJson.source.review).toContain('not a regulatory expert');
    const resolved = mapJson.mappings.filter((m) => 'resolution' in m) as Array<{ familyCode: string; resolution: string; strictnessEvidence?: string; otherCandidates: string[]; ifraCategory: string }>;
    // the nine families the guidance did not settle, plus the two whose registry value was overruled by the guidance
    expect(resolved.map((m) => m.familyCode).sort()).toEqual(
      ['alcohol_disinfectant', 'car_air_freshener', 'cleansing_cream', 'cream', 'fabric_air_freshener', 'gel_air_freshener', 'glass_cleaner', 'laundry_fragrance', 'moisturising_gel', 'quat_disinfectant', 'sunscreen'],
    );
    for (const m of resolved.filter((r) => r.resolution === 'strictest_candidate')) {
      expect(m.strictnessEvidence, m.familyCode).toMatch(/lower limit in \d+ standards/);
    }
  });

  it('hand-checked cases of the strictest-candidate rule: laundry_fragrance 10A (not 12), alcohol_disinfectant 5C (not 10A), cream 5B (not 5A or 5C), cleansing_cream 3 (not 9)', () => {
    const cat = (code: string) => mapJson.mappings.find((m) => m.familyCode === code)?.ifraCategory;
    expect(cat('laundry_fragrance')).toBe('10A');
    expect(cat('alcohol_disinfectant')).toBe('5C');
    expect(cat('cream')).toBe('5B');
    expect(cat('cleansing_cream')).toBe('3');
    // a family with no candidate in the guidance is inferred from its text and still has a category
    expect(cat('gel_air_freshener')).toBe('12');
  });

  it('explains every inferred family', () => {
    for (const m of mapJson.mappings) if (m.basis !== 'named') expect(m.note.length).toBeGreaterThan(10);
  });
});
