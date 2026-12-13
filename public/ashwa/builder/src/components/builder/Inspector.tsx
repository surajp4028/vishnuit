import { useState, type CSSProperties, type ReactNode } from 'react'
import { GripVertical, Paintbrush, Pencil, Settings, Trash2 } from 'lucide-react'
import type { BuilderNode, PageDoc } from '../../types/schema'
import { LAYOUTS } from '../../types/schema'
import { PRODUCTS } from '../../data/mockProducts'
import { makeColumn, makeRow } from '../../lib/defaults'
import { findNode } from '../../lib/tree'
import { useBuilder } from '../../store/builderStore'
import { IconMark, IconPicker } from './IconPicker'
import { ImageField } from './ImageField'
import { StyleControls } from './StyleControls'

export function Inspector() {
  const api = useBuilder()
  const node = api.selected
  return (
    <aside className="e-side" style={side}>
      <div style={{ display: 'flex', background: '#18191c', borderBottom: '1px solid #333438' }}>
        {([
          ['content', 'Content', Pencil],
          ['style', 'Style', Paintbrush],
          ['advanced', 'Advanced', Settings],
        ] as const).map(([tab, label, Icon]) => (
          <button key={tab} type="button" onClick={() => api.dispatch({ type: 'inspector', tab })} style={tabBtn(api.state.inspector === tab)}>
            <Icon size={18} />
            <span>{label}</span>
          </button>
        ))}
      </div>
      <div style={{ padding: 14, overflow: 'auto', flex: 1, minHeight: 0 }}>
        {!node ? <p style={muted}>Select a section, column, or widget.</p> : null}
        {node && api.state.inspector === 'content' ? <Content node={node} /> : null}
        {node && api.state.inspector === 'style' ? <StyleControls key={node.id} node={node} /> : null}
        {node && api.state.inspector === 'advanced' ? <Advanced node={node} /> : null}
      </div>
    </aside>
  )
}

function Content({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const set = (key: string, value: unknown) => api.setContent(node.id, { [key]: value })
  if (node.type === 'section') return <SectionContent node={node} />
  if (node.type === 'row') return <RowContent node={node} />
  if (node.type === 'column') return <p style={muted}>Set this column’s width in Style. Drag a widget in from the left.</p>
  if (node.type === 'heading') return (
    <>
      <Field label="Text"><input value={String(node.content.text || '')} onChange={(e) => set('text', e.target.value)} style={input} /></Field>
      <Field label="Tag"><select value={String(node.content.tag || 'h2')} onChange={(e) => set('tag', e.target.value)} style={input}>{['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].map((tag) => <option key={tag}>{tag}</option>)}</select></Field>
    </>
  )
  if (node.type === 'text') return <Field label="Text"><textarea rows={6} value={String(node.content.text || '')} onChange={(e) => set('text', e.target.value)} style={input} /></Field>
  if (node.type === 'button') return (
    <>
      <Field label="Label"><input value={String(node.content.text || '')} onChange={(e) => set('text', e.target.value)} style={input} /></Field>
      <Field label="Link"><input value={String(node.content.href || '')} onChange={(e) => set('href', e.target.value)} style={input} /></Field>
      <Field label="Icon"><select value={String(node.content.icon || '')} onChange={(e) => set('icon', e.target.value)} style={input}><option value="">None</option><option value="arrow">Arrow</option></select></Field>
      <Field label="Hover background"><input type="color" value={String(node.content.hoverBg || '#000000')} onChange={(e) => set('hoverBg', e.target.value)} /></Field>
      <Field label="Hover text"><input type="color" value={String(node.content.hoverColor || '#ffffff')} onChange={(e) => set('hoverColor', e.target.value)} /></Field>
      <Field label="Hover scale"><input type="number" step="0.01" value={Number(node.content.hoverScale || 1)} onChange={(e) => set('hoverScale', Number(e.target.value))} style={input} /></Field>
    </>
  )
  if (node.type === 'image') return (
    <>
      <ImageField label="Image" value={String(node.content.src || '')} onChange={(url) => set('src', url)} />
      <Field label="Alt"><input value={String(node.content.alt || '')} onChange={(e) => set('alt', e.target.value)} style={input} /></Field>
      <Field label="Caption"><input value={String(node.content.caption || '')} onChange={(e) => set('caption', e.target.value)} style={input} /></Field>
      <Field label="Position"><select value={String(node.content.place || 'full')} onChange={(e) => set('place', e.target.value)} style={input}><option value="full">Full width</option><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></Field>
      <Field label="Width %"><input type="number" value={Number(node.content.width || 100)} onChange={(e) => set('width', Number(e.target.value))} style={input} /></Field>
      <Field label="Frame"><select value={String(node.content.ratio || 'auto')} onChange={(e) => set('ratio', e.target.value)} style={input}><option value="auto">Original</option><option value="16/9">16 / 9</option><option value="4/3">4 / 3</option><option value="1/1">Square</option><option value="3/4">3 / 4</option></select></Field>
      <Field label="Fit"><select value={String(node.content.fit || 'cover')} onChange={(e) => set('fit', e.target.value)} style={input}><option value="cover">Cover</option><option value="contain">Full image</option><option value="fill">Stretch</option><option value="none">Original size</option></select></Field>
      <Field label="Focal point"><select value={String(node.content.focal || 'center')} onChange={(e) => set('focal', e.target.value)} style={input}><option value="center">Center</option><option value="top">Top</option><option value="bottom">Bottom</option><option value="left">Left</option><option value="right">Right</option></select></Field>
      <Check label="Lightbox" checked={Boolean(node.content.lightbox)} onChange={(v) => set('lightbox', v)} />
    </>
  )
  if (node.type === 'spacer') return <Field label="Height"><input type="number" value={Number(node.content.height || 40)} onChange={(e) => set('height', Number(e.target.value))} style={input} /></Field>
  if (node.type === 'divider') return (
    <>
      <Field label="Style"><select value={String(node.content.style || 'solid')} onChange={(e) => set('style', e.target.value)} style={input}><option>solid</option><option>dashed</option><option>dotted</option></select></Field>
      <Field label="Width %"><input type="number" value={Number(node.content.width || 100)} onChange={(e) => set('width', Number(e.target.value))} style={input} /></Field>
      <Field label="Color"><input type="color" value={String(node.content.color || '#e4e6eb')} onChange={(e) => set('color', e.target.value)} /></Field>
    </>
  )
  if (node.type === 'hero' || node.type === 'home') return <HeroContent node={node} />
  if (node.type === 'products') return <ProductsContent node={node} />
  if (node.type === 'producttabs') return <ProductTabsContent node={node} />
  if (node.type === 'reviews') return <ReviewsContent node={node} />
  if (node.type === 'accordion') return <AccordionContent node={node} />
  if (node.type === 'countdown') return (
    <>
      <Field label="Label"><input value={String(node.content.label || '')} onChange={(e) => set('label', e.target.value)} style={input} /></Field>
      <Field label="Mode"><select value={String(node.content.mode || 'evergreen')} onChange={(e) => set('mode', e.target.value)} style={input}><option value="evergreen">Evergreen</option><option value="fixed">Fixed date</option></select></Field>
      <Field label="Hours"><input type="number" value={Number(node.content.hours || 18)} onChange={(e) => set('hours', Number(e.target.value))} style={input} /></Field>
      <Field label="Ends at"><input type="datetime-local" value={String(node.content.endsAt || '')} onChange={(e) => set('endsAt', e.target.value)} style={input} /></Field>
    </>
  )
  if (node.type === 'icons') return <IconsContent node={node} />
  if (node.type === 'howto') return <HowToContent node={node} />
  if (node.type === 'marquee') return (
    <>
      <Field label="Source"><select value={String(node.content.source || 'storefront')} onChange={(e) => set('source', e.target.value)} style={input}><option value="storefront">Storefront marquee</option><option value="custom">Custom text</option></select></Field>
      {String(node.content.source || 'storefront') === 'custom' ? <Field label="Text"><input value={String(node.content.text || '')} onChange={(e) => set('text', e.target.value)} style={input} /></Field> : <p style={muted}>Uses Storefront → Marquee lines, same as the home page.</p>}
    </>
  )
  if (node.type === 'instagram') return <p style={muted}>Pulls Instagram URL + product images from the live storefront, same as home.</p>
  if (node.type === 'categories') return (
    <>
      <Field label="Kicker"><input value={String(node.content.kicker || 'EXPLORE')} onChange={(e) => set('kicker', e.target.value)} style={input} /></Field>
      <Field label="Heading"><input value={String(node.content.heading || 'Shop by category')} onChange={(e) => set('heading', e.target.value)} style={input} /></Field>
      <p style={muted}>Tiles come from live categories + product photos — same as home.</p>
    </>
  )
  if (node.type === 'look') return (
    <>
      <Field label="Kicker"><input value={String(node.content.kicker || 'THE EDIT')} onChange={(e) => set('kicker', e.target.value)} style={input} /></Field>
      <Field label="Heading"><input value={String(node.content.heading || 'Shop the look')} onChange={(e) => set('heading', e.target.value)} style={input} /></Field>
      <p style={muted}>Portrait strip from product photos — same as home.</p>
    </>
  )
  if (node.type === 'offer') return <p style={muted}>Shows when sale products hit 10%+ off — same Limited offer banner as home.</p>
  if (node.type === 'video') return (
    <>
      <Field label="URL"><input value={String(node.content.url || '')} onChange={(e) => set('url', e.target.value)} style={input} /></Field>
      <Field label="Title"><input value={String(node.content.title || '')} onChange={(e) => set('title', e.target.value)} style={input} /></Field>
    </>
  )
  if (node.type === 'alert') return (
    <>
      <Field label="Title"><input value={String(node.content.title || '')} onChange={(e) => set('title', e.target.value)} style={input} /></Field>
      <Field label="Text"><textarea rows={3} value={String(node.content.text || '')} onChange={(e) => set('text', e.target.value)} style={input} /></Field>
    </>
  )
  if (node.type === 'counter') return (
    <>
      <Field label="Number"><input type="number" value={Number(node.content.number || 0)} onChange={(e) => set('number', Number(e.target.value))} style={input} /></Field>
      <Field label="Suffix"><input value={String(node.content.suffix || '')} onChange={(e) => set('suffix', e.target.value)} style={input} /></Field>
      <Field label="Label"><input value={String(node.content.label || '')} onChange={(e) => set('label', e.target.value)} style={input} /></Field>
    </>
  )
  if (node.type === 'html') return <Field label="HTML"><textarea rows={8} value={String(node.content.html || '')} onChange={(e) => set('html', e.target.value)} style={input} /></Field>
  if (node.type === 'rating') return (
    <>
      <Field label="Value"><input type="number" step="0.1" min={0} max={5} value={Number(node.content.value || 5)} onChange={(e) => set('value', Number(e.target.value))} style={input} /></Field>
      <Field label="Label"><input value={String(node.content.label || '')} onChange={(e) => set('label', e.target.value)} style={input} /></Field>
    </>
  )
  if (node.type === 'progress') return (
    <>
      <Field label="Label"><input value={String(node.content.label || '')} onChange={(e) => set('label', e.target.value)} style={input} /></Field>
      <Field label="Percent"><input type="number" min={0} max={100} value={Number(node.content.value || 0)} onChange={(e) => set('value', Number(e.target.value))} style={input} /></Field>
    </>
  )
  if (node.type === 'icon') return (
    <>
      <IconPicker value={String(node.content.icon || 'star')} onChange={(icon) => set('icon', icon)} />
      <Field label="Size"><input type="number" value={Number(node.content.size || 32)} onChange={(e) => set('size', Number(e.target.value))} style={input} /></Field>
    </>
  )
  if (node.type === 'social') return <SocialContent node={node} />
  return null
}

function SectionContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  return (
    <>
      <p style={muted}>Add a row in this section</p>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 6 }}>
        {LAYOUTS.map((layout) => (
          <button key={layout.id} type="button" style={chip} onClick={() => api.commit(addRow(api.state.doc, node.id, layout.widths))}>{layout.label}</button>
        ))}
      </div>
      <Field label="Video URL"><input value={String(node.content.video || '')} onChange={(e) => api.setContent(node.id, { video: e.target.value })} style={input} /></Field>
    </>
  )
}

function RowContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  return (
    <div style={{ display: 'grid', gap: 6 }}>
      {LAYOUTS.map((layout) => (
        <button key={layout.id} type="button" style={chip} onClick={() => api.commit(replaceWidths(api.state.doc, node.id, layout.widths))}>{layout.label}</button>
      ))}
    </div>
  )
}

function addRow(doc: PageDoc, sectionId: string, widths: number[]): PageDoc {
  const next = structuredClone(doc)
  const section = findNode(next.nodes, sectionId)
  if (section?.type === 'section') section.children.push(makeRow(widths.map((width) => makeColumn(width))))
  return next
}

function replaceWidths(doc: PageDoc, rowId: string, widths: number[]): PageDoc {
  const next = structuredClone(doc)
  const row = findNode(next.nodes, rowId)
  if (!row || row.type !== 'row') return doc
  row.children = widths.map((width, index) => {
    const existing = row.children[index]
    if (existing) {
      existing.styles.desktop = { ...existing.styles.desktop, width }
      return existing
    }
    return makeColumn(width)
  })
  return next
}

function HeroContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const fromStore = String(node.content.source || 'storefront') === 'storefront'
  const banners = api.boot.storefront?.banners || []
  const slides = Array.isArray(node.content.slides) ? node.content.slides as Record<string, string>[] : []
  const [open, setOpen] = useState(0)
  const write = (next: Record<string, string>[]) => api.setContent(node.id, { slides: next, source: 'custom' })
  const slide = slides[open]
  return (
    <>
      <Field label="Source">
        <select value={String(node.content.source || 'storefront')} onChange={(e) => api.setContent(node.id, { source: e.target.value })} style={input}>
          <option value="storefront">Storefront banners</option>
          <option value="custom">Custom slides</option>
        </select>
      </Field>
      {fromStore ? <p style={muted}>{banners.length ? `${banners.length} banners from Storefront — same carousel as home.` : 'No storefront banners yet. Add them under Storefront → Banners.'}</p> : null}
      {!fromStore ? (
        <>
          {slides.map((item, index) => (
            <button key={index} type="button" onClick={() => setOpen(index)} style={{ ...chip, marginBottom: 6, fontWeight: open === index ? 700 : 500 }}>{item.heading || `Slide ${index + 1}`}</button>
          ))}
          {slide ? (
            <div style={{ border: '1px solid #34383e', borderRadius: 3, padding: 10, margin: '8px 0', background: '#141517' }}>
              {(['heading', 'sub', 'cta', 'href'] as const).map((key) => (
                <Field key={key} label={key[0].toUpperCase() + key.slice(1)}><input value={slide[key] || ''} onChange={(e) => { const next = slides.slice(); next[open] = { ...slide, [key]: e.target.value }; write(next) }} style={input} /></Field>
              ))}
              <ImageField label="Image" value={slide.image || ''} onChange={(url) => { const next = slides.slice(); next[open] = { ...slide, image: url }; write(next) }} />
              <button type="button" style={chip} onClick={() => { write(slides.filter((_, i) => i !== open)); setOpen(0) }}>Delete slide</button>
            </div>
          ) : null}
          <button type="button" style={chip} onClick={() => write([...slides, { heading: 'Slide', sub: 'Tell the story.', cta: 'Shop now', href: '#', image: 'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=1600&q=80' }])}>Add slide</button>
        </>
      ) : null}
      <Field label="Seconds"><input type="number" value={Number(node.content.speed || api.boot.storefront?.interval || 5)} onChange={(e) => api.setContent(node.id, { speed: Number(e.target.value) })} style={input} /></Field>
    </>
  )
}

function ProductsContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const set = (key: string, value: unknown) => api.setContent(node.id, { [key]: value })
  const ids = Array.isArray(node.content.productIds) ? node.content.productIds.map(String) : []
  return (
    <>
      <Field label="Source"><select value={String(node.content.source || 'all')} onChange={(e) => set('source', e.target.value)} style={input}><option value="all">All products</option><option value="category">Category</option><option value="manual">Manual</option></select></Field>
      <Field label="Category"><select value={String(node.content.category || 'Women')} onChange={(e) => set('category', e.target.value)} style={input}>{(api.boot.categories?.length ? api.boot.categories : ['Women', 'Men', 'Accessories', 'Ethnic wear', 'Sarees', 'Kurtas', 'Ready-to-wear']).map((name) => <option key={name}>{name}</option>)}</select></Field>
      <Field label="Sort"><select value={String(node.content.sort || 'best')} onChange={(e) => set('sort', e.target.value)} style={input}><option value="featured">Featured</option><option value="best">Best selling</option><option value="newest">Newest</option><option value="price-asc">Price low to high</option><option value="price-desc">Price high to low</option></select></Field>
      <Field label="Limit"><input type="number" value={Number(node.content.limit || 8)} onChange={(e) => set('limit', Number(e.target.value))} style={input} /></Field>
      <Field label="Kicker"><input value={String(node.content.kicker || '')} onChange={(e) => set('kicker', e.target.value)} style={input} /></Field>
      <Field label="Heading"><input value={String(node.content.heading || '')} onChange={(e) => set('heading', e.target.value)} style={input} /></Field>
      <Field label="View"><select value={String(node.content.view || 'grid')} onChange={(e) => set('view', e.target.value)} style={input}><option value="grid">Grid</option><option value="carousel">Carousel</option></select></Field>
      {String(node.content.source) === 'manual' ? (
        <div style={{ display: 'grid', gap: 4, margin: '8px 0' }}>
          {PRODUCTS.map((product) => (
            <Check key={product.id} label={product.title} checked={ids.includes(product.id)} onChange={(on) => set('productIds', on ? [...ids, product.id] : ids.filter((id) => id !== product.id))} />
          ))}
        </div>
      ) : null}
      <p style={muted}>Cards use the live theme: photo, wishlist, title, price, and sale. No separate add-to-cart row.</p>
    </>
  )
}

type TabRow = {
  id?: string
  label?: string
  source?: string
  category?: string
  productIds?: string[]
  sort?: string
  limit?: number
}

function ProductTabsContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const set = (key: string, value: unknown) => api.setContent(node.id, { [key]: value })
  const cats = api.boot.categories?.length ? api.boot.categories : ['Women', 'Men', 'Accessories', 'Ethnic wear', 'Sarees', 'Kurtas', 'Ready-to-wear']
  const tabs = (Array.isArray(node.content.tabs) ? node.content.tabs : []) as TabRow[]
  const [open, setOpen] = useState(0)
  const write = (next: TabRow[]) => set('tabs', next)
  const patch = (index: number, part: Partial<TabRow>) => {
    const next = tabs.slice()
    next[index] = { ...tabs[index], ...part }
    write(next)
  }
  return (
    <>
      <Field label="Heading"><input value={String(node.content.heading || '')} onChange={(e) => set('heading', e.target.value)} style={input} /></Field>
      <Check label="Show heading" checked={node.content.showHeading !== false} onChange={(v) => set('showHeading', v)} />
      <Field label="View"><select value={String(node.content.view || 'grid')} onChange={(e) => set('view', e.target.value)} style={input}><option value="grid">Grid</option><option value="carousel">Carousel</option></select></Field>
      <Field label="Columns"><input type="number" min={2} max={6} value={Number(node.content.columns || 4)} onChange={(e) => set('columns', Number(e.target.value))} style={input} /></Field>
      <Field label="Default tab"><input type="number" min={0} value={Number(node.content.defaultTab || 0)} onChange={(e) => set('defaultTab', Number(e.target.value))} style={input} /></Field>
      <Check label="Show dots" checked={node.content.showDots !== false} onChange={(v) => set('showDots', v)} />
      <Check label="Show wishlist" checked={node.content.showWishlist !== false} onChange={(v) => set('showWishlist', v)} />
      <Check label="Show title" checked={node.content.showTitle !== false} onChange={(v) => set('showTitle', v)} />
      <Check label="Show price" checked={node.content.showPrice !== false} onChange={(v) => set('showPrice', v)} />
      <Check label="Show sale badge" checked={node.content.showSale !== false} onChange={(v) => set('showSale', v)} />
      <p style={{ ...muted, marginTop: 10, marginBottom: 6 }}>Tabs</p>
      {tabs.map((tab, index) => {
        const ids = Array.isArray(tab.productIds) ? tab.productIds.map(String) : []
        return (
          <div key={tab.id || index} style={{ marginBottom: 6, border: '1px solid #34383e', borderRadius: 3, overflow: 'hidden' }}>
            <button type="button" onClick={() => setOpen(open === index ? -1 : index)} style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', width: '100%', height: 36, padding: '0 8px', border: 0, background: '#26292e', color: '#f3f4f6', cursor: 'pointer', fontSize: 12, fontWeight: 600 }}>
              <span>{tab.label || `Tab ${index + 1}`}</span>
              <span style={{ display: 'flex', gap: 6 }}>
                <span
                  role="button"
                  tabIndex={0}
                  onClick={(e) => { e.stopPropagation(); if (index > 0) { const next = tabs.slice(); const [row] = next.splice(index, 1); next.splice(index - 1, 0, row); write(next); setOpen(index - 1) } }}
                  style={{ opacity: index ? 1 : 0.35 }}
                >↑</span>
                <span
                  role="button"
                  tabIndex={0}
                  onClick={(e) => { e.stopPropagation(); if (index < tabs.length - 1) { const next = tabs.slice(); const [row] = next.splice(index, 1); next.splice(index + 1, 0, row); write(next); setOpen(index + 1) } }}
                  style={{ opacity: index < tabs.length - 1 ? 1 : 0.35 }}
                >↓</span>
              </span>
            </button>
            {open === index ? (
              <div style={{ padding: 8 }}>
                <Field label="Label"><input value={tab.label || ''} onChange={(e) => patch(index, { label: e.target.value })} style={input} /></Field>
                <Field label="Source"><select value={tab.source || 'category'} onChange={(e) => patch(index, { source: e.target.value })} style={input}><option value="all">All products</option><option value="category">Category</option><option value="manual">Manual</option></select></Field>
                <Field label="Category"><select value={tab.category || 'Men'} onChange={(e) => patch(index, { category: e.target.value })} style={input}>{cats.map((name) => <option key={name}>{name}</option>)}</select></Field>
                <Field label="Sort"><select value={tab.sort || 'newest'} onChange={(e) => patch(index, { sort: e.target.value })} style={input}><option value="featured">Featured</option><option value="best">Best selling</option><option value="newest">Newest</option><option value="price-asc">Price low to high</option><option value="price-desc">Price high to low</option></select></Field>
                <Field label="Limit"><input type="number" min={1} max={24} value={Number(tab.limit ?? 4)} onChange={(e) => patch(index, { limit: Number(e.target.value) })} style={input} /></Field>
                {String(tab.source) === 'manual' ? (
                  <div style={{ display: 'grid', gap: 4, margin: '8px 0' }}>
                    {PRODUCTS.map((product) => (
                      <Check key={product.id} label={product.title} checked={ids.includes(product.id)} onChange={(on) => patch(index, { productIds: on ? [...ids, product.id] : ids.filter((id) => id !== product.id) })} />
                    ))}
                  </div>
                ) : null}
                <button type="button" style={{ ...chip, marginTop: 4, color: '#fca5a5' }} onClick={() => { write(tabs.filter((_, i) => i !== index)); setOpen(Math.max(0, index - 1)) }}>Remove tab</button>
              </div>
            ) : null}
          </div>
        )
      })}
      <button
        type="button"
        style={{ ...chip, marginTop: 4 }}
        onClick={() => {
          write([...tabs, { id: `tab-${Date.now()}`, label: 'NEW TAB', source: 'category', category: cats[0] || 'Women', productIds: [], sort: 'newest', limit: 4 }])
          setOpen(tabs.length)
        }}
      >
        Add tab
      </button>
      <p style={{ ...muted, marginTop: 10 }}>Layout gap / padding: Style tab. Cards follow the live theme product look.</p>
    </>
  )
}

function ReviewsContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const fromStore = String(node.content.source || 'storefront') === 'storefront'
  const storeItems = api.boot.storefront?.testimonials || []
  const items = Array.isArray(node.content.items) ? node.content.items as { name?: string; place?: string; text?: string; rating?: number }[] : []
  const [open, setOpen] = useState(0)
  const write = (next: typeof items) => api.setContent(node.id, { items: next, source: 'custom' })
  return (
    <>
      <Field label="Source">
        <select value={String(node.content.source || 'storefront')} onChange={(e) => api.setContent(node.id, { source: e.target.value })} style={input}>
          <option value="storefront">Storefront testimonials</option>
          <option value="custom">Custom list</option>
        </select>
      </Field>
      <Field label="Kicker"><input value={String(node.content.kicker || 'LOVED BY CUSTOMERS')} onChange={(e) => api.setContent(node.id, { kicker: e.target.value })} style={input} /></Field>
      <Field label="Heading"><input value={String(node.content.heading || 'What our shoppers say')} onChange={(e) => api.setContent(node.id, { heading: e.target.value })} style={input} /></Field>
      {fromStore ? <p style={muted}>{storeItems.length ? `${storeItems.length} reviews from Storefront → Testimonials.` : 'No storefront testimonials yet — enable them in Storefront.'}</p> : null}
      {!fromStore ? items.map((row, index) => (
        <div key={index} style={{ marginBottom: 6, border: '1px solid #34383e', borderRadius: 3, overflow: 'hidden' }}>
          <button type="button" onClick={() => setOpen(open === index ? -1 : index)} style={{ display: 'flex', alignItems: 'center', width: '100%', height: 36, padding: '0 8px', border: 0, background: '#26292e', color: '#f3f4f6', cursor: 'pointer', fontSize: 12, fontWeight: 600 }}>{row.name || `Review ${index + 1}`}</button>
          {open === index ? (
            <div style={{ padding: 8 }}>
              <input value={row.name || ''} placeholder="Name" onChange={(e) => { const next = items.slice(); next[index] = { ...row, name: e.target.value }; write(next) }} style={input} />
              <input value={row.place || ''} placeholder="City" onChange={(e) => { const next = items.slice(); next[index] = { ...row, place: e.target.value }; write(next) }} style={{ ...input, marginTop: 6 }} />
              <textarea value={row.text || ''} rows={3} onChange={(e) => { const next = items.slice(); next[index] = { ...row, text: e.target.value }; write(next) }} style={{ ...input, marginTop: 6 }} />
            </div>
          ) : null}
        </div>
      )) : null}
      {!fromStore ? <button type="button" style={{ ...chip, marginTop: 4 }} onClick={() => { write([...items, { name: 'New shopper', place: 'City', text: 'Write the review…', rating: 5 }]); setOpen(items.length) }}>Add review</button> : null}
    </>
  )
}

function AccordionContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const items = Array.isArray(node.content.items) ? node.content.items as { title: string; body: string; icon?: string }[] : []
  const [open, setOpen] = useState(0)
  const write = (next: { title: string; body: string; icon?: string }[]) => api.setContent(node.id, { items: next })
  const item = items[open]
  return (
    <>
      <Field label="Mode"><select value={String(node.content.mode || 'accordion')} onChange={(e) => api.setContent(node.id, { mode: e.target.value })} style={input}><option value="accordion">Dropdowns</option><option value="tabs">Tabs</option></select></Field>
      {items.map((row, index) => (
        <button key={index} type="button" onClick={() => setOpen(index)} style={{ ...chip, marginBottom: 6, fontWeight: open === index ? 700 : 500 }}>{row.title || `Item ${index + 1}`}</button>
      ))}
      {item ? (
        <div style={{ marginTop: 8 }}>
          <IconPicker value={item.icon || 'chat'} onChange={(icon) => { const next = items.slice(); next[open] = { ...item, icon }; write(next) }} />
          <input value={item.title} onChange={(e) => { const next = items.slice(); next[open] = { ...item, title: e.target.value }; write(next) }} style={{ ...input, marginTop: 8 }} />
          <textarea value={item.body} onChange={(e) => { const next = items.slice(); next[open] = { ...item, body: e.target.value }; write(next) }} style={{ ...input, marginTop: 6 }} />
        </div>
      ) : null}
      <button type="button" style={{ ...chip, marginTop: 8 }} onClick={() => { write([...items, { title: 'New question', body: 'Answer', icon: 'chat' }]); setOpen(items.length) }}>Add item</button>
    </>
  )
}

function IconsContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const fromStore = String(node.content.source || 'storefront') === 'storefront'
  const items = Array.isArray(node.content.items) ? node.content.items as { icon: string; title: string; text: string }[] : []
  const [open, setOpen] = useState(0)
  const write = (next: typeof items) => api.setContent(node.id, { items: next, source: 'custom' })
  return (
    <>
      <Field label="Source"><select value={String(node.content.source || 'storefront')} onChange={(e) => api.setContent(node.id, { source: e.target.value })} style={input}><option value="storefront">Storefront highlights</option><option value="custom">Custom list</option></select></Field>
      {fromStore ? <p style={muted}>Same strip as home — Storefront → Highlights.</p> : null}
      {!fromStore ? (
        <>
          {items.map((row, index) => (
            <div key={index} style={{ marginBottom: 6, border: '1px solid #34383e', borderRadius: 3, overflow: 'hidden' }}>
              <div style={{ display: 'flex', alignItems: 'center', gap: 6, height: 36, padding: '0 8px', background: '#26292e' }}>
                <GripVertical size={14} color="#9da5ae" />
                <button type="button" onClick={() => setOpen(open === index ? -1 : index)} style={{ flex: 1, display: 'flex', alignItems: 'center', gap: 8, border: 0, background: 'transparent', color: '#f3f4f6', cursor: 'pointer', minWidth: 0, textAlign: 'left', fontSize: 12, fontWeight: 600 }}>
                  <IconMark name={row.icon || 'truck'} size={14} />
                  <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{row.title || `Item ${index + 1}`}</span>
                </button>
                <button type="button" title="Delete" onClick={() => { write(items.filter((_, i) => i !== index)); setOpen(0) }} style={{ border: 0, background: 'transparent', color: '#f07178', cursor: 'pointer', padding: 2 }}><Trash2 size={14} /></button>
              </div>
              {open === index ? (
                <div style={{ padding: 8, background: '#1f2124' }}>
                  <IconPicker value={row.icon || 'truck'} onChange={(icon) => { const next = items.slice(); next[index] = { ...row, icon }; write(next) }} />
                  <input value={row.title} onChange={(e) => { const next = items.slice(); next[index] = { ...row, title: e.target.value }; write(next) }} style={{ ...input, marginTop: 8 }} />
                  <input value={row.text} onChange={(e) => { const next = items.slice(); next[index] = { ...row, text: e.target.value }; write(next) }} style={{ ...input, marginTop: 6 }} />
                </div>
              ) : null}
            </div>
          ))}
          {items.length < 4 ? <button type="button" style={{ ...chip, marginTop: 4 }} onClick={() => { write([...items, { icon: 'star', title: 'New perk', text: 'Short line' }]); setOpen(items.length) }}>Add item</button> : null}
        </>
      ) : null}
    </>
  )
}

function HowToContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const items = Array.isArray(node.content.items) ? node.content.items as { icon?: string; title?: string; text?: string }[] : []
  const [open, setOpen] = useState(0)
  const write = (next: typeof items) => api.setContent(node.id, { items: next })
  return (
    <>
      <Field label="Kicker"><input value={String(node.content.kicker || 'SIMPLE & SAFE')} onChange={(e) => api.setContent(node.id, { kicker: e.target.value })} style={input} /></Field>
      <Field label="Heading"><input value={String(node.content.heading || 'How to order')} onChange={(e) => api.setContent(node.id, { heading: e.target.value })} style={input} /></Field>
      {items.map((row, index) => (
        <div key={index} style={{ marginBottom: 6, border: '1px solid #34383e', borderRadius: 3, overflow: 'hidden' }}>
          <button type="button" onClick={() => setOpen(open === index ? -1 : index)} style={{ display: 'flex', alignItems: 'center', width: '100%', height: 36, padding: '0 8px', border: 0, background: '#26292e', color: '#f3f4f6', cursor: 'pointer', fontSize: 12, fontWeight: 600 }}>{row.title || `Step ${index + 1}`}</button>
          {open === index ? (
            <div style={{ padding: 8 }}>
              <IconPicker value={row.icon || 'bag'} onChange={(icon) => { const next = items.slice(); next[index] = { ...row, icon }; write(next) }} />
              <input value={row.title || ''} onChange={(e) => { const next = items.slice(); next[index] = { ...row, title: e.target.value }; write(next) }} style={{ ...input, marginTop: 8 }} />
              <textarea value={row.text || ''} rows={2} onChange={(e) => { const next = items.slice(); next[index] = { ...row, text: e.target.value }; write(next) }} style={{ ...input, marginTop: 6 }} />
            </div>
          ) : null}
        </div>
      ))}
    </>
  )
}

function SocialContent({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const items = Array.isArray(node.content.items) ? node.content.items as { icon: string; label: string; href: string }[] : []
  const [open, setOpen] = useState(0)
  const write = (next: typeof items) => api.setContent(node.id, { items: next })
  return (
    <>
      {items.map((row, index) => (
        <div key={index} style={{ marginBottom: 6, border: '1px solid #34383e', borderRadius: 3, overflow: 'hidden' }}>
          <div style={{ display: 'flex', alignItems: 'center', gap: 6, height: 36, padding: '0 8px', background: '#26292e' }}>
            <button type="button" onClick={() => setOpen(open === index ? -1 : index)} style={{ flex: 1, display: 'flex', alignItems: 'center', gap: 8, border: 0, background: 'transparent', color: '#f3f4f6', cursor: 'pointer', minWidth: 0, textAlign: 'left', fontSize: 12, fontWeight: 600 }}>
              <IconMark name={row.icon || 'instagram'} size={14} />
              <span style={{ overflow: 'hidden', textOverflow: 'ellipsis', whiteSpace: 'nowrap' }}>{row.label || `Link ${index + 1}`}</span>
            </button>
            <button type="button" title="Delete" onClick={() => { write(items.filter((_, i) => i !== index)); setOpen(0) }} style={{ border: 0, background: 'transparent', color: '#f07178', cursor: 'pointer', padding: 2 }}><Trash2 size={14} /></button>
          </div>
          {open === index ? (
            <div style={{ padding: 8, background: '#1f2124' }}>
              <IconPicker value={row.icon || 'instagram'} onChange={(icon) => { const next = items.slice(); next[index] = { ...row, icon }; write(next) }} />
              <input value={row.label || ''} placeholder="Label" onChange={(e) => { const next = items.slice(); next[index] = { ...row, label: e.target.value }; write(next) }} style={{ ...input, marginTop: 8 }} />
              <input value={row.href || ''} placeholder="https://" onChange={(e) => { const next = items.slice(); next[index] = { ...row, href: e.target.value }; write(next) }} style={{ ...input, marginTop: 6 }} />
            </div>
          ) : null}
        </div>
      ))}
      <button type="button" style={{ ...chip, marginTop: 4 }} onClick={() => { write([...items, { icon: 'instagram', label: 'Instagram', href: '#' }]); setOpen(items.length) }}>Add link</button>
    </>
  )
}

function Advanced({ node }: { node: BuilderNode }) {
  const api = useBuilder()
  const hidden = (device: 'desktop' | 'tablet' | 'mobile') => Boolean(node.styles[device]?.hidden)
  return (
    <>
      <Field label="Name"><input value={node.name} onChange={(e) => api.patchNode(node.id, { name: e.target.value })} style={input} /></Field>
      <Field label="HTML id"><input value={node.htmlId || ''} onChange={(e) => api.patchNode(node.id, { htmlId: e.target.value })} style={input} /></Field>
      <Field label="Class"><input value={node.className || ''} onChange={(e) => api.patchNode(node.id, { className: e.target.value })} style={input} /></Field>
      <Field label="Z-index"><input type="number" value={node.styles.desktop.zIndex ?? ''} onChange={(e) => api.setStyleOn(node.id, 'desktop', 'zIndex', e.target.value === '' ? undefined : Number(e.target.value))} style={input} /></Field>
      <Check label="Hide on desktop" checked={hidden('desktop')} onChange={(v) => api.setStyleOn(node.id, 'desktop', 'hidden', v)} />
      <Check label="Hide on tablet" checked={hidden('tablet')} onChange={(v) => api.setStyleOn(node.id, 'tablet', 'hidden', v)} />
      <Check label="Hide on mobile" checked={hidden('mobile')} onChange={(v) => api.setStyleOn(node.id, 'mobile', 'hidden', v)} />
      <Field label="Custom CSS"><textarea rows={5} value={node.customCss || ''} onChange={(e) => api.patchNode(node.id, { customCss: e.target.value })} style={input} /></Field>
      <Check label="Locked" checked={Boolean(node.locked)} onChange={(v) => api.patchNode(node.id, { locked: v })} />
      <Check label="Hidden in navigator" checked={Boolean(node.hidden)} onChange={(v) => api.patchNode(node.id, { hidden: v })} />
    </>
  )
}

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <label style={{ display: 'grid', gap: 3, marginBottom: 8, fontSize: 12, color: '#9da5ae' }}>
      <span>{label}</span>
      {children}
    </label>
  )
}

function Check({ label, checked, onChange }: { label: string; checked: boolean; onChange: (value: boolean) => void }) {
  return <label style={{ display: 'flex', gap: 8, alignItems: 'center', margin: '8px 0', fontSize: 13 }}><input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} />{label}</label>
}

const side: CSSProperties = { width: 320, background: '#1f2124', color: '#d5d8dc', borderLeft: '1px solid #2c2f34', display: 'flex', flexDirection: 'column', minHeight: 0, overflow: 'hidden' }
const tabBtn = (on: boolean): CSSProperties => ({ flex: 1, display: 'flex', flexDirection: 'column', alignItems: 'center', gap: 4, border: 0, background: 'transparent', color: on ? '#D6107C' : '#9da5ae', padding: '10px 4px 8px', fontSize: 11, fontWeight: 600, borderBottom: on ? '2px solid #D6107C' : '2px solid transparent', cursor: 'pointer' })
const input: CSSProperties = { width: '100%', boxSizing: 'border-box', background: '#141517', color: '#f3f4f6', border: '1px solid #34383e', borderRadius: 3, minHeight: 28, padding: '4px 8px', font: 'inherit' }
const chip: CSSProperties = { border: '1px solid #34383e', background: '#2a2d32', color: '#f3f4f6', borderRadius: 3, padding: '8px 10px', cursor: 'pointer', textAlign: 'left' }
const muted: CSSProperties = { color: '#9da5ae', fontSize: 13 }
