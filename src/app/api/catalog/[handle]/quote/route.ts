import { getStoreByHandle, quoteOrder } from "@/lib/server/catalog";
import { priceCart } from "@/lib/server/cart-pricing";
import { GST_STATES } from "@/lib/gst-states";
import { applyCoupon, couponSummary, couponUses, dbDate, hydrateCoupon } from "@/lib/server/store-coupons";
import { query } from "@/lib/server/db";
import { normPhone } from "@/lib/server/users";

/**
 * Live checkout total from the server: today's prices from the database, stock, delivery and GST —
 * exactly what the order will charge, so the UPI amount and the bill always match.
 */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string }> }) {
  const store = await getStoreByHandle((await params).handle);
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
  const b = (await req.json().catch(() => ({}))) as { items?: unknown; state?: unknown; method?: unknown; coupon?: unknown; phone?: unknown; pincode?: unknown; city?: unknown };
  const priced = await priceCart(store, b.items);
  if ("error" in priced) return Response.json({ error: priced.error }, { status: priced.status });
  const state = GST_STATES.some(([c]) => c === b.state) ? String(b.state) : null;
  const method = b.method === "upi" || b.method === "razorpay" ? b.method : "cod";
  const dest = {
    state,
    pincode: String(b.pincode ?? "").replace(/\D/g, "").slice(0, 6) || null,
    city: typeof b.city === "string" ? b.city.trim().slice(0, 80) : null,
  };
  // Coupon (optional): a bad code never blocks the quote — it comes back as couponError and the bill has no discount.
  const applied = b.coupon ? await applyCoupon(store, b.coupon, priced.items, normPhone(b.phone)) : null;
  const ok = applied && !("error" in applied) ? applied : null;
  const lines = ok ? priced.items.map((i, k) => ({ ...i, off: ok.offs[k] })) : priced.items;
  const quote = quoteOrder(lines, store, state, method, ok ? { code: ok.coupon.code, freeShipping: ok.freeShipping } : null, dest);
  const coupon = ok ? { code: ok.coupon.code, discount: ok.discount, freeShipping: ok.freeShipping, summary: couponSummary(ok.coupon) } : null;
  // Offers the seller chose to show at checkout (live, in date, not used up).
  const now = new Date();
  const shown = (await query<Record<string, unknown>>("SELECT * FROM store_coupons WHERE store_id=? AND active=1 AND show_on_store=1 ORDER BY id DESC LIMIT 10", [store.id])).map(hydrateCoupon)
    .filter((c) => (!c.starts_at || dbDate(c.starts_at)! <= now) && (!c.ends_at || dbDate(c.ends_at)! >= now));
  const offers = [];
  for (const c of shown) if (c.usage_limit == null || (await couponUses(store.id, c.code)) < c.usage_limit) offers.push({ code: c.code, summary: couponSummary(c), firstOrder: c.first_order });
  return Response.json({ quote, coupon, offers, couponError: applied && "error" in applied ? applied.error : null, prices: priced.items.map((i) => ({ id: i.id, variant: i.variant, price: i.price, gst: i.gst_rate })) }, { headers: { "Cache-Control": "no-store" } });
}
