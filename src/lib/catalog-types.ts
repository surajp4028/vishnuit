/** Shared catalog types safe for client + server (no DB / server-only). */

export type ProductType = "simple" | "variable" | "affiliate" | "digital";

export type DigitalFile = { name: string; key: string; bytes?: number | null };

export type Product = {
  id: number;
  store_id: number;
  category_id: number | null;
  name: string;
  slug: string;
  description: string | null;
  price: number;
  compare_price: number | null;
  sku: string | null;
  stock: number | null;
  images: string[];
  options: { name: string; values: string[]; swatches?: Record<string, string> }[];
  variants: { key: string; price: number | null; stock: number | null; sku?: string | null }[];
  status: "active" | "draft" | "archived";
  featured: boolean;
  created_at: string;
  gst_rate: number | null;
  /** Settings → GST class id; when set, rate comes from the class (+ price slab). */
  gst_class: string | null;
  hsn: string | null;
  low_stock: number | null;
  ship_box: { w: number | null; l: number | null; b: number | null; h: number | null } | null;
  related: number[];
  video: string | null;
  /** simple = single SKU; variable = options/variants; affiliate = external buy link; digital = S3 downloadables. */
  product_type: ProductType;
  affiliate_url: string | null;
  /** Optional size-chart image key. Overrides the store common chart when set. */
  size_chart: string | null;
  /** Downloadable files on S3 (kind=digital). Only for product_type=digital. */
  digital_files: DigitalFile[];
};
