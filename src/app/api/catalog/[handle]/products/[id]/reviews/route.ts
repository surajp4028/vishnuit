import { getStoreByHandle } from "@/lib/server/catalog";
import { getUser } from "@/lib/server/users";
import { queryOne } from "@/lib/server/db";
import {
  canReviewProduct,
  createReview,
  listApprovedReviews,
  reviewSettingsFromStorefront,
} from "@/lib/server/product-reviews";

/** Public approved reviews + eligibility for the current visitor. */
export async function GET(_req: Request, { params }: { params: Promise<{ handle: string; id: string }> }) {
  try {
    const { handle, id } = await params;
    const store = await getStoreByHandle(handle);
    if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
    const productId = Math.floor(Number(id) || 0);
    if (productId < 1) return Response.json({ error: "Product not found." }, { status: 404 });
    const p = await queryOne("SELECT id FROM store_products WHERE id=? AND store_id=? LIMIT 1", [productId, store.id]);
    if (!p) return Response.json({ error: "Product not found." }, { status: 404 });

    const cfg = reviewSettingsFromStorefront(store.storefront);
    if (!cfg.enabled) {
      return Response.json({
        reviews: [],
        avg: 0,
        count: 0,
        can: { ok: false, why: "Reviews are turned off for this store.", code: "disabled" },
        settings: { enabled: false, who: cfg.who, verifiedBadge: cfg.verifiedBadge },
      });
    }

    const data = await listApprovedReviews(store.id, productId);
    const user = await getUser();
    const gate = await canReviewProduct({
      storeId: store.id,
      productId,
      cfg,
      customerId: user?.id ?? null,
    });
    return Response.json({
      ...data,
      can: gate,
      settings: { enabled: true, who: cfg.who, verifiedBadge: cfg.verifiedBadge },
    });
  } catch (e) {
    console.error("[reviews GET]", e);
    return Response.json({ error: (e as Error).message || "Reviews unavailable." }, { status: 500 });
  }
}

/** Submit a product review (status depends on auto-approve settings). */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string; id: string }> }) {
  const { handle, id } = await params;
  const store = await getStoreByHandle(handle);
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
  const cfg = reviewSettingsFromStorefront(store.storefront);
  if (!cfg.enabled) return Response.json({ error: "Reviews are turned off for this store." }, { status: 403 });

  const productId = Math.floor(Number(id) || 0);
  if (productId < 1) return Response.json({ error: "Product not found." }, { status: 404 });
  const p = await queryOne("SELECT id FROM store_products WHERE id=? AND store_id=? AND status='active' LIMIT 1", [productId, store.id]);
  if (!p) return Response.json({ error: "Product not found." }, { status: 404 });

  const user = await getUser();
  const b = (await req.json().catch(() => ({}))) as {
    rating?: unknown; title?: unknown; body?: unknown; guest_name?: unknown; guest_email?: unknown;
  };

  if ((cfg.who === "customers" || cfg.who === "verified") && !user) {
    return Response.json({ error: "Log in to leave a review.", code: "login" }, { status: 401 });
  }

  const rating = Math.round(Number(b.rating) || 0);
  if (rating < 1 || rating > 5) return Response.json({ error: "Pick a rating from 1 to 5." }, { status: 422 });

  try {
    const result = await createReview({
      storeId: store.id,
      productId,
      cfg,
      customerId: user?.id ?? null,
      guestName: String(b.guest_name ?? ""),
      guestEmail: String(b.guest_email ?? ""),
      rating,
      title: String(b.title ?? ""),
      body: String(b.body ?? ""),
      media: (b as { media?: unknown }).media,
      storeCode: store.code,
    });
    return Response.json({ ok: true, pending: result.status === "pending", status: result.status });
  } catch (e) {
    const msg = (e as Error).message || "Could not submit review.";
    const status = /log in/i.test(msg) ? 401 : /already|verified|turned off/i.test(msg) ? 409 : 422;
    return Response.json({ error: msg }, { status });
  }
}
