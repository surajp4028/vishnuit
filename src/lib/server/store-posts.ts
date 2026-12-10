import "server-only";
import { exec, query, queryOne } from "./db";
import { slugify } from "./catalog";
import { imgUrl } from "@/lib/catalog-media";
import type { PostCategoryTree, PostListFilter, StorePost, StorePostCategory } from "@/lib/store-posts-types";

export type { PostCategoryTree, PostListFilter, StorePost, StorePostCategory } from "@/lib/store-posts-types";

export const POST_TRASH_DAYS = 30;

function hydrateCat(r: Record<string, unknown>): StorePostCategory {
  return {
    id: Number(r.id),
    store_id: Number(r.store_id),
    parent_id: r.parent_id == null ? null : Number(r.parent_id),
    name: String(r.name),
    slug: String(r.slug),
    sort: Number(r.sort) || 0,
  };
}

function hydratePost(r: Record<string, unknown>): StorePost {
  return {
    id: Number(r.id),
    store_id: Number(r.store_id),
    slug: String(r.slug),
    title: String(r.title),
    category: String(r.category || "News"),
    category_id: r.category_id == null ? null : Number(r.category_id),
    excerpt: r.excerpt == null ? null : String(r.excerpt),
    content: r.content == null ? null : String(r.content),
    cover: r.cover == null ? null : String(r.cover),
    published_at: String(r.published_at).slice(0, 10),
    published: Boolean(Number(r.published)),
    trashed_at: r.trashed_at == null ? null : String(r.trashed_at),
    created_at: String(r.created_at),
    updated_at: String(r.updated_at),
  };
}

export async function listPostCategories(storeId: number): Promise<StorePostCategory[]> {
  const rows = await query("SELECT * FROM store_post_categories WHERE store_id=? ORDER BY sort, name", [storeId]);
  return rows.map(hydrateCat);
}

/** Flat tree: parents then their children (one level). */
export async function postCategoryTree(storeId: number): Promise<PostCategoryTree[]> {
  const rows = await listPostCategories(storeId);
  const tops = rows.filter((c) => !c.parent_id).sort((a, b) => a.sort - b.sort || a.name.localeCompare(b.name));
  const out: PostCategoryTree[] = [];
  for (const top of tops) {
    out.push({ ...top, _depth: 0, _label: top.name });
    const kids = rows.filter((c) => c.parent_id === top.id).sort((a, b) => a.sort - b.sort || a.name.localeCompare(b.name));
    for (const kid of kids) out.push({ ...kid, _depth: 1, _label: `${top.name} › ${kid.name}` });
  }
  return out;
}

export function postCategoryLabel(post: Pick<StorePost, "category" | "category_id">, tree: PostCategoryTree[]): string {
  if (post.category_id) {
    const hit = tree.find((c) => c.id === post.category_id);
    if (hit) return hit._label;
  }
  return post.category?.trim() || "News";
}

export async function ensurePostCategory(storeId: number, name: string, parentId: number | null = null): Promise<number> {
  const n = String(name || "News").trim().slice(0, 80) || "News";
  const existing = parentId
    ? await queryOne<{ id: number }>("SELECT id FROM store_post_categories WHERE store_id=? AND name=? AND parent_id=? LIMIT 1", [storeId, n, parentId])
    : await queryOne<{ id: number }>("SELECT id FROM store_post_categories WHERE store_id=? AND name=? AND parent_id IS NULL LIMIT 1", [storeId, n]);
  if (existing) return Number(existing.id);
  let slug = slugify(n).slice(0, 90) || "cat";
  const base = slug;
  let i = 2;
  while (await queryOne("SELECT id FROM store_post_categories WHERE store_id=? AND slug=? LIMIT 1", [storeId, slug])) {
    slug = `${base}-${i++}`.slice(0, 90);
  }
  const sortRow = parentId
    ? await queryOne<{ n: number }>("SELECT COALESCE(MAX(sort),0)+10 n FROM store_post_categories WHERE store_id=? AND parent_id=?", [storeId, parentId])
    : await queryOne<{ n: number }>("SELECT COALESCE(MAX(sort),0)+10 n FROM store_post_categories WHERE store_id=? AND parent_id IS NULL", [storeId]);
  await exec(
    "INSERT INTO store_post_categories (store_id, parent_id, name, slug, sort) VALUES (?,?,?,?,?)",
    [storeId, parentId, n, slug, Number(sortRow?.n ?? 10)],
  );
  const row = await queryOne<{ id: number }>("SELECT id FROM store_post_categories WHERE store_id=? AND slug=? LIMIT 1", [storeId, slug]);
  return Number(row?.id ?? 0);
}

export async function savePostCategory(
  storeId: number,
  data: { name: string; slug?: string; parent_id?: number | null; sort?: number },
  id?: number,
): Promise<{ ok: true; id: number } | { ok: false; error: string }> {
  const name = String(data.name ?? "").trim().slice(0, 80);
  if (!name) return { ok: false, error: "Enter a category name." };
  let parent: number | null = data.parent_id ? Number(data.parent_id) : null;
  if (parent) {
    const prow = await queryOne<{ parent_id: number | null }>("SELECT parent_id FROM store_post_categories WHERE id=? AND store_id=?", [parent, storeId]);
    if (!prow || prow.parent_id != null) parent = null;
  }
  if (id && parent === id) parent = null;
  let slug = slugify(data.slug?.trim() || name).slice(0, 90) || "cat";
  const base = slug;
  let n = 2;
  while (true) {
    const hit = id
      ? await queryOne("SELECT id FROM store_post_categories WHERE store_id=? AND slug=? AND id<>? LIMIT 1", [storeId, slug, id])
      : await queryOne("SELECT id FROM store_post_categories WHERE store_id=? AND slug=? LIMIT 1", [storeId, slug]);
    if (!hit) break;
    slug = `${base}-${n++}`.slice(0, 90);
    if (n > 200) return { ok: false, error: "Could not make a unique slug." };
  }
  const sort = Math.max(0, Math.round(Number(data.sort) || 0));
  if (id) {
    const cur = await queryOne("SELECT id FROM store_post_categories WHERE id=? AND store_id=?", [id, storeId]);
    if (!cur) return { ok: false, error: "Category not found." };
    await exec("UPDATE store_post_categories SET name=?, slug=?, parent_id=?, sort=? WHERE id=? AND store_id=?", [name, slug, parent, sort, id, storeId]);
    const tree = await postCategoryTree(storeId);
    const label = postCategoryLabel({ category: name, category_id: id }, tree);
    await exec("UPDATE store_posts SET category=? WHERE store_id=? AND category_id=?", [label, storeId, id]);
    return { ok: true, id };
  }
  const finalSort = sort > 0 ? sort : Number((await queryOne<{ n: number }>(
    parent
      ? "SELECT COALESCE(MAX(sort),0)+10 n FROM store_post_categories WHERE store_id=? AND parent_id=?"
      : "SELECT COALESCE(MAX(sort),0)+10 n FROM store_post_categories WHERE store_id=? AND parent_id IS NULL",
    parent ? [storeId, parent] : [storeId],
  ))?.n ?? 10);
  await exec("INSERT INTO store_post_categories (store_id, parent_id, name, slug, sort) VALUES (?,?,?,?,?)", [storeId, parent, name, slug, finalSort]);
  const row = await queryOne<{ id: number }>("SELECT id FROM store_post_categories WHERE store_id=? AND slug=? LIMIT 1", [storeId, slug]);
  return { ok: true, id: Number(row?.id ?? 0) };
}

export async function deletePostCategory(storeId: number, id: number) {
  await exec("UPDATE store_post_categories SET parent_id=NULL WHERE store_id=? AND parent_id=?", [storeId, id]);
  await exec("UPDATE store_posts SET category_id=NULL WHERE store_id=? AND category_id=?", [storeId, id]);
  await exec("DELETE FROM store_post_categories WHERE id=? AND store_id=?", [id, storeId]);
}

export async function purgeTrashedPosts(storeId: number, retentionDays?: number): Promise<number> {
  let days = retentionDays ?? POST_TRASH_DAYS;
  if (retentionDays == null) {
    try {
      const row = await queryOne<{ storefront: unknown }>("SELECT storefront FROM stores WHERE id=?", [storeId]);
      const sf = typeof row?.storefront === "string" ? JSON.parse(row.storefront) : row?.storefront;
      const n = Number((sf as { catalog?: { trashRetentionDays?: unknown } } | null)?.catalog?.trashRetentionDays);
      if (Number.isFinite(n) && n >= 1) days = Math.min(365, Math.max(1, Math.round(n)));
    } catch { /* keep default */ }
  }
  const rows = await query<{ id: number }>(
    "SELECT id FROM store_posts WHERE store_id=? AND trashed_at IS NOT NULL AND trashed_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
    [storeId, days],
  );
  for (const r of rows) await exec("DELETE FROM store_posts WHERE id=? AND store_id=?", [r.id, storeId]);
  return rows.length;
}

/** Seller list — includes trash so chips/counts work client-side. */
export async function listPosts(storeId: number, filter: PostListFilter = "all"): Promise<StorePost[]> {
  await purgeTrashedPosts(storeId);
  if (filter === "all") {
    return (await query("SELECT * FROM store_posts WHERE store_id=? ORDER BY published_at DESC, id DESC", [storeId])).map(hydratePost);
  }
  let sql = "SELECT * FROM store_posts WHERE store_id=?";
  const args: unknown[] = [storeId];
  if (filter === "trash") sql += " AND trashed_at IS NOT NULL";
  else {
    sql += " AND trashed_at IS NULL";
    if (filter === "published") sql += " AND published=1";
    if (filter === "draft") sql += " AND published=0";
  }
  sql += " ORDER BY published_at DESC, id DESC";
  return (await query(sql, args)).map(hydratePost);
}

/** Old Ashwa/demo seed slugs — keep off the public /news index. */
const DEMO_NEWS_SLUGS = ["welcome-new-season", "how-we-pack-every-order", "festive-edit-under-3999"] as const;

/** One-shot: unpublish demo Blog & News seeds if still live. */
export async function unpublishDemoNewsPosts(storeId: number): Promise<void> {
  if (!DEMO_NEWS_SLUGS.length) return;
  const ph = DEMO_NEWS_SLUGS.map(() => "?").join(",");
  await exec(
    `UPDATE store_posts SET published=0 WHERE store_id=? AND published=1 AND slug IN (${ph})`,
    [storeId, ...DEMO_NEWS_SLUGS],
  );
}

/** Published posts for the storefront news index. */
export async function listPublishedPosts(storeId: number, limit = 100): Promise<StorePost[]> {
  await unpublishDemoNewsPosts(storeId);
  const rows = await query(
    "SELECT * FROM store_posts WHERE store_id=? AND published=1 AND trashed_at IS NULL ORDER BY published_at DESC, id DESC LIMIT ?",
    [storeId, Math.min(200, Math.max(1, limit))],
  );
  return rows.map(hydratePost);
}

export async function getPostById(storeId: number, id: number): Promise<StorePost | null> {
  const row = await queryOne("SELECT * FROM store_posts WHERE id=? AND store_id=? LIMIT 1", [id, storeId]);
  return row ? hydratePost(row) : null;
}

export async function getPublishedPostBySlug(storeId: number, slug: string): Promise<StorePost | null> {
  const row = await queryOne(
    "SELECT * FROM store_posts WHERE store_id=? AND slug=? AND published=1 AND trashed_at IS NULL LIMIT 1",
    [storeId, slug],
  );
  return row ? hydratePost(row) : null;
}

async function uniquePostSlug(storeId: number, baseIn: string, ignoreId?: number): Promise<string> {
  let slug = slugify(baseIn).slice(0, 190) || "post";
  const base = slug;
  let n = 2;
  while (true) {
    const hit = ignoreId
      ? await queryOne("SELECT id FROM store_posts WHERE store_id=? AND slug=? AND id<>? LIMIT 1", [storeId, slug, ignoreId])
      : await queryOne("SELECT id FROM store_posts WHERE store_id=? AND slug=? LIMIT 1", [storeId, slug]);
    if (!hit) return slug;
    slug = `${base}-${n++}`.slice(0, 190);
    if (n > 200) return `${base}-${Date.now().toString(36)}`.slice(0, 190);
  }
}

/** Allowlisted HTML for storefront (Ashwa parity). */
export function sanitizePostHtml(html: string): string {
  const raw = String(html ?? "").trim();
  if (!raw) return "";
  if (!/<(p|h2|h3|h4|ul|ol|blockquote|div)\b/i.test(raw)) {
    const parts = raw.replace(/\r\n?/g, "\n").split(/\n{2,}/);
    return parts
      .map((p) => p.trim())
      .filter(Boolean)
      .map((p) => `<p>${escapeHtml(p).replace(/\n/g, "<br>")}</p>`)
      .join("");
  }
  let clean = raw.replace(/<(?!\/?(?:p|br|h2|h3|h4|ul|ol|li|strong|b|em|i|a|blockquote|img|span)\b)[^>]*>/gi, "");
  clean = clean.replace(/\son\w+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, "");
  clean = clean.replace(/\shref\s*=\s*(['"])\s*javascript:[^'"]*\1/gi, ' href="#"');
  return clean;
}

function escapeHtml(s: string) {
  return s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}

export function postCoverUrl(cover: string | null | undefined): string | null {
  if (!cover) return null;
  if (/^https?:\/\//i.test(cover)) return cover;
  return imgUrl(cover);
}

export function postInput(b: Record<string, unknown>) {
  const title = String(b.title ?? "").trim().slice(0, 255);
  if (title.length < 2) return { error: "Enter a title." };
  const slug = String(b.slug ?? "").trim().slice(0, 190);
  const excerpt = String(b.excerpt ?? "").trim().slice(0, 2000);
  let content = String(b.content ?? "");
  if (content.length > 100_000) content = content.slice(0, 100_000);
  const cover = String(b.cover ?? "").trim().slice(0, 400) || null;
  let published_at = String(b.published_at ?? "").trim().slice(0, 20);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(published_at)) published_at = new Date().toISOString().slice(0, 10);
  const published = b.published !== false && b.published !== 0 && b.published !== "0";
  const category_id = b.category_id ? Number(b.category_id) : 0;
  const category = String(b.category ?? "News").trim().slice(0, 80) || "News";
  return { data: { title, slug, excerpt: excerpt || null, content, cover, published_at, published, category_id, category } };
}

export async function savePost(
  storeId: number,
  raw: Record<string, unknown>,
  id?: number,
): Promise<{ ok: true; id: number } | { ok: false; error: string }> {
  const v = postInput(raw);
  if ("error" in v) return { ok: false, error: v.error || "Invalid post." };
  const d = v.data;
  const tree = await postCategoryTree(storeId);
  let categoryId: number | null = null;
  let category = "News";
  if (d.category_id > 0 && tree.some((c) => c.id === d.category_id)) {
    categoryId = d.category_id;
    category = postCategoryLabel({ category: d.category, category_id: categoryId }, tree);
  } else {
    categoryId = await ensurePostCategory(storeId, d.category);
    category = postCategoryLabel({ category: d.category, category_id: categoryId }, await postCategoryTree(storeId));
  }
  const slug = await uniquePostSlug(storeId, d.slug || d.title, id);
  if (id) {
    const cur = await getPostById(storeId, id);
    if (!cur || cur.trashed_at) return { ok: false, error: "Post not found." };
    await exec(
      "UPDATE store_posts SET slug=?, title=?, category=?, category_id=?, excerpt=?, content=?, cover=?, published_at=?, published=? WHERE id=? AND store_id=?",
      [slug, d.title, category, categoryId, d.excerpt, d.content, d.cover, d.published_at, d.published ? 1 : 0, id, storeId],
    );
    return { ok: true, id };
  }
  const n = await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_posts WHERE store_id=? AND trashed_at IS NULL", [storeId]);
  if (Number(n?.n ?? 0) >= 500) return { ok: false, error: "You can have up to 500 posts. Delete old ones first." };
  await exec(
    "INSERT INTO store_posts (store_id, slug, title, category, category_id, excerpt, content, cover, published_at, published) VALUES (?,?,?,?,?,?,?,?,?,?)",
    [storeId, slug, d.title, category, categoryId, d.excerpt, d.content, d.cover, d.published_at, d.published ? 1 : 0],
  );
  const row = await queryOne<{ id: number }>("SELECT id FROM store_posts WHERE store_id=? AND slug=? LIMIT 1", [storeId, slug]);
  return { ok: true, id: Number(row?.id ?? 0) };
}

export async function trashPost(storeId: number, id: number) {
  await exec("UPDATE store_posts SET trashed_at=NOW(), published=0 WHERE id=? AND store_id=? AND trashed_at IS NULL", [id, storeId]);
}

export async function restorePost(storeId: number, id: number) {
  await exec("UPDATE store_posts SET trashed_at=NULL, published=0 WHERE id=? AND store_id=? AND trashed_at IS NOT NULL", [id, storeId]);
}

export async function forceDeletePost(storeId: number, id: number) {
  await exec("DELETE FROM store_posts WHERE id=? AND store_id=?", [id, storeId]);
}

export async function togglePostPublished(storeId: number, id: number) {
  const cur = await getPostById(storeId, id);
  if (!cur || cur.trashed_at) return null;
  const next = cur.published ? 0 : 1;
  await exec("UPDATE store_posts SET published=? WHERE id=? AND store_id=?", [next, id, storeId]);
  return !cur.published;
}

export async function bulkPosts(storeId: number, ids: number[], action: string, categoryId?: number) {
  const clean = [...new Set(ids.map(Number).filter((n) => Number.isInteger(n) && n > 0))].slice(0, 100);
  if (!clean.length) return { error: "Select at least one post." };
  const ph = clean.map(() => "?").join(",");
  if (action === "publish") {
    await exec(`UPDATE store_posts SET published=1 WHERE store_id=? AND trashed_at IS NULL AND id IN (${ph})`, [storeId, ...clean]);
  } else if (action === "draft") {
    await exec(`UPDATE store_posts SET published=0 WHERE store_id=? AND trashed_at IS NULL AND id IN (${ph})`, [storeId, ...clean]);
  } else if (action === "trash") {
    await exec(`UPDATE store_posts SET trashed_at=NOW(), published=0 WHERE store_id=? AND trashed_at IS NULL AND id IN (${ph})`, [storeId, ...clean]);
  } else if (action === "restore") {
    await exec(`UPDATE store_posts SET trashed_at=NULL, published=0 WHERE store_id=? AND trashed_at IS NOT NULL AND id IN (${ph})`, [storeId, ...clean]);
  } else if (action === "delete") {
    await exec(`DELETE FROM store_posts WHERE store_id=? AND id IN (${ph})`, [storeId, ...clean]);
  } else if (action === "category" && categoryId) {
    const tree = await postCategoryTree(storeId);
    const label = postCategoryLabel({ category: "News", category_id: categoryId }, tree);
    if (!tree.some((c) => c.id === categoryId)) return { error: "Category not found." };
    await exec(`UPDATE store_posts SET category_id=?, category=? WHERE store_id=? AND trashed_at IS NULL AND id IN (${ph})`, [categoryId, label, storeId, ...clean]);
  } else {
    return { error: "Unknown bulk action." };
  }
  return { ok: true as const, n: clean.length };
}
