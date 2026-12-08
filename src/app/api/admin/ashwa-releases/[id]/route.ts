import { revalidatePath } from "next/cache";
import { requireAdminApi } from "@/lib/server/auth";
import { queryOne } from "@/lib/server/db";
import { deleteRelease, getDownloadConfig, markLatest, setDownloadConfig, type AshwaRelease } from "@/lib/server/ashwa-releases";

type Ctx = { params: Promise<{ id: string }> };
const find = async (ctx: Ctx) => queryOne<AshwaRelease>("SELECT * FROM ashwa_releases WHERE id=?", [Number((await ctx.params).id)]);

/** Mark as latest (what installs update to). */
export async function PATCH(_req: Request, ctx: Ctx) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const r = await find(ctx);
  if (!r) return Response.json({ error: "Release not found" }, { status: 404 });
  await markLatest(r.id);
  revalidatePath("/ashwa");
  revalidatePath("/online-store");
  return Response.json({ ok: true });
}

export async function DELETE(_req: Request, ctx: Ctx) {
  const a = await requireAdminApi();
  if (a instanceof Response) return a;
  const r = await find(ctx);
  if (!r) return Response.json({ error: "Release not found" }, { status: 404 });
  const del = await deleteRelease(r);
  const cfg = await getDownloadConfig();
  if (cfg.mode === "pinned" && cfg.version === r.version) await setDownloadConfig({ ...cfg, mode: "latest", version: "" });
  revalidatePath("/ashwa");
  revalidatePath("/online-store");
  return Response.json({
    ok: true,
    ...(del.ok ? {} : { warning: `Ashwa ${r.version} removed, but its zip couldn't be deleted from storage${del.error === "AccessDenied" ? " (the S3 user needs delete permission)" : ""}: ${r.file_key}` }),
  });
}
