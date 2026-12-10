import "server-only";
import { exec, query, queryOne } from "./db";
import { str } from "./store-auth";

/** A reusable product attribute (Size, Colour, Material…) kept in the store's library. */
export type Attr = { name: string; values: string[]; swatches?: Record<string, string> };
const HEX = /^#[0-9a-f]{6}$/i;

export function cleanAttributes(input: unknown): Attr[] {
  const seen = new Set<string>();
  return (Array.isArray(input) ? input : []).slice(0, 30).map((a: Record<string, unknown>) => {
    const name = str(a?.name, 30);
    const values = [...new Set((Array.isArray(a?.values) ? a.values : []).map((v: unknown) => str(v, 40)).filter(Boolean))].slice(0, 60);
    const sw = a?.swatches && typeof a.swatches === "object" ? (a.swatches as Record<string, unknown>) : {};
    const swatches = Object.fromEntries(values.filter((v) => typeof sw[v] === "string" && HEX.test(sw[v] as string)).map((v) => [v, String(sw[v]).toLowerCase()]));
    return { name, values, ...(Object.keys(swatches).length ? { swatches } : {}) };
  }).filter((a) => a.name && a.values.length && !seen.has(a.name.toLowerCase()) && seen.add(a.name.toLowerCase()));
}

export async function getAttributes(storeId: number): Promise<Attr[]> {
  const r = await queryOne<{ attributes: unknown }>("SELECT attributes FROM stores WHERE id=?", [storeId]);
  const v = typeof r?.attributes === "string" ? JSON.parse(r.attributes) : r?.attributes;
  if (v == null) {
    // First visit: build the library from options already used on this store's products.
    const rows = await query<{ options: unknown }>("SELECT options FROM store_products WHERE store_id=?", [storeId]);
    const opts = rows.flatMap((x) => ((typeof x.options === "string" ? JSON.parse(x.options) : x.options) as Attr[] | null) ?? []);
    await exec("UPDATE stores SET attributes=? WHERE id=?", ["[]", storeId]);
    await mergeIntoLibrary(storeId, opts.map((o) => cleanAttributes([o])[0]).filter(Boolean));
    const again = await queryOne<{ attributes: unknown }>("SELECT attributes FROM stores WHERE id=?", [storeId]);
    return cleanAttributes(typeof again?.attributes === "string" ? JSON.parse(again.attributes) : again?.attributes ?? []);
  }
  return cleanAttributes(v);
}

/** Add any new option names / values / swatches used on a product to the store's library. */
export async function mergeIntoLibrary(storeId: number, options: Attr[]) {
  if (!options.length) return;
  const lib = await getAttributes(storeId);
  let changed = false;
  for (const o of options) {
    const a = lib.find((x) => x.name.toLowerCase() === o.name.toLowerCase());
    if (!a) { lib.push({ name: o.name, values: [...o.values], ...(o.swatches ? { swatches: { ...o.swatches } } : {}) }); changed = true; continue; }
    for (const v of o.values) if (!a.values.some((x) => x.toLowerCase() === v.toLowerCase())) { a.values.push(v); changed = true; }
    for (const [v, hex] of Object.entries(o.swatches ?? {})) if (!a.swatches?.[v]) { a.swatches = { ...a.swatches, [v]: hex }; changed = true; }
  }
  if (changed) await exec("UPDATE stores SET attributes=? WHERE id=?", [JSON.stringify(cleanAttributes(lib)), storeId]);
}

/** Detect value renames between two lists (same length → by index; single swap → removed→added). */
export function valueRenameMap(oldVals: string[], newVals: string[]): Record<string, string> {
  const map: Record<string, string> = {};
  if (oldVals.length === newVals.length) {
    for (let i = 0; i < oldVals.length; i++) {
      if (oldVals[i] !== newVals[i]) map[oldVals[i]] = newVals[i];
    }
    return map;
  }
  const newLower = new Set(newVals.map((v) => v.toLowerCase()));
  const oldLower = new Set(oldVals.map((v) => v.toLowerCase()));
  const removed = oldVals.filter((v) => !newLower.has(v.toLowerCase()));
  const added = newVals.filter((v) => !oldLower.has(v.toLowerCase()));
  if (removed.length === 1 && added.length === 1) map[removed[0]] = added[0];
  return map;
}

/**
 * Push library attribute edits onto every product that uses them:
 * rename option names/values, rewrite variant keys, sync colour swatches.
 */
export async function cascadeAttributesToProducts(storeId: number, prev: Attr[], next: Attr[]): Promise<number> {
  const prevBy = new Map(prev.map((a) => [a.name.toLowerCase(), a]));
  const nextBy = new Map(next.map((a) => [a.name.toLowerCase(), a]));

  // Attribute name renames: unpaired old → unpaired new with best value overlap.
  const nameMap = new Map<string, string>(); // oldNameLower → newName
  const claimed = new Set<string>();
  for (const o of prev) {
    if (nextBy.has(o.name.toLowerCase())) {
      claimed.add(o.name.toLowerCase());
      continue;
    }
    let best: Attr | null = null;
    let bestScore = 0;
    for (const n of next) {
      if (claimed.has(n.name.toLowerCase()) || prevBy.has(n.name.toLowerCase())) continue;
      const score = o.values.filter((v) => n.values.some((w) => w.toLowerCase() === v.toLowerCase())).length;
      if (score > bestScore) {
        bestScore = score;
        best = n;
      }
    }
    if (best && bestScore > 0) {
      nameMap.set(o.name.toLowerCase(), best.name);
      claimed.add(best.name.toLowerCase());
    }
  }

  const rows = await query<{ id: number; options: unknown; variants: unknown }>(
    "SELECT id, options, variants FROM store_products WHERE store_id=? AND (status IS NULL OR status<>'trash')",
    [storeId],
  );
  let touched = 0;
  for (const row of rows) {
    let options = (typeof row.options === "string" ? JSON.parse(row.options) : row.options) as {
      name?: string; values?: string[]; swatches?: Record<string, string>;
    }[] | null;
    let variants = (typeof row.variants === "string" ? JSON.parse(row.variants) : row.variants) as {
      key?: string; price?: number | null; stock?: number | null; sku?: string | null;
    }[] | null;
    if (!Array.isArray(options) || !options.length) continue;

    let changed = false;
    const renamedOpts = options.map((o) => {
      const oname = String(o.name ?? "");
      const mappedName = nameMap.get(oname.toLowerCase()) ?? oname;
      const oldAttr = prevBy.get(oname.toLowerCase()) ?? prevBy.get(mappedName.toLowerCase());
      const lib = nextBy.get(mappedName.toLowerCase()) ?? nextBy.get(oname.toLowerCase());
      if (!lib) {
        if (mappedName !== oname) {
          changed = true;
          return { ...o, name: mappedName };
        }
        return o;
      }
      const renames = oldAttr ? valueRenameMap(oldAttr.values, lib.values) : {};
      const values = (Array.isArray(o.values) ? o.values : []).map((v) => {
        const nv = renames[v] ?? v;
        if (nv !== v) changed = true;
        return nv;
      });
      if (mappedName !== oname) changed = true;
      const sw: Record<string, string> = { ...(o.swatches ?? {}) };
      for (const [from, to] of Object.entries(renames)) {
        if (sw[from]) {
          sw[to] = sw[from];
          delete sw[from];
          changed = true;
        }
      }
      // Library swatches win for matching values (manual colour codes).
      for (const v of values) {
        const hex = lib.swatches?.[v];
        if (hex && HEX.test(hex) && sw[v] !== hex.toLowerCase()) {
          sw[v] = hex.toLowerCase();
          changed = true;
        }
      }
      return {
        name: mappedName,
        values,
        ...(Object.keys(sw).length ? { swatches: sw } : {}),
      };
    });

    if (Array.isArray(variants) && variants.length && (Object.keys(Object.fromEntries([...nameMap])).length || prev.length)) {
      variants = variants.map((vr) => {
        const key = String(vr.key ?? "");
        if (!key) return vr;
        const parts = key.split(" / ");
        if (parts.length !== renamedOpts.length) return vr;
        let kChanged = false;
        const nextParts = parts.map((part, i) => {
          const opt = renamedOpts[i];
          const oldAttr = prevBy.get(String(options![i]?.name ?? "").toLowerCase());
          const lib = nextBy.get(String(opt.name ?? "").toLowerCase());
          const renames = oldAttr && lib ? valueRenameMap(oldAttr.values, lib.values) : {};
          const nv = renames[part] ?? part;
          if (nv !== part) kChanged = true;
          return nv;
        });
        if (!kChanged) return vr;
        changed = true;
        return { ...vr, key: nextParts.join(" / ") };
      });
    }

    if (!changed) continue;
    await exec("UPDATE store_products SET options=?, variants=? WHERE id=? AND store_id=?", [
      JSON.stringify(renamedOpts),
      JSON.stringify(Array.isArray(variants) ? variants : []),
      row.id,
      storeId,
    ]);
    touched++;
  }
  return touched;
}
