import "server-only";
import { after } from "next/server";
import { exec, queryOne } from "@/lib/server/db";
import { nextInvoiceNo } from "@/lib/server/invoice";
import { sendMail } from "@/lib/server/mail";
import { siteUrl } from "@/lib/site";
import { restock } from "@/lib/server/stock";
import { ORDER_LABEL, ORDER_STATUSES, type StatusLog } from "@/lib/order-status";
import { getStoreByHandle } from "@/lib/server/catalog";
import { orderMailItemsHtml, renderMailTemplate, storeMailVars, templatesForStore } from "@/lib/server/store-mail-templates";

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
  const row = await queryOne<{ email: string | null; name: string; order_no: string; tracking: unknown; items: unknown; items_total: number; shipping: number; discount: number; coupon_code: string | null; subtotal: number; address: string | null }>("SELECT email, name, order_no, tracking, items, items_total, shipping, discount, coupon_code, subtotal, address FROM store_orders WHERE id=?", [id]);
  if (!row?.email) return;
  const full = await getStoreByHandle(store.handle);
  const t = parse<{ courier?: string; number?: string; url?: string } | null>(row.tracking, null);
  const link = `${siteUrl()}/catalog/@${store.handle}/account`;
  const line = st === "cancelled" ? "Your order has been cancelled. If you paid online, the store will process your refund."
    : st === "delivered" ? "Your order has been delivered. We hope you love it!"
    : st === "return_requested" ? "We received your return request. The store will review it shortly."
    : st === "returned" ? "Your return has been accepted. If you paid online, the store will process your refund."
    : st === "processing" ? "Your order is being prepared."
    : st === "packed" ? "Your order has been packed and will ship soon."
    : `Your order is now <b>${ORDER_LABEL[st]}</b>.`;
  const shipBit = t?.number
    ? `<p>Courier: <b>${String(t.courier || "—").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!)}</b> · AWB <b>${String(t.number).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!)}</b>${t.url ? ` · <a href="${String(t.url).replace(/"/g, "&quot;")}">Track package</a>` : ""}</p>`
    : "";
  const first = (row.name || "").trim().split(/\s+/)[0] || "there";
  const vars = {
    ...storeMailVars(full),
    customer_name: row.name || "there",
    customer_first: first,
    order_no: row.order_no,
    status_label: ORDER_LABEL[st] || st,
    track_url: link,
    courier: t?.courier || "",
    awb: t?.number || "",
    tracking_url: t?.url || "",
    ship_block_html: shipBit,
    status_line_html: line,
    order_table_html: await orderMailItemsHtml(row.items, {
      subtotal: Number(row.items_total || 0),
      shipping: Number(row.shipping || 0),
      discount: Number(row.discount || 0),
      coupon: row.coupon_code,
      total: Number(row.subtotal || 0),
      address: row.address,
    }),
  };
  const rendered = renderMailTemplate(templatesForStore(full).order_status, vars);
  if (!rendered) return;
  await sendMail({
    to: row.email,
    subject: rendered.subject,
    text: rendered.text,
    html: rendered.html,
  });
}

async function mailPay(store: { name: string; handle: string }, id: number, payStatus: string) {
  const row = await queryOne<{ email: string | null; name: string; order_no: string; items: unknown; items_total: number; shipping: number; discount: number; coupon_code: string | null; subtotal: number; address: string | null }>("SELECT email, name, order_no, items, items_total, shipping, discount, coupon_code, subtotal, address FROM store_orders WHERE id=?", [id]);
  if (!row?.email) return;
  const full = await getStoreByHandle(store.handle);
  const label = PAY_MAIL_LABEL[payStatus] ?? payStatus;
  const link = `${siteUrl()}/catalog/@${store.handle}/account`;
  const first = (row.name || "").trim().split(/\s+/)[0] || "there";
  const vars = {
    ...storeMailVars(full),
    customer_name: row.name || "there",
    customer_first: first,
    order_no: row.order_no,
    pay_label: label,
    track_url: link,
    order_table_html: await orderMailItemsHtml(row.items, {
      subtotal: Number(row.items_total || 0),
      shipping: Number(row.shipping || 0),
      discount: Number(row.discount || 0),
      coupon: row.coupon_code,
      total: Number(row.subtotal || 0),
      address: row.address,
    }),
  };
  const rendered = renderMailTemplate(templatesForStore(full).order_payment, vars);
  if (!rendered) return;
  await sendMail({
    to: row.email,
    subject: rendered.subject,
    text: rendered.text,
    html: rendered.html,
  });
}
