import { headers } from "next/headers";
import { rateLimit } from "@/lib/server/auth";
import { getStoreByHandle } from "@/lib/server/catalog";
import { lookupPublicTrack } from "@/lib/server/public-track";

const clean = (v: unknown, max = 120) => (typeof v === "string" ? v.trim().slice(0, max) : "");

/** Guest (or logged-in) order lookup — order ID + phone or email. Masked PII only. */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const store = await getStoreByHandle((await params).handle);
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });

  const ip = (await headers()).get("x-forwarded-for")?.split(",")[0]?.trim() || "local";
  if (!rateLimit(`track:${store.id}:${ip}`, 8, 10 * 60 * 1000)) {
    return Response.json({ error: "Too many lookups. Please wait a few minutes and try again." }, { status: 429 });
  }

  const body = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const orderNo = clean(body.orderNo || body.order_no || body.no, 40).toUpperCase();
  let phone = clean(body.phone, 40);
  let email = clean(body.email, 190).toLowerCase();
  const contact = clean(body.contact, 190);
  if (!phone && !email && contact) {
    if (contact.includes("@")) email = contact.toLowerCase();
    else phone = contact;
  }

  if (!orderNo) return Response.json({ error: "Enter your order ID." }, { status: 422 });
  if (!phone && !email) return Response.json({ error: "Enter the phone or email used at checkout." }, { status: 422 });

  const hit = await lookupPublicTrack({ storeId: store.id, orderNo, phone: phone || undefined, email: email || undefined });
  // Same message whether missing or mismatch — don't leak which field failed.
  if (!hit) {
    return Response.json({ error: "We couldn't find an order with those details. Check the ID and try again." }, { status: 404 });
  }
  return Response.json({ ok: true, order: hit });
}
