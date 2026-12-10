"use client";
import { useMemo, useState } from "react";
import Link from "next/link";
import { Check, FileText, Loader2, Plus, Trash2 } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, btnLight, card, ImagePick, input } from "@/components/store/ui";
import { imgUrl } from "@/lib/catalog-media";
import type { PostCategoryTree, StorePost } from "@/lib/store-posts-types";

type Chip = "all" | "published" | "draft" | "trash";

type PostRow = Omit<StorePost, "published"> & { published: boolean };

function emptyForm(cats: PostCategoryTree[]) {
  return {
    title: "",
    slug: "",
    category_id: cats[0]?.id ?? 0,
    excerpt: "",
    content: "",
    cover: null as string | null,
    published_at: new Date().toISOString().slice(0, 10),
    published: true,
  };
}

/** Seller → Blog & News — Ashwa posts parity (list, editor, trash, bulk). */
export function PostsManager({
  initial, categories: initialCats, storeUrl,
}: {
  initial: PostRow[];
  categories: PostCategoryTree[];
  storeUrl: string;
}) {
  const [posts, setPosts] = useState(initial);
  const [cats, setCats] = useState(initialCats);
  const [chip, setChip] = useState<Chip>("all");
  const [sel, setSel] = useState<number[]>([]);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; t: string } | null>(null);
  const [edit, setEdit] = useState<number | "new" | null>(null);
  const [form, setForm] = useState(() => emptyForm(initialCats));

  const shown = useMemo(() => {
    if (chip === "trash") return posts.filter((p) => p.trashed_at);
    const live = posts.filter((p) => !p.trashed_at);
    if (chip === "published") return live.filter((p) => p.published);
    if (chip === "draft") return live.filter((p) => !p.published);
    return live;
  }, [posts, chip]);

  const counts = useMemo(() => {
    const live = posts.filter((p) => !p.trashed_at);
    return {
      all: live.length,
      published: live.filter((p) => p.published).length,
      draft: live.filter((p) => !p.published).length,
      trash: posts.filter((p) => p.trashed_at).length,
    };
  }, [posts]);

  function applyPayload(j: { posts?: PostRow[]; categories?: PostCategoryTree[] }) {
    if (j.posts) setPosts(j.posts);
    if (j.categories) setCats(j.categories);
  }

  async function openNew() {
    setEdit("new");
    setForm(emptyForm(cats));
  }

  async function openEdit(p: PostRow) {
    setEdit(p.id);
    setForm({
      title: p.title,
      slug: p.slug,
      category_id: p.category_id ?? cats[0]?.id ?? 0,
      excerpt: p.excerpt || "",
      content: p.content || "",
      cover: p.cover,
      published_at: p.published_at.slice(0, 10),
      published: p.published,
    });
  }

  async function save() {
    setBusy(true); setMsg(null);
    const body = { ...form, cover: form.cover || "" };
    const r = edit === "new"
      ? await api<{ posts?: PostRow[]; categories?: PostCategoryTree[]; error?: string }>("/api/store/posts", "POST", body)
      : await api<{ posts?: PostRow[]; categories?: PostCategoryTree[]; error?: string }>(`/api/store/posts/${edit}`, "PATCH", body);
    setBusy(false);
    if (!r.ok) { setMsg({ ok: false, t: r.data.error || "Could not save." }); return; }
    applyPayload(r.data);
    setMsg({ ok: true, t: edit === "new" ? "Post saved." : "Post updated." });
    setEdit(null);
    setChip("all");
  }

  async function toggle(id: number) {
    const r = await api<{ posts?: PostRow[] }>(`/api/store/posts/${id}`, "PATCH", { action: "toggle" });
    if (r.ok) applyPayload(r.data);
  }

  async function trash(id: number) {
    const r = await api<{ posts?: PostRow[] }>(`/api/store/posts/${id}`, "DELETE");
    if (r.ok) { applyPayload(r.data); setSel((s) => s.filter((x) => x !== id)); setChip("trash"); }
  }

  async function restore(id: number) {
    const r = await api<{ posts?: PostRow[] }>(`/api/store/posts/${id}`, "PATCH", { action: "restore" });
    if (r.ok) applyPayload(r.data);
  }

  async function forceDelete(id: number) {
    if (!confirm("Permanently delete this post?")) return;
    const r = await api<{ posts?: PostRow[] }>(`/api/store/posts/${id}?force=1`, "DELETE");
    if (r.ok) applyPayload(r.data);
  }

  async function bulk(action: string) {
    if (!sel.length) { setMsg({ ok: false, t: "Select at least one post." }); return; }
    setBusy(true);
    const r = await api<{ posts?: PostRow[]; error?: string }>("/api/store/posts", "POST", { bulk: action, ids: sel });
    setBusy(false);
    if (!r.ok) { setMsg({ ok: false, t: r.data.error || "Bulk action failed." }); return; }
    applyPayload(r.data);
    setSel([]);
    setMsg({ ok: true, t: "Done." });
    if (action === "trash") setChip("trash");
  }

  const labelOf = (p: PostRow) => {
    const hit = cats.find((c) => c.id === p.category_id);
    return hit?._label || p.category || "News";
  };

  if (edit !== null) {
    return (
      <div className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <button type="button" onClick={() => setEdit(null)} className="text-sm font-semibold text-muted hover:text-foreground">← Back to posts</button>
            <h2 className="mt-1 font-display text-xl font-extrabold tracking-tight">{edit === "new" ? "New post" : "Edit post"}</h2>
          </div>
          <button type="button" disabled={busy} onClick={save} className={btnDark}>{busy ? <Loader2 className="size-4 animate-spin" /> : null} Save</button>
        </div>
        {msg && <p className={cn("rounded-xl px-4 py-3 text-sm font-medium", msg.ok ? "bg-emerald-500/10 text-emerald-700" : "bg-red-500/10 text-red-600")}>{msg.t}</p>}
        <div className={cn(card, "grid gap-4 p-4 sm:p-5 md:grid-cols-[1fr_280px]")}>
          <div className="space-y-3">
            <div><label className="mb-1.5 block text-[13px] font-semibold">Title</label><input className={input} value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} placeholder="Welcome to our new season" /></div>
            <div><label className="mb-1.5 block text-[13px] font-semibold">Slug <span className="font-normal text-muted">(optional)</span></label><input className={input} value={form.slug} onChange={(e) => setForm({ ...form, slug: e.target.value })} placeholder="welcome-new-season" /></div>
            <div><label className="mb-1.5 block text-[13px] font-semibold">Excerpt</label><textarea className={cn(input, "min-h-[88px] resize-y")} value={form.excerpt} onChange={(e) => setForm({ ...form, excerpt: e.target.value })} placeholder="One or two lines shown on the news grid." /></div>
            <div><label className="mb-1.5 block text-[13px] font-semibold">Body</label><textarea className={cn(input, "min-h-[220px] resize-y font-mono text-[13px]")} value={form.content} onChange={(e) => setForm({ ...form, content: e.target.value })} placeholder="Write the story. Plain text or simple HTML (p, h2, ul…)." /></div>
          </div>
          <div className="space-y-3">
            <ImagePick value={form.cover} onChange={(k) => setForm({ ...form, cover: k })} kind="banner" label="Cover image" aspect="aspect-[16/10]" />
            <div>
              <label className="mb-1.5 block text-[13px] font-semibold">Category</label>
              <select className={input} value={form.category_id || ""} onChange={(e) => setForm({ ...form, category_id: Number(e.target.value) || 0 })}>
                {!cats.length && <option value="">News</option>}
                {cats.map((c) => <option key={c.id} value={c.id}>{c._label}</option>)}
              </select>
              <Link href="/seller/post-categories" className="mt-1.5 inline-block text-xs font-semibold text-accent">Manage categories</Link>
            </div>
            <div><label className="mb-1.5 block text-[13px] font-semibold">Publish date</label><input type="date" className={input} value={form.published_at} onChange={(e) => setForm({ ...form, published_at: e.target.value })} /></div>
            <button type="button" onClick={() => setForm({ ...form, published: !form.published })} className={cn("flex w-full items-center gap-3 rounded-xl border p-3 text-left", form.published ? "border-foreground bg-foreground/5" : "border-border")}>
              <span className={cn("grid size-5 place-items-center rounded-md border", form.published ? "border-foreground bg-foreground text-background" : "border-border")}>{form.published && <Check className="size-3" />}</span>
              <span><span className="block text-[13px] font-bold">{form.published ? "Published" : "Draft"}</span><span className="text-[11px] text-muted">{form.published ? "Visible on /news" : "Hidden from the storefront"}</span></span>
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Blog &amp; News</h1>
          <p className="mt-1 text-sm text-muted">Stories for your storefront journal — same look as Ashwa News.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <a href={`${storeUrl}/news`} target="_blank" rel="noopener" className={btnLight}>View news</a>
          <button type="button" onClick={openNew} className={btnDark}><Plus className="size-4" /> New post</button>
        </div>
      </div>

      {msg && <p className={cn("rounded-xl px-4 py-3 text-sm font-medium", msg.ok ? "bg-emerald-500/10 text-emerald-700" : "bg-red-500/10 text-red-600")}>{msg.t}</p>}

      <div className="flex flex-wrap gap-1.5">
        {([["all", "All"], ["published", "Published"], ["draft", "Draft"], ["trash", "Trash"]] as const).map(([k, l]) => (
          <button key={k} type="button" onClick={() => { setChip(k); setSel([]); }} className={cn("rounded-full px-3.5 py-1.5 text-[13px] font-semibold", chip === k ? "bg-foreground text-background" : "bg-foreground/5 text-muted hover:text-foreground")}>
            {l} <span className="opacity-60">{counts[k]}</span>
          </button>
        ))}
      </div>

      {sel.length > 0 && (
        <div className={cn(card, "flex flex-wrap items-center gap-2 p-3")}>
          <span className="text-sm font-semibold">{sel.length} selected</span>
          {chip !== "trash" ? (
            <>
              <button type="button" disabled={busy} onClick={() => bulk("publish")} className={btnLight}>Publish</button>
              <button type="button" disabled={busy} onClick={() => bulk("draft")} className={btnLight}>Draft</button>
              <button type="button" disabled={busy} onClick={() => bulk("trash")} className={cn(btnLight, "text-red-600")}>Trash</button>
            </>
          ) : (
            <>
              <button type="button" disabled={busy} onClick={() => bulk("restore")} className={btnLight}>Restore</button>
              <button type="button" disabled={busy} onClick={() => bulk("delete")} className={cn(btnLight, "text-red-600")}>Delete forever</button>
            </>
          )}
        </div>
      )}

      <div className={cn(card, "overflow-hidden")}>
        {shown.length === 0 ? (
          <div className="px-6 py-14 text-center">
            <FileText className="mx-auto size-8 text-muted" />
            <p className="mt-3 font-display text-lg font-bold">{chip === "trash" ? "Trash is empty" : "No posts yet"}</p>
            <p className="mt-1 text-sm text-muted">{chip === "trash" ? "Trashed posts are removed after 30 days." : "Write your first story for the storefront News page."}</p>
            {chip !== "trash" && <button type="button" onClick={openNew} className={cn(btnDark, "mt-4")}>New post</button>}
          </div>
        ) : (
          <ul className="divide-y divide-border">
            {shown.map((p) => {
              const cover = p.cover ? imgUrl(p.cover) : null;
              const on = sel.includes(p.id);
              return (
                <li key={p.id} className="flex items-center gap-3 px-4 py-3.5 hover:bg-foreground/[.02] sm:px-5">
                  <button type="button" onClick={() => setSel((s) => on ? s.filter((x) => x !== p.id) : [...s, p.id])} className={cn("grid size-5 shrink-0 place-items-center rounded-md border", on ? "border-foreground bg-foreground text-background" : "border-border")}>{on && <Check className="size-3" />}</button>
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  {cover ? <img src={cover} alt="" className="size-12 shrink-0 rounded-xl object-cover" /> : <span className="grid size-12 shrink-0 place-items-center rounded-xl bg-foreground/5"><FileText className="size-4 text-muted" /></span>}
                  <button type="button" onClick={() => (p.trashed_at ? undefined : openEdit(p))} className="min-w-0 flex-1 text-left">
                    <p className="truncate text-sm font-semibold">{p.title}</p>
                    <p className="truncate text-xs text-muted">{labelOf(p)} · {p.published_at}{p.trashed_at ? " · In trash" : p.published ? " · Live" : " · Draft"}</p>
                  </button>
                  <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                    {!p.trashed_at && (
                      <>
                        <button type="button" onClick={() => toggle(p.id)} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold">{p.published ? "Unpublish" : "Publish"}</button>
                        <button type="button" onClick={() => openEdit(p)} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold">Edit</button>
                        <button type="button" onClick={() => trash(p.id)} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold text-red-600"><Trash2 className="size-3.5" /></button>
                      </>
                    )}
                    {p.trashed_at && (
                      <>
                        <button type="button" onClick={() => restore(p.id)} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold">Restore</button>
                        <button type="button" onClick={() => forceDelete(p.id)} className="rounded-full border border-border px-2.5 py-1 text-[11px] font-bold text-red-600">Delete</button>
                      </>
                    )}
                  </div>
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </div>
  );
}
