import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowLeft } from "lucide-react";
import { getStoreByHandle, storeBase } from "@/lib/server/catalog";
import { getPublishedPostBySlug, postCategoryLabel, postCategoryTree, postCoverUrl, sanitizePostHtml } from "@/lib/server/store-posts";

export const revalidate = 60;

type Ctx = { params: Promise<{ handle: string; slug: string }> };

export async function generateMetadata({ params }: Ctx): Promise<Metadata> {
  const { handle, slug } = await params;
  const s = await getStoreByHandle(handle);
  if (!s) return { title: "Post" };
  const post = await getPublishedPostBySlug(s.id, slug);
  if (!post) return { title: "Post not found" };
  return { title: post.title, description: post.excerpt || undefined };
}

export default async function StoreNewsPostPage({ params }: Ctx) {
  const { handle, slug } = await params;
  const s = await getStoreByHandle(handle);
  if (!s) notFound();
  const base = storeBase(handle, s.handle);
  const [post, tree] = await Promise.all([getPublishedPostBySlug(s.id, slug), postCategoryTree(s.id)]);
  if (!post) notFound();
  const cover = postCoverUrl(post.cover);
  const when = post.published_at
    ? new Date(post.published_at + "T12:00:00").toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" })
    : "";
  const html = sanitizePostHtml(post.content || "");

  return (
    <article className="mx-auto max-w-3xl px-5 py-10 sm:px-6 sm:py-14">
      <Link href={`${base}/news`} className="inline-flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-foreground"><ArrowLeft className="size-4" /> All news</Link>
      <p className="mt-8 text-[11px] font-bold tracking-[4px] text-muted uppercase">{postCategoryLabel(post, tree)}{when ? ` · ${when}` : ""}</p>
      <h1 className="mt-3 font-display text-[2.1rem] leading-[1.08] font-extrabold tracking-tight sm:text-5xl">{post.title}</h1>
      {post.excerpt && <p className="mt-4 text-lg text-foreground/75">{post.excerpt}</p>}
      {cover && (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={cover} alt="" className="mt-8 aspect-[16/9] w-full rounded-2xl object-cover" />
      )}
      {html ? (
        <div
          className="prose-store mt-10 space-y-4 text-[17px] leading-relaxed text-foreground/85 [&_a]:font-semibold [&_a]:text-accent [&_h2]:mt-8 [&_h2]:font-display [&_h2]:text-2xl [&_h2]:font-extrabold [&_h3]:mt-6 [&_h3]:font-display [&_h3]:text-xl [&_h3]:font-bold [&_img]:rounded-xl [&_li]:my-1 [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5"
          dangerouslySetInnerHTML={{ __html: html }}
        />
      ) : null}
    </article>
  );
}
