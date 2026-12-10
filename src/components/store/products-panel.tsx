"use client";
import { useEffect, useMemo, useRef, useState } from "react";
import { Film, Images, AlertTriangle, ChevronLeft, Copy, Download, ExternalLink, FileUp, Loader2, PackagePlus, Pencil, Plus, Search, Star, Trash2, X } from "lucide-react";
import { cn } from "@/lib/utils";
import { flattenTree } from "@/lib/category-tree";
import { isColourOption } from "@/lib/colors";
import { ValuesEditor, type Attr } from "@/components/seller/attributes";
import { api, btnDark, btnLight, card, Field, Gallery, ImagePick, imgUrl, inr, input, MediaPicker, ProgressRing, Toggle, uploadVideo } from "./ui";
import { describeGstClass, type GstClass } from "@/lib/gst-classes";

type Variant = { key: string; price: number | null; stock: number | null; sku?: string | null };
export type P = {
  id: number; category_id: number | null; name: string; slug: string; description: string | null; price: number; compare_price: number | null;
  sku: string | null; stock: number | null; images: string[]; options: { name: string; values: string[]; swatches?: Record<string, string> }[];
  variants: Variant[]; status: "active" | "draft" | "archived"; featured: boolean;
  gst_rate?: number | null; gst_class?: string | null; hsn?: string | null; low_stock?: number | null; ship_box?: { w: number | null; l: number | null; b: number | null; h: number | null } | null; related?: number[]; video?: string | null;
  product_type?: "simple" | "variable" | "affiliate" | "digital"; affiliate_url?: string | null; size_chart?: string | null;
  digital_files?: { name: string; key: string; bytes?: number | null }[];
};
export type C = { id: number; name: string; slug: string; parent_id?: number | null; sort?: number };

const cartesian = (opts: { name: string; values: string[] }[]) =>
  opts.filter((o) => o.values.length).reduce<string[]>((acc, o) => (acc.length ? acc.flatMap((a) => o.values.map((v) => `${a} / ${v}`)) : o.values.slice()), []);

/** Stock summary used by the list: total units (null = not tracked) and state vs the low-stock threshold. */
export function stockInfo(p: P) {
  const threshold = p.low_stock ?? 5;
  const tracked = p.variants.length ? p.variants.filter((v) => v.stock != null) : p.stock != null ? [{ stock: p.stock }] : [];
  if (!tracked.length) return { total: null as number | null, state: "untracked" as const, threshold, outVariants: 0 };
  const total = tracked.reduce((n, v) => n + (v.stock ?? 0), 0);
  const outVariants = p.variants.filter((v) => v.stock === 0).length;
  const state = total === 0 ? ("out" as const) : total <= threshold ? ("low" as const) : ("ok" as const);
  return { total, state, threshold, outVariants };
}
const STOCK_BADGE = {
  ok: "bg-emerald-500/10 text-emerald-600", low: "bg-amber-500/15 text-amber-700", out: "bg-red-500/10 text-red-600", untracked: "bg-foreground/5 text-muted",
};
const stockLabel = (s: ReturnType<typeof stockInfo>) => (s.state === "untracked" ? "Not tracked" : s.state === "out" ? "Out of stock" : `${s.total} in stock${s.state === "low" ? " · low" : ""}`);

export function ProductsPanel({ products, setProducts, categories, setCategories, limit, handle, attributes: initialAttrs, gstClasses = [] }: { products: P[]; setProducts: (p: P[]) => void; categories: C[]; setCategories: (c: C[]) => void; limit: number | null; handle: string; attributes: Attr[]; gstClasses?: GstClass[] }) {
  const [q, setQ] = useState("");
  const [cat, setCat] = useState<number | "all">("all");
  const [show, setShow] = useState<"all" | "active" | "draft" | "archived" | "low" | "out">("all");
  const [sort, setSort] = useState<"new" | "name" | "price" | "stock">("new");
  const [edit, setEdit] = useState<P | "new" | null>(null);
  const [dupFrom, setDupFrom] = useState<P | null>(null);
  const [attrs, setAttrs] = useState<Attr[]>(initialAttrs);
  const [xlsxBusy, setXlsxBusy] = useState(false);
  const xlsxRef = useRef<HTMLInputElement>(null);
  const [sel, setSel] = useState<number[]>([]);
  const [bulkAction, setBulkAction] = useState("");
  const [bulkCat, setBulkCat] = useState<number | "">("");
  const [bulkBusy, setBulkBusy] = useState(false);

  async function exportXlsx() {
    setXlsxBusy(true);
    try {
      const r = await fetch("/api/store/products/excel");
      if (!r.ok) throw new Error("Export failed");
      const blob = await r.blob();
      const a = document.createElement("a");
      a.href = URL.createObjectURL(blob);
      a.download = `${handle}-products.xlsx`;
      a.click();
      URL.revokeObjectURL(a.href);
    } catch { /* ignore */ }
    setXlsxBusy(false);
  }
  async function importXlsx(file: File) {
    setXlsxBusy(true);
    const fd = new FormData();
    fd.append("file", file);
    const r = await fetch("/api/store/products/excel", { method: "POST", body: fd });
    const j = await r.json().catch(() => ({}));
    setXlsxBusy(false);
    if (!r.ok) { alert(j.error || "Import failed"); return; }
    const imgBit = (j.imagesDownloaded || j.imagesFailed)
      ? ` Photos: ${j.imagesDownloaded ?? 0} downloaded${j.imagesFailed ? `, ${j.imagesFailed} failed` : ""}.`
      : "";
    alert(`Import done — created ${j.created ?? 0}, updated ${j.updated ?? 0}, skipped ${j.skipped ?? 0}.${imgBit}`);
    window.location.reload();
  }
  const catName = useMemo(() => Object.fromEntries(flattenTree(categories.map((c) => ({ ...c, parent_id: c.parent_id ?? null, sort: Number(c.sort ?? 0) }))).map((c) => [c.id, c.label])), [categories]);
  const counts = useMemo(() => {
    const s = products.map(stockInfo);
    return {
      all: products.filter((p) => p.status !== "archived").length,
      active: products.filter((p) => p.status === "active").length,
      draft: products.filter((p) => p.status === "draft").length,
      archived: products.filter((p) => p.status === "archived").length,
      low: s.filter((x, i) => products[i]?.status !== "archived" && x.state === "low").length,
      out: s.filter((x, i) => products[i]?.status !== "archived" && x.state === "out").length,
    };
  }, [products]);
  const list = useMemo(() => {
    const ql = q.toLowerCase();
    const out = products.filter((p) => {
      const s = stockInfo(p);
      return (cat === "all" || p.category_id === cat) &&
        (show === "all" ? p.status !== "archived" : show === "active" || show === "draft" || show === "archived" ? p.status === show : p.status !== "archived" && s.state === show) &&
        (!ql || p.name.toLowerCase().includes(ql) || (p.sku ?? "").toLowerCase().includes(ql) || p.variants.some((v) => (v.sku ?? "").toLowerCase().includes(ql)));
    });
    if (sort === "name") out.sort((a, b) => a.name.localeCompare(b.name));
    if (sort === "price") out.sort((a, b) => a.price - b.price);
    if (sort === "stock") out.sort((a, b) => (stockInfo(a).total ?? 1e9) - (stockInfo(b).total ?? 1e9));
    return out;
  }, [products, q, cat, show, sort]);
  const full = limit != null && products.length >= limit;
  const view = (p: P) => `/catalog/@${handle}/p/${p.slug}`;
  const allSelected = list.length > 0 && list.every((p) => sel.includes(p.id));
  const toggleSel = (id: number) => setSel((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
  const toggleAll = () => setSel(allSelected ? sel.filter((id) => !list.some((p) => p.id === id)) : [...new Set([...sel, ...list.map((p) => p.id)])]);

  async function quick(p: P, patch: Partial<P>) {
    setProducts(products.map((x) => (x.id === p.id ? { ...x, ...patch } : x)));
    await api(`/api/store/products/${p.id}`, "PATCH", { quick: true, ...patch });
  }

  async function duplicate(p: P) {
    if (full) return;
    const r = await api<{ ok?: boolean; error?: string; product?: P }>(`/api/store/products/${p.id}/duplicate`, "POST", {});
    if (!r.ok || !r.data.product) {
      alert(r.data.error || "Could not duplicate product.");
      return;
    }
    const copy = r.data.product;
    setProducts([copy, ...products]);
    setDupFrom(null);
    setEdit(copy);
  }

  async function applyBulk() {
    if (!sel.length || !bulkAction) return;
    setBulkBusy(true);
    const r = await api<{ ok?: boolean; error?: string; deleted?: number }>("/api/store/products/bulk", "POST", {
      action: bulkAction,
      ids: sel,
      ...(bulkAction === "category" ? { category_id: bulkCat === "" ? null : bulkCat } : {}),
    });
    setBulkBusy(false);
    if (!r.ok) { alert(r.data.error || "Bulk action failed"); return; }
    // Optimistic local update — reload on force_delete for accuracy.
    if (bulkAction === "force_delete") {
      window.location.reload();
      return;
    }
    setProducts(products.map((p) => {
      if (!sel.includes(p.id)) return p;
      if (bulkAction === "status_active") return { ...p, status: "active" as const };
      if (bulkAction === "status_draft") return { ...p, status: "draft" as const };
      if (bulkAction === "feature_on") return { ...p, featured: true };
      if (bulkAction === "feature_off") return { ...p, featured: false };
      if (bulkAction === "category") return { ...p, category_id: bulkCat === "" ? null : Number(bulkCat) };
      if (bulkAction === "trash" || bulkAction === "archive") return { ...p, status: "archived" as const, featured: false };
      if (bulkAction === "restore") return { ...p, status: "draft" as const };
      return p;
    }));
    setSel([]);
    setBulkAction("");
    setBulkCat("");
  }
  const onSaved = (p: P) => {
    setProducts(products.some((x) => x.id === p.id) ? products.map((x) => (x.id === p.id ? p : x)) : [p, ...products]);
    // keep the local attribute library in step with what the server merged
    setAttrs((lib) => {
      const next = lib.map((a) => ({ ...a, values: [...a.values] }));
      for (const o of p.options) {
        const a = next.find((x) => x.name.toLowerCase() === o.name.toLowerCase());
        if (!a) next.push({ name: o.name, values: [...o.values], swatches: o.swatches });
        else for (const v of o.values) if (!a.values.includes(v)) a.values.push(v);
      }
      return next;
    });
    setEdit(null); setDupFrom(null);
  };

  const Actions = ({ p }: { p: P }) => (
    <div className="flex items-center gap-1">
      <a href={view(p)} target="_blank" rel="noopener" title="View on store (new tab)" className="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground"><ExternalLink className="size-4" /></a>
      <button onClick={() => void duplicate(p)} disabled={full} title="Duplicate" className="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground disabled:opacity-30"><Copy className="size-4" /></button>
      <button onClick={() => setEdit(p)} title="Edit" className="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground"><Pencil className="size-4" /></button>
    </div>
  );
  const LiveToggle = ({ p }: { p: P }) => (
    p.status === "archived" ? (
      <button onClick={() => quick(p, { status: "draft" })} title="Archived (had orders) — tap to restore as draft" className="flex items-center gap-2 text-xs font-semibold text-amber-700">
        <span className="rounded-full bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold">Archived</span>
      </button>
    ) : (
    <button onClick={() => quick(p, { status: p.status === "active" ? "draft" : "active" })} title={p.status === "active" ? "Live — tap to hide" : "Hidden — tap to publish"} className="flex items-center gap-2 text-xs font-semibold">
      <span className={cn("relative h-5 w-9 rounded-full transition", p.status === "active" ? "bg-emerald-500" : "bg-foreground/15")}><span className={cn("absolute top-0.5 size-4 rounded-full bg-white shadow transition-all", p.status === "active" ? "left-[18px]" : "left-0.5")} /></span>
      <span className={p.status === "active" ? "text-emerald-600" : "text-muted"}>{p.status === "active" ? "Live" : "Draft"}</span>
    </button>
    )
  );

  return (
    <div>
      {/* toolbar */}
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
        <div className="relative flex-1">
          <Search className="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted" />
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search by name or SKU" className={cn(input, "pl-11")} />
        </div>
        <div className="flex gap-2">
          <select value={cat} onChange={(e) => setCat(e.target.value === "all" ? "all" : Number(e.target.value))} className={cn(input, "w-auto min-w-0 flex-1 py-3 text-sm sm:w-44")}>
            <option value="all">All categories</option>
            {Object.entries(catName).map(([id, l]) => <option key={id} value={id}>{l}</option>)}
          </select>
          <select value={sort} onChange={(e) => setSort(e.target.value as typeof sort)} className={cn(input, "w-auto py-3 text-sm")}>
            <option value="new">Newest</option><option value="name">Name</option><option value="price">Price</option><option value="stock">Stock (low first)</option>
          </select>
          <button type="button" onClick={exportXlsx} disabled={xlsxBusy || !products.length} title="Export Excel (image URLs)" className={cn(btnLight, "hidden shrink-0 sm:inline-flex")}><Download className="size-4" /> Export</button>
          <button type="button" onClick={() => xlsxRef.current?.click()} disabled={xlsxBusy} title="Import Excel — downloads remote photos" className={cn(btnLight, "hidden shrink-0 sm:inline-flex")}><FileUp className="size-4" /> Import</button>
          <input ref={xlsxRef} type="file" accept=".xlsx,.xlsm" className="hidden" onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ""; if (f) importXlsx(f); }} />
          <button onClick={() => { setDupFrom(null); setEdit("new"); }} disabled={full} className={cn(btnDark, "hidden shrink-0 sm:inline-flex")}><Plus className="size-4" /> Add product</button>
        </div>
      </div>
      <div className="mt-3 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">
        {([["all", "All"], ["active", "Live"], ["draft", "Draft"], ["archived", "Archived"], ["low", "Low stock"], ["out", "Out of stock"]] as const).map(([k, l]) => (
          <button key={k} onClick={() => { setShow(k); setSel([]); }} className={cn("inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-[13px] font-semibold", show === k ? "border-foreground bg-foreground text-background" : "border-border bg-card text-muted")}>
            {(k === "low" || k === "out") && counts[k] > 0 && <AlertTriangle className={cn("size-3.5", show === k ? "" : k === "out" ? "text-red-500" : "text-amber-500")} />}
            {l} <span className={show === k ? "opacity-70" : "opacity-60"}>{counts[k]}</span>
          </button>
        ))}
      </div>

      {sel.length > 0 && (
        <div className={cn(card, "mt-3 space-y-3 p-3 sm:p-3.5")}>
          <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
            <p className="text-sm font-semibold">{sel.length} selected</p>
            <select value={bulkAction} onChange={(e) => setBulkAction(e.target.value)} className="h-10 min-w-0 flex-1 rounded-xl border border-border bg-background px-3 text-sm outline-none sm:max-w-[15rem] sm:flex-none">
              <option value="">Bulk actions</option>
              <option value="status_active">Set to Live</option>
              <option value="status_draft">Set to Draft</option>
              <option value="feature_on">Feature on home</option>
              <option value="feature_off">Remove from home</option>
              <option value="category">Set category…</option>
              <option value="trash">Move to Archived</option>
              <option value="restore">Restore as Draft</option>
              <option value="force_delete">Delete permanently</option>
            </select>
            <button type="button" disabled={bulkBusy || !bulkAction} onClick={applyBulk} className={cn(btnDark, "h-10 px-4 text-sm")}>{bulkBusy ? <Loader2 className="size-4 animate-spin" /> : "Apply"}</button>
            <button type="button" onClick={() => { setSel([]); setBulkAction(""); setBulkCat(""); }} className={cn(btnLight, "h-10 px-4 text-sm")}>Clear</button>
          </div>
          {bulkAction === "category" && (
            <div className="rounded-xl border border-border bg-background p-3">
              <p className="mb-2 text-[12px] font-semibold text-muted">Replace category with:</p>
              <select value={bulkCat === "" ? "" : String(bulkCat)} onChange={(e) => setBulkCat(e.target.value === "" ? "" : Number(e.target.value))} className={cn(input, "max-w-sm")}>
                <option value="">No category</option>
                {Object.entries(catName).map(([id, l]) => <option key={id} value={id}>{l}</option>)}
              </select>
            </div>
          )}
        </div>
      )}

      {limit != null && (
        <div className="mt-3">
          <div className="flex justify-between text-xs font-semibold text-muted"><span>{products.length} of {limit} products used</span>{full && <span className="text-amber-600">Limit reached — upgrade to add more</span>}</div>
          <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-foreground/10"><div className={cn("h-full rounded-full", full ? "bg-amber-500" : "bg-foreground")} style={{ width: `${Math.min(100, (products.length / limit) * 100)}%` }} /></div>
        </div>
      )}

      {list.length === 0 ? (
        <div className={cn(card, "mt-5 p-10 text-center")}>
          <PackagePlus className="mx-auto size-8 text-muted" />
          <p className="mt-3 font-semibold">{products.length ? "No products match" : "Add your first product"}</p>
          <p className="mt-1 text-sm text-muted">Photos, price, sizes/colours — it takes a minute.</p>
          {!products.length && <button onClick={() => setEdit("new")} className={cn(btnDark, "mt-5")}><Plus className="size-4" /> Add product</button>}
        </div>
      ) : (
        <>
          {/* desktop table */}
          <div className={cn(card, "mt-5 hidden overflow-hidden md:block")}>
            <table className="w-full text-sm">
              <thead><tr className="border-b border-border bg-foreground/[.02] text-left text-[11px] font-bold tracking-wider text-muted uppercase"><th className="w-12 px-3 py-3"><input type="checkbox" checked={allSelected} onChange={toggleAll} aria-label="Select all" className="size-4 rounded border-border accent-foreground" /></th><th className="px-4 py-3">Product</th><th className="px-3 py-3">Price</th><th className="px-3 py-3">Stock</th><th className="px-3 py-3">Status</th><th className="px-3 py-3 text-center">Home</th><th className="px-3 py-3" /></tr></thead>
              <tbody>
                {list.map((p) => {
                  const s = stockInfo(p);
                  const on = sel.includes(p.id);
                  return (
                    <tr key={p.id} className="border-b border-border last:border-0 hover:bg-foreground/[.015]">
                      <td className="px-3 py-3">
                        <input type="checkbox" checked={on} onChange={() => toggleSel(p.id)} aria-label={`Select ${p.name}`} className="size-4 rounded border-border accent-foreground" />
                      </td>
                      <td className="px-4 py-3">
                        <button onClick={() => setEdit(p)} className="flex min-w-0 items-center gap-3 text-left">
                          <span className="size-14 shrink-0 overflow-hidden rounded-xl bg-foreground/5">
                            {/* eslint-disable-next-line @next/next/no-img-element */}
                            {p.images[0] && <img src={imgUrl(p.images[0])!} alt="" className="size-full object-cover" />}
                          </span>
                          <span className="min-w-0">
                            <span className="block max-w-[22rem] truncate font-semibold">{p.name}</span>
                            <span className="block truncate text-xs text-muted">{[p.category_id ? catName[p.category_id] : "No category", p.variants.length ? `${p.variants.length} variants` : null, p.sku ? `SKU ${p.sku}` : null, p.images.length ? `${p.images.length} photo${p.images.length > 1 ? "s" : ""}` : "No photo"].filter(Boolean).join(" · ")}</span>
                          </span>
                        </button>
                      </td>
                      <td className="px-3 py-3 whitespace-nowrap"><b>{inr(p.price)}</b>{p.compare_price ? <span className="block text-xs text-muted line-through">{inr(p.compare_price)}</span> : null}</td>
                      <td className="px-3 py-3"><span className={cn("inline-block rounded-full px-2.5 py-1 text-[11px] font-bold whitespace-nowrap", STOCK_BADGE[s.state])}>{stockLabel(s)}</span>{s.outVariants > 0 && s.state !== "out" && <span className="mt-1 block text-[11px] text-muted">{s.outVariants} variant{s.outVariants > 1 ? "s" : ""} sold out</span>}</td>
                      <td className="px-3 py-3"><LiveToggle p={p} /></td>
                      <td className="px-3 py-3 text-center"><button onClick={() => quick(p, { featured: !p.featured })} title="Show in Bestsellers on home" className={cn("inline-grid size-8 place-items-center rounded-full", p.featured ? "bg-amber-400/20 text-amber-500" : "text-muted hover:bg-foreground/5")}><Star className={cn("size-4", p.featured && "fill-current")} /></button></td>
                      <td className="px-3 py-3"><Actions p={p} /></td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          {/* phone cards */}
          <div className="mt-4 space-y-3 md:hidden">
            {list.map((p) => {
              const s = stockInfo(p);
              const on = sel.includes(p.id);
              return (
                <div key={p.id} className={cn(card, "min-w-0 p-3")}>
                  <div className="flex min-w-0 gap-3">
                    <input type="checkbox" checked={on} onChange={() => toggleSel(p.id)} aria-label={`Select ${p.name}`} className="mt-1 size-4 shrink-0 rounded border-border accent-foreground" />
                    <button onClick={() => setEdit(p)} className="size-20 shrink-0 overflow-hidden rounded-none bg-foreground/5">
                      {/* eslint-disable-next-line @next/next/no-img-element */}
                      {p.images[0] && <img src={imgUrl(p.images[0])!} alt="" className="size-full object-cover" />}
                    </button>
                    <div className="min-w-0 flex-1">
                      <button onClick={() => setEdit(p)} className="block w-full truncate text-left font-semibold">{p.name}</button>
                      <p className="truncate text-xs text-muted">{p.category_id ? catName[p.category_id] : "No category"}{p.variants.length ? ` · ${p.variants.length} variants` : ""}</p>
                      <p className="mt-1 text-sm"><b>{inr(p.price)}</b>{p.compare_price ? <span className="ml-1.5 text-xs text-muted line-through">{inr(p.compare_price)}</span> : null}</p>
                      <span className={cn("mt-1 inline-block rounded-full px-2 py-0.5 text-[11px] font-bold", STOCK_BADGE[s.state])}>{stockLabel(s)}</span>
                    </div>
                  </div>
                  <div className="mt-3 flex items-center justify-between border-t border-border pt-2.5">
                    <div className="flex items-center gap-3">
                      <LiveToggle p={p} />
                      <button onClick={() => quick(p, { featured: !p.featured })} className={cn("grid size-8 place-items-center rounded-full", p.featured ? "bg-amber-400/20 text-amber-500" : "text-muted")}><Star className={cn("size-4", p.featured && "fill-current")} /></button>
                    </div>
                    <Actions p={p} />
                  </div>
                </div>
              );
            })}
          </div>
        </>
      )}

      {!full && <button onClick={() => { setDupFrom(null); setEdit("new"); }} aria-label="Add product" className="fixed right-5 bottom-24 z-30 grid size-14 place-items-center rounded-full bg-foreground text-background shadow-2xl sm:hidden"><Plus className="size-6" /></button>}

      {edit && (
        <ProductEditor
          initial={edit === "new" ? null : edit}
          copyFrom={edit === "new" ? dupFrom : null}
          categories={categories}
          setCategories={setCategories}
          attributes={attrs}
          all={products}
          gstClasses={gstClasses}
          onClose={() => { setEdit(null); setDupFrom(null); }}
          onSaved={onSaved}
          onDeleted={(id, archived) => {
            setProducts(archived
              ? products.map((x) => (x.id === id ? { ...x, status: "archived" as const, featured: false } : x))
              : products.filter((x) => x.id !== id));
            setEdit(null);
          }}
        />
      )}
    </div>
  );
}

type Opt = { name: string; values: string[]; swatches: Record<string, string> };

function ProductEditor({ initial, copyFrom, categories, setCategories, attributes, all, gstClasses, onClose, onSaved, onDeleted }: { initial: P | null; copyFrom: P | null; categories: C[]; setCategories: (c: C[]) => void; attributes: Attr[]; all: P[]; gstClasses: GstClass[]; onClose: () => void; onSaved: (p: P) => void; onDeleted: (id: number, archived?: boolean) => void }) {
  const scrollRef = useRef<HTMLDivElement>(null);
  const nameRef = useRef<HTMLInputElement>(null);
  const src = initial ?? copyFrom;
  const inferredType = ((): "simple" | "variable" | "affiliate" | "digital" => {
    const t = src?.product_type;
    if (t === "affiliate" || t === "digital") return t;
    if ((src?.options?.length ?? 0) > 0 || (src?.variants?.length ?? 0) > 0) return "variable";
    if (t === "variable") return "variable";
    return "simple";
  })();
  const [f, setF] = useState(() => ({
    name: initial ? initial.name : copyFrom ? `${copyFrom.name} (copy)` : "",
    price: src ? String(src.price) : "", compare_price: src?.compare_price ? String(src.compare_price) : "",
    description: src?.description ?? "", sku: initial?.sku ?? "",
    gst_rate: src?.gst_class ? "" : (src?.gst_rate == null ? "" : String(Number(src.gst_rate))),
    gst_class: src?.gst_class ?? "",
    hsn: src?.hsn ?? "",
    weight: src?.ship_box?.w == null ? "" : String(src.ship_box.w), length: src?.ship_box?.l == null ? "" : String(src.ship_box.l),
    width: src?.ship_box?.b == null ? "" : String(src.ship_box.b), height: src?.ship_box?.h == null ? "" : String(src.ship_box.h),
    stock: src?.stock == null ? "" : String(src.stock), low_stock: src?.low_stock == null ? "" : String(src.low_stock),
    category_id: src?.category_id ?? null as number | null, images: src?.images ?? [], status: initial?.status ?? "active", featured: initial?.featured ?? false,
    options: (src?.options ?? []).map((o) => ({ name: o.name, values: [...o.values], swatches: o.swatches ?? {} })) as Opt[],
    related: (src?.related ?? []) as number[],
    video: (src?.video ?? null) as string | null,
    variants: (src?.variants ?? []).map((v) => ({ ...v, sku: initial ? v.sku ?? null : null })) as Variant[],
    product_type: inferredType as "simple" | "variable" | "affiliate" | "digital",
    affiliate_url: src?.affiliate_url ?? "",
    size_chart: (src?.size_chart && !src.size_chart.includes("\n") ? src.size_chart : "") || "",
    digital_files: (src?.digital_files ?? []) as { name: string; key: string; bytes?: number | null }[],
  }));
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const [newCat, setNewCat] = useState("");
  const [newParent, setNewParent] = useState<number | "">("");
  const [askDelete, setAskDelete] = useState(false);
  const [bulkStock, setBulkStock] = useState("");
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((s) => ({ ...s, [k]: v }));

  // Open at the top with the name field focused (never inherit a previous scroll / bottom focus).
  useEffect(() => {
    const body = scrollRef.current;
    if (body) body.scrollTop = 0;
    const id = window.requestAnimationFrame(() => {
      if (body) body.scrollTop = 0;
      try { nameRef.current?.focus({ preventScroll: true }); } catch { nameRef.current?.focus(); }
      if (body) body.scrollTop = 0;
    });
    return () => window.cancelAnimationFrame(id);
  }, []);

  const isVariable = f.product_type === "variable";
  const isAffiliate = f.product_type === "affiliate";
  const isDigital = f.product_type === "digital";
  const digRef = useRef<HTMLInputElement>(null);
  const [digBusy, setDigBusy] = useState(false);

  async function uploadDigital(file: File) {
    setDigBusy(true); setErr("");
    try {
      const start = await fetch("/api/store/digital", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ type: file.type || "application/octet-stream", size: file.size, name: file.name }) });
      const j = await start.json().catch(() => ({}));
      if (!start.ok) throw new Error(j.error || "Could not start upload");
      const put = await fetch(j.url, { method: "PUT", headers: j.headers, body: file });
      if (!put.ok) throw new Error("Upload to storage failed");
      const done = await fetch("/api/store/digital", { method: "PUT", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ key: j.key, name: file.name }) });
      const d = await done.json().catch(() => ({}));
      if (!done.ok) throw new Error(d.error || "Could not confirm upload");
      set("digital_files", [...f.digital_files, d.file].slice(0, 20));
    } catch (e) { setErr((e as Error).message); }
    setDigBusy(false);
  }
  const opts = isVariable
    ? f.options.map((o) => ({ name: o.name.trim(), values: o.values, ...(isColourOption(o.name) ? { swatches: o.swatches } : {}) })).filter((o) => o.name && o.values.length)
    : [];
  const keys = cartesian(opts);
  const variants = keys.map((k) => f.variants.find((v) => v.key === k) ?? { key: k, price: null, stock: null, sku: null });
  const setVariant = (key: string, patch: Partial<Variant>) => set("variants", [...variants.filter((x) => x.key !== key), { ...variants.find((x) => x.key === key)!, ...patch }]);
  const tree = flattenTree(categories.map((c) => ({ ...c, parent_id: c.parent_id ?? null, sort: Number(c.sort ?? 0) })));
  const tops = tree.filter((c) => c.depth === 0);
  const unusedAttrs = attributes.filter((a) => !f.options.some((o) => o.name.trim().toLowerCase() === a.name.toLowerCase()));
  const totalStock = isVariable
    ? (variants.length ? (variants.some((v) => v.stock != null) ? variants.reduce((n, v) => n + (v.stock ?? 0), 0) : null) : null)
    : f.stock === "" ? null : Number(f.stock);

  async function addCategory() {
    if (newCat.trim().length < 2) return;
    const r = await api<{ categories: C[] }>("/api/store/categories", "POST", { name: newCat, parent_id: newParent || null });
    if (r.ok) { setCategories(r.data.categories); const c = r.data.categories.find((x) => x.name === newCat.trim() && (x.parent_id ?? null) === (newParent || null)); if (c) set("category_id", c.id); setNewCat(""); }
    else setErr(r.data.error || "Could not add category");
  }
  async function save() {
    setErr(""); setBusy(true);
    const body = { ...f, options: opts, variants };
    const r = initial ? await api<{ product: P }>(`/api/store/products/${initial.id}`, "PATCH", body) : await api<{ product: P }>("/api/store/products", "POST", body);
    setBusy(false);
    if (r.ok) onSaved(r.data.product); else setErr(r.data.error || "Could not save");
  }
  async function remove(withImages: boolean) {
    if (!initial) return;
    setBusy(true); setAskDelete(false);
    const r = await api<{ warning?: string; archived?: boolean; message?: string }>(`/api/store/products/${initial.id}${withImages ? "?images=1" : ""}`, "DELETE");
    setBusy(false);
    if (r.ok) {
      if (r.data.message) alert(r.data.message);
      else if (r.data.warning) alert(r.data.warning);
      onDeleted(initial.id, !!r.data.archived);
    } else setErr(r.data.error || "Could not delete");
  }
  const section = "space-y-4 rounded-[1.4rem] border border-border p-4 sm:p-5";
  const h = (t: string, sub?: string) => <div><p className="font-display text-[15px] font-bold">{t}</p>{sub && <p className="text-xs text-muted">{sub}</p>}</div>;

  return (
    // Right-side panel (full screen on phones). Clicking outside doesn't close it, so a half-filled product isn't lost.
    <div className="fixed inset-0 z-[80] flex justify-end bg-black/40 backdrop-blur-[2px] animate-[fadeIn_.2s_ease]">
      <div className="flex h-full w-full animate-[slideInRight_.32s_cubic-bezier(.2,.8,.2,1)] flex-col bg-background shadow-[-30px_0_80px_-20px_rgba(0,0,0,.35)] sm:max-w-2xl sm:rounded-l-[2rem] sm:border-l sm:border-border">
        <header className="flex items-center gap-3 border-b border-border px-4 py-3">
          <button onClick={onClose} aria-label="Close" className="grid size-10 place-items-center rounded-full hover:bg-foreground/5"><ChevronLeft className="size-5 sm:hidden" /><X className="hidden size-5 sm:block" /></button>
          <h2 className="flex-1 font-display text-lg font-bold">{initial ? "Edit product" : copyFrom ? "Duplicate product" : "New product"}</h2>
          {initial && <button onClick={() => setAskDelete(true)} disabled={busy} aria-label="Delete" className="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10"><Trash2 className="size-4.5" /></button>}
        </header>
        {askDelete && initial && (
          <div className="fixed inset-0 z-[90] grid place-items-center bg-black/50 p-4" onClick={() => setAskDelete(false)}>
            <div onClick={(e) => e.stopPropagation()} className="w-full max-w-sm rounded-3xl bg-background p-6 shadow-2xl">
              <p className="font-display text-lg font-bold">Delete “{initial.name}”?</p>
              <p className="mt-1 text-sm text-muted">Orders are never deleted. If this product is on any order, it is archived instead so those snapshots stay intact.</p>
              <div className="mt-5 grid gap-2">
                <button onClick={() => remove(false)} className="rounded-2xl border border-border px-4 py-3 text-left text-sm hover:border-foreground/40"><b className="block">Delete product only</b><span className="text-xs text-muted">Photos stay in your media library.</span></button>
                <button onClick={() => remove(true)} className="rounded-2xl border border-red-500/40 bg-red-500/[.04] px-4 py-3 text-left text-sm text-red-600 hover:bg-red-500/10"><b className="block">Delete product + its photos</b><span className="text-xs opacity-80">Also removes {initial.images.length} photo{initial.images.length === 1 ? "" : "s"} from storage.</span></button>
                <button onClick={() => setAskDelete(false)} className="py-2 text-sm font-semibold text-muted">Cancel</button>
              </div>
            </div>
          </div>
        )}
        <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto px-4 py-5 sm:px-6">
          <div className={section}><Gallery value={f.images} onChange={(v) => set("images", v)} /></div>

          <div className={section}>
            {h("Video", "Optional · MP4, WebM or MOV up to 50 MB. Plays on the product page; cards show a ▶ button.")}
            <VideoPick value={f.video} onChange={(v) => set("video", v)} />
          </div>

          <div className={section}>
            {h("Product type", "Pick how shoppers buy this item. You can change it later.")}
            <div className="grid gap-2 sm:grid-cols-2">
              {([
                ["simple", "Simple", "One price, one stock. Everyday products."],
                ["variable", "Variable", "Sizes or colours — each combo has its own stock."],
                ["digital", "Digital", "Downloadable files on S3 after payment."],
                ["affiliate", "Affiliate", "External buy link. No cart on your store."],
              ] as const).map(([id, lab, sub]) => (
                <button
                  key={id}
                  type="button"
                  onClick={() => set("product_type", id)}
                  className={cn(
                    "rounded-2xl border px-3.5 py-3.5 text-left transition",
                    f.product_type === id ? "border-foreground bg-foreground text-background shadow-sm" : "border-border text-foreground hover:border-foreground/35",
                  )}
                >
                  <span className="block text-[13px] font-extrabold tracking-wide">{lab}</span>
                  <span className={cn("mt-1 block text-[11px] leading-snug", f.product_type === id ? "text-background/75" : "text-muted")}>{sub}</span>
                </button>
              ))}
            </div>
          </div>

          <div className={section}>
            {h("Basics")}
            <Field label="Product name"><input ref={nameRef} value={f.name} onChange={(e) => set("name", e.target.value)} placeholder="e.g. Cotton Kurta Set" className={input} /></Field>
            <div className="grid grid-cols-2 gap-3">
              <Field label="Price (₹)"><input value={f.price} onChange={(e) => set("price", e.target.value.replace(/[^\d.]/g, ""))} inputMode="decimal" placeholder="999" className={input} /></Field>
              <Field label="MRP (₹)" hint="Shown struck-through"><input value={f.compare_price} onChange={(e) => set("compare_price", e.target.value.replace(/[^\d.]/g, ""))} inputMode="decimal" placeholder="1499" className={input} /></Field>
            </div>
            {isAffiliate && (
              <Field label="Affiliate / buy link" hint="Shoppers leave your store and buy on this URL">
                <input value={f.affiliate_url} onChange={(e) => set("affiliate_url", e.target.value)} placeholder="https://…" className={input} />
              </Field>
            )}
            {isDigital && (
              <div className="space-y-3 rounded-2xl border border-dashed border-border p-4">
                <p className="text-sm font-semibold">Downloadable files (S3)</p>
                <p className="text-xs text-muted">PDF, ZIP, DOC, audio… up to 80 MB each. Unlocks only after payment is paid/verified (COD stays locked).</p>
                <ul className="space-y-2">
                  {f.digital_files.map((df) => (
                    <li key={df.key} className="flex items-center gap-2 rounded-xl border border-border px-3 py-2 text-sm">
                      <span className="min-w-0 flex-1 truncate font-medium">{df.name}</span>
                      <button type="button" className="text-xs font-semibold text-red-600" onClick={() => set("digital_files", f.digital_files.filter((x) => x.key !== df.key))}>Remove</button>
                    </li>
                  ))}
                </ul>
                <input ref={digRef} type="file" className="hidden" onChange={(e) => { const file = e.target.files?.[0]; e.target.value = ""; if (file) uploadDigital(file); }} />
                <button type="button" disabled={digBusy || f.digital_files.length >= 20} onClick={() => digRef.current?.click()} className={cn(btnLight, "w-full")}>
                  {digBusy ? <Loader2 className="size-4 animate-spin" /> : <FileUp className="size-4" />} {digBusy ? "Uploading…" : "Upload file to S3"}
                </button>
              </div>
            )}
            <Field label="Description"><textarea value={f.description} onChange={(e) => set("description", e.target.value)} rows={4} placeholder="Fabric, fit, care, what's included…" className={cn(input, "resize-y")} /></Field>
          </div>

          <div className={section}>
            {h("Category")}
            <div className="space-y-2">
              <button type="button" onClick={() => set("category_id", null)} className={cn("rounded-full border px-4 py-2 text-[13px] font-semibold", f.category_id == null ? "border-foreground bg-foreground text-background" : "border-border text-muted")}>No category</button>
              {tops.map((t) => {
                const kids = tree.filter((c) => c.parent_id === t.id);
                return (
                  <div key={t.id} className="flex flex-wrap items-center gap-1.5 rounded-2xl border border-border p-1.5">
                    <button type="button" onClick={() => set("category_id", t.id)} className={cn("rounded-full px-3.5 py-1.5 text-[13px] font-bold", f.category_id === t.id ? "bg-foreground text-background" : "hover:bg-foreground/5")}>{t.name}</button>
                    {kids.length > 0 && <span className="text-muted">›</span>}
                    {kids.map((k) => <button type="button" key={k.id} onClick={() => set("category_id", k.id)} className={cn("rounded-full border px-3 py-1.5 text-[12.5px] font-semibold", f.category_id === k.id ? "border-foreground bg-foreground text-background" : "border-border text-muted hover:text-foreground")}>{k.name}</button>)}
                  </div>
                );
              })}
            </div>
            <div className="flex flex-col gap-2 rounded-2xl bg-foreground/[.03] p-2.5 sm:flex-row">
              <input value={newCat} onChange={(e) => setNewCat(e.target.value)} placeholder={newParent ? "New sub-category, e.g. Top wear" : "New category, e.g. Mens"} className={cn(input, "py-2.5")} />
              <select value={newParent} onChange={(e) => setNewParent(e.target.value ? Number(e.target.value) : "")} className={cn(input, "py-2.5 sm:w-48")}>
                <option value="">Main category</option>
                {tops.map((t) => <option key={t.id} value={t.id}>Inside “{t.name}”</option>)}
              </select>
              <button type="button" onClick={addCategory} disabled={newCat.trim().length < 2} className={cn(btnLight, "py-2.5 disabled:opacity-40")}><Plus className="size-4" /> Add</button>
            </div>
          </div>

          {isVariable && <div className={section}>
            {h("Options & variants", "Sizes, colours… each combination gets its own price, stock and SKU.")}
            {f.options.map((o, i) => {
              const lib = attributes.find((a) => a.name.toLowerCase() === o.name.trim().toLowerCase());
              const suggestions = lib ? lib.values.filter((v) => !o.values.includes(v)) : [];
              return (
                <div key={i} className="space-y-2.5 rounded-2xl bg-foreground/[.025] p-3">
                  <div className="flex items-center gap-2">
                    <input value={o.name} list="attr-names" onChange={(e) => set("options", f.options.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} placeholder="Option name, e.g. Size" className={cn(input, "py-2 font-semibold")} />
                    <button type="button" onClick={() => set("options", f.options.filter((_, j) => j !== i))} aria-label="Remove option" className="grid size-10 shrink-0 place-items-center rounded-full text-muted hover:bg-foreground/10"><X className="size-4" /></button>
                  </div>
                  <ValuesEditor attr={o} onChange={(a) => set("options", f.options.map((x, j) => (j === i ? { name: a.name, values: a.values, swatches: a.swatches ?? {} } : x)))} />
                  {suggestions.length > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5 text-xs">
                      <span className="text-muted">From library:</span>
                      {suggestions.map((v) => <button type="button" key={v} onClick={() => set("options", f.options.map((x, j) => (j === i ? { ...x, values: [...x.values, v], swatches: lib?.swatches?.[v] ? { ...x.swatches, [v]: lib.swatches[v] } : x.swatches } : x)))} className="rounded-full border border-dashed border-border px-2.5 py-1 font-semibold text-muted hover:border-foreground/40 hover:text-foreground">+ {v}</button>)}
                    </div>
                  )}
                </div>
              );
            })}
            <datalist id="attr-names">{attributes.map((a) => <option key={a.name} value={a.name} />)}</datalist>
            {f.options.length < 3 && (
              <div className="flex flex-wrap items-center gap-2">
                {unusedAttrs.slice(0, 6).map((a) => <button type="button" key={a.name} onClick={() => set("options", [...f.options, { name: a.name, values: [...a.values], swatches: { ...(a.swatches ?? {}) } }])} className="rounded-full bg-foreground px-3.5 py-2 text-xs font-bold text-background">+ {a.name}</button>)}
                <button type="button" onClick={() => set("options", [...f.options, { name: "", values: [], swatches: {} }])} className="rounded-full border border-border px-3.5 py-2 text-xs font-bold"><Plus className="mr-1 inline size-3.5" />Custom option</button>
                {!attributes.length && <span className="text-xs text-muted">Tip: options you create here are saved to Attributes for next time.</span>}
              </div>
            )}
            {variants.length > 0 && (
              <div className="overflow-hidden rounded-2xl border border-border">
                <div className="flex flex-wrap items-center gap-2 border-b border-border bg-foreground/[.03] px-3 py-2">
                  <span className="text-xs font-semibold text-muted">{variants.length} variants{totalStock != null ? ` · ${totalStock} in stock` : ""}</span>
                  <span className="ml-auto flex items-center gap-1.5 text-xs">
                    <input value={bulkStock} onChange={(e) => setBulkStock(e.target.value.replace(/\D/g, ""))} inputMode="numeric" placeholder="Stock" className="w-16 rounded-lg border border-border bg-background px-2 py-1.5 text-xs outline-none" />
                    <button type="button" disabled={bulkStock === ""} onClick={() => set("variants", variants.map((v) => ({ ...v, stock: Number(bulkStock) })))} className="rounded-lg bg-foreground px-2.5 py-1.5 font-bold text-background disabled:opacity-40">Set all</button>
                  </span>
                </div>
                <div className="hidden grid-cols-[1fr_88px_76px_110px] gap-2 px-3 py-2 text-[10.5px] font-bold tracking-wider text-muted uppercase sm:grid"><span>Variant</span><span>Price ₹</span><span>Stock</span><span>SKU</span></div>
                {variants.map((v) => (
                  <div key={v.key} className={cn("grid grid-cols-[1fr_76px_64px] items-center gap-2 border-t border-border px-3 py-2 sm:grid-cols-[1fr_88px_76px_110px]", v.stock === 0 && "bg-red-500/[.03]")}>
                    <span className="truncate text-sm font-medium">{v.key}{v.stock === 0 && <span className="ml-1.5 text-[10px] font-bold text-red-500">SOLD OUT</span>}</span>
                    <input value={v.price ?? ""} onChange={(e) => setVariant(v.key, { price: e.target.value === "" ? null : Number(e.target.value.replace(/[^\d.]/g, "")) })} inputMode="decimal" placeholder={f.price || "—"} className="rounded-xl border border-border bg-background px-2.5 py-2 text-sm outline-none focus:border-foreground/40" />
                    <input value={v.stock ?? ""} onChange={(e) => setVariant(v.key, { stock: e.target.value === "" ? null : Number(e.target.value.replace(/\D/g, "")) })} inputMode="numeric" placeholder="∞" className="rounded-xl border border-border bg-background px-2.5 py-2 text-sm outline-none focus:border-foreground/40" />
                    <input value={v.sku ?? ""} onChange={(e) => setVariant(v.key, { sku: e.target.value })} placeholder="SKU" className="col-span-3 rounded-xl border border-border bg-background px-2.5 py-2 text-sm outline-none focus:border-foreground/40 sm:col-span-1" />
                  </div>
                ))}
              </div>
            )}
          </div>}

          {!isAffiliate && !isDigital && <div className={section}>
            {h("Inventory", isVariable && variants.length ? "Stock is set per variant above." : "Leave stock empty if you don't track it.")}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {!(isVariable && variants.length) && <Field label="Stock"><input value={f.stock} onChange={(e) => set("stock", e.target.value.replace(/\D/g, ""))} inputMode="numeric" placeholder="∞" className={input} /></Field>}
              <Field label={isVariable && variants.length ? "Product SKU (optional)" : "SKU (optional)"}><input value={f.sku} onChange={(e) => set("sku", e.target.value)} className={input} /></Field>
              <Field label="Low stock alert at" hint="Shows “Only X left” and a low-stock badge"><input value={f.low_stock} onChange={(e) => set("low_stock", e.target.value.replace(/\D/g, ""))} inputMode="numeric" placeholder="5" className={input} /></Field>
            </div>
            {totalStock != null && <p className={cn("rounded-xl px-3 py-2 text-xs font-semibold", totalStock === 0 ? "bg-red-500/10 text-red-600" : totalStock <= (Number(f.low_stock) || 5) ? "bg-amber-500/10 text-amber-700" : "bg-emerald-500/10 text-emerald-700")}>{totalStock === 0 ? "Out of stock" : `${totalStock} units in stock${totalStock <= (Number(f.low_stock) || 5) ? " — running low" : ""}`}</p>}
          </div>}

          {!isAffiliate && !isDigital && <div className={section}>
            {h("Shipping (optional)", "Packed weight and box size, used when you push orders to Shiprocket. Leave empty to use your default package from Seller → Shiprocket.")}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              {([["weight", "Weight (kg)", "0.3"], ["length", "Length (cm)", "25"], ["width", "Width (cm)", "20"], ["height", "Height (cm)", "3"]] as const).map(([k, l, ph]) => (
                <Field key={k} label={l}><input value={f[k]} onChange={(e) => set(k, e.target.value.replace(/[^\d.]/g, ""))} inputMode="decimal" placeholder={ph} className={input} /></Field>
              ))}
            </div>
            <p className="text-xs text-muted">Weigh it packed (with the poly bag/box). Couriers charge on the higher of actual weight and volume weight (L×W×H ÷ 5000).</p>
          </div>}

          <div className={section}>
            {h("Tax", "Prefer a GST class — when the slab changes, update Settings → GST once and every product in that class follows.")}
            <Field label="GST on this product" hint={f.gst_class ? (gstClasses.find((c) => c.id === f.gst_class) ? describeGstClass(gstClasses.find((c) => c.id === f.gst_class)!) : "Class from settings") : "Store default uses Settings → GST. Fixed % overrides everything."}>
              <div className="flex flex-wrap gap-2">
                <button
                  type="button"
                  onClick={() => { set("gst_class", ""); set("gst_rate", ""); }}
                  className={cn("rounded-full border px-3.5 py-2 text-[13px] font-semibold", !f.gst_class && f.gst_rate === "" ? "border-foreground bg-foreground text-background" : "border-border text-muted")}
                >
                  Store default
                </button>
                {gstClasses.map((c) => (
                  <button
                    type="button"
                    key={c.id}
                    title={describeGstClass(c)}
                    onClick={() => { set("gst_class", c.id); set("gst_rate", ""); }}
                    className={cn("rounded-full border px-3.5 py-2 text-[13px] font-semibold", f.gst_class === c.id ? "border-foreground bg-foreground text-background" : "border-border text-muted")}
                  >
                    {c.name}
                  </button>
                ))}
                {[["0", "0%"], ["3", "3%"], ["5", "5%"], ["12", "12%"], ["18", "18%"], ["28", "28%"]].map(([v, l]) => (
                  <button
                    type="button"
                    key={l}
                    onClick={() => { set("gst_class", ""); set("gst_rate", v); }}
                    className={cn("rounded-full border px-3.5 py-2 text-[13px] font-semibold", !f.gst_class && f.gst_rate === v ? "border-foreground bg-foreground text-background" : "border-border text-muted")}
                  >
                    {l}
                  </button>
                ))}
              </div>
              <input value={f.hsn} onChange={(e) => set("hsn", e.target.value.replace(/\D/g, "").slice(0, 8))} inputMode="numeric" placeholder="HSN code (optional), e.g. 6204" className={cn(input, "mt-2.5 py-2.5")} />
            </Field>
          </div>

          <div className={section}>
            {h("Related products", "Shown under “You may also like”. If you pick fewer than 4, we add 4 more from the same category.")}
            <RelatedPicker value={f.related} onChange={(v) => set("related", v)} all={all.filter((x) => x.id !== initial?.id)} />
          </div>

          <div className={cn(section, "max-w-xs sm:ml-auto")}>
            {h("Size chart", f.size_chart
              ? "Overrides the store default for this product."
              : "Use store default — upload here only to override for this product.")}
            <ImagePick
              label="Size chart"
              kind="banner"
              aspect="aspect-[3/4]"
              value={f.size_chart || null}
              onChange={(k) => set("size_chart", k ?? "")}
            />
          </div>

          <div className="space-y-2.5">
            <Toggle on={f.status === "active"} onChange={(v) => set("status", v ? "active" : "draft")} label="Show in store" sub="Turn off to hide without deleting" />
            <Toggle on={f.featured} onChange={(v) => set("featured", v)} label="Feature on home page" />
          </div>
        </div>
        <footer className="border-t border-border p-4">
          {err && <p className="mb-3 rounded-2xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500">{err}</p>}
          <button onClick={save} disabled={busy} className={cn(btnDark, "w-full py-3.5")}>{busy ? <Loader2 className="size-4 animate-spin" /> : initial ? "Save changes" : copyFrom ? "Create copy" : "Add product"}</button>
        </footer>
      </div>
    </div>
  );
}

/** Pick up to 12 other products — in-flow suggestions (not clipped by panel overflow). */
function RelatedPicker({ value, onChange, all }: { value: number[]; onChange: (v: number[]) => void; all: P[] }) {
  const [q, setQ] = useState("");
  const [open, setOpen] = useState(false);
  const wrapRef = useRef<HTMLDivElement>(null);
  const picked = value.map((id) => all.find((p) => p.id === id)).filter((p): p is P => !!p);
  const pool = all.filter((p) => !value.includes(p.id));
  const needle = q.trim().toLowerCase();
  const hits = (needle
    ? pool.filter((p) => (p.name + " " + (p.sku ?? "")).toLowerCase().includes(needle))
    : pool
  ).slice(0, 8);
  const thumb = (p: P) => (p.images[0] ? <img src={imgUrl(p.images[0])!} alt="" className="size-10 shrink-0 rounded-none object-cover" /> : <span className="size-10 shrink-0 rounded-none bg-foreground/5" />);

  useEffect(() => {
    const onDoc = (e: MouseEvent) => {
      if (!wrapRef.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("mousedown", onDoc);
    return () => document.removeEventListener("mousedown", onDoc);
  }, []);

  return (
    <div className="space-y-3" ref={wrapRef}>
      {picked.length > 0 && (
        <div className="grid gap-2 sm:grid-cols-2">
          {picked.map((p) => (
            <div key={p.id} className="flex items-center gap-2.5 rounded-xl border border-border p-1.5 pr-2">
              {thumb(p)}
              <span className="min-w-0 flex-1"><span className="block truncate text-[13px] font-semibold">{p.name}</span><span className="text-[11px] text-muted">{inr(p.price)}</span></span>
              <button type="button" onClick={() => onChange(value.filter((i) => i !== p.id))} aria-label={`Remove ${p.name}`} className="grid size-8 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground"><X className="size-4" /></button>
            </div>
          ))}
        </div>
      )}
      {value.length < 12 && (
        <div>
          <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted" />
            <input
              value={q}
              onChange={(e) => { setQ(e.target.value); setOpen(true); }}
              onFocus={() => setOpen(true)}
              autoComplete="off"
              placeholder={all.length ? "Search your products to add…" : "Add more products first"}
              disabled={!all.length}
              className={cn(input, "pl-10")}
            />
          </div>
          {open && all.length > 0 && hits.length > 0 && (
            <div className="mt-1.5 max-h-56 overflow-y-auto rounded-xl border border-border bg-background shadow-sm" role="listbox">
              {!needle && <p className="border-b border-border px-3 py-1.5 text-[11px] font-semibold tracking-wide text-muted uppercase">Suggestions</p>}
              {hits.map((p) => (
                <button
                  type="button"
                  key={p.id}
                  onClick={() => { onChange([...value, p.id]); setQ(""); setOpen(true); }}
                  className="flex w-full items-center gap-2.5 px-2.5 py-2 text-left hover:bg-foreground/5"
                >
                  {thumb(p)}
                  <span className="min-w-0 flex-1 truncate text-[13px] font-semibold">{p.name}</span>
                  <span className="shrink-0 text-xs text-muted">{inr(p.price)}</span>
                  <Plus className="size-4 shrink-0 text-muted" />
                </button>
              ))}
            </div>
          )}
          {open && needle && !hits.length && <p className="mt-1.5 text-xs text-muted">No product matches “{q}”.</p>}
          {!all.length && <p className="mt-1.5 text-xs text-muted">Save this product, then add others — suggestions appear here.</p>}
        </div>
      )}
    </div>
  );
}

/** One product video: upload with % progress, preview, replace or remove. */
function VideoPick({ value, onChange }: { value: string | null; onChange: (v: string | null) => void }) {
  const [pct, setPct] = useState<number | null>(null);
  const [lib, setLib] = useState(false);
  const [err, setErr] = useState("");
  async function pick(file: File | undefined) {
    if (!file) return;
    setErr("");
    if (file.size > 50 * 1024 * 1024) return setErr("Video must be under 50 MB.");
    setPct(0);
    try { const r = await uploadVideo(file, setPct); onChange(r.key); }
    catch (e) { setErr((e as Error).message); }
    finally { setPct(null); }
  }
  const choose = (
    <label className={cn("inline-flex cursor-pointer items-center gap-2 rounded-full border border-border px-4 py-2.5 text-sm font-semibold hover:border-foreground/40", pct != null && "pointer-events-none opacity-50")}>
      <Film className="size-4" />{value ? "Replace video" : "Add video"}
      <input type="file" accept="video/mp4,video/webm,video/quicktime" className="hidden" onChange={(e) => { pick(e.target.files?.[0]); e.target.value = ""; }} />
    </label>
  );
  return (
    <div className="space-y-3">
      {value && pct == null && (
        <div className="relative w-40 overflow-hidden rounded-2xl bg-black">
          <video src={imgUrl(value)!} muted playsInline loop autoPlay className="aspect-[3/4] w-full object-cover" />
          <button type="button" onClick={() => onChange(null)} aria-label="Remove video" className="absolute top-2 right-2 grid size-8 place-items-center rounded-full bg-black/60 text-white"><X className="size-4" /></button>
        </div>
      )}
      {pct != null && <div className="flex items-center gap-3 rounded-2xl border border-border p-3"><ProgressRing pct={pct} /><span className="text-sm font-semibold">Uploading video… {pct}%</span></div>}
      <div className="flex flex-wrap items-center gap-3">
        {choose}
        <button type="button" onClick={() => setLib(true)} disabled={pct != null} className="inline-flex items-center gap-2 rounded-full border border-border px-4 py-2.5 text-sm font-semibold hover:border-foreground/40 disabled:opacity-50"><Images className="size-4" />Choose from library</button>
        {value && pct == null && <button type="button" onClick={() => onChange(null)} className="text-sm font-semibold text-red-600">Remove</button>}
      </div>
      <MediaPicker open={lib} onClose={() => setLib(false)} kind="video" multiple={false} onPick={(keys) => keys[0] && onChange(keys[0])} />
      {err && <p className="rounded-2xl bg-red-500/10 px-4 py-2.5 text-sm text-red-600">{err}</p>}
    </div>
  );
}
