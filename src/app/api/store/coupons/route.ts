import { exec, queryOne } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";
import { couponInput, listCoupons } from "@/lib/server/store-coupons";

export async function GET() {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  return Response.json({ coupons: await listCoupons(a.store.id) });
}

/** Create a coupon. */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const v = couponInput((await req.json().catch(() => ({}))) as Record<string, unknown>);
  if ("error" in v) return Response.json({ error: v.error }, { status: 422 });
  const n = await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_coupons WHERE store_id=?", [a.store.id]);
  if (Number(n?.n) >= 200) return Response.json({ error: "You can have up to 200 coupons. Delete old ones first." }, { status: 422 });
  if (await queryOne("SELECT id FROM store_coupons WHERE store_id=? AND code=?", [a.store.id, v.data.code])) return Response.json({ error: `You already have a coupon called ${v.data.code}.` }, { status: 409 });
  const d = v.data;
  await exec(
    "INSERT INTO store_coupons (store_id, code, description, type, value, max_discount, min_order, max_order, free_shipping, rules, starts_at, ends_at, usage_limit, per_customer, first_order, show_on_store, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
    [a.store.id, d.code, d.description, d.type, d.value, d.max_discount, d.min_order, d.max_order, d.free_shipping, d.rules, d.starts_at, d.ends_at, d.usage_limit, d.per_customer, d.first_order, d.show_on_store, d.active],
  );
  return Response.json({ ok: true, coupons: await listCoupons(a.store.id) });
}
