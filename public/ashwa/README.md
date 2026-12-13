# Ashwa

Portable **PHP + MySQL** storefront + seller dashboard (WordPress-like install).  
Self-contained — local `uploads/`, hosting PHP mail/SMTP, optional Google OAuth (off by default). No Vishnuit/Resend/S3 dependency.

## Requirements

- PHP 8.1+ with `pdo_mysql`, `openssl`, `mbstring`, `fileinfo`
- MySQL 5.7+ / MariaDB 10.3+
- XAMPP, MAMP, Laravel Herd, or PHP built-in server

## Quick start (localhost)

### 1. Point at MySQL

Start MySQL (XAMPP: start MySQL). Default installer values:

| Field | Typical XAMPP (this Mac) |
|-------|----------------|
| Host | `127.0.0.1` |
| Port | `3307` (TCP; some XAMPP builds) or `3306` |
| Unix socket | `/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock` *(preferred — leave filled in installer)* |
| User | `root` |
| Password | *(empty)* |
| Database | `ashwa` (created if missing) |

If TCP auth fails with “Access denied”, use the **Unix socket** field (installer ignores host/port when socket is set).

### 2. Run PHP

From this folder:

```bash
cd /Users/surajp4533/Downloads/Ashwa
/Applications/XAMPP/xamppfiles/bin/php -S 127.0.0.1:8080 -t public public/router.php
```

Or with system `php` if it has `pdo_mysql`:

```bash
php -S 127.0.0.1:8080 -t public public/router.php
```

### 3. Open installer

Visit: **http://127.0.0.1:8080/install**

Steps: Welcome → Requirements → Database → Site & admin → Done.

After install:

- Storefront: http://127.0.0.1:8080/
- Seller: http://127.0.0.1:8080/seller/login.php

Config is written to `config/ashwa-config.php` (mode `0600`, outside the ideal web root; with `-t public` it is not web-served).

## XAMPP / MAMP / Herd

1. Copy or symlink `Ashwa/public` as the vhost document root **or** place the whole `Ashwa` tree under `htdocs` and set the vhost root to `Ashwa/public`.
2. Ensure `config/` and `public/uploads/` are writable by PHP.
3. Open `/install` on that host.

Do **not** expose `config/ashwa-config.php` on the web. Prefer document root = `public/`.

## Moving hosts (WordPress-style)

1. Copy all files.
2. Export/import the MySQL database.
3. Edit `config/ashwa-config.php` for new DB credentials and `ASHWA_SITE_URL`.
4. Keep `public/uploads/` intact.

## Security notes

- Passwords: `password_hash` / `password_verify`
- CSRF tokens on POST forms
- Prepared statements (PDO)
- Upload MIME validation (images only)
- Secrets encrypted at rest (`ASHWA_AUTH_KEY`)
- Google login optional and off until you add your own client ID/secret in **Seller → Settings → Google login**

## Layout

```
Ashwa/
  public/           # Document root
    assets/
    uploads/        # Local media (WordPress-style)
    seller/         # Seller dashboard
    router.php      # PHP built-in server router
  config/           # ashwa-config.php (generated)
  includes/         # Core PHP
  install/          # Installer
  schema/           # SQL
  templates/        # Views
```

## Brand

Ashwa logo assets: `public/assets/img/ashwa-mark.png` (bluish brand mark), `ashwa-mark.svg`, `ashwa-logo.jpg` (same mark).
