import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { ArrowDownToLine, ArrowRight, Check, RefreshCw, Server, Shield, Sparkles } from "lucide-react";
import { Reveal } from "@/components/reveal";
import { AshwaDownload } from "@/components/sections/ashwa-download";
import { publicRelease } from "@/lib/server/ashwa-releases";

export const metadata: Metadata = {
  title: "Ashwa — Self-hosted store for your own server",
  description: "Ashwa is the self-hosted edition of Vishnu Stores. Install on any PHP hosting, keep full control of photos and orders, and update in one click from Seller → Tools.",
  alternates: { canonical: "/ashwa" },
  openGraph: {
    title: "Ashwa — self-hosted Vishnu Stores",
    description: "Run your catalogue on your own PHP + MySQL hosting. One-click updates. Zero commission.",
    url: "/ashwa",
    type: "website",
  },
};
export const revalidate = 300;

const POINTS = [
  { t: "Your server, your data", d: "Photos, orders and settings stay on your hosting — not on a shared cloud you don't control." },
  { t: "One-click updates", d: "Seller → Tools downloads the release, verifies sha256, backs up, migrates, and can roll back." },
  { t: "Same seller desk", d: "Products, COD & UPI, GST invoices, Shiprocket, coupons — the Ashwa seller UI you already know." },
];

export default async function AshwaPage() {
  const { release } = await publicRelease().catch(() => ({ release: null }));
  const downloadHref = release ? `/api/ashwa/releases/${release.version}/download` : "#download-ashwa";

  return (
    <>
      <section className="relative isolate overflow-hidden pt-28 pb-16 md:pt-36 md:pb-24">
        <div className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-[#eef3ff] via-background to-background dark:from-background" />
        <div className="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(rgba(29,78,216,.06)_1px,transparent_1px),linear-gradient(90deg,rgba(29,78,216,.06)_1px,transparent_1px)] bg-[size:48px_48px] [mask-image:radial-gradient(ellipse_at_top,black,transparent_72%)]" />
        <div className="pointer-events-none absolute -top-32 left-1/2 -z-10 size-[42rem] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(29,78,216,.18),transparent)]" />

        <div className="container-x">
          <div className="mx-auto max-w-3xl text-center">
            <Image src="/brand/ashwa-mark.png" alt="Ashwa" width={112} height={112} priority className="mx-auto size-24 md:size-28" />
            <p className="mt-6 text-[11px] font-bold tracking-[4px] text-accent">ASHWA</p>
            <h1 className="mt-3 font-display text-[2.6rem] leading-[1.05] font-extrabold tracking-tight sm:text-6xl">
              Your store.<br className="hidden sm:block" /> Your server.
            </h1>
            <p className="mx-auto mt-5 max-w-xl text-lg text-muted">
              Ashwa is the self-hosted edition of Vishnu Stores — install on any PHP hosting, keep full control, and update in one click.
            </p>
            <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
              <a href={downloadHref} className="group inline-flex items-center gap-2 rounded-full bg-foreground px-7 py-4 text-sm font-bold text-background shadow-[0_20px_50px_-20px_rgba(15,23,42,.55)]">
                <ArrowDownToLine className="size-4 transition group-hover:translate-y-0.5" />
                {release ? `Download Ashwa ${release.version}` : "Download Ashwa"}
              </a>
              <a href="#download-ashwa" className="inline-flex items-center gap-2 rounded-full border border-border bg-card px-6 py-4 text-sm font-semibold hover:border-accent">
                Requirements & changelog
              </a>
            </div>
            <p className="mt-5 text-sm text-muted">Also available as a cloud store on <Link href="/online-store" className="font-semibold text-accent hover:underline">Online Store</Link>.</p>
          </div>
        </div>
      </section>

      <section className="container-x pb-8 md:pb-12">
        <div className="grid gap-6 md:grid-cols-3">
          {POINTS.map((p, i) => (
            <Reveal key={p.t} delay={i * 0.06}>
              <div className="h-full border-t border-border pt-5">
                <p className="font-display text-xl font-extrabold tracking-tight">{p.t}</p>
                <p className="mt-2 text-sm leading-relaxed text-muted">{p.d}</p>
              </div>
            </Reveal>
          ))}
        </div>
      </section>

      <section className="container-x py-14 md:py-20">
        <div className="grid items-center gap-10 lg:grid-cols-[1.05fr_0.95fr]">
          <div>
            <p className="text-[11px] font-bold tracking-[4px] text-accent">HOW IT WORKS</p>
            <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight sm:text-4xl">From zip to live store in minutes</h2>
            <ol className="mt-8 space-y-5">
              {[
                { icon: ArrowDownToLine, t: "Download ashwa.zip", d: "Unzips to an ashwa/ folder — drop it in htdocs or your hosting root." },
                { icon: Server, t: "Run the installer", d: "Open /ashwa/install, connect MySQL, name the store, create your seller login." },
                { icon: RefreshCw, t: "Update from Seller → Tools", d: "When Vishnu IT publishes a release, Tools shows a red dot. One click updates the code — never your photos or settings." },
              ].map((s) => (
                <li key={s.t} className="flex gap-4">
                  <span className="grid size-10 shrink-0 place-items-center rounded-xl border border-border bg-card text-accent"><s.icon className="size-4" /></span>
                  <div>
                    <p className="font-semibold">{s.t}</p>
                    <p className="mt-0.5 text-sm text-muted">{s.d}</p>
                  </div>
                </li>
              ))}
            </ol>
          </div>
          <Reveal>
            <div className="relative overflow-hidden rounded-[2rem] border border-border bg-gradient-to-br from-[#1d4ed8] to-[#0b1f4a] p-8 text-white shadow-[0_40px_100px_-50px_rgba(29,78,216,.7)] sm:p-10">
              <Image src="/brand/ashwa-mark-white.png" alt="" width={72} height={72} className="size-16 opacity-95" />
              <p className="mt-6 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Built to feel like the Vishnu seller desk — on hardware you own.</p>
              <ul className="mt-6 space-y-2.5 text-sm text-white/80">
                {["PHP 8.1+ & MySQL / MariaDB", "Default .htaccess for localhost/ashwa", "Backups + rollback on failed updates", "Works next to your existing XAMPP apps"].map((x) => (
                  <li key={x} className="flex items-center gap-2"><Check className="size-4 text-emerald-300" />{x}</li>
                ))}
              </ul>
              <Link href="/online-store" className="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-white/90 hover:text-white">
                Prefer hosted? See Online Store <ArrowRight className="size-4" />
              </Link>
            </div>
          </Reveal>
        </div>
      </section>

      <AshwaDownload />

      <section className="container-x py-16 md:py-20">
        <div className="mx-auto max-w-2xl text-center">
          <Shield className="mx-auto size-6 text-accent" />
          <h2 className="mt-4 font-display text-3xl font-extrabold tracking-tight">Safe by design</h2>
          <p className="mt-3 text-muted">Updates never touch <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-sm">uploads/</code>, <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-sm">config/</code>, or <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-sm">.env</code>. A failed migration restores the previous code automatically.</p>
          <div className="mt-8 flex flex-wrap justify-center gap-3">
            <a href={downloadHref} className="inline-flex items-center gap-2 rounded-full bg-foreground px-6 py-3.5 text-sm font-bold text-background">
              <Sparkles className="size-4" /> Get Ashwa
            </a>
            <Link href="/contact" className="inline-flex items-center gap-2 rounded-full border border-border px-6 py-3.5 text-sm font-semibold">Talk to us</Link>
          </div>
        </div>
      </section>
    </>
  );
}
