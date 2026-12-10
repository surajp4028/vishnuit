/** GST tax classes — assign products to a class; change the class % once and every product follows.
 * Optional price slab (India apparel): ≤ threshold → rate, above → rateAbove (e.g. clothing ₹2500 → 5% / 18%).
 */

export type GstClass = {
  id: string;
  name: string;
  /** % when price ≤ threshold, or flat rate when no threshold. */
  rate: number;
  /** Sale price above this uses rateAbove. null = flat rate. */
  threshold: number | null;
  /** % when unit price > threshold. */
  rateAbove: number | null;
};

const RATES = [0, 3, 5, 12, 18, 28] as const;

export function isGstSlab(n: number): boolean {
  return (RATES as readonly number[]).includes(n);
}

export function cleanGstClasses(raw: unknown): GstClass[] {
  if (!Array.isArray(raw)) return [];
  const out: GstClass[] = [];
  const seen = new Set<string>();
  for (const row of raw.slice(0, 20)) {
    if (!row || typeof row !== "object") continue;
    const r = row as Record<string, unknown>;
    let id = String(r.id ?? "").replace(/[^\w-]/g, "").slice(0, 40);
    if (!id) id = `c${out.length + 1}`;
    if (seen.has(id)) id = `${id}-${out.length}`;
    seen.add(id);
    const rate = Number(r.rate);
    if (!isGstSlab(rate)) continue;
    const thrRaw = r.threshold;
    const threshold =
      thrRaw === "" || thrRaw == null ? null : Math.max(0, Math.round(Number(thrRaw) * 100) / 100);
    const aboveRaw = r.rateAbove;
    let rateAbove: number | null =
      aboveRaw === "" || aboveRaw == null ? null : Number(aboveRaw);
    if (rateAbove != null && !isGstSlab(rateAbove)) rateAbove = null;
    if (threshold == null || threshold <= 0 || rateAbove == null) {
      out.push({ id, name: String(r.name ?? "Class").trim().slice(0, 80) || "Class", rate, threshold: null, rateAbove: null });
    } else {
      out.push({
        id,
        name: String(r.name ?? "Class").trim().slice(0, 80) || "Class",
        rate,
        threshold,
        rateAbove,
      });
    }
  }
  return out;
}

/** Delhi NCR apparel-style starter: ≤₹2500 → 5%, above → 18%. */
export function clothingGstClassPreset(): GstClass {
  return { id: "clothing", name: "Clothing / apparel", rate: 5, threshold: 2500, rateAbove: 18 };
}

/** Effective GST % for one unit price given store tax + product assignment. */
export function resolveGstRate(
  tax: { rate: number; classes?: GstClass[] },
  opts: { gst_rate?: number | null; gst_class?: string | null; price: number },
): number {
  const classId = (opts.gst_class ?? "").trim();
  if (classId) {
    const c = (tax.classes ?? []).find((x) => x.id === classId);
    if (c) {
      if (c.threshold != null && c.threshold > 0 && c.rateAbove != null && opts.price > c.threshold) {
        return c.rateAbove;
      }
      return c.rate;
    }
  }
  if (opts.gst_rate != null && opts.gst_rate !== ("" as unknown)) {
    const n = Number(opts.gst_rate);
    if (Number.isFinite(n) && n >= 0) return n;
  }
  return Number(tax.rate) || 0;
}

export function describeGstClass(c: GstClass): string {
  if (c.threshold != null && c.rateAbove != null) {
    return `${c.rate}% up to ₹${c.threshold.toLocaleString("en-IN")}, then ${c.rateAbove}%`;
  }
  return `${c.rate}%`;
}
