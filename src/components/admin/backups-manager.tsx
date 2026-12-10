"use client";

import { useMemo, useState } from "react";
import { Archive, Database, Download, Loader2, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { adminDate } from "@/components/admin/fmt";

type Row = {
  key: string;
  file: string;
  date: string;
  stamp: string;
  bytes: number;
  modified?: string;
  sizeLabel?: string;
  kind?: "db" | "site";
};

function formatBytes(n: number) {
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

function kindOf(b: Row): "db" | "site" {
  if (b.kind === "site" || b.key.includes("/site/") || b.file.endsWith(".zip")) return "site";
  return "db";
}

export function BackupsManager({ initial, s3 }: { initial: Row[]; s3: boolean }) {
  const [list, setList] = useState<Row[]>(initial);
  const [busy, setBusy] = useState<"create-db" | "create-site" | string | null>(null);
  const [err, setErr] = useState("");
  const [ok, setOk] = useState("");

  const grouped = useMemo(() => {
    const map = new Map<string, Row[]>();
    for (const b of list) {
      const arr = map.get(b.date) || [];
      arr.push(b);
      map.set(b.date, arr);
    }
    return [...map.entries()];
  }, [list]);

  async function refresh() {
    const r = await fetch("/api/admin/backups");
    const j = await r.json().catch(() => ({}));
    if (r.ok) setList(j.backups ?? []);
  }

  async function create(action: "create-db" | "create-site") {
    setErr("");
    setOk("");
    setBusy(action);
    try {
      const r = await fetch("/api/admin/backups", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        setErr(j.error || (action === "create-site" ? "Could not create site backup" : "Could not create DB backup"));
        return;
      }
      const label = action === "create-site" ? "Site backup" : "DB backup";
      setOk(`${label} saved: ${j.backup?.file || ""} (${j.backup?.sizeLabel || ""})`);
      await refresh();
    } finally {
      setBusy(null);
    }
  }

  async function remove(key: string) {
    if (!confirm("Delete this backup from S3?")) return;
    setBusy(key);
    setErr("");
    try {
      const r = await fetch("/api/admin/backups", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action: "delete", key }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        setErr(j.error || "Could not delete");
        return;
      }
      setList((prev) => prev.filter((b) => b.key !== key));
    } finally {
      setBusy(null);
    }
  }

  if (!s3) {
    return (
      <div className="rounded-2xl border border-border bg-card p-8 text-center text-sm text-muted">
        S3 is not configured — backups need your AWS bucket (`AWS_*` env).
      </div>
    );
  }

  const creating = busy === "create-db" || busy === "create-site";

  return (
    <div>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-bold">Backups</h1>
          <p className="mt-1 max-w-xl text-sm text-muted">
            <strong className="font-semibold text-foreground">DB backup</strong> → full MySQL dump under{" "}
            <code className="text-xs">backups/db/</code>.{" "}
            <strong className="font-semibold text-foreground">Site backup</strong> → ZIP with site code + DB under{" "}
            <code className="text-xs">backups/site/</code> (env secrets &amp; node_modules skipped; catalog media stays on S3).
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button
            type="button"
            disabled={!!busy}
            onClick={() => create("create-db")}
            className="inline-flex items-center gap-2 rounded-full border border-border bg-card px-4 py-2.5 text-sm font-semibold hover:bg-foreground/5 disabled:opacity-50"
          >
            {busy === "create-db" ? <Loader2 className="size-4 animate-spin" /> : <Database className="size-4" />}
            Create DB backup
          </button>
          <button
            type="button"
            disabled={!!busy}
            onClick={() => create("create-site")}
            className="inline-flex items-center gap-2 rounded-full bg-foreground px-4 py-2.5 text-sm font-semibold text-background disabled:opacity-50"
          >
            {busy === "create-site" ? <Loader2 className="size-4 animate-spin" /> : <Archive className="size-4" />}
            Create site backup
          </button>
        </div>
      </div>

      {creating && (
        <p className="mt-4 rounded-xl bg-foreground/5 px-4 py-3 text-sm text-muted">
          {busy === "create-site"
            ? "Building site ZIP + full DB dump and uploading to S3 — this can take a minute…"
            : "Dumping the full database and uploading to S3…"}
        </p>
      )}
      {err && <p className="mt-4 rounded-xl bg-red-500/10 px-4 py-3 text-sm text-red-600">{err}</p>}
      {ok && <p className="mt-4 rounded-xl bg-emerald-500/10 px-4 py-3 text-sm text-emerald-700">{ok}</p>}

      <div className="mt-6 space-y-5">
        {!grouped.length && (
          <div className="rounded-2xl border border-border bg-card p-10 text-center text-sm text-muted">
            No backups yet — create a DB or site backup above.
          </div>
        )}
        {grouped.map(([date, rows]) => (
          <section key={date} className="overflow-hidden rounded-2xl border border-border bg-card">
            <div className="flex items-center justify-between border-b border-border px-4 py-3">
              <div>
                <p className="font-display text-lg font-bold">{adminDate(`${date} 12:00:00`)}</p>
                <p className="text-xs text-muted">
                  {date} · {rows.length} file{rows.length === 1 ? "" : "s"}
                </p>
              </div>
            </div>
            <ul className="divide-y divide-border">
              {rows.map((b) => {
                const kind = kindOf(b);
                return (
                  <li key={b.key} className="flex flex-wrap items-center gap-3 px-4 py-3">
                    <div className="min-w-0 flex-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <span
                          className={cn(
                            "rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide",
                            kind === "site" ? "bg-foreground text-background" : "bg-foreground/10 text-foreground",
                          )}
                        >
                          {kind === "site" ? "Site + DB" : "DB"}
                        </span>
                        <p className="truncate text-sm font-semibold">{b.file}</p>
                      </div>
                      <p className="mt-0.5 text-xs text-muted">
                        {b.sizeLabel || formatBytes(b.bytes)}
                        {b.modified ? ` · ${adminDate(b.modified)}` : ""}
                        {b.stamp ? ` · ${b.stamp.slice(9, 11)}:${b.stamp.slice(11, 13)}:${b.stamp.slice(13, 15)} IST` : ""}
                        {" · "}
                        <code className="text-[11px]">{kind === "site" ? `backups/site/${date}/` : `backups/db/${date}/`}</code>
                      </p>
                    </div>
                    <a
                      href={`/api/admin/backups?download=${encodeURIComponent(b.key)}`}
                      className="inline-flex items-center gap-1.5 rounded-full border border-border px-3 py-2 text-xs font-semibold hover:bg-foreground/5"
                    >
                      <Download className="size-3.5" /> Download
                    </a>
                    <button
                      type="button"
                      disabled={busy === b.key}
                      onClick={() => remove(b.key)}
                      className="inline-flex items-center gap-1.5 rounded-full border border-border px-3 py-2 text-xs font-semibold text-red-600 hover:bg-red-500/10 disabled:opacity-50"
                    >
                      {busy === b.key ? <Loader2 className="size-3.5 animate-spin" /> : <Trash2 className="size-3.5" />}
                      Delete
                    </button>
                  </li>
                );
              })}
            </ul>
          </section>
        ))}
      </div>
    </div>
  );
}
