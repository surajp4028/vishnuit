"use client";
import { useEffect, useState } from "react";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { cn } from "@/lib/utils";

/** Black offers strip above the store header: one message at a time, arrows to switch, auto-advances (pauses on hover). */
export function AnnounceBar({ items }: { items: string[] }) {
  const [i, setI] = useState(0);
  const [paused, setPaused] = useState(false);
  const n = items.length;
  useEffect(() => {
    if (n < 2 || paused) return;
    const t = setInterval(() => setI((x) => (x + 1) % n), 4000);
    return () => clearInterval(t);
  }, [n, paused]);
  if (!n) return null;
  return (
    <div className="overflow-hidden bg-[#0a0b10] text-white" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(false)}>
      <div className="mx-auto flex h-8 max-w-3xl min-w-0 items-center justify-center gap-1 px-2 sm:h-9 sm:w-max sm:max-w-[min(36rem,calc(100%-2rem))] sm:gap-1.5">
        {n > 1 && <button type="button" onClick={() => setI((x) => (x - 1 + n) % n)} aria-label="Previous offer" className="grid size-7 shrink-0 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"><ChevronLeft className="size-4" /></button>}
        <div className="relative h-full min-w-0 flex-1 overflow-hidden sm:w-[20rem] sm:flex-none">
          {items.map((t, k) => (
            <span
              key={k}
              aria-hidden={k !== i}
              className={cn(
                "absolute inset-0 flex min-w-0 items-center justify-center overflow-hidden px-1 transition-all duration-500",
                k === i ? "translate-y-0 opacity-100" : k < i ? "-translate-y-full opacity-0" : "translate-y-full opacity-0",
              )}
            >
              <span className="block w-full truncate text-center text-[11px] font-semibold tracking-[0.8px] uppercase sm:text-[12px] sm:tracking-[1.5px]">{t}</span>
            </span>
          ))}
        </div>
        {n > 1 && <button type="button" onClick={() => setI((x) => (x + 1) % n)} aria-label="Next offer" className="grid size-7 shrink-0 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"><ChevronRight className="size-4" /></button>}
      </div>
    </div>
  );
}
