import { requireStoreApi } from "@/lib/server/store-auth";
import { deleteReview, setReviewStatus, type ReviewStatus } from "@/lib/server/product-reviews";

/** Seller: approve / hide a buyer review. */
export async function PATCH(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Math.floor(Number((await params).id) || 0);
  if (id < 1) return Response.json({ error: "Not found." }, { status: 404 });
  const b = (await req.json().catch(() => ({}))) as { status?: string };
  const status = String(b.status ?? "") as ReviewStatus;
  if (!["approved", "hidden", "pending"].includes(status)) {
    return Response.json({ error: "Pick approved, hidden, or pending." }, { status: 422 });
  }
  const ok = await setReviewStatus(a.store.id, id, status);
  if (!ok) return Response.json({ error: "Not found." }, { status: 404 });
  return Response.json({ ok: true });
}

/** Seller: delete a buyer review. */
export async function DELETE(_req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Math.floor(Number((await params).id) || 0);
  if (id < 1) return Response.json({ error: "Not found." }, { status: 404 });
  const ok = await deleteReview(a.store.id, id);
  if (!ok) return Response.json({ error: "Not found." }, { status: 404 });
  return Response.json({ ok: true });
}
