<?php
declare(strict_types=1);

/**
 * Exact Vishnuit shop filtering (catalog/[handle]/shop/page.tsx).
 */
$store = ashwa_store_settings();
$q = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? '');
$min = (string)($_GET['min'] ?? '');
$max = (string)($_GET['max'] ?? '');
$stockOnly = (string)($_GET['stock'] ?? '') === '1';

$asked = $_GET['c'] ?? [];
if (!is_array($asked)) {
    $asked = $asked !== '' && $asked !== null ? [(string)$asked] : [];
}
$asked = array_values(array_filter(array_map('strval', $asked)));

$fRaw = $_GET['f'] ?? [];
if (!is_array($fRaw)) {
    $fRaw = $fRaw !== '' && $fRaw !== null ? [(string)$fRaw] : [];
}
$f = array_values(array_filter(array_map('strval', $fRaw), static fn($x) => str_contains($x, ':')));

$cats = ashwa_fetch_all('SELECT * FROM `' . ashwa_table('categories') . '` ORDER BY sort, name');
$byId = [];
foreach ($cats as $c) {
    $byId[(int)$c['id']] = $c;
}

$withChildren = static function (array $cats, int $id) use (&$withChildren): array {
    $ids = [$id];
    foreach ($cats as $c) {
        if ((int)($c['parent_id'] ?? 0) === $id) {
            $ids = array_merge($ids, $withChildren($cats, (int)$c['id']));
        }
    }
    return $ids;
};

$chosen = [];
foreach ($asked as $slug) {
    foreach ($cats as $c) {
        if ($c['slug'] === $slug) {
            $chosen[] = $c;
            break;
        }
    }
}
$cat = count($chosen) === 1 ? $chosen[0] : null;
$catIds = [];
foreach ($chosen as $c) {
    $catIds = array_merge($catIds, $withChildren($cats, (int)$c['id']));
}
$catIds = array_values(array_unique($catIds));

$parent = ($cat && !empty($cat['parent_id'])) ? ($byId[(int)$cat['parent_id']] ?? null) : null;
$subs = [];
$subParent = $cat ? ((int)($cat['parent_id'] ?? 0) ?: (int)$cat['id']) : -1;
foreach ($cats as $c) {
    if ((int)($c['parent_id'] ?? 0) === $subParent) {
        $subs[] = $c;
    }
}

$params = [];
$sql = 'SELECT * FROM `' . ashwa_table('products') . "` WHERE status='active'";
if ($q !== '') {
    $sql .= ' AND (name LIKE ? OR description LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$all = ashwa_fetch_all($sql, $params);
$catMap = ashwa_products_category_map(array_map(static fn($p) => (int)$p['id'], $all));
foreach ($all as &$pRow) {
    $pRow['category_ids'] = $catMap[(int)$pRow['id']] ?? [];
}
unset($pRow);

$inStock = static function (array $p): bool {
    $variants = json_decode($p['variants'] ?? '[]', true) ?: [];
    if ($variants) {
        foreach ($variants as $v) {
            if (($v['stock'] ?? null) !== 0) {
                return true;
            }
        }
        return false;
    }
    return ($p['stock'] ?? null) !== 0;
};

$hasValue = static function (array $p, string $name, string $v): bool {
    $opts = json_decode($p['options'] ?? '[]', true) ?: [];
    $variants = json_decode($p['variants'] ?? '[]', true) ?: [];
    $o = null;
    foreach ($opts as $x) {
        if (strcasecmp((string)($x['name'] ?? ''), $name) === 0) {
            $o = $x;
            break;
        }
    }
    if (!$o || !in_array($v, $o['values'] ?? [], true)) {
        return false;
    }
    if (count($opts) === 1) {
        foreach ($variants as $vr) {
            if (($vr['key'] ?? '') === $v) {
                return ($vr['stock'] ?? null) !== 0;
            }
        }
    }
    return true;
};

// Facets from everything matching the search
$optMap = [];
foreach ($all as $p) {
    foreach (json_decode($p['options'] ?? '[]', true) ?: [] as $o) {
        $key = trim((string)($o['name'] ?? ''));
        if ($key === '') {
            continue;
        }
        if (!isset($optMap[$key])) {
            $optMap[$key] = [];
        }
        foreach ($o['values'] ?? [] as $v) {
            $optMap[$key][$v] = ($optMap[$key][$v] ?? 0) + ($hasValue($p, $key, (string)$v) ? 1 : 0);
        }
    }
}
$prices = array_map(static fn($p) => (float)$p['price'], $all);
$facets = [
    'categories' => [],
    'options' => [],
    'price' => [
        'min' => $prices ? (int)floor(min($prices)) : 0,
        'max' => $prices ? (int)ceil(max($prices)) : 0,
    ],
];
foreach ($cats as $c) {
    $depth = !empty($c['parent_id']) ? 1 : 0;
    $ids = $withChildren($cats, (int)$c['id']);
    $count = 0;
    foreach ($all as $p) {
        if (ashwa_product_in_categories($p, $ids, $catMap)) {
            $count++;
        }
    }
    if ($count > 0) {
        $facets['categories'][] = ['slug' => $c['slug'], 'name' => $c['name'], 'depth' => $depth, 'count' => $count];
    }
}
foreach ($optMap as $name => $m) {
    $values = [];
    foreach ($m as $v => $count) {
        $values[] = ['v' => $v, 'count' => $count, 'hex' => ashwa_colour_hex((string)$v)];
    }
    $facets['options'][] = ['name' => $name, 'values' => $values];
}

$byOpt = [];
foreach ($f as $x) {
    $parts = explode(':', $x, 2);
    if (count($parts) < 2) {
        continue;
    }
    $byOpt[$parts[0]][] = $parts[1];
}

$minN = (float)$min;
$maxN = (float)$max;
$products = array_values(array_filter($all, static function (array $p) use ($asked, $catIds, $minN, $maxN, $stockOnly, $byOpt, $inStock, $hasValue, $catMap): bool {
    if ($asked && !ashwa_product_in_categories($p, $catIds, $catMap)) {
        return false;
    }
    if ($minN && (float)$p['price'] < $minN) {
        return false;
    }
    if ($maxN && (float)$p['price'] > $maxN) {
        return false;
    }
    if ($stockOnly && !$inStock($p)) {
        return false;
    }
    foreach ($byOpt as $n => $vs) {
        $ok = false;
        foreach ($vs as $v) {
            if ($hasValue($p, $n, $v)) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            return false;
        }
    }
    return true;
}));

if ($sort === 'low' || $sort === 'price_asc') {
    usort($products, static fn($a, $b) => (float)$a['price'] <=> (float)$b['price']);
} elseif ($sort === 'high' || $sort === 'price_desc') {
    usort($products, static fn($a, $b) => (float)$b['price'] <=> (float)$a['price']);
} elseif ($sort === 'off') {
    usort($products, static function ($a, $b) {
        $oa = $a['compare_price'] ? 1 - (float)$a['price'] / (float)$a['compare_price'] : 0;
        $ob = $b['compare_price'] ? 1 - (float)$b['price'] / (float)$b['compare_price'] : 0;
        return $ob <=> $oa;
    });
} else {
    usort($products, static fn($a, $b) => (int)$b['id'] <=> (int)$a['id']);
}

$applied = [
    'c' => array_map(static fn($c) => $c['slug'], $chosen),
    'f' => $f,
    'min' => $min,
    'max' => $max,
    'stock' => $stockOnly,
    'sort' => $sort,
    'q' => $q,
];

$pageTitle = 'Shop — ' . $store['name'];
$catSlug = $cat['slug'] ?? ''; // backward compat for older templates
ashwa_view('store/shop', compact('store', 'products', 'cats', 'q', 'cat', 'catSlug', 'sort', 'pageTitle', 'facets', 'applied', 'parent', 'subs', 'chosen'), 'store');
