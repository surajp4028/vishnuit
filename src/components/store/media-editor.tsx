"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { X, RotateCw, FlipHorizontal2, FlipVertical2, Sparkles } from "lucide-react";
import { cn } from "@/lib/utils";

type MediaItem = { key: string; url: string; kind: string; name?: string };

const RATIOS = [
  { id: "free", label: "Free", w: 0, h: 0 },
  { id: "1:1", label: "1:1", w: 1, h: 1 },
  { id: "4:5", label: "4:5", w: 4, h: 5 },
  { id: "3:4", label: "3:4", w: 3, h: 4 },
  { id: "4:3", label: "4:3", w: 4, h: 3 },
  { id: "16:9", label: "16:9", w: 16, h: 9 },
  { id: "9:16", label: "9:16", w: 9, h: 16 },
  { id: "2:1", label: "2:1", w: 2, h: 1 },
  { id: "orig", label: "Original", w: -1, h: -1 },
] as const;

const FRAMES = [
  { id: "product", label: "Product", ratio: "3:4", size: 1600, hint: "Catalog cover" },
  { id: "square", label: "Square", ratio: "1:1", size: 1200, hint: "Instagram / thumb" },
  { id: "story", label: "Story", ratio: "9:16", size: 1080, hint: "Reels / stories" },
  { id: "banner", label: "Banner", ratio: "16:9", size: 2000, hint: "Home banner" },
  { id: "wide", label: "Wide", ratio: "2:1", size: 1800, hint: "Hero strip" },
  { id: "favicon", label: "Favicon", ratio: "1:1", size: 512, hint: "Browser icon" },
  { id: "logo", label: "Logo", ratio: "1:1", size: 800, hint: "Store mark" },
] as const;

const FX0 = { brightness: 100, contrast: 100, saturate: 100, warmth: 0, vignette: 0, blur: 0, grayscale: 0, sharpen: 0 };

function clamp(n: number, a: number, b: number) {
  return Math.max(a, Math.min(b, n));
}

export function MediaEditor({
  item,
  onClose,
  onSaved,
}: {
  item: MediaItem;
  onClose: () => void;
  onSaved: (r: { mode: string; key: string; url: string }) => void;
}) {
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const stageRef = useRef<HTMLDivElement>(null);
  const imgRef = useRef<HTMLImageElement | null>(null);
  const drag = useRef({ on: false, lx: 0, ly: 0 });
  const [tab, setTab] = useState<"crop" | "adjust" | "effects">("crop");
  const [ratio, setRatio] = useState<string>("free");
  const [frame, setFrame] = useState<string | null>(null);
  const [exportSize, setExportSize] = useState(1600);
  const [zoom, setZoom] = useState(1);
  const [ox, setOx] = useState(0);
  const [oy, setOy] = useState(0);
  const [rot, setRot] = useState(0);
  const [flipH, setFlipH] = useState(1);
  const [flipV, setFlipV] = useState(1);
  const [fx, setFx] = useState({ ...FX0 });
  const [ready, setReady] = useState(false);
  const [saving, setSaving] = useState(false);
  const [err, setErr] = useState("");

  const ratioWH = useCallback(() => {
    const img = imgRef.current;
    if (ratio === "free") return null;
    if (ratio === "orig" && img) return { w: img.naturalWidth, h: img.naturalHeight };
    const r = RATIOS.find((x) => x.id === ratio);
    return r && r.w > 0 ? { w: r.w, h: r.h } : null;
  }, [ratio]);

  const draw = useCallback(() => {
    const canvas = canvasRef.current;
    const stage = stageRef.current;
    const img = imgRef.current;
    if (!canvas || !stage || !img?.naturalWidth) return;
    const rect = stage.getBoundingClientRect();
    const dpr = Math.min(2, window.devicePixelRatio || 1);
    canvas.width = Math.max(1, Math.round(rect.width * dpr));
    canvas.height = Math.max(1, Math.round(rect.height * dpr));
    canvas.style.width = `${rect.width}px`;
    canvas.style.height = `${rect.height}px`;
    const ctx = canvas.getContext("2d");
    if (!ctx) return;
    const w = canvas.width, h = canvas.height;
    ctx.clearRect(0, 0, w, h);
    ctx.fillStyle = "#0b0d12";
    ctx.fillRect(0, 0, w, h);

    const iw = img.naturalWidth, ih = img.naturalHeight;
    const rdeg = ((rot % 360) + 360) % 360;
    const swap = rdeg === 90 || rdeg === 270;
    const sw0 = swap ? ih : iw;
    const sh0 = swap ? iw : ih;
    const base = Math.max(w / sw0, h / sh0);
    const sw = sw0 * base * zoom;
    const sh = sh0 * base * zoom;
    const x = (w - sw) / 2 + ox;
    const y = (h - sh) / 2 + oy;

    const filter = [
      `brightness(${fx.brightness}%)`,
      `contrast(${fx.contrast}%)`,
      `saturate(${fx.saturate}%)`,
      `grayscale(${fx.grayscale}%)`,
      fx.blur > 0 ? `blur(${fx.blur / 4}px)` : "",
    ].filter(Boolean).join(" ");

    ctx.save();
    ctx.filter = filter || "none";
    ctx.translate(x + sw / 2, y + sh / 2);
    ctx.rotate((rdeg * Math.PI) / 180);
    ctx.scale(flipH, flipV);
    const dw = swap ? sh : sw;
    const dh = swap ? sw : sh;
    ctx.drawImage(img, -dw / 2, -dh / 2, dw, dh);
    ctx.restore();

    if (fx.warmth !== 0) {
      ctx.save();
      ctx.globalCompositeOperation = fx.warmth > 0 ? "soft-light" : "multiply";
      ctx.fillStyle = fx.warmth > 0
        ? `rgba(255,170,80,${Math.abs(fx.warmth) / 200})`
        : `rgba(80,140,255,${Math.abs(fx.warmth) / 220})`;
      ctx.fillRect(0, 0, w, h);
      ctx.restore();
    }
    if (fx.vignette > 0) {
      const g = ctx.createRadialGradient(w / 2, h / 2, Math.min(w, h) * 0.25, w / 2, h / 2, Math.max(w, h) * 0.72);
      g.addColorStop(0, "rgba(0,0,0,0)");
      g.addColorStop(1, `rgba(0,0,0,${fx.vignette / 120})`);
      ctx.fillStyle = g;
      ctx.fillRect(0, 0, w, h);
    }
  }, [fx, flipH, flipV, ox, oy, rot, zoom]);

  useEffect(() => {
    const img = new Image();
    img.crossOrigin = "anonymous";
    img.onload = () => {
      imgRef.current = img;
      setReady(true);
    };
    img.onerror = () => setErr("Could not load image.");
    img.src = `${item.url}${item.url.includes("?") ? "&" : "?"}me=${Date.now()}`;
    return () => { imgRef.current = null; };
  }, [item.url]);

  useEffect(() => {
    if (!ready) return;
    const stage = stageRef.current;
    const r = ratioWH();
    if (stage) {
      if (!r) {
        const img = imgRef.current!;
        stage.style.aspectRatio = `${img.naturalWidth} / ${img.naturalHeight}`;
      } else {
        stage.style.aspectRatio = `${r.w} / ${r.h}`;
      }
    }
    draw();
  }, [ready, ratio, draw, ratioWH]);

  useEffect(() => {
    if (!ready) return;
    draw();
  }, [ready, draw, zoom, ox, oy, rot, flipH, flipV, fx]);

  useEffect(() => {
    const onResize = () => draw();
    window.addEventListener("resize", onResize);
    return () => window.removeEventListener("resize", onResize);
  }, [draw]);

  function exportBlob(): Promise<Blob | null> {
    return new Promise((resolve) => {
      const canvas = canvasRef.current;
      const img = imgRef.current;
      if (!canvas || !img) return resolve(null);
      const r = ratioWH();
      const long = exportSize;
      let outW: number, outH: number;
      if (!r) {
        const aspect = canvas.width / canvas.height;
        if (aspect >= 1) { outW = long; outH = Math.max(1, Math.round(long / aspect)); }
        else { outH = long; outW = Math.max(1, Math.round(long * aspect)); }
      } else if (r.w >= r.h) {
        outW = long; outH = Math.max(1, Math.round(long * (r.h / r.w)));
      } else {
        outH = long; outW = Math.max(1, Math.round(long * (r.w / r.h)));
      }
      const out = document.createElement("canvas");
      out.width = outW; out.height = outH;
      const octx = out.getContext("2d");
      if (!octx) return resolve(null);
      octx.imageSmoothingEnabled = true;
      octx.imageSmoothingQuality = "high";
      const w = outW, h = outH;
      const iw = img.naturalWidth, ih = img.naturalHeight;
      const rdeg = ((rot % 360) + 360) % 360;
      const swap = rdeg === 90 || rdeg === 270;
      const sw0 = swap ? ih : iw;
      const sh0 = swap ? iw : ih;
      const base = Math.max(w / sw0, h / sh0);
      const sw = sw0 * base * zoom;
      const sh = sh0 * base * zoom;
      const scalePan = w / canvas.width;
      const x = (w - sw) / 2 + ox * scalePan;
      const y = (h - sh) / 2 + oy * scalePan;
      octx.fillStyle = "#000";
      octx.fillRect(0, 0, w, h);
      const filter = [
        `brightness(${fx.brightness}%)`,
        `contrast(${fx.contrast}%)`,
        `saturate(${fx.saturate}%)`,
        `grayscale(${fx.grayscale}%)`,
        fx.blur > 0 ? `blur(${(fx.blur / 4) * (w / Math.max(1, canvas.width))}px)` : "",
      ].filter(Boolean).join(" ");
      octx.save();
      octx.filter = filter || "none";
      octx.translate(x + sw / 2, y + sh / 2);
      octx.rotate((rdeg * Math.PI) / 180);
      octx.scale(flipH, flipV);
      const dw = swap ? sh : sw;
      const dh = swap ? sw : sh;
      octx.drawImage(img, -dw / 2, -dh / 2, dw, dh);
      octx.restore();
      if (fx.warmth !== 0) {
        octx.save();
        octx.globalCompositeOperation = fx.warmth > 0 ? "soft-light" : "multiply";
        octx.fillStyle = fx.warmth > 0
          ? `rgba(255,170,80,${Math.abs(fx.warmth) / 200})`
          : `rgba(80,140,255,${Math.abs(fx.warmth) / 220})`;
        octx.fillRect(0, 0, w, h);
        octx.restore();
      }
      if (fx.vignette > 0) {
        const g = octx.createRadialGradient(w / 2, h / 2, Math.min(w, h) * 0.25, w / 2, h / 2, Math.max(w, h) * 0.72);
        g.addColorStop(0, "rgba(0,0,0,0)");
        g.addColorStop(1, `rgba(0,0,0,${fx.vignette / 120})`);
        octx.fillStyle = g;
        octx.fillRect(0, 0, w, h);
      }
      out.toBlob((b) => resolve(b), "image/webp", 0.92);
    });
  }

  async function save(mode: "replace" | "new") {
    setSaving(true); setErr("");
    try {
      const blob = await exportBlob();
      if (!blob) throw new Error("Could not export image.");
      const fd = new FormData();
      fd.append("file", blob, "edit.webp");
      fd.append("mode", mode);
      fd.append("kind", item.kind?.startsWith("video") ? "product" : (item.kind || "product"));
      if (mode === "replace") fd.append("key", item.key);
      const r = await fetch("/api/store/media/edit", { method: "POST", body: fd });
      const j = await r.json().catch(() => ({})) as { ok?: boolean; error?: string; mode?: string; key?: string; url?: string };
      if (!r.ok || !j.ok || !j.key || !j.url) throw new Error(j.error || "Save failed");
      onSaved({ mode: j.mode || mode, key: j.key, url: j.url });
      onClose();
    } catch (e) {
      setErr((e as Error).message);
    } finally {
      setSaving(false);
    }
  }

  function applyPreset(id: string) {
    const next = { ...FX0 };
    if (id === "warm") Object.assign(next, { warmth: 28, saturate: 115, contrast: 105 });
    if (id === "cool") Object.assign(next, { warmth: -24, saturate: 95, brightness: 102 });
    if (id === "moody") Object.assign(next, { contrast: 120, vignette: 55, saturate: 80, brightness: 92 });
    if (id === "fade") Object.assign(next, { contrast: 85, brightness: 110, saturate: 70, vignette: 20 });
    if (id === "clean") Object.assign(next, { sharpen: 35, contrast: 108, saturate: 105 });
    setFx(next);
  }

  const Slider = ({ label, value, min, max, onChange }: { label: string; value: number; min: number; max: number; onChange: (n: number) => void }) => (
    <label className="block">
      <div className="mb-1 flex justify-between text-[11px] font-semibold"><span className="text-white/70">{label}</span><span className="tabular-nums text-white/45">{value}</span></div>
      <input type="range" min={min} max={max} value={value} onChange={(e) => onChange(Number(e.target.value))} className="w-full accent-white" />
    </label>
  );

  return (
    <div className="fixed inset-0 z-[130] flex flex-col bg-[#0b0d12] text-white">
      <header className="flex shrink-0 items-center gap-3 border-b border-white/10 px-3 py-2.5 sm:px-4">
        <button type="button" onClick={onClose} aria-label="Close" className="grid size-10 place-items-center rounded-full hover:bg-white/10"><X className="size-5" /></button>
        <div className="min-w-0 flex-1">
          <p className="text-[10px] font-bold tracking-[0.18em] text-white/50 uppercase">Media editor</p>
          <p className="truncate font-display text-base font-bold sm:text-lg">{item.name || "Edit image"}</p>
        </div>
        <div className="hidden items-center gap-1.5 sm:flex">
          {(["crop", "adjust", "effects"] as const).map((t) => (
            <button key={t} type="button" onClick={() => setTab(t)} className={cn("rounded-full px-3 py-1.5 text-xs font-semibold capitalize", tab === t ? "bg-white text-black" : "text-white/60 hover:bg-white/10")}>{t}</button>
          ))}
        </div>
      </header>

      <div className="flex min-h-0 flex-1 flex-col lg:flex-row">
        <div className="relative flex min-h-0 flex-1 items-center justify-center bg-[radial-gradient(ellipse_at_center,#1a1d27_0%,#0b0d12_70%)] p-3 sm:p-5">
          <div
            ref={stageRef}
            className="relative max-h-full max-w-full overflow-hidden rounded-2xl shadow-2xl shadow-black/50"
            style={{ aspectRatio: "1", width: "min(100%, min(72vh, 720px))" }}
            onPointerDown={(e) => { drag.current = { on: true, lx: e.clientX, ly: e.clientY }; (e.target as HTMLElement).setPointerCapture?.(e.pointerId); }}
            onPointerMove={(e) => {
              if (!drag.current.on || !canvasRef.current || !stageRef.current) return;
              const dpr = canvasRef.current.width / stageRef.current.getBoundingClientRect().width;
              setOx((v) => v + (e.clientX - drag.current.lx) * dpr);
              setOy((v) => v + (e.clientY - drag.current.ly) * dpr);
              drag.current.lx = e.clientX; drag.current.ly = e.clientY;
            }}
            onPointerUp={() => { drag.current.on = false; }}
            onPointerCancel={() => { drag.current.on = false; }}
            onWheel={(e) => { e.preventDefault(); setZoom((z) => clamp(z + (e.deltaY > 0 ? -0.08 : 0.08), 1, 3.5)); }}
          >
            <canvas ref={canvasRef} className="absolute inset-0 size-full touch-none" />
            <div className="pointer-events-none absolute inset-0 rounded-xl border border-white/85 shadow-[0_0_0_9999px_rgba(0,0,0,.42)]" style={{
              backgroundImage: "linear-gradient(to right,transparent 33.33%,rgba(255,255,255,.35) 33.33%,rgba(255,255,255,.35) calc(33.33% + 1px),transparent calc(33.33% + 1px),transparent 66.66%,rgba(255,255,255,.35) 66.66%,rgba(255,255,255,.35) calc(66.66% + 1px),transparent calc(66.66% + 1px)),linear-gradient(to bottom,transparent 33.33%,rgba(255,255,255,.35) 33.33%,rgba(255,255,255,.35) calc(33.33% + 1px),transparent calc(33.33% + 1px),transparent 66.66%,rgba(255,255,255,.35) 66.66%,rgba(255,255,255,.35) calc(66.66% + 1px),transparent calc(66.66% + 1px))",
              opacity: 0.45,
            }} />
          </div>
        </div>

        <aside className="flex max-h-[42vh] shrink-0 flex-col border-t border-white/10 bg-[#12151c] lg:max-h-none lg:w-[340px] lg:border-t-0 lg:border-l">
          <div className="flex gap-1 overflow-x-auto border-b border-white/10 p-2 sm:hidden">
            {(["crop", "adjust", "effects"] as const).map((t) => (
              <button key={t} type="button" onClick={() => setTab(t)} className={cn("shrink-0 rounded-full px-3 py-1.5 text-xs font-semibold capitalize", tab === t ? "bg-white text-black" : "text-white/60")}>{t}</button>
            ))}
          </div>
          <div className="flex-1 space-y-4 overflow-y-auto p-4">
            {tab === "crop" && (
              <>
                <div>
                  <p className="mb-2 text-[10px] font-bold tracking-[0.16em] text-white/40 uppercase">Pixel ratio</p>
                  <div className="flex flex-wrap gap-1.5">
                    {RATIOS.map((r) => (
                      <button key={r.id} type="button" onClick={() => { setRatio(r.id); setFrame(null); setOx(0); setOy(0); setZoom(1); }}
                        className={cn("rounded-full px-2.5 py-1.5 text-[11px] font-bold", ratio === r.id ? "bg-white text-black" : "bg-white/8 text-white/75 hover:bg-white/15")}>{r.label}</button>
                    ))}
                  </div>
                </div>
                <div>
                  <p className="mb-2 text-[10px] font-bold tracking-[0.16em] text-white/40 uppercase">Predefined frames</p>
                  <div className="grid grid-cols-2 gap-1.5">
                    {FRAMES.map((f) => (
                      <button key={f.id} type="button" onClick={() => { setFrame(f.id); setRatio(f.ratio); setExportSize(f.size); setOx(0); setOy(0); setZoom(1); }}
                        className={cn("rounded-2xl border px-3 py-2.5 text-left", frame === f.id ? "border-white bg-white/10" : "border-white/10 bg-white/[.03] hover:border-white/25")}>
                        <span className="block text-[12px] font-bold">{f.label}</span>
                        <span className="mt-0.5 block text-[10px] text-white/45">{f.hint} · {f.ratio}</span>
                      </button>
                    ))}
                  </div>
                </div>
                <div className="flex flex-wrap gap-1.5">
                  <button type="button" onClick={() => setRot((r) => (r + 90) % 360)} className="inline-flex items-center gap-1 rounded-full bg-white/8 px-3 py-1.5 text-[11px] font-bold"><RotateCw className="size-3.5" /> Rotate</button>
                  <button type="button" onClick={() => setFlipH((v) => v * -1)} className="inline-flex items-center gap-1 rounded-full bg-white/8 px-3 py-1.5 text-[11px] font-bold"><FlipHorizontal2 className="size-3.5" /> Flip H</button>
                  <button type="button" onClick={() => setFlipV((v) => v * -1)} className="inline-flex items-center gap-1 rounded-full bg-white/8 px-3 py-1.5 text-[11px] font-bold"><FlipVertical2 className="size-3.5" /> Flip V</button>
                  <button type="button" onClick={() => { setZoom(1); setOx(0); setOy(0); setRot(0); setFlipH(1); setFlipV(1); setRatio("free"); setFrame(null); setFx({ ...FX0 }); }} className="rounded-full bg-white/8 px-3 py-1.5 text-[11px] font-bold">Reset</button>
                </div>
                <Slider label="Zoom" value={Math.round(zoom * 100)} min={100} max={350} onChange={(n) => setZoom(n / 100)} />
                <Slider label="Export long side (px)" value={exportSize} min={512} max={2400} onChange={setExportSize} />
              </>
            )}
            {tab === "adjust" && (
              <>
                <Slider label="Brightness" value={fx.brightness} min={50} max={150} onChange={(n) => setFx((f) => ({ ...f, brightness: n }))} />
                <Slider label="Contrast" value={fx.contrast} min={50} max={150} onChange={(n) => setFx((f) => ({ ...f, contrast: n }))} />
                <Slider label="Saturation" value={fx.saturate} min={0} max={200} onChange={(n) => setFx((f) => ({ ...f, saturate: n }))} />
                <Slider label="Warmth" value={fx.warmth} min={-50} max={50} onChange={(n) => setFx((f) => ({ ...f, warmth: n }))} />
                <button type="button" onClick={() => setFx({ ...FX0 })} className="rounded-full bg-white/8 px-3 py-1.5 text-[11px] font-bold">Reset adjust</button>
              </>
            )}
            {tab === "effects" && (
              <>
                <Slider label="Vignette" value={fx.vignette} min={0} max={100} onChange={(n) => setFx((f) => ({ ...f, vignette: n }))} />
                <Slider label="Soft blur" value={fx.blur} min={0} max={40} onChange={(n) => setFx((f) => ({ ...f, blur: n }))} />
                <Slider label="B&W" value={fx.grayscale} min={0} max={100} onChange={(n) => setFx((f) => ({ ...f, grayscale: n }))} />
                <Slider label="Clarity" value={fx.sharpen} min={0} max={100} onChange={(n) => setFx((f) => ({ ...f, sharpen: n }))} />
                <div className="flex flex-wrap gap-1.5">
                  {(["clean", "warm", "cool", "moody", "fade"] as const).map((p) => (
                    <button key={p} type="button" onClick={() => applyPreset(p)} className="rounded-full bg-white/8 px-3 py-1.5 text-[11px] font-bold capitalize">{p}</button>
                  ))}
                </div>
              </>
            )}
          </div>
          <div className="space-y-2 border-t border-white/10 p-3">
            <p className="px-1 text-[11px] text-white/45">{saving ? "Saving…" : err || "Drag to reposition · scroll to zoom"}</p>
            <div className="grid grid-cols-2 gap-2">
              <button type="button" disabled={saving} onClick={() => save("replace")} className="rounded-full border border-white/15 bg-white/5 px-3 py-2.5 text-xs font-bold disabled:opacity-40">Save original</button>
              <button type="button" disabled={saving} onClick={() => save("new")} className="inline-flex items-center justify-center gap-1 rounded-full bg-white px-3 py-2.5 text-xs font-bold text-black disabled:opacity-40"><Sparkles className="size-3.5" /> Save as new</button>
            </div>
          </div>
        </aside>
      </div>
    </div>
  );
}
