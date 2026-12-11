import { exec } from "@/lib/server/db";
import { getStoreByHandle } from "@/lib/server/catalog";

/** Store a popup newsletter signup against the existing leads table. */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const { handle } = await params;
  const store = (await getStoreByHandle(handle)) || (await getStoreByHandle(handle.replace(/^@/, "")));
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
  const b = (await req.json().catch(() => ({}))) as { email?: unknown; choice?: unknown; popup?: unknown };
  const email = String(b.email ?? "").trim().toLowerCase().slice(0, 190);
  if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) return Response.json({ error: "Enter a valid email address." }, { status: 422 });
  const choice = String(b.choice ?? "").trim().slice(0, 24);
  const popup = String(b.popup ?? "").trim().slice(0, 40);
  const name = email.split("@")[0]?.slice(0, 120) || "Subscriber";
  try {
    await exec(
      "INSERT INTO leads (name, email, phone, service, message, source, page) VALUES (?, ?, ?, ?, ?, ?, ?)",
      [name, email, "", "popup", choice, `popup:${store.id}`.slice(0, 60), popup],
    );
  } catch (e) {
    console.error("[popup-lead]", (e as Error).message);
    return Response.json({ error: "Could not save this signup." }, { status: 500 });
  }
  return Response.json({ ok: true });
}
