import { latestRelease, publicJson, siteOrigin } from "@/lib/server/ashwa-releases";

export const dynamic = "force-dynamic";

/** What Ashwa installs compare their version against (polled about every 12h). */
export async function GET(req: Request) {
  const r = await latestRelease();
  if (!r) return Response.json({ error: "No release published yet" }, { status: 404 });
  return Response.json(publicJson(r, siteOrigin(req)), { headers: { "Cache-Control": "public, max-age=60" } });
}
