import "server-only";
import { randomBytes } from "node:crypto";
import { exec, query, queryOne } from "@/lib/server/db";
import { decryptSecret, encryptSecret } from "@/lib/server/catalog";
import { stateName } from "@/lib/gst-states";

/*
 * Shiprocket — each merchant connects their OWN Shiprocket account (an "API user" made in
 * Shiprocket → Settings → API). Freight is paid from the merchant's Shiprocket wallet and COD
 * money is remitted by Shiprocket to the merchant; Vishnu IT never handles that money.
 *
 * Flow per order: push (create order) → pick courier (rates) → assign AWB → pickup + label.
 * Status comes back through the merchant's webhook (/api/hooks/courier/<key>) or "Refresh".
 */

// SHIPROCKET_API_BASE is only for local testing against a mock server.
const BASE = (process.env.SHIPROCKET_API_BASE || "https://apiv2.shiprocket.in/v1/external").replace(/\/$/, "");
const TOKEN_DAYS = 9; // Shiprocket tokens last 10 days; renew a day early.

export type SrConfig = {
  email: string; pass: string | null; token: string | null; tokenAt: string | null;
  pickup: string; pickupPin: string;
  weight: number; l: number; b: number; h: number; // per-item default weight (kg) and box size (cm)
  auto: boolean; hook: string; connectedAt: string | null;
};
/** One courier scan: when, what happened, where (e.g. "Consignee not available" at Jaipur hub). */
export type Scan = { at: string; act: string; loc: string; st: string };
export type Ship = {
  sr?: number; shipment?: number; awb?: string; courier?: string; courierId?: number; freight?: number;
  status?: string; statusId?: number; label?: string; manifest?: string; pickupAt?: string; etd?: string;
  weight?: number; l?: number; b?: number; h?: number; cod?: boolean; amount?: number;
  error?: string; pushedAt?: string; updatedAt?: string; rto?: boolean; tries?: number; ref?: string;
  scans?: Scan[]; // courier history, newest first
};

const parse = <T,>(v: unknown, d: T): T => { if (v == null) return d; if (typeof v === "string") { try { return JSON.parse(v) as T; } catch { return d; } } return v as T; };
const DEFAULTS = { weight: 0.5, l: 25, b: 20, h: 5 };

export async function getSrConfig(storeId: number): Promise<SrConfig | null> {
  const r = await queryOne<{ shiprocket: unknown }>("SELECT shiprocket FROM stores WHERE id=?", [storeId]);
  const c = parse<Partial<SrConfig> | null>(r?.shiprocket, null);
  if (!c?.email) return null;
  return { email: c.email, pass: c.pass ?? null, token: c.token ?? null, tokenAt: c.tokenAt ?? null, pickup: c.pickup ?? "", pickupPin: c.pickupPin ?? "", weight: c.weight || DEFAULTS.weight, l: c.l || DEFAULTS.l, b: c.b || DEFAULTS.b, h: c.h || DEFAULTS.h, auto: Boolean(c.auto), hook: c.hook || newHookKey(), connectedAt: c.connectedAt ?? null };
}
export const saveSrConfig = (storeId: number, c: SrConfig | null) => exec("UPDATE stores SET shiprocket=? WHERE id=?", [c ? JSON.stringify(c) : null, storeId]);
// Hex only: Shiprocket rejects webhook URLs containing words like "sr" / "kr", which hex can't spell.
export const newHookKey = () => randomBytes(20).toString("hex");

export class SrError extends Error {
  constructor(message: string, public status = 502) { super(message); }
}

/** Turns Shiprocket's many error shapes into one readable line. */
function srMessage(j: Record<string, unknown>, status: number) {
  const errs = j.errors as Record<string, unknown> | undefined;
  if (errs && typeof errs === "object") {
    const first = Object.values(errs).flat()[0];
    if (first) return String(first);
  }
  const m = j.message ?? (j.response as { data?: unknown } | undefined)?.data ?? j.error;
  if (typeof m === "string" && m) return m;
  return status === 401 ? "Shiprocket login failed — check the API user email and password." : `Shiprocket error (${status}).`;
}

export async function srLogin(email: string, password: string) {
  const r = await fetch(`${BASE}/auth/login`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ email, password }), signal: AbortSignal.timeout(15000) }).catch(() => null);
  if (!r) throw new SrError("Couldn't reach Shiprocket. Please try again.");
  const j = (await r.json().catch(() => ({}))) as Record<string, unknown>;
  if (!r.ok || typeof j.token !== "string") throw new SrError(r.status === 400 || r.status === 401 || r.status === 403 ? "Shiprocket didn't accept this email/password. Use the API user from Shiprocket → Settings → API (not your normal login)." : srMessage(j, r.status), 422);
  return j.token;
}

async function token(storeId: number, c: SrConfig, fresh = false) {
  if (!fresh && c.token && c.tokenAt && Date.now() - new Date(c.tokenAt).getTime() < TOKEN_DAYS * 864e5) {
    const t = decryptSecret(c.token);
    if (t) return t;
  }
  const pass = decryptSecret(c.pass);
  if (!pass) throw new SrError("Reconnect Shiprocket in Seller → Shiprocket.", 409);
  const t = await srLogin(c.email, pass);
  c.token = encryptSecret(t);
  c.tokenAt = new Date().toISOString();
  await saveSrConfig(storeId, c);
  return t;
}

/** Calls Shiprocket with the merchant's token (logs in again once if the token was revoked). */
export async function sr<T = Record<string, unknown>>(storeId: number, c: SrConfig, path: string, init: { method?: string; body?: unknown } = {}): Promise<T> {
  for (let attempt = 0; attempt < 2; attempt++) {
    const t = await token(storeId, c, attempt > 0);
    const r = await fetch(`${BASE}/${path}`, {
      method: init.method ?? (init.body ? "POST" : "GET"),
      headers: { "Content-Type": "application/json", Authorization: `Bearer ${t}` },
      body: init.body ? JSON.stringify(init.body) : undefined,
      signal: AbortSignal.timeout(25000),
    }).catch(() => null);
    if (!r) throw new SrError("Couldn't reach Shiprocket. Please try again.");
    if (r.status === 401 && attempt === 0) continue;
    const j = (await r.json().catch(() => ({}))) as Record<string, unknown>;
    if (!r.ok) throw new SrError(srMessage(j, r.status), r.status >= 500 ? 502 : 422);
    return j as T;
  }
  throw new SrError("Shiprocket login failed — reconnect in Seller → Shiprocket.", 409);
}

export type Pickup = { name: string; pin: string; city: string; address: string; verified: boolean };
export async function pickups(storeId: number, c: SrConfig): Promise<Pickup[]> {
  const j = await sr<{ data?: { shipping_address?: Record<string, unknown>[] } }>(storeId, c, "settings/company/pickup");
  return (j.data?.shipping_address ?? []).map((p) => ({
    name: String(p.pickup_location ?? ""), pin: String(p.pin_code ?? ""), city: String(p.city ?? ""),
    address: [p.address, p.address_2].filter(Boolean).join(", "), verified: Number(p.phone_verified ?? 1) === 1,
  })).filter((p) => p.name);
}

export async function walletBalance(storeId: number, c: SrConfig) {
  try {
    const j = await sr<{ data?: { balance_amount?: unknown } }>(storeId, c, "account/details/wallet-balance");
    const n = Number(j.data?.balance_amount);
    return Number.isFinite(n) ? n : null;
  } catch { return null; }
}

/* ---------------- orders ---------------- */

type OrderRow = {
  id: number; store_id: number; order_no: string; name: string; phone: string; email: string | null; address: string | null; state: string | null;
  ship_to: unknown; items: unknown; items_total: unknown; shipping: unknown; discount: unknown; tax: unknown; subtotal: unknown;
  pay_method: string; pay_status: string; status: string; created_at: string; ship: unknown;
};
type Item = { id: number; name: string; variant: string | null; price: number; qty: number; gst_rate?: number | null; hsn?: string | null; sku?: string | null };
const r2 = (n: number) => Math.round(n * 100) / 100;

/** Delivery address split into parts. New orders store them; older ones are read back from the text. */
export function shipTo(o: Pick<OrderRow, "ship_to" | "address" | "state">) {
  const s = parse<{ line1?: string; landmark?: string; city?: string; pincode?: string } | null>(o.ship_to, null);
  if (s?.pincode) return { line1: s.line1 ?? "", landmark: s.landmark ?? "", city: s.city ?? "", pincode: s.pincode, state: o.state ? stateName(o.state) : "" };
  const lines = String(o.address ?? "").split("\n").map((x) => x.trim()).filter(Boolean);
  const pinLine = lines.findIndex((l) => /\b[1-9]\d{5}\b/.test(l));
  const pincode = pinLine >= 0 ? (lines[pinLine].match(/\b[1-9]\d{5}\b/)?.[0] ?? "") : "";
  const city = pinLine >= 0 ? lines[pinLine].replace(/[-,\s]*\b[1-9]\d{5}\b.*/, "").trim() : "";
  const line1 = lines.slice(0, pinLine >= 0 ? pinLine : Math.max(1, lines.length - 1)).join(", ");
  return { line1, landmark: "", city, pincode, state: o.state ? stateName(o.state) : "" };
}

/** IST "YYYY-MM-DD HH:mm" — the format Shiprocket expects for order_date. */
const istStamp = (d: string) => new Date(new Date(d.replace(" ", "T") + (/[zZ]|[+-]\d\d:?\d\d$/.test(d) ? "" : "Z")).getTime() + 5.5 * 3600e3).toISOString().slice(0, 16).replace("T", " ");

export async function loadOrder(storeId: number, orderId: number) {
  return queryOne<OrderRow>("SELECT id, store_id, order_no, name, phone, email, address, state, ship_to, items, items_total, shipping, discount, tax, subtotal, pay_method, pay_status, status, created_at, ship FROM store_orders WHERE id=? AND store_id=?", [orderId, storeId]);
}
export const orderShip = (o: { ship: unknown }) => parse<Ship>(o.ship, {});
export async function saveShip(orderId: number, ship: Ship) {
  ship.updatedAt = new Date().toISOString();
  await exec("UPDATE store_orders SET ship=?, ship_awb=? WHERE id=?", [JSON.stringify(ship), ship.awb || null, orderId]);
}

/**
 * Builds Shiprocket's order body. Item prices include GST (Shiprocket shows them that way) and
 * the COD amount Shiprocket collects equals exactly what the shopper owes on our invoice.
 */
export function orderBody(o: OrderRow, c: SrConfig, box: { weight: number; l: number; b: number; h: number }, opts: { fallbackEmail: string; ref: string }) {
  const items = parse<Item[]>(o.items, []);
  const q = parse<{ inclusive?: boolean; shipTaxed?: boolean } | null>(o.tax, null);
  const exclusive = q ? q.inclusive === false : false;
  const total = Number(o.subtotal);
  const shipping = r2(Number(o.shipping ?? 0));
  const discount = r2(Number(o.discount ?? 0));
  const lines = items.map((i, k) => {
    const rate = Number(i.gst_rate ?? 0) || 0;
    const unit = exclusive && rate ? r2(i.price * (1 + rate / 100)) : r2(i.price);
    return { name: `${i.name}${i.variant ? ` - ${i.variant}` : ""}`.slice(0, 200), sku: (i.sku || `P${i.id}${i.variant ? `-${i.variant}` : ""}-${k}`).replace(/\s+/g, "-").slice(0, 50), units: i.qty, selling_price: unit, discount: 0, tax: rate || "", ...(/^\d{4,8}$/.test(String(i.hsn ?? "")) ? { hsn: Number(i.hsn) } : {}) };
  });
  const sub = r2(lines.reduce((n, l) => n + l.selling_price * l.units, 0));
  // Whatever GST-on-shipping/rounding is left goes into shipping so the totals match to the paisa.
  const shipCharge = Math.max(0, r2(total - sub + discount));
  const a = shipTo(o);
  const [first, ...rest] = o.name.trim().split(/\s+/);
  const phone = o.phone.replace(/\D/g, "").slice(-10);
  const cod = o.pay_method === "cod" && o.pay_status !== "paid" && o.pay_status !== "verified";
  return {
    body: {
      order_id: opts.ref,
      order_date: istStamp(String(o.created_at)),
      pickup_location: c.pickup,
      billing_customer_name: first || o.name,
      billing_last_name: rest.join(" "),
      billing_address: a.line1.slice(0, 190) || a.city,
      billing_address_2: a.landmark ? `Near ${a.landmark}`.slice(0, 190) : "",
      billing_city: a.city.slice(0, 30),
      billing_pincode: a.pincode,
      billing_state: a.state,
      billing_country: "India",
      billing_email: o.email || opts.fallbackEmail,
      billing_phone: phone,
      shipping_is_billing: true,
      order_items: lines,
      payment_method: cod ? "COD" : "Prepaid",
      shipping_charges: shipCharge,
      total_discount: discount,
      sub_total: sub,
      length: box.l, breadth: box.b, height: box.h, weight: box.weight,
    },
    cod, amount: total, problem: !a.pincode ? "The delivery address has no 6-digit PIN code — create this order in Shiprocket by hand." : !a.city ? "This order has no city." : phone.length !== 10 ? "Customer phone must be 10 digits." : null,
  };
}

type Box = { weight: number; l: number; b: number; h: number };
type ProdBox = { w: number | null; l: number | null; b: number | null; h: number | null } | null;

/**
 * Suggested parcel for an order: each product's own weight/size (Seller → Products → Shipping),
 * or the store default where a product has none. Items are stacked: longest length, widest width,
 * heights added up. Weight = sum of item weights.
 */
export function boxFor(items: { id: number; qty: number }[], c: Pick<SrConfig, "weight" | "l" | "b" | "h">, prods: Map<number, ProdBox>): Box {
  let weight = 0, l = 0, b = 0, h = 0;
  for (const i of items) {
    const p = prods.get(Number(i.id)) ?? null;
    const q = Number(i.qty) || 1;
    weight += (p?.w ?? c.weight) * q;
    l = Math.max(l, p?.l ?? c.l);
    b = Math.max(b, p?.b ?? c.b);
    h += (p?.h ?? c.h) * q;
  }
  if (!items.length) return { weight: c.weight, l: c.l, b: c.b, h: c.h };
  return { weight: Math.min(100, r2(Math.max(0.01, weight))), l: r2(l), b: r2(b), h: Math.min(300, r2(h)) };
}

/** Product boxes for a set of product ids in one query. */
export async function productBoxes(storeId: number, ids: number[]) {
  const uniq = [...new Set(ids.map(Number).filter((n) => Number.isInteger(n) && n > 0))];
  const m = new Map<number, ProdBox>();
  if (!uniq.length) return m;
  const rows = await query<{ id: number; ship_box: unknown }>(`SELECT id, ship_box FROM store_products WHERE store_id=? AND id IN (${uniq.map(() => "?").join(",")})`, [storeId, ...uniq]);
  for (const r of rows) m.set(Number(r.id), parse<ProdBox>(r.ship_box, null));
  return m;
}

export async function defaultBox(storeId: number, o: { items: unknown }, c: SrConfig) {
  const items = parse<{ id: number; qty: number }[]>(o.items, []);
  return boxFor(items, c, await productBoxes(storeId, items.map((i) => i.id)));
}

/** Push one order to the merchant's Shiprocket (creates it there as a "New" order). */
export async function pushOrder(storeId: number, c: SrConfig, o: OrderRow, box?: { weight: number; l: number; b: number; h: number }) {
  if (!c.pickup) throw new SrError("Choose your pickup address in Seller → Shiprocket first.", 409);
  const ship = orderShip(o);
  if (ship.sr && ship.status !== "CANCELED") return ship;
  const b = box ?? (await defaultBox(storeId, o, c));
  if (!(b.weight > 0) || [b.l, b.b, b.h].some((x) => !(x > 0.5))) throw new SrError("Enter the package weight (kg) and a size above 0.5 cm.", 422);
  // Shiprocket never accepts an order_id again (even after a cancel), so re-pushes get a suffix.
  const tries = (ship.tries ?? 0) + 1;
  const ref = tries > 1 ? `${o.order_no}-${tries}` : o.order_no;
  const st = await queryOne<{ contact: unknown }>("SELECT contact FROM stores WHERE id=?", [storeId]);
  const fallbackEmail = parse<{ email?: string }>(st?.contact, {}).email || "orders@vishnuit.co.in";
  const { body, cod, amount, problem } = orderBody(o, c, b, { fallbackEmail, ref });
  if (problem) throw new SrError(problem, 422);
  const j = await sr<{ order_id?: number; shipment_id?: number; status?: string; awb_code?: string; courier_name?: string }>(storeId, c, "orders/create/adhoc", { body });
  if (!j.order_id) throw new SrError(srMessage(j as Record<string, unknown>, 422), 422);
  const next: Ship = { sr: Number(j.order_id), shipment: Number(j.shipment_id) || undefined, status: j.status || "NEW", cod, amount, ...b, tries, ref, pushedAt: new Date().toISOString(), ...(j.awb_code ? { awb: String(j.awb_code), courier: j.courier_name } : {}) };
  await saveShip(o.id, next);
  return next;
}

export type Rate = { id: number; name: string; rate: number; cod: number; days: string; etd: string; rating: number; recommended: boolean };
export async function courierRates(storeId: number, c: SrConfig, o: OrderRow, ship: Ship): Promise<Rate[]> {
  const a = shipTo(o);
  const qs = new URLSearchParams({ pickup_postcode: c.pickupPin, delivery_postcode: a.pincode, weight: String(ship.weight ?? (await defaultBox(storeId, o, c)).weight), cod: ship.cod ? "1" : "0", declared_value: String(Math.round(Number(o.subtotal))) });
  if (ship.sr) { qs.set("order_id", String(ship.sr)); }
  const j = await sr<{ data?: { available_courier_companies?: Record<string, unknown>[]; recommended_courier_company_id?: number; shiprocket_recommended_courier_id?: number }; message?: string; status?: number }>(storeId, c, `courier/serviceability/?${qs}`);
  const list = j.data?.available_courier_companies ?? [];
  if (!list.length) throw new SrError(j.status && j.status !== 200 && typeof j.message === "string" ? j.message : typeof j.message === "string" && j.message ? j.message : "No courier delivers to this PIN code from your pickup address.", 422);
  const rec = Number(j.data?.shiprocket_recommended_courier_id ?? j.data?.recommended_courier_company_id ?? 0);
  return list.map((x) => ({
    id: Number(x.courier_company_id), name: String(x.courier_name ?? ""), rate: r2(Number(x.rate ?? x.freight_charge ?? 0)), cod: r2(Number(x.cod_charges ?? 0)),
    days: String(x.estimated_delivery_days ?? ""), etd: String(x.etd ?? ""), rating: Number(x.rating ?? 0), recommended: Number(x.courier_company_id) === rec,
  })).sort((p, q) => Number(q.recommended) - Number(p.recommended) || p.rate - q.rate).slice(0, 25);
}

export const trackUrl = (awb: string) => `https://shiprocket.co/tracking/${encodeURIComponent(awb)}`;

/** Book the courier (AWB), then ask for pickup and make the label. Freight is charged to the merchant's wallet here. */
export async function assignCourier(storeId: number, c: SrConfig, orderId: number, ship: Ship, courierId: number, freight?: number) {
  if (!ship.shipment) throw new SrError("Push the order to Shiprocket first.", 409);
  if (!ship.awb) {
    const j = await sr<{ awb_assign_status?: number; response?: { data?: { awb_code?: string; courier_name?: string; courier_company_id?: number; awb_assign_error?: string } }; message?: string }>(storeId, c, "courier/assign/awb", { body: { shipment_id: ship.shipment, courier_id: courierId } });
    const d = j.response?.data;
    if (!d?.awb_code) throw new SrError(d?.awb_assign_error || (typeof j.message === "string" ? j.message : "") || "Shiprocket couldn't book this courier. Check your wallet balance and try another courier.", 422);
    Object.assign(ship, { awb: String(d.awb_code), courier: d.courier_name, courierId: Number(d.courier_company_id) || courierId, freight, status: "AWB ASSIGNED", error: undefined });
    await saveShip(orderId, ship);
    await setTracking(orderId, ship);
  }
  // Pickup + label: nice to have, so a failure here doesn't undo the booking.
  if (!ship.pickupAt) {
    try {
      const p = await sr<{ pickup_status?: number; response?: { pickup_scheduled_date?: string } }>(storeId, c, "courier/generate/pickup", { body: { shipment_id: [ship.shipment] } });
      ship.pickupAt = p.response?.pickup_scheduled_date || new Date().toISOString();
      ship.status = "PICKUP SCHEDULED";
    } catch (e) { ship.error = `Pickup: ${(e as Error).message}`; }
  }
  if (!ship.label) {
    try {
      const l = await sr<{ label_url?: string }>(storeId, c, "courier/generate/label", { body: { shipment_id: [ship.shipment] } });
      if (l.label_url) ship.label = l.label_url;
    } catch { /* the seller can retry from the order */ }
  }
  await saveShip(orderId, ship);
  return ship;
}

export async function cancelShipment(storeId: number, c: SrConfig, orderId: number, ship: Ship) {
  if (ship.sr) await sr(storeId, c, "orders/cancel", { body: { ids: [ship.sr] } });
  const next: Ship = { tries: ship.tries, status: "CANCELED", ref: ship.ref };
  await saveShip(orderId, next);
  return next;
}

/* ---------------- status → our order status ---------------- */

/**
 * Maps a Shiprocket status to our order flow; null = nothing to change. Uses the SHIPMENT status
 * ids (webhook `shipment_status_id`, tracking `shipment_status`) — `current_status_id` is a different table.
 */
export function mapStatus(name: string, id?: number): "packed" | "shipped" | "out_for_delivery" | "delivered" | "returned" | null {
  const s = name.toUpperCase().replace(/[_-]+/g, " ").trim();
  const n = id ?? -1;
  if ([10, 14].includes(n) || /RTO DELIVERED|RTO ACKNOWLEDGED|RETURN DELIVERED/.test(s)) return "returned";
  if ([9, 40, 41, 46].includes(n) || /^RTO|RETURN/.test(s)) return null; // coming back — shown on the order, the seller decides
  if ([8, 16, 45].includes(n) || /CANCEL/.test(s)) return null; // courier cancelled ≠ order cancelled
  if (n === 7 || s === "DELIVERED") return "delivered";
  if (n === 17 || s.includes("OUT FOR DELIVERY")) return "out_for_delivery";
  if ([6, 18, 38, 42, 21, 22].includes(n) || /PICKED UP|IN TRANSIT|SHIPPED|REACHED|DESTINATION|MISROUTED|DELAYED|UNDELIVERED/.test(s)) return "shipped";
  if ([1, 2, 3, 4, 5, 15, 19, 27].includes(n) || /PICKUP|MANIFEST|AWB ASSIGNED|LABEL GENERATED|READY TO SHIP/.test(s)) return "packed";
  return null;
}
export const isRto = (name: string, id?: number) => [9, 10, 14, 40, 41, 46].includes(id ?? -1) || /^RTO/.test(name.toUpperCase());
const RANK: Record<string, number> = { new: 0, confirmed: 1, processing: 2, packed: 3, shipped: 4, out_for_delivery: 5, delivered: 6 };
/** Courier updates only move an order forward (never back), except a completed return. */
export function shouldMove(current: string, next: string) {
  if (current === "cancelled" || current === "returned") return false;
  if (next === "returned") return true;
  if (current === "delivered") return false;
  return (RANK[next] ?? -1) > (RANK[current] ?? -1);
}

/* ---------------- tracking sync ---------------- */

/** Customer-facing tracking (shown in My Orders and emails) follows the Shiprocket AWB. */
export async function setTracking(orderId: number, ship: Ship) {
  if (!ship.awb) return;
  await exec("UPDATE store_orders SET tracking=? WHERE id=?", [JSON.stringify({ courier: ship.courier || "Courier", number: ship.awb, url: trackUrl(ship.awb) }), orderId]);
}

/** Shiprocket sends scans as {date, activity, location, status, "sr-status-label"} (webhook `scans`, tracking `shipment_track_activities`). */
export function readScans(raw: unknown): Scan[] {
  if (!Array.isArray(raw)) return [];
  return raw.map((x) => {
    const r = (x ?? {}) as Record<string, unknown>;
    return {
      at: String(r.date ?? r["sr-status-date"] ?? "").slice(0, 40),
      act: String(r.activity ?? r.status ?? "").trim().slice(0, 240),
      loc: String(r.location ?? "").trim().slice(0, 120),
      st: String(r["sr-status-label"] ?? r.status ?? "").trim().slice(0, 60),
    };
  }).filter((x) => x.act || x.st);
}
const scanTime = (v: string) => { const t = Date.parse(v.replace(" ", "T")); return Number.isNaN(t) ? 0 : t; };
function mergeScans(old: Scan[] = [], add: Scan[]) {
  const seen = new Set<string>();
  return [...add, ...old].filter((x) => { const k = `${x.at}|${x.act}|${x.loc}`; if (seen.has(k)) return false; seen.add(k); return true; })
    .sort((a, b) => scanTime(b.at) - scanTime(a.at)).slice(0, 60);
}

/**
 * Applies a courier status (from the webhook or a refresh): saves it on the shipment and moves the
 * order forward (packed → shipped → out for delivery → delivered, or returned after RTO).
 */
export async function applyCourierStatus(store: { id: number; name: string; handle: string }, order: { id: number; status: string }, ship: Ship, u: { name: string; id?: number; etd?: string; awb?: string; courier?: string; scans?: Scan[] }) {
  if (u.scans?.length) ship.scans = mergeScans(ship.scans, u.scans);
  const { setOrderStatus } = await import("@/lib/server/order-update");
  if (u.awb && !ship.awb) ship.awb = u.awb;
  if (u.courier) ship.courier = u.courier;
  if (u.name) ship.status = u.name.toUpperCase();
  if (u.id != null) ship.statusId = u.id;
  if (u.etd) ship.etd = u.etd;
  if (isRto(u.name, u.id)) ship.rto = true;
  await saveShip(order.id, ship);
  await setTracking(order.id, ship);
  const next = mapStatus(u.name, u.id);
  if (next && shouldMove(order.status, next)) await setOrderStatus(store, order.id, next);
  return next;
}

/** Pulls the latest status for one order from Shiprocket ("Refresh" in the seller panel). */
export async function refreshTracking(store: { id: number; name: string; handle: string }, c: SrConfig, order: { id: number; status: string }, ship: Ship) {
  if (!ship.awb && !ship.shipment) return ship;
  const path = ship.awb ? `courier/track/awb/${encodeURIComponent(ship.awb)}` : `courier/track/shipment/${ship.shipment}`;
  const j = await sr<{ tracking_data?: { track_status?: number; shipment_status?: number; shipment_track?: { current_status?: string; awb_code?: string; courier_name?: string; edd?: string }[]; shipment_track_activities?: unknown; etd?: string; error?: string } }>(store.id, c, path);
  const t = j.tracking_data;
  const cur = t?.shipment_track?.[0];
  if (!t || !cur?.current_status) return ship; // no scans yet
  await applyCourierStatus(store, order, ship, { name: cur.current_status, id: t.shipment_status, etd: t.etd || cur.edd, awb: cur.awb_code || undefined, courier: cur.courier_name || undefined, scans: readScans(t.shipment_track_activities) });
  return ship;
}

/** Orders that may go to Shiprocket: open, and paid when paid online / by UPI. */
export function pushable(o: { status: string; pay_method: string; pay_status: string }) {
  if (["cancelled", "returned", "delivered"].includes(o.status)) return false;
  if (o.pay_method === "cod") return true;
  return o.pay_status === "paid" || o.pay_status === "verified";
}

/** "Push new orders automatically": runs after an order is placed / paid. Never throws; errors stay on the order. */
export async function autoPush(storeId: number, orderId: number) {
  try {
    const c = await getSrConfig(storeId);
    if (!c?.auto || !c.pickup || !c.pass) return;
    const o = await loadOrder(storeId, orderId);
    if (!o || !pushable(o) || orderShip(o).sr) return;
    await pushOrder(storeId, c, o);
  } catch (e) {
    const o = await loadOrder(storeId, orderId).catch(() => null);
    if (o) await saveShip(orderId, { ...orderShip(o), error: (e as Error).message.slice(0, 300) }).catch(() => {});
  }
}
