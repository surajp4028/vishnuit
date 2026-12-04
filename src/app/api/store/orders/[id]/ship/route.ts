import { queryOne } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";
import { setOrderStatus } from "@/lib/server/order-update";
import { assignCourier, cancelShipment, courierRates, getSrConfig, loadOrder, orderShip, pushable, pushOrder, refreshTracking, saveShip, sr, SrError } from "@/lib/server/shiprocket";

const fail = (e: unknown) => Response.json({ error: e instanceof SrError ? e.message : "Something went wrong with Shiprocket. Please try again." }, { status: e instanceof SrError ? e.status : 500 });

/**
 * One order ↔ Shiprocket. Body `{ action }`:
 *  push   {weight,l,b,h}  create it in Shiprocket
 *  rates                  couriers + freight for this order
 *  assign {courier, rate} book courier (AWB) → pickup → label; order becomes "Packed"
 *  label                  (re)make the shipping label
 *  track                  pull latest status
 *  cancel                 cancel in Shiprocket (our order stays as it is)
 */
export async function POST(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const c = await getSrConfig(a.store.id);
  if (!c) return Response.json({ error: "Connect Shiprocket first (Seller → Shiprocket)." }, { status: 409 });
  const o = await loadOrder(a.store.id, id);
  if (!o) return Response.json({ error: "Order not found." }, { status: 404 });
  let ship = orderShip(o);
  try {
    switch (b.action) {
      case "push": {
        if (!pushable(o)) return Response.json({ error: o.status === "cancelled" || o.status === "returned" || o.status === "delivered" ? "This order is closed." : "Mark the payment as received first — only COD and paid orders can be shipped." }, { status: 409 });
        const box = { weight: Number(b.weight), l: Number(b.l), b: Number(b.b), h: Number(b.h) };
        ship = await pushOrder(a.store.id, c, o, box.weight ? box : undefined);
        if (["new", "confirmed"].includes(o.status)) await setOrderStatus(a.store, id, "processing", { mail: false });
        break;
      }
      case "rates":
        if (!ship.sr) return Response.json({ error: "Push the order to Shiprocket first." }, { status: 409 });
        return Response.json({ rates: await courierRates(a.store.id, c, o, ship), ship });
      case "assign": {
        const courier = Number(b.courier);
        if (!courier) return Response.json({ error: "Choose a courier." }, { status: 422 });
        ship = await assignCourier(a.store.id, c, id, ship, courier, Number(b.rate) || undefined);
        const fresh = await loadOrder(a.store.id, id);
        if (fresh && ["new", "confirmed", "processing"].includes(fresh.status)) await setOrderStatus(a.store, id, "packed", { mail: false });
        break;
      }
      case "label": {
        if (!ship.shipment || !ship.awb) return Response.json({ error: "Book a courier first." }, { status: 409 });
        const l = await sr<{ label_created?: number; label_url?: string; response?: string }>(a.store.id, c, "courier/generate/label", { body: { shipment_id: [ship.shipment] } });
        if (!l.label_url) throw new SrError(typeof l.response === "string" && l.response ? l.response : "Shiprocket couldn't make the label yet. Try again in a minute.", 422);
        ship.label = l.label_url;
        await saveShip(id, ship);
        break;
      }
      case "track":
        ship = await refreshTracking(a.store, c, o, ship);
        break;
      case "cancel":
        if (!ship.sr) return Response.json({ error: "This order isn't in Shiprocket." }, { status: 409 });
        ship = await cancelShipment(a.store.id, c, id, ship);
        break;
      default:
        return Response.json({ error: "Unknown action." }, { status: 400 });
    }
  } catch (e) {
    if (e instanceof SrError && b.action !== "rates") await saveShip(id, { ...orderShip((await loadOrder(a.store.id, id)) ?? o), error: e.message.slice(0, 300) }).catch(() => {});
    return fail(e);
  }
  const fresh = await loadOrder(a.store.id, id);
  const f = fresh ? orderShip(fresh) : ship;
  // A successful step clears an old error (assign keeps a pickup/label warning it may have set).
  if (f.error && b.action !== "assign") { delete f.error; await saveShip(id, f); }
  const t = await queryOne<{ tracking: unknown }>("SELECT tracking FROM store_orders WHERE id=?", [id]);
  return Response.json({ ok: true, ship: f, status: fresh?.status, tracking: typeof t?.tracking === "string" ? JSON.parse(t.tracking) : (t?.tracking ?? null) });
}
