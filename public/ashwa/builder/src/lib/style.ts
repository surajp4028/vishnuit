import type { CSSProperties } from 'react'
import type { Box, BuilderNode, Device, HoverStyle, SizeUnit, StyleBag } from '../types/schema'

export function resolveStyle(node: BuilderNode, device: Device): StyleBag {
  const desktop = node.styles?.desktop ?? {}
  if (device === 'desktop') return { ...desktop }
  const tablet = { ...desktop, ...defined(node.styles?.tablet) }
  if (device === 'tablet') return tablet
  return { ...tablet, ...defined(node.styles?.mobile) }
}

function defined(bag?: StyleBag): StyleBag {
  if (!bag) return {}
  const out: StyleBag = {}
  ;(Object.keys(bag) as (keyof StyleBag)[]).forEach((key) => {
    const value = bag[key]
    if (value !== undefined && value !== '') (out as Record<string, unknown>)[key] = value
  })
  return out
}

const SHADOW = {
  none: 'none',
  sm: '0 1px 2px rgba(16,18,28,.08)',
  md: '0 12px 32px rgba(16,18,28,.12)',
  lg: '0 28px 70px rgba(16,18,28,.18)',
} as const

export function cssUnit(value?: string | null, fallback: SizeUnit = 'px'): SizeUnit {
  if (value === '%' || value === 'em' || value === 'rem' || value === 'vh' || value === 'vw' || value === 'px') return value
  return fallback
}

function boxCss(box?: Box, unit: SizeUnit = 'px'): string | undefined {
  if (!box) return undefined
  const u = cssUnit(unit)
  return `${box.t}${u} ${box.r}${u} ${box.b}${u} ${box.l}${u}`
}

function boxSide(box: Box | undefined, side: keyof Box, unit: SizeUnit = 'px'): string | undefined {
  if (!box || box[side] == null) return undefined
  return `${box[side]}${cssUnit(unit)}`
}

function gradientCss(style: StyleBag): string | undefined {
  if (!style.gradientFrom || !style.gradientTo) return undefined
  const from = `${style.gradientFrom} ${style.gradientFromStop ?? 0}%`
  const to = `${style.gradientTo} ${style.gradientToStop ?? 100}%`
  if (style.gradientType === 'radial') {
    const at = style.gradientPosition || 'center center'
    return `radial-gradient(circle at ${at}, ${from}, ${to})`
  }
  return `linear-gradient(${style.gradientAngle ?? 180}deg, ${from}, ${to})`
}

export function toCss(style: StyleBag): CSSProperties {
  const gradient = style.bgType === 'gradient' || style.gradientFrom ? gradientCss(style) : undefined
  const justify = style.justify === 'between'
    ? 'space-between'
    : style.justify === 'around'
      ? 'space-around'
      : style.justify === 'end'
        ? 'flex-end'
        : style.justify === 'center'
          ? 'center'
          : style.justify === 'start'
            ? 'flex-start'
            : undefined
  const align = style.align === 'end' ? 'flex-end' : style.align === 'center' ? 'center' : style.align === 'stretch' ? 'stretch' : style.align === 'start' ? 'flex-start' : undefined
  const classic = !style.bgType || style.bgType === 'classic'
  const fallback = style.bgType === 'video' && style.bgVideoFallback ? `url(${style.bgVideoFallback})` : undefined
  const image = classic && style.backgroundImage ? `url(${style.backgroundImage})` : fallback
  const layers = [image, style.bgType === 'gradient' ? gradient : undefined].filter(Boolean).join(', ')
  const rUnit = cssUnit(style.radiusUnit)
  const bUnit = cssUnit(style.borderUnit)
  const radius = style.radiusBox
    ? `${style.radiusBox.t}${rUnit} ${style.radiusBox.r}${rUnit} ${style.radiusBox.b}${rUnit} ${style.radiusBox.l}${rUnit}`
    : style.radius != null ? `${style.radius}${rUnit}` : undefined
  const borderStyle = style.borderStyle && style.borderStyle !== 'none' ? style.borderStyle : undefined
  const border = style.borderBox && borderStyle
    ? undefined
    : style.borderWidth && borderStyle
      ? `${style.borderWidth}${bUnit} ${borderStyle} ${style.borderColor || '#e4e6eb'}`
      : style.borderWidth
        ? `${style.borderWidth}${bUnit} solid ${style.borderColor || '#e4e6eb'}`
        : undefined
  const shadow = style.shadow === 'custom'
    ? `${style.shadowX ?? 0}px ${style.shadowY ?? 8}px ${style.shadowBlur ?? 24}px ${style.shadowSpread ?? 0}px ${style.shadowColor || 'rgba(16,18,28,.16)'}`
    : style.shadow ? SHADOW[style.shadow] : undefined
  const gapUnit = cssUnit(style.gapUnit)
  const rowU = cssUnit(style.rowGapUnit || style.gapUnit)
  const colU = cssUnit(style.colGapUnit || style.gapUnit)
  const gap = style.rowGap != null || style.colGap != null
    ? `${style.rowGap ?? style.gap ?? 0}${rowU} ${style.colGap ?? style.gap ?? 0}${colU}`
    : style.gap != null ? `${style.gap}${gapUnit}` : undefined
  const minHeight = style.heightMode === 'full'
    ? '100vh'
    : style.minHeight != null
      ? `${style.minHeight}${cssUnit(style.minHeightUnit)}`
      : undefined
  const height = style.height != null ? `${style.height}${cssUnit(style.heightUnit)}` : undefined
  const maxHeight = style.maxHeight != null ? `${style.maxHeight}${cssUnit(style.maxHeightUnit)}` : undefined
  const bgPos = image
    ? (style.bgPosition === 'initial'
      ? `${style.bgPosX ?? 0}${cssUnit(style.bgPosXUnit)} ${style.bgPosY ?? 0}${cssUnit(style.bgPosYUnit)}`
      : (style.bgPosition || undefined))
    : undefined
  const bgSize = image
    ? (style.bgSize === 'custom'
      ? `${style.bgSizeCustom ?? 100}${cssUnit(style.bgSizeCustomUnit, '%')} auto`
      : (style.bgSize || undefined))
    : undefined
  const widthUnit = cssUnit(style.widthUnit, '%')
  const css: CSSProperties = {
    display: style.display,
    flexDirection: style.direction,
    justifyContent: justify,
    alignItems: align,
    gap,
    width: style.width != null ? `${style.width}${widthUnit}` : undefined,
    height,
    minHeight,
    maxHeight,
    overflow: style.overflow,
    padding: boxCss(style.padding, cssUnit(style.paddingUnit)),
    margin: boxCss(style.margin, cssUnit(style.marginUnit)),
    fontFamily: style.fontFamily || undefined,
    fontWeight: style.fontWeight,
    fontStyle: style.fontStyle,
    fontSize: style.fontSize != null ? `${style.fontSize}${cssUnit(style.fontSizeUnit)}` : undefined,
    lineHeight: style.lineHeight,
    letterSpacing: style.letterSpacing != null ? `${style.letterSpacing}${cssUnit(style.letterSpacingUnit)}` : undefined,
    textTransform: style.textTransform,
    textDecoration: style.textDecoration,
    textShadow: style.textShadow || undefined,
    color: style.color,
    textAlign: style.textAlign,
    backgroundColor: style.background && style.background !== 'transparent' ? style.background : undefined,
    backgroundImage: !style.textGradient && layers ? layers : undefined,
    backgroundSize: bgSize || (fallback ? 'cover' : undefined),
    backgroundPosition: bgPos || (fallback ? 'center center' : undefined),
    backgroundRepeat: image ? (style.bgRepeat || undefined) : undefined,
    backgroundAttachment: image && style.bgAttachment ? style.bgAttachment : undefined,
    borderRadius: radius,
    boxShadow: shadow,
    border,
    borderTop: style.borderBox && borderStyle ? `${boxSide(style.borderBox, 't', bUnit)} ${borderStyle} ${style.borderColor || '#e4e6eb'}` : undefined,
    borderRight: style.borderBox && borderStyle ? `${boxSide(style.borderBox, 'r', bUnit)} ${borderStyle} ${style.borderColor || '#e4e6eb'}` : undefined,
    borderBottom: style.borderBox && borderStyle ? `${boxSide(style.borderBox, 'b', bUnit)} ${borderStyle} ${style.borderColor || '#e4e6eb'}` : undefined,
    borderLeft: style.borderBox && borderStyle ? `${boxSide(style.borderBox, 'l', bUnit)} ${borderStyle} ${style.borderColor || '#e4e6eb'}` : undefined,
    maxWidth: style.maxWidth === 'boxed'
      ? (style.contentWidth != null ? `${style.contentWidth}${cssUnit(style.contentWidthUnit)}` : '1120px')
      : style.maxWidth === 'full' ? '100%' : undefined,
    zIndex: style.zIndex,
  }
  if (style.textGradient && gradient) {
    css.backgroundImage = gradient
    css.WebkitBackgroundClip = 'text'
    css.WebkitTextFillColor = 'transparent'
  }
  return css
}

export function hoverCss(hover?: HoverStyle): CSSProperties {
  if (!hover) return {}
  const lift = hover.lift ?? 0
  const scale = hover.scale ?? 1
  return {
    backgroundColor: hover.background,
    color: hover.color,
    borderColor: hover.borderColor,
    transform: lift || scale !== 1 ? `translateY(${-lift}px) scale(${scale})` : undefined,
    transition: `all ${hover.duration ?? 0.25}s ease`,
  }
}

export function isOverridden(node: BuilderNode, device: Device, key: keyof StyleBag): boolean {
  if (device === 'desktop') return node.styles.desktop?.[key] !== undefined
  return node.styles[device]?.[key] !== undefined
}

export const FONTS = ['Inter', 'Plus Jakarta Sans', 'Playfair Display', 'Poppins', 'DM Sans', 'Outfit', 'Cormorant Garamond', 'Georgia']

export const SIZE_UNITS: SizeUnit[] = ['px', '%', 'em', 'rem', 'vh', 'vw']

export const BG_POSITIONS = [
  { value: '', label: 'Default' },
  { value: 'center center', label: 'Center Center' },
  { value: 'center left', label: 'Center Left' },
  { value: 'center right', label: 'Center Right' },
  { value: 'top center', label: 'Top Center' },
  { value: 'top left', label: 'Top Left' },
  { value: 'top right', label: 'Top Right' },
  { value: 'bottom center', label: 'Bottom Center' },
  { value: 'bottom left', label: 'Bottom Left' },
  { value: 'bottom right', label: 'Bottom Right' },
  { value: 'initial', label: 'Custom' },
] as const
