import { listCatalog } from "@/lib/server/ashwa-catalog";
import { s3Configured } from "@/lib/server/s3";
import { AshwaCatalogManager } from "@/components/admin/ashwa-catalog-manager";

export const metadata = { title: "Theme catalog" };
export const dynamic = "force-dynamic";

export default async function AshwaCatalogPage() {
  const rows = await listCatalog();
  return <AshwaCatalogManager rows={JSON.parse(JSON.stringify(rows))} s3={s3Configured()} />;
}
