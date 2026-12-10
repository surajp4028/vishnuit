import "server-only";
import { siteUrl } from "@/lib/site";
import { imgUrl, storeAbsUrl, type Store } from "@/lib/server/catalog";

export const MAIL_TEMPLATE_KEYS = [
  "welcome",
  "order_placed",
  "order_status",
  "order_payment",
  "forgot_password",
  "merchant_new_order",
] as const;

export type MailTemplateKey = (typeof MAIL_TEMPLATE_KEYS)[number];
export type MailTemplate = { enabled: boolean; subject: string; html: string; text: string };
export type MailTemplateMeta = { label: string; blurb: string; vars: string[] };

export const MAIL_TEMPLATE_META: Record<MailTemplateKey, MailTemplateMeta> = {
  welcome: {
    label: "Welcome",
    blurb: "After a shopper creates an account (register or checkout).",
    vars: ["store_name", "customer_name", "customer_first", "logo_html", "shop_url", "account_url", "contact_url", "home_url", "phone", "store_email", "whatsapp_url", "contact_rows_html"],
  },
  order_placed: {
    label: "Order placed",
    blurb: "Buyer confirmation when an order is created.",
    vars: ["store_name", "customer_name", "customer_first", "order_no", "order_total", "pay_method", "track_url", "logo_html", "order_table_html", "extra_html"],
  },
  order_status: {
    label: "Order status",
    blurb: "When fulfilment status changes.",
    vars: ["store_name", "customer_name", "customer_first", "order_no", "status_label", "track_url", "logo_html", "courier", "awb", "tracking_url", "ship_block_html", "status_line_html"],
  },
  order_payment: {
    label: "Payment update",
    blurb: "When payment status changes.",
    vars: ["store_name", "customer_name", "customer_first", "order_no", "pay_label", "track_url", "logo_html"],
  },
  forgot_password: {
    label: "Forgot password",
    blurb: "OTP when a shopper resets password (store-branded when available).",
    vars: ["store_name", "customer_name", "customer_first", "otp_code", "logo_html", "home_url"],
  },
  merchant_new_order: {
    label: "New order alert",
    blurb: "Seller inbox ping for a new order.",
    vars: ["store_name", "order_no", "order_total", "pay_method", "customer_name", "phone", "customer_email", "seller_orders_url", "order_table_html", "logo_html"],
  },
};

const esc = (s: unknown) =>
  String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);

function shell(brandHtml: string, eyebrow: string, title: string, lead: string, body: string) {
  return `<!doctype html><html><body style="margin:0;background:#f4f5f8;font-family:Inter,Segoe UI,Arial,sans-serif"><div style="max-width:560px;margin:28px auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #e8eaf0;box-shadow:0 12px 40px rgba(10,15,31,.06)"><div style="background:linear-gradient(145deg,#0a0f1f 0%,#1a2440 100%);padding:28px 28px 24px">${brandHtml}${eyebrow ? `<p style="margin:18px 0 0;font-size:12px;letter-spacing:2.5px;text-transform:uppercase;color:rgba(255,255,255,.55);font-weight:700">${eyebrow}</p>` : ""}<h1 style="margin:8px 0 0;font-size:26px;line-height:1.2;font-weight:800;color:#fff;letter-spacing:-0.4px">${title}</h1>${lead ? `<p style="margin:10px 0 0;font-size:15px;line-height:1.5;color:rgba(255,255,255,.78)">${lead}</p>` : ""}</div><div style="padding:26px 28px;font-size:14px;color:#222;line-height:1.55">${body}</div></div></body></html>`;
}

const brand = "{{logo_html}}";

export function defaultMailTemplate(key: MailTemplateKey): MailTemplate {
  switch (key) {
    case "welcome":
      return {
        enabled: true,
        subject: "Welcome to {{store_name}} 👋",
        html: shell(brand, "Welcome", "Hi {{customer_first}}, you're in 🎉", 'Your account at <strong style="color:#fff">{{store_name}}</strong> is ready.', `<table role="presentation" style="width:100%;border-collapse:separate;border-spacing:0 10px"><tr><td style="padding:14px 16px;background:#f7f8fb;border-radius:12px"><strong>Track orders</strong><br><span style="color:#667">See updates from your account.</span></td></tr><tr><td style="padding:14px 16px;background:#f7f8fb;border-radius:12px"><strong>Save favourites</strong><br><span style="color:#667">Wishlist and checkout faster.</span></td></tr></table><p style="margin:22px 0 0;text-align:center"><a href="{{shop_url}}" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0a0f1f;color:#fff;text-decoration:none;font-weight:700">Start shopping</a></p><p style="margin:12px 0 0;text-align:center"><a href="{{account_url}}" style="font-size:13px;font-weight:600;color:#0a0f1f">Open my account</a> · <a href="{{contact_url}}" style="font-size:13px;font-weight:600;color:#0a0f1f">Contact us</a></p>{{contact_rows_html}}`),
        text: "Hi {{customer_first}},\n\nWelcome to {{store_name}}!\nShop: {{shop_url}}\nAccount: {{account_url}}\n",
      };
    case "order_placed":
      return {
        enabled: true,
        subject: "Order #{{order_no}} received · {{store_name}}",
        html: shell(brand, "Order confirmed", "We received your order", 'Order <strong style="color:#fff">#{{order_no}}</strong> · {{order_total}}', `<p>Hi {{customer_first}},</p><p>Thanks for shopping with us. Your order <strong>#{{order_no}}</strong> for <strong>{{order_total}}</strong> ({{pay_method}}) is in.</p>{{order_table_html}}{{extra_html}}<p style="margin:18px 0 0;text-align:center"><a href="{{track_url}}" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0a0f1f;color:#fff;text-decoration:none;font-weight:700">Track order</a></p>`),
        text: "Hi {{customer_first}},\n\nOrder #{{order_no}} for {{order_total}} ({{pay_method}}) received.\nTrack: {{track_url}}\n",
      };
    case "order_status":
      return {
        enabled: true,
        subject: "Order #{{order_no}} · {{status_label}}",
        html: shell(brand, "Order update", "{{status_label}}", 'Order <strong style="color:#fff">#{{order_no}}</strong>', `<p>Hi {{customer_first}},</p><p>{{status_line_html}}</p>{{ship_block_html}}<p style="margin:18px 0 0;text-align:center"><a href="{{track_url}}" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0a0f1f;color:#fff;text-decoration:none;font-weight:700">View order</a></p>`),
        text: "Hi {{customer_first}},\n\nOrder #{{order_no}} is now {{status_label}}.\nTrack: {{track_url}}\n",
      };
    case "order_payment":
      return {
        enabled: true,
        subject: "Order #{{order_no}} · {{pay_label}}",
        html: shell(brand, "Payment", "{{pay_label}}", 'Order <strong style="color:#fff">#{{order_no}}</strong>', `<p>Hi {{customer_first}},</p><p>Payment status for order <strong>#{{order_no}}</strong> is now <strong>{{pay_label}}</strong>.</p><p style="margin:18px 0 0;text-align:center"><a href="{{track_url}}" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0a0f1f;color:#fff;text-decoration:none;font-weight:700">View order</a></p>`),
        text: "Hi {{customer_first}},\n\nPayment for order #{{order_no}} is now {{pay_label}}.\nTrack: {{track_url}}\n",
      };
    case "forgot_password":
      return {
        enabled: true,
        subject: "{{otp_code}} is your {{store_name}} password reset code",
        html: shell(brand, "Security", "Reset your password", "A one-time code for your {{store_name}} account.", `<p>Hi {{customer_first}},</p><p>Use this code to set a new password:</p><p style="font-size:34px;font-weight:800;letter-spacing:10px;margin:18px 0;color:#0a0f1f;text-align:center">{{otp_code}}</p><p style="color:#667;font-size:12px;text-align:center">Valid for 10 minutes. If you didn't ask for this, ignore this email.</p>`),
        text: "Hi {{customer_first}},\n\nYour password reset code is {{otp_code}}. Valid for 10 minutes.\n",
      };
    case "merchant_new_order":
      return {
        enabled: true,
        subject: "New order {{order_no}} · {{store_name}}",
        html: shell(brand, "Seller alert", "New order landed", "{{order_total}} · {{pay_method}}", `<p>New order <strong>#{{order_no}}</strong> for <strong>{{order_total}}</strong> via {{pay_method}}.</p><p>{{customer_name}} · {{phone}}{{customer_email}}</p>{{order_table_html}}<p style="margin:18px 0 0;text-align:center"><a href="{{seller_orders_url}}" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0a0f1f;color:#fff;text-decoration:none;font-weight:700">Open orders</a></p>`),
        text: "New order #{{order_no}} for {{order_total}} via {{pay_method}}.\n{{customer_name}} · {{phone}}\n{{seller_orders_url}}\n",
      };
  }
}

export function cleanMailTemplate(key: MailTemplateKey, raw: unknown): MailTemplate {
  const d = defaultMailTemplate(key);
  if (!raw || typeof raw !== "object") return d;
  const r = raw as Record<string, unknown>;
  let subject = String(r.subject ?? "").trim() || d.subject;
  let html = String(r.html ?? "");
  let text = String(r.text ?? "");
  if (!html.trim()) html = d.html;
  if (subject.length > 200) subject = subject.slice(0, 200);
  if (html.length > 80000) html = html.slice(0, 80000);
  if (text.length > 20000) text = text.slice(0, 20000);
  return { enabled: r.enabled !== false, subject, html, text };
}

export function hydrateMailTemplates(raw: unknown): Record<MailTemplateKey, MailTemplate> {
  const src = raw && typeof raw === "object" ? (raw as Record<string, unknown>) : {};
  const out = {} as Record<MailTemplateKey, MailTemplate>;
  for (const k of MAIL_TEMPLATE_KEYS) out[k] = cleanMailTemplate(k, src[k]);
  return out;
}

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
