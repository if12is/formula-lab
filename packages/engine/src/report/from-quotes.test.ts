import { describe, expect, it } from 'vitest';
import { batchReportFromRequest, checkBatchReport, engineInputOf, type BatchReportRequest } from './from-quotes';
import { verifyBatchReport } from './batch-report';

const quote = (value: string, sourceId: string) => ({ value, unit: 'EGP' as const, sourceId, confidence: 'L2_supplier_tds' as const, validFrom: '2026-01-01' });
const meta = { formulaCode: 'F-100', formulaVersion: '2', formulaVersionHash: 'vh-2', batchRef: 'B-0001' };

function request(over: Partial<BatchReportRequest> = {}): BatchReportRequest {
  return {
    datasetVersion: 'ds-7',
    lines: [{ materialId: 'A', percentWW: '60' }, { materialId: 'B', percentWW: '40' }],
    quotes: { A: [quote('10.00', 'SRC-A')], B: [quote('25.50', 'SRC-B')] },
    batch: { size: { value: '50', unit: 'kg' }, wastagePct: '0' },
    productDensity: { value: '1.25', unit: 'g/mL', sourceId: 'batch-check:1', confidence: 'L1_coa_batch', validFrom: '2026-02-01' },
    meta,
    ...over,
  };
}

function built(r: BatchReportRequest) {
  const out = batchReportFromRequest(r);
  if (!out.ok) {
    throw new Error(JSON.stringify(out.missing));
  }
  return out.value;
}

describe('batchReportFromRequest', () => {
  it('hand case 1: 60% x 10.00 + 40% x 25.50 = 16.20 EGP/kg; a 50 kg batch weighs 30000 g + 20000 g', () => {
    const report = built(request());
    expect(report.draft).toBe(false);
    expect(report.cost.find((c) => c.key === 'cost.materialPerKg')?.display).toBe('16.20');
    expect(report.formula.totalMassG).toBe('50000');
    expect(report.formula.lines.map((l) => l.massG)).toEqual(['30000', '20000']);
    expect(report.header.formulaVersionHash).toBe('vh-2');
    expect(report.header.datasetVersion).toBe('ds-7');
    expect(verifyBatchReport(report)).toBe(true);
  });

  it('hand case 2: 10% planned wastage grosses the batch to 50/0.9 kg and the net cost to 16.20/0.9 = 18.00 EGP/kg', () => {
    const report = built(request({ batch: { size: { value: '50', unit: 'kg' }, wastagePct: '10' } }));
    expect(report.cost.find((c) => c.key === 'cost.perKg')?.display).toBe('18.00');
    expect(report.formula.totalMassG?.startsWith('55555.5555')).toBe(true);
  });

  it('hand case 2b: with a measured density of 1.25 g/mL the 50 kg net batch is 40 L; without it the report is a draft naming the density', () => {
    const report = built(request());
    expect(report.batch.find((c) => c.key === 'batch.netVolume')?.display).toBe('40000');
    const noDensity = { ...request(), productDensity: undefined };
    expect(batchReportFromRequest(noDensity).ok).toBe(false);
    const draft = built({ ...noDensity, allowDraft: true });
    expect(draft.draft).toBe(true);
    expect(draft.missing.map((m) => m.property)).toContain('productDensity');
    expect(draft.formula.totalMassG).toBe('50000');
  });

  it('hand case 3: a q.s. line is balanced to 100% (60 + q.s. = 40) before costing', () => {
    const report = built(request({ lines: [{ materialId: 'A', percentWW: '60' }, { materialId: 'B', qs: true }] }));
    expect(report.formula.lines.map((l) => l.percentWW)).toEqual(['60', '40']);
    expect(report.cost.find((c) => c.key === 'cost.materialPerKg')?.display).toBe('16.20');
  });

  it('refuses a missing price with the gap named, and a draft says so (the flag is hashed)', () => {
    const r = request({ quotes: { A: [quote('10.00', 'SRC-A')] } });
    const refused = batchReportFromRequest(r);
    expect(refused.ok).toBe(false);
    expect(refused.ok ? [] : refused.missing.some((m) => m.materialId === 'B')).toBe(true);
    const draft = built({ ...r, allowDraft: true });
    expect(draft.draft).toBe(true);
    expect(draft.missing.length).toBeGreaterThan(0);
  });

  it('the same request in any key order gives the same hash; any change of the formula, data or engine input gives another', () => {
    const a = built(request());
    const b = built({ meta, productDensity: { validFrom: '2026-02-01', confidence: 'L1_coa_batch', sourceId: 'batch-check:1', unit: 'g/mL', value: '1.25' }, batch: { wastagePct: '0', size: { unit: 'kg', value: '50' } }, quotes: { B: [quote('25.50', 'SRC-B')], A: [quote('10.00', 'SRC-A')] }, lines: request().lines, datasetVersion: 'ds-7' });
    expect(b.reportHash).toBe(a.reportHash);
    expect(built(request({ datasetVersion: 'ds-8' })).reportHash).not.toBe(a.reportHash);
    expect(built(request({ meta: { ...meta, formulaVersionHash: 'vh-3' } })).reportHash).not.toBe(a.reportHash);
    expect(built(request({ quotes: { A: [quote('10.01', 'SRC-A')], B: [quote('25.50', 'SRC-B')] } })).reportHash).not.toBe(a.reportHash);
    expect(engineInputOf(request()).engineVersion).toBe(a.header.engineVersion);
  });

  it('checkBatchReport re-computes from the request: equal when untouched, unequal after an edit of the report or of the request', () => {
    const r = request();
    const report = built(r);
    expect(checkBatchReport(report, r)).toMatchObject({ bodyMatches: true, recomputedMatches: true, recomputedHash: report.reportHash });
    const edited = { ...report, cost: report.cost.map((c) => (c.key === 'cost.materialPerKg' ? { ...c, display: '1.00' } : c)) };
    expect(checkBatchReport(edited, r).bodyMatches).toBe(false);
    expect(checkBatchReport(report, request({ lines: [{ materialId: 'A', percentWW: '61' }, { materialId: 'B', percentWW: '39' }] })).recomputedMatches).toBe(false);
  });
});
