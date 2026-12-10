"use client";
import { useMemo, useState } from "react";
import { Check, ChevronDown, Eye, FileText, LayoutGrid, Menu, Plus } from "lucide-react";
import { cn } from "@/lib/utils";
import { btnDark, btnLight, input } from "@/components/store/ui";
import {
  APPEAR_LOCATIONS_META, appearancePageSources, newMenuItem,
  type AppearLocations, type AppearMenu, type AppearMenuItem, type StoreAppearance,
} from "@/lib/store-appearance";

type Src = { type: string; label: string; url: string; ref: string };
type CatSrc = { name: string; slug: string };
type PostSrc = { title: string; slug: string };
type ProdSrc = { name: string; slug: string };

const cardSm = "rounded-2xl border border-border bg-card";
const inputSm = cn(input, "!rounded-xl !px-3 !py-2.5 text-[13px]");

function countItems(list: AppearMenuItem[]): number {
  return list.reduce((n, it) => n + 1 + countItems(it.children || []), 0);
}

function findPath(id: string, list: AppearMenuItem[], trail: { list: AppearMenuItem[]; index: number; node: AppearMenuItem }[] = []): typeof trail | null {
  for (let i = 0; i < list.length; i++) {
    const t = trail.concat([{ list, index: i, node: list[i] }]);
    if (list[i].id === id) return t;
    if (list[i].children?.length) {
      const f = findPath(id, list[i].children, t);
      if (f) return f;
    }
  }
  return null;
}

function Switch({ on, onChange }: { on: boolean; onChange: (v: boolean) => void }) {
  return (
    <button type="button" role="switch" aria-checked={on} onClick={() => onChange(!on)}
      className={cn("relative h-6 w-10 shrink-0 rounded-full transition", on ? "bg-foreground" : "bg-foreground/20")}>
      <span className={cn("absolute top-0.5 size-5 rounded-full bg-white shadow transition-all", on ? "left-[18px]" : "left-0.5")} />
    </button>
  );
}

/** Ashwa-parity Menus editor: Add items (left) + Structure / Show in (right). */
export function AppearanceMenusEditor({
  appearance, setAppearance, categories, posts, products, onDirty,
}: {
  appearance: StoreAppearance;
  setAppearance: (fn: (p: StoreAppearance) => StoreAppearance) => void;
  categories: CatSrc[];
  posts: PostSrc[];
  products: ProdSrc[];
  onDirty?: () => void;
}) {
  const [mode, setMode] = useState<"edit" | "locations">("edit");
  const [menuId, setMenuId] = useState(appearance.menus[0]?.id || "");
  const [openId, setOpenId] = useState<string | null>(null);
  const [status, setStatus] = useState("Ready");
  const [statusWarn, setStatusWarn] = useState(false);
  const [checked, setChecked] = useState<Record<string, boolean>>({});
  const [customUrl, setCustomUrl] = useState("");
  const [customLabel, setCustomLabel] = useState("");
  const [createOpen, setCreateOpen] = useState(false);
  const [createName, setCreateName] = useState("");

  const current = appearance.menus.find((m) => m.id === menuId) || appearance.menus[0];
  const items = current?.items || [];

  const pageSources = useMemo(() => appearancePageSources().filter((s) => s.type === "page"), []);
  const systemSources = useMemo(() => appearancePageSources().filter((s) => s.type === "system"), []);
  const catSources = useMemo(
    () => categories.map((c) => ({ type: "category", label: c.name, url: `/shop?c=${encodeURIComponent(c.slug)}`, ref: `cat:${c.slug}` })),
    [categories],
  );
  const prodSources = useMemo(
    () => products.slice(0, 40).map((p) => ({ type: "custom", label: p.name, url: `/p/${encodeURIComponent(p.slug)}`, ref: `prod:${p.slug}` })),
    [products],
  );
  const postSources = useMemo(
    () => posts.slice(0, 40).map((p) => ({ type: "custom", label: p.title, url: `/news/${encodeURIComponent(p.slug)}`, ref: `post:${p.slug}` })),
    [posts],
  );

  const sections: { key: string; title: string; rows: Src[] }[] = [
    { key: "pages", title: "Pages", rows: pageSources },
    { key: "categories", title: "Product categories", rows: catSources },
    { key: "products", title: "Products", rows: prodSources },
    { key: "posts", title: "Blog / posts", rows: postSources },
    { key: "system", title: "Account links", rows: systemSources },
  ];

  function dirty(msg = "Unsaved changes") {
    setStatus(msg);
    setStatusWarn(true);
    onDirty?.();
  }

  function flash(msg: string) {
    setStatus(msg);
    setStatusWarn(true);
    setTimeout(() => setStatus((s) => (s === msg ? "Unsaved changes" : s)), 1800);
  }

  function patchMenus(fn: (menus: AppearMenu[]) => AppearMenu[]) {
    setAppearance((p) => ({ ...p, menus: fn(p.menus.map((m) => ({ ...m, items: structuredClone(m.items) }))) }));
  }

  function setItems(next: AppearMenuItem[]) {
    if (!current) return;
    patchMenus((menus) => menus.map((m) => (m.id === current.id ? { ...m, items: next } : m)));
    dirty();
  }

  function updateItems(mut: (list: AppearMenuItem[]) => void) {
    if (!current) return;
    const clone = structuredClone(current.items) as AppearMenuItem[];
    mut(clone);
    setItems(clone);
  }

  function addFromChecked(key: string) {
    const sec = sections.find((s) => s.key === key);
    if (!sec) return;
    const rows = sec.rows.filter((r) => checked[`${key}:${r.ref}`]);
    if (!rows.length) { flash("Select at least one item"); return; }
    const norm = (u: string) => (u || "/").trim().replace(/\/+$/, "") || "/";
    const existing = new Set(items.map((it) => `${(it.label || "").trim().toLowerCase()}|${norm(it.url)}`));
    const fresh = rows.filter((r) => !existing.has(`${r.label.trim().toLowerCase()}|${norm(r.url)}`));
    if (!fresh.length) { flash("Those links are already in this menu"); return; }
    setItems([
      ...items,
      ...fresh.map((r) => newMenuItem({ type: r.type, label: r.label, url: r.url, ref: r.ref })),
    ]);
    setChecked((c) => {
      const n = { ...c };
      rows.forEach((r) => { delete n[`${key}:${r.ref}`]; });
      return n;
    });
  }

  function addCustom() {
    let url = customUrl.trim();
    const label = customLabel.trim();
    if (!url || !label) { flash("Enter URL and link text"); return; }
    if (!/^(https?:\/\/|\/|#|mailto:|tel:)/i.test(url)) url = `/${url.replace(/^\/+/, "")}`;
    setItems([...items, newMenuItem({ label, url, type: "custom" })]);
    setCustomUrl("");
    setCustomLabel("");
  }

  function move(id: string, dir: number) {
    updateItems((list) => {
      const path = findPath(id, list);
      if (!path) return;
      const last = path[path.length - 1];
      const j = last.index + dir;
      if (j < 0 || j >= last.list.length) return;
      const tmp = last.list[last.index];
      last.list[last.index] = last.list[j];
      last.list[j] = tmp;
    });
  }

  function indent(id: string) {
    updateItems((list) => {
      const path = findPath(id, list);
      if (!path || path.length > 3) return;
      const last = path[path.length - 1];
      if (last.index < 1) { flash("Move it below another item first"); return; }
      const prev = last.list[last.index - 1];
      const node = last.list.splice(last.index, 1)[0];
      prev.children = prev.children || [];
      prev.children.push(node);
    });
  }

  function outdent(id: string) {
    updateItems((list) => {
      const path = findPath(id, list);
      if (!path || path.length < 2) return;
      const last = path[path.length - 1];
      const parentCtx = path[path.length - 2];
      const node = last.list.splice(last.index, 1)[0];
      parentCtx.list.splice(parentCtx.index + 1, 0, node);
    });
  }

  function removeItem(id: string) {
    updateItems((list) => {
      const path = findPath(id, list);
      if (!path) return;
      const last = path[path.length - 1];
      last.list.splice(last.index, 1);
    });
    if (openId === id) setOpenId(null);
  }

  function patchItem(id: string, patch: Partial<AppearMenuItem>) {
    updateItems((list) => {
      const path = findPath(id, list);
      if (!path) return;
      Object.assign(path[path.length - 1].node, patch);
    });
  }

  function setLoc(slot: keyof AppearLocations, menu: string | null) {
    setAppearance((p) => ({ ...p, locations: { ...p.locations, [slot]: menu } }));
    dirty();
  }

  function toggleShowIn(slot: keyof AppearLocations, on: boolean) {
    if (!current) return;
    setAppearance((p) => ({
      ...p,
      locations: { ...p.locations, [slot]: on ? current.id : (p.locations[slot] === current.id ? null : p.locations[slot]) },
    }));
    dirty();
  }

  function createMenu() {
    const name = createName.trim() || "New menu";
    const id = `menu_${Math.random().toString(36).slice(2, 10)}`;
    setAppearance((p) => ({ ...p, menus: [...p.menus, { id, name, is_default: false, items: [] }] }));
    setMenuId(id);
    setCreateName("");
    setCreateOpen(false);
    dirty();
  }

  function deleteMenu() {
    if (!current || appearance.menus.length <= 1) return;
    if (!confirm("Delete this menu?")) return;
    const id = current.id;
    const fallback = appearance.menus.find((m) => m.id !== id)?.id || null;
    setAppearance((p) => {
      const menus = p.menus.filter((m) => m.id !== id);
      const locations = { ...p.locations };
      (Object.keys(locations) as (keyof AppearLocations)[]).forEach((k) => {
        if (locations[k] === id) locations[k] = fallback;
      });
      return { ...p, menus, locations };
    });
    setMenuId(fallback || "");
    dirty();
  }

  function renameMenu(name: string) {
    if (!current) return;
    patchMenus((menus) => menus.map((m) => (m.id === current.id ? { ...m, name } : m)));
    dirty();
  }

  function drawRows(list: AppearMenuItem[], depth: number): React.ReactNode {
    return list.map((it) => {
      const open = openId === it.id;
      return (
        <div key={it.id} className="border-b border-border/70 bg-card last:border-0">
          <div className="flex items-center gap-1.5 py-1.5 pr-2" style={{ paddingLeft: 10 + depth * 14 }}>
            {depth ? <span className="text-[10px] font-bold text-muted">↳</span> : <span className="grid size-5 place-items-center rounded bg-foreground/5 text-[9px] font-bold text-muted">{depth + 1}</span>}
            <button type="button" onClick={() => setOpenId(open ? null : it.id)} className="min-w-0 flex-1 text-left">
              <span className="block truncate text-[12px] font-semibold">{it.label}</span>
              <span className="block truncate text-[10px] text-muted">{it.url}</span>
            </button>
            <button type="button" onClick={() => setOpenId(open ? null : it.id)} className="grid size-6 place-items-center rounded-md text-muted hover:bg-foreground/5" aria-label="Edit">{open ? "▴" : "▾"}</button>
          </div>
          {open && (
            <div className="space-y-1.5 border-t border-border/50 bg-foreground/[.03] py-2 pr-2" style={{ paddingLeft: 10 + depth * 14 }}>
              <label className="block text-[10px] font-bold tracking-wide text-muted uppercase">Label
                <input value={it.label} onChange={(e) => patchItem(it.id, { label: e.target.value })} className="mt-1 h-8 w-full rounded-lg border border-border bg-card px-2 text-[12px]" />
              </label>
              <label className="block text-[10px] font-bold tracking-wide text-muted uppercase">URL
                <input value={it.url} onChange={(e) => patchItem(it.id, { url: e.target.value })} className="mt-1 h-8 w-full rounded-lg border border-border bg-card px-2 text-[12px]" />
              </label>
              <label className="flex items-center gap-2 text-[11px] font-semibold">
                <input type="checkbox" checked={it.target === "_blank"} onChange={(e) => patchItem(it.id, { target: e.target.checked ? "_blank" : "_self" })} /> Open in new tab
              </label>
              <div className="flex flex-wrap gap-1">
                <button type="button" onClick={() => move(it.id, -1)} className="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">↑</button>
                <button type="button" onClick={() => move(it.id, 1)} className="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">↓</button>
                <button type="button" onClick={() => indent(it.id)} className="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">→ Nest</button>
                <button type="button" onClick={() => outdent(it.id)} className="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">← Out</button>
                <button type="button" onClick={() => removeItem(it.id)} className="rounded-md border border-red-200 bg-card px-1.5 py-0.5 text-[10px] font-semibold text-red-600">Remove</button>
              </div>
            </div>
          )}
          {it.children?.length ? drawRows(it.children, depth + 1) : null}
        </div>
      );
    });
  }

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 className="font-display text-xl font-extrabold tracking-tight">Menus</h2>
          <p className="mt-0.5 text-[13px] text-muted">Link trees for header, footer and more.</p>
        </div>
        <div className="inline-flex rounded-lg border border-border bg-card p-0.5 text-[11px] font-bold">
          <button type="button" onClick={() => setMode("edit")} className={cn("rounded-md px-2.5 py-1", mode === "edit" ? "bg-foreground text-background" : "text-muted hover:text-foreground")}>Edit</button>
          <button type="button" onClick={() => setMode("locations")} className={cn("rounded-md px-2.5 py-1", mode === "locations" ? "bg-foreground text-background" : "text-muted hover:text-foreground")}>Locations</button>
        </div>
      </div>

      {mode === "locations" ? (
        <div className={cn(cardSm, "overflow-hidden")}>
          <div className="border-b border-border px-3 py-2.5">
            <div className="flex items-start gap-2.5">
              <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5"><LayoutGrid className="size-4" /></span>
              <div>
                <h3 className="font-display text-[15px] font-bold">Where each menu shows</h3>
                <p className="text-[12px] text-muted">One menu per slot — same chrome as Storefront sections.</p>
              </div>
            </div>
          </div>
          <div className="divide-y divide-border">
            {APPEAR_LOCATIONS_META.map((loc) => (
              <div key={loc.key} className="flex flex-wrap items-center gap-3 px-3 py-2.5">
                <div className="min-w-0 flex-1">
                  <p className="text-[13px] font-semibold">{loc.label}</p>
                  <p className="text-[12px] text-muted">{loc.hint}</p>
                </div>
                <select className={cn(inputSm, "w-48 shrink-0")} value={appearance.locations[loc.key] || ""} onChange={(e) => setLoc(loc.key, e.target.value || null)}>
                  <option value="">— Select —</option>
                  {appearance.menus.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </select>
              </div>
            ))}
          </div>
        </div>
      ) : (
        <>
          <div className={cn(cardSm, "flex flex-wrap items-center gap-2.5 px-3 py-2.5")}>
            <div className="flex min-w-0 flex-1 items-start gap-2.5">
              <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5"><Menu className="size-4" /></span>
              <div className="min-w-0">
                <p className="text-[13px] font-bold">Active menu</p>
                <p className="text-[11px] text-muted">Pick which menu to edit.</p>
              </div>
            </div>
            <select className={cn(inputSm, "min-w-[12rem] flex-1")} value={current?.id} onChange={(e) => setMenuId(e.target.value)}>
              {appearance.menus.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
            </select>
            <button type="button" onClick={() => setCreateOpen(true)} className={cn(btnLight, "!py-1.5 text-[12px]")}><Plus className="size-3.5" /> New</button>
            {appearance.menus.length > 1 && current && (
              <button type="button" onClick={deleteMenu} className="inline-flex items-center rounded-full px-2.5 py-1.5 text-[12px] font-semibold text-red-600 hover:bg-red-50">Delete</button>
            )}
          </div>

          <div className="grid items-start gap-3.5 min-[900px]:grid-cols-[minmax(14rem,16rem)_minmax(0,1fr)]">
            {/* Add items — Ashwa left rail */}
            <aside className={cn(cardSm, "self-start overflow-hidden")}>
              <div className="border-b border-border px-3 py-2.5">
                <div className="flex items-start gap-2">
                  <span className="grid size-8 shrink-0 place-items-center rounded-xl bg-foreground/5"><Plus className="size-3.5" /></span>
                  <div>
                    <h3 className="font-display text-[15px] font-bold">Add items</h3>
                    <p className="text-[12px] text-muted">Pages, products, custom links.</p>
                  </div>
                </div>
              </div>
              {sections.map((sec, i) => (
                <details key={sec.key} className="group border-b border-border" open={i === 0}>
                  <summary className="flex cursor-pointer list-none items-center justify-between px-3 py-2 text-[12px] font-semibold marker:content-none [&::-webkit-details-marker]:hidden">
                    <span className="truncate">{sec.title}{sec.rows.length > 0 && <span className="ml-1.5 text-[11px] font-bold text-muted">{sec.rows.length}</span>}</span>
                    <ChevronDown className="size-3.5 shrink-0 text-muted transition group-open:rotate-180" />
                  </summary>
                  <div className="space-y-2 px-3 pb-3">
                    {!sec.rows.length ? (
                      <p className="px-1 text-[12px] text-muted">Nothing here yet.</p>
                    ) : (
                      <>
                        <div className="max-h-36 space-y-0.5 overflow-y-auto">
                          {sec.rows.map((row) => {
                            const k = `${sec.key}:${row.ref}`;
                            const on = !!checked[k];
                            return (
                              <label key={k} className="flex cursor-pointer items-center gap-1.5 rounded-lg px-1.5 py-1 text-[12px] hover:bg-foreground/[.04]">
                                <span className={cn("grid size-4 shrink-0 place-items-center rounded-[5px] border", on ? "border-foreground bg-foreground text-background" : "border-border bg-background")}>
                                  {on && <Check className="size-3" />}
                                </span>
                                <input type="checkbox" className="sr-only" checked={on} onChange={(e) => setChecked((c) => ({ ...c, [k]: e.target.checked }))} />
                                <span className="truncate">{row.label}</span>
                              </label>
                            );
                          })}
                        </div>
                        <button type="button" onClick={() => addFromChecked(sec.key)} className="w-full rounded-lg border border-border bg-background py-1.5 text-[11px] font-bold hover:bg-foreground/5">Add to menu</button>
                      </>
                    )}
                  </div>
                </details>
              ))}
              <details className="group">
                <summary className="flex cursor-pointer list-none items-center justify-between px-3 py-2 text-[12px] font-semibold marker:content-none [&::-webkit-details-marker]:hidden">
                  Custom link
                  <ChevronDown className="size-3.5 text-muted transition group-open:rotate-180" />
                </summary>
                <div className="space-y-2 px-3 pb-3">
                  <input value={customUrl} onChange={(e) => setCustomUrl(e.target.value)} placeholder="URL" className={cn(inputSm, "!py-2.5")} />
                  <input value={customLabel} onChange={(e) => setCustomLabel(e.target.value)} placeholder="Link text" className={cn(inputSm, "!py-2.5")} />
                  <button type="button" onClick={addCustom} className="w-full rounded-lg border border-border bg-background py-1.5 text-[11px] font-bold hover:bg-foreground/5">Add custom link</button>
                </div>
              </details>
            </aside>

            <div className="min-w-0 space-y-2.5">
              <section className={cn(cardSm, "p-3.5 sm:p-4")}>
                <div className="mb-3 flex items-start gap-2.5">
                  <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5"><FileText className="size-4" /></span>
                  <div>
                    <h3 className="font-display text-[15px] font-bold">Structure</h3>
                    <p className="text-[12px] text-muted">Click a row to edit · ↑↓ · → nest · ← out.</p>
                  </div>
                </div>
                <label className="mb-4 block">
                  <span className="mb-1.5 block text-[12px] font-semibold">Menu name</span>
                  <input value={current?.name || ""} onChange={(e) => renameMenu(e.target.value)} className={inputSm} />
                </label>
                <div className="mb-2 flex items-center justify-between">
                  <p className="text-[13px] font-semibold text-muted">Items</p>
                  <p className="text-[13px] font-semibold text-muted">{countItems(items)} item{countItems(items) === 1 ? "" : "s"}</p>
                </div>
                <div className="min-h-[180px] overflow-hidden rounded-xl border border-border bg-foreground/[.03]">
                  {!items.length ? (
                    <div className="flex flex-col items-center justify-center px-3 py-10 text-center">
                      <p className="text-[13px] font-semibold">No items yet</p>
                      <p className="mt-1 max-w-[12rem] text-[11px] text-muted">Pick items on the left, then Add.</p>
                    </div>
                  ) : drawRows(items, 0)}
                </div>
              </section>

              <section className={cn(cardSm, "overflow-hidden")}>
                <div className="border-b border-border px-3 py-2.5">
                  <div className="flex items-start gap-2.5">
                    <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5"><Eye className="size-4" /></span>
                    <div>
                      <h3 className="font-display text-[15px] font-bold">Show in</h3>
                      <p className="text-[12px] text-muted">Assign this menu to storefront slots.</p>
                    </div>
                  </div>
                </div>
                <div className="divide-y divide-border">
                  {APPEAR_LOCATIONS_META.map((loc) => {
                    const owner = appearance.locations[loc.key];
                    const ownerName = owner && owner !== current?.id ? appearance.menus.find((m) => m.id === owner)?.name : null;
                    const on = owner === current?.id;
                    return (
                      <div key={loc.key} className="flex min-w-0 items-center gap-3 px-3 py-2.5 hover:bg-foreground/[.02]">
                        <div className="min-w-0 flex-1 overflow-hidden">
                          <p className="truncate text-[13px] font-semibold">{loc.label}</p>
                          <p className="truncate text-[12px] text-muted">{loc.hint}{ownerName ? ` · replaces ${ownerName}` : ""}</p>
                        </div>
                        <Switch on={on} onChange={(v) => toggleShowIn(loc.key, v)} />
                      </div>
                    );
                  })}
                </div>
              </section>

              <p className={cn("text-[12px] font-semibold", statusWarn ? "text-amber-600" : "text-muted")}>{status}</p>
            </div>
          </div>
        </>
      )}

      {createOpen && (
        <div className="fixed inset-0 z-[90] flex items-center justify-center bg-black/40 p-4" onClick={() => setCreateOpen(false)}>
          <div className="w-full max-w-sm rounded-2xl border border-border bg-card p-5 shadow-xl" onClick={(e) => e.stopPropagation()}>
            <p className="font-display text-lg font-bold">New menu</p>
            <p className="mt-0.5 text-[13px] text-muted">Give it a name, then add links.</p>
            <label className="mt-4 block">
              <span className="mb-1.5 block text-[12px] font-semibold">Name</span>
              <input autoFocus value={createName} onChange={(e) => setCreateName(e.target.value)} className={inputSm} placeholder="e.g. Footer links" />
            </label>
            <div className="mt-5 flex justify-end gap-2">
              <button type="button" onClick={() => setCreateOpen(false)} className={btnLight}>Cancel</button>
              <button type="button" onClick={createMenu} className={btnDark}>Create</button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
