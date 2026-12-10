import { requireStoreApi } from "@/lib/server/store-auth";
import { bulkPosts, listPosts, postCategoryTree, savePost, type PostListFilter } from "@/lib/server/store-posts";

export async function GET(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const chip = new URL(req.url).searchParams.get("chip") as PostListFilter | null;
  const filter: PostListFilter = chip === "published" || chip === "draft" || chip === "trash" ? chip : "all";
  const [posts, categories] = await Promise.all([listPosts(a.store.id, filter), postCategoryTree(a.store.id)]);
  return Response.json({ posts, categories });
}

export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  if (b.bulk) {
    const ids = Array.isArray(b.ids) ? b.ids.map(Number) : [];
    const r = await bulkPosts(a.store.id, ids, String(b.bulk), b.category_id ? Number(b.category_id) : undefined);
    if ("error" in r) return Response.json({ error: r.error }, { status: 422 });
    return Response.json({ ok: true, n: r.n, posts: await listPosts(a.store.id, "all"), categories: await postCategoryTree(a.store.id) });
  }
  const r = await savePost(a.store.id, b);
  if (!r.ok) return Response.json({ error: r.error }, { status: 422 });
  return Response.json({ ok: true, id: r.id, posts: await listPosts(a.store.id, "all"), categories: await postCategoryTree(a.store.id) });
}
