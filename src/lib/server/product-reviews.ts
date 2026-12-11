import { exec, query, queryOne } from "@/lib/server/db";
import type { StoreReviewSettings } from "@/lib/server/catalog";
import { imgUrl } from "@/lib/catalog-media";
import { isCatalogKey } from "@/lib/server/s3";

/** Local copy — avoid importing catalog helpers (Turbopack TDZ / cycle with route handlers). */
function emptyReviewSettings(): StoreReviewSettings {
  return {
    enabled: true,
    who: "verified",
    autoApprove: false,
    autoApproveHighOnly: false,
    verifiedBadge: true,
  };
}
function hydrateReviewSettings(raw: unknown): StoreReviewSettings {
  const d = emptyReviewSettings();
  const x = (raw && typeof raw === "object" ? raw : {}) as Partial<StoreReviewSettings>;
  const who = x.who === "anyone" || x.who === "customers" || x.who === "verified" ? x.who : d.who;
  return {
    enabled: x.enabled !== false,
    who,
    autoApprove: Boolean(x.autoApprove),
    autoApproveHighOnly: Boolean(x.autoApproveHighOnly),
    verifiedBadge: x.verifiedBadge !== false,
  };
}

export type ReviewStatus = "pending" | "approved" | "hidden";

export type ProductReview = {
  id: number;
  product_id: number;
  customer_id: number | null;
  guest_name: string | null;
  guest_email: string | null;
  order_id: number | null;
  rating: number;
  title: string | null;
  body: string;
  status: ReviewStatus;
  verified: boolean;
  created_at: string;
  customer_name?: string;
  product_name?: string;
  product_slug?: string;
  media: { type: "image" | "video"; url: string; key: string }[];
};

export type ReviewMedia = { type: "image" | "video"; key: string };

let reviewMediaReady = false;

export async function ensureReviewMediaColumn() {
  if (reviewMediaReady) return;
  const cols = await query<{ Field: string }>("SHOW COLUMNS FROM store_product_reviews");
  if (!cols.some((c) => c.Field === "media")) {
    await exec("ALTER TABLE store_product_reviews ADD COLUMN media TEXT NULL");
  }
  reviewMediaReady = true;
}

let reviewRepeatReady = false;

export async function ensureReviewRepeatIndex() {
  if (reviewRepeatReady) return;
  const idx = await query<{ Non_unique: number }>("SHOW INDEX FROM store_product_reviews WHERE Key_name='uniq_buyer_product'");
  if (idx.length && Number(idx[0].Non_unique) === 0) {
    await exec("ALTER TABLE store_product_reviews DROP INDEX uniq_buyer_product, ADD INDEX buyer_product (store_id, product_id, customer_id)");
  }
  reviewRepeatReady = true;
}

function reviewMediaPublic(raw: unknown): ProductReview["media"] {
  const parsed = typeof raw === "string" ? (() => { try { return JSON.parse(raw) as unknown; } catch { return []; } })() : raw;
  if (!Array.isArray(parsed)) return [];
  return parsed.flatMap((item) => {
    const key = typeof item === "string" ? item : String((item as { key?: string })?.key ?? "");
    if (!key) return [];
    const type = (item as { type?: string })?.type === "video" || /\.(mp4|webm|mov)$/i.test(key) ? "video" as const : "image" as const;
    const url = imgUrl(key);
    return url ? [{ type, url, key }] : [];
  }).slice(0, 5);
}

export async function cleanReviewMedia(storeId: number, storeCode: string, raw: unknown): Promise<ReviewMedia[]> {
  const items = Array.isArray(raw) ? raw : [];
  const out: ReviewMedia[] = [];
  let images = 0;
  let videos = 0;
  for (const item of items) {
    const key = typeof item === "string" ? item : String((item as { key?: string; path?: string })?.key ?? (item as { path?: string })?.path ?? "");
    if (!isCatalogKey(key, storeCode, "review")) continue;
    const owned = await queryOne<{ s3_key: string }>(
      "SELECT s3_key FROM store_media WHERE store_id=? AND s3_key=? AND kind='review' LIMIT 1",
      [storeId, key],
    );
    if (!owned) continue;
    const video = /\.(mp4|webm|mov)$/i.test(key);
    if (video) {
      if (videos >= 1) continue;
      videos += 1;
      out.push({ type: "video", key });
    } else {
      if (images >= 4) continue;
      images += 1;
      out.push({ type: "image", key });
    }
    if (out.length >= 5) break;
  }
  return out;
}

export type ReviewCan =
  | { ok: true; needsGuest?: boolean }
  | { ok: false; why: string; already?: boolean; code?: "disabled" | "login" | "verified" | "already" };

const parse = <T,>(v: unknown, d: T): T => {
  if (v == null) return d;
  if (typeof v === "string") { try { return JSON.parse(v) as T; } catch { return d; } }
  return v as T;
};

function row(r: Record<string, unknown>): ProductReview {
  const guestName = r.guest_name == null ? null : String(r.guest_name);
  const customerName = r.customer_name == null ? undefined : String(r.customer_name);
  return {
    id: Number(r.id),
    product_id: Number(r.product_id),
    customer_id: r.customer_id == null ? null : Number(r.customer_id),
    guest_name: guestName,
    guest_email: r.guest_email == null ? null : String(r.guest_email),
    order_id: r.order_id == null ? null : Number(r.order_id),
    rating: Number(r.rating),
    title: r.title == null ? null : String(r.title),
    body: String(r.body ?? ""),
    status: (String(r.status) as ReviewStatus) || "pending",
    verified: Boolean(Number(r.verified ?? 0) || r.order_id),
    media: reviewMediaPublic(r.media),
    created_at: String(r.created_at),
    customer_name: customerName || guestName || undefined,
    product_name: r.product_name == null ? undefined : String(r.product_name),
    product_slug: r.product_slug == null ? undefined : String(r.product_slug),
  };
}

export function reviewSettingsFromStorefront(storefront: { reviews?: unknown } | null | undefined): StoreReviewSettings {
  return hydrateReviewSettings(storefront?.reviews ?? emptyReviewSettings());
}

function decideStatus(cfg: StoreReviewSettings, rating: number): ReviewStatus {
  if (!cfg.autoApprove) return "pending";
  if (cfg.autoApproveHighOnly && rating < 4) return "pending";
  return "approved";
}

/** Public approved reviews for a product + aggregate. */
export async function listApprovedReviews(storeId: number, productId: number, limit = 40) {
  await ensureReviewMediaColumn();
  const lim = Math.max(1, Math.min(100, Math.floor(limit) || 40));
  const rows = await query<Record<string, unknown>>(
    `SELECT r.*, u.name customer_name FROM store_product_reviews r
     LEFT JOIN users u ON u.id=r.customer_id
     WHERE r.store_id=? AND r.product_id=? AND r.status='approved'
     ORDER BY r.id DESC LIMIT ${lim}`,
    [storeId, productId],
  );
  const agg = await queryOne<{ avg: number | null; n: number }>(
    "SELECT AVG(rating) avg, COUNT(*) n FROM store_product_reviews WHERE store_id=? AND product_id=? AND status='approved'",
    [storeId, productId],
  );
  return {
    reviews: rows.map(row),
    avg: agg?.avg != null ? Math.round(Number(agg.avg) * 10) / 10 : 0,
    count: Number(agg?.n ?? 0),
  };
}

/** Seller moderation list (optional status + rating filters). */
export async function listStoreReviews(storeId: number, opts?: { status?: string; rating?: number }) {
  await ensureReviewMediaColumn();
  const st = opts?.status && ["pending", "approved", "hidden"].includes(opts.status) ? opts.status : null;
  const rating = opts?.rating && opts.rating >= 1 && opts.rating <= 5 ? Math.round(opts.rating) : null;
  const where = ["r.store_id=?"];
  const params: unknown[] = [storeId];
  if (st) { where.push("r.status=?"); params.push(st); }
  if (rating) { where.push("r.rating=?"); params.push(rating); }
  const rows = await query<Record<string, unknown>>(
    `SELECT r.*, u.name customer_name, p.name product_name, p.slug product_slug
     FROM store_product_reviews r
     LEFT JOIN users u ON u.id=r.customer_id
     LEFT JOIN store_products p ON p.id=r.product_id
     WHERE ${where.join(" AND ")}
     ORDER BY FIELD(r.status,'pending','approved','hidden'), r.id DESC LIMIT 200`,
    params,
  );
  return rows.map(row);
}

export async function countPendingReviews(storeId: number) {
  const r = await queryOne<{ n: number }>(
    "SELECT COUNT(*) n FROM store_product_reviews WHERE store_id=? AND status='pending'",
    [storeId],
  );
  return Number(r?.n ?? 0);
}

async function findDeliveredOrder(
  storeId: number,
  productId: number,
  customerId: number | null,
  email?: string | null,
): Promise<number | null> {
  const orders = customerId
    ? await query<{ id: number; items: unknown }>(
        "SELECT id, items FROM store_orders WHERE store_id=? AND customer_id=? AND status IN ('delivered','returned') ORDER BY id DESC LIMIT 40",
        [storeId, customerId],
      )
    : email
      ? await query<{ id: number; items: unknown }>(
          "SELECT id, items FROM store_orders WHERE store_id=? AND LOWER(email)=? AND status IN ('delivered','returned') ORDER BY id DESC LIMIT 40",
          [storeId, email.toLowerCase()],
        )
      : [];
  for (const o of orders) {
    const items = parse<{ id?: number }[]>(o.items, []);
    if (items.some((i) => Number(i.id) === productId)) return Number(o.id);
  }
  return null;
}

/**
 * Eligibility for the PDP / API, driven by store review settings.
 */
export async function canReviewProduct(opts: {
  storeId: number;
  productId: number;
  cfg: StoreReviewSettings;
  customerId?: number | null;
  guestEmail?: string | null;
}): Promise<ReviewCan> {
  const { storeId, productId, cfg } = opts;
  if (!cfg.enabled) return { ok: false, why: "Reviews are turned off for this store.", code: "disabled" };

  const customerId = opts.customerId ?? null;
  const guestEmail = (opts.guestEmail ?? "").trim().toLowerCase() || null;

  await ensureReviewRepeatIndex();
  const limit = 3;
  if (customerId) {
    const existing = await queryOne<{ n: number }>(
      "SELECT COUNT(*) n FROM store_product_reviews WHERE store_id=? AND product_id=? AND customer_id=?",
      [storeId, productId, customerId],
    );
    if (Number(existing?.n ?? 0) >= limit) {
      return { ok: false, why: "You can leave up to 3 reviews for this product.", already: true, code: "already" };
    }
  } else if (guestEmail) {
    const existing = await queryOne<{ n: number }>(
      "SELECT COUNT(*) n FROM store_product_reviews WHERE store_id=? AND product_id=? AND LOWER(guest_email)=?",
      [storeId, productId, guestEmail],
    );
    if (Number(existing?.n ?? 0) >= limit) {
      return { ok: false, why: "You can leave up to 3 reviews for this product.", already: true, code: "already" };
    }
  }

  if (cfg.who === "anyone") {
    if (customerId) return { ok: true };
    return { ok: true, needsGuest: true };
  }

  if (cfg.who === "customers") {
    if (!customerId) return { ok: false, why: "Log in to leave a review.", code: "login" };
    return { ok: true };
  }

  // verified buyers only
  if (!customerId) return { ok: false, why: "Log in to leave a review.", code: "login" };
  const orderId = await findDeliveredOrder(storeId, productId, customerId);
  if (!orderId) {
    return { ok: false, why: "Only verified buyers can review.", code: "verified" };
  }
  return { ok: true };
}

export async function createReview(opts: {
  storeId: number;
  productId: number;
  cfg: StoreReviewSettings;
  customerId?: number | null;
  guestName?: string | null;
  guestEmail?: string | null;
  rating: number;
  title?: string;
  body: string;
  media?: unknown;
  storeCode?: string;
}) {
  const cfg = opts.cfg;
  if (!cfg.enabled) throw new Error("Reviews are turned off for this store.");

  const rating = Math.min(5, Math.max(1, Math.round(opts.rating)));
  const title = (opts.title ?? "").trim().slice(0, 120) || null;
  const body = opts.body.trim().slice(0, 2000);
  if (body.length < 8) throw new Error("Write a few more words about the product.");

  const customerId = opts.customerId ?? null;
  let guestName = (opts.guestName ?? "").trim().slice(0, 80) || null;
  let guestEmail = (opts.guestEmail ?? "").trim().toLowerCase().slice(0, 190) || null;

  if (cfg.who === "anyone" && !customerId) {
    if (!guestName || guestName.length < 2) throw new Error("Enter your name.");
    if (!guestEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(guestEmail)) throw new Error("Enter a valid email.");
  } else {
    guestName = null;
    guestEmail = null;
  }

  if (cfg.who === "customers" || cfg.who === "verified") {
    if (!customerId) throw new Error("Please log in.");
  }

  const gate = await canReviewProduct({
    storeId: opts.storeId,
    productId: opts.productId,
    cfg,
    customerId,
    guestEmail,
  });
  if (!gate.ok) throw new Error(gate.why);

  let orderId: number | null = null;
  let verified = 0;
  if (cfg.who === "verified" || customerId || guestEmail) {
    orderId = await findDeliveredOrder(opts.storeId, opts.productId, customerId, guestEmail);
    if (cfg.who === "verified") {
      if (!orderId) throw new Error("Only verified buyers can review.");
      verified = 1;
    } else if (orderId) {
      verified = 1;
    }
  }

  const status = decideStatus(cfg, rating);
  await ensureReviewMediaColumn();
  const media = await cleanReviewMedia(opts.storeId, opts.storeCode ?? "", opts.media);
  await exec(
    `INSERT INTO store_product_reviews
      (store_id, product_id, customer_id, guest_name, guest_email, order_id, rating, title, body, media, status, verified)
     VALUES (?,?,?,?,?,?,?,?,?,?,?,?)`,
    [opts.storeId, opts.productId, customerId, guestName, guestEmail, orderId, rating, title, body, JSON.stringify(media), status, verified],
  );
  return { status, verified: Boolean(verified) };
}

export async function setReviewStatus(storeId: number, id: number, status: ReviewStatus) {
  const r = await exec("UPDATE store_product_reviews SET status=? WHERE id=? AND store_id=?", [status, id, storeId]);
  return (r as { affectedRows?: number }).affectedRows !== 0;
}

export async function deleteReview(storeId: number, id: number) {
  const r = await exec("DELETE FROM store_product_reviews WHERE id=? AND store_id=?", [id, storeId]);
  return (r as { affectedRows?: number }).affectedRows !== 0;
}
