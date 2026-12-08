import { revalidatePath } from "next/cache";
import { requireAdminApi } from "@/lib/server/auth";
import { forceUpdateAll, fleetStats } from "@/lib/server/ashwa-fleet";
import { latestRelease } from "@/lib/server/ashwa-releases";

export const dynamic = "force-dynamic";

export async function GET() {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const latest = await latestRelease();
  const stats = await fleetStats(latest?.version ?? null);
  return Response.json({ ok: true, latestVersion: latest?.version ?? null, ...stats });
}

/** Force update all installs, or one via { site_uid }. */
export async function POST(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const body = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const siteUid = body.site_uid != null ? String(body.site_uid).trim() : null;
  try {
    const r = await forceUpdateAll(siteUid || null);
    revalidatePath("/admin/ashwa-releases");
    const latest = await latestRelease();
    const stats = await fleetStats(latest?.version ?? null);
    return Response.json({
      ok: true,
      ...r,
      latestVersion: latest?.version ?? null,
      installs: stats.rows,
      fleet: stats,
    });
  } catch (e) {
    return Response.json({ error: e instanceof Error ? e.message : "Force update failed" }, { status: 422 });
  }
}
