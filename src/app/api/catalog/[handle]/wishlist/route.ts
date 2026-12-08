import { getStoreByHandle, imgUrl } from "@/lib/server/catalog";
import { getUser } from "@/lib/server/users";
import { queryOne } from "@/lib/server/db";
import { isWished, toggleWishlist, wishlistIds, wishlistProducts } from "@/lib/server/wishlist";

async function storeAndUser(handle: string) {
  const store = await getStoreByHandle(handle);
  if (!store) return { error: Response.json({ error: "Store not found." }, { status: 404 }) };
  const user = await getUser();
  if (!user) return { error: Response.json({ error: "Please log in.", login: true }, { status: 401 }) };
  return { store, user };
}

/** List wished products for the logged-in shopper. */
export async function GET(_req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const { handle } = await params;
  const a = await storeAndUser(handle);
  if ("error" in a) return a.error;
  const ids = await wishlistIds(a.store.id, a.user.id);
  const products = await wishlistProducts(a.store.id, a.user.id);
  return Response.json({
    ids,
    products: products.map((p) => ({
      id: p.id, slug: p.slug, name: p.name, price: p.price, compare_price: p.compare_price,
      image: imgUrl(p.images[0] ?? null),
      images: p.images, stock: p.stock, featured: p.featured, video: p.video,
      options: p.options, variants: p.variants, low_stock: p.low_stock,
    })),
  });
}

/** Toggle a product on the wishlist. Body: { product_id }. */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const { handle } = await params;
  const a = await storeAndUser(handle);
  if ("error" in a) return a.error;
  const b = (await req.json().catch(() => ({}))) as { product_id?: unknown };
  const productId = Math.floor(Number(b.product_id) || 0);
  if (productId < 1) return Response.json({ error: "Pick a product." }, { status: 422 });
  const p = await queryOne("SELECT id FROM store_products WHERE id=? AND store_id=? AND status='active' LIMIT 1", [productId, a.store.id]);
  if (!p) return Response.json({ error: "Product not found." }, { status: 404 });
  try {
    const r = await toggleWishlist(a.store.id, a.user.id, productId);
    return Response.json({ ok: true, on: r.on });
  } catch (e) {
    return Response.json({ error: (e as Error).message || "Could not update wishlist." }, { status: 422 });
  }
}

/** Remove from wishlist: ?product_id= */
export async function DELETE(req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const { handle } = await params;
  const a = await storeAndUser(handle);
  if ("error" in a) return a.error;
  const productId = Math.floor(Number(new URL(req.url).searchParams.get("product_id") || 0));
  if (productId < 1) return Response.json({ error: "Pick a product." }, { status: 422 });
  if (!(await isWished(a.store.id, a.user.id, productId))) return Response.json({ ok: true, on: false });
  const r = await toggleWishlist(a.store.id, a.user.id, productId);
  return Response.json({ ok: true, on: r.on });
}
