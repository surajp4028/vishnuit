<?php
declare(strict_types=1);

/** Product trash + multi-category helpers. */

function ashwa_product_categories_table(): string
{
    return ashwa_table('product_categories');
}

/** @return int days (1–365), default 30 */
function ashwa_trash_retention_days(): int
{
    $n = (int)ashwa_option('store_trash_retention_days', 30);
    if ($n < 1) {
        $n = 1;
    }
    if ($n > 365) {
        $n = 365;
    }
    return $n;
}

/** Seconds left until auto permanent delete, or null if unknown. */
function ashwa_product_trash_seconds_left(?string $trashedAt, ?int $retentionDays = null): ?int
{
    if ($trashedAt === null || $trashedAt === '') {
        return null;
    }
    $ts = strtotime($trashedAt);
    if ($ts === false) {
        return null;
    }
    $days = $retentionDays ?? ashwa_trash_retention_days();
    $expires = $ts + ($days * 86400);
    return $expires - time();
}

/** Human label for trash countdown. */
function ashwa_product_trash_time_left_label(?string $trashedAt, ?int $retentionDays = null): string
{
    $left = ashwa_product_trash_seconds_left($trashedAt, $retentionDays);
    if ($left === null) {
        return 'Deletes soon';
    }
    if ($left <= 0) {
        return 'Deleting soon';
    }
    $days = (int)floor($left / 86400);
    $hours = (int)floor(($left % 86400) / 3600);
    if ($days >= 2) {
        return $days . ' days left';
    }
    if ($days === 1) {
        return '1 day ' . $hours . 'h left';
    }
    if ($hours >= 1) {
        return $hours . 'h left';
    }
    $mins = max(1, (int)floor($left / 60));
    return $mins . 'm left';
}

/** Permanently delete products in Trash past retention. @return int purged */
function ashwa_purge_trashed_products(): int
{
    $t = ashwa_table('products');
    $pc = ashwa_product_categories_table();
    $days = ashwa_trash_retention_days();
    $rows = ashwa_fetch_all(
        "SELECT id FROM `{$t}` WHERE status='trash' AND trashed_at IS NOT NULL AND trashed_at < DATE_SUB(NOW(), INTERVAL {$days} DAY)"
    );
    if (!$rows) {
        return 0;
    }
    $ids = array_map(static fn($r) => (int)$r['id'], $rows);
    $ph = implode(',', array_fill(0, count($ids), '?'));
    ashwa_exec("DELETE FROM `{$pc}` WHERE product_id IN ({$ph})", $ids);
    ashwa_exec("DELETE FROM `{$t}` WHERE id IN ({$ph})", $ids);
    return count($ids);
}

function ashwa_product_trash(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $t = ashwa_table('products');
    ashwa_exec(
        "UPDATE `{$t}` SET status='trash', featured=0, trashed_at=NOW() WHERE id=?",
        [$id]
    );
    return true;
}

function ashwa_product_restore(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $t = ashwa_table('products');
    $row = ashwa_fetch("SELECT id, status FROM `{$t}` WHERE id=? LIMIT 1", [$id]);
    if (!$row || ($row['status'] ?? '') !== 'trash') {
        return false;
    }
    ashwa_exec("UPDATE `{$t}` SET status='draft', trashed_at=NULL WHERE id=?", [$id]);
    return true;
}

function ashwa_product_force_delete(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $t = ashwa_table('products');
    $pc = ashwa_product_categories_table();
    ashwa_exec("DELETE FROM `{$pc}` WHERE product_id=?", [$id]);
    ashwa_exec("DELETE FROM `{$t}` WHERE id=?", [$id]);
    return true;
}

/** @return list<int> */
function ashwa_product_category_ids(int $productId): array
{
    if ($productId < 1) {
        return [];
    }
    $pc = ashwa_product_categories_table();
    $rows = ashwa_fetch_all("SELECT category_id FROM `{$pc}` WHERE product_id=? ORDER BY category_id", [$productId]);
    $ids = array_map(static fn($r) => (int)$r['category_id'], $rows);
    if ($ids) {
        return $ids;
    }
    // Legacy fallback
    $p = ashwa_fetch('SELECT category_id FROM `' . ashwa_table('products') . '` WHERE id=? LIMIT 1', [$productId]);
    if ($p && !empty($p['category_id'])) {
        return [(int)$p['category_id']];
    }
    return [];
}

/**
 * @param list<int> $productIds
 * @return array<int, list<int>>
 */
function ashwa_products_category_map(array $productIds): array
{
    $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
    $map = [];
    foreach ($productIds as $id) {
        $map[$id] = [];
    }
    if (!$productIds) {
        return $map;
    }
    $ph = implode(',', array_fill(0, count($productIds), '?'));
    $pc = ashwa_product_categories_table();
    try {
        $rows = ashwa_fetch_all("SELECT product_id, category_id FROM `{$pc}` WHERE product_id IN ({$ph})", $productIds);
    } catch (Throwable) {
        $rows = [];
    }
    foreach ($rows as $r) {
        $pid = (int)$r['product_id'];
        $map[$pid][] = (int)$r['category_id'];
    }
    // Legacy fill
    $need = [];
    foreach ($map as $pid => $ids) {
        if (!$ids) {
            $need[] = $pid;
        }
    }
    if ($need) {
        $ph2 = implode(',', array_fill(0, count($need), '?'));
        foreach (ashwa_fetch_all('SELECT id, category_id FROM `' . ashwa_table('products') . "` WHERE id IN ({$ph2})", $need) as $p) {
            if (!empty($p['category_id'])) {
                $map[(int)$p['id']] = [(int)$p['category_id']];
            }
        }
    }
    return $map;
}

/** Next free slug for a duplicate: stem-2, stem-3, … */
function ashwa_product_next_copy_slug(string $slug): string
{
    $t = ashwa_table('products');
    $slug = trim($slug);
    if ($slug === '') {
        $slug = 'item';
    }
    $stem = $slug;
    if (preg_match('/^(.*)-(\d+)$/', $slug, $m) && (int)$m[2] >= 2) {
        $stem = $m[1] !== '' ? $m[1] : $slug;
    }
    $n = 2;
    while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=?", [$stem . '-' . $n])) {
        $n++;
        if ($n > 9999) {
            return $stem . '-' . time();
        }
    }
    return $stem . '-' . $n;
}

/**
 * Clone a product immediately (draft). Returns new id or 0.
 */
function ashwa_product_duplicate(int $id): int
{
    if ($id < 1) {
        return 0;
    }
    $t = ashwa_table('products');
    $src = ashwa_fetch("SELECT * FROM `{$t}` WHERE id=? AND status<>'trash'", [$id]);
    if (!$src) {
        return 0;
    }
    $slug = ashwa_product_next_copy_slug((string)($src['slug'] ?? 'item'));
    $sku = trim((string)($src['sku'] ?? ''));
    if ($sku !== '') {
        $sku = $sku . '-copy';
    } else {
        $sku = null;
    }
    ashwa_exec(
        "INSERT INTO `{$t}` (category_id, name, slug, description, price, compare_price, sku, gst_rate, gst_class, hsn, ship_box, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
        [
            $src['category_id'] !== null ? (int)$src['category_id'] : null,
            (string)$src['name'],
            $slug,
            $src['description'] ?? null,
            (float)$src['price'],
            $src['compare_price'] !== null && $src['compare_price'] !== '' ? (float)$src['compare_price'] : null,
            $sku,
            $src['gst_rate'] !== null && $src['gst_rate'] !== '' ? (float)$src['gst_rate'] : null,
            $src['gst_class'] ?? null,
            $src['hsn'] ?? null,
            $src['ship_box'] ?? null,
            $src['stock'] !== null && $src['stock'] !== '' ? (int)$src['stock'] : null,
            $src['low_stock'] !== null && $src['low_stock'] !== '' ? (int)$src['low_stock'] : null,
            $src['images'] ?? '[]',
            $src['video'] ?? null,
            $src['options'] ?? '[]',
            $src['variants'] ?? '[]',
            $src['related'] ?? '[]',
            'draft',
            0,
            (string)($src['product_type'] ?? 'simple'),
            $src['affiliate_url'] ?? null,
            $src['size_chart'] ?? null,
            $src['digital_files'] ?? null,
        ]
    );
    $newId = (int)ashwa_db()->lastInsertId();
    if ($newId < 1) {
        return 0;
    }
    ashwa_product_set_categories($newId, ashwa_product_category_ids($id));
    return $newId;
}

/** @param list<int|string> $categoryIds */
function ashwa_uncategorised_slug(): string
{
    return 'uncategorised';
}

/** WordPress/Shopify-style default category. Rename ok; delete blocked. */
function ashwa_ensure_uncategorised(): int
{
    static $id = 0;
    if ($id > 0) {
        return $id;
    }
    $t = ashwa_table('categories');
    $row = ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? LIMIT 1", [ashwa_uncategorised_slug()]);
    if ($row) {
        $id = (int)$row['id'];
        return $id;
    }
    ashwa_exec(
        "INSERT INTO `{$t}` (parent_id, name, slug, sort) VALUES (NULL,?,?,0)",
        ['Uncategorised', ashwa_uncategorised_slug()]
    );
    $id = (int)ashwa_insert_id();
    return $id;
}

function ashwa_category_is_uncategorised(array $cat): bool
{
    return (string)($cat['slug'] ?? '') === ashwa_uncategorised_slug();
}

function ashwa_product_set_categories(int $productId, array $categoryIds): void
{
    if ($productId < 1) {
        return;
    }
    $ids = [];
    foreach ($categoryIds as $c) {
        $c = (int)$c;
        if ($c > 0) {
            $ids[$c] = $c;
        }
    }
    $ids = array_values($ids);
    // Always keep at least one category (Uncategorised when none chosen).
    if (!$ids) {
        $ids = [ashwa_ensure_uncategorised()];
    } else {
        $uncat = ashwa_ensure_uncategorised();
        // Real category assigned → drop Uncategorised from the set.
        if (count($ids) > 1) {
            $ids = array_values(array_filter($ids, static fn($cid) => $cid !== $uncat));
        }
    }
    $pc = ashwa_product_categories_table();
    ashwa_exec("DELETE FROM `{$pc}` WHERE product_id=?", [$productId]);
    foreach ($ids as $cid) {
        ashwa_exec("INSERT INTO `{$pc}` (product_id, category_id) VALUES (?,?)", [$productId, $cid]);
    }
    $primary = $ids[0] ?? ashwa_ensure_uncategorised();
    ashwa_exec('UPDATE `' . ashwa_table('products') . '` SET category_id=? WHERE id=?', [$primary, $productId]);
}

/**
 * @return list<array{id:int,name:string,slug:string}>
 */
function ashwa_product_categories(int $productId): array
{
    $ids = ashwa_product_category_ids($productId);
    if (!$ids) {
        return [];
    }
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $rows = ashwa_fetch_all(
        'SELECT id, name, slug FROM `' . ashwa_table('categories') . "` WHERE id IN ({$ph}) ORDER BY sort, name",
        $ids
    );
    // Preserve selection order
    $byId = [];
    foreach ($rows as $r) {
        $byId[(int)$r['id']] = $r;
    }
    $out = [];
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

/** Does product match any of the asked category ids (including via junction)? */
function ashwa_product_in_categories(array $product, array $catIds, ?array $catMap = null): bool
{
    if (!$catIds) {
        return true;
    }
    $pid = (int)($product['id'] ?? 0);
    $ids = [];
    if ($catMap !== null && isset($catMap[$pid])) {
        $ids = $catMap[$pid];
    } elseif (!empty($product['category_ids']) && is_array($product['category_ids'])) {
        $ids = array_map('intval', $product['category_ids']);
    } elseif (!empty($product['category_id'])) {
        $ids = [(int)$product['category_id']];
    }
    foreach ($ids as $id) {
        if (in_array((int)$id, $catIds, true)) {
            return true;
        }
    }
    return false;
}

/**
 * Detect value renames between two lists.
 *
 * @param list<string> $oldVals
 * @param list<string> $newVals
 * @return array<string,string>
 */
function ashwa_attr_value_rename_map(array $oldVals, array $newVals): array
{
    $map = [];
    if (count($oldVals) === count($newVals)) {
        foreach ($oldVals as $i => $v) {
            if ((string)$v !== (string)$newVals[$i]) {
                $map[(string)$v] = (string)$newVals[$i];
            }
        }
        return $map;
    }
    $newLower = array_map('mb_strtolower', $newVals);
    $oldLower = array_map('mb_strtolower', $oldVals);
    $removed = [];
    foreach ($oldVals as $v) {
        if (!in_array(mb_strtolower((string)$v), $newLower, true)) {
            $removed[] = (string)$v;
        }
    }
    $added = [];
    foreach ($newVals as $v) {
        if (!in_array(mb_strtolower((string)$v), $oldLower, true)) {
            $added[] = (string)$v;
        }
    }
    if (count($removed) === 1 && count($added) === 1) {
        $map[$removed[0]] = $added[0];
    }
    return $map;
}

/**
 * Push Attributes library edits onto every product that uses them.
 *
 * @param list<array{name:string,values:list<string>,swatches?:array<string,string>}> $prev
 * @param list<array{name:string,values:list<string>,swatches?:array<string,string>}> $next
 */
function ashwa_attributes_cascade_to_products(array $prev, array $next): int
{
    $prevBy = [];
    foreach ($prev as $a) {
        $prevBy[mb_strtolower((string)($a['name'] ?? ''))] = $a;
    }
    $nextBy = [];
    foreach ($next as $a) {
        $nextBy[mb_strtolower((string)($a['name'] ?? ''))] = $a;
    }

    $nameMap = []; // oldLower => newName
    $claimed = [];
    foreach ($prev as $o) {
        $ol = mb_strtolower((string)($o['name'] ?? ''));
        if (isset($nextBy[$ol])) {
            $claimed[$ol] = true;
            continue;
        }
        $best = null;
        $bestScore = 0;
        foreach ($next as $n) {
            $nl = mb_strtolower((string)($n['name'] ?? ''));
            if (isset($claimed[$nl]) || isset($prevBy[$nl])) {
                continue;
            }
            $score = 0;
            foreach ((array)($o['values'] ?? []) as $v) {
                foreach ((array)($n['values'] ?? []) as $w) {
                    if (mb_strtolower((string)$v) === mb_strtolower((string)$w)) {
                        $score++;
                        break;
                    }
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $n;
            }
        }
        if ($best && $bestScore > 0) {
            $nameMap[$ol] = (string)$best['name'];
            $claimed[mb_strtolower((string)$best['name'])] = true;
        }
    }

    $t = ashwa_table('products');
    $rows = ashwa_fetch_all("SELECT id, options, variants FROM `{$t}` WHERE status IS NULL OR status<>'trash'");
    $touched = 0;
    foreach ($rows as $row) {
        $options = json_decode((string)($row['options'] ?? '[]'), true);
        $variants = json_decode((string)($row['variants'] ?? '[]'), true);
        if (!is_array($options) || !$options) {
            continue;
        }
        $changed = false;
        $renamedOpts = [];
        foreach ($options as $i => $o) {
            if (!is_array($o)) {
                continue;
            }
            $oname = (string)($o['name'] ?? '');
            $ol = mb_strtolower($oname);
            $mappedName = $nameMap[$ol] ?? $oname;
            $oldAttr = $prevBy[$ol] ?? ($prevBy[mb_strtolower($mappedName)] ?? null);
            $lib = $nextBy[mb_strtolower($mappedName)] ?? ($nextBy[$ol] ?? null);
            if (!$lib) {
                if ($mappedName !== $oname) {
                    $changed = true;
                    $o['name'] = $mappedName;
                }
                $renamedOpts[] = $o;
                continue;
            }
            $renames = $oldAttr ? ashwa_attr_value_rename_map(
                array_map('strval', (array)($oldAttr['values'] ?? [])),
                array_map('strval', (array)($lib['values'] ?? []))
            ) : [];
            $vals = [];
            foreach ((array)($o['values'] ?? []) as $v) {
                $v = (string)$v;
                $nv = $renames[$v] ?? $v;
                if ($nv !== $v) {
                    $changed = true;
                }
                $vals[] = $nv;
            }
            if ($mappedName !== $oname) {
                $changed = true;
            }
            $sw = is_array($o['swatches'] ?? null) ? $o['swatches'] : [];
            foreach ($renames as $from => $to) {
                if (isset($sw[$from])) {
                    $sw[$to] = $sw[$from];
                    unset($sw[$from]);
                    $changed = true;
                }
            }
            $libSw = is_array($lib['swatches'] ?? null) ? $lib['swatches'] : [];
            foreach ($vals as $v) {
                if (!empty($libSw[$v]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$libSw[$v])) {
                    $hex = strtolower((string)$libSw[$v]);
                    if (($sw[$v] ?? '') !== $hex) {
                        $sw[$v] = $hex;
                        $changed = true;
                    }
                }
            }
            $rowOpt = ['name' => $mappedName, 'values' => $vals];
            if ($sw) {
                $rowOpt['swatches'] = $sw;
            }
            $renamedOpts[] = $rowOpt;
        }

        if (is_array($variants) && $variants) {
            foreach ($variants as $vi => $vr) {
                if (!is_array($vr)) {
                    continue;
                }
                $key = (string)($vr['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                $parts = explode(' / ', $key);
                if (count($parts) !== count($renamedOpts)) {
                    continue;
                }
                $kChanged = false;
                $nextParts = [];
                foreach ($parts as $pi => $part) {
                    $opt = $renamedOpts[$pi] ?? null;
                    $oldName = (string)(($options[$pi]['name'] ?? '') ?: '');
                    $oldAttr = $prevBy[mb_strtolower($oldName)] ?? null;
                    $lib = $opt ? ($nextBy[mb_strtolower((string)$opt['name'])] ?? null) : null;
                    $renames = ($oldAttr && $lib)
                        ? ashwa_attr_value_rename_map(
                            array_map('strval', (array)($oldAttr['values'] ?? [])),
                            array_map('strval', (array)($lib['values'] ?? []))
                        )
                        : [];
                    $nv = $renames[$part] ?? $part;
                    if ($nv !== $part) {
                        $kChanged = true;
                    }
                    $nextParts[] = $nv;
                }
                if ($kChanged) {
                    $variants[$vi]['key'] = implode(' / ', $nextParts);
                    $changed = true;
                }
            }
        }

        if (!$changed) {
            continue;
        }
        ashwa_exec(
            "UPDATE `{$t}` SET options=?, variants=? WHERE id=?",
            [
                json_encode(array_values($renamedOpts), JSON_UNESCAPED_UNICODE),
                json_encode(is_array($variants) ? array_values($variants) : [], JSON_UNESCAPED_UNICODE),
                (int)$row['id'],
            ]
        );
        $touched++;
    }
    return $touched;
}
