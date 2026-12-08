import { upsertInstall, pendingForInstall } from "@/lib/server/ashwa-fleet";
import { latestRelease, publicJson, siteOrigin } from "@/lib/server/ashwa-releases";

export const dynamic = "force-dynamic";

/**
 * Ashwa installs POST here on a throttle (seller load / cron).
 * Auth: shared fleet token (Bearer or body.token). First registration creates the row.
 */
export async function POST(req: Request) {
  const body = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const auth = String(req.headers.get("authorization") || "");
  const bearer = auth.toLowerCase().startsWith("bearer ") ? auth.slice(7).trim() : "";
  const token = String(body.token || bearer || "").trim().toLowerCase();
  const site_uid = String(body.site_uid || body.siteUid || "").trim();
  const version = String(body.version || "").trim();
  const base_url = String(body.base_url || body.baseUrl || "").trim().replace(/\/+$/, "");
  const endpoint_url = String(body.endpoint_url || body.endpointUrl || "").trim();
  const handle = String(body.handle || "").trim();
  const name = String(body.name || "").trim();
  const status = String(body.status || "").trim();
  const last_error = body.last_error != null ? String(body.last_error).slice(0, 2000) : null;

  if (!site_uid || !token || !version || !base_url || !endpoint_url) {
    return Response.json({ error: "site_uid, token, version, base_url, endpoint_url required" }, { status: 422 });
  }
  if (!/^\d+\.\d+\.\d+$/.test(version)) {
    return Response.json({ error: "version must look like 1.2.3" }, { status: 422 });
  }

  try {
    const { install, created } = await upsertInstall({
      site_uid, token, version, base_url, endpoint_url, handle, name,
      status: status || undefined, last_error,
    });
    const latest = await latestRelease();
    const pending = pendingForInstall(install);
    return Response.json({
      ok: true,
      created,
      pending,
      latest: latest ? publicJson(latest, siteOrigin(req)) : null,
      server_time: new Date().toISOString(),
    });
  } catch (e) {
    const msg = e instanceof Error ? e.message : "heartbeat failed";
    const statusCode = msg === "token mismatch" ? 401 : 400;
    return Response.json({ error: msg }, { status: statusCode });
  }
}
