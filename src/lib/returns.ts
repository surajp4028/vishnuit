/** Shared return-window helpers for seller settings + customer My Orders. */

export const RETURN_REASONS = [
  { id: "size", label: "Wrong size or fit" },
  { id: "damaged", label: "Damaged or defective" },
  { id: "not_as_described", label: "Not as described" },
  { id: "changed_mind", label: "Changed my mind" },
  { id: "mistake", label: "Ordered by mistake" },
  { id: "other", label: "Other" },
] as const;

export type ReturnReasonId = (typeof RETURN_REASONS)[number]["id"];

export type ReturnPolicy = { on: boolean; days: number };

export type ReturnRequest = {
  reason: ReturnReasonId | string;
  message: string;
  at: string;
};

export const defaultReturnPolicy = (): ReturnPolicy => ({ on: false, days: 7 });

export function hydrateReturnPolicy(raw: unknown): ReturnPolicy {
  const d = defaultReturnPolicy();
  if (!raw || typeof raw !== "object") return d;
  const x = raw as Record<string, unknown>;
  const days = Math.min(60, Math.max(1, Math.round(Number(x.days) || d.days)));
  return { on: Boolean(x.on), days };
}

export function reasonLabel(id: string): string {
  return RETURN_REASONS.find((r) => r.id === id)?.label ?? id;
}

/** When the order was marked delivered (from status_log), else null. */
export function deliveredAt(log: { s: string; at: string }[], fallback?: string | null): Date | null {
  const hit = [...log].reverse().find((l) => l.s === "delivered");
  const raw = hit?.at || fallback;
  if (!raw) return null;
  const d = new Date(raw);
  return Number.isNaN(d.getTime()) ? null : d;
}

export function returnDeadline(delivered: Date, days: number): Date {
  const end = new Date(delivered.getTime());
  end.setDate(end.getDate() + days);
  return end;
}

export function daysLeft(deadline: Date, now = new Date()): number {
  return Math.ceil((deadline.getTime() - now.getTime()) / 86400000);
}

export function canRequestReturn(opts: {
  status: string;
  policy: ReturnPolicy;
  log: { s: string; at: string }[];
  createdAt?: string | null;
  now?: Date;
}): { ok: true; left: number; deadline: Date } | { ok: false; why: string } {
  if (!opts.policy.on) return { ok: false, why: "Returns are turned off for this store." };
  if (opts.status === "return_requested") return { ok: false, why: "You already requested a return." };
  if (opts.status === "returned") return { ok: false, why: "This order was already returned." };
  if (opts.status !== "delivered") return { ok: false, why: "Returns open only after delivery." };
  const when = deliveredAt(opts.log, opts.createdAt);
  if (!when) return { ok: false, why: "Delivery date missing." };
  const deadline = returnDeadline(when, opts.policy.days);
  const left = daysLeft(deadline, opts.now ?? new Date());
  if (left < 1) return { ok: false, why: `Return window of ${opts.policy.days} days has ended.` };
  return { ok: true, left, deadline };
}
