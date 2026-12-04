"use client";
import { useEffect, useState } from "react";
import { Check, Copy, ExternalLink, Loader2, Plug, RefreshCw, Unplug, Wallet } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, btnLight, card, inr, input } from "@/components/store/ui";

type Pickup = { name: string; pin: string; city: string; address: string; verified: boolean };
type View = {
  connected: boolean; email?: string; pickup?: string; pickupPin?: string; weight?: number; l?: number; b?: number; h?: number; auto?: boolean;
  pickups?: Pickup[] | null; wallet?: number | null; hookUrl?: string; hookToken?: string; loginOk?: boolean;
};

function CopyRow({ label, value }: { label: string; value: string }) {
  const [done, setDone] = useState(false);
  return (
    <div>
      <p className="mb-1 text-xs font-semibold text-muted">{label}</p>
      <div className="flex items-center gap-2 rounded-xl border border-border bg-background px-3 py-2">
        <code className="flex-1 truncate text-xs">{value}</code>
        <button type="button" onClick={() => { navigator.clipboard.writeText(value); setDone(true); setTimeout(() => setDone(false), 1500); }} className="inline-flex shrink-0 items-center gap-1 rounded-full bg-foreground/5 px-2.5 py-1 text-xs font-semibold">
          {done ? <Check className="size-3.5" /> : <Copy className="size-3.5" />} {done ? "Copied" : "Copy"}
        </button>
      </div>
    </div>
  );
}

export function ShiprocketSettings() {
  const [v, setV] = useState<View | null>(null);
  const [email, setEmail] = useState("");
  const [pass, setPass] = useState("");
  const [busy, setBusy] = useState("");
  const [err, setErr] = useState("");
  const [msg, setMsg] = useState("");
  const [box, setBox] = useState({ weight: "0.5", l: "25", b: "20", h: "5" });

  const load = async () => {
    const r = await api<View>("/api/store/shiprocket", "GET");
    if (r.ok) { setV(r.data); if (r.data.connected) setBox({ weight: String(r.data.weight), l: String(r.data.l), b: String(r.data.b), h: String(r.data.h) }); }
    else setErr(r.data.error || "Couldn't load");
  };
  useEffect(() => { load(); }, []);

  async function run(key: string, fn: () => Promise<{ ok: boolean; data: View & { error?: string } }>, okMsg = "") {
    setBusy(key); setErr(""); setMsg("");
    const r = await fn();
    setBusy("");
    if (!r.ok) { setErr(r.data.error || "Something went wrong"); return false; }
    setV((p) => ({ ...p, ...r.data, pickups: r.data.pickups ?? p?.pickups, wallet: r.data.wallet ?? p?.wallet }));
    if (okMsg) setMsg(okMsg);
    return true;
  }

  if (!v) return <div className={cn(card, "grid place-items-center p-10")}><Loader2 className="size-6 animate-spin text-muted" /></div>;

  const status = err ? <p className="rounded-xl bg-red-500/10 px-3 py-2 text-sm font-medium text-red-600">{err}</p> : msg ? <p className="rounded-xl bg-emerald-500/10 px-3 py-2 text-sm font-medium text-emerald-700">{msg}</p> : null;

  if (!v.connected) {
    return (
      <div className="grid gap-5 lg:grid-cols-[1fr_.9fr]">
        <form onSubmit={(e) => { e.preventDefault(); run("connect", () => api<View>("/api/store/shiprocket", "POST", { email, password: pass }), "Connected to Shiprocket.").then((ok) => ok && setPass("")); }} className={cn(card, "space-y-4 p-5")}>
          <p className="flex items-center gap-2 font-display text-lg font-bold"><Plug className="size-5" /> Connect Shiprocket</p>
          <div><label className="mb-1 block text-sm font-semibold">API user email</label><input className={input} type="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="api@yourbrand.com" autoComplete="off" required /></div>
          <div><label className="mb-1 block text-sm font-semibold">API user password</label><input className={input} type="password" value={pass} onChange={(e) => setPass(e.target.value)} autoComplete="new-password" required /></div>
          {status}
          <button disabled={busy === "connect"} className={btnDark}>{busy === "connect" ? <Loader2 className="size-4 animate-spin" /> : <Plug className="size-4" />} Connect</button>
          <p className="text-xs text-muted">The password is stored encrypted and is only used to talk to Shiprocket for your store.</p>
        </form>
        <div className={cn(card, "space-y-3 p-5 text-sm")}>
          <p className="font-display text-lg font-bold">How to get the API user</p>
          <ol className="list-decimal space-y-2 pl-5 text-muted">
            <li>Log in to <a className="font-semibold text-foreground underline" href="https://app.shiprocket.in" target="_blank" rel="noopener noreferrer">app.shiprocket.in</a>.</li>
            <li>Go to <b className="text-foreground">Settings → API → Add New API User</b>.</li>
            <li>Use a <b className="text-foreground">different email</b> from your Shiprocket login (e.g. api@yourbrand.com), give it access to Orders, Shipments and Settings, and allow buyer details.</li>
            <li>Copy the password Shiprocket shows (it's shown only once) and paste both here.</li>
            <li>Make sure you have at least one <b className="text-foreground">pickup address</b> and some money in your Shiprocket <b className="text-foreground">wallet</b> — courier charges are paid from it.</li>
          </ol>
          <p className="rounded-xl bg-amber-500/10 px-3 py-2 text-xs text-amber-700">Your normal Shiprocket login won't work here — it has to be the API user.</p>
        </div>
      </div>
    );
  }

  const save = (body: Record<string, unknown>, okMsg = "Saved.") => run("save", () => api<View>("/api/store/shiprocket", "PATCH", body), okMsg);

  return (
    <div className="space-y-5">
      <div className={cn(card, "flex flex-wrap items-center gap-4 p-5")}>
        <span className="grid size-11 place-items-center rounded-2xl bg-emerald-500/10 text-emerald-600"><Check className="size-5" /></span>
        <div className="min-w-0 flex-1">
          <p className="font-semibold">Connected{v.loginOk === false && <span className="ml-2 rounded-full bg-red-500/10 px-2 py-0.5 text-[11px] font-bold text-red-600">Login failing — reconnect</span>}</p>
          <p className="truncate text-sm text-muted">{v.email}</p>
        </div>
        {v.wallet != null && <div className="flex items-center gap-2 rounded-2xl bg-foreground/[.04] px-4 py-2.5"><Wallet className="size-4 text-muted" /><div><p className="text-[11px] font-semibold text-muted">Shiprocket wallet</p><p className={cn("font-display font-bold", v.wallet < 200 && "text-red-600")}>{inr(v.wallet)}</p></div></div>}
        <a href="https://app.shiprocket.in/seller/orders/new" target="_blank" rel="noopener noreferrer" className={btnLight}><ExternalLink className="size-4" /> Open Shiprocket</a>
      </div>
      {v.wallet != null && v.wallet < 200 && <p className="rounded-xl bg-amber-500/10 px-3 py-2 text-sm text-amber-700">Low wallet balance — recharge in Shiprocket, or couriers can't be booked.</p>}
      {status}

      <div className="grid gap-5 lg:grid-cols-2">
        <div className={cn(card, "space-y-3 p-5")}>
          <p className="font-display text-lg font-bold">Pickup address</p>
          <p className="text-sm text-muted">Where the courier collects parcels. Add or edit addresses in Shiprocket → Settings → Pickup Addresses.</p>
          {v.pickups === null ? <p className="text-sm text-red-600">Couldn't load pickup addresses from Shiprocket.</p> : v.pickups && v.pickups.length === 0 ? <p className="rounded-xl bg-amber-500/10 px-3 py-2 text-sm text-amber-700">No pickup address in your Shiprocket account yet. Add one there, then refresh this page.</p> : (
            <div className="space-y-2">
              {(v.pickups ?? []).map((p) => (
                <button key={p.name} type="button" onClick={() => p.name !== v.pickup && save({ pickup: p.name }, "Pickup address saved.")} className={cn("flex w-full items-start gap-3 rounded-2xl border p-3 text-left text-sm", p.name === v.pickup ? "border-foreground bg-foreground/[.04]" : "border-border")}>
                  <span className={cn("mt-0.5 grid size-5 shrink-0 place-items-center rounded-full border-2", p.name === v.pickup ? "border-foreground bg-foreground text-background" : "border-border")}>{p.name === v.pickup && <Check className="size-3" />}</span>
                  <span className="min-w-0"><b>{p.name}</b>{!p.verified && <span className="ml-2 text-[11px] font-semibold text-amber-600">phone not verified</span>}<span className="block truncate text-muted">{p.address}, {p.city} - {p.pin}</span></span>
                </button>
              ))}
            </div>
          )}
        </div>

        <div className={cn(card, "space-y-3 p-5")}>
          <p className="font-display text-lg font-bold">Default package</p>
          <p className="text-sm text-muted">For products that don't have their own weight/size (Products → Shipping). You can still change the parcel on each order before pushing.</p>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {([["weight", "Weight / item (kg)"], ["l", "Length (cm)"], ["b", "Width (cm)"], ["h", "Height (cm)"]] as const).map(([k, l]) => (
              <label key={k} className="text-xs font-semibold text-muted">{l}<input className={cn(input, "mt-1 px-3 py-2.5")} inputMode="decimal" value={box[k]} onChange={(e) => setBox({ ...box, [k]: e.target.value })} /></label>
            ))}
          </div>
          <p className="text-xs text-muted">Courier charge uses the higher of actual weight and volume weight (L×W×H ÷ 5000). A T-shirt is usually 0.3 kg; a hoodie 0.6 kg.</p>
          <button type="button" disabled={busy === "save"} onClick={() => save({ weight: Number(box.weight), l: Number(box.l), b: Number(box.b), h: Number(box.h) }, "Package defaults saved.")} className={btnDark}>Save package</button>
        </div>
      </div>

      <div className={cn(card, "flex items-start justify-between gap-4 p-5")}>
        <div>
          <p className="font-display text-lg font-bold">Push new orders automatically</p>
          <p className="mt-1 text-sm text-muted">COD orders go to Shiprocket as soon as they're placed; online/UPI orders once the payment is received. You still choose the courier — in the order here or in Shiprocket.</p>
        </div>
        <button type="button" role="switch" aria-checked={!!v.auto} onClick={() => save({ auto: !v.auto }, v.auto ? "Auto-push turned off." : "Auto-push turned on.")} className={cn("relative h-7 w-12 shrink-0 rounded-full transition", v.auto ? "bg-emerald-500" : "bg-foreground/15")}>
          <span className={cn("absolute top-1 size-5 rounded-full bg-white shadow transition-all", v.auto ? "left-6" : "left-1")} />
        </button>
      </div>

      <div className={cn(card, "space-y-3 p-5")}>
        <p className="font-display text-lg font-bold">Live tracking updates (webhook)</p>
        <p className="text-sm text-muted">So orders move to Shipped → Out for delivery → Delivered by themselves and the customer gets emails. One-time setup:</p>
        <ol className="list-decimal space-y-1 pl-5 text-sm text-muted">
          <li>In Shiprocket go to <b className="text-foreground">Settings → API → Webhooks</b>.</li>
          <li>Paste the URL and the token below, turn the webhook on, and save.</li>
        </ol>
        {v.hookUrl && <CopyRow label="Webhook URL" value={v.hookUrl} />}
        {v.hookToken && <CopyRow label="Security token (x-api-key)" value={v.hookToken} />}
        <p className="text-xs text-muted">Without the webhook you can still tap “Refresh tracking” on any order.</p>
      </div>

      <div className="flex flex-wrap gap-2">
        <button type="button" onClick={() => { setV({ connected: false }); setEmail(v.email ?? ""); }} className={btnLight}><RefreshCw className="size-4" /> Change API user</button>
        <button type="button" onClick={() => confirm("Disconnect Shiprocket? Orders already in Shiprocket stay there.") && run("off", () => api<View>("/api/store/shiprocket", "DELETE"), "Disconnected.")} className={cn(btnLight, "text-red-600")}><Unplug className="size-4" /> Disconnect</button>
      </div>
    </div>
  );
}
