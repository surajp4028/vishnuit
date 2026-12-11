export const DEFAULT_MARQUEE = [
  "Free delivery on orders above ₹999",
  "Cash on delivery available",
  "Easy exchanges within 7 days",
  "Quality checked before packing",
  "Secure UPI and card payments",
  "New styles added every week",
];

export function OfferMarquee({ items }: { items: string[] }) {
  const lines = items.length ? items : DEFAULT_MARQUEE;
  const loop = [...lines, ...lines];
  return (
    <div className="overflow-hidden border-y border-border bg-background py-3.5" aria-label="Store offers">
      <style>{`@keyframes vnMarquee{from{transform:translateX(0)}to{transform:translateX(-50%)}}@media (prefers-reduced-motion:reduce){.vn-marquee-track{animation:none!important}}`}</style>
      <div className="vn-marquee-track flex w-max gap-10 hover:[animation-play-state:paused]" style={{ animation: "vnMarquee 28s linear infinite" }}>
        {loop.map((line, i) => (
          <span key={i} className="inline-flex items-center gap-2 whitespace-nowrap text-[11px] font-bold tracking-[0.14em] uppercase">
            <span className="size-[5px] rounded-full bg-current opacity-45" />
            {line}
          </span>
        ))}
      </div>
    </div>
  );
}
