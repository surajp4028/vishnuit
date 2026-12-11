import "server-only";
import { siteUrl } from "@/lib/site";
import { query } from "@/lib/server/db";
import { imgUrl, storeAbsUrl, type Store } from "@/lib/server/catalog";
import {
  hydrateMailTemplates,
  type MailTemplate,
  type MailTemplateKey,
} from "@/lib/mail-templates";

export {
  MAIL_TEMPLATE_KEYS,
  MAIL_TEMPLATE_META,
  cleanMailTemplate,
  defaultMailTemplate,
  hydrateMailTemplates,
  type MailTemplate,
  type MailTemplateKey,
  type MailTemplateMeta,
} from "@/lib/mail-templates";

const esc = (s: unknown) =>
  String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);

export function renderMailTemplate(tpl: MailTemplate, vars: Record<string, string>): { subject: string; html: string; text: string } | null {
  if (!tpl.enabled) return null;
  const apply = (input: string, asHtml: boolean) =>
    input.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (_, name: string) => {
      const key = name.toLowerCase();
      const val = vars[key] ?? "";
      if (!asHtml) return val;
      if (key.endsWith("_html")) return val;
      return esc(val);
    });
  const textSrc = tpl.text.trim() || tpl.html.replace(/<br\s*\/?>/gi, "\n").replace(/<[^>]+>/g, "");
  return { subject: apply(tpl.subject, false), html: apply(tpl.html, true), text: apply(textSrc, false) };
}

function absMedia(path: string | null | undefined): string | null {
  if (!path) return null;
  if (path.startsWith("http://") || path.startsWith("https://")) return path;
  return `${siteUrl()}${path.startsWith("/") ? path : `/${path}`}`;
}

export function storeMailBrandHtml(store: Store | null | undefined, storeName: string): string {
  const logo = absMedia(imgUrl(store?.logo_key || store?.storefront?.favicon || null));
  if (logo) {
    return `<img src="${esc(logo)}" alt="${esc(storeName)}" width="120" height="36" style="display:block;max-width:120px;max-height:36px;width:auto;height:auto;object-fit:contain;border:0;border-radius:0" />`;
  }
  return `<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#111111">${esc(storeName)}</div>`;
}

export function storeMailVars(store: Store | null | undefined): Record<string, string> {
  const storeName = store?.name?.trim() || "Store";
  const phone = store?.contact?.phone?.trim() || "";
  const email = store?.contact?.email?.trim() || "";
  const waRaw = (store?.storefront?.wa?.number || store?.contact?.whatsapp || "").replace(/\D/g, "");
  const waUrl = waRaw ? `https://wa.me/${waRaw}` : "";
  let contactRows = "";
  if (phone || email || waUrl) {
    contactRows = `<div style="margin-top:14px;padding-top:10px;border-top:1px solid #eceef4"><p style="margin:0 0 6px;font-size:10px;letter-spacing:1.6px;text-transform:uppercase;color:#889;font-weight:700">Need help?</p><table role="presentation" style="width:100%;border-collapse:collapse">`;
    if (phone) contactRows += `<tr><td style="padding:6px 0;color:#888;font-size:13px;width:72px">Phone</td><td style="padding:6px 0;font-size:14px"><a href="tel:${esc(phone.replace(/\s+/g, ""))}" style="color:#0a0f1f;text-decoration:none;font-weight:600">${esc(phone)}</a></td></tr>`;
    if (email) contactRows += `<tr><td style="padding:6px 0;color:#888;font-size:13px">Email</td><td style="padding:6px 0;font-size:14px"><a href="mailto:${esc(email)}" style="color:#0a0f1f;text-decoration:none;font-weight:600">${esc(email)}</a></td></tr>`;
    if (waUrl) contactRows += `<tr><td style="padding:6px 0;color:#888;font-size:13px">WhatsApp</td><td style="padding:6px 0;font-size:14px"><a href="${esc(waUrl)}" style="color:#0a0f1f;text-decoration:none;font-weight:600">Chat with us</a></td></tr>`;
    contactRows += `</table></div>`;
  }
  const home = store ? storeAbsUrl(store) : siteUrl();
  return {
    store_name: storeName,
    logo_html: storeMailBrandHtml(store, storeName),
    home_url: home,
    shop_url: store ? storeAbsUrl(store, "/shop") : `${siteUrl()}/`,
    account_url: store ? storeAbsUrl(store, "/account") : `${siteUrl()}/account`,
    contact_url: store ? storeAbsUrl(store, "/contact") : `${siteUrl()}/contact`,
    phone,
    store_email: email,
    whatsapp_url: waUrl,
    contact_rows_html: contactRows,
    seller_orders_url: `${siteUrl()}/seller/orders`,
    track_url: store ? storeAbsUrl(store, "/account") : `${siteUrl()}/account`,
  };
}

export function templatesForStore(store: Store | null | undefined): Record<MailTemplateKey, MailTemplate> {
  return hydrateMailTemplates(store?.storefront?.email?.templates);
}

const inr = (n: number) => `₹${Number(n || 0).toLocaleString("en-IN")}`;
const isImageKey = (key: string) => /\.(jpe?g|png|webp|gif|avif)(\?|$)/i.test(key) || key.startsWith("catalog/") || key.startsWith("http");

function absImg(key: string) {
  if (/^https?:\/\//i.test(key)) return key;
  const path = imgUrl(key);
  if (!path) return "";
  if (/^https?:\/\//i.test(path)) return path;
  return `${siteUrl()}${path.startsWith("/") ? path : `/${path}`}`;
}

function firstImage(raw: unknown): string {
  if (!raw) return "";
  if (typeof raw === "string") {
    const t = raw.trim();
    if (!t) return "";
    if (t.startsWith("[")) {
      try { return firstImage(JSON.parse(t)); } catch { return ""; }
    }
    return isImageKey(t) ? t : "";
  }
  if (Array.isArray(raw)) {
    for (const one of raw) {
      const hit = firstImage(one);
      if (hit) return hit;
    }
  }
  return "";
}

type MailLine = { id?: number; name?: string; variant?: string | null; price?: number; qty?: number; image?: unknown };

/** Compact order list with product photos for confirmation and related emails. */
export async function orderMailItemsHtml(
  itemsRaw: unknown,
  totals?: {
    subtotal?: number;
    shipping?: number;
    discount?: number;
    coupon?: string | null;
    gst?: number;
    inclusive?: boolean;
    total?: number;
    address?: string | null;
  },
): Promise<string> {
  let items: MailLine[] = [];
  if (typeof itemsRaw === "string") {
    try { items = JSON.parse(itemsRaw) as MailLine[]; } catch { items = []; }
  } else if (Array.isArray(itemsRaw)) {
    items = itemsRaw as MailLine[];
  }
  if (!items.length) return "";

  const missing = [...new Set(items.filter((i) => !firstImage(i.image) && i.id).map((i) => Number(i.id)))];
  const fallback = new Map<number, string>();
  if (missing.length) {
    const ph = missing.map(() => "?").join(",");
    const rows = await query<{ id: number; images: unknown }>(`SELECT id, images FROM store_products WHERE id IN (${ph})`, missing);
    for (const row of rows) {
      const key = firstImage(row.images);
      if (key) fallback.set(Number(row.id), key);
    }
  }

  let count = 0;
  const rows = items.map((it) => {
    const name = String(it.name || "Item");
    const qty = Math.max(1, Number(it.qty || 1));
    count += qty;
    const price = Number(it.price || 0);
    const variant = String(it.variant || "").trim();
    const key = firstImage(it.image) || fallback.get(Number(it.id)) || "";
    const src = key ? absImg(key) : "";
    const letter = esc(name.slice(0, 1).toUpperCase());
    const thumb = src
      ? `<img src="${esc(src)}" alt="${esc(name)}" width="72" height="90" style="display:block;width:72px;height:90px;object-fit:cover;background:#f4f4f4;border:0;border-radius:0" />`
      : `<div style="width:72px;height:90px;background:#f4f4f4;color:#9a9a9a;font-size:18px;font-weight:700;line-height:90px;text-align:center;border-radius:0">${letter}</div>`;
    return `<tr><td width="84" style="padding:14px 12px 14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1">${thumb}</td><td style="padding:14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1"><div style="font-size:13px;color:#8a8a8a">${inr(price)}</div><div style="margin-top:3px;font-size:13px;color:#222;line-height:1.35">${esc(name)}</div>${variant ? `<div style="margin-top:3px;font-size:12px;color:#8a8a8a">${esc(variant)}</div>` : ""}<div style="margin-top:2px;font-size:12px;color:#8a8a8a">Qty: ${qty}</div></td></tr>`;
  }).join("");

  const line = (label: string, value: string, strong = false) =>
    `<tr><td style="padding:9px 12px 9px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:#9a9a9a;font-weight:700">${label}</td><td style="padding:9px 0;border-bottom:1px solid #f1f1f1;text-align:right;font-size:13px;color:#222;font-weight:${strong ? "700" : "500"}">${value}</td></tr>`;
  let sum = "";
  if (totals?.subtotal != null) sum += line("Subtotal", inr(totals.subtotal));
  if ((totals?.discount ?? 0) > 0) sum += line(`Discount${totals?.coupon ? ` (${esc(totals.coupon)})` : ""}`, `− ${inr(totals!.discount!)}`);
  if (totals?.shipping != null) sum += line("Shipping", totals.shipping > 0 ? inr(totals.shipping) : "Free");
  if ((totals?.gst ?? 0) > 0 && !totals?.inclusive) sum += line("GST", inr(totals!.gst!));
  if (totals?.total != null) sum += line("Total", inr(totals.total), true);

  const addr = String(totals?.address || "").trim();
  const addrHtml = addr && !/^digital delivery/i.test(addr)
    ? `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:4px"><tr><td style="padding:11px 12px 0 0;font-size:11px;letter-spacing:1.1px;text-transform:uppercase;color:#9a9a9a;font-weight:700;vertical-align:top;width:46%">Delivery</td><td style="padding:11px 0 0;font-size:13px;color:#222;text-align:right;vertical-align:top;white-space:pre-line">${esc(addr)}</td></tr></table>`
    : "";

  return `<p style="margin:0 0 2px;font-size:13px;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;color:#111">${count} ${count === 1 ? "Item" : "Items"}</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0">${rows}</table>${sum ? `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:4px 0 0">${sum}</table>` : ""}${addrHtml}`;
}
