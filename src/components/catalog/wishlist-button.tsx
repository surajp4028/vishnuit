"use client";
import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Heart, Loader2 } from "lucide-react";
import { cn } from "@/lib/utils";

type Props = {
  handle: string;
  productId: number;
  base: string;
  /** Initial wished state (server-known when logged in). */
  initialOn?: boolean;
  /** Compact overlay for product cards. */
  overlay?: boolean;
  className?: string;
};

/** Heart toggle — pop animation, clear active look, guests → login. */
export function WishlistButton({ handle, productId, base, initialOn = false, overlay, className }: Props) {
  const router = useRouter();
  const [on, setOn] = useState(initialOn);
  const [busy, setBusy] = useState(false);
  const [pop, setPop] = useState(false);

  useEffect(() => { setOn(initialOn); }, [initialOn]);

  useEffect(() => {
    const sync = (e: Event) => {
      const d = (e as CustomEvent<{ productId?: number; on?: boolean }>).detail;
      if (d?.productId === productId && typeof d.on === "boolean") setOn(d.on);
    };
    window.addEventListener("vit-wishlist", sync as EventListener);
    return () => window.removeEventListener("vit-wishlist", sync as EventListener);
  }, [productId]);

  async function toggle(e: React.MouseEvent) {
    e.preventDefault();
    e.stopPropagation();
    if (busy) return;
    setBusy(true);
    setPop(true);
    window.setTimeout(() => setPop(false), 420);
    try {
      const r = await fetch(`/api/catalog/${encodeURIComponent(handle)}/wishlist`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ product_id: productId }),
      });
      const j = await r.json().catch(() => ({}));
      if (r.status === 401) {
        router.push(`${base}/login?next=${encodeURIComponent(`${base}/account`)}`);
        return;
      }
      if (!r.ok) throw new Error(j.error || "Could not update wishlist.");
      const next = Boolean(j.on);
      setOn(next);
      window.dispatchEvent(new CustomEvent("vit-wishlist", { detail: { productId, on: next } }));
    } catch {
      /* keep previous state */
    } finally {
      setBusy(false);
    }
  }

  const heart = busy
    ? <Loader2 className={cn("animate-spin", overlay ? "size-4" : "size-4")} />
    : (
      <Heart
        className={cn(
          overlay ? "size-4" : "size-4",
          "transition-transform duration-300",
          pop && "animate-[wishPop_.42s_cubic-bezier(.2,1.4,.4,1)]",
          on ? "fill-foreground text-foreground" : overlay ? "text-foreground/55" : "text-current",
        )}
      />
    );

  if (overlay) {
    return (
      <button
        type="button"
        onClick={toggle}
        aria-label={on ? "Remove from wishlist" : "Add to wishlist"}
        aria-pressed={on}
        className={cn(
          "absolute top-2.5 right-2.5 z-[2] grid size-9 place-items-center rounded-full shadow-sm backdrop-blur transition hover:scale-105",
          on
            ? "bg-foreground/[.08] text-foreground ring-1 ring-foreground/20"
            : "bg-background/90 text-foreground/55 ring-1 ring-border/60",
          className,
        )}
      >
        {heart}
      </button>
    );
  }

  return (
    <button
      type="button"
      onClick={toggle}
      aria-pressed={on}
      className={cn(
        "inline-flex items-center justify-center gap-2 rounded-2xl border px-4 py-3.5 text-[13px] font-bold transition",
        on
          ? "border-foreground/20 bg-foreground/[.05] text-foreground"
          : "border-border hover:border-foreground/30",
        className,
      )}
    >
      {heart}
      {on ? "Saved" : "Wishlist"}
    </button>
  );
}
