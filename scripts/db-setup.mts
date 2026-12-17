// Creates the `vishnuit` database + tables and seeds content and the admin user.
// Run: npm run db:setup        (only fills empty tables)
//      npm run db:setup -- --reset   (wipes content tables and reseeds; leads/admins kept)
import mysql from "mysql2/promise";
import { readFileSync } from "node:fs";
import { scryptSync, randomBytes } from "node:crypto";
import { services, plans, testimonials, posts, faqs, brands, settings } from "../src/data/seed.ts";
import { SERVICE_DETAILS } from "../src/data/service-details.ts";

const projects = JSON.parse(readFileSync(new URL("../src/data/projects.json", import.meta.url), "utf8"));
const reset = process.argv.includes("--reset");
const env = process.env;
const DB = (env.DB_NAME || "vishnuit").replace(/[^a-zA-Z0-9_]/g, "");

function hash(pw: string) {
  const salt = randomBytes(16).toString("hex");
  return `scrypt$${salt}$${scryptSync(pw, salt, 64).toString("hex")}`;
}

const conn = await mysql.createConnection({
  host: env.DB_HOST || "127.0.0.1",
  port: Number(env.DB_PORT || 3306),
  user: env.DB_USER || "root",
  password: env.DB_PASS || "",
  multipleStatements: true,
  ssl: env.DB_SSL === "true"
    ? env.DB_SSL_CA ? { ca: env.DB_SSL_CA.replace(/\\n/g, "\n"), rejectUnauthorized: true } : { rejectUnauthorized: false }
    : undefined,
  connectTimeout: 15000,
});
await conn.query("CREATE DATABASE IF NOT EXISTS `" + DB + "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
await conn.query("USE `" + DB + "`");
await conn.query(readFileSync(new URL("../src/lib/schema.sql", import.meta.url), "utf8"));
console.log(`✓ database "${DB}" and tables ready`);

// Additive migrations (safe to re-run; MySQL 8 has no ADD COLUMN IF NOT EXISTS)
for (const sql of [
  "ALTER TABLE leads ADD COLUMN city VARCHAR(80) NULL AFTER budget",
  "ALTER TABLE leads ADD COLUMN utm TEXT NULL AFTER page",
  "ALTER TABLE payments ADD COLUMN user_id INT NULL AFTER plan_name",
  "ALTER TABLE payments ADD COLUMN invoice_key VARCHAR(400) NULL AFTER paid_at",
  "ALTER TABLE payments ADD INDEX idx_user (user_id)",
  "ALTER TABLE payments ADD COLUMN kind VARCHAR(20) NOT NULL DEFAULT 'service' AFTER user_id",
  "ALTER TABLE payments ADD COLUMN meta JSON NULL AFTER notes",
  "ALTER TABLE stores ADD COLUMN reminder_sent_at DATETIME NULL AFTER plan_expires_at",
  "ALTER TABLE store_orders ADD COLUMN rzp_order_id VARCHAR(64) NULL AFTER utr",
  "ALTER TABLE payments MODIFY amount DECIMAL(10,2) NOT NULL",
  "ALTER TABLE stores ADD COLUMN tax JSON NULL AFTER payments",
  "ALTER TABLE stores ADD COLUMN testimonials JSON NULL AFTER tax",
  "ALTER TABLE stores ADD COLUMN storefront JSON NULL AFTER testimonials",
  "ALTER TABLE store_orders MODIFY status VARCHAR(20) NOT NULL DEFAULT 'new'",
  "ALTER TABLE store_orders ADD COLUMN status_log JSON NULL AFTER status",
  "ALTER TABLE store_orders ADD COLUMN tracking JSON NULL AFTER status_log",
  "ALTER TABLE store_categories ADD COLUMN parent_id INT NULL AFTER store_id",
  "ALTER TABLE store_orders ADD COLUMN items_total DECIMAL(10,2) NULL AFTER items",
  "ALTER TABLE store_orders ADD COLUMN shipping DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER items_total",
  "ALTER TABLE store_orders ADD COLUMN tax JSON NULL AFTER shipping",
  "ALTER TABLE store_orders ADD COLUMN state VARCHAR(4) NULL AFTER address",
  "ALTER TABLE store_products ADD COLUMN gst_rate DECIMAL(4,2) NULL AFTER compare_price",
  "ALTER TABLE store_products ADD COLUMN hsn VARCHAR(12) NULL AFTER gst_rate",
  "ALTER TABLE users ADD COLUMN google_sub VARCHAR(64) NULL AFTER password_hash",
  "ALTER TABLE users ADD UNIQUE KEY uniq_google (google_sub)",
  "ALTER TABLE stores ADD COLUMN attributes JSON NULL AFTER storefront",
  "ALTER TABLE store_products ADD COLUMN low_stock INT NULL AFTER stock",
  "ALTER TABLE store_products ADD COLUMN related JSON NULL AFTER variants",
  "ALTER TABLE stores ADD COLUMN domain VARCHAR(190) NULL AFTER handle",
  "ALTER TABLE stores ADD UNIQUE KEY uniq_domain (domain)",
  "ALTER TABLE stores ADD COLUMN domain_ok TINYINT(1) NOT NULL DEFAULT 0 AFTER domain",
  "ALTER TABLE store_products ADD COLUMN video VARCHAR(255) NULL AFTER images",
  "ALTER TABLE store_orders ADD COLUMN buyer_gstin VARCHAR(15) NULL AFTER state",
  "ALTER TABLE store_orders ADD COLUMN buyer_company VARCHAR(160) NULL AFTER buyer_gstin",
  "CREATE TABLE IF NOT EXISTS invoice_seq (scope VARCHAR(40) NOT NULL, fy VARCHAR(7) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (scope, fy)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
  "ALTER TABLE store_orders ADD COLUMN invoice_no VARCHAR(20) NULL AFTER order_no",
  "ALTER TABLE store_orders ADD COLUMN seller JSON NULL AFTER buyer_company",
  "ALTER TABLE store_orders ADD COLUMN credit_note_no VARCHAR(20) NULL AFTER invoice_no",
  "ALTER TABLE store_orders ADD COLUMN credit_note_at DATETIME NULL AFTER credit_note_no",
  "ALTER TABLE payments ADD COLUMN invoice_no VARCHAR(20) NULL AFTER rzp_order_id",
  "ALTER TABLE store_orders ADD COLUMN coupon_code VARCHAR(40) NULL AFTER shipping",
  "ALTER TABLE store_orders ADD COLUMN discount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER coupon_code",
  "ALTER TABLE store_orders ADD INDEX idx_store_coupon (store_id, coupon_code)",
  // Shiprocket: the merchant's own account (encrypted login + defaults), and each order's shipment.
  "ALTER TABLE stores ADD COLUMN shiprocket JSON NULL AFTER attributes",
  "ALTER TABLE store_orders ADD COLUMN ship_to JSON NULL AFTER state",
  "ALTER TABLE store_orders ADD COLUMN ship JSON NULL AFTER tracking",
  "ALTER TABLE store_orders ADD COLUMN ship_awb VARCHAR(40) NULL AFTER ship",
  "ALTER TABLE store_orders ADD INDEX idx_ship_awb (ship_awb)",
  // Optional shipping weight (kg) and box size (cm) per product, for Shiprocket.
  "ALTER TABLE store_products ADD COLUMN ship_box JSON NULL AFTER hsn",
  // Saved delivery address for My Account (WooCommerce-style Addresses tab).
  "ALTER TABLE users ADD COLUMN address JSON NULL AFTER company",
  // Wishlist + verified buyer product reviews.
  `CREATE TABLE IF NOT EXISTS store_wishlists (
    id INT AUTO_INCREMENT PRIMARY KEY,
    store_id INT NOT NULL,
    customer_id INT NOT NULL,
    product_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_wish (store_id, customer_id, product_id),
    INDEX (customer_id, store_id),
    INDEX (product_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`,
  `CREATE TABLE IF NOT EXISTS store_product_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    store_id INT NOT NULL,
    product_id INT NOT NULL,
    customer_id INT NULL,
    guest_name VARCHAR(80) NULL,
    guest_email VARCHAR(190) NULL,
    order_id INT NULL,
    rating TINYINT NOT NULL,
    title VARCHAR(120) NULL,
    body VARCHAR(2000) NOT NULL,
    media TEXT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'pending',
    verified TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX buyer_product (store_id, product_id, customer_id),
    INDEX (store_id, product_id, status),
    INDEX (store_id, status, created_at),
    INDEX (store_id, product_id, guest_email)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`,
  "ALTER TABLE store_product_reviews MODIFY customer_id INT NULL",
  "ALTER TABLE store_product_reviews ADD COLUMN guest_name VARCHAR(80) NULL AFTER customer_id",
  "ALTER TABLE store_product_reviews ADD COLUMN guest_email VARCHAR(190) NULL AFTER guest_name",
  "ALTER TABLE store_product_reviews ADD COLUMN verified TINYINT(1) NOT NULL DEFAULT 0 AFTER status",
  "ALTER TABLE store_product_reviews ADD COLUMN media TEXT NULL AFTER body",
  "ALTER TABLE store_product_reviews DROP INDEX uniq_buyer_product",
  "ALTER TABLE store_product_reviews ADD INDEX buyer_product (store_id, product_id, customer_id)",
  "ALTER TABLE store_product_reviews ADD INDEX idx_guest_email (store_id, product_id, guest_email)",
  // Product types: simple / variable / affiliate + optional size chart.
  "ALTER TABLE store_products ADD COLUMN product_type VARCHAR(20) NOT NULL DEFAULT 'simple' AFTER status",
  "ALTER TABLE store_products ADD COLUMN affiliate_url VARCHAR(500) NULL AFTER product_type",
  "ALTER TABLE store_products ADD COLUMN size_chart TEXT NULL AFTER affiliate_url",
  // Digital (downloadable) products — S3 keys under catalog/<CODE>/digital/…
  "ALTER TABLE store_products ADD COLUMN digital_files JSON NULL AFTER size_chart",
  // Store-level common size chart image (products may override via store_products.size_chart).
  "ALTER TABLE stores ADD COLUMN size_chart_key VARCHAR(400) NULL AFTER banner_key",
  // Self-hosted Ashwa release zips (S3 key or local file), served to installs' one-click updater.
  `CREATE TABLE IF NOT EXISTS ashwa_releases (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version VARCHAR(32) NOT NULL,
    changelog TEXT NULL,
    min_php VARCHAR(10) NOT NULL DEFAULT '8.1',
    sha256 CHAR(64) NOT NULL,
    size INT NOT NULL,
    storage VARCHAR(8) NOT NULL DEFAULT 's3',
    file_key VARCHAR(400) NOT NULL,
    is_latest TINYINT(1) NOT NULL DEFAULT 0,
    downloads INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_version (version),
    INDEX (is_latest)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`,
  // Fleet auto-update flags on each published zip (schedule stored as UTC).
  "ALTER TABLE ashwa_releases ADD COLUMN auto_update TINYINT(1) NOT NULL DEFAULT 0 AFTER is_latest",
  "ALTER TABLE ashwa_releases ADD COLUMN scheduled_at DATETIME NULL AFTER auto_update",
  // Ed25519 signature made when the release is published (the key stays off the web server).
  "ALTER TABLE ashwa_releases ADD COLUMN signature VARCHAR(100) NULL AFTER sha256",
  // Registered self-hosted Ashwa installs (heartbeat + optional force-push endpoint).
  `CREATE TABLE IF NOT EXISTS ashwa_installs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    site_uid VARCHAR(40) NOT NULL,
    handle VARCHAR(80) NULL,
    name VARCHAR(120) NULL,
    base_url VARCHAR(500) NOT NULL,
    endpoint_url VARCHAR(500) NOT NULL,
    version VARCHAR(32) NOT NULL DEFAULT '0.0.0',
    token VARCHAR(64) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'ok',
    last_error TEXT NULL,
    pending_version VARCHAR(32) NULL,
    pending_force TINYINT(1) NOT NULL DEFAULT 0,
    pending_after DATETIME NULL,
    last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_update_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_site_uid (site_uid),
    INDEX (status),
    INDEX (pending_version),
    INDEX (last_seen_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`,
  // Store Blog & News (Ashwa posts / post_categories parity).
  `CREATE TABLE IF NOT EXISTS store_post_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    store_id INT NOT NULL,
    parent_id INT NULL,
    name VARCHAR(80) NOT NULL,
    slug VARCHAR(90) NOT NULL,
    sort INT NOT NULL DEFAULT 0,
    UNIQUE KEY uniq_store_slug (store_id, slug),
    INDEX (store_id, parent_id),
    INDEX (store_id, sort)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`,
  `CREATE TABLE IF NOT EXISTS store_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    store_id INT NOT NULL,
    slug VARCHAR(190) NOT NULL,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(80) NOT NULL DEFAULT 'News',
    category_id INT NULL,
    excerpt TEXT NULL,
    content MEDIUMTEXT NULL,
    cover VARCHAR(400) NULL,
    published_at DATE NOT NULL,
    published TINYINT(1) NOT NULL DEFAULT 1,
    trashed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_store_slug (store_id, slug),
    INDEX (store_id, published, published_at),
    INDEX (store_id, trashed_at),
    INDEX (store_id, category_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`,
]) {
  try { await conn.query(sql); console.log("✓ migrated:", sql.slice(0, 60)); }
  catch (e) { if (!["ER_DUP_FIELDNAME", "ER_DUP_KEYNAME", "ER_CANT_DROP_FIELD_OR_KEY"].includes((e as { code?: string }).code ?? "")) throw e; }
}

const j = (v: unknown) => JSON.stringify(v ?? null);
async function isEmpty(table: string) {
  if (reset) await conn.query("TRUNCATE TABLE " + table);
  const [rows] = await conn.query("SELECT COUNT(*) AS c FROM " + table);
  return Number((rows as { c: number }[])[0].c) === 0;
}

if (await isEmpty("services"))
  for (const s of services)
    await conn.execute(
      "INSERT INTO services (slug,title,category,icon,short,description,features,process,image,sort) VALUES (?,?,?,?,?,?,?,?,?,?)",
      [s.slug, s.title, s.category, s.icon, s.short, s.description, j(s.features), j(s.process), s.image ?? SERVICE_DETAILS[s.slug]?.image ?? null, s.sort],
    );
if (await isEmpty("projects"))
  for (const p of projects)
    await conn.execute(
      "INSERT INTO projects (slug,title,tagline,category,client,year,role,summary,overview,highlights,tools,url,cover,gallery,featured,sort) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
      [p.slug, p.title, p.tagline, p.category, p.client, p.year, p.role, p.summary, j(p.overview), j(p.highlights), j(p.tools), p.url, p.cover || null, j(p.gallery), p.featured ? 1 : 0, p.sort],
    );
if (await isEmpty("testimonials"))
  for (const t of testimonials)
    await conn.execute("INSERT INTO testimonials (name,role,quote,avatar,rating,sort) VALUES (?,?,?,?,?,?)", [t.name, t.role, t.quote, t.avatar, t.rating, t.sort]);
if (await isEmpty("posts"))
  for (const p of posts)
    await conn.execute("INSERT INTO posts (slug,title,category,excerpt,content,cover,published_at) VALUES (?,?,?,?,?,?,?)", [p.slug, p.title, p.category, p.excerpt, p.content, p.cover, p.published_at]);
if (await isEmpty("plans"))
  for (const p of plans)
    await conn.execute("INSERT INTO plans (name,price,suffix,tagline,features,highlighted,cta,sort) VALUES (?,?,?,?,?,?,?,?)", [p.name, p.price, p.suffix, p.tagline, j(p.features), p.highlighted ? 1 : 0, p.cta, p.sort]);
if (await isEmpty("faqs"))
  for (const f of faqs) await conn.execute("INSERT INTO faqs (question,answer,sort) VALUES (?,?,?)", [f.question, f.answer, f.sort]);
if (await isEmpty("brands"))
  for (const b of brands) await conn.execute("INSERT INTO brands (name,logo,url,kind,sort) VALUES (?,?,?,?,?)", [b.name, b.logo, b.url, b.kind, b.sort]);
for (const [k, v] of Object.entries(settings))
  await conn.execute(reset ? "REPLACE INTO settings (k,v) VALUES (?,?)" : "INSERT IGNORE INTO settings (k,v) VALUES (?,?)", [k, j(v)]);
console.log("✓ content seeded");

const email = env.SEED_ADMIN_EMAIL;
const pw = env.SEED_ADMIN_PASSWORD;
if (email && pw) {
  const [rows] = await conn.execute("SELECT id FROM admins WHERE email=?", [email]);
  if ((rows as unknown[]).length === 0) {
    await conn.execute("INSERT INTO admins (email,name,password_hash) VALUES (?,?,?)", [email, "Suraj Pandey", hash(pw)]);
    console.log(`✓ admin created: ${email}`);
  } else console.log(`• admin ${email} already exists (password unchanged)`);
}
await conn.end();
