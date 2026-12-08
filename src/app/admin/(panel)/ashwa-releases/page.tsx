import { getDownloadConfig, listReleases } from "@/lib/server/ashwa-releases";
import { s3Configured } from "@/lib/server/s3";
import { AshwaReleasesManager } from "@/components/admin/ashwa-releases-manager";

export const metadata = { title: "Ashwa Releases" };
export const dynamic = "force-dynamic";

export default async function AshwaReleasesPage() {
  const [rows, config] = await Promise.all([listReleases(), getDownloadConfig()]);
  return <AshwaReleasesManager rows={JSON.parse(JSON.stringify(rows))} config={config} s3={s3Configured()} />;
}
