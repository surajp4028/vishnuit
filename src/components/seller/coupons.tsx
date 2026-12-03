"use client";
import { useMemo, useState } from "react";
import { Check, ChevronDown, Copy, Loader2, Pencil, Plus, Search, Shuffle, TicketPercent, Trash2, X } from "lucide-react";
import { cn } from "@/lib/utils";
import { api, btnDark, btnLight, card, input } from "@/components/store/ui";

type Type = "percent" | "fixed_cart" | "fixed_item";
type Rules = { categories: number[]; excludeCategories: number[]; products: number[]; excludeProducts: number[]; excludeSale: boolean };
export type Coupon = {
  id: number; code: string; description: string | null; type: Type; value: number; max_discount: number | null; min_order: number | null; max_order: number | null;
  free_shipping: boolean; rules: Rules; starts_at: string | null; ends_at: string | null; usage_limit: number | null; per_customer: number | null;
  first_order: boolean; show_on_store: boolean; active: boolean; used: number; given: number;
};
type Opt = { id: number; label: string };

const TYPES: { k: Type; t: string; d: string }[] = [
  { k: "percent", t: "Percentage", d: "e.g. 10% off" },
  { k: "fixed_cart", t: "Fixed amount", d: "e.g. ₹200 off the order" },
  { k: "fixed_item", t: "Fixed per item", d: "e.g. ₹50 off each item" },
];
const inr = (n: number) => `₹${n.toLocaleString("en-IN")}`;
const dbDate = (s: string | null) => (s ? new Date(`${s.replace(" ", "T")}Z`) : null);
/** UTC DB datetime → the IST day for <input type=date>. */
const istDay = (s: string | null) => (s ? dbDate(s)!.toLocaleDateString("en-CA", { timeZone: "Asia/Kolkata" }) : "");
const nice = (s: string | null) => (s ? dbDate(s)!.toLocaleDateString("en-IN", { day: "numeric", month: "short", year: "numeric", timeZone: "Asia/Kolkata" }) : "");

function summary(c: Pick<Coupon, "type" | "value" | "max_discount" | "min_order" | "free_shipping">) {
  const v = c.type === "percent" ? `${c.value}% off` : c.type === "fixed_item" ? `${inr(c.value)} off each item` : `${inr(c.value)} off`;
  return [c.value ? v : null, c.free_shipping ? "Free delivery" : null, c.max_discount ? `up to ${inr(c.max_discount)}` : null, c.min_order ? `min order ${inr(c.min_order)}` : null].filter(Boolean).join(" · ");
}
function status(c: Coupon): { t: string; cls: string } {
  const now = new Date();
  if (!c.active) return { t: "Off", cls: "bg-foreground/10 text-muted" };
  if (c.ends_at && dbDate(c.ends_at)! < now) return { t: "Expired", cls: "bg-red-500/10 text-red-600" };
  if (c.usage_limit != null && c.used >= c.usage_limit) return { t: "Used up", cls: "bg-amber-500/15 text-amber-700" };
  if (c.starts_at && dbDate(c.starts_at)! > now) return { t: "Scheduled", cls: "bg-blue-500/10 text-blue-600" };
  return { t: "Active", cls: "bg-emerald-500/10 text-emerald-600" };
}

type Form = {
  code: string; description: string; type: Type; value: string; max_discount: string; min_order: string; max_order: string; free_shipping: boolean;
  rules: Rules; starts_at: string; ends_at: string; usage_limit: string; per_customer: string; first_order: boolean; show_on_store: boolean; active: boolean;
};
const blank = (): Form => ({
  code: "", description: "", type: "percent", value: "", max_discount: "", min_order: "", max_order: "", free_shipping: false,
  rules: { categories: [], excludeCategories: [], products: [], excludeProducts: [], excludeSale: false },
  starts_at: "", ends_at: "", usage_limit: "", per_customer: "", first_order: false, show_on_store: false, active: true,
});
const s = (n: number | null) => (n == null ? "" : String(n));
const fromCoupon = (c: Coupon): Form => ({
  code: c.code, description: c.description ?? "", type: c.type, value: s(c.value), max_discount: s(c.max_discount), min_order: s(c.min_order), max_order: s(c.max_order),
  free_shipping: c.free_shipping, rules: c.rules, starts_at: istDay(c.starts_at), ends_at: istDay(c.ends_at), usage_limit: s(c.usage_limit), per_customer: s(c.per_customer),
  first_order: c.first_order, show_on_store: c.show_on_store, active: c.active,
});
const randomCode = () => {
  const a = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
  return `SAVE${Array.from({ length: 5 }, () => a[Math.floor(Math.random() * a.length)]).join("")}`;
};

/** Seller → Coupons. */
export function CouponsManager({ initial, categories, products }: { initial: Coupon[]; categories: Opt[]; products: { id: number; name: string }[] }) {
  const [list, setList] = useState(initial);
  const [edit, setEdit] = useState<{ id: number | null; f: Form } | null>(null);
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState("");
  const [copied, setCopied] = useState<number | null>(null);
  const prodOpts = useMemo(() => products.map((p) => ({ id: p.id, label: p.name })), [products]);

  async function run(url: string, method: string, body?: unknown) {
    setBusy(true); setErr("");
    const r = await api<{ coupons?: Coupon[] }>(url, method, body);
    setBusy(false);
    if (r.ok && r.data.coupons) { setList(r.data.coupons); return true; }
    setErr(r.data.error || "Something went wrong."); return false;
  }
  async function save() {
    if (!edit) return;
    const ok = await run(edit.id ? `/api/store/coupons/${edit.id}` : "/api/store/coupons", edit.id ? "PATCH" : "POST", edit.f);
    if (ok) setEdit(null);
  }

  if (edit) return <CouponForm value={edit.f} isNew={!edit.id} onChange={(f) => setEdit({ ...edit, f })} onSave={save} onCancel={() => { setEdit(null); setErr(""); }} busy={busy} err={err} categories={categories} products={prodOpts} />;

  return (
    <div className="space-y-4">
      <button onClick={() => setEdit({ id: null, f: blank() })} className={btnDark}><Plus className="size-4" /> Add coupon</button>
      {err && <p className="rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600">{err}</p>}
      {!list.length && (
        <div className={cn(card, "px-6 py-12 text-center")}>
          <TicketPercent className="mx-auto size-10 text-muted" />
          <p className="mt-3 font-display text-lg font-bold">No coupons yet</p>
          <p className="mx-auto mt-1 max-w-sm text-sm text-muted">Create a code like WELCOME10 for first orders, or FESTIVE200 for ₹200 off. Customers type it at checkout.</p>
        </div>
      )}
      <div className="grid gap-3 md:grid-cols-2">
        {list.map((c) => {
          const st = status(c);
          const scope = [c.rules.categories.length && `${c.rules.categories.length} categor${c.rules.categories.length > 1 ? "ies" : "y"}`, c.rules.products.length && `${c.rules.products.length} product${c.rules.products.length > 1 ? "s" : ""}`].filter(Boolean).join(" + ");
          return (
            <div key={c.id} className={cn(card, "p-4")}>
              <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <button onClick={() => { navigator.clipboard?.writeText(c.code); setCopied(c.id); setTimeout(() => setCopied(null), 1500); }} className="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-foreground/30 px-2.5 py-1 font-mono text-[15px] font-bold tracking-wide" title="Copy code">
                      {c.code}{copied === c.id ? <Check className="size-3.5 text-emerald-600" /> : <Copy className="size-3.5 text-muted" />}
                    </button>
                    <span className={cn("rounded-full px-2 py-0.5 text-[11px] font-bold", st.cls)}>{st.t}</span>
                  </div>
                  <p className="mt-2 text-sm font-semibold">{summary(c)}</p>
                  <p className="mt-0.5 text-xs text-muted">{scope ? `Only on ${scope}` : "All products"}{c.first_order ? " · First order only" : ""}{c.rules.excludeSale ? " · Not on sale items" : ""}</p>
                  {(c.starts_at || c.ends_at) && <p className="text-xs text-muted">{c.starts_at ? `From ${nice(c.starts_at)}` : ""}{c.starts_at && c.ends_at ? " " : ""}{c.ends_at ? `till ${nice(c.ends_at)}` : ""}</p>}
                  <p className="mt-2 text-xs text-muted"><b className="text-foreground">{c.used}</b>{c.usage_limit != null ? ` / ${c.usage_limit}` : ""} used{c.given > 0 ? ` · ${inr(c.given)} discount given` : ""}</p>
                </div>
                <button role="switch" aria-checked={c.active} aria-label={c.active ? "Turn off" : "Turn on"} onClick={() => run(`/api/store/coupons/${c.id}`, "PATCH", { active: !c.active })} className={cn("relative h-6 w-11 shrink-0 rounded-full transition", c.active ? "bg-emerald-500" : "bg-foreground/20")}>
                  <span className={cn("absolute top-0.5 size-5 rounded-full bg-white shadow transition-all", c.active ? "left-[22px]" : "left-0.5")} />
                </button>
              </div>
              <div className="mt-3 flex gap-2 border-t border-border pt-3">
                <button onClick={() => setEdit({ id: c.id, f: fromCoupon(c) })} className="inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold hover:bg-foreground/5"><Pencil className="size-3.5" /> Edit</button>
                <button onClick={() => { if (confirm(`Delete coupon ${c.code}? Orders that already used it keep their discount.`)) run(`/api/store/coupons/${c.id}`, "DELETE"); }} className="ml-auto inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-500/10"><Trash2 className="size-3.5" /> Delete</button>
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}

const lbl = "mb-1.5 block text-[13px] font-semibold";
const hint = "mt-1 block text-[11.5px] text-muted";
function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return <section className={cn(card, "space-y-4 p-4 sm:p-5")}><h2 className="font-display text-base font-bold">{title}</h2>{children}</section>;
}
function Check2({ on, onChange, label, sub }: { on: boolean; onChange: (v: boolean) => void; label: string; sub?: string }) {
  return (
    <label className="flex cursor-pointer items-start gap-3">
      <input type="checkbox" checked={on} onChange={(e) => onChange(e.target.checked)} className="mt-0.5 size-5 shrink-0 accent-foreground" />
      <span><span className="block text-sm font-semibold">{label}</span>{sub && <span className="block text-xs text-muted">{sub}</span>}</span>
    </label>
  );
}
function Money({ v, on, ph, prefix = "₹" }: { v: string; on: (v: string) => void; ph?: string; prefix?: string }) {
  return (
    <div className="flex items-center rounded-2xl border border-border bg-background pl-4 focus-within:border-foreground/40">
      <span className="text-muted">{prefix}</span>
      <input inputMode="decimal" value={v} onChange={(e) => on(e.target.value.replace(/[^\d.]/g, ""))} placeholder={ph} className="w-full bg-transparent px-2 py-3 text-[15px] outline-none" />
    </div>
  );
}

/** Multi-select with search, for categories / products. */
function Picker({ label, sub, options, value, onChange, empty }: { label: string; sub?: string; options: Opt[]; value: number[]; onChange: (v: number[]) => void; empty: string }) {
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState("");
  const shown = options.filter((o) => o.label.toLowerCase().includes(q.toLowerCase())).slice(0, 100);
  const picked = options.filter((o) => value.includes(o.id));
  return (
    <div>
      <span className={lbl}>{label}</span>
      <div className="flex flex-wrap gap-1.5">
        {picked.map((o) => <span key={o.id} className="inline-flex items-center gap-1 rounded-full bg-foreground/5 py-1 pr-1.5 pl-3 text-xs font-semibold">{o.label}<button type="button" onClick={() => onChange(value.filter((x) => x !== o.id))} aria-label={`Remove ${o.label}`} className="grid size-5 place-items-center rounded-full hover:bg-foreground/10"><X className="size-3" /></button></span>)}
        <button type="button" onClick={() => setOpen(!open)} className="inline-flex items-center gap-1 rounded-full border border-border px-3 py-1 text-xs font-semibold">{open ? "Done" : picked.length ? "Change" : "Choose"} <ChevronDown className={cn("size-3.5 transition", open && "rotate-180")} /></button>
      </div>
      {sub && <span className={hint}>{sub}</span>}
      {open && (
        <div className="mt-2 rounded-2xl border border-border p-2">
          {!options.length ? <p className="px-2 py-3 text-sm text-muted">{empty}</p> : (
            <>
              {options.length > 8 && <div className="mb-1 flex items-center gap-2 rounded-xl bg-foreground/5 px-3"><Search className="size-4 text-muted" /><input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search" className="w-full bg-transparent py-2 text-sm outline-none" /></div>}
              <div className="max-h-56 overflow-y-auto">
                {shown.map((o) => (
                  <label key={o.id} className="flex cursor-pointer items-center gap-2.5 rounded-xl px-2 py-2 text-sm hover:bg-foreground/5">
                    <input type="checkbox" checked={value.includes(o.id)} onChange={(e) => onChange(e.target.checked ? [...value, o.id] : value.filter((x) => x !== o.id))} className="size-4 accent-foreground" />{o.label}
                  </label>
                ))}
              </div>
            </>
          )}
        </div>
      )}
    </div>
  );
}

function CouponForm({ value: f, isNew, onChange, onSave, onCancel, busy, err, categories, products }: {
  value: Form; isNew: boolean; onChange: (f: Form) => void; onSave: () => void; onCancel: () => void; busy: boolean; err: string; categories: Opt[]; products: Opt[];
}) {
  const set = (p: Partial<Form>) => onChange({ ...f, ...p });
  const rule = (p: Partial<Rules>) => set({ rules: { ...f.rules, ...p } });
  const [more, setMore] = useState(Boolean(f.rules.excludeCategories.length || f.rules.excludeProducts.length || f.max_order));
  const v = Number(f.value) || 0;
  const preview = summary({ type: f.type, value: v, max_discount: Number(f.max_discount) || null, min_order: Number(f.min_order) || null, free_shipping: f.free_shipping });
  return (
    <form onSubmit={(e) => { e.preventDefault(); onSave(); }} className="space-y-4 pb-20">
      <div className="flex items-center gap-3">
        <button type="button" onClick={onCancel} className="grid size-10 place-items-center rounded-full border border-border" aria-label="Back"><X className="size-4" /></button>
        <h2 className="font-display text-xl font-bold">{isNew ? "New coupon" : `Edit ${f.code}`}</h2>
      </div>

      <Section title="Coupon code">
        <div>
          <label className={lbl} htmlFor="cp-code">Code customers type</label>
          <div className="flex gap-2">
            <input id="cp-code" value={f.code} onChange={(e) => set({ code: e.target.value.toUpperCase().replace(/\s+/g, "") })} placeholder="WELCOME10" maxLength={30} className={cn(input, "font-mono font-bold tracking-wide uppercase")} />
            <button type="button" onClick={() => set({ code: randomCode() })} className={cn(btnLight, "shrink-0 px-4")} title="Make a random code"><Shuffle className="size-4" /><span className="hidden sm:inline">Generate</span></button>
          </div>
          <span className={hint}>3–30 letters or numbers. Not case-sensitive for customers.</span>
        </div>
        <div>
          <label className={lbl} htmlFor="cp-desc">Note for you (optional)</label>
          <input id="cp-desc" value={f.description} onChange={(e) => set({ description: e.target.value })} placeholder="e.g. Instagram launch offer" maxLength={200} className={input} />
        </div>
      </Section>

      <Section title="Discount">
        <div className="grid gap-2 sm:grid-cols-3">
          {TYPES.map((t) => (
            <button type="button" key={t.k} onClick={() => set({ type: t.k })} className={cn("rounded-2xl border px-4 py-3 text-left transition", f.type === t.k ? "border-foreground bg-foreground/[.04] ring-2 ring-foreground/10" : "border-border")}>
              <span className="block text-sm font-bold">{t.t}</span><span className="block text-xs text-muted">{t.d}</span>
            </button>
          ))}
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <div>
            <span className={lbl}>{f.type === "percent" ? "Percentage off" : f.type === "fixed_item" ? "Amount off each item" : "Amount off the order"}</span>
            <Money v={f.value} on={(x) => set({ value: x })} prefix={f.type === "percent" ? "%" : "₹"} ph={f.type === "percent" ? "10" : "200"} />
          </div>
          {f.type === "percent" && (
            <div>
              <span className={lbl}>Maximum discount (optional)</span>
              <Money v={f.max_discount} on={(x) => set({ max_discount: x })} ph="No limit" />
              <span className={hint}>e.g. 20% off, up to ₹300.</span>
            </div>
          )}
        </div>
        <Check2 on={f.free_shipping} onChange={(x) => set({ free_shipping: x })} label="Free delivery" sub="No delivery charge on orders that use this code (can be the only benefit — leave the amount 0)." />
        {preview && <p className="rounded-xl bg-emerald-500/10 px-3 py-2 text-[13px] font-semibold text-emerald-700">Customers get: {preview}</p>}
      </Section>

      <Section title="Where it works">
        <Picker label="Only these categories" sub="Leave empty for all. Sub-categories are included automatically." options={categories} value={f.rules.categories} onChange={(x) => rule({ categories: x })} empty="No categories yet." />
        <Picker label="Only these products" sub="Works together with categories: a product counts if it's in either list." options={products} value={f.rules.products} onChange={(x) => rule({ products: x })} empty="No products yet." />
        <Check2 on={f.rules.excludeSale} onChange={(x) => rule({ excludeSale: x })} label="Not on items already on sale" sub="Skips products that have a crossed-out (MRP) price." />
        <div className="grid gap-3 sm:grid-cols-2">
          <div><span className={lbl}>Minimum order value (optional)</span><Money v={f.min_order} on={(x) => set({ min_order: x })} ph="No minimum" /></div>
          {more && <div><span className={lbl}>Maximum order value (optional)</span><Money v={f.max_order} on={(x) => set({ max_order: x })} ph="No maximum" /></div>}
        </div>
        {more ? (
          <>
            <Picker label="Never on these categories" options={categories} value={f.rules.excludeCategories} onChange={(x) => rule({ excludeCategories: x })} empty="No categories yet." />
            <Picker label="Never on these products" options={products} value={f.rules.excludeProducts} onChange={(x) => rule({ excludeProducts: x })} empty="No products yet." />
          </>
        ) : <button type="button" onClick={() => setMore(true)} className="text-[13px] font-semibold text-accent">+ More rules (exclude categories / products, maximum order)</button>}
      </Section>

      <Section title="Limits & dates">
        <div className="grid gap-3 sm:grid-cols-2">
          <div><span className={lbl}>Total uses (optional)</span><input inputMode="numeric" value={f.usage_limit} onChange={(e) => set({ usage_limit: e.target.value.replace(/\D/g, "") })} placeholder="Unlimited" className={input} /><span className={hint}>e.g. first 100 orders only.</span></div>
          <div><span className={lbl}>Uses per customer (optional)</span><input inputMode="numeric" value={f.per_customer} onChange={(e) => set({ per_customer: e.target.value.replace(/\D/g, "") })} placeholder="Unlimited" className={input} /><span className={hint}>Counted by mobile number.</span></div>
          <div><label className={lbl} htmlFor="cp-from">Starts on (optional)</label><input id="cp-from" type="date" value={f.starts_at} onChange={(e) => set({ starts_at: e.target.value })} className={input} /></div>
          <div><label className={lbl} htmlFor="cp-to">Ends on (optional)</label><input id="cp-to" type="date" value={f.ends_at} min={f.starts_at || undefined} onChange={(e) => set({ ends_at: e.target.value })} className={input} /><span className={hint}>Works till 11:59 PM that day.</span></div>
        </div>
        <Check2 on={f.first_order} onChange={(x) => set({ first_order: x })} label="First order only" sub="Only for customers who haven't ordered from your store before (by mobile number)." />
      </Section>

      <Section title="Visibility">
        <Check2 on={f.show_on_store} onChange={(x) => set({ show_on_store: x })} label="Show this offer at checkout" sub="Customers see the code as an offer and can apply it with one tap. Off = secret code (share it yourself on Instagram / WhatsApp)." />
        <Check2 on={f.active} onChange={(x) => set({ active: x })} label="Coupon is on" />
      </Section>

      {err && <p className="rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600">{err}</p>}
      <div className="sticky bottom-20 z-10 flex gap-2 lg:bottom-4">
        <button type="button" onClick={onCancel} className={btnLight}>Cancel</button>
        <button disabled={busy} className={cn(btnDark, "flex-1 sm:flex-none")}>{busy ? <Loader2 className="size-4 animate-spin" /> : <Check className="size-4" />} {isNew ? "Create coupon" : "Save changes"}</button>
      </div>
    </form>
  );
}
