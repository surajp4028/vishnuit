import { DOWNLOAD_NAME, releaseByVersion, releaseFile, SEMVER } from "@/lib/server/ashwa-releases";

export const dynamic = "force-dynamic";

export async function GET(_req: Request, ctx: { params: Promise<{ version: string }> }) {
  const version = (await ctx.params).version;
  const r = SEMVER.test(version) ? await releaseByVersion(version) : null;
  if (!r) return Response.json({ error: "Release not found" }, { status: 404 });
  const f = await releaseFile(r);
  if ("redirect" in f) return Response.redirect(f.redirect, 302);
  return new Response(new Uint8Array(f.body), {
    headers: {
      "Content-Type": "application/zip",
      "Content-Length": String(f.body.length),
      "Content-Disposition": `attachment; filename="${DOWNLOAD_NAME}"`,
      "Cache-Control": "no-store",
    },
  });
}
