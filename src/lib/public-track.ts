/** Client-safe public order-tracking helpers (masking + response shape). */

export type PublicTrackItem = { name: string; variant: string | null; qty: number; price: number };

export type PublicTrackResult = {
  no: string;
  status: string;
  at: string;
  subtotal: number;
  items: PublicTrackItem[];
  log: { s: string; at: string }[];
  tracking: { courier: string; number: string; url: string } | null;
  etd: string | null;
  phoneMasked: string | null;
  emailMasked: string | null;
  addressMasked: string | null;
  nameMasked: string;
};

export function maskPhone(phone: string | null | undefined): string | null {
  const d = String(phone ?? "").replace(/\D/g, "");
  if (d.length < 4) return phone ? "••••" : null;
  const last = d.slice(-4);
  if (d.length >= 12 && d.startsWith("91")) return `+91 ••••••${last}`;
  return `••••••${last}`;
}

export function maskEmail(email: string | null | undefined): string | null {
  const e = String(email ?? "").trim().toLowerCase();
  const i = e.indexOf("@");
  if (i < 1) return email ? "••••@••••" : null;
  const user = e.slice(0, i);
  const domain = e.slice(i + 1);
  const keep = user.slice(0, Math.min(1, user.length));
  return `${keep}•••@${domain}`;
}

export function maskName(name: string | null | undefined): string {
  const parts = String(name ?? "Customer").trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return "Customer";
  return parts.map((p) => (p.length <= 1 ? p : `${p[0]}${"•".repeat(Math.min(4, p.length - 1))}`)).join(" ");
}

/** Keep city / PIN vibe; hide the street line. */
export function maskAddress(address: string | null | undefined, shipTo?: { city?: string; pincode?: string } | null): string | null {
  const city = shipTo?.city?.trim();
  const pin = String(shipTo?.pincode ?? "").replace(/\D/g, "").slice(0, 6);
  if (city || pin) {
    const pinMask = pin.length === 6 ? `${pin.slice(0, 3)}•••` : pin || null;
    return [city, pinMask].filter(Boolean).join(" · ") || null;
  }
  const raw = String(address ?? "").trim();
  if (!raw) return null;
  const first = raw.split(/[\n,]/)[0]?.trim() ?? "";
  if (first.length <= 4) return "••••";
  return `${first.slice(0, 2)}••••`;
}

export function digitsPhone(v: string): string {
  return v.replace(/\D/g, "").replace(/^91(?=\d{10}$)/, "").replace(/^0(?=\d{10}$)/, "");
}

export const TRACK_STEPS = ["new", "confirmed", "shipped", "delivered"] as const;
