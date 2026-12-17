import { catalogBytes, latestCatalog, type CatalogKind } from "@/lib/server/ashwa-catalog";

export const dynamic = "force-dynamic";

function kindOf(raw: string): CatalogKind | null {
  if (raw === "themes") return "theme";
  if (raw === "plugins") return "plugin";
  return null;
}

export async function GET(_req: Request, ctx: { params: Promise<{ kind: string; slug: string }> }) {
  const { kind: raw, slug } = await ctx.params;
  const kind = kindOf(raw);
  if (!kind || !/^[a-z0-9][a-z0-9-]{0,40}$/.test(slug)) return new Response("Not found", { status: 404 });
  const row = await latestCatalog(kind, slug);
  if (!row) return new Response("Not found", { status: 404 });
  const body = await catalogBytes(row, "cover");
  if (!body) return new Response("Cover missing", { status: 404 });
  return new Response(new Uint8Array(body), {
    headers: {
      "Content-Type": row.cover_type || "image/jpeg",
      "Content-Length": String(body.length),
      "Cache-Control": "public, max-age=300",
    },
  });
}
