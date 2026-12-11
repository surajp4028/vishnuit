"use client";
import { useMemo, useState } from "react";
import { Check, EyeOff, Loader2, Star, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, card } from "./ui";

type Review = {
  id: number;
  rating: number;
  title: string | null;
  body: string;
  status: "pending" | "approved" | "hidden";
  created_at: string;
  customer_name?: string;
  product_name?: string;
  product_slug?: string;
  verified?: boolean;
  media?: { type: string; url: string }[];
};

const STATUS_FILTERS = [
  { id: "all", label: "All" },
  { id: "pending", label: "Pending" },
  { id: "approved", label: "Approved" },
  { id: "hidden", label: "Hidden" },
] as const;

/** Seller moderation for product reviews. */
export function BuyerReviewsPanel({ initial }: { initial: Review[] }) {
  const [rows, setRows] = useState(initial);
  const [status, setStatus] = useState<(typeof STATUS_FILTERS)[number]["id"]>("all");
  const [rating, setRating] = useState<number | "all">("all");
  const [busy, setBusy] = useState<number | null>(null);

  const list = useMemo(() => {
    return rows.filter((r) => {
      if (status !== "all" && r.status !== status) return false;
      if (rating !== "all" && r.rating !== rating) return false;
      return true;
    });
  }, [rows, status, rating]);

  async function patch(id: number, next: Review["status"]) {
    setBusy(id);
    const r = await api(`/api/store/reviews/${id}`, "PATCH", { status: next });
    setBusy(null);
    if (r.ok) setRows((xs) => xs.map((x) => (x.id === id ? { ...x, status: next } : x)));
  }

  async function remove(id: number) {
    if (!confirm("Delete this review permanently?")) return;
    setBusy(id);
    const r = await api(`/api/store/reviews/${id}`, "DELETE");
    setBusy(null);
    if (r.ok) setRows((xs) => xs.filter((x) => x.id !== id));
  }

  const day = (v: string) => {
    try { return new Date(v).toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" }); }
    catch { return v; }
  };

  return (
    <div className="space-y-4">
      <div className="flex gap-2 overflow-x-auto pb-1">
        {STATUS_FILTERS.map((f) => {
          const n = f.id === "all" ? rows.length : rows.filter((r) => r.status === f.id).length;
          if (f.id !== "all" && f.id !== "pending" && n === 0) return null;
          return (
            <button
              key={f.id}
              type="button"
              onClick={() => setStatus(f.id)}
              className={cn(
                "shrink-0 rounded-full border px-4 py-2 text-[13px] font-semibold",
                status === f.id ? "border-foreground bg-foreground text-background" : "border-border bg-card text-muted",
              )}
            >
              {f.label} ({n})
            </button>
          );
        })}
      </div>

      <div className="flex gap-2 overflow-x-auto pb-1">
        <button
          type="button"
          onClick={() => setRating("all")}
          className={cn(
            "shrink-0 rounded-full border px-3.5 py-1.5 text-[12px] font-semibold",
            rating === "all" ? "border-foreground bg-foreground text-background" : "border-border bg-card text-muted",
          )}
        >
          All ratings
        </button>
        {[5, 4, 3, 2, 1].map((n) => (
          <button
            key={n}
            type="button"
            onClick={() => setRating(n)}
            className={cn(
              "inline-flex shrink-0 items-center gap-1 rounded-full border px-3.5 py-1.5 text-[12px] font-semibold",
              rating === n ? "border-foreground bg-foreground text-background" : "border-border bg-card text-muted",
            )}
          >
            {n} <Star className={cn("size-3", rating === n ? "fill-background text-background" : "fill-amber-400 text-amber-400")} />
          </button>
        ))}
      </div>

      {list.length === 0 ? (
        <div className={cn(card, "p-10 text-center")}>
          <p className="font-semibold">No buyer reviews yet</p>
          <p className="mt-1 text-sm text-muted">When a customer leaves a product review, it shows up here for moderation.</p>
        </div>
      ) : (
        <ul className="space-y-3">
          {list.map((r) => (
            <li key={r.id} className={cn(card, "p-4 sm:p-5")}>
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                  <p className="font-semibold">{r.product_name || "Product"}</p>
                  <p className="mt-0.5 text-xs text-muted">
                    {r.customer_name || "Customer"}
                    {r.verified ? " · Verified buyer" : ""}
                    {" · "}
                    {day(r.created_at)}
                  </p>
                </div>
                <span className={cn(
                  "rounded-full px-2.5 py-1 text-[11px] font-bold capitalize",
                  r.status === "pending" && "bg-amber-500/10 text-amber-700",
                  r.status === "approved" && "bg-emerald-500/10 text-emerald-700",
                  r.status === "hidden" && "bg-foreground/5 text-muted",
                )}>{r.status}</span>
              </div>
              <p className="mt-3 flex items-center gap-1">
                {[1, 2, 3, 4, 5].map((i) => (
                  <Star key={i} className={cn("size-3.5", i <= r.rating ? "fill-amber-400 text-amber-400" : "text-border")} />
                ))}
              </p>
              {r.title && <p className="mt-2 text-sm font-bold">{r.title}</p>}
              <p className="mt-1 text-sm leading-relaxed whitespace-pre-wrap text-foreground/90">{r.body}</p>
              {!!r.media?.length && (
                <div className="mt-3 flex flex-wrap gap-2">
                  {r.media.map((m) => m.type === "video" ? (
                    <video key={m.url} src={m.url} controls playsInline preload="metadata" className="h-20 w-32 rounded-lg bg-black object-cover" />
                  ) : (
                    <a key={m.url} href={m.url} target="_blank" rel="noopener">
                      <img src={m.url} alt="" className="size-16 rounded-lg object-cover" />
                    </a>
                  ))}
                </div>
              )}
              <div className="mt-4 flex flex-wrap gap-2 border-t border-border pt-3">
                {r.status !== "approved" && (
                  <button type="button" disabled={busy === r.id} onClick={() => patch(r.id, "approved")} className="inline-flex items-center gap-1.5 rounded-full bg-foreground px-4 py-2 text-xs font-bold text-background disabled:opacity-50">
                    {busy === r.id ? <Loader2 className="size-3.5 animate-spin" /> : <Check className="size-3.5" />} Approve
                  </button>
                )}
                {r.status !== "hidden" && (
                  <button type="button" disabled={busy === r.id} onClick={() => patch(r.id, "hidden")} className="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-xs font-bold disabled:opacity-50">
                    <EyeOff className="size-3.5" /> Hide
                  </button>
                )}
                <button type="button" disabled={busy === r.id} onClick={() => remove(r.id)} className="inline-flex items-center gap-1.5 rounded-full border border-red-500/30 px-4 py-2 text-xs font-bold text-red-500 disabled:opacity-50">
                  <Trash2 className="size-3.5" /> Delete
                </button>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
