<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$t = ashwa_table('products');
$cats = ashwa_fetch_all('SELECT * FROM `' . ashwa_table('categories') . '` ORDER BY name');
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$label = ashwa_ui_label();
$section = 'space-y-4 rounded-[1.4rem] border border-border p-4 sm:p-5';
$trashDays = ashwa_trash_retention_days();

if (($_GET['export'] ?? '') === 'xlsx') {
    ashwa_require_seller();
    $rows = ashwa_products_xlsx_rows(ashwa_fetch_all("SELECT * FROM `{$t}` ORDER BY id ASC"));
    $bin = ashwa_xlsx_build($rows, 'Products');
    $fname = 'ashwa-products-' . date('Y-m-d') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    header('Content-Length: ' . strlen($bin));
    header('Cache-Control: no-store');
    echo $bin;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'import_xlsx') {
        if (empty($_FILES['xlsx']['tmp_name']) || !is_uploaded_file($_FILES['xlsx']['tmp_name'])) {
            ashwa_flash('error', 'Choose an .xlsx file to import.');
            ashwa_redirect(ashwa_url('seller/products.php'));
        }
        $name = (string)($_FILES['xlsx']['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            ashwa_flash('error', 'Only .xlsx Excel files are supported.');
            ashwa_redirect(ashwa_url('seller/products.php'));
        }
        try {
            $parsed = ashwa_xlsx_parse((string)$_FILES['xlsx']['tmp_name']);
            $result = ashwa_products_xlsx_import($parsed);
            $parts = [];
            if (!empty($result['created'])) {
                $parts[] = $result['created'] . ' created';
            }
            if (!empty($result['updated'])) {
                $parts[] = $result['updated'] . ' updated';
            }
            if (!empty($result['skipped'])) {
                $parts[] = $result['skipped'] . ' skipped';
            }
            $msg = $parts ? ('Import done — ' . implode(', ', $parts) . '.') : 'Nothing imported.';
            $detail = [];
            foreach (array_slice($result['errors'] ?? [], 0, 8) as $err) {
                $detail[] = $err;
            }
            foreach (array_slice($result['skips'] ?? [], 0, 8) as $sk) {
                $detail[] = $sk;
            }
            if ($detail) {
                $msg .= ' ' . implode(' ', $detail);
                if ((count($result['errors'] ?? []) + count($result['skips'] ?? [])) > 8) {
                    $msg .= ' …';
                }
            }
            $flashType = (!empty($result['errors']) && empty($result['created']) && empty($result['updated']))
                ? 'error'
                : ((!empty($result['skipped']) && empty($result['created']) && empty($result['updated'])) ? 'error' : 'ok');
            ashwa_flash($flashType, $msg);
        } catch (Throwable $e) {
            ashwa_flash('error', $e->getMessage());
        }
        ashwa_redirect(ashwa_url('seller/products.php'));
    }
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = ashwa_str($_POST['name'] ?? '', 160);
        $slugRaw = trim((string)($_POST['slug'] ?? ''));
        $slug = ashwa_slug($slugRaw !== '' ? $slugRaw : $name);
        $price = (float)($_POST['price'] ?? 0);
        $compare = $_POST['compare_price'] !== '' ? (float)$_POST['compare_price'] : null;
        $desc = ashwa_str($_POST['description'] ?? '', 8000);
        $productType = ashwa_str($_POST['product_type'] ?? 'simple', 20);
        if (!in_array($productType, ashwa_product_types(), true)) {
            $productType = 'simple';
        }
        $affiliateUrl = ashwa_str($_POST['affiliate_url'] ?? '', 500) ?: null;
        $digitalFiles = ashwa_digital_files_normalize(json_decode((string)($_POST['digital_files_json'] ?? '[]'), true));
        $sizeChartRaw = ashwa_str($_POST['size_chart'] ?? '', 400);
        $sizeChart = ($sizeChartRaw !== '' && ashwa_is_size_chart_image($sizeChartRaw)) ? $sizeChartRaw : null;
        $status = !empty($_POST['status_active']) ? 'active' : 'draft';
        $featured = !empty($_POST['featured']) ? 1 : 0;
        $stock = $_POST['stock'] !== '' ? (int)$_POST['stock'] : null;
        $sku = ashwa_str($_POST['sku'] ?? '', 60) ?: null;
        $lowStock = $_POST['low_stock'] !== '' ? (int)$_POST['low_stock'] : null;
        $gstClass = preg_replace('/[^\w-]/', '', ashwa_str($_POST['gst_class'] ?? '', 40)) ?: null;
        $gstRateRaw = trim((string)($_POST['gst_rate'] ?? ''));
        $gstRate = $gstClass ? null : ($gstRateRaw === '' ? null : (float)$gstRateRaw);
        $hsn = preg_replace('/\D/', '', (string)($_POST['hsn'] ?? '')) ?: null;
        if ($hsn !== null) {
            $hsn = substr($hsn, 0, 8);
        }
        $shipW = trim((string)($_POST['ship_w'] ?? ''));
        $shipL = trim((string)($_POST['ship_l'] ?? ''));
        $shipB = trim((string)($_POST['ship_b'] ?? ''));
        $shipH = trim((string)($_POST['ship_h'] ?? ''));
        $shipBox = null;
        if ($shipW !== '' || $shipL !== '' || $shipB !== '' || $shipH !== '') {
            $shipBox = [
                'w' => $shipW !== '' ? round((float)$shipW, 3) : null,
                'l' => $shipL !== '' ? round((float)$shipL, 2) : null,
                'b' => $shipB !== '' ? round((float)$shipB, 2) : null,
                'h' => $shipH !== '' ? round((float)$shipH, 2) : null,
            ];
        }
        $video = ashwa_str($_POST['video'] ?? '', 255) ?: null;
        $relatedRaw = json_decode((string)($_POST['related_json'] ?? '[]'), true);
        $related = [];
        if (is_array($relatedRaw)) {
            foreach ($relatedRaw as $rid) {
                $rid = (int)$rid;
                if ($rid > 0 && $rid !== $id) {
                    $related[] = $rid;
                }
            }
            $related = array_values(array_unique(array_slice($related, 0, 12)));
        }
        $catIdsRaw = $_POST['category_ids'] ?? ($_POST['category_id'] ?? []);
        if (!is_array($catIdsRaw)) {
            $catIdsRaw = $catIdsRaw !== '' && $catIdsRaw !== null ? [(int)$catIdsRaw] : [];
        }
        $catIds = array_values(array_unique(array_filter(array_map('intval', $catIdsRaw))));
        $catId = $catIds[0] ?? null;
        $images = ashwa_image_keys(explode(',', (string)($_POST['images'] ?? '')));
        $optionsRaw = json_decode((string)($_POST['options_json'] ?? '[]'), true);
        $variantsRaw = json_decode((string)($_POST['variants_json'] ?? '[]'), true);
        $options = [];
        if (is_array($optionsRaw)) {
            foreach (array_slice($optionsRaw, 0, 3) as $o) {
                if (!is_array($o)) {
                    continue;
                }
                $on = ashwa_str((string)($o['name'] ?? ''), 40);
                if ($on === '') {
                    continue;
                }
                $vals = [];
                foreach ((array)($o['values'] ?? []) as $v) {
                    $v = ashwa_str((string)$v, 40);
                    if ($v !== '') {
                        $vals[] = $v;
                    }
                }
                if (!$vals) {
                    continue;
                }
                $row = ['name' => $on, 'values' => array_values(array_unique($vals))];
                $sw = [];
                foreach ((array)($o['swatches'] ?? []) as $k => $hex) {
                    if (in_array((string)$k, $row['values'], true) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$hex)) {
                        $sw[(string)$k] = strtolower((string)$hex);
                    }
                }
                if ($sw) {
                    $row['swatches'] = $sw;
                }
                $options[] = $row;
            }
        }
        $variants = [];
        if (is_array($variantsRaw)) {
            foreach ($variantsRaw as $v) {
                if (!is_array($v) || empty($v['key'])) {
                    continue;
                }
                $variants[] = [
                    'key' => ashwa_str((string)$v['key'], 120),
                    'price' => isset($v['price']) && $v['price'] !== '' && $v['price'] !== null ? (float)$v['price'] : null,
                    'stock' => isset($v['stock']) && $v['stock'] !== '' && $v['stock'] !== null ? (int)$v['stock'] : null,
                    'sku' => ashwa_str((string)($v['sku'] ?? ''), 60) ?: null,
                ];
            }
        }
        if ($productType === 'affiliate') {
            if (!$affiliateUrl || !preg_match('#^https?://#i', $affiliateUrl)) {
                ashwa_flash('error', 'Enter a full affiliate link starting with https://');
                ashwa_redirect(ashwa_url('seller/products.php' . ($id ? '?edit=' . $id : '?new=1')));
            }
            $options = [];
            $variants = [];
            $stock = null;
            $lowStock = null;
            $shipBox = null;
            $digitalFiles = [];
        } elseif ($productType === 'digital') {
            $options = [];
            $variants = [];
            $affiliateUrl = null;
            $shipBox = null;
            $stock = null; // unlimited / not tracked like Woo downloadable
            $lowStock = null;
            if (!$digitalFiles) {
                ashwa_flash('error', 'Add at least one downloadable file (PDF, ZIP, DOC, video…).');
                ashwa_redirect(ashwa_url('seller/products.php' . ($id ? '?edit=' . $id : '?new=1')));
            }
        } elseif ($productType === 'simple') {
            $options = [];
            $variants = [];
            $affiliateUrl = null;
            $digitalFiles = [];
        } else {
            // variable
            $affiliateUrl = null;
            $digitalFiles = [];
            if (!$options) {
                $productType = 'simple';
            }
            if ($variants) {
                $stock = null; // tracked per variant
            }
        }
        $digitalJson = $digitalFiles ? ashwa_digital_files_json($digitalFiles) : null;

        if (strlen($name) < 2) {
            ashwa_flash('error', 'Enter a product name.');
            ashwa_redirect(ashwa_url('seller/products.php' . ($id ? '?edit=' . $id : '?new=1')));
        }
        $optJson = json_encode($options, JSON_UNESCAPED_UNICODE);
        $varJson = json_encode($variants, JSON_UNESCAPED_UNICODE);
        $relJson = json_encode($related, JSON_UNESCAPED_UNICODE);
        $boxJson = $shipBox ? json_encode($shipBox, JSON_UNESCAPED_UNICODE) : null;
        if ($id) {
            $oldSlug = (string)(ashwa_fetch("SELECT slug FROM `{$t}` WHERE id=?", [$id])['slug'] ?? '');
            if ($oldSlug !== '' && $oldSlug !== $slug && function_exists('ashwa_url_redirect_add')) {
                ashwa_url_redirect_add('p/' . $oldSlug, 'p/' . $slug);
            }
            ashwa_exec("UPDATE `{$t}` SET category_id=?, name=?, slug=?, description=?, price=?, compare_price=?, sku=?, gst_rate=?, gst_class=?, hsn=?, ship_box=?, stock=?, low_stock=?, images=?, video=?, options=?, variants=?, related=?, status=?, featured=?, product_type=?, affiliate_url=?, size_chart=?, digital_files=? WHERE id=?", [
                $catId, $name, $slug, $desc, $price, $compare, $sku, $gstRate, $gstClass, $hsn, $boxJson, $stock, $lowStock, json_encode($images), $video, $optJson, $varJson, $relJson, $status, $featured, $productType, $affiliateUrl, $sizeChart, $digitalJson, $id,
            ]);
            ashwa_product_set_categories($id, $catIds);
        } else {
            $base = $slug;
            $i = 1;
            while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=?", [$slug])) {
                $slug = $base . '-' . $i++;
            }
            ashwa_exec("INSERT INTO `{$t}` (category_id, name, slug, description, price, compare_price, sku, gst_rate, gst_class, hsn, ship_box, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [
                $catId, $name, $slug, $desc, $price, $compare, $sku, $gstRate, $gstClass, $hsn, $boxJson, $stock, $lowStock, json_encode($images), $video, $optJson, $varJson, $relJson, $status, $featured, $productType, $affiliateUrl, $sizeChart, $digitalJson,
            ]);
            $newId = (int)ashwa_db()->lastInsertId();
            ashwa_product_set_categories($newId, $catIds);
        }
        ashwa_flash('ok', 'Product saved.');
        ashwa_redirect(ashwa_url('seller/products.php'));
    }
    if ($action === 'duplicate') {
        $srcId = (int)($_POST['id'] ?? 0);
        $newId = ashwa_product_duplicate($srcId);
        if ($newId > 0) {
            ashwa_flash('ok', 'Duplicate created as Draft.');
            ashwa_redirect(ashwa_url('seller/products.php?edit=' . $newId));
        }
        ashwa_flash('error', 'Could not duplicate product.');
        ashwa_redirect(ashwa_url('seller/products.php'));
    }
    if ($action === 'delete' || $action === 'trash') {
        $delId = (int)$_POST['id'];
        ashwa_product_trash($delId);
        ashwa_flash('ok', 'Moved to Trash. Permanent delete after ' . $trashDays . ' days — restore anytime before then.');
        ashwa_redirect(ashwa_url('seller/products.php?chip=trash'));
    }
    if ($action === 'restore') {
        $rid = (int)($_POST['id'] ?? 0);
        if (ashwa_product_restore($rid)) {
            ashwa_flash('ok', 'Restored as Draft.');
        }
        ashwa_redirect(ashwa_url('seller/products.php'));
    }
    if ($action === 'force_delete') {
        $fid = (int)($_POST['id'] ?? 0);
        ashwa_product_force_delete($fid);
        ashwa_flash('ok', 'Permanently deleted.');
        ashwa_redirect(ashwa_url('seller/products.php?chip=trash'));
    }
    if ($action === 'quick') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            if (($_POST['field'] ?? '') === 'status') {
                $st = ($_POST['status'] ?? '') === 'draft' ? 'draft' : 'active';
                ashwa_exec("UPDATE `{$t}` SET status=? WHERE id=?", [$st, $id]);
            }
            if (($_POST['field'] ?? '') === 'featured') {
                ashwa_exec('UPDATE `' . $t . '` SET featured=? WHERE id=?', [!empty($_POST['featured']) ? 1 : 0, $id]);
            }
        }
        ashwa_redirect(ashwa_url('seller/products.php'));
    }
    if ($action === 'bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $bulk = ashwa_str($_POST['bulk'] ?? '', 40);
        if (!$ids) {
            ashwa_flash('error', 'Select at least one product.');
            ashwa_redirect(ashwa_url('seller/products.php'));
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $n = count($ids);
        if ($bulk === 'status_active') {
            ashwa_exec("UPDATE `{$t}` SET status='active', trashed_at=NULL WHERE id IN ({$ph}) AND status<>'trash'", $ids);
            ashwa_flash('ok', $n . ' product' . ($n === 1 ? '' : 's') . ' set to Live.');
        } elseif ($bulk === 'status_draft') {
            ashwa_exec("UPDATE `{$t}` SET status='draft', trashed_at=NULL WHERE id IN ({$ph}) AND status<>'trash'", $ids);
            ashwa_flash('ok', $n . ' product' . ($n === 1 ? '' : 's') . ' set to Draft.');
        } elseif ($bulk === 'feature_on') {
            ashwa_exec("UPDATE `{$t}` SET featured=1 WHERE id IN ({$ph}) AND status<>'trash'", $ids);
            ashwa_flash('ok', $n . ' product' . ($n === 1 ? '' : 's') . ' featured on home.');
        } elseif ($bulk === 'feature_off') {
            ashwa_exec("UPDATE `{$t}` SET featured=0 WHERE id IN ({$ph})", $ids);
            ashwa_flash('ok', $n . ' product' . ($n === 1 ? '' : 's') . ' unfeatured.');
        } elseif ($bulk === 'category') {
            $bulkCats = $_POST['bulk_categories'] ?? [];
            if (!is_array($bulkCats)) {
                $one = trim((string)($_POST['bulk_category'] ?? ''));
                $bulkCats = $one !== '' ? [(int)$one] : [];
            }
            $bulkCats = array_values(array_unique(array_filter(array_map('intval', $bulkCats))));
            foreach ($ids as $pid) {
                ashwa_product_set_categories($pid, $bulkCats);
            }
            ashwa_flash('ok', 'Categories updated for ' . $n . ' product' . ($n === 1 ? '' : 's') . '.');
        } elseif ($bulk === 'trash' || $bulk === 'delete') {
            foreach ($ids as $delId) {
                ashwa_product_trash($delId);
            }
            ashwa_flash('ok', $n . ' product' . ($n === 1 ? '' : 's') . ' moved to Trash.');
            ashwa_redirect(ashwa_url('seller/products.php?chip=trash'));
        } elseif ($bulk === 'restore') {
            $restored = 0;
            foreach ($ids as $rid) {
                if (ashwa_product_restore($rid)) {
                    $restored++;
                }
            }
            ashwa_flash('ok', $restored . ' restored as Draft.');
        } elseif ($bulk === 'force_delete') {
            foreach ($ids as $fid) {
                ashwa_product_force_delete($fid);
            }
            ashwa_flash('ok', $n . ' permanently deleted.');
            ashwa_redirect(ashwa_url('seller/products.php?chip=trash'));
        } else {
            ashwa_flash('error', 'Pick a bulk action.');
        }
        ashwa_redirect(ashwa_url('seller/products.php'));
    }
}

try {
    ashwa_purge_trashed_products();
} catch (Throwable) {
}

$edit = null;
$panelOpen = false;
if (isset($_GET['edit'])) {
    $edit = ashwa_fetch("SELECT * FROM `{$t}` WHERE id=?", [(int)$_GET['edit']]);
    $panelOpen = (bool)$edit;
}
if (isset($_GET['new'])) {
    $edit = ['id' => 0, 'status' => 'active', 'featured' => 0];
    $panelOpen = true;
}
$products = ashwa_fetch_all("SELECT p.*, c.name cat_name FROM `{$t}` p LEFT JOIN `" . ashwa_table('categories') . '` c ON c.id=p.category_id ORDER BY p.id DESC');
$catMap = ashwa_products_category_map(array_map(static fn($p) => (int)$p['id'], $products));
$catNameById = [];
foreach ($cats as $c) {
    $catNameById[(int)$c['id']] = (string)$c['name'];
}

$stockInfo = static function (array $p): array {
    $threshold = isset($p['low_stock']) && $p['low_stock'] !== null && $p['low_stock'] !== '' ? (int)$p['low_stock'] : 5;
    $variants = json_decode($p['variants'] ?? '[]', true) ?: [];
    if (is_array($variants) && $variants) {
        $tracked = array_values(array_filter($variants, static fn($v) => is_array($v) && array_key_exists('stock', $v) && $v['stock'] !== null));
        if (!$tracked) {
            return ['total' => null, 'state' => 'untracked', 'variants' => count($variants)];
        }
        $total = array_sum(array_map(static fn($v) => (int)$v['stock'], $tracked));
        if ($total === 0) {
            return ['total' => 0, 'state' => 'out', 'variants' => count($variants)];
        }
        if ($total <= $threshold) {
            return ['total' => $total, 'state' => 'low', 'variants' => count($variants)];
        }
        return ['total' => $total, 'state' => 'ok', 'variants' => count($variants)];
    }
    if ($p['stock'] === null || $p['stock'] === '') {
        return ['total' => null, 'state' => 'untracked', 'variants' => 0];
    }
    $total = (int)$p['stock'];
    if ($total === 0) {
        return ['total' => 0, 'state' => 'out', 'variants' => 0];
    }
    if ($total <= $threshold) {
        return ['total' => $total, 'state' => 'low', 'variants' => 0];
    }
    return ['total' => $total, 'state' => 'ok', 'variants' => 0];
};
$stockBadge = [
    'ok' => 'bg-emerald-500/10 text-emerald-600',
    'low' => 'bg-amber-500/15 text-amber-700',
    'out' => 'bg-red-500/10 text-red-600',
    'untracked' => 'bg-foreground/5 text-muted',
];
$stockLabel = static function (array $s): string {
    if ($s['state'] === 'untracked') {
        return 'Not tracked';
    }
    if ($s['state'] === 'out') {
        return 'Out of stock';
    }
    return $s['total'] . ' in stock' . ($s['state'] === 'low' ? ' · low' : '');
};

$clientProducts = array_map(static function (array $p) use ($stockInfo, $stockLabel, $catMap, $catNameById, $trashDays): array {
    $imgs = ashwa_image_keys($p['images'] ?? '[]');
    $s = $stockInfo($p);
    $vc = (int)($s['variants'] ?? 0);
    $cids = $catMap[(int)$p['id']] ?? [];
    if (!$cids && !empty($p['category_id'])) {
        $cids = [(int)$p['category_id']];
    }
    $cnames = [];
    foreach ($cids as $cid) {
        if (isset($catNameById[$cid])) {
            $cnames[] = $catNameById[$cid];
        }
    }
    return [
        'id' => (int)$p['id'],
        'name' => (string)$p['name'],
        'slug' => (string)$p['slug'],
        'sku' => $p['sku'] ?? null,
        'price' => (float)$p['price'],
        'compare_price' => $p['compare_price'] !== null ? (float)$p['compare_price'] : null,
        'stock' => $s['total'],
        'status' => (string)$p['status'],
        'featured' => (bool)$p['featured'],
        'cat_name' => $cnames ? implode(', ', $cnames) : ($p['cat_name'] ?? null),
        'category_id' => $cids[0] ?? ($p['category_id'] !== null ? (int)$p['category_id'] : null),
        'category_ids' => $cids,
        'trashed_at' => $p['trashed_at'] ?? null,
        'trash_left' => ($p['status'] ?? '') === 'trash' ? ashwa_product_trash_time_left_label($p['trashed_at'] ?? null, $trashDays) : null,
        'trash_secs' => ($p['status'] ?? '') === 'trash' ? ashwa_product_trash_seconds_left($p['trashed_at'] ?? null, $trashDays) : null,
        'images' => $imgs,
        'thumb' => $imgs ? ashwa_media_url($imgs[0]) : null,
        'stock_state' => $s['state'],
        'stock_label' => $stockLabel($s),
        'variants' => $vc,
        'view' => ashwa_url('p/' . $p['slug']),
    ];
}, $products);

$attrLibrary = ashwa_option('store_attributes', []);
if (!is_array($attrLibrary)) {
    $attrLibrary = [];
}

$editBox = ['w' => '', 'l' => '', 'b' => '', 'h' => ''];
if (is_array($edit) && !empty($edit['ship_box'])) {
    $rawBox = is_string($edit['ship_box']) ? (json_decode($edit['ship_box'], true) ?: []) : (array)$edit['ship_box'];
    foreach (['w', 'l', 'b', 'h'] as $k) {
        if (isset($rawBox[$k]) && $rawBox[$k] !== null && $rawBox[$k] !== '') {
            $editBox[$k] = (string)$rawBox[$k];
        }
    }
}
$editRelated = [];
if (is_array($edit) && !empty($edit['related'])) {
    $rawRel = is_string($edit['related']) ? (json_decode($edit['related'], true) ?: []) : (array)$edit['related'];
    $editRelated = array_values(array_filter(array_map('intval', $rawRel)));
}
$editGstClass = (is_array($edit) && !empty($edit['gst_class'])) ? (string)$edit['gst_class'] : '';
$editGst = $editGstClass !== ''
    ? ''
    : ((is_array($edit) && array_key_exists('gst_rate', $edit) && $edit['gst_rate'] !== null && $edit['gst_rate'] !== '')
        ? (string)(0 + (float)$edit['gst_rate'])
        : '');
$gstClasses = ashwa_gst_classes_clean((ashwa_store_settings()['tax']['classes'] ?? []) ?: []);
$editId = is_array($edit) ? (int)($edit['id'] ?? 0) : 0;
$relatedPicker = array_map(static function (array $p): array {
    $imgs = ashwa_image_keys($p['images'] ?? '[]');
    return [
        'id' => (int)$p['id'],
        'name' => (string)$p['name'],
        'sku' => $p['sku'] ?? null,
        'price' => (float)$p['price'],
        'thumb' => $imgs ? ashwa_media_url($imgs[0]) : null,
    ];
}, array_values(array_filter($products, static fn($p) => (int)$p['id'] !== $editId)));

$counts = ['all' => 0, 'active' => 0, 'draft' => 0, 'archived' => 0, 'trash' => 0, 'low' => 0, 'out' => 0];
foreach ($products as $p) {
    $status = (string)($p['status'] ?? '');
    if ($status === 'trash') {
        $counts['trash']++;
        continue;
    }
    if ($status === 'archived') {
        $counts['archived']++;
        continue;
    }
    $counts['all']++;
    if ($status === 'active') {
        $counts['active']++;
    }
    if ($status === 'draft') {
        $counts['draft']++;
    }
    $st = $stockInfo($p)['state'];
    if ($st === 'low') {
        $counts['low']++;
    }
    if ($st === 'out') {
        $counts['out']++;
    }
}
$editCatIds = [];
if (is_array($edit) && (int)($edit['id'] ?? 0) > 0) {
    $editCatIds = ashwa_product_category_ids((int)$edit['id']);
} elseif (is_array($edit) && !empty($edit['category_id'])) {
    $editCatIds = [(int)$edit['category_id']];
}
$initialChip = ashwa_str($_GET['chip'] ?? 'all', 20);
if (!in_array($initialChip, ['all', 'active', 'draft', 'archived', 'trash', 'low', 'out'], true)) {
    $initialChip = 'all';
}

ob_start();
$alertIcon = ashwa_icon('alert-triangle', 'size-3.5');
$exportCount = (int)$counts['all'];
?>
<style>
  [data-xlsx-wrap] { position: relative; }
  [data-xlsx-panel] {
    position: absolute;
    right: 0;
    top: calc(100% + 8px);
    z-index: 40;
    width: min(320px, calc(100vw - 2rem));
    max-width: calc(100vw - 1.5rem);
    background: #fff;
    color: #111;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    box-shadow: 0 12px 32px -12px rgba(0,0,0,.28);
    padding: 12px;
  }
  @media (max-width: 480px) {
    [data-xlsx-wrap] { position: static; }
    [data-xlsx-panel] {
      position: fixed;
      left: 0.75rem;
      right: 0.75rem;
      top: auto;
      bottom: 5.5rem;
      width: auto;
      max-width: none;
      z-index: 60;
    }
  }
  [data-xlsx-panel][hidden] { display: none !important; }
  [data-xlsx-panel] a.xlsx-export {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 10px 12px; border-radius: 8px; border: 1px solid #e5e7eb;
    background: #fafafa; color: #111; font-size: 13px; font-weight: 700; text-decoration: none;
  }
  [data-xlsx-panel] a.xlsx-export:hover { background: #f3f4f6; border-color: #d1d5db; }
  [data-xlsx-panel] .xlsx-import-label {
    display: block; margin-top: 10px; font-size: 11px; font-weight: 700;
    letter-spacing: .04em; text-transform: uppercase; color: #6b7280;
  }
  [data-xlsx-panel] .xlsx-file-row {
    margin-top: 6px; display: flex; flex-direction: column; gap: 8px;
  }
  [data-xlsx-panel] input[type=file] {
    width: 100%; font-size: 12px; color: #111;
  }
  [data-xlsx-panel] button[type=submit] {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    width: 100%; height: 36px; border-radius: 8px; border: 0;
    background: #111; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer;
  }
  [data-xlsx-panel] button[type=submit]:hover { background: #222; }
  [data-xlsx-panel] .xlsx-hint {
    margin-top: 8px; font-size: 11px; line-height: 1.4; color: #6b7280;
  }
  [data-prod-desktop] { display: none; }
  [data-prod-mobile] { display: block; }
  @media (min-width: 768px) {
    [data-prod-desktop] { display: block; }
    [data-prod-mobile] { display: none !important; }
  }
  [data-prod-desktop][hidden],
  [data-prod-mobile][hidden] { display: none !important; }
  [data-prod-mobile] .ashwa-prod-mcard {
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--card, #fff);
    padding: 12px;
  }
  [data-prod-mobile] .ashwa-prod-mthumb {
    width: 64px; height: 64px; border-radius: 10px; overflow: hidden;
    background: color-mix(in oklab, var(--foreground) 5%, transparent); flex-shrink: 0;
  }
  [data-prod-mobile] .ashwa-prod-mthumb img {
    width: 100%; height: 100%; object-fit: cover; display: block;
  }
</style>
<div data-products-panel>
  <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Products</h1>
      <p class="mt-1 text-sm text-muted"><?= (int)$counts['all'] ?> in catalog<?= $counts['archived'] ? ' · ' . (int)$counts['archived'] . ' archived' : '' ?><?= $counts['trash'] ? ' · ' . (int)$counts['trash'] . ' in Trash' : '' ?></p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <div data-xlsx-wrap>
        <button type="button" data-xlsx-open class="inline-flex h-10 items-center gap-2 rounded-full border border-border bg-background px-3.5 text-sm font-bold text-foreground transition hover:bg-foreground/[.04]">
          <?= ashwa_icon('file', 'size-3.5') ?>
          Excel
          <?= ashwa_icon('chevron-down', 'size-3.5 text-muted') ?>
        </button>
        <div data-xlsx-panel hidden>
          <a class="xlsx-export" href="<?= e(ashwa_url('seller/products.php?export=xlsx')) ?>">
            <span>Export <?= (int)$exportCount ?> product<?= $exportCount === 1 ? '' : 's' ?></span>
            <span><?= ashwa_icon('download', 'size-3.5') ?></span>
          </a>
          <form method="post" enctype="multipart/form-data" data-xlsx-import>
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="import_xlsx">
            <label class="xlsx-import-label" for="ashwa-xlsx-file">Import .xlsx</label>
            <div class="xlsx-file-row">
              <input id="ashwa-xlsx-file" type="file" name="xlsx" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required data-xlsx-file>
              <button type="submit">Upload &amp; import</button>
            </div>
            <p class="xlsx-hint">Matches by ID or SKU. Categories created if missing. Remote image URLs are downloaded into uploads (Woo-style).</p>
          </form>
        </div>
      </div>
      <a href="<?= e(ashwa_url('seller/products.php?new=1')) ?>" class="<?= e($btnDark) ?> hidden shrink-0 sm:inline-flex"><?= ashwa_icon('plus', 'size-4') ?> Add product</a>
    </div>
  </div>
  <?= ashwa_seller_flash() ?>

  <div class="<?= e($card) ?> space-y-3 p-3 sm:p-4">
    <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center">
      <div class="relative min-w-0 flex-1">
        <?= ashwa_icon('search', 'pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted') ?>
        <input type="search" data-prod-q placeholder="Search name or SKU…" class="h-11 w-full rounded-xl border border-border bg-background pr-4 pl-10 text-sm outline-none transition placeholder:text-muted focus:border-foreground/25">
      </div>
      <div class="flex flex-wrap gap-2 lg:shrink-0">
        <select data-prod-cat class="h-11 min-w-0 flex-1 rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-foreground/25 sm:w-44 sm:flex-none">
          <option value="all">All categories</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <select data-prod-sort class="h-11 min-w-0 flex-1 rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-foreground/25 sm:w-44 sm:flex-none">
          <option value="new">Newest</option>
          <option value="name">Name A–Z</option>
          <option value="price">Price ↑</option>
          <option value="stock">Stock (low first)</option>
        </select>
      </div>
    </div>
    <div class="flex gap-1 overflow-x-auto border-t border-border pt-3 [scrollbar-width:none]" role="tablist" aria-label="Product filters">
      <?php
      $chips = [['all', 'All'], ['active', 'Live'], ['draft', 'Draft'], ['archived', 'Archived'], ['trash', 'Trash'], ['low', 'Low stock'], ['out', 'Out of stock']];
      foreach ($chips as [$k, $lab]): ?>
        <button type="button" role="tab" data-prod-chip="<?= e($k) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-[13px] font-semibold text-muted transition hover:bg-foreground/5 hover:text-foreground">
          <?php if ($k === 'out' || $k === 'low'): ?><span data-prod-chip-warn class="<?= $k === 'out' ? 'text-red-500' : 'text-amber-500' ?>"><?= $alertIcon ?></span><?php endif; ?>
          <span><?= e($lab) ?></span>
          <span data-prod-chip-count class="rounded-md bg-foreground/5 px-1.5 py-0.5 text-[11px] font-bold tabular-nums text-muted"><?= (int)$counts[$k] ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </div>

  <form method="post" data-prod-bulk-form class="mt-3 hidden" id="prod-bulk-form">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="bulk">
    <div class="<?= e($card) ?> space-y-3 p-3 sm:p-3.5">
      <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
        <p class="text-sm font-semibold" data-prod-bulk-count>0 selected</p>
        <select name="bulk" data-prod-bulk-action class="h-10 min-w-0 flex-1 rounded-xl border border-border bg-background px-3 text-sm outline-none sm:max-w-[15rem] sm:flex-none">
          <option value="">Bulk actions</option>
          <option value="status_active">Set to Live</option>
          <option value="status_draft">Set to Draft</option>
          <option value="feature_on">Feature on home</option>
          <option value="feature_off">Remove from home</option>
          <option value="category">Set categories…</option>
          <option value="trash">Move to Trash</option>
          <option value="restore">Restore from Trash</option>
          <option value="force_delete">Delete permanently</option>
        </select>
        <button type="submit" class="<?= e($btnDark) ?> h-10 px-4 text-sm">Apply</button>
        <button type="button" data-prod-bulk-clear class="<?= e($btnLight) ?> h-10 px-4 text-sm">Clear</button>
      </div>
      <div data-prod-bulk-cat class="hidden rounded-xl border border-border bg-background p-3">
        <p class="mb-2 text-[12px] font-semibold text-muted">Replace categories with:</p>
        <div class="flex max-h-40 flex-wrap gap-2 overflow-y-auto">
          <?php foreach ($cats as $c): ?>
            <label class="inline-flex items-center gap-2 rounded-full border border-border px-3 py-1.5 text-[13px] font-semibold">
              <input type="checkbox" name="bulk_categories[]" value="<?= (int)$c['id'] ?>" class="size-3.5 accent-foreground"> <?= e($c['name']) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div data-prod-bulk-ids></div>
    </div>
  </form>

  <div data-prod-empty class="<?= e($card) ?> mt-5 hidden p-10 text-center">
    <?= ashwa_icon('package', 'mx-auto size-8 text-muted') ?>
    <p class="mt-3 font-semibold" data-prod-empty-title>Add your first product</p>
    <p class="mt-1 text-sm text-muted">Photos, price, sizes/colours — it takes a minute.</p>
    <a href="<?= e(ashwa_url('seller/products.php?new=1')) ?>" class="<?= e($btnDark) ?> mt-5 inline-flex"><?= ashwa_icon('plus', 'size-4') ?> Add product</a>
  </div>

  <div class="<?= e($card) ?> mt-5 overflow-x-auto" data-prod-desktop>
    <table class="w-full text-sm">
      <thead>
        <tr class="border-b border-border bg-foreground/[.02] text-left text-[11px] font-bold tracking-wider text-muted uppercase">
          <th class="w-12 px-3 py-3">
            <label class="inline-flex cursor-pointer items-center justify-center">
              <input type="checkbox" data-prod-select-all class="size-4 rounded border-border accent-foreground" aria-label="Select all">
            </label>
          </th>
          <th class="px-2 py-3">Product</th>
          <th class="px-3 py-3">Price</th>
          <th class="px-3 py-3">Stock</th>
          <th class="px-3 py-3">Status</th>
          <th class="px-3 py-3 text-center">Home</th>
          <th class="px-3 py-3"></th>
        </tr>
      </thead>
      <tbody data-prod-tbody></tbody>
    </table>
  </div>

  <div class="mt-4 space-y-3" data-prod-mobile></div>

  <a href="<?= e(ashwa_url('seller/products.php?new=1')) ?>" aria-label="Add product" class="fixed right-5 bottom-24 z-30 grid size-14 place-items-center rounded-full bg-foreground text-background shadow-2xl sm:hidden"><?= ashwa_icon('plus', 'size-6') ?></a>

  <div class="fixed inset-0 z-[80] flex justify-end bg-black/40 backdrop-blur-[2px] animate-[fadeIn_.2s_ease] <?= $panelOpen ? '' : 'hidden' ?>" data-prod-overlay>
    <!-- Square/sharp shell (orders panel parity) — no sm:rounded-l -->
    <div data-prod-panel class="flex h-full w-full animate-[slideInRight_.32s_cubic-bezier(.2,.8,.2,1)] flex-col rounded-none bg-background shadow-[-30px_0_80px_-20px_rgba(0,0,0,.35)] sm:max-w-2xl sm:border-l sm:border-border">
      <header class="flex items-center gap-3 border-b border-border px-4 py-3">
        <a href="<?= e(ashwa_url('seller/products.php')) ?>" aria-label="Close" class="grid size-10 place-items-center rounded-full hover:bg-foreground/5"><span class="sm:hidden"><?= ashwa_icon('chevron-left', 'size-5') ?></span><span class="hidden sm:grid"><?= ashwa_icon('x', 'size-5') ?></span></a>
        <h2 class="flex-1 font-display text-lg font-bold"><?= $edit && (int)($edit['id'] ?? 0) ? 'Edit product' : 'New product' ?></h2>
        <?php if ($edit && (int)($edit['id'] ?? 0)): ?>
          <?php if (($edit['status'] ?? '') === 'trash'): ?>
            <form method="post" class="inline">
              <?= ashwa_csrf_field() ?>
              <input type="hidden" name="action" value="restore">
              <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
              <button type="submit" class="rounded-full border border-border px-3 py-2 text-xs font-semibold">Restore</button>
            </form>
            <form method="post" onsubmit="return confirm('Delete forever? This cannot be undone.')" class="inline">
              <?= ashwa_csrf_field() ?>
              <input type="hidden" name="action" value="force_delete">
              <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
              <button type="submit" aria-label="Delete forever" class="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10"><?= ashwa_icon('trash-2', 'size-4.5') ?></button>
            </form>
          <?php else: ?>
            <form method="post" onsubmit="return confirm('Move this product to Trash?\n\nIt stays recoverable for 30 days. Orders keep their item snapshot.')" class="inline">
              <?= ashwa_csrf_field() ?>
              <input type="hidden" name="action" value="trash">
              <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
              <button type="submit" aria-label="Move to Trash" class="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10"><?= ashwa_icon('trash-2', 'size-4.5') ?></button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </header>
      <div class="flex-1 space-y-4 overflow-y-auto px-4 py-5 sm:px-6" data-prod-scroll>
        <form method="post" id="prod-form" class="space-y-4">
          <?= ashwa_csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
          <?php
            $editType = (string)($edit['product_type'] ?? '');
            $optsGuess = json_decode($edit['options'] ?? '[]', true);
            $varsGuess = json_decode($edit['variants'] ?? '[]', true);
            $hasOpts = is_array($optsGuess) && count($optsGuess) > 0;
            $hasVars = is_array($varsGuess) && count($varsGuess) > 0;
            // Affiliate/digital stick; otherwise options/variants mean Variable (even if DB still says simple).
            if ($editType === 'affiliate' || $editType === 'digital') {
                // keep
            } elseif ($hasOpts || $hasVars) {
                $editType = 'variable';
            } elseif (!in_array($editType, ashwa_product_types(), true)) {
                $editType = 'simple';
            }
            $editDigitalFiles = ashwa_digital_files_normalize($edit['digital_files'] ?? '[]');
          ?>
          <div class="<?= e($section) ?>">
            <div>
              <p class="font-display text-[15px] font-bold">Product type</p>
              <p class="text-xs text-muted">Pick how shoppers buy this item. You can change it later.</p>
            </div>
            <input type="hidden" name="product_type" id="prod-type" value="<?= e($editType) ?>">
            <div class="grid gap-2 sm:grid-cols-2" data-prod-type-chips>
              <?php
                $typeCards = [
                  ['simple', 'Simple', 'One price, one stock. Everyday products.'],
                  ['variable', 'Variable', 'Sizes or colours — each combo has its own stock.'],
                  ['digital', 'Digital', 'PDF, ZIP, video… instant download after payment. Qty always 1.'],
                  ['affiliate', 'Affiliate', 'External buy link. No cart on your store.'],
                ];
                foreach ($typeCards as [$tid, $tlab, $tsub]):
              ?>
                <button type="button" data-type="<?= e($tid) ?>" class="rounded-2xl border px-3.5 py-3.5 text-left <?= $editType === $tid ? 'border-foreground bg-foreground text-background shadow-sm' : 'border-border text-foreground' ?>">
                  <span class="block text-[13px] font-extrabold tracking-wide"><?= e($tlab) ?></span>
                  <span class="mt-1 block text-[11px] leading-snug <?= $editType === $tid ? 'text-background/75' : 'text-muted' ?>"><?= e($tsub) ?></span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="<?= e($section) ?>">
            <div><p class="font-display text-[15px] font-bold">Basics</p></div>
            <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Product name</span><input name="name" data-prod-name required value="<?= e($edit['name'] ?? '') ?>" placeholder="e.g. Cotton Kurta Set" class="<?= e($input) ?>"></label>
            <div class="grid grid-cols-2 gap-3">
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Price (₹)</span><input name="price" type="number" step="0.01" required value="<?= e((string)($edit['price'] ?? '')) ?>" placeholder="999" class="<?= e($input) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">MRP (₹)</span><span class="mt-1.5 block text-xs text-muted">Shown struck-through</span><input name="compare_price" type="number" step="0.01" value="<?= e((string)($edit['compare_price'] ?? '')) ?>" placeholder="1499" class="<?= e($input) ?>"></label>
            </div>
            <label class="block" data-affiliate-row <?= $editType === 'affiliate' ? '' : 'hidden' ?>><span class="mb-1.5 block text-[13px] font-semibold">Affiliate / buy link</span><input name="affiliate_url" value="<?= e((string)($edit['affiliate_url'] ?? '')) ?>" placeholder="https://…" class="<?= e($input) ?>"><span class="mt-1.5 block text-xs text-muted">Shoppers leave your store and buy on this URL</span></label>
            <div class="space-y-2" data-digital-row <?= $editType === 'digital' ? '' : 'hidden' ?>>
              <input type="hidden" name="digital_files_json" id="digital-files-json" value="<?= e(json_encode($editDigitalFiles ?? [], JSON_UNESCAPED_UNICODE)) ?>">
              <span class="mb-1.5 block text-[13px] font-semibold">Downloadable files</span>
              <p class="text-xs text-muted">PDF, ZIP, DOC, TXT or video — customers get secure links after payment (COD / paid / UTR verified). Quantity is always 1.</p>
              <ul class="mt-2 space-y-2" data-digital-list></ul>
              <div class="flex flex-wrap gap-2 pt-1">
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-border px-4 py-2 text-sm font-semibold hover:bg-foreground/[.03]">
                  <?= ashwa_icon('upload', 'size-4') ?> Upload file
                  <input type="file" class="sr-only" data-digital-upload accept=".pdf,.zip,.doc,.docx,.txt,.mp4,.webm,.mov,application/pdf,application/zip,video/*">
                </label>
                <button type="button" data-digital-library class="inline-flex items-center gap-2 rounded-full border border-border px-4 py-2 text-sm font-semibold hover:bg-foreground/[.03]"><?= ashwa_icon('images', 'size-4') ?> From media library</button>
              </div>
              <p class="hidden text-xs text-red-500" data-digital-err></p>
            </div>
            <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Description</span><textarea name="description" rows="4" placeholder="Fabric, fit, care, what's included…" class="<?= e($input) ?> resize-y"><?= e($edit['description'] ?? '') ?></textarea></label>
            <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Slug</span><input name="slug" value="<?= e($edit['slug'] ?? '') ?>" placeholder="auto" class="<?= e($input) ?>"></label>
            <div data-prod-cats data-csrf="<?= e(ashwa_csrf_token()) ?>" data-api="<?= e(ashwa_web_path('api/categories')) ?>">
              <span class="mb-1.5 block text-[13px] font-semibold">Categories</span>
              <p class="mb-2 text-xs text-muted">Pick one or more. First selected is the primary for filters. Or create a new one here.</p>
              <div class="flex flex-wrap gap-2" data-prod-cat-list>
                <?php if (!$cats): ?>
                  <p class="text-sm text-muted" data-prod-cat-empty>No categories yet — type a name below to create one.</p>
                <?php endif; ?>
                <?php
                  $catById = [];
                  foreach ($cats as $crow) {
                      $catById[(int)$crow['id']] = $crow;
                  }
                  foreach ($cats as $c):
                    $on = in_array((int)$c['id'], $editCatIds, true);
                    $pid = !empty($c['parent_id']) ? (int)$c['parent_id'] : 0;
                    $chipName = $c['name'];
                    if ($pid && isset($catById[$pid])) {
                        $chipName = $catById[$pid]['name'] . ' › ' . $c['name'];
                    }
                ?>
                  <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-2 text-[13px] font-semibold <?= $on ? 'border-foreground bg-foreground text-background' : 'border-border text-muted' ?>">
                    <input type="checkbox" name="category_ids[]" value="<?= (int)$c['id'] ?>" class="sr-only" <?= $on ? 'checked' : '' ?> onchange="this.parentElement.className='inline-flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-2 text-[13px] font-semibold '+(this.checked?'border-foreground bg-foreground text-background':'border-border text-muted')">
                    <?= e($chipName) ?>
                  </label>
                <?php endforeach; ?>
              </div>
              <?php
                $catTops = array_values(array_filter($cats, static fn($c) => empty($c['parent_id'])));
              ?>
              <div class="mt-3 flex flex-col gap-2 rounded-2xl bg-foreground/[.03] p-2.5 sm:flex-row sm:flex-wrap sm:items-center">
                <input type="text" data-prod-cat-name maxlength="80" placeholder="New category name" class="<?= e($input) ?> !py-2.5 min-w-0 flex-1">
                <select data-prod-cat-parent class="<?= e($input) ?> !py-2.5 sm:w-52">
                  <option value="">Main category</option>
                  <?php foreach ($catTops as $trow): ?>
                    <option value="<?= (int)$trow['id'] ?>">Inside “<?= e($trow['name']) ?>”</option>
                  <?php endforeach; ?>
                </select>
                <button type="button" data-prod-cat-add class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-4 py-2.5 text-sm font-semibold hover:bg-foreground/[.03]"><?= ashwa_icon('plus', 'size-4') ?> Add category</button>
              </div>
              <p class="mt-1.5 hidden text-xs text-red-500" data-prod-cat-err></p>
            </div>
          </div>
          <div class="<?= e($section) ?>">
            <input type="hidden" name="images" id="images" value="<?= e(implode(',', ashwa_image_keys($edit['images'] ?? '[]'))) ?>">
            <div
              data-gallery
              data-upload="<?= e(ashwa_web_path('api/upload')) ?>"
              data-media="<?= e(ashwa_web_path('api/media')) ?>"
              data-csrf="<?= e(ashwa_csrf_token()) ?>"
              data-base="<?= e(rtrim(ashwa_web_path('uploads'), '/')) ?>"
            ></div>
          </div>
          <div class="<?= e($section) ?>">
            <div>
              <p class="font-display text-[15px] font-bold">Video</p>
              <p class="text-xs text-muted">Optional · MP4, WebM or MOV up to 50 MB. Plays on the product page; cards show a ▶ button.</p>
            </div>
            <input type="hidden" name="video" id="prod-video" value="<?= e((string)($edit['video'] ?? '')) ?>">
            <div data-video-pick data-input="<?= e($input) ?>" data-upload="<?= e(ashwa_web_path('api/upload')) ?>" data-csrf="<?= e(ashwa_csrf_token()) ?>" data-base="<?= e(rtrim(ashwa_web_path('uploads'), '/')) ?>" class="space-y-3"></div>
          </div>
          <div class="<?= e($section) ?>" data-variants-section <?= $editType === 'variable' ? '' : 'hidden' ?>>
            <div>
              <p class="font-display text-[15px] font-bold">Options &amp; variants</p>
              <p class="text-xs text-muted">Sizes, colours… each combination gets its own price, stock and SKU.</p>
            </div>
            <input type="hidden" name="options_json" id="prod-options-json" value="">
            <input type="hidden" name="variants_json" id="prod-variants-json" value="">
            <div
              data-prod-variants
              data-input="<?= e($input) ?>"
              data-attributes="<?= e(json_encode($attrLibrary, JSON_UNESCAPED_UNICODE)) ?>"
              data-options="<?= e(json_encode(json_decode($edit['options'] ?? '[]', true) ?: [], JSON_UNESCAPED_UNICODE)) ?>"
              data-variants="<?= e(json_encode(json_decode($edit['variants'] ?? '[]', true) ?: [], JSON_UNESCAPED_UNICODE)) ?>"
              class="space-y-3"
            ></div>
          </div>
          <div class="<?= e($section) ?>" data-inventory-section <?= in_array($editType, ['affiliate', 'digital'], true) ? 'hidden' : '' ?>>
            <div>
              <p class="font-display text-[15px] font-bold">Inventory</p>
              <p class="text-xs text-muted">Leave stock empty if you don't track it. With variants, stock is set per combination above.</p>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
              <label class="block" id="prod-stock-row"><span class="mb-1.5 block text-[13px] font-semibold">Stock</span><input name="stock" type="number" value="<?= e((string)($edit['stock'] ?? '')) ?>" placeholder="∞" class="<?= e($input) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">SKU (optional)</span><input name="sku" value="<?= e((string)($edit['sku'] ?? '')) ?>" class="<?= e($input) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Low stock alert at</span><input name="low_stock" type="number" value="<?= e((string)($edit['low_stock'] ?? '')) ?>" placeholder="5" class="<?= e($input) ?>"></label>
            </div>
          </div>
          <div class="<?= e($section) ?>" data-shipping-section <?= in_array($editType, ['affiliate', 'digital'], true) ? 'hidden' : '' ?>>
            <div>
              <p class="font-display text-[15px] font-bold">Shipping (optional)</p>
              <p class="text-xs text-muted"><?= function_exists('ashwa_sr_config') ? 'Packed weight and box size, used when you push orders to Shiprocket. Leave empty to use the default package on Shipping.' : 'Packed weight and box size. A shipping plugin uses this when it books a courier.' ?></p>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Weight (kg)</span><input name="ship_w" inputmode="decimal" value="<?= e($editBox['w']) ?>" placeholder="0.3" class="<?= e($input) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Length (cm)</span><input name="ship_l" inputmode="decimal" value="<?= e($editBox['l']) ?>" placeholder="25" class="<?= e($input) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Width (cm)</span><input name="ship_b" inputmode="decimal" value="<?= e($editBox['b']) ?>" placeholder="20" class="<?= e($input) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-[13px] font-semibold">Height (cm)</span><input name="ship_h" inputmode="decimal" value="<?= e($editBox['h']) ?>" placeholder="3" class="<?= e($input) ?>"></label>
            </div>
            <p class="text-xs text-muted">Weigh it packed (with the poly bag/box). Couriers charge on the higher of actual weight and volume weight (L×W×H ÷ 5000).</p>
          </div>
          <div class="<?= e($section) ?>">
            <div>
              <p class="font-display text-[15px] font-bold">Tax</p>
              <p class="text-xs text-muted">Prefer a GST class — when the slab changes, update Settings → GST once and every product in that class follows.</p>
            </div>
            <div>
              <span class="mb-1.5 block text-[13px] font-semibold">GST on this product</span>
              <input type="hidden" name="gst_rate" id="prod-gst-rate" value="<?= e($editGst) ?>">
              <input type="hidden" name="gst_class" id="prod-gst-class" value="<?= e($editGstClass) ?>">
              <div class="flex flex-wrap gap-2" data-gst-chips>
                <button type="button" data-gst="" data-gst-class="" class="rounded-full border px-3.5 py-2 text-[13px] font-semibold <?= $editGstClass === '' && $editGst === '' ? 'border-foreground bg-foreground text-background' : 'border-border text-muted' ?>">Store default</button>
                <?php foreach ($gstClasses as $gc): ?>
                  <button type="button" data-gst="" data-gst-class="<?= e($gc['id']) ?>" class="rounded-full border px-3.5 py-2 text-[13px] font-semibold <?= $editGstClass === $gc['id'] ? 'border-foreground bg-foreground text-background' : 'border-border text-muted' ?>"><?= e($gc['name']) ?></button>
                <?php endforeach; ?>
                <?php foreach ([['0','0%'],['3','3%'],['5','5%'],['12','12%'],['18','18%'],['28','28%']] as [$v,$l]): ?>
                  <button type="button" data-gst="<?= e($v) ?>" data-gst-class="" class="rounded-full border px-3.5 py-2 text-[13px] font-semibold <?= $editGstClass === '' && $editGst === $v ? 'border-foreground bg-foreground text-background' : 'border-border text-muted' ?>"><?= e($l) ?></button>
                <?php endforeach; ?>
              </div>
              <input name="hsn" value="<?= e((string)($edit['hsn'] ?? '')) ?>" inputmode="numeric" placeholder="HSN code (optional), e.g. 6204" class="<?= e($input) ?> mt-2.5 py-2.5" maxlength="8">
            </div>
          </div>
          <div class="<?= e($section) ?>">
            <div>
              <p class="font-display text-[15px] font-bold">Related products</p>
              <p class="text-xs text-muted">Shown under “You may also like”. If you pick fewer than 4, we add 4 more from the same category.</p>
            </div>
            <input type="hidden" name="related_json" id="prod-related-json" value="<?= e(json_encode($editRelated)) ?>">
            <div
              data-related-pick
              data-input="<?= e($input) ?>"
              data-value="<?= e(json_encode($editRelated)) ?>"
              data-all="<?= e(json_encode(array_values($relatedPicker), JSON_UNESCAPED_UNICODE)) ?>"
              class="space-y-3"
            ></div>
          </div>
          <?php
            $editSizeChart = (string)($edit['size_chart'] ?? '');
            if (!ashwa_is_size_chart_image($editSizeChart)) {
                $editSizeChart = '';
            }
            $hasStoreChart = ashwa_is_size_chart_image((string)(ashwa_store_settings()['size_chart'] ?? ''));
          ?>
          <div class="<?= e($section) ?> max-w-xs sm:ml-auto">
            <div>
              <p class="font-display text-[15px] font-bold">Size chart</p>
              <p class="text-xs text-muted"><?= $editSizeChart === '' ? ($hasStoreChart ? 'Use store default — upload here only to override for this product.' : 'Optional override. Set a common chart in Settings → Profile.') : 'Overrides the store default for this product.' ?></p>
            </div>
            <input type="hidden" name="size_chart" id="prod-size-chart" value="<?= e($editSizeChart) ?>">
            <div data-image-pick data-input="prod-size-chart" data-kind="banner" data-aspect="aspect-[3/4]" data-label="Size chart" data-upload="<?= e(ashwa_web_path('api/upload')) ?>" data-media="<?= e(ashwa_web_path('api/media')) ?>" data-csrf="<?= e(ashwa_csrf_token()) ?>" data-base="<?= e(rtrim(ashwa_web_path('uploads'), '/')) ?>"></div>
          </div>
          <div class="space-y-2.5">
            <?= ashwa_ui_toggle(['name' => 'status_active', 'checked' => ($edit['status'] ?? 'active') !== 'draft', 'label' => 'Show in store', 'sub' => 'Turn off to hide without deleting']) ?>
            <?= ashwa_ui_toggle(['name' => 'featured', 'checked' => !empty($edit['featured']), 'label' => 'Feature on home page']) ?>
          </div>
          <button class="<?= e($btnDark) ?> w-full py-3.5" type="submit"><?= ashwa_icon('check', 'size-4') ?> Save product</button>
        </form>
      </div>
    </div>
  </div>
</div>
<script src="<?= e(ashwa_asset('js/product-editor.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/product-extras.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/media-crop.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/image-pick.js')) ?>" defer></script>

<script>
(function(){
  // New/Edit panel must open at the top with name focused (related-picker used to steal focus).
  var overlay = document.querySelector('[data-prod-overlay]');
  if (overlay && !overlay.classList.contains('hidden')) {
    var scroller = document.querySelector('[data-prod-scroll]');
    if (scroller) scroller.scrollTop = 0;
    window.setTimeout(function () {
      if (scroller) scroller.scrollTop = 0;
      var nameEl = document.querySelector('[data-prod-name]');
      if (nameEl && typeof nameEl.focus === 'function') {
        try { nameEl.focus({ preventScroll: true }); } catch (e) { nameEl.focus(); }
      }
      if (scroller) scroller.scrollTop = 0;
    }, 0);
  }

  var typeInput = document.getElementById('prod-type');
  var typeChips = document.querySelectorAll('[data-prod-type-chips] [data-type]');
  function applyType(t){
    if (!typeInput) return;
    typeInput.value = t;
    typeChips.forEach(function(btn){
      var on = btn.getAttribute('data-type') === t;
      btn.className = 'rounded-2xl border px-3.5 py-3.5 text-left ' + (on ? 'border-foreground bg-foreground text-background shadow-sm' : 'border-border text-foreground');
      var sub = btn.querySelector('span:last-child');
      if (sub) sub.className = 'mt-1 block text-[11px] leading-snug ' + (on ? 'text-background/75' : 'text-muted');
    });
    var aff = document.querySelector('[data-affiliate-row]');
    var dig = document.querySelector('[data-digital-row]');
    var vars = document.querySelector('[data-variants-section]');
    var inv = document.querySelector('[data-inventory-section]');
    var ship = document.querySelector('[data-shipping-section]');
    if (aff) aff.hidden = t !== 'affiliate';
    if (dig) dig.hidden = t !== 'digital';
    if (vars) vars.hidden = t !== 'variable';
    if (inv) inv.hidden = t === 'affiliate' || t === 'digital';
    if (ship) ship.hidden = t === 'affiliate' || t === 'digital';
  }
  typeChips.forEach(function(btn){
    btn.addEventListener('click', function(){ applyType(btn.getAttribute('data-type') || 'simple'); });
  });
  if (typeInput) applyType(typeInput.value || 'simple');

  (function(){
    var input = document.getElementById('digital-files-json');
    var list = document.querySelector('[data-digital-list]');
    var err = document.querySelector('[data-digital-err]');
    var up = document.querySelector('[data-digital-upload]');
    var libBtn = document.querySelector('[data-digital-library]');
    if (!input || !list) return;
    var files = [];
    try { files = JSON.parse(input.value || '[]') || []; } catch (e) { files = []; }
    function save(){ input.value = JSON.stringify(files); paint(); }
    function paint(){
      list.innerHTML = files.map(function(f, i){
        return '<li class="flex items-center justify-between gap-2 rounded-xl border border-border px-3 py-2 text-sm">'
          + '<span class="min-w-0 truncate font-semibold">' + (f.name || f.path) + '</span>'
          + '<button type="button" data-dig-rm="' + i + '" class="text-xs font-semibold text-red-500">Remove</button></li>';
      }).join('') || '<li class="text-xs text-muted">No files yet.</li>';
      list.querySelectorAll('[data-dig-rm]').forEach(function(btn){
        btn.addEventListener('click', function(){
          files.splice(Number(btn.getAttribute('data-dig-rm')), 1);
          save();
        });
      });
    }
    function addFile(path, name, bytes){
      if (!path) return;
      if (files.some(function(f){ return f.path === path; })) return;
      files.push({ path: path, name: name || String(path).split('/').pop(), bytes: bytes || null });
      save();
    }
    up && up.addEventListener('change', async function(){
      var file = up.files && up.files[0];
      if (!file) return;
      if (err) { err.classList.add('hidden'); err.textContent = ''; }
      var fd = new FormData();
      fd.append('file', file);
      fd.append('kind', file.type && file.type.indexOf('video/') === 0 ? 'video' : 'document');
      fd.append('_csrf', <?= json_encode(ashwa_csrf_token()) ?>);
      try {
        var r = await fetch(<?= json_encode(ashwa_web_path('api/upload')) ?>, {
          method: 'POST', body: fd, credentials: 'same-origin',
          headers: { Accept: 'application/json', 'X-CSRF-Token': <?= json_encode(ashwa_csrf_token()) ?> }
        });
        var j = await r.json();
        if (!j.ok && !j.path && !j.key) throw new Error(j.error || 'Upload failed');
        addFile(j.path || j.key, j.name || file.name, j.bytes || file.size);
      } catch (e) {
        if (err) { err.textContent = (e && e.message) || 'Upload failed'; err.classList.remove('hidden'); }
      }
      up.value = '';
    });
    libBtn && libBtn.addEventListener('click', async function(){
      if (err) { err.classList.add('hidden'); }
      try {
        var r = await fetch(<?= json_encode(ashwa_web_path('api/media')) ?> + '?limit=50', {
          credentials: 'same-origin', headers: { Accept: 'application/json' }
        });
        var j = await r.json();
        var items = j.items || j.media || [];
        if (!Array.isArray(items)) items = [];
        items = items.filter(function(it){
          var k = (it.kind || '');
          return k === 'document' || k === 'video' || /\.(pdf|zip|docx?|txt|mp4|webm|mov)$/i.test(it.path || it.name || '');
        });
        if (!items.length) {
          if (err) { err.textContent = 'No documents/videos in media yet — upload one.'; err.classList.remove('hidden'); }
          return;
        }
        var names = items.map(function(it, idx){ return (idx + 1) + '. ' + (it.name || it.path); }).join('\n');
        var n = prompt('Pick a file number:\n' + names, '1');
        var i = Math.max(0, (parseInt(n, 10) || 1) - 1);
        var pick = items[i] || items[0];
        addFile(pick.path || pick.key, pick.name, pick.bytes);
      } catch (e) {
        if (err) { err.textContent = 'Could not open media library.'; err.classList.remove('hidden'); }
      }
    });
    paint();
  })();
})();
</script>

<script>
(function(){
  var products = <?= json_encode($clientProducts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var stockBadge = <?= json_encode($stockBadge) ?>;
  var csrf = <?= json_encode(ashwa_csrf_token()) ?>;
  var uploadUrl = <?= json_encode(ashwa_web_path('api/upload')) ?>;
  var base = <?= json_encode(rtrim(ashwa_web_path('uploads'), '/')) ?>;
  var editBase = <?= json_encode(ashwa_url('seller/products.php?edit=')) ?>;

  var qEl = document.querySelector('[data-prod-q]');
  var catEl = document.querySelector('[data-prod-cat]');
  var sortEl = document.querySelector('[data-prod-sort]');
  var tbody = document.querySelector('[data-prod-tbody]');
  var mobile = document.querySelector('[data-prod-mobile]');
  var desk = document.querySelector('[data-prod-desktop]');
  var empty = document.querySelector('[data-prod-empty]');
  var emptyTitle = document.querySelector('[data-prod-empty-title]');
  var selectAll = document.querySelector('[data-prod-select-all]');
  var bulkForm = document.querySelector('[data-prod-bulk-form]');
  var bulkCount = document.querySelector('[data-prod-bulk-count]');
  var bulkIds = document.querySelector('[data-prod-bulk-ids]');
  var bulkAction = document.querySelector('[data-prod-bulk-action]');
  var bulkCat = document.querySelector('[data-prod-bulk-cat]');
  var chip = <?= json_encode($initialChip) ?>;
  var chipBtns = document.querySelectorAll('[data-prod-chip]');
  var selected = {};

  function inr(n){
    return new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR',maximumFractionDigits:n%1?2:0}).format(n);
  }

  function filtered(){
    var ql = (qEl.value||'').toLowerCase();
    var cat = catEl.value;
    var sort = sortEl.value;
    var out = products.filter(function(p){
      if (cat !== 'all') {
        var cids = (p.category_ids && p.category_ids.length) ? p.category_ids.map(String) : (p.category_id != null ? [String(p.category_id)] : []);
        if (cids.indexOf(String(cat)) < 0) return false;
      }
      if (chip === 'all') {
        if (p.status === 'archived' || p.status === 'trash') return false;
      } else if (chip === 'active' || chip === 'draft' || chip === 'archived' || chip === 'trash') {
        if (p.status !== chip) return false;
      } else if (chip === 'low' || chip === 'out') {
        if (p.status === 'archived' || p.status === 'trash' || p.stock_state !== chip) return false;
      }
      if (ql && p.name.toLowerCase().indexOf(ql) < 0 && !(p.sku && String(p.sku).toLowerCase().indexOf(ql) >= 0)) return false;
      return true;
    });
    if (sort === 'name') out.sort(function(a,b){ return a.name.localeCompare(b.name); });
    if (sort === 'price') out.sort(function(a,b){ return a.price - b.price; });
    if (sort === 'stock') out.sort(function(a,b){
      var ta = a.stock == null ? 1e9 : Number(a.stock);
      var tb = b.stock == null ? 1e9 : Number(b.stock);
      return ta - tb;
    });
    return out;
  }

  function selectedIds(){
    return Object.keys(selected).filter(function(id){ return selected[id]; }).map(Number);
  }

  function syncBulkBar(){
    var ids = selectedIds();
    if (!bulkForm) return;
    if (!ids.length) {
      bulkForm.classList.add('hidden');
      if (bulkIds) bulkIds.innerHTML = '';
      if (selectAll) { selectAll.checked = false; selectAll.indeterminate = false; }
      return;
    }
    bulkForm.classList.remove('hidden');
    if (bulkCount) bulkCount.textContent = ids.length + ' selected';
    if (bulkIds) {
      bulkIds.innerHTML = ids.map(function(id){
        return '<input type="hidden" name="ids[]" value="'+id+'">';
      }).join('');
    }
    var list = filtered();
    if (selectAll) {
      var visibleChecked = list.length && list.every(function(p){ return selected[p.id]; });
      var some = list.some(function(p){ return selected[p.id]; });
      selectAll.checked = !!visibleChecked;
      selectAll.indeterminate = !!some && !visibleChecked;
    }
  }

  function liveToggleHtml(p){
    if (p.status === 'trash') {
      return '<form method="post" class="inline"><input type="hidden" name="_csrf" value="'+csrf+'"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="'+p.id+'"><button type="submit" class="rounded-full bg-emerald-500/10 px-2.5 py-1 text-[11px] font-bold text-emerald-700">Restore</button></form>';
    }
    if (p.status === 'archived') {
      return '<span class="rounded-full bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold text-amber-700">Archived</span>';
    }
    var on = p.status === 'active';
    return '<form method="post" class="inline" onsubmit="return true">' +
      '<input type="hidden" name="_csrf" value="'+csrf+'">' +
      '<input type="hidden" name="action" value="quick"><input type="hidden" name="id" value="'+p.id+'">' +
      '<input type="hidden" name="field" value="status"><input type="hidden" name="status" value="'+(on?'draft':'active')+'">' +
      '<button type="submit" title="'+(on?'Live — tap to hide':'Hidden — tap to publish')+'" class="flex items-center gap-2 text-xs font-semibold">' +
      '<span class="relative h-5 w-9 rounded-full transition '+(on?'bg-emerald-500':'bg-foreground/15')+'">' +
      '<span class="absolute top-0.5 size-4 rounded-full bg-white shadow transition-all '+(on?'left-[18px]':'left-0.5')+'"></span></span>' +
      '<span class="'+(on?'text-emerald-600':'text-muted')+'">'+(on?'Live':'Draft')+'</span></button></form>';
  }

  var starSvg = <?= json_encode(ashwa_icon('star', 'size-4')) ?>;
  var extSvg = <?= json_encode(ashwa_icon('external-link', 'size-4')) ?>;
  var pencilSvg = <?= json_encode(ashwa_icon('pencil', 'size-4')) ?>;
  var copySvg = <?= json_encode(ashwa_icon('copy', 'size-4')) ?>;
  var trashSvg = <?= json_encode(ashwa_icon('trash-2', 'size-4')) ?>;
  var restoreSvg = <?= json_encode(ashwa_icon('rotate-ccw', 'size-4')) ?>;
  var trashDays = <?= (int)$trashDays ?>;

  function featBtn(p){
    if (p.status === 'trash') return '';
    var on = p.featured;
    return '<form method="post" class="inline"><input type="hidden" name="_csrf" value="'+csrf+'"><input type="hidden" name="action" value="quick"><input type="hidden" name="id" value="'+p.id+'"><input type="hidden" name="field" value="featured"><input type="hidden" name="featured" value="'+(on?'0':'1')+'"><button type="submit" title="Show in Bestsellers on home" class="inline-grid size-8 place-items-center rounded-full '+(on?'bg-amber-400/20 text-amber-500':'text-muted hover:bg-foreground/5')+'">'+starSvg+'</button></form>';
  }

  function actionsHtml(p){
    if (p.status === 'trash') {
      return '<div class="flex items-center gap-1">' +
        '<form method="post" title="Recover"><input type="hidden" name="_csrf" value="'+csrf+'"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="'+p.id+'"><button type="submit" class="grid size-9 place-items-center rounded-full text-emerald-600 hover:bg-emerald-500/10">'+restoreSvg+'</button></form>' +
        '<a href="'+editBase+p.id+'" title="Edit" class="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground">'+pencilSvg+'</a>' +
        '<form method="post" onsubmit="return confirm(\'Delete forever?\')"><input type="hidden" name="_csrf" value="'+csrf+'"><input type="hidden" name="action" value="force_delete"><input type="hidden" name="id" value="'+p.id+'"><button type="submit" title="Permanent delete" class="grid size-9 place-items-center rounded-full text-red-500 hover:bg-red-500/10">'+trashSvg+'</button></form>' +
        '</div>';
    }
    return '<div class="flex items-center gap-1">' +
      '<a href="'+editBase+p.id+'" title="Edit" class="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground">'+pencilSvg+'</a>' +
      '<form method="post" title="Duplicate"><input type="hidden" name="_csrf" value="'+csrf+'"><input type="hidden" name="action" value="duplicate"><input type="hidden" name="id" value="'+p.id+'"><button type="submit" title="Duplicate" class="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground">'+copySvg+'</button></form>' +
      '<a href="'+p.view+'" target="_blank" rel="noopener" title="View" class="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground">'+extSvg+'</a>' +
      '<form method="post" onsubmit="return confirm(\'Move to Trash? Recoverable for '+trashDays+' days.\')"><input type="hidden" name="_csrf" value="'+csrf+'"><input type="hidden" name="action" value="trash"><input type="hidden" name="id" value="'+p.id+'"><button type="submit" title="Trash" class="grid size-9 place-items-center rounded-full text-red-500 hover:bg-red-500/10">'+trashSvg+'</button></form>' +
      '</div>';
  }

  function checkHtml(p){
    var on = !!selected[p.id];
    return '<label class="inline-flex cursor-pointer items-center justify-center"><input type="checkbox" data-prod-check value="'+p.id+'" '+(on?'checked':'')+' class="size-4 rounded border-border accent-foreground" aria-label="Select '+p.name.replace(/"/g,'')+'"></label>';
  }

  function render(){
    var list = filtered();
    chipBtns.forEach(function(btn){
      var k = btn.getAttribute('data-prod-chip');
      var on = k === chip;
      btn.className = 'inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-[13px] font-semibold transition ' +
        (on ? 'bg-foreground text-background shadow-sm' : 'text-muted hover:bg-foreground/5 hover:text-foreground');
      var count = btn.querySelector('[data-prod-chip-count]');
      if (count) count.className = 'rounded-md px-1.5 py-0.5 text-[11px] font-bold tabular-nums ' + (on ? 'bg-white/20 text-background' : 'bg-foreground/5 text-muted');
      var warn = btn.querySelector('[data-prod-chip-warn]');
      if (warn) warn.className = on ? 'opacity-90' : (k === 'out' ? 'text-red-500' : 'text-amber-500');
    });

    if (!list.length) {
      if (desk) desk.hidden = true;
      if (mobile) mobile.hidden = true;
      empty.classList.remove('hidden');
      emptyTitle.textContent = products.length ? 'No products match' : 'Add your first product';
      syncBulkBar();
      return;
    }
    empty.classList.add('hidden');
    if (desk) desk.hidden = false;
    if (mobile) mobile.hidden = false;

    tbody.innerHTML = list.map(function(p){
      var metaBits = [p.cat_name || 'No category', p.variants ? (p.variants+' variants') : null, p.sku ? ('SKU '+p.sku) : null, p.images.length ? p.images.length+' photo'+(p.images.length>1?'s':'') : 'No photo'];
      if (p.status === 'trash' && p.trash_left) metaBits.unshift('<span class="font-semibold text-amber-700">'+p.trash_left+'</span>');
      var meta = metaBits.filter(Boolean).join(' · ');
      var rowOn = !!selected[p.id];
      return '<tr class="border-b border-border last:border-0 hover:bg-foreground/[.015] '+(rowOn?'bg-accent/[.04]':'')+'">' +
        '<td class="px-3 py-3">'+checkHtml(p)+'</td>' +
        '<td class="px-2 py-3"><a href="'+editBase+p.id+'" class="flex min-w-0 items-center gap-3 text-left">' +
        '<span class="size-14 shrink-0 overflow-hidden rounded-none bg-foreground/5">'+(p.thumb?'<img src="'+p.thumb+'" alt="" class="size-full object-cover">':'')+'</span>' +
        '<span class="min-w-0"><span class="block max-w-[22rem] truncate font-semibold">'+p.name+'</span>' +
        '<span class="block truncate text-xs text-muted">'+meta+'</span></span></a></td>' +
        '<td class="px-3 py-3 whitespace-nowrap"><b>'+inr(p.price)+'</b>'+(p.compare_price?'<span class="block text-xs text-muted line-through">'+inr(p.compare_price)+'</span>':'')+'</td>' +
        '<td class="px-3 py-3">'+(p.status==='trash' ? '<span class="inline-block rounded-full bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold text-amber-800">'+(p.trash_left||'Trash')+'</span>' : '<span class="inline-block rounded-full px-2.5 py-1 text-[11px] font-bold whitespace-nowrap '+stockBadge[p.stock_state]+'">'+p.stock_label+'</span>')+'</td>' +
        '<td class="px-3 py-3">'+liveToggleHtml(p)+'</td>' +
        '<td class="px-3 py-3 text-center">'+featBtn(p)+'</td>' +
        '<td class="px-3 py-3">'+actionsHtml(p)+'</td></tr>';
    }).join('');

    mobile.innerHTML = list.map(function(p){
      return '<div class="ashwa-prod-mcard min-w-0 '+(selected[p.id]?'ring-2 ring-accent/30':'')+'">' +
        '<div class="flex min-w-0 gap-3">' +
        '<div class="flex flex-col items-center gap-2">' +
        checkHtml(p) +
        '<a href="'+editBase+p.id+'" class="ashwa-prod-mthumb">'+(p.thumb?'<img src="'+p.thumb+'" alt="">':'')+'</a>' +
        '</div>' +
        '<div class="min-w-0 flex-1"><a href="'+editBase+p.id+'" class="block w-full truncate text-left text-[14px] font-semibold">'+p.name+'</a>' +
        '<p class="truncate text-xs text-muted">'+(p.status==='trash' && p.trash_left ? p.trash_left+' · ' : '')+(p.cat_name||'No category')+'</p>' +
        '<p class="mt-1 text-sm"><b>'+inr(p.price)+'</b>'+(p.compare_price?'<span class="ml-1.5 text-xs text-muted line-through">'+inr(p.compare_price)+'</span>':'')+'</p>' +
        (p.status==='trash'
          ? '<span class="mt-1 inline-block rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-bold text-amber-800">'+(p.trash_left||'In Trash')+'</span>'
          : '<span class="mt-1 inline-block rounded-full px-2 py-0.5 text-[11px] font-bold '+stockBadge[p.stock_state]+'">'+p.stock_label+'</span>') +
        '</div></div>' +
        '<div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-border pt-2.5">' +
        '<div class="flex items-center gap-2">'+liveToggleHtml(p)+featBtn(p)+'</div>'+actionsHtml(p)+'</div></div>';
    }).join('');

    document.querySelectorAll('[data-prod-check]').forEach(function(cb){
      cb.addEventListener('change', function(){
        var id = Number(cb.value);
        if (cb.checked) selected[id] = true; else delete selected[id];
        syncBulkBar();
        render();
      });
    });
    syncBulkBar();
  }

  chipBtns.forEach(function(btn){
    btn.addEventListener('click', function(){ chip = btn.getAttribute('data-prod-chip'); render(); });
  });
  [qEl, catEl, sortEl].forEach(function(el){ el && el.addEventListener('input', render); el && el.addEventListener('change', render); });
  if (selectAll) {
    selectAll.addEventListener('change', function(){
      var list = filtered();
      list.forEach(function(p){
        if (selectAll.checked) selected[p.id] = true; else delete selected[p.id];
      });
      render();
    });
  }
  if (bulkAction && bulkCat) {
    bulkAction.addEventListener('change', function(){
      bulkCat.classList.toggle('hidden', bulkAction.value !== 'category');
    });
  }
  document.querySelector('[data-prod-bulk-clear]')?.addEventListener('click', function(){
    selected = {};
    render();
  });
  if (bulkForm) {
    bulkForm.addEventListener('submit', function(e){
      var act = bulkAction ? bulkAction.value : '';
      if (!act) { e.preventDefault(); alert('Pick a bulk action.'); return; }
      if ((act === 'trash' || act === 'delete') && !confirm('Move selected products to Trash?\n\nRecoverable for '+trashDays+' days.')) {
        e.preventDefault();
      }
      if (act === 'force_delete' && !confirm('Permanently delete selected products? This cannot be undone.')) {
        e.preventDefault();
      }
    });
  }

  var xlsxWrap = document.querySelector('[data-xlsx-wrap]');
  var xlsxPanel = document.querySelector('[data-xlsx-panel]');
  var xlsxOpen = document.querySelector('[data-xlsx-open]');
  function showXlsx(on){
    if (!xlsxPanel) return;
    xlsxPanel.hidden = !on;
  }
  xlsxOpen && xlsxOpen.addEventListener('click', function(e){
    e.stopPropagation();
    showXlsx(!!(xlsxPanel && xlsxPanel.hidden));
  });
  document.addEventListener('click', function(e){
    if (!xlsxPanel || xlsxPanel.hidden) return;
    if (xlsxWrap && xlsxWrap.contains(e.target)) return;
    showXlsx(false);
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') showXlsx(false);
  });
  if (location.hash === '#excel' || /(?:\?|&)excel=1(?:&|$)/.test(location.search)) showXlsx(true);

  render();

})();
</script>
<script>
(function(){
  var root = document.querySelector('[data-prod-cats]');
  if (!root) return;
  var list = root.querySelector('[data-prod-cat-list]');
  var input = root.querySelector('[data-prod-cat-name]');
  var parentSel = root.querySelector('[data-prod-cat-parent]');
  var btn = root.querySelector('[data-prod-cat-add]');
  var err = root.querySelector('[data-prod-cat-err]');
  var api = root.getAttribute('data-api') || '';
  var csrf = root.getAttribute('data-csrf') || '';
  var chipOn = 'inline-flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-2 text-[13px] font-semibold border-foreground bg-foreground text-background';
  var chipOff = 'inline-flex cursor-pointer items-center gap-2 rounded-full border px-3.5 py-2 text-[13px] font-semibold border-border text-muted';

  function showErr(msg){
    if (!err) return;
    if (!msg) { err.textContent = ''; err.classList.add('hidden'); return; }
    err.textContent = msg;
    err.classList.remove('hidden');
  }

  function parentLabel(id){
    if (!parentSel || !id) return '';
    var opt = parentSel.querySelector('option[value="'+id+'"]');
    if (!opt) return '';
    var t = (opt.textContent || '').replace(/^Inside\s+[“"]|[”"]$/g, '').trim();
    return t;
  }

  function chipLabel(cat){
    var name = cat.name || ('#'+cat.id);
    var pid = cat.parent_id || null;
    if (!pid) return name;
    var p = parentLabel(pid);
    return p ? (p + ' › ' + name) : name;
  }

  function ensureParentOption(cat){
    if (!parentSel || !cat || !cat.id || cat.parent_id) return;
    if (parentSel.querySelector('option[value="'+cat.id+'"]')) return;
    var opt = document.createElement('option');
    opt.value = String(cat.id);
    opt.textContent = 'Inside “' + (cat.name || ('#'+cat.id)) + '”';
    parentSel.appendChild(opt);
  }

  function syncPlaceholder(){
    if (!input || !parentSel) return;
    input.placeholder = parentSel.value
      ? 'New sub-category, e.g. Top wear'
      : 'New category, e.g. Mens';
  }

  function appendChip(cat, checked){
    if (!list || !cat || !cat.id) return;
    var empty = list.querySelector('[data-prod-cat-empty]');
    if (empty) empty.remove();
    var existing = list.querySelector('input[name="category_ids[]"][value="'+cat.id+'"]');
    if (existing) {
      existing.checked = !!checked;
      existing.parentElement.className = checked ? chipOn : chipOff;
      return;
    }
    var label = document.createElement('label');
    label.className = checked ? chipOn : chipOff;
    var cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.name = 'category_ids[]';
    cb.value = String(cat.id);
    cb.className = 'sr-only';
    cb.checked = !!checked;
    cb.addEventListener('change', function(){
      label.className = cb.checked ? chipOn : chipOff;
    });
    label.appendChild(cb);
    label.appendChild(document.createTextNode(' ' + chipLabel(cat)));
    list.appendChild(label);
    ensureParentOption(cat);
  }

  async function createCategory(){
    showErr('');
    var name = (input && input.value || '').trim();
    if (!name) { showErr('Enter a category name.'); input && input.focus(); return; }
    var parentId = parentSel && parentSel.value ? Number(parentSel.value) : null;
    if (btn) { btn.disabled = true; btn.classList.add('opacity-60'); }
    try {
      var res = await fetch(api, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': csrf,
          'Accept': 'application/json'
        },
        body: JSON.stringify({ name: name, parent_id: parentId, csrf: csrf })
      });
      var data = await res.json().catch(function(){ return {}; });
      if (!res.ok || !data.ok || !data.category) {
        showErr((data && data.error) || 'Could not create category.');
        return;
      }
      appendChip(data.category, true);
      if (input) input.value = '';
    } catch (e) {
      showErr('Network error — try again.');
    } finally {
      if (btn) { btn.disabled = false; btn.classList.remove('opacity-60'); }
    }
  }

  btn && btn.addEventListener('click', function(e){ e.preventDefault(); createCategory(); });
  input && input.addEventListener('keydown', function(e){
    if (e.key === 'Enter') { e.preventDefault(); createCategory(); }
  });
  parentSel && parentSel.addEventListener('change', syncPlaceholder);
  syncPlaceholder();
})();
</script>
<script src="<?= e(ashwa_asset('js/product-gallery.js')) ?>" defer></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Products';
require ASHWA_ROOT . '/templates/layouts/seller.php';