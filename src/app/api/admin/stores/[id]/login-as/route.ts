import { queryOne } from "@/lib/server/db";
import { requireAdminApi } from "@/lib/server/auth";
import { startSession, type User } from "@/lib/server/users";

/**
 * Admin "Login as store": signs this browser in as the store's owner for 2 hours, so the admin can
 * add products and manage orders on the merchant's behalf. The session is marked with the admin's id
 * (a banner shows in the seller panel), can't change the owner's login details, and the admin login stays as it is.
 */
export async function POST(_req: Request, { params }: { params: Promise<{ id: string }> }) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const id = Number((await params).id);
  const s = await queryOne<{ user_id: number; name: string; handle: string }>("SELECT user_id, name, handle FROM stores WHERE id=?", [id]);
  if (!s) return Response.json({ error: "Store not found" }, { status: 404 });
  const u = await queryOne<User>("SELECT * FROM users WHERE id=? AND status='active'", [s.user_id]);
  if (!u) return Response.json({ error: "The store owner's account is blocked or deleted." }, { status: 409 });
  await startSession(u, { asAdmin: a.id });
  console.info(`[admin] ${a.email} logged in as store @${s.handle} (#${id}, owner #${u.id})`);
  return Response.json({ ok: true, url: "/seller" });
}
