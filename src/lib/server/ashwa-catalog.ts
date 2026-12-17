import "server-only";
import { createHash } from "node:crypto";
import { mkdir, readFile, unlink, writeFile } from "node:fs/promises";
import path from "node:path";
import { exec, query, queryOne } from "./db";
import { deleteObject, getObjectBytes, putObject, s3Configured } from "./s3";
import { siteOrigin } from "./ashwa-releases";
import { signPackage } from "./ashwa-signing";

/**
 * Theme and plugin packages stores install from the directory.
 * Files stay private on S3; cover images and zips are streamed by the catalog routes.
 */

export type CatalogKind = "theme" | "plugin";

export type CatalogRelease = {
  id: number;
  kind: CatalogKind;
  slug: string;
  name: string;
  version: string;
  author: string | null;
  description: string | null;
  category: string | null;
  changelog: string | null;
  sha256: string;
  size: number;
  storage: "s3" | "local";
  zip_key: string;
  cover_key: string;
  cover_type: string;
  created_at: string;
};

export const CATALOG_SEMVER = /^(0|[1-9]\d{0,3})\.(0|[1-9]\d{0,3})\.(0|[1-9]\d{0,3})$/;
export const CATALOG_SLUG = /^[a-z0-9][a-z0-9-]{0,40}$/;
export const MAX_THEME_ZIP = 4 * 1024 * 1024;
export const MAX_COVER = 2 * 1024 * 1024;

const LOCAL_DIR = path.join(process.cwd(), ".ashwa-catalog");
const THEME_FILES = ["style.css", "index.php", "functions.php", "header.php", "footer.php", "screenshot.png"];
const PLUGIN_FILES = ["plugin.json", "plugin.php"];

let ready: Promise<void> | null = null;

function ensureTable() {
  ready ??= exec(`CREATE TABLE IF NOT EXISTS ashwa_catalog (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(16) NOT NULL,
    slug VARCHAR(64) NOT NULL,
    name VARCHAR(160) NOT NULL,
    version VARCHAR(32) NOT NULL,
    author VARCHAR(160) NULL,
    description VARCHAR(500) NULL,
    category VARCHAR(40) NULL,
    changelog TEXT NULL,
    sha256 CHAR(64) NOT NULL,
    size INT NOT NULL,
    storage VARCHAR(8) NOT NULL,
    zip_key VARCHAR(400) NOT NULL,
    cover_key VARCHAR(400) NOT NULL,
    cover_type VARCHAR(40) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY kind_slug_version (kind, slug, version),
    INDEX kind_slug (kind, slug)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`).then(() => undefined);
  return ready;
}

export async function listCatalog() {
  await ensureTable();
  return query<CatalogRelease>("SELECT * FROM ashwa_catalog ORDER BY created_at DESC, id DESC LIMIT 200");
}

/** Every catalog row — used for the public manifest so older, still-current slugs are not dropped. */
export async function listAllCatalog() {
  await ensureTable();
  return query<CatalogRelease>("SELECT * FROM ashwa_catalog ORDER BY created_at DESC, id DESC");
}

export async function catalogById(id: number) {
  await ensureTable();
  return queryOne<CatalogRelease>("SELECT * FROM ashwa_catalog WHERE id=? LIMIT 1", [id]);
}

export async function catalogRelease(kind: CatalogKind, slug: string, version: string) {
  await ensureTable();
  return queryOne<CatalogRelease>(
    "SELECT * FROM ashwa_catalog WHERE kind=? AND slug=? AND version=? LIMIT 1",
    [kind, slug, version],
  );
}

export function compareSemver(a: string, b: string) {
  const pa = a.split(".").map(Number);
  const pb = b.split(".").map(Number);
  for (let i = 0; i < 3; i++) if ((pa[i] ?? 0) !== (pb[i] ?? 0)) return (pa[i] ?? 0) - (pb[i] ?? 0);
  return 0;
}

/** Newest published version of each slug. */
export function latestBySlug(rows: CatalogRelease[], kind: CatalogKind) {
  const best = new Map<string, CatalogRelease>();
  for (const row of rows) {
    if (row.kind !== kind) continue;
    const prev = best.get(row.slug);
    if (!prev || compareSemver(row.version, prev.version) > 0) best.set(row.slug, row);
  }
  return [...best.values()];
}

export function zipEntryNames(zip: Buffer): string[] {
  let eocd = -1;
  for (let i = zip.length - 22; i >= Math.max(0, zip.length - 65557); i--) {
    if (zip.readUInt32LE(i) === 0x06054b50) { eocd = i; break; }
  }
  if (eocd < 0) return [];
  const names: string[] = [];
  let p = zip.readUInt32LE(eocd + 16);
  for (let n = zip.readUInt16LE(eocd + 10); n > 0 && p + 46 <= zip.length && zip.readUInt32LE(p) === 0x02014b50; n--) {
    const nameLen = zip.readUInt16LE(p + 28);
    const extra = zip.readUInt16LE(p + 30);
    const comment = zip.readUInt16LE(p + 32);
    names.push(zip.toString("utf8", p + 46, p + 46 + nameLen).replace(/\\/g, "/"));
    p += 46 + nameLen + extra + comment;
  }
  return names;
}

/** Missing required theme files, looking at the style.css folder (root or one wrapper folder). */
export function missingThemeFiles(names: string[]): string[] {
  const style = names.find((n) => /^(?:[^/]+\/)?style\.css$/.test(n) && !n.startsWith("__MACOSX/"));
  if (!style) return THEME_FILES;
  const prefix = style.includes("/") ? style.slice(0, style.lastIndexOf("/") + 1) : "";
  return THEME_FILES.filter((file) => !names.includes(prefix + file));
}

/** Missing required plugin files, looking at the plugin.json folder (root or one wrapper folder). */
export function missingPluginFiles(names: string[]): string[] {
  const json = names.find((n) => /^(?:[^/]+\/)?plugin\.json$/.test(n) && !n.startsWith("__MACOSX/"));
  if (!json) return PLUGIN_FILES;
  const prefix = json.includes("/") ? json.slice(0, json.lastIndexOf("/") + 1) : "";
  return PLUGIN_FILES.filter((file) => !names.includes(prefix + file));
}

function folder(kind: CatalogKind) {
  return kind === "theme" ? "themes" : "plugins";
}

function catalogPublicOrigin(req?: Request) {
  const env = process.env.NEXT_PUBLIC_SITE_URL?.replace(/\/+$/, "");
  if (req) return siteOrigin(req);
  return env || "https://vishnuit.co.in";
}

export function publicItem(row: CatalogRelease, origin: string) {
  const base = `${origin}/api/ashwa/catalog/${folder(row.kind)}/${row.slug}`;
  const stamp = encodeURIComponent(String(row.created_at));
  const cover = `${base}/cover?v=${stamp}`;
  return {
    slug: row.slug,
    name: row.name,
    version: row.version,
    author: row.author ?? "Ashwa",
    description: row.description ?? "",
    category: row.category ?? (row.kind === "theme" ? "ecommerce" : "marketing"),
    tags: [row.category ?? row.kind],
    screenshot: cover,
    icon: `${cover}&role=icon`,
    zip_url: `${base}/${row.slug}-${row.version}.zip`,
    bundled: false,
    updated_at: String(row.created_at).slice(0, 10),
    changelog: row.changelog ?? "",
    sha256: row.sha256,
    size: Number(row.size),
    signature: signPackage(row.kind, row.slug, row.version, row.sha256, Number(row.size)),
  };
}

export async function manifestJson(req: Request) {
  const origin = siteOrigin(req);
  const rows = await listAllCatalog();
  return {
    themes: latestBySlug(rows, "theme").map((row) => publicItem(row, origin)),
    plugins: latestBySlug(rows, "plugin").map((row) => publicItem(row, origin)),
  };
}

function metaKeyFor(zipKey: string) {
  return zipKey.replace(/\.zip$/i, ".meta.json");
}

async function writePackageMeta(row: CatalogRelease) {
  const origin = catalogPublicOrigin();
  const item = publicItem(row, origin);
  const body = Buffer.from(JSON.stringify({
    kind: row.kind,
    slug: row.slug,
    name: row.name,
    version: row.version,
    author: row.author,
    description: row.description,
    category: row.category,
    changelog: row.changelog,
    sha256: row.sha256,
    size: Number(row.size),
    zip_key: row.zip_key,
    cover_key: row.cover_key,
    icon: item.icon,
    screenshot: item.screenshot,
    zip_url: item.zip_url,
  }, null, 2));
  await saveBytes(metaKeyFor(row.zip_key), body, "application/json");
}

async function writeStaticManifest() {
  const origin = catalogPublicOrigin();
  const rows = await listAllCatalog();
  const body = Buffer.from(JSON.stringify({
    themes: latestBySlug(rows, "theme").map((row) => publicItem(row, origin)),
    plugins: latestBySlug(rows, "plugin").map((row) => publicItem(row, origin)),
  }, null, 2));
  await saveBytes("ashwa-catalog/manifest.json", body, "application/json");
}

async function saveBytes(key: string, body: Buffer, contentType: string) {
  if (s3Configured()) {
    await putObject(key, body, contentType, { longTimeout: true });
    return "s3" as const;
  }
  await mkdir(path.dirname(path.join(LOCAL_DIR, key)), { recursive: true });
  await writeFile(path.join(LOCAL_DIR, key), body);
  return "local" as const;
}

async function removeKey(storage: "s3" | "local", key: string) {
  if (storage === "s3") await deleteObject(key);
  else await unlink(path.join(LOCAL_DIR, key)).catch(() => undefined);
}

export async function publishCatalog(input: {
  kind: CatalogKind;
  slug: string;
  name: string;
  version: string;
  author: string;
  description: string;
  category: string;
  changelog: string;
  zip: Buffer;
  cover: Buffer;
  coverType: string;
  replace: boolean;
}) {
  await ensureTable();
  const existing = await catalogRelease(input.kind, input.slug, input.version);
  if (existing && !input.replace) {
    return { error: `Version ${input.version} is already published. Tick replace, or bump the version so stores see an update.` as const };
  }
  const sha256 = createHash("sha256").update(input.zip).digest("hex");
  const base = `ashwa-catalog/${folder(input.kind)}/${input.slug}`;
  const zipKey = `${base}/${input.slug}-${input.version}.zip`;
  const ext = input.coverType.includes("png") ? "png" : input.coverType.includes("webp") ? "webp" : "jpg";
  const coverKey = `${base}/cover-${input.version}.${ext}`;
  const storage = await saveBytes(zipKey, input.zip, "application/zip");
  await saveBytes(coverKey, input.cover, input.coverType);
  if (existing) {
    if (existing.zip_key !== zipKey) {
      await removeKey(existing.storage, existing.zip_key);
      await removeKey(existing.storage, metaKeyFor(existing.zip_key));
    }
    if (existing.cover_key !== coverKey) await removeKey(existing.storage, existing.cover_key);
    await exec(
      `UPDATE ashwa_catalog SET name=?, author=?, description=?, category=?, changelog=?, sha256=?, size=?, storage=?, zip_key=?, cover_key=?, cover_type=?, created_at=NOW()
       WHERE id=?`,
      [input.name, input.author || null, input.description || null, input.category || null, input.changelog || null, sha256, input.zip.length, storage, zipKey, coverKey, input.coverType, existing.id],
    );
  } else {
    await exec(
      `INSERT INTO ashwa_catalog (kind, slug, name, version, author, description, category, changelog, sha256, size, storage, zip_key, cover_key, cover_type)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)`,
      [input.kind, input.slug, input.name, input.version, input.author || null, input.description || null, input.category || null, input.changelog || null, sha256, input.zip.length, storage, zipKey, coverKey, input.coverType],
    );
  }
  const row = await catalogRelease(input.kind, input.slug, input.version);
  if (row) {
    await writePackageMeta(row);
    await writeStaticManifest().catch(() => undefined);
  }
  return { ok: true as const, sha256, row };
}

export async function deleteCatalog(row: CatalogRelease) {
  await removeKey(row.storage, row.zip_key);
  await removeKey(row.storage, row.cover_key);
  await removeKey(row.storage, metaKeyFor(row.zip_key));
  await exec("DELETE FROM ashwa_catalog WHERE id=?", [row.id]);
  await writeStaticManifest().catch(() => undefined);
}

export async function catalogBytes(row: CatalogRelease, which: "zip" | "cover"): Promise<Buffer | null> {
  const key = which === "zip" ? row.zip_key : row.cover_key;
  if (row.storage === "s3") return getObjectBytes(key);
  return readFile(path.join(LOCAL_DIR, key)).catch(() => null);
}

export async function latestCatalog(kind: CatalogKind, slug: string) {
  await ensureTable();
  const rows = await query<CatalogRelease>("SELECT * FROM ashwa_catalog WHERE kind=? AND slug=?", [kind, slug]);
  return rows.sort((a, b) => compareSemver(b.version, a.version))[0] ?? null;
}
