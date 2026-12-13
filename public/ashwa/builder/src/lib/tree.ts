import { arrayMove } from '@dnd-kit/sortable'
import type { BuilderNode } from '../types/schema'
import { uid } from './defaults'

export function findNode(nodes: BuilderNode[], id: string): BuilderNode | null {
  for (const node of nodes) {
    if (node.id === id) return node
    const child = findNode(node.children, id)
    if (child) return child
  }
  return null
}

export function findParent(nodes: BuilderNode[], id: string, parent: BuilderNode | null = null): { parent: BuilderNode | null; index: number } | null {
  const index = nodes.findIndex((node) => node.id === id)
  if (index >= 0) return { parent, index }
  for (const node of nodes) {
    const hit = findParent(node.children, id, node)
    if (hit) return hit
  }
  return null
}

export function updateNode(nodes: BuilderNode[], id: string, patch: Partial<BuilderNode>): BuilderNode[] {
  return nodes.map((node) => {
    if (node.id === id) return { ...node, ...patch, children: patch.children ?? node.children }
    return { ...node, children: updateNode(node.children, id, patch) }
  })
}

export function removeNode(nodes: BuilderNode[], id: string): BuilderNode[] {
  return nodes.filter((node) => node.id !== id).map((node) => ({ ...node, children: removeNode(node.children, id) }))
}

export function cloneNode(node: BuilderNode): BuilderNode {
  return {
    ...structuredClone(node),
    id: uid(node.type),
    children: node.children.map(cloneNode),
  }
}

function replaceChildren(nodes: BuilderNode[], parentId: string, children: BuilderNode[]): BuilderNode[] {
  return updateNode(nodes, parentId, { children })
}

export function siblingIds(nodes: BuilderNode[], id: string): string[] {
  const spot = findParent(nodes, id)
  if (!spot) return []
  const list = spot.parent ? spot.parent.children : nodes
  return list.map((node) => node.id)
}

export function reorder(nodes: BuilderNode[], activeId: string, overId: string): BuilderNode[] {
  const from = findParent(nodes, activeId)
  const to = findParent(nodes, overId)
  if (!from || !to) return nodes
  const fromList = from.parent ? from.parent.children : nodes
  const toList = to.parent ? to.parent.children : nodes
  if (from.parent?.id === to.parent?.id) {
    const next = arrayMove(fromList, from.index, to.index)
    return from.parent ? replaceChildren(nodes, from.parent.id, next) : next
  }
  const moving = fromList[from.index]
  if (!moving || moving.type === 'section' || moving.type === 'row' || moving.type === 'column') return nodes
  if (!to.parent || to.parent.type !== 'column') return nodes
  const removed = removeNode(nodes, activeId)
  const dest = findNode(removed, to.parent.id)
  if (!dest) return nodes
  const children = [...dest.children]
  children.splice(to.index, 0, moving)
  return replaceChildren(removed, dest.id, children)
}

export function insertInto(nodes: BuilderNode[], parentId: string, node: BuilderNode, index?: number): BuilderNode[] {
  const parent = findNode(nodes, parentId)
  if (!parent) return nodes
  const children = [...parent.children]
  children.splice(index ?? children.length, 0, node)
  return replaceChildren(nodes, parentId, children)
}

export function moveBy(nodes: BuilderNode[], id: string, dir: -1 | 1): BuilderNode[] {
  const spot = findParent(nodes, id)
  if (!spot) return nodes
  const list = spot.parent ? spot.parent.children : nodes
  const next = spot.index + dir
  if (next < 0 || next >= list.length) return nodes
  const moved = arrayMove(list, spot.index, next)
  return spot.parent ? replaceChildren(nodes, spot.parent.id, moved) : moved
}

export function firstColumn(section: BuilderNode): BuilderNode | null {
  const row = section.children.find((child) => child.type === 'row') ?? section.children[0]
  if (!row) return null
  return row.children.find((child) => child.type === 'column') ?? row.children[0] ?? null
}
