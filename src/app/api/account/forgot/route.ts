import { randomInt } from "node:crypto";
import { headers } from "next/headers";
import { queryOne } from "@/lib/server/db";
import { rateLimit } from "@/lib/server/auth";
import { sendMail } from "@/lib/server/mail";
import { createToken, normEmail, type User } from "@/lib/server/users";

/**
 * Sends a 6-digit password-reset OTP to email.
 * Always answers "ok" so emails can't be probed.
 */
const esc = (v: unknown) => String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);

export async function POST(req: Request) {
  const ip = (await headers()).get("x-forwarded-for")?.split(",")[0]?.trim() || "local";
  if (!rateLimit(`forgot:${ip}`, 5)) return Response.json({ error: "Too many requests. Please try again later." }, { status: 429 });
  const b = (await req.json().catch(() => ({}))) as Record<string, string>;
  const email = normEmail(b.email);
  if (!email) return Response.json({ error: "Please enter a valid email." }, { status: 422 });
  if (!rateLimit(`forgot:${email}`, 4)) return Response.json({ error: "Too many OTP requests for this email. Please wait a few minutes." }, { status: 429 });

  const u = await queryOne<User>("SELECT * FROM users WHERE email=? AND status='active'", [email]);
  if (u) {
    const code = String(randomInt(100000, 999999));
    await createToken("otp", `reset:${email}`, u.id, 10, code);
    const r = await sendMail({
      to: email,
      subject: `${code} is your Vishnu IT Solutions password reset code`,
      text: `Hi ${u.name || "there"},\n\nYour password reset code is ${code}. It is valid for 10 minutes.\n\nIf you didn't ask for this, ignore this email.`,
      html: `<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:24px auto;border:1px solid #e6e8ef;border-radius:16px;overflow:hidden"><div style="background:linear-gradient(135deg,#0a0f1f,#1d4ed8);color:#fff;padding:22px 26px;font-size:20px;font-weight:700">Reset your password</div><div style="padding:22px 26px;font-size:14px;color:#333"><p>Hi ${esc(u.name || "there")},</p><p>Use this code to set a new password for your Vishnu IT Solutions account:</p><p style="font-size:34px;font-weight:800;letter-spacing:10px;margin:18px 0;color:#0a0f1f">${code}</p><p style="color:#667;font-size:12px">Valid for 10 minutes. If you didn't ask for this, you can ignore this email.</p></div></div>`,
    });
    if (!r.ok) {
      console.error("[forgot] email failed:", r.error);
      if (process.env.NODE_ENV !== "production") console.log(`[mail:dev] reset OTP for ${email}: ${code}`);
      else return Response.json({ error: "Could not send the email. Please try again in a moment." }, { status: 503 });
    }
  }
  return Response.json({ ok: true });
}
