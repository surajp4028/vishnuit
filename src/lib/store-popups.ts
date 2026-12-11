export type PopupPosition = "tl" | "tc" | "tr" | "ml" | "mc" | "mr" | "bl" | "bc" | "br";
export type PopupLayout = "split" | "stack" | "bar";

export type StorePopup = {
  id: string;
  name: string;
  status: "draft" | "published";
  template: string;
  layout: PopupLayout;
  image: string;
  eyebrow: string;
  title: string;
  body: string;
  cta: string;
  link: string;
  bg: string;
  color: string;
  accent: string;
  position: PopupPosition;
  delay: number;
  autoClose: number;
  closeButton: boolean;
  animation: "fade" | "slide" | "zoom" | "none";
  corners: "sharp" | "soft" | "round";
  shadow: "none" | "soft" | "strong";
  trigger: "load" | "scroll" | "delay";
  scrollPercent: number;
  frequency: "once" | "times" | "always";
  frequencyCount: number;
  pages: "all" | "home";
  collectEmail: boolean;
  emailPlaceholder: string;
  choices: string[];
  choiceLabel: string;
  successText: string;
  dismissText: string;
};

const POS: PopupPosition[] = ["tl", "tc", "tr", "ml", "mc", "mr", "bl", "bc", "br"];

const str = (v: unknown, n: number) => String(v ?? "").trim().slice(0, n);
const hex = (v: unknown, fallback: string) => (/^#[0-9a-fA-F]{6}$/.test(String(v ?? "")) ? String(v).toLowerCase() : fallback);

function linkOk(link: string) {
  if (!link) return "";
  if (link.startsWith("/") && !link.startsWith("//") && !link.includes("\\")) return link.slice(0, 300);
  if (/^https?:\/\/[^\s]+$/i.test(link)) return link.slice(0, 300);
  return "";
}

function choicesOf(raw: unknown): string[] {
  const list = Array.isArray(raw) ? raw : typeof raw === "string" ? raw.split(",") : [];
  return list.map((c) => str(c, 24)).filter(Boolean).slice(0, 4);
}

export function emptyPopup(id = `p${Date.now().toString(36)}`): StorePopup {
  return {
    id,
    name: "Newsletter",
    status: "draft",
    template: "newsletter",
    layout: "split",
    image: "",
    eyebrow: "Members only",
    title: "Get 10% off your first order",
    body: "Join the list for new arrivals, early access, and a welcome code.",
    cta: "Subscribe",
    link: "",
    bg: "#ffffff",
    color: "#1a1a1a",
    accent: "#111111",
    position: "mc",
    delay: 1,
    autoClose: 0,
    closeButton: true,
    animation: "fade",
    corners: "soft",
    shadow: "strong",
    trigger: "load",
    scrollPercent: 40,
    frequency: "once",
    frequencyCount: 3,
    pages: "all",
    collectEmail: true,
    emailPlaceholder: "Email address",
    choices: ["Women", "Men", "Everyone"],
    choiceLabel: "I'm shopping for",
    successText: "You're on the list. Watch your inbox for the welcome code.",
    dismissText: "No thanks",
  };
}

export function defaultPopup(): StorePopup {
  return { ...emptyPopup("default-newsletter"), choices: ["Women", "Men", "Everyone"] };
}

export const POPUP_TEMPLATES: { id: string; name: string; hint: string; make: () => StorePopup }[] = [
  { id: "newsletter", name: "Newsletter", hint: "Photo, email, choices", make: () => emptyPopup("tpl") },
  {
    id: "welcome",
    name: "Welcome offer",
    hint: "Split photo and shop button",
    make: () => ({
      ...emptyPopup("tpl"),
      name: "Welcome offer",
      template: "welcome",
      eyebrow: "Welcome",
      title: "A little something for you",
      body: "Take 10% off your first order. The code is waiting in the shop.",
      cta: "Shop the offer",
      link: "/shop",
      collectEmail: false,
      choices: [],
      dismissText: "Maybe later",
      accent: "#1d4ed8",
    }),
  },
  {
    id: "sale",
    name: "Season sale",
    hint: "Bold split promotion",
    make: () => ({
      ...emptyPopup("tpl"),
      name: "Season sale",
      template: "sale",
      eyebrow: "This week only",
      title: "Season sale, up to 40% off",
      body: "Selected pieces, limited sizes. Ends Sunday night.",
      cta: "Shop the sale",
      link: "/shop",
      collectEmail: false,
      choices: [],
      bg: "#111111",
      color: "#ffffff",
      accent: "#f5c518",
      dismissText: "Not now",
    }),
  },
  {
    id: "arrival",
    name: "New arrival",
    hint: "Compact card",
    make: () => ({
      ...emptyPopup("tpl"),
      name: "New arrival",
      template: "arrival",
      layout: "stack",
      eyebrow: "Just in",
      title: "The new collection is here",
      body: "Fresh cuts, made to be worn every day.",
      cta: "See what is new",
      link: "/shop",
      collectEmail: false,
      choices: [],
      position: "br",
      accent: "#1d4ed8",
      dismissText: "",
      shadow: "soft",
    }),
  },
  {
    id: "shipping",
    name: "Free shipping",
    hint: "Slim bottom bar",
    make: () => ({
      ...emptyPopup("tpl"),
      name: "Free shipping",
      template: "shipping",
      layout: "bar",
      eyebrow: "",
      title: "Free shipping over ₹1,500",
      body: "Add a little more and delivery is on us.",
      cta: "Continue shopping",
      link: "/shop",
      collectEmail: false,
      choices: [],
      position: "bc",
      accent: "#111111",
      dismissText: "",
      corners: "round",
    }),
  },
];

export function sanitizePopups(raw: unknown, ownKey?: (k: string) => boolean): StorePopup[] {
  if (!Array.isArray(raw)) return [];
  const out: StorePopup[] = [];
  for (const item of raw.slice(0, 8)) {
    if (!item || typeof item !== "object") continue;
    const p = item as Record<string, unknown>;
    const image = str(p.image, 400);
    const safeImage = image && !image.includes("..") && (!ownKey || ownKey(image)) ? image : "";
    const position = POS.includes(p.position as PopupPosition) ? (p.position as PopupPosition) : "mc";
    const animation = p.animation === "slide" || p.animation === "zoom" || p.animation === "none" ? p.animation : "fade";
    const corners = p.corners === "sharp" || p.corners === "round" ? p.corners : "soft";
    const shadow = p.shadow === "none" || p.shadow === "strong" ? p.shadow : "soft";
    const trigger = p.trigger === "scroll" || p.trigger === "delay" ? p.trigger : "load";
    const frequency = p.frequency === "times" || p.frequency === "always" ? p.frequency : "once";
    const layout: PopupLayout = p.layout === "stack" || p.layout === "bar" || p.layout === "split" ? p.layout : ("layout" in p ? "split" : "stack");
    out.push({
      id: str(p.id, 40) || `p${out.length}`,
      name: str(p.name, 60) || "Popup",
      status: p.status === "published" ? "published" : "draft",
      template: str(p.template, 40),
      layout,
      image: safeImage,
      eyebrow: str(p.eyebrow, 40),
      title: str(p.title, 80),
      body: str(p.body, 280),
      cta: str(p.cta, 30),
      link: linkOk(str(p.link, 300)),
      bg: hex(p.bg, "#ffffff"),
      color: hex(p.color, "#0a0f1f"),
      accent: hex(p.accent, "#1d4ed8"),
      position,
      delay: Math.min(60, Math.max(0, Math.round(Number(p.delay) || 0))),
      autoClose: Math.min(120, Math.max(0, Math.round(Number(p.autoClose) || 0))),
      closeButton: p.closeButton !== false,
      animation,
      corners,
      shadow,
      trigger,
      scrollPercent: Math.min(100, Math.max(1, Math.round(Number(p.scrollPercent) || 40))),
      frequency,
      frequencyCount: Math.min(20, Math.max(1, Math.round(Number(p.frequencyCount) || 3))),
      pages: p.pages === "home" ? "home" : "all",
      collectEmail: Boolean(p.collectEmail),
      emailPlaceholder: str(p.emailPlaceholder, 40) || "Email address",
      choices: choicesOf(p.choices),
      choiceLabel: str(p.choiceLabel, 40),
      successText: str(p.successText, 160) || "You're on the list.",
      dismissText: str(p.dismissText, 30),
    });
  }
  return out;
}
