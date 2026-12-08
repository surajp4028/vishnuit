import { requireSeller } from "@/lib/server/seller";
import { MediaPanel } from "@/components/store/media-panel";

export const metadata = { title: "Media" };

export default async function SellerMediaPage() {
  await requireSeller();
  return <MediaPanel />;
}
