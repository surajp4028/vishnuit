"use client";
import { useState } from "react";
import Link from "next/link";
import { AlertTriangle, ChevronDown, ExternalLink, Loader2, MapPin, Printer, RefreshCw, Send, Star, Truck, XCircle } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, card, inr } from "./ui";
import type { Tracking } from "@/lib/order-status";

export type Ship = {
  sr?: number; shipment?: number; awb?: string; courier?: string; freight?: number; status?: string; label?: string; pickupAt?: string; etd?: string;
  weight?: number; l?: number; b?: number; h?: number; cod?: boolean; amount?: number; error?: string; rto?: boolean; ref?: string;
  statusId?: number; scans?: { at: string; act: string; loc: string; st: string }[];
};
/** Delivery attempt failed (NDR) — the courier will retry or return it unless the seller acts. */
export const deliveryFailed = (s?: Ship | null) => Boolean(s?.awb && s.status !== "CANCELED" && !s.rto && (s.statusId === 21 || /UNDELIVERED|NDR|FAILED/.test(s.status ?? "")));
export type SrInfo = { ready: boolean; weight: number; l: number; b: number; h: number };
type Rate = { id: number; name: string; rate: number; cod: number; days: string; etd: string; rating: number; recommended: boolean };
type Res = { ship?: Ship; status?: string; tracking?: Tracking | null; rates?: Rate[]; error?: string };

const field = "w-full rounded-xl border border-border bg-background px-3 py-2 text-sm outline-none focus:border-foreground/40";
const pill = "inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold disabled:opacity-50";

/** Shiprocket steps for one order: push → choose courier → label & tracking. */
export function ShipBox({ order, sr, onChange }: {
  order: { id: number; status: string; pay_method: string; pay_status: string; items: { qty: number }[]; ship?: Ship | null; box?: { weight: number; l: number; b: number; h: number } };
  sr: SrInfo | null | undefined;
  onChange: (u: { ship?: Ship; status?: string; tracking?: Tracking | null }) => void;
}) {
  const ship = order.ship ?? {};
  const qty = order.items.reduce((n, i) => n + i.qty, 0) || 1;
  // Server suggests the parcel from each product's weight/size; otherwise store default × items.
  const [box, setBox] = useState(() => order.box
    ? { weight: String(order.box.weight), l: String(order.box.l), b: String(order.box.b), h: String(order.box.h) }
    : { weight: String(sr ? Math.round(sr.weight * qty * 1000) / 1000 : 0.5), l: String(sr?.l ?? 25), b: String(sr?.b ?? 20), h: String(sr?.h ?? 5) });
  const [busy, setBusy] = useState("");
  const [err, setErr] = useState("");
  const [rates, setRates] = useState<Rate[] | null>(null);
  const [allScans, setAllScans] = useState(false);

  const closed = ["cancelled", "returned"].includes(order.status);
  const unpaid = order.pay_method !== "cod" && order.pay_status !== "paid" && order.pay_status !== "verified";
  const live = ship.sr && ship.status !== "CANCELED";

  async function act(action: string, body: Record<string, unknown> = {}) {
    setBusy(action); setErr("");
    const r = await api<Res>(`/api/store/orders/${order.id}/ship`, "POST", { action, ...body });
    setBusy("");
    if (!r.ok) { setErr(r.data.error || "Shiprocket error"); return null; }
    if (action === "rates") { setRates(r.data.rates ?? []); return r.data; }
    onChange({ ship: r.data.ship, status: r.data.status, tracking: r.data.tracking });
    if (action === "assign" || action === "cancel") setRates(null);
    return r.data;
  }

  if (!sr) {
    if (closed) return null;
    return (
      <div className={cn(card, "flex items-center gap-3 p-4 text-sm")}>
        <Truck className="size-5 shrink-0 text-muted" />
        <p className="flex-1 text-muted">Ship with Shiprocket in one tap.</p>
        <Link href="/seller/shipping" className="font-semibold underline">Connect</Link>
      </div>
    );
  }
  if (closed && !live) return null;

  return (
    <div className={cn(card, "space-y-3 p-4")}>
      <div className="flex items-center justify-between gap-2">
        <p className="flex items-center gap-2 text-xs font-bold tracking-widest text-muted"><Truck className="size-4" /> SHIPROCKET</p>
        {live && <span className="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold">{ship.status ?? "NEW"}</span>}
      </div>

      {!sr.ready && <p className="text-sm text-amber-700">Finish setup (pickup address) in <Link href="/seller/shipping" className="font-semibold underline">Seller → Shiprocket</Link>.</p>}
      {deliveryFailed(ship) && (
        <div className="rounded-xl bg-red-500/10 px-3 py-2.5 text-sm text-red-700">
          <p className="flex items-center gap-2 font-bold"><AlertTriangle className="size-4 shrink-0" /> Delivery attempt failed</p>
          {ship.scans?.[0]?.act && <p className="mt-1">Courier says: “{ship.scans[0].act}”</p>}
          <p className="mt-1 text-xs">Call or WhatsApp the customer to confirm address/time. Re-attempt or RTO can be requested in Shiprocket → NDR.</p>
        </div>
      )}
      {ship.rto && <p className="flex items-center gap-2 rounded-xl bg-rose-500/10 px-3 py-2 text-sm font-medium text-rose-700"><AlertTriangle className="size-4 shrink-0" /> Return to origin (RTO) — the parcel is coming back to you.</p>}
      {(err || ship.error) && <p className="rounded-xl bg-red-500/10 px-3 py-2 text-sm font-medium text-red-600">{err || ship.error}</p>}

      {/* 1. Not in Shiprocket yet */}
      {!live && sr.ready && (unpaid ? (
        <p className="text-sm text-muted">Mark the payment as received first — then you can ship this order.</p>
      ) : (
        <>
          <div className="grid grid-cols-4 gap-2">
            {([["weight", "Weight kg"], ["l", "L cm"], ["b", "W cm"], ["h", "H cm"]] as const).map(([k, l]) => (
              <label key={k} className="text-[11px] font-semibold text-muted">{l}<input inputMode="decimal" value={box[k]} onChange={(e) => setBox({ ...box, [k]: e.target.value })} className={cn(field, "mt-1")} /></label>
            ))}
          </div>
          <button disabled={!!busy} onClick={() => act("push", { weight: Number(box.weight), l: Number(box.l), b: Number(box.b), h: Number(box.h) })} className={cn(pill, "bg-foreground text-background")}>
            {busy === "push" ? <Loader2 className="size-4 animate-spin" /> : <Send className="size-4" />} {ship.status === "CANCELED" ? "Push again to Shiprocket" : "Push to Shiprocket"}
          </button>
          <p className="text-xs text-muted">{order.pay_method === "cod" && !unpaid ? "Goes as COD — the courier collects the full amount." : "Goes as Prepaid."}</p>
        </>
      ))}

      {/* 2. In Shiprocket, no courier yet */}
      {live && !ship.awb && (
        <>
          <p className="text-sm text-muted">In Shiprocket as order <b className="text-foreground">#{ship.sr}</b> · {ship.weight} kg · {ship.cod ? `COD ${inr(ship.amount ?? 0)}` : "Prepaid"}</p>
          {!rates ? (
            <button disabled={!!busy} onClick={() => act("rates")} className={cn(pill, "bg-foreground text-background")}>{busy === "rates" ? <Loader2 className="size-4 animate-spin" /> : <Truck className="size-4" />} Choose courier</button>
          ) : (
            <div className="max-h-80 space-y-2 overflow-y-auto">
              {rates.map((c) => (
                <div key={c.id} className={cn("flex items-center gap-3 rounded-2xl border p-3", c.recommended ? "border-emerald-500/50 bg-emerald-500/[.04]" : "border-border")}>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold">{c.name}{c.recommended && <span className="ml-1.5 rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">Recommended</span>}</p>
                    <p className="text-xs text-muted">{c.etd ? `Delivery by ${c.etd}` : c.days ? `${c.days} days` : ""}{c.rating ? <> · <Star className="inline size-3 -translate-y-px" /> {c.rating.toFixed(1)}</> : null}{c.cod ? ` · incl. COD ${inr(c.cod)}` : ""}</p>
                  </div>
                  <button disabled={!!busy} onClick={() => confirm(`Book ${c.name} for ${inr(c.rate)}? It's charged to your Shiprocket wallet.`) && act("assign", { courier: c.id, rate: c.rate })} className={cn(pill, "shrink-0 bg-foreground px-3 py-1.5 text-background")}>
                    {busy === "assign" ? <Loader2 className="size-4 animate-spin" /> : inr(c.rate)}
                  </button>
                </div>
              ))}
            </div>
          )}
        </>
      )}

      {/* 3. Courier booked */}
      {live && ship.awb && (
        <div className="space-y-1 text-sm">
          <p><b>{ship.courier}</b> · AWB <span className="font-mono font-semibold">{ship.awb}</span></p>
          {ship.freight ? <p className="text-muted">Courier charge {inr(ship.freight)} (from your Shiprocket wallet)</p> : null}
          {ship.pickupAt && <p className="text-muted">Pickup: {ship.pickupAt}</p>}
          {ship.etd && <p className="text-muted">Expected delivery: {ship.etd}</p>}
        </div>
      )}

      {/* Courier history: every scan with time and place, newest first */}
      {live && ship.awb && (ship.scans?.length ? (
        <div className="border-t border-border pt-3">
          <p className="mb-2 text-xs font-bold tracking-widest text-muted">TRACKING HISTORY</p>
          <ol className="relative space-y-3 pl-5 before:absolute before:top-1.5 before:bottom-1.5 before:left-[5px] before:w-px before:bg-border">
            {(allScans ? ship.scans : ship.scans.slice(0, 4)).map((x, k) => (
              <li key={`${x.at}-${k}`} className="relative text-sm">
                <span className={cn("absolute top-1.5 -left-5 size-[11px] rounded-full border-2 border-background", k === 0 ? "bg-emerald-500" : "bg-foreground/25")} />
                <p className={cn("leading-snug", k === 0 && "font-semibold")}>{x.act || x.st}</p>
                <p className="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-muted">{x.loc && <><MapPin className="size-3" />{x.loc} ·</>}{x.at}{x.st && x.act && x.st.toLowerCase() !== x.act.toLowerCase() ? <> · <span className="font-semibold">{x.st}</span></> : null}</p>
              </li>
            ))}
          </ol>
          {ship.scans.length > 4 && <button onClick={() => setAllScans(!allScans)} className="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-foreground"><ChevronDown className={cn("size-3.5 transition", allScans && "rotate-180")} />{allScans ? "Show less" : `Show all ${ship.scans.length} updates`}</button>}
        </div>
      ) : (
        <p className="border-t border-border pt-3 text-xs text-muted">Tracking history appears after the courier's first scan (pickup). Tap Refresh to check.</p>
      ))}

      {live && (
        <div className="flex flex-wrap gap-2 border-t border-border pt-3">
          {ship.awb && (ship.label
            ? <a href={ship.label} target="_blank" rel="noopener noreferrer" className={cn(pill, "border border-border")}><Printer className="size-4" /> Label</a>
            : <button disabled={!!busy} onClick={() => act("label")} className={cn(pill, "border border-border")}>{busy === "label" ? <Loader2 className="size-4 animate-spin" /> : <Printer className="size-4" />} Make label</button>)}
          {ship.awb && <a href={`https://shiprocket.co/tracking/${encodeURIComponent(ship.awb)}`} target="_blank" rel="noopener noreferrer" className={cn(pill, "border border-border")}><ExternalLink className="size-4" /> Track</a>}
          {ship.awb && <button disabled={!!busy} onClick={() => act("track")} className={cn(pill, "border border-border")}>{busy === "track" ? <Loader2 className="size-4 animate-spin" /> : <RefreshCw className="size-4" />} Refresh</button>}
          {/* Only before the courier has the parcel (no scans yet, order not shipped) */}
          {!ship.scans?.length && !["shipped", "out_for_delivery", "delivered"].includes(order.status) && !["DELIVERED", "IN TRANSIT", "OUT FOR DELIVERY", "PICKED UP", "SHIPPED", "UNDELIVERED"].includes(ship.status ?? "") && (
            <button disabled={!!busy} onClick={() => confirm("Cancel this shipment in Shiprocket? Your order here stays open, and you can push it again.") && act("cancel")} className={cn(pill, "text-red-600")}><XCircle className="size-4" /> Cancel in Shiprocket</button>
          )}
        </div>
      )}
    </div>
  );
}
