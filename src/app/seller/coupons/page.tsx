import { query } from "@/lib/server/db";
import { getStoreCategories } from "@/lib/server/catalog";
import { requireSeller } from "@/lib/server/seller";
import { flattenTree } from "@/lib/category-tree";
import { listCoupons } from "@/lib/server/store-coupons";
import { CouponsManager } from "@/components/seller/coupons";

export const metadata = { title: "Coupons" };

export default async function SellerCoupons() {
  const { store } = await requireSeller();
  const [coupons, cats, products] = await Promise.all([
    listCoupons(store.id),
    getStoreCategories(store.id),
    query<{ id: number; name: string }>("SELECT id, name FROM store_products WHERE store_id=? ORDER BY name LIMIT 1000", [store.id]),
  ]);
  return (
    <div>
      <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Coupons</h1>
      <p className="mt-1 mb-5 text-sm text-muted">Discount codes your customers enter at checkout: % off, ₹ off, per item, by category or product, with limits and dates.</p>
      <CouponsManager
        initial={coupons}
        categories={flattenTree(cats).map((c) => ({ id: c.id, label: c.label }))}
        products={products.map((p) => ({ id: Number(p.id), name: p.name }))}
      />
    </div>
  );
}
