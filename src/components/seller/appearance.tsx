"use client";
import { useEffect, useMemo, useRef, useState } from "react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import {
  Check, Download, Eye, Heart, LayoutGrid, Link2, Loader2, Menu, Palette,
  Plus, RotateCcw, Search, ShoppingBag, Sparkles, Trash2, Upload, UserRound,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, btnLight, card, input } from "@/components/store/ui";
import {
  APPEAR_HEADER_ICON_OPTS, APPEAR_LOCATIONS_META, appearancePageSources,
  defaultAppearFooter, defaultAppearGeneral, defaultAppearHeader, defaultAppearLocations,
  defaultAppearMenus, emptyAppearance, hydrateAppearance, newMenuItem, syncHeaderBuilder,
  type AppearMenu, type AppearMenuItem, type StoreAppearance,
} from "@/lib/store-appearance";

type Tab = "overview" | "general" | "header" | "menus" | "footer";
type CatSrc = { name: string; slug: string };
type PostSrc = { title: string; slug: string };
type ProdSrc = { name: string; slug: string };

const TABS: { k: Tab; label: string; icon: typeof Palette }[] = [
  { k: "overview", label: "Overview", icon: LayoutGrid },
  { k: "general", label: "General", icon: Palette },
  { k: "header", label: "Header", icon: Eye },
  { k: "menus", label: "Menus", icon: Menu },
  { k: "footer", label: "Footer", icon: Link2 },
];

const LOOKS = [
  { k: "sharp" as const, name: "Sharp", like: "Bold · Snitch / Zara" },
  { k: "minimal" as const, name: "Minimal", like: "Clean · Myntra" },
  { k: "soft" as const, name: "Soft", like: "Rounded · gifts" },
];

function Toggle({ on, onChange, label, sub }: { on: boolean; onChange: (v: boolean) => void; label: string; sub?: string }) {
  return (
    <button type="button" onClick={() => onChange(!on)} className={cn("flex w-full items-start gap-3 rounded-xl border p-2.5 text-left transition", on ? "border-foreground bg-foreground/5" : "border-border hover:border-foreground/30")}>
      <span className={cn("mt-0.5 grid size-5 shrink-0 place-items-center rounded-md border", on ? "border-foreground bg-foreground text-background" : "border-border")}>{on && <Check className="size-3" />}</span>
      <span className="min-w-0"><span className="block text-[13px] font-bold">{label}</span>{sub && <span className="text-[11px] text-muted">{sub}</span>}</span>
    </button>
  );
}

function Section({ icon: Icon, title, sub, children }: { icon: typeof Palette; title: string; sub: string; children: React.ReactNode }) {
  return (
    <section className={cn(card, "p-3.5 sm:p-4")}>
      <div className="mb-3 flex items-start gap-2.5">
        <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5"><Icon className="size-4" /></span>
        <div><h2 className="font-display text-[15px] font-bold">{title}</h2><p className="text-[12px] text-muted">{sub}</p></div>
      </div>
      <div className="space-y-3">{children}</div>
    </section>
  );
}

function IconGlyph({ name, className = "size-4" }: { name: string; className?: string }) {
  if (name.includes("heart") || name === "gift" || name === "star") return <Heart className={className} />;
  if (name.includes("cart") || name.includes("bag") || name === "package") return <ShoppingBag className={className} />;
  if (name.includes("user") || name === "badge-check") return <UserRound className={className} />;
  if (name === "sparkles") return <Sparkles className={className} />;
  return <Search className={className} />;
}

/** Seller → Appearance: Ashwa Header/Footer/Menus/General + JSON export/import. */
export function AppearanceEditor({
  initial, handle, storeName, logo, categories = [], posts = [], products = [],
}: {
  initial: StoreAppearance;
  handle: string;
  storeName: string;
  logo: string | null;
  categories?: CatSrc[];
  /** Published posts for Menus builder (Ashwa posts rail). */
  posts?: PostSrc[];
  /** Active products for Menus builder (Ashwa products rail). */
  products?: ProdSrc[];
}) {
  const sp = useSearchParams();
  const router = useRouter();
  const pathname = usePathname();
  const tabFromUrl = (() => {
    const t = sp.get("tab") as Tab | null;
    return t && TABS.some((x) => x.k === t) ? t : null;
  })();
  const [a, setA] = useState<StoreAppearance>(() => hydrateAppearance(initial));
  const [tab, setTab] = useState<Tab>(tabFromUrl || "overview");
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [elTab, setElTab] = useState<"desk" | "phone">("desk");
  const [menuId, setMenuId] = useState(a.menus[0]?.id || "menu_primary");
  const [menuMode, setMenuMode] = useState<"edit" | "locations">("edit");
  const fileRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (tabFromUrl) setTab(tabFromUrl);
  }, [tabFromUrl]);

  const pick = (t: Tab) => {
    setTab(t);
    try { localStorage.setItem("vit-appear-tab", t); } catch { /* ignore */ }
    const q = new URLSearchParams(sp.toString());
    q.set("tab", t);
    router.replace(`${pathname}?${q.toString()}`, { scroll: false });
  };

  const currentMenu = a.menus.find((m) => m.id === menuId) || a.menus[0];
  const pageSources = useMemo(() => appearancePageSources(), []);
  const catSources = useMemo(
    () => categories.map((c) => ({ type: "category", label: c.name, url: `/shop?c=${encodeURIComponent(c.slug)}`, ref: `cat:${c.slug}` })),
    [categories],
  );
  const postSources = useMemo(
    () => posts.slice(0, 40).map((p) => ({ type: "custom", label: p.title, url: `/news/${encodeURIComponent(p.slug)}`, ref: `post:${p.slug}` })),
    [posts],
  );
  const prodSources = useMemo(
    () => products.slice(0, 40).map((p) => ({ type: "custom", label: p.name, url: `/p/${encodeURIComponent(p.slug)}`, ref: `prod:${p.slug}` })),
    [products],
  );

  const setHeader = (x: Partial<StoreAppearance["header"]>) =>
    setA((p) => ({ ...p, header: syncHeaderBuilder({ ...p.header, ...x }) }));
  const setFooter = (x: Partial<StoreAppearance["footer"]>) => setA((p) => ({ ...p, footer: { ...p.footer, ...x } }));
  const setGeneral = (x: Partial<StoreAppearance["general"]>) => setA((p) => ({ ...p, general: { ...p.general, ...x } }));

  async function save(next?: StoreAppearance) {
    const payload = hydrateAppearance(next ?? a);
    setBusy(true); setMsg(null);
    const r = await api<{ store: { storefront: { appearance: StoreAppearance } } }>("/api/store/settings", "PATCH", { appearance: payload });
    setBusy(false);
    if (r.ok) {
      const fresh = hydrateAppearance(r.data.store.storefront.appearance);
      setA(fresh);
      setMsg({ ok: true, t: "Saved — live on your store." });
    } else setMsg({ ok: false, t: r.data.error || "Could not save." });
  }

  function resetTab() {
    if (tab === "header") setA((p) => ({ ...p, header: defaultAppearHeader() }));
    else if (tab === "footer") setA((p) => ({ ...p, footer: defaultAppearFooter() }));
    else if (tab === "general") setA((p) => ({ ...p, general: defaultAppearGeneral() }));
    else if (tab === "menus") setA((p) => ({ ...p, menus: defaultAppearMenus(), locations: defaultAppearLocations() }));
    else setA(emptyAppearance());
  }

  function exportJson() {
    const blob = new Blob([JSON.stringify(hydrateAppearance(a), null, 2)], { type: "application/json" });
    const url = URL.createObjectURL(blob);
    const el = document.createElement("a");
    el.href = url;
    el.download = `appearance-${handle}.json`;
    el.click();
    URL.revokeObjectURL(url);
  }

  function importJson(file: File) {
    const reader = new FileReader();
    reader.onload = () => {
      try {
        const parsed = JSON.parse(String(reader.result || "{}"));
        const next = hydrateAppearance(parsed.appearance ?? parsed);
        setA(next);
        setMsg({ ok: true, t: "Imported — click Save to publish." });
        pick("overview");
      } catch {
        setMsg({ ok: false, t: "Invalid appearance JSON." });
      }
    };
    reader.readAsText(file);
  }

  function setMenuItems(items: AppearMenuItem[]) {
    setA((p) => ({ ...p, menus: p.menus.map((m) => (m.id === currentMenu?.id ? { ...m, items } : m)) }));
  }

  function addMenu(name: string) {
    const id = `menu_${Math.random().toString(36).slice(2, 8)}`;
    const m: AppearMenu = { id, name: name || "New menu", items: [] };
    setA((p) => ({ ...p, menus: [...p.menus, m] }));
    setMenuId(id);
  }

  function deleteMenu(id: string) {
    setA((p) => {
      const menus = p.menus.filter((m) => m.id !== id);
      const locations = { ...p.locations };
      for (const k of Object.keys(locations) as (keyof typeof locations)[]) {
        if (locations[k] === id) locations[k] = null;
      }
      return { ...p, menus: menus.length ? menus : defaultAppearMenus(), locations };
    });
  }

  const h = a.header;
  const f = a.footer;
  const g = a.general;
  const storeUrl = `/catalog/@${handle}`;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Appearance</h1>
          <p className="mt-1 text-sm text-muted">Header, menus, footer and theme — same controls as Ashwa.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <a href={storeUrl} target="_blank" rel="noopener" className={cn(btnLight, "!px-3.5 !py-2 text-[12px]")}>Open store</a>
          {(tab === "header" || tab === "footer" || tab === "general" || tab === "menus") && (
            <button type="button" onClick={resetTab} className={cn(btnLight, "!px-3.5 !py-2 text-[12px]")}><RotateCcw className="size-3.5" /> Reset</button>
          )}
          {tab !== "overview" && (
            <button type="button" disabled={busy} onClick={() => save()} className={cn(btnDark, "!px-4 !py-2 text-[12px]")}>
              {busy ? <Loader2 className="size-3.5 animate-spin" /> : null} Save
            </button>
          )}
        </div>
      </div>

      <nav className="sticky top-14 z-20 -mx-1 flex gap-1 overflow-x-auto rounded-2xl border border-border bg-card/95 p-1 backdrop-blur [scrollbar-width:none] md:top-[4.5rem]">
        {TABS.map((t) => (
          <button key={t.k} type="button" onClick={() => pick(t.k)} className={cn("inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[13px] font-semibold transition", tab === t.k ? "bg-foreground text-background" : "text-muted hover:bg-foreground/5 hover:text-foreground")}>
            <t.icon className="size-4" />{t.label}
          </button>
        ))}
      </nav>

      {msg && <p className={cn("rounded-2xl px-4 py-3 text-sm font-semibold", msg.ok ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-300" : "bg-red-500/10 text-red-600")}>{msg.t}</p>}

      {tab === "overview" && (
        <div className="space-y-3">
          <button type="button" onClick={() => pick("general")} className={cn(card, "group flex w-full items-center gap-3 px-4 py-3.5 text-left transition hover:border-foreground/30")}>
            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-foreground text-background"><Palette className="size-5" /></span>
            <div className="min-w-0 flex-1">
              <p className="text-[10px] font-bold tracking-wide text-muted uppercase">Start here</p>
              <p className="text-[15px] font-bold group-hover:underline">General theme</p>
              <p className="text-[12px] text-muted">Colors · type · design style</p>
            </div>
            <span className={cn(btnDark, "!px-3 !py-1.5 pointer-events-none text-[12px]")}>Open →</span>
          </button>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {([
              ["general", "General", "Colors & type", () => (
                <div className="mb-2 flex gap-1.5">
                  <i className="size-4 rounded-full border border-border" style={{ background: g.colors.primary }} />
                  <i className="size-4 rounded-full border border-border" style={{ background: g.colors.secondary }} />
                </div>
              )],
              ["header", "Header", "Elements & bag", () => <p className="mt-2 text-[10px] font-bold uppercase text-muted">{h.cart_style === "cart" ? "Cart icon" : "Bag icon"}</p>],
              ["menus", "Menus", "Nav & footer links", () => <p className="mt-2 text-[10px] font-bold uppercase text-muted">{a.menus.find((m) => m.id === a.locations.primary)?.name || "No menu"}</p>],
              ["footer", "Footer", "Brand & columns", () => <p className="mt-2 text-[10px] font-bold uppercase text-muted">Dark footer</p>],
            ] as const).map(([k, title, sub, Extra]) => (
              <button key={k} type="button" onClick={() => pick(k)} className={cn(card, "block px-3.5 py-3.5 text-left hover:border-foreground/25")}>
                <Extra />
                <p className="text-[13px] font-bold">{title}</p>
                <p className="text-[11px] text-muted">{sub}</p>
              </button>
            ))}
          </div>
          <Section icon={Download} title="Export / Import" sub="Move Appearance settings as JSON (Ashwa ↔ Vishnuit).">
            <div className="flex flex-wrap gap-2">
              <button type="button" onClick={exportJson} className={cn(btnLight, "!px-4 !py-2 text-[13px]")}><Download className="size-4" /> Export JSON</button>
              <button type="button" onClick={() => fileRef.current?.click()} className={cn(btnLight, "!px-4 !py-2 text-[13px]")}><Upload className="size-4" /> Import JSON</button>
              <input ref={fileRef} type="file" accept="application/json,.json" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; if (f) importJson(f); e.target.value = ""; }} />
              <button type="button" disabled={busy} onClick={() => save()} className={cn(btnDark, "!px-4 !py-2 text-[13px]")}>{busy ? <Loader2 className="size-4 animate-spin" /> : null} Save all</button>
            </div>
          </Section>
        </div>
      )}

      {tab === "general" && (
        <div className="space-y-3">
          <Section icon={Palette} title="Design style" sub="Shapes cards and buttons across the store.">
            <div className="grid gap-2 sm:grid-cols-3">
              {LOOKS.map((l) => (
                <button key={l.k} type="button" onClick={() => setGeneral({ look: l.k })} className={cn("rounded-xl border-2 p-3 text-left", g.look === l.k ? "border-foreground" : "border-border")}>
                  <p className="text-[13px] font-bold">{l.name}</p>
                  <p className="text-[11px] text-muted">{l.like}</p>
                </button>
              ))}
            </div>
          </Section>
          <Section icon={Sparkles} title="Brand colors" sub="Primary drives accents on the live store.">
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
              {(["primary", "secondary", "tertiary", "background", "foreground", "muted", "border", "card", "success", "danger"] as const).map((k) => (
                <label key={k} className="rounded-xl border border-border p-2.5">
                  <span className="mb-1.5 block text-[11px] font-bold capitalize text-muted">{k}</span>
                  <input type="color" value={g.colors[k]} onChange={(e) => setGeneral({ colors: { ...g.colors, [k]: e.target.value } })} className="h-9 w-full cursor-pointer rounded-lg border border-border bg-transparent" />
                </label>
              ))}
            </div>
          </Section>
          <Section icon={LayoutGrid} title="Type & chrome" sub="Fonts, button radius, content width.">
            <div className="grid gap-3 sm:grid-cols-2">
              <label className="block text-[12px] font-semibold">Heading font
                <select className={cn(input, "mt-1")} value={g.fonts.display} onChange={(e) => setGeneral({ fonts: { ...g.fonts, display: e.target.value as "jakarta" | "inter" | "serif" } })}>
                  <option value="jakarta">Plus Jakarta</option><option value="inter">Inter</option><option value="serif">Serif</option>
                </select>
              </label>
              <label className="block text-[12px] font-semibold">Body font
                <select className={cn(input, "mt-1")} value={g.fonts.body} onChange={(e) => setGeneral({ fonts: { ...g.fonts, body: e.target.value as "inter" | "jakarta" } })}>
                  <option value="inter">Inter</option><option value="jakarta">Plus Jakarta</option>
                </select>
              </label>
              <label className="block text-[12px] font-semibold">Button radius
                <select className={cn(input, "mt-1")} value={g.button_radius} onChange={(e) => setGeneral({ button_radius: e.target.value as StoreAppearance["general"]["button_radius"] })}>
                  <option value="auto">Auto (follow look)</option><option value="pill">Pill</option><option value="soft">Soft</option><option value="sharp">Sharp</option>
                </select>
              </label>
              <label className="block text-[12px] font-semibold">Content width (px)
                <input type="number" min={960} max={1600} className={cn(input, "mt-1")} value={g.content_width} onChange={(e) => setGeneral({ content_width: Number(e.target.value) || 1280 })} />
              </label>
            </div>
            <Toggle on={g.link_underline} onChange={(v) => setGeneral({ link_underline: v })} label="Underline links on hover" />
            <div className="grid gap-2 sm:grid-cols-2">
              {(["h1", "h2", "h3", "h4", "p", "small"] as const).map((k) => (
                <label key={k} className="rounded-xl border border-border p-2.5 text-[12px] font-semibold">
                  {k.toUpperCase()} size
                  <input type="number" min={10} max={72} className={cn(input, "mt-1")} value={g.type[k].size} onChange={(e) => setGeneral({ type: { ...g.type, [k]: { ...g.type[k], size: Number(e.target.value) || g.type[k].size } } })} />
                </label>
              ))}
            </div>
          </Section>
        </div>
      )}

      {tab === "header" && (
        <div className="space-y-3">
          <Section icon={LayoutGrid} title="Layout" sub="Where the logo and menu sit in the bar.">
            <div className="grid grid-cols-3 gap-2">
              {([["logo_left", "Logo left", "Logo · Menu · Icons"], ["logo_center", "Logo center", "Menu under logo"], ["compact", "Compact", "Tighter bar"]] as const).map(([k, t, d]) => (
                <button key={k} type="button" onClick={() => setHeader({ layout: k })} className={cn("rounded-xl border-2 p-2.5 text-left", h.layout === k ? "border-foreground bg-foreground/5" : "border-border")}>
                  <p className="text-[13px] font-bold">{t}</p><p className="text-xs text-muted">{d}</p>
                </button>
              ))}
            </div>
          </Section>
          <Section icon={Eye} title="Visible" sub="Separate Desk vs Phone chrome.">
            <div className="mb-2 inline-flex rounded-lg border border-border p-0.5 text-[11px] font-bold">
              {(["desk", "phone"] as const).map((k) => (
                <button key={k} type="button" onClick={() => setElTab(k)} className={cn("rounded-md px-2.5 py-0.5 capitalize", elTab === k ? "bg-foreground text-background" : "text-muted")}>{k}</button>
              ))}
            </div>
            {elTab === "desk" ? (
              <div className="grid grid-cols-2 gap-2">
                <Toggle on={h.search !== "hidden"} onChange={(v) => setHeader({ search: v ? (h.search === "hidden" ? "expanded" : h.search) : "hidden" })} label="Search" sub="Find products" />
                <Toggle on={h.show_account} onChange={(v) => setHeader({ show_account: v })} label="Account" sub="Login / profile" />
                <Toggle on={h.show_wishlist} onChange={(v) => setHeader({ show_wishlist: v })} label="Wishlist" sub="Saved heart" />
                <Toggle on={h.show_cart} onChange={(v) => setHeader({ show_cart: v })} label="Bag / Cart" sub="Checkout drawer" />
              </div>
            ) : (
              <div className="grid grid-cols-2 gap-2">
                <Toggle on={h.mobile.show_search} onChange={(v) => setHeader({ mobile: { ...h.mobile, show_search: v } })} label="Search" sub="Mobile search" />
                <Toggle on={h.mobile.show_account} onChange={(v) => setHeader({ mobile: { ...h.mobile, show_account: v } })} label="Account" sub="Login icon" />
                <Toggle on={h.mobile.show_wishlist} onChange={(v) => setHeader({ mobile: { ...h.mobile, show_wishlist: v } })} label="Wishlist" sub="Heart icon" />
                <Toggle on={h.mobile.show_cart} onChange={(v) => setHeader({ mobile: { ...h.mobile, show_cart: v } })} label="Bag / Cart" sub="Bag button" />
              </div>
            )}
            {h.search !== "hidden" && (
              <div className="flex flex-wrap items-center gap-2 pt-1">
                <span className="text-[13px] font-semibold text-muted">Desk search</span>
                {([["expanded", "Full bar"], ["icon", "Icon only"]] as const).map(([k, lab]) => (
                  <button key={k} type="button" onClick={() => setHeader({ search: k })} className={cn("rounded-full border px-3 py-1.5 text-[13px] font-semibold", h.search === k ? "border-foreground" : "border-border")}>{lab}</button>
                ))}
              </div>
            )}
          </Section>
          <Section icon={Sparkles} title="Icons" sub="Same picker style as Ashwa — 2 columns.">
            <div className="grid gap-2 sm:grid-cols-2">
              {([["cart", "Bag / Cart"], ["wishlist", "Wishlist"], ["account", "Account"], ["search", "Search"]] as const).map(([slot, title]) => (
                <div key={slot} className="rounded-xl border border-border p-2.5">
                  <p className="mb-2 text-[13px] font-bold">{title}</p>
                  <div className="flex flex-wrap gap-1.5">
                    {APPEAR_HEADER_ICON_OPTS[slot].map((ic) => (
                      <button key={ic} type="button" aria-label={ic} onClick={() => setHeader({ icons: { ...h.icons, [slot]: ic } })} className={cn("grid size-9 place-items-center rounded-xl border", h.icons[slot] === ic ? "border-foreground bg-foreground text-background" : "border-border text-muted")}>
                        <IconGlyph name={ic} />
                      </button>
                    ))}
                  </div>
                </div>
              ))}
            </div>
            <div className="grid grid-cols-2 gap-2">
              <Toggle on={h.cart_show_count} onChange={(v) => setHeader({ cart_show_count: v })} label="Cart count badge" />
              <Toggle on={h.cart_show_label} onChange={(v) => setHeader({ cart_show_label: v })} label="“Cart” label" />
            </div>
          </Section>
          <Section icon={Heart} title="Wishlist badges" sub="Count and label next to the heart.">
            <div className="grid grid-cols-2 gap-2">
              <Toggle on={h.wishlist_show_count} onChange={(v) => setHeader({ wishlist_show_count: v })} label="Count badge" />
              <Toggle on={h.wishlist_show_label} onChange={(v) => setHeader({ wishlist_show_label: v })} label="“Wishlist” label" />
            </div>
          </Section>
          <Section icon={Menu} title="Menu & size" sub="Which menu feeds the header, and logo width.">
            <label className="block text-[12px] font-semibold">Main menu
              <select className={cn(input, "mt-1")} value={a.locations.primary || ""} onChange={(e) => setA((p) => ({ ...p, locations: { ...p.locations, primary: e.target.value || null, mobile: e.target.value || null } }))}>
                <option value="">— None —</option>
                {a.menus.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
              </select>
            </label>
            <label className="block text-[12px] font-semibold">Logo width ({h.logo_width}px)
              <input type="range" min={90} max={180} value={h.logo_width} onChange={(e) => setHeader({ logo_width: Number(e.target.value) })} className="mt-2 w-full" />
            </label>
            <Toggle on={h.sticky} onChange={(v) => setHeader({ sticky: v })} label="Sticky header" sub="Stays on top while scrolling" />
            {/* live-ish preview strip */}
            <div className="overflow-hidden rounded-xl border border-border bg-background">
              <div className="flex h-12 items-center gap-3 px-3">
                {logo ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={logo} alt="" style={{ maxWidth: h.logo_width * 0.55 }} className="h-7 w-auto object-contain" /> : <span className="truncate text-sm font-bold">{storeName}</span>}
                <span className="hidden text-[11px] font-semibold text-muted sm:inline">Menu</span>
                <span className="ml-auto flex items-center gap-1.5">
                  {h.search !== "hidden" && <IconGlyph name={h.icons.search} className="size-4 text-muted" />}
                  {h.show_account && <IconGlyph name={h.icons.account} className="size-4 text-muted" />}
                  {h.show_wishlist && <span className="relative"><IconGlyph name={h.icons.wishlist} className="size-4 text-muted" />{h.wishlist_show_count && <span className="absolute -top-1 -right-1 size-2 rounded-full bg-[#ff3f6c]" />}</span>}
                  {h.show_cart && <span className="relative"><IconGlyph name={h.icons.cart} className="size-4 text-muted" />{h.cart_show_count && <span className="absolute -top-1 -right-1 size-2 rounded-full bg-[#ff3f6c]" />}</span>}
                </span>
              </div>
            </div>
          </Section>
        </div>
      )}

      {tab === "menus" && (
        <div className="space-y-3">
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => setMenuMode("edit")} className={cn("rounded-full px-3.5 py-1.5 text-[12px] font-bold", menuMode === "edit" ? "bg-foreground text-background" : "border border-border")}>Edit menu</button>
            <button type="button" onClick={() => setMenuMode("locations")} className={cn("rounded-full px-3.5 py-1.5 text-[12px] font-bold", menuMode === "locations" ? "bg-foreground text-background" : "border border-border")}>Locations</button>
          </div>
          {menuMode === "locations" ? (
            <Section icon={Link2} title="Menu locations" sub="Assign menus to header, drawer and footer.">
              {APPEAR_LOCATIONS_META.map((loc) => (
                <label key={loc.key} className="block text-[12px] font-semibold">
                  {loc.label}<span className="ml-2 font-normal text-muted">{loc.hint}</span>
                  <select className={cn(input, "mt-1")} value={a.locations[loc.key] || ""} onChange={(e) => setA((p) => ({ ...p, locations: { ...p.locations, [loc.key]: e.target.value || null } }))}>
                    <option value="">— None —</option>
                    {a.menus.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                  </select>
                </label>
              ))}
            </Section>
          ) : (
            <>
              <div className="flex flex-wrap items-center gap-2">
                <select className={cn(input, "max-w-xs")} value={currentMenu?.id} onChange={(e) => setMenuId(e.target.value)}>
                  {a.menus.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </select>
                <button type="button" onClick={() => addMenu(`Menu ${a.menus.length + 1}`)} className={cn(btnLight, "!px-3 !py-2 text-[12px]")}><Plus className="size-3.5" /> New menu</button>
                {currentMenu && !currentMenu.is_default && (
                  <button type="button" onClick={() => deleteMenu(currentMenu.id)} className={cn(btnLight, "!px-3 !py-2 text-[12px] text-red-600")}><Trash2 className="size-3.5" /> Delete</button>
                )}
              </div>
              <Section icon={Menu} title={currentMenu?.name || "Menu"} sub="Add pages, categories, news posts or custom links.">
                <p className="text-[11px] font-bold tracking-wide text-muted uppercase">Pages</p>
                <div className="flex flex-wrap gap-1.5">
                  {pageSources.map((s) => (
                    <button key={s.ref} type="button" onClick={() => setMenuItems([...(currentMenu?.items || []), newMenuItem({ type: s.type, label: s.label, url: s.url, ref: s.ref })])} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold hover:border-foreground/40">
                      + {s.label}
                    </button>
                  ))}
                  <button type="button" onClick={() => setMenuItems([...(currentMenu?.items || []), newMenuItem({ label: "Custom", url: "/" })])} className="rounded-full border border-dashed border-border px-2.5 py-1 text-[11px] font-semibold">+ Custom</button>
                </div>
                {catSources.length > 0 && (
                  <>
                    <p className="pt-1 text-[11px] font-bold tracking-wide text-muted uppercase">Categories</p>
                    <div className="flex flex-wrap gap-1.5">
                      {catSources.slice(0, 20).map((s) => (
                        <button key={s.ref} type="button" onClick={() => setMenuItems([...(currentMenu?.items || []), newMenuItem({ type: s.type, label: s.label, url: s.url, ref: s.ref })])} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold hover:border-foreground/40">
                          + {s.label}
                        </button>
                      ))}
                    </div>
                  </>
                )}
                {prodSources.length > 0 && (
                  <>
                    <p className="pt-1 text-[11px] font-bold tracking-wide text-muted uppercase">Products</p>
                    <div className="flex flex-wrap gap-1.5">
                      {prodSources.map((s) => (
                        <button key={s.ref} type="button" onClick={() => setMenuItems([...(currentMenu?.items || []), newMenuItem({ type: s.type, label: s.label, url: s.url, ref: s.ref })])} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold hover:border-foreground/40">
                          + {s.label}
                        </button>
                      ))}
                    </div>
                  </>
                )}
                {postSources.length > 0 && (
                  <>
                    <p className="pt-1 text-[11px] font-bold tracking-wide text-muted uppercase">Blog &amp; News</p>
                    <div className="flex flex-wrap gap-1.5">
                      {postSources.map((s) => (
                        <button key={s.ref} type="button" onClick={() => setMenuItems([...(currentMenu?.items || []), newMenuItem({ type: s.type, label: s.label, url: s.url, ref: s.ref })])} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold hover:border-foreground/40">
                          + {s.label}
                        </button>
                      ))}
                    </div>
                  </>
                )}
                <ul className="divide-y divide-border rounded-xl border border-border">
                  {(currentMenu?.items || []).map((it, i) => (
                    <li key={it.id} className="flex flex-wrap items-center gap-2 p-2.5">
                      <input className={cn(input, "!rounded-xl !px-3 !py-2 text-[13px] sm:max-w-[160px]")} value={it.label} onChange={(e) => setMenuItems((currentMenu?.items || []).map((x, j) => j === i ? { ...x, label: e.target.value } : x))} />
                      <input className={cn(input, "!rounded-xl !px-3 !py-2 text-[13px] flex-1")} value={it.url} onChange={(e) => setMenuItems((currentMenu?.items || []).map((x, j) => j === i ? { ...x, url: e.target.value } : x))} />
                      <button type="button" aria-label="Remove" onClick={() => setMenuItems((currentMenu?.items || []).filter((_, j) => j !== i))} className="grid size-9 place-items-center rounded-full text-muted hover:bg-red-500/10 hover:text-red-600"><Trash2 className="size-4" /></button>
                    </li>
                  ))}
                  {!(currentMenu?.items || []).length && <li className="px-3 py-4 text-sm text-muted">No items yet — tap a source above.</li>}
                </ul>
              </Section>
            </>
          )}
        </div>
      )}

      {tab === "footer" && (
        <div className="space-y-3">
          <Section icon={Link2} title="Brand block" sub="Logo, bio and socials at the top of the footer.">
            <Toggle on={f.brand.show_logo} onChange={(v) => setFooter({ brand: { ...f.brand, show_logo: v } })} label="Show logo" />
            <Toggle on={f.brand.social} onChange={(v) => setFooter({ brand: { ...f.brand, social: v } })} label="Show social icons" />
            <label className="block text-[12px] font-semibold">Bio
              <textarea className={cn(input, "mt-1 min-h-[80px]")} value={f.brand.bio} onChange={(e) => setFooter({ brand: { ...f.brand, bio: e.target.value } })} placeholder="Falls back to store tagline if empty" />
            </label>
            <label className="block text-[12px] font-semibold">Background
              <input type="color" className="mt-1 h-10 w-full rounded-xl border border-border" value={/^#[0-9a-fA-F]{6}$/.test(f.bg) ? f.bg : "#06070b"} onChange={(e) => setFooter({ bg: e.target.value })} />
            </label>
            <label className="block text-[12px] font-semibold">Link hover color
              <input type="color" className="mt-1 h-10 w-full rounded-xl border border-border" value={/^#[0-9a-fA-F]{6}$/.test(f.link_hover) ? f.link_hover : "#ffffff"} onChange={(e) => setFooter({ link_hover: e.target.value })} />
            </label>
          </Section>
          <Section icon={Sparkles} title="Newsletter" sub="Optional email capture strip.">
            <Toggle on={f.newsletter.on} onChange={(v) => setFooter({ layout: v ? "newsletter" : "4col", newsletter: { ...f.newsletter, on: v } })} label="Show newsletter" />
            {f.newsletter.on && (
              <div className="grid gap-2 sm:grid-cols-2">
                <input className={input} value={f.newsletter.heading} onChange={(e) => setFooter({ newsletter: { ...f.newsletter, heading: e.target.value } })} placeholder="Heading" />
                <input className={input} value={f.newsletter.sub} onChange={(e) => setFooter({ newsletter: { ...f.newsletter, sub: e.target.value } })} placeholder="Subtext" />
                <input className={input} value={f.newsletter.placeholder} onChange={(e) => setFooter({ newsletter: { ...f.newsletter, placeholder: e.target.value } })} placeholder="Placeholder" />
                <input className={input} value={f.newsletter.button} onChange={(e) => setFooter({ newsletter: { ...f.newsletter, button: e.target.value } })} placeholder="Button" />
              </div>
            )}
          </Section>
          <Section icon={Menu} title="Columns" sub="Titles + which menu fills Shop / Help.">
            {f.columns.map((col, i) => (
              <div key={i} className="grid gap-2 rounded-xl border border-border p-2.5 sm:grid-cols-2">
                <input className={input} value={col.title} onChange={(e) => setFooter({ columns: f.columns.map((c, j) => j === i ? { ...c, title: e.target.value } : c) })} placeholder="Title" />
                {col.type === "menu" ? (
                  <select className={input} value={col.menu_location || ""} onChange={(e) => setFooter({ columns: f.columns.map((c, j) => j === i ? { ...c, menu_location: e.target.value } : c) })}>
                    <option value="footer_1">Footer column 1</option>
                    <option value="footer_2">Footer column 2</option>
                  </select>
                ) : <p className="self-center text-[12px] text-muted capitalize">{col.type}</p>}
              </div>
            ))}
          </Section>
          <Section icon={Check} title="Bottom bar" sub="Copyright tokens: {year} {store_name}.">
            <input className={input} value={f.bottom.copyright} onChange={(e) => setFooter({ bottom: { ...f.bottom, copyright: e.target.value } })} />
            <div className="grid grid-cols-3 gap-2">
              <Toggle on={f.bottom.payments.cod} onChange={(v) => setFooter({ bottom: { ...f.bottom, payments: { ...f.bottom.payments, cod: v } } })} label="COD" />
              <Toggle on={f.bottom.payments.upi} onChange={(v) => setFooter({ bottom: { ...f.bottom, payments: { ...f.bottom.payments, upi: v } } })} label="UPI" />
              <Toggle on={f.bottom.payments.cards} onChange={(v) => setFooter({ bottom: { ...f.bottom, payments: { ...f.bottom.payments, cards: v } } })} label="Cards" />
            </div>
          </Section>
        </div>
      )}
    </div>
  );
}
