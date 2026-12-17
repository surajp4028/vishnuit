export type Device = 'desktop' | 'tablet' | 'mobile'

export type Box = { t: number; r: number; b: number; l: number }

export type SizeUnit = 'px' | '%' | 'em' | 'rem' | 'vh' | 'vw'

export type HoverStyle = {
  background?: string
  color?: string
  borderColor?: string
  scale?: number
  lift?: number
  duration?: number
}

export type StyleBag = {
  hidden?: boolean
  display?: 'block' | 'flex' | 'grid'
  direction?: 'row' | 'column' | 'row-reverse' | 'column-reverse'
  justify?: 'start' | 'center' | 'end' | 'between' | 'around'
  align?: 'start' | 'center' | 'end' | 'stretch'
  gap?: number
  gapUnit?: SizeUnit
  rowGap?: number
  rowGapUnit?: SizeUnit
  colGap?: number
  colGapUnit?: SizeUnit
  columns?: number
  width?: number
  widthUnit?: SizeUnit
  maxWidth?: 'full' | 'boxed'
  contentWidth?: number
  contentWidthUnit?: SizeUnit
  heightMode?: 'default' | 'full' | 'min-height'
  height?: number
  heightUnit?: SizeUnit
  minHeight?: number
  minHeightUnit?: SizeUnit
  maxHeight?: number
  maxHeightUnit?: SizeUnit
  overflow?: 'visible' | 'hidden'
  padding?: Box
  paddingUnit?: SizeUnit
  margin?: Box
  marginUnit?: SizeUnit
  fontFamily?: string
  fontWeight?: number
  fontStyle?: 'normal' | 'italic'
  fontSize?: number
  fontSizeUnit?: SizeUnit
  lineHeight?: number
  letterSpacing?: number
  letterSpacingUnit?: SizeUnit
  textTransform?: 'none' | 'uppercase' | 'capitalize' | 'lowercase'
  textDecoration?: 'none' | 'underline' | 'line-through'
  textShadow?: string
  color?: string
  textAlign?: 'left' | 'center' | 'right'
  background?: string
  bgType?: 'classic' | 'gradient' | 'video' | 'slideshow'
  bgPosition?: string
  bgPosX?: number
  bgPosY?: number
  bgPosXUnit?: SizeUnit
  bgPosYUnit?: SizeUnit
  bgAttachment?: '' | 'scroll' | 'fixed'
  bgRepeat?: '' | 'no-repeat' | 'repeat' | 'repeat-x' | 'repeat-y'
  bgSize?: '' | 'cover' | 'contain' | 'auto' | 'custom'
  bgSizeCustom?: number
  bgSizeCustomUnit?: SizeUnit
  gradientFrom?: string
  gradientTo?: string
  gradientAngle?: number
  gradientType?: 'linear' | 'radial'
  gradientFromStop?: number
  gradientToStop?: number
  gradientPosition?: string
  backgroundImage?: string
  bgVideoLink?: string
  bgVideoStart?: number
  bgVideoEnd?: number
  bgPlayOnce?: boolean
  bgPlayOnMobile?: boolean
  bgVideoFallback?: string
  bgSlideshow?: string[]
  bgSlideshowDuration?: number
  bgSlideshowLoop?: boolean
  bgSlideshowKenBurns?: boolean
  overlay?: number
  overlayColor?: string
  overlayBlend?: string
  radius?: number
  radiusBox?: Box
  radiusUnit?: SizeUnit
  shadow?: 'none' | 'sm' | 'md' | 'lg' | 'custom'
  shadowX?: number
  shadowY?: number
  shadowBlur?: number
  shadowSpread?: number
  shadowColor?: string
  borderWidth?: number
  borderBox?: Box
  borderUnit?: SizeUnit
  borderStyle?: 'none' | 'solid' | 'dashed' | 'dotted' | 'double'
  borderColor?: string
  textGradient?: boolean
  shape?: 'none' | 'wave' | 'tilt'
  zIndex?: number
  hover?: HoverStyle
}

export type Styles = {
  desktop: StyleBag
  tablet: StyleBag
  mobile: StyleBag
}

export type WidgetType =
  | 'heading'
  | 'text'
  | 'button'
  | 'image'
  | 'spacer'
  | 'divider'
  | 'hero'
  | 'products'
  | 'producttabs'
  | 'reviews'
  | 'accordion'
  | 'countdown'
  | 'icons'
  | 'howto'
  | 'instagram'
  | 'whatsapp'
  | 'marquee'
  | 'categories'
  | 'look'
  | 'offer'
  | 'video'
  | 'alert'
  | 'counter'
  | 'iconlist'
  | 'html'
  | 'rating'
  | 'gallery'
  | 'progress'
  | 'social'
  | 'icon'
  | 'home'
  | 'banners'
  | 'story'
  | 'newsletter'

export type NodeType = 'section' | 'row' | 'column' | WidgetType

export type BuilderNode = {
  id: string
  type: NodeType
  name: string
  locked?: boolean
  hidden?: boolean
  htmlId?: string
  className?: string
  customCss?: string
  content: Record<string, unknown>
  styles: Styles
  children: BuilderNode[]
}

export type ThemeTokens = {
  primary?: string
  accent?: string
  headingFont?: string
  bodyFont?: string
  buttonRadius?: string
}

export type PageDoc = {
  version: 1
  fresh?: boolean
  nodes: BuilderNode[]
  theme?: ThemeTokens
}

export type Boot = {
  mode: 'edit' | 'view'
  /** page | post — same builder, different save target */
  entityType?: 'page' | 'post'
  pageId?: number
  /** localStorage key suffix, e.g. page-12 / post-4 */
  storageKey?: string
  title?: string
  status?: 'draft' | 'publish'
  hasDraft?: boolean
  hasRevision?: boolean
  api?: string
  csrf?: string
  publicUrl?: string
  pagesUrl?: string
  backLabel?: string
  chromeUrl?: string
  uploadUrl?: string
  mediaUrl?: string
  categories?: string[]
  look?: string
  theme?: ThemeTokens
  storefront?: {
    banners?: { image: string; kicker?: string; heading?: string; sub?: string; cta?: string; href?: string }[]
    highlights?: { icon?: string; title?: string; text?: string }[]
    testimonials?: { name?: string; place?: string; text?: string; rating?: number }[]
    marquee?: string[]
    instagram?: { url: string; handle?: string; images?: string[] } | null
    whatsapp?: { number: string; href: string; storeName?: string } | null
    interval?: number
    theme?: ThemeTokens
    categories?: { name: string; slug: string; href?: string; img?: string | null; n?: number }[]
    portraits?: { name: string; href?: string; url: string }[]
    offer?: { on?: boolean; maxOff?: number; href?: string; items?: { img?: string | null; off?: number }[] }
    shopUrl?: string
    subscribeUrl?: string
    /** Install path, e.g. "/ashwa" — prefixed to site-relative links like /shop. */
    base?: string
    wishIds?: number[]
    /** Live catalog — Products widgets must use this, not mock fashion SKUs. */
    products?: {
      id: string
      title: string
      category: string
      price: number
      compare: number
      rating: number
      image: string
      hover: string
      excerpt: string
      created: number
      featured?: boolean
      href?: string
      colors?: string[]
    }[]
  }
  doc?: PageDoc
}

export const WIDGETS: { type: WidgetType; label: string; hint: string; group: string }[] = [
  // Storefront first in source order (Elements panel also sorts this group to top).
  { type: 'hero', label: 'Hero slider', hint: 'Home banners', group: 'Storefront' },
  { type: 'marquee', label: 'Offer marquee', hint: 'Scrolling offers', group: 'Storefront' },
  { type: 'icons', label: 'Highlights', hint: 'Trust strip', group: 'Storefront' },
  { type: 'products', label: 'Products', hint: 'Catalog grid', group: 'Storefront' },
  { type: 'producttabs', label: 'Product tabs', hint: 'Men / Women / Accessories', group: 'Storefront' },
  { type: 'look', label: 'Shop the look', hint: 'Portrait row', group: 'Storefront' },
  { type: 'banners', label: 'Collection banners', hint: '2–3 big image tiles', group: 'Storefront' },
  { type: 'story', label: 'Brand story', hint: 'Photo + text', group: 'Storefront' },
  { type: 'categories', label: 'Categories', hint: 'Shop by category', group: 'Storefront' },
  { type: 'offer', label: 'Limited offer', hint: 'Sale banner', group: 'Storefront' },
  { type: 'howto', label: 'How to order', hint: '3 steps', group: 'Storefront' },
  { type: 'instagram', label: 'Instagram', hint: 'Follow grid', group: 'Storefront' },
  { type: 'whatsapp', label: 'WhatsApp', hint: 'Chat CTA', group: 'Storefront' },
  { type: 'reviews', label: 'Reviews', hint: 'Testimonials', group: 'Conversion' },
  { type: 'newsletter', label: 'Newsletter', hint: 'Email signup', group: 'Conversion' },
  { type: 'accordion', label: 'Accordion', hint: 'FAQ', group: 'Conversion' },
  { type: 'countdown', label: 'Countdown', hint: 'Timer', group: 'Conversion' },
  { type: 'counter', label: 'Counter', hint: 'Number', group: 'Conversion' },
  { type: 'progress', label: 'Progress', hint: 'Bar', group: 'Conversion' },
  { type: 'rating', label: 'Star rating', hint: 'Stars', group: 'Conversion' },
  { type: 'social', label: 'Social icons', hint: 'Links', group: 'Conversion' },
  { type: 'heading', label: 'Heading', hint: 'Title', group: 'Basic' },
  { type: 'text', label: 'Text', hint: 'Paragraph', group: 'Basic' },
  { type: 'button', label: 'Button', hint: 'Call to action', group: 'Basic' },
  { type: 'image', label: 'Image', hint: 'Photo', group: 'Basic' },
  { type: 'video', label: 'Video', hint: 'Player', group: 'Basic' },
  { type: 'icon', label: 'Icon', hint: 'Single icon', group: 'Basic' },
  { type: 'gallery', label: 'Gallery', hint: 'Images', group: 'Basic' },
  { type: 'iconlist', label: 'Icon list', hint: 'List', group: 'Basic' },
  { type: 'alert', label: 'Alert', hint: 'Notice', group: 'Basic' },
  { type: 'html', label: 'HTML', hint: 'Custom', group: 'Basic' },
  { type: 'spacer', label: 'Spacer', hint: 'Vertical space', group: 'Layout' },
  { type: 'divider', label: 'Divider', hint: 'Line', group: 'Layout' },
]

export const LAYOUTS: { id: string; label: string; widths: number[] }[] = [
  { id: '1', label: '1 column', widths: [100] },
  { id: '50', label: '50 / 50', widths: [50, 50] },
  { id: '33', label: '3 columns', widths: [33.33, 33.33, 33.34] },
  { id: '25', label: '4 columns', widths: [25, 25, 25, 25] },
  { id: '30', label: '30 / 70', widths: [30, 70] },
  { id: '70', label: '70 / 30', widths: [70, 30] },
  { id: '20', label: '5 columns', widths: [20, 20, 20, 20, 20] },
  { id: '16', label: '6 columns', widths: [16.66, 16.66, 16.67, 16.67, 16.67, 16.67] },
]
