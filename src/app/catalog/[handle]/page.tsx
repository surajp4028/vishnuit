import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowRight, BadgeCheck, MessageCircle, ShoppingBag, Sparkles, Truck, Wallet } from "lucide-react";
import { Testimonials } from "@/components/catalog/testimonials";
import { HeroCarousel } from "@/components/catalog/hero-carousel";
import { withChildren } from "@/lib/category-tree";
import { HIGHLIGHT_ICON_MAP } from "@/components/catalog/highlight-icons";
import { getStoreByHandle, getStoreCategories, getStoreProducts, imgUrl, storeBase } from "@/lib/server/catalog";
import { query } from "@/lib/server/db";
import { ProductCard } from "@/components/catalog/product-card";

export const revalidate = 120;

// Static class names (Tailwind can't see computed ones).
const LG_COLS: Record<number, string> = { 3: "lg:grid-cols-3", 4: "lg:grid-cols-4", 5: "lg:grid-cols-5", 6: "lg:grid-cols-6" };
/** Desktop columns that leave the fewest empty slots in the last row (5 items → one row of 5, not 4 + 1). */
function bestCols(n: number) {
  if (n <= 4) return { cols: 4, gap: 4 - n }; // few items: keep normal card size
  let best = 4, gap = Infinity;
  for (const c of [4, 5, 6, 3]) { const g = n % c ? c - (n % c) : 0; if (g < gap) { best = c; gap = g; } }
  return { cols: best, gap };
}

export default async function StoreHome({ params }: { params: Promise<{ handle: string }> }) {
  const raw = (await params).handle;
  const s = await getStoreByHandle(raw);
  if (!s) notFound();
  const base = storeBase(raw, s.handle);
  const [cats, products, counts] = await Promise.all([
    getStoreCategories(s.id),
    getStoreProducts(s.id, { activeOnly: true, limit: 40 }),
    query<{ category_id: number | null; n: number }>("SELECT category_id, COUNT(*) n FROM store_products WHERE store_id=? AND status='active' GROUP BY category_id", [s.id]),
  ]);
  const total = counts.reduce((n, r) => n + Number(r.n), 0);
  const countIn = (ids: number[]) => counts.reduce((n, r) => n + (r.category_id != null && ids.includes(r.category_id) ? Number(r.n) : 0), 0);
  // Small stores: one "Our collection" grid instead of Bestsellers + New arrivals repeating the same items.
  const small = products.length <= 8;
  const featured = small ? [] : products.filter((p) => p.featured).slice(0, 10);
  const latest = (small ? products : products.filter((p) => !p.featured).length >= 4 ? products.filter((p) => !p.featured) : products).slice(0, 8);
  const aboutImgs = s.storefront.about.images.map((k) => imgUrl(k)).filter(Boolean) as string[];
  const banner = imgUrl(s.banner_key);
  const catTiles = cats.filter((c) => !c.parent_id).map((c) => { const ids = withChildren(cats, c.id); return { ...c, n: countIn(ids), img: imgUrl(products.find((p) => p.category_id != null && ids.includes(p.category_id) && p.images[0])?.images[0]) }; }).slice(0, 10);
  // With only 1–2 categories, a third "All products" tile keeps the row from looking bare on desktop.
  const allTile = catTiles.length > 0 && catTiles.length <= 2 ? { img: imgUrl(products.find((p) => p.images[0] && !catTiles.some((c) => c.img === imgUrl(p.images[0])))?.images[0]) } : null;
  const styles = (n: number) => `${n} ${n === 1 ? "style" : "styles"}`;
  const tileCount = catTiles.length + (allTile ? 1 : 0);
  const perks = s.storefront.highlights.filter((h) => h.on && h.title).slice(0, 4);
  const slides = s.storefront.banners.map((x) => ({ ...x, url: imgUrl(x.key)! })).filter((x) => x.url);
  const grid = bestCols(latest.length);
  // Leftover slot(s) in the last row → a "see everything" tile instead of white space.
  const moreTile = latest.length > 0 && (grid.gap > 0 || latest.length % 2 === 1);
  const reviews = s.testimonials.on ? s.testimonials.items.filter((t) => t.on) : [];

  // Hero extras + the extra home sections (offer band, how to order, WhatsApp help).
  const rupee = (n: number) => new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);
  const offOf = (p: (typeof products)[number]) => (p.compare_price && p.compare_price > p.price ? Math.round((1 - p.price / p.compare_price) * 100) : 0);
  const maxOff = products.reduce((m, p) => Math.max(m, offOf(p)), 0);
  const saleItems = products.filter((p) => offOf(p) > 0 && p.images[0]).sort((a, b) => offOf(b) - offOf(a)).slice(0, 3);
  const spot = products.find((p) => p.featured && p.images[0]) ?? products.find((p) => p.images[0]);
  const spotImg = spot ? imgUrl(spot.images[0]) : null;
  const avgRating = reviews.length ? reviews.reduce((n, r) => n + (Number(r.rating) || 0), 0) / reviews.length : 0;
  const ship = s.storefront.shipping;
  const payWays = [s.payments.cod && "Cash on delivery", s.payments.upi?.on && "UPI", s.payments.razorpay?.on && "Cards & netbanking"].filter(Boolean) as string[];
  const waNum = (s.storefront.wa.number || s.contact.whatsapp || "").replace(/\D/g, "");
  const firstCat = catTiles[0];
  const heroStats = [
    total > 0 && styles(total),
    catTiles.length > 1 && `${catTiles.length} categories`,
    avgRating > 0 && `★ ${avgRating.toFixed(1)} rated`,
    s.payments.cod && "COD available",
    ship.freeAbove > 0 && `Free delivery over ${rupee(ship.freeAbove)}`,
  ].filter(Boolean).slice(0, 4) as string[];

  // Desktop side rail next to banner slides: spotlight product + an offer (or category / new-in) tile.
  const secondImg = imgUrl((saleItems.find((p) => p.id !== spot?.id) ?? products.find((p) => p.images[0] && p.id !== spot?.id))?.images[0]);
  const rail = spot && spotImg ? {
    spot, img: spotImg,
    second: maxOff >= 10
      ? { href: `${base}/shop?sort=off`, eyebrow: "LIMITED OFFER", title: `Up to ${maxOff}% off`, sub: "On selected styles", cta: "Shop offers", img: secondImg }
      : firstCat
        ? { href: `${base}/shop?c=${firstCat.slug}`, eyebrow: "SHOP BY CATEGORY", title: firstCat.name, sub: firstCat.n ? styles(firstCat.n) : "Explore the range", cta: "Shop now", img: firstCat.img ?? secondImg }
        : { href: `${base}/shop`, eyebrow: "JUST IN", title: "New arrivals", sub: total ? styles(total) : "Fresh styles", cta: "Shop all", img: secondImg },
  } : null;

  const igUrl = /^https?:\/\//i.test(s.contact.instagram ?? "") ? s.contact.instagram! : "";
  const igHandle = igUrl ? (igUrl.replace(/^https?:\/\/(www\.)?instagram\.com\//i, "").split(/[/?#]/)[0] || "") : "";
  const igImgs = products.filter((p) => p.images[0]).slice(0, 6).map((p) => ({ id: p.id, url: imgUrl(p.images[0])! }));

  return (
    <>
      {/* hero */}
      <section className="mx-auto max-w-7xl sm:px-6 sm:pt-5">
        {slides.length ? (
          rail ? (
            // Desktop: banners + a side rail (spotlight product, offer) so the hero isn't one flat strip.
            <div className="lg:grid lg:grid-cols-[minmax(0,1fr)_18rem] lg:gap-4">
              <HeroCarousel slides={slides} interval={s.storefront.interval} fallbackLink={`${base}/shop`} frame="sm:aspect-[21/9] lg:aspect-[2/1]" />
              <div className="hidden min-h-0 flex-col gap-4 lg:flex">
                <Link href={`${base}/p/${rail.spot.slug}`} className="group relative isolate block min-h-0 flex-1 overflow-hidden rounded-3xl bg-foreground/[.05] text-white">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={rail.img} alt={rail.spot.name} className="absolute inset-0 -z-10 size-full object-cover transition duration-700 group-hover:scale-105" />
                  <span className="absolute inset-0 -z-10 bg-gradient-to-t from-black/75 via-black/10 to-transparent" />
                  <span className="absolute top-4 left-4 rounded-pill bg-white/90 px-2.5 py-1 text-[10px] font-bold tracking-[2px] text-black">{rail.spot.featured ? "BESTSELLER" : "SPOTLIGHT"}</span>
                  {offOf(rail.spot) > 0 && <span className="absolute top-4 right-4 rounded-md bg-[#ff3f6c] px-2 py-0.5 text-[11px] font-bold">{offOf(rail.spot)}% OFF</span>}
                  <span className="absolute inset-x-0 bottom-0 p-4">
                    <span className="line-clamp-2 text-[15px] leading-snug font-semibold">{rail.spot.name}</span>
                    <span className="mt-1 flex items-baseline gap-2 text-[15px]"><b>{rupee(rail.spot.price)}</b>{rail.spot.compare_price && rail.spot.compare_price > rail.spot.price ? <span className="text-xs text-white/60 line-through">{rupee(rail.spot.compare_price)}</span> : null}</span>
                  </span>
                </Link>
                <Link href={rail.second.href} className="group relative isolate flex min-h-0 flex-1 flex-col justify-end overflow-hidden rounded-3xl bg-[#0b0d12] p-5 text-white">
                  <span className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_90%_0%,rgba(255,63,108,.4),transparent_60%),radial-gradient(ellipse_at_0%_100%,rgba(212,160,23,.3),transparent_60%)]" />
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  {rail.second.img && <img src={rail.second.img} alt="" className="absolute -top-4 -right-6 -z-10 h-[78%] rotate-6 rounded-2xl object-cover opacity-60 shadow-2xl transition duration-700 group-hover:rotate-3" />}
                  <span className="text-[10px] font-bold tracking-[3px] text-white/60">{rail.second.eyebrow}</span>
                  <span className="mt-1 font-display text-[1.75rem] leading-[1.05] font-extrabold tracking-tight">{rail.second.title}</span>
                  <span className="mt-1 text-[12.5px] text-white/70">{rail.second.sub}</span>
                  <span className="mt-3 inline-flex w-fit items-center gap-1.5 text-[12px] font-bold tracking-wide uppercase transition group-hover:gap-2.5">{rail.second.cta} <ArrowRight className="size-3.5" /></span>
                </Link>
              </div>
            </div>
          ) : <HeroCarousel slides={slides} interval={s.storefront.interval} fallbackLink={`${base}/shop`} />
        ) : (
        <div className="relative isolate flex aspect-[4/5] items-end overflow-hidden bg-[#0b0d12] text-white sm:aspect-[21/9] sm:rounded-3xl">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          {banner ? <img src={banner} alt="" className="absolute inset-0 -z-10 size-full object-cover" /> : (
            <div className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_80%_10%,rgba(212,160,23,.28),transparent_55%),radial-gradient(ellipse_at_10%_90%,rgba(59,130,246,.25),transparent_55%)]" />
          )}
          <div className="absolute inset-0 -z-10 bg-gradient-to-t from-black/80 via-black/20 to-transparent sm:bg-gradient-to-r sm:from-black/75 sm:via-black/30" />
          <div className="flex w-full items-end justify-between gap-10 p-6 sm:p-12">
            <div className="max-w-xl">
              {maxOff >= 10 ? (
                <span className="inline-flex items-center gap-1.5 rounded-pill bg-[#ff3f6c] px-3 py-1 text-[11px] font-bold tracking-[2px] text-white"><Sparkles className="size-3.5" /> UP TO {maxOff}% OFF</span>
              ) : (
                <p className="text-[11px] font-semibold tracking-[5px] text-white/70">NEW SEASON</p>
              )}
              <h1 className="mt-3 font-display text-[2.4rem] leading-[1.02] font-extrabold tracking-tight sm:text-6xl">{s.name}</h1>
              {s.tagline && <p className="mt-3 max-w-md text-[15px] text-white/80">{s.tagline}</p>}
              <div className="mt-7 flex flex-wrap items-center gap-3">
                <Link href={`${base}/shop`} className="inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition hover:gap-3">Shop the collection <ArrowRight className="size-4" /></Link>
                {firstCat ? (
                  <Link href={`${base}/shop?c=${firstCat.slug}`} className="inline-flex items-center gap-2 rounded-pill border border-white/40 bg-white/10 px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase backdrop-blur-sm transition hover:bg-white/20">Shop {firstCat.name}</Link>
                ) : (
                  <Link href={`${base}/about`} className="inline-flex items-center gap-2 rounded-pill border border-white/40 bg-white/10 px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase backdrop-blur-sm transition hover:bg-white/20">Our story</Link>
                )}
              </div>
              {heroStats.length > 0 && (
                <ul className="mt-6 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[12.5px] font-medium text-white/75">
                  {heroStats.map((t, n) => <li key={t} className="flex items-center gap-4">{n > 0 && <span className="size-1 rounded-full bg-white/40" />}{t}</li>)}
                </ul>
              )}
            </div>
            {spot && spotImg && (
              <Link href={`${base}/p/${spot.slug}`} className="group/spot hidden w-56 shrink-0 rounded-2xl border border-white/15 bg-white/10 p-3 backdrop-blur-md transition hover:bg-white/15 xl:block">
                <span className="text-[10px] font-bold tracking-[3px] text-white/60">SPOTLIGHT</span>
                <span className="relative mt-2 block aspect-[4/5] overflow-hidden rounded-xl bg-white/10">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={spotImg} alt={spot.name} className="size-full object-cover transition duration-700 group-hover/spot:scale-105" />
                  {offOf(spot) > 0 && <span className="absolute top-2 left-2 rounded-md bg-[#ff3f6c] px-2 py-0.5 text-[10px] font-bold text-white">{offOf(spot)}% OFF</span>}
                </span>
                <span className="mt-3 block truncate text-[14px] font-semibold">{spot.name}</span>
                <span className="mt-0.5 flex items-baseline gap-1.5 text-[13.5px]"><b>{rupee(spot.price)}</b>{spot.compare_price && spot.compare_price > spot.price ? <span className="text-xs text-white/55 line-through">{rupee(spot.compare_price)}</span> : null}</span>
                <span className="mt-2 inline-flex items-center gap-1 text-[12px] font-semibold text-white/80 transition group-hover/spot:gap-2">View product <ArrowRight className="size-3" /></span>
              </Link>
            )}
          </div>
        </div>
        )}
      </section>

      {perks.length > 0 && (
        <section className="mx-auto max-w-7xl px-3 sm:px-6">
          <div className={`mt-4 grid grid-cols-2 gap-2 sm:mt-6 sm:gap-3 ${perks.length === 4 ? "lg:grid-cols-4" : perks.length === 3 ? "lg:grid-cols-3" : ""}`}>
            {perks.map((x) => { const I = HIGHLIGHT_ICON_MAP[x.icon] ?? BadgeCheck; return (
              <div key={x.title} className="flex items-center gap-3 rounded-2xl border border-border px-3 py-3 sm:px-4 sm:py-4">
                <span className="grid size-9 shrink-0 place-items-center rounded-full bg-foreground/[.05] sm:size-10"><I className="size-[18px] text-foreground/75" /></span>
                <span className="min-w-0"><span className="block text-[12.5px] leading-tight font-semibold sm:text-[13.5px]">{x.title}</span>{x.sub && <span className="mt-0.5 block text-[11px] leading-tight text-muted sm:text-xs">{x.sub}</span>}</span>
              </div>
            ); })}
          </div>
        </section>
      )}

      {catTiles.length > 0 && (
        <section className="mx-auto mt-12 max-w-7xl sm:mt-16 sm:px-6">
          <div className="flex items-end justify-between px-3 sm:px-0"><div><p className="text-[11px] font-bold tracking-[4px] text-muted">EXPLORE</p><h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Shop by category</h2></div><Link href={`${base}/shop`} className="text-[13px] font-semibold text-muted hover:text-foreground">See all</Link></div>
          <div className={`mt-5 flex snap-x scroll-px-3 gap-3 overflow-x-auto px-3 pb-1 [scrollbar-width:none] sm:grid sm:gap-4 sm:overflow-visible sm:px-0 ${tileCount >= 5 ? "sm:grid-cols-5" : tileCount === 4 ? "sm:grid-cols-4" : tileCount === 3 ? "sm:grid-cols-3" : tileCount === 2 ? "sm:grid-cols-2" : "sm:grid-cols-1"}`}>
            {catTiles.slice(0, 10).map((c) => (
              <Link key={c.id} href={`${base}/shop?c=${c.slug}`} className={`group relative block aspect-[3/4] w-[38vw] shrink-0 snap-start overflow-hidden rounded-2xl bg-foreground/[.05] sm:w-auto ${tileCount <= 2 ? "sm:aspect-[16/9]" : tileCount === 3 ? (allTile ? "sm:aspect-[4/3]" : "sm:aspect-[4/5]") : ""}`}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                {c.img ? <img src={c.img} alt="" className="absolute inset-0 size-full object-cover transition duration-700 group-hover:scale-105" /> : <span className="absolute inset-0 grid place-items-center font-display text-5xl font-extrabold text-foreground/10">{c.name[0]}</span>}
                <span className="absolute inset-0 bg-gradient-to-t from-black/70 via-black/0 to-transparent" />
                <span className="absolute inset-x-0 bottom-0 p-3 text-white sm:p-5"><span className={`block font-display text-[15px] leading-tight font-bold ${tileCount <= 3 ? "sm:text-3xl" : "sm:text-lg"}`}>{c.name}</span><span className="mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold text-white/75 transition group-hover:gap-2">{c.n ? `${styles(c.n)} · ` : ""}Shop now <ArrowRight className="size-3" /></span></span>
              </Link>
            ))}
            {allTile && (
              <Link href={`${base}/shop`} className={`group relative isolate block aspect-[3/4] w-[38vw] shrink-0 snap-start overflow-hidden rounded-2xl bg-[#0b0d12] text-white sm:w-auto ${tileCount === 3 ? "sm:aspect-[4/3]" : "sm:aspect-[16/9]"}`}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                {allTile.img && <img src={allTile.img} alt="" className="absolute inset-0 -z-10 size-full object-cover opacity-45 transition duration-700 group-hover:scale-105" />}
                <span className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_80%_10%,rgba(212,160,23,.35),transparent_60%)]" />
                <span className="absolute inset-x-0 bottom-0 p-3 sm:p-5"><span className={`block font-display text-[15px] leading-tight font-bold ${tileCount <= 3 ? "sm:text-3xl" : "sm:text-lg"}`}>All products</span><span className="mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold text-white/75 transition group-hover:gap-2">{total ? `${styles(total)} · ` : ""}Browse everything <ArrowRight className="size-3" /></span></span>
              </Link>
            )}
          </div>
        </section>
      )}

      {maxOff >= 10 && (
        <section className="mx-auto mt-12 max-w-7xl px-3 sm:mt-16 sm:px-6">
          <Link href={`${base}/shop?sort=off`} className="group relative isolate flex flex-col gap-6 overflow-hidden rounded-3xl bg-[#0b0d12] p-7 text-white sm:flex-row sm:items-center sm:justify-between sm:p-10">
            <span className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_90%_0%,rgba(255,63,108,.35),transparent_55%),radial-gradient(ellipse_at_0%_100%,rgba(212,160,23,.28),transparent_55%)]" />
            <div>
              <p className="text-[11px] font-bold tracking-[4px] text-white/60">LIMITED OFFER</p>
              <h2 className="mt-2 font-display text-3xl leading-tight font-extrabold tracking-tight sm:text-5xl">Up to {maxOff}% off</h2>
              <p className="mt-2 text-[14.5px] text-white/75">On selected styles — while stock lasts.</p>
              <span className="mt-6 inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3">Shop offers <ArrowRight className="size-4" /></span>
            </div>
            {saleItems.length > 0 && (
              <div className="flex gap-3">
                {saleItems.map((p) => (
                  <span key={p.id} className="relative block aspect-[3/4] w-24 overflow-hidden rounded-xl bg-white/10 sm:w-32">
                    {/* eslint-disable-next-line @next/next/no-img-element */}
                    <img src={imgUrl(p.images[0])!} alt={p.name} className="size-full object-cover" />
                    <span className="absolute top-1.5 left-1.5 rounded-md bg-[#ff3f6c] px-1.5 py-0.5 text-[10px] font-bold">{offOf(p)}% OFF</span>
                  </span>
                ))}
              </div>
            )}
          </Link>
        </section>
      )}

      {featured.length > 0 && (
        <section className="mx-auto mt-12 max-w-7xl sm:mt-16 sm:px-6">
          <div className="flex items-end justify-between px-3 sm:px-0"><div><p className="text-[11px] font-bold tracking-[4px] text-muted">MOST LOVED</p><h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Bestsellers</h2></div><Link href={`${base}/shop`} className="text-[13px] font-semibold text-muted hover:text-foreground">View all</Link></div>
          <div className="mt-5 flex snap-x scroll-px-3 gap-3 overflow-x-auto px-3 pb-2 [scrollbar-width:none] sm:grid sm:grid-cols-4 sm:gap-x-5 sm:gap-y-8 sm:overflow-visible sm:px-0 lg:grid-cols-5">
            {featured.map((p) => <div key={p.id} className="w-[44vw] shrink-0 snap-start sm:w-auto"><ProductCard p={p} base={base} handle={s.handle} /></div>)}
          </div>
        </section>
      )}

      <section className="mx-auto mt-12 max-w-7xl px-3 sm:mt-16 sm:px-6">
        <div className="flex items-end justify-between"><div><p className="text-[11px] font-bold tracking-[4px] text-muted">{small ? "THE EDIT" : "JUST IN"}</p><h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{small ? "Our collection" : "New arrivals"}</h2></div><Link href={`${base}/shop`} className="text-[13px] font-semibold text-muted hover:text-foreground">Shop all</Link></div>
        {latest.length ? (
          <div className={`mt-5 grid grid-cols-2 gap-x-3 gap-y-7 sm:grid-cols-3 sm:gap-x-5 ${LG_COLS[grid.cols]}`}>
            {latest.map((p) => <ProductCard key={p.id} p={p} base={base} handle={s.handle} />)}
            {moreTile && (
              <Link href={`${base}/shop`} className={`group relative isolate flex aspect-[3/4] flex-col justify-end overflow-hidden rounded-xl bg-[#0b0d12] p-4 text-white sm:rounded-2xl sm:p-6 ${grid.gap === 0 ? "lg:hidden" : ""}`}>
                <span className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_80%_0%,rgba(212,160,23,.32),transparent_55%),radial-gradient(ellipse_at_0%_100%,rgba(59,130,246,.22),transparent_55%)]" />
                <span className="text-[10px] font-bold tracking-[4px] text-white/55">{total ? styles(total).toUpperCase() : "SHOP"}</span>
                <span className="mt-2 font-display text-xl leading-tight font-extrabold sm:text-2xl">Explore the full collection</span>
                <span className="mt-4 inline-flex w-fit items-center gap-2 rounded-pill bg-white px-4 py-2 text-[12px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3">Shop all <ArrowRight className="size-3.5" /></span>
              </Link>
            )}
          </div>
        ) : (
          <p className="mt-6 rounded-2xl border border-dashed border-border p-12 text-center text-muted">New products are coming soon.</p>
        )}
        {products.length > latest.length && <div className="mt-10 text-center"><Link href={`${base}/shop`} className="inline-flex items-center gap-2 rounded-pill border border-foreground px-7 py-3 text-[13px] font-bold tracking-wide uppercase">View all {products.length} products <ArrowRight className="size-4" /></Link></div>}
      </section>

      <section className="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
        <div className="text-center"><p className="text-[11px] font-bold tracking-[4px] text-muted">SIMPLE &amp; SAFE</p><h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">How to order</h2></div>
        <ol className="mt-7 grid gap-3 sm:grid-cols-3 sm:gap-5">
          {[
            { I: ShoppingBag, t: "Pick your style", d: total > 0 ? `Browse ${styles(total)} and add what you love to your bag.` : "Browse the collection and add what you love to your bag." },
            { I: Wallet, t: "Pay your way", d: payWays.length ? `${payWays.join(" · ")} — checkout is secure.` : "Quick and secure checkout." },
            { I: Truck, t: "Delivered to you", d: ship.freeAbove > 0 ? `Packed with care. Free delivery on orders above ${rupee(ship.freeAbove)}.` : "Packed with care and shipped to your door." },
          ].map(({ I, t, d }, n) => (
            <li key={t} className="relative flex gap-4 rounded-2xl border border-border p-5 sm:flex-col sm:gap-0 sm:p-6">
              <span className="absolute top-5 right-5 font-display text-4xl leading-none font-extrabold text-foreground/[.07] sm:top-6 sm:right-6 sm:text-5xl">0{n + 1}</span>
              <span className="grid size-11 shrink-0 place-items-center rounded-full bg-foreground/[.05]"><I className="size-5 text-foreground/80" /></span>
              <span className="min-w-0 sm:mt-5"><span className="block text-[15px] font-bold">{t}</span><span className="mt-1 block text-[13.5px] leading-relaxed text-muted">{d}</span></span>
            </li>
          ))}
        </ol>
      </section>

      {reviews.length > 0 && <Testimonials reviews={reviews.map((t) => ({ id: t.id, name: t.name, place: t.place, text: t.text, rating: t.rating }))} />}

      {s.storefront.about.home !== false && (s.about || s.storefront.about.heading || aboutImgs.length > 0) && (
        <section className="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
          <div className="grid items-center gap-10 md:grid-cols-2 md:gap-16">
            <div className="relative">
              {aboutImgs.length >= 2 ? (
                <div className="relative pr-[20%] pb-[16%]">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={aboutImgs[0]} alt={s.name} className="aspect-[4/5] w-full rounded-3xl object-cover" />
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={aboutImgs[1]} alt="" className="absolute right-0 bottom-0 aspect-square w-[45%] rounded-2xl border-[6px] border-background object-cover shadow-2xl" />
                </div>
              ) : aboutImgs.length === 1 ? (
                // eslint-disable-next-line @next/next/no-img-element
                <img src={aboutImgs[0]} alt={s.name} className="aspect-[4/5] w-full rounded-3xl object-cover" />
              ) : (
                <div className="relative isolate grid aspect-[4/5] place-items-center overflow-hidden rounded-3xl bg-[#0b0d12] text-white sm:aspect-[5/5]">
                  <div className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_30%_10%,rgba(212,160,23,.3),transparent_55%),radial-gradient(ellipse_at_80%_90%,rgba(59,130,246,.22),transparent_55%)]" />
                  <span className="font-display text-[10rem] leading-none font-extrabold text-white/90 sm:text-[13rem]">{s.name[0]}</span>
                  <span className="absolute bottom-6 text-[11px] font-bold tracking-[5px] text-white/50 uppercase">Est. {new Date(s.created_at).getFullYear()}</span>
                </div>
              )}
            </div>
            <div>
              <p className="text-[11px] font-bold tracking-[4px] text-muted">OUR STORY</p>
              <h2 className="mt-3 font-display text-3xl leading-[1.08] font-extrabold tracking-tight sm:text-5xl">{s.storefront.about.heading || s.tagline || `Meet ${s.name}`}</h2>
              {(s.about || s.tagline) && <p className="mt-5 line-clamp-5 text-[16px] leading-relaxed text-foreground/75 sm:text-[17px]">{(s.about || s.tagline || "").split(/\n\s*\n/)[0]}</p>}
              {perks.length > 0 && (
                <ul className="mt-7 grid grid-cols-2 gap-x-4 gap-y-3">
                  {perks.slice(0, 4).map((h) => { const I = HIGHLIGHT_ICON_MAP[h.icon] ?? BadgeCheck; return <li key={h.title} className="flex items-center gap-2.5 text-[13.5px] font-semibold"><span className="grid size-8 shrink-0 place-items-center rounded-full bg-foreground/[.06]"><I className="size-4" /></span>{h.title}</li>; })}
                </ul>
              )}
              <div className="mt-8 flex flex-wrap items-center gap-5">
                <Link href={`${base}/about`} className="inline-flex items-center gap-2 rounded-pill bg-foreground px-6 py-3.5 text-[13px] font-bold tracking-wide text-background uppercase transition hover:gap-3">Read our story <ArrowRight className="size-4" /></Link>
                <span className="font-display text-lg italic text-muted">— Team {s.name}</span>
              </div>
            </div>
          </div>
        </section>
      )}

      {igUrl && igImgs.length >= 3 && (
        <section className="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
          <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
            <div><p className="text-[11px] font-bold tracking-[4px] text-muted">STAY IN THE LOOP</p><h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Follow us on Instagram</h2><p className="mt-1 text-[14px] text-muted">New drops, styling ideas and offers{igHandle ? <> — <b className="text-foreground">@{igHandle}</b></> : null}</p></div>
            <a href={igUrl} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-2 rounded-pill bg-gradient-to-r from-[#f58529] via-[#dd2a7b] to-[#8134af] px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase transition hover:gap-3">Follow <ArrowRight className="size-4" /></a>
          </div>
          <div className={`mt-5 grid grid-cols-3 gap-1.5 sm:gap-3 ${igImgs.length >= 6 ? "lg:grid-cols-6" : igImgs.length === 5 ? "lg:grid-cols-5" : igImgs.length === 4 ? "lg:grid-cols-4" : ""}`}>
            {igImgs.map((x, n) => (
              <a key={x.id} href={igUrl} target="_blank" rel="noopener noreferrer" aria-label="Open Instagram" className={`group relative block aspect-square overflow-hidden rounded-lg bg-foreground/[.05] sm:rounded-xl ${n >= 3 && igImgs.length < 6 ? "hidden lg:block" : ""}`}>
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img src={x.url} alt="" loading="lazy" className="size-full object-cover transition duration-500 group-hover:scale-105" />
                <span className="absolute inset-0 bg-black/0 transition group-hover:bg-black/25" />
              </a>
            ))}
          </div>
        </section>
      )}

      {waNum && (
        <section className="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
          <div className="flex flex-col gap-5 rounded-3xl border border-[#25D366]/25 bg-[#25D366]/[.07] p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
            <div className="flex items-center gap-4">
              <span className="grid size-12 shrink-0 place-items-center rounded-full bg-[#25D366] text-white"><MessageCircle className="size-6" /></span>
              <span><span className="block font-display text-xl font-extrabold tracking-tight sm:text-2xl">Need help choosing?</span><span className="mt-0.5 block text-[14px] text-muted">Chat with {s.name} on WhatsApp — sizes, colours, delivery, anything.</span></span>
            </div>
            <a href={`https://wa.me/${waNum}?text=${encodeURIComponent(`Hi ${s.name}, I have a question.`)}`} target="_blank" rel="noopener noreferrer" className="inline-flex w-max items-center gap-2 rounded-pill bg-[#25D366] px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase transition hover:gap-3">Chat on WhatsApp <ArrowRight className="size-4" /></a>
          </div>
        </section>
      )}
    </>
  );
}
