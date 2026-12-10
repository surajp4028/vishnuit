import { revalidatePath } from "next/cache";
import { exec, query, queryOne } from "@/lib/server/db";
import { requireStoreApi } from "@/lib/server/store-auth";

/** Ashwa-parity bulk actions on the products list. */
export async function POST(req: Request) {
  const a = await requireStoreApi();
  if (a instanceof Response) return a;
  const b = (await req.json().catch(() => ({}))) as Record<string, unknown>;
  const action = String(b.action ?? "");
  const ids = [...new Set((Array.isArray(b.ids) ? b.ids : []).map(Number).filter((n) => Number.isInteger(n) && n > 0))].slice(0, 200);
  if (!ids.length) return Response.json({ error: "Select at least one product." }, { status: 422 });
  const ph = ids.map(() => "?").join(",");
  const owned = await query<{ id: number }>(`SELECT id FROM store_products WHERE store_id=? AND id IN (${ph})`, [a.store.id, ...ids]);
  const clean = owned.map((r) => Number(r.id));
  if (!clean.length) return Response.json({ error: "No matching products." }, { status: 404 });
  const cph = clean.map(() => "?").join(",");

  if (action === "status_active") {
    await exec(`UPDATE store_products SET status='active' WHERE store_id=? AND id IN (${cph})`, [a.store.id, ...clean]);
  } else if (action === "status_draft") {
    await exec(`UPDATE store_products SET status='draft' WHERE store_id=? AND id IN (${cph})`, [a.store.id, ...clean]);
  } else if (action === "feature_on") {
    await exec(`UPDATE store_products SET featured=1 WHERE store_id=? AND id IN (${cph})`, [a.store.id, ...clean]);
  } else if (action === "feature_off") {
    await exec(`UPDATE store_products SET featured=0 WHERE store_id=? AND id IN (${cph})`, [a.store.id, ...clean]);
  } else if (action === "category") {
    const catId = b.category_id == null || b.category_id === "" ? null : Number(b.category_id);
    if (catId != null) {
      if (!Number.isInteger(catId) || catId < 1) return Response.json({ error: "Pick a category." }, { status: 422 });
      const ok = await queryOne("SELECT id FROM store_categories WHERE id=? AND store_id=?", [catId, a.store.id]);
      if (!ok) return Response.json({ error: "Category not found." }, { status: 422 });
    }
    await exec(`UPDATE store_products SET category_id=? WHERE store_id=? AND id IN (${cph})`, [catId, a.store.id, ...clean]);
  } else if (action === "archive" || action === "trash") {
    // VN soft-archives (Ashwa trash). Past orders keep product snapshots.
    await exec(`UPDATE store_products SET status='archived', featured=0 WHERE store_id=? AND id IN (${cph})`, [a.store.id, ...clean]);
  } else if (action === "restore") {
    await exec(`UPDATE store_products SET status='draft' WHERE store_id=? AND status='archived' AND id IN (${cph})`, [a.store.id, ...clean]);
  } else if (action === "force_delete") {
    // Hard-delete only products not referenced by any order.
    let deleted = 0;
    for (const id of clean) {
      const referenced = await queryOne<{ id: number }>(
        "SELECT id FROM store_orders WHERE store_id=? AND JSON_CONTAINS(JSON_EXTRACT(items, '$[*].id'), ?, '$') LIMIT 1",
        [a.store.id, String(id)],
      );
      if (referenced) {
        await exec("UPDATE store_products SET status='archived', featured=0 WHERE id=? AND store_id=?", [id, a.store.id]);
      } else {
        await exec("DELETE FROM store_products WHERE id=? AND store_id=?", [id, a.store.id]);
        deleted++;
      }
    }
    revalidatePath(`/catalog/@${a.store.handle}`, "layout");
    return Response.json({ ok: true, n: clean.length, deleted });
  } else {
    return Response.json({ error: "Pick a bulk action." }, { status: 422 });
  }

  revalidatePath(`/catalog/@${a.store.handle}`, "layout");
  return Response.json({ ok: true, n: clean.length });
}
