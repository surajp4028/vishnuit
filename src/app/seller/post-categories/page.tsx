import { query } from "@/lib/server/db";
import { requireSeller } from "@/lib/server/seller";
import { postCategoryTree } from "@/lib/server/store-posts";
import { PostCategoriesManager } from "@/components/seller/post-categories";

export const metadata = { title: "Blog categories" };

export default async function SellerPostCategoriesPage() {
  const { store } = await requireSeller();
  const [categories, countRows] = await Promise.all([
    postCategoryTree(store.id),
    query<{ category_id: number; n: number }>(
      "SELECT category_id, COUNT(*) n FROM store_posts WHERE store_id=? AND trashed_at IS NULL AND category_id IS NOT NULL GROUP BY category_id",
      [store.id],
    ),
  ]);
  const counts: Record<number, number> = {};
  for (const r of countRows) counts[Number(r.category_id)] = Number(r.n);
  return <PostCategoriesManager initial={categories} counts={counts} />;
}
