import { storeForOwner } from "@/lib/server/catalog";
import { requireSeller } from "@/lib/server/seller";
import { StorefrontEditor, type Front, type Reviews } from "@/components/seller/storefront";

export const metadata = { title: "Storefront" };

export default async function SellerStorefront({ searchParams }: { searchParams: Promise<{ tab?: string }> }) {
  const { store, cfg } = await requireSeller();
  const { tab } = await searchParams;
  const o = storeForOwner(store, cfg.plans);
  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Storefront</h1>
          <p className="mt-1 text-sm text-muted">Hero banners, announcement bar, promotional popups, 4 highlights and the contact map.</p>
        </div>
        <a href={`/catalog/@${store.handle}`} target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-sm font-semibold">View store</a>
      </div>
      <StorefrontEditor initial={JSON.parse(JSON.stringify(o.storefront)) as Front} address={store.contact.address ?? ""} handle={store.handle} reviews={JSON.parse(JSON.stringify(store.testimonials)) as Reviews} initialTab={tab} about={store.about ?? ""} />
    </div>
  );
}
