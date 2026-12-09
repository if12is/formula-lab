/**
 * The small local API of the desktop app: everything the screens can do, as plain functions over the SQLite mirror and the
 * engine. The Electron main process exposes each method over IPC (src/electron/main.ts); tests call them directly.
 * No method opens a network connection: pull and push work on FILES the user picks (see plan/02-specs/desktop-offline.md).
 */
import { weighingSheet } from '@fl/engine';
import { getMeta, setMeta, type Db } from '../db/database';
import { offlineCostReport, type OfflineCostReport } from '../offline/cost';
import {
  addDraftVersion, addPrice, createFormula, formulaDetail, listFormulas, replaceDraftLines,
  type Clock, type FormulaListItem, type LineInput, type NewFormula, type NewPrice,
} from '../offline/formulas';
import { openConflicts, resolveConflict } from '../sync/conflicts';
import { applyPushResults, buildPushBatch, ensureDeviceId, type ApplyReport } from '../sync/outbox';
import { applyPull, type PullReport } from '../sync/pull';
import type { ConflictRecord, PushBatch, PushItemResult } from '../sync/types';
import { parseLicenseDate, verifyLicense, type LicenseCheck } from '../license/verify';

export interface AppConfig {
  /** Server public key for licenses (base64). Not a secret. */
  licensePublicKey: string | null;
  knownPlans: readonly string[];
  /** The license file text, or null when none is installed. */
  readLicense: () => string | null;
  /** Set only when the license is bound to a device (U-09 --device). */
  deviceId?: string | null;
  /** Hours of clock set-back tolerated (U-09); default is CLOCK_TOLERANCE_HOURS (24). */
  clockToleranceHours?: number;
}

export interface AppStatus {
  hasSnapshot: boolean;
  tenantId: string | null;
  snapshotId: string | null;
  pulledAt: string | null;
  datasetVersion: string | null;
  deviceId: string;
  counts: Record<'formulas' | 'trade_materials' | 'prices', number>;
  pendingChanges: number;
  openConflicts: number;
  license: LicenseCheck;
}

export class LocalApi {
  constructor(
    private readonly db: Db,
    private readonly clock: Clock,
    private readonly config: AppConfig,
  ) {
    ensureDeviceId(db, clock.newId);
  }

  status(): AppStatus {
    const count = (t: string): number => Number((this.db.prepare(`SELECT COUNT(*) AS n FROM ${t}`).get() as { n: number }).n);
    return {
      hasSnapshot: getMeta(this.db, 'snapshot_id') !== null,
      tenantId: getMeta(this.db, 'tenant_id'),
      snapshotId: getMeta(this.db, 'snapshot_id'),
      pulledAt: getMeta(this.db, 'pulled_at'),
      datasetVersion: getMeta(this.db, 'dataset_version'),
      deviceId: getMeta(this.db, 'device_id') as string,
      counts: { formulas: count('formulas'), trade_materials: count('trade_materials'), prices: count('prices') },
      pendingChanges: count("outbox WHERE status = 'pending'"),
      openConflicts: count('conflicts WHERE resolution IS NULL'),
      license: this.license(),
    };
  }

  /** Verifies the license against the injected clock and the high-water mark (the latest time this install has seen, kept in sync_meta). */
  license(): LicenseCheck {
    const now = new Date(this.clock.now());
    const stored = getMeta(this.db, 'license_high_water');
    const highWater = stored === null ? null : parseLicenseDate(stored);
    const check = this.verifyAt(now, highWater);
    // the mark only moves forward, and never while the clock is rolled back
    if (check.status !== 'clock_rolled_back' && (highWater === null || now.getTime() > highWater.getTime())) {
      setMeta(this.db, 'license_high_water', now.toISOString().replace(/\.\d{3}Z$/, 'Z'));
    }
    return check;
  }

  /** After an online verification gave a trusted time: it becomes the mark, which is the only way a rolled-back clock is cleared. */
  confirmOnlineTime(trustedNow: string): void {
    if (parseLicenseDate(trustedNow) === null) {
      throw new Error(`confirmOnlineTime needs a Y-m-dTH:i:sZ UTC time, got ${trustedNow}`);
    }
    setMeta(this.db, 'license_high_water', trustedNow);
  }

  private verifyAt(now: Date, highWater: Date | null): LicenseCheck {
    return verifyLicense({
      contents: this.config.readLicense(),
      publicKeyBase64: this.config.licensePublicKey,
      now,
      highWater,
      clockToleranceHours: this.config.clockToleranceHours,
      knownPlans: this.config.knownPlans,
      // the license's tenant claim is the tenant NAME (the server compares it with LICENSE_TENANT the same way)
      expectedTenant: this.tenantName(),
      // a license bound to a device (U-09 --device) is checked against the id this install already keeps for sync (sync_meta.device_id), so the owner reads the id from the
      // status screen and binds to it; an explicit config value (tests, a future hardware id) wins
      deviceId: this.config.deviceId ?? (getMeta(this.db, 'device_id') as string | null),
    });
  }

  private tenantName(): string | null {
    const id = getMeta(this.db, 'tenant_id');
    const row = id === null ? undefined : (this.db.prepare('SELECT name FROM tenants WHERE id = ?').get(id) as { name: string } | undefined);

    return row?.name ?? null;
  }

  materials(search = ''): { id: string; trade_name: string; grade: string | null; function: string | null; status: string; prices: number }[] {
    const like = `%${search.replace(/[\\%_]/g, (c) => `\\${c}`)}%`;
    return (
      this.db
        .prepare(
          `SELECT m.id, m.trade_name, m.grade, m.function, m.status, (SELECT COUNT(*) FROM prices p WHERE p.trade_material_id = m.id) AS prices
             FROM trade_materials m WHERE m.trade_name LIKE ? ESCAPE '\\' OR m.grade LIKE ? ESCAPE '\\' ORDER BY m.trade_name`,
        )
        .all(like, like) as { id: string; trade_name: string; grade: string | null; function: string | null; status: string; prices: number }[]
    ).map((r) => ({ ...r, prices: Number(r.prices) }));
  }

  formulas(search = ''): FormulaListItem[] {
    return listFormulas(this.db, search);
  }

  formula(id: string): ReturnType<typeof formulaDetail> {
    return formulaDetail(this.db, id);
  }

  costReport(versionId: string): OfflineCostReport {
    return offlineCostReport(this.db, versionId);
  }

  /** The weighing sheet of a version for a batch. The balance resolution is required input: no default is invented. */
  weighing(versionId: string, batchKg: string, resolutionG: string): ReturnType<typeof weighingSheet> {
    const lines = this.db.prepare('SELECT line_no, trade_material_id, percent_ww, is_qs, phase, addition_temp_c FROM formula_lines WHERE formula_version_id = ? ORDER BY line_no').all(versionId) as {
      line_no: number; trade_material_id: string; percent_ww: string | null; is_qs: number; phase: string | null; addition_temp_c: string | null;
    }[];
    return weighingSheet({
      batchMass: { value: batchKg, unit: 'kg' },
      resolutionG,
      lines: lines.map((l) => ({
        lineNo: String(l.line_no),
        materialId: l.trade_material_id,
        phase: l.phase,
        additionTempC: l.addition_temp_c,
        ...(l.percent_ww === null ? {} : { percentWW: l.percent_ww }),
        ...(Number(l.is_qs) === 1 ? { qs: true } : {}),
      })),
    });
  }

  createFormula(input: NewFormula): { formulaId: string; versionId: string } {
    return createFormula(this.db, input, this.clock);
  }

  addDraftVersion(formulaId: string, lines: LineInput[], reason: string): string {
    return addDraftVersion(this.db, formulaId, lines, reason, this.clock);
  }

  replaceDraftLines(versionId: string, lines: LineInput[]): void {
    replaceDraftLines(this.db, versionId, lines, this.clock);
  }

  addPrice(input: NewPrice): string {
    return addPrice(this.db, input, this.clock);
  }

  /** User action: apply a snapshot file's content. */
  pull(snapshot: unknown): PullReport {
    return applyPull(this.db, snapshot, this.clock.now());
  }

  /** User action: the pending changes as a batch to hand to the server (null when there are none). */
  pushBatch(): PushBatch | null {
    return buildPushBatch(this.db);
  }

  /** User action: record the server's answer to a batch. */
  recordPushResults(results: PushItemResult[]): ApplyReport {
    return applyPushResults(this.db, results, this.clock.now());
  }

  conflicts(): ConflictRecord[] {
    return openConflicts(this.db);
  }

  resolve(conflictId: number, choice: 'keep_server' | 'keep_local'): void {
    resolveConflict(this.db, conflictId, choice, this.clock.now());
  }
}
