import { requireStoreApi } from "@/lib/server/store-auth";
import {
  forceDeletePost, getPostById, listPosts, postCategoryTree, restorePost, savePost, togglePostPublished, trashPost,
} from "@/lib/server/store-posts";

type Ctx = { params: Promise<{ id: string }> };

export async function GET(_req: Request, { params }: Ctx) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const post = await getPostById(a.store.id, Number((await params).id));
  if (!post) return Response.json({ error: "Post not found." }, { status: 404 });
  return Response.json({ post, categories: await postCategoryTree(a.store.id) });
}

export async function PATCH(req: Request, { params }: Ctx) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  if (b.action === "toggle") {
    const published = await togglePostPublished(a.store.id, id);
    if (published == null) return Response.json({ error: "Post not found." }, { status: 404 });
    return Response.json({ ok: true, published, posts: await listPosts(a.store.id, "all"), categories: await postCategoryTree(a.store.id) });
  }
  if (b.action === "restore") {
    await restorePost(a.store.id, id);
    return Response.json({ ok: true, posts: await listPosts(a.store.id, "all"), categories: await postCategoryTree(a.store.id) });
  }
  const r = await savePost(a.store.id, b, id);
  if (!r.ok) return Response.json({ error: r.error }, { status: 422 });
  return Response.json({ ok: true, id: r.id, posts: await listPosts(a.store.id, "all"), categories: await postCategoryTree(a.store.id) });
}

export async function DELETE(req: Request, { params }: Ctx) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const force = new URL(req.url).searchParams.get("force") === "1";
  if (force) await forceDeletePost(a.store.id, id);
  else await trashPost(a.store.id, id);
  return Response.json({ ok: true, posts: await listPosts(a.store.id, "all"), categories: await postCategoryTree(a.store.id) });
}
