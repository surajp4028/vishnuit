"use client";

import { useEffect } from "react";
import { X } from "lucide-react";

/** Premium centered size-chart modal. Full-screen on phones; pinch-zoom via touch-action. */
export function SizeGuideModal({ src, open, onClose }: { src: string; open: boolean; onClose: () => void }) {
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => { if (e.key === "Escape") onClose(); };
    document.addEventListener("keydown", onKey);
    const prev = document.documentElement.style.overflow;
    document.documentElement.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.documentElement.style.overflow = prev;
    };
  }, [open, onClose]);

  if (!open) return null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Size guide"
      className="fixed inset-0 z-[120] flex items-end justify-center bg-black/70 p-0 sm:items-center sm:p-6"
      onClick={onClose}
    >
      <div
        className="relative flex h-[100dvh] w-full flex-col overflow-hidden bg-background shadow-2xl sm:h-auto sm:max-h-[90vh] sm:max-w-3xl sm:rounded-[1.75rem]"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex shrink-0 items-center justify-between border-b border-border px-4 py-3 sm:px-5">
          <p className="font-display text-lg font-bold">Size guide</p>
          <button type="button" onClick={onClose} aria-label="Close" className="grid size-10 place-items-center rounded-full hover:bg-foreground/5">
            <X className="size-5" />
          </button>
        </header>
        <div className="min-h-0 flex-1 overflow-auto overscroll-contain p-3 sm:p-5" style={{ touchAction: "pinch-zoom" }}>
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src={src} alt="Size chart" className="mx-auto block h-auto w-full max-w-none select-none" draggable={false} style={{ touchAction: "pinch-zoom" }} />
        </div>
      </div>
    </div>
  );
}
