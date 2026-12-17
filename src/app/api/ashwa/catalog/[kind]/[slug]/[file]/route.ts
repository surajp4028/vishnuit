import { catalogBytes, catalogRelease, type CatalogKind } from "@/lib/server/ashwa-catalog";

export const dynamic = "force-dynamic";

function kindOf(raw: string): CatalogKind | null {
  if (raw === "themes") return "theme";
  if (raw === "plugins") return "plugin";
  return null;
}

export async function GET(_req: Request, ctx: { params: Promise<{ kind: string; slug: string; file: string }> }) {
  const { kind: raw, slug, file } = await ctx.params;
  const kind = kindOf(raw);
  const match = /^([a-z0-9][a-z0-9-]{0,40})-(\d+\.\d+\.\d+)\.zip$/.exec(file);
  if (!kind || !match || match[1] !== slug) return new Response("Not found", { status: 404 });
  const row = await catalogRelease(kind, slug, match[2]);
  if (!row) return new Response("Not found", { status: 404 });
  const body = await catalogBytes(row, "zip");
  if (!body) return new Response("Zip missing", { status: 404 });
  return new Response(new Uint8Array(body), {
    headers: {
      "Content-Type": "application/zip",
      "Content-Length": String(body.length),
      "Content-Disposition": `attachment; filename="${slug}-${row.version}.zip"`,
      "Cache-Control": "private, max-age=60",
    },
  });
}
