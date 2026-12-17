import "server-only";
import { createHash } from "node:crypto";
import { mkdir, readFile, unlink, writeFile } from "node:fs/promises";
import path from "node:path";
import { inflateRawSync } from "node:zlib";
import { exec, query, queryOne } from "./db";
import { deleteObject, getObjectBytes, putObject, s3Configured, signedUrl } from "./s3";
import { signPackage } from "./ashwa-signing";

/*
 * Ashwa (self-hosted PHP store) releases.
 * Zips live on S3 at ashwa/<version>/ashwa-<version>.zip. Without S3 creds (local dev only)
 * they go to .ashwa-releases/ in the project folder instead.
 * Installs poll GET /api/ashwa/releases/latest and download from /api/ashwa/releases/<version>/download.
 */

export type AshwaRelease = {
  id: number; version: string; changelog: string | null; min_php: string; sha256: string; signature?: string | null; size: number;
  storage: "s3" | "local"; file_key: string; is_latest: number;
  auto_update?: number; scheduled_at?: string | null;
  downloads: number; created_at: string;
};

export type AshwaDownloadConfig = { enabled: boolean; mode: "latest" | "pinned"; version: string };
const DEFAULT_CONFIG: AshwaDownloadConfig = { enabled: true, mode: "latest", version: "" };
const CONFIG_KEY = "ashwa_download";

export const SEMVER = /^(0|[1-9]\d{0,3})\.(0|[1-9]\d{0,3})\.(0|[1-9]\d{0,3})$/;
export const MAX_ZIP = 4 * 1024 * 1024; // Vercel request body limit is ~4.5 MB
const LOCAL_DIR = path.join(process.cwd(), ".ashwa-releases");

export function compareSemver(a: string, b: string) {
  const pa = a.split(".").map(Number), pb = b.split(".").map(Number);
  for (let i = 0; i < 3; i++) if ((pa[i] ?? 0) !== (pb[i] ?? 0)) return (pa[i] ?? 0) - (pb[i] ?? 0);
  return 0;
}

export const listReleases = () => query<AshwaRelease>("SELECT * FROM ashwa_releases ORDER BY created_at DESC, id DESC LIMIT 200");
export const latestRelease = () => queryOne<AshwaRelease>("SELECT * FROM ashwa_releases WHERE is_latest=1 ORDER BY id DESC LIMIT 1");
export const releaseByVersion = (v: string) => queryOne<AshwaRelease>("SELECT * FROM ashwa_releases WHERE version=? LIMIT 1", [v]);

export async function getDownloadConfig(): Promise<AshwaDownloadConfig> {
  const row = await queryOne<{ v: unknown }>("SELECT v FROM settings WHERE k=?", [CONFIG_KEY]).catch(() => null);
  const raw = typeof row?.v === "string" ? JSON.parse(row.v) : row?.v;
  return { ...DEFAULT_CONFIG, ...(raw && typeof raw === "object" ? raw : {}) };
}

export async function setDownloadConfig(c: AshwaDownloadConfig) {
  await exec("REPLACE INTO settings (k, v) VALUES (?, ?)", [CONFIG_KEY, JSON.stringify(c)]);
}

/** The release /ashwa offers: the pinned one when set and still present, else the latest. */
export async function publicRelease() {
  const cfg = await getDownloadConfig();
  if (!cfg.enabled) return { cfg, release: null };
  const release = (cfg.mode === "pinned" && cfg.version ? await releaseByVersion(cfg.version) : null) ?? (await latestRelease());
  return { cfg, release };
}

/** Same name for every version so it unzips to a plain ashwa/ folder (e.g. localhost/ashwa). */
export const DOWNLOAD_NAME = "ashwa.zip";

/** ASHWA_VERSION declared in the zip's includes/bootstrap.php, or null if it can't be found. */
export function zipAshwaVersion(zip: Buffer): string | null {
  let eocd = -1;
  for (let i = zip.length - 22; i >= Math.max(0, zip.length - 65557); i--) if (zip.readUInt32LE(i) === 0x06054b50) { eocd = i; break; }
  if (eocd < 0) return null;
  let p = zip.readUInt32LE(eocd + 16);
  for (let n = zip.readUInt16LE(eocd + 10); n > 0 && zip.readUInt32LE(p) === 0x02014b50; n--) {
    const method = zip.readUInt16LE(p + 10), csize = zip.readUInt32LE(p + 20);
    const nameLen = zip.readUInt16LE(p + 28), extra = zip.readUInt16LE(p + 30), comment = zip.readUInt16LE(p + 32);
    const name = zip.toString("utf8", p + 46, p + 46 + nameLen);
    // Only the build script's layout counts: it unzips to a plain ashwa/ folder (not "ashwa 2", no __MACOSX).
    if (name === "ashwa/includes/bootstrap.php") {
      const local = zip.readUInt32LE(p + 42);
      const start = local + 30 + zip.readUInt16LE(local + 26) + zip.readUInt16LE(local + 28);
      const raw = zip.subarray(start, start + csize);
      const src = (method === 8 ? inflateRawSync(raw) : raw).toString("utf8");
      return src.match(/define\(\s*'ASHWA_VERSION'\s*,\s*'([^']+)'/)?.[1] ?? null;
    }
    p += 46 + nameLen + extra + comment;
  }
  return null;
}

export async function createRelease(input: {
  version: string; changelog: string; minPhp: string; latest: boolean; zip: Buffer;
  autoUpdate?: boolean; scheduledAtUtc?: Date | null;
}) {
  const sha256 = createHash("sha256").update(input.zip).digest("hex");
  const name = `ashwa-${input.version}.zip`;
  let storage: AshwaRelease["storage"], key: string;
  if (s3Configured()) {
    storage = "s3";
    key = await putObject(`ashwa/${input.version}/${name}`, input.zip, "application/zip");
  } else {
    storage = "local";
    await mkdir(path.join(LOCAL_DIR, input.version), { recursive: true });
    key = `${input.version}/${name}`;
    await writeFile(path.join(LOCAL_DIR, key), input.zip);
  }
  if (input.latest) await exec("UPDATE ashwa_releases SET is_latest=0");
  const auto = input.autoUpdate ? 1 : 0;
  const sched = input.scheduledAtUtc
    ? input.scheduledAtUtc.toISOString().slice(0, 19).replace("T", " ")
    : null;
  // Signed where the key lives (the publish script on the owner's machine); the web server only serves it.
  const signature = signPackage("release", "ashwa", input.version, sha256, input.zip.length) ?? null;
  await exec(
    "INSERT INTO ashwa_releases (version, changelog, min_php, sha256, signature, size, storage, file_key, is_latest, auto_update, scheduled_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
    [input.version, input.changelog || null, input.minPhp, sha256, signature, input.zip.length, storage, key, input.latest ? 1 : 0, auto, sched],
  );
  const row = await releaseByVersion(input.version);
  return { sha256, storage, id: row?.id ?? 0, release: row };
}

export async function markLatest(id: number) {
  await exec("UPDATE ashwa_releases SET is_latest=(id=?)", [id]);
}

export async function deleteRelease(r: AshwaRelease): Promise<{ ok: boolean; error?: string }> {
  const res = r.storage === "s3"
    ? await deleteObject(r.file_key)
    : await unlink(path.join(LOCAL_DIR, r.file_key)).then(() => ({ ok: true }), () => ({ ok: true }));
  await exec("DELETE FROM ashwa_releases WHERE id=?", [r.id]);
  return res;
}

/**
 * Where to send a downloader: a short-lived S3 link, or the bytes themselves.
 * Ashwa's updater only follows redirects to the update host, so `direct` streams S3 bytes too.
 */
export async function releaseFile(r: AshwaRelease, opts?: { direct?: boolean }): Promise<{ redirect: string } | { body: Buffer } | null> {
  await exec("UPDATE ashwa_releases SET downloads=downloads+1 WHERE id=?", [r.id]).catch(() => {});
  if (r.storage === "s3") {
    if (!opts?.direct) return { redirect: await signedUrl(r.file_key, 600, DOWNLOAD_NAME, "attachment") };
    const body = await getObjectBytes(r.file_key);
    return body ? { body } : null;
  }
  return { body: await readFile(path.join(LOCAL_DIR, r.file_key)) };
}

export function publicJson(r: AshwaRelease, origin: string) {
  const download = `${origin}/api/ashwa/releases/${r.version}/download`;
  const scheduled = r.scheduled_at
    ? (String(r.scheduled_at).includes("T")
        ? new Date(String(r.scheduled_at)).toISOString()
        : new Date(String(r.scheduled_at).replace(" ", "T") + "Z").toISOString())
    : null;
  return {
    version: r.version, changelog: r.changelog ?? "", min_php: r.min_php, sha256: r.sha256, size: Number(r.size),
    released_at: r.created_at, latest: Boolean(Number(r.is_latest)), download_url: download, zip_url: download,
    auto_update: Boolean(Number(r.auto_update ?? 0)),
    scheduled_at: scheduled,
    signature: r.signature || signPackage("release", "ashwa", r.version, r.sha256, Number(r.size)),
  };
}

/** Public URLs are built from the site URL when set, so links stay on vishnuit.co.in behind proxies. */
export function siteOrigin(req: Request) {
  const env = process.env.NEXT_PUBLIC_SITE_URL?.replace(/\/+$/, "");
  const reqOrigin = new URL(req.url).origin;
  if (process.env.NODE_ENV === "development" || !env) return reqOrigin;
  return env;
}
