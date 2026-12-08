/** Client-safe media helpers for catalog UI (no server-only / DB). */

/** Public image proxy URL for a catalog object key. */
export const imgUrl = (key: string | null | undefined) =>
  (key ? `/api/catalog/img?k=${encodeURIComponent(key)}` : null);
