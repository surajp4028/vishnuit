import { after } from "next/server";
import { autoPush } from "@/lib/server/shiprocket";
import { exec, queryOne } from "@/lib/server/db";
import { requireStoreApi, str } from "@/lib/server/store-auth";
import { setOrderPayStatus, setOrderStatus } from "@/lib/server/order-update";
import { PAY_STATUSES } from "@/lib/order-status";

type Row = { id: number; status: string; pay_status: string };

/** Merchant updates an order: status (with history), payment status, tracking and a private note. */
export async function PATCH(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const o = await queryOne<Row>("SELECT id, status, pay_status FROM store_orders WHERE id=? AND store_id=?", [id, a.store.id]);
  if (!o) return Response.json({ error: "Order not found." }, { status: 404 });

  if (typeof b.status === "string" && b.status !== o.status) await setOrderStatus(a.store, id, b.status);
  if (typeof b.pay_status === "string" && (PAY_STATUSES as readonly string[]).includes(b.pay_status)) {
    await setOrderPayStatus(a.store, id, b.pay_status);
    if (b.pay_status === "paid" || b.pay_status === "verified") after(() => autoPush(a.store.id, id));
  }
  if (b.tracking && typeof b.tracking === "object") {
    const t = b.tracking as Record<string, unknown>;
    const url = str(t.url, 300);
    if (url && !/^https?:\/\/\S+$/.test(url)) return Response.json({ error: "Tracking link must start with https://" }, { status: 422 });
    await exec("UPDATE store_orders SET tracking=? WHERE id=?", [JSON.stringify({ courier: str(t.courier, 60), number: str(t.number, 60), url }), id]);
  }
  if (typeof b.note === "string") await exec("UPDATE store_orders SET note=? WHERE id=?", [b.note.slice(0, 2000), id]);
  return Response.json({ ok: true, order: await queryOne("SELECT * FROM store_orders WHERE id=?", [id]) });
}
