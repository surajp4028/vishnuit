import "server-only";
import { num, str } from "./store-auth";
import { isCatalogKey } from "./s3";
import { query } from "./db";
import { normalizeDigitalFiles } from "./digital";
import { withColourSwatches } from "@/lib/colors";



const MAX_PRICE = 10_000_000;
/** null = not tracked; undefined = not a number (reject); else a whole number 0…1,000,000. */
function toStock(v: unknown): number | null | undefined {
  if (v === "" || v == null) return null;
  const n = Number(v);
  if (!Number.isFinite(n)) return undefined;
  return Math.min(1_000_000, Math.max(0, Math.floor(n)));
}

/** Validate a product form coming from the merchant dashboard. */
export function parseProduct(b: Record<string, unknown>, storeCode: string, categoryIds: number[]) {
  const name = str(b.name, 160);
  if (name.length < 2) return { error: "Enter the product name." } as const;
  const rawType = str(b.product_type, 20);
  let product_type: "simple" | "variable" | "affiliate" | "digital" =
    rawType === "variable" || rawType === "affiliate" || rawType === "digital" || rawType === "simple" ? rawType : "simple";

  const price = num(b.price);
  if (price == null || price <= 0 || price > MAX_PRICE) return { error: "Enter a valid price (more than ₹0, up to ₹1,00,00,000)." } as const;
  const compareRaw = num(b.compare_price);
  const compare = compareRaw != null && compareRaw <= MAX_PRICE ? compareRaw : null;
  const stockRaw = toStock(b.stock);
  if (stockRaw === undefined) return { error: "Stock must be a whole number." } as const;
  const images = (Array.isArray(b.images) ? b.images : []).filter((k): k is string => isCatalogKey(k, storeCode, "product")).slice(0, 10);

  let affiliate_url: string | null = null;
  if (product_type === "affiliate") {
    const url = str(b.affiliate_url, 500).trim();
    if (!/^https?:\/\//i.test(url)) return { error: "Enter a full affiliate link starting with https://" } as const;
    affiliate_url = url;
  }

  const digital_files = product_type === "digital" ? normalizeDigitalFiles(b.digital_files, storeCode) : [];
  if (product_type === "digital" && !digital_files.length) return { error: "Add at least one downloadable file for a digital product." } as const;

  let options = withColourSwatches((Array.isArray(b.options) ? b.options : [])
    .map((o: { name?: unknown; values?: unknown; swatches?: unknown }) => {
      const values = (Array.isArray(o?.values) ? o.values : String(o?.values ?? "").split(",")).map((v: unknown) => str(v, 40)).filter(Boolean).slice(0, 30);
      // Colour swatches: only for listed values, only #rrggbb.
      const sw = o?.swatches && typeof o.swatches === "object" ? (o.swatches as Record<string, unknown>) : {};
      const swatches = Object.fromEntries(values.filter((v) => typeof sw[v] === "string" && /^#[0-9a-f]{6}$/i.test(sw[v] as string)).map((v) => [v, String(sw[v]).toLowerCase()]));
      return { name: str(o?.name, 30), values, ...(Object.keys(swatches).length ? { swatches } : {}) };
    })
    .filter((o) => o.name && o.values.length)
    .slice(0, 3));

  // Non-variable types never keep option matrices.
  if (product_type !== "variable") {
    options = [];
  } else if (!options.length) {
    // Empty options → treat as simple so the storefront doesn't break.
    product_type = "simple";
  }

  // A variant key is "Red / M" — one value per option, in option order. Anything else can never be bought, so drop it.
  const validKey = (k: string) => {
    const parts = k.split(" / ");
    return parts.length === options.length && parts.every((v, i) => options[i].values.includes(v));
  };
  const rawVariants = (Array.isArray(b.variants) ? b.variants : []) as { key?: unknown; price?: unknown; stock?: unknown; sku?: unknown }[];
  const variants = [];
  if (product_type === "variable") {
    for (const v of rawVariants.slice(0, 200)) {
      const key = str(v?.key, 120);
      if (!key || !options.length || !validKey(key)) continue;
      const vp = num(v?.price);
      if (vp != null && (vp <= 0 || vp > MAX_PRICE)) return { error: `Enter a valid price for ${key}.` } as const;
      const vs = toStock(v?.stock);
      if (vs === undefined) return { error: `Stock for ${key} must be a whole number.` } as const;
      variants.push({ key, price: vp, stock: vs, sku: str(v?.sku, 60) || null });
    }
  }
  const cat = b.category_id ? Number(b.category_id) : null;
  // GST: class id (preferred) or fixed slab; empty = store default rate.
  const gstClass = str(b.gst_class, 40).replace(/[^\w-]/g, "") || null;
  const gstIn = gstClass ? null : (b.gst_rate === "" || b.gst_rate == null ? null : Number(b.gst_rate));
  if (gstIn != null && ![0, 3, 5, 12, 18, 28].includes(gstIn)) return { error: "Choose a GST rate: 0, 3, 5, 12, 18 or 28%." } as const;
  const hsn = str(b.hsn, 12).replace(/\D/g, "") || null;
  // Shipping weight & box (all optional; empty = the store's Shiprocket default).
  const dim = (v: unknown, max: number) => { if (v === "" || v == null) return null; const n = Math.round(Number(v) * 1000) / 1000; return Number.isFinite(n) && n > 0 && n <= max ? n : undefined; };
  const box = { w: dim(b.weight, 100), l: dim(b.length, 300), b: dim(b.width, 300), h: dim(b.height, 300) };
  if (box.w === undefined) return { error: "Weight should be a number in kg (e.g. 0.3), up to 100." } as const;
  if (box.l === undefined || box.b === undefined || box.h === undefined) return { error: "Length, width and height should be in cm, up to 300." } as const;
  const ship_box = product_type === "affiliate" || product_type === "digital" ? null : (Object.values(box).some((v) => v != null) ? box : null);
  // Size chart is an uploaded image key (store default applies when empty).
  const sizeRaw = b.size_chart === null || b.size_chart === "" ? null : str(b.size_chart, 400);
  const size_chart = sizeRaw ? (isCatalogKey(sizeRaw, storeCode) ? sizeRaw : null) : null;
  if (sizeRaw && !size_chart) return { error: "Size chart image is invalid. Upload again from your media library." } as const;
  return {
    data: {
      name, price, compare_price: compare && compare > price ? compare : null,
      description: str(b.description, 10000) || null, sku: str(b.sku, 60) || null,
      stock: product_type === "variable" || product_type === "affiliate" || product_type === "digital" ? null : stockRaw,
      category_id: cat && categoryIds.includes(cat) ? cat : null,
      images, options, variants,
      status: b.status === "draft" ? "draft" : "active",
      featured: b.featured ? 1 : 0,
      gst_rate: gstIn, gst_class: gstClass, hsn, ship_box,
      video: isCatalogKey(b.video, storeCode, "video") ? (b.video as string) : null,
      related: [...new Set((Array.isArray(b.related) ? b.related : []).map(Number).filter((n) => Number.isInteger(n) && n > 0))].slice(0, 12),
      low_stock: product_type === "affiliate" || product_type === "digital" ? null : (b.low_stock === "" || b.low_stock == null ? null : Math.min(9999, Math.max(0, Math.floor(Number(b.low_stock) || 0)))),
      product_type,
      affiliate_url,
      size_chart,
      digital_files,
    },
  } as const;
}

/** Keep only related ids that are products of this store. */
export async function ownIds(storeId: number, ids: number[]) {
  if (!ids.length) return [];
  const ok = new Set((await query<{ id: number }>(`SELECT id FROM store_products WHERE store_id=? AND id IN (${ids.map(() => "?").join(",")})`, [storeId, ...ids])).map((r) => r.id));
  return ids.filter((i) => ok.has(i));
}

/** A product's video must be one this store finished uploading (counted in its storage), or the one it already had. */
export async function ownVideo(storeId: number, key: string | null) {
  if (!key) return null;
  const ok = await query<{ x: number }>(
    "SELECT 1 x FROM store_media WHERE store_id=? AND s3_key=? AND kind='video' UNION SELECT 1 x FROM store_products WHERE store_id=? AND video=? LIMIT 1",
    [storeId, key, storeId, key],
  );
  return ok.length ? key : null;
}
