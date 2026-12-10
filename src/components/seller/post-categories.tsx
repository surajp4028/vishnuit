"use client";
import { useState } from "react";
import Link from "next/link";
import { Loader2, Plus, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, btnLight, card, input } from "@/components/store/ui";
import type { PostCategoryTree } from "@/lib/store-posts-types";

/** Seller → Blog categories — Ashwa post-categories parity. */
export function PostCategoriesManager({
  initial, counts: initialCounts,
}: {
  initial: PostCategoryTree[];
  counts: Record<number, number>;
}) {
  const [cats, setCats] = useState(initial);
  const [counts, setCounts] = useState(initialCounts);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [form, setForm] = useState({ id: 0, name: "", slug: "", parent_id: 0, sort: 0 });

  const tops = cats.filter((c) => c._depth === 0);

  async function save() {
    setBusy(true); setMsg(null);
    const r = await api<{ categories?: PostCategoryTree[]; error?: string }>("/api/store/post-categories", "POST", {
      id: form.id || undefined,
      name: form.name,
      slug: form.slug || undefined,
      parent_id: form.parent_id || null,
      sort: form.sort || undefined,
    });
    setBusy(false);
    if (!r.ok) { setMsg({ ok: false, t: r.data.error || "Could not save." }); return; }
    if (r.data.categories) setCats(r.data.categories);
    setForm({ id: 0, name: "", slug: "", parent_id: 0, sort: 0 });
    setMsg({ ok: true, t: form.id ? "Category updated." : "Category added." });
    const g = await api<{ counts?: Record<number, number> }>("/api/store/post-categories", "GET");
    if (g.ok && g.data.counts) setCounts(g.data.counts);
  }

  async function remove(id: number) {
    if (!confirm("Delete this category? Posts keep their text label.")) return;
    const r = await api<{ categories?: PostCategoryTree[] }>("/api/store/post-categories", "POST", { action: "delete", id });
    if (r.ok && r.data.categories) setCats(r.data.categories);
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Blog categories</h1>
          <p className="mt-1 text-sm text-muted">Group News posts — parents and one level of sub-categories.</p>
        </div>
        <Link href="/seller/posts" className={btnLight}>Back to posts</Link>
      </div>
      {msg && <p className={cn("rounded-xl px-4 py-3 text-sm font-medium", msg.ok ? "bg-emerald-500/10 text-emerald-700" : "bg-red-500/10 text-red-600")}>{msg.t}</p>}

      <div className={cn(card, "grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4")}>
        <div className="sm:col-span-2"><label className="mb-1.5 block text-[13px] font-semibold">Name</label><input className={input} value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="News" /></div>
        <div><label className="mb-1.5 block text-[13px] font-semibold">Slug</label><input className={input} value={form.slug} onChange={(e) => setForm({ ...form, slug: e.target.value })} placeholder="optional" /></div>
        <div>
          <label className="mb-1.5 block text-[13px] font-semibold">Parent</label>
          <select className={input} value={form.parent_id || ""} onChange={(e) => setForm({ ...form, parent_id: Number(e.target.value) || 0 })}>
            <option value="">Top level</option>
            {tops.filter((t) => t.id !== form.id).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </select>
        </div>
        <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
          <button type="button" disabled={busy} onClick={save} className={btnDark}>{busy ? <Loader2 className="size-4 animate-spin" /> : <Plus className="size-4" />}{form.id ? "Update" : "Add category"}</button>
          {form.id > 0 && <button type="button" onClick={() => setForm({ id: 0, name: "", slug: "", parent_id: 0, sort: 0 })} className={btnLight}>Cancel edit</button>}
        </div>
      </div>

      <div className={cn(card, "overflow-hidden")}>
        {cats.length === 0 ? (
          <p className="p-8 text-center text-sm text-muted">No categories yet — add News, Offers, Tips…</p>
        ) : (
          <ul className="divide-y divide-border">
            {cats.map((c) => (
              <li key={c.id} className="flex items-center gap-3 px-4 py-3 sm:px-5">
                <div className="min-w-0 flex-1" style={{ paddingLeft: c._depth ? 16 : 0 }}>
                  <p className="truncate text-sm font-semibold">{c._depth ? `↳ ${c.name}` : c.name}</p>
                  <p className="text-xs text-muted">/{c.slug} · {counts[c.id] ?? 0} posts · sort {c.sort}</p>
                </div>
                <button type="button" onClick={() => setForm({ id: c.id, name: c.name, slug: c.slug, parent_id: c.parent_id ?? 0, sort: c.sort })} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold">Edit</button>
                <button type="button" onClick={() => remove(c.id)} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold text-red-600"><Trash2 className="size-3.5" /></button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}
