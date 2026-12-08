import Image from "next/image";
import { ArrowDownToLine, Check, Cpu, Database, FileArchive, LayoutDashboard, RefreshCw, ShieldCheck, Store } from "lucide-react";
import { Reveal } from "@/components/reveal";
import { LaptopFrame, PhoneFrame } from "@/components/sections/store-builder";
import { publicRelease } from "@/lib/server/ashwa-releases";
import { adminDate } from "@/components/admin/fmt";

const mb = (n: number) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);

/** Self-hosted Ashwa download — which release is shown is set in Admin → Ashwa Releases. */
export async function AshwaDownload() {
  const { release } = await publicRelease().catch(() => ({ release: null }));
  if (!release) return null;
  const notes = (release.changelog ?? "").split("\n").map((l) => l.replace(/^[-*•]\s*/, "").trim()).filter(Boolean).slice(0, 8);
  const reqs = [
    { icon: Cpu, t: `PHP ${release.min_php}+`, d: "pdo_mysql, curl, zip, mbstring" },
    { icon: Database, t: "MySQL 5.7+ / MariaDB 10.3+", d: "one empty database" },
    { icon: ShieldCheck, t: "HTTPS recommended", d: "shared host, VPS, or XAMPP" },
  ];
  const shots = [
    { icon: Store, t: "Storefront", d: "Home, shop, product pages — shoppers buy on phones." },
    { icon: LayoutDashboard, t: "Seller dashboard", d: "Orders, products, storefront and billing in one desk." },
    { icon: RefreshCw, t: "Tools · updates", d: "Health score, one-click update, backup and rollback." },
  ];

  return (
    <section id="download-ashwa" className="relative isolate scroll-mt-28 py-16 md:py-24" data-ashwa-download>
      <div className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-transparent via-[#f4f7ff]/80 to-transparent dark:via-accent/5" />
      <div className="container-x">
        <Reveal>
          <div className="mx-auto max-w-2xl text-center">
            <Image src="/brand/ashwa-mark.png" alt="" width={56} height={56} className="mx-auto size-14" />
            <p className="mt-4 text-[11px] font-bold tracking-[4px] text-accent">DOWNLOAD · ASHWA {release.version}</p>
            <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight sm:text-5xl">See it. Install it. Own it.</h2>
            <p className="mt-4 text-muted">Same storefront and seller desk as Vishnu Stores — on PHP hosting you control. Updates land in Seller → Tools.</p>
          </div>
        </Reveal>

        {/* Live previews */}
        <div className="mt-12 grid items-end gap-8 lg:grid-cols-[1.15fr_0.85fr]">
          <Reveal>
            <div className="relative">
              <LaptopFrame src="/ashwa/storefront.webp" alt="Ashwa storefront on desktop" className="w-full" />
              <PhoneFrame src="/ashwa/seller-mobile.webp" alt="Ashwa seller orders on phone" className="absolute -bottom-4 -left-2 w-[26%] drop-shadow-[0_25px_35px_rgba(15,23,42,.4)] sm:left-0 sm:w-[22%]" />
            </div>
            <div className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-sm text-muted">
              <span className="inline-flex items-center gap-1.5"><Store className="size-3.5 text-accent" /> Live storefront</span>
              <span className="inline-flex items-center gap-1.5"><LayoutDashboard className="size-3.5 text-accent" /> Seller on phone</span>
            </div>
          </Reveal>
          <Reveal delay={0.08}>
            <div className="overflow-hidden rounded-[1.5rem] border border-border bg-card shadow-[0_30px_80px_-40px_rgba(15,23,42,.45)]">
              <div className="flex items-center gap-1.5 border-b border-border bg-foreground/[.03] px-4 py-2.5">
                <span className="size-2.5 rounded-full bg-red-400/80" /><span className="size-2.5 rounded-full bg-amber-400/80" /><span className="size-2.5 rounded-full bg-emerald-400/80" />
                <span className="ml-2 truncate text-[11px] font-medium text-muted">seller / tools.php — live</span>
              </div>
              <div className="relative aspect-[5/4] bg-background">
                <Image src="/ashwa/tools-update.jpg" alt="Ashwa Seller Tools — live health and updates" fill sizes="(min-width:1024px) 420px, 90vw" className="object-cover object-top" />
              </div>
            </div>
            <p className="mt-4 text-sm text-muted"><RefreshCw className="mr-1.5 inline size-3.5 text-accent" />One-click update with backup — photos and settings stay put.</p>
          </Reveal>
        </div>

        <div className="mt-10 grid gap-3 sm:grid-cols-3">
          {shots.map((s, i) => (
            <Reveal key={s.t} delay={i * 0.05}>
              <div className="rounded-2xl border border-border bg-card/80 px-4 py-4">
                <s.icon className="size-4 text-accent" />
                <p className="mt-2.5 text-sm font-bold">{s.t}</p>
                <p className="mt-0.5 text-xs text-muted">{s.d}</p>
              </div>
            </Reveal>
          ))}
        </div>

        {/* Download panel */}
        <Reveal>
          <div className="relative mt-12 overflow-hidden rounded-[2rem] border border-border bg-card p-6 shadow-[0_40px_120px_-60px_rgba(15,23,42,.45)] sm:p-10" data-ashwa-download-panel>
            <div className="pointer-events-none absolute -top-32 -right-24 size-[26rem] rounded-full bg-[radial-gradient(closest-side,rgba(37,99,235,.14),transparent)]" />
            <div className="relative grid gap-10 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)]">
              <div className="min-w-0">
                <p className="text-[11px] font-bold tracking-[4px] text-accent">GET THE ZIP</p>
                <h3 className="mt-3 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Download Ashwa {release.version}</h3>
                <p className="mt-3 max-w-xl text-muted">Unzips to an <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-sm">ashwa/</code> folder — drop it in <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-sm">htdocs</code> or your host and open the installer.</p>
                <div className="mt-7 flex flex-wrap items-center gap-3">
                  <a href={`/api/ashwa/releases/${release.version}/download`} className="group inline-flex items-center gap-2 rounded-full bg-foreground px-7 py-4 text-sm font-bold text-background shadow-[0_20px_50px_-20px_rgba(15,23,42,.6)]" data-ashwa-download-btn>
                    <ArrowDownToLine className="size-4 transition group-hover:translate-y-0.5" /> Download ashwa.zip
                  </a>
                  <span className="text-sm text-muted">{mb(Number(release.size))} · released {adminDate(release.created_at)}</span>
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
                <div className="mt-6 space-y-3">
                  <div className="flex items-start gap-3 rounded-2xl bg-foreground/[.035] p-4 text-sm">
                    <RefreshCw className="mt-0.5 size-4 shrink-0 text-accent" />
                    <p className="text-muted"><b className="text-foreground">Already running Ashwa?</b> Open Seller → Tools and press Update — photos, settings and orders stay exactly as they are.</p>
                  </div>
                  <div className="overflow-hidden rounded-2xl border border-border">
                    <div className="relative aspect-[16/10]">
                      <Image src="/ashwa/seller-dashboard.webp" alt="Ashwa seller dashboard" fill sizes="400px" className="object-cover object-top" />
                    </div>
                    <p className="border-t border-border bg-card px-3 py-2 text-[11px] font-medium text-muted">Seller dashboard preview</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
