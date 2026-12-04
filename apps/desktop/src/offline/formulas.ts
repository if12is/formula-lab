/**
 * The offline formula slice: read formulas/versions/lines from the mirror, and make local edits that go through the outbox.
 * Rules repeated from the server (the server stays the authority and re-checks on push):
 *  - an approved version and its lines can never be changed (also enforced by SQLite triggers);
 *  - version N > 1 needs a reason;
 *  - a new draft is a NEW version (version number + 1) copied from the previous one; nothing is edited in place on an approved one;
 *  - the percentages stay decimal strings, validated as plain decimals in 0..100; a q.s. line carries no percentage.
 * Ids and the clock are passed in (no hidden randomness or time).
 */
import { dec } from '@fl/engine';
import { getMeta, transaction, type Db } from '../db/database';
import { deleteRecord, saveRecord } from '../sync/outbox';
import { toWire, type WireRow } from '../db/mirror';
import { isPlainDecimal } from './decimal';
import { versionHash, type HashableLine } from './version-hash';

export class OfflineError extends Error {
  constructor(public readonly code: string, detail = '') {
    super(detail === '' ? code : `${code}: ${detail}`);
    this.name = 'OfflineError';
  }
}

export interface Clock {
  now: () => string;
  newId: () => string;
}

export interface LineInput {
  trade_material_id: string;
  percent_ww: string | null;
  is_qs: boolean;
  phase: string | null;
  addition_temp_c?: string | null;
}

export interface FormulaListItem {
  id: string;
  code: string;
  name: string;
  product_type: string;
  tier: string | null;
  latest_version: number | null;
  latest_status: string | null;
  pending: boolean;
}

export function listFormulas(db: Db, search = ''): FormulaListItem[] {
  const like = `%${search.replace(/[\\%_]/g, (c) => `\\${c}`)}%`;
  return db
    .prepare(
      `SELECT f.id, f.code, f.name, f.product_type, f.tier,
              (SELECT MAX(version) FROM formula_versions v WHERE v.formula_id = f.id) AS latest_version,
              (SELECT status FROM formula_versions v WHERE v.formula_id = f.id ORDER BY version DESC LIMIT 1) AS latest_status,
              EXISTS (SELECT 1 FROM outbox o WHERE o.status = 'pending' AND ((o.table_name = 'formulas' AND o.record_id = f.id)
                 OR (o.table_name = 'formula_versions' AND o.record_id IN (SELECT id FROM formula_versions WHERE formula_id = f.id)))) AS pending
         FROM formulas f
        WHERE f.code LIKE ? ESCAPE '\\' OR f.name LIKE ? ESCAPE '\\'
        ORDER BY f.code`,
    )
    .all(like, like)
    .map((r) => ({ ...(r as unknown as FormulaListItem), pending: Number((r as { pending: number }).pending) === 1 }));
}

export interface VersionDetail {
  id: string;
  version: number;
  status: string;
  hash: string;
  reason: string | null;
  lines: { id: string; line_no: number; trade_material_id: string; trade_name: string; percent_ww: string | null; is_qs: boolean; phase: string | null }[];
}

export function formulaDetail(db: Db, formulaId: string): { formula: WireRow; versions: VersionDetail[] } | null {
  const formula = db.prepare('SELECT * FROM formulas WHERE id = ?').get(formulaId) as Record<string, unknown> | undefined;
  if (formula === undefined) {
    return null;
  }
  const versions = db.prepare('SELECT * FROM formula_versions WHERE formula_id = ? ORDER BY version DESC').all(formulaId) as Record<string, unknown>[];
  return {
    formula: toWire('formulas', formula),
    versions: versions.map((v) => ({
      id: v.id as string,
      version: Number(v.version),
      status: v.status as string,
      hash: v.hash as string,
      reason: (v.reason as string | null) ?? null,
      lines: (
        db
          .prepare(
            `SELECT l.id, l.line_no, l.trade_material_id, COALESCE(m.trade_name, l.trade_material_id) AS trade_name, l.percent_ww, l.is_qs, l.phase
               FROM formula_lines l LEFT JOIN trade_materials m ON m.id = l.trade_material_id WHERE l.formula_version_id = ? ORDER BY l.line_no`,
          )
          .all(v.id as string) as Record<string, unknown>[]
      ).map((l) => ({ ...(l as object), line_no: Number(l.line_no), is_qs: Number(l.is_qs) === 1 }) as VersionDetail['lines'][number]),
    })),
  };
}

function validateLines(db: Db, lines: readonly LineInput[]): void {
  if (lines.length === 0) {
    throw new OfflineError('lines_required');
  }
  for (const l of lines) {
    if (l.is_qs) {
      if (l.percent_ww !== null) {
        throw new OfflineError('qs_line_has_percent');
      }
    } else if (l.percent_ww === null || !isPlainDecimal(l.percent_ww) || dec(l.percent_ww).lt(0) || dec(l.percent_ww).gt(100)) {
      throw new OfflineError('percent_invalid', String(l.percent_ww));
    }
    if (db.prepare('SELECT 1 FROM trade_materials WHERE id = ?').get(l.trade_material_id) === undefined) {
      throw new OfflineError('unknown_material', l.trade_material_id);
    }
  }
  if (lines.filter((l) => l.is_qs).length > 1) {
    throw new OfflineError('more_than_one_qs_line');
  }
}

function writeLines(db: Db, versionId: string, lines: readonly LineInput[], clock: Clock): string {
  const hashable: HashableLine[] = [];
  lines.forEach((l, i) => {
    const row: WireRow = {
      id: clock.newId(),
      formula_version_id: versionId,
      line_no: i + 1,
      trade_material_id: l.trade_material_id,
      percent_ww: l.percent_ww,
      is_qs: l.is_qs,
      phase: l.phase,
      addition_temp_c: l.addition_temp_c ?? null,
    };
    saveRecord(db, 'formula_lines', row, clock.now());
    hashable.push({ line_no: i + 1, trade_material_id: l.trade_material_id, percent_ww: l.percent_ww, is_qs: l.is_qs, phase: l.phase, addition_temp_c: l.addition_temp_c ?? null });
  });
  return versionHash(hashable);
}

export interface NewFormula {
  code: string;
  name: string;
  product_type: string;
  tier: string | null;
  lines: LineInput[];
}

/** A new formula with its version 1 draft and lines, all queued. */
export function createFormula(db: Db, input: NewFormula, clock: Clock): { formulaId: string; versionId: string } {
  const tenant = getMeta(db, 'tenant_id');
  if (tenant === null) {
    throw new OfflineError('no_tenant', 'pull a snapshot first');
  }
  validateLines(db, input.lines);
  if (db.prepare('SELECT 1 FROM formulas WHERE tenant_id = ? AND code = ?').get(tenant, input.code) !== undefined) {
    throw new OfflineError('code_taken', input.code);
  }
  const formulaId = clock.newId();
  const versionId = clock.newId();
  return transaction(db, () => {
    const now = clock.now();
    saveRecord(db, 'formulas', { id: formulaId, tenant_id: tenant, code: input.code, name: input.name, product_type: input.product_type, tier: input.tier, created_at: now, updated_at: now }, now);
    // the hash needs the lines, the version row needs the hash: lines are written after the version with a placeholder hash, then the row is saved again
    saveRecord(db, 'formula_versions', { id: versionId, formula_id: formulaId, version: 1, hash: '0'.repeat(64), status: 'draft', reason: null, parent_version_id: null, created_at: now }, now);
    const hash = writeLines(db, versionId, input.lines, clock);
    saveRecord(db, 'formula_versions', { id: versionId, formula_id: formulaId, version: 1, hash, status: 'draft', reason: null, parent_version_id: null, created_at: now }, now);
    return { formulaId, versionId };
  });
}

/** A new draft version (latest + 1) with new lines. Needs a reason. The previous versions are untouched. */
export function addDraftVersion(db: Db, formulaId: string, lines: LineInput[], reason: string, clock: Clock): string {
  const latest = db.prepare('SELECT id, version FROM formula_versions WHERE formula_id = ? ORDER BY version DESC LIMIT 1').get(formulaId) as { id: string; version: number } | undefined;
  if (latest === undefined) {
    throw new OfflineError('unknown_formula', formulaId);
  }
  if (reason.trim() === '') {
    throw new OfflineError('reason_required');
  }
  validateLines(db, lines);
  const versionId = clock.newId();
  return transaction(db, () => {
    const now = clock.now();
    const base = { id: versionId, formula_id: formulaId, version: Number(latest.version) + 1, status: 'draft', reason, parent_version_id: latest.id, created_at: now };
    saveRecord(db, 'formula_versions', { ...base, hash: '0'.repeat(64) }, now);
    const hash = writeLines(db, versionId, lines, clock);
    saveRecord(db, 'formula_versions', { ...base, hash }, now);
    return versionId;
  });
}

/** Replaces the lines of a DRAFT version. An approved version is refused (here and by the SQLite trigger). */
export function replaceDraftLines(db: Db, versionId: string, lines: LineInput[], clock: Clock): void {
  const version = db.prepare('SELECT * FROM formula_versions WHERE id = ?').get(versionId) as Record<string, unknown> | undefined;
  if (version === undefined) {
    throw new OfflineError('unknown_version', versionId);
  }
  if (version.status === 'approved') {
    throw new OfflineError('approved_version_immutable', versionId);
  }
  validateLines(db, lines);
  transaction(db, () => {
    const now = clock.now();
    for (const old of db.prepare('SELECT id FROM formula_lines WHERE formula_version_id = ?').all(versionId) as { id: string }[]) {
      deleteRecord(db, 'formula_lines', old.id, now);
    }
    const hash = writeLines(db, versionId, lines, clock);
    saveRecord(db, 'formula_versions', { ...toWire('formula_versions', version), hash }, now);
  });
}

export interface NewPrice {
  trade_material_id: string;
  amount: string;
  currency: string;
  per_unit: string;
  quoted_on: string;
  source_id: string;
  confidence: string;
}

const CONFIDENCES = ['L1_coa_batch', 'L2_supplier_tds', 'L3_standard', 'L4_regulatory_db', 'L5_reference', 'L6_community', 'L7_estimate'];

/** A new price quote (a quote is never edited, a new one is added). Source and confidence are required; nothing defaults. */
export function addPrice(db: Db, input: NewPrice, clock: Clock): string {
  if (!isPlainDecimal(input.amount) || input.amount.startsWith('-')) {
    throw new OfflineError('amount_invalid', input.amount);
  }
  if (!CONFIDENCES.includes(input.confidence)) {
    throw new OfflineError('confidence_invalid', input.confidence);
  }
  if (!/^\d{4}-\d{2}-\d{2}$/.test(input.quoted_on)) {
    throw new OfflineError('date_invalid', input.quoted_on);
  }
  if (db.prepare('SELECT 1 FROM sources WHERE id = ?').get(input.source_id) === undefined) {
    throw new OfflineError('unknown_source', input.source_id);
  }
  if (db.prepare('SELECT 1 FROM trade_materials WHERE id = ?').get(input.trade_material_id) === undefined) {
    throw new OfflineError('unknown_material', input.trade_material_id);
  }
  const now = clock.now();
  const id = clock.newId();
  saveRecord(db, 'prices', { id, tenant_id: getMeta(db, 'tenant_id'), sanad_supplier_uuid: null, fx_rate: null, fx_source: null, created_at: now, updated_at: now, ...input }, now);
  return id;
}
