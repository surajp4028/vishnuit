import { revalidatePath } from "next/cache";
import { requireStoreApi } from "@/lib/server/store-auth";
import { exportProductsXlsx, importProductsXlsx } from "@/lib/server/products-xlsx";

/** Large catalogs with remote image download need a long serverless window. */
export const maxDuration = 300;

/** Download products as .xlsx (Images = public URLs so other hosts can re-import). */
export async function GET() {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const buf = await exportProductsXlsx(a.store);
  return new Response(new Uint8Array(buf), {
    headers: {
      "Content-Type": "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
      "Content-Disposition": `attachment; filename="${a.store.handle}-products.xlsx"`,
    },
  });
}

/** Import products from .xlsx. Remote image URLs are downloaded into this store (Woo-style). */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const form = await req.formData().catch(() => null);
  const file = form?.get("file");
  if (!(file instanceof File)) return Response.json({ error: "Choose an .xlsx file." }, { status: 400 });
  if (file.size > 25 * 1024 * 1024) return Response.json({ error: "File must be under 25 MB." }, { status: 413 });
  const name = file.name.toLowerCase();
  if (!name.endsWith(".xlsx") && !name.endsWith(".xlsm")) return Response.json({ error: "Upload an Excel .xlsx file." }, { status: 422 });
  const buf = Buffer.from(await file.arrayBuffer());
  const result = await importProductsXlsx(a.store, buf);
  revalidatePath(`/catalog/@${a.store.handle}`, "layout");
  revalidatePath("/seller/products");
  return Response.json({ ok: true, ...result });
}
