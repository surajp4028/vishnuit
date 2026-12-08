"use client";
import { useEffect, useMemo, useState } from "react";
import { useRouter } from "next/navigation";
import {
  CheckCircle2, Cloud, Download, ExternalLink, HardDrive, RefreshCw, Star, Trash2, UploadCloud, X, Zap,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { adminDate } from "@/components/admin/fmt";
import type { AshwaDownloadConfig, AshwaRelease } from "@/lib/server/ashwa-releases";

const inputCls = "w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-accent focus:ring-4 focus:ring-accent/15";
const kb = (n: number) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(2)} MB` : `${Math.round(n / 1024)} KB`);

type FleetInstall = {
  id: number;
  site_uid: string;
  handle: string | null;
  name: string | null;
  base_url: string;
  version: string;
  status: string;
  last_error: string | null;
  pending_version: string | null;
  pending_force: number;
  last_seen_at: string;
};

type FleetStats = {
  total: number; latest: number; outdated: number; updating: number; fail: number; rows: FleetInstall[];
};

type ForceResultRow = {
  site_uid: string;
  name: string | null;
  ok: boolean;
  kind: "accepted" | "already_latest" | "skipped" | "failed";
  detail: string;
};

type ForceSummary = {
  accepted: number; already_latest: number; skipped: number; failed: number; total: number;
};

type ForceReport = {
  version: string;
  scope: "all" | "one";
  summary: ForceSummary;
  results: ForceResultRow[];
  at: number;
};

function statusTone(s: string) {
  if (s === "ok") return "bg-emerald-500/10 text-emerald-700";
  if (s === "updating") return "bg-sky-500/10 text-sky-700";
  if (s === "outdated") return "bg-amber-500/10 text-amber-800";
  if (s === "fail") return "bg-red-500/10 text-red-600";
  return "bg-foreground/5 text-muted";
}

function kindTone(k: ForceResultRow["kind"]) {
  if (k === "accepted" || k === "already_latest") return "text-emerald-700";
  if (k === "skipped") return "text-amber-700";
  return "text-red-600";
}

function kindLabel(k: ForceResultRow["kind"]) {
  if (k === "accepted") return "Accepted";
  if (k === "already_latest") return "Already latest";
  if (k === "skipped") return "Queued (unreachable)";
  return "Failed";
}

function semverCmp(a: string, b: string) {
  const pa = a.split(".").map(Number), pb = b.split(".").map(Number);
  for (let i = 0; i < 3; i++) if ((pa[i] ?? 0) !== (pb[i] ?? 0)) return (pa[i] ?? 0) - (pb[i] ?? 0);
  return 0;
}

function normalizeRow(r: FleetInstall, latestVersion: string | null): FleetInstall {
  const pendingUseful = !!(r.pending_version && semverCmp(r.version, r.pending_version) < 0);
  const onLatest = !!(latestVersion && semverCmp(r.version, latestVersion) >= 0);
  let status = r.status;
  if (status === "fail") {
    // keep fail
  } else if (onLatest) {
    status = "ok";
  } else if (pendingUseful || (latestVersion && semverCmp(r.version, latestVersion) < 0)) {
    status = status === "updating" ? "updating" : "outdated";
  }
  return {
    ...r,
    pending_version: pendingUseful ? r.pending_version : null,
    pending_force: pendingUseful ? r.pending_force : 0,
    status,
    last_error: onLatest && status !== "fail" ? null : r.last_error,
  };
}

function recomputeStats(rows: FleetInstall[], latestVersion: string | null): FleetStats {
  const normalized = rows.map((r) => normalizeRow(r, latestVersion));
  let onLatest = 0, outdated = 0, updating = 0, fail = 0;
  for (const r of normalized) {
    if (r.status === "updating") updating++;
    else if (r.status === "fail") fail++;
    if (latestVersion && semverCmp(r.version, latestVersion) >= 0 && r.status !== "fail") onLatest++;
    else if (r.status === "outdated" || (latestVersion && semverCmp(r.version, latestVersion) < 0)) outdated++;
  }
  return { total: normalized.length, latest: onLatest, outdated, updating, fail, rows: normalized };
}

export function AshwaReleasesManager({
  rows, config, s3, fleet, latestVersion,
}: {
  rows: AshwaRelease[];
  config: AshwaDownloadConfig;
  s3: boolean;
  fleet: FleetStats;
  latestVersion: string | null;
}) {
  const router = useRouter();
  const [f, setF] = useState({ version: "", changelog: "", min_php: "8.1", latest: true, auto_update: false, schedule_ist: "" });
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [forceBusy, setForceBusy] = useState<string | null>(null);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [forceReport, setForceReport] = useState<ForceReport | null>(null);
  const [liveFleet, setLiveFleet] = useState(() => recomputeStats(fleet.rows, latestVersion));
  const [cfg, setCfg] = useState(config);

  useEffect(() => { setLiveFleet(recomputeStats(fleet.rows, latestVersion)); }, [fleet, latestVersion]);
  useEffect(() => { setCfg(config); }, [config]);

  const stats = useMemo(() => recomputeStats(liveFleet.rows, latestVersion), [liveFleet, latestVersion]);
  const [cfgMsg, setCfgMsg] = useState<{ ok: boolean; t: string } | null>(null);

  async function upload(e: React.FormEvent) {
    e.preventDefault();
    if (!file) return setMsg({ ok: false, t: "Choose the release .zip file" });
    setBusy(true); setMsg(null);
    const fd = new FormData();
    fd.set("file", file); fd.set("version", f.version); fd.set("changelog", f.changelog); fd.set("min_php", f.min_php); fd.set("latest", f.latest ? "1" : "0");
    fd.set("auto_update", f.auto_update ? "1" : "0");
    if (f.auto_update && f.schedule_ist) fd.set("schedule_ist", f.schedule_ist);
    const r = await fetch("/api/admin/ashwa-releases", { method: "POST", body: fd });
    const j = await r.json().catch(() => ({}));
    setBusy(false);
    if (r.ok) {
      const fleetNote = f.auto_update
        ? (f.schedule_ist ? ` · auto-update scheduled ${f.schedule_ist} IST` : " · auto-update queued now")
        : "";
      setMsg({ ok: true, t: `Ashwa ${f.version} published${f.latest ? " as latest" : ""}${fleetNote} · sha256 ${String(j.sha256).slice(0, 12)}…` });
      setF({ version: "", changelog: "", min_php: f.min_php, latest: true, auto_update: false, schedule_ist: "" }); setFile(null);
      (e.target as HTMLFormElement).reset();
      router.refresh();
    } else setMsg({ ok: false, t: j.error || "Upload failed" });
  }

  async function makeLatest(r: AshwaRelease) {
    await fetch(`/api/admin/ashwa-releases/${r.id}`, { method: "PATCH" });
    router.refresh();
  }
  async function remove(r: AshwaRelease) {
    if (!confirm(`Delete Ashwa ${r.version}? Installs can no longer download it.`)) return;
    const res = await fetch(`/api/admin/ashwa-releases/${r.id}`, { method: "DELETE" });
    const j = await res.json().catch(() => ({}));
    setMsg(res.ok ? { ok: !j.warning, t: j.warning || `Ashwa ${r.version} deleted.` } : { ok: false, t: j.error || "Could not delete" });
    router.refresh();
  }
  async function saveCfg() {
    setCfgMsg(null);
    const r = await fetch("/api/admin/ashwa-releases", { method: "PUT", headers: { "Content-Type": "application/json" }, body: JSON.stringify(cfg) });
    const j = await r.json().catch(() => ({}));
    setCfgMsg(r.ok ? { ok: true, t: "Saved — /ashwa download page updated." } : { ok: false, t: j.error || "Could not save" });
    if (r.ok) router.refresh();
  }

  async function forceUpdate(siteUid?: string) {
    const label = siteUid || "__all__";
    if (!confirm(siteUid
      ? `Force update ${siteUid} to ${latestVersion || "latest"} now?`
      : `Force update ALL ${stats.total} installs to ${latestVersion || "latest"} now?`)) return;
    setForceBusy(label);
    setForceReport(null);
    const r = await fetch("/api/admin/ashwa-fleet", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(siteUid ? { site_uid: siteUid } : {}),
    });
    const j = await r.json().catch(() => ({})) as {
      error?: string;
      version?: string;
      latestVersion?: string;
      results?: ForceResultRow[];
      summary?: ForceSummary;
      installs?: FleetInstall[];
      fleet?: FleetStats;
    };
    setForceBusy(null);
    if (!r.ok) {
      setForceReport({
        version: latestVersion || "?",
        scope: siteUid ? "one" : "all",
        summary: { accepted: 0, already_latest: 0, skipped: 0, failed: 1, total: 1 },
        results: [{ site_uid: siteUid || "*", name: null, ok: false, kind: "failed", detail: j.error || "Force update failed" }],
        at: Date.now(),
      });
      return;
    }
    const results = Array.isArray(j.results) ? j.results : [];
    const summary = j.summary ?? {
      accepted: results.filter((x) => x.kind === "accepted").length,
      already_latest: results.filter((x) => x.kind === "already_latest").length,
      skipped: results.filter((x) => x.kind === "skipped").length,
      failed: results.filter((x) => x.kind === "failed").length,
      total: results.length,
    };
    const lv = j.latestVersion || j.version || latestVersion;
    setForceReport({
      version: String(j.version || lv || "?"),
      scope: siteUid ? "one" : "all",
      summary,
      results,
      at: Date.now(),
    });
    // Instantly refresh cards + rows from healed API payload
    if (j.fleet?.rows?.length) {
      setLiveFleet(recomputeStats(j.fleet.rows, lv ?? null));
    } else if (Array.isArray(j.installs) && j.installs.length) {
      setLiveFleet(recomputeStats(j.installs, lv ?? null));
    } else {
      // Patch from result kinds even if installs missing
      const patched = liveFleet.rows.map((row) => {
        const hit = results.find((x) => x.site_uid === row.site_uid);
        if (!hit) return row;
        if (hit.kind === "already_latest") {
          return { ...row, status: "ok", pending_version: null, pending_force: 0, last_error: null };
        }
        if (hit.kind === "accepted") {
          return { ...row, status: "updating", pending_version: String(j.version || lv), pending_force: 1 };
        }
        if (hit.kind === "skipped") {
          return { ...row, status: "outdated", pending_version: String(j.version || lv), pending_force: 1 };
        }
        if (hit.kind === "failed") {
          return { ...row, status: "fail", pending_version: String(j.version || lv), pending_force: 1, last_error: hit.detail };
        }
        return row;
      });
      setLiveFleet(recomputeStats(patched, lv ?? null));
    }
    router.refresh();
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold">Ashwa Releases</h1>
          <p className="mt-1 text-sm text-muted">Publish self-hosted Ashwa versions and auto-update the registered fleet.</p>
        </div>
        <span className={cn("inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold", s3 ? "bg-emerald-500/10 text-emerald-600" : "bg-amber-500/10 text-amber-700")}>
          {s3 ? <Cloud className="size-3.5" /> : <HardDrive className="size-3.5" />}{s3 ? "Storing on S3 · ashwa/<version>/" : "S3 not configured — saving zips locally"}
        </span>
      </div>

      {/* Fleet dashboard */}
      <section className="rounded-2xl border border-border bg-card p-5" data-fleet-dashboard>
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="font-semibold">Install fleet</p>
            <p className="mt-0.5 text-sm text-muted">Heartbeats from Ashwa keep this live. Force push when the host is reachable; otherwise installs pull on schedule.</p>
          </div>
          <button
            type="button"
            disabled={!!forceBusy || !stats.total || !latestVersion}
            onClick={() => forceUpdate()}
            className="inline-flex items-center gap-2 rounded-full bg-foreground px-4 py-2.5 text-sm font-semibold text-background disabled:opacity-50"
            data-force-all
          >
            <Zap className="size-4" />{forceBusy === "__all__" ? "Forcing…" : "Force update all"}
          </button>
        </div>

        {forceReport && (
          <div
            className={cn(
              "mt-4 rounded-xl border px-4 py-3",
              forceReport.summary.failed > 0 ? "border-red-500/30 bg-red-500/5" : "border-emerald-500/30 bg-emerald-500/5",
            )}
            data-force-result
            role="status"
          >
            <div className="flex flex-wrap items-start justify-between gap-2">
              <div>
                <p className="text-sm font-semibold text-foreground" data-force-result-title>
                  Force → Ashwa {forceReport.version}
                  {forceReport.scope === "one" ? " (one install)" : " (all installs)"}
                </p>
                <p className="mt-1 text-sm text-muted" data-force-result-summary>
                  <span className="font-semibold text-emerald-700">{forceReport.summary.accepted} accepted</span>
                  {" · "}
                  <span className="font-semibold text-emerald-700">{forceReport.summary.already_latest} already latest</span>
                  {" · "}
                  <span className="font-semibold text-amber-700">{forceReport.summary.skipped} queued (unreachable)</span>
                  {" · "}
                  <span className="font-semibold text-red-600">{forceReport.summary.failed} failed</span>
                  <span className="text-muted"> / {forceReport.summary.total}</span>
                </p>
              </div>
              <button type="button" aria-label="Dismiss" onClick={() => setForceReport(null)} className="rounded-full p-1 text-muted hover:bg-foreground/5 hover:text-foreground">
                <X className="size-4" />
              </button>
            </div>
            <ul className="mt-3 max-h-48 space-y-1.5 overflow-y-auto text-xs" data-force-result-list>
              {forceReport.results.map((row) => (
                <li key={row.site_uid} className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 border-t border-border/60 pt-1.5 first:border-0 first:pt-0" data-force-result-row={row.site_uid}>
                  <span className="font-semibold text-foreground">{row.name || row.site_uid}</span>
                  <span className="font-mono text-[10px] text-muted">{row.site_uid}</span>
                  <span className={cn("font-bold uppercase tracking-wide", kindTone(row.kind))}>{kindLabel(row.kind)}</span>
                  <span className="text-muted">{row.detail}</span>
                </li>
              ))}
            </ul>
          </div>
        )}

        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-fleet-stats>
          {[
            ["Registered", stats.total, "text-foreground"],
            ["On latest", stats.latest, "text-emerald-600"],
            ["Outdated", stats.outdated, "text-amber-700"],
            ["Updating / fail", `${stats.updating} / ${stats.fail}`, "text-sky-700"],
          ].map(([label, value, tone]) => (
            <div key={String(label)} className="rounded-xl border border-border/80 bg-background/60 px-4 py-3">
              <p className="text-[11px] font-medium uppercase tracking-wide text-muted">{label}</p>
              <p className={cn("mt-1 font-display text-2xl font-bold tabular-nums", tone)}>{value}</p>
            </div>
          ))}
        </div>
        <div className="mt-4 overflow-x-auto rounded-xl border border-border">
          <table className="w-full min-w-[780px] text-sm" data-fleet-table>
            <thead>
              <tr className="border-b border-border text-left text-xs text-muted">
                {["Install", "Version", "Last seen", "Status", ""].map((h) => (
                  <th key={h} className="px-4 py-2.5 font-medium">{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {stats.rows.map((inst) => (
                <tr key={inst.id} className="border-b border-border last:border-0" data-fleet-row={inst.site_uid}>
                  <td className="px-4 py-3">
                    <p className="font-semibold">{inst.name || inst.handle || inst.site_uid}</p>
                    <p className="font-mono text-[11px] text-muted">{inst.site_uid}</p>
                    <a href={inst.base_url} target="_blank" rel="noreferrer" className="mt-0.5 block truncate text-[11px] text-muted hover:text-foreground">{inst.base_url}</a>
                  </td>
                  <td className="px-4 py-3">
                    <span className="font-mono font-semibold">{inst.version}</span>
                    {inst.pending_version ? (
                      <p className="mt-1 text-[11px] text-amber-700">→ {inst.pending_version}{Number(inst.pending_force) ? " (force)" : ""}</p>
                    ) : null}
                  </td>
                  <td className="px-4 py-3 text-xs text-muted">{adminDate(inst.last_seen_at)}</td>
                  <td className="px-4 py-3">
                    <span className={cn("inline-flex rounded-full px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide", statusTone(inst.status))}>{inst.status}</span>
                    {inst.last_error ? <p className="mt-1 max-w-[220px] truncate text-[11px] text-red-500" title={inst.last_error}>{inst.last_error}</p> : null}
                  </td>
                  <td className="px-4 py-3 text-right">
                    <button
                      type="button"
                      disabled={!!forceBusy}
                      onClick={() => forceUpdate(inst.site_uid)}
                      className="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-foreground disabled:opacity-50"
                      data-force-one={inst.site_uid}
                    >
                      <RefreshCw className={cn("size-3.5", forceBusy === inst.site_uid && "animate-spin")} />
                      Force
                    </button>
                  </td>
                </tr>
              ))}
              {!stats.rows.length && (
                <tr><td colSpan={5} className="px-4 py-8 text-center text-muted">No installs registered yet. An Ashwa site heartbeats here after Tools / seller load.</td></tr>
              )}
            </tbody>
          </table>
        </div>
        {latestVersion ? <p className="mt-3 text-xs text-muted">Latest published: <span className="font-mono font-semibold text-foreground">{latestVersion}</span></p> : null}
      </section>

      <form onSubmit={upload} className="grid gap-3 rounded-2xl border border-border bg-card p-5 md:grid-cols-4" data-release-form>
        <label className="block"><span className="mb-1 block text-xs text-muted">Version</span><input name="version" value={f.version} onChange={(e) => setF({ ...f, version: e.target.value.trim() })} required placeholder="1.4.0" className={cn(inputCls, "font-mono")} /></label>
        <label className="block"><span className="mb-1 block text-xs text-muted">Min PHP</span><input name="min_php" value={f.min_php} onChange={(e) => setF({ ...f, min_php: e.target.value.trim() })} required className={cn(inputCls, "font-mono")} /></label>
        <label className="block md:col-span-2"><span className="mb-1 block text-xs text-muted">Release zip (max 4 MB)</span>
          <input name="file" type="file" accept=".zip,application/zip" required onChange={(e) => setFile(e.target.files?.[0] ?? null)} className={cn(inputCls, "file:mr-3 file:rounded-full file:border-0 file:bg-foreground/5 file:px-3 file:py-1 file:text-xs file:font-semibold")} /></label>
        <label className="block md:col-span-4"><span className="mb-1 block text-xs text-muted">Changelog / release notes</span><textarea name="changelog" value={f.changelog} onChange={(e) => setF({ ...f, changelog: e.target.value })} rows={4} placeholder={"- New: …\n- Fixed: …"} className={inputCls} /></label>
        <label className="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" name="latest" checked={f.latest} onChange={(e) => setF({ ...f, latest: e.target.checked })} className="size-4 accent-[var(--accent)]" /> Mark as latest — installs will be offered this update</label>
        <label className="flex items-center gap-2 text-sm md:col-span-2" data-auto-update>
          <input type="checkbox" name="auto_update" checked={f.auto_update} onChange={(e) => setF({ ...f, auto_update: e.target.checked })} className="size-4 accent-[var(--accent)]" />
          Auto update all installs
        </label>
        {f.auto_update && (
          <label className="block md:col-span-2" data-schedule-ist>
            <span className="mb-1 block text-xs text-muted">Schedule (IST) — leave empty for instant</span>
            <input type="datetime-local" name="schedule_ist" value={f.schedule_ist} onChange={(e) => setF({ ...f, schedule_ist: e.target.value })} className={inputCls} />
          </label>
        )}
        <div className="flex items-end md:col-span-2"><button disabled={busy} className="inline-flex w-full items-center justify-center gap-2 rounded-full bg-accent px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><UploadCloud className="size-4" />{busy ? "Uploading…" : "Publish release"}</button></div>
        {msg && <p className={cn("text-sm font-medium md:col-span-4", msg.ok ? "text-emerald-600" : "text-red-500")} data-release-msg>{msg.t}</p>}
      </form>

      <div className="grid gap-4 rounded-2xl border border-border bg-card p-5 md:grid-cols-[1fr_auto]" data-download-config>
        <div>
          <p className="font-semibold">Download on /ashwa</p>
          <p className="mt-0.5 text-sm text-muted">Choose which zip the public page offers.</p>
          <div className="mt-4 flex flex-wrap items-center gap-3 text-sm">
            <label className="flex items-center gap-2"><input type="checkbox" checked={cfg.enabled} onChange={(e) => setCfg({ ...cfg, enabled: e.target.checked })} className="size-4" /> Show download section</label>
            <select value={cfg.mode} onChange={(e) => setCfg({ ...cfg, mode: e.target.value as "latest" | "pinned" })} className={cn(inputCls, "w-auto")} name="mode">
              <option value="latest">Always the latest release</option>
              <option value="pinned">A specific release</option>
            </select>
            {cfg.mode === "pinned" && (
              <select value={cfg.version} onChange={(e) => setCfg({ ...cfg, version: e.target.value })} className={cn(inputCls, "w-auto font-mono")} name="pinned">
                <option value="">Pick version…</option>
                {rows.map((r) => <option key={r.id} value={r.version}>{r.version}</option>)}
              </select>
            )}
          </div>
          {cfgMsg && <p className={cn("mt-3 text-sm font-medium", cfgMsg.ok ? "text-emerald-600" : "text-red-500")}>{cfgMsg.t}</p>}
        </div>
        <div className="flex items-end gap-2">
          <a href="/ashwa#download-ashwa" target="_blank" className="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2.5 text-sm font-semibold"><ExternalLink className="size-4" /> View page</a>
          <button onClick={saveCfg} className="rounded-full bg-foreground px-5 py-2.5 text-sm font-semibold text-background">Save</button>
        </div>
      </div>

      <div className="overflow-x-auto rounded-2xl border border-border bg-card">
        <table className="w-full min-w-[860px] text-sm" data-release-table>
          <thead><tr className="border-b border-border text-left text-xs text-muted">{["Version", "Notes", "Min PHP", "Size", "Downloads", "Released", ""].map((h) => <th key={h} className="px-4 py-3 font-medium">{h}</th>)}</tr></thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id} className="border-b border-border align-top last:border-0" data-release-row={r.version}>
                <td className="px-4 py-3">
                  <p className="font-mono font-semibold">{r.version}</p>
                  {Number(r.is_latest) ? <span className="mt-1 inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[11px] font-bold text-emerald-600"><CheckCircle2 className="size-3" /> Latest</span> : null}
                  {Number(r.auto_update) ? (
                    <span className="mt-1 ml-1 inline-flex items-center gap-1 rounded-full bg-sky-500/10 px-2 py-0.5 text-[11px] font-bold text-sky-700">
                      Auto{r.scheduled_at ? " · scheduled" : " · instant"}
                    </span>
                  ) : null}
                  <p className="mt-1 font-mono text-[10px] text-muted" title={r.sha256}>{r.sha256.slice(0, 16)}…</p>
                </td>
                <td className="max-w-[320px] px-4 py-3 text-xs whitespace-pre-line text-muted">{r.changelog || "—"}</td>
                <td className="px-4 py-3 font-mono text-xs">{r.min_php}+</td>
                <td className="px-4 py-3 text-xs">{kb(Number(r.size))}<span className="block text-muted uppercase">{r.storage}</span></td>
                <td className="px-4 py-3">{r.downloads}</td>
                <td className="px-4 py-3 text-xs">{adminDate(r.created_at)}</td>
                <td className="px-4 py-3">
                  <div className="flex items-center justify-end gap-3">
                    {!Number(r.is_latest) && <button onClick={() => makeLatest(r)} title="Mark as latest" className="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-foreground"><Star className="size-4" /> Make latest</button>}
                    <a href={`/api/ashwa/releases/${r.version}/download`} title="Download" className="text-muted hover:text-foreground"><Download className="size-4" /></a>
                    <button onClick={() => remove(r)} aria-label="Delete" className="text-muted hover:text-red-500"><Trash2 className="size-4" /></button>
                  </div>
                </td>
              </tr>
            ))}
            {!rows.length && <tr><td colSpan={7} className="px-4 py-10 text-center text-muted">No releases yet. Upload the first Ashwa zip above.</td></tr>}
          </tbody>
        </table>
      </div>
      <p className="text-xs text-muted">Public API: <code className="font-mono">/api/ashwa/releases/latest</code> · fleet heartbeat <code className="font-mono">/api/ashwa/fleet/heartbeat</code></p>
    </div>
  );
}
