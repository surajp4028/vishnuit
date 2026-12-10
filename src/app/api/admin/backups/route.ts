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
import { s3Configured } from "@/lib/server/s3";

export const dynamic = "force-dynamic";
/** Full dumps can take a few seconds on cold start. */
export const maxDuration = 60;

export async function GET(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const url = new URL(req.url);
  const download = url.searchParams.get("download");
  if (download) {
    if (!isDbBackupKey(download)) return Response.json({ error: "Invalid backup." }, { status: 400 });
    try {
      const href = await signedDbBackupUrl(download, 300);
      return Response.redirect(href, 302);
    } catch (e) {
      return Response.json({ error: (e as Error).message || "Download failed" }, { status: 500 });
    }
  }
  const backups = await listDbBackups();
  return Response.json({
    ok: true,
    s3: s3Configured(),
    backups: backups.map((b) => ({ ...b, sizeLabel: formatBytes(b.bytes) })),
  });
}

export async function POST(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  if (!s3Configured()) return Response.json({ error: "S3 is not configured." }, { status: 503 });
  const body = (await req.json().catch(() => ({}))) as { action?: string; key?: string };
  const action = body.action || "create";

  if (action === "create") {
    try {
      const backup = await createDbBackup();
      revalidatePath("/admin/backups");
      return Response.json({ ok: true, backup: { ...backup, sizeLabel: formatBytes(backup.bytes) } });
    } catch (e) {
      console.error("[admin/backups] create failed:", (e as Error).message);
      return Response.json({ error: (e as Error).message || "Backup failed" }, { status: 500 });
    }
  }

  if (action === "delete") {
    const key = String(body.key || "");
    if (!isDbBackupKey(key)) return Response.json({ error: "Invalid backup." }, { status: 400 });
    try {
      await deleteDbBackup(key);
      revalidatePath("/admin/backups");
      return Response.json({ ok: true });
    } catch (e) {
      return Response.json({ error: (e as Error).message || "Delete failed" }, { status: 500 });
    }
  }

  return Response.json({ error: "Unknown action" }, { status: 400 });
}
