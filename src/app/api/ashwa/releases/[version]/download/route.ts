import { DOWNLOAD_NAME, releaseByVersion, releaseFile, SEMVER } from "@/lib/server/ashwa-releases";

export const dynamic = "force-dynamic";

export async function GET(req: Request, ctx: { params: Promise<{ version: string }> }) {
  const version = (await ctx.params).version;
  const r = SEMVER.test(version) ? await releaseByVersion(version) : null;
  if (!r) return Response.json({ error: "Release not found" }, { status: 404 });
  // Ashwa's updater sends X-Ashwa-Direct and refuses redirects off this host, so stream to it.
  const f = await releaseFile(r, { direct: req.headers.get("x-ashwa-direct") === "1" });
  if (!f) return Response.json({ error: "Release file missing" }, { status: 404 });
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
