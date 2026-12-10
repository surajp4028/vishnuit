import { BackupsManager } from "@/components/admin/backups-manager";
import { formatBytes, listDbBackups } from "@/lib/server/db-backup";
import { listSiteBackups } from "@/lib/server/site-backup";
import { s3Configured } from "@/lib/server/s3";

export const metadata = { title: "Backups" };
export const dynamic = "force-dynamic";

export default async function AdminBackupsPage() {
  const s3 = s3Configured();
  const backups = s3
    ? (
        await Promise.all([listDbBackups().catch(() => []), listSiteBackups().catch(() => [])]).then(([db, site]) =>
          [...db, ...site].sort((a, b) => (a.stamp < b.stamp ? 1 : a.stamp > b.stamp ? -1 : 0)),
        )
      ).map((b) => ({ ...b, sizeLabel: formatBytes(b.bytes) }))
    : [];
  return <BackupsManager initial={JSON.parse(JSON.stringify(backups))} s3={s3} />;
}
