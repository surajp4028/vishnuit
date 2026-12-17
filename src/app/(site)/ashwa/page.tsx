import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { ArrowDownToLine, ArrowRight, Check, CreditCard, FileText, LayoutTemplate, Palette, Plug, RefreshCw, Server, Shield, Sparkles, Truck } from "lucide-react";
import { Reveal } from "@/components/reveal";
import { LaptopFrame, PhoneFrame } from "@/components/sections/store-builder";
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
  { t: "Everything a shop needs", d: "Products, COD & UPI, GST invoices, Shiprocket, coupons and reviews — in one seller dashboard." },
];

const INCLUDES = [
  { icon: Palette, t: "Themes + one-click demo", d: "Start with the Roar fashion theme and import a full demo store — products, banners, pages — then make it yours." },
  { icon: LayoutTemplate, t: "Drag-and-drop page builder", d: "Build the home page with sliders, product rows, banners, reviews and newsletter blocks. Preview phone and desktop." },
  { icon: CreditCard, t: "Payments that work in India", d: "UPI with QR, Razorpay cards and netbanking, and cash on delivery. Money goes straight to your account." },
  { icon: Truck, t: "Shipping and tracking", d: "Shiprocket labels, order status emails and a public order-tracking page for your buyers." },
  { icon: FileText, t: "Blog, pages and SEO", d: "About, contact, policy pages and a news blog, with titles, descriptions and share images set for you." },
  { icon: Plug, t: "Plugins and updates", d: "Add features with plugins, and update the whole store from Seller → Tools without touching your data." },
];

const COMPARE: [string, string, string][] = [
  ["Where it runs", "Your own hosting (cPanel, VPS, XAMPP)", "Vishnu cloud — nothing to host"],
  ["Who keeps the data", "You — files and database on your server", "Vishnu IT manages it for you"],
  ["Monthly platform fee", "None — you pay only for hosting", "Plan based"],
  ["Commission on sales", "0%", "0%"],
  ["Custom code & plugins", "Yes — full access to the files", "Managed features"],
  ["Best for", "Brands, agencies and developers who want control", "Sellers who want zero setup"],
];

export default async function AshwaPage() {
  const { release } = await publicRelease().catch(() => ({ release: null }));
  const downloadHref = release ? `/api/ashwa/releases/${release.version}/download` : "#download-ashwa";

  return (
    <>
      {/* Hero — same scale as Online Store: copy + big device mockup */}
      <section className="relative isolate overflow-hidden pt-32 pb-16 md:pt-40 md:pb-24">
        <div className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-[#eef3ff] via-background to-background dark:from-background" />
        <div className="pointer-events-none absolute inset-0 -z-10 bg-[linear-gradient(rgba(29,78,216,.06)_1px,transparent_1px),linear-gradient(90deg,rgba(29,78,216,.06)_1px,transparent_1px)] bg-[size:48px_48px] [mask-image:radial-gradient(ellipse_at_top,black,transparent_72%)]" />
        <div className="pointer-events-none absolute -top-40 left-1/2 -z-10 size-[42rem] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(29,78,216,.16),transparent)]" />

        <div className="container-x grid items-center gap-14 lg:grid-cols-[1fr_1.2fr]">
          <div className="rise">
            <div className="flex items-center gap-3">
              <Image src="/brand/ashwa-mark.png" alt="" width={48} height={48} priority className="size-12" />
              <span className="inline-flex items-center gap-2 rounded-full border border-accent/20 bg-accent/5 px-3.5 py-1.5 text-[11px] font-bold tracking-[3px] text-accent">
                <Sparkles className="size-3.5" /> SELF-HOSTED
              </span>
            </div>
            <h1 className="mt-6 font-display text-[2.75rem] leading-[1.02] font-extrabold tracking-tight sm:text-6xl">
              Ashwa
              <span className="mt-2 block text-[0.72em] font-extrabold text-foreground/90 sm:mt-3">Your store. Your server.</span>
            </h1>
            <p className="mt-6 max-w-xl text-lg leading-relaxed text-muted">
              The self-hosted edition of Vishnu Stores — install on any PHP hosting, keep full control of photos and orders, and update in one click from Seller → Tools.
            </p>
            <div className="mt-8 flex flex-wrap gap-3">
              <a href={downloadHref} className="group inline-flex items-center gap-2 rounded-full bg-foreground px-7 py-4 text-sm font-bold text-background shadow-[0_20px_50px_-20px_rgba(15,23,42,.55)]">
                <ArrowDownToLine className="size-4 transition group-hover:translate-y-0.5" />
                {release ? `Download Ashwa ${release.version}` : "Download Ashwa"}
              </a>
              <a href="#download-ashwa" className="inline-flex items-center gap-2 rounded-full border border-border bg-card px-7 py-4 text-sm font-semibold hover:border-accent">
                See live previews
              </a>
            </div>
            <div className="mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm text-foreground/70">
              {["PHP + MySQL", "One-click updates", "0% commission"].map((x) => (
                <span key={x} className="flex items-center gap-1.5"><Check className="size-4 text-emerald-500" />{x}</span>
              ))}
            </div>
            <p className="mt-5 text-sm text-muted">
              Prefer cloud? <Link href="/online-store" className="font-semibold text-accent hover:underline">Online Store</Link>
            </p>
          </div>

          <div className="rise relative mx-auto w-full max-w-[720px] pt-6 pb-[7%]" style={{ animationDelay: ".12s" }}>
            <LaptopFrame src="/brand/ashwa-shots/storefront.webp" alt="Ashwa storefront on a laptop" className="ml-auto w-[88%]" />
            <PhoneFrame src="/brand/ashwa-shots/phone-home.webp" alt="Ashwa on phone" className="absolute bottom-0 left-0 w-[28%] drop-shadow-[0_25px_35px_rgba(15,23,42,.4)] sm:left-[1%] sm:w-[24%]" />
          </div>
        </div>
      </section>

      <section className="container-x pb-10 md:pb-14">
        <div className="grid gap-8 md:grid-cols-3">
          {POINTS.map((p, i) => (
            <Reveal key={p.t} delay={i * 0.06}>
              <div className="h-full border-t border-border pt-6">
                <p className="font-display text-xl font-extrabold tracking-tight sm:text-2xl">{p.t}</p>
                <p className="mt-3 text-sm leading-relaxed text-muted sm:text-[15px]">{p.d}</p>
              </div>
            </Reveal>
          ))}
        </div>
      </section>

      {/* What is Ashwa — plain-language explainer */}
      <section className="container-x py-16 md:py-24">
        <div className="grid gap-12 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
          <Reveal>
            <p className="text-[11px] font-bold tracking-[4px] text-accent">WHAT IS ASHWA?</p>
            <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight sm:text-5xl">Your own online store, ready to install</h2>
            <div className="mt-6 space-y-4 text-[17px] leading-relaxed text-muted">
              <p>
                Ashwa is ready-made ecommerce software. You download it, put it on your own web hosting, and in a few minutes you
                have a complete shop: a beautiful storefront for buyers and a seller dashboard for you.
              </p>
              <p>
                Think of it like WordPress with WooCommerce, or your own Shopify — but built for Indian sellers, with UPI, COD, GST
                invoices and Shiprocket already inside, and no commission on what you sell.
              </p>
              <p>
                Because it runs on your server, the store, the photos and every customer order belong to you. Vishnu IT builds it,
                ships new versions, and your store updates itself in one click.
              </p>
            </div>
            <div className="mt-8 rounded-2xl border border-border bg-card p-5">
              <p className="text-sm font-bold">Who it is for</p>
              <ul className="mt-3 space-y-2 text-sm text-muted">
                {["Fashion, jewellery, home and gift brands that want their own website", "Agencies and freelancers building stores for clients", "Developers who want PHP code they can read and extend"].map((x) => (
                  <li key={x} className="flex gap-2"><Check className="mt-0.5 size-4 shrink-0 text-emerald-500" />{x}</li>
                ))}
              </ul>
            </div>
          </Reveal>
          <div className="grid content-center gap-4 self-center sm:grid-cols-2">
            {INCLUDES.map((f, i) => (
              <Reveal key={f.t} delay={i * 0.05}>
                <div className="h-full rounded-2xl border border-border bg-card p-6 transition hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-[0_24px_60px_-40px_rgba(29,78,216,.5)]">
                  <span className="grid size-11 place-items-center rounded-xl bg-accent/10 text-accent"><f.icon className="size-5" /></span>
                  <p className="mt-5 font-display text-lg font-bold tracking-tight">{f.t}</p>
                  <p className="mt-2 text-sm leading-relaxed text-muted">{f.d}</p>
                </div>
              </Reveal>
            ))}
          </div>
        </div>

        <Reveal>
          <div className="mt-20 overflow-hidden rounded-[1.75rem] border border-border bg-card">
            <div className="grid grid-cols-[1.1fr_1fr_1fr] border-b border-border bg-foreground/[.02] text-sm font-bold">
              <div className="p-4 sm:p-5" />
              <div className="flex items-center gap-2 p-4 sm:p-5"><Image src="/brand/ashwa-mark.png" alt="" width={22} height={22} className="size-5" />Ashwa</div>
              <div className="p-4 sm:p-5">Online Store</div>
            </div>
            {COMPARE.map(([k, a, b]) => (
              <div key={k} className="grid grid-cols-[1.1fr_1fr_1fr] border-b border-border text-[13px] last:border-0 sm:text-sm">
                <div className="p-4 font-semibold sm:p-5">{k}</div>
                <div className="p-4 text-foreground/80 sm:p-5">{a}</div>
                <div className="p-4 text-muted sm:p-5">{b}</div>
              </div>
            ))}
          </div>
          <p className="mt-4 text-center text-sm text-muted">
            Not sure which one? <Link href="/contact" className="font-semibold text-accent hover:underline">Ask us</Link> — we set up both.
          </p>
        </Reveal>
      </section>

      {/* Feature screenshots — products, news, seller, mobile */}
      <section className="relative isolate overflow-hidden py-16 md:py-24">
        <div className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-foreground/[.03] via-transparent to-transparent" />
        <div className="container-x">
          <div className="mx-auto max-w-2xl text-center">
            <p className="text-[11px] font-bold tracking-[4px] text-accent">INSIDE ASHWA</p>
            <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight sm:text-5xl">Storefront, catalogue &amp; seller desk</h2>
            <p className="mt-4 text-muted">Recent product, news and seller surfaces — the same premium UI you get on your own PHP hosting.</p>
          </div>

          <div className="mt-14 grid items-center gap-10 lg:grid-cols-[1.15fr_0.85fr]">
            <Reveal>
              <LaptopFrame src="/brand/ashwa-shots/features/feature-news-storefront-v2.webp" alt="Ashwa storefront news journal" />
              <p className="mt-5 font-display text-xl font-bold">News on the storefront</p>
              <p className="mt-1.5 text-sm text-muted">Editorial cards for stories, tips and offers — shoppers stay on your brand.</p>
            </Reveal>
            <Reveal delay={0.08}>
              <div className="overflow-hidden rounded-[1.75rem] border border-border bg-card shadow-[0_40px_100px_-50px_rgba(15,23,42,.45)]">
                <div className="relative aspect-[16/11]">
                  <Image src="/brand/ashwa-shots/features/feature-seller-dash.webp" alt="Ashwa seller dashboard" fill sizes="(min-width:1024px) 480px, 94vw" className="object-cover object-top" />
                </div>
              </div>
              <p className="mt-5 font-display text-xl font-bold">Seller dashboard</p>
              <p className="mt-1.5 text-sm text-muted">Orders, quick actions, revenue pulse — run the shop from one desk.</p>
            </Reveal>
          </div>

          <div className="mt-16 grid gap-8 lg:grid-cols-2">
            <Reveal>
              <div className="overflow-hidden rounded-[1.75rem] border border-border bg-card shadow-[0_40px_100px_-50px_rgba(15,23,42,.45)]">
                <div className="relative aspect-[16/11]">
                  <Image src="/brand/ashwa-shots/features/feature-products-excel-v2.webp" alt="Ashwa products Excel import export" fill sizes="(min-width:1024px) 560px, 94vw" className="object-cover object-top" />
                </div>
              </div>
              <p className="mt-5 font-display text-xl font-bold">Products · Excel import</p>
              <p className="mt-1.5 text-sm text-muted">Export the catalog, then choose an .xlsx and Upload &amp; import — match by ID or SKU.</p>
            </Reveal>
            <Reveal delay={0.08}>
              <div className="overflow-hidden rounded-[1.75rem] border border-border bg-card shadow-[0_40px_100px_-50px_rgba(15,23,42,.45)]">
                <div className="relative aspect-[16/11]">
                  <Image src="/brand/ashwa-shots/features/feature-seller-reviews.webp" alt="Ashwa buyer reviews moderation" fill sizes="(min-width:1024px) 560px, 94vw" className="object-cover object-top" />
                </div>
              </div>
              <p className="mt-5 font-display text-xl font-bold">Buyer reviews</p>
              <p className="mt-1.5 text-sm text-muted">Approve, hide or delete with product thumbs and verified badges.</p>
            </Reveal>
          </div>

          <div className="mt-20">
            <div className="mx-auto max-w-xl text-center">
              <p className="text-[11px] font-bold tracking-[4px] text-accent">ON YOUR PHONE</p>
              <h3 className="mt-3 font-display text-2xl font-extrabold tracking-tight sm:text-4xl">Catalogue, news &amp; reviews in your pocket</h3>
            </div>
            <div className="mt-12 grid items-end gap-10 sm:grid-cols-3 sm:gap-6">
              {[
                ["/brand/ashwa-shots/features/feature-products-mobile.webp", "Products", "Live, draft and Excel from mobile."],
                ["/brand/ashwa-shots/features/feature-news-mobile.webp", "News cards", "Storefront journal that reads premium."],
                ["/brand/ashwa-shots/features/feature-seller-mobile.webp", "Reviews", "Moderate buyer feedback on the go."],
              ].map(([src, t, d], i) => (
                <Reveal key={t} delay={i * 0.07}>
                  <PhoneFrame src={src} alt={t} className={`mx-auto w-[220px] sm:w-[min(100%,260px)] ${i === 1 ? "sm:-translate-y-10" : ""}`} />
                  <p className="mt-6 text-center font-display text-lg font-bold">{t}</p>
                  <p className="mt-1 text-center text-sm text-muted">{d}</p>
                </Reveal>
              ))}
            </div>
          </div>
        </div>
      </section>

      <section className="container-x py-16 md:py-24">
        <div className="grid items-center gap-12 lg:grid-cols-[1.05fr_0.95fr]">
          <div>
            <p className="text-[11px] font-bold tracking-[4px] text-accent">HOW IT WORKS</p>
            <h2 className="mt-3 font-display text-3xl font-extrabold tracking-tight sm:text-5xl">From zip to live store in minutes</h2>
            <ol className="mt-10 space-y-6">
              {[
                { icon: ArrowDownToLine, t: "Download ashwa.zip", d: "Unzips to an ashwa/ folder — drop it in htdocs or your hosting root." },
                { icon: Server, t: "Run the installer", d: "Open /ashwa/install. It finds your MySQL automatically on XAMPP, MAMP and most servers — or enter your hosting details. Name the store and create your seller login." },
                { icon: RefreshCw, t: "Update from Seller → Tools", d: "When a release ships, Tools shows a red dot. One click updates the code — never your photos or settings." },
              ].map((s) => (
                <li key={s.t} className="flex gap-4">
                  <span className="grid size-12 shrink-0 place-items-center rounded-2xl border border-border bg-card text-accent"><s.icon className="size-5" /></span>
                  <div>
                    <p className="text-lg font-semibold">{s.t}</p>
                    <p className="mt-1 text-sm leading-relaxed text-muted">{s.d}</p>
                  </div>
                </li>
              ))}
            </ol>
          </div>
          <Reveal>
            <div className="relative overflow-hidden rounded-[2rem] border border-border bg-gradient-to-br from-[#1d4ed8] to-[#0b1f4a] p-10 text-white shadow-[0_40px_100px_-50px_rgba(29,78,216,.7)] sm:p-12">
              <Image src="/brand/ashwa-mark-white.png" alt="" width={80} height={80} className="size-16 sm:size-20 opacity-95" />
              <p className="mt-8 font-display text-2xl font-extrabold tracking-tight sm:text-4xl">Built to feel like the Vishnu seller desk — on hardware you own.</p>
              <ul className="mt-8 space-y-3 text-[15px] text-white/85">
                {["PHP 8.1+ & MySQL / MariaDB", "Default .htaccess for localhost/ashwa", "Backups + rollback on failed updates", "Works next to your existing XAMPP apps"].map((x) => (
                  <li key={x} className="flex items-center gap-2.5"><Check className="size-4 shrink-0 text-emerald-300" />{x}</li>
                ))}
              </ul>
              <Link href="/online-store" className="mt-10 inline-flex items-center gap-2 text-sm font-semibold text-white/90 hover:text-white">
                Prefer hosted? See Online Store <ArrowRight className="size-4" />
              </Link>
            </div>
          </Reveal>
        </div>
      </section>

      <AshwaDownload />

      <section className="container-x py-20 md:py-28">
        <div className="mx-auto max-w-2xl text-center">
          <Shield className="mx-auto size-7 text-accent" />
          <h2 className="mt-5 font-display text-3xl font-extrabold tracking-tight sm:text-5xl">Safe by design</h2>
          <p className="mt-4 text-lg text-muted">
            Updates never touch <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-[0.9em]">uploads/</code>,{" "}
            <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-[0.9em]">config/</code>, or{" "}
            <code className="rounded bg-foreground/5 px-1.5 py-0.5 text-[0.9em]">.env</code>. A failed migration restores the previous code automatically.
          </p>
          <div className="mt-10 flex flex-wrap justify-center gap-3">
            <a href={downloadHref} className="inline-flex items-center gap-2 rounded-full bg-foreground px-7 py-4 text-sm font-bold text-background">
              <Sparkles className="size-4" /> Get Ashwa
            </a>
            <Link href="/contact" className="inline-flex items-center gap-2 rounded-full border border-border px-7 py-4 text-sm font-semibold">Talk to us</Link>
          </div>
        </div>
      </section>
    </>
  );
}
