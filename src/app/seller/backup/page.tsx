import { requireSeller } from "@/lib/server/seller";
import { BackupPage } from "@/components/seller/backup";
import { listStoreBackups } from "@/lib/server/store-backup";
import { s3Configured } from "@/lib/server/s3";

export const metadata = { title: "Backup" };

export default async function SellerBackup() {
  const { store } = await requireSeller();
  const backups = s3Configured() ? await listStoreBackups(store).catch(() => []) : [];
  return (
    <div>
      <h1 className="mb-2 font-display text-2xl font-extrabold tracking-tight md:text-3xl">Backup</h1>
      <p className="mb-6 max-w-2xl text-sm text-muted">Store snapshot on S3 — products, categories, coupons, media keys, and packed media blobs when they fit. Orders and Razorpay secrets are never included.</p>
      <BackupPage initial={JSON.parse(JSON.stringify(backups))} handle={store.handle} s3={s3Configured()} />
    </div>
  );
}
