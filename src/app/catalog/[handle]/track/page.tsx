import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getStoreByHandle } from "@/lib/server/catalog";
import { PublicTrack } from "@/components/catalog/public-track";

export const metadata: Metadata = {
  title: "Track order",
  description: "Track your order with order ID and phone or email — no login required.",
};
export const dynamic = "force-dynamic";

export default async function PublicTrackPage({ params }: { params: Promise<{ handle: string }> }) {
  const raw = (await params).handle;
  const s = await getStoreByHandle(raw);
  if (!s) notFound();
  return (
    <section className="px-4 pb-20 pt-12 sm:px-5 sm:pt-16">
      <PublicTrack handle={s.handle} />
    </section>
  );
}
