import { useEffect, useRef, useState, type CSSProperties } from 'react'
import { createPortal } from 'react-dom'
import {
  DndContext,
  DragOverlay,
  PointerSensor,
  closestCenter,
  pointerWithin,
  useDraggable,
  useDroppable,
  useSensor,
  useSensors,
  type DragEndEvent,
} from '@dnd-kit/core'
import { SortableContext, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable'
import { CSS } from '@dnd-kit/utilities'
import {
  Bell,
  Columns3,
  Download,
  Eye,
  EyeOff,
  Gauge,
  Heading,
  Image as ImageIcon,
  LayoutTemplate,
  List,
  Lock,
  MessageCircle,
  Minus,
  Monitor,
  MousePointerClick,
  Play,
  Redo2,
  Search,
  Share2,
  ShoppingBag,
  Smartphone,
  Sparkles,
  SquareCode,
  Star,
  Tablet,
  Timer,
  Type,
  Undo2,
  Unlock,
} from 'lucide-react'
import { LAYOUTS, WIDGETS, type BuilderNode, type WidgetType } from '../../types/schema'
import { useBuilder } from '../../store/builderStore'
import { download, pageToHtml, pageToReact } from '../../lib/export'
import { NodeView } from './NodeView'
import { Inspector } from './Inspector'
import { ContextMenu, type MenuState } from './ContextMenu'
import { ThemePanel, themeVars } from './ThemePanel'
import { readDrop, type DropRead } from '../../lib/drop'

const DEVICE_WIDTH = { desktop: 1440, tablet: 768, mobile: 390 } as const

export function Studio() {
  const api = useBuilder()
  const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }))
  const [label, setLabel] = useState<string | null>(null)
  const [note, setNote] = useState('')
  const [hint, setHint] = useState<DropRead | null>(null)
  const hintRef = useRef<DropRead | null>(null)
  const dragMove = useRef<((event: PointerEvent) => void) | null>(null)
  const point = useRef({ x: 0, y: 0 })

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null
      if (target && (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.isContentEditable)) return
      if (!(event.metaKey || event.ctrlKey)) return
      if (event.key.toLowerCase() === 'z' && !event.shiftKey) {
        event.preventDefault()
        api.dispatch({ type: 'undo' })
      } else if (event.key.toLowerCase() === 'y' || (event.key.toLowerCase() === 'z' && event.shiftKey)) {
        event.preventDefault()
        api.dispatch({ type: 'redo' })
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [api])

  // Kill the browser context menu for the whole editor chrome (capture).
  // Only preventDefault here — Canvas still needs the same event to open the custom menu.
  useEffect(() => {
    if (api.state.mode === 'view') return
    const kill = (event: Event) => {
      const target = event.target as Node | null
      const shell = document.body.classList.contains('ashwa-studio') || document.body.classList.contains('ashwa-builder')
        ? document.body
        : document.querySelector('.ashwa-studio, .ashwa-builder, #root')
      if (!shell || !target || !shell.contains(target)) return
      event.preventDefault()
    }
    window.addEventListener('contextmenu', kill, true)
    document.addEventListener('contextmenu', kill, true)
    return () => {
      window.removeEventListener('contextmenu', kill, true)
      document.removeEventListener('contextmenu', kill, true)
    }
  }, [api.state.mode])

  const paintHint = (x: number, y: number) => {
    point.current = { x, y }
    const next = readDrop(x, y)
    hintRef.current = next
    setHint(next)
  }
  const track = (event: PointerEvent) => paintHint(event.clientX, event.clientY)
  const stopTrack = () => {
    if (dragMove.current) window.removeEventListener('pointermove', dragMove.current, true)
    dragMove.current = null
    hintRef.current = null
    setHint(null)
  }
  const land = (id: string | null) => {
    if (!id) return
    window.dispatchEvent(new CustomEvent('ashwa-land', { detail: id }))
  }
  const onDragEnd = (event: DragEndEvent) => {
    const read = hintRef.current || readDrop(point.current.x, point.current.y)
    const from = event.active.data.current
    setLabel(null)
    stopTrack()
    const canvas = document.getElementById('builder-canvas')
    const bounds = canvas?.getBoundingClientRect()
    const inside = Boolean(bounds && point.current.x >= bounds.left && point.current.x <= bounds.right && point.current.y >= bounds.top && point.current.y <= bounds.bottom)
    if (from?.from === 'palette') {
      if (!inside && !read) return
      land(api.dropNewWidget(from.widget as WidgetType, read))
      return
    }
    if (from?.from === 'layout' && Array.isArray(from.widths)) {
      if (!inside && !read) return
      land(api.dropNewSection(from.widths as number[], read))
      return
    }
    if (!read) return
    const clean = (id: string) => (id.startsWith('layer:') ? id.slice(6) : id.startsWith('drop:') ? id.slice(5) : id)
    api.moveByRead(clean(String(event.active.id)), read)
  }

  return (
    <DndContext
      sensors={sensors}
      collisionDetection={(args) => {
        const hits = pointerWithin(args)
        return hits.length ? hits : closestCenter(args)
      }}
      onDragStart={(event) => {
        setLabel(String(event.active.data.current?.label || 'Block'))
        const start = event.activatorEvent as PointerEvent | MouseEvent | undefined
        if (start && 'clientX' in start) paintHint(start.clientX, start.clientY)
        dragMove.current = track
        window.addEventListener('pointermove', track, true)
      }}
      onDragMove={() => {
        // DragOverlay keeps active.rect on the palette tile — only the live pointer is trustworthy.
        paintHint(point.current.x, point.current.y)
      }}
      onDragCancel={() => { setLabel(null); stopTrack() }}
      onDragEnd={onDragEnd}
    >
      {api.state.mode === 'view' ? <Canvas bare /> : (
        <div style={{ height: '100%', display: 'flex', flexDirection: 'column', minHeight: 0 }}>
          <Header note={note} setNote={setNote} />
          <div style={{ flex: 1, minHeight: 0, display: 'flex' }}>
            <LeftDock />
            <Canvas />
            <Inspector />
          </div>
          {createPortal(<DropLine hint={hint} />, document.body)}
        </div>
      )}
      <DragOverlay dropAnimation={null} style={{ pointerEvents: 'none' }} className="ashwa-drag-overlay">
        {label ? <div data-drag-overlay style={{ ...overlay, pointerEvents: 'none' }}>{label}</div> : null}
      </DragOverlay>
    </DndContext>
  )
}

function Header({ note, setNote }: { note: string; setNote: (value: string) => void }) {
  const api = useBuilder()
  // The doc object is replaced on every edit, so comparing it to the last saved one tells us
  // whether there is unsaved work (undo back to the saved state counts as clean).
  const savedDoc = useRef(api.state.doc)
  const dirty = api.state.doc !== savedDoc.current
  useEffect(() => {
    if (!dirty) return
    const warn = (event: BeforeUnloadEvent) => {
      event.preventDefault()
      event.returnValue = '' // browsers show their own "Leave site? Changes you made may not be saved."
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])
  const save = async (action: 'draft' | 'publish' | 'restore') => {
    if (!api.boot.api) return
    const sending = api.state.doc
    api.dispatch({ type: 'saving', value: 'saving' })
    setNote('')
    try {
      const response = await fetch(api.boot.api, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-Requested-With': 'fetch',
          'X-CSRF-Token': api.boot.csrf || '',
        },
        body: JSON.stringify({
          action,
          doc: api.state.doc,
          pageId: api.boot.pageId,
          entityType: api.boot.entityType || 'page',
        }),
      })
      const json = await response.json() as { ok?: boolean; error?: string; status?: string; hasDraft?: boolean; hasRevision?: boolean }
      if (!response.ok || !json.ok) {
        api.dispatch({ type: 'saving', value: 'error' })
        setNote(json.error || 'Could not save')
        return
      }
      if (action !== 'restore') savedDoc.current = sending
      else savedDoc.current = api.state.doc // reloading next: don't prompt
      api.dispatch({ type: 'status', status: json.status === 'publish' ? 'publish' : 'draft' })
      api.dispatch({ type: 'saving', value: 'saved' })
      if (json.hasDraft != null) api.boot.hasDraft = json.hasDraft
      if (json.hasRevision != null) api.boot.hasRevision = json.hasRevision
      setNote(action === 'publish' ? 'Published' : action === 'restore' ? 'Previous version restored' : (api.boot.status === 'publish' ? 'Draft saved — live page unchanged' : 'Draft saved'))
      if (action === 'restore') window.location.reload()
    } catch {
      api.dispatch({ type: 'saving', value: 'error' })
      setNote('Could not save')
    }
  }
  // Cmd/Ctrl+S saves a draft (also while typing in a field).
  const saveRef = useRef(save)
  saveRef.current = save
  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.metaKey || event.ctrlKey) && !event.shiftKey && event.key.toLowerCase() === 's') {
        event.preventDefault()
        if (api.state.mode !== 'view') void saveRef.current('draft')
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [api.state.mode])
  return (
    <header className="studio-top" style={header}>
      {api.state.saving === 'saving' ? <span style={saveBar} /> : null}
      <select
        aria-label="Page"
        defaultValue="builder"
        onChange={(event) => {
          if (event.target.value === 'pages' && api.boot.pagesUrl) window.location.href = api.boot.pagesUrl
        }}
        style={select}
      >
        <option value="builder">{api.boot.title || 'Builder'}</option>
        <option value="pages">{api.boot.backLabel || (api.boot.entityType === 'post' ? 'Edit blog' : 'Edit page')}</option>
      </select>
      <button type="button" style={{ ...iconBtn, opacity: api.state.past.length ? 1 : 0.35 }} title="Undo" disabled={!api.state.past.length} onClick={() => api.dispatch({ type: 'undo' })}><Undo2 size={16} /></button>
      <button type="button" style={{ ...iconBtn, opacity: api.state.future.length ? 1 : 0.35 }} title="Redo" disabled={!api.state.future.length} onClick={() => api.dispatch({ type: 'redo' })}><Redo2 size={16} /></button>
      <div style={deviceGroup}>
        {([
          ['desktop', Monitor],
          ['tablet', Tablet],
          ['mobile', Smartphone],
        ] as const).map(([device, Icon]) => (
          <button key={device} type="button" title={device} onClick={() => api.dispatch({ type: 'device', device })} style={deviceBtn(api.state.device === device)}>
            <Icon size={16} />
          </button>
        ))}
      </div>
      <span style={{ fontSize: 11, color: '#c5c8d0', minWidth: 42 }}>{api.state.device === 'desktop' ? '100%' : `${DEVICE_WIDTH[api.state.device]}px`}</span>
      <button type="button" style={ghost} onClick={() => api.dispatch({ type: 'preview', value: !api.state.preview })}>
        <Eye size={15} /> {api.state.preview ? 'Edit' : 'Preview'}
      </button>
      <button type="button" style={ghost} title="Load starter widgets you can edit one by one" onClick={() => api.loadSample()}>Sample</button>
      <span style={{ flex: 1 }} />
      {dirty && api.state.saving !== 'saving' && !note.startsWith('Could') ? (
        <span style={{ display: 'inline-flex', alignItems: 'center', gap: 6, fontSize: 12, color: '#f5b544' }}><span style={{ width: 6, height: 6, borderRadius: 99, background: '#f5b544' }} />Unsaved changes</span>
      ) : (
        <span style={{ fontSize: 12, color: note.startsWith('Could') ? '#b42318' : '#667085' }}>{note || (api.boot.hasDraft && api.state.status === 'publish' ? 'Live + draft' : api.state.status === 'publish' ? 'Published' : 'Draft')}</span>
      )}
      {api.boot.hasRevision ? <button type="button" style={ghost} disabled={api.state.saving === 'saving'} onClick={() => save('restore')}>Restore</button> : null}
      <button type="button" style={ghost} disabled={api.state.saving === 'saving'} onClick={() => save('draft')}>Save draft</button>
      <button type="button" style={primary} disabled={api.state.saving === 'saving'} onClick={() => save('publish')}>Publish</button>
      <button type="button" style={iconBtn} title="Export HTML" onClick={() => download('page.html', pageToHtml(api.state.doc), 'text/html')}><Download size={16} /></button>
      <button type="button" style={ghost} onClick={() => download('page.tsx', pageToReact(api.state.doc), 'text/plain')}>React</button>
      {api.state.status === 'publish' && api.boot.publicUrl ? <a href={api.boot.publicUrl} style={{ ...ghost, textDecoration: 'none' }}>View</a> : null}
    </header>
  )
}

function LeftDock() {
  const api = useBuilder()
  return (
    <aside className="studio-dock" style={dock}>
      <div style={{ display: 'flex', borderBottom: '1px solid #333438', background: '#18191c' }}>
        {(['elements', 'layers', 'theme'] as const).map((tab) => (
          <button key={tab} type="button" onClick={() => api.dispatch({ type: 'left', tab })} style={dockTab(api.state.left === tab)}>
            {tab === 'elements' ? 'Elements' : tab === 'layers' ? 'Layers' : 'Theme'}
          </button>
        ))}
      </div>
      <div style={{ flex: 1, minHeight: 0, overflow: 'auto' }}>
        {api.state.left === 'elements' ? <Elements /> : api.state.left === 'theme' ? <ThemePanel /> : <Layers nodes={api.state.doc.nodes} depth={0} />}
      </div>
    </aside>
  )
}

function Elements() {
  const api = useBuilder()
  const query = api.state.query.trim().toLowerCase()
  const widgets = WIDGETS.filter((item) => !query || item.label.toLowerCase().includes(query) || item.hint.toLowerCase().includes(query) || item.group.toLowerCase().includes(query))
  // Storefront first so Hero / Instagram / Highlights are not buried under Layouts.
  const groups = ['Storefront', 'Conversion', 'Basic', 'Layout']
  const showLayouts = !query || 'layout'.includes(query) || 'column'.includes(query) || LAYOUTS.some((layout) => layout.label.toLowerCase().includes(query))
  return (
    <div style={{ padding: 12 }}>
      <label style={searchWrap}>
        <Search size={14} color="#98a2b3" />
        <input value={api.state.query} onChange={(event) => api.dispatch({ type: 'query', value: event.target.value })} placeholder="Search widgets" style={search} />
      </label>
      <p style={{ ...kicker, color: '#E2498A' }}>Drag onto the canvas</p>
      {groups.map((group) => {
        const list = widgets.filter((widget) => widget.group === group)
        if (!list.length) return null
        return (
          <div key={group}>
            <p style={kicker}>{group}</p>
            <div style={grid}>
              {list.map((widget) => <PaletteCard key={widget.type} type={widget.type} label={widget.label} hint={widget.hint} />)}
            </div>
          </div>
        )
      })}
      {showLayouts ? (
        <>
          <p style={kicker}>Layouts</p>
          <div style={grid}>
            {LAYOUTS.map((layout) => <LayoutCard key={layout.id} id={layout.id} label={layout.label} widths={layout.widths} />)}
          </div>
        </>
      ) : null}
    </div>
  )
}

function LayoutCard({ id, label, widths }: { id: string; label: string; widths: number[] }) {
  const drag = useDraggable({ id: `layout:${id}`, data: { from: 'layout', widths, label } })
  return (
    <div ref={drag.setNodeRef} {...drag.listeners} {...drag.attributes} className="e-tile" style={{ opacity: drag.isDragging ? 0.45 : 1, touchAction: 'none' }}>
      <Columns3 size={20} />
      <span>{label}</span>
    </div>
  )
}

function PaletteCard({ type, label, hint }: { type: WidgetType; label: string; hint: string }) {
  const drag = useDraggable({ id: `palette:${type}`, data: { from: 'palette', widget: type, label } })
  return (
    <div
      ref={drag.setNodeRef}
      {...drag.listeners}
      {...drag.attributes}
      className="e-tile"
      style={{ opacity: drag.isDragging ? 0.45 : 1, touchAction: 'none' }}
    >
      <WidgetIcon type={type} />
      <span>{label}</span>
    </div>
  )
}

function WidgetIcon({ type }: { type: WidgetType }) {
  const Icon = WIDGET_ICONS[type] || Sparkles
  return <Icon size={20} />
}

const WIDGET_ICONS: Partial<Record<WidgetType, typeof Sparkles>> = {
  heading: Heading,
  text: Type,
  button: MousePointerClick,
  image: ImageIcon,
  spacer: Minus,
  divider: Minus,
  hero: LayoutTemplate,
  products: ShoppingBag,
  producttabs: Columns3,
  reviews: Star,
  accordion: List,
  countdown: Timer,
  icons: Sparkles,
  howto: List,
  instagram: ImageIcon,
  whatsapp: MessageCircle,
  marquee: Type,
  categories: LayoutTemplate,
  look: ImageIcon,
  offer: Sparkles,
  video: Play,
  alert: Bell,
  counter: Gauge,
  iconlist: List,
  html: SquareCode,
  rating: Star,
  gallery: ImageIcon,
  progress: Gauge,
  social: Share2,
  icon: Sparkles,
  banners: LayoutTemplate,
  story: ImageIcon,
  newsletter: Bell,
}

function Layers({ nodes, depth }: { nodes: BuilderNode[]; depth: number }) {
  return (
    <SortableContext items={nodes.map((node) => `layer:${node.id}`)} strategy={verticalListSortingStrategy}>
      <div style={{ padding: depth ? 0 : 8 }}>
        {nodes.map((node) => <LayerRow key={node.id} node={node} depth={depth} />)}
      </div>
    </SortableContext>
  )
}

function LayerRow({ node, depth }: { node: BuilderNode; depth: number }) {
  const api = useBuilder()
  const sortable = useSortable({ id: `layer:${node.id}`, data: { label: node.name } })
  const selected = api.state.selectedId === node.id
  return (
    <div ref={sortable.setNodeRef} style={{ transform: CSS.Transform.toString(sortable.transform), transition: sortable.transition }}>
      <div style={{ ...layerRow, paddingLeft: 8 + depth * 14, background: selected ? '#34383e' : 'transparent', color: '#d5d8dc' }}>
        <button type="button" {...sortable.listeners} {...sortable.attributes} style={quiet}>⋮⋮</button>
        <button type="button" onClick={() => api.dispatch({ type: 'select', id: node.id })} style={{ ...quiet, flex: 1, textAlign: 'left', fontWeight: 600 }}>{node.name}</button>
        <button type="button" title="Visibility" style={quiet} onClick={() => api.patchNode(node.id, { hidden: !node.hidden })}>{node.hidden ? <EyeOff size={14} /> : <Eye size={14} />}</button>
        <button type="button" title="Lock" style={quiet} onClick={() => api.patchNode(node.id, { locked: !node.locked })}>{node.locked ? <Lock size={14} /> : <Unlock size={14} />}</button>
      </div>
      {node.children.length ? <Layers nodes={node.children} depth={depth + 1} /> : null}
    </div>
  )
}

function Canvas({ bare = false }: { bare?: boolean }) {
  const api = useBuilder()
  const drop = useDroppable({ id: 'canvas', disabled: bare })
  const width = api.state.device === 'desktop' ? '100%' : DEVICE_WIDTH[api.state.device]
  const css = collectCss(api.state.doc.nodes)
  const [chromeH, setChromeH] = useState(0)
  const [menu, setMenu] = useState<MenuState | null>(null)
  useEffect(() => {
    if (bare) return
    const onMenu = (event: MouseEvent) => {
      const root = document.getElementById('builder-canvas')
      const target = event.target as HTMLElement | null
      if (!root || !target || !root.contains(target)) {
        setMenu(null)
        return
      }
      event.preventDefault()
      event.stopPropagation()
      event.stopImmediatePropagation()
      if (target.closest('[data-context-menu]')) return
      const hit = target.closest('[data-element-id]') as HTMLElement | null
      if (!hit || !root.contains(hit)) {
        setMenu(null)
        return
      }
      const id = hit.getAttribute('data-element-id')
      if (!id) return
      api.dispatch({ type: 'select', id })
      setMenu({ x: event.clientX, y: event.clientY, id, canPaste: api.hasClipboard() })
    }
    document.addEventListener('contextmenu', onMenu, true)
    return () => document.removeEventListener('contextmenu', onMenu, true)
  }, [api, bare])
  useEffect(() => {
    const onMessage = (event: MessageEvent) => {
      if (event.origin !== window.location.origin) return
      const data = event.data as { type?: string; height?: number }
      if (data?.type !== 'ashwa-chrome-height' || typeof data.height !== 'number') return
      const next = Math.round(data.height)
      setChromeH(next > 24 && next < 220 ? next : 0)
    }
    window.addEventListener('message', onMessage)
    return () => window.removeEventListener('message', onMessage)
  }, [])
  const frame = (
    <div ref={bare ? undefined : drop.setNodeRef} onClick={() => { if (!bare) api.dispatch({ type: 'select', id: null }) }} style={{ minHeight: bare ? undefined : '100%', outline: drop.isOver ? '1.5px dashed #D6107C' : undefined }}>
      {css ? <style>{css}</style> : null}
      {!bare && api.boot.chromeUrl ? (
        <iframe title="Store header" src={api.boot.chromeUrl} style={{ width: '100%', height: chromeH, border: 0, display: 'block', pointerEvents: 'none', background: '#fff' }} />
      ) : null}
      <SortableContext items={api.state.doc.nodes.map((node) => node.id)} strategy={verticalListSortingStrategy}>
        {api.state.doc.nodes.map((node) => <NodeView key={node.id} node={node} />)}
      </SortableContext>
      {!bare && api.state.doc.nodes.length === 0 ? <p style={{ textAlign: 'center', color: '#98a2b3', padding: 48 }}>Drop a widget, or add a section from the left.</p> : null}
    </div>
  )
  if (bare || api.state.preview) {
    return <div style={{ flex: 1, overflow: 'auto', background: api.state.preview ? '#0c0d0e' : 'transparent' }}><div className="ashwa-store" data-look={api.boot.look || 'soft'} style={{ width: api.state.preview ? width : '100%', maxWidth: '100%', margin: '0 auto', background: 'var(--background, #fff)', color: 'var(--foreground, #0a0f1f)', ...themeVars(api.state.doc.theme, api.boot.theme) }}>{frame}</div></div>
  }
  return (
    <main
      id="builder-canvas"
      onContextMenu={(event) => {
        event.preventDefault()
        event.stopPropagation()
      }}
      style={{ flex: 1, minWidth: 0, overflow: 'auto', background: '#0c0d0e', padding: '12px 16px 16px' }}
    >
      <div className="ashwa-store" data-look={api.boot.look || 'soft'} style={{ width, maxWidth: '100%', margin: '0 auto', background: 'var(--background, #fff)', color: 'var(--foreground, #0a0f1f)', minHeight: '100%', ...themeVars(api.state.doc.theme, api.boot.theme) }}>
        {frame}
      </div>
      {menu ? <ContextMenu menu={menu} onClose={() => setMenu(null)} /> : null}
    </main>
  )
}

function collectCss(nodes: BuilderNode[]): string {
  let css = ''
  const walk = (list: BuilderNode[]) => {
    list.forEach((node) => {
      if (node.customCss) css += `${node.htmlId ? `#${node.htmlId}` : `[data-bid="${node.id}"]`}{${node.customCss}}`
      walk(node.children)
    })
  }
  walk(nodes)
  return css
}

function DropLine({ hint }: { hint: DropRead | null }) {
  if (!hint) return null
  return (
    <div data-drop-line aria-hidden="true" style={{ position: 'fixed', zIndex: 2147483000, left: hint.line.left, top: hint.line.top - 3, width: Math.max(64, hint.line.width), height: 6, background: '#E2498A', boxShadow: '0 0 0 2px rgba(226,73,138,.25), 0 0 16px #E2498A', pointerEvents: 'none', transition: 'left .08s ease, top .08s ease, width .08s ease', borderRadius: 999 }} />
  )
}

const saveBar: CSSProperties = { position: 'absolute', left: 0, right: 0, bottom: 0, height: 2, background: 'linear-gradient(90deg, transparent, #E2498A, transparent)', animation: 'ashwa-save 1s ease infinite' }
const header: CSSProperties = { position: 'relative', height: 48, display: 'flex', alignItems: 'center', gap: 8, padding: '0 12px', background: '#18191c', color: '#d5d8dc', flexShrink: 0, overflowX: 'auto', borderBottom: '1px solid #333438' }
const select: CSSProperties = { background: '#141517', color: '#f3f4f6', border: '1px solid #34383e', borderRadius: 3, padding: '4px 8px', height: 28 }
const iconBtn: CSSProperties = { width: 28, height: 28, display: 'grid', placeItems: 'center', border: '1px solid #34383e', borderRadius: 3, background: '#2a2d32', color: '#d5d8dc', cursor: 'pointer' }
const ghost: CSSProperties = { display: 'inline-flex', alignItems: 'center', gap: 6, border: '1px solid #34383e', background: '#2a2d32', color: '#d5d8dc', borderRadius: 3, padding: '4px 10px', height: 28, cursor: 'pointer' }
const primary: CSSProperties = { border: 0, background: '#D6107C', color: '#fff', borderRadius: 3, padding: '4px 12px', height: 28, fontWeight: 700, cursor: 'pointer' }
const deviceGroup: CSSProperties = { display: 'flex', background: '#141517', border: '1px solid #34383e', borderRadius: 3, padding: 2 }
const deviceBtn = (on: boolean): CSSProperties => ({ width: 28, height: 24, display: 'grid', placeItems: 'center', border: 0, borderRadius: 2, background: on ? '#34383e' : 'transparent', color: on ? '#f0abfc' : '#9da5ae', cursor: 'pointer' })
const dock: CSSProperties = { width: 280, background: '#1f2124', borderRight: '1px solid #2c2f34', color: '#d5d8dc', display: 'flex', flexDirection: 'column', minHeight: 0, overflow: 'hidden' }
const dockTab = (on: boolean): CSSProperties => ({ flex: 1, border: 0, background: 'transparent', color: on ? '#f0abfc' : '#9da5ae', padding: '12px 8px', fontWeight: 700, borderBottom: on ? '2px solid #D6107C' : '2px solid transparent', cursor: 'pointer' })
const searchWrap: CSSProperties = { display: 'flex', alignItems: 'center', gap: 6, border: '1px solid #34383e', background: '#141517', borderRadius: 3, padding: '0 8px', color: '#9da5ae' }
const search: CSSProperties = { border: 0, outline: 'none', background: 'transparent', color: '#f3f4f6', padding: '6px 0', width: '100%', height: 28 }
const kicker: CSSProperties = { fontSize: 11, letterSpacing: 1, textTransform: 'uppercase', color: '#9da5ae', margin: '14px 0 8px' }
const grid: CSSProperties = { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 8 }
const layerRow: CSSProperties = { display: 'flex', alignItems: 'center', gap: 4, minHeight: 32 }
const quiet: CSSProperties = { border: 0, background: 'transparent', cursor: 'pointer', color: '#d5d8dc', padding: 2 }
const overlay: CSSProperties = { background: '#14161c', color: '#fff', borderRadius: 10, padding: '8px 12px', fontSize: 13, fontWeight: 700 }
