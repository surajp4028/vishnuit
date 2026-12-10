"use client";
import { useState } from "react";
import { ProductsPanel, type C, type P } from "@/components/store/products-panel";
import type { Attr } from "@/components/seller/attributes";
import { OrdersPanel, type O, type SrInfo } from "@/components/store/orders-panel";
import { SettingsPanel, type S } from "@/components/store/settings-panel";
import type { GstClass } from "@/lib/gst-classes";
import { cn } from "@/lib/utils";

export function ProductsPage({ products, categories, limit, handle, attributes, gstClasses = [] }: { products: P[]; categories: C[]; limit: number | null; handle: string; attributes: Attr[]; gstClasses?: GstClass[] }) {
  const [p, setP] = useState(products);
  const [c, setC] = useState(categories);
  return <ProductsPanel products={p} setProducts={setP} categories={c} setCategories={setC} limit={limit} handle={handle} attributes={attributes} gstClasses={gstClasses} />;
}

export function OrdersPage({ orders, openId, shiprocket }: { orders: O[]; openId?: number; shiprocket?: SrInfo | null }) {
  const [o, setO] = useState(orders);
  return <OrdersPanel orders={o} setOrders={setO} openId={openId} shiprocket={shiprocket} />;
}

/** Same tab set as Ashwa seller/settings.php (order included). */
type Sub = "profile" | "payments" | "delivery" | "tax" | "reviews" | "catalog" | "pages" | "pixels" | "google" | "smtp";
const SETTINGS_TABS: [Sub, string][] = [
  ["profile", "Profile"],
  ["payments", "Payments"],
  ["delivery", "Delivery & zones"],
  ["tax", "GST & invoice"],
  ["reviews", "Reviews"],
  ["catalog", "Catalog"],
  ["pages", "Pages"],
  ["pixels", "Pixels"],
  ["google", "Google login"],
  ["smtp", "Email / SMTP"],
];
export function SettingsPage({ store, initialTab }: { store: S; initialTab: Sub }) {
  const [s, setS] = useState(store);
  const [tab, setTab] = useState<Sub>(initialTab);
  return (
    <div>
      <div className="mb-5 flex overflow-x-auto rounded-full border border-border bg-card p-1 text-[13px] font-semibold [scrollbar-width:none] sm:text-sm">
        {SETTINGS_TABS.map(([k, l]) => (
          <button key={k} onClick={() => setTab(k)} className={cn("flex-1 shrink-0 rounded-full px-3.5 py-2.5 whitespace-nowrap", tab === k ? "bg-foreground text-background" : "text-muted")}>{l}</button>
        ))}
      </div>
      <SettingsPanel key={tab} store={s} setStore={(x) => setS((p) => ({ ...p, ...x }))} section={tab} />
    </div>
  );
}
