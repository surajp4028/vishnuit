import { requireSeller } from "@/lib/server/seller";
import { listStoreReviews } from "@/lib/server/product-reviews";
import { BuyerReviewsPanel } from "@/components/store/buyer-reviews-panel";

export const metadata = { title: "Buyer reviews" };
export const dynamic = "force-dynamic";

export default async function SellerBuyerReviews() {
  const { store } = await requireSeller();
  const reviews = await listStoreReviews(store.id);
  return (
    <div>
      <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Buyer reviews</h1>
      <p className="mt-1 mb-5 text-sm text-muted">
        Moderate product reviews — approve, hide, or delete. Who can post is set under Settings → Reviews.
        Home-page testimonials stay under Storefront → Reviews.
      </p>
      <BuyerReviewsPanel initial={reviews} />
    </div>
  );
}
