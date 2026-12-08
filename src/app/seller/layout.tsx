import type { Metadata } from "next";
import { queryOne } from "@/lib/server/db";
import { imgUrl } from "@/lib/server/catalog";
import { impersonatedBy, publicUser } from "@/lib/server/users";
import { requireSeller } from "@/lib/server/seller";
import { countPendingReviews } from "@/lib/server/product-reviews";
import { SellerShell } from "@/components/seller/shell";

export const metadata: Metadata = { title: { default: "Seller panel", template: "%s · Seller panel" }, robots: { index: false } };
export const dynamic = "force-dynamic";

export default async function SellerLayout({ children }: { children: React.ReactNode }) {
  const { user, store, cfg } = await requireSeller();
  const n = await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_orders WHERE store_id=? AND status='new'", [store.id]);
  const pendingReviews = await countPendingReviews(store.id);
  const { effectivePlan } = await import("@/lib/server/catalog");
  const pu = publicUser(user);
  const adminId = await impersonatedBy();
  const admin = adminId ? await queryOne<{ name: string; email: string }>("SELECT name, email FROM admins WHERE id=?", [adminId]) : null;
  return (
    <>
    {adminId && (
      <form action="/api/admin/stores/exit-as" method="post" className="sticky top-0 z-[60] flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-amber-400 px-4 py-2 text-center text-[12.5px] font-semibold text-black">
        <span>Admin mode: you&apos;re managing <b>{store.name}</b> on the owner&apos;s behalf{admin ? ` (signed in as ${admin.name || admin.email})` : ""}.</span>
        <button type="submit" className="rounded-full bg-black px-3 py-1 text-[11.5px] font-bold text-amber-300 hover:bg-black/80">Exit to admin</button>
      </form>
    )}
    <SellerShell
      store={{ name: store.name, handle: store.handle, domain: store.domain_ok ? store.domain : null, uid: store.code, logo: imgUrl(store.logo_key), planName: cfg.plans[effectivePlan(store)].name }}
      user={{ name: pu.name || pu.email || "", avatar: pu.avatar }}
      newOrders={Number(n?.n ?? 0)}
      pendingReviews={pendingReviews}
    >
      {children}
    </SellerShell>
    </>
  );
}
