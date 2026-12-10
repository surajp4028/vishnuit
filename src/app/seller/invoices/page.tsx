import Link from "next/link";
import { Download } from "lucide-react";
import { orderTax } from "@/lib/server/catalog";
import { requireSeller, storeOrders } from "@/lib/server/seller";
import { btnDark, btnLight, card } from "@/components/store/ui";
import { cn } from "@/lib/utils";

export const metadata = { title: "Invoices" };
const inr = (n: number) => new Intl.NumberFormat("en-IN", { style: "currency", currency: "INR", maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);

export default async function SellerInvoices() {
  const { store } = await requireSeller();
  const orders = (await storeOrders(store.id, 1000)).filter((o) => o.status !== "cancelled");
  const gst = orders.reduce((n, o) => n + orderTax(o.subtotal, store.tax).gst, 0);
  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Invoices</h1>
          <p className="mt-1 max-w-xl text-sm text-muted">
            Every order gets an invoice in your name{store.tax.gstin ? ` with GSTIN ${store.tax.gstin}` : ""}. Download the PDF anytime.
          </p>
        </div>
        <Link href="/seller/settings?tab=tax" className={cn(btnLight, "!px-4 !py-2 text-sm")}>GST &amp; invoice settings</Link>
      </div>
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
        <div className={cn(card, "p-4 md:p-5")}><p className="text-xs font-medium text-muted">Invoices</p><p className="mt-2 truncate font-display text-2xl font-extrabold">{orders.length}</p></div>
        <div className={cn(card, "p-4 md:p-5")}><p className="text-xs font-medium text-muted">Billed</p><p className="mt-2 truncate font-display text-2xl font-extrabold">{inr(orders.reduce((n, o) => n + o.subtotal, 0))}</p></div>
        <div className={cn(card, "col-span-2 p-4 md:col-span-1 md:p-5")}><p className="text-xs font-medium text-muted">GST collected{store.tax.rate ? ` (@${store.tax.rate}%)` : ""}</p><p className="mt-2 truncate font-display text-2xl font-extrabold">{inr(gst)}</p></div>
      </div>
      <div className={cn(card, "overflow-hidden")}>
        {orders.length === 0 ? <p className="p-10 text-center text-sm text-muted">No invoices yet.</p> : (
          <div className="divide-y divide-border">
            {orders.map((o) => {
              const row = o as typeof o & { invoice_no?: string | null };
              const invNo = row.invoice_no ? String(row.invoice_no) : `${store.tax.invoicePrefix}-${o.order_no}`;
              return (
                <div key={o.id} className="flex flex-wrap items-center gap-3 px-4 py-3.5 sm:px-5">
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold">{invNo}</p>
                    <p className="truncate text-xs text-muted">{o.name} · {new Date(o.created_at).toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" })}</p>
                  </div>
                  <p className="text-sm font-bold">{inr(o.subtotal)}</p>
                  <Link href={`/seller/orders?o=${o.id}`} className={cn(btnLight, "!px-3 !py-2 text-xs")}>View</Link>
                  <a href={o.invoice} target="_blank" rel="noopener" className={cn(btnDark, "!px-3 !py-2 text-xs")}>
                    <Download className="size-3.5" /> PDF
                  </a>
                </div>
              );
            })}
          </div>
        )}
      </div>
    </div>
  );
}
