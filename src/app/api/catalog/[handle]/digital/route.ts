import { queryOne } from "@/lib/server/db";
import { getStoreByHandle } from "@/lib/server/catalog";
import { digitalDownloadToken, digitalFilesForProduct, digitalPayUnlocked, normalizeDigitalFiles, parseDigitalToken, signedDigitalUrl } from "@/lib/server/digital";

type OrderRow = {
  order_no: string; pay_status: string; store_id: number; customer_id: number | null;
  items: unknown; email: string | null; phone: string;
};

/** List downloadable files for an order (unlocked only when paid/verified), or redirect via ?t= token. */
export async function GET(req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const store = await getStoreByHandle((await params).handle);
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
  const url = new URL(req.url);
  const token = url.searchParams.get("t");
  if (token) {
    const parsed = parseDigitalToken(token);
    if (!parsed) return Response.json({ error: "Link expired or invalid." }, { status: 403 });
    const order = await queryOne<OrderRow>("SELECT order_no, pay_status, store_id, customer_id, items, email, phone FROM store_orders WHERE order_no=? AND store_id=?", [parsed.orderNo, store.id]);
    if (!order) return Response.json({ error: "Order not found." }, { status: 404 });
    if (!digitalPayUnlocked(order.pay_status)) return Response.json({ error: "Downloads unlock after payment is confirmed." }, { status: 403 });
    const items = (typeof order.items === "string" ? JSON.parse(order.items) : order.items) as { id: number; product_type?: string; digital_files?: unknown }[];
    const line = items.find((i) => i.id === parsed.productId);
    let files = normalizeDigitalFiles(line?.digital_files, store.code);
    if (!files.length) {
      const prod = await queryOne<{ product_type: string; digital_files: unknown }>("SELECT product_type, digital_files FROM store_products WHERE id=? AND store_id=?", [parsed.productId, store.id]);
      files = prod ? digitalFilesForProduct(prod, store.code) : [];
    }
    const file = files[parsed.fileIndex];
    if (!file) return Response.json({ error: "File not found." }, { status: 404 });
    const href = await signedDigitalUrl(file, store.code, 120);
    if (!href) return Response.json({ error: "File unavailable." }, { status: 404 });
    return Response.redirect(href, 302);
  }

  const orderNo = url.searchParams.get("order");
  if (!orderNo) return Response.json({ error: "Missing order." }, { status: 400 });
  const order = await queryOne<OrderRow>("SELECT order_no, pay_status, store_id, customer_id, items, email, phone FROM store_orders WHERE order_no=? AND store_id=?", [orderNo, store.id]);
  if (!order) return Response.json({ error: "Order not found." }, { status: 404 });
  const unlocked = digitalPayUnlocked(order.pay_status);
  const items = (typeof order.items === "string" ? JSON.parse(order.items) : order.items) as { id: number; name: string; product_type?: string; digital_files?: unknown }[];
  const downloads = [];
  for (const line of items) {
    let files = normalizeDigitalFiles(line.digital_files, store.code);
    if (!files.length && line.product_type === "digital") {
      const prod = await queryOne<{ product_type: string; digital_files: unknown }>("SELECT product_type, digital_files FROM store_products WHERE id=? AND store_id=?", [line.id, store.id]);
      files = prod ? digitalFilesForProduct(prod, store.code) : [];
    }
    if (!files.length) continue;
    downloads.push({
      productId: line.id,
      name: line.name,
      locked: !unlocked,
      files: files.map((f, i) => ({
        name: f.name,
        bytes: f.bytes ?? null,
        url: unlocked ? `/api/catalog/@${store.handle}/digital?t=${encodeURIComponent(digitalDownloadToken(order.order_no, line.id, i))}` : null,
      })),
    });
  }
  return Response.json({ ok: true, orderNo: order.order_no, pay_status: order.pay_status, unlocked, downloads });
}
