<?php
declare(strict_types=1);

/**
 * Lightweight XLSX (OOXML) export/import for Ashwa products.
 * WooCommerce-style columns so Ashwa↔Ashwa transfers stay familiar.
 */

/**
 * Woo-style path label: "Men > T-Shirts" when the category has a parent.
 *
 * @param array<int, array{id:int,name:string,parent_id:?int}> $byId
 */
function ashwa_category_path_label(int $id, array $byId): string
{
    $c = $byId[$id] ?? null;
    if (!$c) {
        return '';
    }
    $pid = $c['parent_id'] ?? null;
    if ($pid && isset($byId[$pid])) {
        return $byId[$pid]['name'] . ' > ' . $c['name'];
    }
    return (string)$c['name'];
}

/**
 * Ensure a Woo-style category path exists ("Parent > Child" or just "Name").
 * Creates missing parent then the leaf. Returns leaf id (0 if empty).
 *
 * @param array<string,int> $cache key = "{parentId}:{lowerName}"
 */
function ashwa_category_ensure_path(string $path, array &$cache): int
{
    $parts = array_values(array_filter(array_map('trim', explode('>', $path)), static fn($s) => $s !== ''));
    $parts = array_slice($parts, 0, 2); // main → sub only
    if (!$parts) {
        return 0;
    }
    $t = ashwa_table('categories');
    $parentId = null;
    $leafId = 0;
    foreach ($parts as $i => $rawName) {
        $name = ashwa_str($rawName, 80);
        if ($name === '') {
            continue;
        }
        $pkey = ($parentId ?? 0) . ':' . mb_strtolower($name);
        if (isset($cache[$pkey])) {
            $leafId = $cache[$pkey];
            $parentId = $leafId;
            continue;
        }
        if ($parentId) {
            $ex = ashwa_fetch("SELECT id FROM `{$t}` WHERE parent_id=? AND LOWER(name)=LOWER(?) LIMIT 1", [$parentId, $name]);
        } else {
            $ex = ashwa_fetch("SELECT id FROM `{$t}` WHERE parent_id IS NULL AND LOWER(name)=LOWER(?) LIMIT 1", [$name]);
        }
        if ($ex) {
            $leafId = (int)$ex['id'];
        } else {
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
            $sort = (int)(ashwa_fetch(
                "SELECT COALESCE(MAX(sort),0)+10 n FROM `{$t}`" . ($parentId ? ' WHERE parent_id=?' : ' WHERE parent_id IS NULL'),
                $parentId ? [$parentId] : []
            )['n'] ?? 10);
            ashwa_exec("INSERT INTO `{$t}` (parent_id, name, slug, sort) VALUES (?,?,?,?)", [$parentId, $name, $slug, $sort]);
            $leafId = (int)ashwa_db()->lastInsertId();
        }
        $cache[$pkey] = $leafId;
        $parentId = $leafId;
    }
    return $leafId;
}

/**
 * Normalize an image/video path from a spreadsheet into a store-relative upload key
 * (e.g. `2026/12/demo.jpg`). Accepts absolute same-site URLs, `/…/uploads/…` web
 * paths, or keys already relative. Cross-site http(s) URLs are kept absolute
 * (caller may download them via ashwa_xlsx_ingest_image_ref).
 */
function ashwa_xlsx_normalize_upload_ref(string $ref): string
{
    $ref = trim($ref);
    if ($ref === '') {
        return '';
    }
    $ref = str_replace('\\', '/', $ref);
    if (preg_match('#^https?://#i', $ref)) {
        $host = (string)(parse_url($ref, PHP_URL_HOST) ?? '');
        $path = (string)(parse_url($ref, PHP_URL_PATH) ?? '');
        $siteHost = (string)(parse_url(ashwa_base_url(), PHP_URL_HOST) ?? '');
        if ($host !== '' && $siteHost !== '' && strcasecmp($host, $siteHost) === 0) {
            $ref = $path;
        } else {
            return $ref;
        }
    }
    if (preg_match('#(?:^|/)uploads/(.+)$#i', $ref, $m)) {
        return ltrim((string)$m[1], '/');
    }
    return ltrim($ref, '/');
}

/**
 * Woo-style: download a remote http(s) image into public/uploads and return the relative key.
 * Same-site / already-local refs are normalized without downloading.
 * Static $cache dedupes within one import run.
 */
function ashwa_xlsx_ingest_image_ref(string $ref): string
{
    static $cache = [];
    $ref = trim($ref);
    if ($ref === '') {
        return '';
    }
    if (isset($cache[$ref])) {
        return $cache[$ref];
    }

    $norm = ashwa_xlsx_normalize_upload_ref($ref);
    if ($norm === '') {
        return $cache[$ref] = '';
    }

    // Remote absolute URL → download into uploads/
    if (preg_match('#^https?://#i', $norm)) {
        $bin = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($norm);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 45,
                CURLOPT_USERAGENT => 'AshwaProductImport/1.0',
            ]);
            $bin = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 400 || !$bin) {
                $bin = null;
            }
        }
        if ($bin === null) {
            $ctx = stream_context_create(['http' => [
                'timeout' => 45,
                'header' => "User-Agent: AshwaProductImport/1.0\r\n",
            ]]);
            $bin = @file_get_contents($norm, false, $ctx) ?: null;
        }
        if (!$bin || strlen($bin) < 500) {
            return $cache[$ref] = '';
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bin) ?: '';
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($extMap[$mime])) {
            // Vishnuit proxy often serves webp/jpeg without a clear path ext
            $ext = 'jpg';
            if (str_starts_with($bin, "\x89PNG")) {
                $ext = 'png';
                $mime = 'image/png';
            } elseif (str_starts_with($bin, 'RIFF') && str_contains(substr($bin, 0, 16), 'WEBP')) {
                $ext = 'webp';
                $mime = 'image/webp';
            } else {
                $mime = 'image/jpeg';
            }
        } else {
            $ext = $extMap[$mime];
        }
        $ym = date('Y/m');
        $destDir = ashwa_uploads_dir() . '/' . $ym;
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }
        $name = bin2hex(random_bytes(8)) . '.' . $ext;
        $rel = $ym . '/' . $name;
        $full = ashwa_uploads_dir() . '/' . $rel;
        if (@file_put_contents($full, $bin) === false) {
            return $cache[$ref] = '';
        }
        $w = $h = null;
        $size = @getimagesize($full);
        if (is_array($size)) {
            $w = $size[0] ?? null;
            $h = $size[1] ?? null;
        }
        $t = ashwa_table('media');
        ashwa_exec(
            "INSERT INTO `{$t}` (path, name, mime, bytes, width, height, kind) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$rel, $name, $mime, strlen($bin), $w, $h, 'product']
        );
        return $cache[$ref] = $rel;
    }

    // Local relative path — keep if the file exists, else drop
    $full = ashwa_uploads_dir() . '/' . ltrim($norm, '/');
    if (is_file($full)) {
        return $cache[$ref] = $norm;
    }
    // Still return normalized local key (may exist later / was already imported)
    return $cache[$ref] = $norm;
}

/**
 * Fix products whose images/video/size_chart were saved as web paths
 * (`/ashwa/uploads/…`) which break thumbnails via double-prefixing.
 * @return int number of product rows repaired
 */
function ashwa_products_repair_media_paths(): int
{
    $t = ashwa_table('products');
    $fixed = 0;
    foreach (ashwa_fetch_all("SELECT id, images, video, size_chart FROM `{$t}`") as $p) {
        $changed = false;
        $imgs = json_decode((string)($p['images'] ?? '[]'), true);
        if (!is_array($imgs)) {
            $imgs = [];
        }
        $newImgs = [];
        foreach ($imgs as $im) {
            $norm = ashwa_xlsx_normalize_upload_ref((string)$im);
            if ($norm === '') {
                continue;
            }
            if ($norm !== (string)$im) {
                $changed = true;
            }
            $newImgs[] = $norm;
        }
        $video = (string)($p['video'] ?? '');
        $newVideo = $video !== '' ? ashwa_xlsx_normalize_upload_ref($video) : '';
        if ($newVideo !== $video) {
            $changed = true;
        }
        $sc = (string)($p['size_chart'] ?? '');
        $newSc = $sc;
        if ($sc !== '' && function_exists('ashwa_is_size_chart_image') && ashwa_is_size_chart_image($sc)) {
            $newSc = ashwa_xlsx_normalize_upload_ref($sc);
            if ($newSc !== $sc) {
                $changed = true;
            }
        }
        if (!$changed) {
            continue;
        }
        ashwa_exec(
            "UPDATE `{$t}` SET images=?, video=?, size_chart=? WHERE id=?",
            [
                json_encode(array_values($newImgs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $newVideo !== '' ? $newVideo : null,
                $newSc !== '' ? $newSc : null,
                (int)$p['id'],
            ]
        );
        $fixed++;
    }
    return $fixed;
}

/** Header labels for product spreadsheet (Woo-compatible first). */
function ashwa_products_xlsx_headers(): array
{
    return [
        'ID',
        'Type',
        'SKU',
        'Name',
        'Published',
        'Is featured?',
        'Categories',
        'Description',
        'Regular price',
        'Sale price',
        'Stock',
        'Low stock',
        'Images',
        'Video',
        'GST rate',
        'GST class',
        'HSN',
        'Weight (kg)',
        'Length (cm)',
        'Width (cm)',
        'Height (cm)',
        'External URL',
        'Size chart',
        'Slug',
        'Attribute 1 name',
        'Attribute 1 value(s)',
        'Attribute 2 name',
        'Attribute 2 value(s)',
        'Attribute 3 name',
        'Attribute 3 value(s)',
        'Meta: variants',
        'Meta: related',
        'Meta: status',
        'Meta: digital_files',
    ];
}

/**
 * Build spreadsheet rows for products.
 * @param list<array<string,mixed>> $products
 * @return list<list<string|int|float|null>>
 */
function ashwa_products_xlsx_rows(array $products): array
{
    $headers = ashwa_products_xlsx_headers();
    $out = [$headers];
    $catMap = ashwa_products_category_map(array_map(static fn($p) => (int)$p['id'], $products));
    $byId = [];
    foreach (ashwa_fetch_all('SELECT id, name, parent_id FROM `' . ashwa_table('categories') . '`') as $c) {
        $byId[(int)$c['id']] = [
            'id' => (int)$c['id'],
            'name' => (string)$c['name'],
            'parent_id' => isset($c['parent_id']) && $c['parent_id'] !== null && $c['parent_id'] !== ''
                ? (int)$c['parent_id']
                : null,
        ];
    }

    foreach ($products as $p) {
        if (($p['status'] ?? '') === 'trash') {
            continue;
        }
        $type = (string)($p['product_type'] ?? 'simple');
        if ($type === 'affiliate') {
            $type = 'external';
        }
        $cids = $catMap[(int)$p['id']] ?? [];
        if (!$cids && !empty($p['category_id'])) {
            $cids = [(int)$p['category_id']];
        }
        $cats = [];
        foreach ($cids as $cid) {
            $label = ashwa_category_path_label($cid, $byId);
            if ($label !== '') {
                $cats[] = $label;
            }
        }
        $imgs = json_decode($p['images'] ?? '[]', true) ?: [];
        $imgUrls = [];
        foreach ((array)$imgs as $im) {
            $im = trim((string)$im);
            if ($im === '') {
                continue;
            }
            $imgUrls[] = preg_match('#^https?://#i', $im) ? $im : ashwa_media_url($im);
        }
        $box = [];
        if (!empty($p['ship_box'])) {
            $box = is_string($p['ship_box']) ? (json_decode($p['ship_box'], true) ?: []) : (array)$p['ship_box'];
        }
        $options = json_decode($p['options'] ?? '[]', true) ?: [];
        $attrs = [['', ''], ['', ''], ['', '']];
        if (is_array($options)) {
            $i = 0;
            foreach (array_slice($options, 0, 3) as $o) {
                if (!is_array($o)) {
                    continue;
                }
                $attrs[$i][0] = (string)($o['name'] ?? '');
                $vals = array_map('strval', (array)($o['values'] ?? []));
                $attrs[$i][1] = implode(', ', $vals);
                $i++;
            }
        }
        $published = ($p['status'] ?? '') === 'active' ? 1 : 0;
        $out[] = [
            (int)$p['id'],
            $type,
            (string)($p['sku'] ?? ''),
            (string)$p['name'],
            $published,
            !empty($p['featured']) ? 1 : 0,
            implode(', ', $cats),
            (string)($p['description'] ?? ''),
            $p['price'] !== null && $p['price'] !== '' ? (0 + (float)$p['price']) : '',
            $p['compare_price'] !== null && $p['compare_price'] !== '' ? (0 + (float)$p['compare_price']) : '',
            $p['stock'] !== null && $p['stock'] !== '' ? (int)$p['stock'] : '',
            $p['low_stock'] !== null && $p['low_stock'] !== '' ? (int)$p['low_stock'] : '',
            implode(', ', $imgUrls),
            (string)($p['video'] ?? ''),
            $p['gst_rate'] !== null && $p['gst_rate'] !== '' ? (0 + (float)$p['gst_rate']) : '',
            (string)($p['gst_class'] ?? ''),
            (string)($p['hsn'] ?? ''),
            $box['w'] ?? '',
            $box['l'] ?? '',
            $box['b'] ?? '',
            $box['h'] ?? '',
            (string)($p['affiliate_url'] ?? ''),
            (string)($p['size_chart'] ?? ''),
            (string)($p['slug'] ?? ''),
            $attrs[0][0],
            $attrs[0][1],
            $attrs[1][0],
            $attrs[1][1],
            $attrs[2][0],
            $attrs[2][1],
            (string)($p['variants'] ?? ''),
            (string)($p['related'] ?? ''),
            (string)($p['status'] ?? 'draft'),
            $type === 'digital' ? (string)($p['digital_files'] ?? '') : '',
        ];
    }
    return $out;
}

/** Escape XML text. */
function ashwa_xlsx_xml(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

/**
 * Write rows to an .xlsx binary string.
 * @param list<list<mixed>> $rows
 */
function ashwa_xlsx_build(array $rows, string $sheetName = 'Products'): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive required for Excel export.');
    }
    $sheetName = preg_replace('/[\\\\\/\?\*\[\]:]/', '', $sheetName) ?: 'Products';
    $sheetName = mb_substr($sheetName, 0, 31);

    $cols = 0;
    foreach ($rows as $r) {
        $cols = max($cols, count($r));
    }
    $colLetter = static function (int $n): string {
        $s = '';
        while ($n > 0) {
            $n--;
            $s = chr(65 + ($n % 26)) . $s;
            $n = intdiv($n, 26);
        }
        return $s ?: 'A';
    };
    $lastCol = $colLetter(max(1, $cols));
    $lastRow = max(1, count($rows));

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetPr><outlinePr summaryBelow="1"/></sheetPr>'
        . '<dimension ref="A1:' . $lastCol . $lastRow . '"/>'
        . '<sheetViews><sheetView workbookViewId="0" tabSelected="1"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18" defaultColWidth="14"/>'
        . '<cols>';
    for ($c = 1; $c <= $cols; $c++) {
        $w = 14;
        if ($c === 4) {
            $w = 28;
        } elseif ($c === 7 || $c === 8 || $c === 13) {
            $w = 32;
        } elseif ($c === 1) {
            $w = 8;
        }
        $sheet .= '<col min="' . $c . '" max="' . $c . '" width="' . $w . '" customWidth="1"/>';
    }
    $sheet .= '</cols><sheetData>';

    foreach ($rows as $ri => $row) {
        $r = $ri + 1;
        $ht = $ri === 0 ? ' ht="24" customHeight="1"' : '';
        $sheet .= '<row r="' . $r . '"' . $ht . '>';
        foreach ($row as $ci => $val) {
            $cell = $colLetter($ci + 1) . $r;
            $style = $ri === 0 ? ' s="1"' : (($ci === 0 || $ci === 4 || $ci === 5) && is_numeric($val) ? ' s="2"' : ' s="0"');
            if ($val === null || $val === '') {
                // Prefer explicit empty element over `<c …/>` so importers never
                // confuse self-closing tags with the next cell's content.
                $sheet .= '<c r="' . $cell . '"' . $style . '></c>';
                continue;
            }
            if (is_int($val) || is_float($val) || (is_string($val) && is_numeric($val) && !preg_match('/^0\d/', $val))) {
                $sheet .= '<c r="' . $cell . '"' . $style . ' t="n"><v>' . ashwa_xlsx_xml((string)(0 + $val)) . '</v></c>';
            } else {
                $sheet .= '<c r="' . $cell . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">' . ashwa_xlsx_xml((string)$val) . '</t></is></c>';
            }
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData>'
        . '<autoFilter ref="A1:' . $lastCol . '1"/>'
        . '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75"/>'
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3">'
        . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF111827"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFE5E7EB"/></left><right style="thin"><color rgb="FFE5E7EB"/></right>'
        . '<top style="thin"><color rgb="FFE5E7EB"/></top><bottom style="thin"><color rgb="FFE5E7EB"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . ashwa_xlsx_xml($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'ashwa_xlsx_');
    if ($tmp === false) {
        throw new RuntimeException('Could not create temp file.');
    }
    @unlink($tmp);
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create xlsx archive.');
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();
    $bin = file_get_contents($tmp);
    @unlink($tmp);
    if ($bin === false) {
        throw new RuntimeException('Failed to read xlsx.');
    }
    return $bin;
}

/**
 * Read first sheet of an .xlsx into rows of strings.
 * @return list<list<string>>
 */
function ashwa_xlsx_parse(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive required for Excel import.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Could not open spreadsheet.');
    }
    $shared = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        if (preg_match_all('/<si\b[^>]*>(.*?)<\/si>/s', $ss, $sis)) {
            foreach ($sis[1] as $si) {
                if (preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $si, $ts)) {
                    $shared[] = html_entity_decode(implode('', $ts[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                } else {
                    $shared[] = '';
                }
            }
        }
    }
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if ($sheetXml === false) {
        // pick first worksheet
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (is_string($name) && str_starts_with($name, 'xl/worksheets/') && str_ends_with($name, '.xml')) {
                $sheetXml = $zip->getFromIndex($i);
                break;
            }
        }
    }
    $zip->close();
    if (!is_string($sheetXml) || $sheetXml === '') {
        throw new RuntimeException('No worksheet found in file.');
    }

    $rows = [];
    if (!preg_match_all('/<row\b[^>]*>(.*?)<\/row>/s', $sheetXml, $rowMatches)) {
        return [];
    }
    foreach ($rowMatches[1] as $rowXml) {
        $cells = [];
        // Match self-closing empty cells FIRST. `<c …/>` must not use the
        // `>(.*?)</c>` branch — `[^>]*` would eat the `/` and swallow the next cell
        // (e.g. empty SKU column wiping Name on Ashwa→Ashwa re-import).
        if (preg_match_all('/<c\b([^>]*?)(?:\/>|>(.*?)<\/c>)/s', $rowXml, $cellMatches, PREG_SET_ORDER)) {
            $colIndex = 0;
            foreach ($cellMatches as $cm) {
                $attrs = $cm[1] ?? '';
                $inner = $cm[2] ?? '';
                $col = $colIndex;
                if (preg_match('/\br="([A-Z]+)\d+"/i', $attrs, $rm)) {
                    $col = 0;
                    $letters = strtoupper($rm[1]);
                    for ($i = 0; $i < strlen($letters); $i++) {
                        $col = $col * 26 + (ord($letters[$i]) - 64);
                    }
                    $col--;
                }
                $type = '';
                if (preg_match('/\bt="([^"]+)"/', $attrs, $tm)) {
                    $type = $tm[1];
                }
                $val = '';
                if ($type === 's') {
                    if (preg_match('/<v>(.*?)<\/v>/s', $inner, $vm)) {
                        $idx = (int)$vm[1];
                        $val = $shared[$idx] ?? '';
                    }
                } elseif ($type === 'inlineStr') {
                    if (preg_match_all('/<t[^>]*>(.*?)<\/t>/s', $inner, $ts)) {
                        $val = html_entity_decode(implode('', $ts[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                    }
                } elseif ($type === 'b') {
                    $val = (preg_match('/<v>(.*?)<\/v>/s', $inner, $vm) && $vm[1] === '1') ? '1' : '0';
                } else {
                    if (preg_match('/<v>(.*?)<\/v>/s', $inner, $vm)) {
                        $val = html_entity_decode($vm[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                    }
                }
                $cells[$col] = $val;
                $colIndex = $col + 1;
            }
        }
        if (!$cells) {
            continue;
        }
        $max = max(array_keys($cells));
        $row = [];
        for ($i = 0; $i <= $max; $i++) {
            $row[] = (string)($cells[$i] ?? '');
        }
        $rows[] = $row;
    }
    return $rows;
}

/**
 * Import products from parsed spreadsheet rows.
 * @param list<list<string>> $rows
 * @return array{created:int,updated:int,skipped:int,errors:list<string>,skips:list<string>}
 */
/**
 * Cartesian variant keys — same shape as product-editor.js (`Size:S / Color:Red`).
 *
 * @param list<array{name:string,values:list<string>}> $options
 * @return list<string>
 */
function ashwa_xlsx_cartesian_keys(array $options): array
{
    $lists = array_values(array_filter($options, static fn($o) => !empty($o['name']) && !empty($o['values'])));
    if (!$lists) {
        return [];
    }
    $acc = [];
    foreach ($lists as $o) {
        $name = (string)$o['name'];
        $vals = array_values(array_map('strval', (array)$o['values']));
        if (!$acc) {
            foreach ($vals as $v) {
                $acc[] = $name . ':' . $v;
            }
            continue;
        }
        $next = [];
        foreach ($acc as $a) {
            foreach ($vals as $v) {
                $next[] = $a . ' / ' . $name . ':' . $v;
            }
        }
        $acc = $next;
    }
    return array_slice($acc, 0, 200);
}

/**
 * @param list<array{name:string,values:list<string>}> $options
 * @return list<array{key:string,price:?float,stock:?int,sku:?string}>
 */
function ashwa_xlsx_generate_variants(array $options, float $price, ?int $stock): array
{
    $out = [];
    foreach (ashwa_xlsx_cartesian_keys($options) as $key) {
        $out[] = [
            'key' => $key,
            'price' => $price > 0 ? $price : null,
            'stock' => $stock,
            'sku' => null,
        ];
    }
    return $out;
}

/** Merge option names/values into the store attribute library. */
function ashwa_xlsx_merge_attr_library(array $options): void
{
    if (!$options) {
        return;
    }
    $lib = ashwa_option('store_attributes', []);
    if (!is_array($lib)) {
        $lib = [];
    }
    $changed = false;
    foreach ($options as $o) {
        $name = trim((string)($o['name'] ?? ''));
        $vals = array_values(array_filter(array_map(static fn($v) => trim((string)$v), (array)($o['values'] ?? []))));
        if ($name === '' || !$vals) {
            continue;
        }
        $idx = null;
        foreach ($lib as $i => $row) {
            if (mb_strtolower((string)($row['name'] ?? '')) === mb_strtolower($name)) {
                $idx = $i;
                break;
            }
        }
        $swatches = is_array($o['swatches'] ?? null) ? $o['swatches'] : [];
        if ($idx === null) {
            $row = ['name' => $name, 'values' => $vals];
            if ($swatches) {
                $row['swatches'] = $swatches;
            }
            $lib[] = $row;
            $changed = true;
            continue;
        }
        foreach ($vals as $v) {
            $exists = false;
            foreach ((array)($lib[$idx]['values'] ?? []) as $ev) {
                if (mb_strtolower((string)$ev) === mb_strtolower($v)) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $lib[$idx]['values'][] = $v;
                $changed = true;
            }
        }
        foreach ($swatches as $v => $hex) {
            if (!is_string($hex) || !preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
                continue;
            }
            if (empty($lib[$idx]['swatches'][$v])) {
                $lib[$idx]['swatches'] = array_merge((array)($lib[$idx]['swatches'] ?? []), [$v => strtolower($hex)]);
                $changed = true;
            }
        }
    }
    if ($changed) {
        ashwa_option_set('store_attributes', array_values($lib));
    }
}

function ashwa_products_xlsx_import(array $rows): array
{
    $created = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];
    $skips = [];
    if (count($rows) < 2) {
        return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['Sheet is empty.'], 'skips' => []];
    }
    $headers = array_map(static fn($h) => strtolower(trim((string)$h)), $rows[0]);
    $idx = static function (array $aliases) use ($headers): ?int {
        foreach ($aliases as $a) {
            $a = strtolower($a);
            foreach ($headers as $i => $h) {
                if ($h === $a) {
                    return $i;
                }
            }
        }
        return null;
    };
    $col = [
        'id' => $idx(['id']),
        'type' => $idx(['type']),
        'sku' => $idx(['sku']),
        'name' => $idx(['name']),
        'published' => $idx(['published']),
        'featured' => $idx(['is featured?', 'featured']),
        'categories' => $idx(['categories']),
        'description' => $idx(['description']),
        'price' => $idx(['regular price', 'price']),
        'sale' => $idx(['sale price', 'compare price', 'compare_price']),
        'stock' => $idx(['stock']),
        'low' => $idx(['low stock', 'low_stock']),
        'images' => $idx(['images']),
        'video' => $idx(['video']),
        'gst' => $idx(['gst rate', 'gst_rate']),
        'gst_class' => $idx(['gst class', 'gst_class']),
        'hsn' => $idx(['hsn']),
        'weight' => $idx(['weight (kg)', 'weight']),
        'length' => $idx(['length (cm)', 'length']),
        'width' => $idx(['width (cm)', 'width']),
        'height' => $idx(['height (cm)', 'height']),
        'external' => $idx(['external url', 'affiliate url', 'affiliate_url']),
        'size_chart' => $idx(['size chart', 'size_chart']),
        'slug' => $idx(['slug']),
        'a1n' => $idx(['attribute 1 name']),
        'a1v' => $idx(['attribute 1 value(s)', 'attribute 1 values']),
        'a2n' => $idx(['attribute 2 name']),
        'a2v' => $idx(['attribute 2 value(s)', 'attribute 2 values']),
        'a3n' => $idx(['attribute 3 name']),
        'a3v' => $idx(['attribute 3 value(s)', 'attribute 3 values']),
        'variants' => $idx(['meta: variants', 'variants']),
        'related' => $idx(['meta: related', 'related']),
        'status' => $idx(['meta: status', 'status']),
        'digital_files' => $idx(['meta: digital_files', 'digital_files', 'downloadable files']),
        'parent' => $idx(['parent', 'parent sku', 'parent_id']),
    ];
    if ($col['name'] === null) {
        return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['Missing Name column.'], 'skips' => []];
    }

    $t = ashwa_table('products');
    /** @var array<string,int> $catCache key = "{parentId}:{lowerName}" */
    $catCache = [];
    foreach (ashwa_fetch_all('SELECT id, name, parent_id FROM `' . ashwa_table('categories') . '`') as $c) {
        $pid = isset($c['parent_id']) && $c['parent_id'] !== null && $c['parent_id'] !== '' ? (int)$c['parent_id'] : 0;
        $catCache[$pid . ':' . mb_strtolower(trim((string)$c['name']))] = (int)$c['id'];
    }

    $get = static function (array $row, ?int $i): string {
        if ($i === null) {
            return '';
        }
        return trim((string)($row[$i] ?? ''));
    };

    $parseOptions = static function (array $row) use ($get, $col): array {
        $options = [];
        $attrPairs = [
            [$get($row, $col['a1n']), $get($row, $col['a1v'])],
            [$get($row, $col['a2n']), $get($row, $col['a2v'])],
            [$get($row, $col['a3n']), $get($row, $col['a3v'])],
        ];
        foreach ($attrPairs as [$an, $av]) {
            $an = ashwa_str($an, 40);
            if ($an === '' || $av === '') {
                continue;
            }
            $vals = [];
            foreach (preg_split('/\s*,\s*/', $av) ?: [] as $v) {
                $v = ashwa_str($v, 40);
                if ($v !== '') {
                    $vals[] = $v;
                }
            }
            if ($vals) {
                $options[] = ['name' => $an, 'values' => array_values(array_unique($vals))];
            }
        }
        return ashwa_options_with_swatches($options);
    };

    /** @var list<array{row:int,parent:string,options:list,price:?float,stock:?int,sku:?string}> $pendingVars */
    $pendingVars = [];
    /** @var array<int,int> $byId excel/saved id → product id */
    $byId = [];
    /** @var array<string,int> $bySku */
    $bySku = [];

    for ($r = 1; $r < count($rows); $r++) {
        $row = $rows[$r];
        $excelRow = $r + 1;
        $typeRaw = strtolower($get($row, $col['type']) ?: 'simple');
        $name = ashwa_str($get($row, $col['name']), 160);

        // Woo child rows: Type=variation + Parent — attach onto parent after parents are saved.
        if ($typeRaw === 'variation') {
            $parentRef = $get($row, $col['parent']);
            if ($parentRef === '') {
                $skipped++;
                $skips[] = 'Row ' . $excelRow . ': variation needs Parent (ID or SKU).';
                continue;
            }
            $vPrice = $get($row, $col['price']);
            $vPrice = $vPrice === '' ? 0.0 : (float)$vPrice;
            $sale = $get($row, $col['sale']);
            $vCompare = $sale === '' ? null : (float)$sale;
            if ($vCompare !== null && $vCompare > 0 && $vCompare < $vPrice) {
                $tmp = $vPrice;
                $vPrice = $vCompare;
                $vCompare = $tmp;
            }
            $stockRaw = $get($row, $col['stock']);
            $pendingVars[] = [
                'row' => $excelRow,
                'parent' => $parentRef,
                'options' => $parseOptions($row),
                'price' => $vPrice > 0 ? $vPrice : null,
                'stock' => $stockRaw === '' ? null : (int)$stockRaw,
                'sku' => ashwa_str($get($row, $col['sku']), 60) ?: null,
            ];
            continue;
        }

        if ($name === '') {
            $skipped++;
            $hintId = $get($row, $col['id']);
            $hintSku = $get($row, $col['sku']);
            $who = $hintId !== '' ? ('ID ' . $hintId) : ($hintSku !== '' ? ('SKU ' . $hintSku) : 'no ID/SKU');
            $skips[] = 'Row ' . $excelRow . ': empty Name (' . $who . ').';
            continue;
        }
        try {
            $id = (int)$get($row, $col['id']);
            $sku = ashwa_str($get($row, $col['sku']), 60) ?: null;
            $slugRaw = $get($row, $col['slug']);
            $slug = ashwa_slug($slugRaw !== '' ? $slugRaw : $name);
            $type = $typeRaw;
            if ($type === 'external' || $type === 'affiliate') {
                $type = 'affiliate';
            } elseif ($type === 'variable') {
                $type = 'variable';
            } elseif ($type === 'digital' || $type === 'downloadable' || $type === 'virtual') {
                $type = 'digital';
            } else {
                $type = 'simple';
            }
            $statusMeta = strtolower($get($row, $col['status']));
            $published = $get($row, $col['published']);
            if (in_array($statusMeta, ['active', 'draft', 'archived'], true)) {
                $status = $statusMeta;
            } else {
                $status = ($published === '' || $published === '1' || strtolower($published) === 'yes' || strtolower($published) === 'true') ? 'active' : 'draft';
            }
            $featured = in_array(strtolower($get($row, $col['featured'])), ['1', 'yes', 'true'], true) ? 1 : 0;
            $price = $get($row, $col['price']);
            $price = $price === '' ? 0.0 : (float)$price;
            $sale = $get($row, $col['sale']);
            $compare = $sale === '' ? null : (float)$sale;
            // Woo: sale < regular; Ashwa compare_price is MRP (higher)
            if ($compare !== null && $compare > 0 && $compare < $price) {
                $tmp = $price;
                $price = $compare;
                $compare = $tmp;
            }
            $desc = ashwa_str($get($row, $col['description']), 8000);
            $stockRaw = $get($row, $col['stock']);
            $rowStock = $stockRaw === '' ? null : (int)$stockRaw;
            $lowRaw = $get($row, $col['low']);
            $lowStock = $lowRaw === '' ? null : (int)$lowRaw;
            $gstClass = preg_replace('/[^\w-]/', '', $get($row, $col['gst_class'])) ?: null;
            if ($gstClass !== null) {
                $gstClass = substr($gstClass, 0, 40);
            }
            $gstRaw = $get($row, $col['gst']);
            $gstRate = $gstClass ? null : ($gstRaw === '' ? null : (float)$gstRaw);
            $hsn = preg_replace('/\D/', '', $get($row, $col['hsn'])) ?: null;
            if ($hsn !== null) {
                $hsn = substr($hsn, 0, 8);
            }
            $w = $get($row, $col['weight']);
            $l = $get($row, $col['length']);
            $b = $get($row, $col['width']);
            $h = $get($row, $col['height']);
            $boxJson = null;
            if ($w !== '' || $l !== '' || $b !== '' || $h !== '') {
                $boxJson = json_encode([
                    'w' => $w !== '' ? round((float)$w, 3) : null,
                    'l' => $l !== '' ? round((float)$l, 2) : null,
                    'b' => $b !== '' ? round((float)$b, 2) : null,
                    'h' => $h !== '' ? round((float)$h, 2) : null,
                ], JSON_UNESCAPED_UNICODE);
            }
            $affiliate = ashwa_str($get($row, $col['external']), 500) ?: null;
            $sizeChartRaw = ashwa_str($get($row, $col['size_chart']), 800);
            if ($sizeChartRaw !== '') {
                if (preg_match('#^https?://#i', $sizeChartRaw) || (function_exists('ashwa_is_size_chart_image') && ashwa_is_size_chart_image($sizeChartRaw))) {
                    $ingested = ashwa_xlsx_ingest_image_ref($sizeChartRaw);
                    $sizeChart = $ingested !== '' ? $ingested : null;
                } else {
                    $sizeChart = $sizeChartRaw;
                }
            } else {
                $sizeChart = null;
            }

            $images = [];
            foreach (preg_split('/\s*[|,]\s*/', $get($row, $col['images'])) ?: [] as $im) {
                $norm = ashwa_xlsx_ingest_image_ref(trim($im));
                if ($norm === '' || preg_match('#^https?://#i', $norm)) {
                    continue;
                }
                $images[] = $norm;
            }
            $images = ashwa_image_keys($images); // pictures only: a PDF or zip here belongs in the digital file
            $videoRaw = ashwa_str($get($row, $col['video']), 255);
            $video = $videoRaw !== '' ? (ashwa_xlsx_normalize_upload_ref($videoRaw) ?: null) : null;
            if ($video && preg_match('#^https?://#i', $video)) {
                $video = null;
            }

            $options = $parseOptions($row);
            // Attributes present → keep as variable (do not wipe Size/Colour).
            if ($options && $type !== 'affiliate' && $type !== 'digital') {
                $type = 'variable';
            }
            $variantsRaw = $get($row, $col['variants']);
            $variants = [];
            if ($variantsRaw !== '') {
                $decoded = json_decode($variantsRaw, true);
                if (is_array($decoded)) {
                    $variants = $decoded;
                }
            }
            if ($type === 'variable' && $options && !$variants) {
                $variants = ashwa_xlsx_generate_variants($options, $price, $rowStock);
            } elseif ($type === 'variable' && $variants) {
                foreach ($variants as &$vv) {
                    if (!is_array($vv)) {
                        continue;
                    }
                    $vp = $vv['price'] ?? null;
                    if ($vp === null || $vp === '' || !(float)$vp) {
                        $vv['price'] = $price > 0 ? $price : null;
                    }
                }
                unset($vv);
            }

            $digitalFiles = ashwa_digital_files_normalize($get($row, $col['digital_files']));
            if (!$digitalFiles && $type === 'digital') {
                $rawFiles = $get($row, $col['digital_files']);
                if ($rawFiles !== '') {
                    foreach (preg_split('/[\n,]+/', $rawFiles) ?: [] as $piece) {
                        $piece = trim($piece);
                        if ($piece === '') {
                            continue;
                        }
                        $norm = ashwa_xlsx_normalize_upload_ref($piece);
                        if ($norm !== '') {
                            $digitalFiles[] = ['name' => basename($norm), 'path' => $norm, 'bytes' => null];
                        }
                    }
                }
            }
            $stock = $rowStock;
            if ($type === 'affiliate') {
                $options = [];
                $variants = [];
                $stock = null;
                $digitalFiles = [];
            } elseif ($type === 'digital') {
                $options = [];
                $variants = [];
                $affiliate = null;
                $stock = null;
                $boxJson = null;
            } elseif ($type === 'variable') {
                $affiliate = null;
                $digitalFiles = [];
                $stock = null;
                if (!$options) {
                    $type = 'simple';
                    $stock = $rowStock;
                }
            } else {
                // simple — only wipe attrs when none were provided
                if (!$options) {
                    $variants = [];
                } else {
                    $type = 'variable';
                    $stock = null;
                    if (!$variants) {
                        $variants = ashwa_xlsx_generate_variants($options, $price, $rowStock);
                    }
                }
                $affiliate = null;
                $digitalFiles = [];
            }
            $digitalJson = $digitalFiles ? ashwa_digital_files_json($digitalFiles) : null;
            $relatedRaw = $get($row, $col['related']);
            $related = [];
            if ($relatedRaw !== '') {
                $decoded = json_decode($relatedRaw, true);
                if (is_array($decoded)) {
                    $related = array_values(array_filter(array_map('intval', $decoded)));
                } else {
                    foreach (preg_split('/\s*[,|]\s*/', $relatedRaw) ?: [] as $piece) {
                        $n = (int)$piece;
                        if ($n > 0) {
                            $related[] = $n;
                        }
                    }
                }
            }

            $catIds = [];
            $catsRaw = $get($row, $col['categories']);
            if ($catsRaw !== '') {
                foreach (preg_split('/\s*[,|]\s*/', $catsRaw) ?: [] as $path) {
                    $path = trim($path);
                    if ($path === '') {
                        continue;
                    }
                    $cid = ashwa_category_ensure_path($path, $catCache);
                    if ($cid > 0) {
                        $catIds[] = $cid;
                    }
                }
            }
            $catIds = array_values(array_unique($catIds));
            $catId = $catIds[0] ?? null;

            $optJson = json_encode($options, JSON_UNESCAPED_UNICODE);
            $varJson = json_encode($variants, JSON_UNESCAPED_UNICODE);
            $relJson = json_encode($related, JSON_UNESCAPED_UNICODE);
            $imgJson = json_encode($images, JSON_UNESCAPED_UNICODE);

            $existing = null;
            if ($id > 0) {
                $existing = ashwa_fetch("SELECT id FROM `{$t}` WHERE id=? LIMIT 1", [$id]);
            }
            if (!$existing && $sku) {
                $existing = ashwa_fetch("SELECT id FROM `{$t}` WHERE sku=? LIMIT 1", [$sku]);
                if ($existing) {
                    $id = (int)$existing['id'];
                }
            }
            if (!$existing && $slug !== '') {
                $existing = ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? LIMIT 1", [$slug]);
                if ($existing) {
                    $id = (int)$existing['id'];
                }
            }

            $savedId = 0;
            if ($existing) {
                $base = $slug;
                $i = 1;
                while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? AND id<>? LIMIT 1", [$slug, $id])) {
                    $slug = $base . '-' . $i++;
                }
                ashwa_exec(
                    "UPDATE `{$t}` SET category_id=?, name=?, slug=?, description=?, price=?, compare_price=?, sku=?, gst_rate=?, gst_class=?, hsn=?, ship_box=?, stock=?, low_stock=?, images=?, video=?, options=?, variants=?, related=?, status=?, featured=?, product_type=?, affiliate_url=?, size_chart=?, digital_files=?, trashed_at=NULL WHERE id=?",
                    [
                        $catId, $name, $slug, $desc, $price, $compare, $sku, $gstRate, $gstClass, $hsn, $boxJson, $stock, $lowStock,
                        $imgJson, $video, $optJson, $varJson, $relJson, $status, $featured, $type, $affiliate, $sizeChart, $digitalJson, $id,
                    ]
                );
                ashwa_product_set_categories($id, $catIds);
                ashwa_xlsx_merge_attr_library($options);
                $updated++;
                $savedId = $id;
            } else {
                $base = $slug;
                $i = 1;
                while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? LIMIT 1", [$slug])) {
                    $slug = $base . '-' . $i++;
                }
                ashwa_exec(
                    "INSERT INTO `{$t}` (category_id, name, slug, description, price, compare_price, sku, gst_rate, gst_class, hsn, ship_box, stock, low_stock, images, video, options, variants, related, status, featured, product_type, affiliate_url, size_chart, digital_files) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    [
                        $catId, $name, $slug, $desc, $price, $compare, $sku, $gstRate, $gstClass, $hsn, $boxJson, $stock, $lowStock,
                        $imgJson, $video, $optJson, $varJson, $relJson, $status, $featured, $type, $affiliate, $sizeChart, $digitalJson,
                    ]
                );
                $savedId = (int)ashwa_db()->lastInsertId();
                ashwa_product_set_categories($savedId, $catIds);
                ashwa_xlsx_merge_attr_library($options);
                $created++;
            }
            if ($savedId > 0) {
                $byId[$savedId] = $savedId;
                if ($id > 0) {
                    $byId[$id] = $savedId;
                }
                if ($sku) {
                    $bySku[mb_strtolower($sku)] = $savedId;
                }
            }
        } catch (Throwable $e) {
            $errors[] = 'Row ' . $excelRow . ': ' . $e->getMessage();
            if (count($errors) >= 20) {
                break;
            }
        }
    }

    foreach ($pendingVars as $pv) {
        try {
            $ref = trim((string)$pv['parent']);
            $parentId = 0;
            if (ctype_digit($ref) || (is_numeric($ref) && (int)$ref > 0)) {
                $parentId = $byId[(int)$ref] ?? 0;
                if (!$parentId) {
                    $hit = ashwa_fetch("SELECT id FROM `{$t}` WHERE id=? LIMIT 1", [(int)$ref]);
                    $parentId = $hit ? (int)$hit['id'] : 0;
                }
            }
            if (!$parentId) {
                $parentId = $bySku[mb_strtolower($ref)] ?? 0;
                if (!$parentId) {
                    $hit = ashwa_fetch("SELECT id FROM `{$t}` WHERE sku=? LIMIT 1", [$ref]);
                    $parentId = $hit ? (int)$hit['id'] : 0;
                }
            }
            if (!$parentId) {
                $skipped++;
                $skips[] = 'Row ' . $pv['row'] . ': parent "' . $ref . '" not found.';
                continue;
            }
            $parent = ashwa_fetch("SELECT id, options, variants, price FROM `{$t}` WHERE id=? LIMIT 1", [$parentId]);
            if (!$parent) {
                $skipped++;
                $skips[] = 'Row ' . $pv['row'] . ': parent "' . $ref . '" not found.';
                continue;
            }
            $options = json_decode((string)($parent['options'] ?? '[]'), true) ?: [];
            if (!is_array($options)) {
                $options = [];
            }
            foreach ($pv['options'] as $o) {
                $idx = null;
                foreach ($options as $i => $rowOpt) {
                    if (!is_array($rowOpt)) {
                        continue;
                    }
                    if (mb_strtolower((string)($rowOpt['name'] ?? '')) === mb_strtolower((string)$o['name'])) {
                        $idx = $i;
                        break;
                    }
                }
                if ($idx === null) {
                    $options[] = ['name' => $o['name'], 'values' => array_values($o['values'])];
                } else {
                    if (!isset($options[$idx]['values']) || !is_array($options[$idx]['values'])) {
                        $options[$idx]['values'] = [];
                    }
                    foreach ($o['values'] as $v) {
                        $exists = false;
                        foreach ($options[$idx]['values'] as $ev) {
                            if (mb_strtolower((string)$ev) === mb_strtolower((string)$v)) {
                                $exists = true;
                                break;
                            }
                        }
                        if (!$exists) {
                            $options[$idx]['values'][] = $v;
                        }
                    }
                }
            }
            $options = ashwa_options_with_swatches(array_values(array_filter($options, static fn($row) => is_array($row) && !empty($row['name']))));
            $keyParts = [];
            $src = $pv['options'] ?: $options;
            foreach ($src as $o) {
                $vals = [];
                foreach ($pv['options'] as $po) {
                    if (mb_strtolower((string)$po['name']) === mb_strtolower((string)$o['name'])) {
                        $vals = $po['values'];
                        break;
                    }
                }
                $v = $vals[0] ?? (($o['values'][0] ?? null));
                if ($v) {
                    $keyParts[] = $o['name'] . ':' . $v;
                }
            }
            if (!$keyParts) {
                $skipped++;
                $skips[] = 'Row ' . $pv['row'] . ': variation missing attribute values.';
                continue;
            }
            $key = implode(' / ', $keyParts);
            $variants = json_decode((string)($parent['variants'] ?? '[]'), true) ?: [];
            if (!is_array($variants)) {
                $variants = [];
            }
            $next = [
                'key' => $key,
                'price' => $pv['price'] !== null && $pv['price'] > 0 ? $pv['price'] : ((float)$parent['price'] > 0 ? (float)$parent['price'] : null),
                'stock' => $pv['stock'],
                'sku' => $pv['sku'],
            ];
            $found = false;
            foreach ($variants as $vi => $vv) {
                if (is_array($vv) && ($vv['key'] ?? '') === $key) {
                    $variants[$vi] = array_merge($vv, $next);
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $variants[] = $next;
            }
            $variants = array_slice(array_values($variants), 0, 200);
            ashwa_exec(
                "UPDATE `{$t}` SET product_type='variable', options=?, variants=?, stock=NULL WHERE id=?",
                [json_encode($options, JSON_UNESCAPED_UNICODE), json_encode($variants, JSON_UNESCAPED_UNICODE), $parentId]
            );
            ashwa_xlsx_merge_attr_library($options);
            $updated++;
        } catch (Throwable $e) {
            $errors[] = 'Row ' . $pv['row'] . ': ' . $e->getMessage();
        }
    }

    return compact('created', 'updated', 'skipped', 'errors', 'skips');
}
