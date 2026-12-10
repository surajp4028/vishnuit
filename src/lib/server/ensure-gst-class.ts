import "server-only";
import { exec } from "./db";

let ensured = false;

/** One-shot: products.gst_class for tax-class assignment. Safe to call often. */
export async function ensureGstClassColumn(): Promise<void> {
  if (ensured) return;
  try {
    await exec("ALTER TABLE store_products ADD COLUMN gst_class VARCHAR(40) NULL AFTER gst_rate");
  } catch {
    // Column already exists (or older schema) — ignore.
  }
  ensured = true;
}
