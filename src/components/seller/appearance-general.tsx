"use client";
import { Check, ExternalLink } from "lucide-react";
import { cn } from "@/lib/utils";
import { btnLight, card, input } from "@/components/store/ui";
import type { AppearGeneral, AppearTypeRow, StoreAppearance } from "@/lib/store-appearance";

const LOOKS = [
  { k: "sharp" as const, name: "Sharp", like: "Bold · Snitch / Zara", r: "0px", pill: "0px" },
  { k: "minimal" as const, name: "Minimal", like: "Clean · Myntra", r: "4px", pill: "4px" },
  { k: "soft" as const, name: "Soft", like: "Rounded · gifts", r: "14px", pill: "999px" },
];

const BRAND: { key: keyof AppearGeneral["colors"]; title: string }[] = [
  { key: "primary", title: "Primary" },
  { key: "secondary", title: "Secondary" },
  { key: "tertiary", title: "Tertiary" },
];
const SURFACE: { key: keyof AppearGeneral["colors"]; title: string }[] = [
  { key: "background", title: "Background" },
  { key: "foreground", title: "Text" },
  { key: "muted", title: "Muted" },
  { key: "border", title: "Border" },
  { key: "card", title: "Card" },
  { key: "success", title: "Success" },
  { key: "danger", title: "Danger" },
];

const TYPE_ROWS: { key: keyof AppearGeneral["type"]; title: string }[] = [
  { key: "h1", title: "H1" },
  { key: "h2", title: "H2" },
  { key: "h3", title: "H3" },
  { key: "h4", title: "H4" },
  { key: "p", title: "Paragraph" },
  { key: "small", title: "Small" },
  { key: "button", title: "Button" },
];

const FONT_CHOICES = [
  { v: "display", l: "Heading default" },
  { v: "body", l: "Body default" },
  { v: "jakarta", l: "Plus Jakarta" },
  { v: "inter", l: "Inter" },
  { v: "serif", l: "Serif" },
];

const inputSm = cn(input, "!rounded-xl !px-2 !py-1.5 text-[12px]");
const selectSm = cn(inputSm, "appearance-none");

function Switch({ on, onChange }: { on: boolean; onChange: (v: boolean) => void }) {
  return (
    <button type="button" role="switch" aria-checked={on} onClick={() => onChange(!on)}
      className={cn("relative h-6 w-10 shrink-0 rounded-full transition", on ? "bg-foreground" : "bg-foreground/20")}>
      <span className={cn("absolute top-0.5 size-5 rounded-full bg-white shadow transition-all", on ? "left-[18px]" : "left-0.5")} />
    </button>
  );
}

function hexOk(v: string) {
  return /^#[0-9a-fA-F]{6}$/.test(v);
}

function fontCss(g: AppearGeneral, row: AppearTypeRow) {
  const display = g.fonts.display === "serif"
    ? '"Instrument Serif", Georgia, serif'
    : g.fonts.display === "inter"
      ? "Inter, system-ui, sans-serif"
      : '"Plus Jakarta Sans", system-ui, sans-serif';
  const body = g.fonts.body === "jakarta"
    ? '"Plus Jakarta Sans", system-ui, sans-serif'
    : "Inter, system-ui, sans-serif";
  if (row.font === "body" || row.font === "inter") return row.font === "inter" ? "Inter, system-ui, sans-serif" : body;
  if (row.font === "jakarta") return '"Plus Jakarta Sans", system-ui, sans-serif';
  if (row.font === "serif") return '"Instrument Serif", Georgia, serif';
  return display;
}

function btnRadius(g: AppearGeneral) {
  if (g.button_radius === "pill") return "999px";
  if (g.button_radius === "soft") return "14px";
  if (g.button_radius === "sharp") return "0px";
  if (g.look === "soft") return "999px";
  if (g.look === "minimal") return "4px";
  return "0px";
}

/** Ashwa-parity General: Design style · Colors · Fonts · Text styles · More + live Preview. */
export function AppearanceGeneralEditor({
  general, setGeneral, storeName, storeUrl,
}: {
  general: AppearGeneral;
  setGeneral: (x: Partial<AppearGeneral>) => void;
  storeName: string;
  storeUrl: string;
}) {
  const g = general;
  const c = g.colors;

  function setColor(key: keyof AppearGeneral["colors"], raw: string) {
    const v = raw.startsWith("#") ? raw : `#${raw}`;
    if (!hexOk(v) && raw.length < 7) {
      // allow typing partial hex into text field without wiping
      if (/^#?[0-9a-fA-F]{0,6}$/.test(raw)) setGeneral({ colors: { ...c, [key]: v.length === 7 ? v : c[key] } });
      return;
    }
    if (hexOk(v)) setGeneral({ colors: { ...c, [key]: v.toUpperCase() } });
  }

  function setType(key: keyof AppearGeneral["type"], patch: Partial<AppearTypeRow>) {
    setGeneral({ type: { ...g.type, [key]: { ...g.type[key], ...patch } } });
  }

  return (
    <div className="grid items-start gap-3.5 min-[980px]:grid-cols-[minmax(0,1fr)_minmax(16rem,18rem)]">
      <div className="min-w-0 space-y-2.5">
        <section className={cn(card, "overflow-hidden")}>
          <div className="border-b border-border px-3 py-2.5">
            <p className="text-[13px] font-bold">Design style</p>
            <p className="text-[11px] text-muted">Corners for images, cards &amp; buttons</p>
          </div>
          <div className="grid gap-2 p-3 sm:grid-cols-3">
            {LOOKS.map((l) => {
              const on = g.look === l.k;
              return (
                <button key={l.k} type="button" onClick={() => setGeneral({ look: l.k })}
                  className={cn("relative rounded-xl border p-2.5 text-left transition", on ? "border-foreground bg-foreground/[.03]" : "border-border hover:border-foreground/25")}>
                  {on && (
                    <span className="absolute top-2 right-2 grid size-5 place-items-center rounded-full bg-foreground text-background">
                      <Check className="size-3" />
                    </span>
                  )}
                  <div className="flex gap-1.5 rounded-lg bg-foreground/[.04] p-2">
                    <div className="h-14 flex-1 bg-gradient-to-br from-amber-200 to-rose-300" style={{ borderRadius: l.r }} />
                    <div className="flex flex-1 flex-col justify-between py-0.5">
                      <div className="h-1.5 w-[85%] rounded-full bg-foreground/25" />
                      <div className="h-1.5 w-1/2 rounded-full bg-foreground/12" />
                      <div className="grid h-5 place-items-center bg-foreground text-[7px] font-bold text-background" style={{ borderRadius: l.pill }}>BAG</div>
                    </div>
                  </div>
                  <p className="mt-2 text-[13px] font-bold">{l.name}</p>
                  <p className="text-[10px] text-muted">{l.like}</p>
                </button>
              );
            })}
          </div>
        </section>

        <section className={cn(card, "overflow-hidden")}>
          <div className="border-b border-border px-3 py-2.5">
            <p className="text-[13px] font-bold">Colors</p>
            <p className="text-[11px] text-muted">Filled circles · hex syncs live</p>
          </div>
          <div className="space-y-2 p-3">
            <div className="grid gap-1.5 sm:grid-cols-3">
              {BRAND.map(({ key, title }) => (
                <div key={key} className="flex items-center gap-2.5 rounded-xl border border-border px-2.5 py-2">
                  <label className="relative size-9 shrink-0 cursor-pointer overflow-hidden rounded-full border border-black/10 shadow-inner" style={{ background: c[key] }}>
                    <input type="color" value={hexOk(c[key]) ? c[key] : "#000000"} onChange={(e) => setColor(key, e.target.value)} className="absolute inset-0 cursor-pointer opacity-0" />
                  </label>
                  <div className="min-w-0">
                    <p className="text-[12px] font-bold">{title}</p>
                    <input value={c[key]} onChange={(e) => setColor(key, e.target.value)} maxLength={7}
                      className="w-full border-0 bg-transparent p-0 font-mono text-[11px] font-semibold outline-none" />
                  </div>
                </div>
              ))}
            </div>
            <div className="grid grid-cols-2 gap-1.5 sm:grid-cols-4">
              {SURFACE.map(({ key, title }) => (
                <div key={key} className="flex items-center gap-2 rounded-xl border border-border px-2 py-1.5">
                  <label className="relative size-7 shrink-0 cursor-pointer overflow-hidden rounded-full border border-black/10" style={{ background: c[key] }}>
                    <input type="color" value={hexOk(c[key]) ? c[key] : "#000000"} onChange={(e) => setColor(key, e.target.value)} className="absolute inset-0 cursor-pointer opacity-0" />
                  </label>
                  <div className="min-w-0">
                    <p className="truncate text-[11px] font-bold">{title}</p>
                    <input value={c[key]} onChange={(e) => setColor(key, e.target.value)} maxLength={7}
                      className="w-full border-0 bg-transparent p-0 font-mono text-[10px] text-muted outline-none" />
                  </div>
                </div>
              ))}
            </div>
          </div>
        </section>

        <section className={cn(card, "overflow-hidden")}>
          <div className="border-b border-border px-3 py-2.5">
            <p className="text-[13px] font-bold">Fonts</p>
          </div>
          <div className="grid gap-2 p-3 sm:grid-cols-2">
            <label className="block">
              <span className="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Heading</span>
              <select className={selectSm} value={g.fonts.display} onChange={(e) => setGeneral({ fonts: { ...g.fonts, display: e.target.value as AppearGeneral["fonts"]["display"] } })}>
                <option value="jakarta">Plus Jakarta Sans</option>
                <option value="inter">Inter</option>
                <option value="serif">Instrument Serif</option>
              </select>
            </label>
            <label className="block">
              <span className="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Body</span>
              <select className={selectSm} value={g.fonts.body} onChange={(e) => setGeneral({ fonts: { ...g.fonts, body: e.target.value as AppearGeneral["fonts"]["body"] } })}>
                <option value="inter">Inter</option>
                <option value="jakarta">Plus Jakarta Sans</option>
              </select>
            </label>
          </div>
        </section>

        <section className={cn(card, "overflow-hidden")}>
          <div className="border-b border-border px-3 py-2.5">
            <p className="text-[13px] font-bold">Text styles</p>
            <p className="text-[11px] text-muted">Size · weight · line · font</p>
          </div>
          <div className="divide-y divide-border">
            {TYPE_ROWS.map(({ key, title }) => {
              const row = g.type[key];
              return (
                <div key={key} className="grid grid-cols-[4.5rem_minmax(0,1fr)_3.25rem_3.25rem_3.5rem] items-center gap-1.5 px-3 py-2">
                  <p className="text-[12px] font-bold">{title}</p>
                  <select className={selectSm} value={row.font} onChange={(e) => setType(key, { font: e.target.value })}>
                    {FONT_CHOICES.map((f) => <option key={f.v} value={f.v}>{f.l}</option>)}
                  </select>
                  <input type="number" min={10} max={72} title="Size" value={row.size} onChange={(e) => setType(key, { size: Number(e.target.value) || row.size })} className={cn(inputSm, "text-center")} />
                  <select className={selectSm} value={row.weight} onChange={(e) => setType(key, { weight: Number(e.target.value) })}>
                    {[400, 500, 600, 700, 800].map((w) => <option key={w} value={w}>{w}</option>)}
                  </select>
                  <input type="number" min={1} max={2.2} step={0.05} title="Line height" value={row.lh} onChange={(e) => setType(key, { lh: Number(e.target.value) || row.lh })} className={cn(inputSm, "text-center")} />
                </div>
              );
            })}
          </div>
          <div className="border-t border-border px-3 py-1.5 text-[10px] text-muted">Font · Size · Weight · Line</div>
        </section>

        <section className={cn(card, "overflow-hidden")}>
          <div className="border-b border-border px-3 py-2.5">
            <p className="text-[13px] font-bold">More</p>
          </div>
          <div className="space-y-2.5 p-3">
            <label className="block max-w-sm">
              <span className="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Button corners</span>
              <select className={selectSm} value={g.button_radius} onChange={(e) => setGeneral({ button_radius: e.target.value as StoreAppearance["general"]["button_radius"] })}>
                <option value="auto">Follow design style</option>
                <option value="pill">Pill</option>
                <option value="soft">Soft</option>
                <option value="sharp">Sharp</option>
              </select>
            </label>
            <label className="block max-w-sm">
              <span className="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Content width — {g.content_width}px</span>
              <input type="range" min={960} max={1440} step={20} value={g.content_width} onChange={(e) => setGeneral({ content_width: Number(e.target.value) })} className="mt-1 w-full" />
            </label>
            <div className="flex items-center justify-between gap-3 rounded-xl border border-border px-3 py-2">
              <span className="text-[12px] font-semibold">Underline links on hover</span>
              <Switch on={g.link_underline} onChange={(v) => setGeneral({ link_underline: v })} />
            </div>
          </div>
        </section>
      </div>

      <aside className={cn(card, "sticky top-20 self-start overflow-hidden")}>
        <div className="border-b border-border px-3 py-2">
          <p className="text-[13px] font-bold">Preview</p>
          <p className="text-[10px] text-muted">Live as you edit</p>
        </div>
        <div className="bg-foreground/5 p-3">
          <div className="overflow-hidden rounded-xl border p-3.5 shadow-lg" style={{ background: c.card, color: c.foreground, borderColor: c.border }}>
            <p className="text-[9px] font-bold tracking-[1.5px] uppercase" style={{ color: c.muted }}>Brand kit</p>
            <h1 className="mt-1.5" style={{ fontFamily: fontCss(g, g.type.h1), fontSize: g.type.h1.size, fontWeight: g.type.h1.weight, lineHeight: g.type.h1.lh }}>{storeName}</h1>
            <h2 className="mt-2" style={{ fontFamily: fontCss(g, g.type.h2), fontSize: g.type.h2.size, fontWeight: g.type.h2.weight, lineHeight: g.type.h2.lh }}>New season</h2>
            <h3 className="mt-1.5" style={{ fontFamily: fontCss(g, g.type.h3), fontSize: g.type.h3.size, fontWeight: g.type.h3.weight, lineHeight: g.type.h3.lh }}>Featured drops</h3>
            <p className="mt-2" style={{ fontFamily: fontCss(g, g.type.p), fontSize: g.type.p.size, fontWeight: g.type.p.weight, lineHeight: g.type.p.lh, color: c.muted }}>Body text uses your paragraph style.</p>
            <div className="mt-3 flex flex-wrap gap-1.5">
              <span className="inline-flex px-2.5 py-1.5 text-white" style={{ background: c.primary, borderRadius: btnRadius(g), fontFamily: fontCss(g, g.type.button), fontSize: g.type.button.size, fontWeight: g.type.button.weight }}>Shop now</span>
              <span className="inline-flex border px-2.5 py-1.5" style={{ borderColor: c.border, borderRadius: btnRadius(g), fontFamily: fontCss(g, g.type.button), fontSize: g.type.button.size, fontWeight: g.type.button.weight }}>Learn more</span>
            </div>
            <div className="mt-3 flex gap-1.5">
              {(["primary", "secondary", "tertiary", "success", "danger"] as const).map((sw) => (
                <i key={sw} className="size-5 rounded-full border border-black/10" style={{ background: c[sw] }} />
              ))}
            </div>
          </div>
        </div>
        <div className="border-t border-border px-3 py-2">
          <a href={storeUrl} target="_blank" rel="noopener" className={cn(btnLight, "w-full !py-1.5 text-[11px]")}><ExternalLink className="size-3" /> View store</a>
        </div>
      </aside>
    </div>
  );
}
