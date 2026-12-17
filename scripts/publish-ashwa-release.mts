/**
 * Publish a built Ashwa zip as a Vishnuit release (S3 + ashwa_releases).
 * Usage:
 *   npx tsx --env-file=.env.vercel scripts/publish-ashwa-release.mts \
 *     --zip /path/to/ashwa-1.0.1.zip --version 1.0.1 --changelog "..." [--replace]
 */
import { createRequire } from "node:module";
import { readFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";
import path from "node:path";

const require = createRequire(import.meta.url);
const Module = require("node:module") as typeof import("node:module") & {
  _load: (request: string, parent: unknown, isMain: boolean) => unknown;
};
const orig = Module._load;
Module._load = function (request: string, parent: unknown, isMain: boolean) {
  if (request === "server-only") return {};
  return orig(request, parent, isMain);
};

function arg(name: string, fallback = "") {
  const i = process.argv.indexOf(`--${name}`);
  return i >= 0 ? String(process.argv[i + 1] ?? "") : fallback;
}

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), "..");
process.chdir(root);

// The signing key lives only on this machine (.env.local), never on Vercel or GitHub.
if (!process.env.ASHWA_PACKAGE_SIGNING_KEY) {
  const local = await readFile(path.join(root, ".env.local"), "utf8").catch(() => "");
  const m = local.match(/^ASHWA_PACKAGE_SIGNING_KEY=(.*)$/m);
  if (m) process.env.ASHWA_PACKAGE_SIGNING_KEY = m[1].trim().replace(/^["']|["']$/g, "");
}
{
  const { packagePublicKey } = await import(pathToFileURL(path.join(root, "src/lib/server/ashwa-signing.ts")).href);
  const bootstrap = await readFile(path.join(root, "public/ashwa/includes/bootstrap.php"), "utf8").catch(() => "");
  const shopKey = bootstrap.match(/define\('ASHWA_PACKAGE_PUBLIC_KEY',\s*'([^']+)'\)/)?.[1];
  const ours = packagePublicKey();
  if (!ours) {
    console.error("[publish] ASHWA_PACKAGE_SIGNING_KEY missing (.env.local). Ashwa 1.3+ shops refuse unsigned releases.");
    process.exit(1);
  }
  if (shopKey && ours !== shopKey) {
    console.error("[publish] Signing key does not match ASHWA_PACKAGE_PUBLIC_KEY in Ashwa; shops would refuse this release.");
    process.exit(1);
  }
}

const version = arg("version");
const zipPath = arg("zip");
const changelog = arg("changelog", `Ashwa ${version}`);
const minPhp = arg("min-php", "8.1");
const replace = process.argv.includes("--replace");

// --sign-existing: add signatures to published releases that have none, then stop.
if (process.argv.includes("--sign-existing")) {
  const { signPackage } = await import(pathToFileURL(path.join(root, "src/lib/server/ashwa-signing.ts")).href);
  const { exec, query, pool: p } = await import(pathToFileURL(path.join(root, "src/lib/server/db.ts")).href);
  const rows = await query("SELECT id, version, sha256, size FROM ashwa_releases WHERE signature IS NULL OR signature = ''");
  for (const r of rows as { id: number; version: string; sha256: string; size: number }[]) {
    await exec("UPDATE ashwa_releases SET signature=? WHERE id=?", [signPackage("release", "ashwa", r.version, r.sha256, Number(r.size)), r.id]);
  }
  console.log(`[publish] signed ${rows.length} release(s)`);
  await p().end();
  process.exit(0);
}

if (!version || !zipPath) {
  console.error("Need --version and --zip");
  process.exit(1);
}

const {
  createRelease,
  deleteRelease,
  listReleases,
  releaseByVersion,
  SEMVER,
  zipAshwaVersion,
} = await import(pathToFileURL(path.join(root, "src/lib/server/ashwa-releases.ts")).href);
const { pool } = await import(pathToFileURL(path.join(root, "src/lib/server/db.ts")).href);

if (!SEMVER.test(version)) {
  console.error("Invalid semver:", version);
  process.exit(1);
}

const zip = await readFile(zipPath);
const inZip = zipAshwaVersion(zip);
if (!inZip) {
  console.error("Not a valid Ashwa release zip (missing ashwa/includes/bootstrap.php)");
  process.exit(1);
}
if (inZip !== version) {
  console.error(`Zip is Ashwa ${inZip}, expected ${version}`);
  process.exit(1);
}

if (replace) {
  const existing = await releaseByVersion(version);
  if (existing) {
    console.log(`[publish] deleting existing ${version} id=${existing.id}`);
    await deleteRelease(existing);
  }
  // Also clear prior latest so 1.0.1 becomes the download (optional: delete older 1.0.0)
  const all = await listReleases();
  for (const r of all) {
    if (r.version !== version && Number(r.is_latest)) {
      console.log(`[publish] demoting previous latest ${r.version}`);
    }
  }
}

console.log(`[publish] uploading Ashwa ${version} (${zip.length} bytes)…`);
const result = await createRelease({
  version,
  changelog,
  minPhp,
  latest: true,
  zip,
  autoUpdate: false,
});
console.log(JSON.stringify(result, null, 2));

const list = await listReleases();
console.log(
  "[publish] releases:",
  list.map((r) => `${r.version}${Number(r.is_latest) ? " (latest)" : ""}`).join(", "),
);

await pool().end();
process.exit(0);
