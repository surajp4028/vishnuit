"use client";

import { useEffect, useState } from "react";
import { usePathname } from "next/navigation";
import type { StorePopup } from "@/lib/store-popups";
import { imgUrl } from "@/components/store/ui";

const radius = (c: StorePopup["corners"]) => (c === "sharp" ? "0px" : c === "round" ? "22px" : "14px");
const shadow = (s: StorePopup["shadow"]) => (s === "none" ? "none" : s === "strong" ? "0 28px 70px -18px rgba(10,15,31,.55)" : "0 16px 40px -18px rgba(10,15,31,.35)");

function placeStyle(pos: StorePopup["position"]): React.CSSProperties {
  const base: React.CSSProperties = { position: "fixed", zIndex: 80, width: "min(360px, calc(100vw - 24px))", maxHeight: "min(80vh, 560px)", overflow: "auto" };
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
  return { ...base, ...map[pos] };
}

export function StorePopups({ items, handle }: { items: StorePopup[]; handle: string }) {
  const pathname = usePathname() || "";
  const [active, setActive] = useState<StorePopup | null>(null);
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
        if (!inPreview) {
          try { localStorage.setItem(`vit-popup-${pick.id}`, String((Number(localStorage.getItem(`vit-popup-${pick.id}`) || "0") || 0) + 1)); } catch {}
        }
      }, pick.trigger === "delay" ? pick.delay * 1000 : pick.delay * 1000);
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
  const img = imgUrl(active.image || null);
  return (
    <>
      <button type="button" aria-label="Dismiss offer" onClick={() => setActive(null)} className="fixed inset-0 z-[79] bg-[#0a0f1f]/40" />
      <div role="dialog" aria-modal="true" aria-label={active.title || active.name} style={{ ...placeStyle(active.position), background: active.bg, color: active.color, borderRadius: radius(active.corners), boxShadow: shadow(active.shadow) }}>
        {img && (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={img} alt="" className="h-[150px] w-full object-cover" />
        )}
        <div className="relative px-[18px] pt-[18px] pb-4">
          {active.closeButton && <button type="button" aria-label="Close" onClick={() => setActive(null)} className="absolute top-2 right-2 z-10 grid size-7 place-items-center rounded-full bg-foreground/5 text-base leading-none">×</button>}
          {active.eyebrow && <p className="mb-1 pr-7 text-[11px] font-bold tracking-[.14em] uppercase opacity-70">{active.eyebrow}</p>}
          {active.title && <p className="pr-7 text-[20px] font-extrabold leading-tight">{active.title}</p>}
          {active.body && <p className="mt-2 text-sm leading-snug opacity-80">{active.body}</p>}
          {active.cta && <a href={active.link || "#"} className="mt-3.5 inline-block rounded-full px-3.5 py-2 text-[13px] font-bold text-white" style={{ background: active.accent }}>{active.cta}</a>}
        </div>
      </div>
    </>
  );
}
