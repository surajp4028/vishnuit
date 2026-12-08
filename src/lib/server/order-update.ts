import "server-only";
import { after } from "next/server";
import { exec, queryOne } from "@/lib/server/db";
import { nextInvoiceNo } from "@/lib/server/invoice";
import { sendMail } from "@/lib/server/mail";
import { siteUrl } from "@/lib/site";
import { restock } from "@/lib/server/stock";
import { ORDER_LABEL, ORDER_STATUSES, type StatusLog } from "@/lib/order-status";

const parse = <T,>(v: unknown, d: T): T => { if (v == null) return d; if (typeof v === "string") { try { return JSON.parse(v) as T; } catch { return d; } } return v as T; };
const closed = (s: string) => s === "cancelled" || s === "returned";

/**
 * Moves an order to a new status — used by the seller panel and by courier updates (Shiprocket).
 * Keeps stock right (cancel/return adds it back), logs history, issues a credit note when an
 * invoiced order is cancelled, and emails the shopper about the steps that matter to them.
 * Returns false when nothing changed.
 */
export async function setOrderStatus(store: { id: number; name: string; handle: string }, orderId: number, status: string, opts: { mail?: boolean; reason?: string; message?: string } = {}) {
  if (!(ORDER_STATUSES as readonly string[]).includes(status)) return false;
  const o = await queryOne<{ id: number; status: string; items: unknown; status_log: unknown }>("SELECT id, status, items, status_log FROM store_orders WHERE id=? AND store_id=?", [orderId, store.id]);
  if (!o || o.status === status) return false;
  // Only one writer wins if the seller and a courier update land together.
  const log = parse<StatusLog>(o.status_log, []);
  const entry: StatusLog[number] = { s: status, at: new Date().toISOString() };
  if (opts.reason) entry.reason = opts.reason.slice(0, 40);
  if (opts.message) entry.message = opts.message.slice(0, 500);
  log.push(entry);
  const r = await exec("UPDATE store_orders SET status=?, status_log=? WHERE id=? AND status=?", [status, JSON.stringify(log.slice(-30)), orderId, o.status]);
  if (!r.affectedRows) return false;
  if (closed(status) !== closed(o.status)) await restock(parse(o.items, []), store.id, closed(status) ? 1 : -1);
  // Cancelled/returned after an invoice was issued → a credit note in its own consecutive series (Sec 34 CGST Act).
  if (closed(status)) {
    const cn = await queryOne<{ invoice_no: string | null; credit_note_no: string | null }>("SELECT invoice_no, credit_note_no FROM store_orders WHERE id=?", [orderId]);
    if (cn?.invoice_no && !cn.credit_note_no) await exec("UPDATE store_orders SET credit_note_no=?, credit_note_at=NOW() WHERE id=? AND credit_note_no IS NULL", [await nextInvoiceNo(`cn:store:${store.id}`, "CN"), orderId]);
  }
  // Email on every meaningful status step (incl. processing / packed) so the shopper stays in the loop.
  if (opts.mail !== false && ["confirmed", "processing", "packed", "shipped", "out_for_delivery", "delivered", "cancelled", "return_requested", "returned"].includes(status)) {
    after(() => mailStatus(store, orderId, status).catch(() => {}));
  }
  return true;
}

const PAY_MAIL_LABEL: Record<string, string> = {
  pending: "Payment pending",
  paid: "Paid",
  verified: "Payment verified",
  failed: "Payment failed",
  refunded: "Refunded",
};

/** Email the shopper when the seller changes payment status. */
export async function setOrderPayStatus(store: { id: number; name: string; handle: string }, orderId: number, payStatus: string, opts: { mail?: boolean } = {}) {
  if (!(Object.keys(PAY_MAIL_LABEL).includes(payStatus))) return false;
  const o = await queryOne<{ id: number; pay_status: string }>("SELECT id, pay_status FROM store_orders WHERE id=? AND store_id=?", [orderId, store.id]);
  if (!o || o.pay_status === payStatus) return false;
  const r = await exec("UPDATE store_orders SET pay_status=? WHERE id=? AND pay_status=?", [payStatus, orderId, o.pay_status]);
  if (!r.affectedRows) return false;
  if (opts.mail !== false) after(() => mailPay(store, orderId, payStatus).catch(() => {}));
  return true;
}

async function mailStatus(store: { name: string; handle: string }, id: number, st: string) {
  const row = await queryOne<{ email: string | null; name: string; order_no: string; tracking: unknown }>("SELECT email, name, order_no, tracking FROM store_orders WHERE id=?", [id]);
  if (!row?.email) return;
  const esc = (v: unknown) => String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);
  const t = parse<{ courier?: string; number?: string; url?: string } | null>(row.tracking, null);
  const link = `${siteUrl()}/catalog/@${store.handle}/account`;
  const line = st === "cancelled" ? "Your order has been cancelled. If you paid online, the store will process your refund."
    : st === "delivered" ? "Your order has been delivered. We hope you love it!"
    : st === "return_requested" ? "We received your return request. The store will review it shortly."
    : st === "returned" ? "Your return has been accepted. If you paid online, the store will process your refund."
    : st === "processing" ? "Your order is being prepared."
    : st === "packed" ? "Your order has been packed and will ship soon."
    : `Your order is now <b>${ORDER_LABEL[st]}</b>.`;
  await sendMail({
    to: row.email,
    subject: `${ORDER_LABEL[st]}: order ${row.order_no} — ${store.name}`,
    text: `Hi ${row.name}, order ${row.order_no} is now ${ORDER_LABEL[st]}.${t?.number ? ` ${t.courier || "Courier"} AWB ${t.number}${t.url ? ` ${t.url}` : ""}.` : ""} Track: ${link}`,
    html: `<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:24px auto;border:1px solid #e6e8ef;border-radius:16px;overflow:hidden"><div style="background:#0a0f1f;color:#fff;padding:20px 24px"><div style="font-size:12px;letter-spacing:2px;color:#f5c542">${esc(store.name)}</div><div style="font-size:20px;font-weight:700;margin-top:4px">Order ${esc(row.order_no)} · ${ORDER_LABEL[st]}</div></div><div style="padding:20px 24px;font-size:14px;color:#222"><p>Hi ${esc(row.name)},</p><p>${line}</p>${t?.number ? `<p>Courier: <b>${esc(t.courier || "—")}</b> · AWB <b>${esc(t.number)}</b>${t.url ? ` · <a href="${esc(t.url)}">Track package</a>` : ""}</p>` : ""}<p><a href="${link}" style="background:#0a0f1f;color:#fff;text-decoration:none;padding:10px 18px;border-radius:999px">View my order</a></p></div></div>`,
  });
}

async function mailPay(store: { name: string; handle: string }, id: number, payStatus: string) {
  const row = await queryOne<{ email: string | null; name: string; order_no: string }>("SELECT email, name, order_no FROM store_orders WHERE id=?", [id]);
  if (!row?.email) return;
  const esc = (v: unknown) => String(v ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);
  const label = PAY_MAIL_LABEL[payStatus] ?? payStatus;
  const link = `${siteUrl()}/catalog/@${store.handle}/account`;
  await sendMail({
    to: row.email,
    subject: `${label}: order ${row.order_no} — ${store.name}`,
    text: `Hi ${row.name}, payment for order ${row.order_no} is now ${label}. Track: ${link}`,
    html: `<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:24px auto;border:1px solid #e6e8ef;border-radius:16px;overflow:hidden"><div style="background:#0a0f1f;color:#fff;padding:20px 24px"><div style="font-size:12px;letter-spacing:2px;color:#f5c542">${esc(store.name)}</div><div style="font-size:20px;font-weight:700;margin-top:4px">Order ${esc(row.order_no)} · ${esc(label)}</div></div><div style="padding:20px 24px;font-size:14px;color:#222"><p>Hi ${esc(row.name)},</p><p>Payment status for your order is now <b>${esc(label)}</b>.</p><p><a href="${link}" style="background:#0a0f1f;color:#fff;text-decoration:none;padding:10px 18px;border-radius:999px">View my order</a></p></div></div>`,
  });
}
