"use client";
import { useEffect, useState } from "react";
import Link from "next/link";
import { Banknote, CheckCircle2, CreditCard, Loader2, Lock, Minus, Plus, ShieldCheck, ShoppingBag, Smartphone, TicketPercent, Trash2, X } from "lucide-react";
import { cn } from "@/lib/utils";
import { rupee, useCart } from "./cart";
import { loadRazorpay } from "@/components/site/plan-checkout";
import { GST_STATES } from "@/lib/gst-states";
import { PhoneVerify } from "@/components/account/phone-verify";
import { UpiQr } from "./upi-qr";

const field = "w-full rounded-xl border border-border bg-background px-3.5 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/60 focus:ring-4 focus:ring-foreground/5";
const box = "rounded-2xl border border-border bg-card p-4 sm:p-5";
const step = (n: number, t: string) => <p className="flex items-center gap-2.5 font-display text-[15px] font-bold"><span className="grid size-6 place-items-center rounded-full bg-foreground text-[11px] text-background">{n}</span>{t}</p>;

/** Cart + checkout on one page (built for phones). */
type Rules = {
  cod: number; upi: number; razorpay: number; freeAbove: number; minOrder: number; perItem?: boolean;
  zonesEnabled?: boolean; closed: string; gstRate: number; gstOn: boolean; inclusive: boolean;
};
const GSTIN_RE = /^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/;

export function Checkout({ handle, base, storeName, pay, rules, guestCheckout = true }: { handle: string; base: string; storeName: string; pay: { cod: boolean; upi: boolean; vpa: string; qr: string | null; razorpay: boolean }; rules: Rules; guestCheckout?: boolean }) {
  const { lines, total, setQty, remove, clear, ready, syncPrices } = useCart();
  const [method, setMethod] = useState<"cod" | "upi" | "razorpay">(pay.razorpay ? "razorpay" : pay.cod ? "cod" : "upi");
  const [busy, setBusy] = useState(false);
  const [gstOpen, setGstOpen] = useState(false);
  const [gstin, setGstin] = useState("");
  const [stateSel, setStateSel] = useState("");
  const [pinSel, setPinSel] = useState("");
  const [citySel, setCitySel] = useState("");
  const gstValid = GSTIN_RE.test(gstin);
  // Server quote: today's prices, stock, delivery and GST (incl. GST on delivery) — the exact amount the order will charge.
  type TaxRate = { rate: number; taxable: number; gst: number; ship?: number; cgst?: number; sgst?: number };
  type SQ = { total: number; shipping: number; gst: number; inclusive: boolean; igst?: boolean; items: number; taxable?: number; rate?: number; discount?: number; coupon?: string | null; rates?: TaxRate[] };
  const [sq, setSq] = useState<SQ | null>(null);
  const [sqErr, setSqErr] = useState("");
  type Addr = { line1?: string; landmark?: string; city?: string; state?: string; pincode?: string };
  const [me, setMe] = useState<{ name: string; phone: string | null; email: string | null; addresses?: { shipping?: Addr; billing?: Addr }; address?: Addr } | null | undefined>(undefined);
  // Coupon: the code sent with every quote; the server says how much it takes off (or why it doesn't apply).
  const [code, setCode] = useState("");
  const [codeIn, setCodeIn] = useState("");
  const [coupon, setCoupon] = useState<{ code: string; discount: number; freeShipping: boolean; summary: string } | null>(null);
  const [couponErr, setCouponErr] = useState("");
  const [offers, setOffers] = useState<{ code: string; summary: string; firstOrder: boolean }[]>([]);
  const [quoting, setQuoting] = useState(false);
  const cartKey = JSON.stringify(lines.map((l) => [l.id, l.variant, l.qty]));
  useEffect(() => {
    if (!ready || !lines.length) return;
    let off = false;
    setQuoting(true);
    const t = setTimeout(async () => {
      const r = await fetch(`/api/catalog/@${handle}/quote`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ items: lines.map((l) => ({ id: l.id, variant: l.variant ?? undefined, qty: l.qty })), state: stateSel, pincode: pinSel || undefined, city: citySel || undefined, method, coupon: code || undefined, phone: me?.phone ?? undefined }) }).catch(() => null);
      const j = r ? await r.json().catch(() => ({})) : {};
      if (off) return;
      setQuoting(false);
      if (r?.ok && j.quote) {
        setSq(j.quote); setSqErr(""); syncPrices(j.prices ?? []); setOffers(j.offers ?? []);
        setCoupon(j.coupon ?? null);
        // A code that stops applying (cart changed, limit reached…) is dropped so the order never fails on it.
        if (code && j.couponError) { setCouponErr(j.couponError); setCode(""); } else if (j.coupon) setCouponErr("");
      } else { setSq(null); setSqErr(j.error || ""); }
    }, 250);
    return () => { off = true; clearTimeout(t); };
  }, [cartKey, stateSel, pinSel, citySel, method, ready, handle, code, me?.phone]); // eslint-disable-line react-hooks/exhaustive-deps
  const [err, setErr] = useState("");
  const [done, setDone] = useState<{ orderNo: string; subtotal: number } | null>(null);
  // Drawer: View bag → #bag (bag section); Checkout → #address (delivery).
  const [pageTitle, setPageTitle] = useState("Your bag");
  useEffect(() => {
    if (!ready || !lines.length) return;
    const hash = window.location.hash;
    if (hash === "#address") {
      setPageTitle("Checkout");
      setTimeout(() => document.getElementById("address")?.scrollIntoView({ behavior: "smooth", block: "start" }), 150);
    } else {
      setPageTitle("Your bag");
      if (hash === "#bag") setTimeout(() => document.getElementById("bag")?.scrollIntoView({ behavior: "smooth", block: "start" }), 150);
    }
  }, [ready]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => { fetch("/api/account/me").then((r) => r.json()).then((j) => setMe(j?.user ?? null)).catch(() => setMe(null)); }, []);
  // Prefill delivery fields from the account shipping address (fallback: billing / flat address).
  const shipPref: Addr = me?.addresses?.shipping && Object.keys(me.addresses.shipping).length
    ? me.addresses.shipping
    : (me?.addresses?.billing && Object.keys(me.addresses.billing).length ? me.addresses.billing : (me?.address ?? {}));
  useEffect(() => {
    if (!me) return;
    const st = String(shipPref.state ?? "").trim();
    if (st && !stateSel) setStateSel(st.length === 2 ? st : (GST_STATES.find(([, n]) => n.toLowerCase() === st.toLowerCase())?.[0] ?? st));
    if (shipPref.pincode && !pinSel) setPinSel(String(shipPref.pincode).replace(/\D/g, "").slice(0, 6));
    if (shipPref.city && !citySel) setCitySel(String(shipPref.city));
  }, [me]); // eslint-disable-line react-hooks/exhaustive-deps

  async function place(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr(""); setBusy(true);
    const f = Object.fromEntries(new FormData(e.currentTarget)) as Record<string, string>;
    const r = await fetch(`/api/catalog/@${handle}/order`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ ...f, pay_method: method, coupon: coupon?.code || undefined, items: lines.map((l) => ({ id: l.id, variant: l.variant ?? undefined, qty: l.qty })) }) });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
      setBusy(false);
      if (j.login) {
        window.location.href = `${base}/login?next=${encodeURIComponent(`${base}/cart`)}`;
        return;
      }
      // Coupon refused at order time (e.g. already used by this mobile number): remove it and show the new total.
      if (j.coupon) { setCode(""); setCoupon(null); setCouponErr(j.error || "This coupon can't be used."); return setErr(`${j.error || "Coupon removed."} We removed it — please check the new total and place the order again.`); }
      return setErr(j.error || "Could not place the order.");
    }
    if (j.rzp) {
      const ok = await loadRazorpay();
      if (!ok || !window.Razorpay) { setBusy(false); return setErr("Could not open the payment window. Your order is saved — the store will contact you."); }
      const rp = new window.Razorpay({
        key: j.rzp.keyId, order_id: j.rzp.orderId, amount: j.rzp.amount, currency: j.rzp.currency, name: storeName,
        description: `Order #${j.orderNo}`, prefill: { name: f.name, email: f.email, contact: f.phone }, theme: { color: "#0a0f1f" },
        handler: async (res: Record<string, string>) => {
          await fetch(`/api/catalog/@${handle}/verify`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(res) });
          setBusy(false); setDone({ orderNo: j.orderNo, subtotal: j.subtotal }); clear(); window.scrollTo({ top: 0 });
        },
        modal: { ondismiss: () => {
          // Not paid: cancel that attempt so its stock is released, and let them try again.
          fetch(`/api/catalog/@${handle}/verify`, { method: "DELETE", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ razorpay_order_id: j.rzp.orderId }) }).catch(() => {});
          setBusy(false); setErr("Payment was not completed, so the order wasn't placed. You can try again or choose another payment method.");
        } },
      });
      rp.open();
      return;
    }
    setBusy(false);
    setDone({ orderNo: j.orderNo, subtotal: j.subtotal }); clear(); window.scrollTo({ top: 0 });
  }

  if (done)
    return (
      <div className="mx-auto max-w-md px-5 py-16 text-center">
        <div className="mx-auto grid size-20 place-items-center rounded-full bg-emerald-500/10 text-emerald-500"><CheckCircle2 className="size-10" /></div>
        <h1 className="mt-6 font-display text-3xl font-extrabold">Order placed!</h1>
        <p className="mt-2 text-muted">Order <b className="text-foreground">#{done.orderNo}</b> · {rupee(done.subtotal)}</p>
        <p className="mt-4 text-sm text-muted">{storeName} will confirm your order shortly{method === "upi" ? " after checking your UPI payment" : ""}. Keep your phone handy.</p>
        <Link href={base || "/"} className="mt-8 inline-block rounded-pill bg-foreground px-7 py-3.5 text-sm font-bold text-background">Continue shopping</Link>
      </div>
    );

  if (!ready || me === undefined) return <div className="h-[50vh]" />;
  if (!lines.length)
    return (
      <div className="mx-auto max-w-md px-5 py-20 text-center">
        <ShoppingBag className="mx-auto size-10 text-muted" />
        <h1 className="mt-5 font-display text-2xl font-extrabold">Your cart is empty</h1>
        <Link href={`${base}/shop`} className="mt-7 inline-block rounded-pill bg-foreground px-7 py-3.5 text-sm font-bold text-background">Start shopping</Link>
      </div>
    );

  if (!guestCheckout && !me)
    return (
      <div className="mx-auto max-w-md px-5 py-20 text-center">
        <Lock className="mx-auto size-10 text-muted" />
        <h1 className="mt-5 font-display text-2xl font-extrabold">Log in to checkout</h1>
        <p className="mt-2 text-sm text-muted">This store requires an account before you place an order. Your bag stays saved on this device.</p>
        <Link href={`${base}/login?next=${encodeURIComponent(`${base}/cart`)}`} className="mt-7 inline-block rounded-pill bg-foreground px-7 py-3.5 text-sm font-bold text-background">Log in / Sign up</Link>
      </div>
    );

  const count = lines.reduce((n, l) => n + l.qty, 0);
  // Same rule as the server: free above the limit, else rate × quantity (or once per order if the seller chose that).
  const qtyAll = lines.reduce((n, l) => n + l.qty, 0);
  const disc = sq?.discount ?? 0;
  const zonesOn = Boolean(rules.zonesEnabled);
  const rateFor = (m: "cod" | "upi" | "razorpay") => {
    // With zones, only the live server quote knows the rate for this PIN/state.
    if (zonesOn) return method === m && sq ? sq.shipping : null;
    return coupon?.freeShipping || (rules.freeAbove > 0 && total - disc >= rules.freeAbove) ? 0 : (rules[m] || 0) * (rules.perItem === false ? 1 : Math.max(1, qtyAll));
  };
  const shipping = sq ? sq.shipping : (zonesOn ? 0 : (rateFor(method) ?? 0));
  // Exclusive GST is added on top; inclusive GST is already inside item prices (still shown in the bill).
  const gstExtra = sq ? (sq.inclusive ? 0 : sq.gst) : rules.gstOn && !rules.inclusive ? Math.round(lines.reduce((n, l) => n + l.price * l.qty * (l.gst ?? rules.gstRate), 0)) / 100 : 0;
  const gstShown = sq ? sq.gst : (rules.gstOn ? (rules.inclusive ? 0 : gstExtra) : 0);
  const gstInclusive = sq ? sq.inclusive : rules.inclusive;
  const gstIgst = Boolean(sq?.igst);
  const gstRates = sq?.rates?.filter((r) => r.rate > 0 && r.gst > 0) ?? [];
  const anyDelivery = zonesOn || rules.cod > 0 || rules.upi > 0 || rules.razorpay > 0;
  const grand = sq ? sq.total : Math.round((total + gstExtra + shipping) * 100) / 100;
  const short = rules.minOrder > 0 && total < rules.minOrder ? rules.minOrder - total : 0;
  const upiLink = pay.vpa ? `upi://pay?pa=${encodeURIComponent(pay.vpa)}&pn=${encodeURIComponent(storeName)}&am=${grand.toFixed(2)}&cu=INR` : null;
  const toFree = anyDelivery && !coupon?.freeShipping && rules.freeAbove > 0 && total - disc < rules.freeAbove ? rules.freeAbove - (total - disc) : 0;
  const methods = [
    pay.razorpay && { k: "razorpay" as const, icon: CreditCard, t: "Pay online", d: "UPI, cards, net banking" },
    pay.upi && { k: "upi" as const, icon: Smartphone, t: "UPI transfer", d: pay.vpa || "Scan QR & share UTR" },
    pay.cod && { k: "cod" as const, icon: Banknote, t: "Cash on delivery", d: "Pay when it arrives" },
  ].filter(Boolean) as { k: "cod" | "upi" | "razorpay"; icon: typeof Banknote; t: string; d: string }[];
  const needPhone = Boolean(me && !me.phone);
  const blocked = Boolean(rules.closed) || short > 0 || needPhone;
  const cta = busy ? <Loader2 className="size-4 shrink-0 animate-spin" /> : rules.closed ? <>Store is closed</> : short > 0 ? <>Add {rupee(short)} more</> : needPhone ? <>Verify mobile to continue</> : <span className="inline-flex items-center justify-center gap-2"><Lock className="size-4 shrink-0" /> <span>{method === "razorpay" ? "Pay" : "Place order"} · {rupee(grand)}</span></span>;

  return (
    <form id="checkout" onSubmit={place} className="mx-auto max-w-6xl px-3 pt-5 pb-32 sm:px-6 sm:pt-8 lg:pb-10">
      <div className="flex flex-wrap items-end justify-between gap-2">
        <h1 className="font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{pageTitle} <span className="text-base font-semibold text-muted">· {count} item{count > 1 ? "s" : ""}</span></h1>
        <p className="flex items-center gap-1.5 text-xs font-semibold text-muted"><ShieldCheck className="size-4 text-emerald-600" /> Safe & secure checkout</p>
      </div>

      <div className="mt-5 grid gap-4 lg:grid-cols-[1fr_380px] lg:gap-6">
        <div className="space-y-4">
          <div id="bag" className={cn(box, "scroll-mt-24")}>
            <div className="flex items-center justify-between">{step(1, "Your bag")}<Link href={`${base}/shop`} className="text-xs font-bold text-muted underline underline-offset-4">Add more</Link></div>
            <div className="mt-3 divide-y divide-border">
              {lines.map((l, i) => (
                <div key={`${l.id}-${l.variant}`} className="flex gap-3 py-3 first:pt-1 last:pb-0">
                  <Link href={`${base}/p/${l.slug}`} className="h-[72px] w-14 shrink-0 overflow-hidden rounded-lg bg-foreground/5">
                    {/* eslint-disable-next-line @next/next/no-img-element */}
                    {l.image && <img src={l.image} alt="" className="size-full object-cover" />}
                  </Link>
                  <div className="flex min-w-0 flex-1 flex-col">
                    <div className="flex items-start justify-between gap-2"><p className="line-clamp-1 text-[14px] font-semibold">{l.name}</p><b className="shrink-0 text-[14px]">{rupee(l.price * l.qty)}</b></div>
                    <p className="text-xs text-muted">{l.variant ? `${l.variant} · ` : ""}{rupee(l.price)} each</p>
                    <div className="mt-auto flex items-center justify-between pt-1.5">
                      <div className="flex items-center rounded-lg border border-border">
                        <button type="button" onClick={() => (l.qty > 1 ? setQty(i, l.qty - 1) : remove(i))} aria-label="Less" className="grid size-8 place-items-center"><Minus className="size-3.5" /></button>
                        <span className="w-6 text-center text-sm font-bold">{l.qty}</span>
                        <button type="button" onClick={() => setQty(i, l.qty + 1)} aria-label="More" className="grid size-8 place-items-center"><Plus className="size-3.5" /></button>
                      </div>
                      <button type="button" onClick={() => remove(i)} className="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-red-500"><Trash2 className="size-3.5" /> Remove</button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          </div>

          <div id="address" className={cn(box, "scroll-mt-24")}>
            <div className="flex items-center justify-between">{step(2, "Delivery address")}{me === null && <Link href={`${base}/login?next=${encodeURIComponent(`${base}/cart`)}`} className="text-xs font-bold text-muted underline underline-offset-4">Have an account? Log in</Link>}</div>
            <div className="mt-3 grid gap-2.5 sm:grid-cols-2">
              <input key={`n${me?.name ?? ""}`} name="name" required defaultValue={me?.name ?? ""} placeholder="Full name" autoComplete="name" className={field} />
              {/* On a store's own domain (base "") we never change the account's phone — just take it for this order. */}
              {me && !me.phone && base !== "" ? (
                <div className="sm:col-span-2">
                  <PhoneVerify title="Verify your mobile number" hint="For delivery updates. It's saved to your account." onDone={(p) => setMe({ ...me, phone: p })} />
                </div>
              ) : (
                <input key={`p${me?.phone ?? ""}`} name="phone" required defaultValue={me?.phone?.replace(/^\+?91/, "") ?? ""} inputMode="tel" maxLength={13} placeholder="Mobile number" autoComplete="tel" className={field} />
              )}
              <input key={`l1${shipPref.line1 ?? ""}`} name="line1" required minLength={5} maxLength={250} defaultValue={shipPref.line1 ?? ""} placeholder="House / flat no., building, street, area" autoComplete="address-line1" className={cn(field, "sm:col-span-2")} />
              <input key={`lm${shipPref.landmark ?? ""}`} name="landmark" maxLength={120} defaultValue={shipPref.landmark ?? ""} placeholder="Landmark (optional)" autoComplete="address-line2" className={cn(field, "sm:col-span-2")} />
              <div className="grid grid-cols-[2fr_3fr] gap-2.5 sm:col-span-2">
                <input key={`pin${shipPref.pincode ?? ""}`} name="pincode" required inputMode="numeric" pattern="[1-9][0-9]{5}" maxLength={6} title="6-digit PIN code" defaultValue={pinSel || shipPref.pincode || ""} placeholder="PIN code" autoComplete="postal-code" onInput={(e) => { const v = e.currentTarget.value.replace(/\D/g, "").slice(0, 6); e.currentTarget.value = v; setPinSel(v); }} className={field} />
                <input key={`city${shipPref.city ?? ""}`} name="city" required minLength={2} maxLength={80} defaultValue={citySel || shipPref.city || ""} placeholder="City / town" autoComplete="address-level2" onInput={(e) => setCitySel(e.currentTarget.value)} className={field} />
              </div>
              <select name="state" required value={stateSel} onChange={(e) => setStateSel(e.target.value)} className={cn(field, "sm:col-span-2")}><option value="" disabled>State</option>{GST_STATES.map(([c, n]) => <option key={c} value={c}>{n}</option>)}</select>
              <input key={`e${me?.email ?? ""}`} name="email" type="email" defaultValue={me?.email ?? ""} placeholder="Email for order updates (optional)" autoComplete="email" className={cn(field, "sm:col-span-2")} />
              {/* Optional business GST details — printed on the buyer's tax invoice. */}
              <div className="sm:col-span-2">
                {!gstOpen ? (
                  <button type="button" onClick={() => setGstOpen(true)} className="text-[13px] font-semibold text-foreground/80 underline underline-offset-4">+ Add GST number for a business invoice (optional)</button>
                ) : (
                  <div className="grid gap-2.5 rounded-xl border border-dashed border-border p-3 sm:grid-cols-2">
                    <input name="gstin" value={gstin} onChange={(e) => { const v = e.target.value.toUpperCase().replace(/[^0-9A-Z]/g, "").slice(0, 15); setGstin(v); if (GSTIN_RE.test(v) && !stateSel) setStateSel(v.slice(0, 2)); }} placeholder="GSTIN e.g. 07ABCDE1234F1Z5" autoCapitalize="characters" className={cn(field, "font-mono tracking-wide")} />
                    <input name="company" placeholder="Business name (as on GST)" autoComplete="organization" className={field} />
                    <p className={cn("text-[11.5px] sm:col-span-2", gstin && !gstValid ? "text-[#ff3f6c]" : "text-muted")}>{gstin && !gstValid ? "GSTIN has 15 characters — check it, or clear it to skip." : gstValid ? "✓ Your GSTIN and business name will be printed on the tax invoice." : "Your GSTIN and business name will be printed on the tax invoice."}</p>
                    <button type="button" onClick={() => { setGstin(""); setGstOpen(false); }} className="justify-self-start text-xs font-semibold text-muted underline sm:col-span-2">Remove GST details</button>
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>

        <div className="space-y-4 lg:sticky lg:top-32 lg:self-start">
          <div className={box}>
            {step(3, "Payment")}
            <div className="mt-3 grid gap-2">
              {methods.map((m) => (
                <label key={m.k} className={cn("flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 transition", method === m.k ? "border-foreground bg-foreground/[.03] ring-1 ring-foreground" : "border-border")}>
                  <input type="radio" checked={method === m.k} onChange={() => setMethod(m.k)} className="accent-black" />
                  <m.icon className="size-5 shrink-0 text-foreground/70" />
                  <span className="min-w-0 flex-1"><span className="block text-sm font-bold">{m.t}</span><span className="block truncate text-xs text-muted">{m.d}</span></span>
                  {anyDelivery && (() => {
                    const r = rateFor(m.k);
                    if (r == null) return <span className="shrink-0 text-[11px] font-bold text-muted">by location</span>;
                    return <span className={cn("shrink-0 text-[11px] font-bold", r ? "text-muted" : "text-emerald-600")}>{r ? `+${rupee(r)} delivery` : "FREE delivery"}</span>;
                  })()}
                </label>
              ))}
            </div>
            {method === "upi" && (
              <div className="mt-3 space-y-3 rounded-xl bg-foreground/[.03] p-3.5 text-sm">
                <p>Pay <b>{rupee(grand)}</b> to {pay.vpa ? <b className="break-all">{pay.vpa}</b> : "the QR below"}, then enter the UTR / transaction ID.</p>
                {/* Prefer the seller's uploaded QR (dashboard → Payments). Generate from upi:// only when none was uploaded. */}
                {pay.qr ? (
                  // eslint-disable-next-line @next/next/no-img-element
                  <img src={pay.qr} alt="UPI QR" className="mx-auto w-40 rounded-xl bg-white p-2" />
                ) : upiLink ? (
                  <UpiQr payload={upiLink} />
                ) : null}
                {upiLink && <a href={upiLink} className="block rounded-full bg-foreground py-2.5 text-center text-sm font-bold text-background sm:hidden">Open UPI app</a>}
                <input name="utr" required placeholder="UTR / UPI transaction ID" inputMode="numeric" className={field} />
              </div>
            )}
          </div>

          <div className={box}>
            <p className="flex items-center gap-2 text-[11px] font-bold tracking-[2.5px] text-muted"><TicketPercent className="size-4" /> COUPONS & OFFERS</p>
            {coupon ? (
              <div className="mt-3 flex items-center gap-3 rounded-xl border border-dashed border-emerald-500/60 bg-emerald-500/[.06] px-3.5 py-3">
                <CheckCircle2 className="size-5 shrink-0 text-emerald-600" />
                <div className="min-w-0 flex-1"><p className="font-mono text-sm font-bold tracking-wide">{coupon.code}</p><p className="text-xs font-semibold text-emerald-700">{coupon.discount > 0 ? `You save ${rupee(coupon.discount)}` : ""}{coupon.discount > 0 && coupon.freeShipping ? " + " : ""}{coupon.freeShipping ? "Free delivery" : ""}</p></div>
                <button type="button" onClick={() => { setCode(""); setCoupon(null); setCodeIn(""); }} aria-label="Remove coupon" className="grid size-8 place-items-center rounded-full hover:bg-foreground/5"><X className="size-4" /></button>
              </div>
            ) : (
              <div className="mt-3 flex gap-2">
                <input value={codeIn} onChange={(e) => { setCodeIn(e.target.value.toUpperCase().replace(/\s+/g, "")); setCouponErr(""); }} onKeyDown={(e) => { if (e.key === "Enter") { e.preventDefault(); if (codeIn) setCode(codeIn); } }} placeholder="Enter coupon code" maxLength={30} autoCapitalize="characters" aria-label="Coupon code" className={cn(field, "py-2.5 font-mono tracking-wide uppercase")} />
                <button type="button" onClick={() => codeIn && setCode(codeIn)} disabled={!codeIn || (quoting && !!code)} className="shrink-0 rounded-xl border border-foreground px-4 text-sm font-bold disabled:opacity-40">{quoting && code ? <Loader2 className="size-4 animate-spin" /> : "Apply"}</button>
              </div>
            )}
            {couponErr && !coupon && <p className="mt-2 text-xs font-semibold text-[#ff3f6c]">{couponErr}</p>}
            {!coupon && offers.length > 0 && (
              <div className="mt-3 space-y-2">
                {offers.map((o) => (
                  <div key={o.code} className="flex items-center gap-3 rounded-xl border border-border px-3 py-2.5">
                    <div className="min-w-0 flex-1"><p className="font-mono text-[13px] font-bold tracking-wide">{o.code}</p><p className="text-xs text-muted">{o.summary}{o.firstOrder ? " · First order" : ""}</p></div>
                    <button type="button" onClick={() => { setCodeIn(o.code); setCode(o.code); }} className="shrink-0 text-xs font-extrabold tracking-wide text-[#ff3f6c] uppercase">Apply</button>
                  </div>
                ))}
              </div>
            )}
          </div>

          <div className={box}>
            <p className="text-[11px] font-bold tracking-[2.5px] text-muted">PRICE DETAILS</p>
            <div className="mt-3 space-y-2 text-sm">
              <div className="flex justify-between"><span className="text-muted">Items ({count})</span><span>{rupee(total)}</span></div>
              {disc > 0 && <div className="flex justify-between font-semibold text-emerald-600"><span>Coupon ({coupon?.code ?? sq?.coupon})</span><span>− {rupee(disc)}</span></div>}
              {gstShown > 0 && (
                <div className="space-y-1">
                  {gstRates.length > 1 ? gstRates.map((r) => (
                    <div key={r.rate} className="flex justify-between">
                      <span className="text-muted">{gstIgst ? `IGST @ ${r.rate}%` : `CGST+SGST @ ${r.rate}%`}{gstInclusive ? " (incl.)" : ""}</span>
                      <span>{gstInclusive ? rupee(r.gst) : rupee(r.gst)}</span>
                    </div>
                  )) : (
                    <div className="flex justify-between">
                      <span className="text-muted">
                        {gstIgst ? `IGST${sq?.rate ? ` @ ${sq.rate}%` : ""}` : `GST${sq?.rate ? ` @ ${sq.rate}%` : ""}`}
                        {!gstIgst && gstRates[0]?.cgst != null ? ` (CGST ${rupee(gstRates[0].cgst!)} + SGST ${rupee(gstRates[0].sgst!)})` : ""}
                        {gstInclusive ? " · included" : ""}
                      </span>
                      <span>{rupee(gstShown)}</span>
                    </div>
                  )}
                </div>
              )}
              <div className="flex justify-between"><span className="text-muted">Shipping{shipping && rules.perItem !== false && qtyAll > 1 ? <span className="text-xs"> ({rupee(rules[method] || 0)} × {qtyAll})</span> : null}</span><span className={shipping ? "" : "font-semibold text-emerald-600"}>{shipping ? rupee(shipping) : "FREE"}</span></div>
              <div className="flex justify-between border-t border-dashed border-border pt-2.5 font-display text-lg font-extrabold"><span>Total</span><span>{rupee(grand)}</span></div>
              {rules.gstOn && gstInclusive && gstShown > 0 && <p className="text-[11px] text-muted">Item prices already include GST — total stays the same.</p>}
              {rules.gstOn && gstInclusive && gstShown === 0 && <p className="text-[11px] text-muted">Prices include GST.</p>}
            </div>
            {toFree > 0 && <p className="mt-3 rounded-xl bg-emerald-500/10 px-3.5 py-2.5 text-xs font-semibold text-emerald-700">Add {rupee(toFree)} more for FREE delivery</p>}
            {short > 0 && <p className="mt-3 rounded-xl bg-amber-500/10 px-3.5 py-2.5 text-xs font-semibold text-amber-700">Minimum order is {rupee(rules.minOrder)}.</p>}
            {rules.closed && <p className="mt-3 rounded-xl bg-red-500/10 px-3.5 py-2.5 text-sm text-red-500">{rules.closed}</p>}
            {(err || sqErr) && <p className="mt-3 rounded-xl bg-red-500/10 px-3.5 py-2.5 text-sm text-red-500">{err || sqErr}</p>}
            <button disabled={busy || blocked} className="mt-4 hidden w-full items-center justify-center gap-2 rounded-xl bg-foreground py-4 text-sm font-extrabold tracking-wide text-background uppercase disabled:opacity-60 lg:flex">{cta}</button>
            <p className="mt-3 text-center text-[11px] text-muted">By placing the order you agree to the store&apos;s terms.</p>
          </div>
        </div>
      </div>

      {/* phone / tablet sticky pay bar */}
      <div className="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 px-3 pt-2.5 pb-[max(.7rem,env(safe-area-inset-bottom))] backdrop-blur-xl lg:hidden">
        {(err || sqErr) && <p className="mb-2 line-clamp-2 text-xs font-semibold text-red-500">{err || sqErr}</p>}
        <div className="flex items-center gap-3">
          <div className="pl-1"><p className="text-[11px] text-muted">{count} item{count > 1 ? "s" : ""}{shipping ? " + shipping" : ""}</p><p className="font-display text-lg leading-tight font-extrabold">{rupee(grand)}</p></div>
          <button disabled={busy || blocked} className="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-foreground text-[13px] font-extrabold tracking-wide text-background uppercase disabled:opacity-60">{cta}</button>
        </div>
      </div>
    </form>
  );
}
