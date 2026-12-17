export type Product = {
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
  colors?: string[]
}

export const PRODUCTS: Product[] = [
  { id: 'p1', title: 'Ivory silk shirt', category: 'Women', price: 2499, compare: 3299, rating: 4.8, featured: true, colors: ['#f4efe6', '#1a1a1a', '#8d6e63'], image: 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=900&q=80', excerpt: 'A clean collar and a weight that holds its shape.', created: 6 },
  { id: 'p2', title: 'Midnight column dress', category: 'Women', price: 4890, compare: 5600, rating: 4.9, image: 'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=900&q=80', excerpt: 'One line from shoulder to hem.', created: 5 },
  { id: 'p3', title: 'Charcoal overshirt', category: 'Men', price: 3190, compare: 3990, rating: 4.6, image: 'https://images.unsplash.com/photo-1490578474895-699cd4e2cf59?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1617137968427-85924c800a22?auto=format&fit=crop&w=900&q=80', excerpt: 'Worn open over a tee or buttoned for dinner.', created: 4 },
  { id: 'p4', title: 'Stone linen trouser', category: 'Men', price: 2790, compare: 0, rating: 4.7, image: 'https://images.unsplash.com/photo-1473966968600-fa801b869a1a?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1507679799987-c73779587ccf?auto=format&fit=crop&w=900&q=80', excerpt: 'A straight leg with a soft break.', created: 3 },
  { id: 'p5', title: 'Gold hoop set', category: 'Accessories', price: 890, compare: 1290, rating: 4.9, image: 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1611652022419-a9419f74343d?auto=format&fit=crop&w=900&q=80', excerpt: 'Lightweight hoops that catch the light.', created: 2 },
  { id: 'p6', title: 'Leather shoulder bag', category: 'Accessories', price: 4590, compare: 5200, rating: 4.5, image: 'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1590874103328-eac38a683ce7?auto=format&fit=crop&w=900&q=80', excerpt: 'Structured, and sized for a day out.', created: 1 },
  { id: 'p7', title: 'Soft knit polo', category: 'Men', price: 1990, compare: 2490, rating: 4.4, image: 'https://images.unsplash.com/photo-1520975916090-3105956dac38?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1617137968427-85924c800a22?auto=format&fit=crop&w=900&q=80', excerpt: 'Fine gauge, not sporty.', created: 7 },
  { id: 'p8', title: 'Blush wrap top', category: 'Women', price: 2190, compare: 0, rating: 4.8, image: 'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1469334031218-e382a71b716b?auto=format&fit=crop&w=900&q=80', excerpt: 'Ties at the waist, sleeves you can push up.', created: 8 },
  { id: 'p9', title: 'Banarasi silk saree', category: 'Sarees', price: 8990, compare: 10990, rating: 4.9, featured: true, colors: ['#6b2d5b', '#c9a227', '#f4efe6'], image: 'https://images.unsplash.com/photo-1610030469983-98e550d6193c?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1583391733956-6c78276477e2?auto=format&fit=crop&w=900&q=80', excerpt: 'A rich weave with a quiet border.', created: 9 },
  { id: 'p10', title: 'Ivory kurta set', category: 'Kurtas', price: 3490, compare: 4290, rating: 4.7, image: 'https://images.unsplash.com/photo-1597983073493-88cd35cf93b0?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1610030469668-9bb3c1c0c0c0?auto=format&fit=crop&w=900&q=80', excerpt: 'Straight cut, easy for the evening.', created: 10 },
  { id: 'p11', title: 'Festive ethnic set', category: 'Ethnic wear', price: 5290, compare: 6490, rating: 4.8, image: 'https://images.unsplash.com/photo-1617627143750-d86bc21e42bb?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1583391733981-24c0c0c0c0c0?auto=format&fit=crop&w=900&q=80', excerpt: 'Made for a celebration, not a costume.', created: 11 },
  { id: 'p12', title: 'Ready day dress', category: 'Ready-to-wear', price: 2790, compare: 0, rating: 4.6, image: 'https://images.unsplash.com/photo-1496747611176-843222e1e57c?auto=format&fit=crop&w=900&q=80', hover: 'https://images.unsplash.com/photo-1515372039744-b8f02a3ae446?auto=format&fit=crop&w=900&q=80', excerpt: 'One piece, out the door.', created: 12 },
]

import { rupee } from '../lib/text'

export function money(n: number): string {
  return rupee(n)
}

export function filterProducts(content: Record<string, unknown>, catalog?: Product[] | null, allowSample = false): Product[] {
  const source = String(content.source || 'all')
  const category = String(content.category || '')
  const ids = Array.isArray(content.productIds) ? content.productIds.map(String) : []
  const live = catalog && catalog.length > 0 ? catalog : []
  const pool = live.length ? live : (allowSample ? PRODUCTS : [])
  let list = [...pool]
  if (source === 'category') {
    const want = category.trim().toLowerCase()
    list = list.filter((item) => item.category.trim().toLowerCase() === want)
  }
  if (source === 'manual') list = list.filter((item) => ids.includes(item.id))
  if (source === 'featured') list = list.filter((item) => !!item.featured)
  const sort = String(content.sort || 'newest')
  if (sort === 'price-asc') list.sort((a, b) => a.price - b.price)
  if (sort === 'price-desc') list.sort((a, b) => b.price - a.price)
  if (sort === 'best' || sort === 'featured') list.sort((a, b) => (Number(b.featured) - Number(a.featured)) || b.rating - a.rating)
  if (sort === 'newest') list.sort((a, b) => b.created - a.created)
  const limit = Number(content.limit || 0)
  if (limit > 0) list = list.slice(0, limit)
  return list
}

export const TESTIMONIALS = [
  { name: 'Ananya Sharma', place: 'Delhi', text: 'Fabric quality is excellent and the fit is true to size. Packaging felt premium.', rating: 5 },
  { name: 'Rahul Mehta', place: 'Pune', text: 'Ordered a kurta for a wedding — arrived on time and looked even better in person.', rating: 5 },
  { name: 'Meera Iyer', place: 'Jaipur', text: 'Loved the saree drape. Will order again for Diwali.', rating: 4 },
  { name: 'Kabir Singh', place: 'Chandigarh', text: 'The Nehru jacket is structured and sharp. Exactly as shown.', rating: 5 },
  { name: 'Priya Nair', place: 'Kochi', text: 'Soft tissue saree, beautiful colour. Support helped with blouse size.', rating: 5 },
  { name: 'Ishaan Gupta', place: 'Lucknow', text: 'Quick delivery and neat packing. The co-ord set is a new favourite.', rating: 4 },
  { name: 'Sana Khan', place: 'Hyderabad', text: 'Embroidery is delicate and even. Feels festive without being heavy.', rating: 5 },
  { name: 'Arjun Desai', place: 'Ahmedabad', text: 'Third order now — consistent quality every time.', rating: 5 },
]

export const REVIEWS = [
  { name: 'Aisha K.', title: 'The fit is exact', text: 'Ordered the silk shirt in my usual size and it sat perfectly. Fabric feels expensive without being stiff.', stars: 5, date: '12 Nov 2026', product: 'Ivory silk shirt', verified: true },
  { name: 'Rohan M.', title: 'Quiet and well cut', text: 'The overshirt is the piece I reach for when I do not want to think. Seams are clean.', stars: 5, date: '2 Dec 2026', product: 'Charcoal overshirt', verified: true },
  { name: 'Meera S.', title: 'Lovely, runs long', text: 'The column dress photographs even better than the site. I would size down if you are between.', stars: 4, date: '28 Oct 2026', product: 'Midnight column dress', verified: true },
  { name: 'Kabir T.', title: 'Fast, careful packing', text: 'Arrived in two days, folded properly, and the trouser length was right off the rack.', stars: 5, date: '19 Nov 2026', product: 'Stone linen trouser', verified: false },
  { name: 'Nisha P.', title: 'Everyday hoops', text: 'Light enough to forget, and they have not tarnished after a month.', stars: 5, date: '4 Dec 2026', product: 'Gold hoop set', verified: true },
  { name: 'Dev J.', title: 'Bag holds its shape', text: 'Straps are comfortable and the leather already looks lived-in, in a good way.', stars: 4, date: '8 Dec 2026', product: 'Leather shoulder bag', verified: true },
]
