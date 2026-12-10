/**
 * One-shot: full Vishnuit site tree + MySQL dump → S3 backups/site/YYYY-MM-DD/
 * Usage: npx tsx --env-file=.env.vercel scripts/run-site-backup.mts
 */
import { createRequire } from "node:module";
import { pathToFileURL } from "node:url";
import path from "node:path";

// Bypass next's server-only guard for CLI use.
const require = createRequire(import.meta.url);
const Module = require("node:module") as typeof import("node:module") & {
  _load: (request: string, parent: unknown, isMain: boolean) => unknown;
};
const orig = Module._load;
Module._load = function (request: string, parent: unknown, isMain: boolean) {
  if (request === "server-only") return {};
  return orig(request, parent, isMain);
};

const root = path.resolve(path.dirname(new URL(import.meta.url).pathname), "..");
process.chdir(root);

const { createSiteBackup, listSiteBackups } = await import(
  pathToFileURL(path.join(root, "src/lib/server/site-backup.ts")).href
);

console.log("[site-backup] building site ZIP + DB dump…");
const backup = await createSiteBackup();
console.log(JSON.stringify(backup, null, 2));
const list = await listSiteBackups(5);
console.log("[site-backup] latest on S3:", list.map((b) => `${b.key} (${b.bytes}b)`).join("\n  "));

const { pool } = await import(pathToFileURL(path.join(root, "src/lib/server/db.ts")).href);
await pool().end();
process.exit(0);
