import "server-only";
import ExcelJS from "exceljs";
import { exec, query, queryOne } from "./db";
import { getCatalogConfig, hydrateProduct, productLimit, slugify, type Store } from "./catalog";
import { isCatalogKey } from "./s3";
import { mergeIntoLibrary } from "./attributes";
import { normalizeDigitalFiles } from "./digital";

/** Spreadsheet headers (Woo-compatible first column names). Images/video/size chart = S3 catalog keys. */
const HEADERS = [
  "ID", "Type", "SKU", "Name", "Published", "Is featured?", "Categories", "Description",
  "Regular price", "Sale price", "Stock", "Low stock", "Images", "Video", "GST rate", "HSN",
  "Weight (kg)", "Length (cm)", "Width (cm)", "Height (cm)", "External URL", "Size chart", "Slug",
  "Attribute 1 name", "Attribute 1 value(s)", "Attribute 2 name", "Attribute 2 value(s)",
  "Attribute 3 name", "Attribute 3 value(s)", "Meta: variants", "Meta: related", "Meta: status",
  "Meta: digital_files",
] as const;

function cell(v: unknown) {
  if (v == null) return "";
  if (typeof v === "number") return v;
  return String(v);
}

/** Build an .xlsx buffer for this store's products. Image columns store S3 keys (not local paths). */
export async function exportProductsXlsx(store: Pick<Store, "id" | "code" | "handle">) {
  const products = (await query<Record<string, unknown>>("SELECT * FROM store_products WHERE store_id=? ORDER BY id DESC", [store.id])).map(hydrateProduct);
  const cats = await query<{ id: number; name: string }>("SELECT id, name FROM store_categories WHERE store_id=?", [store.id]);
  const catName = Object.fromEntries(cats.map((c) => [c.id, c.name]));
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
      p.category_id ? (catName[p.category_id] ?? "") : "",
      p.description ?? "",
      p.price,
      p.compare_price ?? "",
      p.stock ?? "",
      p.low_stock ?? "",
      p.images.join(" | "),
      p.video ?? "",
      p.gst_rate ?? "",
      p.hsn ?? "",
      p.ship_box?.w ?? "",
      p.ship_box?.l ?? "",
      p.ship_box?.b ?? "",
      p.ship_box?.h ?? "",
      p.affiliate_url ?? "",
      p.size_chart ?? "",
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

function parseKeys(raw: string, storeCode: string, kind: string) {
  return raw.split(/[|,]/).map((s) => s.trim()).filter(Boolean)
    .map((s) => {
      // Accept full img proxy URLs that embed the key, else treat as key.
      const m = s.match(/(?:catalog|media)\/(VISHNU\d{5,10}\/[a-z]+\/[\w.-]+)/i);
      if (m) return `catalog/${m[1]}`.replace(/^catalog\//, s.includes("catalog/") ? "catalog/" : "");
      return s;
    })
    .filter((k) => isCatalogKey(k, storeCode, kind));
}

/** Import products from an .xlsx buffer. Images must already be S3 catalog keys for this store. */
export async function importProductsXlsx(store: Store, buf: Buffer) {
  const wb = new ExcelJS.Workbook();
  // exceljs typings lag Node 24 Buffer; runtime accepts ArrayBuffer views.
  await wb.xlsx.load(buf as unknown as ExcelJS.Buffer);
  const ws = wb.worksheets[0];
  if (!ws) return { created: 0, updated: 0, skipped: 0, errors: ["Sheet is empty."], skips: [] as string[] };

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
  };
  if (col.name == null) return { created: 0, updated: 0, skipped: 0, errors: ["Missing Name column."], skips: [] as string[] };

  const cats = await query<{ id: number; name: string }>("SELECT id, name FROM store_categories WHERE store_id=?", [store.id]);
  const catByName = new Map(cats.map((c) => [c.name.toLowerCase(), c.id]));
  const { plans } = await getCatalogConfig();
  const limit = productLimit(store, plans);
  let count = Number((await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_products WHERE store_id=?", [store.id]))?.n ?? 0);

  let created = 0, updated = 0, skipped = 0;
  const errors: string[] = [];
  const skips: string[] = [];

  for (let r = 2; r <= ws.rowCount; r++) {
    const row = ws.getRow(r);
    const vals: ExcelJS.CellValue[] = [];
    row.eachCell({ includeEmpty: true }, (c, colN) => { vals[colN - 1] = c.value as ExcelJS.CellValue; });
    const name = get(vals, col.name).slice(0, 160);
    if (!name) {
      skipped++;
      skips.push(`Row ${r}: empty Name.`);
      continue;
    }
    try {
      let type = get(vals, col.type).toLowerCase() || "simple";
      if (type === "external" || type === "affiliate") type = "affiliate";
      else if (type === "variable" || type === "variation") type = "variable";
      else if (type === "digital" || type === "downloadable" || type === "virtual") type = "digital";
      else type = "simple";

      const price = Number(get(vals, col.price));
      if (!(price > 0)) { skipped++; skips.push(`Row ${r}: invalid price.`); continue; }
      const saleRaw = get(vals, col.sale);
      const compare = saleRaw ? Number(saleRaw) : null;
      const sku = get(vals, col.sku).slice(0, 60) || null;
      const slugIn = get(vals, col.slug);
      let slug = slugify(slugIn || name);
      const statusRaw = get(vals, col.status) || (get(vals, col.published) === "0" || get(vals, col.published).toLowerCase() === "no" ? "draft" : "active");
      const status = statusRaw === "draft" || statusRaw === "archived" ? statusRaw : "active";
      const featured = ["1", "yes", "true"].includes(get(vals, col.featured).toLowerCase()) ? 1 : 0;
      const catLabel = get(vals, col.categories).split(/[|,>/]/)[0]?.trim() ?? "";
      let category_id: number | null = catLabel ? (catByName.get(catLabel.toLowerCase()) ?? null) : null;
      if (catLabel && !category_id) {
        const slugC = slugify(catLabel);
        const ins = await exec("INSERT INTO store_categories (store_id, name, slug, parent_id, sort) VALUES (?,?,?,?,?)", [store.id, catLabel.slice(0, 80), slugC, null, 0]);
        category_id = Number(ins.insertId);
        catByName.set(catLabel.toLowerCase(), category_id);
      }

      const images = parseKeys(get(vals, col.images), store.code, "product").slice(0, 10);
      // Prefer exact keys; also accept legacy "catalog/…" already validated by isCatalogKey
      const videoRaw = get(vals, col.video);
      const video = videoRaw && isCatalogKey(videoRaw, store.code, "video") ? videoRaw : (parseKeys(videoRaw, store.code, "video")[0] ?? null);
      const sizeRaw = get(vals, col.size_chart);
      const size_chart = sizeRaw && isCatalogKey(sizeRaw, store.code) ? sizeRaw : null;
      const digital_files = normalizeDigitalFiles(get(vals, col.digital_files), store.code);

      const options: { name: string; values: string[] }[] = [];
      for (const [nI, vI] of [[col.a1n, col.a1v], [col.a2n, col.a2v], [col.a3n, col.a3v]] as const) {
        const n = get(vals, nI).slice(0, 30);
        const values = get(vals, vI).split(",").map((x) => x.trim()).filter(Boolean).slice(0, 30);
        if (n && values.length) options.push({ name: n, values });
      }
      let product_type = type as "simple" | "variable" | "affiliate" | "digital";
      if (product_type === "variable" && !options.length) product_type = "simple";
      if (product_type !== "variable") options.length = 0;

      let variants: { key: string; price: number | null; stock: number | null; sku?: string | null }[] = [];
      const varRaw = get(vals, col.variants);
      if (product_type === "variable" && varRaw) {
        try {
          const parsed = JSON.parse(varRaw) as typeof variants;
          if (Array.isArray(parsed)) variants = parsed.filter((v) => v && typeof v.key === "string").slice(0, 200);
        } catch { /* ignore */ }
      }

      const stockRaw = get(vals, col.stock);
      const stock = product_type === "variable" || product_type === "affiliate" || product_type === "digital" || stockRaw === ""
        ? null
        : Math.min(1_000_000, Math.max(0, Math.floor(Number(stockRaw) || 0)));
      const lowRaw = get(vals, col.low);
      const low_stock = product_type === "affiliate" || lowRaw === "" ? null : Math.min(9999, Math.max(0, Math.floor(Number(lowRaw) || 0)));
      const gstIn = get(vals, col.gst);
      const gst_rate = gstIn === "" ? null : Number(gstIn);
      if (gst_rate != null && ![0, 3, 5, 12, 18, 28].includes(gst_rate)) {
        skipped++; skips.push(`Row ${r}: bad GST rate.`); continue;
      }
      const hsn = get(vals, col.hsn).replace(/\D/g, "").slice(0, 12) || null;
      const dim = (s: string, max: number) => { if (!s) return null; const n = Math.round(Number(s) * 1000) / 1000; return Number.isFinite(n) && n > 0 && n <= max ? n : null; };
      const box = { w: dim(get(vals, col.weight), 100), l: dim(get(vals, col.length), 300), b: dim(get(vals, col.width), 300), h: dim(get(vals, col.height), 300) };
      const ship_box = product_type === "affiliate" || product_type === "digital" || !Object.values(box).some((v) => v != null) ? null : box;
      const affiliate_url = product_type === "affiliate" ? (() => {
        const u = get(vals, col.external).slice(0, 500);
        return /^https?:\/\//i.test(u) ? u : null;
      })() : null;
      if (product_type === "affiliate" && !affiliate_url) { skipped++; skips.push(`Row ${r}: affiliate needs External URL.`); continue; }

      const related = get(vals, col.related).split(/[|,]/).map(Number).filter((n) => Number.isInteger(n) && n > 0).slice(0, 12);
      const description = get(vals, col.description).slice(0, 10000) || null;
      const idRaw = Number(get(vals, col.id));
      const existing = idRaw > 0
        ? await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND id=?", [store.id, idRaw])
        : sku
          ? await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND sku=? LIMIT 1", [store.id, sku])
          : null;

      if (existing) {
        await exec(
          "UPDATE store_products SET category_id=?, name=?, description=?, price=?, compare_price=?, gst_rate=?, hsn=?, ship_box=?, sku=?, stock=?, low_stock=?, images=?, video=?, options=?, variants=?, related=?, status=?, featured=?, product_type=?, affiliate_url=?, size_chart=?, digital_files=? WHERE id=? AND store_id=?",
          [category_id, name, description, price, compare && compare > price ? compare : null, gst_rate, hsn, ship_box ? JSON.stringify(ship_box) : null, sku, stock, low_stock, JSON.stringify(images), video, JSON.stringify(options), JSON.stringify(variants), JSON.stringify(related), status, featured, product_type, affiliate_url, size_chart, digital_files.length ? JSON.stringify(digital_files) : null, existing.id, store.id],
        );
        await mergeIntoLibrary(store.id, options).catch(() => {});
        updated++;
      } else {
        if (count >= limit) { skipped++; skips.push(`Row ${r}: plan product limit reached.`); continue; }
        if (await queryOne("SELECT id FROM store_products WHERE store_id=? AND slug=?", [store.id, slug])) {
          slug = `${slug}-${Date.now().toString(36).slice(-5)}`;
        }
        await exec(
          "INSERT INTO store_products (store_id, category_id, name, slug, description, price, compare_price, gst_rate, hsn, ship_box, sku, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
          [store.id, category_id, name, slug, description, price, compare && compare > price ? compare : null, gst_rate, hsn, ship_box ? JSON.stringify(ship_box) : null, sku, stock, low_stock, JSON.stringify(images), video, JSON.stringify(options), JSON.stringify(variants), JSON.stringify(related), status, featured, product_type, affiliate_url, size_chart, digital_files.length ? JSON.stringify(digital_files) : null],
        );
        await mergeIntoLibrary(store.id, options).catch(() => {});
        created++;
        count++;
      }
    } catch (e) {
      errors.push(`Row ${r}: ${(e as Error).message}`);
    }
  }

  return { created, updated, skipped, errors, skips };
}
