"use client";
import { useState } from "react";
import { Lock, Loader2, Plus, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, btnLight, card, Field, ImagePick, input, Toggle } from "./ui";
import { GST_STATES, stateName } from "@/lib/gst-states";
import { clothingGstClassPreset, describeGstClass, type GstClass } from "@/lib/gst-classes";
import { DEFAULT_ORIGIN_STATE, defaultZones, type ShippingZone } from "@/lib/shipping-zones";
import { MailTemplatesEditor } from "@/components/seller/mail-templates";
import { hydrateMailTemplates, type MailTemplate, type MailTemplateKey } from "@/lib/mail-templates";

type PageKey = "privacy" | "terms" | "refund" | "shipping";
export type S = {
  id: number; code: string; handle: string; name: string; tagline: string; about: string; logo_key: string | null; banner_key: string | null; size_chart_key?: string | null;
  contact: { phone?: string; whatsapp?: string; email?: string; address?: string; instagram?: string; facebook?: string; youtube?: string; pinterest?: string; x?: string };
  pages: Record<PageKey, { on: boolean; content: string }>;
  payments: { cod: boolean; upi: { on: boolean; vpa: string; qr_key: string | null }; razorpay: { on: boolean; key_id: string; hasSecret: boolean } };
  planName: string; limit: number | null; plan_expires_at: string | null; razorpayAllowed: boolean;
  tax: { gstin: string; legalName: string; rate: number; inclusive: boolean; hsn: string; invoicePrefix: string; classes?: GstClass[] };
  testimonials: { on: boolean; items: Testi[] };
  pageDefaults?: Record<PageKey, string>;
  storefront?: {
    shipping: Ship;
    guestCheckout?: boolean;
    reviews?: ReviewCfg;
    pixels?: { meta: string; ga: string };
    catalog?: { trashRetentionDays: number };
    googleLogin?: { enabled: boolean };
    email?: { orderAlerts: boolean; fromName: string; templates?: Record<string, { enabled: boolean; subject: string; html: string; text: string }> };
  };
};
type SettingsSection = "profile" | "payments" | "pages" | "tax" | "reviews" | "delivery" | "catalog" | "pixels" | "google" | "smtp";
type Ship = {
  cod: number; upi: number; razorpay: number; freeAbove: number; minOrder: number; perItem?: boolean;
  returns?: { on: boolean; days: number };
  originState?: string; zonesEnabled?: boolean; zones?: ShippingZone[];
};
type ReviewWho = "anyone" | "customers" | "verified";
type ReviewCfg = { enabled: boolean; who: ReviewWho; autoApprove: boolean; autoApproveHighOnly: boolean; verifiedBadge: boolean };
type Testi = { id: string; name: string; place: string; text: string; rating: number; on: boolean };
const TITLES: Record<PageKey, string> = { privacy: "Privacy Policy", terms: "Terms & Conditions", refund: "Refund & Exchange Policy", shipping: "Shipping Policy" };
const WHO_OPTS: { id: ReviewWho; label: string; sub: string }[] = [
  { id: "anyone", label: "Anyone", sub: "Guests enter a name and email — no account needed" },
  { id: "customers", label: "Logged-in customers", sub: "Must have an account; purchase not required" },
  { id: "verified", label: "Verified buyers only", sub: "Only customers with a delivered order for that product" },
];

export function SettingsPanel({ store, setStore, section }: { store: S; setStore: (s: S) => void; section: SettingsSection }) {
  const [s, setS] = useState(store);
  const [secret, setSecret] = useState("");
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [pixels, setPixels] = useState({ meta: store.storefront?.pixels?.meta ?? "", ga: store.storefront?.pixels?.ga ?? "" });
  const [trashDays, setTrashDays] = useState(Math.min(365, Math.max(1, Number(store.storefront?.catalog?.trashRetentionDays) || 30)));
  const [googleOn, setGoogleOn] = useState(store.storefront?.googleLogin?.enabled !== false);
  const [mailTemplates, setMailTemplates] = useState<Record<MailTemplateKey, MailTemplate>>(() => hydrateMailTemplates(store.storefront?.email?.templates));
  const [emailPref, setEmailPref] = useState({
    orderAlerts: store.storefront?.email?.orderAlerts !== false,
    fromName: store.storefront?.email?.fromName ?? "",
  });
  const c = (k: keyof S["contact"], v: string) => setS({ ...s, contact: { ...s.contact, [k]: v } });
  const [ship, setShip] = useState<Ship>(() => {
    const d = store.storefront?.shipping ?? { cod: 0, upi: 0, razorpay: 0, freeAbove: 0, minOrder: 0 };
    return {
      ...d,
      returns: { on: Boolean(d.returns?.on), days: Math.min(60, Math.max(1, Number(d.returns?.days) || 7)) },
      originState: d.originState && /^\d{2}$/.test(d.originState) ? d.originState : DEFAULT_ORIGIN_STATE,
      zonesEnabled: Boolean(d.zonesEnabled),
      zones: Array.isArray(d.zones) ? d.zones : [],
    };
  });
  const setZone = (id: string, patch: Partial<ShippingZone>) =>
    setShip({ ...ship, zones: (ship.zones ?? []).map((z) => (z.id === id ? { ...z, ...patch } : z)) });
  const removeZone = (id: string) => setShip({ ...ship, zones: (ship.zones ?? []).filter((z) => z.id !== id) });
  const addZone = () => {
    const n = (ship.zones?.length ?? 0) + 1;
    setShip({
      ...ship,
      zonesEnabled: true,
      zones: [...(ship.zones ?? []), {
        id: `zone-${Date.now().toString(36)}`, name: `Zone ${n}`, sort: n * 10,
        states: [], pinPrefixes: [], cities: [], catchAll: false,
        cod: ship.cod, upi: ship.upi, razorpay: ship.razorpay, freeAbove: null,
      }],
    });
  };
  const applyDelhiPreset = () => {
    const zones = defaultZones().map((z) =>
      z.id === "delhi-ncr"
        ? { ...z, cod: Math.min(ship.cod, 49) || 49, upi: Math.min(ship.upi, 29) || 29, razorpay: Math.min(ship.razorpay, 29) || 29 }
        : { ...z, cod: ship.cod || 79, upi: ship.upi || 49, razorpay: ship.razorpay || 49 },
    );
    setShip({ ...ship, zonesEnabled: true, originState: DEFAULT_ORIGIN_STATE, zones });
  };
  const [guestCheckout, setGuestCheckout] = useState(store.storefront?.guestCheckout !== false);
  const [rev, setRev] = useState<ReviewCfg>(() => {
    const r = store.storefront?.reviews;
    return {
      enabled: r?.enabled !== false,
      who: r?.who === "anyone" || r?.who === "customers" || r?.who === "verified" ? r.who : "verified",
      autoApprove: Boolean(r?.autoApprove),
      autoApproveHighOnly: Boolean(r?.autoApproveHighOnly),
      verifiedBadge: r?.verifiedBadge !== false,
    };
  });
  const money = (k: "cod" | "upi" | "razorpay" | "freeAbove" | "minOrder") => <label className="flex items-center rounded-2xl border border-border bg-background px-4 focus-within:border-foreground/40"><span className="text-muted">₹</span><input inputMode="numeric" value={ship[k] || ""} onChange={(e) => setShip({ ...ship, [k]: Number(e.target.value.replace(/[^\d.]/g, "")) || 0 })} placeholder="0" className="w-full bg-transparent px-2 py-3 text-[15px] outline-none" /></label>;

  async function save() {
    setBusy(true); setMsg(null);
    const body =
      section === "profile" ? { name: s.name, tagline: s.tagline, logo_key: s.logo_key, banner_key: s.banner_key, size_chart_key: s.size_chart_key ?? null, contact: s.contact }
      : section === "tax" ? { tax: s.tax }
      : section === "reviews" ? { reviews: rev }
      : section === "delivery" ? { shipping: ship, guestCheckout }
      : section === "payments" ? { payments: { cod: s.payments.cod, upi: s.payments.upi, razorpay: { on: s.payments.razorpay.on, key_id: s.payments.razorpay.key_id, key_secret: secret } } }
      : section === "pixels" ? { pixels }
      : section === "catalog" ? { catalog: { trashRetentionDays: trashDays } }
      : section === "google" ? { googleLogin: { enabled: googleOn } }
      : section === "smtp" ? { email: { ...emailPref, templates: mailTemplates } }
      : { pages: s.pages };
    const r = await api<{ store: S }>("/api/store/settings", "PATCH", body);
    setBusy(false);
    if (r.ok) {
      setStore(r.data.store);
      setS(r.data.store);
      setSecret("");
      if (r.data.store.storefront?.pixels) setPixels({ meta: r.data.store.storefront.pixels.meta ?? "", ga: r.data.store.storefront.pixels.ga ?? "" });
      if (r.data.store.storefront?.catalog?.trashRetentionDays) setTrashDays(r.data.store.storefront.catalog.trashRetentionDays);
      if (r.data.store.storefront?.googleLogin) setGoogleOn(r.data.store.storefront.googleLogin.enabled !== false);
      if (r.data.store.storefront?.email) {
        setEmailPref({ orderAlerts: r.data.store.storefront.email.orderAlerts !== false, fromName: r.data.store.storefront.email.fromName ?? "" });
        setMailTemplates(hydrateMailTemplates(r.data.store.storefront.email.templates));
      }
      setMsg({ ok: true, t: "Saved — your store is updated." });
    } else setMsg({ ok: false, t: r.data.error || "Could not save." });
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
          <div className={cn(card, "space-y-3 p-5")}>
            <div>
              <p className="font-display text-lg font-bold">Size chart</p>
              <p className="text-sm text-muted">One image for every product by default. A product can override it in the product editor.</p>
            </div>
            <div className="max-w-xs">
              <ImagePick label="Common size chart" kind="banner" aspect="aspect-[3/4]" value={s.size_chart_key ?? null} onChange={(k) => setS({ ...s, size_chart_key: k })} />
            </div>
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

      {section === "tax" && (() => {
        const gstin = s.tax.gstin.trim().toUpperCase();
        const rate = s.tax.rate;
        const ready = gstin.length > 0 && rate > 0;
        const sellerState = gstin.slice(0, 2);
        const r2 = (n: number) => Math.round(n * 100) / 100;
        const money = (n: number) => `₹${r2(n).toLocaleString("en-IN", { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
        const sample = s.tax.inclusive ? 1180 : 1000;
        const taxable = r2(s.tax.inclusive ? sample / (1 + rate / 100) : sample);
        const gst = r2(s.tax.inclusive ? sample - taxable : sample * rate / 100);
        const cgst = r2((taxable * rate) / 200);
        const sgst = r2(gst - cgst);
        return (
          <div className="space-y-4">
            <div className={cn(card, "space-y-4 p-5")}>
              <div>
                <p className="text-xs font-bold tracking-wide text-muted uppercase">Step 1</p>
                <p className="font-display text-lg font-bold">Your GST details</p>
                <p className="text-sm text-muted">Fill these two things. We handle CGST / SGST / IGST on checkout and invoices — you don’t set them separately.</p>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="GSTIN" hint="15 characters from your GST certificate. First 2 digits = your state.">
                  <input value={s.tax.gstin} onChange={(e) => setS({ ...s, tax: { ...s.tax, gstin: e.target.value.toUpperCase().slice(0, 15) } })} placeholder="07ABCDE1234F1Z5" className={cn(input, "uppercase")} autoComplete="off" />
                </Field>
                <Field label="Legal business name" hint="As on your GST certificate">
                  <input value={s.tax.legalName} onChange={(e) => setS({ ...s, tax: { ...s.tax, legalName: e.target.value } })} placeholder={s.name} className={input} />
                </Field>
              </div>
            </div>

            <div className={cn(card, "space-y-4 p-5")}>
              <div>
                <p className="text-xs font-bold tracking-wide text-muted uppercase">Step 2</p>
                <p className="font-display text-lg font-bold">Tax rate on products</p>
                <p className="text-sm text-muted">Pick the slab you charge. A product can override this in the product editor.</p>
              </div>
              <div className="grid grid-cols-6 gap-1.5">
                {[0, 3, 5, 12, 18, 28].map((r) => (
                  <button type="button" key={r} onClick={() => setS({ ...s, tax: { ...s.tax, rate: r } })} className={cn("rounded-xl border py-2.5 text-sm font-semibold", s.tax.rate === r ? "border-foreground bg-foreground text-background" : "border-border")}>{r}%</button>
                ))}
              </div>
              <Toggle on={s.tax.inclusive} onChange={(v) => setS({ ...s, tax: { ...s.tax, inclusive: v } })} label="Prices already include GST" sub={s.tax.inclusive ? "Recommended. Shopper total stays the same; invoice shows the tax inside." : "GST is added on top at checkout."} />
            </div>

            <div className={cn(card, "space-y-4 p-5")}>
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <p className="text-xs font-bold tracking-wide text-muted uppercase">Step 3 · optional</p>
                  <p className="font-display text-lg font-bold">GST classes</p>
                  <p className="text-sm text-muted">Assign products to a class (e.g. Clothing). When GST slabs change, update the class once — every linked product follows. Optional price rule: ≤₹2500 → 5%, above → 18%.</p>
                </div>
                <div className="flex flex-wrap gap-2">
                  <button
                    type="button"
                    className={cn(btnLight, "!py-2 text-xs")}
                    onClick={() => {
                      const cur = s.tax.classes ?? [];
                      if (cur.some((c) => c.id === "clothing")) return;
                      setS({ ...s, tax: { ...s.tax, classes: [...cur, clothingGstClassPreset()] } });
                    }}
                  >
                    Clothing 5%/18% preset
                  </button>
                  <button
                    type="button"
                    className={cn(btnLight, "!py-2 text-xs")}
                    onClick={() => {
                      const n = (s.tax.classes?.length ?? 0) + 1;
                      setS({
                        ...s,
                        tax: {
                          ...s.tax,
                          classes: [...(s.tax.classes ?? []), { id: `c${n}`, name: `Class ${n}`, rate: 5, threshold: null, rateAbove: null }],
                        },
                      });
                    }}
                  >
                    <Plus className="size-3.5" /> Add class
                  </button>
                </div>
              </div>
              {(s.tax.classes ?? []).length === 0 && (
                <p className="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">No classes yet — products use the store default rate above, or a fixed % in the product editor.</p>
              )}
              <div className="space-y-3">
                {(s.tax.classes ?? []).map((c) => (
                  <div key={c.id} className="space-y-3 rounded-2xl border border-border p-4">
                    <div className="flex items-start gap-2">
                      <input
                        value={c.name}
                        onChange={(e) => setS({
                          ...s,
                          tax: { ...s.tax, classes: (s.tax.classes ?? []).map((x) => x.id === c.id ? { ...x, name: e.target.value } : x) },
                        })}
                        className={cn(input, "flex-1 py-2.5 font-semibold")}
                        placeholder="Class name (e.g. Clothing)"
                      />
                      <button
                        type="button"
                        onClick={() => setS({ ...s, tax: { ...s.tax, classes: (s.tax.classes ?? []).filter((x) => x.id !== c.id) } })}
                        className="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10"
                        aria-label="Remove class"
                      >
                        <Trash2 className="size-4" />
                      </button>
                    </div>
                    <div>
                      <p className="mb-1.5 text-[13px] font-semibold">Rate</p>
                      <div className="grid grid-cols-6 gap-1.5">
                        {[0, 3, 5, 12, 18, 28].map((r) => (
                          <button
                            type="button"
                            key={r}
                            onClick={() => setS({
                              ...s,
                              tax: { ...s.tax, classes: (s.tax.classes ?? []).map((x) => x.id === c.id ? { ...x, rate: r } : x) },
                            })}
                            className={cn("rounded-xl border py-2 text-sm font-semibold", c.rate === r ? "border-foreground bg-foreground text-background" : "border-border")}
                          >
                            {r}%
                          </button>
                        ))}
                      </div>
                    </div>
                    <label className="flex items-center gap-2 text-sm font-semibold">
                      <input
                        type="checkbox"
                        className="accent-black"
                        checked={c.threshold != null && c.rateAbove != null}
                        onChange={(e) => setS({
                          ...s,
                          tax: {
                            ...s.tax,
                            classes: (s.tax.classes ?? []).map((x) => x.id === c.id
                              ? (e.target.checked
                                ? { ...x, threshold: x.threshold ?? 2500, rateAbove: x.rateAbove ?? 18 }
                                : { ...x, threshold: null, rateAbove: null })
                              : x),
                          },
                        })}
                      />
                      Higher rate when price is above a limit
                    </label>
                    {c.threshold != null && c.rateAbove != null && (
                      <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Price above (₹)" hint="Unit sale price. e.g. 2500 for apparel">
                          <label className="flex items-center rounded-2xl border border-border bg-background px-3 focus-within:border-foreground/40">
                            <span className="text-muted">₹</span>
                            <input
                              inputMode="numeric"
                              value={c.threshold}
                              onChange={(e) => {
                                const n = Number(e.target.value.replace(/[^\d.]/g, "")) || 0;
                                setS({
                                  ...s,
                                  tax: { ...s.tax, classes: (s.tax.classes ?? []).map((x) => x.id === c.id ? { ...x, threshold: n } : x) },
                                });
                              }}
                              className="w-full bg-transparent px-2 py-2.5 outline-none"
                            />
                          </label>
                        </Field>
                        <div>
                          <p className="mb-1.5 text-[13px] font-semibold">Rate above that price</p>
                          <div className="grid grid-cols-6 gap-1.5">
                            {[0, 3, 5, 12, 18, 28].map((r) => (
                              <button
                                type="button"
                                key={r}
                                onClick={() => setS({
                                  ...s,
                                  tax: { ...s.tax, classes: (s.tax.classes ?? []).map((x) => x.id === c.id ? { ...x, rateAbove: r } : x) },
                                })}
                                className={cn("rounded-xl border py-2 text-sm font-semibold", c.rateAbove === r ? "border-foreground bg-foreground text-background" : "border-border")}
                              >
                                {r}%
                              </button>
                            ))}
                          </div>
                        </div>
                      </div>
                    )}
                    <p className="text-xs text-muted">{describeGstClass(c)}</p>
                  </div>
                ))}
              </div>
            </div>

            <div className={cn(card, "space-y-4 p-5")}>
              <div>
                <p className="text-xs font-bold tracking-wide text-muted uppercase">Step 4 · optional</p>
                <p className="font-display text-lg font-bold">Invoice extras</p>
              </div>
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="HSN code" hint="e.g. 6204 for garments">
                  <input value={s.tax.hsn} onChange={(e) => setS({ ...s, tax: { ...s.tax, hsn: e.target.value.replace(/\D/g, "").slice(0, 8) } })} inputMode="numeric" className={input} />
                </Field>
                <Field label="Invoice number prefix">
                  <input value={s.tax.invoicePrefix} onChange={(e) => setS({ ...s, tax: { ...s.tax, invoicePrefix: e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, "").slice(0, 8) } })} className={cn(input, "uppercase")} />
                </Field>
              </div>
            </div>

            <div className={cn(card, "space-y-3 p-5")}>
              <p className="font-display text-lg font-bold">What shoppers will see</p>
              <ol className="list-decimal space-y-2 pl-5 text-sm text-muted">
                <li>Customer in <span className="font-semibold text-foreground">your state</span> → invoice shows <span className="font-semibold text-foreground">CGST + SGST</span> (half the rate each).</li>
                <li>Customer in <span className="font-semibold text-foreground">another state</span> → invoice shows <span className="font-semibold text-foreground">IGST</span> (full rate).</li>
                <li>Delivery charge is taxed with the goods. State comes from the checkout address.</li>
              </ol>
              {!ready && (
                <p className="rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800">
                  To turn this on: enter GSTIN, pick a rate above 0%, then Save.
                </p>
              )}
              {ready && (
                <div className="rounded-2xl border border-border p-4 text-sm">
                  <p className="text-xs font-semibold tracking-wide text-muted uppercase">Example for a ₹{sample.toLocaleString("en-IN")} order</p>
                  <p className="mt-2 font-semibold">
                    Your state: {stateName(sellerState) || sellerState}<br />
                    Same state → CGST {money(cgst)} + SGST {money(sgst)}<br />
                    Other state → IGST {money(gst)}
                  </p>
                </div>
              )}
            </div>
          </div>
        );
      })()}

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
        <div className="space-y-4">
          <div className={cn(card, "space-y-4 p-5")}>
            <div>
              <p className="font-display text-lg font-bold">Product reviews</p>
              <p className="text-sm text-muted">Control who can leave a review on product pages. Home-page testimonials stay under Storefront → Reviews.</p>
            </div>
            <Toggle
              on={rev.enabled}
              onChange={(v) => setRev({ ...rev, enabled: v })}
              label="Enable reviews"
              sub={rev.enabled ? "On — review form and list show on product pages" : "Off — form and list are hidden from shoppers"}
            />
          </div>

          {rev.enabled && (
            <>
              <div className={cn(card, "space-y-3 p-5")}>
                <div>
                  <p className="font-semibold">Who can review</p>
                  <p className="text-xs text-muted">Enforced on the server, not only in the UI.</p>
                </div>
                <div className="space-y-2">
                  {WHO_OPTS.map((o) => (
                    <button
                      key={o.id}
                      type="button"
                      onClick={() => setRev({ ...rev, who: o.id })}
                      className={cn(
                        "flex w-full flex-col rounded-2xl border px-4 py-3.5 text-left transition",
                        rev.who === o.id ? "border-foreground bg-foreground/[.04]" : "border-border hover:border-foreground/30",
                      )}
                    >
                      <span className="text-[15px] font-semibold">{o.label}</span>
                      <span className="mt-0.5 text-xs text-muted">{o.sub}</span>
                    </button>
                  ))}
                </div>
              </div>

              <div className={cn(card, "space-y-4 p-5")}>
                <Toggle
                  on={rev.autoApprove}
                  onChange={(v) => setRev({ ...rev, autoApprove: v, autoApproveHighOnly: v ? rev.autoApproveHighOnly : false })}
                  label="Auto-approve reviews"
                  sub={rev.autoApprove ? "New reviews publish on the product page instantly" : "Off — new reviews wait in Buyer reviews until you approve"}
                />
                {rev.autoApprove && (
                  <Toggle
                    on={rev.autoApproveHighOnly}
                    onChange={(v) => setRev({ ...rev, autoApproveHighOnly: v })}
                    label="Only auto-approve 4–5 star"
                    sub="1–3 star reviews still need your approval"
                  />
                )}
              </div>

              <div className={cn(card, "space-y-3 p-5")}>
                <Toggle
                  on={rev.verifiedBadge}
                  onChange={(v) => setRev({ ...rev, verifiedBadge: v })}
                  label="Show “Verified buyer” badge"
                  sub="On reviews linked to a delivered order"
                />
                <p className="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">
                  Moderate submissions in <a href="/seller/reviews" className="font-semibold text-foreground underline underline-offset-4">Buyer reviews</a>.
                </p>
              </div>
            </>
          )}
        </div>
      )}

      {section === "pixels" && (
        <div className={cn(card, "space-y-3 p-5")}>
          <Field label="Meta Pixel ID" hint="15–16 digits from Events Manager">
            <input inputMode="numeric" value={pixels.meta} onChange={(e) => setPixels({ ...pixels, meta: e.target.value.replace(/\D/g, "").slice(0, 20) })} placeholder="e.g. 1234567890123456" className={input} />
          </Field>
          <Field label="Google Analytics (GA4)" hint="Looks like G-XXXXXXXXXX">
            <input value={pixels.ga} onChange={(e) => setPixels({ ...pixels, ga: e.target.value.toUpperCase().trim().slice(0, 20) })} placeholder="G-XXXXXXXXXX" className={input} />
          </Field>
          <p className="text-xs text-muted">Same IDs as Storefront → More. Saved here update your live store tracking.</p>
        </div>
      )}

      {section === "catalog" && (
        <div className={cn(card, "space-y-4 p-5")}>
          <div className="flex items-start gap-3">
            <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#0a0f1f] text-white"><Trash2 className="size-5" /></span>
            <div>
              <p className="font-display text-lg font-bold">Blog &amp; News Trash</p>
              <p className="text-sm text-muted">Trashed posts stay recoverable, then auto permanent-delete after this many days.</p>
            </div>
          </div>
          <div className="max-w-xs">
            <Field label="Keep in Trash (days)" hint="Default 30 · max 365">
              <input type="number" min={1} max={365} value={trashDays} onChange={(e) => setTrashDays(Math.min(365, Math.max(1, Number(e.target.value) || 1)))} className={input} />
            </Field>
          </div>
          <a href="/seller/posts?chip=trash" className="inline-flex items-center gap-1.5 text-sm font-semibold text-accent">Open Blog &amp; News Trash →</a>
        </div>
      )}

      {section === "google" && (
        <div className={cn(card, "space-y-3 p-5")}>
          <p className="text-sm text-muted">Optional. Uses Vishnuit&apos;s Google login for shoppers on your store. Off = email/password only on your login page.</p>
          <Toggle on={googleOn} onChange={setGoogleOn} label="Enable Google login" sub={googleOn ? "Shoppers can Continue with Google (when platform Google is on)" : "Hidden on your store login"} />
        </div>
      )}

      {section === "smtp" && (
        <div className="space-y-4">
          <div className={cn(card, "space-y-3 p-5")}>
            <p className="text-sm text-muted">On Vishnuit catalog, order emails are sent by the platform (Resend). Set your alert inbox under Profile → Email. Ashwa self-host uses full SMTP instead.</p>
            <Toggle on={emailPref.orderAlerts} onChange={(v) => setEmailPref({ ...emailPref, orderAlerts: v })} label="Email me on new orders" sub={emailPref.orderAlerts ? `Alerts go to ${s.contact.email || "Profile → Email"}` : "Off — no new-order email"} />
            <Field label="From name (shown to shoppers)" hint="Leave empty to use your store name">
              <input value={emailPref.fromName} onChange={(e) => setEmailPref({ ...emailPref, fromName: e.target.value.slice(0, 120) })} placeholder={s.name || "Your store"} className={input} />
            </Field>
          </div>
          <div>
            <p className="mb-2 font-display text-lg font-bold">Email templates</p>
            <p className="mb-3 text-sm text-muted">Edit the subject and message shoppers receive. Save to apply.</p>
            <MailTemplatesEditor value={mailTemplates} onChange={setMailTemplates} />
          </div>
        </div>
      )}

      {section === "delivery" && (
        <div className="space-y-4">
          <div className={cn(card, "space-y-4 p-5")}>
            <div>
              <p className="font-display text-lg font-bold">Ships from</p>
              <p className="text-sm text-muted">Your dispatch state (default Delhi). Used with GST for interstate vs local supply, and as the home base for zone rates.</p>
            </div>
            <select
              value={ship.originState || DEFAULT_ORIGIN_STATE}
              onChange={(e) => setShip({ ...ship, originState: e.target.value })}
              className={input}
            >
              {GST_STATES.map(([c, n]) => <option key={c} value={c}>{n} ({c})</option>)}
            </select>
          </div>

          <div className={cn(card, "space-y-4 p-5")}>
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p className="font-display text-lg font-bold">Shipping zones</p>
                <p className="text-sm text-muted">Woo-style rates by destination — e.g. cheaper in Delhi NCR, higher for Rest of India. Match order: PIN → city → state → catch-all.</p>
              </div>
              <Toggle
                on={Boolean(ship.zonesEnabled)}
                onChange={(v) => setShip({
                  ...ship,
                  zonesEnabled: v,
                  zones: v && !(ship.zones?.length) ? defaultZones() : ship.zones,
                  originState: ship.originState || DEFAULT_ORIGIN_STATE,
                })}
                label="Use zones"
                sub={ship.zonesEnabled ? "Zone rates apply at checkout" : "Flat rates below only"}
              />
            </div>
            {ship.zonesEnabled && (
              <>
                <div className="flex flex-wrap gap-2">
                  <button type="button" onClick={applyDelhiPreset} className={cn(btnLight, "!py-2 text-xs")}>Delhi NCR + Rest of India preset</button>
                  <button type="button" onClick={addZone} className={cn(btnLight, "!py-2 text-xs")}><Plus className="size-3.5" /> Add zone</button>
                </div>
                <div className="space-y-3">
                  {(ship.zones ?? []).map((z) => (
                    <div key={z.id} className="space-y-3 rounded-2xl border border-border p-4">
                      <div className="flex items-start gap-2">
                        <input value={z.name} onChange={(e) => setZone(z.id, { name: e.target.value })} className={cn(input, "flex-1 py-2.5 font-semibold")} placeholder="Zone name" />
                        <button type="button" onClick={() => removeZone(z.id)} className="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10" aria-label="Remove zone"><Trash2 className="size-4" /></button>
                      </div>
                      <label className="flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" checked={z.catchAll} onChange={(e) => setZone(z.id, { catchAll: e.target.checked })} className="accent-black" />
                        Catch-all (Rest of India — when nothing else matches)
                      </label>
                      {!z.catchAll && (
                        <>
                          <Field label="States" hint="GST codes. Tap to toggle.">
                            <div className="flex max-h-36 flex-wrap gap-1.5 overflow-y-auto rounded-xl border border-border p-2">
                              {GST_STATES.map(([c, n]) => {
                                const on = z.states.includes(c);
                                return (
                                  <button
                                    key={c}
                                    type="button"
                                    onClick={() => setZone(z.id, { states: on ? z.states.filter((x) => x !== c) : [...z.states, c] })}
                                    className={cn("rounded-full border px-2.5 py-1 text-[11px] font-semibold", on ? "border-foreground bg-foreground text-background" : "border-border text-muted")}
                                    title={n}
                                  >
                                    {n}
                                  </button>
                                );
                              })}
                            </div>
                          </Field>
                          <Field label="PIN prefixes" hint="Comma-separated, e.g. 110, 122, 121, 201 for Delhi NCR">
                            <input
                              value={z.pinPrefixes.join(", ")}
                              onChange={(e) => setZone(z.id, { pinPrefixes: e.target.value.split(/[,\s]+/).map((s) => s.replace(/\D/g, "")).filter((s) => s.length >= 2).slice(0, 40) })}
                              placeholder="110, 122, 121, 201"
                              className={input}
                            />
                          </Field>
                          <Field label="Cities (optional)" hint="Comma-separated">
                            <input
                              value={z.cities.join(", ")}
                              onChange={(e) => setZone(z.id, { cities: e.target.value.split(",").map((s) => s.trim().toLowerCase()).filter(Boolean).slice(0, 40) })}
                              placeholder="delhi, noida, gurugram"
                              className={input}
                            />
                          </Field>
                        </>
                      )}
                      <div className="grid grid-cols-3 gap-2">
                        {([["cod", "COD"], ["upi", "UPI"], ["razorpay", "Online"]] as const).map(([k, lab]) => (
                          <Field key={k} label={lab}>
                            <label className="flex items-center rounded-2xl border border-border bg-background px-3 focus-within:border-foreground/40">
                              <span className="text-muted">₹</span>
                              <input
                                inputMode="numeric"
                                value={z[k] || ""}
                                onChange={(e) => setZone(z.id, { [k]: Number(e.target.value.replace(/[^\d.]/g, "")) || 0 })}
                                className="w-full bg-transparent px-2 py-2.5 text-[15px] outline-none"
                              />
                            </label>
                          </Field>
                        ))}
                      </div>
                      <Field label="Free above (optional)" hint="Leave empty to use the store-wide free-delivery amount">
                        <label className="flex items-center rounded-2xl border border-border bg-background px-3 focus-within:border-foreground/40">
                          <span className="text-muted">₹</span>
                          <input
                            inputMode="numeric"
                            value={z.freeAbove ?? ""}
                            onChange={(e) => {
                              const t = e.target.value.replace(/[^\d.]/g, "");
                              setZone(z.id, { freeAbove: t === "" ? null : Number(t) || 0 });
                            }}
                            placeholder="Store default"
                            className="w-full bg-transparent px-2 py-2.5 text-[15px] outline-none"
                          />
                        </label>
                      </Field>
                    </div>
                  ))}
                </div>
                {(ship.zones ?? []).length > 0 && (
                  <p className="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">
                    Preview: {(ship.zones ?? []).map((z) => `${z.name} COD ₹${z.cod} / UPI ₹${z.upi}`).join(" · ")}. Origin {stateName(ship.originState || DEFAULT_ORIGIN_STATE)}.
                  </p>
                )}
              </>
            )}
          </div>

          <div className={cn(card, "space-y-4 p-5")}>
            <div>
              <p className="font-display text-lg font-bold">{ship.zonesEnabled ? "Fallback rates (when zones off / no match)" : "Delivery charge by payment method"}</p>
              <p className="text-sm text-muted">{ship.zonesEnabled ? "Still used as defaults when seeding new zones, and if a destination somehow misses every zone." : "Charge more for Cash on Delivery (higher courier cost & returns) and less for prepaid. 0 = free."}</p>
            </div>
            <div className="grid grid-cols-2 gap-1 rounded-full border border-border p-1 text-[13px] font-semibold">
              {([[true, "Per item (× quantity)"], [false, "Once per order"]] as [boolean, string][]).map(([v, l]) => (
                <button key={l} type="button" onClick={() => setShip({ ...ship, perItem: v })} className={cn("rounded-full py-2", (ship.perItem !== false) === v ? "bg-foreground text-background" : "text-muted")}>{l}</button>
              ))}
            </div>
            {([["cod", "Cash on delivery", "Most couriers charge extra for COD"], ["upi", "UPI transfer", "Shopper pays to your UPI / QR"], ["razorpay", "Online (Razorpay)", "Cards, UPI, net banking"]] as ["cod" | "upi" | "razorpay", string, string][]).map(([k, l, d]) => (
              <div key={k} className="grid grid-cols-[1fr_8.5rem] items-center gap-3 sm:grid-cols-[1fr_11rem]">
                <span><span className="block text-[15px] font-semibold">{l}</span><span className="block text-xs text-muted">{d}</span></span>
                {money(k)}
              </div>
            ))}
          </div>
          <div className={cn(card, "grid gap-4 p-5 sm:grid-cols-2")}>
            <Field label="Free delivery above" hint="Applies to every payment method (unless a zone sets its own). 0 = never free.">{money("freeAbove")}</Field>
            <Field label="Minimum order value" hint="Orders below this can't be placed. 0 = no minimum.">{money("minOrder")}</Field>
          </div>
          {!ship.zonesEnabled && (
            <p className="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">
              Shoppers will see: {(["cod", "upi", "razorpay"] as const).map((k) => `${k === "cod" ? "COD" : k === "upi" ? "UPI" : "Online"} ${ship[k] ? `₹${ship[k]}${ship.perItem !== false ? " per item" : ""}` : "free"}`).join(" · ")}{ship.freeAbove ? ` — FREE delivery above ₹${ship.freeAbove.toLocaleString("en-IN")}` : ""}{ship.minOrder ? ` · minimum order ₹${ship.minOrder.toLocaleString("en-IN")}` : ""}. Update your announcement bar in Storefront to match.
            </p>
          )}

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

          <div className={cn(card, "space-y-4 p-5")}>
            <div>
              <p className="font-display text-lg font-bold">Guest checkout</p>
              <p className="text-sm text-muted">Let shoppers place an order without logging in. Their phone or email creates an account (or maps to an existing one) so they can track orders later.</p>
            </div>
            <Toggle
              on={guestCheckout}
              onChange={setGuestCheckout}
              label="Allow guest checkout"
              sub={guestCheckout ? "On — guests can order; phone/email links the order to an account" : "Off — shoppers must log in before placing an order"}
            />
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
