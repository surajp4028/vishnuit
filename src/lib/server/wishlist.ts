import { exec, query, queryOne } from "@/lib/server/db";
import { hydrateProduct, type Product } from "@/lib/server/catalog";

/** Product ids the shopper has wished on this store. */
export async function wishlistIds(storeId: number, customerId: number): Promise<number[]> {
  const rows = await query<{ product_id: number }>(
    "SELECT product_id FROM store_wishlists WHERE store_id=? AND customer_id=? ORDER BY id DESC LIMIT 200",
    [storeId, customerId],
  );
  return rows.map((r) => Number(r.product_id));
}

/** Full product cards for the account wishlist grid. */
export async function wishlistProducts(storeId: number, customerId: number): Promise<Product[]> {
  const ids = await wishlistIds(storeId, customerId);
  if (!ids.length) return [];
  const rows = await query<Record<string, unknown>>(
    `SELECT * FROM store_products WHERE store_id=? AND status='active' AND id IN (${ids.map(() => "?").join(",")})`,
    [storeId, ...ids],
  );
  const map = new Map(rows.map((r) => [Number(r.id), hydrateProduct(r)]));
  return ids.map((id) => map.get(id)).filter((p): p is Product => !!p);
}

export async function isWished(storeId: number, customerId: number, productId: number): Promise<boolean> {
  const hit = await queryOne("SELECT id FROM store_wishlists WHERE store_id=? AND customer_id=? AND product_id=? LIMIT 1", [storeId, customerId, productId]);
  return !!hit;
}

/** Toggle wish. Returns the new on/off state. */
export async function toggleWishlist(storeId: number, customerId: number, productId: number): Promise<{ on: boolean }> {
  const hit = await queryOne<{ id: number }>("SELECT id FROM store_wishlists WHERE store_id=? AND customer_id=? AND product_id=? LIMIT 1", [storeId, customerId, productId]);
  if (hit) {
    await exec("DELETE FROM store_wishlists WHERE id=?", [hit.id]);
    return { on: false };
  }
  const n = await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_wishlists WHERE store_id=? AND customer_id=?", [storeId, customerId]);
  if (Number(n?.n) >= 100) throw new Error("Wishlist is full (100 items). Remove something first.");
  await exec("INSERT INTO store_wishlists (store_id, customer_id, product_id) VALUES (?,?,?)", [storeId, customerId, productId]);
  return { on: true };
}
