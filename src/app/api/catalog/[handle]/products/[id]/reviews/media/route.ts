import sharp from "sharp";
import { getStoreByHandle } from "@/lib/server/catalog";
import { getUser } from "@/lib/server/users";
import { queryOne, exec } from "@/lib/server/db";
import { canReviewProduct, reviewSettingsFromStorefront } from "@/lib/server/product-reviews";
import { catalogKey, imgUrl } from "@/lib/server/catalog";
import { putObject, s3Configured } from "@/lib/server/s3";
import { storageProblem } from "@/lib/server/storage";

const IMAGES: Record<string, string> = {
  "image/jpeg": "jpg",
  "image/png": "png",
  "image/webp": "webp",
  "image/gif": "gif",
};
const VIDEOS: Record<string, string> = {
  "video/mp4": "mp4",
  "video/webm": "webm",
  "video/quicktime": "mov",
};

/** Customer upload of a review photo or video. */
export async function POST(req: Request, { params }: { params: Promise<{ handle: string; id: string }> }) {
  const { handle, id } = await params;
  const store = await getStoreByHandle(handle);
  if (!store) return Response.json({ error: "Store not found." }, { status: 404 });
  const cfg = reviewSettingsFromStorefront(store.storefront);
  if (!cfg.enabled) return Response.json({ error: "Reviews are turned off for this store." }, { status: 403 });

  const productId = Math.floor(Number(id) || 0);
  if (productId < 1) return Response.json({ error: "Product not found." }, { status: 404 });
  const p = await queryOne("SELECT id FROM store_products WHERE id=? AND store_id=? AND status='active' LIMIT 1", [productId, store.id]);
  if (!p) return Response.json({ error: "Product not found." }, { status: 404 });

  const user = await getUser();
  if ((cfg.who === "customers" || cfg.who === "verified") && !user) {
    return Response.json({ error: "Log in to leave a review.", code: "login" }, { status: 401 });
  }
  const gate = await canReviewProduct({
    storeId: store.id,
    productId,
    cfg,
    customerId: user?.id ?? null,
  });
  if (!gate.ok) return Response.json({ error: gate.why || "Cannot review." }, { status: 409 });
  if (!s3Configured()) return Response.json({ error: "Uploads are not configured." }, { status: 503 });

  const form = await req.formData().catch(() => null);
  const file = form?.get("file");
  if (!(file instanceof File)) return Response.json({ error: "Choose a photo or video." }, { status: 422 });

  const videoExt = VIDEOS[file.type];
  const imageExt = IMAGES[file.type];
  if (!videoExt && !imageExt) {
    return Response.json({ error: "Use a JPG, PNG, WEBP or GIF photo, or an MP4, WebM or MOV video." }, { status: 422 });
  }

  try {
    if (videoExt) {
      if (!(file.size > 0) || file.size > 20 * 1024 * 1024) {
        return Response.json({ error: "Video must be under 20 MB." }, { status: 422 });
      }
      const full = await storageProblem(store, file.size);
      if (full) return Response.json({ error: "This store cannot accept more uploads right now." }, { status: 413 });
      const key = catalogKey(store.code, "review", videoExt);
      await putObject(key, Buffer.from(await file.arrayBuffer()), file.type, { longTimeout: true });
      await exec(
        "INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes) VALUES (?,?,?,?)",
        [store.id, key, "review", file.size],
      );
      return Response.json({ ok: true, key, type: "video", url: imgUrl(key) });
    }

    if (file.size > 8 * 1024 * 1024) {
      return Response.json({ error: "Photo must be under 8 MB." }, { status: 422 });
    }
    const { data: out, info } = await sharp(Buffer.from(await file.arrayBuffer()))
      .rotate()
      .resize({ width: 1600, height: 1600, fit: "inside", withoutEnlargement: true })
      .webp({ quality: 82 })
      .toBuffer({ resolveWithObject: true });
    const full = await storageProblem(store, out.length);
    if (full) return Response.json({ error: "This store cannot accept more uploads right now." }, { status: 413 });
    const key = await putObject(catalogKey(store.code, "review"), out, "image/webp");
    await exec(
      "INSERT IGNORE INTO store_media (store_id, s3_key, kind, bytes, width, height) VALUES (?,?,?,?,?,?)",
      [store.id, key, "review", out.length, info.width, info.height],
    );
    return Response.json({ ok: true, key, type: "image", url: imgUrl(key) });
  } catch (e) {
    console.error("[review media]", (e as Error).message);
    return Response.json({ error: "Could not save that file. Try another photo or video." }, { status: 422 });
  }
}
