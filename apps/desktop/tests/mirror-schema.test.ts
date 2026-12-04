import { describe, expect, it } from 'vitest';
import { openDatabase } from '../src/db/database';
import { MIRROR_SCHEMA, MIRROR_TABLES, mirrorDdl, quote, toSql, toWire } from '../src/db/mirror';

describe('D-08 mirror schema: SQLite side', () => {
  const db = openDatabase(':memory:');

  it('creates exactly the mirrored tables plus the desktop-only sync tables', () => {
    const names = (db.prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name").all() as { name: string }[]).map((r) => r.name);
    expect(names).toEqual([...MIRROR_TABLES, 'conflicts', 'outbox', 'sync_base', 'sync_meta'].sort());
  });

  it('every mirrored column exists in SQLite with the declared nullability and a type that cannot hold a float for a decimal', () => {
    for (const [table, def] of Object.entries(MIRROR_SCHEMA.tables)) {
      const info = db.prepare(`PRAGMA table_info(${quote(table)})`).all() as { name: string; type: string; notnull: number; pk: number }[];
      expect(info.map((c) => c.name)).toEqual(def.columns.map((c) => c.name));
      for (const col of def.columns) {
        const actual = info.find((c) => c.name === col.name)!;
        expect(actual.notnull === 1 || actual.pk === 1, `${table}.${col.name} NOT NULL`).toBe(!col.nullable);
        expect(actual.type, `${table}.${col.name} type`).toBe(col.type === 'integer' || col.type === 'boolean' ? 'INTEGER' : 'TEXT');
      }
    }
  });

  it('the generated DDL is deterministic (one statement per table)', () => {
    expect(mirrorDdl()).toEqual(mirrorDdl());
    expect(mirrorDdl()).toHaveLength(MIRROR_TABLES.length);
  });

  it('parents come before children (foreign keys never point forward in the table order)', () => {
    const order = (t: string): number => MIRROR_TABLES.indexOf(t);
    const refs: [string, string][] = [['prices', 'trade_materials'], ['prices', 'sources'], ['exchange_rates', 'sources'], ['formulas', 'tenants'], ['formula_versions', 'formulas'], ['formula_lines', 'formula_versions']];
    for (const [child, parent] of refs) {
      expect(order(parent)).toBeLessThan(order(child));
    }
  });

  it('every excluded column carries a reason', () => {
    for (const [table, def] of Object.entries(MIRROR_SCHEMA.tables)) {
      for (const [col, reason] of Object.entries(def.excluded)) {
        expect(reason.trim(), `${table}.${col}`).not.toBe('');
        expect(def.columns.some((c) => c.name === col), `${table}.${col} is both mirrored and excluded`).toBe(false);
      }
    }
  });

  it('wire <-> sql conversion keeps booleans, integers and exact decimal text', () => {
    const wire = { id: 'x', formula_version_id: 'v', line_no: 3, trade_material_id: 'm', percent_ww: '12.3400', is_qs: false, phase: null, addition_temp_c: null };
    const sql = toSql('formula_lines', wire);
    expect(sql.is_qs).toBe(0);
    expect(sql.line_no).toBe(3);
    expect(sql.percent_ww).toBe('12.3400');
    expect(toWire('formula_lines', sql)).toEqual(wire);
  });

  it('rejects a JS number for a decimal column, a missing required value and an unknown column', () => {
    expect(() => toSql('formula_lines', { id: 'x', formula_version_id: 'v', line_no: 1, trade_material_id: 'm', percent_ww: 12.5 as unknown as string, is_qs: false, phase: null, addition_temp_c: null })).toThrow(/string/);
    expect(() => toSql('formula_lines', { id: 'x' })).toThrow(/required/);
    expect(() => toSql('tenants', { id: 'x', name: 'n', created_at: null, updated_at: null, extra: 'y' })).toThrow(/unknown column/);
  });
});
