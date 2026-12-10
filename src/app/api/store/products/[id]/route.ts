import { deleteObject, isCatalogKey } from "@/lib/server/s3";
import { revalidatePath } from "next/cache";
import { exec, query, queryOne } from "@/lib/server/db";
import { hydrateProduct } from "@/lib/server/catalog";
import { requireStoreApi } from "@/lib/server/store-auth";
import { ownIds, ownVideo, parseProduct } from "@/lib/server/product-input";
import { mergeIntoLibrary } from "@/lib/server/attributes";
import { ensureGstClassColumn } from "@/lib/server/ensure-gst-class";

export async function PATCH(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const { store } = a;
  await ensureGstClassColumn();
  if (!(await queryOne("SELECT id FROM store_products WHERE id=? AND store_id=?", [id, store.id]))) return Response.json({ error: "Product not found." }, { status: 404 });
  const body = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  // Quick toggles from the list (status / featured) without resending the whole product.
  if (body.quick) {
    if (body.status === "active" || body.status === "draft" || body.status === "archived") await exec("UPDATE store_products SET status=? WHERE id=? AND store_id=?", [body.status, id, store.id]);
    if (typeof body.featured === "boolean") await exec("UPDATE store_products SET featured=? WHERE id=? AND store_id=?", [body.featured ? 1 : 0, id, store.id]);
  } else {
    const cats = (await query<{ id: number }>("SELECT id FROM store_categories WHERE store_id=?", [store.id])).map((c) => c.id);
    const p = parseProduct(body, store.code, cats);
    if ("error" in p) return Response.json({ error: p.error }, { status: 422 });
    const d = p.data;
    const video = await ownVideo(store.id, d.video); // ignore keys that weren't uploaded through the library
    await exec(
      "UPDATE store_products SET category_id=?, name=?, description=?, price=?, compare_price=?, gst_rate=?, gst_class=?, hsn=?, ship_box=?, sku=?, stock=?, low_stock=?, images=?, video=?, options=?, variants=?, related=?, status=?, featured=?, product_type=?, affiliate_url=?, size_chart=?, digital_files=? WHERE id=? AND store_id=?",
      [d.category_id, d.name, d.description, d.price, d.compare_price, d.gst_rate, d.gst_class, d.hsn, d.ship_box ? JSON.stringify(d.ship_box) : null, d.sku, d.stock, d.low_stock, JSON.stringify(d.images), video, JSON.stringify(d.options), JSON.stringify(d.variants), JSON.stringify(await ownIds(store.id, d.related.filter((r) => r !== id))), d.status, d.featured, d.product_type, d.affiliate_url, d.size_chart, d.digital_files.length ? JSON.stringify(d.digital_files) : null, id, store.id],
    );
    await mergeIntoLibrary(store.id, p.data.options).catch(() => {});
  }
  revalidatePath(`/catalog/@${store.handle}`, "layout");
  const row = await queryOne<Record<string, unknown>>("SELECT * FROM store_products WHERE id=?", [id]);
  return Response.json({ ok: true, product: hydrateProduct(row!) });
}

/** Remove a product from the catalog. If any order still references it, soft-archive
 *  (status=archived) so order JSON snapshots stay intact. Hard-delete only when unused. */
export async function DELETE(req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const row = await queryOne<{ images: unknown; video: string | null }>("SELECT images, video FROM store_products WHERE id=? AND store_id=?", [id, a.store.id]);
  if (!row) return Response.json({ error: "Product not found." }, { status: 404 });

  // Orders store line items as JSON (name/price/variant/image). Never cascade-delete them.
  // MariaDB wants the needle as a JSON literal string (e.g. "30"), not CAST(... AS JSON).
  const referenced = await queryOne<{ id: number }>(
    "SELECT id FROM store_orders WHERE store_id=? AND JSON_CONTAINS(JSON_EXTRACT(items, '$[*].id'), ?, '$') LIMIT 1",
    [a.store.id, String(id)],
  );
  if (referenced) {
    await exec("UPDATE store_products SET status='archived', featured=0 WHERE id=? AND store_id=?", [id, a.store.id]);
    revalidatePath(`/catalog/@${a.store.handle}`, "layout");
    return Response.json({
      ok: true,
      archived: true,
      message: "Product archived — past orders still keep its name, price, image and options.",
    });
  }

  await exec("DELETE FROM store_products WHERE id=? AND store_id=?", [id, a.store.id]);
  revalidatePath(`/catalog/@${a.store.handle}`, "layout");
  if (new URL(req.url).searchParams.get("images") !== "1") return Response.json({ ok: true });

  const keys = (typeof row.images === "string" ? JSON.parse(row.images) : (row.images as string[] | null)) ?? [];
  let removed = 0, failed = 0, err = "";
  // The product's video goes too (unless another product uses the same one).
  if (row.video) keys.push(row.video);
  for (const k of keys) {
    if (!isCatalogKey(k, a.store.code)) continue;
    const used = await queryOne("SELECT id FROM store_products WHERE store_id=? AND (JSON_CONTAINS(images, JSON_QUOTE(?)) OR video=?)", [a.store.id, k, k]);
    if (used) continue;
    const r = await deleteObject(k);
    if (r.ok) { removed++; await exec("DELETE FROM store_media WHERE store_id=? AND s3_key=?", [a.store.id, k]); } else { failed++; err = r.error ?? ""; }
  }
  return Response.json({
    ok: true, removed, failed,
    ...(failed ? { warning: `Product deleted, but ${failed} photo${failed > 1 ? "s" : ""} couldn't be removed from storage${err === "AccessDenied" ? " (the S3 user needs delete permission — ask your admin)" : ""}.` } : {}),
  });
}
