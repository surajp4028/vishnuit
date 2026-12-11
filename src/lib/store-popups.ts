export type PopupPosition = "tl" | "tc" | "tr" | "ml" | "mc" | "mr" | "bl" | "bc" | "br";

export type StorePopup = {
  id: string;
  name: string;
  status: "draft" | "published";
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

export function emptyPopup(id = `p${Date.now().toString(36)}`): StorePopup {
  return {
    id,
    name: "New popup",
    status: "draft",
    image: "",
    eyebrow: "Limited offer",
    title: "A little something for you",
    body: "Share a short offer and send shoppers to the right page.",
    cta: "Shop now",
    link: "",
    bg: "#ffffff",
    color: "#0a0f1f",
    accent: "#1d4ed8",
    position: "mc",
    delay: 1,
    autoClose: 0,
    closeButton: true,
    animation: "fade",
    corners: "soft",
    shadow: "soft",
    trigger: "load",
    scrollPercent: 40,
    frequency: "once",
    frequencyCount: 3,
    pages: "all",
  };
}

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
    out.push({
      id: str(p.id, 40) || `p${out.length}`,
      name: str(p.name, 60) || "Popup",
      status: p.status === "published" ? "published" : "draft",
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
    });
  }
  return out;
}
