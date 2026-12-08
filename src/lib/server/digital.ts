import "server-only";
import { createHmac, timingSafeEqual } from "node:crypto";
import { isCatalogKey, signedUrl } from "./s3";

export type DigitalFile = { name: string; key: string; bytes?: number | null };

export const isDigitalType = (t: unknown) => t === "digital";

/** COD stays locked until the seller marks payment paid/verified. */
export function digitalPayUnlocked(payStatus: string | null | undefined) {
  const s = String(payStatus ?? "").toLowerCase();
  return s === "paid" || s === "verified";
}

export function normalizeDigitalFiles(raw: unknown, storeCode: string): DigitalFile[] {
  let arr: unknown = raw;
  if (typeof raw === "string") {
    const t = raw.trim();
    if (!t) return [];
    try { arr = JSON.parse(t); } catch {
      return t.split(/[|,]/).map((s) => s.trim()).filter(Boolean)
        .filter((k) => isCatalogKey(k, storeCode, "digital"))
        .map((key) => ({ name: key.split("/").pop() || "file", key, bytes: null })).slice(0, 20);
    }
  }
  if (!Array.isArray(arr)) return [];
  const out: DigitalFile[] = [];
  for (const f of arr.slice(0, 20)) {
    if (!f || typeof f !== "object") continue;
    const o = f as Record<string, unknown>;
    const key = String(o.key ?? o.path ?? "").trim();
    if (!isCatalogKey(key, storeCode, "digital")) continue;
    const name = String(o.name ?? key.split("/").pop() ?? "file").slice(0, 160);
    const bytes = o.bytes == null || o.bytes === "" ? null : Number(o.bytes);
    out.push({ name, key, bytes: Number.isFinite(bytes as number) ? (bytes as number) : null });
  }
  return out;
}

export function digitalFilesForProduct(prod: { product_type?: string; digital_files?: unknown }, storeCode: string): DigitalFile[] {
  if (!isDigitalType(prod.product_type)) return [];
  return normalizeDigitalFiles(prod.digital_files, storeCode);
}

const secret = () => process.env.AUTH_SECRET || process.env.NEXTAUTH_SECRET || "vishnuit-digital";

/** Signed download token: orderNo|productId|fileIndex|exp */
export function digitalDownloadToken(orderNo: string, productId: number, fileIndex: number, ttlSec = 604800) {
  const exp = Math.floor(Date.now() / 1000) + ttlSec;
  const payload = `${orderNo}|${productId}|${fileIndex}|${exp}`;
  const sig = createHmac("sha256", secret()).update(payload).digest("base64url");
  return `${Buffer.from(payload).toString("base64url")}.${sig}`;
}

export function parseDigitalToken(token: string): { orderNo: string; productId: number; fileIndex: number; exp: number } | null {
  const [body, sig] = token.split(".");
  if (!body || !sig) return null;
  let payload: string;
  try { payload = Buffer.from(body, "base64url").toString("utf8"); } catch { return null; }
  const expect = createHmac("sha256", secret()).update(payload).digest("base64url");
  try {
    if (expect.length !== sig.length || !timingSafeEqual(Buffer.from(expect), Buffer.from(sig))) return null;
  } catch { return null; }
  const [orderNo, pid, fi, expS] = payload.split("|");
  const productId = Number(pid), fileIndex = Number(fi), exp = Number(expS);
  if (!orderNo || !Number.isInteger(productId) || !Number.isInteger(fileIndex) || !Number.isFinite(exp)) return null;
  if (exp < Math.floor(Date.now() / 1000)) return null;
  return { orderNo, productId, fileIndex, exp };
}

export async function signedDigitalUrl(file: DigitalFile, storeCode: string, seconds = 300) {
  if (!isCatalogKey(file.key, storeCode, "digital")) return null;
  return signedUrl(file.key, seconds, file.name || "download", "attachment");
}
