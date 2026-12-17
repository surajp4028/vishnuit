import { useEffect, useState, type CSSProperties } from 'react'
import type { BuilderNode } from '../../types/schema'
import { filterProducts, money, PRODUCTS } from '../../data/mockProducts'
import { plain } from '../../lib/text'
import { IconMark } from '../builder/IconPicker'
import { useBuilder } from '../../store/builderStore'
import { resolveStyle } from '../../lib/style'

function str(content: Record<string, unknown>, key: string, fallback = ''): string {
  const value = content[key]
  return value == null ? plain(fallback) : plain(String(value))
}
function num(content: Record<string, unknown>, key: string, fallback: number): number {
  const value = Number(content[key])
  return Number.isFinite(value) ? value : fallback
}
function on(content: Record<string, unknown>, key: string, fallback = true): boolean {
  return content[key] == null ? fallback : Boolean(content[key])
}

export function WidgetBody({ node }: { node: BuilderNode }) {
  const { state } = useBuilder()
  const style = resolveStyle(node, state.device)
  if (node.type === 'heading') return <Heading node={node} />
  if (node.type === 'text') return <p style={{ margin: 0, whiteSpace: 'pre-wrap' }}>{str(node.content, 'text')}</p>
  if (node.type === 'button') return <Cta node={node} />
  if (node.type === 'image') return <Photo node={node} />
  if (node.type === 'spacer') return <div style={{ height: num(node.content, 'height', style.minHeight || 32) }} />
  if (node.type === 'divider') {
    const width = num(node.content, 'width', 100)
    return <hr style={{ width: `${width}%`, margin: '8px auto', border: 0, borderTop: `${num(node.content, 'thickness', 1)}px ${str(node.content, 'style', 'solid')} ${str(node.content, 'color', '#e4e6eb')}` }} />
  }
  if (node.type === 'hero' || node.type === 'home') return <Hero node={node} />
  if (node.type === 'products') return <Products node={node} />
  if (node.type === 'producttabs') return <ProductTabs node={node} />
  if (node.type === 'reviews') return <Reviews node={node} />
  if (node.type === 'accordion') return <Accordion node={node} />
  if (node.type === 'countdown') return <Countdown node={node} />
  if (node.type === 'icons') return <Icons node={node} />
  if (node.type === 'howto') return <HowTo node={node} />
  if (node.type === 'instagram') return <Instagram node={node} />
  if (node.type === 'whatsapp') return <WhatsApp node={node} />
  if (node.type === 'marquee') return <Marquee node={node} />
  if (node.type === 'categories') return <Categories node={node} />
  if (node.type === 'look') return <ShopLook node={node} />
  if (node.type === 'offer') return <LimitedOffer node={node} />
  if (node.type === 'video') return <VideoWidget node={node} />
  if (node.type === 'alert') return <AlertWidget node={node} />
  if (node.type === 'counter') return <CounterWidget node={node} />
  if (node.type === 'iconlist') return <IconList node={node} />
  if (node.type === 'html') return <HtmlWidget node={node} />
  if (node.type === 'rating') return <RatingWidget node={node} />
  if (node.type === 'gallery') return <GalleryWidget node={node} />
  if (node.type === 'progress') return <ProgressWidget node={node} />
  if (node.type === 'social') return <SocialWidget node={node} />
  if (node.type === 'icon') return <IconWidget node={node} />
  if (node.type === 'banners') return <Banners node={node} />
  if (node.type === 'story') return <Story node={node} />
  if (node.type === 'newsletter') return <Newsletter node={node} />
  return null
}

function Heading({ node }: { node: BuilderNode }) {
  const tag = str(node.content, 'tag', 'h2')
  const Tag = (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].includes(tag) ? tag : 'h2') as 'h2'
  return <Tag style={{ margin: 0 }}>{str(node.content, 'text', 'Heading')}</Tag>
}

function Cta({ node }: { node: BuilderNode }) {
  const { state } = useBuilder()
  const toHref = useHref()
  const [hot, setHot] = useState(false)
  const text = str(node.content, 'text', 'Button')
  const href = toHref(str(node.content, 'href', '#'))
  return (
    <a
      href={href}
      onClick={(event) => { if (state.mode !== 'view') event.preventDefault() }}
      onMouseEnter={() => setHot(true)}
      onMouseLeave={() => setHot(false)}
      style={{
        display: 'inline-flex',
        alignItems: 'center',
        gap: 8,
        textDecoration: 'none',
        background: hot ? str(node.content, 'hoverBg', '#000') : undefined,
        color: hot ? str(node.content, 'hoverColor', '#fff') : undefined,
        transform: hot ? `scale(${num(node.content, 'hoverScale', 1)})` : undefined,
        transition: 'transform .2s ease, background .2s ease, color .2s ease',
      }}
    >
      {text}
      {str(node.content, 'icon') === 'arrow' ? <span aria-hidden>→</span> : null}
    </a>
  )
}

function Photo({ node }: { node: BuilderNode }) {
  const [open, setOpen] = useState(false)
  const src = str(node.content, 'src')
  const ratio = str(node.content, 'ratio', 'auto')
  const fit = str(node.content, 'fit', 'cover') as 'cover'
  const place = str(node.content, 'place', 'full')
  const focal = str(node.content, 'focal', 'center')
  const width = place === 'full' ? '100%' : `${num(node.content, 'width', 100)}%`
  return (
    <figure style={{ margin: 0, textAlign: place === 'center' ? 'center' : place === 'right' ? 'right' : 'left' }}>
      <button type="button" onClick={() => node.content.lightbox && setOpen(true)} style={{ display: 'inline-block', width, maxWidth: '100%', padding: 0, border: 0, background: 'transparent', cursor: node.content.lightbox ? 'zoom-in' : 'default' }}>
        <img src={src} alt={str(node.content, 'alt')} style={{ width: '100%', aspectRatio: ratio === 'auto' ? undefined : ratio.replace('/', ' / '), objectFit: fit, objectPosition: focal, display: 'block', borderRadius: 'inherit' }} />
      </button>
      {str(node.content, 'caption') ? <figcaption style={{ marginTop: 8, fontSize: 13, color: '#6b7280' }}>{str(node.content, 'caption')}</figcaption> : null}
      {open ? (
        <div onClick={() => setOpen(false)} style={{ position: 'fixed', inset: 0, zIndex: 80, background: 'rgba(10,12,16,.82)', display: 'grid', placeItems: 'center', padding: 24 }}>
          <img src={src} alt="" style={{ maxWidth: 'min(1100px, 100%)', maxHeight: '90vh', borderRadius: 16 }} />
        </div>
      ) : null}
    </figure>
  )
}

function Hero({ node }: { node: BuilderNode }) {
  const { boot } = useBuilder()
  const toHref = useHref()
  const fromStore = str(node.content, 'source', 'storefront') === 'storefront'
  const storeSlides = (boot.storefront?.banners || []).map((banner) => ({
    image: banner.image,
    kicker: banner.kicker || '',
    heading: banner.heading || '',
    sub: banner.sub || '',
    cta: banner.cta || '',
    href: banner.href || '#',
  }))
  const custom = Array.isArray(node.content.slides) ? (node.content.slides as Record<string, string>[]).map((slide) => ({
    image: slide.image || '',
    kicker: slide.badge || slide.kicker || '',
    heading: slide.heading || '',
    sub: slide.sub || '',
    cta: slide.cta || '',
    href: toHref(slide.href || ''),
  })) : []
  const slides = (fromStore && storeSlides.length ? storeSlides : custom).filter((slide) => slide.image)
  const interval = num(node.content, 'speed', boot.storefront?.interval || 5)
  // `effect` was saved as 'fade' by old defaults without ever being honoured; `transition` is the real switch.
  const transition = str(node.content, 'transition', 'slide') === 'fade' ? 'fade' : 'slide'
  const autoplay = node.content.autoplay !== false
  const showArrows = node.content.arrows !== false
  const showDots = node.content.dots !== false
  if (!slides.length) {
    return (
      <div className="ashwa-home-hero">
        <div className="ashwa-hero-frame relative isolate flex aspect-[4/5] items-end overflow-hidden bg-[#0b0d12] text-white sm:aspect-[21/9]">
          <div className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_80%_10%,rgba(212,160,23,.28),transparent_55%),radial-gradient(ellipse_at_10%_90%,rgba(59,130,246,.25),transparent_55%)]" />
          <div className="flex w-full items-end p-6 sm:p-12">
            <div className="max-w-xl">
              <p className="text-[11px] font-semibold tracking-[5px] text-white/70">NEW SEASON</p>
              <h1 className="mt-3 font-display text-[2.4rem] leading-[1.02] font-extrabold tracking-tight sm:text-6xl">Add storefront banners</h1>
              <p className="mt-3 max-w-md text-[15px] text-white/80">This slider pulls from Storefront → Banners, same as the home page.</p>
            </div>
          </div>
        </div>
      </div>
    )
  }
  // Same DOM as themes/roar/front-page.php: .ashwa-home-hero > [data-carousel][data-hero-multi]
  // (multi CSS targets `.ashwa-home-hero [data-hero-multi] …` — attribute must be a child, not the same node)
  return (
    <div className="ashwa-home-hero">
      <div className="group relative" data-carousel data-interval={interval} data-autoplay={autoplay ? '1' : '0'} data-effect={transition} {...(slides.length > 1 && transition === 'slide' ? { 'data-hero-multi': '' } : {})}>
        <div data-carousel-track className="flex [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
          {slides.map((slide, index) => (
            <div key={`${slide.image}-${index}`} className="w-full shrink-0 snap-center" data-slide>
              <a href={slide.href || '#'} className="block" onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }}>
                <div className="ashwa-hero-frame relative isolate aspect-[4/5] w-full overflow-hidden bg-[#0b0d12] text-white sm:aspect-[21/9]">
                  <img src={slide.image} alt={slide.heading || ''} loading="eager" decoding="sync" className="absolute inset-0 -z-10 size-full object-cover" />
                  {(slide.heading || slide.sub || slide.cta) ? (
                    <>
                      <div className="absolute inset-0 -z-10 bg-gradient-to-t from-black/70 via-black/15 to-transparent sm:bg-gradient-to-r sm:from-black/65 sm:via-black/20" />
                      <div className={`absolute inset-x-0 bottom-0 p-6 sm:top-0 sm:flex sm:max-w-xl sm:flex-col sm:p-12 ${slide.kicker ? 'sm:justify-center' : 'sm:justify-end'}`}>
                        {slide.kicker ? <p className="text-[11px] font-semibold tracking-[0.32em] text-white/80 uppercase">{slide.kicker}</p> : null}
                        {slide.heading ? <h2 className={`${slide.kicker ? 'mt-3 uppercase sm:text-5xl' : 'sm:text-6xl'} font-display text-[2.2rem] leading-[1.02] font-extrabold tracking-tight`}>{slide.heading}</h2> : null}
                        {slide.sub ? <p className={slide.kicker ? 'mt-2 font-display text-[1.15rem] font-extrabold tracking-[0.04em] text-white uppercase sm:text-3xl' : 'mt-3 max-w-md text-[15px] text-white/85'}>{slide.sub}</p> : null}
                        {slide.cta ? <span className="mt-6 inline-flex w-max items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3">{slide.cta} →</span> : null}
                      </div>
                    </>
                  ) : null}
                </div>
              </a>
            </div>
          ))}
        </div>
        {slides.length > 1 ? (
          <>
            {showArrows ? (
              <>
                <button type="button" data-carousel-prev aria-label="Previous slide" className="ashwa-hero-arrow absolute top-1/2 left-4 z-20 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white text-lg font-bold text-black shadow-lg ring-1 ring-black/15">‹</button>
                <button type="button" data-carousel-next aria-label="Next slide" className="ashwa-hero-arrow absolute top-1/2 right-4 z-20 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white text-lg font-bold text-black shadow-lg ring-1 ring-black/15">›</button>
              </>
            ) : null}
            {showDots ? <div className="absolute inset-x-0 bottom-3 z-20 flex justify-center gap-1.5 sm:bottom-5" data-dots /> : null}
          </>
        ) : null}
      </div>
    </div>
  )
}

function Products({ node }: { node: BuilderNode }) {
  const { state, boot } = useBuilder()
  const liveShop = state.mode === 'view'
  const list = filterProducts(node.content, boot.storefront?.products as import('../../data/mockProducts').Product[] | undefined, false)
  const carousel = str(node.content, 'view') === 'carousel'
  const kicker = str(node.content, 'kicker')
  const heading = str(node.content, 'heading')
  if (liveShop && !list.length) return null
  // Match coded front-page: 2 / 3 / 4 cols via CSS — never force desktop cols on real mobile view.
  return (
    <section className="mx-auto max-w-7xl">
      {(kicker || heading) ? (
        <div className="mb-5 flex items-end justify-between">
          <div>
            {kicker ? <p className="text-[11px] font-bold tracking-[4px] text-muted">{kicker}</p> : null}
            {heading ? <h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{heading}</h2> : null}
          </div>
          <a href={boot.storefront?.shopUrl || '#'} onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="text-[13px] font-semibold text-muted hover:text-foreground">Shop all</a>
        </div>
      ) : null}
      <div
        className={carousel
          ? 'flex gap-5 overflow-x-auto pb-2 [scrollbar-width:none] [scroll-snap-type:x_mandatory]'
          : 'grid grid-cols-2 gap-x-3 gap-y-7 sm:grid-cols-3 sm:gap-x-5 lg:grid-cols-4'}
      >
        {list.length
          ? list.map((item) => <ThemeProductCard key={item.id} item={item} carousel={carousel} narrow={state.device === 'mobile'} />)
          : (
            <p className="col-span-full rounded-2xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted">
              Add your first product — this section stays hidden on the live shop until the catalog has items.
            </p>
          )}
      </div>
    </section>
  )
}

type ProductTab = {
  id?: string
  label?: string
  source?: string
  category?: string
  productIds?: string[]
  sort?: string
  limit?: number
}

function ProductTabs({ node }: { node: BuilderNode }) {
  const { state, boot } = useBuilder()
  const style = resolveStyle(node, state.device)
  const live = boot.storefront?.products as import('../../data/mockProducts').Product[] | undefined
  const liveShop = state.mode === 'view'
  const allTabs = (Array.isArray(node.content.tabs) ? node.content.tabs : []) as ProductTab[]
  const tabRows = (tab: ProductTab) => filterProducts({
    source: tab.source || 'category',
    category: tab.category || '',
    productIds: tab.productIds || [],
    sort: tab.sort || 'newest',
    limit: tab.limit ?? 4,
  }, live, false)
  // A tab with nothing to show is dropped on the live shop instead of opening onto an empty grid.
  const tabs = liveShop ? allTabs.filter((tab) => tabRows(tab).length > 0) : allTabs
  const start = Math.min(Math.max(0, num(node.content, 'defaultTab', 0)), Math.max(0, tabs.length - 1))
  const [active, setActive] = useState(start)
  const [page, setPage] = useState(0)
  useEffect(() => { setActive(start); setPage(0) }, [start, node.id])
  useEffect(() => { setPage(0) }, [active])
  const tab = tabs[active] || tabs[0]
  const list = tab ? tabRows(tab) : []
  if (liveShop && !list.length) return null
  const cols = Number(style.columns || node.content.columns || 4)
  const colCount = state.device === 'mobile' ? Math.min(2, cols) : state.device === 'tablet' ? Math.min(3, cols) : cols
  const carousel = str(node.content, 'view') === 'carousel'
  const heading = str(node.content, 'heading', 'GOTTA HAVE IT')
  const showHeading = on(node.content, 'showHeading', true)
  const showDots = on(node.content, 'showDots', true)
  const pages = Math.max(1, Math.ceil(list.length / Math.max(1, colCount)))
  const visible = carousel
    ? list.slice(page * colCount, page * colCount + colCount)
    : list
  const liveView = state.mode === 'view' || state.preview
  return (
    <section className="mx-auto w-full max-w-7xl">
      <div className="relative mb-6 flex flex-wrap items-center gap-x-4 gap-y-3">
        {showHeading ? (
          <h2 className="shrink-0 font-display text-xl font-extrabold uppercase tracking-[0.08em] text-foreground sm:text-2xl">
            {heading}
          </h2>
        ) : <span />}
        <nav className="mx-auto flex flex-wrap items-center justify-center gap-5 sm:gap-8" aria-label="Product tabs">
          {tabs.map((item, index) => {
            const onTab = index === active
            return (
              <button
                key={item.id || `${item.label}-${index}`}
                type="button"
                onClick={(event) => { event.stopPropagation(); setActive(index) }}
                className="border-0 bg-transparent p-0 text-[12px] font-bold uppercase tracking-[0.14em] transition-colors sm:text-[13px]"
                style={{ color: onTab ? 'var(--foreground, #14161c)' : 'var(--muted, #9ca3af)', cursor: 'pointer' }}
              >
                {item.label || `Tab ${index + 1}`}
              </button>
            )
          })}
        </nav>
        {showDots && pages > 1 ? (
          <div className="ml-auto flex items-center gap-2">
            {Array.from({ length: pages }).map((_, index) => (
              <button
                key={index}
                type="button"
                aria-label={`Page ${index + 1}`}
                onClick={(event) => { event.stopPropagation(); setPage(index) }}
                className="rounded-full border border-foreground/80 bg-transparent p-0"
                style={{ width: 8, height: 8, background: index === page ? 'var(--foreground, #14161c)' : 'transparent', cursor: 'pointer' }}
              />
            ))}
          </div>
        ) : <span className="ml-auto hidden w-10 sm:block" />}
      </div>
      {!tabs.length ? <p className="px-1 text-sm text-muted">Add tabs in Content to show products.</p> : null}
      <div
        className={carousel
          ? 'flex gap-3 overflow-x-auto pb-1 [scrollbar-width:none]'
          : liveView
            ? 'grid grid-cols-2 gap-x-3 gap-y-7 sm:grid-cols-3 sm:gap-x-5 lg:grid-cols-4'
            : undefined}
        style={!carousel && !liveView ? { display: 'grid', gridTemplateColumns: `repeat(${colCount}, minmax(0, 1fr))`, gap: style.gap ?? style.colGap ?? 12 } : undefined}
      >
        {(carousel ? visible : list).map((item) => (
          <ThemeProductCard
            key={item.id}
            item={item}
            carousel={carousel}
            narrow={state.device === 'mobile'}
            tight
            showWishlist={on(node.content, 'showWishlist', true)}
            showTitle={on(node.content, 'showTitle', true)}
            showPrice={on(node.content, 'showPrice', true)}
            showSale={on(node.content, 'showSale', true)}
          />
        ))}
      </div>
    </section>
  )
}

function ThemeProductCard({
  item,
  carousel,
  narrow,
  tight,
  showWishlist = true,
  showTitle = true,
  showPrice = true,
  showSale = true,
}: {
  item: (typeof PRODUCTS)[number]
  carousel: boolean
  narrow: boolean
  tight?: boolean
  showWishlist?: boolean
  showTitle?: boolean
  showPrice?: boolean
  showSale?: boolean
}) {
  const { boot, state } = useBuilder()
  const off = item.compare > item.price ? Math.round((1 - item.price / item.compare) * 100) : 0
  const shots = Array.from(new Set([item.image, item.hover].filter(Boolean)))
  const href = (item as { href?: string }).href || '#'
  const productId = Number(item.id)
  const canWish = Number.isFinite(productId) && productId > 0
  const wished = canWish && Array.isArray(boot.storefront?.wishIds) && boot.storefront.wishIds.includes(productId)
  const editing = state.mode !== 'view'
  return (
    <a
      href={href}
      onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }}
      className="group block"
      style={{ scrollSnapAlign: 'start', minWidth: carousel ? (narrow ? '78%' : 240) : undefined, color: 'inherit', textDecoration: 'none' }}
    >
      <div className={`ashwa-card-media relative aspect-[3/4] overflow-hidden bg-foreground/[.04] ${tight ? 'rounded-none' : 'rounded-xl sm:rounded-2xl'}`}>
        <div className="absolute inset-0" data-card-images>
          {shots.map((src, index) => (
            <img key={src} data-card-img src={src} alt={index === 0 ? item.title : ''} className={`absolute inset-0 size-full object-cover transition-opacity duration-500 ${index === 0 ? 'opacity-100' : 'opacity-0'}`} />
          ))}
          {shots.length > 1 ? (
            <div className="ashwa-card-bars pointer-events-none absolute inset-x-2.5 bottom-2.5 flex gap-1 opacity-0 transition group-hover:opacity-100">
              {shots.map((src, index) => <span key={src} data-card-bar className={`h-[3px] flex-1 rounded-full ${index === 0 ? 'bg-white' : 'bg-white/45'}`} />)}
            </div>
          ) : null}
        </div>
        {item.featured ? <span className="absolute top-2.5 left-2.5 z-[1] rounded-md bg-foreground/85 px-2 py-0.5 text-[10px] font-bold tracking-wider text-background">FEATURED</span> : null}
        {showWishlist ? (
          <button
            type="button"
            {...(canWish && !editing ? {
              'data-wish-toggle': '',
              'data-wish-overlay': '',
              'data-product-id': String(productId),
              'data-wish-name': item.title,
              'data-wish-slug': String(href.split('/p/').pop() || '').split('?')[0],
              'data-wish-price': String(item.price),
              'data-wish-image': item.image || '',
              'data-on': wished ? '1' : '0',
              'aria-pressed': wished ? 'true' : 'false',
            } : {})}
            aria-label={wished ? 'Remove from wishlist' : 'Add to wishlist'}
            onClick={(event) => {
              event.preventDefault()
              event.stopPropagation()
            }}
            className={`ashwa-card-wish absolute top-2.5 right-2.5 z-[2] grid size-9 place-items-center rounded-full shadow-sm ring-1 backdrop-blur ${wished ? 'bg-foreground/[.08] text-foreground ring-foreground/20' : 'bg-background/90 text-foreground/55 ring-border/60'}`}
          >
            <HeartMark on={wished} />
          </button>
        ) : null}
      </div>
      {(showTitle || showPrice) ? (
        <div className="mt-2.5 px-0.5">
          {showTitle ? <p className="truncate text-[13.5px] text-muted">{item.title}</p> : null}
          {showTitle && item.colors && item.colors.length > 1 ? (
            <p className="ashwa-card-swatches mt-1.5 flex items-center gap-1">
              {item.colors.slice(0, 5).map((hex) => <span key={hex} className="size-3 rounded-full ring-1 ring-black/10" style={{ background: hex }} />)}
            </p>
          ) : null}
          {showPrice ? (
            <p className="mt-1 flex flex-wrap items-baseline gap-x-1.5 text-[13.5px]">
              <b className="text-foreground">{money(item.price)}</b>
              {showSale && off ? <span className="text-xs text-muted line-through">{money(item.compare)}</span> : null}
              {showSale && off ? <span className="ashwa-card-off text-xs font-semibold text-[#ff3f6c]">({off}% OFF)</span> : null}
            </p>
          ) : null}
        </div>
      ) : null}
    </a>
  )
}

function HeartMark({ on = false }: { on?: boolean }) {
  return (
    <svg data-wish-icon width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true" className={on ? 'fill-current text-foreground' : ''}>
      <path d="M19.5 12.6 12 20l-7.5-7.4a4.5 4.5 0 0 1 6.4-6.3L12 7.2l1.1-.9a4.5 4.5 0 0 1 6.4 6.3Z" />
    </svg>
  )
}

function VideoWidget({ node }: { node: BuilderNode }) {
  const url = str(node.content, 'url')
  if (url.includes('youtube') || url.includes('vimeo')) return <iframe title={str(node.content, 'title', 'Video')} src={url} style={{ width: '100%', aspectRatio: '16 / 9', border: 0 }} allow="autoplay; fullscreen" />
  return <video src={url} controls playsInline style={{ width: '100%', display: 'block' }} />
}

function AlertWidget({ node }: { node: BuilderNode }) {
  return (
    <div className="rounded-xl border border-border bg-card px-4 py-3 text-foreground">
      <strong className="font-display">{str(node.content, 'title')}</strong>
      <p className="mt-1 text-sm text-muted">{str(node.content, 'text')}</p>
    </div>
  )
}

function CounterWidget({ node }: { node: BuilderNode }) {
  return (
    <div className="text-center text-foreground">
      <div className="font-display text-4xl font-extrabold">{num(node.content, 'number', 0)}{str(node.content, 'suffix')}</div>
      <p className="mt-1 text-sm text-muted">{str(node.content, 'label')}</p>
    </div>
  )
}

function IconList({ node }: { node: BuilderNode }) {
  const items = Array.isArray(node.content.items) ? node.content.items as { icon?: string; text?: string }[] : []
  return (
    <ul className="m-0 grid list-none gap-2 p-0 text-foreground">
      {items.map((item) => (
        <li key={item.text} className="flex items-center gap-2 text-sm"><IconMark name={item.icon} size={16} />{item.text}</li>
      ))}
    </ul>
  )
}

function HtmlWidget({ node }: { node: BuilderNode }) {
  const source = new DOMParser().parseFromString(str(node.content, 'html'), 'text/html')
  const tags = new Set(['p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 'span', 'div', 'section', 'h1', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'a', 'img', 'table', 'thead', 'tbody', 'tr', 'td', 'th'])
  function clean(parent: Element, target: Element) {
    for (const child of Array.from(parent.childNodes)) {
      if (child.nodeType === Node.TEXT_NODE) {
        target.append(document.createTextNode(child.textContent || ''))
        continue
      }
      if (!(child instanceof Element) || child.namespaceURI !== 'http://www.w3.org/1999/xhtml' || !tags.has(child.localName)) continue
      const copy = document.createElement(child.localName)
      const attr = child.localName === 'a' ? 'href' : child.localName === 'img' ? 'src' : null
      if (attr && child.hasAttribute(attr)) {
        try {
          const url = new URL(child.getAttribute(attr) || '', location.href)
          if (url.protocol === 'https:' || url.protocol === 'http:') copy.setAttribute(attr, url.href)
        } catch { /* Invalid links render as plain content. */ }
      }
      if (child.localName === 'img') copy.setAttribute('alt', child.getAttribute('alt') || '')
      clean(child, copy)
      target.append(copy)
    }
  }
  const safe = document.createElement('div')
  clean(source.body, safe)
  return <div dangerouslySetInnerHTML={{ __html: safe.innerHTML }} />
}

function RatingWidget({ node }: { node: BuilderNode }) {
  return <p className="m-0 flex items-center gap-2 text-foreground"><StarRow value={num(node.content, 'value', 5)} /> <span className="text-sm text-muted">{str(node.content, 'label')}</span></p>
}

function GalleryWidget({ node }: { node: BuilderNode }) {
  const images = Array.isArray(node.content.images) ? node.content.images.map(String) : []
  return (
    <div className="grid grid-cols-3 gap-2">
      {images.map((src) => <img key={src} src={src} alt="" className="aspect-square w-full rounded-xl object-cover" />)}
    </div>
  )
}

function ProgressWidget({ node }: { node: BuilderNode }) {
  const value = Math.max(0, Math.min(100, num(node.content, 'value', 0)))
  return (
    <div>
      <div className="mb-1 flex justify-between text-sm text-foreground"><span>{str(node.content, 'label')}</span><span>{value}%</span></div>
      <div className="h-1.5 overflow-hidden rounded-pill bg-foreground/10"><div className="h-full bg-foreground" style={{ width: `${value}%` }} /></div>
    </div>
  )
}

function SocialWidget({ node }: { node: BuilderNode }) {
  const items = Array.isArray(node.content.items) ? node.content.items as { icon?: string; label?: string; href?: string }[] : []
  return (
    <div className="flex flex-wrap gap-2">
      {items.map((item) => (
        <a key={item.label} href={item.href || '#'} onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="grid size-10 place-items-center rounded-full border border-border text-foreground" title={item.label}><IconMark name={item.icon} size={16} /></a>
      ))}
    </div>
  )
}

function IconWidget({ node }: { node: BuilderNode }) {
  return <span className="inline-grid text-foreground"><IconMark name={str(node.content, 'icon', 'star')} size={num(node.content, 'size', 32)} /></span>
}

function Reviews({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const saved = Array.isArray(node.content.items) ? node.content.items as { name?: string; place?: string; text?: string; rating?: number }[] : []
  const fromStore = str(node.content, 'source', 'storefront') === 'storefront'
  const storeQuotes = boot.storefront?.testimonials || []
  const quotes = (fromStore && storeQuotes.length ? storeQuotes : saved).filter((item) => item.text)
  const liveShop = state.mode === 'view'
  if (liveShop && !quotes.length) return null
  if (!quotes.length) {
    return (
      <section className="rounded-2xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted">
        Add a real testimonial here. Sample quotes never appear on the live shop.
      </section>
    )
  }
  const average = quotes.length ? quotes.reduce((sum, item) => sum + Number(item.rating || 5), 0) / quotes.length : 0
  const rows = quotes.length >= 2
    ? [quotes.slice(0, Math.ceil(quotes.length / 2)), quotes.slice(Math.ceil(quotes.length / 2))]
    : [quotes]
  return (
    <section data-home-testimonials className="mt-0">
      <div className="mx-auto max-w-7xl px-3 text-center sm:px-6">
        <p className="text-[11px] font-bold tracking-[4px] text-muted">{str(node.content, 'kicker', 'LOVED BY CUSTOMERS')}</p>
        <h2 className="mt-2 font-display text-2xl font-extrabold tracking-tight sm:text-4xl">{str(node.content, 'heading', 'What our shoppers say')}</h2>
        <div className="mt-4 inline-flex items-center gap-3 rounded-pill border border-border bg-card px-4 py-2">
          <span className="font-display text-xl font-extrabold">{average.toFixed(1)}</span>
          <StarRow value={average} size={16} />
          <span className="text-xs text-muted">from {quotes.length} review{quotes.length === 1 ? '' : 's'}</span>
        </div>
      </div>
      <div className="mt-8 space-y-4 [mask-image:linear-gradient(to_right,transparent,black_6%,black_94%,transparent)]">
        {rows.map((row, index) => {
          const filled = fillRow(row)
          const loop = [...filled, ...filled]
          return (
            <div key={index} data-testimonial-row="" data-reverse={index === 1 ? '1' : undefined} className="flex cursor-grab gap-4 overflow-x-auto overscroll-x-contain px-1 select-none [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
              {loop.map((item, card) => {
                const parts = String(item.name || '').trim().split(/\s+/).filter(Boolean)
                const initials = parts.slice(0, 2).map((part) => part.slice(0, 1).toUpperCase()).join('') || '?'
                return (
                  <figure key={`${item.name}-${card}`} className="relative flex w-[290px] shrink-0 flex-col rounded-3xl border border-border bg-card p-6 sm:w-[360px]">
                    <QuoteMark />
                    <StarRow value={Number(item.rating || 5)} />
                    <blockquote className="mt-4 line-clamp-5 flex-1 text-[14.5px] leading-relaxed text-foreground/85">&ldquo;{item.text}&rdquo;</blockquote>
                    <figcaption className="mt-5 flex items-center gap-3">
                      <span className="grid size-10 shrink-0 place-items-center rounded-full bg-foreground text-[12px] font-bold text-background">{initials}</span>
                      <span className="min-w-0">
                        <span className="block truncate text-sm font-semibold">{item.name}</span>
                        {item.place ? <span className="block truncate text-xs text-muted">{item.place}</span> : null}
                      </span>
                    </figcaption>
                  </figure>
                )
              })}
            </div>
          )
        })}
      </div>
    </section>
  )
}

function fillRow<T>(row: T[]): T[] {
  const out = [...row]
  while (out.length < 8 && row.length) out.push(...row)
  return out
}

function StarRow({ value, size = 14 }: { value: number; size?: number }) {
  return (
    <span className="flex gap-0.5">
      {Array.from({ length: 5 }, (_, index) => {
        const on = index < Math.round(value)
        return (
          <svg key={index} xmlns="http://www.w3.org/2000/svg" width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className={on ? 'fill-amber-400 text-amber-400' : 'text-foreground/15'} aria-hidden="true">
            <path d="M11.525 2.209a.5.5 0 0 1 .95 0l2.123 6.536a.5.5 0 0 0 .475.345h6.873a.5.5 0 0 1 .294.908l-5.562 4.041a.5.5 0 0 0-.182.559l2.124 6.536a.5.5 0 0 1-.77.559l-5.562-4.041a.5.5 0 0 0-.588 0l-5.562 4.041a.5.5 0 0 1-.77-.559l2.124-6.536a.5.5 0 0 0-.182-.559L2.16 9.998a.5.5 0 0 1 .294-.908h6.873a.5.5 0 0 0 .475-.345z" />
          </svg>
        )
      })}
    </span>
  )
}

function QuoteMark() {
  return (
    <svg viewBox="0 0 24 24" className="absolute top-5 right-5 size-8 text-foreground/[.07]" fill="currentColor" aria-hidden="true">
      <path d="M7.2 6.5C4.4 8.1 3 10.6 3 13.8c0 2.4 1.5 4.2 3.6 4.2 1.9 0 3.2-1.4 3.2-3.2 0-1.7-1.2-3-2.9-3-.3 0-.7 0-1 .1.4-1.8 1.8-3.4 3.6-4.4L7.2 6.5Zm10 0c-2.8 1.6-4.2 4.1-4.2 7.3 0 2.4 1.5 4.2 3.6 4.2 1.9 0 3.2-1.4 3.2-3.2 0-1.7-1.2-3-2.9-3-.3 0-.7 0-1 .1.4-1.8 1.8-3.4 3.6-4.4l-2.3-1Z" />
    </svg>
  )
}

function Accordion({ node }: { node: BuilderNode }) {
  const items = Array.isArray(node.content.items) ? node.content.items as { title?: string; body?: string; icon?: string }[] : []
  const [open, setOpen] = useState(0)
  const mode = str(node.content, 'mode', 'accordion')
  if (mode === 'tabs') {
    const current = items[open] || items[0]
    return (
      <div>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', marginBottom: 14 }}>
          {items.map((item, index) => (
            <button key={item.title} type="button" onClick={() => setOpen(index)} style={{ border: 0, borderRadius: 999, padding: '8px 12px', cursor: 'pointer', fontWeight: 700, background: open === index ? '#14161c' : '#f3f4f6', color: open === index ? '#fff' : '#14161c' }}>{item.title}</button>
          ))}
        </div>
        <p style={{ margin: 0, color: '#4b5160', lineHeight: 1.55 }}>{current?.body}</p>
      </div>
    )
  }
  return (
    <div>
      {items.map((item, index) => (
        <div key={`${item.title}-${index}`} style={{ borderTop: '1px solid #e6e8ee' }}>
          <button type="button" onClick={() => setOpen(open === index ? -1 : index)} style={{ width: '100%', textAlign: 'left', background: 'transparent', border: 0, padding: '12px 0', fontWeight: 700, cursor: 'pointer', display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8 }}>
            <span style={{ display: 'inline-flex', alignItems: 'center', gap: 8 }}>{item.icon ? <IconMark name={item.icon} size={16} /> : null}{item.title}</span>
            <span>{open === index ? '–' : '+'}</span>
          </button>
          <div style={{ maxHeight: open === index ? 220 : 0, overflow: 'hidden', transition: 'max-height .25s ease' }}>
            <p style={{ margin: '0 0 12px', color: '#4b5160', lineHeight: 1.55 }}>{item.body}</p>
          </div>
        </div>
      ))}
    </div>
  )
}

function Countdown({ node }: { node: BuilderNode }) {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(timer)
  }, [])
  const hours = num(node.content, 'hours', 18)
  const fixed = str(node.content, 'endsAt')
  const end = str(node.content, 'mode') === 'fixed' && fixed ? new Date(fixed).getTime() : now + hours * 3600 * 1000 - (now % 1000)
  const remain = Math.max(0, end - (str(node.content, 'mode') === 'fixed' ? now : now))
  const evergreenEnd = (() => {
    const key = `ashwa-timer-${node.id}`
    const stored = Number(sessionStorage.getItem(key) || 0)
    if (stored > now) return stored
    const next = now + hours * 3600 * 1000
    sessionStorage.setItem(key, String(next))
    return next
  })()
  const left = str(node.content, 'mode') === 'fixed' ? remain : Math.max(0, evergreenEnd - now)
  const parts = [Math.floor(left / 3600000), Math.floor((left / 60000) % 60), Math.floor((left / 1000) % 60)]
  return (
    <div style={{ background: '#14161c', color: '#fff', borderRadius: 20, padding: 24 }}>
      <p style={{ margin: 0, letterSpacing: 1.5, fontSize: 12, textTransform: 'uppercase', color: '#c5c8d0' }}>{str(node.content, 'label', 'Ends in')}</p>
      <div style={{ display: 'flex', gap: 10, marginTop: 14 }}>
        {parts.map((part, i) => (
          <div key={i} style={{ minWidth: 64, background: 'rgba(255,255,255,.08)', borderRadius: 12, padding: '10px 8px', textAlign: 'center' }}>
            <div style={{ fontSize: 28, fontWeight: 800 }}>{String(part).padStart(2, '0')}</div>
            <div style={{ fontSize: 11, color: '#c5c8d0' }}>{['Hours', 'Min', 'Sec'][i]}</div>
          </div>
        ))}
      </div>
    </div>
  )
}

function Marquee({ node }: { node: BuilderNode }) {
  const { boot } = useBuilder()
  const fromStore = str(node.content, 'source', 'storefront') === 'storefront'
  const storeLines = boot.storefront?.marquee || []
  const custom = str(node.content, 'text')
  const lines = fromStore && storeLines.length
    ? storeLines
    : custom.split('·').map((part) => part.trim()).filter(Boolean)
  const items = lines.length ? lines : ['Free shipping', 'Easy exchanges', 'Secure checkout']
  const loop = [...items, ...items]
  return (
    <div className="ashwa-marquee" aria-label="Store offers">
      <div className="ashwa-marquee-track">
        {loop.map((line, index) => <span key={`${line}-${index}`} className="ashwa-marquee-item">{line}</span>)}
      </div>
    </div>
  )
}

function Icons({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const fromStore = str(node.content, 'source', 'storefront') === 'storefront'
  const storeItems = boot.storefront?.highlights || []
  const saved = Array.isArray(node.content.items) ? node.content.items as { icon?: string; title?: string; text?: string }[] : []
  const items = (fromStore && storeItems.length ? storeItems : saved).slice(0, 4)
  if (!items.length) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Add highlights in Storefront, or edit items here.</p>
  }
  const cols = items.length === 4 ? 'lg:grid-cols-4' : items.length === 3 ? 'lg:grid-cols-3' : 'lg:grid-cols-2'
  return (
    <section className="mx-auto max-w-7xl">
      <div className={`mt-0 grid grid-cols-2 gap-2 sm:gap-3 ${cols}`}>
        {items.map((item) => (
          <div key={item.title} className="flex items-center gap-3 rounded-2xl border border-border px-3 py-3 sm:px-4 sm:py-4">
            <span className="grid size-9 shrink-0 place-items-center rounded-full bg-foreground/[.05] text-foreground/75"><IconMark name={item.icon || 'badge'} size={18} /></span>
            <span className="min-w-0">
              <span className="block text-[12.5px] leading-tight font-semibold sm:text-[13.5px]">{item.title}</span>
              {item.text ? <span className="mt-0.5 block text-[11px] leading-tight text-muted sm:text-[12px]">{item.text}</span> : null}
            </span>
          </div>
        ))}
      </div>
    </section>
  )
}

function Instagram({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const ig = boot.storefront?.instagram
  const images = ig?.images?.length ? ig.images : (Array.isArray(node.content.images) ? node.content.images.map(String) : [])
  const url = ig?.url || ''
  const shop = boot.storefront?.shopUrl || '#'
  if (!url && images.length < 3) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Set Instagram in store contact, and add product photos for the grid.</p>
  }
  return (
    <section className="mx-auto max-w-7xl">
      <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
        <div>
          <p className="text-[11px] font-bold tracking-[4px] text-muted">{str(node.content, 'kicker', 'STAY IN THE LOOP')}</p>
          <h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{str(node.content, 'heading', 'Follow us on Instagram')}</h2>
          <p className="mt-1 text-[14px] text-muted">New drops, styling ideas and offers{ig?.handle ? <> — <b className="text-foreground">@{ig.handle}</b></> : null}</p>
        </div>
        <a href={url || 'https://www.instagram.com/'} target="_blank" rel="noopener" onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="inline-flex items-center gap-2 rounded-pill bg-gradient-to-r from-[#f58529] via-[#dd2a7b] to-[#8134af] px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase">Follow →</a>
      </div>
      {images.length >= 3 ? (
        <div className={`mt-5 grid grid-cols-3 gap-1.5 sm:gap-3 ${images.length >= 6 ? 'lg:grid-cols-6' : ''}`}>
          {images.slice(0, 6).map((src) => (
            <a key={src} href={url || shop} onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="group relative block aspect-square overflow-hidden rounded-lg bg-foreground/[.05] sm:rounded-xl">
              <img src={src} alt="" loading="lazy" className="size-full object-cover transition duration-500 group-hover:scale-105" />
              <span className="absolute inset-0 bg-black/0 transition group-hover:bg-black/25" />
            </a>
          ))}
        </div>
      ) : null}
    </section>
  )
}

function WhatsApp({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const wa = boot.storefront?.whatsapp
  if (!wa?.number || !wa.href) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Add a WhatsApp number in store contact to show this block.</p>
  }
  const storeName = wa.storeName || 'us'
  const heading = str(node.content, 'heading', 'Need help choosing?')
  const text = str(node.content, 'text', '') || `Chat with ${storeName} on WhatsApp — sizes, colours, delivery, anything.`
  return (
    <section className="mx-auto max-w-7xl">
      <div className="flex flex-col gap-5 rounded-3xl border border-[#25D366]/25 bg-[#25D366]/[.07] p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
        <div className="flex items-center gap-4">
          <span className="grid size-12 shrink-0 place-items-center rounded-full bg-[#25D366] text-white"><IconMark name="chat" size={22} /></span>
          <span>
            <span className="block font-display text-xl font-extrabold tracking-tight sm:text-2xl">{heading}</span>
            <span className="mt-0.5 block text-[14px] text-muted">{text}</span>
          </span>
        </div>
        <a href={wa.href} target="_blank" rel="noopener" onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="inline-flex w-max items-center gap-2 rounded-pill bg-[#25D366] px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase transition hover:gap-3">Chat on WhatsApp →</a>
      </div>
    </section>
  )
}

function Categories({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const limit = Math.max(1, Math.min(12, num(node.content, 'limit', 6)))
  const tiles = (boot.storefront?.categories || []).slice(0, limit)
  const shop = boot.storefront?.shopUrl || '#'
  const circles = str(node.content, 'layout', 'tiles') === 'circles'
  if (!tiles.length) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Add categories with products to show Shop by category.</p>
  }
  const kicker = str(node.content, 'kicker', 'EXPLORE')
  const heading = str(node.content, 'heading', 'Shop by category')
  // Columns follow the tile count (max 6), so four categories fill the row instead of leaving a gap.
  const cols = Math.min(tiles.length, circles ? 6 : 5)
  return (
    <section className={`aw aw-cats mx-auto max-w-7xl${circles ? ' aw-cats--circles' : ''}`} style={{ ['--aw-cols' as string]: cols } as CSSProperties}>
      {(kicker || heading) ? (
        <div className="aw-head">
          <div>
            {kicker ? <p className="aw-kicker">{kicker}</p> : null}
            {heading ? <h2 className="aw-title">{heading}</h2> : null}
          </div>
          <a href={shop} onClick={blockInEditor} className="aw-link">See all →</a>
        </div>
      ) : null}
      <div className="aw-cats-grid">
        {tiles.map((c) => (
          <a key={c.slug} href={c.href || '#'} onClick={blockInEditor} className="aw-cat">
            {circles ? (
              <span className="aw-cat-ring">{c.img ? <img src={c.img} alt="" loading="lazy" /> : <span className="aw-cat-letter">{(c.name || '?').slice(0, 1)}</span>}</span>
            ) : (c.img ? <img src={c.img} alt="" loading="lazy" /> : <span className="aw-cat-letter">{(c.name || '?').slice(0, 1)}</span>)}
            <span className="aw-cat-body">
              <span className="aw-cat-name">{c.name}</span>
              <span className="aw-cat-meta">{c.n ? `${c.n} style${c.n === 1 ? '' : 's'} · ` : ''}Shop →</span>
            </span>
          </a>
        ))}
      </div>
    </section>
  )
}

/** Site-relative links (/shop) get the install path; full URLs, #anchors and mailto/tel stay as typed. */
export function storeHref(raw: string, base = ''): string {
  const link = (raw || '').trim()
  if (!link) return '#'
  if (/^(javascript|data|vbscript):/i.test(link.replace(/[\s\u0000-\u001f]+/g, ''))) return '#'
  if (link.startsWith('//')) return '#'
  if (link.startsWith('/') && base && link !== base && !link.startsWith(base + '/') && !link.startsWith(base + '?')) return base + link
  return link
}

function useHref() {
  const { boot } = useBuilder()
  const base = (boot.storefront?.base || '').replace(/\/+$/, '')
  return (raw: string) => storeHref(raw, base)
}

function blockInEditor(event: { preventDefault: () => void }) {
  if (document.body.classList.contains('ashwa-builder')) event.preventDefault()
}

type BannerItem = { image?: string; kicker?: string; heading?: string; cta?: string; href?: string }

function Banners({ node }: { node: BuilderNode }) {
  const { state } = useBuilder()
  const toHref = useHref()
  const items = (Array.isArray(node.content.items) ? node.content.items as BannerItem[] : []).filter((item) => item.image)
  const layout = ['split', 'trio', 'feature'].includes(str(node.content, 'layout')) ? str(node.content, 'layout') : (items.length === 2 ? 'split' : 'trio')
  const kicker = str(node.content, 'kicker')
  const heading = str(node.content, 'heading')
  if (!items.length) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Add 2–3 banners with a photo in Content.</p>
  }
  const shown = items.slice(0, layout === 'split' ? 2 : 3)
  return (
    <section className={`aw aw-banners aw-banners--${layout}${str(node.content, 'height', 'tall') === 'short' ? ' aw-banners--short' : ''} mx-auto max-w-7xl`}>
      {(kicker || heading) ? (
        <div className="aw-head">
          <div>
            {kicker ? <p className="aw-kicker">{kicker}</p> : null}
            {heading ? <h2 className="aw-title">{heading}</h2> : null}
          </div>
        </div>
      ) : null}
      <div className="aw-banners-grid">
        {shown.map((item, index) => (
          <a key={`${item.image}-${index}`} href={toHref(item.href || '')} onClick={blockInEditor} className="aw-banner">
            <img src={item.image} alt={item.heading || ''} loading="lazy" />
            <span className="aw-banner-body">
              {item.kicker ? <span className="aw-banner-kicker" style={{ display: 'block' }}>{item.kicker}</span> : null}
              {item.heading ? <span className="aw-banner-title" style={{ display: 'block' }}>{item.heading}</span> : null}
              {item.cta ? <span className="aw-banner-cta">{item.cta} →</span> : null}
            </span>
          </a>
        ))}
      </div>
    </section>
  )
}

function Story({ node }: { node: BuilderNode }) {
  const { state } = useBuilder()
  const toHref = useHref()
  const image = str(node.content, 'image')
  const heading = str(node.content, 'heading')
  const text = str(node.content, 'text')
  const cta = str(node.content, 'cta')
  const stats = (Array.isArray(node.content.stats) ? node.content.stats as { value?: string; label?: string }[] : []).filter((row) => row.value)
  if (!image && !heading && !text) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Add a photo and a few lines about the brand.</p>
  }
  const tone = ['cream', 'dark', 'plain', 'card'].includes(str(node.content, 'tone')) ? str(node.content, 'tone') : 'cream'
  const side = str(node.content, 'side', 'left') === 'right' ? 'right' : 'left'
  return (
    <section className={`aw aw-story aw-story--${tone} aw-story--${side} mx-auto max-w-7xl`}>
      <div className="aw-story-inner">
        {image ? <div className="aw-story-media"><img src={image} alt={heading} loading="lazy" /></div> : null}
        <div className="aw-story-copy">
          {str(node.content, 'kicker') ? <p className="aw-kicker">{str(node.content, 'kicker')}</p> : null}
          {heading ? <h2 className="aw-story-title">{heading}</h2> : null}
          {text ? <p className="aw-story-text">{text}</p> : null}
          {stats.length ? (
            <div className="aw-story-stats">
              {stats.slice(0, 3).map((row, index) => <div key={index} className="aw-story-stat"><b>{row.value}</b><span>{row.label}</span></div>)}
            </div>
          ) : null}
          {cta ? <a href={toHref(str(node.content, 'href', '#'))} onClick={blockInEditor} className="aw-btn aw-btn--dark">{cta} →</a> : null}
        </div>
      </div>
    </section>
  )
}

function Newsletter({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const [email, setEmail] = useState('')
  const [status, setStatus] = useState<'idle' | 'busy' | 'done' | 'error'>('idle')
  const [message, setMessage] = useState('')
  const tone = str(node.content, 'tone', 'dark') === 'light' ? 'light' : 'dark'
  const url = boot.storefront?.subscribeUrl || ''
  async function submit(event: { preventDefault: () => void }) {
    event.preventDefault()
    if (state.mode !== 'view' || status === 'busy') return
    if (!url) { setStatus('error'); setMessage('Sign-up is not available right now.'); return }
    setStatus('busy')
    setMessage('')
    try {
      const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ email, choice: '', popup: `builder-${node.id}`.slice(0, 40) }),
      })
      const data = await res.json().catch(() => ({})) as { ok?: boolean; error?: string }
      if (res.ok && data.ok) {
        setStatus('done')
        setMessage(str(node.content, 'success', 'You are on the list.'))
        setEmail('')
      } else {
        setStatus('error')
        setMessage(data.error || 'Could not subscribe. Try again.')
      }
    } catch {
      setStatus('error')
      setMessage('Could not subscribe. Check your connection.')
    }
  }
  return (
    <section className={`aw aw-news aw-news--${tone} mx-auto max-w-7xl`}>
      <div className="aw-news-inner">
        {str(node.content, 'kicker') ? <p className="aw-kicker">{str(node.content, 'kicker')}</p> : null}
        {str(node.content, 'heading') ? <h2 className="aw-news-title">{str(node.content, 'heading')}</h2> : null}
        {str(node.content, 'text') ? <p className="aw-news-text">{str(node.content, 'text')}</p> : null}
        {status === 'done' ? (
          <p className="aw-news-note" role="status" style={{ marginTop: 24, fontWeight: 700 }}>{message}</p>
        ) : (
          <form className="aw-news-form" onSubmit={submit} noValidate={false}>
            <input type="email" required maxLength={190} autoComplete="email" value={email} onChange={(event) => setEmail(event.target.value)} placeholder={str(node.content, 'placeholder', 'Email address')} aria-label={str(node.content, 'placeholder', 'Email address')} />
            <button type="submit" disabled={status === 'busy'}>{status === 'busy' ? '…' : str(node.content, 'button', 'Subscribe')}</button>
          </form>
        )}
        {status === 'error' ? <p className="aw-news-note is-error" role="alert">{message}</p> : null}
        {status !== 'done' ? <p className="aw-news-fine">No spam. Unsubscribe any time.</p> : null}
      </div>
    </section>
  )
}

function ShopLook({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const portraits = (boot.storefront?.portraits || []).slice(0, 5)
  const shop = boot.storefront?.shopUrl || '#'
  if (portraits.length < 3) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Need at least 3 product photos for Shop the look.</p>
  }
  return (
    <section className="mx-auto max-w-7xl">
      <div className="mb-4 flex items-end justify-between">
        <div>
          <p className="text-[11px] font-bold tracking-[4px] text-muted">{str(node.content, 'kicker', 'THE EDIT')}</p>
          <h2 className="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{str(node.content, 'heading', 'Shop the look')}</h2>
        </div>
        <a href={shop} onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="text-[13px] font-semibold text-muted hover:text-foreground">See all</a>
      </div>
      <div className="ashwa-portrait-row">
        {portraits.map((ph) => (
          <a key={ph.url} href={ph.href || '#'} onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="ashwa-portrait">
            <img src={ph.url} alt={ph.name} loading="lazy" />
            <span>{ph.name}</span>
          </a>
        ))}
      </div>
    </section>
  )
}

function LimitedOffer({ node }: { node: BuilderNode }) {
  const { boot, state } = useBuilder()
  const offer = boot.storefront?.offer
  if (!offer?.on || !offer.maxOff) {
    if (state.mode === 'view' || state.preview) return null
    return <p className="px-3 text-sm text-muted">Limited offer shows when products have 10%+ discount.</p>
  }
  return (
    <section className="mx-auto max-w-7xl">
      <a href={offer.href || '#'} onClick={(event) => { if (document.body.classList.contains('ashwa-builder')) event.preventDefault() }} className="group relative isolate flex flex-col gap-6 overflow-hidden rounded-3xl bg-[#0b0d12] p-7 text-white sm:flex-row sm:items-center sm:justify-between sm:p-10">
        <span className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_90%_0%,rgba(255,63,108,.35),transparent_55%),radial-gradient(ellipse_at_0%_100%,rgba(212,160,23,.28),transparent_55%)]" />
        <div>
          <p className="text-[11px] font-bold tracking-[4px] text-white/60">{str(node.content, 'kicker', 'LIMITED OFFER')}</p>
          <h2 className="mt-2 font-display text-3xl leading-tight font-extrabold tracking-tight sm:text-5xl">Up to {offer.maxOff}% off</h2>
          <p className="mt-2 text-[14.5px] text-white/75">{str(node.content, 'sub', 'On selected styles — while stock lasts.')}</p>
          <span className="mt-6 inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3">{str(node.content, 'cta', 'Shop offers')} →</span>
        </div>
        {offer.items?.length ? (
          <div className="flex gap-3">
            {offer.items.map((item, index) => (
              <span key={index} className="relative block aspect-[3/4] w-24 overflow-hidden rounded-xl bg-white/10 sm:w-32">
                {item.img ? <img src={item.img} alt="" className="size-full object-cover" /> : null}
                {item.off ? <span className="absolute top-1.5 left-1.5 rounded-md bg-[#ff3f6c] px-1.5 py-0.5 text-[10px] font-bold">{item.off}% OFF</span> : null}
              </span>
            ))}
          </div>
        ) : null}
      </a>
    </section>
  )
}

function HowTo({ node }: { node: BuilderNode }) {
  const saved = Array.isArray(node.content.items) ? node.content.items as { icon?: string; title?: string; text?: string }[] : []
  const fallback = [
    { icon: 'bag', title: 'Pick your style', text: 'Browse the collection and add what you love to your bag.' },
    { icon: 'wallet', title: 'Pay your way', text: 'UPI · Cards · COD — checkout is secure.' },
    { icon: 'truck', title: 'Delivered to you', text: 'Packed with care and shipped to your door.' },
  ]
  const items = (saved.length ? saved : fallback).filter((item) => item.title || item.text)
  const kicker = str(node.content, 'kicker', '')
  return (
    <section className="mx-auto max-w-7xl">
      <div className="text-center">
        {kicker ? <p className="text-[11px] font-bold tracking-[4px] text-muted">{kicker}</p> : null}
        <h2 className={`font-display text-2xl font-extrabold tracking-tight sm:text-3xl${kicker ? ' mt-1' : ''}`}>{str(node.content, 'heading', 'How to order')}</h2>
      </div>
      <ol className="mt-7 grid list-none gap-3 p-0 sm:grid-cols-3 sm:gap-5">
        {items.slice(0, 3).map((item, index) => (
          <li key={item.title || index} className="relative flex gap-4 rounded-2xl border border-border p-5 sm:flex-col sm:gap-0 sm:p-6">
            <span className="absolute top-5 right-5 font-display text-4xl leading-none font-extrabold text-foreground/[.07] sm:top-6 sm:right-6 sm:text-5xl">0{index + 1}</span>
            <span className="grid size-11 shrink-0 place-items-center rounded-full bg-foreground/[.05] text-foreground/80"><IconMark name={item.icon || 'bag'} size={20} /></span>
            <span className="min-w-0 sm:mt-5">
              <span className="block text-[15px] font-bold">{item.title}</span>
              <span className="mt-1 block text-[13.5px] leading-relaxed text-muted">{item.text}</span>
            </span>
          </li>
        ))}
      </ol>
    </section>
  )
}
