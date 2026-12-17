import { revalidatePath } from "next/cache";
import { requireAdminApi } from "@/lib/server/auth";
import {
  catalogById, CATALOG_SEMVER, CATALOG_SLUG, deleteCatalog, listCatalog, MAX_COVER, MAX_THEME_ZIP,
  missingPluginFiles, missingThemeFiles, publishCatalog, zipEntryNames, type CatalogKind,
} from "@/lib/server/ashwa-catalog";

export const dynamic = "force-dynamic";

const COVER_TYPES = new Set(["image/png", "image/jpeg", "image/webp"]);

export async function GET() {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  return Response.json({ items: await listCatalog() });
}

export async function POST(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const form = await req.formData().catch(() => null);
  const kind = String(form?.get("kind") ?? "theme") === "plugin" ? "plugin" : "theme";
  const slug = String(form?.get("slug") ?? "").trim().toLowerCase();
  const name = String(form?.get("name") ?? "").trim().slice(0, 160);
  const version = String(form?.get("version") ?? "").trim().replace(/^v/i, "");
  const author = String(form?.get("author") ?? "Ashwa").trim().slice(0, 160);
  const description = String(form?.get("description") ?? "").trim().slice(0, 500);
  const category = String(form?.get("category") ?? "").trim().slice(0, 40);
  const changelog = String(form?.get("changelog") ?? "").trim().slice(0, 8000);
  const replace = String(form?.get("replace") ?? "") === "1";
  const zipFile = form?.get("zip");
  const coverFile = form?.get("cover");
  if (!CATALOG_SLUG.test(slug)) return Response.json({ error: "Slug must be lowercase letters, numbers, and dashes." }, { status: 422 });
  if (!name) return Response.json({ error: "Name is required." }, { status: 422 });
  if (!CATALOG_SEMVER.test(version)) return Response.json({ error: "Version must look like 1.2.3" }, { status: 422 });
  if (!(zipFile instanceof File) || !zipFile.size) return Response.json({ error: "Choose the theme or plugin .zip" }, { status: 400 });
  if (zipFile.size > MAX_THEME_ZIP) return Response.json({ error: "Zip is over 4 MB." }, { status: 413 });
  if (!(coverFile instanceof File) || !coverFile.size) return Response.json({ error: "Choose a cover image." }, { status: 400 });
  if (coverFile.size > MAX_COVER) return Response.json({ error: "Cover image is over 2 MB." }, { status: 413 });
  const coverType = coverFile.type || "image/jpeg";
  if (!COVER_TYPES.has(coverType)) return Response.json({ error: "Cover must be a PNG, JPG, or WebP." }, { status: 422 });
  const zip = Buffer.from(await zipFile.arrayBuffer());
  if (zip.length < 4 || zip.readUInt32LE(0) !== 0x04034b50) return Response.json({ error: "That file is not a .zip" }, { status: 422 });
  if (kind === "theme") {
    const missing = missingThemeFiles(zipEntryNames(zip));
    if (missing.length) return Response.json({ error: `Theme zip is missing: ${missing.join(", ")}` }, { status: 422 });
  } else {
    const missing = missingPluginFiles(zipEntryNames(zip));
    if (missing.length) return Response.json({ error: `Plugin zip is missing: ${missing.join(", ")}` }, { status: 422 });
  }
  const result = await publishCatalog({
    kind: kind as CatalogKind,
    slug, name, version, author, description, category, changelog,
    zip, cover: Buffer.from(await coverFile.arrayBuffer()), coverType, replace,
  });
  if ("error" in result) return Response.json({ error: result.error }, { status: 409 });
  revalidatePath("/admin/ashwa-catalog");
  return Response.json({ ok: true, sha256: result.sha256, id: result.row?.id ?? 0 });
}

export async function DELETE(req: Request) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const id = Number(new URL(req.url).searchParams.get("id") || 0);
  const row = id ? await catalogById(id) : null;
  if (!row) return Response.json({ error: "Release not found" }, { status: 404 });
  await deleteCatalog(row);
  revalidatePath("/admin/ashwa-catalog");
  return Response.json({ ok: true });
}
