import "server-only";
import { revalidatePath } from "next/cache";
import { exec, queryOne } from "@/lib/server/db";
import {
  effectivePlan,
  getCatalogConfig,
  hydrateFront,
  productLimit,
  type Store,
  type StoreFront,
} from "@/lib/server/catalog";
import { cleanAttributes } from "@/lib/server/attributes";
import { CATALOG_DIR, putObject, s3Configured } from "@/lib/server/s3";

export const DEMO_SEED_STEPS = ["categories", "media", "products", "storefront", "reviews"] as const;
export type DemoSeedStep = (typeof DEMO_SEED_STEPS)[number];

export type DemoSeedResult = {
  ok: boolean;
  step: DemoSeedStep;
  done: boolean;
  message: string;
  products_added?: number;
  products_updated?: number;
  categories?: number;
  attributes?: number;
  reviews?: number;
  banners?: number;
  error?: string;
};

type DemoMedia = {
  bannerA: string;
  bannerB: string;
  about: string;
  products: string[];
};

type Opt = { name: string; values: string[] };

const DEMO_ATTRS: Opt[] = [
  { name: "Size", values: ["XS", "S", "M", "L", "XL"] },
  { name: "Colour", values: ["Ivory", "Olive", "Charcoal", "Rose", "Navy"] },
  { name: "Blouse size", values: ["32", "34", "36", "38"] },
  { name: "Fabric", values: ["Silk", "Cotton", "Linen", "Tissue"] },
];

const PRODUCT_FILES = [
  "demo-kurta-1",
  "demo-saree-1",
  "demo-dupatta-1",
  "demo-set-1",
  "demo-kurta-2",
  "demo-saree-2",
  "demo-jacket-1",
  "demo-dress-1",
] as const;

const UNSPLASH: Record<string, string> = {
  "demo-banner-1": "photo-1610030469983-98e550d6193c",
  "demo-banner-2": "photo-1594938298603-c8148c4dae35",
  "demo-about": "photo-1558171813-4c088753af8f",
  "demo-kurta-1": "photo-1583391733956-3750e0ff4e8b",
  "demo-saree-1": "photo-1610030469983-98e550d6193c",
  "demo-dupatta-1": "photo-1594633312681-425c7b97ccd1",
  "demo-set-1": "photo-1515886657613-9f3515b0c78f",
  "demo-kurta-2": "photo-1620799140408-edc6dcb6d633",
  "demo-saree-2": "photo-1602810316693-366ad10f77a0",
  "demo-jacket-1": "photo-1594938298603-c8148c4dae35",
  "demo-dress-1": "photo-1566174053879-31528523f8ae",
};

function demoKey(code: string, kind: "product" | "banner", name: string) {
  return `${CATALOG_DIR}/${code}/${kind}/${name}.jpg`;
}

function parseJson<T>(v: unknown, fallback: T): T {
  if (v == null) return fallback;
  if (typeof v === "string") {
    try {
      return JSON.parse(v) as T;
    } catch {
      return fallback;
    }
  }
  return v as T;
}

function mkVariants(options: Opt[]): { key: string; price: null; stock: number }[] {
  if (!options.length) return [];
  if (options.length === 1) {
    const opt = options[0]!;
    return opt.values.map((s) => ({ key: `${opt.name}:${s}`, price: null, stock: 12 }));
  }
  const a = options[0]!;
  const b = options[1]!;
  const out: { key: string; price: null; stock: number }[] = [];
  for (const x of a.values) for (const y of b.values) out.push({ key: `${a.name}:${x} / ${b.name}:${y}`, price: null, stock: 8 });
  return out;
}

function placeholderJpeg(): Buffer {
  // Minimal valid JPEG (1×1) — replaced when Unsplash fetch works; keeps seed usable offline.
  const b64 =
    "/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAn/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAGfAP/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAQUCf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQMBAT8Bf//EABQRAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQIBAT8Bf//Z";
  return Buffer.from(b64, "base64");
}

async function fetchFashion(url: string): Promise<Buffer | null> {
  try {
    const res = await fetch(url, {
      headers: { "User-Agent": "VishnuitDemoSeed/1.0" },
      signal: AbortSignal.timeout(45_000),
    });
    if (!res.ok) return null;
    const buf = Buffer.from(await res.arrayBuffer());
    return buf.length > 5000 ? buf : null;
  } catch {
    return null;
  }
}

async function upsertMedia(storeId: number, key: string, kind: string, bytes: number) {
  const ex = await queryOne<{ id: number }>("SELECT id FROM store_media WHERE store_id=? AND s3_key=?", [storeId, key]);
  if (ex) {
    await exec("UPDATE store_media SET kind=?, bytes=?, width=?, height=? WHERE id=?", [kind, bytes, 900, 1200, ex.id]);
  } else {
    await exec("INSERT INTO store_media (store_id, s3_key, kind, bytes, width, height) VALUES (?,?,?,?,?,?)", [
      storeId, key, kind, bytes, 900, 1200,
    ]);
  }
}

async function seedCategories(store: Store): Promise<DemoSeedResult> {
  const cats: [string, string, number][] = [
    ["Ethnic wear", "ethnic-wear", 1],
    ["Sarees", "sarees", 2],
    ["Kurtas", "kurtas", 3],
    ["Ready-to-wear", "ready-to-wear", 4],
  ];
  const catIds: Record<string, number> = {};
  let n = 0;
  for (const [name, slug, sort] of cats) {
    const ex = await queryOne<{ id: number }>("SELECT id FROM store_categories WHERE store_id=? AND slug=?", [store.id, slug]);
    if (ex) {
      catIds[slug] = ex.id;
      await exec("UPDATE store_categories SET name=?, sort=? WHERE id=?", [name, sort, ex.id]);
    } else {
      const r = await exec("INSERT INTO store_categories (store_id, parent_id, name, slug, sort) VALUES (?,?,?,?,?)", [
        store.id, null, name, slug, sort,
      ]);
      catIds[slug] = Number(r.insertId);
      n++;
    }
  }

  const kids: [string, string, string, number][] = [
    ["Banarasi", "banarasi", "sarees", 1],
    ["Silk", "silk-sarees", "sarees", 2],
    ["Cotton kurtas", "cotton-kurtas", "kurtas", 1],
    ["Festive sets", "festive-sets", "ready-to-wear", 1],
  ];
  for (const [name, slug, parent, sort] of kids) {
    const ex = await queryOne<{ id: number }>("SELECT id FROM store_categories WHERE store_id=? AND slug=?", [store.id, slug]);
    if (ex) {
      await exec("UPDATE store_categories SET parent_id=?, name=?, sort=? WHERE id=?", [catIds[parent], name, sort, ex.id]);
      continue;
    }
    await exec("INSERT INTO store_categories (store_id, parent_id, name, slug, sort) VALUES (?,?,?,?,?)", [
      store.id, catIds[parent], name, slug, sort,
    ]);
    n++;
  }

  await exec("UPDATE stores SET attributes=? WHERE id=?", [JSON.stringify(cleanAttributes(DEMO_ATTRS)), store.id]);

  return {
    ok: true,
    step: "categories",
    done: false,
    categories: Math.max(n, cats.length + kids.length),
    attributes: DEMO_ATTRS.length,
    message: "Categories & attribute library ready.",
  };
}

async function seedMedia(store: Store, forceImages = false): Promise<DemoSeedResult> {
  if (!s3Configured()) {
    return { ok: false, step: "media", done: false, message: "", error: "Media storage isn’t configured — can’t import demo photos." };
  }

  const u = (id: string) => `https://images.unsplash.com/${id}?auto=format&fit=crop&w=900&h=1200&q=80`;

  async function putNamed(name: string, kind: "product" | "banner", photoId: string): Promise<string> {
    const key = demoKey(store.code, kind, name);
    if (!forceImages) {
      const existing = await queryOne<{ id: number; bytes: number | null }>(
        "SELECT id, bytes FROM store_media WHERE store_id=? AND s3_key=?",
        [store.id, key],
      );
      if (existing && Number(existing.bytes ?? 0) > 20_000) return key;
    }
    const bin = (await fetchFashion(u(photoId))) ?? placeholderJpeg();
    await putObject(key, bin, "image/jpeg");
    await upsertMedia(store.id, key, kind, bin.length);
    return key;
  }

  const bannerA = await putNamed("demo-banner-1", "banner", UNSPLASH["demo-banner-1"]!);
  const bannerB = await putNamed("demo-banner-2", "banner", UNSPLASH["demo-banner-2"]!);
  const about = await putNamed("demo-about", "banner", UNSPLASH["demo-about"]!);
  const products: string[] = [];
  for (const name of PRODUCT_FILES) {
    products.push(await putNamed(name, "product", UNSPLASH[name]!));
  }

  const pointer: DemoMedia = { bannerA, bannerB, about, products };
  const rawRow = await queryOne<{ storefront: unknown }>("SELECT storefront FROM stores WHERE id=?", [store.id]);
  const raw = parseJson<Record<string, unknown>>(rawRow?.storefront, {});
  const sf = hydrateFront(raw as Partial<StoreFront>);
  await exec("UPDATE stores SET storefront=? WHERE id=?", [
    JSON.stringify({ ...sf, _demoSeedMedia: pointer }),
    store.id,
  ]);

  return { ok: true, step: "media", done: false, message: "Fashion photos imported." };
}

async function readDemoMedia(storeId: number, code: string): Promise<DemoMedia> {
  const rawRow = await queryOne<{ storefront: unknown }>("SELECT storefront FROM stores WHERE id=?", [storeId]);
  const raw = parseJson<Record<string, unknown>>(rawRow?.storefront, {});
  const m = raw._demoSeedMedia as DemoMedia | undefined;
  if (m && Array.isArray(m.products) && m.products.length) return m;
  return {
    bannerA: demoKey(code, "banner", "demo-banner-1"),
    bannerB: demoKey(code, "banner", "demo-banner-2"),
    about: demoKey(code, "banner", "demo-about"),
    products: PRODUCT_FILES.map((n) => demoKey(code, "product", n)),
  };
}

async function seedProducts(store: Store): Promise<DemoSeedResult> {
  let media = await readDemoMedia(store.id, store.code);
  if (!media.products.length) {
    const r = await seedMedia(store, false);
    if (!r.ok) return { ...r, step: "products" };
    media = await readDemoMedia(store.id, store.code);
  }
  const imgs = media.products;
  if (!imgs.length) {
    return { ok: false, step: "products", done: false, message: "", error: "Demo media missing — photo download failed." };
  }

  const catIds: Record<string, number> = {};
  for (const slug of ["ethnic-wear", "sarees", "kurtas", "ready-to-wear"]) {
    let row = await queryOne<{ id: number }>("SELECT id FROM store_categories WHERE store_id=? AND slug=?", [store.id, slug]);
    if (!row) {
      await seedCategories(store);
      row = await queryOne<{ id: number }>("SELECT id FROM store_categories WHERE store_id=? AND slug=?", [store.id, slug]);
    }
    if (!row) return { ok: false, step: "products", done: false, message: "", error: "Could not create demo categories." };
    catIds[slug] = row.id;
  }

  const sizeOpt: Opt = { name: "Size", values: ["XS", "S", "M", "L", "XL"] };
  const colourKurta: Opt = { name: "Colour", values: ["Ivory", "Olive", "Charcoal"] };
  const blouseOpt: Opt = { name: "Blouse size", values: ["32", "34", "36", "38"] };
  const fabricSilk: Opt = { name: "Fabric", values: ["Silk", "Tissue"] };

  type P = [string, string, string, number, number | null, boolean, number, string, Opt[], string[]];
  const products: P[] = [
    ["banarasi-silk-kurta", "Banarasi Silk Kurta", "kurtas", 2499, 3499, true, 0, "Handwoven sheen with a soft fall — festive ready. Pair with the Ivory Dupatta.", [sizeOpt, colourKurta], ["ivory-cotton-dupatta", "charcoal-nehru-jacket"]],
    ["midnight-embroidered-saree", "Midnight Embroidered Saree", "sarees", 5999, 7999, true, 1, "Deep indigo with gold threadwork for evening occasions.", [blouseOpt, fabricSilk], ["rose-tissue-saree", "ivory-cotton-dupatta"]],
    ["ivory-cotton-dupatta", "Ivory Cotton Dupatta", "ethnic-wear", 899, 1299, false, 2, "Breathable cotton with delicate border — works with kurtas and sarees.", [], ["banarasi-silk-kurta", "olive-linen-kurta"]],
    ["festive-coord-set", "Festive Co-ord Set", "ready-to-wear", 3299, 4299, true, 3, "Matching kurta and pants in warm sand tones.", [sizeOpt], ["blush-anarkali-dress", "olive-linen-kurta"]],
    ["olive-linen-kurta", "Olive Linen Kurta", "kurtas", 1899, null, false, 4, "Everyday linen with a clean collar.", [sizeOpt, colourKurta], ["charcoal-nehru-jacket", "ivory-cotton-dupatta"]],
    ["rose-tissue-saree", "Rose Tissue Saree", "sarees", 4499, 5499, false, 5, "Light tissue weave with a soft rose cast.", [blouseOpt], ["midnight-embroidered-saree", "blush-anarkali-dress"]],
    ["charcoal-nehru-jacket", "Charcoal Nehru Jacket", "ready-to-wear", 2799, 3499, true, 6, "Structured jacket over kurtas or shirts.", [sizeOpt], ["banarasi-silk-kurta", "olive-linen-kurta"]],
    ["blush-anarkali-dress", "Blush Anarkali Dress", "ready-to-wear", 3599, 4599, false, 7, "Flared silhouette with subtle embroidery.", [sizeOpt], ["festive-coord-set", "rose-tissue-saree"]],
  ];

  const { plans } = await getCatalogConfig();
  const limit = productLimit(store, plans);
  const existingCount = Number((await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_products WHERE store_id=?", [store.id]))?.n ?? 0);
  const idBySlug: Record<string, number> = {};
  let added = 0;
  let updated = 0;

  for (const [slug, name, cat, price, compare, feat, imgI, desc, options] of products) {
    const variants = mkVariants(options);
    const nImgs = imgs.length;
    const imgSet = [imgs[imgI % nImgs]!, imgs[(imgI + 1) % nImgs]!, imgs[(imgI + 3) % nImgs]!];
    const type = options.length ? "variable" : "simple";
    const ex = await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND slug=?", [store.id, slug]);
    if (ex) {
      await exec(
        "UPDATE store_products SET category_id=?, name=?, description=?, price=?, compare_price=?, stock=?, images=?, options=?, variants=?, status='active', featured=?, product_type=? WHERE id=? AND store_id=?",
        [catIds[cat], name, desc, price, compare, 25, JSON.stringify(imgSet), JSON.stringify(options), JSON.stringify(variants), feat ? 1 : 0, type, ex.id, store.id],
      );
      idBySlug[slug] = ex.id;
      updated++;
    } else {
      if (existingCount + added >= limit) {
        return {
          ok: false,
          step: "products",
          done: false,
          message: "",
          error: `Your ${plans[effectivePlan(store)].name} plan allows ${limit} products. Free space or upgrade, then re-seed.`,
        };
      }
      const r = await exec(
        "INSERT INTO store_products (store_id, category_id, name, slug, description, price, compare_price, stock, images, options, variants, related, status, featured, product_type) VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'active', ?, ?)",
        [store.id, catIds[cat], name, slug, desc, price, compare, 25, JSON.stringify(imgSet), JSON.stringify(options), JSON.stringify(variants), "[]", feat ? 1 : 0, type],
      );
      idBySlug[slug] = Number(r.insertId);
      added++;
    }
  }

  for (const [slug, , , , , , , , , relSlugs] of products) {
    const id = idBySlug[slug];
    if (!id) continue;
    const related = relSlugs.map((rs) => idBySlug[rs]).filter((x): x is number => Boolean(x));
    await exec("UPDATE store_products SET related=? WHERE id=? AND store_id=?", [JSON.stringify(related), id, store.id]);
  }

  return {
    ok: true,
    step: "products",
    done: false,
    products_added: added,
    products_updated: updated,
    message: "Products, variants & related links ready.",
  };
}

async function seedStorefront(store: Store): Promise<DemoSeedResult> {
  let media = await readDemoMedia(store.id, store.code);
  if (!media.bannerA) {
    await seedMedia(store, false);
    media = await readDemoMedia(store.id, store.code);
  }

  const rawRow = await queryOne<{ storefront: unknown }>("SELECT storefront FROM stores WHERE id=?", [store.id]);
  const current = hydrateFront(parseJson<Partial<StoreFront>>(rawRow?.storefront, {}));
  const next: StoreFront = {
    ...current,
    banners: [
      { id: "b1", key: media.bannerA, title: "New festive edit", subtitle: "Silk, tissue & ready-to-wear", cta: "Shop now", link: "/shop" },
      { id: "b2", key: media.bannerB, title: "Up to 30% off", subtitle: "Selected ethnic wear", cta: "View offers", link: "/shop?sort=off" },
    ],
    interval: 5,
    bar: { on: true, items: ["Free shipping over ₹999", "COD available", "Easy exchanges"] },
    look: "sharp",
    shipping: {
      ...current.shipping,
      cod: 49,
      upi: 0,
      razorpay: 0,
      freeAbove: 999,
      minOrder: 0,
      perItem: false,
    },
    about: {
      heading: "Crafted for celebrations",
      images: media.about ? [media.about] : [],
      home: true,
    },
    wa: { on: true, number: current.wa.number || "919876543210" },
    map: { on: true, query: current.map.query || "Connaught Place, New Delhi", zoom: 14 },
    highlights: [
      { icon: "truck", title: "Free shipping", sub: "On orders above ₹999", on: true },
      { icon: "badge", title: "Quality checked", sub: "Before packing", on: true },
      { icon: "shield", title: "Easy payments", sub: "UPI & COD", on: true },
      { icon: "sparkles", title: "Fresh styles", sub: "New arrivals weekly", on: true },
    ],
    reviews: {
      enabled: true,
      who: "anyone",
      autoApprove: true,
      autoApproveHighOnly: false,
      verifiedBadge: true,
    },
  };

  const testimonials = {
    on: true,
    items: [
      { id: "t1", name: "Ananya Sharma", place: "Delhi", text: "Fabric quality is excellent and the fit is true to size. Packaging felt premium.", rating: 5, on: true },
      { id: "t2", name: "Rahul Mehta", place: "Pune", text: "Ordered a kurta for a wedding — arrived on time and looked even better in person.", rating: 5, on: true },
      { id: "t3", name: "Meera Iyer", place: "Jaipur", text: "Loved the saree drape. Will order again for Diwali.", rating: 4, on: true },
      { id: "t4", name: "Kabir Singh", place: "Chandigarh", text: "The Nehru jacket is structured and sharp. Exactly as shown.", rating: 5, on: true },
      { id: "t5", name: "Priya Nair", place: "Kochi", text: "Soft tissue saree, beautiful colour. Support helped with blouse size.", rating: 5, on: true },
      { id: "t6", name: "Ishaan Gupta", place: "Lucknow", text: "Quick delivery and neat packing. The co-ord set is a new favourite.", rating: 4, on: true },
      { id: "t7", name: "Sana Khan", place: "Hyderabad", text: "Embroidery is delicate and even. Feels festive without being heavy.", rating: 5, on: true },
      { id: "t8", name: "Arjun Desai", place: "Ahmedabad", text: "Third order now — consistent quality every time.", rating: 5, on: true },
    ],
  };

  const contact = {
    ...store.contact,
    phone: store.contact.phone || "+91 98765 43210",
    whatsapp: store.contact.whatsapp || "919876543210",
    email: store.contact.email || "hello@demo.local",
    address: store.contact.address || "12 Atelier Lane, Connaught Place, New Delhi 110001",
    instagram: store.contact.instagram || "https://www.instagram.com/",
  };

  const about =
    store.about?.trim() ||
    "A modern ethnic fashion house making silks, kurtas and ready-to-wear that feel special for everyday festivals.\n\nEvery piece is quality-checked before it leaves our atelier.";
  const tagline = store.tagline?.trim() || "Handcrafted ethnic wear, delivered across India";

  await exec(
    "UPDATE stores SET about=?, tagline=?, contact=?, testimonials=?, storefront=? WHERE id=?",
    [about, tagline, JSON.stringify(contact), JSON.stringify(testimonials), JSON.stringify({ ...next, _demoSeedMedia: media }), store.id],
  );

  const coupon = await queryOne<{ id: number }>("SELECT id FROM store_coupons WHERE store_id=? AND code='DEMO10'", [store.id]);
  if (!coupon) {
    await exec(
      "INSERT INTO store_coupons (store_id, code, description, type, value, max_discount, min_order, max_order, free_shipping, rules, starts_at, ends_at, usage_limit, per_customer, first_order, show_on_store, active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      [
        store.id, "DEMO10", "10% off demo", "percent", 10, 500, 999, null, 0,
        JSON.stringify({ categories: [], excludeCategories: [], products: [], excludeProducts: [], excludeSale: false }),
        null, null, null, null, 0, 1, 1,
      ],
    );
  }

  return { ok: true, step: "storefront", done: false, banners: 2, message: "Banners, contact & home content set." };
}

async function seedReviews(store: Store): Promise<DemoSeedResult> {
  const slugs = [
    "banarasi-silk-kurta",
    "midnight-embroidered-saree",
    "ivory-cotton-dupatta",
    "festive-coord-set",
    "olive-linen-kurta",
    "rose-tissue-saree",
    "charcoal-nehru-jacket",
    "blush-anarkali-dress",
  ];
  const samples: [string, string, number, string, string][] = [
    ["Ananya Sharma", "ananya.demo@vishnuit.local", 5, "Beautiful fabric", "Fabric quality is excellent and the fit is true to size. Packaging felt premium."],
    ["Rahul Mehta", "rahul.demo@vishnuit.local", 5, "Wedding ready", "Arrived on time and looked even better in person. Will recommend to family."],
    ["Meera Iyer", "meera.demo@vishnuit.local", 4, "Lovely drape", "Loved the drape and colour. Slight delay in courier but product is worth it."],
    ["Kabir Singh", "kabir.demo@vishnuit.local", 5, "Sharp fit", "Structured and sharp — exactly as shown in the photos."],
    ["Priya Nair", "priya.demo@vishnuit.local", 5, "Soft & festive", "Soft tissue, beautiful colour. Support helped with size questions quickly."],
    ["Ishaan Gupta", "ishaan.demo@vishnuit.local", 4, "New favourite", "Quick delivery and neat packing. This is my new favourite piece."],
    ["Sana Khan", "sana.demo@vishnuit.local", 5, "Delicate work", "Embroidery is delicate and even. Feels festive without being heavy."],
    ["Arjun Desai", "arjun.demo@vishnuit.local", 5, "Consistent quality", "Third order from this store — consistent quality every time."],
  ];

  let n = 0;
  for (let i = 0; i < slugs.length; i++) {
    const slug = slugs[i]!;
    const p = await queryOne<{ id: number }>("SELECT id FROM store_products WHERE store_id=? AND slug=?", [store.id, slug]);
    if (!p) continue;
    for (const off of [0, 1] as const) {
      const s = samples[(i + off) % samples.length]!;
      const [name, baseEmail, rating, title, body] = s;
      const email = baseEmail.replace("@", `+${slug}${off}@`).toLowerCase();
      const ex = await queryOne<{ id: number }>(
        "SELECT id FROM store_product_reviews WHERE store_id=? AND product_id=? AND LOWER(guest_email)=?",
        [store.id, p.id, email],
      );
      if (ex) {
        await exec(
          "UPDATE store_product_reviews SET guest_name=?, rating=?, title=?, body=?, status='approved', verified=1 WHERE id=?",
          [name, rating, title, body, ex.id],
        );
      } else {
        await exec(
          `INSERT INTO store_product_reviews
            (store_id, product_id, customer_id, guest_name, guest_email, order_id, rating, title, body, status, verified)
           VALUES (?,?,NULL,?,?,NULL,?,?,?,'approved',1)`,
          [store.id, p.id, name, email, rating, title, body],
        );
        n++;
      }
    }
  }

  const rawRow = await queryOne<{ storefront: unknown }>("SELECT storefront FROM stores WHERE id=?", [store.id]);
  const raw = parseJson<Record<string, unknown>>(rawRow?.storefront, {});
  if (raw._demoSeedMedia) {
    delete raw._demoSeedMedia;
    await exec("UPDATE stores SET storefront=? WHERE id=?", [JSON.stringify(hydrateFront(raw as Partial<StoreFront>)), store.id]);
  }

  const total = Number(
    (await queryOne<{ n: number }>("SELECT COUNT(*) n FROM store_product_reviews WHERE store_id=?", [store.id]))?.n ?? 0,
  );

  return {
    ok: true,
    step: "reviews",
    done: true,
    reviews: n > 0 ? n : total,
    message: "Product reviews published.",
  };
}

export async function runDemoSeedStep(store: Store, step: DemoSeedStep, forceImages = false): Promise<DemoSeedResult> {
  // Refresh storefront JSON each step (previous steps mutate it)
  const row = await queryOne<Record<string, unknown>>("SELECT * FROM stores WHERE id=?", [store.id]);
  const fresh = row
    ? ({
        ...store,
        about: row.about as string | null,
        tagline: row.tagline as string | null,
        contact: parseJson(row.contact, store.contact),
        storefront: hydrateFront(parseJson(row.storefront, {})),
        testimonials: parseJson(row.testimonials, store.testimonials),
      } as Store)
    : store;

  let result: DemoSeedResult;
  switch (step) {
    case "categories":
      result = await seedCategories(fresh);
      break;
    case "media":
      result = await seedMedia(fresh, forceImages);
      break;
    case "products":
      result = await seedProducts(fresh);
      break;
    case "storefront":
      result = await seedStorefront(fresh);
      break;
    case "reviews":
      result = await seedReviews(fresh);
      break;
    default:
      result = { ok: false, step: "categories", done: false, message: "", error: "Unknown demo seed step." };
  }

  if (result.ok) revalidatePath(`/catalog/@${store.handle}`, "layout");
  return result;
}
