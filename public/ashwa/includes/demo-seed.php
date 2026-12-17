<?php
declare(strict_types=1);

/**
 * Theme demo content, the way WordPress/Shopify themes ship "one-click demo import".
 *
 * A theme opts in from theme.json:
 *   "demo": {
 *     "file": "inc/demo-seed.php",        // PHP file inside the theme
 *     "importer": "my_theme_demo_import", // function in that file: fn(bool $forceImages, ?string $step): array{ok:bool,...}
 *     "title": "My theme demo",
 *     "changes": ["Home is replaced …"]   // shown to the seller before import
 *   }
 *
 * Core never names a theme here. It snapshots what a demo usually overwrites (home, policy pages,
 * storefront options) before the import, and offers one Undo back to the pre-import state.
 */

/** Options a demo import may overwrite; restored by Undo. Products, posts and media it adds stay. */
function ashwa_theme_demo_option_keys(): array
{
    return [
        'store_storefront', 'store_pages', 'site_settings', 'store_attributes', 'store_name', 'store_tagline',
        'builder_home', 'theme_demo_imported', 'ashwa_storefront_mode',
    ];
}

/** System pages a demo import may overwrite; restored by Undo. */
function ashwa_theme_demo_page_keys(): array
{
    return ['home', 'privacy', 'terms', 'shipping', 'refund', 'about', 'contact'];
}

function ashwa_theme_demo_page_columns(): array
{
    return ['id', 'title', 'content', 'builder_draft', 'template', 'layout', 'sidebar', 'status'];
}

/**
 * The demo a theme declares, or null.
 *
 * @return array{slug:string,path:string,importer:string,title:string,changes:list<string>}|null
 */
function ashwa_theme_demo(?string $slug = null): ?array
{
    $slug = $slug ?? ashwa_active_theme();
    $meta = ashwa_theme_metadata($slug);
    $demo = is_array($meta) ? ($meta['demo'] ?? null) : null;
    if (!is_array($demo)) {
        return null;
    }
    $file = (string)($demo['file'] ?? '');
    $fn = (string)($demo['importer'] ?? '');
    if (!preg_match('#^[A-Za-z0-9_\-/]+\.php$#D', $file) || str_contains($file, '..')
        || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $fn)) {
        return null;
    }
    $path = ashwa_theme_dir($slug) . '/' . $file;
    if (!is_file($path)) {
        return null;
    }
    $changes = [];
    foreach ((array)($demo['changes'] ?? []) as $line) {
        if (is_string($line) && trim($line) !== '' && count($changes) < 10) {
            $changes[] = ashwa_str($line, 200);
        }
    }
    return [
        'slug' => $slug,
        'path' => $path,
        'importer' => $fn,
        'title' => ashwa_str((string)($demo['title'] ?? (($meta['name'] ?? $slug) . ' demo')), 80),
        'changes' => $changes,
    ];
}

/** Load a theme's demo file so its functions exist. Null when the theme has no usable demo. */
function ashwa_theme_demo_load(?string $slug = null): ?array
{
    $demo = ashwa_theme_demo($slug);
    if ($demo === null) {
        return null;
    }
    require_once $demo['path'];
    return function_exists($demo['importer']) ? $demo : null;
}

/** @return array{pages:array<string,?array>,options:array<string,mixed>} */
function ashwa_theme_demo_snapshot(): array
{
    $snap = ['pages' => [], 'options' => []];
    foreach (ashwa_theme_demo_page_keys() as $key) {
        $row = function_exists('ashwa_page_by_system_key') ? ashwa_page_by_system_key($key) : null;
        $snap['pages'][$key] = $row ? array_intersect_key($row, array_flip(ashwa_theme_demo_page_columns())) : null;
    }
    foreach (ashwa_theme_demo_option_keys() as $key) {
        $snap['options'][$key] = ashwa_option($key);
    }
    return $snap;
}

/** @return array{ok:bool,error?:string,result?:array} */
function ashwa_theme_demo_import(): array
{
    $demo = ashwa_theme_demo_load();
    if ($demo === null) {
        return ['ok' => false, 'error' => 'The active theme has no demo to import.'];
    }
    @set_time_limit(300);
    $before = ashwa_theme_demo_snapshot();
    $maxIds = ashwa_theme_demo_max_ids();
    $result = ($demo['importer'])(false, null);
    if (!is_array($result) || empty($result['ok'])) {
        return ['ok' => false, 'error' => 'Demo import did not finish.'];
    }
    // Rows created by this import (any theme's importer): ids above the pre-import maximum.
    $added = [];
    foreach ($maxIds as $kind => $max) {
        $added[$kind] = array_map('intval', array_column(
            ashwa_fetch_all('SELECT id FROM `' . ashwa_table($kind) . '` WHERE id > ?', [$max]), 'id'));
    }
    // Keep the oldest snapshot: importing twice must still undo back to the seller's own content.
    $existing = ashwa_option('theme_demo_undo');
    if (!is_array($existing) || empty($existing['snapshot'])) {
        $existing = [
            'theme' => $demo['slug'],
            'title' => $demo['title'],
            'at' => gmdate('c'),
            'snapshot' => $before,
            'added' => [],
        ];
    }
    foreach ($added as $kind => $ids) {
        $existing['added'][$kind] = array_values(array_unique(array_merge((array)($existing['added'][$kind] ?? []), $ids)));
    }
    $existing['last_at'] = gmdate('c');
    ashwa_option_set('theme_demo_undo', $existing, false);
    return ['ok' => true, 'result' => $result];
}

/** Tables whose demo rows Undo can take back out. @return array<string,int> kind => MAX(id) */
function ashwa_theme_demo_max_ids(): array
{
    $out = [];
    foreach (['products', 'categories', 'posts', 'coupons'] as $kind) {
        try {
            $out[$kind] = (int)(ashwa_fetch('SELECT MAX(id) AS m FROM `' . ashwa_table($kind) . '`')['m'] ?? 0);
        } catch (Throwable) {
            // table missing on this install: nothing to track
        }
    }
    return $out;
}

/**
 * Remove what the demo added, but never anything the seller has started using: a product that is
 * in an order, has a real review, or was edited after the import stays; so does a post edited
 * later, a coupon that was used, and a category that still has products or sub-categories.
 * @return array{products:int,categories:int,posts:int,coupons:int,kept:int}
 */
function ashwa_theme_demo_remove_added(array $added, string $since): array
{
    $n = ['products' => 0, 'categories' => 0, 'posts' => 0, 'coupons' => 0, 'kept' => 0];
    // "Edited after the import" is compared inside MySQL so the session time zone matches the stored one.
    $cutTs = ($ts = strtotime($since)) ? $ts + 120 : 0; // 2 min grace for the import itself
    $ids = static fn(string $k): array => array_values(array_filter(array_map('intval', (array)($added[$k] ?? []))));

    $products = $ids('products');
    if ($products) {
        $inOrders = [];
        foreach (ashwa_fetch_all('SELECT items FROM `' . ashwa_table('orders') . '`') as $o) {
            foreach ((array)json_decode((string)$o['items'], true) as $it) {
                if (is_array($it) && !empty($it['id'])) $inOrders[(int)$it['id']] = true;
            }
        }
        $ph = implode(',', array_fill(0, count($products), '?'));
        $rows = ashwa_fetch_all('SELECT id, (? > 0 AND updated_at > FROM_UNIXTIME(?)) AS edited FROM `' . ashwa_table('products') . "` WHERE id IN ({$ph})", array_merge([$cutTs, $cutTs], $products));
        $reviewed = [];
        try {
            foreach (ashwa_fetch_all('SELECT DISTINCT product_id FROM `' . ashwa_table('product_reviews') . "` WHERE product_id IN ({$ph}) AND (user_id IS NOT NULL OR order_id IS NOT NULL)", $products) as $r) {
                $reviewed[(int)$r['product_id']] = true;
            }
        } catch (Throwable) {}
        $drop = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $edited = !empty($r['edited']);
            if (isset($inOrders[$id]) || isset($reviewed[$id]) || $edited) { $n['kept']++; continue; }
            $drop[] = $id;
        }
        if ($drop) {
            $ph2 = implode(',', array_fill(0, count($drop), '?'));
            foreach (['product_categories', 'product_reviews', 'wishlist_items'] as $child) {
                try { ashwa_exec('DELETE FROM `' . ashwa_table($child) . "` WHERE product_id IN ({$ph2})", $drop); } catch (Throwable) {}
            }
            $n['products'] = ashwa_exec('DELETE FROM `' . ashwa_table('products') . "` WHERE id IN ({$ph2})", $drop);
        }
    }

    $cats = $ids('categories');
    rsort($cats); // children were created after their parents
    foreach ($cats as $cid) {
        $busy = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('products') . '` WHERE category_id=?', [$cid])['n'] ?? 0)
            + (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('product_categories') . '` WHERE category_id=?', [$cid])['n'] ?? 0)
            + (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('categories') . '` WHERE parent_id=?', [$cid])['n'] ?? 0);
        if ($busy) { $n['kept']++; continue; }
        $n['categories'] += ashwa_exec('DELETE FROM `' . ashwa_table('categories') . '` WHERE id=?', [$cid]);
    }

    foreach ($ids('posts') as $pid) {
        $row = ashwa_fetch('SELECT (? > 0 AND updated_at > FROM_UNIXTIME(?)) AS edited FROM `' . ashwa_table('posts') . '` WHERE id=?', [$cutTs, $cutTs, $pid]);
        if (!$row) continue;
        if (!empty($row['edited'])) { $n['kept']++; continue; }
        try { ashwa_exec('DELETE FROM `' . ashwa_table('post_comments') . '` WHERE post_id=?', [$pid]); } catch (Throwable) {}
        $n['posts'] += ashwa_exec('DELETE FROM `' . ashwa_table('posts') . '` WHERE id=?', [$pid]);
    }

    foreach ($ids('coupons') as $cid) {
        $row = ashwa_fetch('SELECT used_count FROM `' . ashwa_table('coupons') . '` WHERE id=?', [$cid]);
        if (!$row) continue;
        if ((int)$row['used_count'] > 0) { $n['kept']++; continue; }
        $n['coupons'] += ashwa_exec('DELETE FROM `' . ashwa_table('coupons') . '` WHERE id=?', [$cid]);
    }
    return $n;
}

/** @return array{theme:string,title:string,at:string}|null */
function ashwa_theme_demo_undo_info(): ?array
{
    $u = ashwa_option('theme_demo_undo');
    if (!is_array($u) || empty($u['snapshot'])) {
        return null;
    }
    return ['theme' => (string)($u['theme'] ?? ''), 'title' => (string)($u['title'] ?? 'Demo'), 'at' => (string)($u['at'] ?? '')];
}

/** Put back the pages and options from before the first demo import, and take out the demo's own rows. @return array{ok:bool,error?:string,pages?:int,removed?:array} */
function ashwa_theme_demo_undo(): array
{
    $u = ashwa_option('theme_demo_undo');
    $snap = is_array($u) ? ($u['snapshot'] ?? null) : null;
    if (!is_array($snap)) {
        return ['ok' => false, 'error' => 'There is no demo import to undo.'];
    }
    $table = ashwa_pages_table();
    $have = [];
    foreach (ashwa_fetch_all("SHOW COLUMNS FROM `{$table}`") as $c) {
        $have[(string)$c['Field']] = true;
    }
    $db = ashwa_db();
    $db->beginTransaction();
    try {
        $pages = 0;
        foreach ((array)($snap['pages'] ?? []) as $row) {
            if (!is_array($row) || empty($row['id'])) {
                continue; // page did not exist before; leave whatever the demo created
            }
            $sets = [];
            $vals = [];
            foreach (ashwa_theme_demo_page_columns() as $col) {
                if ($col !== 'id' && array_key_exists($col, $row) && isset($have[$col])) {
                    $sets[] = "`{$col}`=?";
                    $vals[] = $row[$col];
                }
            }
            if ($sets) {
                $vals[] = (int)$row['id'];
                ashwa_exec("UPDATE `{$table}` SET " . implode(', ', $sets) . ' WHERE id=?', $vals);
                $pages++;
            }
        }
        foreach ((array)($snap['options'] ?? []) as $key => $value) {
            if (!in_array($key, ashwa_theme_demo_option_keys(), true)) {
                continue;
            }
            if ($value === null) {
                ashwa_option_delete((string)$key);
            } else {
                ashwa_option_set((string)$key, $value);
            }
        }
        $removed = ashwa_theme_demo_remove_added((array)($u['added'] ?? []), (string)($u['last_at'] ?? $u['at'] ?? ''));
        ashwa_option_delete('theme_demo_undo');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'error' => 'Undo failed: ' . $e->getMessage()];
    }
    return ['ok' => true, 'pages' => $pages, 'removed' => $removed];
}

/** Seller-facing summary of an undo. */
function ashwa_theme_demo_undo_message(array $undo): string
{
    $r = (array)($undo['removed'] ?? []);
    $bits = [];
    foreach (['products' => 'product', 'categories' => 'category', 'posts' => 'post', 'coupons' => 'coupon'] as $k => $one) {
        $c = (int)($r[$k] ?? 0);
        if ($c > 0) $bits[] = $c . ' ' . ($c === 1 ? $one : ($one === 'category' ? 'categories' : $one . 's'));
    }
    $msg = 'Demo undone. Home, policy pages and storefront settings are back.';
    if ($bits) $msg .= ' Removed ' . implode(', ', $bits) . '.';
    if (!empty($r['kept'])) $msg .= ' ' . (int)$r['kept'] . ' demo item(s) stayed because they are in an order, were reviewed, used or edited by you.';
    return $msg . ' Demo photos stay in Media.';
}
