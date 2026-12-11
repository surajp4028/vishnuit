"use client";

import { useEffect, useRef, useState } from "react";
import { cn } from "@/lib/utils";
import { ImagePick, imgUrl } from "@/components/store/ui";
import { defaultPopup, emptyPopup, POPUP_TEMPLATES, type PopupPosition, type StorePopup } from "@/lib/store-popups";

const POS: { k: PopupPosition; label: string }[] = [
  { k: "tl", label: "Top left" }, { k: "tc", label: "Top" }, { k: "tr", label: "Top right" },
  { k: "ml", label: "Left" }, { k: "mc", label: "Center" }, { k: "mr", label: "Right" },
  { k: "bl", label: "Bottom left" }, { k: "bc", label: "Bottom" }, { k: "br", label: "Bottom right" },
];

const place: Record<PopupPosition, string> = {
  tl: "top-2 left-2", tc: "top-2 left-1/2 -translate-x-1/2", tr: "top-2 right-2",
  ml: "top-1/2 left-2 -translate-y-1/2", mc: "inset-0 m-auto h-fit w-fit", mr: "top-1/2 right-2 -translate-y-1/2",
  bl: "bottom-2 left-2", bc: "bottom-2 left-1/2 -translate-x-1/2", br: "bottom-2 right-2",
};

const radius = (c: StorePopup["corners"]) => (c === "sharp" ? "0px" : c === "round" ? "18px" : "12px");
const shadow = (s: StorePopup["shadow"]) => (s === "none" ? "none" : s === "strong" ? "0 28px 70px -18px rgba(10,15,31,.55)" : "0 16px 40px -18px rgba(10,15,31,.35)");
const field = "mt-0.5 w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-[12px] outline-none focus:border-foreground/40";

function photoOf(p: StorePopup) {
  return imgUrl(p.image || null) || "/popup-default.jpg";
}

function Mini({ p }: { p: StorePopup }) {
  const src = photoOf(p);
  if (p.layout === "bar") {
    return (
      <span className="flex w-[92%] items-center gap-1.5 rounded-full px-2 py-1.5" style={{ background: p.bg, color: p.color }}>
        <span className="min-w-0 flex-1 truncate text-[8px] font-bold">{p.title}</span>
        <span className="rounded-full px-1.5 py-0.5 text-[7px] font-bold text-white" style={{ background: p.accent }}>{p.cta}</span>
      </span>
    );
  }
  if (p.layout === "stack") {
    return (
      <span className="block w-[78px] overflow-hidden rounded-lg shadow-lg" style={{ background: p.bg, color: p.color }}>
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img src={src} alt="" className="h-7 w-full object-cover" />
        <span className="block px-1.5 py-1 text-[8px] font-extrabold leading-tight">{p.title}</span>
      </span>
    );
  }
  return (
    <span className="flex h-[62px] w-[118px] overflow-hidden rounded-md shadow-lg" style={{ background: p.bg, color: p.color }}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={src} alt="" className="h-full w-[46%] object-cover" />
      <span className="relative flex-1 p-1.5">
        <span className="absolute top-0.5 right-1 text-[8px] opacity-50">×</span>
        <span className="block pr-2 text-[7px] font-extrabold leading-tight">{p.title}</span>
        {p.collectEmail && <span className="mt-1 block h-2 rounded-[2px] border border-black/10 bg-white" />}
        <span className="mt-1 block h-2 rounded-[2px]" style={{ background: p.accent }} />
      </span>
    </span>
  );
}

function Preview({ p }: { p: StorePopup }) {
  const src = photoOf(p);
  const box = { background: p.bg, color: p.color, borderRadius: radius(p.corners), boxShadow: shadow(p.shadow) };
  if (p.layout === "bar") {
    return (
      <div className="flex w-[min(340px,92%)] items-center gap-2.5 px-3 py-2.5" style={box}>
        <div className="min-w-0 flex-1">
          <p className="text-[12px] font-extrabold">{p.title || "Title"}</p>
          {p.body && <p className="text-[10px] opacity-75">{p.body}</p>}
        </div>
        {p.cta && <span className="rounded-full px-2.5 py-1 text-[10px] font-bold text-white" style={{ background: p.accent }}>{p.cta}</span>}
        {p.closeButton && <span className="text-sm opacity-55">×</span>}
      </div>
    );
  }
  if (p.layout === "stack") {
    return (
      <div className="w-[168px] overflow-hidden" style={box}>
        {p.image ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={src} alt="" className="h-[72px] w-full object-cover" />
        ) : null}
        <div className="relative p-3">
          {p.closeButton && <span className="absolute top-1.5 right-2 text-[13px] opacity-55">×</span>}
          {p.eyebrow && <p className="pr-4 text-[8px] font-bold tracking-[.12em] uppercase opacity-65">{p.eyebrow}</p>}
          <p className="pr-4 text-[13px] font-extrabold leading-tight">{p.title || "Title"}</p>
          {p.body && <p className="mt-1 text-[10px] leading-snug opacity-80">{p.body}</p>}
          {p.cta && <span className="mt-2 inline-block rounded-full px-2 py-1 text-[9px] font-bold text-white" style={{ background: p.accent }}>{p.cta}</span>}
        </div>
      </div>
    );
  }
  return (
    <div className="flex min-h-[196px] w-[min(360px,94%)] overflow-hidden" style={box}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img src={src} alt="" className="w-[42%] object-cover" />
      <div className="relative flex-1 px-3.5 pt-4 pb-3">
        {p.closeButton && <span className="absolute top-2 right-2 text-[13px] opacity-55">×</span>}
        {p.eyebrow && <p className="pr-4 text-[8px] font-bold tracking-[.14em] uppercase opacity-60">{p.eyebrow}</p>}
        <p className="pr-4 text-[15px] font-extrabold leading-[1.15] tracking-tight">{p.title || "Title"}</p>
        {p.body && <p className="mt-1.5 text-[10px] leading-snug opacity-70">{p.body}</p>}
        {p.collectEmail && p.choiceLabel && p.choices.length > 0 && <p className="mt-2 text-[8px] font-bold opacity-70">{p.choiceLabel}</p>}
        {p.collectEmail && p.choices.length > 0 && (
          <div className="mt-1 flex flex-wrap gap-1">
            {p.choices.map((c, i) => (
              <span key={c} className="rounded-full border px-1.5 py-0.5 text-[8px] font-bold" style={{ borderColor: i === 0 ? p.accent : "rgba(0,0,0,.12)" }}>{c}</span>
            ))}
          </div>
        )}
        {p.collectEmail && <div className="mt-2 rounded-md border border-black/15 bg-white px-2 py-1.5 text-[10px] text-black/45">{p.emailPlaceholder || "Email address"}</div>}
        {p.cta && <div className="mt-1.5 rounded-md py-1.5 text-center text-[10px] font-extrabold text-white" style={{ background: p.accent }}>{p.cta}</div>}
        {p.dismissText && <p className="mt-1.5 text-center text-[9px] opacity-55">{p.dismissText}</p>}
      </div>
    </div>
  );
}

export function PopupFields({ popups, onChange }: { popups: StorePopup[]; onChange: (next: StorePopup[]) => void }) {
  const seeded = useRef(false);
  const [selected, setSelected] = useState<string | null>(popups[0]?.id ?? "default-newsletter");
  const [choiceDraft, setChoiceDraft] = useState<string | null>(null);

  useEffect(() => {
    if (seeded.current) return;
    seeded.current = true;
    if (!popups.length) onChange([defaultPopup()]);
  }, [popups, onChange]);

  const list = popups.length ? popups : [defaultPopup()];
  const p = list.find((x) => x.id === selected) ?? list[0] ?? null;
  const upd = (id: string, x: Partial<StorePopup>) => onChange(list.map((item) => (item.id === id ? { ...item, ...x } : item)));

  const applyTemplate = (id: string) => {
    const t = POPUP_TEMPLATES.find((x) => x.id === id);
    if (!t || !p) return;
    const made = t.make();
    upd(p.id, { ...made, id: p.id, status: p.status, image: p.image || made.image, template: t.id });
  };

  return (
    <div className="space-y-3">
      <div>
        <p className="mb-1.5 text-[10px] font-bold tracking-[1.6px] text-muted">READY-MADE TEMPLATES</p>
        <div className="flex gap-2 overflow-x-auto pb-1">
          {POPUP_TEMPLATES.map((t) => {
            const sample = t.make();
            const on = p?.template === t.id;
            return (
              <button key={t.id} type="button" onClick={() => applyTemplate(t.id)} className={cn("min-w-[132px] flex-1 rounded-xl border p-1.5 text-left transition", on ? "border-foreground bg-foreground/[.03]" : "border-border hover:border-foreground/30")}>
                <span className="relative flex h-[74px] items-center justify-center overflow-hidden rounded-lg bg-[#2a2d36]"><Mini p={sample} /></span>
                <span className="mt-1.5 block text-[12px] font-semibold leading-tight">{t.name}</span>
                <span className="block text-[10px] text-muted">{t.hint}</span>
              </button>
            );
          })}
        </div>
      </div>
      <div className="flex flex-wrap items-center gap-1.5">
        {list.map((item) => (
          <button key={item.id} type="button" onClick={() => { setSelected(item.id); setChoiceDraft(null); }} className={cn("inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[12px] font-semibold", p?.id === item.id ? "border-foreground bg-foreground text-background" : "border-border")}>
            {item.name || "Popup"}
            <span className={cn("text-[10px] font-medium", p?.id === item.id ? "opacity-70" : "text-muted")}>{item.status === "published" ? "Live" : "Draft"}</span>
          </button>
        ))}
        {list.length < 8 ? (
          <button type="button" onClick={() => { const n = emptyPopup(); onChange([...list, n]); setSelected(n.id); }} className="rounded-full border border-dashed border-border px-2.5 py-1 text-[12px] font-semibold text-muted hover:text-foreground">Add popup</button>
        ) : (
          <span className="text-[11px] text-muted">8 popups is the maximum.</span>
        )}
      </div>
      {!p ? (
        <p className="rounded-2xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted">No popups yet. Pick a template to start.</p>
      ) : (
        <div className="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">
          <div className="space-y-2.5">
            <div className="flex flex-wrap items-center gap-1.5">
              <input value={p.name} maxLength={60} onChange={(e) => upd(p.id, { name: e.target.value })} className={cn(field, "mt-0 max-w-[160px]")} />
              <button type="button" onClick={() => upd(p.id, { status: p.status === "published" ? "draft" : "published" })} className={cn("rounded-full px-2.5 py-1 text-[11px] font-bold", p.status === "published" ? "bg-emerald-500/10 text-emerald-700" : "bg-foreground/5 text-muted")}>{p.status === "published" ? "Published" : "Draft"}</button>
              <button type="button" disabled={list.length >= 8} onClick={() => { const copy = { ...p, id: `p${Date.now().toString(36)}`, name: `${p.name || "Popup"} copy`, status: "draft" as const }; onChange([...list, copy]); setSelected(copy.id); }} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold disabled:opacity-40">Duplicate</button>
              <button type="button" onClick={() => { if (!confirm("Delete this popup?")) return; const next = list.filter((x) => x.id !== p.id); onChange(next); setSelected(next[0]?.id ?? null); }} className="ml-auto rounded-full px-2.5 py-1 text-[11px] font-semibold text-red-600 hover:bg-red-500/10">Delete</button>
            </div>
            <div className="flex flex-wrap gap-1">
              {([["split", "Split"], ["stack", "Card"], ["bar", "Bar"]] as const).map(([k, label]) => (
                <button key={k} type="button" onClick={() => upd(p.id, { layout: k })} className={cn("rounded-full px-2.5 py-1 text-[11px] font-semibold", p.layout === k ? "bg-foreground text-background" : "border border-border")}>{label}</button>
              ))}
            </div>
            <div className="grid gap-2 sm:grid-cols-2">
              <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Eyebrow<input value={p.eyebrow} maxLength={40} onChange={(e) => upd(p.id, { eyebrow: e.target.value })} className={field} /></label>
              <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Heading<input value={p.title} maxLength={80} onChange={(e) => upd(p.id, { title: e.target.value })} className={field} /></label>
            </div>
            <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Short text<textarea value={p.body} maxLength={280} rows={2} onChange={(e) => upd(p.id, { body: e.target.value })} className={cn(field, "resize-y")} /></label>
            <div className="grid gap-2 sm:grid-cols-2">
              <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Button text<input value={p.cta} maxLength={30} onChange={(e) => upd(p.id, { cta: e.target.value })} className={field} /></label>
              {p.collectEmail ? (
                <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Email placeholder<input value={p.emailPlaceholder} maxLength={40} onChange={(e) => upd(p.id, { emailPlaceholder: e.target.value })} className={field} /></label>
              ) : (
                <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Button link<input value={p.link} maxLength={300} onChange={(e) => upd(p.id, { link: e.target.value })} placeholder="/shop or https://" className={field} /></label>
              )}
            </div>
            <label className="flex items-center justify-between rounded-lg border border-border px-2.5 py-1.5 text-[12px] font-semibold">Collect email<input type="checkbox" checked={p.collectEmail} onChange={(e) => upd(p.id, { collectEmail: e.target.checked })} /></label>
            {p.collectEmail && (
              <>
                <div className="grid gap-2 sm:grid-cols-2">
                  <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Choice label<input value={p.choiceLabel} maxLength={40} onChange={(e) => upd(p.id, { choiceLabel: e.target.value })} className={field} /></label>
                  <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Optional choices<input value={choiceDraft ?? p.choices.join(", ")} maxLength={120} onChange={(e) => { setChoiceDraft(e.target.value); upd(p.id, { choices: e.target.value.split(",").map((s) => s.trim()).filter(Boolean).slice(0, 4) }); }} onBlur={() => setChoiceDraft(null)} placeholder="Women, Men, Everyone" className={field} /></label>
                </div>
                <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Success message<input value={p.successText} maxLength={160} onChange={(e) => upd(p.id, { successText: e.target.value })} className={field} /></label>
              </>
            )}
            <label className="block text-[10px] font-semibold tracking-wide text-muted uppercase">Dismiss text<input value={p.dismissText} maxLength={30} onChange={(e) => upd(p.id, { dismissText: e.target.value })} placeholder="No thanks" className={field} /></label>
            <div className="max-w-[180px]"><ImagePick value={p.image || null} onChange={(k) => upd(p.id, { image: k ?? "" })} kind="banner" label="Photo" aspect="aspect-[3/4]" /></div>
            <div className="grid grid-cols-3 gap-2">
              <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Panel<input type="color" value={p.bg} onChange={(e) => upd(p.id, { bg: e.target.value })} className="mt-0.5 h-8 w-full rounded-md border border-border" /></label>
              <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Text<input type="color" value={p.color} onChange={(e) => upd(p.id, { color: e.target.value })} className="mt-0.5 h-8 w-full rounded-md border border-border" /></label>
              <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Button<input type="color" value={p.accent} onChange={(e) => upd(p.id, { accent: e.target.value })} className="mt-0.5 h-8 w-full rounded-md border border-border" /></label>
            </div>
            <details className="rounded-xl border border-border px-3 py-2">
              <summary className="cursor-pointer text-[12px] font-semibold">Timing and display</summary>
              <div className="mt-2 space-y-2">
                <div>
                  <p className="mb-1 text-[10px] font-semibold tracking-wide text-muted uppercase">Position</p>
                  <div className="grid w-[84px] grid-cols-3 gap-1">
                    {POS.map((pos) => (
                      <button key={pos.k} type="button" title={pos.label} aria-label={pos.label} onClick={() => upd(p.id, { position: pos.k })} className={cn("grid size-6 place-items-center rounded-md border", p.position === pos.k ? "border-foreground bg-foreground" : "border-border")}>
                        <span className={cn("size-1 rounded-full", p.position === pos.k ? "bg-background" : "bg-foreground/35")} />
                      </button>
                    ))}
                  </div>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Trigger
                    <select value={p.trigger} onChange={(e) => upd(p.id, { trigger: e.target.value as StorePopup["trigger"] })} className={field}>
                      <option value="load">On page load</option><option value="scroll">After scroll</option><option value="delay">After a delay</option>
                    </select>
                  </label>
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Delay (seconds)<input type="number" min={0} max={60} value={p.delay} onChange={(e) => upd(p.id, { delay: Number(e.target.value) })} className={field} /></label>
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Scroll %<input type="number" min={1} max={100} value={p.scrollPercent} onChange={(e) => upd(p.id, { scrollPercent: Number(e.target.value) })} className={field} /></label>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Auto-close (0 = off)<input type="number" min={0} max={120} value={p.autoClose} onChange={(e) => upd(p.id, { autoClose: Number(e.target.value) })} className={field} /></label>
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Animation
                    <select value={p.animation} onChange={(e) => upd(p.id, { animation: e.target.value as StorePopup["animation"] })} className={field}>
                      <option value="fade">Fade</option><option value="slide">Slide up</option><option value="zoom">Zoom</option><option value="none">None</option>
                    </select>
                  </label>
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Corners
                    <select value={p.corners} onChange={(e) => upd(p.id, { corners: e.target.value as StorePopup["corners"] })} className={field}>
                      <option value="sharp">Sharp</option><option value="soft">Soft</option><option value="round">Round</option>
                    </select>
                  </label>
                </div>
                <div className="grid gap-2 sm:grid-cols-3">
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Shadow
                    <select value={p.shadow} onChange={(e) => upd(p.id, { shadow: e.target.value as StorePopup["shadow"] })} className={field}>
                      <option value="none">None</option><option value="soft">Soft</option><option value="strong">Strong</option>
                    </select>
                  </label>
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Frequency
                    <select value={p.frequency} onChange={(e) => upd(p.id, { frequency: e.target.value as StorePopup["frequency"] })} className={field}>
                      <option value="once">Once</option><option value="times">A number of times</option><option value="always">Every visit</option>
                    </select>
                  </label>
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Times to show<input type="number" min={1} max={20} value={p.frequencyCount} onChange={(e) => upd(p.id, { frequencyCount: Number(e.target.value) })} className={field} /></label>
                </div>
                <div className="grid gap-2 sm:grid-cols-2">
                  <label className="text-[10px] font-semibold tracking-wide text-muted uppercase">Show on
                    <select value={p.pages} onChange={(e) => upd(p.id, { pages: e.target.value as StorePopup["pages"] })} className={field}>
                      <option value="all">Every page</option><option value="home">Home page only</option>
                    </select>
                  </label>
                  <label className="flex items-center justify-between rounded-lg border border-border px-2.5 py-1.5 text-[12px] font-semibold">Close button<input type="checkbox" checked={p.closeButton} onChange={(e) => upd(p.id, { closeButton: e.target.checked })} /></label>
                </div>
              </div>
            </details>
            <p className="text-[11px] text-muted">Drafts stay hidden from shoppers. Publish, then save storefront.</p>
          </div>
          <div className="lg:sticky lg:top-24">
            <p className="mb-1.5 text-[10px] font-bold tracking-[1.6px] text-muted">LIVE PREVIEW</p>
            <div className="relative h-[320px] overflow-hidden rounded-2xl border border-border bg-[#eceae6]">
              <div className="absolute inset-0 bg-[#0a0f1f]/45" />
              <div className={cn("absolute flex items-center justify-center", p.layout === "split" || p.position === "mc" ? "inset-0" : place[p.position])}>
                <Preview p={p} />
              </div>
            </div>
            <p className="mt-1.5 text-[11px] text-muted">{p.layout} · {p.animation} · {p.trigger} · {p.delay}s</p>
          </div>
        </div>
      )}
    </div>
  );
}
