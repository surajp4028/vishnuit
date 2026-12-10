import { getObjectBytes, isCatalogKey, signedUrl } from "@/lib/server/s3";

/**
 * Catalog images live in a private, encrypted bucket; this hands out a signed link valid for 10 minutes.
 * The redirect itself is cached for 5 minutes, so a cached redirect never points at an expired link.
 * `?proxy=1` streams bytes same-origin (media editor canvas / CORS).
 */
export async function GET(req: Request) {
  const sp = new URL(req.url).searchParams;
  const k = sp.get("k") ?? "";
  if (!isCatalogKey(k)) return new Response("Not found", { status: 404 });

  if (sp.get("proxy") === "1") {
    const bytes = await getObjectBytes(k);
    if (!bytes) return new Response("Not found", { status: 404 });
    const lower = k.toLowerCase();
    const type = lower.endsWith(".png") ? "image/png" : lower.endsWith(".webp") ? "image/webp" : lower.endsWith(".gif") ? "image/gif" : "image/jpeg";
    return new Response(new Uint8Array(bytes), {
      headers: {
        "Content-Type": type,
        "Cache-Control": "private, max-age=300",
      },
    });
  }

  const url = await signedUrl(k, 600);
  return new Response(null, { status: 302, headers: { Location: url, "Cache-Control": "public, max-age=300, s-maxage=300" } });
}
