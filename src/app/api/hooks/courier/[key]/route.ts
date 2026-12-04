import { queryOne } from "@/lib/server/db";
import { applyCourierStatus, orderShip, readScans, type Ship } from "@/lib/server/shiprocket";

/*
 * Shiprocket tracking webhook — one URL per merchant (the key identifies the store).
 * Set it in Shiprocket → Settings → API → Webhooks, with the same key as the security token
 * (sent as `x-api-key`). The path avoids "sr"/"kr"/"shiprocket", which Shiprocket rejects.
 * Always answers 200 so Shiprocket doesn't disable the hook; problems are just ignored.
 */
const ok = () => Response.json({ ok: true });

export async function POST(req: Request, { params }: { params: Promise<{ key: string }> }) {
  const { key } = await params;
  if (!/^[a-f0-9]{40}$/.test(key)) return ok();
  const store = await queryOne<{ id: number; name: string; handle: string }>("SELECT id, name, handle FROM stores WHERE JSON_UNQUOTE(JSON_EXTRACT(shiprocket,'$.hook'))=?", [key]);
  if (!store) return ok();
  const sent = req.headers.get("x-api-key");
  if (sent && sent !== key) return ok(); // a token was set and it's wrong
  const b = (await req.json().catch(() => null)) as Record<string, unknown> | null;
  if (!b) return ok();
  const awb = String(b.awb ?? "").trim();
  const srId = Number(b.sr_order_id) || 0;
  // Match by AWB, then Shiprocket's order id, then our order number.
  const o =
    (awb ? await queryOne<{ id: number; status: string; ship: unknown }>("SELECT id, status, ship FROM store_orders WHERE store_id=? AND ship_awb=?", [store.id, awb]) : null) ??
    (srId ? await queryOne<{ id: number; status: string; ship: unknown }>("SELECT id, status, ship FROM store_orders WHERE store_id=? AND JSON_EXTRACT(ship,'$.sr')=?", [store.id, srId]) : null) ??
    (b.order_id ? await queryOne<{ id: number; status: string; ship: unknown }>("SELECT id, status, ship FROM store_orders WHERE store_id=? AND order_no=?", [store.id, String(b.order_id).replace(/-\d+$/, "").slice(0, 24)]) : null);
  if (!o) return ok();
  const ship: Ship = orderShip(o);
  if (ship.sr && srId && ship.sr !== srId && ship.awb !== awb) return ok(); // an old, cancelled shipment
  const name = String(b.shipment_status ?? b.current_status ?? "");
  const id = b.shipment_status_id != null ? Number(b.shipment_status_id) : undefined;
  if (!name && id == null) return ok();
  try {
    await applyCourierStatus(store, o, ship, { name, id, etd: b.etd ? String(b.etd) : undefined, awb: awb || undefined, courier: b.courier_name ? String(b.courier_name) : undefined, scans: readScans(b.scans) });
  } catch (e) { console.error("courier hook", store.id, (e as Error).message); }
  return ok();
}
