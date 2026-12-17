import "server-only";
import { createPrivateKey, createPublicKey, sign, type KeyObject } from "node:crypto";

/*
 * Ed25519 signatures for Ashwa packages. Ashwa refuses any catalog install or core update whose
 * metadata is not signed by the key matching ASHWA_PACKAGE_PUBLIC_KEY (includes/bootstrap.php).
 *
 * ASHWA_PACKAGE_SIGNING_KEY = base64 of the 32-byte Ed25519 seed. Keep it only in server env.
 * Signed message (must match ashwa_package_verified() in includes/updater.php):
 *   ashwa-v1\n{kind}\n{slug}\n{version}\n{sha256}\n{size}
 */

export type PackageKind = "theme" | "plugin" | "release";

const PKCS8_ED25519_PREFIX = Buffer.from("302e020100300506032b657004220420", "hex");

let cached: KeyObject | null | undefined;

function signingKey(): KeyObject | null {
  if (cached !== undefined) return cached;
  const raw = process.env.ASHWA_PACKAGE_SIGNING_KEY?.trim();
  const seed = raw ? Buffer.from(raw, "base64") : null;
  if (!seed || seed.length !== 32) {
    if (raw) console.error("ASHWA_PACKAGE_SIGNING_KEY must be base64 of a 32-byte Ed25519 seed; packages stay unsigned.");
    cached = null;
    return cached;
  }
  cached = createPrivateKey({ key: Buffer.concat([PKCS8_ED25519_PREFIX, seed]), format: "der", type: "pkcs8" });
  return cached;
}

/** Base64 of the raw 32-byte public key, for ASHWA_PACKAGE_PUBLIC_KEY. Null when no signing key is set. */
export function packagePublicKey(): string | null {
  const key = signingKey();
  if (!key) return null;
  const spki = createPublicKey(key).export({ format: "der", type: "spki" });
  return Buffer.from(spki).subarray(-32).toString("base64");
}

/** Detached signature (base64), or undefined when the server has no signing key. */
export function signPackage(kind: PackageKind, slug: string, version: string, sha256: string, size: number): string | undefined {
  const key = signingKey();
  if (!key) return undefined;
  const message = ["ashwa-v1", kind, slug, version, sha256, String(Math.trunc(Number(size)))].join("\n");
  return sign(null, Buffer.from(message, "utf8"), key).toString("base64");
}
