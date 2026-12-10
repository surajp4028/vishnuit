import "server-only";
import sharp from "sharp";
import ExcelJS from "exceljs";
import { exec, query, queryOne } from "./db";
import { catalogKey, getCatalogConfig, hydrateProduct, imgUrl, productLimit, slugify, type Store } from "./catalog";
import { getObjectBytes, isCatalogKey, putObject, s3Configured } from "./s3";
import { mergeIntoLibrary } from "./attributes";
import { normalizeDigitalFiles } from "./digital";
import { storageProblem } from "./storage";
import { siteUrl } from "@/lib/site";
import { withColourSwatches } from "@/lib/colors";

/** Spreadsheet headers (Woo-compatible first column names). */
const HEADERS = [
  "ID", "Type", "SKU", "Name", "Published", "Is featured?", "Categories", "Description",
  "Regular price", "Sale price", "Stock", "Low stock", "Images", "Video", "GST rate", "GST class", "HSN",
  "Weight (kg)", "Length (cm)", "Width (cm)", "Height (cm)", "External URL", "Size chart", "Slug",
  "Attribute 1 name", "Attribute 1 value(s)", "Attribute 2 name", "Attribute 2 value(s)",
  "Attribute 3 name", "Attribute 3 value(s)", "Meta: variants", "Meta: related", "Meta: status",
  "Meta: digital_files",
] as const;

const PRODUCT_IMG_MAX = 1600;
const SIZE_CHART_MAX = 1600;

function cell(v: unknown) {
  if (v == null) return "";
  if (typeof v === "number") return v;
  return String(v);
}

/** Absolute public URL for a catalog key (so Ashwa / another host can download on import). */
function absImgUrl(key: string | null | undefined) {
  const rel = imgUrl(key);
  if (!rel) return "";
  if (/^https?:\/\//i.test(rel)) return rel;
  return `${siteUrl()}${rel.startsWith("/") ? "" : "/"}${rel}`;
}

/** Woo-style path label: "Men > T-Shirts" when the category has a parent. */
function categoryPathLabel(
  id: number,
  byId: Map<number, { id: number; name: string; parent_id: number | null }>,
): string {
  const c = byId.get(id);
  if (!c) return "";
  if (c.parent_id && byId.has(c.parent_id)) {
    const p = byId.get(c.parent_id)!;
    return `${p.name} > ${c.name}`;
  }
  return c.name;
}

/**
 * Ensure a Woo-style category path exists ("Parent > Child" or just "Name").
 * Creates missing parents then the leaf; returns the leaf category id.
 * Cache key = `${parentId ?? 0}:${name.toLowerCase()}`.
 */
async function ensureCategoryPath(
  storeId: number,
  path: string,
  cache: Map<string, number>,
): Promise<number | null> {
  const parts = path
    .split(/>/)
    .map((s) => s.trim())
    .filter(Boolean)
    .slice(0, 2); // two levels only (main → sub)
  if (!parts.length) return null;
  let parentId: number | null = null;
  let leafId: number | null = null;
  for (const raw of parts) {
    const name = raw.slice(0, 80);
    const key = `${parentId ?? 0}:${name.toLowerCase()}`;
    let id: number | undefined = cache.get(key);
    if (id == null) {
      let existing: { id: number } | null = null;
      if (parentId == null) {
        existing = await queryOne<{ id: number }>(
          "SELECT id FROM store_categories WHERE store_id=? AND parent_id IS NULL AND LOWER(name)=LOWER(?) LIMIT 1",
          [storeId, name],
        );
      } else {
        existing = await queryOne<{ id: number }>(
          "SELECT id FROM store_categories WHERE store_id=? AND parent_id=? AND LOWER(name)=LOWER(?) LIMIT 1",
          [storeId, parentId, name],
        );
      }
      if (existing) {
        id = existing.id;
      } else {
        let slug = slugify(name);
        if (await queryOne("SELECT id FROM store_categories WHERE store_id=? AND slug=?", [storeId, slug])) {
          slug = `${slug}-${Date.now().toString(36).slice(-4)}`;
        }
        const sort = Number((await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_categories WHERE store_id=?", [storeId]))?.n ?? 0);
        const ins = await exec(
          "INSERT INTO store_categories (store_id, parent_id, name, slug, sort) VALUES (?,?,?,?,?)",
          [storeId, parentId, name, slug, sort],
        );
        id = Number(ins.insertId);
      }
      cache.set(key, id);
    }
    leafId = id;
    parentId = id; // next segment nests under this one
  }
  return leafId;
}

/** Build an .xlsx buffer for this store's products. Image columns use public URLs (Woo-style). */
export async function exportProductsXlsx(store: Pick<Store, "id" | "code" | "handle">) {
  const { ensureGstClassColumn } = await import("./ensure-gst-class");
  await ensureGstClassColumn();
  const products = (await query<Record<string, unknown>>("SELECT * FROM store_products WHERE store_id=? ORDER BY id DESC", [store.id])).map(hydrateProduct);
  const cats = await query<{ id: number; name: string; parent_id: number | null }>(
    "SELECT id, name, parent_id FROM store_categories WHERE store_id=?",
    [store.id],
  );
  const byId = new Map(cats.map((c) => [c.id, { ...c, parent_id: c.parent_id == null ? null : Number(c.parent_id) }]));
  const wb = new ExcelJS.Workbook();
  wb.creator = "Vishnuit";
  const ws = wb.addWorksheet("Products");
  ws.addRow([...HEADERS]);
  ws.getRow(1).font = { bold: true };

  for (const p of products) {
    if (p.status === "archived") continue;
    const type = p.product_type === "affiliate" ? "external" : p.product_type;
    const opts = p.options.slice(0, 3);
    const dig = normalizeDigitalFiles(p.digital_files, store.code);
    ws.addRow([
      p.id,
      type,
      p.sku ?? "",
      p.name,
      p.status === "active" ? 1 : 0,
      p.featured ? 1 : 0,
      p.category_id ? categoryPathLabel(p.category_id, byId) : "",
      p.description ?? "",
      p.price,
      p.compare_price ?? "",
      p.stock ?? "",
      p.low_stock ?? "",
      p.images.map((k) => absImgUrl(k)).filter(Boolean).join(" | "),
      p.video ? absImgUrl(p.video) || p.video : "",
      p.gst_rate ?? "",
      p.gst_class ?? "",
      p.hsn ?? "",
      p.ship_box?.w ?? "",
      p.ship_box?.l ?? "",
      p.ship_box?.b ?? "",
      p.ship_box?.h ?? "",
      p.affiliate_url ?? "",
      p.size_chart ? absImgUrl(p.size_chart) || p.size_chart : "",
      p.slug,
      opts[0]?.name ?? "",
      opts[0]?.values?.join(", ") ?? "",
      opts[1]?.name ?? "",
      opts[1]?.values?.join(", ") ?? "",
      opts[2]?.name ?? "",
      opts[2]?.values?.join(", ") ?? "",
      p.variants.length ? JSON.stringify(p.variants) : "",
      p.related.length ? p.related.join(",") : "",
      p.status,
      dig.length ? JSON.stringify(dig) : "",
    ].map(cell));
  }

  const buf = await wb.xlsx.writeBuffer();
  return Buffer.from(buf);
}

function idx(headers: string[], aliases: string[]) {
  for (const a of aliases) {
    const i = headers.indexOf(a.toLowerCase());
    if (i >= 0) return i;
  }
  return null;
}

function get(row: ExcelJS.CellValue[], i: number | null) {
  if (i == null) return "";
  const v = row[i];
  if (v == null) return "";
  if (typeof v === "object" && v && "text" in v) return String((v as { text: string }).text ?? "").trim();
  if (typeof v === "object" && v && "result" in v) return String((v as { result: unknown }).result ?? "").trim();
  return String(v).trim();
}

/** Pull a catalog key out of a cell (raw key or /api/catalog/img?k=…). */
function extractCatalogKey(ref: string): string | null {
  const t = ref.trim();
  if (!t) return null;
  // isCatalogKey is typed as `k is string` — avoid `if (isCatalogKey(t))` which narrows string → never.
  if (isCatalogKey(t as unknown)) return t;
  try {
    const u = new URL(t, "http://local.invalid");
    const k = u.searchParams.get("k");
    if (k && isCatalogKey(k as unknown)) return k;
  } catch { /* ignore */ }
  const m = t.match(/(?:catalog)\/(VISHNU\d{5,10}\/[a-z]+\/[\w.-]+)/i);
  if (m) {
    const key = `catalog/${m[1]}`;
    return isCatalogKey(key as unknown) ? key : null;
  }
  return null;
}

type IngestStats = { downloaded: number; failed: number; reused: number };

async function fetchRemoteBytes(url: string): Promise<Buffer | null> {
  try {
    const res = await fetch(url, {
      headers: { "User-Agent": "VishnuitProductImport/1.0" },
      signal: AbortSignal.timeout(45_000),
      redirect: "follow",
    });
    if (!res.ok) return null;
    const buf = Buffer.from(await res.arrayBuffer());
    return buf.length > 500 ? buf : null;
  } catch {
    return null;
  }
}

async function saveImageBytes(
  store: Store,
  bin: Buffer,
  kind: "product" | "banner",
  maxEdge: number,
): Promise<string | null> {
  if (!s3Configured()) return null;
  try {
    const { data: out, info } = await sharp(bin)
      .rotate()
      .resize({ width: maxEdge, height: maxEdge, fit: "inside", withoutEnlargement: true })
      .webp({ quality: 82 })
      .toBuffer({ resolveWithObject: true });
    const full = await storageProblem(store, out.length);
    if (full) return null;
    const key = await putObject(catalogKey(store.code, kind), out, "image/webp");
    await exec(
      "INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes, width, height) VALUES (?,?,?,?,?,?)",
      [store.id, key, kind, out.length, info.width ?? null, info.height ?? null],
    ).catch(() => {});
    return key;
  } catch {
    return null;
  }
}

/**
 * Woo-style: keep this store's keys; otherwise download http(s) / copy other catalog keys into this store.
 * Dedupes within one import via `cache`.
 */
async function ingestImageRef(
  store: Store,
  ref: string,
  kind: "product" | "banner",
  maxEdge: number,
  cache: Map<string, string | null>,
  stats: IngestStats,
): Promise<string | null> {
  const raw = ref.trim();
  if (!raw) return null;
  if (cache.has(raw)) {
    const hit = cache.get(raw) ?? null;
    if (hit) stats.reused++;
    return hit;
  }

  const embedded = extractCatalogKey(raw);
  if (embedded && isCatalogKey(embedded, store.code, kind === "banner" ? "[a-z]+" : kind)) {
    cache.set(raw, embedded);
    stats.reused++;
    return embedded;
  }

  // Same S3 bucket, another store's key → copy bytes (no public download needed).
  if (embedded && isCatalogKey(embedded) && s3Configured()) {
    const bin = await getObjectBytes(embedded);
    if (bin) {
      const key = await saveImageBytes(store, bin, kind, maxEdge);
      cache.set(raw, key);
      if (key) stats.downloaded++;
      else stats.failed++;
      return key;
    }
  }

  let url = raw;
  if (!/^https?:\/\//i.test(url)) {
    // Relative img proxy on this host.
    if (url.startsWith("/api/catalog/img")) url = `${siteUrl()}${url}`;
    else {
      cache.set(raw, null);
      stats.failed++;
      return null;
    }
  }

  const bin = await fetchRemoteBytes(url);
  if (!bin) {
    cache.set(raw, null);
    stats.failed++;
    return null;
  }
  const key = await saveImageBytes(store, bin, kind, maxEdge);
  cache.set(raw, key);
  if (key) stats.downloaded++;
  else stats.failed++;
  return key;
}

async function ingestImageList(
  store: Store,
  raw: string,
  kind: "product" | "banner",
  maxEdge: number,
  limit: number,
  cache: Map<string, string | null>,
  stats: IngestStats,
): Promise<string[]> {
  const parts = raw.split(/[|,]/).map((s) => s.trim()).filter(Boolean).slice(0, limit);
  const out: string[] = [];
  for (const p of parts) {
    const key = await ingestImageRef(store, p, kind, maxEdge, cache, stats);
    if (key) out.push(key);
  }
  return out;
}

type XOpt = { name: string; values: string[]; swatches?: Record<string, string> };
type XVar = { key: string; price: number | null; stock: number | null; sku?: string | null };

/** Cartesian variant keys — same shape as the product editor (`Size:S / Color:Red`). */
function cartesianKeys(options: XOpt[]): string[] {
  const lists = options.filter((o) => o.name && o.values.length);
  if (!lists.length) return [];
  return lists.reduce<string[]>((acc, o) => {
    if (!acc.length) return o.values.map((v) => `${o.name}:${v}`);
    return acc.flatMap((a) => o.values.map((v) => `${a} / ${o.name}:${v}`));
  }, []);
}

/** Build variants from options; fill customer price + stock from the parent row when Meta:variants is empty. */
function generateVariants(options: XOpt[], price: number, stock: number | null): XVar[] {
  return cartesianKeys(options).slice(0, 200).map((key) => ({
    key,
    price: price > 0 ? price : null,
    stock,
    sku: null,
  }));
}

function parseAttrPairs(getCell: (i: number | null) => string, cols: { a1n: number | null; a1v: number | null; a2n: number | null; a2v: number | null; a3n: number | null; a3v: number | null }): XOpt[] {
  const options: XOpt[] = [];
  for (const [nI, vI] of [[cols.a1n, cols.a1v], [cols.a2n, cols.a2v], [cols.a3n, cols.a3v]] as const) {
    const n = getCell(nI).slice(0, 30);
    const values = getCell(vI).split(",").map((x) => x.trim()).filter(Boolean).slice(0, 30);
    if (n && values.length) options.push({ name: n, values });
  }
  return withColourSwatches(options);
}

/** Import products from an .xlsx buffer. Remote image URLs are downloaded into this store (Woo-style). */
export async function importProductsXlsx(store: Store, buf: Buffer) {
  const { ensureGstClassColumn } = await import("./ensure-gst-class");
  await ensureGstClassColumn();

  const wb = new ExcelJS.Workbook();
  // exceljs typings lag Node 24 Buffer; runtime accepts ArrayBuffer views.
  await wb.xlsx.load(buf as unknown as ExcelJS.Buffer);
  const ws = wb.worksheets[0];
  if (!ws) {
    return { created: 0, updated: 0, skipped: 0, errors: ["Sheet is empty."], skips: [] as string[], imagesDownloaded: 0, imagesFailed: 0, imagesReused: 0 };
  }

  const headerRow = ws.getRow(1);
  const headers: string[] = [];
  headerRow.eachCell({ includeEmpty: true }, (c, col) => { headers[col - 1] = String(c.value ?? "").trim().toLowerCase(); });
  const col = {
    id: idx(headers, ["id"]),
    type: idx(headers, ["type"]),
    sku: idx(headers, ["sku"]),
    name: idx(headers, ["name"]),
    published: idx(headers, ["published"]),
    featured: idx(headers, ["is featured?", "featured"]),
    categories: idx(headers, ["categories"]),
    description: idx(headers, ["description"]),
    price: idx(headers, ["regular price", "price"]),
    sale: idx(headers, ["sale price", "compare price", "compare_price"]),
    stock: idx(headers, ["stock"]),
    low: idx(headers, ["low stock", "low_stock"]),
    images: idx(headers, ["images"]),
    video: idx(headers, ["video"]),
    gst: idx(headers, ["gst rate", "gst_rate"]),
    gst_class: idx(headers, ["gst class", "gst_class"]),
    hsn: idx(headers, ["hsn"]),
    weight: idx(headers, ["weight (kg)", "weight"]),
    length: idx(headers, ["length (cm)", "length"]),
    width: idx(headers, ["width (cm)", "width"]),
    height: idx(headers, ["height (cm)", "height"]),
    external: idx(headers, ["external url", "affiliate url", "affiliate_url"]),
    size_chart: idx(headers, ["size chart", "size_chart"]),
    slug: idx(headers, ["slug"]),
    a1n: idx(headers, ["attribute 1 name"]), a1v: idx(headers, ["attribute 1 value(s)", "attribute 1 values"]),
    a2n: idx(headers, ["attribute 2 name"]), a2v: idx(headers, ["attribute 2 value(s)", "attribute 2 values"]),
    a3n: idx(headers, ["attribute 3 name"]), a3v: idx(headers, ["attribute 3 value(s)", "attribute 3 values"]),
    variants: idx(headers, ["meta: variants", "variants"]),
    related: idx(headers, ["meta: related", "related"]),
    status: idx(headers, ["meta: status", "status"]),
    digital_files: idx(headers, ["meta: digital_files", "digital_files", "downloadable files"]),
    parent: idx(headers, ["parent", "parent sku", "parent_id"]),
  };
  if (col.name == null) {
    return { created: 0, updated: 0, skipped: 0, errors: ["Missing Name column."], skips: [] as string[], imagesDownloaded: 0, imagesFailed: 0, imagesReused: 0 };
  }

  const cats = await query<{ id: number; name: string; parent_id: number | null }>(
    "SELECT id, name, parent_id FROM store_categories WHERE store_id=?",
    [store.id],
  );
  /** Cache: `${parentId ?? 0}:${lowerName}` → id */
  const catCache = new Map<string, number>();
  for (const c of cats) {
    const pid = c.parent_id == null ? 0 : Number(c.parent_id);
    catCache.set(`${pid}:${c.name.toLowerCase()}`, c.id);
  }
  const { plans } = await getCatalogConfig();
  const limit = productLimit(store, plans);
  let count = Number((await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_products WHERE store_id=?", [store.id]))?.n ?? 0);

  let created = 0, updated = 0, skipped = 0;
  const errors: string[] = [];
  const skips: string[] = [];
  const imgCache = new Map<string, string | null>();
  const imgStats: IngestStats = { downloaded: 0, failed: 0, reused: 0 };
  /** Woo-style variation rows applied after parents exist. */
  type PendingVar = { row: number; parentRef: string; options: XOpt[]; price: number | null; stock: number | null; sku: string | null };
  const pendingVars: PendingVar[] = [];
  const bySku = new Map<string, number>();
  const byId = new Map<number, number>();

  for (let r = 2; r <= ws.rowCount; r++) {
    const row = ws.getRow(r);
    const vals: ExcelJS.CellValue[] = [];
    row.eachCell({ includeEmpty: true }, (c, colN) => { vals[colN - 1] = c.value as ExcelJS.CellValue; });
    const cell = (i: number | null) => get(vals, i);
    const typeRaw = cell(col.type).toLowerCase() || "simple";
    const name = cell(col.name).slice(0, 160);

    // Woo child rows: Type=variation + Parent — attach price/stock/attrs onto the parent product.
    if (typeRaw === "variation") {
      const parentRef = cell(col.parent) || "";
      if (!parentRef) {
        skipped++;
        skips.push(`Row ${r}: variation needs Parent (ID or SKU).`);
        continue;
      }
      let vPrice = Number(cell(col.price));
      const saleRaw = cell(col.sale);
      let vCompare = saleRaw ? Number(saleRaw) : null;
      if (vCompare != null && vCompare > 0 && vPrice > 0 && vCompare < vPrice) {
        const tmp = vPrice; vPrice = vCompare; vCompare = tmp;
      }
      const stockRaw = cell(col.stock);
      pendingVars.push({
        row: r,
        parentRef,
        options: parseAttrPairs(cell, col),
        price: vPrice > 0 ? vPrice : null,
        stock: stockRaw === "" ? null : Math.min(1_000_000, Math.max(0, Math.floor(Number(stockRaw) || 0))),
        sku: cell(col.sku).slice(0, 60) || null,
      });
      continue;
    }

    if (!name) {
      skipped++;
      skips.push(`Row ${r}: empty Name.`);
      continue;
    }
    try {
      let type = typeRaw;
      if (type === "external" || type === "affiliate") type = "affiliate";
      else if (type === "variable") type = "variable";
      else if (type === "digital" || type === "downloadable" || type === "virtual") type = "digital";
      else type = "simple";

      let price = Number(cell(col.price));
      const saleRaw = cell(col.sale);
      let compare = saleRaw ? Number(saleRaw) : null;
      // Woo: sale < regular; our compare_price is MRP (higher). Round-trip Ashwa/VN export puts MRP in Sale column.
      if (compare != null && compare > 0 && price > 0 && compare < price) {
        const tmp = price; price = compare; compare = tmp;
      }
      if (!(price > 0)) { skipped++; skips.push(`Row ${r}: invalid price.`); continue; }
      const compareOut = compare != null && compare > price ? compare : null;
      const sku = cell(col.sku).slice(0, 60) || null;
      const slugIn = cell(col.slug);
      let slug = slugify(slugIn || name);
      const statusRaw = cell(col.status) || (cell(col.published) === "0" || cell(col.published).toLowerCase() === "no" ? "draft" : "active");
      const status = statusRaw === "draft" || statusRaw === "archived" ? statusRaw : "active";
      const featured = ["1", "yes", "true"].includes(cell(col.featured).toLowerCase()) ? 1 : 0;
      // Woo: "Men > T-Shirts, Women > Kurtis" — create parents + subs, assign first leaf.
      const catPaths = cell(col.categories)
        .split(/[|,]/)
        .map((s) => s.trim())
        .filter(Boolean);
      let category_id: number | null = null;
      for (const path of catPaths) {
        const id = await ensureCategoryPath(store.id, path, catCache);
        if (id != null && category_id == null) category_id = id;
      }

      const images = await ingestImageList(store, cell(col.images), "product", PRODUCT_IMG_MAX, 10, imgCache, imgStats);
      const videoRaw = cell(col.video);
      const videoKey = extractCatalogKey(videoRaw);
      const video = videoKey && isCatalogKey(videoKey, store.code, "video") ? videoKey : null;
      const sizeRaw = cell(col.size_chart);
      const size_chart = sizeRaw
        ? await ingestImageRef(store, sizeRaw, "banner", SIZE_CHART_MAX, imgCache, imgStats)
        : null;
      const digital_files = normalizeDigitalFiles(cell(col.digital_files), store.code);

      const options = parseAttrPairs(cell, col);
      let product_type = type as "simple" | "variable" | "affiliate" | "digital";
      // Attributes present → keep as variable (do not wipe Size/Colour like before).
      if (options.length && product_type !== "affiliate" && product_type !== "digital") product_type = "variable";
      if (product_type === "variable" && !options.length) product_type = "simple";
      if (product_type !== "variable") options.length = 0;

      let variants: XVar[] = [];
      const varRaw = cell(col.variants);
      if (product_type === "variable" && varRaw) {
        try {
          const parsed = JSON.parse(varRaw) as XVar[];
          if (Array.isArray(parsed)) {
            variants = parsed
              .filter((v) => v && typeof v.key === "string")
              .map((v) => ({
                key: String(v.key).slice(0, 200),
                price: v.price == null || v.price === ("" as unknown) ? null : Number(v.price),
                stock: v.stock == null || v.stock === ("" as unknown) ? null : Number(v.stock),
                sku: v.sku ? String(v.sku).slice(0, 60) : null,
              }))
              .slice(0, 200);
          }
        } catch { /* ignore */ }
      }
      const stockRaw = cell(col.stock);
      const rowStock = stockRaw === "" ? null : Math.min(1_000_000, Math.max(0, Math.floor(Number(stockRaw) || 0)));
      // Auto-build every Size×Colour combo with the row's customer price when Meta:variants is blank.
      if (product_type === "variable" && options.length && !variants.length) {
        variants = generateVariants(options, price, rowStock);
      } else if (product_type === "variable" && variants.length) {
        variants = variants.map((v) => ({
          ...v,
          price: v.price != null && Number.isFinite(v.price) && v.price > 0 ? v.price : price,
        }));
      }

      const stock = product_type === "variable" || product_type === "affiliate" || product_type === "digital"
        ? null
        : rowStock;
      const lowRaw = cell(col.low);
      const low_stock = product_type === "affiliate" || lowRaw === "" ? null : Math.min(9999, Math.max(0, Math.floor(Number(lowRaw) || 0)));
      const gstClass = cell(col.gst_class).replace(/[^\w-]/g, "").slice(0, 40) || null;
      const gstIn = cell(col.gst);
      const gst_rate = gstClass ? null : (gstIn === "" ? null : Number(gstIn));
      if (gst_rate != null && ![0, 3, 5, 12, 18, 28].includes(gst_rate)) {
        skipped++; skips.push(`Row ${r}: bad GST rate.`); continue;
      }
      const hsn = cell(col.hsn).replace(/\D/g, "").slice(0, 12) || null;
      const dim = (s: string, max: number) => { if (!s) return null; const n = Math.round(Number(s) * 1000) / 1000; return Number.isFinite(n) && n > 0 && n <= max ? n : null; };
      const box = { w: dim(cell(col.weight), 100), l: dim(cell(col.length), 300), b: dim(cell(col.width), 300), h: dim(cell(col.height), 300) };
      const ship_box = product_type === "affiliate" || product_type === "digital" || !Object.values(box).some((v) => v != null) ? null : box;
      const affiliate_url = product_type === "affiliate" ? (() => {
        const u = cell(col.external).slice(0, 500);
        return /^https?:\/\//i.test(u) ? u : null;
      })() : null;
      if (product_type === "affiliate" && !affiliate_url) { skipped++; skips.push(`Row ${r}: affiliate needs External URL.`); continue; }

      const related = cell(col.related).split(/[|,]/).map(Number).filter((n) => Number.isInteger(n) && n > 0).slice(0, 12);
      const description = cell(col.description).slice(0, 10000) || null;
      const idRaw = Number(cell(col.id));
      const existing = idRaw > 0
        ? await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND id=?", [store.id, idRaw])
        : sku
          ? await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND sku=? LIMIT 1", [store.id, sku])
          : null;

      let savedId: number | null = null;
      if (existing) {
        await exec(
          "UPDATE store_products SET category_id=?, name=?, description=?, price=?, compare_price=?, gst_rate=?, gst_class=?, hsn=?, ship_box=?, sku=?, stock=?, low_stock=?, images=?, video=?, options=?, variants=?, related=?, status=?, featured=?, product_type=?, affiliate_url=?, size_chart=?, digital_files=? WHERE id=? AND store_id=?",
          [category_id, name, description, price, compareOut, gst_rate, gstClass, hsn, ship_box ? JSON.stringify(ship_box) : null, sku, stock, low_stock, JSON.stringify(images), video, JSON.stringify(options), JSON.stringify(variants), JSON.stringify(related), status, featured, product_type, affiliate_url, size_chart, digital_files.length ? JSON.stringify(digital_files) : null, existing.id, store.id],
        );
        await mergeIntoLibrary(store.id, options).catch(() => {});
        updated++;
        savedId = existing.id;
      } else {
        if (count >= limit) { skipped++; skips.push(`Row ${r}: plan product limit reached.`); continue; }
        if (await queryOne("SELECT id FROM store_products WHERE store_id=? AND slug=?", [store.id, slug])) {
          slug = `${slug}-${Date.now().toString(36).slice(-5)}`;
        }
        const ins = await exec(
          "INSERT INTO store_products (store_id, category_id, name, slug, description, price, compare_price, gst_rate, gst_class, hsn, ship_box, sku, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
          [store.id, category_id, name, slug, description, price, compareOut, gst_rate, gstClass, hsn, ship_box ? JSON.stringify(ship_box) : null, sku, stock, low_stock, JSON.stringify(images), video, JSON.stringify(options), JSON.stringify(variants), JSON.stringify(related), status, featured, product_type, affiliate_url, size_chart, digital_files.length ? JSON.stringify(digital_files) : null],
        );
        await mergeIntoLibrary(store.id, options).catch(() => {});
        created++;
        count++;
        savedId = Number(ins.insertId);
      }
      if (savedId) {
        byId.set(savedId, savedId);
        if (idRaw > 0) byId.set(idRaw, savedId);
        if (sku) bySku.set(sku.toLowerCase(), savedId);
      }
    } catch (e) {
      errors.push(`Row ${r}: ${(e as Error).message}`);
    }
  }

  // Attach Woo variation rows onto parents (attributes + customer price + stock + SKU).
  for (const pv of pendingVars) {
    try {
      const ref = pv.parentRef.trim();
      let parentId = byId.get(Number(ref)) ?? (Number(ref) > 0
        ? (await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND id=?", [store.id, Number(ref)]))?.id
        : undefined);
      if (!parentId) parentId = bySku.get(ref.toLowerCase())
        ?? (await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND sku=? LIMIT 1", [store.id, ref]))?.id;
      if (!parentId) {
        skipped++;
        skips.push(`Row ${pv.row}: parent "${ref}" not found.`);
        continue;
      }
      const parent = await queryOne<{ id: number; options: unknown; variants: unknown; price: number; product_type: string }>(
        "SELECT id, options, variants, price, product_type FROM store_products WHERE store_id=? AND id=?",
        [store.id, parentId],
      );
      if (!parent) {
        skipped++;
        skips.push(`Row ${pv.row}: parent "${ref}" not found.`);
        continue;
      }
      const options: XOpt[] = (() => {
        try {
          const raw = typeof parent.options === "string" ? JSON.parse(parent.options) : parent.options;
          return Array.isArray(raw) ? raw.filter((o) => o?.name && Array.isArray(o.values)) : [];
        } catch { return []; }
      })();
      for (const o of pv.options) {
        let hit = options.find((x) => x.name.toLowerCase() === o.name.toLowerCase());
        if (!hit) {
          hit = { name: o.name, values: [] };
          options.push(hit);
        }
        for (const v of o.values) {
          if (!hit.values.some((x) => x.toLowerCase() === v.toLowerCase())) hit.values.push(v);
        }
      }
      const keyParts = (pv.options.length ? pv.options : options).map((o) => {
        const vals = pv.options.find((x) => x.name.toLowerCase() === o.name.toLowerCase())?.values ?? [];
        const v = vals[0] ?? o.values[0];
        return v ? `${o.name}:${v}` : null;
      }).filter(Boolean) as string[];
      if (!keyParts.length) {
        skipped++;
        skips.push(`Row ${pv.row}: variation missing attribute values.`);
        continue;
      }
      const key = keyParts.join(" / ");
      let variants: XVar[] = (() => {
        try {
          const raw = typeof parent.variants === "string" ? JSON.parse(parent.variants) : parent.variants;
          return Array.isArray(raw) ? raw.filter((v) => v && typeof v.key === "string") : [];
        } catch { return []; }
      })();
      const next: XVar = {
        key,
        price: pv.price != null && pv.price > 0 ? pv.price : (Number(parent.price) > 0 ? Number(parent.price) : null),
        stock: pv.stock,
        sku: pv.sku,
      };
      const ix = variants.findIndex((v) => v.key === key);
      if (ix >= 0) variants[ix] = { ...variants[ix]!, ...next };
      else variants.push(next);
      variants = variants.slice(0, 200);
      await exec(
        "UPDATE store_products SET product_type='variable', options=?, variants=?, stock=NULL WHERE id=? AND store_id=?",
        [JSON.stringify(options), JSON.stringify(variants), parentId, store.id],
      );
      await mergeIntoLibrary(store.id, options).catch(() => {});
      updated++;
    } catch (e) {
      errors.push(`Row ${pv.row}: ${(e as Error).message}`);
    }
  }

  return {
    created,
    updated,
    skipped,
    errors,
    skips,
    imagesDownloaded: imgStats.downloaded,
    imagesFailed: imgStats.failed,
    imagesReused: imgStats.reused,
  };
}
