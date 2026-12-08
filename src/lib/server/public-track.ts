import { query } from "@/lib/server/db";
import {
  digitsPhone,
  maskAddress,
  maskEmail,
  maskName,
  maskPhone,
  type PublicTrackResult,
} from "@/lib/public-track";

type OrderRow = {
  order_no: string;
  name: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  ship_to: string | null;
  status: string;
  status_log: string | null;
  tracking: string | null;
  ship: string | null;
  items: string | null;
  subtotal: number | string;
  created_at: Date | string;
};

function parseJson<T>(raw: string | null, fallback: T): T {
  if (!raw) return fallback;
  try {
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function phonesMatch(orderPhone: string | null, input: string): boolean {
  const a = digitsPhone(orderPhone ?? "");
  const b = digitsPhone(input);
  if (!a || !b) return false;
  return a.slice(-10) === b.slice(-10);
}

function emailsMatch(orderEmail: string | null, input: string): boolean {
  const a = String(orderEmail ?? "").trim().toLowerCase();
  const b = String(input ?? "").trim().toLowerCase();
  return Boolean(a && b && a === b);
}

export async function lookupPublicTrack(opts: {
  storeId: number;
  orderNo: string;
  phone?: string;
  email?: string;
}): Promise<PublicTrackResult | null> {
  const orderNo = opts.orderNo.trim().toUpperCase();
  if (!orderNo) return null;
  const phone = opts.phone?.trim() ?? "";
  const email = opts.email?.trim() ?? "";
  if (!phone && !email) return null;

  const rows = await query<OrderRow>(
    `SELECT order_no, name, phone, email, address, ship_to, status, status_log, tracking, ship, items, subtotal, created_at
     FROM store_orders WHERE store_id=? AND UPPER(order_no)=? LIMIT 1`,
    [opts.storeId, orderNo],
  );
  const row = rows[0];
  if (!row) return null;

  const okPhone = phone ? phonesMatch(row.phone, phone) : false;
  const okEmail = email ? emailsMatch(row.email, email) : false;
  if (!okPhone && !okEmail) return null;

  const shipTo = parseJson<{ city?: string; pincode?: string } | null>(row.ship_to, null);
  const tracking = parseJson<{ courier?: string; number?: string; url?: string } | null>(row.tracking, null);
  const log = parseJson<{ s: string; at: string }[]>(row.status_log, []);
  const itemsRaw = parseJson<{ name?: string; variant?: string | null; qty?: number; price?: number }[]>(row.items, []);
  const items = itemsRaw.map((it) => ({
    name: String(it.name ?? "Item"),
    variant: it.variant ?? null,
    qty: Number(it.qty) || 1,
    price: Number(it.price) || 0,
  }));

  const created =
    row.created_at instanceof Date
      ? row.created_at.toISOString()
      : new Date(row.created_at).toISOString();

  return {
    no: row.order_no,
    status: row.status || "new",
    at: created,
    subtotal: Number(row.subtotal) || 0,
    items,
    log: Array.isArray(log) ? log : [],
    tracking:
      tracking?.number || tracking?.courier
        ? {
            courier: String(tracking.courier ?? ""),
            number: String(tracking.number ?? ""),
            url: String(tracking.url ?? ""),
          }
        : null,
    etd: row.ship ? String(row.ship) : null,
    phoneMasked: maskPhone(row.phone),
    emailMasked: maskEmail(row.email),
    addressMasked: maskAddress(row.address, shipTo),
    nameMasked: maskName(row.name),
  };
}
