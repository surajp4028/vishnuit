CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL DEFAULT 'Admin',
  password_hash VARCHAR(255) NOT NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(190) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  category VARCHAR(60) NOT NULL,
  icon VARCHAR(60) NOT NULL DEFAULT 'Sparkles',
  short TEXT,
  description TEXT,
  features JSON,
  process JSON,
  image VARCHAR(255) NULL,
  sort INT NOT NULL DEFAULT 0,
  published TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS projects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(190) NOT NULL UNIQUE,
  title VARCHAR(190) NOT NULL,
  tagline VARCHAR(255),
  category VARCHAR(60) NOT NULL,
  client VARCHAR(190),
  year VARCHAR(10),
  role VARCHAR(190),
  summary TEXT,
  overview JSON,
  highlights JSON,
  tools JSON,
  url VARCHAR(255),
  cover VARCHAR(255),
  gallery JSON,
  featured TINYINT(1) NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0,
  published TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS testimonials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  role VARCHAR(190),
  quote TEXT NOT NULL,
  avatar VARCHAR(255),
  rating TINYINT NOT NULL DEFAULT 5,
  sort INT NOT NULL DEFAULT 0,
  published TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS posts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(190) NOT NULL UNIQUE,
  title VARCHAR(255) NOT NULL,
  category VARCHAR(60) NOT NULL DEFAULT 'News',
  excerpt TEXT,
  content MEDIUMTEXT,
  cover VARCHAR(255),
  published_at DATE NOT NULL,
  published TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS plans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  price INT NOT NULL,
  suffix VARCHAR(30) DEFAULT '',
  tagline VARCHAR(255),
  features JSON,
  highlighted TINYINT(1) NOT NULL DEFAULT 0,
  cta VARCHAR(60) DEFAULT 'Get started',
  sort INT NOT NULL DEFAULT 0,
  published TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS faqs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  question VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  published TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brands (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  logo VARCHAR(255) NOT NULL,
  url VARCHAR(255),
  kind VARCHAR(20) NOT NULL DEFAULT 'client',
  sort INT NOT NULL DEFAULT 0,
  published TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leads (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40),
  service VARCHAR(120),
  budget VARCHAR(60),
  message TEXT,
  source VARCHAR(60) DEFAULT 'contact',
  page VARCHAR(255),
  status VARCHAR(20) NOT NULL DEFAULT 'new',
  notes TEXT,
  emailed TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status), INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) PRIMARY KEY,
  v JSON NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  plan_id INT NULL,
  plan_name VARCHAR(60) NOT NULL,
  amount INT NOT NULL,
  currency VARCHAR(8) NOT NULL DEFAULT 'INR',
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40),
  company VARCHAR(190),
  notes TEXT,
  rzp_order_id VARCHAR(64) NOT NULL UNIQUE,
  rzp_payment_id VARCHAR(64) NULL,
  rzp_signature VARCHAR(128) NULL,
  method VARCHAR(30) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'created',
  project_status VARCHAR(20) NOT NULL DEFAULT 'onboarding',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at DATETIME NULL,
  INDEX (status), INDEX (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  mime VARCHAR(60) NOT NULL,
  size INT NOT NULL,
  data MEDIUMBLOB NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uid VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL DEFAULT '',
  email VARCHAR(190) NULL UNIQUE,
  phone VARCHAR(20) NULL UNIQUE,
  password_hash VARCHAR(255) NULL,
  avatar_key VARCHAR(400) NULL,
  company VARCHAR(190) NULL,
  address JSON NULL,
  source VARCHAR(30) NOT NULL DEFAULT 'signup',
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  session_ver INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login DATETIME NULL,
  INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  kind VARCHAR(10) NOT NULL,
  target VARCHAR(190) NOT NULL,
  code_hash VARCHAR(128) NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (target), INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  code VARCHAR(20) NOT NULL UNIQUE,
  handle VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  tagline VARCHAR(200) NULL,
  logo_key VARCHAR(400) NULL,
  banner_key VARCHAR(400) NULL,
  size_chart_key VARCHAR(400) NULL,
  about TEXT NULL,
  contact JSON NULL,
  pages JSON NULL,
  payments JSON NULL,
  tax JSON NULL,
  testimonials JSON NULL,
  storefront JSON NULL,
  plan VARCHAR(20) NOT NULL DEFAULT 'free',
  plan_expires_at DATETIME NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (created_at), INDEX (plan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  parent_id INT NULL,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(90) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  UNIQUE KEY store_slug (store_id, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  category_id INT NULL,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(180) NOT NULL,
  description TEXT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  compare_price DECIMAL(10,2) NULL,
  sku VARCHAR(60) NULL,
  stock INT NULL,
  images JSON NULL,
  options JSON NULL,
  variants JSON NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  featured TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY store_slug (store_id, slug), INDEX (store_id, status), INDEX (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  order_no VARCHAR(24) NOT NULL UNIQUE,
  customer_id INT NULL,
  name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  items JSON NOT NULL,
  subtotal DECIMAL(10,2) NOT NULL,
  pay_method VARCHAR(12) NOT NULL,
  utr VARCHAR(40) NULL,
  pay_status VARCHAR(12) NOT NULL DEFAULT 'pending',
  status VARCHAR(20) NOT NULL DEFAULT 'new',
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (store_id, created_at), INDEX (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  kind VARCHAR(10) NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL,
  user_id INT NULL,
  plan VARCHAR(20) NULL,
  max_uses INT NULL,
  used INT NOT NULL DEFAULT 0,
  valid_till DATE NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  note VARCHAR(200) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_media (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  s3_key VARCHAR(400) NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'product',
  bytes INT NULL,
  width INT NULL,
  height INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_key (s3_key),
  INDEX (store_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Consecutive invoice numbers per series and Indian financial year (GST Rule 46(b)).
CREATE TABLE IF NOT EXISTS invoice_seq (
  scope VARCHAR(40) NOT NULL,
  fy VARCHAR(7) NOT NULL,
  n INT NOT NULL DEFAULT 0,
  PRIMARY KEY (scope, fy)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seller discount coupons (percentage / fixed cart / fixed per item), with category & product rules.
CREATE TABLE IF NOT EXISTS store_coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  code VARCHAR(40) NOT NULL,
  description VARCHAR(200) NULL,
  type VARCHAR(16) NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(10,2) NULL,
  min_order DECIMAL(10,2) NULL,
  max_order DECIMAL(10,2) NULL,
  free_shipping TINYINT(1) NOT NULL DEFAULT 0,
  rules JSON NULL,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  usage_limit INT NULL,
  per_customer INT NULL,
  first_order TINYINT(1) NOT NULL DEFAULT 0,
  show_on_store TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_store_code (store_id, code),
  KEY idx_store (store_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Shopper wishlist (per store).
CREATE TABLE IF NOT EXISTS store_wishlists (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  customer_id INT NOT NULL,
  product_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_wish (store_id, customer_id, product_id),
  INDEX (customer_id, store_id),
  INDEX (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Verified buyer product reviews (seller-moderated).
CREATE TABLE IF NOT EXISTS store_product_reviews (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Store Blog & News (Ashwa posts parity).
CREATE TABLE IF NOT EXISTS store_post_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  store_id INT NOT NULL,
  parent_id INT NULL,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(90) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_store_slug (store_id, slug),
  INDEX (store_id, parent_id),
  INDEX (store_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS store_posts (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ashwa_catalog (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(16) NOT NULL,
  slug VARCHAR(64) NOT NULL,
  name VARCHAR(160) NOT NULL,
  version VARCHAR(32) NOT NULL,
  author VARCHAR(160) NULL,
  description VARCHAR(500) NULL,
  category VARCHAR(40) NULL,
  changelog TEXT NULL,
  sha256 CHAR(64) NOT NULL,
  size INT NOT NULL,
  storage VARCHAR(8) NOT NULL,
  zip_key VARCHAR(400) NOT NULL,
  cover_key VARCHAR(400) NOT NULL,
  cover_type VARCHAR(40) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY kind_slug_version (kind, slug, version),
  INDEX kind_slug (kind, slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
