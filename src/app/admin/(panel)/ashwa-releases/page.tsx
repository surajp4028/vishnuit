import { fleetStats } from "@/lib/server/ashwa-fleet";
import { getDownloadConfig, latestRelease, listReleases } from "@/lib/server/ashwa-releases";
import { s3Configured } from "@/lib/server/s3";
import { AshwaReleasesManager } from "@/components/admin/ashwa-releases-manager";

export const metadata = { title: "Ashwa Releases" };
export const dynamic = "force-dynamic";

export default async function AshwaReleasesPage() {
  const [rows, config, latest] = await Promise.all([listReleases(), getDownloadConfig(), latestRelease()]);
  const fleet = await fleetStats(latest?.version ?? null);
  return (
    <AshwaReleasesManager
      rows={JSON.parse(JSON.stringify(rows))}
      config={config}
      s3={s3Configured()}
      fleet={JSON.parse(JSON.stringify(fleet))}
      latestVersion={latest?.version ?? null}
    />
  );
}
