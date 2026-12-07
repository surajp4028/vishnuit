"use client";

import { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import { X } from "lucide-react";

/**
 * Size-chart popup: capped at ~85vh on desktop, full-screen on phones with a sticky
 * header so the × is always reachable. Portaled to <body> so sticky PDP columns
 * can't clip it. Image uses object-contain — never floods the viewport.
 */
export function SizeGuideModal({
  src,
  open,
  onClose,
  productName,
}: {
  src: string;
  open: boolean;
  onClose: () => void;
  productName?: string;
}) {
  const [mounted, setMounted] = useState(false);
  useEffect(() => { setMounted(true); }, []);

  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => { if (e.key === "Escape") onClose(); };
    document.addEventListener("keydown", onKey);
    const prevHtml = document.documentElement.style.overflow;
    const prevBody = document.body.style.overflow;
    document.documentElement.style.overflow = "hidden";
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.documentElement.style.overflow = prevHtml;
      document.body.style.overflow = prevBody;
    };
  }, [open, onClose]);

  if (!open || !mounted) return null;

  return createPortal(
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Size guide"
      className="fixed inset-0 z-[200] flex items-stretch justify-center bg-black/55 p-0 backdrop-blur-[3px] sm:items-center sm:p-6"
      onClick={onClose}
    >
      <div
        className="relative flex h-[100dvh] w-full max-w-3xl flex-col overflow-hidden bg-background shadow-[0_30px_80px_-20px_rgba(0,0,0,.55)] sm:h-auto sm:max-h-[85dvh] sm:rounded-[1.75rem] sm:border sm:border-border/80"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="sticky top-0 z-[2] flex shrink-0 items-start gap-3 border-b border-border bg-background px-4 py-3.5 pt-[max(0.85rem,env(safe-area-inset-top))] sm:px-5">
          <div className="min-w-0 flex-1">
            <p className="font-display text-lg font-bold leading-tight">Size guide</p>
            {productName ? <p className="mt-0.5 truncate text-sm text-muted">{productName}</p> : null}
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Close"
            className="grid size-10 shrink-0 place-items-center rounded-full border border-border bg-background text-foreground shadow-sm hover:bg-foreground/5"
          >
            <X className="size-5" />
          </button>
        </header>
        <div
          className="grid min-h-0 flex-1 place-items-center overflow-y-auto overscroll-contain px-4 py-4 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-6 sm:py-5"
          style={{ touchAction: "pinch-zoom" }}
        >
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={src}
            alt={productName ? `Size chart for ${productName}` : "Size chart"}
            className="mx-auto block h-auto w-auto max-w-full object-contain select-none max-h-[calc(100dvh-7.5rem)] sm:max-h-[calc(85dvh-7.5rem)]"
            draggable={false}
            style={{ touchAction: "pinch-zoom" }}
          />
        </div>
      </div>
    </div>,
    document.body,
  );
}
