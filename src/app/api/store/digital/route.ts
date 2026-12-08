import { exec, queryOne } from "@/lib/server/db";
import { catalogKey } from "@/lib/server/catalog";
import { isCatalogKey, objectSize, s3Configured, signedPutUrl, deleteObject } from "@/lib/server/s3";
import { requireStoreApi } from "@/lib/server/store-auth";
import { storageProblem } from "@/lib/server/storage";

const MAX_MB = 80;
const ALLOWED: Record<string, string> = {
  "application/pdf": "pdf",
  "application/zip": "zip",
  "application/x-zip-compressed": "zip",
  "application/epub+zip": "epub",
  "audio/mpeg": "mp3",
  "audio/mp4": "m4a",
  "video/mp4": "mp4",
  "text/plain": "txt",
  "application/vnd.openxmlformats-officedocument.wordprocessingml.document": "docx",
  "application/msword": "doc",
};

/** Step 1: signed S3 PUT for a digital product file. */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  if (!s3Configured()) return Response.json({ error: "Uploads are not configured." }, { status: 503 });
  const b = (await req.json().catch(() => ({}))) as { type?: string; size?: number; name?: string };
  const ext = ALLOWED[String(b.type)] || (String(b.name || "").split(".").pop()?.toLowerCase().match(/^[a-z0-9]{2,8}$/)?.[0]);
  if (!ext) return Response.json({ error: "Choose a PDF, ZIP, DOC, audio or similar file." }, { status: 422 });
  const size = Math.floor(Number(b.size));
  if (!(size > 0) || size > MAX_MB * 1024 * 1024) return Response.json({ error: `File must be under ${MAX_MB} MB.` }, { status: 422 });
  const full = await storageProblem(a.store, size);
  if (full) return Response.json({ error: full, code: "storage" }, { status: 413 });
  const contentType = String(b.type || "application/octet-stream");
  const key = catalogKey(a.store.code, "digital", ext);
  const put = await signedPutUrl(key, contentType, size);
  await exec("INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes) VALUES (?,?,?,?)", [a.store.id, key, "digital-pending", size]);
  return Response.json({ ok: true, key, name: String(b.name || `file.${ext}`).slice(0, 160), ...put });
}

/** Step 2: confirm upload landed on S3. */
export async function PUT(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const b = (await req.json().catch(() => ({}))) as { key?: string; name?: string };
  if (!isCatalogKey(b.key, a.store.code, "digital")) return Response.json({ error: "Bad file." }, { status: 422 });
  const size = await objectSize(b.key);
  if (size == null) return Response.json({ error: "Upload not found — please try again." }, { status: 422 });
  const pending = await queryOne<{ bytes: number | null }>("SELECT bytes FROM store_media WHERE store_id=? AND s3_key=? AND kind='digital-pending'", [a.store.id, b.key]);
  if (!pending) return Response.json({ error: "Start the upload again." }, { status: 422 });
  const drop = async (msg: string, status: number) => {
    await deleteObject(b.key!);
    await exec("DELETE FROM store_media WHERE store_id=? AND s3_key=?", [a.store.id, b.key]);
    return Response.json({ error: msg }, { status });
  };
  if (size > MAX_MB * 1024 * 1024) return drop(`File must be under ${MAX_MB} MB.`, 422);
  const full = await storageProblem(a.store, size - Number(pending.bytes ?? 0));
  if (full) return drop(full, 413);
  await exec("UPDATE store_media SET kind='digital', bytes=? WHERE store_id=? AND s3_key=?", [size, a.store.id, b.key]);
  return Response.json({ ok: true, file: { name: String(b.name || b.key.split("/").pop()).slice(0, 160), key: b.key, bytes: size } });
}
