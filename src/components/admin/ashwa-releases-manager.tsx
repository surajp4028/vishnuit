"use client";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { CheckCircle2, Cloud, Download, ExternalLink, HardDrive, Star, Trash2, UploadCloud } from "lucide-react";
import { cn } from "@/lib/utils";
import { adminDate } from "@/components/admin/fmt";
import type { AshwaDownloadConfig, AshwaRelease } from "@/lib/server/ashwa-releases";

const inputCls = "w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-accent focus:ring-4 focus:ring-accent/15";
const kb = (n: number) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(2)} MB` : `${Math.round(n / 1024)} KB`);

export function AshwaReleasesManager({ rows, config, s3 }: { rows: AshwaRelease[]; config: AshwaDownloadConfig; s3: boolean }) {
  const router = useRouter();
  const [f, setF] = useState({ version: "", changelog: "", min_php: "8.1", latest: true });
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [cfg, setCfg] = useState(config);
  const [cfgMsg, setCfgMsg] = useState<{ ok: boolean; t: string } | null>(null);

  async function upload(e: React.FormEvent) {
    e.preventDefault();
    if (!file) return setMsg({ ok: false, t: "Choose the release .zip file" });
    setBusy(true); setMsg(null);
    const fd = new FormData();
    fd.set("file", file); fd.set("version", f.version); fd.set("changelog", f.changelog); fd.set("min_php", f.min_php); fd.set("latest", f.latest ? "1" : "0");
    const r = await fetch("/api/admin/ashwa-releases", { method: "POST", body: fd });
    const j = await r.json().catch(() => ({}));
    setBusy(false);
    if (r.ok) {
      setMsg({ ok: true, t: `Ashwa ${f.version} published${f.latest ? " as latest" : ""} · sha256 ${String(j.sha256).slice(0, 12)}…` });
      setF({ version: "", changelog: "", min_php: f.min_php, latest: true }); setFile(null);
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
    setCfgMsg(r.ok ? { ok: true, t: "Saved — /online-store updated." } : { ok: false, t: j.error || "Could not save" });
    if (r.ok) router.refresh();
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold">Ashwa Releases</h1>
          <p className="mt-1 text-sm text-muted">Publish self-hosted Ashwa versions. Installs see the latest one in Seller → Tools and update in one click.</p>
        </div>
        <span className={cn("inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold", s3 ? "bg-emerald-500/10 text-emerald-600" : "bg-amber-500/10 text-amber-700")}>
          {s3 ? <Cloud className="size-3.5" /> : <HardDrive className="size-3.5" />}{s3 ? "Storing on S3 · ashwa/<version>/" : "S3 not configured — saving zips locally"}
        </span>
      </div>

      <form onSubmit={upload} className="grid gap-3 rounded-2xl border border-border bg-card p-5 md:grid-cols-4" data-release-form>
        <label className="block"><span className="mb-1 block text-xs text-muted">Version</span><input name="version" value={f.version} onChange={(e) => setF({ ...f, version: e.target.value.trim() })} required placeholder="1.4.0" className={cn(inputCls, "font-mono")} /></label>
        <label className="block"><span className="mb-1 block text-xs text-muted">Min PHP</span><input name="min_php" value={f.min_php} onChange={(e) => setF({ ...f, min_php: e.target.value.trim() })} required className={cn(inputCls, "font-mono")} /></label>
        <label className="block md:col-span-2"><span className="mb-1 block text-xs text-muted">Release zip (max 4 MB)</span>
          <input name="file" type="file" accept=".zip,application/zip" required onChange={(e) => setFile(e.target.files?.[0] ?? null)} className={cn(inputCls, "file:mr-3 file:rounded-full file:border-0 file:bg-foreground/5 file:px-3 file:py-1 file:text-xs file:font-semibold")} /></label>
        <label className="block md:col-span-4"><span className="mb-1 block text-xs text-muted">Changelog / release notes</span><textarea name="changelog" value={f.changelog} onChange={(e) => setF({ ...f, changelog: e.target.value })} rows={4} placeholder={"- New: …\n- Fixed: …"} className={inputCls} /></label>
        <label className="flex items-center gap-2 text-sm md:col-span-3"><input type="checkbox" name="latest" checked={f.latest} onChange={(e) => setF({ ...f, latest: e.target.checked })} className="size-4 accent-[var(--accent)]" /> Mark as latest — installs will be offered this update</label>
        <div className="flex items-end"><button disabled={busy} className="inline-flex w-full items-center justify-center gap-2 rounded-full bg-accent px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60"><UploadCloud className="size-4" />{busy ? "Uploading…" : "Publish release"}</button></div>
        {msg && <p className={cn("text-sm font-medium md:col-span-4", msg.ok ? "text-emerald-600" : "text-red-500")} data-release-msg>{msg.t}</p>}
      </form>

      <div className="grid gap-4 rounded-2xl border border-border bg-card p-5 md:grid-cols-[1fr_auto]" data-download-config>
        <div>
          <p className="font-semibold">Download on /online-store</p>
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
          <a href="/online-store#download-ashwa" target="_blank" className="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2.5 text-sm font-semibold"><ExternalLink className="size-4" /> View page</a>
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
      <p className="text-xs text-muted">Public API: <code className="font-mono">/api/ashwa/releases/latest</code> · history <code className="font-mono">/api/ashwa/releases</code></p>
    </div>
  );
}
