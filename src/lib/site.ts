/** Public base URL for the Vishnu IT site (canonicals, OG, emails). Prefer NEXT_PUBLIC_SITE_URL —
 *  never VERCEL_PROJECT_PRODUCTION_URL first, because that system env can be a seller custom domain
 *  aliased to the same Vercel project (e.g. thewealthco.in). */
export function siteUrl() {
  const configured = process.env.NEXT_PUBLIC_SITE_URL?.replace(/\/$/, "");
  if (configured) return configured;
  const v = process.env.VERCEL_PROJECT_PRODUCTION_URL;
  if (v) return `https://${v.replace(/^https?:\/\//, "")}`;
  return "http://localhost:3000";
}
