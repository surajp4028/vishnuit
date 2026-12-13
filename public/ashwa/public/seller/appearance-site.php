<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$select = ashwa_ui_select();
$btnDark = ashwa_ui_btn_dark();
$label = ashwa_ui_label();

$siteTabs = [
    'general' => 'General',
    'reading' => 'Reading',
    'writing' => 'Writing',
    'permalinks' => 'Permalinks',
    'discussion' => 'Discussion',
    'media' => 'Media',
];
$tab = ashwa_str($_GET['tab'] ?? 'general', 20);
if (!isset($siteTabs[$tab])) {
    $tab = 'general';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $section = ashwa_str($_POST['section'] ?? 'general', 20);
    if (!isset($siteTabs[$section])) {
        $section = 'general';
    }
    $back = ashwa_url('seller/appearance-site.php?tab=' . $section);

    if ($section === 'general') {
        $name = ashwa_str($_POST['site_title'] ?? '', 120);
        if ($name === '') {
            ashwa_flash('err', 'Site title is required.');
            ashwa_redirect($back);
        }
        $tagline = ashwa_str($_POST['tagline'] ?? '', 180);
        $email = ashwa_str($_POST['admin_email'] ?? '', 180);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            ashwa_flash('err', 'Administration email is not a valid address.');
            ashwa_redirect($back);
        }
        $tz = ashwa_str($_POST['timezone'] ?? 'Asia/Kolkata', 64);
        if (!in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'Asia/Kolkata';
        }
        $dateChoice = ashwa_str($_POST['date_format_choice'] ?? 'F j, Y', 40);
        $dateFmt = $dateChoice === 'custom'
            ? ashwa_site_date_token(ashwa_str($_POST['date_format_custom'] ?? '', 40), 'F j, Y')
            : ashwa_site_date_token($dateChoice, 'F j, Y');
        $timeChoice = ashwa_str($_POST['time_format_choice'] ?? 'g:i a', 20);
        $timeFmt = $timeChoice === 'custom'
            ? ashwa_site_date_token(ashwa_str($_POST['time_format_custom'] ?? '', 20), 'g:i a')
            : ashwa_site_date_token($timeChoice, 'g:i a');
        $week = (int)($_POST['week_starts_on'] ?? 0);
        if ($week < 0 || $week > 6) {
            $week = 0;
        }
        ashwa_option_set('store_name', $name);
        ashwa_option_set('store_tagline', $tagline);
        $contact = array_merge(ashwa_defaults_contact(), (array)ashwa_option('store_contact', []));
        $contact['email'] = $email;
        ashwa_option_set('store_contact', $contact);
        ashwa_site_settings_save([
            'timezone' => $tz,
            'date_format' => $dateFmt,
            'time_format' => $timeFmt,
            'week_starts_on' => $week,
        ]);
        ashwa_flash('ok', 'General settings saved.');
        ashwa_redirect($back);
    }

    if ($section === 'reading') {
        $front = ashwa_str($_POST['show_on_front'] ?? 'store', 20);
        if (!in_array($front, ['store', 'posts', 'page'], true)) {
            $front = 'store';
        }
        $homeId = (int)($_POST['page_on_front'] ?? 0);
        $postsId = (int)($_POST['page_for_posts'] ?? 0);
        $per = (int)($_POST['posts_per_page'] ?? 10);
        if ($front === 'page' && $homeId < 1) {
            ashwa_flash('err', 'Pick a published page for the homepage.');
            ashwa_redirect($back);
        }
        if ($postsId < 1) {
            $blogPage = function_exists('ashwa_page_by_system_key') ? ashwa_page_by_system_key('blog') : null;
            $postsId = $blogPage ? (int)$blogPage['id'] : 0;
        }
        if ($front === 'page' && $homeId > 0 && $homeId === $postsId) {
            ashwa_flash('err', 'Homepage and blog page must be two different pages.');
            ashwa_redirect($back);
        }
        ashwa_site_settings_save([
            'show_on_front' => $front,
            'page_on_front' => max(0, $homeId),
            'page_for_posts' => max(0, $postsId),
            'posts_per_page' => max(1, min(100, $per)),
            'discourage_search' => !empty($_POST['discourage_search']) ? 1 : 0,
        ]);
        ashwa_flash('ok', 'Reading settings saved.');
        ashwa_redirect($back);
    }

    if ($section === 'writing') {
        ashwa_site_settings_save([
            'default_category_id' => max(0, (int)($_POST['default_category_id'] ?? 0)),
        ]);
        ashwa_flash('ok', 'Writing settings saved.');
        ashwa_redirect($back);
    }

    if ($section === 'permalinks') {
        $perm = ashwa_str($_POST['permalink'] ?? 'post', 20);
        if (!in_array($perm, ['plain', 'day', 'month', 'numeric', 'post'], true)) {
            $perm = 'post';
        }
        $base = strtolower(preg_replace('/[^a-z0-9\-]/', '', ashwa_str($_POST['category_base'] ?? 'category', 40)) ?? '');
        if ($base === '' || in_array($base, ashwa_site_reserved_routes(), true)) {
            ashwa_flash('err', 'Category base needs a short name that is not already a site page, such as category.');
            ashwa_redirect($back);
        }
        ashwa_site_settings_save([
            'permalink' => $perm,
            'category_base' => $base,
        ]);
        ashwa_flash('ok', 'Permalink settings saved.');
        ashwa_redirect($back);
    }

    if ($section === 'discussion') {
        ashwa_site_settings_save([
            'comments_open' => !empty($_POST['comments_open']) ? 1 : 0,
            'comment_moderation' => !empty($_POST['comment_moderation']) ? 1 : 0,
        ]);
        ashwa_flash('ok', 'Discussion settings saved.');
        ashwa_redirect($back);
    }

    if ($section === 'media') {
        if (!empty($_POST['build_sizes'])) {
            $n = ashwa_media_build_missing_sizes(40);
            ashwa_flash('ok', $n > 0 ? ('Created sizes for ' . $n . ' image' . ($n === 1 ? '' : 's') . '.') : 'Existing images already have sizes.');
            ashwa_redirect($back);
        }
        $size = static function (string $key, int $fallback): int {
            $n = (int)($_POST[$key] ?? $fallback);
            return max(16, min(8000, $n));
        };
        ashwa_site_settings_save([
            'uploads_yearmonth' => !empty($_POST['uploads_yearmonth']) ? 1 : 0,
            'thumb_w' => $size('thumb_w', 150),
            'thumb_h' => $size('thumb_h', 150),
            'medium_w' => $size('medium_w', 300),
            'medium_h' => $size('medium_h', 300),
            'large_w' => $size('large_w', 1024),
            'large_h' => $size('large_h', 1024),
        ]);
        ashwa_flash('ok', 'Media settings saved.');
        ashwa_redirect($back);
    }
}

ashwa_pages_ensure_seeded();
$s = ashwa_site_settings(true);
$store = ashwa_store_settings();
$pages = ashwa_pages_list_published();
$cats = function_exists('ashwa_post_category_tree') ? ashwa_post_category_tree() : [];
$datePresets = ['F j, Y', 'Y-m-d', 'm/d/Y', 'd/m/Y'];
$timePresets = ['g:i a', 'g:i A', 'H:i'];
$dateChoice = in_array($s['date_format'], $datePresets, true) ? $s['date_format'] : 'custom';
$timeChoice = in_array($s['time_format'], $timePresets, true) ? $s['time_format'] : 'custom';
$weekDays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$blogPrefix = ashwa_posts_path_prefix();
$sample = ashwa_url($blogPrefix . '/hello-world');
$today = time();
$permExamples = [
    'plain' => ashwa_url() . '?p=123',
    'day' => ashwa_url($blogPrefix . '/' . date('Y/m/d', $today) . '/hello-world'),
    'month' => ashwa_url($blogPrefix . '/' . date('Y/m', $today) . '/hello-world'),
    'numeric' => ashwa_url($blogPrefix . '/123'),
    'post' => $sample,
];
$zones = [];
foreach (timezone_identifiers_list() as $z) {
    $region = str_contains($z, '/') ? explode('/', $z, 2)[0] : 'Other';
    $zones[$region][] = $z;
}

ob_start();
?>
<div class="ashwa-appear ashwa-site space-y-3">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div class="ashwa-site-head">
    <h1 class="font-display text-xl font-extrabold tracking-tight">Overview</h1>
    <p class="mt-0.5 text-[13px] text-muted">Homepage, blog page, timezone, and how post links are built.</p>
  </div>

  <div class="ashwa-site-layout">
  <nav class="ashwa-site-nav" aria-label="Overview">
    <?php foreach ($siteTabs as $key => $lab): ?>
      <a href="<?= e(ashwa_url('seller/appearance-site.php?tab=' . $key)) ?>" class="<?= $tab === (string)$key ? 'is-on' : '' ?>"><?= e((string)$lab) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="ashwa-site-main">
  <?= ashwa_seller_flash() ?>

  <?php if ($tab === 'general'): ?>
    <form method="post" class="<?= e($card) ?> overflow-hidden">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="section" value="general">
      <div class="ashwa-panel-hd"><div><p class="text-[13px] font-bold">General</p><p class="text-[11px] text-muted">Site title, tagline, email, timezone, and how dates are written.</p></div></div>
      <div class="ashwa-panel-bd space-y-3">
        <label class="block"><span class="<?= e($label) ?>">Site title</span>
          <input name="site_title" value="<?= e((string)$store['name']) ?>" class="<?= e($input) ?>" required>
        </label>
        <label class="block"><span class="<?= e($label) ?>">Tagline</span>
          <input name="tagline" value="<?= e((string)$store['tagline']) ?>" class="<?= e($input) ?>" placeholder="In a few words, what this site is about">
        </label>
        <label class="block"><span class="<?= e($label) ?>">Administration email</span>
          <input type="email" name="admin_email" value="<?= e((string)($store['contact']['email'] ?? '')) ?>" class="<?= e($input) ?>" placeholder="you@store.com">
        </label>
        <label class="block"><span class="<?= e($label) ?>">Timezone</span>
          <div class="ashwa-select"><select name="timezone" class="<?= e($select) ?>">
            <?php foreach ($zones as $region => $list): ?>
              <optgroup label="<?= e($region) ?>">
                <?php foreach ($list as $z): ?>
                  <option value="<?= e($z) ?>" <?= $s['timezone'] === $z ? 'selected' : '' ?>><?= e($z) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endforeach; ?>
          </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
        </label>
        <fieldset class="ashwa-site-options">
          <legend class="<?= e($label) ?>">Date format</legend>
          <?php foreach ($datePresets as $fmt): ?>
            <label class="ashwa-opt">
              <input type="radio" name="date_format_choice" value="<?= e($fmt) ?>" <?= $dateChoice === $fmt ? 'checked' : '' ?>>
              <span class="ashwa-opt-copy"><span><?= e(date($fmt)) ?></span><span class="ashwa-opt-meta"><?= e($fmt) ?></span></span>
            </label>
          <?php endforeach; ?>
          <label class="ashwa-opt">
            <input type="radio" name="date_format_choice" value="custom" <?= $dateChoice === 'custom' ? 'checked' : '' ?>>
            <span class="ashwa-opt-copy"><span>Custom</span>
              <input name="date_format_custom" value="<?= e($dateChoice === 'custom' ? (string)$s['date_format'] : '') ?>" class="<?= e($input) ?> !w-36" placeholder="F j, Y" onclick="this.closest('label').querySelector('input[type=radio]').checked = true">
            </span>
          </label>
        </fieldset>
        <fieldset class="ashwa-site-options">
          <legend class="<?= e($label) ?>">Time format</legend>
          <?php foreach ($timePresets as $fmt): ?>
            <label class="ashwa-opt">
              <input type="radio" name="time_format_choice" value="<?= e($fmt) ?>" <?= $timeChoice === $fmt ? 'checked' : '' ?>>
              <span class="ashwa-opt-copy"><span><?= e(date($fmt)) ?></span><span class="ashwa-opt-meta"><?= e($fmt) ?></span></span>
            </label>
          <?php endforeach; ?>
          <label class="ashwa-opt">
            <input type="radio" name="time_format_choice" value="custom" <?= $timeChoice === 'custom' ? 'checked' : '' ?>>
            <span class="ashwa-opt-copy"><span>Custom</span>
              <input name="time_format_custom" value="<?= e($timeChoice === 'custom' ? (string)$s['time_format'] : '') ?>" class="<?= e($input) ?> !w-28" placeholder="g:i a" onclick="this.closest('label').querySelector('input[type=radio]').checked = true">
            </span>
          </label>
        </fieldset>
        <label class="block"><span class="<?= e($label) ?>">Week starts on</span>
          <div class="ashwa-select"><select name="week_starts_on" class="<?= e($select) ?>">
            <?php foreach ($weekDays as $i => $day): ?>
              <option value="<?= $i ?>" <?= (int)$s['week_starts_on'] === $i ? 'selected' : '' ?>><?= e($day) ?></option>
            <?php endforeach; ?>
          </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
        </label>
        <button type="submit" class="<?= e($btnDark) ?>">Save changes</button>
      </div>
    </form>
  <?php elseif ($tab === 'reading'): ?>
    <form method="post" class="<?= e($card) ?> overflow-hidden">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="section" value="reading">
      <div class="ashwa-panel-hd"><div><p class="text-[13px] font-bold">Reading</p><p class="text-[11px] text-muted">What the homepage shows, which page is the blog, and how many posts a page lists.</p></div></div>
      <div class="ashwa-panel-bd space-y-3">
        <fieldset class="space-y-2">
          <legend class="<?= e($label) ?>">Your homepage displays</legend>
          <?php
          $frontChoices = [
              'store' => ['Your store', 'The shop stays on the homepage. The blog stays on its own page.'],
              'posts' => ['Your latest posts', 'The blog becomes the homepage. The shop stays at /shop.'],
              'page' => ['A static page', 'Choose one published page as the homepage, and a different page for the blog.'],
          ];
          foreach ($frontChoices as $val => $meta):
            $on = $s['show_on_front'] === $val;
          ?>
            <label class="ashwa-opt ashwa-opt-card <?= $on ? 'is-on' : '' ?>">
              <input type="radio" name="show_on_front" value="<?= e($val) ?>" <?= $on ? 'checked' : '' ?>>
              <span><span class="font-semibold"><?= e($meta[0]) ?></span><span class="mt-0.5 block text-[12px] text-muted"><?= e($meta[1]) ?></span></span>
            </label>
          <?php endforeach; ?>
        </fieldset>
        <label class="block"><span class="<?= e($label) ?>">Homepage</span>
          <div class="ashwa-select"><select name="page_on_front" class="<?= e($select) ?>">
            <option value="0">— Select —</option>
            <?php foreach ($pages as $pg): ?>
              <option value="<?= (int)$pg['id'] ?>" <?= (int)$s['page_on_front'] === (int)$pg['id'] ? 'selected' : '' ?>><?= e((string)$pg['title']) ?></option>
            <?php endforeach; ?>
          </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
          <p class="mt-1 text-[11px] text-muted"><?= ashwa_theme_supports('coded_front') ? 'This theme draws Home in code. Its text editor stays off, so choosing that page here does not replace the shop design.' : 'The active theme draws the page you pick. Write that page in Pages.' ?></p>
        </label>
        <label class="block"><span class="<?= e($label) ?>">Posts page</span>
          <div class="ashwa-select"><select name="page_for_posts" class="<?= e($select) ?>">
            <option value="0">Blog page</option>
            <?php foreach ($pages as $pg): ?>
              <option value="<?= (int)$pg['id'] ?>" <?= (int)$s['page_for_posts'] === (int)$pg['id'] ? 'selected' : '' ?>><?= e((string)$pg['title']) ?></option>
            <?php endforeach; ?>
          </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
          <p class="mt-1 text-[11px] text-muted">This page is the blog. Its address is /<?= e($blogPrefix) ?>, and each post is /<?= e($blogPrefix) ?>/post-name. The same page is in the main header.</p>
        </label>
        <label class="block"><span class="<?= e($label) ?>">Blog pages show at most</span>
          <input type="number" min="1" max="100" name="posts_per_page" value="<?= (int)$s['posts_per_page'] ?>" class="<?= e($input) ?> !w-24">
        </label>
        <label class="ashwa-opt">
          <input type="checkbox" name="discourage_search" value="1" <?= !empty($s['discourage_search']) ? 'checked' : '' ?>>
          <span>Discourage search engines from indexing this site</span>
        </label>
        <button type="submit" class="<?= e($btnDark) ?>">Save changes</button>
      </div>
    </form>
  <?php elseif ($tab === 'writing'): ?>
    <form method="post" class="<?= e($card) ?> overflow-hidden">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="section" value="writing">
      <div class="ashwa-panel-hd"><div><p class="text-[13px] font-bold">Writing</p><p class="text-[11px] text-muted">The category a new blog starts in.</p></div></div>
      <div class="ashwa-panel-bd space-y-3">
        <label class="block"><span class="<?= e($label) ?>">Default post category</span>
          <div class="ashwa-select"><select name="default_category_id" class="<?= e($select) ?>">
            <option value="0">First category</option>
            <?php foreach ($cats as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= (int)$s['default_category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e(str_repeat('— ', (int)($c['_depth'] ?? 0)) . (string)($c['_label'] ?? $c['name'])) ?></option>
            <?php endforeach; ?>
          </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
        </label>
        <button type="submit" class="<?= e($btnDark) ?>">Save changes</button>
      </div>
    </form>
  <?php elseif ($tab === 'permalinks'): ?>
    <form method="post" class="<?= e($card) ?> overflow-hidden">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="section" value="permalinks">
      <div class="ashwa-panel-hd"><div><p class="text-[13px] font-bold">Permalink structure</p><p class="text-[11px] text-muted">Post name is the default. Links follow the blog page slug. Older /news links open the same posts.</p></div></div>
      <div class="ashwa-panel-bd space-y-2">
        <?php
        $permLabels = [
            'plain' => 'Plain',
            'day' => 'Day and name',
            'month' => 'Month and name',
            'numeric' => 'Numeric',
            'post' => 'Post name',
        ];
        foreach ($permLabels as $key => $lab):
          $on = $s['permalink'] === $key;
        ?>
          <label class="ashwa-opt ashwa-opt-card <?= $on ? 'is-on' : '' ?>">
            <input type="radio" name="permalink" value="<?= e($key) ?>" <?= $on ? 'checked' : '' ?>>
            <span class="min-w-0"><span class="font-semibold"><?= e($lab) ?><?= $key === 'post' ? ' · default' : '' ?></span><span class="mt-0.5 block break-all text-[12px] text-muted"><?= e($permExamples[$key]) ?></span></span>
          </label>
        <?php endforeach; ?>
        <label class="mt-3 block"><span class="<?= e($label) ?>">Category base</span>
          <input name="category_base" value="<?= e((string)$s['category_base']) ?>" class="<?= e($input) ?> !max-w-xs" placeholder="category">
          <p class="mt-1 text-[11px] text-muted">Example: <?= e(ashwa_url((string)$s['category_base'] . '/updates')) ?></p>
        </label>
        <button type="submit" class="<?= e($btnDark) ?>">Save changes</button>
      </div>
    </form>
  <?php elseif ($tab === 'discussion'): ?>
    <form method="post" class="<?= e($card) ?> overflow-hidden">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="section" value="discussion">
      <div class="ashwa-panel-hd"><div><p class="text-[13px] font-bold">Discussion</p><p class="text-[11px] text-muted">Comments show under each blog. Approve them from <a class="font-semibold text-foreground underline-offset-2 hover:underline" href="<?= e(ashwa_url('seller/comments.php')) ?>">Comments</a>.</p></div></div>
      <div class="ashwa-panel-bd space-y-3">
        <label class="ashwa-opt">
          <input type="checkbox" name="comments_open" value="1" <?= !empty($s['comments_open']) ? 'checked' : '' ?>>
          <span>Allow people to submit comments on new posts</span>
        </label>
        <label class="ashwa-opt">
          <input type="checkbox" name="comment_moderation" value="1" <?= !empty($s['comment_moderation']) ? 'checked' : '' ?>>
          <span>Comment must be manually approved</span>
        </label>
        <button type="submit" class="<?= e($btnDark) ?>">Save changes</button>
      </div>
    </form>
  <?php else: ?>
    <form method="post" class="<?= e($card) ?> overflow-hidden">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="section" value="media">
      <div class="ashwa-panel-hd"><div><p class="text-[13px] font-bold">Media</p><p class="text-[11px] text-muted">New uploads keep the original and also save a thumbnail, a medium size, and a large size. Month folders apply to new uploads.</p></div></div>
      <div class="ashwa-panel-bd space-y-3">
        <label class="ashwa-opt">
          <input type="checkbox" name="uploads_yearmonth" value="1" <?= !empty($s['uploads_yearmonth']) ? 'checked' : '' ?>>
          <span>Organize my uploads into month- and year-based folders</span>
        </label>
        <?php
        $sizes = [
            ['Thumbnail', 'thumb_w', 'thumb_h'],
            ['Medium', 'medium_w', 'medium_h'],
            ['Large', 'large_w', 'large_h'],
        ];
        foreach ($sizes as [$lab, $wk, $hk]): ?>
          <div class="flex flex-wrap items-end gap-2">
            <span class="w-24 text-[13px] font-semibold"><?= e($lab) ?></span>
            <label class="block"><span class="<?= e($label) ?>">Width</span>
              <input type="number" min="16" name="<?= e($wk) ?>" value="<?= (int)$s[$wk] ?>" class="<?= e($input) ?> !w-24">
            </label>
            <label class="block"><span class="<?= e($label) ?>">Height</span>
              <input type="number" min="16" name="<?= e($hk) ?>" value="<?= (int)$s[$hk] ?>" class="<?= e($input) ?> !w-24">
            </label>
          </div>
        <?php endforeach; ?>
        <div class="flex flex-wrap items-center gap-2">
          <button type="submit" class="<?= e($btnDark) ?>">Save changes</button>
          <button type="submit" name="build_sizes" value="1" class="<?= e(ashwa_ui_btn_light()) ?>">Create sizes for existing images</button>
        </div>
      </div>
    </form>
  <?php endif; ?>
  </div>
  </div>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Overview';
require ASHWA_ROOT . '/templates/layouts/seller.php';
