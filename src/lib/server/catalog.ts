import { CATALOG_DIR } from "./s3";
import "server-only";
import { cache } from "react";
import { createCipheriv, createDecipheriv, createHash, randomBytes } from "node:crypto";
import { query, queryOne } from "./db";
import { siteUrl } from "@/lib/site";
import {
  cleanZones, DEFAULT_ORIGIN_STATE, matchShippingZone, zoneFreeAbove, zoneMethodRate,
  type ShipDest, type ShippingRules,
} from "@/lib/shipping-zones";
import { emptyAppearance, hydrateAppearance, type StoreAppearance } from "@/lib/store-appearance";
import { cleanGstClasses, type GstClass } from "@/lib/gst-classes";
export type { StoreAppearance, GstClass };

/* ---------------- plans (admin can edit prices/limits in Admin → Catalog Stores) ---------------- */
export type PlanKey = "free" | "starter" | "growth" | "premium";
/** limit = products (null = unlimited); storageMb = photos + videos the store may keep. */
export type PlanDef = { name: string; limit: number | null; price: number; razorpay: boolean; storageMb: number };
export const PLAN_KEYS: PlanKey[] = ["free", "starter", "growth", "premium"];
export const DEFAULT_PLANS: Record<PlanKey, PlanDef> = {
  free: { name: "Free", limit: 15, price: 0, razorpay: false, storageMb: 200 },
  starter: { name: "Starter", limit: 50, price: 499, razorpay: true, storageMb: 1024 },
  growth: { name: "Growth", limit: 100, price: 899, razorpay: true, storageMb: 3072 },
  premium: { name: "Premium", limit: null, price: 9999, razorpay: true, storageMb: 10240 },
};
/** Back-compat alias used for plan names. */
export const PLANS = DEFAULT_PLANS;
export const GRACE_DAYS = 15;

export type CatalogFeatures = {
  enabled: boolean;      // master switch for the whole catalog feature
  newStores: boolean;    // users may create new stores
  storefronts: boolean;  // merchant stores are visible to shoppers
  accountCard: boolean;  // "Launch your own online store" card on /account
  accountTab: boolean;   // "My Store / Create Store" tab on /account
  menuLink: boolean;     // "My store" in the header profile menu
};
export const DEFAULT_FEATURES: CatalogFeatures = { enabled: true, newStores: true, storefronts: true, accountCard: true, accountTab: true, menuLink: true };
export type CatalogConfig = { plans: Record<PlanKey, PlanDef>; gstRate: number; sellerGstin: string; sellerLegalName: string; features: CatalogFeatures };
export const getCatalogConfig = cache(async (): Promise<CatalogConfig> => {
  let db: Partial<CatalogConfig> = {};
  try {
    const row = await queryOne<{ v: unknown }>("SELECT v FROM settings WHERE k='catalog'");
    if (row) db = (typeof row.v === "string" ? JSON.parse(row.v) : row.v) as Partial<CatalogConfig>;
  } catch {}
  const plans = { ...DEFAULT_PLANS };
  for (const k of PLAN_KEYS) if (db.plans?.[k]) plans[k] = { ...DEFAULT_PLANS[k], ...db.plans[k] };
  plans.free.price = 0;
  plans.free.razorpay = false;
  const features = { ...DEFAULT_FEATURES, ...(db.features ?? {}) };
  if (!features.enabled) Object.assign(features, { newStores: false, accountCard: false, accountTab: false, menuLink: false });
  return { plans, gstRate: Number.isFinite(Number(db.gstRate)) ? Number(db.gstRate) : 18, sellerGstin: db.sellerGstin ?? "", sellerLegalName: db.sellerLegalName ?? "", features, rawFeatures: { ...DEFAULT_FEATURES, ...(db.features ?? {}) } } as CatalogConfig & { rawFeatures: CatalogFeatures };
});

/* ---------------- types ---------------- */
export type StoreContact = { phone?: string; whatsapp?: string; email?: string; address?: string; instagram?: string; facebook?: string; youtube?: string; pinterest?: string; x?: string };
export type StorePage = { on: boolean; content: string };
export type StorePages = { privacy: StorePage; terms: StorePage; refund: StorePage; shipping: StorePage };
export type StoreTax = {
  gstin: string; legalName: string; rate: number; inclusive: boolean; hsn: string; invoicePrefix: string;
  /** Named GST slabs — assign products to a class; change % once and all follow. */
  classes: GstClass[];
};
export const emptyTax = (): StoreTax => ({ gstin: "", legalName: "", rate: 0, inclusive: true, hsn: "", invoicePrefix: "INV", classes: [] });
export type Testimonial = { id: string; name: string; place: string; text: string; rating: number; on: boolean };
export type StoreTestimonials = { on: boolean; items: Testimonial[] };
export const emptyTestimonials = (): StoreTestimonials => ({ on: false, items: [] });
export const HIGHLIGHT_ICONS = ["truck", "shield", "rotate", "message", "gift", "star", "sparkles", "leaf", "badge", "clock", "package", "heart"] as const;
export type HighlightIcon = (typeof HIGHLIGHT_ICONS)[number];
export type StoreBanner = { id: string; key: string; media?: "image" | "video"; title: string; subtitle: string; cta: string; link: string };
/** Who may leave a product review on the PDP. Default matches the old hardcoded gate. */
export type ReviewWho = "anyone" | "customers" | "verified";
export type StoreReviewSettings = {
  enabled: boolean;
  who: ReviewWho;
  /** When true, new reviews publish immediately (unless highOnly filters them). */
  autoApprove: boolean;
  /** With autoApprove: only 4–5★ go live; lower ratings stay pending. */
  autoApproveHighOnly: boolean;
  /** Show a "Verified buyer" badge on reviews tied to a delivered order. */
  verifiedBadge: boolean;
};
export const emptyReviewSettings = (): StoreReviewSettings => ({
  enabled: true,
  who: "verified",
  autoApprove: false,
  autoApproveHighOnly: false,
  verifiedBadge: true,
});
export function hydrateReviewSettings(raw: unknown): StoreReviewSettings {
  const d = emptyReviewSettings();
  const x = (raw && typeof raw === "object" ? raw : {}) as Partial<StoreReviewSettings>;
  const who = x.who === "anyone" || x.who === "customers" || x.who === "verified" ? x.who : d.who;
  return {
    enabled: x.enabled !== false,
    who,
    autoApprove: Boolean(x.autoApprove),
    autoApproveHighOnly: Boolean(x.autoApproveHighOnly),
    verifiedBadge: x.verifiedBadge !== false,
  };
}
export type StoreFront = {
  banners: StoreBanner[]; interval: number;
  bar: { on: boolean; items: string[] };
  marquee: { on: boolean; items: string[] };
  highlights: { icon: HighlightIcon; title: string; sub: string; on: boolean }[];
  map: { on: boolean; query: string; zoom: number };
  /** home = show the "Our story" block on the home page (default on). */
  about: { images: string[]; heading: string; home: boolean };
  look: "sharp" | "minimal" | "soft";
  /** perItem: charge × quantity (default) instead of once per order. returns = customer return window after delivery. Zones = Woo-style destination rates. */
  shipping: ShippingRules;
  closed: { on: boolean; message: string };
  /**
   * Guest checkout: when on, a shopper who isn't logged in can still place an order.
   * Phone/email at checkout maps to an existing account or creates a silent one (no password yet).
   */
  guestCheckout: boolean;
  /** Product-page buyer reviews (not home-page testimonials). */
  reviews: StoreReviewSettings;
  pixels: { meta: string; ga: string };
  favicon: string | null;
  /** Optional WhatsApp / OG share image (wide JPG/PNG). Empty = first banner or logo. */
  share_image?: string | null;
  /** Storefront promotional popups (drafts stay off the shop). */
  popups: StorePopup[];
  /** Floating WhatsApp button: on/off and an optional number different from the store contact. */
  wa: { on: boolean; number: string };
  /** Ashwa-style header / footer / menus / general chrome (seller Appearance). */
  appearance: StoreAppearance;
  /** Settings → Catalog: Blog & News trash retention (days). */
  catalog: { trashRetentionDays: number };
  /** Settings → Google login: show Google on store login when platform Google is on. */
  googleLogin: { enabled: boolean };
  /** Settings → Email: seller prefs + editable templates (platform delivers on Vishnuit). */
  email: {
    orderAlerts: boolean;
    fromName: string;
    templates?: Record<string, { enabled: boolean; subject: string; html: string; text: string }>;
  };
};
export const emptyFront = (): StoreFront => ({
  banners: [], interval: 5,
  bar: { on: true, items: ["Free delivery on orders above ₹1,500"] },
  marquee: { on: true, items: [] },
  highlights: [
    { icon: "truck", title: "Cash on delivery", sub: "Pay when it arrives", on: true },
    { icon: "shield", title: "Secure checkout", sub: "100% safe payments", on: true },
    { icon: "rotate", title: "Easy returns", sub: "Hassle-free exchange", on: true },
    { icon: "message", title: "WhatsApp support", sub: "We reply fast", on: true },
  ],
  map: { on: true, query: "", zoom: 15 },
  about: { images: [], heading: "", home: true },
  look: "sharp",
  shipping: {
    cod: 79, upi: 49, razorpay: 49, freeAbove: 1500, minOrder: 0, perItem: true, returns: { on: false, days: 7 },
    originState: "07", zonesEnabled: false, zones: [],
  },
  closed: { on: false, message: "" },
  guestCheckout: true,
  reviews: emptyReviewSettings(),
  pixels: { meta: "", ga: "" },
  favicon: null,
  share_image: null,
  popups: [],
  wa: { on: true, number: "" },
  appearance: emptyAppearance(),
  catalog: { trashRetentionDays: 30 },
  googleLogin: { enabled: true },
  email: { orderAlerts: true, fromName: "", templates: {} },
});
export type StorePayments = { cod: boolean; upi: { on: boolean; vpa: string; qr_key: string | null }; razorpay: { on: boolean; key_id: string; secret_enc: string | null } };
export type Store = {
  id: number; user_id: number; code: string; handle: string; name: string; tagline: string | null;
  /** Seller's own domain (e.g. pandeyfashion.com) and whether it was last seen pointing at us. */
  domain: string | null; domain_ok: boolean;
  logo_key: string | null; banner_key: string | null; size_chart_key: string | null; about: string | null;
  contact: StoreContact; pages: StorePages; payments: StorePayments; tax: StoreTax; testimonials: StoreTestimonials; storefront: StoreFront;
  plan: PlanKey; plan_expires_at: string | null; status: string; created_at: string;
};
export type { Product } from "@/lib/catalog-types";
import type { Product } from "@/lib/catalog-types";
import { sanitizePopups, type StorePopup } from "@/lib/store-popups";
export type Category = { id: number; store_id: number; parent_id: number | null; name: string; slug: string; sort: number };

export const PAGE_KEYS = ["privacy", "terms", "refund", "shipping"] as const;
export const PAGE_TITLES: Record<(typeof PAGE_KEYS)[number], string> = {
  privacy: "Privacy Policy", terms: "Terms & Conditions", refund: "Refund & Exchange Policy", shipping: "Shipping Policy",
};
const emptyPages = (): StorePages => ({ privacy: { on: true, content: "" }, terms: { on: true, content: "" }, refund: { on: true, content: "" }, shipping: { on: true, content: "" } });
const emptyPayments = (): StorePayments => ({ cod: true, upi: { on: false, vpa: "", qr_key: null }, razorpay: { on: false, key_id: "", secret_enc: null } });

const json = <T,>(v: unknown, fallback: T): T => {
  if (v == null) return fallback;
  if (typeof v === "string") { try { return JSON.parse(v) as T; } catch { return fallback; } }
  return v as T;
};

export function hydrateFront(f: Partial<StoreFront>): StoreFront {
  const d = emptyFront();
  const look = f.look === "minimal" || f.look === "soft" ? f.look : "sharp";
  const appearance = hydrateAppearance((f as { appearance?: unknown }).appearance, look);
  return {
    banners: Array.isArray(f.banners) ? f.banners : [],
    interval: Number(f.interval) >= 2 ? Number(f.interval) : d.interval,
    bar: { ...d.bar, ...(f.bar ?? {}) },
    marquee: {
      on: f.marquee?.on !== false,
      items: Array.isArray(f.marquee?.items) ? f.marquee.items.map(String).filter(Boolean).slice(0, 12) : [],
    },
    highlights: Array.isArray(f.highlights) && f.highlights.length ? f.highlights : d.highlights,
    map: { ...d.map, ...(f.map ?? {}) },
    look: appearance.general.look || look,
    shipping: hydrateShipping(f.shipping),
    closed: { on: Boolean(f.closed?.on), message: f.closed?.message ?? "" },
    guestCheckout: f.guestCheckout !== false,
    reviews: hydrateReviewSettings(f.reviews),
    pixels: { meta: f.pixels?.meta ?? "", ga: f.pixels?.ga ?? "" },
    favicon: typeof f.favicon === "string" ? f.favicon : null,
    share_image: typeof f.share_image === "string" && f.share_image ? f.share_image : null,
    popups: sanitizePopups(f.popups),
    wa: { on: f.wa?.on !== false, number: typeof f.wa?.number === "string" ? f.wa.number : "" },
    about: { images: Array.isArray(f.about?.images) ? f.about.images.slice(0, 2) : [], heading: f.about?.heading ?? "", home: f.about?.home !== false },
    appearance,
    catalog: {
      trashRetentionDays: Math.min(365, Math.max(1, Math.round(Number((f as { catalog?: { trashRetentionDays?: unknown } }).catalog?.trashRetentionDays) || d.catalog.trashRetentionDays))),
    },
    googleLogin: { enabled: (f as { googleLogin?: { enabled?: unknown } }).googleLogin?.enabled !== false },
    email: {
      orderAlerts: (f as { email?: { orderAlerts?: unknown; fromName?: unknown; templates?: unknown } }).email?.orderAlerts !== false,
      fromName: String((f as { email?: { fromName?: unknown } }).email?.fromName ?? "").slice(0, 120),
      templates: ((f as { email?: { templates?: unknown } }).email?.templates && typeof (f as { email?: { templates?: unknown } }).email?.templates === "object"
        ? (f as { email: { templates: Record<string, unknown> } }).email.templates
        : {}) as StoreFront["email"]["templates"],
    },
  };
}

/** Ready-to-use policy text with the store's name, shown until the merchant writes their own. */
export function policyTemplate(k: (typeof PAGE_KEYS)[number], s: { name: string; contact: StoreContact }) {
  const n = s.name;
  const reach = [s.contact.email && `email ${s.contact.email}`, s.contact.phone && `call ${s.contact.phone}`, s.contact.whatsapp && `WhatsApp +${s.contact.whatsapp}`].filter(Boolean).join(", ") || "use the Contact page";
  const T: Record<(typeof PAGE_KEYS)[number], string> = {
    privacy: `${n} respects your privacy. This policy explains what we collect and how we use it.

1. What we collect
When you place an order we collect your name, phone number, email, delivery address and order details. Payments are processed by secure payment partners — we never see or store your card or UPI PIN.

2. How we use it
Only to process and deliver your order, send order updates, handle returns and answer your questions. With your consent we may send offers; you can opt out any time.

3. Sharing
We share delivery details only with our courier partners, and payment details only with our payment gateway. We never sell your data.

4. Security & retention
Your data is stored on secure servers and kept only as long as needed for orders, accounting and legal requirements.

5. Your choices
You can ask us to view, correct or delete your personal data. To do so, ${reach}.`,
    terms: `Welcome to ${n}. By browsing or buying from this store you agree to these terms.

1. Products & pricing
We try to show colours and details accurately; slight variations may occur due to screens and handmade finishes. Prices are in INR and may change without notice. Orders are confirmed only after we accept them.

2. Orders & payment
We accept the payment methods shown at checkout. For Cash on Delivery orders we may call to confirm. We can cancel an order if an item is unavailable or a pricing error occurs — any amount paid will be refunded in full.

3. Shipping
Delivery timelines are estimates and may vary by location and courier.

4. Returns
Returns and exchanges follow our Refund & Exchange Policy.

5. Use of the site
Content, images and branding on this store belong to ${n} and may not be copied without permission.

6. Contact
For any question about these terms, ${reach}.`,
    refund: `We want you to love what you buy from ${n}.

• Exchange or return within 7 days of delivery for unused items with original tags and packaging.
• Damaged, defective or wrong items: tell us within 48 hours with photos and we will replace or refund at no extra cost.
• Sale items, innerwear, jewellery and customised products are not returnable unless damaged.
• Refunds are issued to the original payment method (or bank/UPI for COD orders) within 5–7 working days after we receive and check the item.

To start a return, ${reach} with your order number.`,
    shipping: `${n} ships across India.

• Orders are packed and dispatched within 1–3 working days.
• Delivery usually takes 3–7 working days depending on your location.
• You will receive tracking details once your order ships.
• Shipping charges, if any, are shown at checkout before you pay.
• If a package is delayed or arrives damaged, ${reach} and we'll sort it out quickly.`,
  };
  return T[k];
}

export function hydrateStore(r: Record<string, unknown>): Store {
  const pages = { ...emptyPages(), ...json<Partial<StorePages>>(r.pages, {}) };
  const pay = json<Partial<StorePayments>>(r.payments, {});
  return {
    ...(r as unknown as Store),
    domain: r.domain ? String(r.domain) : null, domain_ok: Boolean(Number(r.domain_ok)),
    size_chart_key: r.size_chart_key ? String(r.size_chart_key) : null,
    contact: json<StoreContact>(r.contact, {}),
    tax: (() => {
      const t = { ...emptyTax(), ...json<Partial<StoreTax>>(r.tax, {}) };
      t.classes = cleanGstClasses(t.classes);
      return t;
    })(),
    testimonials: { ...emptyTestimonials(), ...json<Partial<StoreTestimonials>>(r.testimonials, {}) },
    storefront: hydrateFront(json<Partial<StoreFront>>(r.storefront, {})),
    pages,
    payments: { ...emptyPayments(), ...pay, upi: { ...emptyPayments().upi, ...(pay.upi ?? {}) }, razorpay: { ...emptyPayments().razorpay, ...(pay.razorpay ?? {}) } },
    created_at: String(r.created_at),
    plan_expires_at: r.plan_expires_at ? String(r.plan_expires_at) : null,
  };
}
export function hydrateProduct(r: Record<string, unknown>): Product {
  const options = json<Product["options"]>(r.options, []);
  const variants = json<Product["variants"]>(r.variants, []);
  const rawType = String(r.product_type ?? "");
  // Affiliate/digital stick; otherwise options/variants mean Variable even if DB still says simple.
  const product_type: Product["product_type"] =
    rawType === "affiliate" || rawType === "digital"
      ? rawType
      : options.length > 0 || variants.length > 0
        ? "variable"
        : rawType === "variable"
          ? "variable"
          : "simple";
  const digital_files = json<{ name?: string; key?: string; path?: string; bytes?: number | null }[]>(r.digital_files, [])
    .filter((f) => f && typeof (f.key ?? f.path) === "string")
    .map((f) => ({ name: String(f.name || (f.key ?? f.path)!.split("/").pop() || "file"), key: String(f.key ?? f.path), bytes: f.bytes ?? null }))
    .slice(0, 20);
  return {
    ...(r as unknown as Product),
    price: Number(r.price), compare_price: r.compare_price == null ? null : Number(r.compare_price),
    stock: r.stock == null ? null : Number(r.stock),
    images: json<string[]>(r.images, []), options, variants,
    featured: Boolean(Number(r.featured)), created_at: String(r.created_at),
    gst_rate: r.gst_rate == null ? null : Number(r.gst_rate),
    gst_class: r.gst_class == null || r.gst_class === "" ? null : String(r.gst_class).slice(0, 40),
    hsn: r.hsn == null ? null : String(r.hsn), ship_box: r.ship_box == null ? null : (typeof r.ship_box === "string" ? JSON.parse(r.ship_box) : r.ship_box) as Product["ship_box"], low_stock: r.low_stock == null ? null : Number(r.low_stock),
    related: json<unknown[]>(r.related, []).map(Number).filter((n) => Number.isInteger(n) && n > 0),
    video: r.video ? String(r.video) : null,
    product_type,
    affiliate_url: r.affiliate_url ? String(r.affiliate_url) : null,
    size_chart: r.size_chart ? String(r.size_chart) : null,
    digital_files: product_type === "digital" ? digital_files : [],
  };
}

/** Plan in force: a paid plan stays active until expiry + 15-day grace, then the store falls back to Free limits. */
export function effectivePlan(s: Pick<Store, "plan" | "plan_expires_at">): PlanKey {
  if (s.plan === "free" || !s.plan_expires_at) return s.plan === "free" ? "free" : s.plan;
  const end = new Date(s.plan_expires_at).getTime() + GRACE_DAYS * 86400000;
  return Date.now() <= end ? s.plan : "free";
}
/** Max products for the plan in force (Infinity = unlimited). */
/** Storage the store may use, in bytes. */
export const storageLimit = (s: Pick<Store, "plan" | "plan_expires_at">, plans: Record<PlanKey, PlanDef>) => (plans[effectivePlan(s)].storageMb || DEFAULT_PLANS[effectivePlan(s)].storageMb) * 1024 * 1024;
export const productLimit = (s: Pick<Store, "plan" | "plan_expires_at">, plans: Record<PlanKey, PlanDef>) => plans[effectivePlan(s)].limit ?? Infinity;

/* ---------------- lookups ---------------- */
export async function getStoreForUser(userId: number) {
  const r = await queryOne<Record<string, unknown>>("SELECT * FROM stores WHERE user_id=?", [userId]);
  return r ? hydrateStore(r) : null;
}
/**
 * On the seller's own domain the proxy rewrites to /catalog/~handle/…, so "~" means
 * "links start at /". On vishnuit.co.in the path is /catalog/@handle/… as before.
 */
export const onOwnDomain = (raw: string) => decodeURIComponent(raw).startsWith("~");
export const storeBase = (raw: string, handle: string) => (onOwnDomain(raw) ? "" : `/catalog/@${handle}`);
/** Full address of a store page, for canonical links, share previews and the sitemap. */
export const storeAbsUrl = (s: Pick<Store, "handle" | "domain" | "domain_ok">, path = "") => (s.domain && s.domain_ok ? `https://${s.domain}${path || "/"}` : `${siteUrl()}/catalog/@${s.handle}${path}`);

/** Which store owns this host? (www. is treated the same as the bare domain.) */
export async function handleForDomain(host: string, verifiedOnly = false) {
  const d = host.toLowerCase().split(":")[0].replace(/^www\./, "");
  // verifiedOnly: for anything that sends a login there (Google relay) — the domain must be confirmed as pointing at us.
  const r = await queryOne<{ handle: string }>(`SELECT handle FROM stores WHERE (domain=? OR domain=?) AND status='active'${verifiedOnly ? " AND domain_ok=1" : ""}`, [d, `www.${d}`]);
  return r?.handle ?? null;
}

export const getStoreByHandle = cache(async (raw: string) => {
  const handle = decodeURIComponent(raw).replace(/^[@~]/, "").toLowerCase();
  if (!HANDLE_RE.test(handle)) return null;
  const cfg = await getCatalogConfig();
  if (!cfg.features.enabled || !cfg.features.storefronts) return null;
  const r = await queryOne<Record<string, unknown>>("SELECT * FROM stores WHERE handle=? AND status='active'", [handle]);
  return r ? hydrateStore(r) : null;
});
export const getStoreCategories = cache(async (storeId: number) =>
  query<Category>("SELECT * FROM store_categories WHERE store_id=? ORDER BY sort, name", [storeId]));
export async function getStoreProducts(storeId: number, opts: { activeOnly?: boolean; categoryId?: number; featured?: boolean; limit?: number; q?: string } = {}) {
  const where = ["store_id=?"];
  const p: unknown[] = [storeId];
  if (opts.activeOnly) where.push("status='active'");
  if (opts.categoryId) { where.push("category_id=?"); p.push(opts.categoryId); }
  if (opts.featured) where.push("featured=1");
  if (opts.q?.trim()) {
    // Escape LIKE wildcards so "%" or "_" in a search is literal.
    const like = `%${opts.q.trim().slice(0, 60).replace(/[\\%_]/g, (m) => `\\${m}`)}%`;
    where.push("(name LIKE ? OR description LIKE ?)"); p.push(like, like);
  }
  const rows = await query<Record<string, unknown>>(`SELECT * FROM store_products WHERE ${where.join(" AND ")} ORDER BY featured DESC, id DESC LIMIT ${Math.min(opts.limit ?? 500, 1000)}`, p);
  return rows.map(hydrateProduct);
}

/* ---------------- handles & slugs ---------------- */
export const HANDLE_RE = /^[a-z0-9][a-z0-9_-]{2,29}$/;
const RESERVED = new Set(["admin", "api", "account", "catalog", "vishnu", "vishnuit", "login", "register", "store", "shop", "cart", "checkout", "support", "help", "www", "site"]);
export function handleProblem(h: string) {
  if (!HANDLE_RE.test(h)) return "Use 3–30 letters, numbers, - or _ (start with a letter or number).";
  if (RESERVED.has(h)) return "This name is reserved. Try another.";
  return null;
}
export const slugify = (s: string) => s.toLowerCase().normalize("NFKD").replace(/[^\w\s-]/g, "").trim().replace(/[\s_]+/g, "-").replace(/-+/g, "-").slice(0, 80) || "item";

/** Next free duplicate slug: stem-2, stem-3, … (strips trailing -N≥2 from source). */
export async function nextCopySlug(storeId: number, slug: string): Promise<string> {
  const raw = (slug || "item").trim() || "item";
  const m = raw.match(/^(.*)-(\d+)$/);
  const stem = m && Number(m[2]) >= 2 && m[1] ? m[1] : raw;
  let n = 2;
  while (await queryOne("SELECT id FROM store_products WHERE store_id=? AND slug=?", [storeId, `${stem}-${n}`])) {
    n++;
    if (n > 9999) return `${stem}-${Date.now().toString(36)}`;
  }
  return `${stem}-${n}`;
}

/* ---------------- images ---------------- */
/** Public URL for a catalog image (proxied to a signed S3 link so the bucket stays private). */
import { imgUrl as mediaUrl } from "@/lib/catalog-media";
export const imgUrl = mediaUrl;
export const catalogKey = (code: string, kind: string, ext = "webp") => `${CATALOG_DIR}/${code}/${kind}/${Date.now()}-${randomBytes(3).toString("hex")}.${ext}`;

/* ---------------- secrets (merchant Razorpay key) ---------------- */
const encKey = () => createHash("sha256").update(`store-secrets:${process.env.AUTH_SECRET ?? ""}`).digest();
export function encryptSecret(plain: string) {
  const iv = randomBytes(12);
  const c = createCipheriv("aes-256-gcm", encKey(), iv);
  const data = Buffer.concat([c.update(plain, "utf8"), c.final()]);
  return Buffer.concat([iv, c.getAuthTag(), data]).toString("base64");
}
export function decryptSecret(enc: string | null) {
  if (!enc) return null;
  try {
    const b = Buffer.from(enc, "base64");
    const d = createDecipheriv("aes-256-gcm", encKey(), b.subarray(0, 12));
    d.setAuthTag(b.subarray(12, 28));
    return Buffer.concat([d.update(b.subarray(28)), d.final()]).toString("utf8");
  } catch {
    return null;
  }
}

/** Store shape that is safe to send to the merchant's browser (no secrets). */
export function storeForOwner(s: Store, plans: Record<PlanKey, PlanDef>) {
  const plan = effectivePlan(s);
  return {
    id: s.id, code: s.code, handle: s.handle, name: s.name, tagline: s.tagline ?? "", about: s.about ?? "",
    logo: imgUrl(s.logo_key), logo_key: s.logo_key, banner: imgUrl(s.banner_key), banner_key: s.banner_key,
    size_chart: imgUrl(s.size_chart_key), size_chart_key: s.size_chart_key,
    contact: s.contact, pages: s.pages, tax: s.tax, testimonials: s.testimonials,
    storefront: { ...s.storefront, banners: s.storefront.banners.map((b) => ({ ...b, url: /^https?:\/\//i.test(b.key) ? b.key : imgUrl(b.key) })) },
    pageDefaults: Object.fromEntries(PAGE_KEYS.map((k) => [k, policyTemplate(k, s)])) as Record<(typeof PAGE_KEYS)[number], string>,
    payments: { cod: s.payments.cod, upi: { ...s.payments.upi, qr: imgUrl(s.payments.upi.qr_key) }, razorpay: { on: s.payments.razorpay.on, key_id: s.payments.razorpay.key_id, hasSecret: Boolean(s.payments.razorpay.secret_enc) } },
    plan: s.plan, effectivePlan: plan, planName: plans[plan].name, limit: plans[plan].limit,
    plan_expires_at: s.plan_expires_at, razorpayAllowed: plans[plan].razorpay,
    inGrace: s.plan !== "free" && plan !== "free" && !!s.plan_expires_at && new Date(s.plan_expires_at).getTime() < Date.now(),
  };
}
export type OwnerStore = ReturnType<typeof storeForOwner>;

export type PayMethod = "cod" | "upi" | "razorpay";
/** One GST rate in an order. ship = delivery charge included in this rate; cgst/sgst only for intra-state supplies. */
export type TaxLine = { rate: number; taxable: number; gst: number; ship?: number; cgst?: number; sgst?: number };
export type OrderQuote = {
  items: number; shipping: number; rate: number; inclusive: boolean; taxable: number; gst: number; igst: boolean; total: number;
  rates?: TaxLine[]; method?: PayMethod;
  /** true when the delivery charge is included in taxable value (orders from 21 Nov 2026 on). */
  shipTaxed?: boolean;
  /** Coupon applied at checkout: `items` stays the price before discount; GST is worked out on the value after it. */
  discount?: number; coupon?: string | null;
};
export const GST_RATES = [0, 3, 5, 12, 18, 28] as const;

/** Normalize shipping rules from storefront JSON (legacy flat → today’s shape). */
export function hydrateShipping(raw: unknown): ShippingRules {
  const d = emptyFront().shipping;
  const x = (raw ?? {}) as Partial<ShippingRules> & { flat?: number; returns?: { on?: unknown; days?: unknown } };
  if (!raw || typeof raw !== "object") return d;
  const flat = Number(x.flat) || 0;
  const m = (v: unknown) => (v == null ? flat : Number(v) || 0);
  const days = Math.min(60, Math.max(1, Math.round(Number(x.returns?.days) || 7)));
  const origin = String(x.originState ?? DEFAULT_ORIGIN_STATE).trim();
  return {
    cod: m(x.cod), upi: m(x.upi), razorpay: m(x.razorpay),
    freeAbove: Number(x.freeAbove) || 0, minOrder: Number(x.minOrder) || 0, perItem: x.perItem !== false,
    returns: { on: Boolean(x.returns?.on), days },
    originState: /^\d{2}$/.test(origin) ? origin : DEFAULT_ORIGIN_STATE,
    zonesEnabled: Boolean(x.zonesEnabled),
    zones: cleanZones(x.zones),
  };
}

/**
 * Delivery charge: free at/above the free-delivery amount, else the method's rate
 * (× quantity when charged per item). When zones are on, destination picks the zone.
 */
export function shippingFor(items: number, qty: number, sh: StoreFront["shipping"], method: PayMethod, dest?: ShipDest) {
  const zone = sh.zonesEnabled ? matchShippingZone(sh.zones, dest ?? {}) : null;
  const freeAbove = zoneFreeAbove(zone, sh.freeAbove);
  if (freeAbove > 0 && items >= freeAbove) return 0;
  const rate = zoneMethodRate(zone, sh, method);
  return sh.perItem === false ? rate : Math.round(rate * Math.max(1, qty) * 100) / 100;
}

/**
 * What the shopper pays: items (+ GST when prices exclude it) + delivery for the chosen payment method.
 * GST is per item (product rate, else the store's rate); interstate (buyer state ≠ GSTIN state) → IGST, else CGST + SGST.
 * Delivery charged by the seller is part of the value of the goods (Sec 15(2)(c) CGST Act), so it is taxed too:
 * it's spread over the GST rates in the cart in proportion to their value and taxed at those rates.
 * CGST is rounded to the paisa and SGST = GST − CGST, so the two halves always add up exactly.
 */
export function quoteOrder(
  lines: { price: number; qty: number; gst_rate?: number | null; off?: number; product_type?: string }[],
  s: Pick<Store, "tax" | "storefront">, buyerState: string | null | undefined, method: PayMethod,
  coupon?: { code: string; freeShipping?: boolean } | null,
  dest?: ShipDest,
): OrderQuote {
  const r2 = (n: number) => Math.round(n * 100) / 100;
  const items = r2(lines.reduce((n, l) => n + l.price * l.qty, 0));
  // A discount shown on the invoice at the time of sale comes off the taxable value (Sec 15(3)(a) CGST Act),
  // so each line's GST is on (price × qty − its share of the discount).
  const discount = r2(lines.reduce((n, l) => n + Math.min(l.off ?? 0, l.price * l.qty), 0));
  const net = r2(items - discount);
  const taxOn = Boolean(s.tax.gstin);
  const digitalOnly = lines.length > 0 && lines.every((l) => l.product_type === "digital");
  const shipDest: ShipDest = { state: dest?.state ?? buyerState, pincode: dest?.pincode, city: dest?.city };
  const shipping = digitalOnly || coupon?.freeShipping ? 0 : shippingFor(net, lines.reduce((n, l) => n + l.qty, 0), s.storefront.shipping, method, shipDest);
  // Value per GST rate (gross, as entered by the seller, after the discount).
  const gross = new Map<number, number>();
  for (const l of lines) {
    const rate = taxOn ? (l.gst_rate ?? s.tax.rate) : 0;
    gross.set(rate, (gross.get(rate) ?? 0) + l.price * l.qty - Math.min(l.off ?? 0, l.price * l.qty));
  }
  const igst = Boolean(taxOn && buyerState && s.tax.gstin.slice(0, 2) !== buyerState);
  const rates: TaxLine[] = [];
  let shipLeft = shipping;
  const groups = [...gross.entries()].sort((a, b) => a[0] - b[0]);
  groups.forEach(([rate, amt], i) => {
    // Shipping share for this rate (last group takes the remainder so the paise add up).
    const ship = !taxOn || !net ? 0 : i === groups.length - 1 ? shipLeft : r2((shipping * amt) / net);
    shipLeft = r2(shipLeft - ship);
    const value = amt + ship;
    const taxable = rate ? (s.tax.inclusive ? value / (1 + rate / 100) : value) : value;
    const gst = rate ? (s.tax.inclusive ? value - taxable : (value * rate) / 100) : 0;
    const t = r2(taxable), g = r2(gst);
    const cgst = rate && !igst ? r2((t * rate) / 200) : 0;
    rates.push({ rate, taxable: t, gst: g, ship: r2(ship), ...(rate && !igst ? { cgst, sgst: r2(g - cgst) } : {}) });
  });
  const gst = r2(rates.reduce((n, g) => n + g.gst, 0));
  const taxable = r2(rates.reduce((n, g) => n + g.taxable, 0));
  const taxed = rates.filter((g) => g.rate > 0);
  const total = r2((s.tax.inclusive || !taxOn ? net + shipping : net + shipping + gst));
  return { items, shipping, rate: taxed.length === 1 ? taxed[0].rate : 0, inclusive: s.tax.inclusive, taxable, gst, igst, total, rates, method, shipTaxed: taxOn, ...(discount > 0 || coupon ? { discount, coupon: coupon?.code ?? null } : {}) };
}

/** GST split for an order total under the store's tax settings. */
export function orderTax(total: number, tax: StoreTax) {
  const rate = tax.gstin && tax.rate > 0 ? tax.rate : 0;
  if (!rate) return { rate: 0, taxable: total, gst: 0, total };
  const taxable = tax.inclusive ? Math.round((total / (1 + rate / 100)) * 100) / 100 : total;
  const gst = tax.inclusive ? Math.round((total - taxable) * 100) / 100 : Math.round(((total * rate) / 100) * 100) / 100;
  return { rate, taxable, gst, total: tax.inclusive ? total : Math.round((total + gst) * 100) / 100 };
}

/** Internal QA / test stores (handle "qa-…" or "test-…") stay out of the sitemap and search results. */
export const isTestStore = (handle: string) => /^(qa|test)[-_]/i.test(handle);
