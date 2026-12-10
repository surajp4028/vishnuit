import { query, queryOne } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";

type OrderRow = {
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
  ship_to: unknown;
  items: unknown;
  status_log: unknown;
  shipping: number | null;
  discount: number | null;
  coupon_code: string | null;
  note: string | null;
  tracking: unknown;
};

function parseJson<T>(v: unknown, fallback: T): T {
  if (v == null) return fallback;
  if (typeof v === "string") {
    try { return JSON.parse(v) as T; } catch { return fallback; }
  }
  return v as T;
}

/** Full customer profile for the seller side panel (orders, address, returns). */
export async function GET(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const { store } = a;
  const id = Number((await ctx.params).id || 0);
  if (!id) return Response.json({ error: "Bad id" }, { status: 422 });

  const link = await queryOne<{ n: number }>(
    "SELECT COUNT(*) n FROM store_orders WHERE store_id=? AND customer_id=?",
    [store.id, id],
  );
  if (!Number(link?.n ?? 0)) return Response.json({ error: "Not found" }, { status: 404 });

  const customer = await queryOne<Record<string, unknown>>(
    "SELECT id, uid, name, email, phone, status, session_ver, created_at, last_login, address, company FROM users WHERE id=?",
    [id],
  );
  if (!customer) return Response.json({ error: "Missing user" }, { status: 404 });

  const rawOrders = await query<OrderRow & { subtotal?: number }>(
    `SELECT id, order_no, subtotal, status, pay_status, pay_method, created_at, phone, email, name,
            address, ship_to, items, status_log, shipping, discount, coupon_code, note, tracking
     FROM store_orders WHERE store_id=? AND customer_id=? ORDER BY id DESC LIMIT 50`,
    [store.id, id],
  );

  const orders = rawOrders.map((o) => {
    const items = parseJson<{ id?: number; name?: string; price?: number; qty?: number; variant?: string }[]>(o.items, []);
    const status_log = parseJson<{ s?: string; at?: string; reason?: string; message?: string }[]>(o.status_log, []);
    const ship_to = parseJson<Record<string, unknown> | null>(o.ship_to, null);
    const tracking = parseJson<Record<string, unknown> | null>(o.tracking, null);
    const returnReq = [...status_log].reverse().find((l) => l.s === "return_requested") || null;
    return {
      id: o.id,
      order_no: o.order_no,
      total: Number(o.subtotal) || 0,
      status: o.status,
      pay_status: o.pay_status,
      pay_method: o.pay_method,
      created_at: o.created_at,
      phone: o.phone,
      email: o.email,
      name: o.name,
      address: o.address,
      ship_to,
      items: items.map((i) => ({
        id: Number(i.id) || 0,
        name: String(i.name || "Item"),
        price: Number(i.price) || 0,
        qty: Number(i.qty) || 1,
        variant: i.variant ? String(i.variant) : null,
      })),
      status_log,
      shipping: Number(o.shipping) || 0,
      discount: Number(o.discount) || 0,
      coupon_code: o.coupon_code,
      note: o.note,
      tracking,
      return_request: returnReq
        ? { at: returnReq.at || null, reason: returnReq.reason || null, message: returnReq.message || null }
        : null,
    };
  });

  const returns = orders.filter((o) => o.status === "return_requested" || o.status === "returned");

  const tokens = await queryOne<{ n: number }>(
    "SELECT COUNT(*) n FROM user_tokens WHERE user_id=? AND used_at IS NULL AND expires_at > NOW()",
    [id],
  ).catch(() => ({ n: 0 }));

  let address: unknown = customer.address;
  if (typeof address === "string") {
    try { address = JSON.parse(address); } catch { /* keep string */ }
  }

  return Response.json({
    ok: true,
    customer: { ...customer, address },
    orders,
    returns,
    open_tokens: Number(tokens?.n ?? 0),
  });
}
