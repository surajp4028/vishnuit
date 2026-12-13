<?php
declare(strict_types=1);

/** Blog & News posts (seller CRUD → storefront /news). */

function ashwa_post_trash_days(): int
{
    return 30;
}

function ashwa_posts_table(): string
{
    return ashwa_table('posts');
}

function ashwa_post_categories_table(): string
{
    return ashwa_table('post_categories');
}

/** @return list<array<string,mixed>> */
function ashwa_post_category_rows(): array
{
    try {
        return ashwa_fetch_all('SELECT * FROM `' . ashwa_post_categories_table() . '` ORDER BY sort, name');
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Flat tree for selects / admin list: parents then their children.
 * @return list<array<string,mixed>&array{_depth:int,_label:string}>
 */
function ashwa_post_category_tree(): array
{
    $rows = ashwa_post_category_rows();
    $tops = array_values(array_filter($rows, static fn($c) => empty($c['parent_id'])));
    usort($tops, static fn($a, $b) => ((int)$a['sort'] <=> (int)$b['sort']) ?: strcasecmp((string)$a['name'], (string)$b['name']));
    $out = [];
    foreach ($tops as $top) {
        $out[] = $top + ['_depth' => 0, '_label' => (string)$top['name']];
        $kids = array_values(array_filter($rows, static fn($c) => (int)($c['parent_id'] ?? 0) === (int)$top['id']));
        usort($kids, static fn($a, $b) => ((int)$a['sort'] <=> (int)$b['sort']) ?: strcasecmp((string)$a['name'], (string)$b['name']));
        foreach ($kids as $kid) {
            $out[] = $kid + ['_depth' => 1, '_label' => (string)$top['name'] . ' › ' . (string)$kid['name']];
        }
    }
    return $out;
}

/** Name labels only (compat). Prefer ashwa_post_category_tree(). */
function ashwa_post_categories(): array
{
    $labels = [];
    foreach (ashwa_post_category_tree() as $c) {
        $labels[] = (string)$c['_label'];
    }
    if (!$labels) {
        return ['News', 'Offers', 'Tips', 'Updates', 'Stories'];
    }
    return $labels;
}

function ashwa_post_category_by_id(int $id): ?array
{
    if ($id < 1) {
        return null;
    }
    $row = ashwa_fetch('SELECT * FROM `' . ashwa_post_categories_table() . '` WHERE id=? LIMIT 1', [$id]);
    return $row ?: null;
}

function ashwa_post_category_by_slug(string $slug): ?array
{
    $slug = ashwa_slug($slug);
    if ($slug === '') {
        return null;
    }
    try {
        $row = ashwa_fetch('SELECT * FROM `' . ashwa_post_categories_table() . '` WHERE slug=? LIMIT 1', [$slug]);
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

/** Display label for a post row (Parent › Child when subcategory). */
function ashwa_post_category_label(array $post): string
{
    $cid = (int)($post['category_id'] ?? 0);
    if ($cid > 0) {
        foreach (ashwa_post_category_tree() as $c) {
            if ((int)$c['id'] === $cid) {
                return (string)$c['_label'];
            }
        }
    }
    $fallback = ashwa_str((string)($post['category'] ?? ''), 80);
    return $fallback !== '' ? $fallback : 'News';
}

/**
 * Ensure a category exists by name (optional parent). Returns id.
 * Used when seeding or migrating old string categories.
 */
function ashwa_post_category_ensure(string $name, ?int $parentId = null): int
{
    $name = ashwa_str($name, 80);
    if ($name === '') {
        $name = 'News';
    }
    $t = ashwa_post_categories_table();
    if ($parentId) {
        $ex = ashwa_fetch("SELECT id FROM `{$t}` WHERE parent_id=? AND LOWER(name)=LOWER(?) LIMIT 1", [$parentId, $name]);
    } else {
        $ex = ashwa_fetch("SELECT id FROM `{$t}` WHERE parent_id IS NULL AND LOWER(name)=LOWER(?) LIMIT 1", [$name]);
    }
    if ($ex) {
        return (int)$ex['id'];
    }
    $slug = ashwa_slug($name) ?: 'cat';
    $base = $slug;
    $n = 2;
    while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? LIMIT 1", [$slug])) {
        $slug = $base . '-' . $n;
        $n++;
        if ($n > 100) {
            $slug = $base . '-' . bin2hex(random_bytes(2));
            break;
        }
    }
    $sort = (int)(ashwa_fetch("SELECT COALESCE(MAX(sort),0)+10 n FROM `{$t}`" . ($parentId ? ' WHERE parent_id=?' : ' WHERE parent_id IS NULL'), $parentId ? [$parentId] : [])['n'] ?? 10);
    ashwa_exec("INSERT INTO `{$t}` (parent_id, name, slug, sort) VALUES (?,?,?,?)", [$parentId, $name, $slug, $sort]);
    return (int)ashwa_db()->lastInsertId();
}

/** @deprecated use ashwa_post_category_ensure — kept for older call sites */
function ashwa_post_category_remember(string $name): string
{
    $id = ashwa_post_category_ensure($name, null);
    $row = ashwa_post_category_by_id($id);
    return $row ? (string)$row['name'] : 'News';
}

/** Seed default blog categories once. */
function ashwa_post_categories_seed_defaults(): void
{
    $t = ashwa_post_categories_table();
    $n = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$t}`")['n'] ?? 0);
    if ($n > 0) {
        return;
    }
    foreach (['News', 'Offers', 'Tips', 'Updates', 'Stories'] as $i => $name) {
        ashwa_exec("INSERT INTO `{$t}` (parent_id, name, slug, sort) VALUES (NULL,?,?,?)", [$name, ashwa_slug($name), ($i + 1) * 10]);
    }
}

/** Migrate posts.category strings → category_id when missing. */
function ashwa_post_categories_backfill(): void
{
    $posts = ashwa_posts_table();
    $rows = ashwa_fetch_all("SELECT id, category, category_id FROM `{$posts}` WHERE category_id IS NULL OR category_id=0");
    foreach ($rows as $r) {
        $name = ashwa_str((string)($r['category'] ?? 'News'), 80) ?: 'News';
        // Support "Parent › Child" or "Parent > Child" from older labels.
        $parentId = null;
        $leaf = $name;
        if (preg_match('/\s*[›>]\s*/u', $name)) {
            $parts = preg_split('/\s*[›>]\s*/u', $name) ?: [];
            $parts = array_values(array_filter(array_map(static fn($p) => ashwa_str($p, 80), $parts)));
            if (count($parts) >= 2) {
                $parentId = ashwa_post_category_ensure($parts[0], null);
                $leaf = $parts[count($parts) - 1];
            }
        }
        $cid = ashwa_post_category_ensure($leaf, $parentId);
        $labelRow = ashwa_post_category_by_id($cid);
        $label = $labelRow ? (string)$labelRow['name'] : $leaf;
        if ($parentId) {
            $parent = ashwa_post_category_by_id($parentId);
            if ($parent) {
                $label = (string)$parent['name'] . ' › ' . $label;
            }
        }
        ashwa_exec("UPDATE `{$posts}` SET category_id=?, category=? WHERE id=?", [$cid, $label, (int)$r['id']]);
    }
}

function ashwa_post_is_trashed(array $row): bool
{
    return !empty($row['trashed_at']);
}

/**
 * Storefront / seller listing. Soft-deleted rows (trashed_at) are excluded unless $includeTrash.
 * @return list<array<string,mixed>>
 */
function ashwa_posts_list(?bool $publishedOnly = null, bool $includeTrash = false): array
{
    $t = ashwa_posts_table();
    $sql = "SELECT * FROM `{$t}` WHERE 1=1";
    $args = [];
    if (!$includeTrash) {
        $sql .= ' AND trashed_at IS NULL';
    }
    if ($publishedOnly === true) {
        $sql .= ' AND published=1';
    } elseif ($publishedOnly === false) {
        $sql .= ' AND published=0';
    }
    $sql .= ' ORDER BY published_at DESC, id DESC';
    return ashwa_fetch_all($sql, $args);
}

/** Seller list including trash. @return list<array<string,mixed>> */
function ashwa_posts_list_seller(): array
{
    $t = ashwa_posts_table();
    return ashwa_fetch_all("SELECT * FROM `{$t}` ORDER BY (trashed_at IS NULL) DESC, published_at DESC, id DESC");
}

function ashwa_post_by_slug(string $slug, bool $publishedOnly = true): ?array
{
    $slug = ashwa_slug($slug);
    if ($slug === '' || $slug === 'item') {
        return null;
    }
    $t = ashwa_posts_table();
    $sql = "SELECT * FROM `{$t}` WHERE slug=? AND trashed_at IS NULL";
    $args = [$slug];
    if ($publishedOnly) {
        $sql .= ' AND published=1';
    }
    $sql .= ' LIMIT 1';
    $row = ashwa_fetch($sql, $args);
    return $row ?: null;
}

function ashwa_post_by_id(int $id): ?array
{
    if ($id < 1) {
        return null;
    }
    $row = ashwa_fetch('SELECT * FROM `' . ashwa_posts_table() . '` WHERE id=? LIMIT 1', [$id]);
    return $row ?: null;
}

function ashwa_post_unique_slug(string $base, ?int $ignoreId = null): string
{
    $slug = ashwa_slug($base) ?: 'post';
    $t = ashwa_posts_table();
    $try = $slug;
    $n = 2;
    while (true) {
        $sql = "SELECT id FROM `{$t}` WHERE slug=?";
        $args = [$try];
        if ($ignoreId) {
            $sql .= ' AND id<>?';
            $args[] = $ignoreId;
        }
        $sql .= ' LIMIT 1';
        if (!ashwa_fetch($sql, $args)) {
            return $try;
        }
        $try = $slug . '-' . $n;
        $n++;
        if ($n > 200) {
            return $slug . '-' . bin2hex(random_bytes(2));
        }
    }
}

/** Allowlisted HTML for storefront rendering. */
function ashwa_post_html(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    // Plain text (no block tags) → turn into readable paragraphs.
    if (!preg_match('/<(p|h2|h3|h4|ul|ol|blockquote|div)\b/i', $html)) {
        $parts = preg_split("/\n{2,}/", str_replace(["\r\n", "\r"], "\n", $html)) ?: [];
        $buf = '';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $buf .= '<p>' . nl2br(htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>';
        }
        if ($buf !== '') {
            return $buf;
        }
    }
    $clean = strip_tags($html, '<p><br><br/><h1><h2><h3><h4><ul><ol><li><strong><b><em><i><u><s><a><blockquote><img><span><figure><figcaption><table><thead><tbody><tr><th><td><hr><div><pre><iframe>');
    $clean = preg_replace_callback('/<iframe\b[^>]*>.*?<\/iframe>/is', static function (array $m): string {
        if (!preg_match('/src\s*=\s*([\'"])(https:\/\/(?:www\.)?(?:youtube\.com|youtube-nocookie\.com|player\.vimeo\.com)\/[^\'"]+)\1/i', $m[0], $src)) {
            return '';
        }
        $url = htmlspecialchars($src[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<div class="ashwa-embed" style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:16px;margin:1rem 0"><iframe src="' . $url . '" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen loading="lazy"></iframe></div>';
    }, $clean) ?? $clean;
    // Drop event handlers / javascript: links.
    $clean = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
    $clean = preg_replace('/\shref\s*=\s*([\'"])\s*javascript:[^\'"]*\1/i', ' href="#"', $clean) ?? $clean;
    return $clean;
}

/**
 * Upsert 3 premium demo news posts with covers + real HTML bodies.
 * Safe to re-run — updates by slug.
 * @return int number of posts written
 */
function ashwa_seed_news_posts(): int
{
    $coverCandidates = [
        '2026/12/demo-banner-1.jpg',
        '2026/12/demo-kurta-1.jpg',
        '2026/12/demo-dress-1.jpg',
        '2026/12/demo-set-1.jpg',
        '2026/12/demo-jacket-1.jpg',
        '2026/12/demo-dupatta-1.jpg',
        '2026/12/demo-saree-1.jpg',
        '2026/12/demo-banner-2.jpg',
        '2026/12/demo-about.jpg',
    ];
    $uploadRoot = ASHWA_ROOT . '/public/uploads/';
    $covers = [];
    foreach ($coverCandidates as $rel) {
        if (is_file($uploadRoot . $rel)) {
            $covers[] = $rel;
        }
    }
    $pick = static function (int $i) use ($covers): ?string {
        if (!$covers) {
            return null;
        }
        return $covers[$i % count($covers)];
    };

    $posts = [
        [
            'slug' => 'welcome-new-season',
            'title' => 'Welcome to our new season',
            'category' => 'News',
            'excerpt' => 'Fresh silks, easy kurtas and festive sets — the edit just landed in store and online.',
            'cover' => $pick(0),
            'published_at' => date('Y-m-d', strtotime('-2 days')),
            'content' => <<<'HTML'
<p>The new season is here — lighter weaves, richer colour, and pieces you can wear from brunch to celebration. We spent the last month sampling mills, refining fits, and building a rack that feels current without losing the craft you expect from us.</p>
<p>This drop is built around everyday luxury: soft cottons that breathe in Indian heat, hand-finished hems that sit clean, and silhouettes that photograph well but still move with you through a long day.</p>
<h2>What is new on the rack</h2>
<ul>
<li><strong>Silk sarees</strong> — festive drape with everyday ease, lighter borders for all-day wear</li>
<li><strong>Cotton kurtas</strong> — relaxed fits, longer lengths, and colours that wash well</li>
<li><strong>Ready-to-wear sets</strong> — coordinated looks so you leave the house ready</li>
</ul>
<p>Favourites sell through quickly in the first two weeks. Shop the edit while sizes are complete, and message us if you want a restock alert on a particular colour.</p>
<p>Visit the shop, filter by New, and tell us what you want next — your feedback shapes the next drop.</p>
HTML
        ],
        [
            'slug' => 'how-we-pack-every-order',
            'title' => 'How we pack every order',
            'category' => 'Tips',
            'excerpt' => 'From quality check to tissue wrap — the care that goes into your parcel before it leaves.',
            'cover' => $pick(1),
            'published_at' => date('Y-m-d', strtotime('-5 days')),
            'content' => <<<'HTML'
<p>Every order leaves our studio the same way: checked under daylight, folded with care, and packed so it arrives looking as good as it did on the hanger. Packaging is not an afterthought — it is part of the product experience.</p>
<h2>Our packing ritual</h2>
<ol>
<li>Final stitch and fabric check under natural light</li>
<li>Tissue fold so creases stay soft in transit</li>
<li>Branded sleeve, care card, and sealed courier pouch</li>
</ol>
<p>Fragile embellishments get an extra wrap. Sarees are rolled, not crushed. Kurtas are folded at the natural seams so they hang out quickly when you open the box.</p>
<p>If anything feels off when it arrives, send us a photo within 48 hours — we sort exchanges and replacements quickly. Happy unboxing is part of what you paid for.</p>
HTML
        ],
        [
            'slug' => 'festive-edit-under-3999',
            'title' => 'Festive edit under ₹3,999',
            'category' => 'Offers',
            'excerpt' => 'Celebration looks that feel special — without stretching the budget this season.',
            'cover' => $pick(2),
            'published_at' => date('Y-m-d', strtotime('-9 days')),
            'content' => <<<'HTML'
<p>Festival season does not have to mean overspending. We pulled a short list of looks that photograph beautifully and stay under ₹3,999 — strong colour, clean silhouettes, and fabrics that survive a night of dancing.</p>
<h2>How to shop the edit</h2>
<ul>
<li>Start with a solid kurta, then add a statement dupatta</li>
<li>Pick one metallic accent — bangles or earrings — and keep the rest quiet</li>
<li>Choose breathable cotton or light silk blends for long evenings</li>
</ul>
<p>Filter the shop by Offers, or tap through the pieces linked from our Stories this week. New colourways drop every Friday, and we rotate the under-₹3,999 shelf so it never feels stale.</p>
<p>Need help picking for a wedding guest look? Message us with the occasion and city weather — we will shortlist three options from what is in stock today.</p>
HTML
        ],
        [
            'slug' => 'caring-for-silk-at-home',
            'title' => 'Caring for silk at home',
            'category' => 'Tips',
            'excerpt' => 'Simple habits that keep sheen, colour and drape looking new for years.',
            'cover' => $pick(3),
            'published_at' => date('Y-m-d', strtotime('-12 days')),
            'content' => <<<'HTML'
<p>Silk rewards gentle habits. You do not need a specialty lab — a few calm steps at home keep colour deep and drape soft through wedding season and beyond.</p>
<h2>Do this after every wear</h2>
<ul>
<li>Air the piece on a padded hanger for a few hours before folding</li>
<li>Blot spills with a clean cloth — never rub wet silk</li>
<li>Store away from direct sunlight and plastic bags</li>
</ul>
<h2>Washing notes</h2>
<p>Prefer dry clean for heavily embellished sarees. For plain silk blends, a mild detergent, cool water, and a flat dry work well. Iron on low with a cotton cloth between the iron and the fabric.</p>
<p>When in doubt, check the care label we stitch into every piece — or send us a photo of the fabric and we will tell you the safest route.</p>
HTML
        ],
        [
            'slug' => 'studio-visit-this-weekend',
            'title' => 'Studio visit this weekend',
            'category' => 'News',
            'excerpt' => 'Try the new edit in person — styling help, easy returns, and chai on us.',
            'cover' => $pick(4),
            'published_at' => date('Y-m-d', strtotime('-14 days')),
            'content' => <<<'HTML'
<p>If you are nearby this weekend, come try the new edit in person. Seeing drape and colour under real light beats any screen — and our team can help you build a look for the occasion you actually have on the calendar.</p>
<p>Walk-ins are welcome Saturday and Sunday, 11am to 7pm. Bring a reference photo if you like; we will pull options from the floor and the back rack.</p>
<h2>What to expect</h2>
<ul>
<li>Fitting help without pressure</li>
<li>Alteration notes for local tailors</li>
<li>Easy exchange guidance if you shop online later</li>
</ul>
<p>Parking tips and the exact pin are on the Contact page. We will keep a pot of chai warm — see you in the studio.</p>
HTML
        ],
    ];

    $n = 0;
    foreach ($posts as $p) {
        $existing = ashwa_post_by_slug((string)$p['slug'], false);
        $id = $existing ? (int)$existing['id'] : null;
        $r = ashwa_post_save([
            'title' => $p['title'],
            'slug' => $p['slug'],
            'category' => $p['category'],
            'excerpt' => $p['excerpt'],
            'content' => $p['content'],
            'cover' => $p['cover'] ?? '',
            'published_at' => $p['published_at'],
            'published' => 1,
        ], $id);
        if (!empty($r['ok'])) {
            $n++;
        }
    }
    return $n;
}

/**
 * @param array{title?:string,slug?:string,category?:string,excerpt?:string,content?:string,cover?:string,published_at?:string,published?:mixed} $data
 * @return array{ok:bool,error?:string,id?:int}
 */
function ashwa_post_save(array $data, ?int $id = null): array
{
    $title = ashwa_str($data['title'] ?? '', 255);
    if (strlen($title) < 2) {
        return ['ok' => false, 'error' => 'Enter a title.'];
    }
    $categoryId = isset($data['category_id']) ? (int)$data['category_id'] : 0;
    $category = 'News';
    if ($categoryId > 0 && ashwa_post_category_by_id($categoryId)) {
        $category = ashwa_post_category_label(['category_id' => $categoryId, 'category' => '']);
    } else {
        $raw = ashwa_str($data['category'] ?? 'News', 80);
        if ($raw === '') {
            $raw = 'News';
        }
        $categoryId = ashwa_post_category_ensure($raw, null);
        $category = ashwa_post_category_label(['category_id' => $categoryId, 'category' => $raw]);
    }
    $slugIn = ashwa_str($data['slug'] ?? '', 190);
    $slug = ashwa_post_unique_slug($slugIn !== '' ? $slugIn : $title, $id);
    $excerpt = ashwa_str($data['excerpt'] ?? '', 2000);
    $content = (string)($data['content'] ?? '');
    if (mb_strlen($content) > 100000) {
        $content = mb_substr($content, 0, 100000);
    }
    $cover = ashwa_str($data['cover'] ?? '', 255);
    if ($cover !== '' && !preg_match('#^(https?://|/|uploads/)#i', $cover) && !str_contains($cover, '/')) {
        // Relative media key from library
        $cover = ltrim($cover, '/');
    }
    $publishedAt = ashwa_str($data['published_at'] ?? '', 20);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $publishedAt)) {
        $publishedAt = date('Y-m-d');
    }
    $published = !empty($data['published']) ? 1 : 0;
    $t = ashwa_posts_table();
    if ($id) {
        if (!ashwa_post_by_id($id)) {
            return ['ok' => false, 'error' => 'Post not found.'];
        }
        ashwa_exec(
            "UPDATE `{$t}` SET slug=?, title=?, category=?, category_id=?, excerpt=?, content=?, cover=?, published_at=?, published=? WHERE id=?",
            [$slug, $title, $category, $categoryId ?: null, $excerpt, $content, $cover !== '' ? $cover : null, $publishedAt, $published, $id]
        );
        return ['ok' => true, 'id' => $id];
    }
    ashwa_exec(
        "INSERT INTO `{$t}` (slug, title, category, category_id, excerpt, content, cover, published_at, published) VALUES (?,?,?,?,?,?,?,?,?)",
        [$slug, $title, $category, $categoryId ?: null, $excerpt, $content, $cover !== '' ? $cover : null, $publishedAt, $published]
    );
    $newId = (int)ashwa_db()->lastInsertId();
    return ['ok' => true, 'id' => $newId];
}

function ashwa_post_trash(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $row = ashwa_post_by_id($id);
    if (!$row || !empty($row['trashed_at'])) {
        return false;
    }
    ashwa_exec('UPDATE `' . ashwa_posts_table() . '` SET trashed_at=NOW(), published=0 WHERE id=?', [$id]);
    return true;
}

function ashwa_post_restore(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    $row = ashwa_post_by_id($id);
    if (!$row || empty($row['trashed_at'])) {
        return false;
    }
    ashwa_exec('UPDATE `' . ashwa_posts_table() . '` SET trashed_at=NULL, published=0 WHERE id=?', [$id]);
    return true;
}

function ashwa_post_delete(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    ashwa_exec('DELETE FROM `' . ashwa_posts_table() . '` WHERE id=?', [$id]);
    return true;
}

/** Permanently remove posts left in trash longer than retention. */
function ashwa_purge_trashed_posts(): int
{
    $days = ashwa_post_trash_days();
    $t = ashwa_posts_table();
    $rows = ashwa_fetch_all("SELECT id FROM `{$t}` WHERE trashed_at IS NOT NULL AND trashed_at < DATE_SUB(NOW(), INTERVAL ? DAY)", [$days]);
    $n = 0;
    foreach ($rows as $r) {
        if (ashwa_post_delete((int)$r['id'])) {
            $n++;
        }
    }
    return $n;
}

function ashwa_post_cover_url(?string $cover): ?string
{
    $cover = trim((string)$cover);
    if ($cover === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $cover)) {
        return $cover;
    }
    return ashwa_media_url($cover) ?: ashwa_upload_url(ltrim($cover, '/'));
}
