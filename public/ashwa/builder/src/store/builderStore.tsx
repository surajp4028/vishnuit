import { createContext, useContext, useEffect, useMemo, useReducer, useRef, type Dispatch, type ReactNode } from 'react'
import type { Boot, BuilderNode, Device, PageDoc, StyleBag, ThemeTokens, WidgetType } from '../types/schema'
import { samplePage } from '../data/samplePage'
import { makeSection, makeWidget, stylesFor } from '../lib/defaults'

/** Fresh canvas: one empty section — never auto-load the sample homepage. */
function blankPage(): PageDoc {
  return { version: 1, fresh: true, nodes: [makeSection([100])] }
}
import { dropLayout, dropWidget, moveByHint, pasteNode, type DropRead } from '../lib/drop'
import { cloneNode, findNode, findParent, insertInto, moveBy, removeNode, reorder, updateNode } from '../lib/tree'

export type LeftTab = 'elements' | 'layers' | 'theme'
export type InspectorTab = 'content' | 'style' | 'advanced'

type State = {
  doc: PageDoc
  past: PageDoc[]
  future: PageDoc[]
  selectedId: string | null
  device: Device
  preview: boolean
  left: LeftTab
  inspector: InspectorTab
  query: string
  status: 'draft' | 'publish'
  saving: 'idle' | 'saving' | 'saved' | 'error'
  mode: 'edit' | 'view'
}

type Action =
  | { type: 'commit'; doc: PageDoc }
  | { type: 'undo' }
  | { type: 'redo' }
  | { type: 'select'; id: string | null }
  | { type: 'device'; device: Device }
  | { type: 'preview'; value: boolean }
  | { type: 'left'; tab: LeftTab }
  | { type: 'inspector'; tab: InspectorTab }
  | { type: 'query'; value: string }
  | { type: 'status'; status: 'draft' | 'publish' }
  | { type: 'saving'; value: State['saving'] }

function reducer(state: State, action: Action): State {
  if (action.type === 'commit') {
    return { ...state, past: [...state.past, state.doc].slice(-60), future: [], doc: action.doc }
  }
  if (action.type === 'undo') {
    const prev = state.past[state.past.length - 1]
    if (!prev) return state
    return { ...state, doc: prev, past: state.past.slice(0, -1), future: [state.doc, ...state.future] }
  }
  if (action.type === 'redo') {
    const next = state.future[0]
    if (!next) return state
    return { ...state, doc: next, future: state.future.slice(1), past: [...state.past, state.doc] }
  }
  if (action.type === 'select') {
    const node = action.id ? findNode(state.doc.nodes, action.id) : null
    const layout = node && (node.type === 'section' || node.type === 'row' || node.type === 'column')
    return {
      ...state,
      selectedId: action.id,
      inspector: layout ? 'style' : action.id ? 'content' : state.inspector,
    }
  }
  if (action.type === 'device') return { ...state, device: action.device }
  if (action.type === 'preview') return { ...state, preview: action.value }
  if (action.type === 'left') return { ...state, left: action.tab }
  if (action.type === 'inspector') return { ...state, inspector: action.tab }
  if (action.type === 'query') return { ...state, query: action.value }
  if (action.type === 'status') return { ...state, status: action.status }
  if (action.type === 'saving') return { ...state, saving: action.value }
  return state
}

type Api = {
  state: State
  dispatch: Dispatch<Action>
  boot: Boot
  selected: BuilderNode | null
  commit: (doc: PageDoc) => void
  setContent: (id: string, patch: Record<string, unknown>) => void
  setStyle: (id: string, key: keyof StyleBag, value: unknown) => void
  setStyleOn: (id: string, device: Device, key: keyof StyleBag, value: unknown) => void
  clearStyle: (id: string, key: keyof StyleBag) => void
  patchNode: (id: string, patch: Partial<BuilderNode>) => void
  remove: (id: string) => void
  duplicate: (id: string) => void
  move: (id: string, dir: -1 | 1) => void
  addSection: (widths: number[]) => void
  addWidget: (type: WidgetType, overId?: string) => void
  dropNewWidget: (type: WidgetType, read: DropRead | null) => string | null
  dropNewSection: (widths: number[], read: DropRead | null) => string | null
  moveByRead: (activeId: string, read: DropRead | null) => void
  moveNodes: (activeId: string, overId: string) => void
  insertSectionAfter: (id: string) => void
  copyNode: (id: string) => void
  hasClipboard: () => boolean
  pasteAt: (id: string) => void
  pasteStyle: (id: string) => void
  resetStyle: (id: string) => void
  setTheme: (patch: ThemeTokens) => void
  loadSample: () => void
}

const Ctx = createContext<Api | null>(null)

function walkHas(nodes: PageDoc['nodes'], type: string): boolean {
  return nodes.some((node) => node.type === type || walkHas(node.children || [], type))
}

/** Drop the broken one-shot Home HTML blob and old invented story sample. */
function needsElementSample(doc: PageDoc): boolean {
  if (walkHas(doc.nodes, 'home')) return true
  const blob = JSON.stringify(doc)
  return blob.includes('Made to be worn on a Tuesday')
}

function storageKeyFor(boot: Boot): string | null {
  if (boot.storageKey) return `ashwa-builder-${boot.storageKey}`
  if (boot.pageId) return `ashwa-builder-${boot.entityType || 'page'}-${boot.pageId}`
  return null
}

function initialDoc(boot: Boot): PageDoc {
  const server = boot.doc
  const serverFresh = !server || server.fresh || !Array.isArray(server.nodes) || server.nodes.length === 0
  const key = storageKeyFor(boot)

  // New / non-builder docs must start blank. Don't revive a stale local sample.
  if (boot.mode === 'edit' && key && serverFresh && typeof localStorage !== 'undefined') {
    try {
      localStorage.removeItem(key)
    } catch {
      /* ignore */
    }
    return blankPage()
  }

  if (boot.mode === 'edit' && key && typeof localStorage !== 'undefined') {
    try {
      const raw = localStorage.getItem(key)
      const saved = raw ? JSON.parse(raw) as PageDoc : null
      if (saved && saved.version === 1 && Array.isArray(saved.nodes) && saved.nodes.length && !saved.fresh) {
        if (needsElementSample(saved)) return blankPage()
        return saved
      }
    } catch {
      /* keep the server copy */
    }
  }

  if (server && server.version === 1 && Array.isArray(server.nodes) && server.nodes.length && !server.fresh) {
    if (needsElementSample(server)) return blankPage()
    return server
  }
  return blankPage()
}

export function BuilderProvider({ boot, children }: { boot: Boot; children: ReactNode }) {
  const [state, dispatch] = useReducer(reducer, {
    doc: initialDoc(boot),
    past: [],
    future: [],
    selectedId: null,
    device: 'desktop',
    preview: boot.mode === 'view',
    left: 'elements',
    inspector: 'content',
    query: '',
    status: boot.status === 'publish' ? 'publish' : 'draft',
    saving: 'idle',
    mode: boot.mode,
  })

  useEffect(() => {
    if (boot.mode !== 'edit') return
    const key = storageKeyFor(boot)
    if (!key) return
    const handle = window.setTimeout(() => {
      localStorage.setItem(key, JSON.stringify(state.doc))
    }, 400)
    return () => window.clearTimeout(handle)
  }, [state.doc, boot.mode, boot.pageId, boot.storageKey, boot.entityType])

  const clip = useRef<BuilderNode | null>(null)
  const api = useMemo<Api>(() => {
    const commit = (doc: PageDoc) => dispatch({ type: 'commit', doc: { ...doc, fresh: false } })
    const selected = state.selectedId ? findNode(state.doc.nodes, state.selectedId) : null
    return {
      state,
      dispatch,
      boot,
      selected,
      commit,
      setContent: (id, patch) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || node.locked) return
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, { content: { ...node.content, ...patch } }) })
      },
      setStyle: (id, key, value) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || node.locked) return
        const device = state.device
        const styles = { ...node.styles, [device]: { ...node.styles[device], [key]: value as StyleBag[keyof StyleBag] } }
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, { styles }) })
      },
      setStyleOn: (id, device, key, value) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || node.locked) return
        const styles = { ...node.styles, [device]: { ...node.styles[device], [key]: value as StyleBag[keyof StyleBag] } }
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, { styles }) })
      },
      clearStyle: (id, key) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || state.device === 'desktop') return
        const bag = { ...node.styles[state.device] }
        delete bag[key]
        const styles = { ...node.styles, [state.device]: bag }
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, { styles }) })
      },
      patchNode: (id, patch) => {
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, patch) })
      },
      remove: (id) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || node.locked) return
        commit({ ...state.doc, nodes: removeNode(state.doc.nodes, id) })
        if (state.selectedId === id) dispatch({ type: 'select', id: null })
      },
      duplicate: (id) => {
        const node = findNode(state.doc.nodes, id)
        const spot = node ? findParentId(state.doc.nodes, id) : null
        if (!node || !spot || node.locked) return
        const copy = cloneNode(node)
        const parentList = spot.parent ? findNode(state.doc.nodes, spot.parent.id)?.children ?? [] : state.doc.nodes
        const index = parentList.findIndex((item) => item.id === id)
        if (!spot.parent) {
          const nodes = [...state.doc.nodes]
          nodes.splice(index + 1, 0, copy)
          commit({ ...state.doc, nodes })
        } else {
          commit({ ...state.doc, nodes: insertInto(state.doc.nodes, spot.parent.id, copy, index + 1) })
        }
        dispatch({ type: 'select', id: copy.id })
      },
      move: (id, dir) => commit({ ...state.doc, nodes: moveBy(state.doc.nodes, id, dir) }),
      addSection: (widths) => {
        const section = makeSection(widths)
        commit({ ...state.doc, nodes: [...state.doc.nodes, section] })
        dispatch({ type: 'select', id: section.id })
      },
      addWidget: (type, overId) => {
        const widget = makeWidget(type)
        commit({ ...state.doc, nodes: placeWidget(state.doc.nodes, widget, overId) })
        dispatch({ type: 'select', id: widget.id })
      },
      dropNewWidget: (type, read) => {
        const widget = makeWidget(type)
        commit({ ...state.doc, nodes: dropWidget(state.doc.nodes, widget, read) })
        dispatch({ type: 'select', id: widget.id })
        return widget.id
      },
      dropNewSection: (widths, read) => {
        const before = state.doc.nodes
        const nodes = dropLayout(before, widths, read)
        commit({ ...state.doc, nodes })
        const created = nodes.find((node) => !before.some((current) => current.id === node.id))
        if (created) dispatch({ type: 'select', id: created.id })
        return created?.id ?? null
      },
      moveByRead: (activeId, read) => commit({ ...state.doc, nodes: moveByHint(state.doc.nodes, activeId, read) }),
      moveNodes: (activeId, overId) => commit({ ...state.doc, nodes: moveNodes(state.doc.nodes, activeId, overId) }),
      insertSectionAfter: (id) => {
        const index = state.doc.nodes.findIndex((node) => node.id === id)
        const section = makeSection([100])
        const nodes = [...state.doc.nodes]
        nodes.splice(index < 0 ? nodes.length : index + 1, 0, section)
        commit({ ...state.doc, nodes })
        dispatch({ type: 'select', id: section.id })
      },
      copyNode: (id) => {
        const node = findNode(state.doc.nodes, id)
        if (node) clip.current = structuredClone(node)
      },
      hasClipboard: () => Boolean(clip.current),
      pasteAt: (id) => {
        if (!clip.current) return
        const copy = cloneNode(clip.current)
        commit({ ...state.doc, nodes: pasteNode(state.doc.nodes, id, copy) })
        dispatch({ type: 'select', id: copy.id })
      },
      pasteStyle: (id) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || !clip.current || node.locked) return
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, { styles: structuredClone(clip.current.styles) }) })
      },
      resetStyle: (id) => {
        const node = findNode(state.doc.nodes, id)
        if (!node || node.locked) return
        commit({ ...state.doc, nodes: updateNode(state.doc.nodes, id, { styles: stylesFor(node.type), customCss: '' }) })
      },
      setTheme: (patch) => commit({ ...state.doc, theme: { ...state.doc.theme, ...patch } }),
      loadSample: () => {
        commit(samplePage())
        dispatch({ type: 'select', id: null })
      },
    }
  }, [state, boot])

  return <Ctx.Provider value={api}>{children}</Ctx.Provider>
}

function findParentId(nodes: BuilderNode[], id: string, parent: BuilderNode | null = null): { parent: BuilderNode | null } | null {
  if (nodes.some((node) => node.id === id)) return { parent }
  for (const node of nodes) {
    const hit = findParentId(node.children, id, node)
    if (hit) return hit
  }
  return null
}

function placeWidget(nodes: BuilderNode[], widget: BuilderNode, overId?: string): BuilderNode[] {
  if (!overId || overId === 'canvas') {
    const section = makeSection([100])
    const column = section.children[0]?.children[0]
    if (!column) return [...nodes, section]
    column.children = [widget]
    return [...nodes, section]
  }
  const columnId = overId.startsWith('drop:') ? overId.slice(5) : overId
  const target = findNode(nodes, columnId)
  if (target?.type === 'column') return insertInto(nodes, target.id, widget)
  if (target && target.type !== 'section' && target.type !== 'row') {
    const spot = findParentId(nodes, target.id)
    if (spot?.parent?.type === 'column') {
      const index = spot.parent.children.findIndex((item) => item.id === target.id)
      return insertInto(nodes, spot.parent.id, widget, index)
    }
  }
  if (target?.type === 'section' || target?.type === 'row') {
    const column = target.type === 'section'
      ? target.children[0]?.children[0]
      : target.children[0]
    if (column) return insertInto(nodes, column.id, widget)
  }
  return placeWidget(nodes, widget, 'canvas')
}

function moveNodes(nodes: BuilderNode[], activeId: string, overId: string): BuilderNode[] {
  if (overId.startsWith('drop:')) {
    const node = findNode(nodes, activeId)
    if (!node || node.type === 'section' || node.type === 'row' || node.type === 'column') return nodes
    const removed = removeNode(nodes, activeId)
    return insertInto(removed, overId.slice(5), node)
  }
  return reorder(nodes, activeId, overId)
}

export function useBuilder(): Api {
  const ctx = useContext(Ctx)
  if (!ctx) throw new Error('Builder is not ready')
  return ctx
}
