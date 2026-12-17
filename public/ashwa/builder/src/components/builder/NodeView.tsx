import type { CSSProperties, ReactNode } from 'react'
import { useEffect, useState } from 'react'
import { SortableContext, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { useDroppable } from '@dnd-kit/core'
import { CSS } from '@dnd-kit/utilities'
import { GripVertical, Pencil, Plus, X } from 'lucide-react'
import type { BuilderNode, StyleBag } from '../../types/schema'
import { findNode, findParent } from '../../lib/tree'
import { useBuilder } from '../../store/builderStore'
import { resolveStyle, toCss, isOverridden, hoverCss } from '../../lib/style'
import { WidgetBody } from '../widgets/render'

export function NodeView({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const editing = api.state.mode === 'edit' && !api.state.preview
  const selected = api.state.selectedId === node.id
  const [hot, setHot] = useState(false)
  const [pulse, setPulse] = useState(false)
  useEffect(() => {
    const onLand = (event: Event) => {
      const id = (event as CustomEvent<string>).detail
      if (id !== node.id) return
      setPulse(true)
      window.setTimeout(() => setPulse(false), 420)
    }
    window.addEventListener('ashwa-land', onLand)
    return () => window.removeEventListener('ashwa-land', onLand)
  }, [node.id])
  const style = resolveStyle(node, api.state.device)
  const sortable = useSortable({
    id: node.id,
    disabled: !editing || !!node.locked,
    data: { kind: 'node', nodeType: node.type },
  })
  const drop = useDroppable({ id: `drop:${node.id}`, disabled: !editing || node.type !== 'column' })
  if ((style.hidden || node.hidden) && !editing) return null
  // View mode: drop whole section when its only storefront widget has nothing to show
  // (empty Instagram / offer / etc. was leaving huge padded white gaps above the footer).
  if (!editing && node.type === 'section' && sectionEmptyInView(node, api.boot)) {
    return null
  }
  const css = toCss(style)
  if (editing && (style.hidden || node.hidden)) css.opacity = 0.45
  if (node.type === 'section') {
    css.maxWidth = '100%'
    css.width = '100%'
  }
  if (node.type === 'row') {
    css.display = 'block'
    css.width = '100%'
  }
  if (node.type === 'column') {
    css.minWidth = 0
    if (api.state.device !== 'desktop' && !isOverridden(node, api.state.device, 'width')) css.width = '100%'
  }
  const shape = node.type === 'section' ? style.shape : 'none'

  return (
    <div
      ref={sortable.setNodeRef}
      data-bid={node.id}
      data-element-id={node.id}
      data-kind={node.type}
      id={node.htmlId || undefined}
      className={[node.className, pulse ? 'ashwa-land' : ''].filter(Boolean).join(' ') || undefined}
      style={{
        ...css,
        ...(hot ? hoverCss(style.hover) : null),
        transition: hot || style.hover ? 'all .25s ease' : sortable.transition,
        transform: CSS.Transform.toString(sortable.transform),
        margin: css.margin ?? 0,
        position: 'relative',
        outline: editing ? (selected ? '1.5px solid #D6107C' : '1px dashed transparent') : undefined,
        outlineOffset: 2,
        boxSizing: 'border-box',
      }}
      onMouseEnter={(event) => {
        setHot(true)
        if (editing && !selected) event.currentTarget.style.outlineColor = 'rgba(214,16,124,.55)'
      }}
      onMouseLeave={(event) => {
        setHot(false)
        if (editing && !selected) event.currentTarget.style.outlineColor = 'transparent'
      }}
      onClick={(event) => {
        if (!editing) return
        event.stopPropagation()
        api.dispatch({ type: 'select', id: node.id })
      }}
    >
      {node.type === 'section' ? <SectionMedia style={style} contentVideo={strVideo(node)} mobile={api.state.device === 'mobile'} /> : null}
      {(node.type === 'section' || node.type === 'column') && (style.overlay || style.overlayColor) ? <div style={{ position: 'absolute', inset: 0, background: style.overlayColor || '#000000', opacity: (style.overlay ?? 0) / 100, mixBlendMode: (style.overlayBlend || 'normal') as CSSProperties['mixBlendMode'], pointerEvents: 'none', zIndex: 1 }} /> : null}
      {editing && selected && !node.locked && isWidget(node) ? (
        <button type="button" title="Drag" {...sortable.listeners} {...sortable.attributes} style={pencil}><Pencil size={12} /></button>
      ) : null}
      {editing && selected && !node.locked && node.type === 'section' ? (
        <div
          style={handle}
          onClick={(event) => {
            event.stopPropagation()
            api.dispatch({ type: 'select', id: node.id })
          }}
        >
          <BarButton title="Add section" onClick={() => api.insertSectionAfter(node.id)}><Plus size={12} /></BarButton>
          <button type="button" title="Drag section" {...sortable.listeners} {...sortable.attributes} style={barBtn}><GripVertical size={12} /></button>
          <BarButton title="Delete" onClick={() => api.remove(node.id)}><X size={12} /></BarButton>
        </div>
      ) : null}
      {editing && selected && !node.locked && node.type !== 'section' && !isWidget(node) ? (
        <div style={handle} onClick={(event) => event.stopPropagation()}>
          <BarButton title="Duplicate" onClick={() => api.duplicate(node.id)}><Plus size={12} /></BarButton>
          <button type="button" title="Drag" {...sortable.listeners} {...sortable.attributes} style={barBtn}><GripVertical size={12} /></button>
          <BarButton title="Delete" onClick={() => api.remove(node.id)}><X size={12} /></BarButton>
        </div>
      ) : null}
      {editing && node.type === 'column' ? <ColumnResize node={node} /> : null}
      <div ref={node.type === 'column' ? drop.setNodeRef : undefined} style={{ position: 'relative', zIndex: 1, width: '100%', minWidth: 0, minHeight: node.type === 'column' && node.children.length === 0 ? 72 : 'inherit', outline: drop.isOver ? '1.5px dashed #D6107C' : undefined }}>
        {node.type === 'column' && node.children.length === 0 && editing ? <p style={{ margin: 0, padding: 16, textAlign: 'center', color: '#8b909a', fontSize: 13 }}>Drop a widget here</p> : null}
        {isWidget(node) ? <WidgetBody node={node} /> : (
          <SortableContext items={node.children.map((child) => child.id)} strategy={verticalListSortingStrategy}>
            <div data-column-body={node.type === 'column' ? '1' : undefined} style={node.type === 'row' ? { display: 'flex', flexDirection: css.flexDirection || 'row', gap: css.gap, alignItems: css.alignItems, width: '100%', minWidth: 0 } : node.type === 'section' ? { position: 'relative', zIndex: 1, maxWidth: style.maxWidth === 'full' ? '100%' : (style.contentWidth != null ? `${style.contentWidth}${style.contentWidthUnit || 'px'}` : 1120), margin: '0 auto', width: '100%' } : undefined}>
              {node.children.map((child) => <NodeView key={child.id} node={child} />)}
            </div>
          </SortableContext>
        )}
      </div>
      {shape === 'wave' || shape === 'tilt' ? (
        <svg viewBox="0 0 1440 80" preserveAspectRatio="none" style={{ position: 'absolute', left: 0, right: 0, bottom: -1, width: '100%', height: 48 }}>
          <path fill="#ffffff" d={shape === 'wave' ? 'M0,40 C240,80 480,0 720,40 C960,80 1200,0 1440,40 L1440,80 L0,80 Z' : 'M0,80 L1440,0 L1440,80 Z'} />
        </svg>
      ) : null}
    </div>
  )
}

function isWidget(node: BuilderNode): boolean {
  return node.type !== 'section' && node.type !== 'row' && node.type !== 'column'
}

function deepestWidget(node: BuilderNode): BuilderNode | null {
  if (isWidget(node)) return node
  for (const child of node.children || []) {
    const found = deepestWidget(child)
    if (found) return found
  }
  return null
}

function sectionEmptyInView(section: BuilderNode, boot: ReturnType<typeof useBuilder>['boot']): boolean {
  const widget = deepestWidget(section)
  if (!widget) return false
  const type = widget.type
  if (type === 'instagram') {
    const ig = boot.storefront?.instagram
    const images = ig?.images?.length
      ? ig.images
      : (Array.isArray(widget.content.images) ? widget.content.images : [])
    return !ig?.url && images.length < 3
  }
  if (type === 'banners') {
    return !(Array.isArray(widget.content.items) && (widget.content.items as { image?: string }[]).some((item) => item && item.image))
  }
  if (type === 'whatsapp') {
    return !boot.storefront?.whatsapp?.number
  }
  if (type === 'look') {
    return (boot.storefront?.portraits || []).length < 3
  }
  if (type === 'offer') {
    const offer = boot.storefront?.offer
    return !offer?.on || !offer.maxOff
  }
  if (type === 'categories') {
    return !(boot.storefront?.categories || []).length
  }
  if (type === 'icons') {
    const fromStore = String(widget.content.source || 'storefront') === 'storefront'
    const items = fromStore ? (boot.storefront?.highlights || []) : (Array.isArray(widget.content.items) ? widget.content.items : [])
    return items.length === 0
  }
  if (type === 'marquee') {
    const fromStore = String(widget.content.source || 'storefront') === 'storefront'
    const lines = fromStore ? (boot.storefront?.marquee || []) : []
    const text = typeof widget.content.text === 'string' ? widget.content.text.trim() : ''
    return fromStore ? lines.length === 0 : text === ''
  }
  if (type === 'reviews') {
    const fromStore = String(widget.content.source || 'storefront') === 'storefront'
    const saved = Array.isArray(widget.content.items) ? widget.content.items : []
    const store = boot.storefront?.testimonials || []
    return (fromStore ? store : saved).length === 0
  }
  return false
}

function strVideo(node: BuilderNode): string {
  return typeof node.content.video === 'string' ? node.content.video : ''
}

function SectionMedia({ style, contentVideo, mobile }: { style: StyleBag; contentVideo: string; mobile: boolean }) {
  const link = style.bgType === 'video' ? (style.bgVideoLink || contentVideo) : contentVideo
  const slides = (style.bgSlideshow || []).filter(Boolean)
  const [slide, setSlide] = useState(0)
  useEffect(() => {
    if (style.bgType !== 'slideshow' || slides.length < 2) return
    const ms = Math.max(500, style.bgSlideshowDuration ?? 5000)
    const id = window.setInterval(() => {
      setSlide((current) => {
        const next = current + 1
        if (next >= slides.length) return style.bgSlideshowLoop === false ? current : 0
        return next
      })
    }, ms)
    return () => window.clearInterval(id)
  }, [style.bgType, style.bgSlideshowDuration, style.bgSlideshowLoop, slides.length])
  if (style.bgType === 'slideshow' && slides.length) {
    const url = slides[Math.min(slide, slides.length - 1)]
    return (
      <div
        aria-hidden
        style={{
          position: 'absolute',
          inset: 0,
          backgroundImage: `url(${url})`,
          backgroundSize: 'cover',
          backgroundPosition: 'center',
          pointerEvents: 'none',
          zIndex: 0,
          transform: style.bgSlideshowKenBurns ? 'scale(1.08)' : undefined,
          transition: style.bgSlideshowKenBurns ? `transform ${Math.max(500, style.bgSlideshowDuration ?? 5000)}ms ease` : 'opacity .4s ease',
        }}
      />
    )
  }
  if (!link) return null
  if (mobile && style.bgType === 'video' && !style.bgPlayOnMobile) return null
  const file = /\.(mp4|webm|ogg)(\?|$)/i.test(link)
  if (file || style.bgType !== 'video') {
    if (!file && !contentVideo) return null
    const src = file ? link : contentVideo
    if (!src) return null
    return (
      <video
        src={src}
        autoPlay
        muted
        loop={!style.bgPlayOnce}
        playsInline
        style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover', pointerEvents: 'none', zIndex: 0 }}
      />
    )
  }
  const embed = embedUrl(link, style.bgVideoStart, style.bgVideoEnd)
  if (!embed) return null
  return (
    <div style={{ position: 'absolute', inset: 0, overflow: 'hidden', pointerEvents: 'none', zIndex: 0 }}>
      <iframe
        title="Background video"
        src={embed}
        allow="autoplay; encrypted-media"
        style={{ position: 'absolute', top: '50%', left: '50%', width: '177.77%', height: '177.77%', transform: 'translate(-50%, -50%)', border: 0 }}
      />
    </div>
  )
}

function embedUrl(link: string, start?: number, end?: number): string | null {
  try {
    const url = new URL(link)
    const host = url.hostname.replace(/^www\./, '')
    if (host.includes('youtu')) {
      const id = host === 'youtu.be' ? url.pathname.slice(1) : url.searchParams.get('v')
      if (!id) return null
      const params = new URLSearchParams({ autoplay: '1', mute: '1', controls: '0', loop: '1', playlist: id })
      if (start != null) params.set('start', String(start))
      if (end != null) params.set('end', String(end))
      return `https://www.youtube.com/embed/${id}?${params.toString()}`
    }
    if (host.includes('vimeo.com')) {
      const id = url.pathname.split('/').filter(Boolean).pop()
      if (!id) return null
      const params = new URLSearchParams({ autoplay: '1', muted: '1', background: '1', loop: '1' })
      if (start != null) params.set('#t', `${start}s`)
      return `https://player.vimeo.com/video/${id}?${params.toString()}`
    }
  } catch {
    return null
  }
  return null
}

const barBtn: CSSProperties = { width: 26, height: 22, display: 'grid', placeItems: 'center', border: 0, background: 'transparent', color: '#fff', cursor: 'pointer' }
const handle: CSSProperties = { position: 'absolute', zIndex: 8, top: 0, left: '50%', transform: 'translate(-50%, -100%)', display: 'flex', background: '#D6107C', color: '#fff', borderRadius: '3px 3px 0 0' }
const pencil: CSSProperties = { position: 'absolute', zIndex: 8, top: 0, right: 0, transform: 'translateY(-100%)', width: 22, height: 20, display: 'grid', placeItems: 'center', border: 0, background: '#D6107C', color: '#fff', borderRadius: '3px 3px 0 0', cursor: 'grab' }

function BarButton({ title, onClick, children }: { title: string; onClick: () => void; children: ReactNode }) {
  return <button type="button" title={title} onClick={onClick} style={barBtn}>{children}</button>
}

function ColumnResize({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  if (api.state.device !== 'desktop') return null
  const spot = findParent(api.state.doc.nodes, node.id)
  const next = spot?.parent ? spot.parent.children[spot.index + 1] : null
  if (!next || next.type !== 'column') return null
  return (
    <div
      title="Drag to resize"
      onPointerDown={(event) => {
        event.stopPropagation()
        event.preventDefault()
        const spot = findParent(api.state.doc.nodes, node.id)
        const row = spot?.parent
        const next = row && spot ? row.children[spot.index + 1] : null
        const host = event.currentTarget.parentElement
        const rowEl = host?.parentElement
        const total = rowEl?.getBoundingClientRect().width || 1
        const startX = event.clientX
        const start = resolveStyle(node, 'desktop').width || 50
        const startNext = next ? (resolveStyle(next, 'desktop').width || 50) : 0
        const move = (e: PointerEvent) => {
          const delta = ((e.clientX - startX) / total) * 100
          const width = Math.round(Math.min(85, Math.max(15, start + delta)))
          if (host) host.style.width = `${width}%`
          const nextEl = host?.nextElementSibling as HTMLElement | null
          if (next && nextEl) nextEl.style.width = `${Math.round(Math.min(85, Math.max(15, startNext - (width - start))))}%`
        }
        const up = (e: PointerEvent) => {
          window.removeEventListener('pointermove', move)
          window.removeEventListener('pointerup', up)
          const delta = ((e.clientX - startX) / total) * 100
          const width = Math.round(Math.min(85, Math.max(15, start + delta)))
          const doc = structuredClone(api.state.doc)
          const current = findNode(doc.nodes, node.id)
          const sibling = next ? findNode(doc.nodes, next.id) : null
          if (current) current.styles.desktop.width = width
          if (sibling) sibling.styles.desktop.width = Math.round(Math.min(85, Math.max(15, startNext - (width - start))))
          api.commit(doc)
        }
        window.addEventListener('pointermove', move)
        window.addEventListener('pointerup', up)
      }}
      style={{ position: 'absolute', top: 0, right: -5, width: 10, bottom: 0, cursor: 'col-resize', zIndex: 6, display: 'flex', justifyContent: 'center' }}
    >
      <span style={{ width: 4, borderRadius: 2, background: '#D6107C', boxShadow: '0 0 8px #E2498A' }} />
    </div>
  )
}
