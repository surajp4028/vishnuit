import { exec, queryOne } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";
import { couponInput, listCoupons } from "@/lib/server/store-coupons";

type Ctx = { params: Promise<{ id: string }> };

/** Edit a coupon, or just switch it on/off with { active }. */
export async function PATCH(req: Request, { params }: Ctx) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const cur = await queryOne<{ code: string }>("SELECT code FROM store_coupons WHERE id=? AND store_id=?", [id, a.store.id]);
  if (!cur) return Response.json({ error: "Coupon not found." }, { status: 404 });
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  if (Object.keys(b).length === 1 && "active" in b) {
    await exec("UPDATE store_coupons SET active=? WHERE id=? AND store_id=?", [b.active ? 1 : 0, id, a.store.id]);
    return Response.json({ ok: true, coupons: await listCoupons(a.store.id) });
  }
  const v = couponInput(b);
  if ("error" in v) return Response.json({ error: v.error }, { status: 422 });
  const d = v.data;
  if (d.code !== cur.code && (await queryOne("SELECT id FROM store_coupons WHERE store_id=? AND code=? AND id<>?", [a.store.id, d.code, id]))) return Response.json({ error: `You already have a coupon called ${d.code}.` }, { status: 409 });
  await exec(
    "UPDATE store_coupons SET code=?, description=?, type=?, value=?, max_discount=?, min_order=?, max_order=?, free_shipping=?, rules=?, starts_at=?, ends_at=?, usage_limit=?, per_customer=?, first_order=?, show_on_store=?, active=? WHERE id=? AND store_id=?",
    [d.code, d.description, d.type, d.value, d.max_discount, d.min_order, d.max_order, d.free_shipping, d.rules, d.starts_at, d.ends_at, d.usage_limit, d.per_customer, d.first_order, d.show_on_store, d.active, id, a.store.id],
  );
  return Response.json({ ok: true, coupons: await listCoupons(a.store.id) });
}

/** Delete a coupon. Past orders keep the code and discount they were placed with. */
export async function DELETE(_req: Request, { params }: Ctx) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  await exec("DELETE FROM store_coupons WHERE id=? AND store_id=?", [Number((await params).id), a.store.id]);
  return Response.json({ ok: true, coupons: await listCoupons(a.store.id) });
}
