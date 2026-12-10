import "server-only";
import { gzipSync } from "node:zlib";
import { pool } from "./db";
import { deleteObject, listKeys, putObject, s3Configured, signedUrl } from "./s3";

export const DB_BACKUP_PREFIX = "backups/db/";
export const DB_BACKUP_FORMAT = "vishnuit-db-dump";

export type DbBackupItem = {
  key: string;
  file: string;
  date: string;
  stamp: string;
  bytes: number;
  modified?: string;
  sqlBytes?: number;
  tables?: number;
  kind: "db";
};

/** Asia/Kolkata calendar stamp for folder + filename. */
export function istStamp(d = new Date()) {
  const parts = new Intl.DateTimeFormat("en-CA", {
    timeZone: "Asia/Kolkata",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    hour12: false,
  }).formatToParts(d);
  const g = (t: string) => parts.find((p) => p.type === t)?.value ?? "00";
  const date = `${g("year")}-${g("month")}-${g("day")}`;
  const stamp = `${g("year")}${g("month")}${g("day")}-${g("hour")}${g("minute")}${g("second")}`;
  return { date, stamp };
}

function sqlLiteral(v: unknown): string {
  if (v === null || v === undefined) return "NULL";
  if (Buffer.isBuffer(v)) return `X'${v.toString("hex")}'`;
  if (v instanceof Date) return `'${v.toISOString().slice(0, 19).replace("T", " ")}'`;
  if (typeof v === "number") return Number.isFinite(v) ? String(v) : "NULL";
  if (typeof v === "bigint") return String(v);
  if (typeof v === "boolean") return v ? "1" : "0";
  return `'${String(v).replace(/\\/g, "\\\\").replace(/'/g, "\\'").replace(/\n/g, "\\n").replace(/\r/g, "\\r").replace(/\u0000/g, "")}'`;
}

/** Full MySQL dump of the configured database (schema + data), gzipped. */
export async function buildDbDumpSql(): Promise<{ sql: string; tables: string[]; database: string }> {
  const db = process.env.DB_NAME || "vishnuit";
  const c = await pool().getConnection();
  try {
    const [tableRows] = await c.query(
      `SELECT TABLE_NAME AS name, TABLE_TYPE AS type FROM information_schema.tables WHERE table_schema=? ORDER BY TABLE_TYPE DESC, TABLE_NAME`,
      [db],
    );
    const tables = tableRows as { name: string; type: string }[];
    const now = new Date();
    const { date } = istStamp(now);
    let sql = "";
    sql += `-- Vishnuit full DB dump\n`;
    sql += `-- Generated: ${now.toISOString()} (UTC) / ${date} Asia/Kolkata\n`;
    sql += `-- Database: ${db}\n\n`;
    sql += `SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n`;
    sql += `CREATE DATABASE IF NOT EXISTS \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nUSE \`${db}\`;\n\n`;

    const names: string[] = [];
    for (const t of tables) {
      names.push(t.name);
      if (t.type === "VIEW") {
        const [vrows] = await c.query(`SHOW CREATE VIEW \`${t.name}\``);
        const createView = (vrows as Record<string, string>[])[0]?.["Create View"];
        if (createView) sql += `DROP VIEW IF EXISTS \`${t.name}\`;\n${createView};\n\n`;
        continue;
      }
      const [trows] = await c.query(`SHOW CREATE TABLE \`${t.name}\``);
      const createTable = (trows as Record<string, string>[])[0]?.["Create Table"];
      if (!createTable) continue;
      sql += `DROP TABLE IF EXISTS \`${t.name}\`;\n${createTable};\n\n`;
      const [rows] = await c.query(`SELECT * FROM \`${t.name}\``);
      const list = rows as Record<string, unknown>[];
      if (!list.length) {
        sql += `-- ${t.name}: 0 rows\n\n`;
        continue;
      }
      const cols = Object.keys(list[0]);
      const colList = cols.map((col) => `\`${col}\``).join(", ");
      for (let i = 0; i < list.length; i += 100) {
        const part = list.slice(i, i + 100);
        const values = part.map((r) => `(${cols.map((col) => sqlLiteral(r[col])).join(",")})`).join(",\n");
        sql += `INSERT INTO \`${t.name}\` (${colList}) VALUES\n${values};\n`;
      }
      sql += `\n-- ${t.name}: ${list.length} rows\n\n`;
    }
    sql += `SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n`;
    return { sql, tables: names, database: db };
  } finally {
    c.release();
  }
}

export function backupKey(date: string, stamp: string) {
  return `${DB_BACKUP_PREFIX}${date}/vishnuit-full-${stamp}.sql.gz`;
}

export function manifestKey(date: string, stamp: string) {
  return `${DB_BACKUP_PREFIX}${date}/vishnuit-full-${stamp}.json`;
}

/** Create a full dump and upload to S3 under backups/db/YYYY-MM-DD/. */
export async function createDbBackup() {
  if (!s3Configured()) throw new Error("S3 is not configured.");
  const { sql, tables, database } = await buildDbDumpSql();
  const now = new Date();
  const { date, stamp } = istStamp(now);
  const gz = gzipSync(Buffer.from(sql, "utf8"), { level: 9 });
  const key = backupKey(date, stamp);
  const mKey = manifestKey(date, stamp);
  await putObject(key, gz, "application/gzip");
  const manifest = {
    format: DB_BACKUP_FORMAT,
    version: 1,
    database,
    key,
    bytes: gz.length,
    sqlBytes: Buffer.byteLength(sql, "utf8"),
    generatedAt: now.toISOString(),
    dateFolder: date,
    stamp,
    tables,
  };
  await putObject(mKey, Buffer.from(JSON.stringify(manifest, null, 2)), "application/json");
  return { ...manifest, file: key.split("/").pop()!, date, kind: "db" as const };
}

/** List dumps on S3, newest first, grouped conceptually by date folder. */
export async function listDbBackups(max = 100): Promise<DbBackupItem[]> {
  if (!s3Configured()) return [];
  const keys = await listKeys(DB_BACKUP_PREFIX, 500);
  const items: DbBackupItem[] = [];
  for (const o of keys) {
    if (!o.key.endsWith(".sql.gz")) continue;
    const m = o.key.match(/^backups\/db\/(\d{4}-\d{2}-\d{2})\/(vishnuit-full-(\d{8}-\d{6})\.sql\.gz)$/);
    if (!m) continue;
    items.push({
      key: o.key,
      file: m[2],
      date: m[1],
      stamp: m[3],
      bytes: o.size,
      modified: o.modified?.toISOString(),
      kind: "db",
    });
  }
  items.sort((a, b) => (a.stamp < b.stamp ? 1 : a.stamp > b.stamp ? -1 : 0));
  return items.slice(0, max);
}

export function isDbBackupKey(key: string) {
  return /^backups\/db\/\d{4}-\d{2}-\d{2}\/vishnuit-full-\d{8}-\d{6}\.sql\.gz$/.test(key);
}

export async function signedDbBackupUrl(key: string, seconds = 300) {
  if (!isDbBackupKey(key)) throw new Error("Invalid backup key.");
  const name = key.split("/").pop() || "vishnuit.sql.gz";
  return signedUrl(key, seconds, name, "attachment");
}

export async function deleteDbBackup(key: string) {
  if (!isDbBackupKey(key)) throw new Error("Invalid backup key.");
  await deleteObject(key);
  const json = key.replace(/\.sql\.gz$/, ".json");
  await deleteObject(json).catch(() => {});
  return true;
}

export function formatBytes(n: number) {
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}
