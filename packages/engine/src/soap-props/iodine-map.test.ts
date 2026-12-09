import { describe, expect, it } from 'vitest';
import mapJson from '../../data/soap-property-maps/iodine-value.json';
import { soapIndicators, type PropertyMap, type SoapOil } from './soap-props';

const map = mapJson as unknown as PropertyMap;
const acids = (p: Record<string, string>) =>
  Object.fromEntries(Object.entries(p).map(([k, v]) => [k, { value: v, sourceId: 'OIL-SRC', confidence: 'L2_supplier_tds' as const, validFrom: '2026-01-01' }]));
const profile = (over: Record<string, string>) => acids({ oleic: '0', linoleic: '0', linolenic: '0', palmitoleic: '0', ricinoleic: '0', ...over });
const iodine = (oils: SoapOil[]) => {
  const r = soapIndicators(oils, map);
  return r.ok ? r.value.indicators.iodine?.value : r;
};

/** F-07: iodine value from the fatty-acid profile, factors from soapformulator.com/learn/iodine-value-and-ins (ISO 3961 annex, AOCS Cd 1c-85). Self-reviewed, L6. */
describe('iodine value map (F-07, self_reviewed, L6_community)', () => {
  it('is self reviewed, community confidence, with the five factors of the opened page and INS left out', () => {
    expect(mapJson).toMatchObject({ confidence: 'L6_community', reviewStatus: 'self_reviewed', pendingVerification: false, notMapped: ['ins'] });
    const terms = Object.fromEntries(mapJson.properties.iodine.terms.map((t) => [t.acid, t.coef]));
    expect(terms).toEqual({ oleic: '0.860', linoleic: '1.732', linolenic: '2.616', palmitoleic: '0.950', ricinoleic: '0.816' });
  });

  it('case 1, hand-computed: 70 % oleic + 10 % linoleic = 70 x 0.860 + 10 x 1.732 = 60.2 + 17.32 = 77.52', () => {
    expect(iodine([{ oilId: 'A', mass: '100', fattyAcids: profile({ oleic: '70', linoleic: '10' }) }])).toBe('77.52');
  });

  it('case 2, the olive oil example of the source: 69 / 12.3 / 0.6 / 1.9 = 59.34 + 21.3036 + 1.5696 + 1.805 = 84.0182', () => {
    const v = iodine([{ oilId: 'OLIVE', mass: '1000', fattyAcids: profile({ oleic: '69', linoleic: '12.3', linolenic: '0.6', palmitoleic: '1.9' }) }]);
    expect(v).toBe('84.0182');
    // The page rounds the same sum to about 84 and gives 75 to 94 as the measured range: this is only a check of the arithmetic, not of an oil.
    expect(Number(v)).toBeGreaterThan(75);
    expect(Number(v)).toBeLessThan(94);
  });

  it('case 3, mass weighted on two oils: castor 100 g (90 ricinoleic, 4 oleic, 4 linoleic) and 300 g of 70 oleic + 10 linoleic', () => {
    // castor: 90 x 0.816 + 4 x 0.860 + 4 x 1.732 = 73.44 + 3.44 + 6.928 = 83.808; second oil 77.52 (case 1)
    // (100 x 83.808 + 300 x 77.52) / 400 = (8380.8 + 23256) / 400 = 79.092
    const v = iodine([
      { oilId: 'CASTOR', mass: '100', fattyAcids: profile({ ricinoleic: '90', oleic: '4', linoleic: '4' }) },
      { oilId: 'B', mass: '300', fattyAcids: profile({ oleic: '70', linoleic: '10' }) },
    ]);
    expect(v).toBe('79.092');
  });

  it('a profile without palmitoleic is a gap, never read as 0', () => {
    const noPalmitoleic = acids({ oleic: '70', linoleic: '10', linolenic: '0', ricinoleic: '0' });
    const r = soapIndicators([{ oilId: 'A', mass: '100', fattyAcids: noPalmitoleic }], map);
    expect(!r.ok && r.missing.some((m) => m.property === 'fattyAcid:palmitoleic' && m.materialId === 'A')).toBe(true);
  });
});
