import { requireStoreApi, str } from "@/lib/server/store-auth";
import { encryptSecret } from "@/lib/server/catalog";
import { mainSiteUrl } from "@/lib/server/domains";
import { getSrConfig, newHookKey, pickups, saveSrConfig, srLogin, SrError, walletBalance, type SrConfig } from "@/lib/server/shiprocket";

const fail = (e: unknown) => Response.json({ error: e instanceof SrError ? e.message : "Something went wrong with Shiprocket. Please try again." }, { status: e instanceof SrError ? e.status : 500 });
const hookUrl = (key: string) => `${mainSiteUrl()}/api/hooks/courier/${key}`;

/** What the seller page shows: connection, pickup addresses, wallet, defaults, webhook. Never the password/token. */
async function view(storeId: number, c: SrConfig | null, live = true) {
  if (!c) return { connected: false };
  const base = {
    connected: true, email: c.email, pickup: c.pickup, pickupPin: c.pickupPin, weight: c.weight, l: c.l, b: c.b, h: c.h, auto: c.auto,
    connectedAt: c.connectedAt, hookUrl: hookUrl(c.hook), hookToken: c.hook,
  };
  if (!live) return base; // a settings save: the page keeps the pickups/wallet it already has
  const [locs, wallet] = await Promise.all([pickups(storeId, c).catch(() => null), walletBalance(storeId, c)]);
  return { ...base, pickups: locs, wallet, loginOk: locs !== null };
}

export async function GET() {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  return Response.json(await view(a.store.id, await getSrConfig(a.store.id)));
}

/** Connect (or reconnect) with the Shiprocket API user. */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const email = str(b.email, 190).toLowerCase();
  const password = typeof b.password === "string" ? b.password.slice(0, 200) : "";
  if (!/^\S+@\S+\.\S+$/.test(email) || !password) return Response.json({ error: "Enter the API user's email and password." }, { status: 422 });
  try {
    const token = await srLogin(email, password);
    const old = await getSrConfig(a.store.id);
    const c: SrConfig = {
      email, pass: encryptSecret(password), token: encryptSecret(token), tokenAt: new Date().toISOString(),
      pickup: old?.pickup ?? "", pickupPin: old?.pickupPin ?? "", weight: old?.weight ?? 0.5, l: old?.l ?? 25, b: old?.b ?? 20, h: old?.h ?? 5,
      auto: old?.auto ?? false, hook: old?.hook ?? newHookKey(), connectedAt: new Date().toISOString(),
    };
    // First connect: pick the primary (or only) pickup address for them.
    const locs = await pickups(a.store.id, c).catch(() => []);
    if (!c.pickup && locs.length) { c.pickup = locs[0].name; c.pickupPin = locs[0].pin; }
    await saveSrConfig(a.store.id, c);
    return Response.json(await view(a.store.id, c));
  } catch (e) { return fail(e); }
}

/** Save defaults: pickup address, package size/weight, auto-push. */
export async function PATCH(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const c = await getSrConfig(a.store.id);
  if (!c) return Response.json({ error: "Connect Shiprocket first." }, { status: 409 });
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const n = (v: unknown, min: number, max: number) => { const x = Math.round((Number(v) || 0) * 1000) / 1000; return x >= min && x <= max ? x : null; };
  if (b.pickup !== undefined) {
    const name = str(b.pickup, 120);
    const locs = await pickups(a.store.id, c).catch(() => null);
    const hit = locs?.find((p) => p.name === name);
    if (!hit) return Response.json({ error: "That pickup address isn't in your Shiprocket account." }, { status: 422 });
    c.pickup = hit.name; c.pickupPin = hit.pin;
  }
  if (b.weight !== undefined) { const w = n(b.weight, 0.01, 50); if (w === null) return Response.json({ error: "Weight per item should be 0.01–50 kg." }, { status: 422 }); c.weight = w; }
  for (const k of ["l", "b", "h"] as const) if (b[k] !== undefined) { const v = n(b[k], 0.6, 300); if (v === null) return Response.json({ error: "Box size should be 0.6–300 cm." }, { status: 422 }); c[k] = v; }
  if (b.auto !== undefined) c.auto = Boolean(b.auto);
  if (b.newHook) c.hook = newHookKey();
  await saveSrConfig(a.store.id, c);
  return Response.json(await view(a.store.id, c, false));
}

export async function DELETE() {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  await saveSrConfig(a.store.id, null);
  return Response.json({ connected: false });
}
