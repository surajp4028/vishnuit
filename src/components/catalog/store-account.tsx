"use client";
import { useEffect, useMemo, useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import {
  Camera, FileText, Heart, KeyRound, LayoutDashboard, Loader2,
  MapPin, Package, ShoppingBag, Truck, UserRound,
} from "lucide-react";
import { ORDER_COLOR, ORDER_FLOW, ORDER_LABEL, PAY_LABEL } from "@/lib/order-status";
import { GST_STATES } from "@/lib/gst-states";
import { reasonLabel } from "@/lib/returns";
import { cn } from "@/lib/utils";
import { field } from "@/components/account/auth-forms";
import { AccountWishlist } from "./account-wishlist";
import { PublicTrack } from "./public-track";
import { ReturnRequest } from "./return-request";
import { StoreLogout } from "./store-logout";

/** Browser-safe user shape (mirrors publicUser — do not import server users.ts here). */
type UserAddress = { line1?: string; landmark?: string; city?: string; state?: string; pincode?: string };
type PublicUser = {
  uid: string; name: string; email: string | null; phone: string | null; company: string | null;
  address: UserAddress;
  addresses?: { billing: UserAddress; shipping: UserAddress };
  avatar: string | null; hasPassword: boolean; google: boolean;
};
type WishProduct = { id: number; slug: string; name: string; [k: string]: unknown };

export type StoreAccountOrder = {
  no: string; subtotal: number; status: string; pay: string; method: string; at: string;
  items: { name: string; variant: string | null; qty: number; price: number }[];
  log: { s: string; at: string; reason?: string; message?: string }[];
  tracking: { courier: string; number: string; url: string } | null;
  courier: { status: string; etd: string; rto: boolean } | null;
  returnGate: { ok: true; left: number } | { ok: false; why: string };
  returnReq: { reason: string; message: string; at: string } | null;
  invoice: string;
};

type Tab = "dashboard" | "orders" | "view-order" | "track" | "wishlist" | "addresses" | "details";

const NAV: { id: Tab; label: string; icon: typeof LayoutDashboard }[] = [
  { id: "dashboard", label: "Dashboard", icon: LayoutDashboard },
  { id: "orders", label: "Orders", icon: ShoppingBag },
  { id: "track", label: "Track order", icon: Truck },
  { id: "wishlist", label: "Wishlist", icon: Heart },
  { id: "addresses", label: "Addresses", icon: MapPin },
  { id: "details", label: "Account details", icon: UserRound },
];

const rupee = (n: number) => new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);
const day = (v: string) => new Date(v).toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" });
const dayShort = (v: string) => new Date(v).toLocaleDateString("en-IN", { day: "2-digit", month: "short" });
const nice = (v: string) => v.toLowerCase().replace(/\b\w/g, (c) => c.toUpperCase());
const fmtAddr = (a?: UserAddress) => {
  if (!a?.line1 && !a?.city) return null;
  return [a.line1, a.landmark, [a.city, a.pincode].filter(Boolean).join(" — "), a.state && (GST_STATES.find(([c]) => c === a.state)?.[1] || a.state)].filter(Boolean).join("\n");
};

function parseTabState(rawTab?: string | null, order?: string | null, edit?: string | null): { tab: Tab; order: string | null; edit: "billing" | "shipping" | null } {
  const raw = rawTab || "dashboard";
  let tab: Tab = "dashboard";
  if (raw === "returns") tab = "orders";
  else if (raw === "profile" || raw === "password") tab = "details";
  else if (raw === "view-order" || NAV.some((n) => n.id === raw)) tab = raw as Tab;
  if (order && (tab === "orders" || tab === "view-order" || !NAV.some((n) => n.id === tab))) tab = "view-order";
  if (!NAV.some((n) => n.id === tab) && tab !== "view-order") tab = "dashboard";
  const ed = edit === "billing" || edit === "shipping" ? edit : null;
  return { tab, order: order || null, edit: ed };
}

function readQuery() {
  if (typeof window === "undefined") return parseTabState();
  const q = new URLSearchParams(window.location.search);
  return parseTabState(q.get("tab"), q.get("order"), q.get("edit"));
}

/** WooCommerce-style My Account — sidebar + one panel; URLs via ?tab=. */
export function StoreAccount({
  base, handle, storeName, user: initialUser, orders, wishlist, returnPolicyDays, sellerHref,
  initialTab, initialOrder, initialEdit,
}: {
  base: string;
  handle: string;
  storeName: string;
  user: PublicUser;
  orders: StoreAccountOrder[];
  wishlist: WishProduct[];
  returnPolicyDays: number;
  sellerHref: string | null;
  initialTab?: string | null;
  initialOrder?: string | null;
  initialEdit?: string | null;
}) {
  const router = useRouter();
  const boot = parseTabState(initialTab, initialOrder, initialEdit);
  const [tab, setTab] = useState<Tab>(boot.tab);
  const [orderNo, setOrderNo] = useState<string | null>(boot.order);
  const [editAddr, setEditAddr] = useState<"billing" | "shipping" | null>(boot.edit);
  const [user, setUser] = useState(initialUser);
  const [wish, setWish] = useState(wishlist);
  useEffect(() => {
    const { tab: t, order, edit } = readQuery();
    setTab(t);
    setOrderNo(order);
    setEditAddr(edit);
  }, []);
  useEffect(() => { setWish(wishlist); }, [wishlist]);
  useEffect(() => { setUser(initialUser); }, [initialUser]);
  useEffect(() => {
    const sync = (e: Event) => {
      const d = (e as CustomEvent<{ productId?: number; on?: boolean }>).detail;
      if (d?.productId == null || d.on !== false) return;
      setWish((xs) => xs.filter((p) => p.id !== d.productId));
    };
    window.addEventListener("vit-wishlist", sync as EventListener);
    return () => window.removeEventListener("vit-wishlist", sync as EventListener);
  }, []);

  function go(id: Tab, opts?: { order?: string | null; edit?: "billing" | "shipping" | null }) {
    const nextOrder = opts && "order" in opts ? opts.order ?? null : id === "view-order" ? orderNo : null;
    const nextEdit = opts && "edit" in opts ? opts.edit ?? null : id === "addresses" ? editAddr : null;
    setTab(id);
    setOrderNo(nextOrder);
    setEditAddr(nextEdit);
    const q = new URLSearchParams();
    q.set("tab", id === "view-order" ? "view-order" : id);
    if (nextOrder) q.set("order", nextOrder);
    if (id === "addresses" && nextEdit) q.set("edit", nextEdit);
    window.history.replaceState(null, "", `${base}/account?${q}`);
  }

  const viewOrder = useMemo(() => (orderNo ? orders.find((o) => o.no === orderNo) ?? null : null), [orders, orderNo]);
  const first = (user.name || "there").split(" ")[0];
  const activeLabel = tab === "view-order" ? `Order #${orderNo || ""}` : (NAV.find((n) => n.id === tab)?.label || "Dashboard");

  return (
    <section className="account-page relative mx-auto max-w-6xl px-3 pt-6 pb-20 sm:px-6 sm:pt-10">
      <div className="pointer-events-none absolute inset-x-0 top-0 -z-10 h-64 bg-[radial-gradient(ellipse_at_20%_0%,rgba(10,15,31,.06),transparent_55%)]" />

      {/* Mobile nav */}
      <div className="account-mobile-nav mt-1 lg:hidden">
        <label className="block">
          <span className="sr-only">Account section</span>
          <select
            value={tab === "view-order" ? "orders" : tab}
            onChange={(e) => go(e.target.value as Tab, { order: null })}
            className="w-full appearance-none rounded-2xl border border-border bg-card px-4 py-3.5 text-sm font-semibold shadow-[0_1px_0_rgba(10,15,31,.04)] outline-none"
          >
            {NAV.map((n) => <option key={n.id} value={n.id}>{n.label}</option>)}
          </select>
        </label>
      </div>

      <div className="account-layout mt-6 grid gap-7 lg:grid-cols-[220px_1fr] lg:gap-10">
        <aside className="account-aside hidden lg:block">
          <div className="sticky top-24 overflow-hidden rounded-[1.75rem] border border-border/80 bg-card shadow-[0_24px_50px_-42px_rgba(10,15,31,.4)]">
            <div className="border-b border-border/80 bg-foreground/[.015] px-4 py-4">
              <p className="text-[10px] font-bold tracking-[0.2em] text-muted">MY ACCOUNT</p>
              <p className="mt-1 truncate text-sm font-semibold">{user.name || "Shopper"}</p>
            </div>
            <nav className="space-y-0.5 p-2.5">
              {NAV.map((n) => {
                const Icon = n.icon;
                const on = tab === n.id || (n.id === "orders" && tab === "view-order");
                return (
                  <button key={n.id} type="button" onClick={() => go(n.id, { order: null, edit: null })} className={cn("account-nav-btn relative flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-[13.5px] font-semibold transition duration-200", on ? "account-nav-on bg-foreground/[.06] text-foreground" : "text-muted hover:bg-foreground/[.035] hover:text-foreground")}>
                    {on && <span className="absolute inset-y-1.5 left-0 w-[3px] rounded-full bg-foreground" />}
                    <Icon className="size-4 shrink-0" />{n.label}
                  </button>
                );
              })}
              <div className="my-2 border-t border-border/80" />
              <div className="px-0.5 py-0.5 [&_button]:w-full [&_button]:justify-start [&_button]:rounded-xl [&_button]:border-0 [&_button]:px-3 [&_button]:py-2.5 [&_button]:text-[13.5px] [&_button]:font-semibold [&_button]:text-red-500/90 hover:[&_button]:bg-red-500/[.06]">
                <StoreLogout base={base} />
              </div>
            </nav>
          </div>
        </aside>

        <div className="account-main min-w-0">
          <div key={`${tab}-${orderNo}-${editAddr}`} className="animate-[accountIn_.28s_ease-out]">
            {tab === "dashboard" && (
              <div className="space-y-6">
                <div className="rounded-[1.75rem] border border-border/80 bg-card p-6 shadow-[0_1px_0_rgba(10,15,31,.04)] sm:p-8">
                  <p className="text-[10px] font-bold tracking-[0.22em] text-muted">DASHBOARD</p>
                  <h1 className="mt-2 font-display text-[1.85rem] leading-tight font-extrabold tracking-tight sm:text-[2.1rem]">
                    Hello {first}{" "}
                    <span className="text-base font-semibold text-muted sm:text-lg">
                      (not {first}?{" "}
                      <span className="inline-block align-baseline">
                        <StoreLogout base={base} label="Log out" className="!inline border-0 bg-transparent p-0 text-[inherit] font-semibold text-foreground underline underline-offset-4 shadow-none" />
                      </span>
                      )
                    </span>
                  </h1>
                  <p className="mt-3 max-w-2xl text-sm leading-relaxed text-muted">
                    From your account dashboard you can view your{" "}
                    <button type="button" className="font-semibold text-foreground underline-offset-4 hover:underline" onClick={() => go("orders")}>recent orders</button>,
                    manage your{" "}
                    <button type="button" className="font-semibold text-foreground underline-offset-4 hover:underline" onClick={() => go("addresses")}>shipping and billing addresses</button>,
                    and{" "}
                    <button type="button" className="font-semibold text-foreground underline-offset-4 hover:underline" onClick={() => go("details")}>edit your password and account details</button>.
                  </p>
                  {sellerHref && <a href={sellerHref} className="mt-5 inline-flex rounded-pill border border-[#d4a017]/35 bg-[#d4a017]/[0.12] px-4 py-2.5 text-xs font-bold text-[#8a6a0c]">Seller dashboard</a>}
                </div>
                {orders[0] && (
                  <div>
                    <div className="mb-3 flex items-end justify-between gap-3">
                      <p className="text-[10px] font-bold tracking-[0.2em] text-muted">RECENT ORDERS</p>
                      <button type="button" onClick={() => go("orders")} className="text-xs font-bold text-muted hover:text-foreground">View all</button>
                    </div>
                    <OrdersTable orders={orders.slice(0, 5)} onView={(no) => go("view-order", { order: no })} />
                  </div>
                )}
              </div>
            )}

            {tab === "orders" && (
              <div className="space-y-4">
                <h1 className="font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Orders</h1>
                {orders.length === 0 ? (
                  <Empty icon={Package} title="No orders yet" text={`When you order from ${storeName}, it shows up here.`} href={`${base}/shop`} cta="Start shopping" />
                ) : (
                  <OrdersTable orders={orders} onView={(no) => go("view-order", { order: no })} />
                )}
              </div>
            )}

            {tab === "view-order" && (
              <div className="space-y-4">
                <button type="button" onClick={() => go("orders", { order: null })} className="text-xs font-bold text-muted hover:text-foreground">← Back to orders</button>
                {!viewOrder ? (
                  <Empty icon={Package} title="Order not found" text="That order isn’t on this account." />
                ) : (
                  <OrderView o={viewOrder} handle={handle} returnPolicyDays={returnPolicyDays} />
                )}
              </div>
            )}

            {tab === "track" && (
              <PublicTrack
                handle={handle}
                embedded
                defaultOrderNo={orders[0]?.no || ""}
                defaultPhone={user.phone || ""}
                defaultEmail={user.email || ""}
              />
            )}

            {tab === "wishlist" && (
              <AccountWishlist base={base} handle={handle} initial={wish as never} />
            )}

            {tab === "addresses" && (
              <div className="space-y-4">
                <h1 className="font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Addresses</h1>
                {editAddr ? (
                  <AddressEdit
                    kind={editAddr}
                    user={user}
                    onCancel={() => go("addresses", { edit: null })}
                    onSaved={(u) => { setUser(u); go("addresses", { edit: null }); }}
                  />
                ) : (
                  <div className="grid gap-4 md:grid-cols-2">
                    {(["billing", "shipping"] as const).map((kind) => {
                      const a = user.addresses?.[kind] ?? {};
                      const text = fmtAddr(a);
                      return (
                        <div key={kind} className="rounded-[1.75rem] border border-border/80 bg-card p-5 shadow-[0_1px_0_rgba(10,15,31,.04)] sm:p-6">
                          <div className="flex items-start justify-between gap-3">
                            <p className="text-[10px] font-bold tracking-[0.18em] text-muted">{kind === "billing" ? "BILLING ADDRESS" : "SHIPPING ADDRESS"}</p>
                            <button type="button" onClick={() => go("addresses", { edit: kind })} className="text-xs font-bold underline-offset-4 hover:underline">Edit</button>
                          </div>
                          {text ? <p className="mt-3 whitespace-pre-line text-sm leading-relaxed">{text}</p> : <p className="mt-3 text-sm text-muted">You have not set up this address yet.</p>}
                        </div>
                      );
                    })}
                  </div>
                )}
              </div>
            )}

            {tab === "details" && (
              <div className="space-y-4">
                <h1 className="font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Account details</h1>
                <AccountDetails user={user} onSaved={setUser} onRefresh={() => router.refresh()} />
              </div>
            )}
          </div>
          <p className="mt-8 text-[11px] text-muted lg:hidden">{activeLabel}</p>
        </div>
      </div>
    </section>
  );
}

function OrdersTable({ orders, onView }: { orders: StoreAccountOrder[]; onView: (no: string) => void }) {
  return (
    <div className="overflow-hidden rounded-[1.75rem] border border-border/80 bg-card shadow-[0_1px_0_rgba(10,15,31,.04)]">
      <div className="overflow-x-auto">
        <table className="w-full min-w-[640px] text-left text-sm">
          <thead>
            <tr className="border-b border-border/80 bg-foreground/[.02] text-[10px] font-bold tracking-[0.14em] text-muted">
              <th className="px-4 py-3.5 sm:px-5">ORDER</th>
              <th className="px-4 py-3.5">DATE</th>
              <th className="px-4 py-3.5">STATUS</th>
              <th className="px-4 py-3.5">TOTAL</th>
              <th className="px-4 py-3.5 text-right sm:px-5">ACTIONS</th>
            </tr>
          </thead>
          <tbody>
            {orders.map((o) => {
              const qty = o.items.reduce((n, i) => n + i.qty, 0);
              return (
                <tr key={o.no} className="border-b border-border/60 last:border-0">
                  <td className="px-4 py-4 font-semibold sm:px-5">
                    <button type="button" onClick={() => onView(o.no)} className="underline-offset-4 hover:underline">#{o.no}</button>
                  </td>
                  <td className="px-4 py-4 text-muted">{day(o.at)}</td>
                  <td className="px-4 py-4"><span className={cn("inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-bold", ORDER_COLOR[o.status] || "bg-foreground/10")}>{ORDER_LABEL[o.status] || o.status}</span></td>
                  <td className="px-4 py-4 font-semibold">{rupee(o.subtotal)} <span className="font-normal text-muted">for {qty} item{qty === 1 ? "" : "s"}</span></td>
                  <td className="px-4 py-4 text-right sm:px-5">
                    <div className="flex flex-wrap justify-end gap-1.5">
                      <button type="button" onClick={() => onView(o.no)} className="rounded-pill border border-border px-3 py-1.5 text-[11px] font-bold">View</button>
                      <a href={o.invoice} target="_blank" rel="noopener noreferrer" className="rounded-pill border border-border px-3 py-1.5 text-[11px] font-bold">Invoice</a>
                      {o.returnGate.ok && <button type="button" onClick={() => onView(o.no)} className="rounded-pill border border-border px-3 py-1.5 text-[11px] font-bold">Return</button>}
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </div>
  );
}

function OrderView({ o, handle, returnPolicyDays }: { o: StoreAccountOrder; handle: string; returnPolicyDays: number }) {
  const statusLabel = ORDER_LABEL[o.status] || nice(o.status);
  const statusColor = ORDER_COLOR[o.status] || "bg-foreground/10 text-foreground";
  const curIdx = ORDER_FLOW.indexOf(o.status as (typeof ORDER_FLOW)[number]);
  const showTimeline = curIdx >= 0 && !["cancelled", "returned", "return_requested"].includes(o.status);
  const stamps = Object.fromEntries(o.log.map((l) => [l.s, l.at]));
  return (
    <article className="rounded-[1.75rem] border border-border/80 bg-card p-5 shadow-[0_1px_0_rgba(10,15,31,.04)] sm:p-7">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-[10px] font-bold tracking-[0.18em] text-muted">ORDER DETAILS</p>
          <h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight">#{o.no}</h2>
          <p className="mt-1 text-sm text-muted">Placed {day(o.at)} · {PAY_LABEL[o.pay] || o.pay} · {o.method.toUpperCase()}</p>
        </div>
        <span className={cn("inline-flex rounded-full px-3 py-1.5 text-xs font-bold", statusColor)}>{statusLabel}</span>
      </div>

      {showTimeline && (
        <ol className="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
          {(["new", "confirmed", "shipped", "delivered"] as const).map((st) => {
            const done = ORDER_FLOW.indexOf(st) <= curIdx;
            const t = stamps[st];
            return (
              <li key={st} className="rounded-2xl border border-border/70 bg-foreground/[.015] px-3 py-3 text-center">
                <span className={cn("mx-auto mb-2 block size-2.5 rounded-full", done ? "bg-emerald-500" : "bg-border")} />
                <span className={cn("block text-[11px] font-bold", !done && "text-muted")}>{ORDER_LABEL[st]}</span>
                {done && t && <span className="text-[10px] text-muted">{dayShort(t)}</span>}
              </li>
            );
          })}
        </ol>
      )}

      <div className="mt-6 space-y-2 border-t border-border/70 pt-5">
        {o.items.map((i, idx) => (
          <div key={idx} className="flex items-start justify-between gap-3 text-sm">
            <p>{i.name}{i.variant ? ` (${i.variant})` : ""} × {i.qty}</p>
            <p className="shrink-0 font-semibold">{rupee(i.price * i.qty)}</p>
          </div>
        ))}
        <div className="flex justify-between border-t border-border/60 pt-3 font-display text-lg font-extrabold">
          <span>Total</span><span>{rupee(o.subtotal)}</span>
        </div>
      </div>

      {o.tracking?.number && (
        <div className="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border/80 bg-foreground/[.02] px-4 py-3.5">
          <div>
            <p className="font-semibold">{o.tracking.courier || "Courier"}</p>
            <p className="text-xs text-muted">AWB <span className="font-mono font-semibold text-foreground select-all">{o.tracking.number}</span></p>
            {o.courier?.etd && <p className="mt-1 text-xs text-muted">Expected {day(o.courier.etd)}</p>}
          </div>
          {o.tracking.url && <a href={o.tracking.url} target="_blank" rel="noopener noreferrer" className="rounded-pill bg-foreground px-4 py-2 text-xs font-bold text-background">Track</a>}
        </div>
      )}

      <div className="mt-5 flex flex-wrap gap-2">
        <a href={o.invoice} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1.5 rounded-pill border border-border px-4 py-2 text-xs font-bold"><FileText className="size-3.5" /> Invoice</a>
      </div>

      {o.returnReq && (
        <div className="mt-5 rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-4 py-3.5">
          <p className="text-sm font-semibold text-amber-900">Return requested</p>
          <p className="mt-1 text-xs text-amber-900/80">{reasonLabel(o.returnReq.reason)}{o.returnReq.message ? ` · ${o.returnReq.message}` : ""}</p>
        </div>
      )}
      {o.returnGate.ok && !o.returnReq && (
        <div className="mt-5">
          <ReturnRequest handle={handle} orderNo={o.no} daysLeft={o.returnGate.left} policyDays={returnPolicyDays} />
        </div>
      )}
    </article>
  );
}

function Empty({ icon: Icon, title, text, href, cta }: { icon: typeof Package; title: string; text: string; href?: string; cta?: string }) {
  return (
    <div className="rounded-[1.75rem] border border-dashed border-border/90 bg-foreground/[.015] px-8 py-14 text-center">
      <span className="mx-auto grid size-14 place-items-center rounded-full border border-border bg-card shadow-[0_8px_24px_-18px_rgba(10,15,31,.45)]">
        <Icon className="size-6 text-muted" />
      </span>
      <p className="mt-5 font-display text-xl font-extrabold tracking-tight">{title}</p>
      <p className="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-muted">{text}</p>
      {href && cta && <Link href={href} className="mt-6 inline-block rounded-pill bg-foreground px-6 py-2.5 text-sm font-bold text-background transition hover:opacity-90">{cta}</Link>}
    </div>
  );
}

function AddressEdit({ kind, user, onCancel, onSaved }: { kind: "billing" | "shipping"; user: PublicUser; onCancel: () => void; onSaved: (u: PublicUser) => void }) {
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const a = user.addresses?.[kind] ?? {};
  async function save(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setBusy(true); setMsg(null);
    const fd = new FormData(e.currentTarget);
    const body = {
      name: user.name,
      company: user.company,
      kind,
      line1: String(fd.get("line1") ?? ""),
      landmark: String(fd.get("landmark") ?? ""),
      city: String(fd.get("city") ?? ""),
      state: String(fd.get("state") ?? ""),
      pincode: String(fd.get("pincode") ?? ""),
    };
    const r = await fetch("/api/account/profile", { method: "PATCH", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
    const j = await r.json().catch(() => ({}));
    setBusy(false);
    if (r.ok) { onSaved(j.user); }
    else setMsg({ ok: false, t: j.error || "Could not save address." });
  }
  return (
    <form onSubmit={save} className="max-w-xl space-y-4 rounded-[1.75rem] border border-border/80 bg-card p-5 shadow-[0_1px_0_rgba(10,15,31,.04)] sm:p-7">
      <div className="flex items-center justify-between gap-3">
        <p className="font-display text-lg font-bold tracking-tight">{kind === "billing" ? "Billing address" : "Shipping address"}</p>
        <button type="button" onClick={onCancel} className="text-xs font-bold text-muted hover:text-foreground">Cancel</button>
      </div>
      <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">Address line</span><input name="line1" defaultValue={a.line1 ?? ""} required className={field} placeholder="House / street" /></label>
      <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">Landmark (optional)</span><input name="landmark" defaultValue={a.landmark ?? ""} className={field} /></label>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">City</span><input name="city" defaultValue={a.city ?? ""} required className={field} /></label>
        <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">PIN code</span><input name="pincode" defaultValue={a.pincode ?? ""} required inputMode="numeric" pattern="\d{6}" maxLength={6} className={field} /></label>
      </div>
      <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">State</span>
        <select name="state" defaultValue={a.state ?? ""} required className={cn(field, "appearance-none")}>
          <option value="" disabled>Select state</option>
          {GST_STATES.map(([code, name]) => <option key={code} value={code}>{name}</option>)}
        </select>
      </label>
      {msg && <p className={cn("text-sm font-medium", msg.ok ? "text-emerald-600" : "text-red-500")}>{msg.t}</p>}
      <button disabled={busy} className="w-full rounded-pill bg-foreground py-3 text-sm font-bold text-background disabled:opacity-60">{busy ? "Saving…" : "Save address"}</button>
    </form>
  );
}

function AccountDetails({ user, onSaved, onRefresh }: { user: PublicUser; onSaved: (u: PublicUser) => void; onRefresh: () => void }) {
  const fileRef = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState<"" | "photo" | "info" | "pw">("");
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const initials = (user.name || "U").split(/\s+/).map((w) => w[0]).slice(0, 2).join("").toUpperCase();

  async function upload(f: File) {
    setBusy("photo"); setMsg(null);
    const fd = new FormData(); fd.append("file", f);
    const r = await fetch("/api/account/avatar", { method: "POST", body: fd });
    const j = await r.json().catch(() => ({}));
    setBusy("");
    if (r.ok) { onSaved({ ...user, avatar: j.avatar }); setMsg({ ok: true, t: "Photo updated." }); onRefresh(); }
    else setMsg({ ok: false, t: j.error || "Upload failed." });
  }
  async function saveInfo(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setBusy("info"); setMsg(null);
    const r = await fetch("/api/account/profile", { method: "PATCH", headers: { "Content-Type": "application/json" }, body: JSON.stringify(Object.fromEntries(new FormData(e.currentTarget))) });
    const j = await r.json().catch(() => ({}));
    setBusy("");
    if (r.ok) { onSaved(j.user); setMsg({ ok: true, t: "Account details saved." }); }
    else setMsg({ ok: false, t: j.error || "Could not save." });
  }
  async function savePw(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setBusy("pw"); setMsg(null);
    const f = e.currentTarget;
    const fd = new FormData(f);
    if (String(fd.get("password")) !== String(fd.get("password2"))) {
      setBusy(""); setMsg({ ok: false, t: "New passwords do not match." }); return;
    }
    const r = await fetch("/api/account/password", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ current: fd.get("current"), password: fd.get("password") }) });
    const j = await r.json().catch(() => ({}));
    setBusy("");
    if (r.ok) { f.reset(); onSaved({ ...user, hasPassword: true }); setMsg({ ok: true, t: "Password saved. Other devices were signed out." }); }
    else setMsg({ ok: false, t: j.error || "Could not save password." });
  }

  return (
    <div className="max-w-xl space-y-5">
      <form onSubmit={saveInfo} className="space-y-5 rounded-[1.75rem] border border-border/80 bg-card p-5 shadow-[0_1px_0_rgba(10,15,31,.04)] sm:p-7">
        <div className="flex items-center gap-4">
          <span className="grid size-20 place-items-center overflow-hidden rounded-full bg-[#0b0d12] text-lg font-bold tracking-wide text-white ring-4 ring-background">
            {user.avatar ? <img src={user.avatar} alt="" className="size-full object-cover" /> : initials}
          </span>
          <div>
            <button type="button" onClick={() => fileRef.current?.click()} disabled={busy === "photo"} className="inline-flex items-center gap-2 rounded-pill border border-border px-4 py-2 text-sm font-semibold transition hover:border-foreground/25">
              {busy === "photo" ? <Loader2 className="size-4 animate-spin" /> : <Camera className="size-4" />} Change photo
            </button>
            <p className="mt-1.5 text-xs text-muted">Display picture · JPG, PNG or WebP · up to 3 MB</p>
            <input ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => e.target.files?.[0] && upload(e.target.files[0])} />
          </div>
        </div>
        <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">Full name</span><input name="name" defaultValue={user.name} required className={field} /></label>
        <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">Display name</span><input value={user.name} disabled className={cn(field, "opacity-70")} /></label>
        <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">Email</span><input value={user.email ?? "—"} disabled className={cn(field, "opacity-70")} /></label>
        <label className="block"><span className="mb-1.5 block text-xs font-medium text-muted">Mobile</span><input value={user.phone ?? "—"} disabled className={cn(field, "opacity-70")} /></label>
        <p className="text-xs text-muted">To change email or mobile, use your Vishnuit account on vishnuit.co.in (OTP verified).</p>
        <button disabled={busy === "info"} className="w-full rounded-pill bg-foreground py-3 text-sm font-bold text-background disabled:opacity-60">{busy === "info" ? "Saving…" : "Save changes"}</button>
      </form>

      <form onSubmit={savePw} className="space-y-4 rounded-[1.75rem] border border-border/80 bg-card p-5 shadow-[0_1px_0_rgba(10,15,31,.04)] sm:p-7">
        <div className="flex items-center gap-2">
          <KeyRound className="size-4 text-muted" />
          <p className="font-display text-lg font-bold tracking-tight">Password change</p>
        </div>
        <p className="text-sm leading-relaxed text-muted">{user.hasPassword ? "Leave blank to keep your current password — fill all three to change it." : "Set a password so you can also log in with email."}</p>
        {user.hasPassword && <input name="current" type="password" placeholder="Current password (leave blank to skip)" autoComplete="current-password" className={field} />}
        <input name="password" type="password" minLength={8} placeholder="New password (8+ characters)" autoComplete="new-password" className={field} required={!user.hasPassword} />
        <input name="password2" type="password" minLength={8} placeholder="Confirm new password" autoComplete="new-password" className={field} required={!user.hasPassword} />
        <button disabled={busy === "pw"} className="w-full rounded-pill bg-foreground py-3 text-sm font-bold text-background disabled:opacity-60">{busy === "pw" ? "Saving…" : "Save password"}</button>
      </form>
      {msg && <p className={cn("text-sm font-medium", msg.ok ? "text-emerald-600" : "text-red-500")}>{msg.t}</p>}
    </div>
  );
}
