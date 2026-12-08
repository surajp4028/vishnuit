import { revalidatePath } from "next/cache";
import { requireStoreApi } from "@/lib/server/store-auth";
import {
  createStoreBackup, deleteStoreBackup, downloadBackupUrl, importBackupUpload,
  listStoreBackups, restoreStoreBackup,
} from "@/lib/server/store-backup";
import { s3Configured } from "@/lib/server/s3";

/** List backups on S3 for this store. */
export async function GET(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const url = new URL(req.url);
  const file = url.searchParams.get("download");
  if (file) {
    try {
      const href = await downloadBackupUrl(a.store, file);
      return Response.redirect(href, 302);
    } catch (e) {
      return Response.json({ error: (e as Error).message }, { status: 400 });
    }
  }
  if (!s3Configured()) return Response.json({ ok: true, backups: [], s3: false });
  const backups = await listStoreBackups(a.store);
  return Response.json({ ok: true, backups, s3: true });
}

export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  if (!s3Configured()) return Response.json({ error: "S3 is not configured." }, { status: 503 });

  const ct = req.headers.get("content-type") || "";
  if (ct.includes("multipart/form-data")) {
    const form = await req.formData().catch(() => null);
    const action = String(form?.get("action") ?? "import");
    const file = form?.get("file");
    if (!(file instanceof File)) return Response.json({ error: "Choose a .zip backup file." }, { status: 400 });
    const buf = Buffer.from(await file.arrayBuffer());
    try {
      if (action === "import-restore") {
        const imp = await importBackupUpload(a.store, buf, file.name);
        const r = await restoreStoreBackup(a.store, { file: imp.file });
        revalidatePath(`/catalog/@${a.store.handle}`, "layout");
        revalidatePath("/seller");
        return Response.json({ imported: imp, restored: r.restored });
      }
      const imp = await importBackupUpload(a.store, buf, file.name);
      return Response.json({ ok: true, file: imp.file, key: imp.key, bytes: imp.bytes });
    } catch (e) {
      return Response.json({ error: (e as Error).message }, { status: 400 });
    }
  }

  const b = (await req.json().catch(() => ({}))) as { action?: string; file?: string };
  const action = b.action || "create";
  try {
    if (action === "create") {
      const r = await createStoreBackup(a.store);
      return Response.json({ ok: true, file: r.file, key: r.key, bytes: r.bytes, mediaPacked: r.mediaPacked });
    }
    if (action === "delete") {
      if (!b.file) return Response.json({ error: "Missing file." }, { status: 400 });
      await deleteStoreBackup(a.store, b.file);
      return Response.json({ ok: true });
    }
    if (action === "restore") {
      if (!b.file) return Response.json({ error: "Missing file." }, { status: 400 });
      const r = await restoreStoreBackup(a.store, { file: b.file });
      revalidatePath(`/catalog/@${a.store.handle}`, "layout");
      revalidatePath("/seller");
      return Response.json({ ok: true, restored: r.restored });
    }
    return Response.json({ error: "Unknown action." }, { status: 400 });
  } catch (e) {
    return Response.json({ error: (e as Error).message }, { status: 400 });
  }
}
