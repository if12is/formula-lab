import { describe, expect, it } from 'vitest';
import { observedRejectPct } from './reject-observed';

// Fictional TEST batches, exact by hand. `usable` = planned x made / planned units.
const obs = (batchId: string, consumed: string | undefined, planned: string | undefined, plannedUnits = '1000', actualUnits = '1000', completedOn = '2026-11-20') => ({ batchId, consumed, planned, plannedUnits, actualUnits, completedOn });
const run = (observations: ReturnType<typeof obs>[]) => observedRejectPct({ materialId: 'BOTTLE', observations, sourceId: 'SRC-PROD' });

describe('H-04 observed reject % of a packaging component', () => {
  it('case 1: two batches: 1020 taken for 1000 usable + 510 taken for 500 usable => (1530 - 1500) / 1530 x 100 = 1.9607...%', () => {
    const r = run([obs('B1', '1020', '1000'), obs('B2', '510', '500', '500', '500', '2026-11-25')]);
    expect(r.ok).toBe(true);
    expect(r.totals).toEqual({ consumed: '1530', usable: '1500', batches: '2' });
    expect(r.displayPct).toBe('1.961');
    expect(r.value).toMatchObject({ unit: '%w/w', sourceId: 'SRC-PROD', confidence: 'L1_coa_batch', validFrom: '2026-11-25' });
  });

  it('case 2: usable follows the units actually made: plan 1000 pieces for 1000 units, 800 units made => 800 usable; 840 taken => 40/840 = 4.7619...%', () => {
    const r = run([obs('B1', '840', '1000', '1000', '800')]);
    expect(r.observations[0]).toMatchObject({ usable: '800', verdict: 'used' });
    expect(r.displayPct).toBe('4.762');
  });

  it('case 3: a clean round number: 200 taken, 190 usable => 5%; zero rejects is a real 0 only when the figures say so', () => {
    const r = run([obs('B1', '200', '190', '1', '1')]);
    expect(r.value?.value).toBe('5');
    expect(run([obs('B1', '100', '100', '1', '1')]).value?.value).toBe('0');
  });

  it('case 4: more usable than consumed is inconsistent: left out with a warning, never clamped; the rest still counts', () => {
    const r = run([obs('B1', '100', '90', '1', '1'), obs('B2', '100', '120', '1', '1')]);
    expect(r.value?.value).toBe('10');
    expect(r.observations[1]).toMatchObject({ verdict: 'excluded', reason: 'reject.usable_exceeds_consumed' });
    expect(r.warnings).toEqual(['reject.usable_exceeds_consumed:B2']);
  });

  it('case 5: no observation, or none with every figure, is MISSING (the manual entry stays)', () => {
    expect(run([]).missing).toEqual([{ materialId: 'BOTTLE', property: 'rejectPct', reason: 'reject.no_observations' }]);
    const r = run([obs('B1', undefined, '90'), obs('B2', '100', undefined), obs('B3', '100', '90', '0', '1'), obs('B4', '100', '90', '1', '0')]);
    expect(r.ok).toBe(false);
    expect(r.value).toBeNull();
    expect(r.observations.map((o) => o.reason)).toEqual(Array(4).fill('reject.figures_missing'));
  });

  it('is deterministic', () => {
    const a = run([obs('B1', '200', '190', '1', '1')]);
    const b = run([obs('B1', '200', '190', '1', '1')]);
    expect([a.inputHash, a.outputHash]).toEqual([b.inputHash, b.outputHash]);
  });
});
