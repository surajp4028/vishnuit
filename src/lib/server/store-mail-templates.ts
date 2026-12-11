import "server-only";
import { siteUrl } from "@/lib/site";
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
    return `<img src="${esc(logo)}" alt="${esc(storeName)}" width="120" height="48" style="display:block;max-width:120px;max-height:48px;width:auto;height:auto;object-fit:contain;border:0;border-radius:10px;background:#fff;padding:6px" />`;
  }
  return `<div style="display:inline-block;font-family:Georgia,'Instrument Serif',serif;font-size:28px;font-weight:700;letter-spacing:-0.5px;color:#fff">${esc(storeName)}</div>`;
}

export function storeMailVars(store: Store | null | undefined): Record<string, string> {
  const storeName = store?.name?.trim() || "Store";
  const phone = store?.contact?.phone?.trim() || "";
  const email = store?.contact?.email?.trim() || "";
  const waRaw = (store?.storefront?.wa?.number || store?.contact?.whatsapp || "").replace(/\D/g, "");
  const waUrl = waRaw ? `https://wa.me/${waRaw}` : "";
  let contactRows = "";
  if (phone || email || waUrl) {
    contactRows = `<div style="margin-top:26px;padding-top:20px;border-top:1px solid #eceef4"><p style="margin:0 0 10px;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#889;font-weight:700">Need help?</p><table role="presentation" style="width:100%;border-collapse:collapse">`;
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
