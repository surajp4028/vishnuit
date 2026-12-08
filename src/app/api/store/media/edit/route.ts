import sharp from "sharp";
import { exec, queryOne } from "@/lib/server/db";
import { catalogKey, imgUrl } from "@/lib/server/catalog";
import { putObject, s3Configured, isCatalogKey } from "@/lib/server/s3";
import { storageProblem } from "@/lib/server/storage";
import { requireStoreApi } from "@/lib/server/store-auth";

const MAX_BYTES = 4.4 * 1024 * 1024;
const KINDS = { product: 1600, logo: 600, banner: 2000, qr: 900, category: 900 } as const;

/**
 * Premium media editor save:
 * - mode=replace → overwrite the same S3 key (product refs stay valid)
 * - mode=new → upload a new library file
 */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  if (!s3Configured()) return Response.json({ error: "Uploads are not configured." }, { status: 503 });

  const form = await req.formData().catch(() => null);
  const file = form?.get("file");
  const mode = String(form?.get("mode") ?? "new");
  const kindRaw = String(form?.get("kind") ?? "product") as keyof typeof KINDS;
  const kind = kindRaw in KINDS ? kindRaw : "product";
  if (!(file instanceof File) || !file.type.startsWith("image/")) {
    return Response.json({ error: "Choose an image." }, { status: 422 });
  }
  if (file.size > MAX_BYTES) {
    return Response.json({ error: "Image too large — please use a photo under 4 MB." }, { status: 413 });
  }

  try {
    const { data: out, info } = await sharp(Buffer.from(await file.arrayBuffer()))
      .rotate()
      .resize({ width: KINDS[kind], height: KINDS[kind], fit: "inside", withoutEnlargement: true })
      .webp({ quality: kind === "qr" ? 95 : 84 })
      .toBuffer({ resolveWithObject: true });

    if (mode === "replace") {
      const key = String(form?.get("key") ?? "");
      if (!isCatalogKey(key, a.store.code)) {
        return Response.json({ error: "Not found." }, { status: 404 });
      }
      const row = await queryOne<{ kind: string }>("SELECT kind FROM store_media WHERE store_id=? AND s3_key=? LIMIT 1", [a.store.id, key]);
      if (!row || String(row.kind).startsWith("video")) {
        return Response.json({ error: "Only images in your library can be replaced." }, { status: 422 });
      }
      // Replacing in place — no net storage growth beyond delta; skip full-limit block for small deltas.
      await putObject(key, out, "image/webp");
      await exec(
        "UPDATE store_media SET bytes=?, width=?, height=? WHERE store_id=? AND s3_key=?",
        [out.length, info.width, info.height, a.store.id, key],
      );
      const base = imgUrl(key) || "";
      return Response.json({
        ok: true,
        mode: "replace",
        key,
        url: `${base}${base.includes("?") ? "&" : "?"}v=${Date.now()}`,
        width: info.width,
        height: info.height,
      });
    }

    const full = await storageProblem(a.store, out.length);
    if (full) return Response.json({ error: full, code: "storage" }, { status: 413 });
    const key = await putObject(catalogKey(a.store.code, kind), out, "image/webp");
    await exec(
      "INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes, width, height) VALUES (?,?,?,?,?,?)",
      [a.store.id, key, kind, out.length, info.width, info.height],
    ).catch(() => {});
    return Response.json({ ok: true, mode: "new", key, url: imgUrl(key), width: info.width, height: info.height });
  } catch (e) {
    console.error("[store/media/edit]", (e as Error).message);
    return Response.json({ error: "Could not process this image. Try again." }, { status: 422 });
  }
}
