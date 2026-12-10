"use client";

import { useCallback, useState } from "react";
import { AlertTriangle, Check, Loader2, Sparkles, X } from "lucide-react";
import { cn } from "@/lib/utils";

const STEPS = [
  { id: "categories", label: "Categories & attributes", sub: "Ethnic wear tree + Size, Colour, Fabric library" },
  { id: "media", label: "Fashion photos", sub: "Downloading product & banner images" },
  { id: "products", label: "Products & variants", sub: "Linked products with options and related picks" },
  { id: "storefront", label: "Banners & storefront", sub: "Home banners, highlights, contact, coupon" },
  { id: "reviews", label: "Reviews", sub: "Approved product reviews for every style" },
] as const;

const LABELS: Record<(typeof STEPS)[number]["id"], string> = {
  categories: "Sorting categories…",
  media: "Importing fashion photos…",
  products: "Adding products & variants…",
  storefront: "Setting banners & storefront…",
  reviews: "Publishing reviews…",
};

type StepState = "idle" | "active" | "done" | "fail";

export function DemoSeedCard({ productCount, storefrontHref }: { productCount: number; storefrontHref: string }) {
  const [warnOpen, setWarnOpen] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [states, setStates] = useState<Record<string, StepState>>({});
  const [progress, setProgress] = useState(0);
  const [title, setTitle] = useState("Building your catalog");
  const [kicker, setKicker] = useState("Importing demo content");
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [done, setDone] = useState(false);

  const runSeed = useCallback(async () => {
    setWarnOpen(false);
    setModalOpen(true);
    setBusy(true);
    setDone(false);
    setMsg(null);
    setKicker("Importing demo content");
    setTitle("Building your catalog");
    setStates({});
    setProgress(0);

    const totals = { products_added: 0, products_updated: 0, reviews: 0 };
    try {
      for (let i = 0; i < STEPS.length; i++) {
        const step = STEPS[i]!;
        setStates((s) => ({ ...s, [step.id]: "active" }));
        setTitle(LABELS[step.id]);
        const res = await fetch("/api/store/demo-seed", {
          method: "POST",
          headers: { "Content-Type": "application/json", Accept: "application/json" },
          body: JSON.stringify({ step: step.id }),
        });
        const data = (await res.json().catch(() => ({}))) as Record<string, unknown>;
        if (!res.ok || !data.ok) {
          setStates((s) => ({ ...s, [step.id]: "fail" }));
          setMsg({ ok: false, t: String(data.error || `Import failed on “${step.id}”.`) });
          setBusy(false);
          setDone(true);
          return;
        }
        totals.products_added += Number(data.products_added || 0);
        totals.products_updated += Number(data.products_updated || 0);
        totals.reviews += Number(data.reviews || 0);
        setStates((s) => ({ ...s, [step.id]: "done" }));
        setProgress(i + 1);
      }
      setKicker("Demo ready");
      setTitle("Catalog imported");
      setProgress(STEPS.length);
      setMsg({
        ok: true,
        t: `Added ${totals.products_added} products, refreshed ${totals.products_updated}${totals.reviews ? `, ${totals.reviews} reviews` : ""}.`,
      });
    } catch (e) {
      setMsg({ ok: false, t: (e as Error).message || "Network error while importing." });
    }
    setBusy(false);
    setDone(true);
  }, []);

  function onStart() {
    if (productCount > 0) setWarnOpen(true);
    else void runSeed();
  }

  function closeAll() {
    if (busy) return;
    setModalOpen(false);
    setWarnOpen(false);
    if (done && msg?.ok) window.location.reload();
  }

  return (
    <>
      <div className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-border bg-gradient-to-br from-[#eff6ff] to-card p-5">
        <div>
          <p className="font-display text-[1.05rem] font-extrabold">
            {productCount === 0 ? "Start with a demo catalog" : "Refresh demo catalog"}
          </p>
          <p className="mt-1 text-sm text-muted">
            {productCount === 0
              ? "One click adds categories, attributes, fashion products, banners and reviews — all linked so the store is easy to explore."
              : "Re-seed replaces demo catalog data (products, categories, attributes, banners, reviews). Your own edits on those items will be overwritten."}
          </p>
        </div>
        <button
          type="button"
          onClick={onStart}
          className="inline-flex items-center gap-2 rounded-full bg-accent px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-accent/25"
        >
          <Sparkles className="size-4" />
          {productCount === 0 ? "Seed demo products" : "Re-seed demo"}
        </button>
      </div>

      {warnOpen && (
        <div className="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" role="presentation" onClick={() => setWarnOpen(false)}>
          <div
            className="w-full max-w-md rounded-3xl border border-border bg-card p-6 shadow-2xl"
            role="dialog"
            aria-modal="true"
            aria-labelledby="demo-seed-warn-title"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="mb-4 grid size-12 place-items-center rounded-full bg-amber-500/15 text-amber-700">
              <AlertTriangle className="size-6" />
            </div>
            <p className="text-[10px] font-bold tracking-[0.18em] text-amber-700/80 uppercase">Warning</p>
            <h2 id="demo-seed-warn-title" className="mt-1 font-display text-2xl font-extrabold tracking-tight">
              Your content will be replaced
            </h2>
            <p className="mt-3 text-sm leading-relaxed text-muted">
              Re-seeding the demo catalog will <span className="font-semibold text-foreground">overwrite / delete</span> existing demo-linked data on this store:
            </p>
            <ul className="mt-3 space-y-1.5 text-sm text-muted">
              {[
                "Products, variants, related links & demo photos",
                "Categories & attribute library",
                "Home banners, storefront copy, testimonials",
                "Demo product reviews (and matching guest reviews)",
              ].map((t) => (
                <li key={t} className="flex gap-2">
                  <span className="mt-1.5 size-1.5 shrink-0 rounded-full bg-amber-500" />
                  <span>{t}</span>
                </li>
              ))}
            </ul>
            <p className="mt-3 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-900">
              Whatever you customized on these items will be lost. Orders &amp; customers stay.
            </p>
            <div className="mt-5 grid gap-2 sm:grid-cols-2">
              <button type="button" onClick={() => setWarnOpen(false)} className="rounded-full border border-border px-5 py-2.5 text-sm font-semibold hover:bg-foreground/[.03]">
                Cancel
              </button>
              <button type="button" onClick={() => void runSeed()} className="rounded-full bg-red-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-700">
                Replace &amp; continue
              </button>
            </div>
          </div>
        </div>
      )}

      {modalOpen && (
        <div className="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" role="presentation">
          <div className="relative w-full max-w-md rounded-3xl border border-border bg-card p-6 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="demo-seed-title">
            {!busy && (
              <button type="button" onClick={closeAll} className="absolute top-4 right-4 rounded-full p-1.5 text-muted hover:bg-foreground/5 hover:text-foreground" aria-label="Close">
                <X className="size-4" />
              </button>
            )}
            <div className={cn("mx-auto mb-4 grid size-14 place-items-center rounded-full", done && msg?.ok ? "bg-emerald-500/15 text-emerald-600" : done && !msg?.ok ? "bg-red-500/15 text-red-600" : "bg-accent/10 text-accent")}>
              {busy ? <Loader2 className="size-6 animate-spin" /> : msg?.ok ? <Check className="size-6" /> : <AlertTriangle className="size-6" />}
            </div>
            <p className="text-center text-[10px] font-bold tracking-[0.18em] text-muted uppercase">{kicker}</p>
            <h2 id="demo-seed-title" className="mt-1 text-center font-display text-2xl font-extrabold tracking-tight">
              {title}
            </h2>
            <div className="mt-5 h-1.5 overflow-hidden rounded-full bg-foreground/5">
              <div className="h-full rounded-full bg-accent transition-all duration-500" style={{ width: `${Math.round((progress / STEPS.length) * 100)}%` }} />
            </div>
            <ol className="mt-5 space-y-3">
              {STEPS.map((step) => {
                const st = states[step.id] ?? "idle";
                return (
                  <li key={step.id} className={cn("flex gap-3", st === "idle" && "opacity-40", st === "fail" && "text-red-600")}>
                    <span className={cn(
                      "mt-0.5 grid size-6 shrink-0 place-items-center rounded-full border text-[10px]",
                      st === "done" && "border-emerald-500 bg-emerald-500 text-white",
                      st === "active" && "border-accent text-accent",
                      st === "fail" && "border-red-500 bg-red-500 text-white",
                      st === "idle" && "border-border",
                    )}>
                      {st === "active" ? <Loader2 className="size-3.5 animate-spin" /> : st === "done" || st === "fail" ? <Check className="size-3.5" /> : null}
                    </span>
                    <div>
                      <p className="text-sm font-semibold">{step.label}</p>
                      <p className="text-xs text-muted">{step.sub}</p>
                    </div>
                  </li>
                );
              })}
            </ol>
            {msg && (
              <p className={cn("mt-4 rounded-2xl px-4 py-3 text-sm", msg.ok ? "bg-emerald-500/10 text-emerald-700" : "bg-red-500/10 text-red-600")}>
                {msg.t}
              </p>
            )}
            {done && (
              <div className="mt-5 space-y-2">
                {msg?.ok && (
                  <a href={storefrontHref} target="_blank" rel="noopener noreferrer" className="inline-flex w-full items-center justify-center rounded-full border border-border px-5 py-2.5 text-sm font-semibold">
                    Open storefront
                  </a>
                )}
                <button type="button" onClick={closeAll} className="w-full rounded-full bg-foreground px-5 py-2.5 text-sm font-bold text-background">
                  Done
                </button>
              </div>
            )}
          </div>
        </div>
      )}
    </>
  );
}
