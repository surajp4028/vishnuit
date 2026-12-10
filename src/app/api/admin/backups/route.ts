import { revalidatePath } from "next/cache";
import { requireAdminApi } from "@/lib/server/auth";
import {
  createDbBackup,
  deleteDbBackup,
  formatBytes,
  isDbBackupKey,
  listDbBackups,
  signedDbBackupUrl,
} from "@/lib/server/db-backup";
import {
  createSiteBackup,
  deleteSiteBackup,
  isSiteBackupKey,
  listSiteBackups,
  signedSiteBackupUrl,
} from "@/lib/server/site-backup";
import { s3Configured } from "@/lib/server/s3";

export const dynamic = "force-dynamic";
/** Site ZIP + DB dump can take a while on cold start. */
export const maxDuration = 120;

export async function GET(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const url = new URL(req.url);
  const download = url.searchParams.get("download");
  if (download) {
    try {
      if (isDbBackupKey(download)) {
        return Response.redirect(await signedDbBackupUrl(download, 300), 302);
      }
      if (isSiteBackupKey(download)) {
        return Response.redirect(await signedSiteBackupUrl(download, 600), 302);
      }
      return Response.json({ error: "Invalid backup." }, { status: 400 });
    } catch (e) {
      return Response.json({ error: (e as Error).message || "Download failed" }, { status: 500 });
    }
  }
  const [db, site] = await Promise.all([listDbBackups(), listSiteBackups()]);
  const backups = [...db, ...site]
    .sort((a, b) => (a.stamp < b.stamp ? 1 : a.stamp > b.stamp ? -1 : 0))
    .map((b) => ({ ...b, sizeLabel: formatBytes(b.bytes) }));
  return Response.json({ ok: true, s3: s3Configured(), backups });
}

export async function POST(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  if (!s3Configured()) return Response.json({ error: "S3 is not configured." }, { status: 503 });
  const body = (await req.json().catch(() => ({}))) as { action?: string; key?: string };
  const action = body.action || "create-db";

  if (action === "create" || action === "create-db") {
    try {
      const backup = await createDbBackup();
      revalidatePath("/admin/backups");
      return Response.json({ ok: true, backup: { ...backup, sizeLabel: formatBytes(backup.bytes) } });
    } catch (e) {
      console.error("[admin/backups] create-db failed:", (e as Error).message);
      return Response.json({ error: (e as Error).message || "DB backup failed" }, { status: 500 });
    }
  }

  if (action === "create-site") {
    try {
      const backup = await createSiteBackup();
      revalidatePath("/admin/backups");
      return Response.json({ ok: true, backup: { ...backup, sizeLabel: formatBytes(backup.bytes) } });
    } catch (e) {
      console.error("[admin/backups] create-site failed:", (e as Error).message);
      return Response.json({ error: (e as Error).message || "Site backup failed" }, { status: 500 });
    }
  }

  if (action === "delete") {
    const key = String(body.key || "");
    try {
      if (isDbBackupKey(key)) await deleteDbBackup(key);
      else if (isSiteBackupKey(key)) await deleteSiteBackup(key);
      else return Response.json({ error: "Invalid backup." }, { status: 400 });
      revalidatePath("/admin/backups");
      return Response.json({ ok: true });
    } catch (e) {
      return Response.json({ error: (e as Error).message || "Delete failed" }, { status: 500 });
    }
  }

  return Response.json({ error: "Unknown action" }, { status: 400 });
}
