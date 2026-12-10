import { Suspense } from "react";
import { storeForOwner, getStoreCategories, getStoreProducts } from "@/lib/server/catalog";
import { requireSeller } from "@/lib/server/seller";
import { hydrateAppearance } from "@/lib/store-appearance";
import { AppearanceEditor } from "@/components/seller/appearance";
import { flattenTree } from "@/lib/category-tree";
import { listPublishedPosts } from "@/lib/server/store-posts";

export const metadata = { title: "Appearance" };

export default async function SellerAppearancePage() {
  const { store, cfg } = await requireSeller();
  const o = storeForOwner(store, cfg.plans);
  const [catTree, posts, products] = await Promise.all([
    getStoreCategories(store.id),
    listPublishedPosts(store.id, 40),
    getStoreProducts(store.id, { activeOnly: true, limit: 40 }),
  ]);
  const cats = flattenTree(catTree)
    .filter((c) => c.depth === 0)
    .map((c) => ({ name: c.name, slug: c.slug }));
  const appearance = hydrateAppearance(o.storefront.appearance, o.storefront.look);
  return (
    <Suspense fallback={<div className="h-40 animate-pulse rounded-2xl bg-foreground/5" />}>
      <AppearanceEditor
        initial={JSON.parse(JSON.stringify(appearance))}
        handle={store.handle}
        storeName={store.name}
        logo={o.logo}
        categories={cats}
        posts={posts.map((p) => ({ title: p.title, slug: p.slug }))}
        products={products.map((p) => ({ name: p.name, slug: p.slug }))}
      />
    </Suspense>
  );
}
