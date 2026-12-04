import { requireSeller, storeOrders } from "@/lib/server/seller";
import { boxFor, getSrConfig, productBoxes } from "@/lib/server/shiprocket";
import { OrdersPage } from "@/components/seller/client-pages";

export const metadata = { title: "Orders" };

export default async function SellerOrders({ searchParams }: { searchParams: Promise<{ o?: string }> }) {
  const { store } = await requireSeller();
  const [orders, { o }, sr] = await Promise.all([storeOrders(store.id), searchParams, getSrConfig(store.id)]);
  // Only what the panel needs about Shiprocket — never the login.
  const shiprocket = sr ? { ready: Boolean(sr.pickup && sr.pass), weight: sr.weight, l: sr.l, b: sr.b, h: sr.h } : null;
  // Suggested parcel (from each product's weight/size) for orders that aren't in Shiprocket yet.
  const prods = sr ? await productBoxes(store.id, orders.filter((x) => !x.ship?.sr).flatMap((x) => x.items.map((i) => i.id))) : null;
  const list = orders.map((x) => (sr && prods && !x.ship?.sr ? { ...x, box: boxFor(x.items, sr, prods) } : x));
  return (
    <div>
      <h1 className="mb-5 font-display text-2xl font-extrabold tracking-tight md:text-3xl">Orders</h1>
      <OrdersPage orders={JSON.parse(JSON.stringify(list))} openId={o ? Number(o) : undefined} shiprocket={shiprocket} />
    </div>
  );
}
