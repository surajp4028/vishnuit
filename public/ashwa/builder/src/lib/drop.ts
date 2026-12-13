import type { BuilderNode } from '../types/schema'
import { makeSection, makeWidget } from './defaults'
import { findNode, findParent, insertInto, removeNode } from './tree'

export type DropPlace = 'before' | 'after' | 'inside'

export type DropRead = {
  id: string
  kind: string
  place: DropPlace
  index: number
  sectionId: string
  sectionPlace: 'before' | 'after'
  line: { left: number; top: number; width: number }
}

export function insertIndex(index: number, place: 'before' | 'after', length: number): number {
  if (index < 0) return length
  const at = place === 'before' ? index : index + 1
  return Math.max(0, Math.min(length, at))
}

function rootSections(): HTMLElement[] {
  return [...document.querySelectorAll('#builder-canvas [data-kind="section"]')].filter((el) => {
    return !el.parentElement?.closest('[data-element-id][data-kind="section"]')
  }) as HTMLElement[]
}

function lineFor(rect: DOMRect, place: 'before' | 'after'): DropRead['line'] {
  return {
    left: rect.left,
    top: place === 'before' ? rect.top : rect.bottom,
    width: rect.width,
  }
}

function hitFromPoint(clientX: number, clientY: number): HTMLElement | null {
  const stack = document.elementsFromPoint(clientX, clientY)
  for (const node of stack) {
    if (!(node instanceof HTMLElement)) continue
    if (node.closest('[data-drag-overlay], [data-drop-line], [data-context-menu], .ashwa-drag-overlay')) continue
    if (node.getAttribute('aria-hidden') === 'true' && node.style?.pointerEvents === 'none') continue
    const hit = node.closest('#builder-canvas [data-element-id]') as HTMLElement | null
    if (hit) return hit
  }
  return null
}

/** Where the pointer is sitting, using the live canvas DOM. */
export function readDrop(clientX: number, clientY: number): DropRead | null {
  const canvas = document.getElementById('builder-canvas')
  if (!canvas) return null
  const bounds = canvas.getBoundingClientRect()
  if (clientX < bounds.left || clientX > bounds.right || clientY < bounds.top || clientY > bounds.bottom) return null

  const hit = hitFromPoint(clientX, clientY)
  const sections = rootSections()
  if (!hit) {
    if (!sections.length) {
      return {
        id: 'canvas',
        kind: 'canvas',
        place: 'after',
        index: 0,
        sectionId: 'canvas',
        sectionPlace: 'after',
        line: { left: bounds.left + 16, top: bounds.top + 48, width: Math.max(80, bounds.width - 32) },
      }
    }
    const first = sections[0]
    const last = sections[sections.length - 1]
    const firstRect = first.getBoundingClientRect()
    if (clientY <= firstRect.top + firstRect.height / 2) {
      const id = first.dataset.elementId || ''
      return { id, kind: 'section', place: 'before', index: 0, sectionId: id, sectionPlace: 'before', line: lineFor(firstRect, 'before') }
    }
    const id = last.dataset.elementId || ''
    const lastRect = last.getBoundingClientRect()
    return { id, kind: 'section', place: 'after', index: 0, sectionId: id, sectionPlace: 'after', line: lineFor(lastRect, 'after') }
  }

  const id = hit.dataset.elementId || ''
  const kind = hit.dataset.kind || ''
  const rect = hit.getBoundingClientRect()
  let sectionEl: HTMLElement | null = hit
  while (sectionEl && sectionEl.dataset.kind !== 'section') {
    sectionEl = sectionEl.parentElement?.closest('[data-element-id]') as HTMLElement | null
  }
  const sectionId = sectionEl?.dataset.elementId || id
  const sectionRect = sectionEl?.getBoundingClientRect() || rect
  const sectionPlace: 'before' | 'after' = clientY < sectionRect.top + sectionRect.height / 2 ? 'before' : 'after'

  if (kind === 'column') {
    const body = hit.querySelector('[data-column-body]')
    const kids = [...(body?.children || [])].filter((child) => (child as HTMLElement).dataset?.elementId)
    let index = kids.length
    let line = { left: rect.left + 12, top: rect.bottom - 8, width: Math.max(40, rect.width - 24) }
    for (let i = 0; i < kids.length; i += 1) {
      const kidRect = kids[i].getBoundingClientRect()
      if (clientY < kidRect.top + kidRect.height / 2) {
        index = i
        line = lineFor(kidRect, 'before')
        break
      }
      line = lineFor(kidRect, 'after')
    }
    if (!kids.length) line = { left: rect.left + 16, top: rect.top + rect.height / 2, width: Math.max(40, rect.width - 32) }
    return { id, kind, place: 'inside', index, sectionId, sectionPlace, line }
  }

  const place: 'before' | 'after' = clientY < rect.top + rect.height / 2 ? 'before' : 'after'
  return { id, kind, place, index: 0, sectionId, sectionPlace, line: lineFor(rect, place) }
}

function sectionWithWidget(widget: BuilderNode): BuilderNode {
  const section = makeSection([100], [widget])
  if (widget.type === 'home') {
    section.styles = {
      desktop: { ...section.styles.desktop, maxWidth: 'full', padding: { t: 0, r: 0, b: 0, l: 0 }, minHeight: 0 },
      tablet: section.styles.tablet,
      mobile: section.styles.mobile,
    }
    section.name = 'Home'
  }
  return section
}

export function dropWidget(nodes: BuilderNode[], widget: BuilderNode, read: DropRead | null): BuilderNode[] {
  if (!read || read.kind === 'canvas') return [...nodes, sectionWithWidget(widget)]
  if (read.place === 'inside') return insertInto(nodes, read.id, widget, read.index)
  const target = findNode(nodes, read.id)
  const spot = findParent(nodes, read.id)
  if (target && spot?.parent?.type === 'column' && target.type !== 'section' && target.type !== 'row' && target.type !== 'column') {
    return insertInto(nodes, spot.parent.id, widget, insertIndex(spot.index, read.place, spot.parent.children.length))
  }
  return dropSection(nodes, sectionWithWidget(widget), { ...read, sectionPlace: read.kind === 'section' ? read.place : read.sectionPlace, sectionId: read.kind === 'section' ? read.id : read.sectionId })
}

export function dropLayout(nodes: BuilderNode[], widths: number[], read: DropRead | null): BuilderNode[] {
  return dropSection(nodes, makeSection(widths), read)
}

export function dropSection(nodes: BuilderNode[], section: BuilderNode, read: DropRead | null): BuilderNode[] {
  if (!read || read.kind === 'canvas' || read.sectionId === 'canvas') return [...nodes, section]
  const spot = findParent(nodes, read.sectionId)
  if (!spot || spot.parent) return [...nodes, section]
  const next = [...nodes]
  next.splice(insertIndex(spot.index, read.sectionPlace, next.length), 0, section)
  return next
}

function holds(node: BuilderNode, id: string): boolean {
  return node.id === id || node.children.some((child) => holds(child, id))
}

export function moveByHint(nodes: BuilderNode[], activeId: string, read: DropRead | null): BuilderNode[] {
  if (!read || read.id === activeId) return nodes
  const node = findNode(nodes, activeId)
  if (!node || node.locked || holds(node, read.id)) return nodes
  const removed = removeNode(nodes, activeId)
  if (node.type === 'section') return dropSection(removed, node, read)
  if (node.type === 'row' || node.type === 'column') return nodes
  return dropWidget(removed, node, read)
}

export function pasteNode(nodes: BuilderNode[], targetId: string, source: BuilderNode): BuilderNode[] {
  const target = findNode(nodes, targetId)
  const spot = findParent(nodes, targetId)
  if (!target || !spot) return nodes
  const widget = source.type !== 'section' && source.type !== 'row' && source.type !== 'column'
  if (widget) {
    if (target.type === 'column') return insertInto(nodes, target.id, source)
    if (spot.parent?.type === 'column') return insertInto(nodes, spot.parent.id, source, spot.index + 1)
    const column = target.type === 'section' ? target.children[0]?.children[0] : null
    if (column) return insertInto(nodes, column.id, source)
    return nodes
  }
  if (source.type !== 'section') return nodes
  let current = targetId
  let parent = findParent(nodes, current)
  while (parent?.parent) {
    current = parent.parent.id
    parent = findParent(nodes, current)
  }
  if (!parent) return nodes
  const next = [...nodes]
  next.splice(parent.index + 1, 0, source)
  return next
}

export function widgetId(type: Parameters<typeof makeWidget>[0]): string {
  return makeWidget(type).id
}
