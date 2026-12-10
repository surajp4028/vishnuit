/** Colour option helpers shared by the product form, product page, cards and shop filters. */
export const COLOR_HEX: Record<string, string> = {
  black: "#111111", white: "#ffffff", offwhite: "#f4f1ea", "off white": "#f4f1ea", ivory: "#f6f1e1", cream: "#f5ecd7", beige: "#e8dcc4",
  red: "#d32f2f", maroon: "#7f1d1d", wine: "#722f37", burgundy: "#6d1a2a", rust: "#b7410e", orange: "#f97316", peach: "#ffcba4", coral: "#ff7f50",
  pink: "#ec4899", "baby pink": "#f8c8dc", blush: "#f4c2c2", rani: "#e0115f", magenta: "#d0006f", purple: "#7c3aed", lavender: "#c4b5fd",
  blue: "#2563eb", "sky blue": "#7dd3fc", navy: "#1e2a5a", "navy blue": "#1e2a5a", teal: "#0d9488", turquoise: "#2dd4bf",
  green: "#16a34a", olive: "#6b7d3a", "olive green": "#556b2f", sage: "#9caf88", mint: "#a7f3d0", "bottle green": "#0b4d2c",
  "forest green": "#2d5a27", forest: "#2d5a27", "army green": "#4b5320", emerald: "#047857",
  yellow: "#facc15", mustard: "#d4a017", gold: "#d4a017", silver: "#c0c0c0",
  grey: "#9ca3af", gray: "#9ca3af", "light grey": "#d1d5db", "light gray": "#d1d5db", "dark grey": "#4b5563", "dark gray": "#4b5563",
  "heather grey": "#b7b7bd", "heather gray": "#b7b7bd", heather: "#b7b7bd", charcoal: "#36454f", slate: "#64748b",
  anthracite: "#2f3437", graphite: "#474a50", ash: "#b2beb5", stone: "#8a857c",
  brown: "#7c4a21", chocolate: "#4e342e", choclate: "#4e342e", coffee: "#4a3728", mocha: "#6f4e37", mocca: "#6f4e37", espresso: "#3c2415",
  tan: "#d2b48c", khaki: "#c3b091", camel: "#c19a6b", indigo: "#4338ca", denim: "#4a6fa5", rose: "#f4c2c2",
};

const HEX_RE = /#([0-9a-fA-F]{6})\b/;
const KEYS_BY_LEN = Object.keys(COLOR_HEX).sort((a, b) => b.length - a.length);

export const isColourOption = (name: string) => /colou?r|shade|tone/i.test(name);

/** Resolve a colour name (or name + embedded #hex) to a hex, or null if unknown. */
export const guessHex = (value: string): string | null => {
  const raw = value.trim();
  if (!raw) return null;
  const embedded = raw.match(HEX_RE);
  if (embedded) return `#${embedded[1].toLowerCase()}`;
  const k = raw.toLowerCase().replace(/[_-]+/g, " ").replace(/\s+/g, " ").trim();
  if (COLOR_HEX[k]) return COLOR_HEX[k];
  // Longest known phrase inside the label (e.g. "Dark Forest Green Tee" → forest green).
  for (const key of KEYS_BY_LEN) {
    if (k === key || k.includes(key)) return COLOR_HEX[key];
  }
  return null;
};

export const hexFor = (value: string, swatches?: Record<string, string> | null) =>
  (swatches?.[value] && /^#[0-9a-f]{6}$/i.test(swatches[value]) ? swatches[value].toLowerCase() : null)
  ?? guessHex(value);

/** Attach guessed hex swatches onto colour options (import / library merge). */
export function withColourSwatches<T extends { name: string; values: string[]; swatches?: Record<string, string> }>(options: T[]): T[] {
  return options.map((o) => {
    if (!isColourOption(o.name) || !o.values.length) return o;
    const sw: Record<string, string> = { ...(o.swatches ?? {}) };
    let changed = false;
    for (const v of o.values) {
      if (sw[v] && /^#[0-9a-f]{6}$/i.test(sw[v])) continue;
      const hex = guessHex(v);
      if (hex) {
        sw[v] = hex;
        changed = true;
      }
    }
    return changed || o.swatches ? { ...o, swatches: sw } : o;
  });
}

/** Light colours need a visible border on white backgrounds. */
export const isLight = (hex: string) => {
  const n = parseInt(hex.slice(1), 16);
  return ((n >> 16) * 299 + ((n >> 8) & 255) * 587 + (n & 255) * 114) / 1000 > 200;
};
