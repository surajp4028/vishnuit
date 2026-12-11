"use client";

import { useMemo, useRef, useState } from "react";
import { cn } from "@/lib/utils";
import { btnLight, card, Field, input, Toggle } from "@/components/store/ui";
import {
  MAIL_TEMPLATE_KEYS,
  MAIL_TEMPLATE_META,
  defaultMailTemplate,
  hydrateMailTemplates,
  previewMailHtml,
  type MailTemplate,
  type MailTemplateKey,
} from "@/lib/mail-templates";

export function MailTemplatesEditor({
  value,
  onChange,
}: {
  value: unknown;
  onChange: (next: Record<MailTemplateKey, MailTemplate>) => void;
}) {
  const templates = useMemo(() => hydrateMailTemplates(value), [value]);
  const [key, setKey] = useState<MailTemplateKey>("welcome");
  const htmlRef = useRef<HTMLTextAreaElement>(null);
  const current = templates[key];
  const meta = MAIL_TEMPLATE_META[key];

  const patch = (part: Partial<MailTemplate>) => onChange({ ...templates, [key]: { ...current, ...part } });

  const insert = (token: string) => {
    const el = htmlRef.current;
    if (!el) {
      patch({ html: current.html + token });
      return;
    }
    const start = el.selectionStart ?? current.html.length;
    const end = el.selectionEnd ?? start;
    const html = current.html.slice(0, start) + token + current.html.slice(end);
    patch({ html });
    requestAnimationFrame(() => {
      el.focus();
      const pos = start + token.length;
      el.setSelectionRange(pos, pos);
    });
  };

  return (
    <div className="grid gap-3 lg:grid-cols-[220px_minmax(0,1fr)]">
      <div className={cn(card, "space-y-1 p-2")}>
        {MAIL_TEMPLATE_KEYS.map((k) => {
          const on = templates[k].enabled;
          const active = key === k;
          return (
            <button key={k} type="button" onClick={() => setKey(k)} className={cn("flex w-full items-start gap-3 rounded-2xl px-3 py-3 text-left", active ? "bg-foreground text-background" : "hover:bg-foreground/[.04]")}>
              <span className={cn("mt-1 size-2 shrink-0 rounded-full", on ? (active ? "bg-emerald-300" : "bg-emerald-500") : active ? "bg-white/40" : "bg-border")} />
              <span>
                <span className="block text-sm font-bold">{MAIL_TEMPLATE_META[k].label}</span>
                <span className={cn("mt-0.5 block text-[11px] leading-snug", active ? "text-white/65" : "text-muted")}>{MAIL_TEMPLATE_META[k].blurb}</span>
              </span>
            </button>
          );
        })}
      </div>
      <div className="space-y-3">
        <div className={cn(card, "space-y-4 p-5")}>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p className="font-display text-lg font-bold">{meta.label}</p>
              <p className="text-sm text-muted">{meta.blurb}</p>
            </div>
            <Toggle on={current.enabled} onChange={(v) => patch({ enabled: v })} label="Send this email" sub={current.enabled ? "On" : "Off — skipped"} />
          </div>
          <Field label="Subject">
            <input value={current.subject} maxLength={200} onChange={(e) => patch({ subject: e.target.value })} className={input} />
          </Field>
          <div>
            <p className="mb-1.5 text-[13px] font-semibold">HTML body</p>
            <p className="mb-2 text-xs text-muted">Use placeholders like {"{{store_name}}"}. Click a chip to insert.</p>
            <div className="mb-2 flex flex-wrap gap-1.5">
              {meta.vars.map((v) => (
                <button key={v} type="button" onClick={() => insert(`{{${v}}}`)} className="rounded-full border border-border bg-background px-2.5 py-1 text-[11px] font-semibold text-muted hover:border-foreground/30 hover:text-foreground">{`{{${v}}}`}</button>
              ))}
            </div>
            <textarea ref={htmlRef} value={current.html} rows={12} onChange={(e) => patch({ html: e.target.value })} className={cn(input, "font-mono text-[12px] leading-relaxed")} />
          </div>
          <Field label="Plain text (optional)">
            <textarea value={current.text} rows={4} onChange={(e) => patch({ text: e.target.value })} className={cn(input, "font-mono text-[12px]")} />
          </Field>
          <button
            type="button"
            className={cn(btnLight, "px-4 py-2 text-sm font-semibold")}
            onClick={() => {
              if (!confirm("Restore the premium default for this template?")) return;
              patch(defaultMailTemplate(key));
            }}
          >
            Reset default
          </button>
        </div>
        <div className={cn(card, "overflow-hidden")}>
          <div className="border-b border-border px-4 py-3">
            <p className="text-[11px] font-bold uppercase tracking-[0.18em] text-muted">Live preview</p>
            <p className="text-sm font-semibold">{current.enabled ? current.subject : "(disabled)"}</p>
          </div>
          {current.enabled ? (
            <iframe title="Email preview" sandbox="" srcDoc={previewMailHtml(current.html)} className="w-full bg-[#f3f3f3]" style={{ height: 760, border: 0 }} />
          ) : (
            <p className="px-4 py-8 text-center text-sm text-muted">This template is turned off.</p>
          )}
        </div>
      </div>
    </div>
  );
}
