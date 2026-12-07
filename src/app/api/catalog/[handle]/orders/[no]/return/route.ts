import { getStoreByHandle } from "@/lib/server/catalog";
import { setOrderStatus } from "@/lib/server/order-update";
import { queryOne } from "@/lib/server/db";
import { getUser } from "@/lib/server/users";
import { canRequestReturn, RETURN_REASONS, type ReturnReasonId } from "@/lib/returns";
import type { StatusLog } from "@/lib/order-status";

const parse = <T,>(v: unknown, d: T): T => {
  if (v == null) return d;
  if (typeof v === "string") { try { return JSON.parse(v) as T; } catch { return d; } }
  return v as T;
};

/** Shopper requests a return on a delivered order (reason + optional message). */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string; no: string }> }) {
  const { handle, no } = await params;
  const store = await getStoreByHandle(handle);
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
  const u = await getUser();
  if (!u) return Response.json({ error: "Please log in." }, { status: 401 });

  const orderNo = decodeURIComponent(no).slice(0, 40);
  const o = await queryOne<{ id: number; status: string; status_log: unknown; created_at: string; customer_id: number | null }>(
    "SELECT id, status, status_log, created_at, customer_id FROM store_orders WHERE store_id=? AND order_no=? LIMIT 1",
    [store.id, orderNo],
  );
  if (!o || o.customer_id !== u.id) return Response.json({ error: "Order not found." }, { status: 404 });

  const policy = store.storefront.shipping.returns ?? { on: false, days: 7 };
  const log = parse<StatusLog>(o.status_log, []);
  const gate = canRequestReturn({ status: o.status, policy, log, createdAt: o.created_at });
  if (!gate.ok) return Response.json({ error: gate.why }, { status: 409 });

  const b = (await req.json().catch(() => ({}))) as { reason?: string; message?: string };
  const reason = String(b.reason ?? "").slice(0, 40) as ReturnReasonId;
  if (!RETURN_REASONS.some((r) => r.id === reason)) return Response.json({ error: "Pick a valid reason." }, { status: 422 });
  const message = String(b.message ?? "").trim().slice(0, 500);

  const ok = await setOrderStatus(store, o.id, "return_requested", { reason, message, mail: true });
  if (!ok) return Response.json({ error: "Could not submit return. Please refresh and try again." }, { status: 409 });
  return Response.json({ ok: true });
}
