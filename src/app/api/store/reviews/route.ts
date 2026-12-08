import { requireStoreApi } from "@/lib/server/store-auth";
import { listStoreReviews } from "@/lib/server/product-reviews";

/** Seller: list buyer product reviews for moderation. */
export async function GET(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const url = new URL(req.url);
  const status = url.searchParams.get("status") || undefined;
  const ratingRaw = url.searchParams.get("rating");
  const rating = ratingRaw ? Number(ratingRaw) : undefined;
  return Response.json({
    reviews: await listStoreReviews(a.store.id, {
      status: status || undefined,
      rating: rating && rating >= 1 && rating <= 5 ? rating : undefined,
    }),
  });
}
