import Link from "next/link";
import { requireSeller } from "@/lib/server/seller";
import { ShiprocketSettings } from "@/components/seller/shiprocket";

export const metadata = { title: "Shiprocket" };

export default async function SellerShipping() {
  await requireSeller();
  return (
    <div>
      <h1 className="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Shiprocket</h1>
      <p className="mt-1 mb-5 text-sm text-muted">Connect your own Shiprocket account. Orders go there in one tap, couriers are booked from your Shiprocket wallet, and tracking updates your orders automatically.</p>
      <p className="mb-5 rounded-2xl border border-border bg-card px-4 py-3 text-sm text-muted">
        Buyer-facing delivery charges (Delhi NCR vs Rest of India, zones) are set under{" "}
        <Link href="/seller/settings?tab=delivery" className="font-semibold text-foreground underline underline-offset-4">Settings → Delivery &amp; zones</Link>
        — not here.
      </p>
      <ShiprocketSettings />
    </div>
  );
}
