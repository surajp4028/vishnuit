"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { X, RotateCw, FlipHorizontal2, FlipVertical2, Sparkles } from "lucide-react";
import "./media-editor.css";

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
  { id: "portrait", label: "Portrait", ratio: "4:5", size: 1440, hint: "Feed post" },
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
    let cancelled = false;
    let objectUrl: string | null = null;
    const ac = new AbortController();
    setReady(false);
    setErr("");
    imgRef.current = null;

    const img = new Image();
    img.onload = () => {
      if (cancelled) return;
      imgRef.current = img;
      setReady(true);
      setErr("");
    };
    img.onerror = () => {
      if (!cancelled) setErr("Could not load image.");
    };

    (async () => {
      try {
        // Always stream via same-origin proxy when we have a catalog key — S3 signed
        // redirects have no CORS ACAO, so canvas/crossOrigin loads fail otherwise.
        const proxySrc = item.key
          ? `/api/catalog/img?k=${encodeURIComponent(item.key)}&proxy=1&me=${Date.now()}`
          : item.url.includes("/api/catalog/img")
            ? `${item.url}${item.url.includes("?") ? "&" : "?"}proxy=1&me=${Date.now()}`
            : null;

        if (proxySrc) {
          const res = await fetch(proxySrc, { signal: ac.signal, cache: "no-store" });
          if (!res.ok) throw new Error(`proxy ${res.status}`);
          const blob = await res.blob();
          if (cancelled) return;
          objectUrl = URL.createObjectURL(blob);
          img.src = objectUrl;
        } else {
          img.crossOrigin = "anonymous";
          img.src = `${item.url}${item.url.includes("?") ? "&" : "?"}me=${Date.now()}`;
        }
      } catch (e) {
        if (cancelled || (e as Error)?.name === "AbortError") return;
        setErr("Could not load image.");
      }
    })();

    return () => {
      cancelled = true;
      ac.abort();
      imgRef.current = null;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [item.key, item.url]);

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
    <label className="vme-slider">
      <div className="vme-slider-row"><span>{label}</span><span>{value}</span></div>
      <input type="range" min={min} max={max} value={value} onChange={(e) => onChange(Number(e.target.value))} />
    </label>
  );

  return (
    <div className="vme" role="dialog" aria-modal="true">
      <header className="vme-head">
        <button type="button" onClick={onClose} aria-label="Close" className="vme-icon-btn"><X className="size-5" /></button>
        <div style={{ minWidth: 0, flex: 1 }}>
          <p className="vme-kicker">Studio</p>
          <p className="vme-title">{item.name || "Edit image"}</p>
        </div>
        <div className="vme-tabs">
          {(["crop", "adjust", "effects"] as const).map((t) => (
            <button key={t} type="button" onClick={() => setTab(t)} className={`vme-tab${tab === t ? " is-on" : ""}`}>{t}</button>
          ))}
        </div>
      </header>

      <div className="vme-body">
        <div className="vme-stage-wrap">
          <div
            ref={stageRef}
            className="vme-stage"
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
            <canvas ref={canvasRef} />
            <div className="vme-ring" />
          </div>
        </div>

        <aside className="vme-side">
          <div className="vme-tabs-m">
            {(["crop", "adjust", "effects"] as const).map((t) => (
              <button key={t} type="button" onClick={() => setTab(t)} className={`vme-tab${tab === t ? " is-on" : ""}`}>{t}</button>
            ))}
          </div>
          <div className="vme-panel">
            {tab === "crop" && (
              <>
                <div>
                  <p className="vme-sec-label">Pixel ratio</p>
                  <div className="vme-chips">
                    {RATIOS.map((r) => (
                      <button key={r.id} type="button" onClick={() => { setRatio(r.id); setFrame(null); setOx(0); setOy(0); setZoom(1); }}
                        className={`vme-chip${ratio === r.id ? " is-on" : ""}`}>{r.label}</button>
                    ))}
                  </div>
                </div>
                <div>
                  <p className="vme-sec-label">Predefined frames</p>
                  <div className="vme-frames">
                    {FRAMES.map((f) => (
                      <button key={f.id} type="button" onClick={() => { setFrame(f.id); setRatio(f.ratio); setExportSize(f.size); setOx(0); setOy(0); setZoom(1); }}
                        className={`vme-frame${frame === f.id ? " is-on" : ""}`}>
                        <strong>{f.label}</strong>
                        <span>{f.hint} · {f.ratio}</span>
                      </button>
                    ))}
                  </div>
                </div>
                <div>
                  <p className="vme-sec-label">Transform</p>
                  <div className="vme-tools">
                    <button type="button" onClick={() => setRot((r) => (r + 90) % 360)} className="vme-tool"><RotateCw className="size-3.5" /> Rotate 90°</button>
                    <button type="button" onClick={() => setFlipH((v) => v * -1)} className="vme-tool"><FlipHorizontal2 className="size-3.5" /> Flip H</button>
                    <button type="button" onClick={() => setFlipV((v) => v * -1)} className="vme-tool"><FlipVertical2 className="size-3.5" /> Flip V</button>
                    <button type="button" onClick={() => { setZoom(1); setOx(0); setOy(0); setRot(0); setFlipH(1); setFlipV(1); setRatio("free"); setFrame(null); setFx({ ...FX0 }); }} className="vme-tool">Reset all</button>
                  </div>
                </div>
                <Slider label="Zoom" value={Math.round(zoom * 100)} min={100} max={350} onChange={(n) => setZoom(n / 100)} />
                <Slider label="Export long side" value={exportSize} min={512} max={2400} onChange={setExportSize} />
              </>
            )}
            {tab === "adjust" && (
              <>
                <Slider label="Brightness" value={fx.brightness} min={50} max={150} onChange={(n) => setFx((f) => ({ ...f, brightness: n }))} />
                <Slider label="Contrast" value={fx.contrast} min={50} max={150} onChange={(n) => setFx((f) => ({ ...f, contrast: n }))} />
                <Slider label="Saturation" value={fx.saturate} min={0} max={200} onChange={(n) => setFx((f) => ({ ...f, saturate: n }))} />
                <Slider label="Warmth" value={fx.warmth} min={-50} max={50} onChange={(n) => setFx((f) => ({ ...f, warmth: n }))} />
                <button type="button" onClick={() => setFx({ ...FX0 })} className="vme-tool" style={{ width: "100%" }}>Reset adjust</button>
              </>
            )}
            {tab === "effects" && (
              <>
                <Slider label="Vignette" value={fx.vignette} min={0} max={100} onChange={(n) => setFx((f) => ({ ...f, vignette: n }))} />
                <Slider label="Soft blur" value={fx.blur} min={0} max={40} onChange={(n) => setFx((f) => ({ ...f, blur: n }))} />
                <Slider label="B&W" value={fx.grayscale} min={0} max={100} onChange={(n) => setFx((f) => ({ ...f, grayscale: n }))} />
                <Slider label="Clarity" value={fx.sharpen} min={0} max={100} onChange={(n) => setFx((f) => ({ ...f, sharpen: n }))} />
                <div>
                  <p className="vme-sec-label">Looks</p>
                  <div className="vme-chips">
                    {(["clean", "warm", "cool", "moody", "fade"] as const).map((p) => (
                      <button key={p} type="button" onClick={() => applyPreset(p)} className="vme-chip" style={{ textTransform: "capitalize" }}>{p}</button>
                    ))}
                  </div>
                </div>
              </>
            )}
          </div>
          <div className="vme-foot">
            <p className="vme-hint">{saving ? "Saving…" : err || "Drag to reposition · scroll to zoom"}</p>
            <div className="vme-actions">
              <button type="button" disabled={saving} onClick={() => save("replace")} className="vme-btn vme-btn-ghost">Save original</button>
              <button type="button" disabled={saving} onClick={() => save("new")} className="vme-btn vme-btn-solid" style={{ display: "inline-flex", alignItems: "center", justifyContent: "center", gap: "0.35rem" }}>
                <Sparkles className="size-3.5" /> Save as new
              </button>
            </div>
          </div>
        </aside>
      </div>
    </div>
  );
}
