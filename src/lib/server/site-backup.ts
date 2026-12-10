import "server-only";
import { createHash } from "node:crypto";
import { readdir, readFile, stat } from "node:fs/promises";
import path from "node:path";
import JSZip from "jszip";
import { gzipSync } from "node:zlib";
import { buildDbDumpSql, formatBytes, istStamp } from "./db-backup";
import { deleteObject, listKeys, putObject, s3Configured, signedUrl } from "./s3";

export const SITE_BACKUP_PREFIX = "backups/site/";
export const SITE_BACKUP_FORMAT = "vishnuit-site-backup";
export const SITE_BACKUP_VERSION = 1;

/** Skip secrets, build junk, and huge deps when packing the site tree. */
const SKIP_DIRS = new Set([
  ".git",
  "node_modules",
  ".next",
  ".vercel",
  ".turbo",
  "coverage",
  "dist",
  ".ashwa-releases",
  ".cursor",
  "AgentStores",
]);

const SKIP_FILE_NAMES = new Set([".DS_Store", "Thumbs.db"]);
const SKIP_FILE_SUFFIXES = [".pem", ".key", ".p12", ".pfx"];

/** Soft cap so serverless memory stays sane (~80 MB of file bytes before zip). */
const MAX_SITE_BYTES = 80 * 1024 * 1024;
const MAX_SITE_FILES = 4000;

export type SiteBackupItem = {
  key: string;
  file: string;
  date: string;
  stamp: string;
  bytes: number;
  modified?: string;
  kind: "site";
};

export function siteBackupKey(date: string, stamp: string) {
  return `${SITE_BACKUP_PREFIX}${date}/vishnuit-site-${stamp}.zip`;
}

export function siteManifestKey(date: string, stamp: string) {
  return `${SITE_BACKUP_PREFIX}${date}/vishnuit-site-${stamp}.json`;
}

export function isSiteBackupKey(key: string) {
  return /^backups\/site\/\d{4}-\d{2}-\d{2}\/vishnuit-site-\d{8}-\d{6}\.zip$/.test(key);
}

function shouldSkipFile(name: string) {
  if (SKIP_FILE_NAMES.has(name)) return true;
  if (name === ".env" || name.startsWith(".env.")) return true;
  if (SKIP_FILE_SUFFIXES.some((s) => name.toLowerCase().endsWith(s))) return true;
  return false;
}

async function collectSiteFiles(root: string) {
  const files: { rel: string; abs: string; bytes: number }[] = [];
  let total = 0;
  let truncated = false;

  async function walk(dir: string, relBase: string) {
    if (truncated || files.length >= MAX_SITE_FILES) return;
    let entries;
    try {
      entries = await readdir(dir, { withFileTypes: true });
    } catch {
      return;
    }
    for (const ent of entries) {
      if (truncated || files.length >= MAX_SITE_FILES) return;
      const name = ent.name;
      if (ent.isDirectory()) {
        if (SKIP_DIRS.has(name) || name.startsWith(".")) continue;
        await walk(path.join(dir, name), relBase ? `${relBase}/${name}` : name);
        continue;
      }
      if (!ent.isFile()) continue;
      if (shouldSkipFile(name)) continue;
      const abs = path.join(dir, name);
      let size = 0;
      try {
        size = (await stat(abs)).size;
      } catch {
        continue;
      }
      if (size <= 0) continue;
      if (total + size > MAX_SITE_BYTES) {
        truncated = true;
        return;
      }
      const rel = relBase ? `${relBase}/${name}` : name;
      files.push({ rel: rel.replace(/\\/g, "/"), abs, bytes: size });
      total += size;
    }
  }

  await walk(root, "");
  return { files, totalBytes: total, truncated };
}

/** Full site tree + full MySQL dump as one ZIP on S3 under backups/site/YYYY-MM-DD/. */
export async function createSiteBackup() {
  if (!s3Configured()) throw new Error("S3 is not configured.");
  const now = new Date();
  const { date, stamp } = istStamp(now);
  const zip = new JSZip();

  const { sql, tables, database } = await buildDbDumpSql();
  const sqlGz = gzipSync(Buffer.from(sql, "utf8"), { level: 9 });
  const dbFile = `vishnuit-full-${stamp}.sql.gz`;
  zip.folder("database")!.file(dbFile, sqlGz);
  zip.folder("database")!.file(
    "manifest.json",
    JSON.stringify(
      {
        format: "vishnuit-db-dump",
        version: 1,
        database,
        file: dbFile,
        bytes: sqlGz.length,
        sqlBytes: Buffer.byteLength(sql, "utf8"),
        tables,
        generatedAt: now.toISOString(),
      },
      null,
      2,
    ),
  );

  const root = process.cwd();
  const { files, totalBytes, truncated } = await collectSiteFiles(root);
  const siteFolder = zip.folder("site")!;
  let packed = 0;
  for (const f of files) {
    try {
      const buf = await readFile(f.abs);
      siteFolder.file(f.rel, buf);
      packed++;
    } catch {
      /* skip unreadable */
    }
  }

  const sha = createHash("sha256");
  // Hash after generate — compute from final buffer below.

  const key = siteBackupKey(date, stamp);
  const mKey = siteManifestKey(date, stamp);
  const manifest = {
    format: SITE_BACKUP_FORMAT,
    version: SITE_BACKUP_VERSION,
    key,
    generatedAt: now.toISOString(),
    dateFolder: date,
    stamp,
    database: {
      name: database,
      file: `database/${dbFile}`,
      tables: tables.length,
      sqlBytes: Buffer.byteLength(sql, "utf8"),
      gzipBytes: sqlGz.length,
    },
    site: {
      rootHint: path.basename(root),
      filesPacked: packed,
      bytesPacked: totalBytes,
      truncated,
      skipped: ["node_modules", ".next", ".git", ".env*", "secrets"],
      note: "Store media stays on S3 (catalog/). Restore DB from database/*.sql.gz then redeploy site/.",
    },
  };
  zip.file("manifest.json", JSON.stringify(manifest, null, 2));
  zip.file(
    "RESTORE.md",
    [
      "# Vishnuit site backup",
      "",
      "1. Unzip this archive.",
      "2. Restore MySQL: `gunzip -c database/vishnuit-full-*.sql.gz | mysql -h HOST -P PORT -u USER -p DBNAME`",
      "3. Deploy the `site/` tree (install deps with `npm ci`, set env, `npm run build`).",
      "4. Point the app at the same S3 bucket for catalog media, or re-upload assets.",
      "",
      `Generated: ${now.toISOString()} (UTC)`,
      "",
    ].join("\n"),
  );

  const body = await zip.generateAsync({ type: "nodebuffer", compression: "DEFLATE", compressionOptions: { level: 6 } });
  sha.update(body);
  const sha256 = sha.digest("hex");
  await putObject(key, body, "application/zip", { longTimeout: true });
  const fullManifest = { ...manifest, bytes: body.length, sha256, sizeLabel: formatBytes(body.length) };
  await putObject(mKey, Buffer.from(JSON.stringify(fullManifest, null, 2)), "application/json", { longTimeout: true });
  return { ...fullManifest, file: key.split("/").pop()!, date, kind: "site" as const };
}

export async function listSiteBackups(max = 100): Promise<SiteBackupItem[]> {
  if (!s3Configured()) return [];
  const keys = await listKeys(SITE_BACKUP_PREFIX, 500);
  const items: SiteBackupItem[] = [];
  for (const o of keys) {
    if (!o.key.endsWith(".zip")) continue;
    const m = o.key.match(/^backups\/site\/(\d{4}-\d{2}-\d{2})\/(vishnuit-site-(\d{8}-\d{6})\.zip)$/);
    if (!m) continue;
    items.push({
      key: o.key,
      file: m[2],
      date: m[1],
      stamp: m[3],
      bytes: o.size,
      modified: o.modified?.toISOString(),
      kind: "site",
    });
  }
  items.sort((a, b) => (a.stamp < b.stamp ? 1 : a.stamp > b.stamp ? -1 : 0));
  return items.slice(0, max);
}

export async function signedSiteBackupUrl(key: string, seconds = 300) {
  if (!isSiteBackupKey(key)) throw new Error("Invalid site backup key.");
  const name = key.split("/").pop() || "vishnuit-site.zip";
  return signedUrl(key, seconds, name, "attachment");
}

export async function deleteSiteBackup(key: string) {
  if (!isSiteBackupKey(key)) throw new Error("Invalid site backup key.");
  await deleteObject(key);
  const json = key.replace(/\.zip$/, ".json");
  await deleteObject(json).catch(() => {});
  return true;
}
