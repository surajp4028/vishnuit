"use client";
import { Suspense, useEffect, useState } from "react";
import Image from "next/image";
import Link from "next/link";
import { usePathname, useSearchParams } from "next/navigation";
import {
  Archive, BarChart3, ChevronDown, CreditCard, TicketPercent, ExternalLink, FileText, Globe, Home, Images,
  LayoutGrid, LogOut, MapPinned, MessageSquareQuote, MoreHorizontal, Package, Palette, Paintbrush,
  Settings, ShoppingBag, Tags, Truck, UserRound, Users, X,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { ThemeToggle } from "@/components/theme-toggle";

type BadgeKind = "orders" | "reviews" | "new";
type NavLeaf = { href: string; label: string; icon: typeof Home; badge?: BadgeKind };
type NavBranch = { label: string; icon: typeof Home; badge?: BadgeKind; children: { href: string; label: string }[] };
type NavEntry = NavLeaf | NavBranch;
type NavGroup = { title: string; items: NavEntry[] };

const isBranch = (n: NavEntry): n is NavBranch => "children" in n && Array.isArray(n.children);

/** Ashwa Appearance dropdown children. */
const APPEAR_CHILDREN = [
  { href: "/seller/appearance?tab=overview", label: "Overview" },
  { href: "/seller/appearance?tab=general", label: "General" },
  { href: "/seller/appearance?tab=header", label: "Header" },
  { href: "/seller/appearance?tab=footer", label: "Footer" },
  { href: "/seller/appearance?tab=menus", label: "Menus" },
];

/** Ashwa-matching grouped seller nav. */
const NAV_GROUPS: NavGroup[] = [
  {
    title: "Main",
    items: [
      { href: "/seller", label: "Dashboard", icon: Home },
      { href: "/seller/orders", label: "Orders", icon: ShoppingBag, badge: "orders" },
      { href: "/seller/customers", label: "Customers", icon: Users },
      { href: "/seller/sales", label: "Sales & reports", icon: BarChart3 },
    ],
  },
  {
    title: "Catalog",
    items: [
      { href: "/seller/products", label: "Products", icon: Package },
      { href: "/seller/categories", label: "Categories", icon: LayoutGrid },
      { href: "/seller/attributes", label: "Attributes", icon: Tags },
      { href: "/seller/coupons", label: "Coupons", icon: TicketPercent },
      { href: "/seller/reviews", label: "Buyer reviews", icon: MessageSquareQuote, badge: "reviews" },
      { href: "/seller/settings?tab=delivery", label: "Delivery rates", icon: MapPinned },
      { href: "/seller/shipping", label: "Shiprocket", icon: Truck },
    ],
  },
  {
    title: "Store",
    items: [
      { href: "/seller/storefront", label: "Storefront", icon: Palette },
      { label: "Appearance", icon: Paintbrush, badge: "new", children: APPEAR_CHILDREN },
      { href: "/seller/posts", label: "Blog & News", icon: FileText, badge: "new" },
      { href: "/seller/post-categories", label: "Blog categories", icon: LayoutGrid },
      { href: "/seller/media", label: "Media", icon: Images },
      { href: "/seller/invoices", label: "Invoices", icon: FileText },
    ],
  },
  {
    title: "System",
    items: [
      { href: "/account?tab=profile", label: "My profile", icon: UserRound },
      { href: "/seller/billing", label: "Plan & billing", icon: CreditCard },
      { href: "/seller/settings", label: "Settings", icon: Settings },
      { href: "/seller/backup", label: "Backup", icon: Archive },
      { href: "/seller/domain", label: "Domain", icon: Globe },
    ],
  },
];

const FLAT_NAV: NavLeaf[] = NAV_GROUPS.flatMap((g) =>
  g.items.flatMap((n) => (isBranch(n) ? n.children.map((c) => ({ href: c.href, label: c.label, icon: n.icon, badge: n.badge })) : [n])),
);
const BOTTOM = ["/seller", "/seller/products", "/seller/orders", "/seller/sales"];

type Props = {
  store: { name: string; handle: string; domain?: string | null; uid: string; logo: string | null; planName: string };
  user: { name: string; avatar: string | null };
  newOrders: number;
  pendingReviews?: number;
  children: React.ReactNode;
};

function UidChip({ uid, className = "" }: { uid: string; className?: string }) {
  const [copied, setCopied] = useState(false);
  return (
    <button type="button" title="Your Vishnu ID — tap to copy" onClick={() => { navigator.clipboard?.writeText(uid).then(() => { setCopied(true); setTimeout(() => setCopied(false), 1500); }).catch(() => {}); }}
      className={`items-center gap-1.5 rounded-full border border-border bg-background px-2.5 py-1 font-mono text-[11px] font-semibold text-muted transition hover:text-foreground ${className.includes("hidden") ? "" : "inline-flex "}${className}`}>
      <span className="font-sans text-[10px] tracking-wider">ID</span>{copied ? "Copied ✓" : uid}
    </button>
  );
}

function Badge({ kind, active, orders, reviews }: { kind?: BadgeKind; active: boolean; orders: number; reviews: number }) {
  if (!kind) return null;
  if (kind === "new") {
    return <span data-nav-badge="new" className={cn("rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide", active ? "bg-white text-accent" : "bg-accent text-white")}>New</span>;
  }
  const count = kind === "orders" ? orders : reviews;
  if (count <= 0) return null;
  return <span data-nav-badge={kind} className={cn("rounded-full px-2 py-0.5 text-[10px] font-bold", active ? "bg-white text-accent" : "bg-red-500 text-white")}>{count}</span>;
}

function useNavActive() {
  const path = usePathname();
  const sp = useSearchParams();
  return (h: string) => {
    if (h === "/seller") return path === "/seller";
    if (h.startsWith("/seller/appearance")) {
      if (path !== "/seller/appearance") return false;
      const want = new URL(h, "http://x").searchParams.get("tab") || "overview";
      const have = sp.get("tab") || "overview";
      return want === have;
    }
    if (h === "/seller/settings?tab=delivery") return path === "/seller/settings" && sp.get("tab") === "delivery";
    if (h === "/seller/settings") return path === "/seller/settings" && sp.get("tab") !== "delivery";
    if (h.startsWith("/account")) return Boolean(path?.startsWith("/account"));
    return Boolean(path?.startsWith(h.split("?")[0]));
  };
}

function ShellInner({ store, user, newOrders, pendingReviews = 0, children }: Props) {
  const path = usePathname();
  const isOn = useNavActive();
  const appearOpen = path?.startsWith("/seller/appearance");
  const [more, setMore] = useState(false);
  const [appearAcc, setAppearAcc] = useState(!!appearOpen);
  useEffect(() => setMore(false), [path]);
  useEffect(() => { if (appearOpen) setAppearAcc(true); }, [appearOpen]);
  const storeUrl = store.domain ? `https://${store.domain}` : `/catalog/@${store.handle}`;
  async function logout() {
    await fetch("/api/account/logout", { method: "POST" });
    window.location.href = "/";
  }
  const Avatar = ({ size = "size-9" }: { size?: string }) => (
    <span className={cn("grid shrink-0 place-items-center overflow-hidden rounded-full bg-accent text-xs font-bold text-white", size)}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      {user.avatar ? <img src={user.avatar} alt="" className="size-full object-cover" /> : (user.name || "U").split(/\s+/).map((w) => w[0]).slice(0, 2).join("").toUpperCase()}
    </span>
  );
  const StoreMark = () => (
    <span className="grid size-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-background text-xs font-bold">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      {store.logo ? <img src={store.logo} alt="" className="size-full object-contain p-1" /> : store.name.slice(0, 2).toUpperCase()}
    </span>
  );
  const moreItems = FLAT_NAV.filter((n) => !BOTTOM.includes(n.href.split("?")[0]));

  return (
    <div className="min-h-dvh bg-[#f6f7fb] dark:bg-background">
      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col border-r border-border bg-card lg:flex">
        <div className="flex items-center gap-3 border-b border-border px-4 py-4">
          <StoreMark />
          <div className="min-w-0"><p className="truncate font-display font-bold">{store.name}</p><p className="truncate text-xs text-muted">@{store.handle} · {store.planName}</p><UidChip uid={store.uid} className="mt-1" /></div>
        </div>
        <nav className="flex-1 space-y-0.5 overflow-y-auto px-3 py-2">
          {NAV_GROUPS.map((g) => (
            <div key={g.title} className="mb-3">
              <p className="px-3 pt-2 pb-1.5 text-[10px] font-bold tracking-[2px] text-muted/70 uppercase">{g.title}</p>
              {g.items.map((n) => {
                if (isBranch(n)) {
                  const open = appearAcc || appearOpen;
                  return (
                    <div key={n.label} className="mb-0.5">
                      <button type="button" onClick={() => setAppearAcc((v) => !v)} className={cn("flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition", open ? "bg-foreground/5 text-foreground" : "text-muted hover:bg-foreground/5 hover:text-foreground")}>
                        <n.icon className="size-4" /><span className="flex-1 text-left">{n.label}</span>
                        <Badge kind={n.badge} active={false} orders={newOrders} reviews={pendingReviews} />
                        <ChevronDown className={cn("size-3.5 transition", open && "rotate-180")} />
                      </button>
                      {open && (
                        <div className="mt-0.5 space-y-0.5 pl-3">
                          {n.children.map((ch) => {
                            const on = isOn(ch.href);
                            return (
                              <Link key={ch.href} href={ch.href} className={cn("flex items-center gap-3 rounded-xl px-3 py-2 text-[13px] font-medium transition", on ? "bg-accent text-white shadow-md shadow-accent/25" : "text-muted hover:bg-foreground/5 hover:text-foreground")}>
                                <span className="flex-1">{ch.label}</span>
                              </Link>
                            );
                          })}
                        </div>
                      )}
                    </div>
                  );
                }
                const on = isOn(n.href);
                return (
                  <Link key={n.href} href={n.href} className={cn("flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition", on ? "bg-accent text-white shadow-md shadow-accent/25" : "text-muted hover:bg-foreground/5 hover:text-foreground")}>
                    <n.icon className="size-4" /><span className="flex-1">{n.label}</span>
                    <Badge kind={n.badge} active={on} orders={newOrders} reviews={pendingReviews} />
                  </Link>
                );
              })}
            </div>
          ))}
        </nav>
        <div className="space-y-0.5 border-t border-border p-3">
          <a href={storeUrl} target="_blank" rel="noopener" className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-muted hover:bg-foreground/5 hover:text-foreground"><ExternalLink className="size-4" /> View my store</a>
          <button onClick={logout} className="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-muted hover:bg-red-500/10 hover:text-red-500"><LogOut className="size-4" /> Log out</button>
        </div>
      </aside>

      <div className="lg:pl-64">
        <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-border bg-card/90 px-4 backdrop-blur md:px-8">
          <div className="flex min-w-0 items-center gap-3 lg:hidden"><StoreMark /><div className="min-w-0"><p className="truncate font-display text-[15px] font-bold">{store.name}</p><p className="truncate text-[11px] text-muted">{store.planName} plan · <span className="font-mono">{store.uid}</span></p></div></div>
          <Link href="/" className="relative hidden h-9 w-[100px] lg:block">
            <Image src="/brand/vishnuit-vishnu-logo-white.png" alt="Vishnu IT" fill sizes="100px" className="object-contain object-left dark:hidden" />
            <Image src="/brand/vishnuit-vishnu-logo-black.png" alt="Vishnu IT" fill sizes="100px" className="hidden object-contain object-left dark:block" />
          </Link>
          <div className="flex items-center gap-2">
            <UidChip uid={store.uid} className="hidden md:inline-flex" />
            <a href={storeUrl} target="_blank" rel="noopener" className="hidden items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-sm font-semibold sm:inline-flex"><ExternalLink className="size-4" /> View store</a>
            <ThemeToggle />
            <Link href="/account?tab=profile" aria-label="My account"><Avatar /></Link>
          </div>
        </header>
        <main className="mx-auto max-w-6xl px-4 pt-5 pb-28 md:px-8 md:pt-8 lg:pb-12">{children}</main>
      </div>

      <nav className="fixed inset-x-0 bottom-0 z-40 grid grid-cols-5 border-t border-border bg-card/95 px-1 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur lg:hidden">
        {FLAT_NAV.filter((n) => BOTTOM.includes(n.href)).map((n) => {
          const on = isOn(n.href);
          return (
            <Link key={n.href} href={n.href} className={cn("relative flex flex-col items-center gap-0.5 rounded-2xl py-1.5 text-[10.5px] font-semibold", on ? "text-accent" : "text-muted")}>
              <n.icon className="size-5" />
              {n.label.split(" ")[0]}
              {n.badge === "orders" && newOrders > 0 && <span className="absolute top-0 right-[22%] rounded-full bg-red-500 px-1.5 text-[9px] text-white">{newOrders}</span>}
            </Link>
          );
        })}
        <button type="button" onClick={() => setMore(true)} className="flex flex-col items-center gap-0.5 rounded-2xl py-1.5 text-[10.5px] font-semibold text-muted"><MoreHorizontal className="size-5" />More</button>
      </nav>

      {more && (
        <div className="fixed inset-0 z-50 lg:hidden">
          <button type="button" className="absolute inset-0 bg-black/40" aria-label="Close" onClick={() => setMore(false)} />
          <div className="absolute inset-x-0 bottom-0 max-h-[80dvh] overflow-y-auto rounded-t-3xl bg-card p-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
            <div className="mb-3 flex items-center justify-between"><p className="font-display text-lg font-bold">More</p><button type="button" onClick={() => setMore(false)} className="grid size-9 place-items-center rounded-full bg-foreground/5"><X className="size-4" /></button></div>
            <div className="space-y-1">
              {moreItems.map((n) => (
                <Link key={n.href} href={n.href} className={cn("flex items-center gap-3 rounded-2xl px-4 py-3.5 text-[15px] font-semibold", isOn(n.href) ? "bg-foreground/5" : "")}>
                  <n.icon className="size-5" /><span className="flex-1">{n.label}</span>
                  <Badge kind={n.badge} active={false} orders={newOrders} reviews={pendingReviews} />
                </Link>
              ))}
              <button type="button" onClick={logout} className="flex w-full items-center gap-3 rounded-2xl px-4 py-3.5 text-[15px] font-semibold text-red-500"><LogOut className="size-5" />Log out</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

/** Seller panel chrome: Ashwa grouped sidebar on desktop, top bar + bottom tabs on phones. */
export function SellerShell(props: Props) {
  return (
    <Suspense fallback={<div className="min-h-dvh bg-[#f6f7fb]" />}>
      <ShellInner {...props} />
    </Suspense>
  );
}
