import { storeForOwner, getStoreCategories } from "@/lib/server/catalog";
import { requireSeller } from "@/lib/server/seller";
import { hydrateAppearance } from "@/lib/store-appearance";
import { AppearanceEditor } from "@/components/seller/appearance";
import { flattenTree } from "@/lib/category-tree";

export const metadata = { title: "Appearance" };

export default async function SellerAppearancePage() {
  const { store, cfg } = await requireSeller();
  const o = storeForOwner(store, cfg.plans);
  const cats = flattenTree(await getStoreCategories(store.id))
    .filter((c) => c.depth === 0)
    .map((c) => ({ name: c.name, slug: c.slug }));
  const appearance = hydrateAppearance(o.storefront.appearance, o.storefront.look);
  return (
    <AppearanceEditor
      initial={JSON.parse(JSON.stringify(appearance))}
      handle={store.handle}
      storeName={store.name}
      logo={o.logo}
      categories={cats}
    />
  );
}
