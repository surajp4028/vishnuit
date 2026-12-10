import { requireStoreApi } from "@/lib/server/store-auth";
import { deletePostCategory, listPostCategories, postCategoryTree, savePostCategory } from "@/lib/server/store-posts";
import { query } from "@/lib/server/db";

export async function GET() {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const [tree, counts] = await Promise.all([
    postCategoryTree(a.store.id),
    query<{ category_id: number; n: number }>(
      "SELECT category_id, COUNT(*) n FROM store_posts WHERE store_id=? AND trashed_at IS NULL AND category_id IS NOT NULL GROUP BY category_id",
      [a.store.id],
    ),
  ]);
  const countMap: Record<number, number> = {};
  for (const r of counts) countMap[Number(r.category_id)] = Number(r.n);
  return Response.json({ categories: tree, counts: countMap, flat: await listPostCategories(a.store.id) });
}

export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  if (b.action === "delete") {
    await deletePostCategory(a.store.id, Number(b.id));
    return Response.json({ ok: true, categories: await postCategoryTree(a.store.id) });
  }
  const r = await savePostCategory(
    a.store.id,
    { name: String(b.name ?? ""), slug: b.slug != null ? String(b.slug) : undefined, parent_id: b.parent_id != null ? Number(b.parent_id) : null, sort: b.sort != null ? Number(b.sort) : undefined },
    b.id ? Number(b.id) : undefined,
  );
  if (!r.ok) return Response.json({ error: r.error }, { status: 422 });
  return Response.json({ ok: true, id: r.id, categories: await postCategoryTree(a.store.id) });
}
