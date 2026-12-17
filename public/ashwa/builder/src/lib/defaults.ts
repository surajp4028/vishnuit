import type { Box, BuilderNode, Device, StyleBag, WidgetType } from '../types/schema'

export function uid(prefix = 'n'): string {
  return `${prefix}-${Math.random().toString(36).slice(2, 8)}`
}

export function box(t = 0, r = t, b = t, l = r): Box {
  return { t, r, b, l }
}

export function styles(desktop: StyleBag, tablet: StyleBag = {}, mobile: StyleBag = {}) {
  return { desktop, tablet, mobile }
}

export function makeNode(type: BuilderNode['type'], name: string, content: Record<string, unknown>, style: ReturnType<typeof styles>, children: BuilderNode[] = []): BuilderNode {
  return {
    id: uid(type),
    type,
    name,
    content,
    styles: style,
    children,
  }
}

export function makeColumn(width: number, children: BuilderNode[] = []): BuilderNode {
  return makeNode('column', 'Column', {}, styles({ display: 'flex', direction: 'column', gap: 16, width, align: 'stretch' }), children)
}

export function makeRow(columns: BuilderNode[]): BuilderNode {
  return makeNode('row', 'Row', {}, styles({ display: 'flex', direction: 'row', gap: 24, align: 'stretch' }, { direction: 'column' }, { direction: 'column', gap: 16 }), columns)
}

export function makeSection(widths: number[], children: BuilderNode[] = []): BuilderNode {
  const cols = widths.map((width, i) => makeColumn(width, children[i] ? [children[i]] : []))
  return makeNode(
    'section',
    'Section',
    { video: '' },
    styles({
      display: 'block',
      maxWidth: 'boxed',
      padding: box(64, 24),
      background: '#ffffff',
      minHeight: 0,
    }),
    [makeRow(cols)],
  )
}

const NAMES: Record<WidgetType, string> = {
  heading: 'Heading',
  text: 'Text',
  button: 'Button',
  image: 'Image',
  spacer: 'Spacer',
  divider: 'Divider',
  hero: 'Hero slider',
  products: 'Products',
  producttabs: 'Product tabs',
  reviews: 'Reviews',
  accordion: 'Accordion',
  countdown: 'Countdown',
  icons: 'Highlights',
  howto: 'How to order',
  instagram: 'Instagram',
  whatsapp: 'WhatsApp',
  marquee: 'Offer marquee',
  categories: 'Categories',
  look: 'Shop the look',
  offer: 'Limited offer',
  video: 'Video',
  alert: 'Alert',
  counter: 'Counter',
  iconlist: 'Icon list',
  html: 'HTML',
  rating: 'Star rating',
  gallery: 'Gallery',
  progress: 'Progress',
  social: 'Social icons',
  icon: 'Icon',
  home: 'Home page',
  banners: 'Collection banners',
  story: 'Brand story',
  newsletter: 'Newsletter',
}

export function makeWidget(type: WidgetType): BuilderNode {
  const content = defaultContent(type)
  const look = defaultStyle(type)
  return makeNode(type, NAMES[type], content, look)
}

function defaultStyle(type: WidgetType) {
  if (type === 'heading') return styles({ fontSize: 32, fontWeight: 750, lineHeight: 1.15, color: '#14161c', textAlign: 'left' }, { fontSize: 28 }, { fontSize: 24 })
  if (type === 'text') return styles({ fontSize: 16, lineHeight: 1.6, color: '#3f4450' })
  if (type === 'button') return styles({ fontSize: 14, fontWeight: 700, color: '#ffffff', background: '#14161c', radius: 999, padding: box(12, 22) })
  if (type === 'home') return styles({ maxWidth: 'full', padding: box(0), background: '#ffffff', minHeight: 0 })
  if (type === 'hero') return styles({ minHeight: 440, color: '#ffffff', textAlign: 'left' }, { minHeight: 400 }, { minHeight: 420, textAlign: 'left' })
  if (type === 'spacer') return styles({ minHeight: 40 })
  if (type === 'products') return styles({ columns: 4, gap: 18 }, { columns: 2 }, { columns: 1, gap: 14 })
  if (type === 'producttabs') return styles({ columns: 4, gap: 12, padding: box(48, 24), background: '#ffffff' }, { columns: 2 }, { columns: 2, gap: 10 })
  if (type === 'reviews') return styles({ columns: 3, gap: 16 }, { columns: 2 }, { columns: 1 })
  if (type === 'icons') return styles({ columns: 4, gap: 16 }, { columns: 2 }, { columns: 1 })
  return styles({})
}

export function stylesFor(type: BuilderNode['type']) {
  if (type === 'section') return styles({ display: 'block', maxWidth: 'boxed', padding: box(64, 24), background: '#ffffff' })
  if (type === 'row') return styles({ display: 'flex', direction: 'row', gap: 24, align: 'stretch' }, { direction: 'column' }, { direction: 'column', gap: 16 })
  if (type === 'column') return styles({ display: 'flex', direction: 'column', gap: 16, width: 100, align: 'stretch' })
  return defaultStyle(type)
}

export function defaultContent(type: WidgetType): Record<string, unknown> {
  switch (type) {
    case 'heading':
      return { text: 'A headline with room to breathe', tag: 'h2' }
    case 'text':
      return { text: 'Write the line that makes someone stay. Keep it short, specific, and easy to scan.' }
    case 'button':
      return { text: 'Shop the edit', href: '/shop', icon: 'arrow', hoverBg: '#000000', hoverColor: '#ffffff', hoverScale: 1.03 }
    case 'image':
      return { src: 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=1400&q=80', alt: 'Lookbook', ratio: '16/9', fit: 'cover', caption: '', lightbox: true }
    case 'spacer':
      return { height: 32 }
    case 'divider':
      return { style: 'solid', width: 100, color: '#e4e6eb', thickness: 1 }
    case 'hero':
      return {
        source: 'storefront',
        autoplay: true,
        speed: 5,
        arrows: true,
        dots: true,
        transition: 'slide',
        slides: [
          {
            image: 'https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=1800&q=80',
            badge: 'New season',
            heading: 'Cut to last',
            sub: 'Tailored layers, quiet colour, and pieces you will actually wear.',
            cta: 'Shop women',
            href: '/shop',
          },
          {
            image: 'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=1800&q=80',
            badge: 'Just in',
            heading: 'Evening, simplified',
            sub: 'One sharp silhouette. Nothing extra.',
            cta: 'Shop the drop',
            href: '/shop',
          },
        ],
      }
    case 'products':
      return {
        source: 'all',
        category: 'Women',
        productIds: [],
        sort: 'newest',
        limit: 8,
        view: 'grid',
        showImage: true,
        showHover: true,
        showCategory: true,
        showTitle: true,
        showRating: true,
        showPrice: true,
        showExcerpt: false,
        showCart: false,
        showQuick: false,
      }
    case 'producttabs':
      return {
        heading: 'GOTTA HAVE IT',
        showHeading: true,
        view: 'grid',
        columns: 4,
        showDots: true,
        showWishlist: true,
        showTitle: true,
        showPrice: true,
        showSale: true,
        defaultTab: 0,
        tabStyle: 'text',
        tabs: [
          { id: 'tab-men', label: 'SHOP MEN', source: 'category', category: 'Men', productIds: [], sort: 'newest', limit: 4 },
          { id: 'tab-women', label: 'SHOP WOMEN', source: 'category', category: 'Women', productIds: [], sort: 'newest', limit: 4 },
          { id: 'tab-acc', label: 'ACCESSORIES', source: 'category', category: 'Accessories', productIds: [], sort: 'newest', limit: 4 },
        ],
      }
    case 'accordion':
      return {
        items: [
          { title: 'How long does shipping take?', body: 'Metro orders usually leave the same day and arrive in 2–5 days. Remote pins take a little longer.' },
          { title: 'Can I return it?', body: 'Unworn pieces can come back within 7 days. We email a pickup as soon as the request is approved.' },
          { title: 'Do you ship cash on delivery?', body: 'Yes, on most pins. The exact option shows at checkout after the address is entered.' },
        ],
      }
    case 'countdown':
      return { mode: 'evergreen', hours: 18, label: 'Flash edit ends in', endsAt: '' }
    case 'icons':
      return { source: 'storefront', items: [] }
    case 'instagram':
      return { source: 'storefront' }
    case 'whatsapp':
      return { source: 'storefront', heading: 'Need help choosing?', text: '' }
    case 'howto':
      return {
        kicker: '',
        heading: 'How to order',
        items: [
          { icon: 'bag', title: 'Pick your style', text: 'Browse the collection and add what you love to your bag.' },
          { icon: 'wallet', title: 'Pay your way', text: 'UPI · Cards · COD — checkout is secure.' },
          { icon: 'truck', title: 'Delivered to you', text: 'Packed with care and shipped to your door.' },
        ],
      }
    case 'marquee':
      return { source: 'storefront', text: '', speed: 18 }
    case 'categories':
      return { source: 'storefront', kicker: 'EXPLORE', heading: 'Shop by category' }
    case 'look':
      return { source: 'storefront', kicker: 'THE EDIT', heading: 'Shop the look' }
    case 'offer':
      return { source: 'storefront' }
    case 'reviews':
      return { source: 'storefront', kicker: 'LOVED BY CUSTOMERS', heading: 'What our shoppers say', items: [] }
    case 'video':
      return { url: 'https://www.youtube.com/embed/dQw4w9WgXcQ', title: 'Film' }
    case 'alert':
      return { title: 'Just in', text: 'New pieces are live. Free shipping over \u20B91,999.', tone: 'info' }
    case 'counter':
      return { number: 1284, suffix: '+', label: 'Verified reviews' }
    case 'iconlist':
      return { items: [{ icon: 'check', text: 'Lab tested' }, { icon: 'check', text: 'Easy returns' }, { icon: 'check', text: 'Secure checkout' }] }
    case 'html':
      return { html: '<p>Custom HTML</p>' }
    case 'rating':
      return { value: 4.8, label: '1284 reviews' }
    case 'gallery':
      return { images: [
        'https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?auto=format&fit=crop&w=800&q=80',
      ] }
    case 'progress':
      return { label: 'Cotton', value: 80 }
    case 'social':
      return { items: [{ icon: 'heart', label: 'Instagram', href: '#' }, { icon: 'mail', label: 'Email', href: '#' }, { icon: 'globe', label: 'Site', href: '#' }] }
    case 'icon':
      return { icon: 'star', size: 32 }
    case 'home':
      return { source: 'storefront' }
    case 'banners':
      return {
        kicker: '',
        heading: '',
        layout: 'trio',
        height: 'tall',
        items: [
          { image: 'https://images.unsplash.com/photo-1610030469983-98e550d6193c?auto=format&fit=crop&w=1200&q=80', kicker: 'The festive edit', heading: 'Sarees', cta: 'Shop sarees', href: '/shop' },
          { image: 'https://images.unsplash.com/photo-1583391733956-3750e0ff4e8b?auto=format&fit=crop&w=1200&q=80', kicker: 'Everyday ease', heading: 'Kurtas', cta: 'Shop kurtas', href: '/shop' },
          { image: 'https://images.unsplash.com/photo-1594938298603-c8148c4dae35?auto=format&fit=crop&w=1200&q=80', kicker: 'Sharp layers', heading: 'Ready to wear', cta: 'Shop now', href: '/shop' },
        ],
      }
    case 'story':
      return {
        image: 'https://images.unsplash.com/photo-1558171813-4c088753af8f?auto=format&fit=crop&w=1400&q=80',
        kicker: 'OUR STORY',
        heading: 'Made by hand, worn for years',
        text: 'Every piece starts with a weaver or an embroiderer we know by name. Small batches, honest fabric, and finishing you can feel.',
        cta: 'Read our story',
        href: '/about',
        side: 'left',
        tone: 'cream',
        stats: [
          { value: '120+', label: 'Artisans' },
          { value: '18k', label: 'Happy customers' },
          { value: '4.8★', label: 'Average rating' },
        ],
      }
    case 'newsletter':
      return {
        kicker: 'PRIVATE LIST',
        heading: 'First look at every new drop',
        text: 'Join for early access, styling notes and a welcome offer on your first order.',
        placeholder: 'Email address',
        button: 'Subscribe',
        success: 'You are on the list. Watch your inbox.',
        tone: 'dark',
      }
    default:
      return {}
  }
}
