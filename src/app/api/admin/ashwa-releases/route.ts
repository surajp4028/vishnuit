import { revalidatePath } from "next/cache";
import { requireAdminApi } from "@/lib/server/auth";
import { enqueueAutoUpdateFromRelease, istLocalToUtc } from "@/lib/server/ashwa-fleet";
import { createRelease, getDownloadConfig, listReleases, MAX_ZIP, releaseByVersion, SEMVER, setDownloadConfig, zipAshwaVersion } from "@/lib/server/ashwa-releases";
import { fleetStats } from "@/lib/server/ashwa-fleet";
import { latestRelease } from "@/lib/server/ashwa-releases";

export async function GET() {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const latest = await latestRelease();
  const fleet = await fleetStats(latest?.version ?? null);
  return Response.json({ releases: await listReleases(), config: await getDownloadConfig(), fleet, latest: latest?.version ?? null });
}

/** Upload a release zip (multipart: file, version, changelog, min_php, latest, auto_update, schedule_ist). */
export async function POST(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const form = await req.formData().catch(() => null);
  const file = form?.get("file");
  const version = String(form?.get("version") ?? "").trim().replace(/^v/i, "");
  const changelog = String(form?.get("changelog") ?? "").trim().slice(0, 20000);
  const minPhp = String(form?.get("min_php") ?? "8.1").trim() || "8.1";
  const latest = String(form?.get("latest") ?? "") === "1";
  const autoUpdate = String(form?.get("auto_update") ?? "") === "1";
  const scheduleIst = String(form?.get("schedule_ist") ?? "").trim();
  const scheduledAtUtc = autoUpdate ? istLocalToUtc(scheduleIst) : null;
  if (autoUpdate && scheduleIst && !scheduledAtUtc) {
    return Response.json({ error: "Schedule time must look like 2026-12-08T22:30 (IST)" }, { status: 422 });
  }
  if (!SEMVER.test(version)) return Response.json({ error: "Version must look like 1.2.3" }, { status: 422 });
  if (!/^\d+\.\d+(\.\d+)?$/.test(minPhp)) return Response.json({ error: "Min PHP must look like 8.1" }, { status: 422 });
  if (!(file instanceof File) || !file.size) return Response.json({ error: "Choose the release .zip file" }, { status: 400 });
  if (file.size > MAX_ZIP) return Response.json({ error: "Zip is over 4 MB — leave uploads/ and backups out of the release" }, { status: 413 });
  const zip = Buffer.from(await file.arrayBuffer());
  if (zip.readUInt32LE(0) !== 0x04034b50) return Response.json({ error: "That file is not a .zip" }, { status: 422 });
  const inZip = zipAshwaVersion(zip);
  if (!inZip) return Response.json({ error: "Not an Ashwa release zip — it must contain an ashwa/ folder with includes/bootstrap.php. Build it with: php bin/build-release.php (not Finder → Compress)" }, { status: 422 });
  if (inZip !== version) return Response.json({ error: `This zip is Ashwa ${inZip}, not ${version}. Set ASHWA_VERSION to '${version}' in includes/bootstrap.php and rebuild (php bin/build-release.php).` }, { status: 422 });
  if (await releaseByVersion(version)) return Response.json({ error: `Version ${version} already exists — bump the version` }, { status: 409 });
  const r = await createRelease({ version, changelog, minPhp, latest, zip, autoUpdate, scheduledAtUtc });
  let fleet = null;
  if (autoUpdate && r.release) {
    fleet = await enqueueAutoUpdateFromRelease(r.release);
  }
  revalidatePath("/ashwa");
  revalidatePath("/online-store");
  revalidatePath("/admin/ashwa-releases");
  return Response.json({ ok: true, ...r, fleet });
}

/** Which release /ashwa offers. */
export async function PUT(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const mode = b.mode === "pinned" ? "pinned" : "latest";
  const version = String(b.version ?? "").trim();
  if (mode === "pinned" && !(await releaseByVersion(version))) return Response.json({ error: "Pick a release to pin" }, { status: 422 });
  await setDownloadConfig({ enabled: b.enabled !== false, mode, version: mode === "pinned" ? version : "" });
  revalidatePath("/ashwa");
  revalidatePath("/online-store");
  return Response.json({ ok: true });
}
