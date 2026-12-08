"use client";

import { useEffect, useRef, useState } from "react";
import { Copy, ExternalLink, Images, Loader2, Pencil, Trash2, Upload } from "lucide-react";
import { cn } from "@/lib/utils";
import { MediaEditor } from "@/components/store/media-editor";
import { ProgressRing, StorageBar, api, btnDark, card, uploadImage } from "@/components/store/ui";

type Media = { key: string; url: string; kind: string; bytes?: number | null; width?: number | null; height?: number | null };
type Usage = { used: number; limit: number; files: number; label: string };

const FILTERS = [
  { id: "all", label: "All images" },
  { id: "product", label: "Product" },
  { id: "banner", label: "Banner" },
  { id: "logo", label: "Logo" },
  { id: "qr", label: "QR" },
] as const;

export function MediaPanel() {
  const [filter, setFilter] = useState<(typeof FILTERS)[number]["id"]>("all");
  const [items, setItems] = useState<Media[] | null>(null);
  const [usage, setUsage] = useState<Usage | null>(null);
  const [err, setErr] = useState("");
  const [deleting, setDeleting] = useState("");
  const [ups, setUps] = useState<{ id: string; name: string; pct: number }[]>([]);
  const [edit, setEdit] = useState<Media | null>(null);
  const [copied, setCopied] = useState("");
  const ref = useRef<HTMLInputElement>(null);

  async function load() {
    setErr("");
    const q = filter === "all" ? "" : `?kind=${filter}`;
    const r = await fetch(`/api/store/media${q}`).then((x) => x.json()).catch(() => ({ items: [] }));
    setItems(r.items ?? []);
    if (r.usage) setUsage(r.usage);
  }

  useEffect(() => { setItems(null); load(); }, [filter]);

  async function remove(key: string) {
    if (!confirm("Delete this photo from your library? This frees storage and can’t be undone.")) return;
    setDeleting(key); setErr("");
    const r = await api<{ usage: Usage }>(`/api/store/media?k=${encodeURIComponent(key)}`, "DELETE");
    setDeleting("");
    if (r.ok) {
      setItems((it) => (it ?? []).filter((m) => m.key !== key));
      setUsage((u) => (u ? { ...u, ...r.data.usage } : u));
    } else setErr(r.data.error || "Could not delete");
  }

  async function upload(files: File[]) {
    setErr("");
    for (const f of files) {
      const id = Math.random().toString(36).slice(2);
      setUps((u) => [...u, { id, name: f.name, pct: 0 }]);
      try {
        const kind = filter === "all" ? "product" : filter;
        const r = await uploadImage(f, kind as "product" | "logo" | "banner" | "qr", (pct) => setUps((u) => u.map((x) => (x.id === id ? { ...x, pct } : x))));
        setItems((it) => [{ key: r.key, url: r.url, kind }, ...(it ?? [])]);
      } catch (e) {
        setErr((e as Error).message);
      }
      setUps((u) => u.filter((x) => x.id !== id));
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Media</h1>
          <p className="mt-1 text-sm text-muted">Open any photo to crop, frame, adjust and save original or as new.</p>
        </div>
        <button type="button" onClick={() => ref.current?.click()} className={cn(btnDark, "py-2.5")}>
          <Upload className="size-4" /> Upload
        </button>
      </div>

      {usage && <div className={cn(card, "p-4")}><StorageBar usage={usage} /></div>}

      <div className="flex flex-wrap gap-1.5">
        {FILTERS.map((f) => (
          <button key={f.id} type="button" onClick={() => setFilter(f.id)}
            className={cn("rounded-full border px-3 py-1.5 text-xs font-semibold", filter === f.id ? "border-foreground bg-foreground text-background" : "border-border bg-card text-muted")}>
            {f.label}
          </button>
        ))}
      </div>

      {err && <p className="text-sm font-semibold text-red-500">{err}</p>}

      <div className={cn(card, "p-4 sm:p-5")}>
        {items === null ? (
          <p className="py-16 text-center text-sm text-muted"><Loader2 className="mx-auto size-5 animate-spin" /></p>
        ) : items.length === 0 && !ups.length ? (
          <div className="flex flex-col items-center justify-center gap-2 py-16 text-center">
            <span className="grid size-14 place-items-center rounded-2xl bg-foreground/[.04] text-muted"><Images className="size-7" /></span>
            <p className="font-display text-lg font-bold">No photos yet</p>
            <p className="max-w-sm text-sm text-muted">Upload product, banner or logo images — then open them to edit with premium crop & effects.</p>
          </div>
        ) : (
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
            {ups.map((u) => (
              <div key={u.id} className="relative grid aspect-square place-items-center overflow-hidden rounded-2xl border border-border bg-foreground/[.03]">
                <ProgressRing pct={u.pct} />
              </div>
            ))}
            {items.map((m) => (
              <article key={m.key} className="group relative min-w-0 overflow-hidden rounded-2xl border border-border bg-background">
                <button type="button" onClick={() => setEdit(m)} className="relative block aspect-square w-full bg-foreground/[.04]" aria-label="Edit photo">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={m.url} alt="" loading="lazy" className="size-full object-cover transition group-hover:scale-[1.02]" />
                  <span className="absolute inset-x-0 bottom-0 flex gap-1 bg-gradient-to-t from-black/70 to-transparent p-2 opacity-0 transition group-hover:opacity-100">
                    <span className="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-white/95 px-2 py-1.5 text-[11px] font-bold text-black"><Pencil className="size-3" /> Edit</span>
                  </span>
                </button>
                <div className="space-y-1 p-2.5">
                  <p className="truncate font-mono text-[10px] text-muted" title={m.key}>{m.key.split("/").pop()}</p>
                  <div className="flex items-center justify-between gap-1">
                    <span className="text-[10px] font-medium uppercase text-muted">{m.kind}</span>
                    <div className="flex items-center gap-0.5">
                      <button type="button" title="Copy URL" onClick={() => { navigator.clipboard?.writeText(m.url); setCopied(m.key); setTimeout(() => setCopied(""), 1000); }}
                        className="grid size-7 place-items-center rounded-lg text-muted hover:bg-foreground/5 hover:text-foreground">
                        {copied === m.key ? <span className="text-[9px] font-bold">OK</span> : <Copy className="size-3.5" />}
                      </button>
                      <a href={m.url} target="_blank" rel="noopener" className="grid size-7 place-items-center rounded-lg text-muted hover:bg-foreground/5 hover:text-foreground"><ExternalLink className="size-3.5" /></a>
                      <button type="button" disabled={!!deleting} onClick={() => remove(m.key)} className="grid size-7 place-items-center rounded-lg text-muted hover:bg-red-500/10 hover:text-red-600">
                        {deleting === m.key ? <Loader2 className="size-3.5 animate-spin" /> : <Trash2 className="size-3.5" />}
                      </button>
                    </div>
                  </div>
                </div>
              </article>
            ))}
          </div>
        )}
      </div>

      <input ref={ref} type="file" accept="image/*" multiple hidden onChange={(e) => { const fs = Array.from(e.target.files ?? []); e.target.value = ""; if (fs.length) upload(fs); }} />

      {edit && (
        <MediaEditor
          item={edit}
          onClose={() => setEdit(null)}
          onSaved={(r) => {
            if (r.mode === "replace") {
              setItems((it) => (it ?? []).map((m) => (m.key === edit.key ? { ...m, url: r.url } : m)));
            } else {
              setItems((it) => [{ key: r.key, url: r.url, kind: edit.kind || "product" }, ...(it ?? [])]);
            }
          }}
        />
      )}
    </div>
  );
}
