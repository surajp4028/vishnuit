"use client";

import { useState } from "react";
import { cn } from "@/lib/utils";
import { ImagePick, input } from "@/components/store/ui";
import { emptyPopup, type PopupPosition, type StorePopup } from "@/lib/store-popups";

const POS: { k: PopupPosition; label: string }[] = [
  { k: "tl", label: "Top left" }, { k: "tc", label: "Top" }, { k: "tr", label: "Top right" },
  { k: "ml", label: "Left" }, { k: "mc", label: "Center" }, { k: "mr", label: "Right" },
  { k: "bl", label: "Bottom left" }, { k: "bc", label: "Bottom" }, { k: "br", label: "Bottom right" },
];

const place: Record<PopupPosition, string> = {
  tl: "top-2 left-2", tc: "top-2 left-1/2 -translate-x-1/2", tr: "top-2 right-2",
  ml: "top-1/2 left-2 -translate-y-1/2", mc: "top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2", mr: "top-1/2 right-2 -translate-y-1/2",
  bl: "bottom-2 left-2", bc: "bottom-2 left-1/2 -translate-x-1/2", br: "bottom-2 right-2",
};

const radius = (c: StorePopup["corners"]) => (c === "sharp" ? "0px" : c === "round" ? "22px" : "14px");
const shadow = (s: StorePopup["shadow"]) => (s === "none" ? "none" : s === "strong" ? "0 28px 70px -18px rgba(10,15,31,.55)" : "0 16px 40px -18px rgba(10,15,31,.35)");

export function PopupFields({ popups, onChange }: { popups: StorePopup[]; onChange: (next: StorePopup[]) => void }) {
  const [selected, setSelected] = useState<string | null>(popups[0]?.id ?? null);
  const p = popups.find((x) => x.id === selected) ?? popups[0] ?? null;
  const upd = (id: string, x: Partial<StorePopup>) => onChange(popups.map((item) => (item.id === id ? { ...item, ...x } : item)));

  return (
    <div className="grid gap-3 md:grid-cols-[180px_minmax(0,1fr)]">
      <div className="space-y-2">
        {popups.map((item, i) => (
          <button key={item.id} type="button" onClick={() => setSelected(item.id)} className={cn("flex w-full items-center gap-2 rounded-xl border px-2.5 py-2 text-left", p?.id === item.id ? "border-foreground bg-foreground/[.03]" : "border-border")}>
            <span className="grid size-7 shrink-0 place-items-center rounded-lg bg-foreground/5 text-[11px] font-bold">{i + 1}</span>
            <span className="min-w-0 flex-1">
              <span className="block truncate text-[13px] font-semibold">{item.name || "Popup"}</span>
              <span className="block text-[11px] text-muted">{item.status === "published" ? "Published" : "Draft"}</span>
            </span>
          </button>
        ))}
        {popups.length < 8 ? (
          <button type="button" onClick={() => { const n = emptyPopup(); onChange([...popups, n]); setSelected(n.id); }} className="flex w-full items-center justify-center rounded-xl border-2 border-dashed border-border py-2 text-[12px] font-semibold text-muted hover:text-foreground">Add popup</button>
        ) : (
          <p className="text-center text-[11px] text-muted">8 popups is the maximum.</p>
        )}
      </div>
      {!p ? (
        <p className="rounded-2xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted">No popups yet. Add one to start.</p>
      ) : (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_220px]">
          <div className="space-y-3">
            <div className="flex flex-wrap items-center gap-2">
              <input value={p.name} maxLength={60} onChange={(e) => upd(p.id, { name: e.target.value })} className={cn(input, "max-w-[220px] rounded-xl px-3 py-2 text-[13px]")} />
              <button type="button" onClick={() => upd(p.id, { status: p.status === "published" ? "draft" : "published" })} className={cn("rounded-full px-3 py-1.5 text-[11px] font-bold", p.status === "published" ? "bg-emerald-500/10 text-emerald-700" : "bg-foreground/5 text-muted")}>{p.status === "published" ? "Published" : "Draft"}</button>
              <button type="button" disabled={popups.length >= 8} onClick={() => { const copy = { ...p, id: `p${Date.now().toString(36)}`, name: `${p.name || "Popup"} copy`, status: "draft" as const }; onChange([...popups, copy]); setSelected(copy.id); }} className="rounded-full border border-border px-3 py-1.5 text-[11px] font-semibold disabled:opacity-40">Duplicate</button>
              <button type="button" onClick={() => { if (!confirm("Delete this popup?")) return; const next = popups.filter((x) => x.id !== p.id); onChange(next); setSelected(next[0]?.id ?? null); }} className="ml-auto rounded-full px-3 py-1.5 text-[11px] font-semibold text-red-600 hover:bg-red-500/10">Delete</button>
            </div>
            <div className="grid gap-2 sm:grid-cols-2">
              <input value={p.eyebrow} maxLength={40} onChange={(e) => upd(p.id, { eyebrow: e.target.value })} placeholder="Eyebrow" className={cn(input, "rounded-xl px-3 py-2 text-[13px]")} />
              <input value={p.title} maxLength={80} onChange={(e) => upd(p.id, { title: e.target.value })} placeholder="Title" className={cn(input, "rounded-xl px-3 py-2 text-[13px]")} />
            </div>
            <textarea value={p.body} maxLength={280} rows={3} onChange={(e) => upd(p.id, { body: e.target.value })} placeholder="Message" className={cn(input, "resize-y rounded-xl px-3 py-2 text-[13px]")} />
            <div className="grid gap-2 sm:grid-cols-2">
              <input value={p.cta} maxLength={30} onChange={(e) => upd(p.id, { cta: e.target.value })} placeholder="Button text" className={cn(input, "rounded-xl px-3 py-2 text-[13px]")} />
              <input value={p.link} maxLength={300} onChange={(e) => upd(p.id, { link: e.target.value })} placeholder="Button link, /shop or https://" className={cn(input, "rounded-xl px-3 py-2 text-[13px]")} />
            </div>
            <div className="max-w-[220px]"><ImagePick value={p.image || null} onChange={(k) => upd(p.id, { image: k ?? "" })} kind="banner" label="Image" aspect="aspect-[16/9]" /></div>
            <div className="grid grid-cols-3 gap-2">
              <label className="text-[11px] font-semibold text-muted">Background<input type="color" value={p.bg} onChange={(e) => upd(p.id, { bg: e.target.value })} className="mt-1 h-9 w-full rounded-lg border border-border" /></label>
              <label className="text-[11px] font-semibold text-muted">Text<input type="color" value={p.color} onChange={(e) => upd(p.id, { color: e.target.value })} className="mt-1 h-9 w-full rounded-lg border border-border" /></label>
              <label className="text-[11px] font-semibold text-muted">Button<input type="color" value={p.accent} onChange={(e) => upd(p.id, { accent: e.target.value })} className="mt-1 h-9 w-full rounded-lg border border-border" /></label>
            </div>
            <div>
              <p className="mb-1 text-[11px] font-semibold text-muted">Position</p>
              <div className="grid w-[112px] grid-cols-3 gap-1">
                {POS.map((pos) => (
                  <button key={pos.k} type="button" title={pos.label} aria-label={pos.label} onClick={() => upd(p.id, { position: pos.k })} className={cn("grid size-8 place-items-center rounded-lg border", p.position === pos.k ? "border-foreground bg-foreground" : "border-border")}>
                    <span className={cn("size-1.5 rounded-full", p.position === pos.k ? "bg-background" : "bg-foreground/40")} />
                  </button>
                ))}
              </div>
            </div>
            <div className="grid gap-2 sm:grid-cols-3">
              <label className="text-[11px] font-semibold text-muted">Trigger
                <select value={p.trigger} onChange={(e) => upd(p.id, { trigger: e.target.value as StorePopup["trigger"] })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")}>
                  <option value="load">On page load</option>
                  <option value="scroll">After scroll</option>
                  <option value="delay">After a delay</option>
                </select>
              </label>
              <label className="text-[11px] font-semibold text-muted">Delay (seconds)<input type="number" min={0} max={60} value={p.delay} onChange={(e) => upd(p.id, { delay: Number(e.target.value) })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")} /></label>
              <label className="text-[11px] font-semibold text-muted">Scroll %<input type="number" min={1} max={100} value={p.scrollPercent} onChange={(e) => upd(p.id, { scrollPercent: Number(e.target.value) })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")} /></label>
            </div>
            <div className="grid gap-2 sm:grid-cols-3">
              <label className="text-[11px] font-semibold text-muted">Auto-close (seconds, 0 = off)<input type="number" min={0} max={120} value={p.autoClose} onChange={(e) => upd(p.id, { autoClose: Number(e.target.value) })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")} /></label>
              <label className="text-[11px] font-semibold text-muted">Animation
                <select value={p.animation} onChange={(e) => upd(p.id, { animation: e.target.value as StorePopup["animation"] })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")}>
                  <option value="fade">Fade</option><option value="slide">Slide up</option><option value="zoom">Zoom</option><option value="none">None</option>
                </select>
              </label>
              <label className="text-[11px] font-semibold text-muted">Corners
                <select value={p.corners} onChange={(e) => upd(p.id, { corners: e.target.value as StorePopup["corners"] })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")}>
                  <option value="sharp">Sharp</option><option value="soft">Soft</option><option value="round">Round</option>
                </select>
              </label>
            </div>
            <div className="grid gap-2 sm:grid-cols-3">
              <label className="text-[11px] font-semibold text-muted">Shadow
                <select value={p.shadow} onChange={(e) => upd(p.id, { shadow: e.target.value as StorePopup["shadow"] })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")}>
                  <option value="none">None</option><option value="soft">Soft</option><option value="strong">Strong</option>
                </select>
              </label>
              <label className="text-[11px] font-semibold text-muted">Frequency
                <select value={p.frequency} onChange={(e) => upd(p.id, { frequency: e.target.value as StorePopup["frequency"] })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")}>
                  <option value="once">Once</option><option value="times">A number of times</option><option value="always">Every visit</option>
                </select>
              </label>
              <label className="text-[11px] font-semibold text-muted">Times to show<input type="number" min={1} max={20} value={p.frequencyCount} onChange={(e) => upd(p.id, { frequencyCount: Number(e.target.value) })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")} /></label>
            </div>
            <div className="grid gap-2 sm:grid-cols-2">
              <label className="text-[11px] font-semibold text-muted">Show on
                <select value={p.pages} onChange={(e) => upd(p.id, { pages: e.target.value as StorePopup["pages"] })} className={cn(input, "mt-1 rounded-xl px-3 py-2 text-[13px]")}>
                  <option value="all">Every page</option><option value="home">Home page only</option>
                </select>
              </label>
              <label className="flex items-center justify-between rounded-xl border border-border px-3 py-2 text-[13px] font-semibold">Close button<input type="checkbox" checked={p.closeButton} onChange={(e) => upd(p.id, { closeButton: e.target.checked })} /></label>
            </div>
            <p className="text-[11px] text-muted">Drafts never appear for shoppers. Publish, then save storefront.</p>
          </div>
          <div>
            <p className="mb-2 text-[11px] font-bold tracking-[2px] text-muted">LIVE PREVIEW</p>
            <div className="relative h-[280px] overflow-hidden rounded-2xl border border-border bg-[#f4f5f8]">
              <div className="absolute inset-x-0 top-0 h-8 border-b border-black/5 bg-white/80" />
              <div className="absolute inset-x-3 top-11 space-y-1.5"><div className="h-10 rounded-md bg-black/5" /><div className="h-2 w-2/3 rounded bg-black/10" /><div className="h-2 w-1/2 rounded bg-black/5" /></div>
              <div className={cn("absolute w-[168px] overflow-hidden text-left", place[p.position])} style={{ background: p.bg, color: p.color, borderRadius: radius(p.corners), boxShadow: shadow(p.shadow) }}>
                {p.image ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={`/api/catalog/img?k=${encodeURIComponent(p.image)}`} alt="" className="h-16 w-full object-cover" />
                ) : null}
                <div className="relative p-2.5">
                  {p.closeButton && <span className="absolute top-1.5 right-1.5 text-[11px] opacity-60">×</span>}
                  {p.eyebrow && <p className="text-[9px] font-bold tracking-[1.5px] uppercase opacity-70">{p.eyebrow}</p>}
                  <p className="pr-3 text-[12px] font-bold leading-tight">{p.title || "Title"}</p>
                  {p.body && <p className="mt-1 text-[10px] leading-snug opacity-80">{p.body}</p>}
                  {p.cta && <span className="mt-2 inline-block rounded-full px-2 py-1 text-[9px] font-bold text-white" style={{ background: p.accent }}>{p.cta}</span>}
                </div>
              </div>
            </div>
            <p className="mt-2 text-[11px] text-muted">{p.animation} · {p.trigger}{p.trigger === "scroll" ? ` ${p.scrollPercent}%` : ""} · {p.delay}s delay</p>
          </div>
        </div>
      )}
    </div>
  );
}
