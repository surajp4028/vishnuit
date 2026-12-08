import "server-only";
import { createHmac, randomBytes, timingSafeEqual } from "node:crypto";
import { exec, query, queryOne } from "./db";
import { compareSemver, latestRelease, type AshwaRelease } from "./ashwa-releases";

export type AshwaInstall = {
  id: number;
  site_uid: string;
  handle: string | null;
  name: string | null;
  base_url: string;
  endpoint_url: string;
  version: string;
  token: string;
  status: "ok" | "updating" | "outdated" | "fail" | string;
  last_error: string | null;
  pending_version: string | null;
  pending_force: number;
  pending_after: string | null;
  last_seen_at: string;
  last_update_at: string | null;
  created_at: string;
  updated_at: string;
};

export type FleetPending = {
  version: string;
  force: boolean;
  after: string | null; // ISO UTC
};

const TOKEN_RE = /^[a-f0-9]{32,64}$/i;

export function newFleetToken() {
  return randomBytes(24).toString("hex");
}

export function safeTokenEq(a: string, b: string) {
  const x = Buffer.from(a);
  const y = Buffer.from(b);
  return x.length === y.length && timingSafeEqual(x, y);
}

/** IST wall time "YYYY-MM-DDTHH:mm" → UTC Date (or null if empty/invalid). */
export function istLocalToUtc(istLocal: string | null | undefined): Date | null {
  const s = String(istLocal ?? "").trim();
  if (!s) return null;
  // Treat as Asia/Kolkata (+05:30)
  const m = s.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?$/);
  if (!m) return null;
  const [ , Y, Mo, D, H, Mi, S] = m;
  const utcMs = Date.UTC(Number(Y), Number(Mo) - 1, Number(D), Number(H) - 5, Number(Mi) - 30, Number(S || 0));
  const d = new Date(utcMs);
  return Number.isNaN(d.getTime()) ? null : d;
}

export function toMysqlUtc(d: Date | null): string | null {
  if (!d) return null;
  return d.toISOString().slice(0, 19).replace("T", " ");
}

export function mysqlUtcToIso(v: string | Date | null | undefined): string | null {
  if (!v) return null;
  if (v instanceof Date) return v.toISOString();
  const s = String(v).trim();
  if (!s) return null;
  if (s.includes("T")) return new Date(s).toISOString();
  return new Date(s.replace(" ", "T") + "Z").toISOString();
}

export const listInstalls = () =>
  query<AshwaInstall>("SELECT * FROM ashwa_installs ORDER BY last_seen_at DESC, id DESC LIMIT 500");

/** Version wins over stale status/pending flags. */
export function effectiveInstallStatus(r: AshwaInstall, latestVersion: string | null): string {
  if (r.status === "fail") return "fail";
  if (r.status === "updating" && r.pending_version && compareSemver(r.version, r.pending_version) < 0) return "updating";
  if (latestVersion && compareSemver(r.version, latestVersion) >= 0) return "ok";
  if (r.pending_version && compareSemver(r.version, r.pending_version) < 0) return r.status === "updating" ? "updating" : "outdated";
  if (latestVersion && compareSemver(r.version, latestVersion) < 0) return "outdated";
  return r.status === "ok" ? "ok" : "outdated";
}

export function normalizeInstallRow(r: AshwaInstall, latestVersion: string | null): AshwaInstall {
  const onLatest = !!(latestVersion && compareSemver(r.version, latestVersion) >= 0);
  const pendingUseful = !!(r.pending_version && compareSemver(r.version, r.pending_version) < 0);
  return {
    ...r,
    pending_version: pendingUseful ? r.pending_version : null,
    pending_force: pendingUseful ? r.pending_force : 0,
    pending_after: pendingUseful ? r.pending_after : null,
    status: effectiveInstallStatus(r, latestVersion),
    last_error: onLatest && r.status !== "fail" ? null : r.last_error,
  };
}

/** Clear DB rows that are already on/above latest but still marked outdated/pending. */
export async function healInstallStatuses(latestVersion: string | null) {
  if (!latestVersion) return;
  const rows = await listInstalls();
  for (const r of rows) {
    if (compareSemver(r.version, latestVersion) < 0) continue;
    // Still mid-update toward a newer pending than current version — leave alone
    if (r.status === "updating" && r.pending_version && compareSemver(r.version, r.pending_version) < 0) continue;
    const stalePending = !r.pending_version || compareSemver(r.version, r.pending_version) >= 0;
    if (r.status === "ok" && stalePending && !r.pending_version) continue;
    await exec(
      `UPDATE ashwa_installs SET pending_version=NULL, pending_force=0, pending_after=NULL,
       status='ok', last_error=NULL WHERE site_uid=?`,
      [r.site_uid],
    );
  }
}

export async function fleetStats(latestVersion: string | null) {
  await healInstallStatuses(latestVersion);
  const raw = await listInstalls();
  const rows = raw.map((r) => normalizeInstallRow(r, latestVersion));
  const total = rows.length;
  let onLatest = 0;
  let outdated = 0;
  let updating = 0;
  let fail = 0;
  for (const r of rows) {
    if (r.status === "updating") updating++;
    else if (r.status === "fail") fail++;
    if (latestVersion && compareSemver(r.version, latestVersion) >= 0 && r.status !== "fail") onLatest++;
    else if (r.status === "outdated" || (latestVersion && compareSemver(r.version, latestVersion) < 0)) outdated++;
  }
  return { total, latest: onLatest, outdated, updating, fail, rows };
}

export async function upsertInstall(input: {
  site_uid: string;
  handle?: string;
  name?: string;
  base_url: string;
  endpoint_url: string;
  version: string;
  token: string;
  status?: string;
  last_error?: string | null;
}): Promise<{ install: AshwaInstall; created: boolean }> {
  const uid = input.site_uid.trim().slice(0, 40);
  if (!uid) throw new Error("site_uid required");
  if (!TOKEN_RE.test(input.token)) throw new Error("invalid token");
  const base = input.base_url.trim().slice(0, 500);
  const endpoint = input.endpoint_url.trim().slice(0, 500);
  if (!/^https?:\/\//i.test(base) || !/^https?:\/\//i.test(endpoint)) throw new Error("urls must be http(s)");

  const existing = await queryOne<AshwaInstall>("SELECT * FROM ashwa_installs WHERE site_uid=? LIMIT 1", [uid]);
  if (existing) {
    if (!safeTokenEq(existing.token, input.token)) throw new Error("token mismatch");
    const status =
      input.status ||
      (existing.pending_version && compareSemver(input.version, existing.pending_version) < 0
        ? existing.status === "updating"
          ? "updating"
          : "outdated"
        : "ok");
    // Clear pending once install reports it is on/above the pending version
    const clearPending =
      existing.pending_version && compareSemver(input.version, existing.pending_version) >= 0;
    await exec(
      `UPDATE ashwa_installs SET handle=?, name=?, base_url=?, endpoint_url=?, version=?, status=?,
       last_error=?, last_seen_at=UTC_TIMESTAMP(),
       pending_version=IF(?, NULL, pending_version),
       pending_force=IF(?, 0, pending_force),
       pending_after=IF(?, NULL, pending_after),
       last_update_at=IF(?, UTC_TIMESTAMP(), last_update_at)
       WHERE site_uid=?`,
      [
        (input.handle || existing.handle || "").slice(0, 80) || null,
        (input.name || existing.name || "").slice(0, 120) || null,
        base,
        endpoint,
        input.version.slice(0, 32),
        status.slice(0, 16),
        input.last_error ?? null,
        clearPending ? 1 : 0,
        clearPending ? 1 : 0,
        clearPending ? 1 : 0,
        clearPending && existing.version !== input.version ? 1 : 0,
        uid,
      ],
    );
    const row = await queryOne<AshwaInstall>("SELECT * FROM ashwa_installs WHERE site_uid=? LIMIT 1", [uid]);
    return { install: row!, created: false };
  }

  await exec(
    `INSERT INTO ashwa_installs
      (site_uid, handle, name, base_url, endpoint_url, version, token, status, last_seen_at)
     VALUES (?,?,?,?,?,?,?,'ok',UTC_TIMESTAMP())`,
    [
      uid,
      (input.handle || "").slice(0, 80) || null,
      (input.name || "").slice(0, 120) || null,
      base,
      endpoint,
      input.version.slice(0, 32),
      input.token.toLowerCase(),
    ],
  );
  const row = await queryOne<AshwaInstall>("SELECT * FROM ashwa_installs WHERE site_uid=? LIMIT 1", [uid]);
  return { install: row!, created: true };
}

export function pendingForInstall(install: AshwaInstall): FleetPending | null {
  if (!install.pending_version) return null;
  if (compareSemver(install.version, install.pending_version) >= 0) return null;
  return {
    version: install.pending_version,
    force: Boolean(Number(install.pending_force)),
    after: mysqlUtcToIso(install.pending_after),
  };
}

/** Mark installs behind targetVersion for update (never marks already-latest as outdated). */
export async function queueFleetUpdate(opts: {
  targetVersion: string;
  afterUtc?: Date | null;
  force?: boolean;
  siteUid?: string | null;
}) {
  const after = toMysqlUtc(opts.afterUtc ?? new Date());
  const force = opts.force ? 1 : 0;
  const target = opts.targetVersion;
  if (opts.siteUid) {
    await exec(
      `UPDATE ashwa_installs SET pending_version=?, pending_force=?, pending_after=?,
       status=IF(status='fail','fail','outdated')
       WHERE site_uid=? AND version <> ?`,
      [target, force, after, opts.siteUid, target],
    );
    // If already on target, clear stale flags
    await exec(
      `UPDATE ashwa_installs SET pending_version=NULL, pending_force=0, pending_after=NULL,
       status=IF(status='fail','fail','ok'), last_error=IF(status='fail', last_error, NULL)
       WHERE site_uid=? AND version = ?`,
      [opts.siteUid, target],
    );
  } else {
    await exec(
      `UPDATE ashwa_installs SET pending_version=?, pending_force=?, pending_after=?,
       status=IF(status='fail','fail','outdated')
       WHERE version <> ?`,
      [target, force, after, target],
    );
    await exec(
      `UPDATE ashwa_installs SET pending_version=NULL, pending_force=0, pending_after=NULL,
       status=IF(status='fail','fail','ok'), last_error=IF(status='fail', last_error, NULL)
       WHERE version = ?`,
      [target],
    );
  }
}

export function signFleetPush(token: string, body: string, ts: string) {
  return createHmac("sha256", token).update(`${ts}.${body}`).digest("hex");
}

/** Best-effort push to a reachable install endpoint. Returns ok/skip/fail. */
export async function pushInstallUpdate(install: AshwaInstall, pending: FleetPending): Promise<{ ok: boolean; detail: string }> {
  const body = JSON.stringify({
    version: pending.version,
    force: pending.force,
    site_uid: install.site_uid,
  });
  const ts = String(Math.floor(Date.now() / 1000));
  const sig = signFleetPush(install.token, body, ts);
  try {
    const ctrl = new AbortController();
    const t = setTimeout(() => ctrl.abort(), 8000);
    const res = await fetch(install.endpoint_url, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-Ashwa-Fleet-Timestamp": ts,
        "X-Ashwa-Fleet-Signature": sig,
        Authorization: `Bearer ${install.token}`,
      },
      body,
      signal: ctrl.signal,
    });
    clearTimeout(t);
    const text = await res.text().catch(() => "");
    if (!res.ok) {
      await exec("UPDATE ashwa_installs SET status='fail', last_error=? WHERE id=?", [
        `Push HTTP ${res.status}: ${text.slice(0, 200)}`,
        install.id,
      ]);
      return { ok: false, detail: `HTTP ${res.status}` };
    }
    await exec("UPDATE ashwa_installs SET status='updating', last_error=NULL WHERE id=?", [install.id]);
    return { ok: true, detail: text.slice(0, 120) || "accepted" };
  } catch (e) {
    // Private / unreachable hosts are expected — pull via heartbeat still works.
    const msg = e instanceof Error ? e.message : "unreachable";
    return { ok: false, detail: `skip: ${msg}` };
  }
}

export type ForceResult = {
  site_uid: string;
  name: string | null;
  ok: boolean;
  /** accepted | already_latest | skipped | failed */
  kind: "accepted" | "already_latest" | "skipped" | "failed";
  detail: string;
};

export async function forceUpdateAll(siteUid?: string | null) {
  const latest = await latestRelease();
  if (!latest) throw new Error("No latest release published");
  const rows = siteUid
    ? await query<AshwaInstall>("SELECT * FROM ashwa_installs WHERE site_uid=?", [siteUid])
    : await listInstalls();
  const results: ForceResult[] = [];
  const after = new Date();
  for (const row of rows) {
    const label = row.name || row.handle || row.site_uid;
    // Already on/above target — clear any stale pending so the dashboard doesn't look stuck
    if (compareSemver(row.version, latest.version) >= 0) {
      await exec(
        `UPDATE ashwa_installs SET pending_version=NULL, pending_force=0, pending_after=NULL,
         status='ok', last_error=NULL WHERE site_uid=?`,
        [row.site_uid],
      );
      results.push({ site_uid: row.site_uid, name: label, ok: true, kind: "already_latest", detail: "Already on latest — nothing to push" });
      continue;
    }
    await queueFleetUpdate({ targetVersion: latest.version, afterUtc: after, force: true, siteUid: row.site_uid });
    const pending: FleetPending = { version: latest.version, force: true, after: mysqlUtcToIso(toMysqlUtc(after)) };
    const push = await pushInstallUpdate(row, pending);
    const skipped = !push.ok && push.detail.startsWith("skip:");
    results.push({
      site_uid: row.site_uid,
      name: label,
      ok: push.ok,
      kind: push.ok ? "accepted" : skipped ? "skipped" : "failed",
      detail: push.ok
        ? "Push accepted — install is updating"
        : skipped
          ? `Unreachable (${push.detail.replace(/^skip:\s*/i, "")}) — queued for heartbeat pull`
          : push.detail,
    });
  }
  const summary = {
    accepted: results.filter((r) => r.kind === "accepted").length,
    already_latest: results.filter((r) => r.kind === "already_latest").length,
    skipped: results.filter((r) => r.kind === "skipped").length,
    failed: results.filter((r) => r.kind === "failed").length,
    total: results.length,
  };
  return { version: latest.version, results, summary };
}

export async function markReleaseAutoUpdate(releaseId: number, autoUpdate: boolean, scheduledAtUtc: Date | null) {
  await exec("UPDATE ashwa_releases SET auto_update=?, scheduled_at=? WHERE id=?", [
    autoUpdate ? 1 : 0,
    toMysqlUtc(scheduledAtUtc),
    releaseId,
  ]);
}

export async function enqueueAutoUpdateFromRelease(r: AshwaRelease) {
  if (!Number(r.auto_update)) return { queued: false };
  const after = r.scheduled_at ? new Date(mysqlUtcToIso(r.scheduled_at) || r.scheduled_at) : new Date();
  await queueFleetUpdate({ targetVersion: r.version, afterUtc: after, force: false });
  // Best-effort push when schedule is empty / already due
  const due = !r.scheduled_at || after.getTime() <= Date.now();
  const results: { site_uid: string; ok: boolean; detail: string }[] = [];
  if (due) {
    const rows = await listInstalls();
    for (const row of rows) {
      results.push({
        site_uid: row.site_uid,
        ...(await pushInstallUpdate(row, { version: r.version, force: false, after: mysqlUtcToIso(r.scheduled_at) })),
      });
    }
  }
  return { queued: true, due, results };
}
