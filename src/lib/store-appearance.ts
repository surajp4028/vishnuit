/**
 * Catalog store Appearance — full port of Ashwa seller Appearance
 * (header / footer / menus / general). Stored on stores.storefront.appearance.
 */

export type AppearMenuItem = {
  id: string;
  type: string;
  label: string;
  url: string;
  target: "_self" | "_blank";
  badge?: string;
  badge_color?: string;
  ref?: string;
  children: AppearMenuItem[];
};

export type AppearMenu = {
  id: string;
  name: string;
  is_default?: boolean;
  items: AppearMenuItem[];
};

export type AppearLocations = {
  primary: string | null;
  secondary: string | null;
  footer_1: string | null;
  footer_2: string | null;
  mobile: string | null;
};

export type AppearHeaderBuilder = {
  left: string[];
  center: string[];
  right: string[];
};

export type AppearHeader = {
  builder: AppearHeaderBuilder;
  layout: "logo_left" | "logo_center" | "compact" | "builder";
  logo_width: number;
  sticky: boolean;
  transparent: boolean;
  blur: boolean;
  border: boolean;
  search: "icon" | "expanded" | "hidden";
  show_account: boolean;
  show_wishlist: boolean;
  show_cart: boolean;
  cart_style: "bag" | "cart";
  cart_show_count: boolean;
  cart_show_label: boolean;
  wishlist_show_count: boolean;
  wishlist_show_label: boolean;
  wishlist_pref_v2: number;
  icons: { search: string; account: string; wishlist: string; cart: string };
  mobile: {
    show_search: boolean;
    show_account: boolean;
    show_wishlist: boolean;
    show_cart: boolean;
  };
};

export type AppearFooter = {
  layout: "4col" | "3col" | "newsletter";
  bg: string;
  heading_color: string;
  link_color: string;
  link_hover: string;
  brand: { show_logo: boolean; bio: string; social: boolean };
  newsletter: {
    on: boolean;
    heading: string;
    sub: string;
    placeholder: string;
    button: string;
  };
  columns: { type: string; title: string; menu_location?: string }[];
  bottom: {
    copyright: string;
    payments: { cod: boolean; upi: boolean; cards: boolean };
    legal_menu: string | null;
  };
};

export type AppearTypeRow = { size: number; weight: number; lh: number; font: string };

export type AppearGeneral = {
  look: "sharp" | "minimal" | "soft";
  colors: {
    primary: string;
    secondary: string;
    tertiary: string;
    background: string;
    foreground: string;
    muted: string;
    border: string;
    card: string;
    success: string;
    danger: string;
  };
  fonts: { display: "jakarta" | "inter" | "serif"; body: "inter" | "jakarta" };
  type: Record<"h1" | "h2" | "h3" | "h4" | "p" | "small" | "button", AppearTypeRow>;
  button_radius: "auto" | "pill" | "soft" | "sharp";
  link_underline: boolean;
  content_width: number;
};

export type StoreAppearance = {
  version: 1;
  menus: AppearMenu[];
  locations: AppearLocations;
  header: AppearHeader;
  footer: AppearFooter;
  general: AppearGeneral;
};

export const APPEAR_HEADER_ICON_OPTS = {
  search: ["search", "sparkles", "package"],
  account: ["user-round", "user", "badge-check"],
  wishlist: ["heart", "star", "gift"],
  cart: ["shopping-bag", "shopping-cart", "bag", "package"],
} as const;

export const APPEAR_LOCATIONS_META: { key: keyof AppearLocations; label: string; hint: string }[] = [
  { key: "primary", label: "Primary Menu", hint: "Main top navigation bar" },
  { key: "secondary", label: "Secondary Menu", hint: "Utility / sub-header links" },
  { key: "footer_1", label: "Footer Column 1", hint: "First footer link column" },
  { key: "footer_2", label: "Footer Column 2", hint: "Second footer link column" },
  { key: "mobile", label: "Mobile Drawer", hint: "Links in the mobile slide-out menu" },
];

export function defaultAppearMenus(): AppearMenu[] {
  return [
    {
      id: "menu_primary",
      name: "Primary Navigation",
      is_default: true,
      items: [
        // Ashwa parity: primary = Home, Shop all, News (About lives in footer as "Our story")
        { id: "i_home", type: "page", label: "Home", url: "/", target: "_self", children: [] },
        { id: "i_shop", type: "page", label: "Shop all", url: "/shop", target: "_self", children: [] },
        { id: "i_news", type: "page", label: "News", url: "/news", target: "_self", children: [] },
      ],
    },
    {
      id: "menu_footer",
      name: "Footer Quick Links",
      is_default: true,
      items: [
        { id: "i_story", type: "page", label: "Our story", url: "/about", target: "_self", children: [] },
        { id: "i_news_f", type: "page", label: "News", url: "/news", target: "_self", children: [] },
        { id: "i_contact", type: "page", label: "Contact", url: "/contact", target: "_self", children: [] },
        { id: "i_track", type: "page", label: "Track order", url: "/track", target: "_self", children: [] },
      ],
    },
  ];
}

export function defaultAppearLocations(): AppearLocations {
  return {
    primary: "menu_primary",
    secondary: null,
    footer_1: null,
    footer_2: "menu_footer",
    mobile: "menu_primary",
  };
}

export function defaultAppearHeaderBuilder(): AppearHeaderBuilder {
  return { left: ["logo", "menu"], center: [], right: ["search", "account", "cart"] };
}

export function defaultAppearHeader(): AppearHeader {
  return {
    builder: defaultAppearHeaderBuilder(),
    layout: "logo_left",
    logo_width: 130,
    sticky: true,
    transparent: false,
    blur: true,
    border: true,
    search: "expanded",
    show_account: true,
    show_wishlist: false,
    show_cart: true,
    cart_style: "bag",
    cart_show_count: true,
    cart_show_label: false,
    wishlist_show_count: true,
    wishlist_show_label: false,
    wishlist_pref_v2: 1,
    icons: {
      search: "search",
      account: "user-round",
      wishlist: "heart",
      cart: "shopping-bag",
    },
    mobile: {
      show_search: true,
      show_account: true,
      show_wishlist: false,
      show_cart: true,
    },
  };
}

export function defaultAppearFooter(): AppearFooter {
  return {
    layout: "4col",
    bg: "#06070b",
    heading_color: "rgba(255,255,255,.35)",
    link_color: "rgba(255,255,255,.65)",
    link_hover: "#ffffff",
    brand: { show_logo: true, bio: "", social: true },
    newsletter: {
      on: false,
      heading: "Join the list",
      sub: "New drops & offers",
      placeholder: "Email address",
      button: "Subscribe",
    },
    columns: [
      { type: "menu", title: "Shop", menu_location: "footer_1" },
      { type: "menu", title: "Help", menu_location: "footer_2" },
      { type: "contact", title: "Contact" },
      { type: "payments", title: "We accept" },
    ],
    bottom: {
      copyright: "© {year} {store_name}. All rights reserved.",
      payments: { cod: true, upi: true, cards: true },
      legal_menu: null,
    },
  };
}

export function defaultAppearGeneral(): AppearGeneral {
  return {
    look: "sharp",
    colors: {
      primary: "#1d4ed8",
      secondary: "#d4a017",
      tertiary: "#0a0f1f",
      background: "#ffffff",
      foreground: "#0a0f1f",
      muted: "#5b6475",
      border: "#e4e7ee",
      card: "#ffffff",
      success: "#047857",
      danger: "#e40014",
    },
    fonts: { display: "jakarta", body: "inter" },
    type: {
      h1: { size: 40, weight: 800, lh: 1.15, font: "display" },
      h2: { size: 30, weight: 800, lh: 1.2, font: "display" },
      h3: { size: 22, weight: 700, lh: 1.25, font: "display" },
      h4: { size: 18, weight: 700, lh: 1.3, font: "display" },
      p: { size: 15, weight: 400, lh: 1.6, font: "body" },
      small: { size: 13, weight: 500, lh: 1.45, font: "body" },
      button: { size: 13, weight: 700, lh: 1.2, font: "body" },
    },
    button_radius: "auto",
    link_underline: false,
    content_width: 1280,
  };
}

export function emptyAppearance(): StoreAppearance {
  return {
    version: 1,
    menus: defaultAppearMenus(),
    locations: defaultAppearLocations(),
    header: defaultAppearHeader(),
    footer: defaultAppearFooter(),
    general: defaultAppearGeneral(),
  };
}

function str(v: unknown, max: number) {
  return String(v ?? "").slice(0, max);
}

function hex(v: unknown, fallback: string) {
  const s = String(v ?? "").trim();
  if (/^#[0-9a-fA-F]{6}$/.test(s)) return s.toLowerCase();
  if (/^#[0-9a-fA-F]{3}$/.test(s)) return `#${s[1]}${s[1]}${s[2]}${s[2]}${s[3]}${s[3]}`.toLowerCase();
  return fallback;
}

function cleanItems(raw: unknown, depth = 0): AppearMenuItem[] {
  if (!Array.isArray(raw) || depth > 3) return [];
  return raw.slice(0, 40).map((it, i) => {
    const x = (it && typeof it === "object" ? it : {}) as Record<string, unknown>;
    return {
      id: str(x.id, 40) || `i_${depth}_${i}`,
      type: str(x.type, 20) || "custom",
      label: str(x.label, 80) || "Link",
      url: str(x.url, 300) || "/",
      target: x.target === "_blank" ? "_blank" : "_self",
      badge: str(x.badge, 20),
      badge_color: str(x.badge_color, 20),
      ref: str(x.ref, 40),
      children: cleanItems(x.children, depth + 1),
    };
  });
}

function cleanBuilder(raw: unknown): AppearHeaderBuilder {
  const allowed = new Set(["logo", "menu", "search", "account", "wishlist", "cart"]);
  const out: AppearHeaderBuilder = { left: [], center: [], right: [] };
  const seen = new Set<string>();
  const src = (raw && typeof raw === "object" ? raw : {}) as Record<string, unknown>;
  for (const slot of ["left", "center", "right"] as const) {
    for (const el of (Array.isArray(src[slot]) ? src[slot] : []).slice(0, 8)) {
      const e = str(el, 20);
      if (!allowed.has(e) || seen.has(e)) continue;
      seen.add(e);
      out[slot].push(e);
    }
  }
  if (!out.left.length && !out.center.length && !out.right.length) return defaultAppearHeaderBuilder();
  return out;
}

function headerHas(builder: AppearHeaderBuilder, el: string) {
  return builder.left.includes(el) || builder.center.includes(el) || builder.right.includes(el);
}

function cleanIcons(raw: unknown): AppearHeader["icons"] {
  const d = defaultAppearHeader().icons;
  const src = (raw && typeof raw === "object" ? raw : {}) as Record<string, unknown>;
  const pick = (slot: keyof typeof APPEAR_HEADER_ICON_OPTS, fallback: string) => {
    const v = str(src[slot], 30);
    return (APPEAR_HEADER_ICON_OPTS[slot] as readonly string[]).includes(v) ? v : fallback;
  };
  return {
    search: pick("search", d.search),
    account: pick("account", d.account),
    wishlist: pick("wishlist", d.wishlist),
    cart: pick("cart", d.cart),
  };
}

/** Ensure Primary menu includes News (route marks active — never pre-selected). */
function ensureNewsInMenus(menus: AppearMenu[]): AppearMenu[] {
  const primaryId = menus.find((m) => m.id === "menu_primary")?.id
    ?? menus.find((m) => m.is_default)?.id
    ?? menus[0]?.id;
  if (!primaryId) return menus;
  return menus.map((m) => {
    if (m.id !== primaryId) return m;
    const items = m.items ?? [];
    const has = items.some((it) => {
      const url = (it.url || "").toLowerCase().trim();
      const lab = (it.label || "").toLowerCase().trim();
      return url === "/news" || lab === "news";
    });
    if (has) return m;
    return {
      ...m,
      items: [...items, { id: "i_news", type: "page" as const, label: "News", url: "/news", target: "_self" as const, children: [] }],
    };
  });
}

export function hydrateAppearance(raw: unknown, lookFallback?: "sharp" | "minimal" | "soft"): StoreAppearance {
  const d = emptyAppearance();
  if (!raw || typeof raw !== "object") {
    if (lookFallback) d.general.look = lookFallback;
    return d;
  }
  const a = raw as Record<string, unknown>;
  const menusRaw = Array.isArray(a.menus)
    ? (a.menus as Record<string, unknown>[]).slice(0, 20).map((m, i) => ({
        id: str(m.id, 40) || `menu_${i}`,
        name: str(m.name, 80) || "Menu",
        is_default: Boolean(m.is_default),
        items: cleanItems(m.items),
      }))
    : d.menus;
  const menus = ensureNewsInMenus(menusRaw.length ? menusRaw : d.menus);
  const loc = (a.locations ?? {}) as Record<string, unknown>;
  const h = (a.header ?? {}) as Record<string, unknown>;
  const mob = (h.mobile ?? {}) as Record<string, unknown>;
  const f = (a.footer ?? {}) as Record<string, unknown>;
  const brand = (f.brand ?? {}) as Record<string, unknown>;
  const nl = (f.newsletter ?? {}) as Record<string, unknown>;
  const bottom = (f.bottom ?? {}) as Record<string, unknown>;
  const pays = (bottom.payments ?? {}) as Record<string, unknown>;
  const g = (a.general ?? {}) as Record<string, unknown>;
  const colors = (g.colors ?? {}) as Record<string, unknown>;
  const fonts = (g.fonts ?? {}) as Record<string, unknown>;
  const typeRaw = (g.type ?? {}) as Record<string, Record<string, unknown>>;
  const builder = cleanBuilder(h.builder);
  let layout: AppearHeader["layout"] =
    h.layout === "logo_center" || h.layout === "compact" || h.layout === "builder" ? h.layout : "logo_left";
  if (layout === "builder") layout = builder.center.includes("menu") ? "logo_center" : "logo_left";
  let search: AppearHeader["search"] = h.search === "icon" || h.search === "hidden" ? h.search : "expanded";
  const showAccount = h.show_account !== undefined ? Boolean(h.show_account) : headerHas(builder, "account");
  const showWishlist = h.show_wishlist !== undefined ? Boolean(h.show_wishlist) : headerHas(builder, "wishlist");
  const showCart = h.show_cart !== undefined ? Boolean(h.show_cart) : headerHas(builder, "cart");
  if (search !== "hidden" && !headerHas(builder, "search") && h.search === undefined) search = "expanded";
  const icons = cleanIcons(h.icons);
  const look =
    g.look === "minimal" || g.look === "soft"
      ? g.look
      : lookFallback === "minimal" || lookFallback === "soft"
        ? lookFallback
        : "sharp";
  const gd = defaultAppearGeneral();
  const type = { ...gd.type };
  for (const k of Object.keys(type) as (keyof typeof type)[]) {
    const row = typeRaw[k] ?? {};
    const weight = Number(row.weight);
    const font = str(row.font, 20);
    type[k] = {
      size: Math.min(72, Math.max(10, Math.round(Number(row.size) || type[k].size))),
      weight: [400, 500, 600, 700, 800].includes(weight) ? weight : type[k].weight,
      lh: Math.min(2.2, Math.max(1, Number(row.lh) || type[k].lh)),
      font: ["display", "body", "jakarta", "inter", "serif"].includes(font) ? font : type[k].font,
    };
  }
  const br = str(g.button_radius, 20);
  const disp = str(fonts.display, 20);
  const body = str(fonts.body, 20);

  return {
    version: 1,
    menus,
    locations: {
      primary: loc.primary ? str(loc.primary, 40) : null,
      secondary: loc.secondary ? str(loc.secondary, 40) : null,
      footer_1: loc.footer_1 ? str(loc.footer_1, 40) : null,
      footer_2: loc.footer_2 ? str(loc.footer_2, 40) : null,
      mobile: loc.mobile ? str(loc.mobile, 40) : null,
    },
    header: {
      builder,
      layout,
      logo_width: Math.min(180, Math.max(90, Math.round(Number(h.logo_width) || 130))),
      sticky: h.sticky !== false,
      transparent: Boolean(h.transparent),
      blur: h.blur !== false,
      border: h.border !== false,
      search,
      show_account: showAccount,
      show_wishlist: showWishlist,
      show_cart: showCart,
      cart_style: h.cart_style === "cart" || icons.cart === "shopping-cart" ? "cart" : "bag",
      cart_show_count: h.cart_show_count !== false,
      cart_show_label: Boolean(h.cart_show_label),
      wishlist_show_count: h.wishlist_show_count !== false,
      wishlist_show_label: Boolean(h.wishlist_show_label),
      wishlist_pref_v2: 1,
      icons,
      mobile: {
        show_search: mob.show_search !== false,
        show_account: mob.show_account !== false,
        show_wishlist: Boolean(mob.show_wishlist),
        show_cart: mob.show_cart !== false,
      },
    },
    footer: {
      ...d.footer,
      layout: f.layout === "newsletter" || f.layout === "3col" ? f.layout : "4col",
      bg: hex(f.bg, d.footer.bg),
      heading_color: str(f.heading_color, 40) || d.footer.heading_color,
      link_color: str(f.link_color, 40) || d.footer.link_color,
      link_hover: hex(f.link_hover, d.footer.link_hover),
      brand: {
        show_logo: brand.show_logo !== false,
        bio: str(brand.bio, 400),
        social: brand.social !== false,
      },
      newsletter: {
        on: Boolean(nl.on),
        heading: str(nl.heading, 80) || d.footer.newsletter.heading,
        sub: str(nl.sub, 160),
        placeholder: str(nl.placeholder, 60) || d.footer.newsletter.placeholder,
        button: str(nl.button, 40) || d.footer.newsletter.button,
      },
      columns: Array.isArray(f.columns) && f.columns.length
        ? (f.columns as Record<string, unknown>[]).slice(0, 4).map((c) => ({
            type: str(c.type, 20) || "menu",
            title: str(c.title, 40) || "Links",
            menu_location: c.menu_location ? str(c.menu_location, 40) : undefined,
          }))
        : d.footer.columns,
      bottom: {
        copyright: str(bottom.copyright, 200) || d.footer.bottom.copyright,
        payments: {
          cod: pays.cod !== false,
          upi: pays.upi !== false,
          cards: pays.cards !== false,
        },
        legal_menu: bottom.legal_menu ? str(bottom.legal_menu, 40) : null,
      },
    },
    general: {
      look,
      colors: {
        primary: hex(colors.primary, gd.colors.primary),
        secondary: hex(colors.secondary, gd.colors.secondary),
        tertiary: hex(colors.tertiary, gd.colors.tertiary),
        background: hex(colors.background, gd.colors.background),
        foreground: hex(colors.foreground, gd.colors.foreground),
        muted: hex(colors.muted, gd.colors.muted),
        border: hex(colors.border, gd.colors.border),
        card: hex(colors.card, gd.colors.card),
        success: hex(colors.success, gd.colors.success),
        danger: hex(colors.danger, gd.colors.danger),
      },
      fonts: {
        display: disp === "inter" || disp === "serif" ? disp : "jakarta",
        body: body === "jakarta" ? "jakarta" : "inter",
      },
      type,
      button_radius: br === "pill" || br === "soft" || br === "sharp" ? br : "auto",
      link_underline: Boolean(g.link_underline),
      content_width: Math.min(1600, Math.max(960, Math.round(Number(g.content_width) || 1280))),
    },
  };
}

export function menuForLocation(app: StoreAppearance, slot: keyof AppearLocations): AppearMenuItem[] {
  const id = app.locations[slot];
  if (!id) return [];
  const menu = app.menus.find((m) => m.id === id);
  return menu?.items ?? [];
}

export function syncHeaderBuilder(h: AppearHeader): AppearHeader {
  const builder: AppearHeaderBuilder = { left: ["logo"], center: [], right: [] };
  if (h.layout === "logo_center") builder.center.push("menu");
  else builder.left.push("menu");
  if (h.search !== "hidden") builder.right.push("search");
  if (h.show_account) builder.right.push("account");
  if (h.show_wishlist) builder.right.push("wishlist");
  if (h.show_cart) builder.right.push("cart");
  return {
    ...h,
    builder,
    cart_style: h.icons.cart === "shopping-cart" ? "cart" : "bag",
  };
}

function fontStack(key: string) {
  if (key === "serif") return "var(--font-serif), Georgia, serif";
  if (key === "jakarta") return "var(--font-display), var(--font-jakarta), system-ui, sans-serif";
  return "var(--font-sans), var(--font-inter), system-ui, sans-serif";
}

/** Inline CSS for catalog shell from Appearance → General (Ashwa general_css port). */
export function appearanceGeneralCss(g: AppearGeneral): string {
  const c = g.colors;
  const display = fontStack(g.fonts.display);
  const body = fontStack(g.fonts.body);
  const resolve = (row: AppearTypeRow) => {
    const f = row.font;
    if (f === "body" || f === "inter") return f === "inter" ? fontStack("inter") : body;
    if (f === "jakarta") return fontStack("jakarta");
    if (f === "serif") return fontStack("serif");
    return display;
  };
  let css =
    `:root{` +
    `--accent:${c.primary};--accent-2:${c.secondary};` +
    `--background:${c.background};--foreground:${c.foreground};--muted:${c.muted};` +
    `--card:${c.card};--border:${c.border};` +
    `--ring:color-mix(in oklab,${c.primary} 28%,transparent);` +
    `--font-display:${display};--font-sans:${body};` +
    `--vit-h1:${g.type.h1.size}px;--vit-h2:${g.type.h2.size}px;--vit-h3:${g.type.h3.size}px;` +
    `--vit-h4:${g.type.h4.size}px;--vit-p:${g.type.p.size}px;--vit-small:${g.type.small.size}px;` +
    `--vit-content:${g.content_width}px;` +
    `}` +
    `[data-store-appear]{font-family:var(--font-sans);font-size:var(--vit-p);color:var(--foreground);background:var(--background);}` +
    `[data-store-appear] .font-display{font-family:var(--font-display);}` +
    `[data-store-appear] .max-w-7xl{max-width:var(--vit-content)!important;}` +
    `[data-store-appear] h1{font-family:${resolve(g.type.h1)};font-size:var(--vit-h1);font-weight:${g.type.h1.weight};line-height:${g.type.h1.lh};}` +
    `[data-store-appear] h2{font-family:${resolve(g.type.h2)};font-size:var(--vit-h2);font-weight:${g.type.h2.weight};line-height:${g.type.h2.lh};}` +
    `[data-store-appear] h3{font-family:${resolve(g.type.h3)};font-size:var(--vit-h3);font-weight:${g.type.h3.weight};line-height:${g.type.h3.lh};}` +
    `[data-store-appear] h4{font-family:${resolve(g.type.h4)};font-size:var(--vit-h4);font-weight:${g.type.h4.weight};line-height:${g.type.h4.lh};}` +
    `[data-store-appear] .bg-accent{background-color:var(--accent);}` +
    `[data-store-appear] .text-accent{color:var(--accent);}`;
  if (g.link_underline) css += `[data-store-appear] a:hover{text-decoration:underline;text-underline-offset:3px;}`;
  if (g.button_radius === "pill") css += `[data-store-appear] .rounded-pill,[data-store-appear] button.rounded-full{border-radius:999px!important;}`;
  else if (g.button_radius === "sharp") css += `[data-store-appear] .rounded-pill,[data-store-appear] button.rounded-full{border-radius:0!important;}`;
  else if (g.button_radius === "soft") css += `[data-store-appear] .rounded-pill,[data-store-appear] button.rounded-full{border-radius:14px!important;}`;
  return css;
}

/** Menu catalog sources for the Menus builder (Vishnuit paths). */
export function appearancePageSources(): { type: string; label: string; url: string; ref: string }[] {
  return [
    { type: "page", label: "Home", url: "/", ref: "home" },
    { type: "page", label: "Shop All", url: "/shop", ref: "shop" },
    { type: "page", label: "About Us", url: "/about", ref: "about" },
    { type: "page", label: "News / Blog", url: "/news", ref: "news" },
    { type: "page", label: "Contact", url: "/contact", ref: "contact" },
    { type: "page", label: "Track Order", url: "/track", ref: "track" },
    { type: "page", label: "Privacy Policy", url: "/policy/privacy", ref: "privacy" },
    { type: "page", label: "Terms of Service", url: "/policy/terms", ref: "terms" },
    { type: "page", label: "Refund Policy", url: "/policy/refund", ref: "refund" },
    { type: "page", label: "Shipping Policy", url: "/policy/shipping", ref: "shipping" },
    { type: "system", label: "Account", url: "/account", ref: "account" },
    { type: "system", label: "Wishlist", url: "/account?tab=wishlist", ref: "wishlist" },
    { type: "system", label: "Cart", url: "/cart", ref: "cart" },
    { type: "system", label: "Login", url: "/login", ref: "login" },
  ];
}

export function newMenuItem(partial?: Partial<AppearMenuItem>): AppearMenuItem {
  return {
    id: `i_${Math.random().toString(36).slice(2, 10)}`,
    type: partial?.type || "custom",
    label: partial?.label || "Link",
    url: partial?.url || "/",
    target: partial?.target || "_self",
    badge: "",
    badge_color: "",
    ref: partial?.ref || "",
    children: [],
  };
}

export function resolveMenuHref(base: string, url: string) {
  if (!url || url === "/") return base || "/";
  if (/^(https?:\/\/|mailto:|tel:|#)/i.test(url)) return url;
  const path = url.startsWith("/") ? url : `/${url}`;
  return `${base}${path}` || path;
}
