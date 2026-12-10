"use client";
import { safeNextPath } from "@/lib/safe-next";
import { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { ArrowRight, Eye, EyeOff, Loader2, Lock, Mail, Phone, ShieldCheck } from "lucide-react";
import { cn } from "@/lib/utils";

export const field = "w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]";
const btn = "flex w-full items-center justify-center gap-2 rounded-pill bg-foreground py-3.5 text-sm font-bold text-background transition hover:opacity-90 disabled:opacity-60";

export function AuthCard({ title, subtitle, children }: { title: string; subtitle: string; children: React.ReactNode }) {
  return (
    <section className="relative isolate px-4 pt-32 pb-20 md:pt-40">
      <div className="pointer-events-none absolute -top-40 left-1/2 -z-10 h-[520px] w-[900px] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(59,130,246,0.14),transparent)] blur-2xl" />
      <div className="mx-auto w-full max-w-md rounded-[2rem] border border-border bg-card p-6 shadow-[0_40px_90px_-50px_rgba(10,15,31,.45)] sm:p-9">
        <h1 className="font-display text-3xl font-extrabold tracking-tight">{title}</h1>
        <p className="mt-1.5 text-sm text-muted">{subtitle}</p>
        <div className="mt-7">{children}</div>
      </div>
    </section>
  );
}

const GOOGLE_ERR: Record<string, string> = {
  google: "Google sign-in didn't complete. Please try again.",
  google_email: "Your Google account email isn't verified.",
  google_off: "Google sign-in isn't available right now.",
  blocked: "This account is blocked. Please contact us.",
};

/** "Continue with Google" — only shown when Google sign-in is configured. */
export function GoogleButton({ next, on }: { next: string; on?: boolean }) {
  if (!on) return null;
  return (
    <>
      <a href={`/api/account/google?next=${encodeURIComponent(next)}`} className="flex w-full items-center justify-center gap-3 rounded-pill border border-border bg-background py-3.5 text-sm font-semibold transition hover:border-foreground/30 hover:bg-foreground/[.03]">
        <svg viewBox="0 0 48 48" className="size-5" aria-hidden><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
        Continue with Google
      </a>
      <div className="flex items-center gap-3 text-xs text-muted"><span className="h-px flex-1 bg-border" />or<span className="h-px flex-1 bg-border" /></div>
    </>
  );
}

function Err({ msg, altLogin, altLabel }: { msg: string; altLogin?: string; altLabel?: string }) {
  if (!msg) return null;
  if (altLogin) {
    const head = msg.replace(/\s*[—–-]\s*use\s+.+$/i, "").trim() || msg;
    return (
      <p className="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500">
        {head} — <Link href={altLogin} className="font-semibold underline underline-offset-2">{altLabel || "Seller login"}</Link>
      </p>
    );
  }
  return <p className="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500">{msg}</p>;
}

function Password({ name = "password", placeholder = "Password", autoComplete = "current-password" }: { name?: string; placeholder?: string; autoComplete?: string }) {
  const [show, setShow] = useState(false);
  return (
    <div className="relative">
      <input name={name} type={show ? "text" : "password"} required minLength={8} placeholder={placeholder} autoComplete={autoComplete} className={cn(field, "pr-12")} />
      <button type="button" onClick={() => setShow((s) => !s)} aria-label="Show password" className="absolute top-1/2 right-3 -translate-y-1/2 p-1 text-muted">
        {show ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
      </button>
    </div>
  );
}

async function post(url: string, body: unknown) {
  const r = await fetch(url, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) });
  const j = await r.json().catch(() => ({}));
  return { ok: r.ok, ...j } as { ok: boolean; error?: string; code?: string; alt_login?: string; alt_label?: string };
}

const safeNext = (n: string | null, fallback = "/account") => safeNextPath(n, fallback);

/** `base` = a store's path (/catalog/@handle): keeps login/register inside that store and returns there. */
export function LoginForm({ base, google }: { base?: string; google?: boolean } = {}) {
  const sp = useSearchParams();
  const router = useRouter();
  const next = safeNext(sp.get("next"), base == null ? "/account" : base || "/");
  const registerHref = base != null ? `${base}/register?next=${encodeURIComponent(next)}` : `/register${next !== "/account" ? `?next=${encodeURIComponent(next)}` : ""}`;
  const [mode, setMode] = useState<"password" | "otp">("password");
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const [errAlt, setErrAlt] = useState<{ href: string; label: string } | null>(null);
  const [otpId, setOtpId] = useState("");
  const [sent, setSent] = useState(false);
  const [idVal, setIdVal] = useState("");
  const urlErr = GOOGLE_ERR[sp.get("error") ?? ""] ?? "";

  async function onPassword(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr(""); setErrAlt(null); setBusy(true);
    const fd = new FormData(e.currentTarget);
    const id = String(fd.get("id") ?? idVal).trim();
    setIdVal(id);
    const d: Record<string, string | boolean> = {
      id,
      password: String(fd.get("password") ?? ""),
      remember: fd.get("remember") === "on" || fd.get("remember") === "1",
    };
    const r = await post("/api/account/login", d);
    setBusy(false);
    if (r.ok) { router.replace(next); router.refresh(); return; }
    setErr(r.error || "Could not log in.");
    if (r.code === "wrong_role" && r.alt_login) setErrAlt({ href: r.alt_login, label: r.alt_label || "Seller login" });
  }
  async function sendOtp() {
    setErr(""); setBusy(true);
    const r = await post("/api/account/otp/send", { id: otpId });
    setBusy(false);
    if (r.ok) setSent(true); else setErr(r.error || "Could not send OTP.");
  }
  async function onOtp(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr(""); setBusy(true);
    const code = String(new FormData(e.currentTarget).get("code") ?? "");
    const r = await post("/api/account/otp/verify", { id: otpId, code });
    setBusy(false);
    if (r.ok) { router.replace(next); router.refresh(); } else setErr(r.error || "Wrong code.");
  }

  return (
    <div className="space-y-5">
      <Err msg={urlErr} />
      <GoogleButton next={next} on={google} />
      <div className="grid grid-cols-2 rounded-pill border border-border bg-background p-1 text-sm font-semibold">
        {(["password", "otp"] as const).map((m) => (
          <button key={m} onClick={() => { setMode(m); setErr(""); }} className={cn("rounded-pill py-2.5 transition", mode === m ? "bg-foreground text-background" : "text-muted")}>
            {m === "password" ? "Password" : "OTP"}
          </button>
        ))}
      </div>
      {mode === "password" ? (
        <form method="post" onSubmit={onPassword} className="space-y-4" data-login-form>
          <input name="id" required placeholder="Email or mobile number" autoComplete="username" className={field} value={idVal} onChange={(e) => setIdVal(e.target.value)} />
          <Password />
          <div className="flex items-center justify-between gap-3">
            <label className="flex cursor-pointer items-center gap-2 text-sm text-muted">
              <input type="checkbox" name="remember" value="1" defaultChecked className="size-4 rounded border-border accent-foreground" />
              Remember me
            </label>
            <Link href="/forgot-password" className="text-sm font-medium text-accent hover:underline">Forgot password?</Link>
          </div>
          <Err msg={err} altLogin={errAlt?.href} altLabel={errAlt?.label} />
          <button type="submit" disabled={busy} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <>Log in <ArrowRight className="size-4" /></>}</button>
        </form>
      ) : (
        <form onSubmit={onOtp} className="space-y-4">
          <input value={otpId} onChange={(e) => setOtpId(e.target.value.trim())} required placeholder="Mobile number or email" autoComplete="username" className={field} disabled={sent} />
          <p className="-mt-2 text-xs text-muted">{sent ? `Code sent to ${otpId}. It's valid for 10 minutes.` : "We'll send a 6-digit code by SMS or email."}</p>
          {sent && <input name="code" inputMode="numeric" autoComplete="one-time-code" required maxLength={6} placeholder="6-digit OTP" className={cn(field, "text-center text-lg font-bold tracking-[.5em]")} />}
          <Err msg={err} />
          {sent ? (
            <>
              <button disabled={busy} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <>Verify & log in <ArrowRight className="size-4" /></>}</button>
              <button type="button" onClick={() => { setSent(false); setErr(""); }} className="w-full text-sm text-muted hover:text-foreground">Change mobile / email</button>
            </>
          ) : (
            <button type="button" disabled={busy || otpId.length < 6} onClick={sendOtp} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <><Phone className="size-4" /> Send OTP</>}</button>
          )}
        </form>
      )}
      <p className="text-center text-sm text-muted">New here? <Link href={registerHref} className="font-semibold text-foreground hover:underline">Create an account</Link></p>
    </div>
  );
}

export function RegisterForm({ base, google }: { base?: string; google?: boolean } = {}) {
  const sp = useSearchParams();
  const router = useRouter();
  const next = safeNext(sp.get("next"), base == null ? "/account" : base || "/");
  const storeHandle = base?.match(/\/@([^/?#]+)/)?.[1] ?? "";
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const [exists, setExists] = useState(false);
  async function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr(""); setExists(false); setBusy(true);
    const body = Object.fromEntries(new FormData(e.currentTarget));
    if (storeHandle) body.store = storeHandle;
    const r = await post("/api/account/register", body);
    setBusy(false);
    if (r.ok) { router.replace(next); router.refresh(); return; }
    setErr(r.error || "Could not create account."); setExists(r.code === "exists");
  }
  return (
    <form onSubmit={onSubmit} className="space-y-4">
      <GoogleButton next={next} on={google} />
      <input name="name" required placeholder="Full name" autoComplete="name" className={field} />
      <input name="email" type="email" required placeholder="Email" autoComplete="email" className={field} />
      <div className="flex gap-2">
        <span className="grid place-items-center rounded-xl border border-border bg-background px-3.5 text-sm font-semibold">+91</span>
        <input name="phone" inputMode="numeric" required maxLength={10} placeholder="Mobile number" autoComplete="tel-national" className={field} />
      </div>
      <Password placeholder="Create password (8+ characters)" autoComplete="new-password" />
      <Err msg={err} />
      {exists && <Link href="/forgot-password" className="block text-center text-sm font-semibold text-accent hover:underline">Set / reset my password →</Link>}
      <button disabled={busy} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <>Create account <ArrowRight className="size-4" /></>}</button>
      <p className="flex items-center justify-center gap-1.5 text-xs text-muted"><ShieldCheck className="size-3.5 text-emerald-500" /> Your details are private and never shared.</p>
      <p className="text-center text-sm text-muted">Already have an account? <Link href={base != null ? `${base}/login?next=${encodeURIComponent(next)}` : "/login"} className="font-semibold text-foreground hover:underline">Log in</Link></p>
    </form>
  );
}

export function ForgotForm() {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const [email, setEmail] = useState("");
  const [sent, setSent] = useState(false);
  const [cooldown, setCooldown] = useState(0);

  useEffect(() => {
    if (cooldown <= 0) return;
    const t = window.setTimeout(() => setCooldown((c) => c - 1), 1000);
    return () => window.clearTimeout(t);
  }, [cooldown]);

  async function sendOtp(e?: React.FormEvent) {
    e?.preventDefault();
    setErr(""); setBusy(true);
    const r = await post("/api/account/forgot", { email });
    setBusy(false);
    if (!r.ok) return setErr(r.error || "Could not send OTP.");
    setSent(true);
    setCooldown(30);
  }

  async function onReset(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr("");
    const f = new FormData(e.currentTarget);
    if (f.get("password") !== f.get("confirm")) return setErr("Passwords don't match.");
    setBusy(true);
    const r = await post("/api/account/reset", { email, code: f.get("code"), password: f.get("password") });
    setBusy(false);
    if (r.ok) { router.replace("/account"); router.refresh(); } else setErr(r.error || "Could not reset password.");
  }

  if (!sent) {
    return (
      <form onSubmit={sendOtp} className="space-y-4">
        <input name="email" type="email" required value={email} onChange={(e) => setEmail(e.target.value.trim())} placeholder="Your email" autoComplete="email" className={field} />
        <p className="-mt-2 text-xs text-muted">We&apos;ll email a 6-digit OTP. Enter it here to set a new password.</p>
        <Err msg={err} />
        <button disabled={busy || email.length < 5} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <><Mail className="size-4" /> Send OTP</>}</button>
        <p className="text-center text-sm text-muted">Only have a mobile number? <Link href="/login" className="font-semibold text-foreground hover:underline">Login with OTP</Link></p>
      </form>
    );
  }

  return (
    <form onSubmit={onReset} className="space-y-4">
      <p className="rounded-xl bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700">If an account exists for <b className="text-foreground">{email}</b>, a 6-digit OTP is on its way (valid 10 minutes). Check spam too.</p>
      <input name="code" inputMode="numeric" autoComplete="one-time-code" required maxLength={6} placeholder="6-digit OTP" className={cn(field, "text-center text-lg font-bold tracking-[.5em]")} />
      <Password placeholder="New password (8+ characters)" autoComplete="new-password" />
      <Password name="confirm" placeholder="Confirm new password" autoComplete="new-password" />
      <Err msg={err} />
      <button disabled={busy} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <><Lock className="size-4" /> Save new password</>}</button>
      <div className="flex flex-col gap-2 text-center text-sm">
        <button type="button" disabled={busy || cooldown > 0} onClick={() => sendOtp()} className="font-semibold text-accent hover:underline disabled:opacity-50">
          {cooldown > 0 ? `Resend OTP in ${cooldown}s` : "Resend OTP"}
        </button>
        <button type="button" onClick={() => { setSent(false); setErr(""); }} className="text-muted hover:text-foreground">Change email</button>
        <Link href="/login" className="font-semibold text-foreground hover:underline">Back to login</Link>
      </div>
    </form>
  );
}

export function ResetForm() {
  const sp = useSearchParams();
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const email = sp.get("e") || "";
  const token = sp.get("t") || "";
  async function onSubmit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault(); setErr("");
    const f = new FormData(e.currentTarget);
    if (f.get("password") !== f.get("confirm")) return setErr("Passwords don't match.");
    setBusy(true);
    const r = await post("/api/account/reset", { email, token, password: f.get("password") });
    setBusy(false);
    if (r.ok) { router.replace("/account"); router.refresh(); } else setErr(r.error || "Could not reset password.");
  }
  if (!email || !token) {
    return (
      <div className="space-y-4 text-center">
        <p className="text-sm text-muted">This reset link is incomplete. Request a new OTP instead.</p>
        <Link href="/forgot-password" className="inline-block text-sm font-semibold text-accent hover:underline">Send password OTP</Link>
      </div>
    );
  }
  return (
    <form onSubmit={onSubmit} className="space-y-4">
      <Password placeholder="New password (8+ characters)" autoComplete="new-password" />
      <Password name="confirm" placeholder="Confirm new password" autoComplete="new-password" />
      <Err msg={err} />
      <button disabled={busy} className={btn}>{busy ? <Loader2 className="size-4 animate-spin" /> : <><Lock className="size-4" /> Save password</>}</button>
    </form>
  );
}
