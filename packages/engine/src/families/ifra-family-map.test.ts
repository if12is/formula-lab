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

  it('cites, for every mapped family, a product type that really is listed under that category in the guidance', () => {
    for (const m of mapJson.mappings) {
      if (m.ifraCategory === null) {
        expect(m.basis).toBe('unmapped');
        expect(m.guidanceProductTypes).toEqual([]);
        continue;
      }
      expect(['named', 'inferred']).toContain(m.basis);
      expect(m.guidanceProductTypes.length).toBeGreaterThan(0);
      for (const g of m.guidanceProductTypes) {
        expect(g.category).toBe(m.ifraCategory);
        expect(categories.find((c) => c.code === g.category)?.productTypes).toContain(g.productType);
      }
    }
  });

  it('records faithfully what the family registry says today, and where it disagrees', () => {
    for (const m of mapJson.mappings) {
      const family = families.find((f) => f.code === m.familyCode);
      expect(m.familyFileCategory).toBe(family?.ifraCategory);
      expect(m.agreesWithFamilyFile).toBe(family?.ifraCategory === m.ifraCategory);
    }
  });

  it('explains every inferred or unmapped family', () => {
    for (const m of mapJson.mappings) if (m.basis !== 'named') expect(m.note.length).toBeGreaterThan(10);
  });
});
