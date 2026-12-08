import { listReleases, publicJson, siteOrigin } from "@/lib/server/ashwa-releases";

export const dynamic = "force-dynamic";

/** Public release history for self-hosted Ashwa installs. */
export async function GET(req: Request) {
  const origin = siteOrigin(req);
  const releases = (await listReleases()).map((r) => publicJson(r, origin));
  return Response.json({ releases }, { headers: { "Cache-Control": "public, max-age=60" } });
}
