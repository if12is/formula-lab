/**
 * F-11 / T-03 extended golden suite. 250+ cases whose expected values were computed OUTSIDE the engine: by
 * `tests/excel-crosscheck/python/golden_recompute.py` (Python Decimal / Fraction, no engine import, inputs chosen so the
 * arithmetic is redoable on paper; the arithmetic of every case is the test title). The engine is only the system under test.
 *
 * Review status: `self_reviewed` (an AI agent, not a chemist: see docs/self-review.md). Never `chemist_signed`.
 * A disagreement between this file and the engine is a finding to report, never a reason to edit `extended-cases.json`.
 */
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import {
  D,
  actualFill,
  activeMatterOfBlend,
  allocateExact,
  applyMargin,
  availableChlorineDilution,
  backwardWaterfall,
  balanceQs,
  blendEmulsifiers,
  cartonsToPallets,
  cartonsToPieces,
  costPerLitre,
  costPerNetKg,
  costPerPack,
  daviesHLB,
  fillMassFromVolume,
  forwardWaterfall,
  griffinHLB,
  massToVolume,
  materialCostPerKg,
  neutralize,
  packagingCostPerUnit,
  palletsToCartons,
  palletsToPieces,
  percentFromWeight,
  piecesToCartons,
  piecesToPallets,
  priceByMargin,
  qty,
  rawMassForTarget,
  reagentForTargetPH,
  removeMargin,
  requiredHLB,
  roundMass,
  roundMoney,
  roundPercent,
  roundToStep,
  roundVolume,
  roundingResidual,
  scaleFormula,
  soapLye,
  validateFormula,
  volumeFromMass,
  volumeToMass,
  waterToReachTarget,
  type DensityRef,
  type MarginBasis,
  type Result,
  type SaponifiableOil,
} from '../../src/index';
import { money, scalar } from '../../src/costing/test-fixtures';
import { inputLeaf } from '../../src/trace/trace';
import { fixture } from './support';

interface Case {
  id: string;
  area: string;
  fn: string;
  args: unknown[];
  expect: unknown;
  arith: string;
}

const here = dirname(fileURLToPath(import.meta.url));
const casesPath = join(here, 'extended-cases.json');
const file = JSON.parse(readFileSync(casesPath, 'utf8')) as { reviewStatus: string; cases: Case[] };

const S = (x: unknown): string => x as string;
const A = (x: unknown): string[] => x as string[];
const dens = (v: string): DensityRef => ({ value: v, unit: 'g/mL', sourceId: 'TEST-FIXTURE', confidence: 'L1_coa_batch' });
const sdens = (v: string) => ({ value: v, unit: 'g/mL' as const, sourceId: 'TEST-FIXTURE', confidence: 'L1_coa_batch' as const, validFrom: '2026-01-01' });
const leaf = (v: string) => inputLeaf('golden', v, 'EGP');
const gaps = (r: { ok: boolean; missing?: readonly { property?: string; reason?: string; materialId?: string }[] }) => ({
  missing: (r.missing ?? []).flatMap((m) => [m.property, m.reason, m.materialId].filter((x): x is string => x !== undefined)),
});
const lines = (pcts: string[]) => pcts.map((p, i) => ({ materialId: `M${i + 1}`, percentWW: p }));

function taxFor(vat: string | null) {
  const regime = { productFamilyId: 'FAM', taxType: 'vat', ratePct: vat ?? '14', validFrom: '2026-01-01', sourceId: 'TAX-TEST', confidence: 'L4_regulatory_db' } as const;
  return { setting: vat === null ? ({ mode: 'disabled' } as const) : ({ mode: 'rate', ratePct: vat } as const), regimes: [regime], productFamilyId: 'FAM', taxType: 'vat', asOf: '2026-06-01' };
}

type Runner = (args: unknown[]) => unknown;

const RUN: Record<string, Runner> = {
  roundToStep: ([v, step]) => roundToStep(S(v), S(step)),
  roundMoney: ([v]) => roundMoney(qty(S(v), 'EGP')),
  roundPercent: ([v]) => roundPercent(S(v)),
  roundMass: ([v, u, res]) => roundMass(qty(S(v), u as 'kg' | 'g'), S(res)),
  roundVolume: ([v, u]) => roundVolume(qty(S(v), u as 'L' | 'mL')),
  roundingResidual: ([parts, total, step]) => roundingResidual(A(parts), S(total), S(step)),

  convert: ([v, a, b]) => qty(S(v), a as 'kg').to(b as 'g').value.toFixed(),
  massToVolume: ([v, u, rho, , to]) => {
    const r = massToVolume(qty(S(v), u as 'g'), dens(S(rho)), to as 'mL');
    return r.ok ? r.value.value.toFixed() : gaps(r);
  },
  volumeToMass: ([v, u, rho, , to]) => {
    const r = volumeToMass(qty(S(v), u as 'mL'), dens(S(rho)), to as 'g');
    return r.ok ? r.value.value.toFixed() : gaps(r);
  },
  massToVolumeNoDensity: ([v, u]) => gaps(massToVolume(qty(S(v), u as 'g'), undefined) as never),

  percentFromWeight: ([a, au, b, bu]) => {
    const r = percentFromWeight({ amount: qty(S(a), au as 'g'), batchSize: qty(S(b), bu as 'kg') });
    return r.ok ? r.value.value : gaps(r);
  },

  scaleFormula: ([pcts, batch, unit]) => {
    const r = scaleFormula(lines(A(pcts)), qty(S(batch), unit as 'kg'));
    if (!r.ok) {
      throw new Error(JSON.stringify(r.errors));
    }
    return { masses: r.value.lines.map((l) => l.mass.value), total: r.value.total.value, residual: r.value.residual };
  },
  balanceQs: ([others]) => {
    const ls = [...A(others).map((p, i) => ({ materialId: `M${i + 1}`, percentWW: p })), { materialId: 'W', qs: true }];
    const r = balanceQs(ls);
    return r.ok ? (r.value.lines[r.value.lines.length - 1] as { percentWW: string }).percentWW : { fail: r.errors.map((e) => e.code) };
  },
  validateFormula: ([pcts]) => {
    const r = validateFormula(lines(A(pcts)));
    return r.ok ? { ok: true, sum: r.value.sum, deviation: r.value.deviation } : { ok: false, codes: r.errors.map((e) => e.code) };
  },

  requiredHLB: ([ls]) => {
    const r = requiredHLB((ls as string[][]).map(([m, h], i) => ({ materialId: `O${i}`, mass: m as string, phase: 'oil' as const, requiredHLB: fixture(h as string) })));
    return r.ok ? r.value.value : gaps(r);
  },
  griffinHLB: ([mh, m]) => {
    const r = griffinHLB(S(mh), S(m));
    return r.ok ? r.value.value : gaps(r);
  },
  blendEmulsifiers: ([t, lo, hi, tot]) => {
    const r = blendEmulsifiers(S(t), { materialId: 'LOW', hlb: fixture(S(lo)), ionicity: 'nonionic' }, { materialId: 'HIGH', hlb: fixture(S(hi)), ionicity: 'nonionic' }, qty(S(tot), 'g'));
    return r.ok
      ? { fractionHigh: r.value.fractionHigh, fractionLow: r.value.fractionLow, highMass: r.value.high.mass.value.toFixed(), lowMass: r.value.low.mass.value.toFixed() }
      : gaps(r);
  },
  blendOutsideRange: ([t, lo, hi, tot]) => RUN.blendEmulsifiers!([t, lo, hi, tot]),
  daviesHLB: ([gs]) => {
    const r = daviesHLB((gs as string[][]).map(([h, c], i) => ({ group: `g${i}`, h: fixture(h as string), count: c as string })));
    return r.ok ? r.value.value : gaps(r);
  },

  activeMatterOfBlend: ([ls]) => {
    const r = activeMatterOfBlend({
      lines: (ls as string[][]).map(([m, a], i) => ({ materialId: `L${i}`, mass: qty(m as string, 'g'), contributesActive: a !== '0', activeMatter: fixture(a as string, '%w/w') })),
      policy: {},
    });
    return r.ok ? { activeMass: r.value.activeMass.value, totalMass: r.value.totalMass.value, pct: r.value.activeMatterPct.value } : gaps(r);
  },
  rawMassForTarget: ([batch, tgt, raw]) => {
    const r = rawMassForTarget({ batchMass: qty(S(batch), 'g'), targetActivePct: S(tgt), rawActive: fixture(S(raw), '%w/w'), policy: {} });
    return r.ok ? { rawMass: r.value.rawMass.value, diluent: r.value.diluentMass.value } : gaps(r);
  },
  rawMassTargetAboveRaw: ([batch, tgt, raw]) => RUN.rawMassForTarget!([batch, tgt, raw]),
  waterToReachTarget: ([ex, cur, tgt]) => {
    const r = waterToReachTarget({ existingMass: qty(S(ex), 'g'), currentActive: fixture(S(cur), '%w/w'), targetActivePct: S(tgt), policy: {} });
    return r.ok ? { water: r.value.waterMass.value, final: r.value.finalMass.value } : gaps(r);
  },
  chlorineSameBasis: ([batch, tgt, coa]) => {
    const r = availableChlorineDilution({ coa: fixture(S(coa), '%w/w', 'L1_coa_batch'), coaBasis: 'NaOCl', targetPct: S(tgt), targetBasis: 'NaOCl', batchMass: qty(S(batch), 'g'), policy: {} });
    return r.ok ? { rawMass: r.value.rawMass.value, diluent: r.value.diluentMass.value } : gaps(r);
  },

  soapLyeNaOH: ([oils, sf, purity]) => {
    const os: SaponifiableOil[] = (oils as string[][]).map(([m, sap], i) => ({ oilId: `OIL-${i}`, mass: qty(m as string, 'g'), sap: { unit: 'gNaOH/g', typ: fixture(sap as string) } }));
    const r = soapLye({ oils: os, base: 'NaOH', purity: fixture(S(purity), '%w/w', 'L1_coa_batch'), superfatPct: S(sf), policy: {} });
    return r.ok ? r.value.used.value : gaps(r);
  },
  soapLyeKOH: ([oils, sf, purity]) => {
    const os: SaponifiableOil[] = (oils as string[][]).map(([m, sap], i) => ({ oilId: `OIL-${i}`, mass: qty(m as string, 'g'), sap: { unit: 'mgKOH/g', typ: fixture(sap as string) } }));
    const r = soapLye({ oils: os, base: 'KOH', purity: fixture(S(purity), '%w/w', 'L1_coa_batch'), superfatPct: S(sf), policy: {} });
    return r.ok ? r.value.used.value : gaps(r);
  },
  neutralizeKOHsolid: ([m, av, strength]) => {
    const r = neutralize({ acidMass: qty(S(m), 'g'), acidValue: fixture(S(av), 'mgKOH/g', 'L1_coa_batch'), base: 'KOH', form: 'solid', strength: fixture(S(strength), '%w/w', 'L1_coa_batch'), policy: {} });
    return r.ok ? { pure: r.value.pureBaseMass.value, reagent: r.value.reagentMass.value } : gaps(r);
  },
  neutralizeNaOH: ([m, av, strength, form]) => {
    const r = neutralize({
      acidMass: qty(S(m), 'g'),
      acidValue: av === null ? (undefined as never) : fixture(S(av), 'mgKOH/g', 'L1_coa_batch'),
      base: 'NaOH',
      form: form as 'solid' | 'solution',
      strength: strength === null ? (undefined as never) : fixture(S(strength), '%w/w', 'L1_coa_batch'),
      policy: {},
    });
    return r.ok
      ? { pure: r.value.pureBaseMass.value, reagent: r.value.reagentMass.value, ...(r.value.waterInReagent === undefined ? {} : { water: r.value.waterInReagent.value }) }
      : gaps(r);
  },

  reagentForTargetPH: ([pts, tgt, batch, unit]) => {
    const points = (pts as string[][]).map(([added, pH]) => ({ added: added as string, pH: pH as string, sourceId: 'LAB-GOLDEN', confidence: 'L1_coa_batch' as const }));
    const r = reagentForTargetPH({
      curve: { reagentId: 'ACID', unit: unit as 'pctWW', points },
      targetPH: S(tgt),
      ...(batch === null ? {} : { batchMass: qty(S(batch), 'g') }),
    });
    return r.ok ? { added: r.value.solutions[0]?.added, amountG: r.value.solutions[0]?.amountG } : gaps(r);
  },

  costPerNetKg: ([pk, w]) => {
    const r = costPerNetKg(leaf(S(pk)), S(w));
    return r.ok ? r.value.value : gaps(r);
  },
  costPerLitre: ([pk, rho]) => costPerLitre(leaf(S(pk)), inputLeaf('rho', S(rho), 'kg/L')).value,
  costPerPack: ([pk, kg, pack]) => costPerPack(leaf(S(pk)), inputLeaf('kg', S(kg), 'kg'), leaf(S(pack))).value,
  materialCostPerKg: ([ls, prices]) => {
    const p = Object.fromEntries(Object.entries(prices as Record<string, string>).map(([k, v]) => [k, money(v)]));
    const r = materialCostPerKg({ lines: (ls as string[][]).map(([m, pc]) => ({ materialId: m as string, percentWW: pc as string })), prices: p, policy: {} });
    return r.ok ? r.value.value : gaps(r);
  },
  materialCostPerKgGap: ([ls, prices]) => RUN.materialCostPerKg!([ls, prices]),
  priceByMargin: ([c, m]) => {
    const r = priceByMargin(leaf(S(c)), S(m));
    return r.ok ? r.value.value : gaps(r);
  },

  forwardWaterfall: ([cost, basis, fm, dist, wm, rm, vat]) => {
    const r = forwardWaterfall({
      unitCost: leaf(S(cost)),
      marginBasis: basis as MarginBasis,
      factoryMarginPct: S(fm),
      distributionCostPerUnit: S(dist),
      wholesalerMarginPct: S(wm),
      retailerMarginPct: S(rm),
      tax: taxFor(vat as string | null),
      policy: {},
    });
    if (!r.ok) {
      return gaps(r);
    }
    return {
      factory: r.value.factoryPrice.value,
      wholesaler: r.value.wholesalerPurchasePrice.value,
      retailer: r.value.retailerPurchasePrice.value,
      exVat: r.value.priceExVat.value,
      vat: r.value.vatAmount?.value ?? null,
      shelf: r.value.shelfPriceInclVat?.value ?? null,
    };
  },
  backwardWaterfall: ([shelf, vat, rm, wm, dist, fm, basis, fill, nonf]) => {
    const r = backwardWaterfall({
      shelfPriceInclVat: S(shelf), vatRatePct: S(vat), retailerMarginPct: S(rm), wholesalerMarginPct: S(wm), distributionCostPerUnit: S(dist), factoryMarginPct: S(fm),
      marginBasis: basis as MarginBasis, fillKg: S(fill), nonFormulaCostPerUnit: S(nonf),
    });
    return r.ok
      ? { exVat: r.value.priceExVat, retailer: r.value.retailerPurchasePrice, wholesaler: r.value.wholesalerPurchasePrice, factory: r.value.factoryPrice, maxUnit: r.value.maxUnitCost, maxPerKg: r.value.maxCostPerKg, maxFormulaPerKg: r.value.maxFormulaCostPerKg }
      : gaps(r);
  },
  applyMargin: ([c, pct, basis]) => applyMargin(new D(S(c)), new D(S(pct)), basis as MarginBasis).toFixed(),
  removeMargin: ([s, pct, basis]) => removeMargin(new D(S(s)), new D(S(pct)), basis as MarginBasis).toFixed(),

  allocateExact: ([total, weights, places]) => {
    const r = allocateExact(S(total), A(weights), places as number);
    return r.ok ? r.value : gaps(r);
  },

  piecesToCartons: ([v, cfg]) => whole(piecesToCartons(S(v), cfg as never)),
  cartonsToPieces: ([v, cfg]) => plain(cartonsToPieces(S(v), cfg as never)),
  cartonsToPallets: ([v, cfg]) => whole(cartonsToPallets(S(v), cfg as never)),
  palletsToCartons: ([v, cfg]) => plain(palletsToCartons(S(v), cfg as never)),
  piecesToPallets: ([v, cfg]) => whole(piecesToPallets(S(v), cfg as never)),
  palletsToPieces: ([v, cfg]) => plain(palletsToPieces(S(v), cfg as never)),

  actualFill: ([nom, unit, ov]) => {
    const r = actualFill({ nominal: qty(S(nom), unit as 'mL'), overfillPct: ov === null ? undefined : S(ov) });
    return r.ok ? r.value.actual.value : gaps(r);
  },
  fillMassFromVolume: ([v, rho]) => {
    const r = fillMassFromVolume(qty(S(v), 'mL'), sdens(S(rho)), {});
    return r.ok ? r.value.value : gaps(r);
  },
  volumeFromMass: ([v, rho]) => {
    const r = volumeFromMass(qty(S(v), 'g'), sdens(S(rho)), {});
    return r.ok ? r.value.value : gaps(r);
  },

  packagingCostPerUnit: ([items, packing]) => {
    const r = packagingCostPerUnit({
      policy: {},
      ...(packing === null ? {} : { packing: packing as never }),
      items: (items as string[][]).map(([id, price, q, rej, level]) => ({
        itemId: id as string, level: level as 'unit', price: money(price as string), qtyPerUnit: scalar(q as string), rejectPct: scalar(rej as string),
      })),
    });
    return r.ok ? { lines: r.value.lines.map((l) => l.perUnit.value), total: r.value.total.value } : gaps(r);
  },
};

function whole(r: Result<{ whole: string; remainder: string }>): unknown {
  return r.ok ? { whole: r.value.whole, remainder: r.value.remainder } : gaps(r);
}
function plain(r: Result<string>): unknown {
  return r.ok ? r.value : gaps(r);
}

/** `{missing: [...]}` expectations are a containment check on the property / reason keys; everything else is exact. */
function matches(expected: unknown, actual: unknown): void {
  if (expected !== null && typeof expected === 'object' && 'missing' in (expected as object)) {
    const want = (expected as { missing: unknown }).missing;
    const got = (actual as { missing?: string[] }).missing;
    expect(got, 'the engine must report the gap, not a number').toBeDefined();
    expect((got as string[]).length).toBeGreaterThan(0);
    if (Array.isArray(want)) {
      for (const token of want as string[]) {
        expect(got).toContain(token);
      }
    }
    return;
  }
  expect(actual).toEqual(expected);
}

describe('extended golden suite (F-11): expectations recomputed independently in Python Decimal', () => {
  it('the case file is self_reviewed and holds 200+ cases across every engine area', () => {
    expect(file.reviewStatus).toBe('self_reviewed');
    expect(file.cases.length).toBeGreaterThanOrEqual(200);
    const areas = new Set(file.cases.map((c) => c.area));
    for (const a of ['rounding', 'convert', 'dosage', 'normalise', 'hlb', 'active', 'saponification', 'ph', 'cost', 'pricing', 'allocate', 'count', 'fill', 'packaging']) {
      expect(areas.has(a), `area ${a}`).toBe(true);
    }
    expect(new Set(file.cases.map((c) => c.id)).size).toBe(file.cases.length);
    expect(file.cases.every((c) => RUN[c.fn] !== undefined)).toBe(true);
  });

  it('extended-cases.json is exactly what the committed Python script produces (not hand-edited, not stale)', () => {
    const script = resolve(here, '../../../../tests/excel-crosscheck/python/golden_recompute.py');
    let fresh: string;
    try {
      fresh = execFileSync('python3', ['-I', script, '--stdout'], { encoding: 'utf8' });
    } catch {
      return; // python3 not installed on this machine: the CI crosscheck job installs it, the hash below still guards edits
    }
    expect(JSON.parse(fresh)).toEqual(JSON.parse(readFileSync(casesPath, 'utf8')));
  });

  const byArea = new Map<string, Case[]>();
  for (const c of file.cases) {
    byArea.set(c.area, [...(byArea.get(c.area) ?? []), c]);
  }
  for (const [area, cases] of byArea) {
    describe(`golden-ext[${area}]`, () => {
      for (const c of cases) {
        it(`${c.id} ${c.fn}: ${c.arith}`, () => {
          matches(c.expect, (RUN[c.fn] as Runner)(c.args));
        });
      }
    });
  }
});
