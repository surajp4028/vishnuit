"use client";
import { useState } from "react";
import { Lock, Loader2, Plus, Star, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, card, Field, ImagePick, input, Toggle } from "./ui";

type PageKey = "privacy" | "terms" | "refund" | "shipping";
export type S = {
  id: number; code: string; handle: string; name: string; tagline: string; about: string; logo_key: string | null; banner_key: string | null;
  contact: { phone?: string; whatsapp?: string; email?: string; address?: string; instagram?: string; facebook?: string; youtube?: string; pinterest?: string; x?: string };
  pages: Record<PageKey, { on: boolean; content: string }>;
  payments: { cod: boolean; upi: { on: boolean; vpa: string; qr_key: string | null }; razorpay: { on: boolean; key_id: string; hasSecret: boolean } };
  planName: string; limit: number | null; plan_expires_at: string | null; razorpayAllowed: boolean;
  tax: { gstin: string; legalName: string; rate: number; inclusive: boolean; hsn: string; invoicePrefix: string };
  testimonials: { on: boolean; items: Testi[] };
  pageDefaults?: Record<PageKey, string>;
  storefront?: { shipping: Ship };
};
type Ship = { cod: number; upi: number; razorpay: number; freeAbove: number; minOrder: number; perItem?: boolean; returns?: { on: boolean; days: number } };
type Testi = { id: string; name: string; place: string; text: string; rating: number; on: boolean };
const TITLES: Record<PageKey, string> = { privacy: "Privacy Policy", terms: "Terms & Conditions", refund: "Refund & Exchange Policy", shipping: "Shipping Policy" };

export function SettingsPanel({ store, setStore, section }: { store: S; setStore: (s: S) => void; section: "profile" | "payments" | "pages" | "tax" | "reviews" | "delivery" }) {
  const [s, setS] = useState(store);
  const [secret, setSecret] = useState("");
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const c = (k: keyof S["contact"], v: string) => setS({ ...s, contact: { ...s.contact, [k]: v } });
  const tm = s.testimonials ?? { on: false, items: [] };
  const [ship, setShip] = useState<Ship>(() => {
    const d = store.storefront?.shipping ?? { cod: 0, upi: 0, razorpay: 0, freeAbove: 0, minOrder: 0 };
    return { ...d, returns: { on: Boolean(d.returns?.on), days: Math.min(60, Math.max(1, Number(d.returns?.days) || 7)) } };
  });
  const money = (k: "cod" | "upi" | "razorpay" | "freeAbove" | "minOrder") => <label className="flex items-center rounded-2xl border border-border bg-background px-4 focus-within:border-foreground/40"><span className="text-muted">₹</span><input inputMode="numeric" value={ship[k] || ""} onChange={(e) => setShip({ ...ship, [k]: Number(e.target.value.replace(/[^\d.]/g, "")) || 0 })} placeholder="0" className="w-full bg-transparent px-2 py-3 text-[15px] outline-none" /></label>;
  const setTm = (x: Partial<S["testimonials"]>) => setS({ ...s, testimonials: { ...tm, ...x } });
  const setItem = (id: string, x: Partial<Testi>) => setTm({ items: tm.items.map((t) => (t.id === id ? { ...t, ...x } : t)) });

  async function save() {
    setBusy(true); setMsg(null);
    const body =
      section === "profile" ? { name: s.name, tagline: s.tagline, logo_key: s.logo_key, banner_key: s.banner_key, contact: s.contact }
      : section === "tax" ? { tax: s.tax }
      : section === "reviews" ? { testimonials: s.testimonials }
      : section === "delivery" ? { shipping: ship }
      : section === "payments" ? { payments: { cod: s.payments.cod, upi: s.payments.upi, razorpay: { on: s.payments.razorpay.on, key_id: s.payments.razorpay.key_id, key_secret: secret } } }
      : { pages: s.pages };
    const r = await api<{ store: S }>("/api/store/settings", "PATCH", body);
    setBusy(false);
    if (r.ok) { setStore(r.data.store); setS(r.data.store); setSecret(""); setMsg({ ok: true, t: "Saved — your store is updated." }); } else setMsg({ ok: false, t: r.data.error || "Could not save." });
  }

  return (
    <div className="space-y-4">
      {section === "profile" && (
        <>
          <div className={cn(card, "space-y-5 p-5")}>
            <div className="grid grid-cols-[110px_1fr] gap-4">
              <ImagePick label="Logo" kind="logo" value={s.logo_key} onChange={(k) => setS({ ...s, logo_key: k })} />
              <ImagePick label="Home banner" kind="banner" aspect="aspect-[16/10]" value={s.banner_key} onChange={(k) => setS({ ...s, banner_key: k })} />
            </div>
            <Field label="Store name"><input value={s.name} onChange={(e) => setS({ ...s, name: e.target.value })} className={input} /></Field>
            <Field label="Tagline" hint="One line under your name on the home page"><input value={s.tagline} onChange={(e) => setS({ ...s, tagline: e.target.value })} placeholder="Handcrafted ethnic wear, delivered across India" className={input} /></Field>
            <p className="rounded-2xl bg-foreground/[.04] px-4 py-3 text-sm text-muted">Your store story, headline and photos are now in <a href="/seller/storefront?tab=about" className="font-semibold text-foreground underline underline-offset-4">Storefront → About</a>.</p>
          </div>
          <div className={cn(card, "grid gap-4 p-5 sm:grid-cols-2")}>
            <Field label="Phone"><input value={s.contact.phone ?? ""} onChange={(e) => c("phone", e.target.value)} inputMode="tel" className={input} /></Field>
            <Field label="WhatsApp number" hint="With country code, e.g. 919876543210"><input value={s.contact.whatsapp ?? ""} onChange={(e) => c("whatsapp", e.target.value.replace(/\D/g, ""))} inputMode="numeric" className={input} /></Field>
            <Field label="Email" hint="New-order alerts are sent here"><input value={s.contact.email ?? ""} onChange={(e) => c("email", e.target.value)} type="email" className={input} /></Field>
            <div className="sm:col-span-2"><Field label="Address"><textarea value={s.contact.address ?? ""} onChange={(e) => c("address", e.target.value)} rows={2} className={cn(input, "resize-y")} /></Field></div>
          </div>
          <div className={cn(card, "space-y-3 p-5")}>
            <div><p className="font-display text-lg font-bold">Social links</p><p className="text-sm text-muted">Shown as icons in your store footer and on the Contact page. Leave empty to hide.</p></div>
            <div className="grid gap-3 sm:grid-cols-2">
              {([["instagram", "Instagram", "https://instagram.com/yourbrand"], ["facebook", "Facebook", "https://facebook.com/yourbrand"], ["youtube", "YouTube", "https://youtube.com/@yourbrand"], ["pinterest", "Pinterest", "https://pinterest.com/yourbrand"], ["x", "X (Twitter)", "https://x.com/yourbrand"]] as const).map(([k, l, ph]) => (
                <Field key={k} label={l}><input value={s.contact[k] ?? ""} onChange={(e) => c(k, e.target.value.trim())} inputMode="url" placeholder={ph} className={input} /></Field>
              ))}
            </div>
          </div>
        </>
      )}

      {section === "payments" && (
        <>
          <div className={cn(card, "space-y-3 p-5")}>
            <Toggle on={s.payments.cod} onChange={(v) => setS({ ...s, payments: { ...s.payments, cod: v } })} label="Cash on delivery" sub="Customer pays when the order arrives" />
            <Toggle on={s.payments.upi.on} onChange={(v) => setS({ ...s, payments: { ...s.payments, upi: { ...s.payments.upi, on: v } } })} label="UPI (your own UPI ID / QR)" sub="Customer pays to you and enters the UTR — you verify it in Orders" />
            {s.payments.upi.on && (
              <div className="grid grid-cols-[1fr_120px] gap-4 rounded-2xl bg-foreground/[.03] p-4">
                <Field label="UPI ID"><input value={s.payments.upi.vpa} onChange={(e) => setS({ ...s, payments: { ...s.payments, upi: { ...s.payments.upi, vpa: e.target.value.trim() } } })} placeholder="yourname@okhdfcbank" className={input} /></Field>
                <ImagePick label="QR code" kind="qr" value={s.payments.upi.qr_key} onChange={(k) => setS({ ...s, payments: { ...s.payments, upi: { ...s.payments.upi, qr_key: k } } })} />
              </div>
            )}
          </div>
          <div className={cn(card, "space-y-3 p-5", !s.razorpayAllowed && "opacity-80")}>
            <div className="flex items-start justify-between gap-3">
              <div><p className="font-semibold">Razorpay online checkout</p><p className="text-xs text-muted">Cards, UPI, netbanking straight to your Razorpay account.</p></div>
              {!s.razorpayAllowed && <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-400/15 px-2.5 py-1 text-[11px] font-bold text-amber-600"><Lock className="size-3" /> Starter+</span>}
            </div>
            {s.razorpayAllowed ? (
              <>
                <Toggle on={s.payments.razorpay.on} onChange={(v) => setS({ ...s, payments: { ...s.payments, razorpay: { ...s.payments.razorpay, on: v } } })} label="Accept online payments" />
                <Field label="Key ID"><input value={s.payments.razorpay.key_id} onChange={(e) => setS({ ...s, payments: { ...s.payments, razorpay: { ...s.payments.razorpay, key_id: e.target.value.trim() } } })} placeholder="rzp_live_…" className={input} /></Field>
                <Field label="Key secret" hint={s.payments.razorpay.hasSecret ? "Saved (hidden). Type to replace." : "Stored encrypted"}><input value={secret} onChange={(e) => setSecret(e.target.value)} type="password" autoComplete="off" className={input} /></Field>
              </>
            ) : (
              <p className="rounded-2xl bg-foreground/[.04] px-4 py-3 text-sm text-muted">Upgrade to the Starter plan or higher to connect your Razorpay account.</p>
            )}
          </div>
        </>
      )}

      {section === "tax" && (
        <div className={cn(card, "space-y-5 p-5")}>
          <p className="text-sm text-muted">Shown on the invoices your customers get. Add a GSTIN to issue GST tax invoices (CGST + SGST split).</p>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="GSTIN (optional)"><input value={s.tax.gstin} onChange={(e) => setS({ ...s, tax: { ...s.tax, gstin: e.target.value.toUpperCase().slice(0, 15) } })} placeholder="07ABCDE1234F1Z5" className={cn(input, "uppercase")} /></Field>
            <Field label="Legal business name" hint="As on your GST certificate"><input value={s.tax.legalName} onChange={(e) => setS({ ...s, tax: { ...s.tax, legalName: e.target.value } })} placeholder={s.name} className={input} /></Field>
            <Field label="GST rate on your products">
              <div className="grid grid-cols-6 gap-1.5">
                {[0, 3, 5, 12, 18, 28].map((r) => <button type="button" key={r} onClick={() => setS({ ...s, tax: { ...s.tax, rate: r } })} className={cn("rounded-xl border py-2.5 text-sm font-semibold", s.tax.rate === r ? "border-foreground bg-foreground text-background" : "border-border")}>{r}%</button>)}
              </div>
            </Field>
            <Field label="HSN code (optional)" hint="e.g. 6204 for women's garments"><input value={s.tax.hsn} onChange={(e) => setS({ ...s, tax: { ...s.tax, hsn: e.target.value.replace(/\D/g, "").slice(0, 8) } })} inputMode="numeric" className={input} /></Field>
            <Field label="Invoice number prefix"><input value={s.tax.invoicePrefix} onChange={(e) => setS({ ...s, tax: { ...s.tax, invoicePrefix: e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, "").slice(0, 8) } })} className={cn(input, "uppercase")} /></Field>
          </div>
          <Toggle on={s.tax.inclusive} onChange={(v) => setS({ ...s, tax: { ...s.tax, inclusive: v } })} label="Prices include GST" sub={s.tax.inclusive ? "Recommended. ₹1,180 price = ₹1,000 + ₹180 GST on the invoice." : "GST is added on top of your prices at checkout."} />
          {!s.tax.gstin && s.tax.rate > 0 && <p className="rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-700">Add your GSTIN — without it invoices won't show GST.</p>}
        </div>
      )}

      {section === "pages" && (
        <div className="space-y-3">
          <p className="px-1 text-sm text-muted">Each page starts with ready-made text using your store name — edit it to match how you work. Off = hidden from your footer.</p>
          {(Object.keys(TITLES) as PageKey[]).map((k) => (
            <div key={k} className={cn(card, "space-y-3 p-4")}>
              <Toggle on={s.pages[k].on} onChange={(v) => setS({ ...s, pages: { ...s.pages, [k]: { ...s.pages[k], on: v } } })} label={TITLES[k]} />
              {s.pages[k].on && <textarea value={s.pages[k].content || s.pageDefaults?.[k] || ""} onChange={(e) => setS({ ...s, pages: { ...s.pages, [k]: { ...s.pages[k], content: e.target.value } } })} rows={7} placeholder={`Write your ${TITLES[k].toLowerCase()}…`} className={cn(input, "resize-y text-sm")} />}
            </div>
          ))}
        </div>
      )}

      {section === "reviews" && (
        <div className="space-y-3">
          <Toggle on={tm.on} onChange={(v) => setTm({ on: v })} label="Show testimonials on my store" sub={tm.on ? `${tm.items.filter((t) => t.on).length} visible on your home page` : "Off — the section is hidden from shoppers"} />
          {tm.items.map((t, i) => (
            <div key={t.id} className={cn(card, "space-y-3 p-4", !t.on && "opacity-70")}>
              <div className="flex items-center justify-between gap-3">
                <p className="text-xs font-bold tracking-[2px] text-muted">REVIEW {i + 1}</p>
                <div className="flex items-center gap-2">
                  <button type="button" onClick={() => setItem(t.id, { on: !t.on })} className={cn("rounded-full px-3 py-1.5 text-xs font-bold", t.on ? "bg-emerald-500/10 text-emerald-600" : "bg-foreground/5 text-muted")}>{t.on ? "Visible" : "Hidden"}</button>
                  <button type="button" onClick={() => setTm({ items: tm.items.filter((x) => x.id !== t.id) })} aria-label="Delete review" className="grid size-8 place-items-center rounded-full text-red-500 hover:bg-red-500/10"><Trash2 className="size-4" /></button>
                </div>
              </div>
              <div className="grid gap-3 sm:grid-cols-2">
                <input value={t.name} onChange={(e) => setItem(t.id, { name: e.target.value })} placeholder="Customer name" className={input} />
                <input value={t.place} onChange={(e) => setItem(t.id, { place: e.target.value })} placeholder="City (optional)" className={input} />
              </div>
              <textarea value={t.text} onChange={(e) => setItem(t.id, { text: e.target.value })} rows={3} placeholder="What did they say?" className={cn(input, "resize-y text-sm")} />
              <div className="flex items-center gap-1">
                {[1, 2, 3, 4, 5].map((n) => <button type="button" key={n} onClick={() => setItem(t.id, { rating: n })} aria-label={`${n} stars`} className="p-1"><Star className={cn("size-5", n <= t.rating ? "fill-amber-400 text-amber-400" : "text-foreground/20")} /></button>)}
              </div>
            </div>
          ))}
          {tm.items.length < 30 && (
            <button type="button" onClick={() => setTm({ items: [...tm.items, { id: `t${Date.now().toString(36)}`, name: "", place: "", text: "", rating: 5, on: true }] })} className="flex w-full items-center justify-center gap-2 rounded-[1.6rem] border-2 border-dashed border-border py-4 text-sm font-semibold text-muted transition hover:border-foreground/30 hover:text-foreground"><Plus className="size-4" /> Add a testimonial</button>
          )}
        </div>
      )}

      {section === "delivery" && (
        <div className="space-y-4">
          <div className={cn(card, "space-y-4 p-5")}>
            <div><p className="font-display text-lg font-bold">Delivery charge by payment method</p><p className="text-sm text-muted">Charge more for Cash on Delivery (higher courier cost & returns) and less for prepaid. 0 = free.</p></div>
            <div className="grid grid-cols-2 gap-1 rounded-full border border-border p-1 text-[13px] font-semibold">
              {([[true, "Per item (× quantity)"], [false, "Once per order"]] as [boolean, string][]).map(([v, l]) => (
                <button key={l} type="button" onClick={() => setShip({ ...ship, perItem: v })} className={cn("rounded-full py-2", (ship.perItem !== false) === v ? "bg-foreground text-background" : "text-muted")}>{l}</button>
              ))}
            </div>
            {([["cod", "Cash on delivery", "Most couriers charge extra for COD"], ["upi", "UPI transfer", "Shopper pays to your UPI / QR"], ["razorpay", "Online (Razorpay)", "Cards, UPI, net banking"]] as [Exclude<keyof Ship, "perItem" | "returns">, string, string][]).map(([k, l, d]) => (
              <div key={k} className="grid grid-cols-[1fr_8.5rem] items-center gap-3 sm:grid-cols-[1fr_11rem]">
                <span><span className="block text-[15px] font-semibold">{l}</span><span className="block text-xs text-muted">{d}</span></span>
                {money(k)}
              </div>
            ))}
          </div>
          <div className={cn(card, "grid gap-4 p-5 sm:grid-cols-2")}>
            <Field label="Free delivery above" hint="Applies to every payment method. 0 = never free.">{money("freeAbove")}</Field>
            <Field label="Minimum order value" hint="Orders below this can't be placed. 0 = no minimum.">{money("minOrder")}</Field>
          </div>
          <p className="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">
            Shoppers will see: {(["cod", "upi", "razorpay"] as const).map((k) => `${k === "cod" ? "COD" : k === "upi" ? "UPI" : "Online"} ${ship[k] ? `₹${ship[k]}${ship.perItem !== false ? " per item" : ""}` : "free"}`).join(" · ")}{ship.freeAbove ? ` — FREE delivery above ₹${ship.freeAbove.toLocaleString("en-IN")}` : ""}{ship.minOrder ? ` · minimum order ₹${ship.minOrder.toLocaleString("en-IN")}` : ""}. Update your announcement bar in Storefront to match.
          </p>

          <div className={cn(card, "space-y-4 p-5")}>
            <div>
              <p className="font-display text-lg font-bold">Customer returns</p>
              <p className="text-sm text-muted">Let shoppers request a return from My orders after delivery — with a reason and a short note.</p>
            </div>
            <Toggle
              on={Boolean(ship.returns?.on)}
              onChange={(v) => setShip({ ...ship, returns: { on: v, days: ship.returns?.days || 7 } })}
              label="Allow return requests"
              sub={ship.returns?.on ? `Open for ${ship.returns?.days || 7} day${(ship.returns?.days || 7) === 1 ? "" : "s"} after delivery` : "Off — customers won't see a return button"}
            />
            {ship.returns?.on && (
              <Field label="Return window (days)" hint="Counted from the day you mark the order delivered.">
                <div className="flex items-center gap-2">
                  {[3, 7, 10, 14, 30].map((d) => (
                    <button
                      key={d}
                      type="button"
                      onClick={() => setShip({ ...ship, returns: { on: true, days: d } })}
                      className={cn("min-w-12 rounded-xl border px-3 py-2.5 text-sm font-semibold", (ship.returns?.days || 7) === d ? "border-foreground bg-foreground text-background" : "border-border")}
                    >
                      {d}
                    </button>
                  ))}
                  <label className="ml-1 flex items-center rounded-xl border border-border bg-background px-3 focus-within:border-foreground/40">
                    <input
                      inputMode="numeric"
                      value={ship.returns?.days || 7}
                      onChange={(e) => setShip({ ...ship, returns: { on: true, days: Math.min(60, Math.max(1, Number(e.target.value.replace(/\D/g, "")) || 7)) } })}
                      className="w-14 bg-transparent py-2.5 text-center text-[15px] outline-none"
                    />
                    <span className="text-xs text-muted">days</span>
                  </label>
                </div>
              </Field>
            )}
          </div>
        </div>
      )}

      <div className="sticky bottom-20 z-20 sm:bottom-4">
        {msg && <p className={cn("mb-2 rounded-2xl px-4 py-2.5 text-sm font-medium", msg.ok ? "bg-emerald-500/10 text-emerald-600" : "bg-red-500/10 text-red-500")}>{msg.t}</p>}
        <button onClick={save} disabled={busy} className={cn(btnDark, "w-full py-3.5 shadow-xl")}>{busy ? <Loader2 className="size-4 animate-spin" /> : "Save"}</button>
      </div>
    </div>
  );
}
