import { requireSeller } from "@/lib/server/seller";
import { query, queryOne } from "@/lib/server/db";
import { CustomersPanel } from "@/components/store/customers-panel";

export const metadata = { title: "Customers" };
export const dynamic = "force-dynamic";

export default async function SellerCustomersPage() {
  const { store } = await requireSeller();
  const customers = await query<{
    id: number; uid: string; name: string; email: string | null; phone: string | null;
    status: string; session_ver: number; created_at: string; last_login: string | null;
    order_count: number; order_total: number;
  }>(
    `SELECT u.id, u.uid, u.name, u.email, u.phone, u.status, u.session_ver, u.created_at, u.last_login,
            COUNT(o.id) AS order_count, COALESCE(SUM(o.subtotal),0) AS order_total
     FROM store_orders o
     INNER JOIN users u ON u.id = o.customer_id
     WHERE o.store_id=?
     GROUP BY u.id
     ORDER BY MAX(o.created_at) DESC
     LIMIT 200`,
    [store.id],
  );
  const counts = {
    all: Number((await queryOne<{ n: number }>(
      `SELECT COUNT(DISTINCT o.customer_id) n FROM store_orders o INNER JOIN users u ON u.id=o.customer_id WHERE o.store_id=?`,
      [store.id],
    ))?.n ?? 0),
    active: Number((await queryOne<{ n: number }>(
      `SELECT COUNT(DISTINCT o.customer_id) n FROM store_orders o INNER JOIN users u ON u.id=o.customer_id WHERE o.store_id=? AND u.status='active'`,
      [store.id],
    ))?.n ?? 0),
    blocked: Number((await queryOne<{ n: number }>(
      `SELECT COUNT(DISTINCT o.customer_id) n FROM store_orders o INNER JOIN users u ON u.id=o.customer_id WHERE o.store_id=? AND u.status='blocked'`,
      [store.id],
    ))?.n ?? 0),
  };

  return (
    <div>
      <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Customers</h1>
      <p className="mt-1 mb-5 text-sm text-muted">
        Login accounts that ordered from your store — view orders &amp; profile, force logout, disable, clear data, or delete.
      </p>
      <CustomersPanel initial={customers} counts={counts} />
    </div>
  );
}
