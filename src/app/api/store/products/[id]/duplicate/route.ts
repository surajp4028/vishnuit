import { revalidatePath } from "next/cache";
import { exec, queryOne } from "@/lib/server/db";
import { effectivePlan, getCatalogConfig, hydrateProduct, nextCopySlug, productLimit } from "@/lib/server/catalog";
import { requireStoreApi } from "@/lib/server/store-auth";
import { ensureGstClassColumn } from "@/lib/server/ensure-gst-class";

/** Immediate product clone as Draft with slug stem-2 / -3 / -4. */
export async function POST(_req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const { store } = a;
  const id = Number((await params).id);
  await ensureGstClassColumn();

  const count = await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_products WHERE store_id=?", [store.id]);
  const { plans } = await getCatalogConfig();
  const limit = productLimit(store, plans);
  if (Number(count?.n) >= limit)
    return Response.json({ error: `Your ${plans[effectivePlan(store)].name} plan allows ${limit} products. Upgrade to add more.`, code: "limit" }, { status: 403 });

  const src = await queryOne<Record<string, unknown>>("SELECT * FROM store_products WHERE id=? AND store_id=?", [id, store.id]);
  if (!src) return Response.json({ error: "Product not found." }, { status: 404 });

  const slug = await nextCopySlug(store.id, String(src.slug ?? "item"));
  const skuRaw = src.sku == null ? "" : String(src.sku).trim();
  const sku = skuRaw ? `${skuRaw}-copy` : null;

  const r = await exec(
    "INSERT INTO store_products (store_id, category_id, name, slug, description, price, compare_price, gst_rate, gst_class, hsn, ship_box, sku, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
    [
      store.id,
      src.category_id ?? null,
      src.name,
      slug,
      src.description ?? null,
      src.price,
      src.compare_price ?? null,
      src.gst_rate ?? null,
      src.gst_class ?? null,
      src.hsn ?? null,
      typeof src.ship_box === "string" ? src.ship_box : src.ship_box != null ? JSON.stringify(src.ship_box) : null,
      sku,
      src.stock ?? null,
      src.low_stock ?? null,
      typeof src.images === "string" ? src.images : JSON.stringify(src.images ?? []),
      src.video ?? null,
      typeof src.options === "string" ? src.options : JSON.stringify(src.options ?? []),
      typeof src.variants === "string" ? src.variants : JSON.stringify(src.variants ?? []),
      typeof src.related === "string" ? src.related : JSON.stringify(src.related ?? []),
      "draft",
      0,
      src.product_type ?? "simple",
      src.affiliate_url ?? null,
      src.size_chart ?? null,
      typeof src.digital_files === "string" ? src.digital_files : src.digital_files != null ? JSON.stringify(src.digital_files) : null,
    ],
  );

  revalidatePath(`/catalog/@${store.handle}`, "layout");
  const row = await queryOne<Record<string, unknown>>("SELECT * FROM store_products WHERE id=?", [r.insertId]);
  return Response.json({ ok: true, product: hydrateProduct(row!) });
}
