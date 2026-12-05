"use client";

import { useEffect, useState } from "react";
import QRCode from "qrcode";

/** Client-side QR for a UPI deep link (`upi://pay?...`). */
export function UpiQr({ payload, size = 160, className = "mx-auto w-40 rounded-xl bg-white p-2" }: { payload: string; size?: number; className?: string }) {
  const [src, setSrc] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    setSrc(null);
    QRCode.toDataURL(payload, { width: size, margin: 1, errorCorrectionLevel: "M" })
      .then((url) => {
        if (!cancelled) setSrc(url);
      })
      .catch(() => {
        if (!cancelled) setSrc(null);
      });
    return () => {
      cancelled = true;
    };
  }, [payload, size]);

  if (!src) return <div className="mx-auto h-40 w-40 animate-pulse rounded-xl bg-white" aria-hidden />;
  // eslint-disable-next-line @next/next/no-img-element
  return <img src={src} alt="UPI payment QR code" width={size} height={size} className={className} />;
}
