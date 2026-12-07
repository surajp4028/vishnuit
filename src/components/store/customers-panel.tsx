"use client";
import { useMemo, useState } from "react";
import Link from "next/link";
import { ChevronLeft, Eraser, Loader2, LogOut, Search, ShieldBan, ShieldCheck, Trash2, X } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, card } from "./ui";

type Customer = {
  id: number;
  uid: string;
  name: string;
  email: string | null;
  phone: string | null;
  status: string;
  session_ver: number;
  created_at: string;
  last_login: string | null;
  order_count: number;
  order_total: number;
};

type OrderDetail = {
  id: number;
  order_no: string;
  total: number;
  status: string;
  pay_status: string;
  pay_method: string | null;
  created_at: string;
  phone: string | null;
  email: string | null;
  name: string | null;
  address: string | null;
  ship_to: Record<string, unknown> | null;
  items: { id: number; name: string; price: number; qty: number; variant: string | null }[];
  status_log: { s?: string; at?: string; reason?: string; message?: string }[];
  shipping: number;
  discount: number;
  coupon_code: string | null;
  note: string | null;
  tracking: Record<string, unknown> | null;
  return_request: { at: string | null; reason: string | null; message: string | null } | null;
};

type Detail = {
  customer: Customer & { address?: unknown; company?: string | null };
  orders: OrderDetail[];
  returns: OrderDetail[];
  open_tokens: number;
};

const FILTERS = [
  { id: "all", label: "All" },
  { id: "active", label: "Active" },
  { id: "blocked", label: "Disabled" },
] as const;

const REASON: Record<string, string> = {
  size: "Size / fit issue",
  damaged: "Damaged / defective",
  wrong: "Wrong item",
  quality: "Quality not as expected",
  other: "Other",
};

function formatAddress(addr: unknown): string {
  if (!addr) return "";
  if (typeof addr === "string") {
    try {
      const j = JSON.parse(addr);
      return formatAddress(j);
    } catch {
      return addr.trim();
    }
  }
  if (typeof addr !== "object") return "";
  const a = addr as Record<string, unknown>;
  const billing = (a.billing && typeof a.billing === "object" ? a.billing : a) as Record<string, unknown>;
  return [
    billing.line1 || billing.address || billing.street,
    billing.landmark,
    billing.city,
    billing.state,
    billing.pincode || billing.zip,
  ].map((x) => String(x || "").trim()).filter(Boolean).join(", ");
}

export function CustomersPanel({
  initial,
  counts: initialCounts,
}: {
  initial: Customer[];
  counts: { all: number; active: number; blocked: number };
}) {
  const [rows, setRows] = useState(initial);
  const [counts, setCounts] = useState(initialCounts);
  const [status, setStatus] = useState<(typeof FILTERS)[number]["id"]>("all");
  const [q, setQ] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [detail, setDetail] = useState<Detail | null>(null);
  const [detailBusy, setDetailBusy] = useState(false);
  const [openOrderId, setOpenOrderId] = useState<number | null>(null);

  const list = useMemo(() => {
    const qq = q.trim().toLowerCase();
    return rows.filter((r) => {
      if (status !== "all" && r.status !== status) return false;
      if (!qq) return true;
      return [r.name, r.email, r.phone, r.uid].some((v) => String(v || "").toLowerCase().includes(qq));
    });
  }, [rows, status, q]);

  async function open(id: number) {
    setDetailBusy(true);
    setOpenOrderId(null);
    const r = await api<Detail>(`/api/store/customers/${id}`, "GET");
    setDetailBusy(false);
    if (r.ok && r.data?.customer) setDetail(r.data as Detail);
  }

  function close() {
    setDetail(null);
    setOpenOrderId(null);
  }

  async function act(id: number, action: string, label: string) {
    if (action === "delete" || action === "clear") {
      if (!confirm(action === "delete" ? "Delete this login for your store? Orders stay unlinked." : "Clear address/avatar/tokens/wishlist and wipe sessions?")) return;
    }
    setBusy(`${id}:${action}`);
    const r = await api("/api/store/customers", "POST", { id, action });
    setBusy(null);
    if (!r.ok) return alert(r.data?.error || `Could not ${label}`);
    if (action === "delete") {
      setRows((xs) => xs.filter((x) => x.id !== id));
      close();
      setCounts((c) => ({ ...c, all: Math.max(0, c.all - 1), active: Math.max(0, c.active - 1), blocked: Math.max(0, c.blocked - 1) }));
      return;
    }
    setRows((xs) =>
      xs.map((x) => {
        if (x.id !== id) return x;
        if (action === "disable") return { ...x, status: "blocked", session_ver: x.session_ver + 1 };
        if (action === "enable") return { ...x, status: "active" };
        if (action === "logout" || action === "clear") return { ...x, session_ver: x.session_ver + 1 };
        return x;
      }),
    );
    if (action === "disable") setCounts((c) => ({ ...c, active: Math.max(0, c.active - 1), blocked: c.blocked + 1 }));
    if (action === "enable") setCounts((c) => ({ ...c, blocked: Math.max(0, c.blocked - 1), active: c.active + 1 }));
    if (detail?.customer.id === id) await open(id);
  }

  const day = (v: string | null | undefined) => {
    if (!v) return "—";
    try { return new Date(v).toLocaleString("en-IN", { day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }); }
    catch { return v; }
  };

  const savedAddr = detail ? formatAddress(detail.customer.address) : "";
  const openOrder = detail?.orders.find((o) => o.id === openOrderId) || null;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-[220px] flex-1">
          <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search name, email, phone, UID" className="w-full rounded-xl border border-border bg-background py-2.5 pr-3 pl-10 text-sm outline-none focus:border-accent" />
        </div>
        <p className="rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-bold">{counts.all} accounts</p>
      </div>

      <div className="flex gap-2 overflow-x-auto pb-1">
        {FILTERS.map((f) => (
          <button key={f.id} type="button" onClick={() => setStatus(f.id)} className={cn("shrink-0 rounded-full border px-4 py-2 text-[13px] font-semibold", status === f.id ? "border-foreground bg-foreground text-background" : "border-border bg-card text-muted")}>
            {f.label} ({counts[f.id]})
          </button>
        ))}
      </div>

      {!list.length ? (
        <div className={cn(card, "p-10 text-center")}>
          <p className="font-semibold">No customer accounts yet</p>
          <p className="mt-1 text-sm text-muted">Shoppers who order while logged in show up here.</p>
        </div>
      ) : (
        <div className={cn(card, "overflow-hidden")}>
          <table className="w-full text-left text-sm">
            <thead className="border-b border-border bg-foreground/[.03] text-[11px] font-bold tracking-wider text-muted uppercase">
              <tr>
                <th className="px-4 py-3">Customer</th>
                <th className="hidden px-4 py-3 sm:table-cell">Phone</th>
                <th className="px-4 py-3">Orders</th>
                <th className="hidden px-4 py-3 md:table-cell">Last login</th>
                <th className="px-4 py-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {list.map((c) => (
                <tr key={c.id} className={cn("hover:bg-foreground/[.02]", detail?.customer.id === c.id && "bg-accent/5")}>
                  <td className="px-4 py-3">
                    <button type="button" onClick={() => open(c.id)} className="text-left font-semibold hover:underline" disabled={detailBusy}>
                      {c.name || "Customer"}
                    </button>
                    <p className="text-xs text-muted">{c.email || "—"}</p>
                  </td>
                  <td className="hidden px-4 py-3 text-muted sm:table-cell">{c.phone || "—"}</td>
                  <td className="px-4 py-3">
                    <span className="font-semibold">{c.order_count}</span>
                    {Number(c.order_total) > 0 && <span className="text-xs text-muted"> · ₹{Number(c.order_total).toLocaleString("en-IN")}</span>}
                  </td>
                  <td className="hidden px-4 py-3 text-xs text-muted md:table-cell">{day(c.last_login)}</td>
                  <td className="px-4 py-3">
                    <span className={cn("rounded-full px-2 py-0.5 text-[11px] font-bold", c.status === "active" ? "bg-emerald-500/10 text-emerald-700" : "bg-red-500/10 text-red-600")}>
                      {c.status === "active" ? "Active" : "Off"}
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {detail && (
        <div onClick={close} className="fixed inset-0 z-[80] flex justify-end bg-black/40 backdrop-blur-[2px] animate-[fadeIn_.2s_ease]">
          <aside onClick={(e) => e.stopPropagation()} className="flex h-full w-full animate-[slideInRight_.32s_cubic-bezier(.2,.8,.2,1)] flex-col bg-background shadow-[-30px_0_80px_-20px_rgba(0,0,0,.35)] sm:max-w-xl sm:border-l sm:border-border">
            <header className="flex items-center gap-3 border-b border-border px-4 py-3">
              {openOrder ? (
                <button type="button" onClick={() => setOpenOrderId(null)} aria-label="Back" className="grid size-10 place-items-center rounded-full hover:bg-foreground/5">
                  <ChevronLeft className="size-5" />
                </button>
              ) : (
                <button type="button" onClick={close} aria-label="Close" className="grid size-10 place-items-center rounded-full hover:bg-foreground/5">
                  <X className="size-5" />
                </button>
              )}
              <div className="min-w-0 flex-1">
                {openOrder ? (
                  <>
                    <h2 className="font-display text-lg font-bold">Order #{openOrder.order_no}</h2>
                    <p className="text-xs text-muted">{day(openOrder.created_at)}</p>
                  </>
                ) : (
                  <>
                    <p className="text-[11px] font-bold tracking-widest text-muted">ACCOUNT · {detail.customer.uid}</p>
                    <h2 className="truncate font-display text-lg font-bold">{detail.customer.name || "Customer"}</h2>
                  </>
                )}
              </div>
              {!openOrder && (
                <span className={cn("rounded-full px-2.5 py-1 text-[11px] font-bold", detail.customer.status === "active" ? "bg-emerald-500/10 text-emerald-700" : "bg-red-500/10 text-red-600")}>
                  {detail.customer.status === "active" ? "Active" : "Disabled"}
                </span>
              )}
            </header>

            <div className="flex-1 space-y-5 overflow-y-auto px-4 py-5 sm:px-6">
              {!openOrder ? (
                <>
                  <div className={cn(card, "space-y-2 p-4")}>
                    <p className="text-xs font-bold tracking-widest text-muted">PROFILE</p>
                    <p className="text-sm"><span className="text-muted">Email</span> · {detail.customer.email || "—"}</p>
                    <p className="text-sm"><span className="text-muted">Phone</span> · {detail.customer.phone || "—"}</p>
                    {detail.customer.company ? <p className="text-sm"><span className="text-muted">Company</span> · {detail.customer.company}</p> : null}
                    <p className="text-xs text-muted">Joined {day(detail.customer.created_at)} · Last login {day(detail.customer.last_login)}</p>
                    <p className="text-xs text-muted">Session v{detail.customer.session_ver} · Open OTP tokens: {detail.open_tokens}</p>
                  </div>

                  <div className={cn(card, "p-4")}>
                    <p className="text-xs font-bold tracking-widest text-muted">SAVED ADDRESS</p>
                    <p className="mt-2 text-sm whitespace-pre-line">{savedAddr || "No saved address on the account."}</p>
                  </div>

                  <div className="flex flex-wrap gap-2">
                    <button type="button" disabled={!!busy} onClick={() => act(detail.customer.id, "logout", "force logout")} className="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-xs font-bold">{busy === `${detail.customer.id}:logout` ? <Loader2 className="size-3.5 animate-spin" /> : <LogOut className="size-3.5" />} Force logout</button>
                    {detail.customer.status === "active" ? (
                      <button type="button" disabled={!!busy} onClick={() => act(detail.customer.id, "disable", "disable")} className="inline-flex items-center gap-1.5 rounded-full border border-amber-500/40 px-4 py-2 text-xs font-bold text-amber-700">{busy === `${detail.customer.id}:disable` ? <Loader2 className="size-3.5 animate-spin" /> : <ShieldBan className="size-3.5" />} Disable login</button>
                    ) : (
                      <button type="button" disabled={!!busy} onClick={() => act(detail.customer.id, "enable", "enable")} className="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/40 px-4 py-2 text-xs font-bold text-emerald-700">{busy === `${detail.customer.id}:enable` ? <Loader2 className="size-3.5 animate-spin" /> : <ShieldCheck className="size-3.5" />} Enable login</button>
                    )}
                    <button type="button" disabled={!!busy} onClick={() => act(detail.customer.id, "clear", "clear")} className="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-xs font-bold">{busy === `${detail.customer.id}:clear` ? <Loader2 className="size-3.5 animate-spin" /> : <Eraser className="size-3.5" />} Clear data</button>
                    <button type="button" disabled={!!busy} onClick={() => act(detail.customer.id, "delete", "delete")} className="inline-flex items-center gap-1.5 rounded-full border border-red-500/30 px-4 py-2 text-xs font-bold text-red-500">{busy === `${detail.customer.id}:delete` ? <Loader2 className="size-3.5 animate-spin" /> : <Trash2 className="size-3.5" />} Delete</button>
                  </div>

                  {detail.returns.length > 0 && (
                    <div>
                      <p className="mb-2 text-xs font-bold tracking-widest text-muted">RETURNS ({detail.returns.length})</p>
                      <ul className="space-y-2">
                        {detail.returns.map((o) => (
                          <li key={`ret-${o.id}`}>
                            <button type="button" onClick={() => setOpenOrderId(o.id)} className="w-full rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-3.5 py-3 text-left">
                              <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span className="font-semibold">{o.order_no}</span>
                                <span className="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-bold capitalize text-amber-800">{o.status.replace(/_/g, " ")}</span>
                              </div>
                              {o.return_request?.reason && (
                                <p className="mt-1 text-xs text-amber-950">{REASON[o.return_request.reason] || o.return_request.reason}</p>
                              )}
                              {o.return_request?.message && (
                                <p className="mt-0.5 text-xs text-amber-900/80">{o.return_request.message}</p>
                              )}
                            </button>
                          </li>
                        ))}
                      </ul>
                    </div>
                  )}

                  <div>
                    <p className="mb-2 text-xs font-bold tracking-widest text-muted">ORDERS ({detail.orders.length})</p>
                    {!detail.orders.length ? (
                      <p className="text-sm text-muted">No orders for this store.</p>
                    ) : (
                      <ul className="divide-y divide-border overflow-hidden rounded-2xl border border-border">
                        {detail.orders.map((o) => (
                          <li key={o.id}>
                            <button type="button" onClick={() => setOpenOrderId(o.id)} className="flex w-full flex-wrap items-center justify-between gap-2 bg-background px-3.5 py-2.5 text-left text-sm hover:bg-foreground/[.03]">
                              <span className="font-semibold">{o.order_no}</span>
                              <span className="text-muted">{day(o.created_at)}</span>
                              <span className="font-bold">₹{Number(o.total).toLocaleString("en-IN")}</span>
                              <span className="rounded-full bg-foreground/5 px-2 py-0.5 text-[11px] font-bold capitalize">{o.status.replace(/_/g, " ")} · {o.pay_status}</span>
                            </button>
                          </li>
                        ))}
                      </ul>
                    )}
                  </div>
                </>
              ) : (
                <>
                  <div className={cn(card, "p-4")}>
                    <p className="font-semibold">{openOrder.name || detail.customer.name || "Customer"}</p>
                    <p className="mt-1 text-sm text-muted whitespace-pre-line">{openOrder.address || savedAddr || "—"}</p>
                    <p className="mt-2 text-sm text-muted">{openOrder.phone || detail.customer.phone || "—"} · {openOrder.email || detail.customer.email || "—"}</p>
                    <div className="mt-3 flex flex-wrap gap-2">
                      <Link href={`/seller/orders?focus=${openOrder.id}`} className="rounded-full border border-border px-4 py-2 text-xs font-bold">Open in Orders</Link>
                      <span className="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold capitalize">{openOrder.status.replace(/_/g, " ")}</span>
                      <span className="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold capitalize">{openOrder.pay_status}{openOrder.pay_method ? ` · ${openOrder.pay_method}` : ""}</span>
                    </div>
                  </div>

                  <div className={cn(card, "divide-y divide-border")}>
                    {openOrder.items.map((i, k) => (
                      <div key={k} className="flex justify-between gap-3 px-4 py-3 text-sm">
                        <span>{i.name}{i.variant ? <span className="text-muted"> · {i.variant}</span> : null} × {i.qty}</span>
                        <b>₹{(i.price * i.qty).toLocaleString("en-IN")}</b>
                      </div>
                    ))}
                    {openOrder.discount > 0 && (
                      <div className="flex justify-between px-4 py-2.5 text-sm font-semibold text-emerald-600">
                        <span>Coupon {openOrder.coupon_code || ""}</span>
                        <span>− ₹{openOrder.discount.toLocaleString("en-IN")}</span>
                      </div>
                    )}
                    {openOrder.shipping > 0 && (
                      <div className="flex justify-between px-4 py-2.5 text-sm text-muted">
                        <span>Shipping</span>
                        <span>₹{openOrder.shipping.toLocaleString("en-IN")}</span>
                      </div>
                    )}
                    <div className="flex justify-between px-4 py-3 font-display font-bold">
                      <span>Total</span>
                      <span>₹{openOrder.total.toLocaleString("en-IN")}</span>
                    </div>
                  </div>

                  {openOrder.return_request && (
                    <div className="rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-4 py-3.5">
                      <p className="text-sm font-bold text-amber-900">Return request</p>
                      {openOrder.return_request.reason && (
                        <p className="mt-1 text-sm text-amber-950">{REASON[openOrder.return_request.reason] || openOrder.return_request.reason}</p>
                      )}
                      {openOrder.return_request.message && (
                        <p className="mt-1 text-sm text-amber-900/80 whitespace-pre-wrap">{openOrder.return_request.message}</p>
                      )}
                      {openOrder.return_request.at && <p className="mt-2 text-[11px] text-amber-900/55">{day(openOrder.return_request.at)}</p>}
                    </div>
                  )}

                  {openOrder.note && (
                    <div className={cn(card, "p-4")}>
                      <p className="text-xs font-bold tracking-widest text-muted">NOTE</p>
                      <p className="mt-2 text-sm whitespace-pre-wrap">{openOrder.note}</p>
                    </div>
                  )}

                  {!!openOrder.status_log?.length && (
                    <div className={cn(card, "p-4")}>
                      <p className="mb-2 text-xs font-bold tracking-widest text-muted">STATUS LOG</p>
                      <ol className="space-y-1.5 text-sm">
                        {openOrder.status_log.map((l, i) => (
                          <li key={i} className="flex justify-between gap-3">
                            <span className="font-semibold capitalize">{String(l.s || "").replace(/_/g, " ")}</span>
                            <span className="text-xs text-muted">{day(l.at)}</span>
                          </li>
                        ))}
                      </ol>
                    </div>
                  )}
                </>
              )}
            </div>
          </aside>
        </div>
      )}
    </div>
  );
}
