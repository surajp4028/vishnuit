/** Turn broken rupee escapes back into ₹ before anything is painted. */
export function plain(value: string): string {
  return value
    .replace(/\\u20b9/gi, '\u20B9')
    .replace(/&#0*8377;/gi, '\u20B9')
    .replace(/&amp;#0*8377;/gi, '\u20B9')
    .replace(/(^|[^A-Za-z0-9])u\+?20b9/gi, (_match, lead: string) => lead + '\u20B9')
}

export function rupee(amount: number): string {
  const formatted = Number.isFinite(amount) ? amount.toLocaleString('en-IN') : '0'
  return `\u20B9${formatted}`
}
