"use client";
import { useState } from "react";
import { useRouter } from "next/navigation";
import { ImagePlus, Trash2, UploadCloud } from "lucide-react";
import { adminDate } from "@/components/admin/fmt";
import type { CatalogRelease } from "@/lib/server/ashwa-catalog";

const inputCls = "w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-accent focus:ring-4 focus:ring-accent/15";

export function AshwaCatalogManager({ rows, s3 }: { rows: CatalogRelease[]; s3: boolean }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [ok, setOk] = useState("");

  async function publish(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError("");
    setOk("");
    const body = new FormData(event.currentTarget);
    const res = await fetch("/api/admin/ashwa-catalog", { method: "POST", body });
    const data = await res.json().catch(() => ({}));
    setBusy(false);
    if (!res.ok) {
      setError(data.error || "Upload failed");
      return;
    }
    setOk("Published. Stores will see this cover and zip from the theme directory.");
    (event.target as HTMLFormElement).reset();
    router.refresh();
  }

  async function remove(id: number) {
    if (!confirm("Delete this catalog release?")) return;
    setError("");
    const res = await fetch(`/api/admin/ashwa-catalog?id=${id}`, { method: "DELETE" });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      setError(data.error || "Could not delete");
      return;
    }
    router.refresh();
  }

  return (
    <div className="mx-auto max-w-5xl space-y-8">
      <div>
        <p className="text-xs font-semibold tracking-[0.18em] text-muted uppercase">Ashwa</p>
        <h1 className="mt-1 text-3xl font-semibold tracking-tight">Theme & plugin catalog</h1>
        <p className="mt-2 max-w-2xl text-sm text-muted">
          Upload a theme or plugin zip and its cover. Stores read the latest version from the catalog, show this cover, and offer the zip as an install or update.
          {s3 ? " Files are stored privately and served through the site." : " S3 is not configured, so files stay on this machine."}
        </p>
      </div>

      <form onSubmit={publish} className="grid gap-4 rounded-3xl border border-border bg-card p-5 sm:grid-cols-2">
        <label className="block text-sm">
          <span className="mb-1.5 block font-medium">Kind</span>
          <select name="kind" className={inputCls} defaultValue="theme">
            <option value="theme">Theme</option>
            <option value="plugin">Plugin</option>
          </select>
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 block font-medium">Slug</span>
          <input name="slug" required placeholder="my-theme" className={inputCls} />
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 block font-medium">Name</span>
          <input name="name" required placeholder="Roar" className={inputCls} />
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 block font-medium">Version</span>
          <input name="version" required placeholder="1.0.1" className={inputCls} />
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 block font-medium">Author</span>
          <input name="author" defaultValue="Ashwa" className={inputCls} />
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 block font-medium">Category</span>
          <input name="category" placeholder="fashion" className={inputCls} />
        </label>
        <label className="block text-sm sm:col-span-2">
          <span className="mb-1.5 block font-medium">Description</span>
          <input name="description" className={inputCls} />
        </label>
        <label className="block text-sm sm:col-span-2">
          <span className="mb-1.5 block font-medium">Changelog</span>
          <textarea name="changelog" rows={3} className={inputCls} />
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 flex items-center gap-1.5 font-medium"><UploadCloud className="size-4" /> Zip</span>
          <input name="zip" type="file" accept=".zip,application/zip" required className={inputCls} />
        </label>
        <label className="block text-sm">
          <span className="mb-1.5 flex items-center gap-1.5 font-medium"><ImagePlus className="size-4" /> Cover image</span>
          <input name="cover" type="file" accept="image/png,image/jpeg,image/webp" required className={inputCls} />
        </label>
        <label className="flex items-center gap-2 text-sm sm:col-span-2">
          <input name="replace" value="1" type="checkbox" />
          Replace this same version if it is already published. Bump the version when stores should see an update.
        </label>
        {error ? <p className="text-sm text-red-600 sm:col-span-2">{error}</p> : null}
        {ok ? <p className="text-sm text-emerald-700 sm:col-span-2">{ok}</p> : null}
        <div className="sm:col-span-2">
          <button type="submit" disabled={busy} className="rounded-full bg-foreground px-5 py-2.5 text-sm font-semibold text-background disabled:opacity-50">
            {busy ? "Publishing…" : "Publish release"}
          </button>
        </div>
      </form>

      <div className="overflow-hidden rounded-3xl border border-border">
        <table className="w-full text-left text-sm">
          <thead className="bg-foreground/5 text-xs tracking-wide text-muted uppercase">
            <tr>
              <th className="px-4 py-3">Cover</th>
              <th className="px-4 py-3">Package</th>
              <th className="px-4 py-3">Version</th>
              <th className="px-4 py-3">Published</th>
              <th className="px-4 py-3" />
            </tr>
          </thead>
          <tbody>
            {rows.length === 0 ? (
              <tr><td colSpan={5} className="px-4 py-8 text-muted">No catalog releases yet.</td></tr>
            ) : rows.map((row) => (
              <tr key={row.id} className="border-t border-border">
                <td className="px-4 py-3">
                  <img src={`/api/ashwa/catalog/${row.kind === "theme" ? "themes" : "plugins"}/${row.slug}/cover?v=${encodeURIComponent(row.created_at)}`} alt="" className="h-16 w-24 rounded-xl object-cover" />
                </td>
                <td className="px-4 py-3">
                  <div className="font-medium">{row.name}</div>
                  <div className="text-xs text-muted">{row.kind} · {row.slug}</div>
                </td>
                <td className="px-4 py-3">{row.version}</td>
                <td className="px-4 py-3 text-muted">{adminDate(row.created_at)}</td>
                <td className="px-4 py-3 text-right">
                  <button type="button" onClick={() => remove(row.id)} className="inline-flex items-center gap-1 text-red-600">
                    <Trash2 className="size-3.5" /> Delete
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
