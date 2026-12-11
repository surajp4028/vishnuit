/** Client-safe media helpers for catalog UI (no server-only / DB). */

/** Public image proxy URL for a catalog object key. */
export const imgUrl = (key: string | null | undefined) =>
  (key ? `/api/catalog/img?k=${encodeURIComponent(key)}` : null);

/** Banner address: uploaded key, or a pasted http(s) link. */
export function bannerSrc(key: string | null | undefined) {
  if (!key) return null;
  if (/^https?:\/\//i.test(key)) return key;
  return imgUrl(key);
}

export function bannerIsVideo(key: string, media?: string) {
  const hay = String(key || "").toLowerCase();
  if (/\.(mp4|webm|mov|m4v|ogv)(\?|#|$)/.test(hay)) return true;
  if (/youtube\.com|youtu\.be|youtube-nocookie\.com|vimeo\.com/.test(hay)) return true;
  if (hay.includes("/video/")) return true;
  return media === "video";
}

export function bannerEmbedSrc(url: string): string | null {
  const yt = url.match(/(?:youtube\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{6,})/);
  if (yt) {
    const id = yt[1];
    return `https://www.youtube-nocookie.com/embed/${id}?autoplay=1&mute=1&loop=1&playlist=${id}&controls=0&playsinline=1&rel=0&modestbranding=1`;
  }
  const vm = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
  if (vm) return `https://player.vimeo.com/video/${vm[1]}?autoplay=1&muted=1&loop=1&background=1`;
  return null;
}

export function bannerKeyOk(key: string, own: (k: string) => boolean) {
  if (!key || key.length > 800) return false;
  if (/^https?:\/\//i.test(key)) {
    try {
      const u = new URL(key);
      return (u.protocol === "http:" || u.protocol === "https:") && Boolean(u.hostname);
    } catch {
      return false;
    }
  }
  return own(key);
}
