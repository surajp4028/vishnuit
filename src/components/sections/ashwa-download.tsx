import { ArrowDownToLine, Check, Cpu, Database, FileArchive, RefreshCw, ShieldCheck } from "lucide-react";
import { Reveal } from "@/components/reveal";
import { publicRelease } from "@/lib/server/ashwa-releases";
import { adminDate } from "@/components/admin/fmt";

const mb = (n: number) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);

/** Self-hosted Ashwa download — which release is shown is set in Admin → Ashwa Releases. */
export async function AshwaDownload() {
  const { release } = await publicRelease().catch(() => ({ release: null }));
  if (!release) return null;
  const notes = (release.changelog ?? "").split("\n").map((l) => l.replace(/^[-*•]\s*/, "").trim()).filter(Boolean).slice(0, 8);
  const reqs = [
    { icon: Cpu, t: `PHP ${release.min_php}+`, d: "with pdo_mysql, curl, zip, mbstring" },
    { icon: Database, t: "MySQL 5.7+ / MariaDB 10.3+", d: "one empty database" },
    { icon: ShieldCheck, t: "HTTPS recommended", d: "any shared host or VPS" },
  ];
  return (
    <section id="download-ashwa" className="container-x scroll-mt-28 py-16 md:py-20" data-ashwa-download>
      <Reveal>
        <div className="relative overflow-hidden rounded-[2rem] border border-border bg-card p-6 shadow-[0_40px_120px_-60px_rgba(15,23,42,.45)] sm:p-10">
          <div className="pointer-events-none absolute -top-32 -right-24 size-[26rem] rounded-full bg-[radial-gradient(closest-side,rgba(37,99,235,.14),transparent)]" />
          <div className="relative grid gap-10 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
            <div className="min-w-0">
              <p className="text-[11px] font-bold tracking-[4px] text-accent">SELF-HOSTED · ASHWA</p>
              <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight sm:text-4xl">Run the store on your own server</h2>
              <p className="mt-4 max-w-xl text-muted">Ashwa is the self-hosted edition of Vishnu Stores — install it on any PHP hosting, keep full control of your data, and update in one click from Seller → Tools.</p>
              <div className="mt-7 flex flex-wrap items-center gap-3">
                <a href={`/api/ashwa/releases/${release.version}/download`} className="group inline-flex items-center gap-2 rounded-full bg-foreground px-7 py-4 text-sm font-bold text-background shadow-[0_20px_50px_-20px_rgba(15,23,42,.6)]" data-ashwa-download-btn>
                  <ArrowDownToLine className="size-4 transition group-hover:translate-y-0.5" /> Download Ashwa {release.version}
                </a>
                <span className="text-sm text-muted">{mb(Number(release.size))} · .zip · released {adminDate(release.created_at)}</span>
              </div>
              <p className="mt-4 flex items-center gap-2 font-mono text-[11px] break-all text-muted"><FileArchive className="size-3.5 shrink-0" /> sha256 {release.sha256}</p>
              <div className="mt-8 grid gap-3 sm:grid-cols-3">
                {reqs.map((r) => (
                  <div key={r.t} className="rounded-2xl border border-border bg-background/60 p-4">
                    <r.icon className="size-4 text-accent" />
                    <p className="mt-2.5 text-sm font-bold">{r.t}</p>
                    <p className="mt-0.5 text-xs text-muted">{r.d}</p>
                  </div>
                ))}
              </div>
            </div>
            <div className="min-w-0 rounded-3xl border border-border bg-background/70 p-6">
              <div className="flex items-center justify-between gap-3">
                <p className="font-display text-lg font-bold">What&apos;s new in {release.version}</p>
                <span className="rounded-full bg-emerald-500/10 px-2.5 py-1 text-[11px] font-bold text-emerald-600">Latest stable</span>
              </div>
              {notes.length ? (
                <ul className="mt-4 space-y-2.5 text-sm">
                  {notes.map((n) => <li key={n} className="flex gap-2.5"><Check className="mt-0.5 size-4 shrink-0 text-emerald-500" /><span>{n}</span></li>)}
                </ul>
              ) : <p className="mt-4 text-sm text-muted">Stability and performance improvements.</p>}
              <div className="mt-6 flex items-start gap-3 rounded-2xl bg-foreground/[.035] p-4 text-sm">
                <RefreshCw className="mt-0.5 size-4 shrink-0 text-accent" />
                <p className="text-muted"><b className="text-foreground">Already running Ashwa?</b> Open Seller → Tools and press Update — your photos, settings and orders stay exactly as they are.</p>
              </div>
            </div>
          </div>
        </div>
      </Reveal>
    </section>
  );
}
