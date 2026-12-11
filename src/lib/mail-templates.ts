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
    vars: ["store_name", "customer_name", "customer_first", "order_no", "status_label", "track_url", "logo_html", "courier", "awb", "tracking_url", "ship_block_html", "status_line_html", "order_table_html"],
  },
  order_payment: {
    label: "Payment update",
    blurb: "When payment status changes.",
    vars: ["store_name", "customer_name", "customer_first", "order_no", "pay_label", "track_url", "logo_html", "order_table_html"],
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

function button(href: string, label: string) {
  return `<a href="${href}" style="display:block;background:#111111;color:#ffffff;text-align:center;padding:14px 16px;text-decoration:none;font-size:12px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;border-radius:0">${label}</a>`;
}

const cardBreak = `</td></tr><tr><td style="height:10px;line-height:10px;font-size:0;background:#f3f3f3">&nbsp;</td></tr><tr><td style="background:#ffffff;padding:16px 22px 18px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#222;line-height:1.45">`;

function kv(label: string, value: string) {
  return `<tr><td style="padding:11px 12px 11px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1.1px;text-transform:uppercase;color:#9a9a9a;font-weight:700;vertical-align:top;width:46%">${label}</td><td style="padding:11px 0;border-bottom:1px solid #f1f1f1;font-size:13px;color:#222;text-align:right;vertical-align:top">${value}</td></tr>`;
}

function shell(brandHtml: string, eyebrow: string, title: string, lead: string, body: string) {
  return `<!doctype html><html><body style="margin:0;padding:0;background:#f3f3f3"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f3f3"><tr><td align="center" style="padding:22px 12px"><table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:560px;max-width:560px;border-radius:0"><tr><td style="background:#ffffff;padding:24px 22px 2px;border-radius:0">${brandHtml}${eyebrow ? `<p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:10px;letter-spacing:1.6px;text-transform:uppercase;color:#9a9a9a;font-weight:700">${eyebrow}</p>` : ""}<h1 style="margin:8px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.3;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#111111">${title}</h1>${lead ? `<p style="margin:8px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.5;color:#8d8d8d">${lead}</p>` : ""}</td></tr><tr><td style="background:#ffffff;padding:4px 22px 20px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#222222;line-height:1.45">${body}</td></tr><tr><td style="height:10px;line-height:10px;font-size:0;background:#f3f3f3">&nbsp;</td></tr><tr><td style="background:#ffffff;padding:12px 22px;font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#9a9a9a">{{store_name}}</td></tr></table></td></tr></table></body></html>`;
}

const brand = "{{logo_html}}";

const previewItems = `<p style="margin:0 0 2px;font-size:13px;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;color:#111">3 Items</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td width="84" style="padding:14px 12px 14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1"><div style="width:72px;height:90px;background:#f4f4f4;color:#9a9a9a;font-size:18px;font-weight:700;line-height:90px;text-align:center">S</div></td><td style="padding:14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1"><div style="font-size:13px;color:#8a8a8a">₹2,499</div><div style="margin-top:3px;font-size:13px;color:#222">Silk saree</div><div style="margin-top:2px;font-size:12px;color:#8a8a8a">Qty: 1</div></td></tr><tr><td width="84" style="padding:14px 12px 14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1"><div style="width:72px;height:90px;background:#f4f4f4;color:#9a9a9a;font-size:18px;font-weight:700;line-height:90px;text-align:center">D</div></td><td style="padding:14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1"><div style="font-size:13px;color:#8a8a8a">₹499</div><div style="margin-top:3px;font-size:13px;color:#222">Matching dupatta</div><div style="margin-top:3px;font-size:12px;color:#8a8a8a">Ivory</div><div style="margin-top:2px;font-size:12px;color:#8a8a8a">Qty: 2</div></td></tr></table><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:4px"><tr><td style="padding:9px 12px 9px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:#9a9a9a;font-weight:700">Subtotal</td><td style="padding:9px 0;border-bottom:1px solid #f1f1f1;text-align:right;font-size:13px">₹3,497</td></tr><tr><td style="padding:9px 12px 9px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:#9a9a9a;font-weight:700">Total</td><td style="padding:9px 0;border-bottom:1px solid #f1f1f1;text-align:right;font-size:13px;font-weight:700">₹3,297</td></tr></table><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="padding:11px 12px 0 0;font-size:11px;letter-spacing:1.1px;text-transform:uppercase;color:#9a9a9a;font-weight:700;width:46%">Delivery</td><td style="padding:11px 0 0;font-size:13px;color:#222;text-align:right">12 Lake Road, Jaipur 302001</td></tr></table>`;

/** Fill placeholders so the seller preview shows the finished layout. */
export function previewMailHtml(html: string, storeName = "Your store") {
  const sample: Record<string, string> = {
    store_name: storeName,
    customer_name: "Aisha Khan",
    customer_first: "Aisha",
    customer_email: " · aisha@example.com",
    order_no: "A1B2C3",
    order_total: "₹3,297",
    pay_method: "COD",
    pay_label: "Paid",
    status_label: "Shipped",
    track_url: "#",
    shop_url: "#",
    account_url: "#",
    contact_url: "#",
    home_url: "#",
    seller_orders_url: "#",
    otp_code: "482913",
    phone: "9876543210",
    store_email: "hello@store.example",
    courier: "BlueDart",
    awb: "BD123456789IN",
    tracking_url: "#",
    logo_html: `<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#111">${storeName}</div>`,
    contact_rows_html: `<p style="margin:12px 0 0;font-size:12px;color:#8d8d8d">Need help? 9876543210 · hello@store.example</p>`,
    order_table_html: previewItems,
    order_items_html: previewItems,
    extra_html: "",
    downloads_html: "",
    ship_block_html: `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td style="padding:11px 12px 11px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1.1px;text-transform:uppercase;color:#9a9a9a;font-weight:700;width:46%">Courier</td><td style="padding:11px 0;border-bottom:1px solid #f1f1f1;font-size:13px;text-align:right">BlueDart · BD123456789IN</td></tr></table>`,
    status_line_html: "Your order is now <b>Shipped</b>.",
  };
  return html.replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (_, name: string) => sample[name.toLowerCase()] ?? "");
}

export function defaultMailTemplate(key: MailTemplateKey): MailTemplate {
  switch (key) {
    case "welcome":
      return {
        enabled: true,
        subject: "Welcome to {{store_name}}",
        html: shell(brand, "Welcome", "You're in, {{customer_first}}", "Your account at {{store_name}} is ready.", `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:6px">${kv("Track orders", "Status updates from your account")}${kv("Save favourites", "Wishlist styles and return later")}${kv("Quicker checkout", "Details stay saved for next time")}</table>{{contact_rows_html}}${cardBreak}${button("{{shop_url}}", "Start shopping")}<p style="margin:12px 0 0;text-align:center"><a href="{{account_url}}" style="font-size:12px;font-weight:700;color:#111;text-decoration:none">My account</a> · <a href="{{contact_url}}" style="font-size:12px;font-weight:700;color:#111;text-decoration:none">Contact us</a></p>`),
        text: "Hi {{customer_first}},\n\nWelcome to {{store_name}}!\nShop: {{shop_url}}\nAccount: {{account_url}}\n",
      };
    case "order_placed":
      return {
        enabled: true,
        subject: "Order #{{order_no}} received · {{store_name}}",
        html: shell(brand, "", "Thank you for your order", "Hi {{customer_first}}, we have your order and will keep you updated.", `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">${kv("Order total", "{{order_total}}")}${kv("Order reference", "{{order_no}}")}${kv("Payment", "{{pay_method}}")}${kv("Order status", "Received")}</table>${cardBreak}{{order_table_html}}{{extra_html}}${cardBreak}${button("{{track_url}}", "Track order")}`),
        text: "Hi {{customer_first}},\n\nOrder #{{order_no}} for {{order_total}} ({{pay_method}}) received.\nTrack: {{track_url}}\n",
      };
    case "order_status":
      return {
        enabled: true,
        subject: "Order #{{order_no}} · {{status_label}}",
        html: shell(brand, "Order update", "{{status_label}}", "Hi {{customer_first}}, your order has a new status.", `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">${kv("Order reference", "{{order_no}}")}${kv("Order status", "{{status_label}}")}</table><p style="margin:10px 0 0;color:#8d8d8d;font-size:12px">{{status_line_html}}</p>{{ship_block_html}}${cardBreak}{{order_table_html}}${cardBreak}${button("{{track_url}}", "View order")}`),
        text: "Hi {{customer_first}},\n\nOrder #{{order_no}} is now {{status_label}}.\nTrack: {{track_url}}\n",
      };
    case "order_payment":
      return {
        enabled: true,
        subject: "Order #{{order_no}} · {{pay_label}}",
        html: shell(brand, "Payment", "{{pay_label}}", "Hi {{customer_first}}, payment for your order was updated.", `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">${kv("Order reference", "{{order_no}}")}${kv("Payment", "{{pay_label}}")}</table>${cardBreak}{{order_table_html}}${cardBreak}${button("{{track_url}}", "View order")}`),
        text: "Hi {{customer_first}},\n\nPayment for order #{{order_no}} is now {{pay_label}}.\nTrack: {{track_url}}\n",
      };
    case "forgot_password":
      return {
        enabled: true,
        subject: "{{otp_code}} is your {{store_name}} password reset code",
        html: shell(brand, "Security", "Reset your password", "Hi {{customer_first}}, use this code to set a new password.", `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">${kv("Account", "{{customer_first}}")}${kv("Valid for", "10 minutes")}</table><p style="margin:14px 0 0;padding:14px 10px;border:1px solid #ececec;background:#fafafa;font-size:26px;font-weight:800;letter-spacing:8px;color:#111;text-align:center;border-radius:0">{{otp_code}}</p><p style="margin:10px 0 0;color:#8d8d8d;font-size:12px">If you did not ask for this, ignore this email.</p>`),
        text: "Hi {{customer_first}},\n\nYour password reset code is {{otp_code}}. Valid for 10 minutes.\n",
      };
    case "merchant_new_order":
      return {
        enabled: true,
        subject: "New order {{order_no}} · {{store_name}}",
        html: shell(brand, "Seller alert", "New order landed", "{{customer_name}} placed an order.", `<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">${kv("Order total", "{{order_total}}")}${kv("Order reference", "{{order_no}}")}${kv("Payment", "{{pay_method}}")}${kv("Customer", "{{customer_name}}")}${kv("Phone", "{{phone}}")}</table>${cardBreak}{{order_table_html}}${cardBreak}${button("{{seller_orders_url}}", "Open orders")}`),
        text: "New order #{{order_no}} for {{order_total}} via {{pay_method}}.\n{{customer_name}} · {{phone}}\n{{seller_orders_url}}\n",
      };
  }
}

function legacyRounded(html: string) {
  if (html.includes("background:#0b1020") && html.includes("We received your order")) return true;
  if (!html.includes("border-radius:18px")) return false;
  return ["you're in", "We received your order", "Order update", "Payment status for order", "Use this code to set a new password", "New order landed"].some((m) => html.includes(m));
}

export function cleanMailTemplate(key: MailTemplateKey, raw: unknown): MailTemplate {
  const d = defaultMailTemplate(key);
  if (!raw || typeof raw !== "object") return d;
  const r = raw as Record<string, unknown>;
  let subject = String(r.subject ?? "").trim() || d.subject;
  let html = String(r.html ?? "");
  let text = String(r.text ?? "");
  if (!html.trim()) html = d.html;
  if (legacyRounded(html)) {
    html = d.html;
    text = d.text;
    if (subject === "Welcome to {{store_name}} 👋" || subject === d.subject) subject = d.subject;
  }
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
