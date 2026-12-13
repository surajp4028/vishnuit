import type { CSSProperties } from 'react'
import type { BuilderNode, PageDoc, StyleBag } from '../types/schema'
import { resolveStyle, toCss } from './style'

function kebab(key: string): string {
  return key.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)
}

function declarations(style: StyleBag): string {
  const css = toCss(style) as CSSProperties
  return Object.entries(css)
    .filter(([, value]) => value !== undefined && value !== '')
    .map(([key, value]) => `${kebab(key)}:${String(value)}`)
    .join(';')
}

function selector(node: BuilderNode): string {
  return node.htmlId ? `#${node.htmlId}` : `[data-bid="${node.id}"]`
}

function cssTree(nodes: BuilderNode[]): string {
  let css = ''
  const walk = (list: BuilderNode[]) => {
    list.forEach((node) => {
      const sel = selector(node)
      css += `${sel}{${declarations(resolveStyle(node, 'desktop'))}}`
      css += `@media (max-width:1024px){${sel}{${declarations(resolveStyle(node, 'tablet'))}}}`
      css += `@media (max-width:767px){${sel}{${declarations(resolveStyle(node, 'mobile'))}}}`
      if (node.customCss) css += `${sel}{${node.customCss}}`
      walk(node.children)
    })
  }
  walk(nodes)
  return css
}

function text(value: unknown): string {
  return String(value ?? '').replace(/[&<>]/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[char] || char))
}

function widgetHtml(node: BuilderNode): string {
  const content = node.content
  if (node.type === 'heading') {
    const tag = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'].includes(String(content.tag)) ? String(content.tag) : 'h2'
    return `<${tag}>${text(content.text)}</${tag}>`
  }
  if (node.type === 'text') return `<p>${text(content.text)}</p>`
  if (node.type === 'button') return `<a class="btn" href="${text(content.href)}">${text(content.text)}</a>`
  if (node.type === 'image') return `<figure><img src="${text(content.src)}" alt="${text(content.alt)}">${content.caption ? `<figcaption>${text(content.caption)}</figcaption>` : ''}</figure>`
  if (node.type === 'spacer') return `<div style="height:${Number(content.height || 32)}px"></div>`
  if (node.type === 'divider') return `<hr>`
  if (node.type === 'hero') {
    const slides = Array.isArray(content.slides) ? content.slides as Record<string, string>[] : []
    return slides.map((slide) => `<section class="hero-slide" style="background-image:url(${text(slide.image)})"><p>${text(slide.badge)}</p><h2>${text(slide.heading)}</h2><p>${text(slide.sub)}</p><a href="${text(slide.href)}">${text(slide.cta)}</a></section>`).join('')
  }
  if (node.type === 'products') return `<div data-products="${text(content.source)}"></div>`
  if (node.type === 'producttabs') return `<div data-product-tabs="${text(content.heading)}"></div>`
  if (node.type === 'reviews') return `<div data-reviews="${text(content.layout)}"></div>`
  if (node.type === 'accordion') {
    const items = Array.isArray(content.items) ? content.items as { title?: string; body?: string }[] : []
    return items.map((item) => `<details><summary>${text(item.title)}</summary><p>${text(item.body)}</p></details>`).join('')
  }
  if (node.type === 'countdown') return `<div data-countdown="${text(content.mode)}">${text(content.label)}</div>`
  if (node.type === 'icons') {
    const items = Array.isArray(content.items) ? content.items as { title?: string; text?: string }[] : []
    return `<ul>${items.map((item) => `<li><strong>${text(item.title)}</strong> ${text(item.text)}</li>`).join('')}</ul>`
  }
  return ''
}

function body(nodes: BuilderNode[]): string {
  return nodes.map((node) => {
    const attrs = `${node.htmlId ? ` id="${text(node.htmlId)}"` : ''} data-bid="${node.id}"${node.className ? ` class="${text(node.className)}"` : ''}`
    const inner = node.children.length ? body(node.children) : widgetHtml(node)
    return `<div${attrs}>${inner}</div>`
  }).join('')
}

export function pageToHtml(doc: PageDoc): string {
  return `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Page</title><style>body{margin:0;font-family:Inter,sans-serif}img{max-width:100%;height:auto}${cssTree(doc.nodes)}</style></head><body>${body(doc.nodes)}</body></html>`
}

export function pageToReact(doc: PageDoc): string {
  return `export const page = ${JSON.stringify(doc, null, 2)} as const\n`
}

export function download(filename: string, contents: string, type: string): void {
  const blob = new Blob([contents], { type })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  link.click()
  URL.revokeObjectURL(url)
}
