import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';
import { validateTierProfile } from './profile';

/**
 * J-02: the shipped tier profiles of the 5 MVP products. Every figure must be traceable to a range of the sourced starting points
 * (the same file the editor hints read); everything else must still be null. No figure is derived here: this test only reads them.
 */
type Bound = { function: string; min: string | null; max: string | null };
interface ProfileRow { productType: string; tier: string; targetRetailPrice: { value: string | null }; constraints: Record<string, unknown> & { functionBounds: Bound[]; totalActiveMinPct: string | null; totalActiveMaxPct: string | null; maxCostEGPperKg: string | null; materialBounds: unknown[]; requiredMaterials: unknown[]; forbiddenMaterials: unknown[]; measuredRequirements: unknown[] }; sources: Record<string, string>; rangeRefs: Record<string, string> }
interface Range { id: string; min: string; max: string; basis: string; sourceId: string; quote: string; scope: { families: string[] } }
const read = (path: string) => JSON.parse(readFileSync(resolve(__dirname, '../../engine/data', path), 'utf8')) as Record<string, unknown>;
const data = read('tiers/tier-profiles.json') as { review: string; profiles: ProfileRow[]; gaps: Record<string, unknown>; source: { id: string; url: string; quote: string } };
const starting = read('starting-points/starting-points.json') as { ranges: Range[]; sources: Array<{ id: string; url: string }> };
const fragrance = starting.ranges.find((r) => r.id === 'hera-musks-fragrance') as Range;
const MVP = ['dish_liquid', 'hand_soap', 'shampoo', 'floor_cleaner', 'bar_soap'];

describe('J-02 shipped tier profiles', () => {
  it('has exactly 5 products x 3 tiers, each once, labelled self_reviewed (never signed)', () => {
    expect(data.review).toBe('self_reviewed');
    expect(data.profiles).toHaveLength(15);
    const keys = data.profiles.map((p) => `${p.productType}/${p.tier}`).sort();
    expect(keys).toEqual(MVP.flatMap((m) => ['economy', 'mid', 'premium'].map((t) => `${m}/${t}`)).sort());
  });

  it('every profile passes the optimizer profile validator (a figure without its source would fail here)', () => {
    for (const row of data.profiles) {
      const { rangeRefs, ...profile } = row;
      expect(rangeRefs).toBeDefined();
      const r = validateTierProfile(profile);
      expect(r.ok, `${profile.productType}/${profile.tier}: ${JSON.stringify(r.ok ? [] : r.errors)}`).toBe(true);
    }
  });

  it('case 1: dish_liquid, floor_cleaner and bar_soap hold the HERA fragrance range 0.2 to 1 % w/w, equal to the sourced starting point', () => {
    const range = fragrance;
    expect([range.min, range.max, range.basis]).toEqual(['0.2', '1', 'w/w']);
    for (const type of ['dish_liquid', 'floor_cleaner', 'bar_soap']) {
      for (const p of data.profiles.filter((x) => x.productType === type)) {
        expect(p.constraints.functionBounds).toEqual([{ function: 'fragrance', min: range.min, max: range.max }]);
        expect(p.rangeRefs['functionBounds.fragrance']).toBe(range.id);
        expect(p.sources['functionBounds.fragrance']).toBe(range.sourceId);
        expect(range.scope.families).toContain(type);
      }
    }
  });

  it('case 2: hand_soap and shampoo have no range read for them, so no bound at all (not a borrowed one)', () => {
    for (const p of data.profiles.filter((x) => ['hand_soap', 'shampoo'].includes(x.productType))) {
      expect(p.constraints.functionBounds).toEqual([]);
      expect(p.sources).toEqual({});
    }
  });

  it('case 3: every field no source was opened for is null or empty: active matter, cost cap, target price, material bounds, required and forbidden materials', () => {
    for (const p of data.profiles) {
      const k = p.constraints;
      expect([k.totalActiveMinPct, k.totalActiveMaxPct, k.maxCostEGPperKg, p.targetRetailPrice.value]).toEqual([null, null, null, null]);
      expect([k.materialBounds, k.requiredMaterials, k.forbiddenMaterials, k.measuredRequirements]).toEqual([[], [], [], []]);
    }
    for (const field of ['totalActiveMinPct', 'totalActiveMaxPct', 'maxCostEGPperKg', 'targetRetailPrice', 'functionBounds', 'materialBounds']) {
      expect(typeof data.gaps[field]).toBe('string');
    }
  });

  it('the one source of the file is a source of the starting points with its quote', () => {
    expect(starting.sources.some((s) => s.id === data.source.id && s.url === data.source.url)).toBe(true);
    expect(data.source.quote).toBe(fragrance.quote);
  });
});
