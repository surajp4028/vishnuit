/** Destination-based shipping zones (Woo-style, India). Pure helpers — safe for client + server. */

export type PayMethodShip = "cod" | "upi" | "razorpay";

export type ShippingZone = {
  id: string;
  name: string;
  sort: number;
  /** GST state codes this zone covers (e.g. "07" Delhi). Empty when catchAll. */
  states: string[];
  /** PIN prefixes (e.g. "110", "122") — matched before state when PIN is present. */
  pinPrefixes: string[];
  /** Optional city names (lowercase compare). */
  cities: string[];
  /** Last-resort zone when nothing else matches. */
  catchAll: boolean;
  cod: number;
  upi: number;
  razorpay: number;
  /** null/undefined = use store-wide freeAbove. */
  freeAbove: number | null;
};

export type ShippingRules = {
  cod: number;
  upi: number;
  razorpay: number;
  freeAbove: number;
  minOrder: number;
  perItem: boolean;
  returns: { on: boolean; days: number };
  /** Seller dispatch / tax origin — default Delhi (07). */
  originState: string;
  zonesEnabled: boolean;
  zones: ShippingZone[];
};

export const DEFAULT_ORIGIN_STATE = "07"; // Delhi

export function delhiNcrPreset(rates?: Partial<Pick<ShippingZone, "cod" | "upi" | "razorpay">>): ShippingZone {
  return {
    id: "delhi-ncr",
    name: "Delhi NCR",
    sort: 10,
    states: ["07"],
    // Delhi 110*, Gurugram 122*, Faridabad 121*, Noida/Ghaziabad 201*
    pinPrefixes: ["110", "122", "121", "201"],
    cities: ["delhi", "new delhi", "noida", "gurugram", "gurgaon", "faridabad", "ghaziabad"],
    catchAll: false,
    cod: rates?.cod ?? 49,
    upi: rates?.upi ?? 29,
    razorpay: rates?.razorpay ?? 29,
    freeAbove: null,
  };
}

export function restOfIndiaPreset(rates?: Partial<Pick<ShippingZone, "cod" | "upi" | "razorpay">>): ShippingZone {
  return {
    id: "rest-india",
    name: "Rest of India",
    sort: 100,
    states: [],
    pinPrefixes: [],
    cities: [],
    catchAll: true,
    cod: rates?.cod ?? 79,
    upi: rates?.upi ?? 49,
    razorpay: rates?.razorpay ?? 49,
    freeAbove: null,
  };
}

export function defaultZones(): ShippingZone[] {
  return [delhiNcrPreset(), restOfIndiaPreset()];
}

export type ShipDest = { state?: string | null; pincode?: string | null; city?: string | null };

function pinMatch(prefixes: string[], pin: string) {
  if (!pin || pin.length < 3) return false;
  return prefixes.some((p) => p && pin.startsWith(p));
}

function cityMatch(cities: string[], city: string) {
  const c = city.trim().toLowerCase();
  if (!c) return false;
  return cities.some((x) => x && (c === x || c.includes(x) || x.includes(c)));
}

/** Pick the best zone for a destination. PIN > city > state > catchAll. */
export function matchShippingZone(zones: ShippingZone[], dest: ShipDest): ShippingZone | null {
  if (!zones.length) return null;
  const sorted = [...zones].sort((a, b) => a.sort - b.sort || a.name.localeCompare(b.name));
  const pin = String(dest.pincode ?? "").replace(/\D/g, "").slice(0, 6);
  const city = String(dest.city ?? "");
  const state = String(dest.state ?? "");

  if (pin.length >= 3) {
    const byPin = sorted.find((z) => !z.catchAll && pinMatch(z.pinPrefixes, pin));
    if (byPin) return byPin;
  }
  if (city.trim()) {
    const byCity = sorted.find((z) => !z.catchAll && cityMatch(z.cities, city));
    if (byCity) return byCity;
  }
  if (state) {
    const byState = sorted.find((z) => !z.catchAll && z.states.includes(state));
    if (byState) return byState;
  }
  return sorted.find((z) => z.catchAll) ?? null;
}

/** Rate for a method from a zone or flat rules. */
export function zoneMethodRate(zone: ShippingZone | null, flat: Pick<ShippingRules, PayMethodShip>, method: PayMethodShip) {
  if (zone) return Math.max(0, Number(zone[method]) || 0);
  return Math.max(0, Number(flat[method]) || 0);
}

export function zoneFreeAbove(zone: ShippingZone | null, globalFree: number) {
  if (zone && zone.freeAbove != null && Number.isFinite(zone.freeAbove)) return Math.max(0, zone.freeAbove);
  return Math.max(0, globalFree || 0);
}

/** Sanitize zones from seller form / JSON. */
export function cleanZones(raw: unknown): ShippingZone[] {
  if (!Array.isArray(raw)) return [];
  const out: ShippingZone[] = [];
  const seen = new Set<string>();
  for (const row of raw.slice(0, 20)) {
    if (!row || typeof row !== "object") continue;
    const r = row as Record<string, unknown>;
    let id = String(r.id ?? "").trim().slice(0, 40).replace(/[^\w-]/g, "") || `z${out.length + 1}`;
    if (seen.has(id)) id = `${id}-${out.length}`;
    seen.add(id);
    const money = (v: unknown) => Math.min(1_000_000, Math.max(0, Math.round((Number(v) || 0) * 100) / 100));
    const states = (Array.isArray(r.states) ? r.states : [])
      .map((s) => String(s).trim())
      .filter((s) => /^\d{2}$/.test(s))
      .slice(0, 40);
    const pinPrefixes = (Array.isArray(r.pinPrefixes) ? r.pinPrefixes : [])
      .map((s) => String(s).replace(/\D/g, "").slice(0, 6))
      .filter((s) => s.length >= 2)
      .slice(0, 40);
    const cities = (Array.isArray(r.cities) ? r.cities : [])
      .map((s) => String(s).trim().toLowerCase().slice(0, 80))
      .filter(Boolean)
      .slice(0, 40);
    const freeRaw = r.freeAbove;
    const freeAbove = freeRaw === "" || freeRaw == null ? null : money(freeRaw);
    out.push({
      id,
      name: String(r.name ?? "Zone").trim().slice(0, 80) || "Zone",
      sort: Math.min(9999, Math.max(0, Math.round(Number(r.sort) || (out.length + 1) * 10))),
      states,
      pinPrefixes,
      cities,
      catchAll: Boolean(r.catchAll),
      cod: money(r.cod),
      upi: money(r.upi),
      razorpay: money(r.razorpay),
      freeAbove,
    });
  }
  // At most one catch-all — keep the last one.
  let sawCatch = false;
  for (let i = out.length - 1; i >= 0; i--) {
    if (!out[i].catchAll) continue;
    if (sawCatch) out[i] = { ...out[i], catchAll: false };
    else sawCatch = true;
  }
  return out;
}
