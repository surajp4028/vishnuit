import "server-only";
import { query, queryOne } from "./db";
import { getStoreCategories, type Store } from "./catalog";
import { withChildren } from "@/lib/category-tree";
import type { PricedItem } from "./cart-pricing";

/**
 * Seller discount coupons, WooCommerce-style:
 *  - percent     → % off the eligible items (optional cap "max discount")
 *  - fixed_cart  → ₹ off the eligible items as a whole
 *  - fixed_item  → ₹ off each eligible item (× quantity)
 * Rules: include / exclude categories (sub-categories count too) and products, skip items already on sale,
 * min / max order value, start & end dates, total uses, uses per customer (by phone), first order only, free delivery.
 */
export type CouponType = "percent" | "fixed_cart" | "fixed_item";
export const COUPON_TYPES: CouponType[] = ["percent", "fixed_cart", "fixed_item"];
export type CouponRules = { categories: number[]; excludeCategories: number[]; products: number[]; excludeProducts: number[]; excludeSale: boolean };
export type StoreCoupon = {
  id: number; store_id: number; code: string; description: string | null; type: CouponType; value: number;
  max_discount: number | null; min_order: number | null; max_order: number | null; free_shipping: boolean;
  rules: CouponRules; starts_at: string | null; ends_at: string | null; usage_limit: number | null; per_customer: number | null;
  first_order: boolean; show_on_store: boolean; active: boolean; created_at: string;
};

const ids = (v: unknown) => (Array.isArray(v) ? [...new Set(v.map(Number).filter((n) => Number.isInteger(n) && n > 0))].slice(0, 200) : []);
const numOrNull = (v: unknown) => (v == null ? null : Number(v));
const emptyRules = (): CouponRules => ({ categories: [], excludeCategories: [], products: [], excludeProducts: [], excludeSale: false });

export function hydrateCoupon(r: Record<string, unknown>): StoreCoupon {
  const raw = (typeof r.rules === "string" ? JSON.parse(r.rules) : r.rules) as Partial<CouponRules> | null;
  return {
    id: Number(r.id), store_id: Number(r.store_id), code: String(r.code), description: (r.description as string) ?? null,
    type: COUPON_TYPES.includes(r.type as CouponType) ? (r.type as CouponType) : "percent", value: Number(r.value),
    max_discount: numOrNull(r.max_discount), min_order: numOrNull(r.min_order), max_order: numOrNull(r.max_order),
    free_shipping: Boolean(Number(r.free_shipping)),
    rules: { ...emptyRules(), ...(raw ?? {}), categories: ids(raw?.categories), excludeCategories: ids(raw?.excludeCategories), products: ids(raw?.products), excludeProducts: ids(raw?.excludeProducts), excludeSale: Boolean(raw?.excludeSale) },
    starts_at: (r.starts_at as string) ?? null, ends_at: (r.ends_at as string) ?? null,
    usage_limit: r.usage_limit == null ? null : Number(r.usage_limit), per_customer: r.per_customer == null ? null : Number(r.per_customer),
    first_order: Boolean(Number(r.first_order)), show_on_store: Boolean(Number(r.show_on_store)), active: Boolean(Number(r.active)), created_at: String(r.created_at),
  };
}

export const normCode = (v: unknown) => String(v ?? "").trim().toUpperCase().replace(/\s+/g, "").slice(0, 40);
export const CODE_RE = /^[A-Z0-9][A-Z0-9_-]{2,29}$/;
/** DB datetime (UTC, "YYYY-MM-DD HH:MM:SS") → Date. */
export const dbDate = (s: string | null) => (s ? new Date(`${s.replace(" ", "T")}Z`) : null);
/** A date picked in India ("2026-12-31") → UTC DB datetime at the start / end of that day in IST. */
const istDay = (d: string, end: boolean) => new Date(`${d}T${end ? "23:59:59" : "00:00:00"}+05:30`).toISOString().slice(0, 19).replace("T", " ");

/** Validate the seller's form. Returns the row values, or an error message. */
export function couponInput(b: Record<string, unknown>) {
  const code = normCode(b.code);
  if (!CODE_RE.test(code)) return { error: "Code: 3–30 letters or numbers (- and _ allowed), e.g. WELCOME10." };
  const type = COUPON_TYPES.includes(b.type as CouponType) ? (b.type as CouponType) : null;
  if (!type) return { error: "Choose a discount type." };
  const money = (v: unknown) => (v === "" || v == null ? null : Number(v));
  const value = Number(b.value);
  const freeShip = Boolean(b.free_shipping);
  if (!Number.isFinite(value) || value < 0 || (value === 0 && !freeShip)) return { error: "Enter the discount amount (or turn on free delivery)." };
  if (type === "percent" && value > 100) return { error: "Percentage can't be more than 100." };
  if (value > 1_000_000) return { error: "Discount is too large." };
  const max_discount = money(b.max_discount), min_order = money(b.min_order), max_order = money(b.max_order);
  for (const [n, v] of [["Max discount", max_discount], ["Minimum order", min_order], ["Maximum order", max_order]] as const)
    if (v != null && (!Number.isFinite(v) || v < 0 || v > 10_000_000)) return { error: `${n} must be a valid amount.` };
  if (min_order != null && max_order != null && max_order > 0 && max_order < min_order) return { error: "Maximum order must be more than the minimum order." };
  const day = (v: unknown) => (typeof v === "string" && /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : null);
  const start = day(b.starts_at), end = day(b.ends_at);
  if (start && end && end < start) return { error: "End date must be after the start date." };
  const count = (v: unknown) => (v === "" || v == null ? null : Math.floor(Number(v)));
  const usage_limit = count(b.usage_limit), per_customer = count(b.per_customer);
  for (const v of [usage_limit, per_customer]) if (v != null && (!Number.isFinite(v) || v < 1 || v > 1_000_000)) return { error: "Usage limits must be 1 or more (leave empty for no limit)." };
  const r = (b.rules ?? {}) as Record<string, unknown>;
  const rules: CouponRules = { categories: ids(r.categories), excludeCategories: ids(r.excludeCategories), products: ids(r.products), excludeProducts: ids(r.excludeProducts), excludeSale: Boolean(r.excludeSale) };
  return {
    data: {
      code, type, value: Math.round(value * 100) / 100, description: String(b.description ?? "").trim().slice(0, 200) || null,
      max_discount: max_discount || null, min_order: min_order || null, max_order: max_order || null, free_shipping: freeShip ? 1 : 0,
      rules: JSON.stringify(rules), starts_at: start ? istDay(start, false) : null, ends_at: end ? istDay(end, true) : null,
      usage_limit, per_customer, first_order: b.first_order ? 1 : 0, show_on_store: b.show_on_store ? 1 : 0, active: b.active === false ? 0 : 1,
    },
  };
}

/** How many live (not cancelled / returned) orders used this code — overall, or by one phone number. */
export async function couponUses(storeId: number, code: string, phone?: string | null) {
  const r = await queryOne<{ n: number }>(
    `SELECT COUNT(*) n FROM store_orders WHERE store_id=? AND coupon_code=? AND status NOT IN ('cancelled','returned')${phone ? " AND phone=?" : ""}`,
    phone ? [storeId, code, phone] : [storeId, code],
  );
  return Number(r?.n ?? 0);
}

export type AppliedCoupon = { coupon: StoreCoupon; discount: number; offs: number[]; freeShipping: boolean };
const r2 = (n: number) => Math.round(n * 100) / 100;

/**
 * Check a code against the cart and work out the discount per line (offs[i] = ₹ off line i).
 * `phone` is checked for per-customer / first-order rules when known (always at order time).
 */
export async function applyCoupon(store: Pick<Store, "id">, rawCode: unknown, items: PricedItem[], phone?: string | null): Promise<AppliedCoupon | { error: string }> {
  const code = normCode(rawCode);
  if (!code) return { error: "Enter a coupon code." };
  const row = await queryOne<Record<string, unknown>>("SELECT * FROM store_coupons WHERE store_id=? AND code=?", [store.id, code]);
  const c = row ? hydrateCoupon(row) : null;
  if (!c || !c.active) return { error: "This coupon code isn't valid." };
  const now = new Date();
  if (c.starts_at && dbDate(c.starts_at)! > now) return { error: "This coupon isn't active yet." };
  if (c.ends_at && dbDate(c.ends_at)! < now) return { error: "This coupon has expired." };
  const cart = r2(items.reduce((n, i) => n + i.price * i.qty, 0));
  if (c.min_order && cart < c.min_order) return { error: `Add items worth ₹${r2(c.min_order - cart).toLocaleString("en-IN")} more to use ${code} (minimum order ₹${c.min_order.toLocaleString("en-IN")}).` };
  if (c.max_order && cart > c.max_order) return { error: `${code} works on orders up to ₹${c.max_order.toLocaleString("en-IN")}.` };
  if (c.usage_limit != null && (await couponUses(store.id, code)) >= c.usage_limit) return { error: "This coupon has reached its usage limit." };
  if (phone && c.per_customer != null && (await couponUses(store.id, code, phone)) >= c.per_customer) return { error: c.per_customer === 1 ? "You've already used this coupon." : `You can use this coupon ${c.per_customer} times only.` };
  if (phone && c.first_order) {
    const prev = await query("SELECT id FROM store_orders WHERE store_id=? AND phone=? AND status NOT IN ('cancelled','returned') LIMIT 1", [store.id, phone]);
    if (prev.length) return { error: "This coupon is only for your first order." };
  }

  // Which lines the coupon covers.
  const R = c.rules;
  const cats = R.categories.length || R.excludeCategories.length ? await getStoreCategories(store.id) : [];
  const expand = (list: number[]) => new Set(list.flatMap((id) => withChildren(cats, id)));
  const inc = expand(R.categories), exc = expand(R.excludeCategories);
  const ok = items.map((i) => {
    if (R.excludeProducts.includes(i.id)) return false;
    if (i.category_id != null && exc.has(i.category_id)) return false;
    if (R.excludeSale && i.on_sale) return false;
    const anyInclude = R.categories.length || R.products.length;
    if (!anyInclude) return true;
    return R.products.includes(i.id) || (i.category_id != null && inc.has(i.category_id));
  });
  const lineTotal = items.map((i) => r2(i.price * i.qty));
  const eligible = r2(lineTotal.reduce((n, t, k) => n + (ok[k] ? t : 0), 0));
  if (!eligible && !c.free_shipping) return { error: "This coupon doesn't apply to the items in your bag." };

  let offs = items.map(() => 0);
  if (c.type === "percent") offs = lineTotal.map((t, k) => (ok[k] ? (t * c.value) / 100 : 0));
  else if (c.type === "fixed_item") offs = items.map((i, k) => (ok[k] ? Math.min(c.value * i.qty, lineTotal[k]) : 0));
  else offs = lineTotal.map((t, k) => (ok[k] && eligible ? (Math.min(c.value, eligible) * t) / eligible : 0));
  // Cap (max discount) — scale every line down evenly.
  let total = offs.reduce((n, x) => n + x, 0);
  if (c.max_discount && total > c.max_discount) { const f = c.max_discount / total; offs = offs.map((x) => x * f); total = c.max_discount; }
  // Round to paise; the last eligible line takes the remainder so the lines add up exactly.
  const want = r2(Math.min(total, eligible));
  offs = offs.map((x) => r2(x));
  const last = offs.map((x, k) => (x > 0 ? k : -1)).filter((k) => k >= 0).pop();
  if (last != null) offs[last] = r2(Math.min(lineTotal[last], offs[last] + want - offs.reduce((n, x) => n + x, 0)));
  const discount = r2(offs.reduce((n, x) => n + x, 0));
  if (!discount && !c.free_shipping) return { error: "This coupon doesn't apply to the items in your bag." };
  return { coupon: c, discount, offs, freeShipping: c.free_shipping };
}

/** One-line summary for lists: "20% off · max ₹200 · min ₹999". */
export function couponSummary(c: Pick<StoreCoupon, "type" | "value" | "max_discount" | "min_order" | "free_shipping">) {
  const v = c.type === "percent" ? `${c.value}% off` : c.type === "fixed_item" ? `₹${c.value.toLocaleString("en-IN")} off each item` : `₹${c.value.toLocaleString("en-IN")} off`;
  return [c.value ? v : null, c.free_shipping ? "free delivery" : null, c.max_discount ? `max ₹${c.max_discount.toLocaleString("en-IN")}` : null, c.min_order ? `min order ₹${c.min_order.toLocaleString("en-IN")}` : null].filter(Boolean).join(" · ");
}

/** Seller's coupons, newest first, with how many live orders used each. */
export async function listCoupons(storeId: number) {
  const rows = await query<Record<string, unknown>>(
    `SELECT c.*, (SELECT COUNT(*) FROM store_orders o WHERE o.store_id=c.store_id AND o.coupon_code=c.code AND o.status NOT IN ('cancelled','returned')) used,
            (SELECT COALESCE(SUM(o.discount),0) FROM store_orders o WHERE o.store_id=c.store_id AND o.coupon_code=c.code AND o.status NOT IN ('cancelled','returned')) given
     FROM store_coupons c WHERE c.store_id=? ORDER BY c.id DESC`, [storeId]);
  return rows.map((r) => ({ ...hydrateCoupon(r), used: Number(r.used), given: Number(r.given) }));
}
export type SellerCoupon = Awaited<ReturnType<typeof listCoupons>>[number];
