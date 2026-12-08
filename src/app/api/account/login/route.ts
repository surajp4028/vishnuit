import { headers } from "next/headers";
import { queryOne } from "@/lib/server/db";
import { rateLimit, clearRateLimit, verifyPassword } from "@/lib/server/auth";
import { checkPassword, normEmail, normPhone, publicUser, startSession, type User } from "@/lib/server/users";

type UserRow = User & { status?: string };

/** Login with email OR mobile number + password. */
export async function POST(req: Request) {
  const ip = (await headers()).get("x-forwarded-for")?.split(",")[0]?.trim() || "local";
  if (!rateLimit(`ulogin:${ip}`, 30)) {
    return Response.json({ error: "Too many attempts. Please wait a few minutes.", code: "rate_limit" }, { status: 429 });
  }
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const id = String(b.id ?? b.email ?? "").trim();
  const password = String(b.password ?? "");
  const email = normEmail(id);
  const phone = email ? null : normPhone(id);
  if (!email && !phone) return Response.json({ error: "Enter your email or 10-digit mobile number.", code: "missing" }, { status: 422 });

  // Platform admin emails belong on /admin — never report a good admin password as a customer miss.
  if (email) {
    const admin = await queryOne<{ id: number; email: string; password_hash: string }>(
      "SELECT id, email, password_hash FROM admins WHERE email=?",
      [email],
    ).catch(() => null);
    if (admin) {
      if (!password || !verifyPassword(password, admin.password_hash)) {
        return Response.json({ error: "Wrong password.", code: "bad_password" }, { status: 401 });
      }
      return Response.json({
        error: "This is a seller account — use Seller login.",
        code: "wrong_role",
        alt_login: "/admin/login",
        alt_label: "Admin login",
      }, { status: 401 });
    }
  }

  // Look up without status filter first so we can distinguish missing vs blocked vs bad password.
  const u = await queryOne<UserRow>(`SELECT * FROM users WHERE ${email ? "email" : "phone"}=?`, [email ?? phone]);
  if (!u) {
    return Response.json({
      error: email ? "No account with this email." : "No account with this phone number.",
      code: "not_found",
    }, { status: 401 });
  }
  if ((u.status ?? "active") !== "active") {
    return Response.json({ error: "This account is blocked. Please contact support.", code: "inactive" }, { status: 401 });
  }
  if (!u.password_hash) {
    return Response.json({ error: "Your account has no password yet. Use “Forgot password” or login with OTP.", code: "no_password" }, { status: 401 });
  }
  if (!checkPassword(password, u.password_hash)) {
    return Response.json({ error: "Wrong password.", code: "bad_password" }, { status: 401 });
  }

  const remember = b.remember === true || b.remember === "1" || b.remember === "on" || b.remember === "true";
  await startSession(u, { remember });
  clearRateLimit(`ulogin:${ip}`);
  return Response.json({ ok: true, user: publicUser(u) });
}
