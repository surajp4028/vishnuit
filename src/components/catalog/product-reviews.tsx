"use client";
import { useEffect, useState } from "react";
import Link from "next/link";
import { BadgeCheck, Loader2, Star } from "lucide-react";
import { cn } from "@/lib/utils";

type Review = {
  id: number;
  rating: number;
  title: string | null;
  body: string;
  created_at: string;
  customer_name?: string;
  verified?: boolean;
};

type Can = { ok: boolean; why?: string; already?: boolean; code?: string; needsGuest?: boolean };
type Settings = { enabled: boolean; who: string; verifiedBadge: boolean };

type Props = {
  handle: string;
  productId: number;
  base: string;
  initial?: { reviews: Review[]; avg: number; count: number };
};

function Stars({ n, size = "size-3.5" }: { n: number; size?: string }) {
  return (
    <span className="inline-flex items-center gap-0.5">
      {[1, 2, 3, 4, 5].map((i) => (
        <Star key={i} className={cn(size, i <= n ? "fill-amber-400 text-amber-400" : "text-border")} />
      ))}
    </span>
  );
}

/** Approved buyer reviews + write form when the shopper is eligible. */
export function ProductReviews({ handle, productId, base, initial }: Props) {
  const [reviews, setReviews] = useState<Review[]>(initial?.reviews ?? []);
  const [avg, setAvg] = useState(initial?.avg ?? 0);
  const [count, setCount] = useState(initial?.count ?? 0);
  const [can, setCan] = useState<Can | null>(null);
  const [settings, setSettings] = useState<Settings>({ enabled: true, who: "verified", verifiedBadge: true });
  const [rating, setRating] = useState(5);
  const [title, setTitle] = useState("");
  const [body, setBody] = useState("");
  const [guestName, setGuestName] = useState("");
  const [guestEmail, setGuestEmail] = useState("");
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [pendingNote, setPendingNote] = useState(true);
  const [err, setErr] = useState("");
  const [open, setOpen] = useState(false);
  const [loaded, setLoaded] = useState(false);

  useEffect(() => {
    let live = true;
    (async () => {
      const r = await fetch(`/api/catalog/${encodeURIComponent(handle)}/products/${productId}/reviews`);
      const j = await r.json().catch(() => ({}));
      if (!live || !r.ok) return;
      setReviews(j.reviews || []);
      setAvg(Number(j.avg) || 0);
      setCount(Number(j.count) || 0);
      setCan(j.can || null);
      if (j.settings) setSettings(j.settings);
      setLoaded(true);
    })();
    return () => { live = false; };
  }, [handle, productId]);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (busy) return;
    setBusy(true); setErr("");
    try {
      const r = await fetch(`/api/catalog/${encodeURIComponent(handle)}/products/${productId}/reviews`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          rating,
          title: title.trim(),
          body: body.trim(),
          guest_name: guestName.trim(),
          guest_email: guestEmail.trim(),
        }),
      });
      const j = await r.json().catch(() => ({}));
      if (r.status === 401) {
        window.location.href = `${base}/login?next=${encodeURIComponent(window.location.pathname)}`;
        return;
      }
      if (!r.ok) throw new Error(j.error || "Could not submit review.");
      setDone(true);
      setPendingNote(j.pending !== false && j.status !== "approved");
      setCan({ ok: false, why: "Thanks — your review was submitted.", already: true });
      if (j.status === "approved") {
        const refresh = await fetch(`/api/catalog/${encodeURIComponent(handle)}/products/${productId}/reviews`);
        const jj = await refresh.json().catch(() => ({}));
        if (refresh.ok) {
          setReviews(jj.reviews || []);
          setAvg(Number(jj.avg) || 0);
          setCount(Number(jj.count) || 0);
        }
      }
    } catch (x) {
      setErr((x as Error).message);
    } finally {
      setBusy(false);
    }
  }

  const day = (v: string) => {
    try { return new Date(v).toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" }); }
    catch { return v; }
  };

  if (loaded && !settings.enabled) return null;

  const loginHref = `${base}/login?next=${encodeURIComponent(typeof window !== "undefined" ? window.location.pathname : `${base}/p/`)}`;

  return (
    <section className="mt-10 border-t border-border pt-8">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="font-display text-xl font-extrabold tracking-tight">Customer reviews</h2>
          {count > 0 ? (
            <p className="mt-1 flex items-center gap-2 text-sm text-muted">
              <Stars n={Math.round(avg)} />
              <span className="font-semibold text-foreground">{avg}</span>
              <span>· {count} review{count === 1 ? "" : "s"}</span>
            </p>
          ) : (
            <p className="mt-1 text-sm text-muted">No reviews yet.</p>
          )}
        </div>
        {can?.ok && !done && (
          <button type="button" onClick={() => setOpen((v) => !v)} className="rounded-full border border-border px-4 py-2 text-xs font-bold">
            {open ? "Close" : "Write a review"}
          </button>
        )}
      </div>

      {done && (
        <div className="mt-4 rounded-2xl border border-emerald-500/25 bg-emerald-500/[.06] px-4 py-3.5 text-sm font-semibold text-emerald-800">
          {pendingNote
            ? "Review submitted — it’ll show here once the store approves it."
            : "Thanks — your review is live."}
        </div>
      )}

      {can && !can.ok && can.why && !can.already && (
        <p className="mt-4 text-sm text-muted">
          {can.code === "login" || can.why.includes("Log in") ? (
            <>
              <Link href={loginHref} className="font-semibold text-foreground underline underline-offset-4">Log in</Link>
              {" "}to leave a review.
            </>
          ) : can.code === "verified" || /verified buyers/i.test(can.why) ? (
            "Only verified buyers can review."
          ) : (
            can.why
          )}
        </p>
      )}

      {open && can?.ok && !done && (
        <form onSubmit={submit} className="mt-5 space-y-3 rounded-2xl border border-border bg-foreground/[.02] p-4">
          <p className="text-sm font-bold">Your review</p>
          <div className="flex gap-1">
            {[1, 2, 3, 4, 5].map((i) => (
              <button key={i} type="button" onClick={() => setRating(i)} aria-label={`${i} stars`} className="p-0.5">
                <Star className={cn("size-7 transition", i <= rating ? "fill-amber-400 text-amber-400" : "text-border")} />
              </button>
            ))}
          </div>
          {can.needsGuest && (
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block">
                <span className="mb-1.5 block text-[12px] font-semibold text-muted">Your name</span>
                <input value={guestName} onChange={(e) => setGuestName(e.target.value.slice(0, 80))} required placeholder="Name" className="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40" />
              </label>
              <label className="block">
                <span className="mb-1.5 block text-[12px] font-semibold text-muted">Email</span>
                <input type="email" value={guestEmail} onChange={(e) => setGuestEmail(e.target.value.slice(0, 190))} required placeholder="you@email.com" className="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40" />
              </label>
            </div>
          )}
          <label className="block">
            <span className="mb-1.5 block text-[12px] font-semibold text-muted">Title <span className="font-normal">(optional)</span></span>
            <input value={title} onChange={(e) => setTitle(e.target.value.slice(0, 120))} placeholder="Sum it up in a few words" className="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40" />
          </label>
          <label className="block">
            <span className="mb-1.5 block text-[12px] font-semibold text-muted">Review</span>
            <textarea value={body} onChange={(e) => setBody(e.target.value.slice(0, 2000))} required rows={4} placeholder="Fit, fabric, quality — what stood out?" className="w-full resize-none rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40" />
          </label>
          {err && <p className="text-xs font-medium text-red-600">{err}</p>}
          <button type="submit" disabled={busy || body.trim().length < 8} className="inline-flex w-full items-center justify-center gap-2 rounded-full bg-foreground px-4 py-2.5 text-sm font-bold text-background disabled:opacity-50">
            {busy ? <Loader2 className="size-4 animate-spin" /> : "Submit review"}
          </button>
        </form>
      )}

      <ul className="mt-6 space-y-4">
        {reviews.map((r) => (
          <li key={r.id} className="rounded-2xl border border-border px-4 py-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Stars n={r.rating} />
              <span className="text-[11px] text-muted">{day(r.created_at)}</span>
            </div>
            {r.title && <p className="mt-2 text-sm font-bold">{r.title}</p>}
            <p className="mt-1.5 text-sm leading-relaxed text-foreground/90 whitespace-pre-wrap">{r.body}</p>
            <p className="mt-2 inline-flex flex-wrap items-center gap-1.5 text-xs font-semibold text-muted">
              <span>{r.customer_name || "Customer"}</span>
              {settings.verifiedBadge && r.verified && (
                <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-700">
                  <BadgeCheck className="size-3" /> Verified buyer
                </span>
              )}
            </p>
          </li>
        ))}
      </ul>
    </section>
  );
}
