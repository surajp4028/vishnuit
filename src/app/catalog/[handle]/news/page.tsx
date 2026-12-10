import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { ArrowRight } from "lucide-react";
import { getStoreByHandle, storeBase } from "@/lib/server/catalog";
import { listPublishedPosts, postCategoryLabel, postCategoryTree, postCoverUrl } from "@/lib/server/store-posts";

export const revalidate = 60;

export async function generateMetadata({ params }: { params: Promise<{ handle: string }> }): Promise<Metadata> {
  const s = await getStoreByHandle((await params).handle);
  if (!s) return { title: "News" };
  return { title: "News", description: `Blog & news from ${s.name} — updates, tips and offers.` };
}

/** Ashwa-style storefront news journal. */
export default async function StoreNewsPage({ params }: { params: Promise<{ handle: string }> }) {
  const raw = (await params).handle;
  const s = await getStoreByHandle(raw);
  if (!s) notFound();
  const base = storeBase(raw, s.handle);
  const [posts, tree] = await Promise.all([listPublishedPosts(s.id), postCategoryTree(s.id)]);

  return (
    <>
      <section className="mx-auto max-w-6xl px-5 pt-10 sm:px-6 sm:pt-14">
        <p className="text-[11px] font-bold tracking-[5px] text-muted">BLOG &amp; NEWS</p>
        <h1 className="mt-3 font-display text-[2.2rem] leading-[1.05] font-extrabold tracking-tight sm:text-5xl">From {s.name}</h1>
        <p className="mt-3 text-sm text-muted">{posts.length} stor{posts.length === 1 ? "y" : "ies"} · updates, tips &amp; offers</p>
        <hr className="mt-6 border-border" />
      </section>

      <section className="mx-auto max-w-6xl px-5 py-8 pb-16 sm:px-6 sm:py-10 sm:pb-20">
        {posts.length === 0 ? (
          <div className="rounded-2xl border border-border bg-card px-6 py-14 text-center">
            <p className="font-display text-xl font-bold">No posts yet</p>
            <p className="mt-2 text-sm text-muted">Check back soon for news and updates.</p>
          </div>
        ) : (
          <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {posts.map((p, i) => {
              const cover = postCoverUrl(p.cover);
              const featured = i === 0;
              const when = p.published_at
                ? new Date(p.published_at + "T12:00:00").toLocaleDateString("en-IN", { day: "2-digit", month: "short", year: "numeric" })
                : "";
              return (
                <Link
                  key={p.id}
                  href={`${base}/news/${p.slug}`}
                  className={`group overflow-hidden rounded-2xl border border-border bg-card transition hover:-translate-y-0.5 hover:shadow-lg ${featured ? "sm:col-span-2 lg:col-span-2" : ""}`}
                >
                  <div className={`relative overflow-hidden bg-foreground/[.04] ${featured ? "aspect-[21/9] sm:aspect-[2.2/1]" : "aspect-[16/10]"}`}>
                    {/* eslint-disable-next-line @next/next/no-img-element */}
                    {cover ? <img src={cover} alt="" className="size-full object-cover transition duration-500 group-hover:scale-[1.03]" /> : null}
                    {featured && <span className="absolute top-3 left-3 rounded-full bg-foreground px-2.5 py-1 text-[10px] font-bold tracking-wider text-background">FEATURED</span>}
                  </div>
                  <div className={`p-5 ${featured ? "sm:p-7" : ""}`}>
                    <p className="text-[11px] font-semibold tracking-wide text-muted uppercase">{postCategoryLabel(p, tree)}{when ? ` · ${when}` : ""}</p>
                    <h2 className={`mt-2 font-display font-extrabold tracking-tight group-hover:text-accent ${featured ? "text-2xl sm:text-3xl" : "text-lg"}`}>{p.title}</h2>
                    {p.excerpt && <p className={`mt-2 text-sm text-muted ${featured ? "line-clamp-3" : "line-clamp-2"}`}>{p.excerpt}</p>}
                    <span className="mt-4 inline-flex items-center gap-1.5 text-[13px] font-bold text-accent">Read <ArrowRight className="size-3.5" /></span>
                  </div>
                </Link>
              );
            })}
          </div>
        )}
      </section>
    </>
  );
}
