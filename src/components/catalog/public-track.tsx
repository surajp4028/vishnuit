"use client";

import { useState } from "react";
import { Loader2, Package } from "lucide-react";
import { ORDER_COLOR, ORDER_FLOW, ORDER_LABEL } from "@/lib/order-status";
import type { PublicTrackResult } from "@/lib/public-track";
import { TRACK_STEPS } from "@/lib/public-track";
import { cn } from "@/lib/utils";

/** Match catalog checkout inputs exactly. */
const field =
  "w-full rounded-xl border border-border bg-background px-3.5 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/60 focus:ring-4 focus:ring-foreground/5";
const card =
  "w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-[0_20px_50px_-28px_rgba(10,15,31,.28)] sm:p-8";
const cta =
  "flex w-full items-center justify-center gap-2 rounded-xl bg-foreground py-3.5 text-sm font-extrabold tracking-wide text-background transition hover:opacity-90 disabled:opacity-60";

const rupee = (n: number) =>
  new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);

const day = (iso: string) => {
  try {
    return new Date(iso).toLocaleString("en-IN", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
  } catch {
    return iso;
  }
};
const dayShort = (iso: string) => {
  try {
    return new Date(iso).toLocaleDateString("en-IN", { day: "numeric", month: "short" });
  } catch {
    return iso;
  }
};

function splitContact(raw: string): { phone?: string; email?: string } {
  const v = raw.trim();
  if (!v) return {};
  if (v.includes("@")) return { email: v };
  return { phone: v };
}

type Props = {
  handle: string;
  embedded?: boolean;
  defaultOrderNo?: string;
  defaultPhone?: string;
  defaultEmail?: string;
};

export function PublicTrack({ handle, embedded, defaultOrderNo = "", defaultPhone = "", defaultEmail = "" }: Props) {
  const api = `/api/catalog/${encodeURIComponent(handle)}/track`;
  const [orderNo, setOrderNo] = useState(defaultOrderNo);
  const [contact, setContact] = useState(defaultPhone || defaultEmail || "");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const [order, setOrder] = useState<PublicTrackResult | null>(null);

  async function submit(e?: React.FormEvent<HTMLFormElement>) {
    e?.preventDefault();
    setErr(null);
    const fd = e?.currentTarget ? new FormData(e.currentTarget) : null;
    const no = String(fd?.get("orderNo") ?? orderNo).trim();
    const contactVal = String(fd?.get("contact") ?? contact).trim();
    setOrderNo(no);
    setContact(contactVal);
    if (!no) {
      setErr("Enter your order ID.");
      return;
    }
    if (!contactVal) {
      setErr("Enter the phone or email used at checkout.");
      return;
    }
    const { phone, email } = splitContact(contactVal);
    setBusy(true);
    setOrder(null);
    try {
      const res = await fetch(api, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ orderNo: no, phone, email, contact: contactVal }),
      });
      const j = (await res.json().catch(() => ({}))) as { error?: string; order?: PublicTrackResult };
      if (!res.ok) {
        setErr(j.error || "Lookup failed. Please try again.");
        return;
      }
      setOrder(j.order ?? null);
    } catch {
      setErr("Network error. Please try again.");
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={cn(!embedded && "mx-auto flex w-full justify-center")}>
      <div className={card}>
        <div className="flex size-12 items-center justify-center rounded-2xl bg-foreground text-background">
          <Package className="size-5" strokeWidth={2} aria-hidden />
        </div>
        <h1 className="mt-4 font-display text-[1.75rem] font-extrabold tracking-tight sm:text-[2rem]">
          {embedded ? "Track order" : "Track your order"}
        </h1>
        <p className="mt-1.5 text-[15px] leading-relaxed text-muted">
          Enter your order ID and the phone or email from checkout. No account needed.
        </p>

        <form onSubmit={submit} className="mt-6 space-y-3.5">
          <label className="block">
            <span className="mb-1.5 block text-[13px] font-medium text-muted">Order ID</span>
            <input
              name="orderNo"
              value={orderNo}
              onChange={(e) => setOrderNo(e.target.value)}
              placeholder="From your receipt or SMS"
              autoComplete="off"
              spellCheck={false}
              className={field}
            />
          </label>
          <label className="block">
            <span className="mb-1.5 block text-[13px] font-medium text-muted">Phone or email</span>
            <input
              name="contact"
              value={contact}
              onChange={(e) => setContact(e.target.value)}
              placeholder="Used at checkout"
              autoComplete="username"
              className={field}
            />
          </label>

          {err && <p className="rounded-xl bg-red-500/10 px-3.5 py-2.5 text-sm text-red-600">{err}</p>}

          <button type="submit" disabled={busy} className={cn(cta, "mt-1")}>
            {busy ? <Loader2 className="size-4 animate-spin" /> : <Package className="size-4" />}
            {busy ? "Looking up…" : "Track order"}
          </button>
        </form>

        <p className="mt-4 text-center text-[12.5px] leading-relaxed text-muted">
          We’ll only show masked contact details for your privacy.
        </p>

        {order && (
          <div className="mt-7 border-t border-border pt-7">
            <TrackResult order={order} />
          </div>
        )}
      </div>
    </div>
  );
}

export function TrackResult({ order }: { order: PublicTrackResult }) {
  const flowIdx = ORDER_FLOW.indexOf(order.status as (typeof ORDER_FLOW)[number]);
  const cancelled = order.status === "cancelled";
  const returned = order.status === "returned" || order.status === "return_requested";
  const stamps: Record<string, string> = { new: order.at };
  for (const l of order.log) {
    if (l.s && l.at) stamps[l.s] = l.at;
  }

  return (
    <div className="animate-[accountIn_.45s_ease] space-y-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Order</p>
          <h2 className="mt-1 font-display text-xl font-extrabold tracking-tight sm:text-2xl">#{order.no}</h2>
          <p className="mt-1 text-sm text-muted">Placed {day(order.at)} · {order.nameMasked}</p>
        </div>
        <span className={cn("inline-flex rounded-full px-3 py-1.5 text-xs font-bold", ORDER_COLOR[order.status] || "bg-foreground/10")}>
          {ORDER_LABEL[order.status] || order.status}
        </span>
      </div>

      {!cancelled && (
        <ol className="relative space-y-0 pl-1">
          {TRACK_STEPS.map((st, i) => {
            const stepIdx = ORDER_FLOW.indexOf(st);
            const done = !returned && flowIdx >= 0 && stepIdx <= flowIdx;
            const current = !returned && flowIdx >= 0 && stepIdx === flowIdx;
            const t = stamps[st];
            const last = i === TRACK_STEPS.length - 1;
            return (
              <li key={st} className="track-step relative flex gap-3.5 pb-5 last:pb-0">
                {!last && <span className={cn("track-step-line absolute", done && "is-done")} aria-hidden />}
                <span
                  className={cn("track-step-dot relative z-[1] mt-0.5 shrink-0", done && "is-done", current && "is-current")}
                  aria-hidden
                />
                <div className="min-w-0 pt-px">
                  <p className={cn("text-[14px] font-semibold", !done && "text-muted")}>{ORDER_LABEL[st]}</p>
                  {done && t && <p className="mt-0.5 text-[12.5px] text-muted">{dayShort(t)}</p>}
                </div>
              </li>
            );
          })}
        </ol>
      )}

      {(order.phoneMasked || order.emailMasked || order.addressMasked) && (
        <div className="grid gap-3 rounded-xl border border-border bg-foreground/[.02] px-4 py-3.5 text-sm">
          {order.phoneMasked && (
            <p><span className="text-muted">Phone · </span>{order.phoneMasked}</p>
          )}
          {order.emailMasked && (
            <p><span className="text-muted">Email · </span>{order.emailMasked}</p>
          )}
          {order.addressMasked && (
            <p><span className="text-muted">Ship to · </span>{order.addressMasked}</p>
          )}
        </div>
      )}

      <div className="space-y-2 border-t border-border pt-5">
        {order.items.map((i, idx) => (
          <div key={idx} className="flex items-start justify-between gap-3 text-sm">
            <p>{i.name}{i.variant ? ` (${i.variant})` : ""} × {i.qty}</p>
            <p className="shrink-0 font-semibold">{rupee(i.price * i.qty)}</p>
          </div>
        ))}
        <div className="flex justify-between border-t border-dashed border-border pt-3 font-display text-lg font-extrabold">
          <span>Total</span><span>{rupee(order.subtotal)}</span>
        </div>
      </div>

      {order.tracking?.number && (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-foreground/[.02] px-4 py-3.5">
          <div>
            <p className="font-semibold">{order.tracking.courier || "Courier"}</p>
            <p className="text-xs text-muted">AWB <span className="font-mono font-semibold text-foreground select-all">{order.tracking.number}</span></p>
            {order.etd && <p className="mt-1 text-xs text-muted">Expected {dayShort(order.etd)}</p>}
          </div>
          {order.tracking.url && (
            <a href={order.tracking.url} target="_blank" rel="noopener noreferrer" className="rounded-xl bg-foreground px-4 py-2 text-xs font-bold text-background">Track package</a>
          )}
        </div>
      )}
    </div>
  );
}
