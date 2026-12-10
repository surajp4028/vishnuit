/** Shared Blog & News types (safe for client + server). */

export type StorePostCategory = {
  id: number;
  store_id: number;
  parent_id: number | null;
  name: string;
  slug: string;
  sort: number;
};

export type StorePost = {
  id: number;
  store_id: number;
  slug: string;
  title: string;
  category: string;
  category_id: number | null;
  excerpt: string | null;
  content: string | null;
  cover: string | null;
  published_at: string;
  published: boolean;
  trashed_at: string | null;
  created_at: string;
  updated_at: string;
};

export type PostCategoryTree = StorePostCategory & { _depth: number; _label: string };

export type PostListFilter = "all" | "published" | "draft" | "trash";
