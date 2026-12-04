/**
 * The SQLite mirror schema (D-08). ONE definition file, db/mirror-schema.json, describes the subset of the PostgreSQL schema that
 * is mirrored offline; the SQLite DDL is generated from it here, and the PostgreSQL side is checked against the same file by
 * apps/api/tests/Feature/Desktop/MirrorSchemaDriftTest.php. Nothing else in the app writes a table or column name by hand.
 */
import schemaJson from '../../db/mirror-schema.json' with { type: 'json' };

export type MirrorType = 'uuid' | 'string' | 'text' | 'decimal' | 'integer' | 'boolean' | 'date' | 'timestamp';

export interface MirrorColumn {
  name: string;
  type: MirrorType;
  nullable: boolean;
  note?: string;
}

export interface MirrorTable {
  /** True when the first slice allows local edits (they go through the outbox). */
  mutable: boolean;
  columns: MirrorColumn[];
  /** PostgreSQL columns that are deliberately not mirrored, with the reason. */
  excluded: Record<string, string>;
}

export interface MirrorSchema {
  schemaVersion: number;
  tables: Record<string, MirrorTable>;
}

export const MIRROR_SCHEMA = schemaJson as unknown as MirrorSchema;

/** Parents before children (the order of the definition file): the order rows are applied in a pull. */
export const MIRROR_TABLES: readonly string[] = Object.keys(MIRROR_SCHEMA.tables);

export function tableOf(name: string): MirrorTable {
  const table = MIRROR_SCHEMA.tables[name];
  if (table === undefined) {
    throw new Error(`not a mirrored table: ${name}`);
  }
  return table;
}

const SQL_TYPE: Record<MirrorType, string> = {
  uuid: 'TEXT',
  string: 'TEXT',
  text: 'TEXT',
  // exact decimals travel and are stored as strings: SQLite NUMERIC/REAL would round-trip through a float
  decimal: 'TEXT',
  integer: 'INTEGER',
  boolean: 'INTEGER',
  date: 'TEXT',
  timestamp: 'TEXT',
};

function columnSql(c: MirrorColumn): string {
  const check = c.type === 'boolean' ? ` CHECK (${quote(c.name)} IN (0, 1))` : '';
  return `${quote(c.name)} ${SQL_TYPE[c.type]}${c.nullable ? '' : ' NOT NULL'}${check}`;
}

export function quote(identifier: string): string {
  if (!/^[a-z_][a-z0-9_]*$/.test(identifier)) {
    throw new Error(`unsafe identifier: ${identifier}`);
  }
  return `"${identifier}"`;
}

/** CREATE TABLE statements of the mirror, in dependency order. Primary key is `id` everywhere. */
export function mirrorDdl(): string[] {
  return MIRROR_TABLES.map((name) => {
    const cols = tableOf(name).columns.map(columnSql);
    return `CREATE TABLE ${quote(name)} (\n  ${cols.join(',\n  ')},\n  PRIMARY KEY ("id")\n)`;
  });
}

/** A row as it travels over the wire / is hashed: booleans as booleans, integers as JS numbers, everything else string or null. */
export type WireRow = Record<string, string | number | boolean | null>;

/** SQLite row -> wire row (INTEGER 0/1 back to boolean for boolean columns). */
export function toWire(table: string, row: Record<string, unknown>): WireRow {
  const out: WireRow = {};
  for (const col of tableOf(table).columns) {
    const v = row[col.name];
    if (v === undefined || v === null) {
      out[col.name] = null;
    } else if (col.type === 'boolean') {
      out[col.name] = Number(v) === 1;
    } else if (col.type === 'integer') {
      out[col.name] = Number(v);
    } else {
      out[col.name] = String(v);
    }
  }
  return out;
}

/** Wire row -> SQLite parameters (booleans to 0/1). Validates nullability and types; rejects JS floats for decimals. */
export function toSql(table: string, row: WireRow): Record<string, string | number | null> {
  const out: Record<string, string | number | null> = {};
  for (const col of tableOf(table).columns) {
    const v = row[col.name];
    if (v === undefined || v === null) {
      if (!col.nullable) {
        throw new Error(`${table}.${col.name} is required`);
      }
      out[col.name] = null;
      continue;
    }
    switch (col.type) {
      case 'boolean':
        if (typeof v !== 'boolean') {
          throw new Error(`${table}.${col.name} must be a boolean`);
        }
        out[col.name] = v ? 1 : 0;
        break;
      case 'integer':
        if (typeof v !== 'number' || !Number.isSafeInteger(v)) {
          throw new Error(`${table}.${col.name} must be an integer`);
        }
        out[col.name] = v;
        break;
      default:
        if (typeof v !== 'string') {
          throw new Error(`${table}.${col.name} must be a string (decimals travel as strings)`);
        }
        out[col.name] = v;
    }
  }
  const unknown = Object.keys(row).filter((k) => !tableOf(table).columns.some((c) => c.name === k));
  if (unknown.length > 0) {
    throw new Error(`${table}: unknown column(s) ${unknown.join(', ')}`);
  }
  return out;
}
