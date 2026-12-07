"use client";
import { useEffect, useState } from "react";
import Link from "next/link";
import { Heart } from "lucide-react";
import { imgUrl } from "@/lib/catalog-media";
import { WishlistButton } from "./wishlist-button";

type WishItem = {
  id: number;
  slug: string;
  name: string;
  price: number;
  compare_price?: number | null;
  images?: string[];
};

const rupee = (n: number) => new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);

/** Account wishlist grid — hides a card instantly when the heart is toggled off. */
export function AccountWishlist({
  base,
  handle,
  initial,
}: {
  base: string;
  handle: string;
  initial: WishItem[];
}) {
  const [items, setItems] = useState(initial);

  useEffect(() => { setItems(initial); }, [initial]);

  useEffect(() => {
    const sync = (e: Event) => {
      const d = (e as CustomEvent<{ productId?: number; on?: boolean }>).detail;
      if (d?.productId == null || d.on !== false) return;
      setItems((xs) => xs.filter((p) => p.id !== d.productId));
    };
    window.addEventListener("vit-wishlist", sync as EventListener);
    return () => window.removeEventListener("vit-wishlist", sync as EventListener);
  }, []);

  return (
    <section>
      <div className="flex flex-wrap items-end justify-between gap-3">
        <h1 className="font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">
          Wishlist <span className="text-base font-semibold text-muted">· {items.length}</span>
        </h1>
        {items.length > 0 && (
          <Link href={`${base}/shop`} className="text-sm font-semibold text-muted hover:text-foreground">
            Keep shopping
          </Link>
        )}
      </div>
      {items.length === 0 ? (
        <div className="mt-4 rounded-[1.75rem] border border-dashed border-border/90 bg-foreground/[.015] px-8 py-14 text-center">
          <span className="mx-auto grid size-14 place-items-center rounded-full border border-border bg-card text-foreground/40">
            <Heart className="size-6" />
          </span>
          <p className="mt-5 font-display text-xl font-extrabold tracking-tight">Nothing saved yet</p>
          <p className="mt-2 text-sm text-muted">Tap the heart on any product to save it here.</p>
          <Link href={`${base}/shop`} className="mt-6 inline-block rounded-pill bg-foreground px-6 py-2.5 text-sm font-bold text-background">Keep shopping</Link>
        </div>
      ) : (
        <div className="mt-4 grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 sm:gap-x-5">
          {items.map((p) => {
            const src = imgUrl(p.images?.[0]);
            return (
              <div key={p.id} className="group relative">
                <Link href={`${base}/p/${p.slug}`} className="block">
                  <div className="relative aspect-[3/4] overflow-hidden rounded-xl bg-foreground/[.04] sm:rounded-2xl">
                    {src ? <img src={src} alt="" className="size-full object-cover transition duration-500 group-hover:scale-[1.03]" /> : null}
                  </div>
                  <p className="mt-2.5 truncate px-0.5 text-[13.5px] text-muted">{p.name}</p>
                  <p className="mt-1 px-0.5 text-[13.5px] font-semibold">{rupee(p.price)}</p>
                </Link>
                <div className="absolute top-2.5 right-2.5">
                  <WishlistButton handle={handle} productId={p.id} base={base} initialOn overlay />
                </div>
              </div>
            );
          })}
        </div>
      )}
    </section>
  );
}
