import { requireSeller } from "@/lib/server/seller";
import { listPosts, postCategoryTree } from "@/lib/server/store-posts";
import { PostsManager } from "@/components/seller/posts";

export const metadata = { title: "Blog & News" };

export default async function SellerPostsPage() {
  const { store } = await requireSeller();
  const [posts, categories] = await Promise.all([listPosts(store.id, "all"), postCategoryTree(store.id)]);
  const storeUrl = store.domain && store.domain_ok ? `https://${store.domain}` : `/catalog/@${store.handle}`;
  return <PostsManager initial={posts} categories={categories} storeUrl={storeUrl} />;
}
