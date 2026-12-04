import "server-only";
import { cache } from "react";
import { redirect } from "next/navigation";
import { headers } from "next/headers";
import { isMainHost, mainSiteUrl } from "./domains";
import { query } from "./db";
import { requireUser } from "./users";
import { getCatalogConfig, getStoreForUser } from "./catalog";

/** For /seller pages: the signed-in merchant and their store (redirects otherwise). */
export const requireSeller = cache(async () => {
  const user = await requireUser("/seller");
  const [store, cfg] = await Promise.all([getStoreForUser(user.id), getCatalogConfig()]);
  if (!cfg.features.enabled) redirect("/account");
  if (!store) redirect("/account"); // the account dashboard offers "Create your online store"
  // On a store's own domain (pandey.com/seller) only that store's owner gets the panel; anyone else uses vishnuit.co.in.
  const host = ((await headers()).get("host") ?? "").toLowerCase().split(":")[0];
  if (host && !isMainHost(host) && host.replace(/^www\./, "") !== (store.domain ?? "").replace(/^www\./, "")) redirect(`${mainSiteUrl()}/seller`);
  return { user, store, cfg };
});

export type OrderRow = {
  id: number; order_no: string; name: string; phone: string; email: string | null; address: string | null;
  items: { id: number; name: string; variant: string | null; price: number; qty: number }[];
  subtotal: number; pay_method: string; utr: string | null; pay_status: string; status: string; note: string | null; created_at: string; invoice: string;
  status_log: { s: string; at: string }[]; shipping: number; tracking: { courier: string; number: string; url: string } | null;
  ship: { sr?: number } | null;
};
export async function storeOrders(storeId: number, limit = 500) {
  const { orderInvoicePath } = await import("./invoice");
  const rows = await query<Record<string, unknown>>("SELECT * FROM store_orders WHERE store_id=? ORDER BY id DESC LIMIT ?", [storeId, limit]);
  return rows.map((r) => ({
    ...(r as unknown as OrderRow),
    items: typeof r.items === "string" ? JSON.parse(r.items) : (r.items as OrderRow["items"]),
    status_log: typeof r.status_log === "string" ? JSON.parse(r.status_log) : (r.status_log ?? []),
    tracking: typeof r.tracking === "string" ? JSON.parse(r.tracking) : (r.tracking ?? null),
    ship: typeof r.ship === "string" ? JSON.parse(r.ship) : (r.ship ?? null),
    subtotal: Number(r.subtotal), shipping: Number(r.shipping ?? 0), discount: Number(r.discount ?? 0), coupon_code: (r.coupon_code as string | null) ?? null, created_at: String(r.created_at), invoice: orderInvoicePath(String(r.order_no)),
  })) as OrderRow[];
}
