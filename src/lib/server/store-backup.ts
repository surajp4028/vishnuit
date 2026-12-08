import "server-only";
import JSZip from "jszip";
import { CATALOG_DIR, getObjectBytes, isCatalogKey, listKeys, putObject, s3Configured, signedUrl } from "./s3";
import { exec, query, queryOne } from "./db";
import type { Store } from "./catalog";
import { exportProductsXlsx } from "./products-xlsx";

export const BACKUP_FORMAT = "vishnuit-store-backup";
export const BACKUP_VERSION = 1;
const KEEP = 12;
const MAX_MEDIA_FILES = 400;
const MAX_MEDIA_BYTES = 200 * 1024 * 1024; // 200 MB of media into the zip

export const backupPrefix = (code: string) => `${CATALOG_DIR}/${code}/backups/`;
export const backupKey = (code: string, file: string) => `${backupPrefix(code)}${file}`;

const safeName = (name: string) => (/^store-\d{8}-\d{6}\.zip$/.test(basename(name)) ? basename(name) : null);
const basename = (n: string) => n.replace(/^.*[/\\]/, "").replace(/\0/g, "");

function stamp() {
  const d = new Date();
  const p = (n: number) => String(n).padStart(2, "0");
  // Asia/Kolkata wall clock for the filename (seller-facing)
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: "Asia/Kolkata", year: "numeric", month: "2-digit", day: "2-digit",
    hour: "2-digit", minute: "2-digit", second: "2-digit", hour12: false,
  }).formatToParts(d);
  const g = (t: string) => parts.find((x) => x.type === t)?.value ?? p(0);
  return `${g("year")}${g("month")}${g("day")}-${g("hour")}${g("minute")}${g("second")}`;
}

/** List store backup zips already on S3. */
export async function listStoreBackups(store: Pick<Store, "code">) {
  if (!s3Configured()) return [];
  const keys = await listKeys(backupPrefix(store.code), 50);
  return keys
    .map((k) => {
      const file = safeName(k.key);
      if (!file) return null;
      return { file, key: k.key, bytes: k.size, mtime: k.modified?.toISOString() ?? null };
    })
    .filter(Boolean)
    .sort((a, b) => String(b!.file).localeCompare(String(a!.file))) as { file: string; key: string; bytes: number; mtime: string | null }[];
}

async function pruneOld(store: Pick<Store, "code">) {
  const list = await listStoreBackups(store);
  const { deleteObject } = await import("./s3");
  for (const old of list.slice(KEEP)) await deleteObject(old.key);
}

/** Build a ZIP: DB snapshot (JSON) + products.xlsx + media blobs from S3 when possible. */
export async function createStoreBackup(store: Store) {
  if (!s3Configured()) throw new Error("S3 is not configured.");
  const zip = new JSZip();
  const categories = await query("SELECT * FROM store_categories WHERE store_id=? ORDER BY sort, id", [store.id]);
  const products = await query("SELECT * FROM store_products WHERE store_id=? ORDER BY id", [store.id]);
  const coupons = await query("SELECT * FROM store_coupons WHERE store_id=? ORDER BY id", [store.id]).catch(() => []);
  const media = await query<{ s3_key: string; kind: string; bytes: number | null; width: number | null; height: number | null }>(
    "SELECT s3_key, kind, bytes, width, height FROM store_media WHERE store_id=? ORDER BY id",
    [store.id],
  );

  const storeRow = await queryOne<Record<string, unknown>>("SELECT id, code, handle, name, contact, tax, storefront, pages, payments, logo_key, banner_key, size_chart_key, plan, attributes FROM stores WHERE id=?", [store.id]);
  const attributes = storeRow?.attributes ?? [];
  // Never dump Razorpay secret ciphertext into an exportable ZIP the seller might share.
  if (storeRow?.payments) {
    const pay = typeof storeRow.payments === "string" ? JSON.parse(storeRow.payments as string) : storeRow.payments;
    if (pay && typeof pay === "object" && (pay as { razorpay?: { secret_enc?: string } }).razorpay) {
      const rz = { ...(pay as { razorpay: Record<string, unknown> }).razorpay };
      delete rz.secret_enc;
      (pay as { razorpay: Record<string, unknown> }).razorpay = rz;
      storeRow.payments = pay;
    }
  }

  const manifest = {
    format: BACKUP_FORMAT,
    version: BACKUP_VERSION,
    created_at: new Date().toISOString(),
    store: { id: store.id, code: store.code, handle: store.handle, name: store.name },
    counts: { categories: categories.length, products: products.length, media: media.length, coupons: coupons.length },
    storage: "s3",
  };
  zip.file("manifest.json", JSON.stringify(manifest, null, 2));
  zip.folder("data")!.file("store.json", JSON.stringify(storeRow, null, 2));
  zip.folder("data")!.file("categories.json", JSON.stringify(categories, null, 2));
  zip.folder("data")!.file("products.json", JSON.stringify(products, null, 2));
  zip.folder("data")!.file("attributes.json", JSON.stringify(attributes, null, 2));
  zip.folder("data")!.file("coupons.json", JSON.stringify(coupons, null, 2));
  zip.folder("data")!.file("media.json", JSON.stringify(media, null, 2));

  try {
    const xlsx = await exportProductsXlsx(store);
    zip.file("products.xlsx", xlsx);
  } catch (e) {
    console.error("[backup] xlsx:", (e as Error).message);
  }

  // Pack media objects from S3 into media/ (same relative filename as the key basename).
  let packed = 0, packedBytes = 0;
  const mediaFolder = zip.folder("media")!;
  const keyMap: Record<string, string> = {};
  for (const m of media) {
    if (packed >= MAX_MEDIA_FILES || packedBytes >= MAX_MEDIA_BYTES) break;
    if (!isCatalogKey(m.s3_key, store.code)) continue;
    const bytes = await getObjectBytes(m.s3_key);
    if (!bytes) continue;
    const rel = m.s3_key.split("/").slice(-2).join("/"); // kind/file.ext
    mediaFolder.file(rel, bytes);
    keyMap[m.s3_key] = `media/${rel}`;
    packed++;
    packedBytes += bytes.length;
  }
  zip.file("media-map.json", JSON.stringify({ packed, packedBytes, keyMap }, null, 2));

  const file = `store-${stamp()}.zip`;
  const body = await zip.generateAsync({ type: "nodebuffer", compression: "DEFLATE", compressionOptions: { level: 6 } });
  const key = await putObject(backupKey(store.code, file), body, "application/zip");
  await pruneOld(store).catch(() => {});
  return { file, key, bytes: body.length, mediaPacked: packed };
}

export async function downloadBackupUrl(store: Pick<Store, "code">, file: string) {
  const name = safeName(file);
  if (!name) throw new Error("Invalid backup file.");
  const key = backupKey(store.code, name);
  return signedUrl(key, 600, name, "attachment");
}

export async function deleteStoreBackup(store: Pick<Store, "code">, file: string) {
  const name = safeName(file);
  if (!name) throw new Error("Invalid backup file.");
  const { deleteObject } = await import("./s3");
  return deleteObject(backupKey(store.code, name));
}

/** Import a backup ZIP into the store's S3 backup library (does not restore yet). */
export async function importBackupUpload(store: Pick<Store, "code">, buf: Buffer, originalName?: string) {
  if (!s3Configured()) throw new Error("S3 is not configured.");
  if (buf.length > 512 * 1024 * 1024) throw new Error("Backup ZIP must be under 512 MB.");
  const zip = await JSZip.loadAsync(buf);
  const man = zip.file("manifest.json");
  if (!man) throw new Error("Not a Vishnuit store backup (missing manifest.json).");
  const manifest = JSON.parse(await man.async("string")) as { format?: string };
  if (manifest.format !== BACKUP_FORMAT) throw new Error("Not a Vishnuit store backup.");
  const file = safeName(originalName || "") || `store-${stamp()}.zip`;
  const key = await putObject(backupKey(store.code, file), buf, "application/zip");
  await pruneOld(store).catch(() => {});
  return { file, key, bytes: buf.length };
}

/**
 * Restore catalog data from a backup ZIP already on S3 (or a buffer).
 * Replaces categories/products/attributes/coupons for this store; re-uploads media blobs when present.
 * Does not touch orders or payment secrets.
 */
export async function restoreStoreBackup(store: Store, opts: { file?: string; buf?: Buffer }) {
  if (!s3Configured()) throw new Error("S3 is not configured.");
  let buf = opts.buf;
  if (!buf) {
    const name = safeName(opts.file || "");
    if (!name) throw new Error("Invalid backup file.");
    const got = await getObjectBytes(backupKey(store.code, name));
    if (!got) throw new Error("Backup not found on S3.");
    buf = got;
  }
  const zip = await JSZip.loadAsync(buf);
  const manFile = zip.file("manifest.json");
  if (!manFile) throw new Error("Invalid backup.");
  const manifest = JSON.parse(await manFile.async("string")) as { format?: string; version?: number };
  if (manifest.format !== BACKUP_FORMAT) throw new Error("Not a Vishnuit store backup.");

  const readJson = async <T>(path: string): Promise<T | null> => {
    const f = zip.file(path);
    if (!f) return null;
    return JSON.parse(await f.async("string")) as T;
  };

  const categories = (await readJson<Record<string, unknown>[]>("data/categories.json")) ?? [];
  const products = (await readJson<Record<string, unknown>[]>("data/products.json")) ?? [];
  const attributes = (await readJson<unknown>("data/attributes.json")) ?? [];
  const coupons = (await readJson<Record<string, unknown>[]>("data/coupons.json")) ?? [];
  const mediaMeta = (await readJson<{ s3_key: string; kind: string; bytes: number | null; width: number | null; height: number | null }[]>("data/media.json")) ?? [];
  const mediaMap = (await readJson<{ keyMap?: Record<string, string> }>("media-map.json")) ?? {};

  // Re-upload packed media under this store's catalog prefix (new keys), remap old→new.
  const keyRemap = new Map<string, string>();
  for (const [oldKey, rel] of Object.entries(mediaMap.keyMap ?? {})) {
    const f = zip.file(rel);
    if (!f) continue;
    const bytes = Buffer.from(await f.async("uint8array"));
    const kind = oldKey.split("/").at(-2) || "product";
    const ext = (oldKey.split(".").pop() || "bin").replace(/[^\w]/g, "").slice(0, 8) || "bin";
    const { catalogKey } = await import("./catalog");
    const { putObject: put } = await import("./s3");
    const newKey = await put(catalogKey(store.code, kind, ext), bytes, guessType(ext));
    keyRemap.set(oldKey, newKey);
    await exec("INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes) VALUES (?,?,?,?)", [store.id, newKey, kind, bytes.length]).catch(() => {});
  }
  // Media rows that weren't packed but still belong to this same store code on S3 — keep as-is.
  for (const m of mediaMeta) {
    if (keyRemap.has(m.s3_key)) continue;
    if (isCatalogKey(m.s3_key, store.code)) {
      await exec("INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes, width, height) VALUES (?,?,?,?,?,?)", [store.id, m.s3_key, m.kind, m.bytes, m.width, m.height]).catch(() => {});
    }
  }

  const remapKey = (k: unknown) => {
    if (typeof k !== "string") return k;
    return keyRemap.get(k) ?? k;
  };
  const remapKeys = (arr: unknown) => (Array.isArray(arr) ? arr.map(remapKey) : arr);

  // Replace catalog tables for this store (orders untouched).
  await exec("DELETE FROM store_coupons WHERE store_id=?", [store.id]).catch(() => {});
  await exec("DELETE FROM store_products WHERE store_id=?", [store.id]);
  await exec("DELETE FROM store_categories WHERE store_id=?", [store.id]);

  const catIdMap = new Map<number, number>();
  for (const c of categories) {
    const oldId = Number(c.id);
    const r = await exec(
      "INSERT INTO store_categories (store_id, name, slug, parent_id, sort) VALUES (?,?,?,?,?)",
      [store.id, c.name, c.slug, null, c.sort ?? 0],
    );
    catIdMap.set(oldId, Number(r.insertId));
  }
  // Second pass for parent_id
  for (const c of categories) {
    const parent = c.parent_id != null ? catIdMap.get(Number(c.parent_id)) : null;
    if (parent) await exec("UPDATE store_categories SET parent_id=? WHERE id=?", [parent, catIdMap.get(Number(c.id))]);
  }

  const prodIdMap = new Map<number, number>();
  for (const p of products) {
    const oldId = Number(p.id);
    const images = remapKeys(typeof p.images === "string" ? JSON.parse(p.images as string) : p.images);
    const r = await exec(
      `INSERT INTO store_products (store_id, category_id, name, slug, description, price, compare_price, gst_rate, hsn, ship_box, sku, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)`,
      [
        store.id,
        p.category_id != null ? (catIdMap.get(Number(p.category_id)) ?? null) : null,
        p.name, p.slug, p.description, p.price, p.compare_price, p.gst_rate, p.hsn,
        typeof p.ship_box === "string" ? p.ship_box : (p.ship_box ? JSON.stringify(p.ship_box) : null),
        p.sku, p.stock, p.low_stock,
        JSON.stringify(images ?? []),
        remapKey(p.video) ?? null,
        typeof p.options === "string" ? p.options : JSON.stringify(p.options ?? []),
        typeof p.variants === "string" ? p.variants : JSON.stringify(p.variants ?? []),
        typeof p.related === "string" ? p.related : JSON.stringify(p.related ?? []),
        p.status ?? "active", p.featured ? 1 : 0, p.product_type ?? "simple", p.affiliate_url ?? null,
        remapKey(p.size_chart) ?? null,
        (() => {
          const raw = typeof p.digital_files === "string" ? JSON.parse(p.digital_files as string) : p.digital_files;
          if (!Array.isArray(raw)) return null;
          return JSON.stringify(raw.map((f: { key?: string; path?: string; name?: string; bytes?: number }) => ({
            ...f, key: remapKey(f.key ?? f.path) as string,
          })));
        })(),
      ],
    );
    prodIdMap.set(oldId, Number(r.insertId));
  }
  // Remap related ids
  for (const p of products) {
    const newId = prodIdMap.get(Number(p.id));
    if (!newId) continue;
    const related = (typeof p.related === "string" ? JSON.parse(p.related as string) : p.related) as number[] | null;
    if (!Array.isArray(related) || !related.length) continue;
    const mapped = related.map((id) => prodIdMap.get(Number(id))).filter((x): x is number => !!x);
    await exec("UPDATE store_products SET related=? WHERE id=?", [JSON.stringify(mapped), newId]);
  }

  if (attributes != null) {
    await exec("UPDATE stores SET attributes=? WHERE id=?", [typeof attributes === "string" ? attributes : JSON.stringify(attributes), store.id]).catch(() => {});
  }

  for (const c of coupons) {
    await exec(
      "INSERT INTO store_coupons (store_id, code, description, type, value, max_discount, min_order, max_order, free_shipping, rules, starts_at, ends_at, usage_limit, per_customer, first_order, show_on_store, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      [
        store.id, c.code, c.description ?? null, c.type, c.value ?? c.amount ?? 0,
        c.max_discount ?? null, c.min_order ?? null, c.max_order ?? null, c.free_shipping ? 1 : 0,
        typeof c.rules === "string" ? c.rules : JSON.stringify(c.rules ?? {}),
        c.starts_at, c.ends_at, c.usage_limit, c.per_customer,
        c.first_order ? 1 : 0, c.show_on_store ? 1 : 0, c.active ? 1 : 0,
      ],
    ).catch(() => {});
  }

  return {
    ok: true,
    restored: { categories: categories.length, products: products.length, mediaRemapped: keyRemap.size, coupons: coupons.length },
  };
}

function guessType(ext: string) {
  const e = ext.toLowerCase();
  if (e === "webp" || e === "png" || e === "jpg" || e === "jpeg" || e === "gif") return `image/${e === "jpg" ? "jpeg" : e}`;
  if (e === "mp4" || e === "webm" || e === "mov") return `video/${e === "mov" ? "quicktime" : e}`;
  if (e === "pdf") return "application/pdf";
  if (e === "zip") return "application/zip";
  return "application/octet-stream";
}
