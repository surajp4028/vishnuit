import Image from "next/image";
import { ArrowDownToLine, Check, Cpu, Database, FileArchive, RefreshCw, ShieldCheck } from "lucide-react";
import { Reveal } from "@/components/reveal";
import { LaptopFrame, PhoneFrame } from "@/components/sections/store-builder";
import { publicRelease } from "@/lib/server/ashwa-releases";
import { adminDate } from "@/components/admin/fmt";

const mb = (n: number) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`);
/** Self-hosted Ashwa download — which release is shown is set in Admin → Ashwa Releases. */
export async function AshwaDownload() {
  const { release } = await publicRelease().catch(() => ({ release: null }));
  if (!release) return null;
  const notes = (release.changelog ?? "").split("\n").map((l) => l.replace(/^[-*•]\s*/, "").trim()).filter(Boolean).slice(0, 6);
  const reqs = [
    { icon: Cpu, t: `PHP ${release.min_php}+`, d: "pdo_mysql, curl, zip, mbstring" },
    { icon: Database, t: "MySQL 5.7+ / MariaDB 10.3+", d: "one empty database" },
    { icon: ShieldCheck, t: "HTTPS recommended", d: "shared host, VPS, or XAMPP" },
  ];

  return (
    <section id="download-ashwa" className="relative isolate scroll-mt-28 py-20 md:py-28" data-ashwa-download>
      <div className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-[#eef3ff]/70 via-transparent to-transparent dark:from-accent/5" />
      <div className="container-x">
        <Reveal>
          <div className="mx-auto max-w-3xl text-center">
            <p className="text-[11px] font-bold tracking-[4px] text-accent">DOWNLOAD · ASHWA {release.version}</p>
            <h2 className="mt-4 font-display text-4xl font-extrabold tracking-tight sm:text-6xl">See it on your server.</h2>
            <p className="mx-auto mt-5 max-w-xl text-lg text-muted">Live storefront, seller desk and Tools — same experience as Vishnu Stores, running on PHP hosting you control.</p>
          </div>
        </Reveal>

        {/* Big device composition — matches Online Store scale */}
        <div className="relative mx-auto mt-16 w-full max-w-[920px] pt-4 pb-[8%]">
          <Reveal>
            <LaptopFrame src="/brand/ashwa-shots/storefront.webp" alt="Ashwa storefront" className="ml-auto w-[90%]" />
            <PhoneFrame src="/brand/ashwa-shots/phone-home.webp" alt="Ashwa storefront on phone" className="absolute bottom-0 left-0 w-[30%] drop-shadow-[0_28px_40px_rgba(15,23,42,.45)] sm:left-0 sm:w-[26%]" />
          </Reveal>
        </div>

        {/* Three real phone views */}
        <div className="mt-20 grid items-end gap-10 sm:grid-cols-3 sm:gap-6 lg:gap-10">
          {[
            ["/brand/ashwa-shots/phone-home.webp", "Home on phone", "Banners, categories, bestsellers — shoppers buy here."],
            ["/brand/ashwa-shots/phone-product.webp", "Product page", "Gallery, sizes, offer and sticky Buy now."],
            ["/brand/ashwa-shots/phone-seller.webp", "Seller orders", "Confirm, pack and ship from your pocket."],
          ].map(([src, t, d], i) => (
            <Reveal key={t} delay={i * 0.07}>
              <PhoneFrame src={src} alt={t} className={`mx-auto w-[250px] sm:w-[min(100%,280px)] ${i === 1 ? "sm:-translate-y-12" : ""}`} />
              <p className="mt-8 text-center font-display text-xl font-bold sm:text-2xl">{t}</p>
              <p className="mt-2 text-center text-sm text-muted sm:text-[15px]">{d}</p>
            </Reveal>
          ))}
        </div>

        {/* Dashboard + Tools — large, readable */}
        <div className="mt-24 grid gap-8 lg:grid-cols-2">
          <Reveal>
            <p className="text-[11px] font-bold tracking-[4px] text-accent">SELLER DESK</p>
            <h3 className="mt-3 font-display text-3xl font-extrabold tracking-tight">Orders, products, billing</h3>
            <p className="mt-3 text-muted">The same seller desk as Vishnu Stores — running on your hosting.</p>
            <div className="mt-8 overflow-hidden rounded-[1.75rem] border border-border bg-card shadow-[0_40px_100px_-50px_rgba(15,23,42,.5)]">
              <div className="relative aspect-[16/10]">
                <Image src="/brand/ashwa-shots/features/feature-seller-dash.webp" alt="Ashwa seller dashboard" fill sizes="(min-width:1024px) 560px, 94vw" className="object-cover object-top" />
              </div>
            </div>
          </Reveal>
          <Reveal delay={0.08}>
            <p className="text-[11px] font-bold tracking-[4px] text-accent">TOOLS</p>
            <h3 className="mt-3 font-display text-3xl font-extrabold tracking-tight">Health + one-click update</h3>
            <p className="mt-3 text-muted">Site score, update when ready, backup and rollback if anything fails.</p>
            <div className="mt-8 overflow-hidden rounded-[1.75rem] border border-border bg-card shadow-[0_40px_100px_-50px_rgba(15,23,42,.5)]">
              <div className="relative aspect-[5/4]">
                <Image src="/brand/ashwa-shots/tools-update.jpg" alt="Ashwa Tools health and updates" fill sizes="(min-width:1024px) 560px, 94vw" className="object-cover object-top" />
              </div>
            </div>
          </Reveal>
        </div>

        {/* Download panel — roomy */}
        <Reveal>
          <div className="relative mt-24 overflow-hidden rounded-[2.25rem] border border-border bg-card p-8 shadow-[0_50px_140px_-70px_rgba(15,23,42,.5)] sm:p-12 md:p-14" data-ashwa-download-panel>
            <div className="pointer-events-none absolute -top-40 -right-28 size-[32rem] rounded-full bg-[radial-gradient(closest-side,rgba(37,99,235,.12),transparent)]" />
            <div className="relative grid gap-12 lg:grid-cols-[1.15fr_0.85fr] lg:items-start">
              <div className="min-w-0">
                <p className="text-[11px] font-bold tracking-[4px] text-accent">GET THE ZIP</p>
                <h3 className="mt-4 font-display text-3xl font-extrabold tracking-tight sm:text-5xl">Download Ashwa {release.version}</h3>
                <p className="mt-4 max-w-xl text-lg text-muted">
                  Unzips to an <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-[0.95em]">ashwa/</code> folder — drop it in{" "}
                  <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-[0.95em]">htdocs</code> or your host and open the installer.
                </p>
                <div className="mt-9 flex flex-wrap items-center gap-4">
                  <a
                    href={`/api/ashwa/releases/${release.version}/download`}
                    className="group inline-flex items-center gap-2.5 rounded-full bg-foreground px-8 py-4.5 text-base font-bold text-background shadow-[0_24px_60px_-24px_rgba(15,23,42,.65)]"
                    data-ashwa-download-btn
                  >
                    <ArrowDownToLine className="size-5 transition group-hover:translate-y-0.5" /> Download ashwa.zip
                  </a>
                  <span className="text-sm text-muted">
                    {mb(Number(release.size))} · {adminDate(release.created_at)}
                  </span>
                </div>
                <p className="mt-5 flex items-start gap-2 font-mono text-[11px] break-all text-muted">
                  <FileArchive className="mt-0.5 size-3.5 shrink-0" /> sha256 {release.sha256}
                </p>
                <div className="mt-10 grid gap-4 sm:grid-cols-3">
                  {reqs.map((r) => (
                    <div key={r.t} className="rounded-2xl border border-border bg-background/70 px-4 py-5">
                      <r.icon className="size-5 text-accent" />
                      <p className="mt-3 text-sm font-bold">{r.t}</p>
                      <p className="mt-1 text-xs leading-relaxed text-muted">{r.d}</p>
                    </div>
                  ))}
                </div>
              </div>
              <div className="min-w-0 rounded-[1.75rem] border border-border bg-background/80 p-7 sm:p-8">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <p className="font-display text-xl font-bold">What&apos;s new in {release.version}</p>
                  <span className="rounded-full bg-emerald-500/10 px-3 py-1 text-[11px] font-bold text-emerald-600">Latest stable</span>
                </div>
                {notes.length ? (
                  <ul className="mt-5 space-y-3 text-sm leading-relaxed">
                    {notes.map((n) => (
                      <li key={n} className="flex gap-3">
                        <Check className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                        <span>{n}</span>
                      </li>
                    ))}
                  </ul>
                ) : (
                  <p className="mt-5 text-sm text-muted">Stability and performance improvements.</p>
                )}
                <div className="mt-8 flex items-start gap-3 rounded-2xl bg-foreground/[.04] p-5 text-sm leading-relaxed">
                  <RefreshCw className="mt-0.5 size-4 shrink-0 text-accent" />
                  <p className="text-muted">
                    <b className="text-foreground">Already running Ashwa?</b> Seller → Tools → Update. Photos, settings and orders stay put.
                  </p>
                </div>
              </div>
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  );
}
