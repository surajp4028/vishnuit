import "server-only";
import { siteUrl } from "@/lib/site";
import { getStoreByHandle, imgUrl, storeAbsUrl, type Store } from "@/lib/server/catalog";
import { sendMail } from "@/lib/server/mail";

const esc = (s: unknown) =>
  String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);

function absMedia(path: string | null | undefined): string | null {
  if (!path) return null;
  if (path.startsWith("http://") || path.startsWith("https://")) return path;
  return `${siteUrl()}${path.startsWith("/") ? path : `/${path}`}`;
}

/** Polished welcome mail after a shopper creates an account (store register / checkout). */
export async function sendStoreWelcomeMail(opts: {
  to: string;
  name?: string | null;
  store?: Store | null;
  storeHandle?: string | null;
}): Promise<{ ok: boolean; error?: string }> {
  const to = opts.to.trim().toLowerCase();
  if (!to.includes("@")) return { ok: false, error: "bad email" };

  const store = opts.store ?? (opts.storeHandle ? await getStoreByHandle(opts.storeHandle) : null);
  const storeName = store?.name?.trim() || "our store";
  const first = (opts.name || "").trim().split(/\s+/)[0] || "there";
  const logo = absMedia(imgUrl(store?.logo_key || store?.storefront?.favicon || null));
  const home = store ? storeAbsUrl(store) : siteUrl();
  const shop = store ? storeAbsUrl(store, "/shop") : `${siteUrl()}/`;
  const account = store ? storeAbsUrl(store, "/account") : `${siteUrl()}/account`;
  const contact = store ? storeAbsUrl(store, "/contact") : `${siteUrl()}/contact`;
  const phone = store?.contact?.phone?.trim() || "";
  const email = store?.contact?.email?.trim() || "";
  const waRaw = (store?.storefront?.wa?.number || store?.contact?.whatsapp || "").replace(/\D/g, "");
  const waUrl = waRaw ? `https://wa.me/${waRaw}` : "";

  const brand = logo
    ? `<img src="${esc(logo)}" alt="${esc(storeName)}" width="120" height="48" style="display:block;max-width:120px;max-height:48px;width:auto;height:auto;object-fit:contain;border:0;border-radius:10px;background:#fff;padding:6px" />`
    : `<div style="display:inline-block;font-family:Georgia,'Instrument Serif',serif;font-size:28px;font-weight:700;letter-spacing:-0.5px;color:#fff">${esc(storeName)}</div>`;

  let contactRows = "";
  if (phone) contactRows += `<tr><td style="padding:6px 0;color:#888;font-size:13px;width:72px">Phone</td><td style="padding:6px 0;font-size:14px"><a href="tel:${esc(phone.replace(/\s+/g, ""))}" style="color:#0a0f1f;text-decoration:none;font-weight:600">${esc(phone)}</a></td></tr>`;
  if (email) contactRows += `<tr><td style="padding:6px 0;color:#888;font-size:13px">Email</td><td style="padding:6px 0;font-size:14px"><a href="mailto:${esc(email)}" style="color:#0a0f1f;text-decoration:none;font-weight:600">${esc(email)}</a></td></tr>`;
  if (waUrl) contactRows += `<tr><td style="padding:6px 0;color:#888;font-size:13px">WhatsApp</td><td style="padding:6px 0;font-size:14px"><a href="${esc(waUrl)}" style="color:#0a0f1f;text-decoration:none;font-weight:600">Chat with us</a></td></tr>`;

  const html = `<!doctype html><html><body style="margin:0;background:#f4f5f8;font-family:Inter,Segoe UI,Arial,sans-serif">
  <div style="max-width:560px;margin:28px auto;background:#fff;border-radius:18px;overflow:hidden;border:1px solid #e8eaf0;box-shadow:0 12px 40px rgba(10,15,31,.06)">
    <div style="background:linear-gradient(145deg,#0a0f1f 0%,#1a2440 100%);padding:28px 28px 24px">
      ${brand}
      <p style="margin:18px 0 0;font-size:12px;letter-spacing:2.5px;text-transform:uppercase;color:rgba(255,255,255,.55);font-weight:700">Welcome</p>
      <h1 style="margin:8px 0 0;font-size:26px;line-height:1.2;font-weight:800;color:#fff;letter-spacing:-0.4px">Hi ${esc(first)}, you're in 🎉</h1>
      <p style="margin:10px 0 0;font-size:15px;line-height:1.5;color:rgba(255,255,255,.78)">Your account at <strong style="color:#fff">${esc(storeName)}</strong> is ready. Faster checkout, order tracking and wishlist — all in one place.</p>
    </div>
    <div style="padding:26px 28px">
      <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:separate;border-spacing:0 10px">
        <tr><td style="padding:14px 16px;background:#f7f8fb;border-radius:12px;font-size:14px;color:#333;line-height:1.45"><strong style="color:#0a0f1f">Track orders</strong><br><span style="color:#667">See status updates anytime from your account.</span></td></tr>
        <tr><td style="padding:14px 16px;background:#f7f8fb;border-radius:12px;font-size:14px;color:#333;line-height:1.45"><strong style="color:#0a0f1f">Save your favourites</strong><br><span style="color:#667">Wishlist styles and check out in a tap.</span></td></tr>
        <tr><td style="padding:14px 16px;background:#f7f8fb;border-radius:12px;font-size:14px;color:#333;line-height:1.45"><strong style="color:#0a0f1f">Quicker checkout</strong><br><span style="color:#667">Your details stay saved for next time.</span></td></tr>
      </table>
      <p style="margin:22px 0 0;text-align:center">
        <a href="${esc(shop)}" style="display:inline-block;padding:12px 26px;border-radius:999px;background:#0a0f1f;color:#fff;text-decoration:none;font-size:14px;font-weight:700">Start shopping</a>
      </p>
      <p style="margin:12px 0 0;text-align:center">
        <a href="${esc(account)}" style="font-size:13px;font-weight:600;color:#0a0f1f;text-decoration:underline">Open my account</a>
        · <a href="${esc(contact)}" style="font-size:13px;font-weight:600;color:#0a0f1f;text-decoration:underline">Contact us</a>
      </p>
      ${contactRows ? `<div style="margin-top:26px;padding-top:20px;border-top:1px solid #eceef4"><p style="margin:0 0 10px;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#889;font-weight:700">Need help?</p><table role="presentation" style="width:100%;border-collapse:collapse">${contactRows}</table></div>` : ""}
      <p style="margin:22px 0 0;font-size:12px;color:#99a;line-height:1.5;text-align:center">You're receiving this because you created an account at <a href="${esc(home)}" style="color:#667">${esc(storeName)}</a>.</p>
    </div>
  </div>
</body></html>`;

  const text = `Hi ${first},\n\nWelcome to ${storeName}! Your account is ready.\nShop: ${shop}\nAccount: ${account}\nContact: ${contact}\n`;

  return sendMail({
    to,
    subject: `Welcome to ${storeName} 👋`,
    html,
    text,
    replyTo: email || undefined,
  });
}
