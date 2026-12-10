import { query, queryOne, exec } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";

export type StoreCustomer = {
  id: number;
  uid: string;
  name: string;
  email: string | null;
  phone: string | null;
  status: string;
  session_ver: number;
  created_at: string;
  last_login: string | null;
  order_count: number;
  order_total: number;
  address?: unknown;
};

/** Customers who have ordered from this store (login accounts). */
export async function GET(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const { store } = a;
  const url = new URL(req.url);
  const q = (url.searchParams.get("q") || "").trim().slice(0, 80);
  const status = (url.searchParams.get("status") || "all").slice(0, 12);

  const where = ["o.store_id=?", "u.id IS NOT NULL"];
  const params: unknown[] = [store.id];
  if (status === "active" || status === "blocked") {
    where.push("u.status=?");
    params.push(status);
  }
  if (q) {
    where.push("(u.email LIKE ? OR u.name LIKE ? OR u.phone LIKE ? OR u.uid LIKE ?)");
    const like = `%${q}%`;
    params.push(like, like, like, like);
  }

  const rows = await query<StoreCustomer>(
    `SELECT u.id, u.uid, u.name, u.email, u.phone, u.status, u.session_ver, u.created_at, u.last_login, u.address,
            COUNT(o.id) AS order_count, COALESCE(SUM(o.subtotal),0) AS order_total
     FROM store_orders o
     INNER JOIN users u ON u.id = o.customer_id
     WHERE ${where.join(" AND ")}
     GROUP BY u.id
     ORDER BY MAX(o.created_at) DESC
     LIMIT 200`,
    params,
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

  return Response.json({ ok: true, customers: rows, counts });
}

export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const { store, user } = a;
  const b = (await req.json().catch(() => ({}))) as { id?: number; action?: string };
  const id = Number(b.id || 0);
  const action = String(b.action || "");
  if (!id || !action) return Response.json({ error: "Missing id/action" }, { status: 422 });
  if (id === user.id) return Response.json({ error: "You can’t change your own seller login here." }, { status: 400 });

  // Must be a customer of this store.
  const link = await queryOne<{ n: number }>(
    "SELECT COUNT(*) n FROM store_orders WHERE store_id=? AND customer_id=?",
    [store.id, id],
  );
  if (!Number(link?.n ?? 0)) return Response.json({ error: "Customer not found for this store." }, { status: 404 });

  const row = await queryOne<{ id: number; status: string }>("SELECT id, status FROM users WHERE id=?", [id]);
  if (!row) return Response.json({ error: "Account missing." }, { status: 404 });

  if (action === "disable") {
    await exec("UPDATE users SET status='blocked', session_ver=session_ver+1 WHERE id=?", [id]);
    return Response.json({ ok: true, status: "blocked" });
  }
  if (action === "enable") {
    await exec("UPDATE users SET status='active' WHERE id=?", [id]);
    return Response.json({ ok: true, status: "active" });
  }
  if (action === "logout") {
    await exec("UPDATE users SET session_ver=session_ver+1 WHERE id=?", [id]);
    return Response.json({ ok: true });
  }
  if (action === "clear") {
    await exec("UPDATE users SET address=NULL, avatar_key=NULL, session_ver=session_ver+1 WHERE id=?", [id]);
    await exec("DELETE FROM user_tokens WHERE user_id=?", [id]).catch(() => {});
    await exec("DELETE FROM store_wishlists WHERE store_id=? AND customer_id=?", [store.id, id]).catch(() => {});
    return Response.json({ ok: true });
  }
  if (action === "delete") {
    await exec("UPDATE store_orders SET customer_id=NULL WHERE store_id=? AND customer_id=?", [store.id, id]);
    await exec("DELETE FROM store_wishlists WHERE store_id=? AND customer_id=?", [store.id, id]).catch(() => {});
    await exec("UPDATE store_product_reviews SET customer_id=NULL WHERE store_id=? AND customer_id=?", [store.id, id]).catch(() => {});
    // Only delete the user row if they have no other store orders.
    const other = await queryOne<{ n: number }>(
      "SELECT COUNT(*) n FROM store_orders WHERE customer_id=?",
      [id],
    );
    if (!Number(other?.n ?? 0)) {
      await exec("DELETE FROM user_tokens WHERE user_id=?", [id]).catch(() => {});
      await exec("DELETE FROM users WHERE id=?", [id]);
    } else {
      await exec("UPDATE users SET session_ver=session_ver+1, status='blocked' WHERE id=?", [id]);
    }
    return Response.json({ ok: true, deleted: true });
  }
  return Response.json({ error: "Unknown action" }, { status: 400 });
}
