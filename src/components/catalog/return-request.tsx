"use client";
import { useState } from "react";
import { Check, Loader2, RotateCcw } from "lucide-react";
import { cn } from "@/lib/utils";
import { RETURN_REASONS, type ReturnReasonId } from "@/lib/returns";

type Props = {
  handle: string;
  orderNo: string;
  daysLeft: number;
  policyDays: number;
};

/** Minimal return request card on My orders — reason dropdown + short note. */
export function ReturnRequest({ handle, orderNo, daysLeft, policyDays }: Props) {
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState<ReturnReasonId | "">("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const [err, setErr] = useState("");

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!reason) { setErr("Pick a reason."); return; }
    setBusy(true); setErr("");
    try {
      const r = await fetch(`/api/catalog/${encodeURIComponent(handle)}/orders/${encodeURIComponent(orderNo)}/return`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ reason, message: message.trim() }),
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.error || "Could not submit return.");
      setDone(true);
    } catch (x) {
      setErr((x as Error).message || "Could not submit return.");
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    return (
      <div className="mt-4 rounded-2xl border border-emerald-500/25 bg-emerald-500/[.06] px-4 py-3.5">
        <p className="flex items-center gap-2 text-sm font-semibold text-emerald-800"><Check className="size-4" /> Return requested</p>
        <p className="mt-1 text-xs text-emerald-800/80">The store will review it and get back to you.</p>
      </div>
    );
  }

  return (
    <div className="mt-4">
      {!open ? (
        <button
          type="button"
          onClick={() => setOpen(true)}
          className="inline-flex items-center gap-2 rounded-full border border-border bg-background px-4 py-2 text-xs font-bold transition hover:border-foreground/30"
        >
          <RotateCcw className="size-3.5" /> Request return
          <span className="font-medium text-muted">· {daysLeft}d left</span>
        </button>
      ) : (
        <form onSubmit={submit} className="space-y-3 rounded-2xl border border-border bg-foreground/[.02] p-4">
          <div className="flex items-start justify-between gap-3">
            <div>
              <p className="text-sm font-bold">Request a return</p>
              <p className="mt-0.5 text-xs text-muted">{policyDays}-day window · {daysLeft} day{daysLeft === 1 ? "" : "s"} remaining</p>
            </div>
            <button type="button" onClick={() => setOpen(false)} className="text-xs font-semibold text-muted hover:text-foreground">Close</button>
          </div>

          <label className="block">
            <span className="mb-1.5 block text-[12px] font-semibold text-muted">Reason</span>
            <select
              value={reason}
              onChange={(e) => setReason(e.target.value as ReturnReasonId | "")}
              required
              className="w-full appearance-none rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none transition focus:border-foreground/40"
            >
              <option value="" disabled>Select a reason</option>
              {RETURN_REASONS.map((r) => <option key={r.id} value={r.id}>{r.label}</option>)}
            </select>
          </label>

          <label className="block">
            <span className="mb-1.5 block text-[12px] font-semibold text-muted">Message <span className="font-normal">(optional)</span></span>
            <textarea
              value={message}
              onChange={(e) => setMessage(e.target.value.slice(0, 500))}
              rows={3}
              placeholder="Anything the store should know…"
              className="w-full resize-none rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none transition placeholder:text-muted/70 focus:border-foreground/40"
            />
          </label>

          {err && <p className="text-xs font-medium text-red-600">{err}</p>}

          <button
            type="submit"
            disabled={busy || !reason}
            className={cn("inline-flex w-full items-center justify-center gap-2 rounded-full bg-foreground px-4 py-2.5 text-sm font-bold text-background transition active:scale-[.99] disabled:opacity-50")}
          >
            {busy ? <Loader2 className="size-4 animate-spin" /> : "Submit return request"}
          </button>
        </form>
      )}
    </div>
  );
}
