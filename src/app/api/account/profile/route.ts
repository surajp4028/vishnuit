import { mainSiteOnly } from "@/lib/server/hosts";
import { exec, queryOne } from "@/lib/server/db";
import { getUser, parseUserAddress, parseUserAddresses, publicUser, type User, type UserAddress } from "@/lib/server/users";

/** Update name, company and saved billing/shipping addresses. Email/phone need OTP routes. */
export async function PATCH(req: Request) {
  const notHere = await mainSiteOnly(); // account changes only on vishnuit.co.in, never from a store's own domain
  if (notHere) return notHere;
  const u = await getUser();
  if (!u) return Response.json({ error: "Please log in." }, { status: 401 });
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const name = String(b.name ?? u.name).trim().slice(0, 120);
  const company = String(b.company ?? u.company ?? "").trim().slice(0, 190) || null;
  if (name.length < 2) return Response.json({ error: "Please enter your name." }, { status: 422 });

  const kind = b.kind === "billing" || b.kind === "shipping" ? b.kind : null;
  const touchAddr = kind != null || b.address != null || b.addresses != null || b.line1 != null;
  if (touchAddr) {
    const cur = parseUserAddresses(u.address);
    let next = { ...cur };
    if (b.addresses && typeof b.addresses === "object") {
      const raw = b.addresses as { billing?: unknown; shipping?: unknown };
      next = parseUserAddresses({ billing: raw.billing ?? cur.billing, shipping: raw.shipping ?? cur.shipping });
    } else if (kind) {
      const piece: UserAddress = parseUserAddress(b.address ?? { line1: b.line1, landmark: b.landmark, city: b.city, state: b.state, pincode: b.pincode });
      if (piece.pincode && piece.pincode.length !== 6) return Response.json({ error: "Enter a 6-digit PIN code." }, { status: 422 });
      next = { ...cur, [kind]: piece };
    } else {
      const flat = parseUserAddress(b.address ?? { line1: b.line1, landmark: b.landmark, city: b.city, state: b.state, pincode: b.pincode });
      if (flat.pincode && flat.pincode.length !== 6) return Response.json({ error: "Enter a 6-digit PIN code." }, { status: 422 });
      next = { billing: flat, shipping: flat };
    }
    await exec("UPDATE users SET name=?, company=?, address=? WHERE id=?", [name, company, JSON.stringify(next), u.id]);
  } else {
    await exec("UPDATE users SET name=?, company=? WHERE id=?", [name, company, u.id]);
  }
  const fresh = await queryOne<User>("SELECT * FROM users WHERE id=?", [u.id]);
  return Response.json({ ok: true, user: publicUser(fresh!) });
}
