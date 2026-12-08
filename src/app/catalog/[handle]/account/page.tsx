import type { Metadata } from "next";
import { notFound, redirect } from "next/navigation";
import { query } from "@/lib/server/db";
import { getStoreByHandle, getStoreForUser, storeBase } from "@/lib/server/catalog";
import { getUser, publicUser } from "@/lib/server/users";
import { orderInvoicePath } from "@/lib/server/invoice";
import { canRequestReturn } from "@/lib/returns";
import { wishlistProducts } from "@/lib/server/wishlist";
import { StoreAccount, type StoreAccountOrder } from "@/components/catalog/store-account";

export const metadata: Metadata = { title: "My account", robots: { index: false } };
export const dynamic = "force-dynamic";

const parse = <T,>(v: unknown, d: T): T => (v == null ? d : typeof v === "string" ? (JSON.parse(v) as T) : (v as T));

/** The shopper's account for THIS store — WooCommerce-style sidebar + panels. */
export default async function StoreAccountPage({
  params, searchParams,
}: {
  params: Promise<{ handle: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const raw = (await params).handle;
  const sp = await searchParams;
  const s = await getStoreByHandle(raw);
  if (!s) notFound();
  const base = storeBase(raw, s.handle);
  const u = await getUser();
  if (!u) redirect(`${base}/login?next=${encodeURIComponent(`${base}/account`)}`);
  const q = (k: string) => { const v = sp[k]; return Array.isArray(v) ? v[0] : v; };
  const [rows, wished] = await Promise.all([
    query<Record<string, unknown>>("SELECT order_no, items, subtotal, status, status_log, tracking, ship, pay_method, pay_status, created_at FROM store_orders WHERE store_id=? AND customer_id=? ORDER BY id DESC LIMIT 100", [s.id, u.id]),
    wishlistProducts(s.id, u.id),
  ]);
  const returnPolicy = s.storefront.shipping.returns ?? { on: false, days: 7 };
  const orders: StoreAccountOrder[] = rows.map((o) => {
    const log = parse<{ s: string; at: string; reason?: string; message?: string }[]>(o.status_log, []);
    const status = String(o.status);
    const retReq = [...log].reverse().find((l) => l.s === "return_requested");
    const gate = canRequestReturn({ status, policy: returnPolicy, log, createdAt: String(o.created_at) });
    return {
      no: String(o.order_no),
      subtotal: Number(o.subtotal),
      status,
      pay: String(o.pay_status),
      method: String(o.pay_method),
      at: String(o.created_at),
      items: parse<{ name: string; variant: string | null; qty: number; price: number }[]>(o.items, []),
      log,
      tracking: parse<{ courier: string; number: string; url: string } | null>(o.tracking, null),
      courier: (() => {
        const sh = parse<{ status?: string; etd?: string; rto?: boolean; awb?: string } | null>(o.ship, null);
        return sh?.awb && sh.status && sh.status !== "CANCELED" ? { status: sh.status, etd: sh.etd ?? "", rto: Boolean(sh.rto) } : null;
      })(),
      returnGate: gate.ok ? { ok: true as const, left: gate.left } : { ok: false as const, why: gate.why },
      returnReq: retReq ? { reason: retReq.reason || "", message: retReq.message || "", at: retReq.at } : null,
      invoice: orderInvoicePath(String(o.order_no)),
    };
  });
  const owned = await getStoreForUser(u.id);
  const sellerHref = owned ? (owned.id === s.id || base ? "/seller" : "https://www.vishnuit.co.in/seller") : null;

  return (
    <StoreAccount
      base={base}
      handle={s.handle}
      storeName={s.name}
      user={publicUser(u)}
      orders={JSON.parse(JSON.stringify(orders))}
      wishlist={JSON.parse(JSON.stringify(wished))}
      returnPolicyDays={returnPolicy.days}
      sellerHref={sellerHref}
      initialTab={q("tab")}
      initialOrder={q("order")}
      initialEdit={q("edit")}
    />
  );
}
