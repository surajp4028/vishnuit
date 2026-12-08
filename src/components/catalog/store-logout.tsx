"use client";
import { useState } from "react";
import { Loader2, LogOut } from "lucide-react";
import { cn } from "@/lib/utils";

export function StoreLogout({ base, label = "Log out", className }: { base: string; label?: string; className?: string }) {
  const [busy, setBusy] = useState(false);
  return (
    <button
      type="button"
      onClick={async () => { setBusy(true); await fetch("/api/account/logout", { method: "POST" }); window.location.href = base || "/"; }}
      className={cn("inline-flex items-center gap-1.5 rounded-pill border border-border px-4 py-2 text-xs font-bold", className)}
    >
      {busy ? <Loader2 className="size-3.5 animate-spin" /> : <LogOut className="size-3.5" />} {label}
    </button>
  );
}
