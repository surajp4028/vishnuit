import { query } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";
import { setOrderStatus } from "@/lib/server/order-update";
import { getSrConfig, loadOrder, orderShip, pushable, pushOrder, saveShip, SrError } from "@/lib/server/shiprocket";

/** "Push all to Shiprocket": every open, payable order that isn't there yet (25 per click). */
export async function POST() {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const c = await getSrConfig(a.store.id);
  if (!c) return Response.json({ error: "Connect Shiprocket first." }, { status: 409 });
  if (!c.pickup) return Response.json({ error: "Choose your pickup address in Seller → Shiprocket first." }, { status: 409 });
  const rows = await query<{ id: number }>(
    "SELECT id FROM store_orders WHERE store_id=? AND status IN ('new','confirmed','processing','packed') AND (ship IS NULL OR JSON_EXTRACT(ship,'$.sr') IS NULL OR JSON_UNQUOTE(JSON_EXTRACT(ship,'$.status'))='CANCELED') ORDER BY id LIMIT 60",
    [a.store.id],
  );
  let pushed = 0, failed = 0, skipped = 0;
  const errors: { id: number; error: string }[] = [];
  for (const r of rows) {
    if (pushed + failed >= 25) break;
    const o = await loadOrder(a.store.id, r.id);
    if (!o || !pushable(o)) { skipped++; continue; }
    try {
      await pushOrder(a.store.id, c, o);
      if (["new", "confirmed"].includes(o.status)) await setOrderStatus(a.store, o.id, "processing", { mail: false });
      pushed++;
    } catch (e) {
      failed++;
      const msg = e instanceof SrError ? e.message : "Shiprocket error";
      errors.push({ id: o.id, error: msg });
      await saveShip(o.id, { ...orderShip(o), error: msg.slice(0, 300) }).catch(() => {});
      if (e instanceof SrError && e.status === 409) break; // login/pickup problem — same for every order
    }
  }
  return Response.json({ ok: true, pushed, failed, skipped, errors });
}
