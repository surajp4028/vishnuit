import "server-only";
import { createHash } from "node:crypto";
import { mkdir, readFile, unlink, writeFile } from "node:fs/promises";
import path from "node:path";
import { exec, query, queryOne } from "./db";
import { deleteObject, putObject, s3Configured, signedUrl } from "./s3";

/*
 * Ashwa (self-hosted PHP store) releases.
 * Zips live on S3 at ashwa/<version>/ashwa-<version>.zip. Without S3 creds (local dev only)
 * they go to .ashwa-releases/ in the project folder instead.
 * Installs poll GET /api/ashwa/releases/latest and download from /api/ashwa/releases/<version>/download.
 */

export type AshwaRelease = {
  id: number; version: string; changelog: string | null; min_php: string; sha256: string; size: number;
  storage: "s3" | "local"; file_key: string; is_latest: number; downloads: number; created_at: string;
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

/** The release /online-store offers: the pinned one when set and still present, else the latest. */
export async function publicRelease() {
  const cfg = await getDownloadConfig();
  if (!cfg.enabled) return { cfg, release: null };
  const release = (cfg.mode === "pinned" && cfg.version ? await releaseByVersion(cfg.version) : null) ?? (await latestRelease());
  return { cfg, release };
}

export async function createRelease(input: { version: string; changelog: string; minPhp: string; latest: boolean; zip: Buffer }) {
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
  await exec(
    "INSERT INTO ashwa_releases (version, changelog, min_php, sha256, size, storage, file_key, is_latest) VALUES (?,?,?,?,?,?,?,?)",
    [input.version, input.changelog || null, input.minPhp, sha256, input.zip.length, storage, key, input.latest ? 1 : 0],
  );
  return { sha256, storage };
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

/** Where to send a downloader: a short-lived S3 link, or the bytes themselves for local files. */
export async function releaseFile(r: AshwaRelease): Promise<{ redirect: string } | { body: Buffer }> {
  await exec("UPDATE ashwa_releases SET downloads=downloads+1 WHERE id=?", [r.id]).catch(() => {});
  if (r.storage === "s3") return { redirect: await signedUrl(r.file_key, 600, `ashwa-${r.version}.zip`) };
  return { body: await readFile(path.join(LOCAL_DIR, r.file_key)) };
}

export function publicJson(r: AshwaRelease, origin: string) {
  const download = `${origin}/api/ashwa/releases/${r.version}/download`;
  return {
    version: r.version, changelog: r.changelog ?? "", min_php: r.min_php, sha256: r.sha256, size: Number(r.size),
    released_at: r.created_at, latest: Boolean(Number(r.is_latest)), download_url: download, zip_url: download,
  };
}

/** Public URLs are built from the site URL when set, so links stay on vishnuit.co.in behind proxies. */
export function siteOrigin(req: Request) {
  const env = process.env.NEXT_PUBLIC_SITE_URL?.replace(/\/+$/, "");
  const reqOrigin = new URL(req.url).origin;
  if (process.env.NODE_ENV === "development" || !env) return reqOrigin;
  return env;
}
