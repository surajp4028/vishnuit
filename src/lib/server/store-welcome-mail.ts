import "server-only";
import { getStoreByHandle, type Store } from "@/lib/server/catalog";
import { sendMail } from "@/lib/server/mail";
import { renderMailTemplate, storeMailVars, templatesForStore } from "@/lib/server/store-mail-templates";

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
  const name = (opts.name || "").trim();
  const first = name.split(/\s+/)[0] || "there";
  const vars = {
    ...storeMailVars(store),
    customer_name: name || "there",
    customer_first: first,
  };
  const rendered = renderMailTemplate(templatesForStore(store).welcome, vars);
  if (!rendered) return { ok: false, error: "disabled" };

  return sendMail({
    to,
    subject: rendered.subject,
    html: rendered.html,
    text: rendered.text,
    replyTo: store?.contact?.email || undefined,
  });
}
