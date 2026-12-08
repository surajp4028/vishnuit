"use client";
import { useRef, useState } from "react";
import { Archive, Download, Loader2, Trash2, Upload } from "lucide-react";
import { cn } from "@/lib/utils";
import { btnDark, btnLight, card } from "@/components/store/ui";

type B = { file: string; key: string; bytes: number; mtime: string | null };

const fmt = (n: number) => {
  if (n >= 1024 ** 3) return `${(n / 1024 ** 3).toFixed(1)} GB`;
  if (n >= 1024 ** 2) return `${(n / 1024 ** 2).toFixed(1)} MB`;
  return `${Math.max(1, Math.round(n / 1024))} KB`;
};

export function BackupPage({ initial, handle, s3 }: { initial: B[]; handle: string; s3: boolean }) {
  const [list, setList] = useState(initial);
  const [busy, setBusy] = useState("");
  const [err, setErr] = useState("");
  const [msg, setMsg] = useState("");
  const fileRef = useRef<HTMLInputElement>(null);

  async function refresh() {
    const r = await fetch("/api/store/backup");
    const j = await r.json().catch(() => ({}));
    if (r.ok) setList(j.backups ?? []);
  }

  async function create() {
    setBusy("create"); setErr(""); setMsg("");
    const r = await fetch("/api/store/backup", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ action: "create" }) });
    const j = await r.json().catch(() => ({}));
    setBusy("");
    if (!r.ok) return setErr(j.error || "Could not create backup");
    setMsg(`Backup saved on S3 (${fmt(j.bytes ?? 0)}${j.mediaPacked ? ` · ${j.mediaPacked} media files packed` : ""}).`);
    await refresh();
  }

  async function restore(file: string) {
    if (!confirm(`Restore ${file}? This replaces products, categories and coupons for @${handle}. Orders stay untouched.`)) return;
    setBusy(`restore:${file}`); setErr(""); setMsg("");
    const r = await fetch("/api/store/backup", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ action: "restore", file }) });
    const j = await r.json().catch(() => ({}));
    setBusy("");
    if (!r.ok) return setErr(j.error || "Restore failed");
    setMsg(`Restored ${j.restored?.products ?? 0} products, ${j.restored?.categories ?? 0} categories.`);
  }

  async function remove(file: string) {
    if (!confirm(`Delete ${file} from S3?`)) return;
    setBusy(`del:${file}`);
    await fetch("/api/store/backup", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ action: "delete", file }) });
    setBusy("");
    await refresh();
  }

  async function upload(file: File, andRestore: boolean) {
    setBusy(andRestore ? "import-restore" : "import"); setErr(""); setMsg("");
    const fd = new FormData();
    fd.append("file", file);
    fd.append("action", andRestore ? "import-restore" : "import");
    const r = await fetch("/api/store/backup", { method: "POST", body: fd });
    const j = await r.json().catch(() => ({}));
    setBusy("");
    if (!r.ok) return setErr(j.error || "Upload failed");
    setMsg(andRestore ? `Imported & restored ${j.restored?.products ?? 0} products.` : `Imported ${file.name} to S3.`);
    await refresh();
  }

  if (!s3) {
    return <div className={cn(card, "p-8 text-center text-sm text-muted")}>S3 is not configured — store backups need your AWS bucket.</div>;
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap gap-2">
        <button type="button" disabled={!!busy} onClick={create} className={cn(btnDark)}>
          {busy === "create" ? <Loader2 className="size-4 animate-spin" /> : <Archive className="size-4" />} Create backup
        </button>
        <button type="button" disabled={!!busy} onClick={() => fileRef.current?.click()} className={cn(btnLight)}>
          <Upload className="size-4" /> Upload ZIP
        </button>
        <input ref={fileRef} type="file" accept=".zip" className="hidden" onChange={(e) => {
          const f = e.target.files?.[0]; e.target.value = "";
          if (!f) return;
          const restoreToo = confirm("Also restore this ZIP into the store now? Cancel = only save to S3 library.");
          upload(f, restoreToo);
        }} />
      </div>
      {err && <p className="rounded-xl bg-red-500/10 px-3 py-2 text-sm font-semibold text-red-600">{err}</p>}
      {msg && <p className="rounded-xl bg-emerald-500/10 px-3 py-2 text-sm font-semibold text-emerald-700">{msg}</p>}

      <div className={cn(card, "overflow-hidden")}>
        <div className="border-b border-border px-4 py-3">
          <h2 className="font-display text-lg font-extrabold">Your backups</h2>
          <p className="text-xs text-muted">Stored under catalog/…/backups/ on S3 · keeps latest 12</p>
        </div>
        {!list.length ? (
          <div className="p-10 text-center text-sm text-muted">No backups yet.</div>
        ) : (
          <ul className="divide-y divide-border">
            {list.map((b) => (
              <li key={b.file} className="flex flex-wrap items-center gap-3 px-4 py-3">
                <div className="min-w-0 flex-1">
                  <p className="truncate font-mono text-sm font-semibold">{b.file}</p>
                  <p className="text-xs text-muted">{fmt(b.bytes)}{b.mtime ? ` · ${new Date(b.mtime).toLocaleString("en-IN", { timeZone: "Asia/Kolkata" })} IST` : ""}</p>
                </div>
                <a href={`/api/store/backup?download=${encodeURIComponent(b.file)}`} className={cn(btnLight, "!py-2 !px-3 text-xs")}><Download className="size-3.5" /> Download</a>
                <button type="button" disabled={!!busy} onClick={() => restore(b.file)} className={cn(btnLight, "!py-2 !px-3 text-xs")}>
                  {busy === `restore:${b.file}` ? <Loader2 className="size-3.5 animate-spin" /> : null} Restore
                </button>
                <button type="button" disabled={!!busy} onClick={() => remove(b.file)} className="grid size-9 place-items-center rounded-full text-red-500 hover:bg-red-500/10">
                  <Trash2 className="size-4" />
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
