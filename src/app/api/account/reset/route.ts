import { exec, queryOne } from "@/lib/server/db";
import { consumeToken, hashPassword, normEmail, startSession, type User } from "@/lib/server/users";

/**
 * Set a new password after verifying either:
 * - a 6-digit email OTP (`code`) from /api/account/forgot, or
 * - a legacy email link token (`token`) for older reset emails.
 */
export async function POST(req: Request) {
  const b = (await req.json().catch(() => ({}))) as Record<string, string>;
  const email = normEmail(b.email);
  const password = String(b.password ?? "");
  const code = String(b.code ?? b.token ?? "").trim();
  if (!email || !code) return Response.json({ error: "Enter the OTP from your email." }, { status: 400 });
  if (password.length < 8) return Response.json({ error: "Password must be at least 8 characters." }, { status: 422 });

  // Prefer OTP (current flow). Fall back to long reset-link tokens from older emails.
  let t = await consumeToken("otp", `reset:${email}`, code);
  if (!t) t = await consumeToken("reset", email, code);
  if (!t?.user_id) return Response.json({ error: "That code is wrong or expired. Request a new OTP." }, { status: 400 });

  // New password also signs out every other device.
  await exec("UPDATE users SET password_hash=?, session_ver=session_ver+1 WHERE id=?", [hashPassword(password), t.user_id]);
  const u = await queryOne<User>("SELECT * FROM users WHERE id=?", [t.user_id]);
  if (u) await startSession(u);
  return Response.json({ ok: true });
}
