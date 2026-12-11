"use client";

import { useEffect, useState } from "react";
import { usePathname } from "next/navigation";
import type { StorePopup } from "@/lib/store-popups";
import { imgUrl } from "@/components/store/ui";

const radius = (c: StorePopup["corners"]) => (c === "sharp" ? "0px" : c === "round" ? "18px" : "12px");
const shadow = (s: StorePopup["shadow"]) => (s === "none" ? "none" : s === "strong" ? "0 28px 70px -18px rgba(10,15,31,.55)" : "0 16px 40px -18px rgba(10,15,31,.35)");

function placeStyle(p: StorePopup): React.CSSProperties {
  const layout = p.layout === "split" || p.layout === "bar" ? p.layout : "stack";
  const base: React.CSSProperties = {
    position: "fixed",
    zIndex: 80,
    width: layout === "split" ? "min(760px, calc(100vw - 28px))" : layout === "bar" ? "min(720px, calc(100vw - 24px))" : "min(380px, calc(100vw - 24px))",
    maxHeight: "min(86vh, 640px)",
    overflow: "auto",
  };
  const map: Record<StorePopup["position"], React.CSSProperties> = {
    tl: { top: 16, left: 16 },
    tc: { top: 16, left: "50%", transform: "translateX(-50%)" },
    tr: { top: 16, right: 16 },
    ml: { top: "50%", left: 16, transform: "translateY(-50%)" },
    mc: { top: "50%", left: "50%", transform: "translate(-50%, -50%)" },
    mr: { top: "50%", right: 16, transform: "translateY(-50%)" },
    bl: { bottom: 16, left: 16 },
    bc: { bottom: 16, left: "50%", transform: "translateX(-50%)" },
    br: { bottom: 16, right: 16 },
  };
  return { ...base, ...map[p.position] };
}

export function StorePopups({ items, handle }: { items: StorePopup[]; handle: string }) {
  const pathname = usePathname() || "";
  const [active, setActive] = useState<StorePopup | null>(null);
  const [choice, setChoice] = useState("");
  const [email, setEmail] = useState("");
  const [done, setDone] = useState(false);
  const [err, setErr] = useState("");
  const home = pathname === `/catalog/@${handle}` || pathname === `/catalog/${handle}` || pathname.endsWith(`/@${handle}`) || /\/catalog\/@?[^/]+\/?$/.test(pathname);

  useEffect(() => {
    const published = items.filter((p) => p.status === "published");
    const inPreview = typeof window !== "undefined" && window.self !== window.top;
    const pick = published.find((p) => {
      if (p.pages === "home" && !home) return false;
      if (inPreview || p.frequency === "always") return true;
      let n = 0;
      try { n = Number(localStorage.getItem(`vit-popup-${p.id}`) || "0") || 0; } catch {}
      if (p.frequency === "once") return n < 1;
      if (p.frequency === "times") return n < Math.max(1, p.frequencyCount);
      return true;
    });
    if (!pick) return;

    let timer: number | undefined;
    let closed = false;
    const reveal = () => {
      if (closed) return;
      timer = window.setTimeout(() => {
        if (closed) return;
        setActive(pick);
        setChoice("");
        setEmail("");
        setDone(false);
        setErr("");
        if (!inPreview) {
          try { localStorage.setItem(`vit-popup-${pick.id}`, String((Number(localStorage.getItem(`vit-popup-${pick.id}`) || "0") || 0) + 1)); } catch {}
        }
      }, pick.delay * 1000);
    };

    if (pick.trigger === "scroll") {
      const onScroll = () => {
        const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
        if ((window.scrollY / max) * 100 >= pick.scrollPercent) {
          window.removeEventListener("scroll", onScroll);
          reveal();
        }
      };
      window.addEventListener("scroll", onScroll, { passive: true });
      onScroll();
      return () => { closed = true; window.removeEventListener("scroll", onScroll); if (timer) window.clearTimeout(timer); };
    }
    if (pick.trigger === "delay") {
      timer = window.setTimeout(() => {
        if (closed) return;
        setActive(pick);
        if (!inPreview) {
          try { localStorage.setItem(`vit-popup-${pick.id}`, String((Number(localStorage.getItem(`vit-popup-${pick.id}`) || "0") || 0) + 1)); } catch {}
        }
      }, pick.delay * 1000);
      return () => { closed = true; if (timer) window.clearTimeout(timer); };
    }
    reveal();
    return () => { closed = true; if (timer) window.clearTimeout(timer); };
  }, [items, home, handle]);

  useEffect(() => {
    if (!active) return;
    const onKey = (e: KeyboardEvent) => { if (e.key === "Escape") setActive(null); };
    document.addEventListener("keydown", onKey);
    const secs = active.autoClose;
    const t = secs > 0 ? window.setTimeout(() => setActive(null), secs * 1000) : 0;
    return () => { document.removeEventListener("keydown", onKey); if (t) window.clearTimeout(t); };
  }, [active]);

  if (!active) return null;
  const layout = active.layout === "split" || active.layout === "bar" ? active.layout : "stack";
  const img = imgUrl(active.image || null) || (layout === "split" ? "/popup-default.jpg" : "");
  const close = () => setActive(null);

  async function subscribe(e: React.FormEvent) {
    e.preventDefault();
    if (!active) return;
    setErr("");
    const r = await fetch(`/api/catalog/${encodeURIComponent(handle)}/popup-lead`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ email, choice, popup: active.id }),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
      setErr(j.error || "Could not subscribe.");
      return;
    }
    setDone(true);
  }

  return (
    <>
      <button type="button" aria-label="Dismiss offer" onClick={close} className="fixed inset-0 z-[79] bg-[#0a0f1f]/55" />
      <div role="dialog" aria-modal="true" data-pos={active.position} aria-label={active.title || active.name} style={{ ...placeStyle(active), background: active.bg, color: active.color, borderRadius: radius(active.corners), boxShadow: shadow(active.shadow), overflow: "hidden" }}>
        {layout === "split" ? (
          <div className="flex min-h-[420px] flex-col sm:flex-row" style={{ background: active.bg }}>
            {img && (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={img} alt="" className="h-[168px] w-full object-cover sm:h-auto sm:min-h-[420px] sm:w-[42%]" />
            )}
            <div className="relative flex-1 px-7 pt-9 pb-7 sm:px-8" style={{ background: active.bg }}>
              {active.closeButton && <button type="button" aria-label="Close" onClick={close} className="absolute top-2.5 right-2.5 z-10 grid size-[30px] place-items-center rounded-full bg-foreground/5 text-lg leading-none">×</button>}
              {active.eyebrow && <p className="mb-2 pr-7 text-[11px] font-bold tracking-[.16em] uppercase opacity-60">{active.eyebrow}</p>}
              {active.title && <p className="pr-7 text-[28px] font-extrabold leading-[1.12] tracking-tight">{active.title}</p>}
              {active.body && <p className="mt-2.5 text-sm leading-relaxed opacity-75">{active.body}</p>}
              {active.collectEmail ? (
                done ? (
                  <p className="mt-4 text-sm leading-relaxed">{active.successText}</p>
                ) : (
                  <form onSubmit={subscribe} className="mt-4">
                    {active.choices.length > 0 && (
                      <>
                        {active.choiceLabel && <p className="mb-2 text-xs font-bold opacity-70">{active.choiceLabel}</p>}
                        <div className="mb-3 flex flex-wrap gap-1.5">
                          {active.choices.map((c) => (
                            <button key={c} type="button" onClick={() => setChoice(c)} className="rounded-full border px-2.5 py-1.5 text-xs font-bold" style={{ borderColor: choice === c ? active.accent : "rgba(10,15,31,.14)", background: choice === c ? "rgba(10,15,31,.05)" : "transparent" }}>{c}</button>
                          ))}
                        </div>
                      </>
                    )}
                    <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} placeholder={active.emailPlaceholder || "Email address"} className="w-full rounded-lg border border-black/15 bg-white px-3 py-2.5 text-sm text-[#1a1a1a] outline-none" />
                    <button type="submit" className="mt-2 w-full rounded-lg py-3 text-sm font-extrabold text-white" style={{ background: active.accent }}>{active.cta || "Subscribe"}</button>
                    {err && <p className="mt-2 text-xs text-red-600">{err}</p>}
                  </form>
                )
              ) : active.cta ? (
                <a href={active.link || "#"} className="mt-4 block rounded-lg py-3 text-center text-sm font-extrabold text-white" style={{ background: active.accent }}>{active.cta}</a>
              ) : null}
              {active.dismissText && <button type="button" onClick={close} className="mt-2.5 w-full text-center text-[13px] opacity-55">{active.dismissText}</button>}
            </div>
          </div>
        ) : layout === "bar" ? (
          <div className="relative flex items-center gap-3.5 px-4 py-3.5">
            <div className="min-w-0 flex-1">
              {active.title && <p className="text-[15px] font-extrabold">{active.title}</p>}
              {active.body && <p className="text-[13px] opacity-75">{active.body}</p>}
            </div>
            {active.cta && <a href={active.link || "#"} className="shrink-0 rounded-full px-3 py-2 text-[13px] font-bold text-white" style={{ background: active.accent }}>{active.cta}</a>}
            {active.closeButton && <button type="button" aria-label="Close" onClick={close} className="text-lg opacity-60">×</button>}
          </div>
        ) : (
          <>
            {img && (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={img} alt="" className="h-[150px] w-full object-cover" />
            )}
            <div className="relative px-[18px] pt-[18px] pb-4">
              {active.closeButton && <button type="button" aria-label="Close" onClick={close} className="absolute top-2 right-2 z-10 grid size-7 place-items-center rounded-full bg-foreground/5 text-base leading-none">×</button>}
              {active.eyebrow && <p className="mb-1 pr-7 text-[11px] font-bold tracking-[.14em] uppercase opacity-70">{active.eyebrow}</p>}
              {active.title && <p className="pr-7 text-[20px] font-extrabold leading-tight">{active.title}</p>}
              {active.body && <p className="mt-2 text-sm leading-snug opacity-80">{active.body}</p>}
              {active.cta && <a href={active.link || "#"} className="mt-3.5 inline-block rounded-full px-3.5 py-2 text-[13px] font-bold text-white" style={{ background: active.accent }}>{active.cta}</a>}
            </div>
          </>
        )}
      </div>
    </>
  );
}
