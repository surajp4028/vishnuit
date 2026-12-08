import { headers } from "next/headers";
import { queryOne, exec } from "@/lib/server/db";
import { rateLimit, clearRateLimit, setSession, verifyPassword } from "@/lib/server/auth";

export async function POST(req: Request) {
  const ip = (await headers()).get("x-forwarded-for")?.split(",")[0]?.trim() || "local";
  if (!rateLimit(`login:${ip}`, 30)) {
    return Response.json({ error: "Too many attempts. Please wait a few minutes.", code: "rate_limit" }, { status: 429 });
  }
  const { email, password } = await req.json().catch(() => ({}));
  if (typeof email !== "string" || typeof password !== "string" || !email.trim() || !password) {
    return Response.json({ error: "Email and password are required.", code: "missing" }, { status: 400 });
  }
  let admin: { id: number; email: string; password_hash: string } | null = null;
  try {
    admin = await queryOne("SELECT id, email, password_hash FROM admins WHERE email=?", [email.trim().toLowerCase()]);
  } catch {
    return Response.json({ error: "Database unavailable. Is MySQL running?", code: "db" }, { status: 503 });
  }
  if (!admin) return Response.json({ error: "No account with this email.", code: "not_found" }, { status: 401 });
  if (!verifyPassword(password, admin.password_hash)) {
    return Response.json({ error: "Wrong password.", code: "bad_password" }, { status: 401 });
  }
  await setSession(admin.id, admin.email);
  await exec("UPDATE admins SET last_login_at=NOW() WHERE id=?", [admin.id]).catch(() => {});
  clearRateLimit(`login:${ip}`);
  return Response.json({ ok: true });
}
