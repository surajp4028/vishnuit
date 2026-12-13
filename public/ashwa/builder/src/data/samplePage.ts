import type { PageDoc } from '../types/schema'
import { box, makeColumn, makeNode, makeRow, makeWidget, styles } from '../lib/defaults'

function stack(nodes: ReturnType<typeof makeWidget>[], look: Parameters<typeof styles>[0]) {
  return makeNode('section', 'Section', { video: '' }, styles(look), [makeRow([makeColumn(100, nodes)])])
}

/** Editable Elements in home order — each piece selectable / deletable / re-droppable. */
export function samplePage(): PageDoc {
  const hero = makeWidget('hero')
  const marquee = makeWidget('marquee')
  const icons = makeWidget('icons')
  const look = makeWidget('look')
  const categories = makeWidget('categories')
  const offer = makeWidget('offer')
  const products = makeWidget('products')
  products.content = { ...products.content, source: 'all', sort: 'newest', limit: 8, view: 'grid', kicker: 'JUST IN', heading: 'New arrivals' }
  const producttabs = makeWidget('producttabs')
  const howto = makeWidget('howto')
  const reviews = makeWidget('reviews')
  const instagram = makeWidget('instagram')

  return {
    version: 1,
    nodes: [
      stack([hero], { maxWidth: 'full', padding: box(0), background: '#ffffff', minHeight: 0 }),
      stack([marquee], { maxWidth: 'full', padding: box(0), background: '#ffffff', minHeight: 0 }),
      stack([icons], { maxWidth: 'boxed', padding: box(16, 24, 8, 24), background: '#ffffff' }),
      stack([look], { maxWidth: 'boxed', padding: box(32, 24, 16, 24), background: '#ffffff' }),
      stack([categories], { maxWidth: 'boxed', padding: box(48, 24), background: '#ffffff' }),
      stack([offer], { maxWidth: 'boxed', padding: box(32, 24), background: '#ffffff' }),
      stack([products], { maxWidth: 'boxed', padding: box(48, 24), background: '#ffffff' }),
      stack([producttabs], { maxWidth: 'boxed', padding: box(48, 24), background: '#ffffff' }),
      stack([howto], { maxWidth: 'boxed', padding: box(64, 24), background: '#ffffff' }),
      stack([reviews], { maxWidth: 'full', padding: box(64, 0), background: '#ffffff' }),
      stack([instagram], { maxWidth: 'boxed', padding: box(64, 24), background: '#ffffff' }),
    ],
  }
}
