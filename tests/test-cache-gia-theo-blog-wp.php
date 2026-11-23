<?php
/**
 * Đệm giá tgs_cache theo blog khi cờ local (chặn (2) của SW1-8). Chạy TRONG multisite thử (.local), ở site chính:
 *
 *   wp eval-file wp-content/plugins/tgs_pos/tests/test-cache-gia-theo-blog-wp.php
 *
 * Dựng ĐÚNG ca va chạm: hai blog cờ local, bảng giá của mỗi blog cùng id, cùng SKU, khác giá / khác ĐVT.
 * Máy dev không có plugin tgs_cache → test khai bản giả: một kho chung cả mạng, khoá = (nhóm, khoá) như tgs_cache với nhóm global.*.
 * Tự dọn, trả cờ như cũ.
 */
// [2026-11-24 01:10 AM Johnny Chu - Chu Hoàng Anh] SW1 — test đệm giá theo blog khi cờ local.

if (!defined('ABSPATH')) { exit(1); }
if (!is_multisite() || !preg_match('/\.local$/i', (string) parse_url(network_site_url(), PHP_URL_HOST))) {
    fwrite(STDERR, "Từ chối: chỉ chạy trên multisite thử (.local).\n");
    exit(1);
}
global $wpdb;
$ok = 0; $fail = 0;
$check = function ($name, $cond, $extra = '') use (&$ok, &$fail) { if ($cond) { $ok++; echo "  ok  {$name}\n"; } else { $fail++; echo "SAI: {$name}" . ($extra !== '' ? " — {$extra}" : '') . "\n"; } };
wp_set_current_user(1);

$stub = !function_exists('tgs_cache_remember');
if ($stub) {
    $GLOBALS['tgs_cache_stub'] = [];
    function tgs_cache_remember($group, $key, $loader, $opts = []) {
        if (!array_key_exists($key, $GLOBALS['tgs_cache_stub'][$group] ?? [])) { $GLOBALS['tgs_cache_stub'][$group][$key] = $loader(); }
        return $GLOBALS['tgs_cache_stub'][$group][$key];
    }
    function tgs_cache_remember_many($group, $keys, $loader, $opts = []) {
        $miss = array_values(array_filter($keys, function ($k) use ($group) { return !array_key_exists($k, $GLOBALS['tgs_cache_stub'][$group] ?? []); }));
        if ($miss) { $l = $loader($miss); foreach ($miss as $k) { $GLOBALS['tgs_cache_stub'][$group][$k] = is_array($l) && array_key_exists($k, $l) ? $l[$k] : null; } }
        $out = []; foreach ($keys as $k) { $out[$k] = $GLOBALS['tgs_cache_stub'][$group][$k]; } return $out;
    }
}
$scoped = method_exists('TGS_POS_Cache', 'scope_prefix'); // bản POS cũ (đối chứng) chưa có — test vẫn chạy hết, tự dọn
echo $stub ? "  ·  tgs_cache giả (kho chung cả mạng, khoá không có blog)\n" : "  ·  tgs_cache thật\n";

$blogs = [];
foreach (['shop-b', 'shop-c'] as $slug) {
    $s = get_site_by_path($slug . '.' . DOMAIN_CURRENT_SITE, '/');
    if ($s) { $blogs[] = (int) $s->blog_id; }
}
if (count($blogs) < 2) { fwrite(STDERR, "Cần hai site shop-b, shop-c.\n"); exit(1); }
[$B, $C] = $blogs;
$LIST = 7770; $SKU = 'CACHET' . mt_rand(100, 999); $now = current_time('mysql');
$conf = [$B => [11111, 'Cái'], $C => [22222, 'Hộp']];
$flags = []; $made = [];
foreach ($blogs as $id) {
    $flags[$id] = TGS_POS_Site::opt($id, 'tgs_catalog_store', null);
    TGS_Catalog_Store::ensure($id);
    TGS_Catalog_Store::set_store($id, 'local', true);
    $t = function ($k) use ($id) { return TGS_Catalog_Store::local_table($k, $id); };
    $made[$id] = ['plb' => array_map('intval', (array) $wpdb->get_col('SELECT global_htsoft_price_list_blog_id FROM `' . $t('price_list_blog') . '`'))];
    $wpdb->insert($t('price_list'), ['global_htsoft_price_list_id' => $LIST, 'price_list_code' => 'CACHE-T', 'price_list_name' => 'Thử đệm', 'price_list_status' => 1, 'is_deleted' => 0, 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $wpdb->insert($t('price_list_blog'), ['blog_id' => $id, 'global_htsoft_price_list_id' => $LIST, 'user_id' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $wpdb->insert($t('product'), ['global_product_sku' => $SKU, 'global_product_name' => 'Thử đệm ' . $id, 'global_product_unit' => $conf[$id][1], 'global_product_tax' => 10, 'global_product_status' => 1, 'is_deleted' => 0, 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
    $wpdb->insert($t('unit'), ['global_product_sku' => $SKU, 'convert_unit' => $conf[$id][1], 'convert_from_tgs' => 1, 'convert_to_htsoft' => 1, 'is_default_unit' => 1, 'user_id' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $wpdb->insert($t('price'), ['price_list_id' => $LIST, 'global_product_sku' => $SKU, 'convert_unit' => $conf[$id][1], 'convert_from_tgs' => 1, 'convert_to_htsoft' => 1, 'unit_price' => $conf[$id][0], 'is_default_unit' => 1, 'user_id' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
}
$read = function ($id) use ($SKU) {
    TGS_POS_Site::switch_to($id);
    TGS_POS_Price_List::flush_cache(); // chỉ đệm trong request; kho tgs_cache (giả) GIỮ NGUYÊN giữa hai blog
    $p = TGS_POS_Price_List::pricing_for_sku($SKU, $id);
    $u = TGS_POS_Price_List::base_units_for_skus([$SKU]);
    $l = TGS_POS_Price_List::current_id($id);
    TGS_POS_Site::restore();
    return [(float) ($p['price'] ?? 0), (string) ($u[$SKU] ?? ''), (int) $l];
};
$rb = $read($B);
$rc = $read($C);
$check("chuẩn bị: hai blog cờ local, cùng bảng giá #{$LIST}", $rb[2] === $LIST && $rc[2] === $LIST, json_encode([$rb, $rc]));
$check("blog {$B}: giá {$SKU} = 11.111 (của blog {$B})", $rb[0] === 11111.0, 'thấy ' . $rb[0]);
$check("blog {$C} đọc SAU blog {$B}, cùng id bảng giá + SKU: giá = 22.222 của chính nó (không lấy đệm của blog {$B})", $rc[0] === 22222.0, 'thấy ' . $rc[0]);
$check("ĐVT gốc theo blog: {$B} = Cái, {$C} = Hộp", $rb[1] === 'Cái' && $rc[1] === 'Hộp', json_encode([$rb[1], $rc[1]], JSON_UNESCAPED_UNICODE));
if ($stub) {
    $keys = array_keys($GLOBALS['tgs_cache_stub']['global.pricing'] ?? []);
    $check('khoá global.pricing của blog local có tiền tố b<blog>:', (bool) preg_grep('/^b' . $B . ':/', $keys) && (bool) preg_grep('/^b' . $C . ':/', $keys), implode(', ', array_slice($keys, 0, 6)));
}

// cờ global: khoá y như cũ (không tiền tố) — I-0
TGS_Catalog_Store::set_store($B, 'global');
if ($stub) { $GLOBALS['tgs_cache_stub'] = []; }
TGS_POS_Site::switch_to($B);
TGS_POS_Price_List::flush_cache();
TGS_POS_Price_List::pricing_for_sku('900000001', $B);
$pref = $scoped ? TGS_POS_Cache::scope_prefix('global.pricing', ['blog_id' => $B]) : '';
TGS_POS_Site::restore();
$check('cờ global: tiền tố rỗng, khoá như cũ', $pref === '');
if ($stub) {
    $keys = array_keys($GLOBALS['tgs_cache_stub']['global.pricing'] ?? []);
    $check('cờ global: khoá global.pricing không có b<blog>:', $keys && !preg_grep('/^b\d+:/', $keys), implode(', ', array_slice($keys, 0, 4)));
}
$check('nhóm khác (global.product) không bị gắn tiền tố', !$scoped || TGS_POS_Cache::scope_prefix('global.product', ['blog_id' => $C]) === '');

// dọn
foreach ($blogs as $id) {
    $t = function ($k) use ($id) { return TGS_Catalog_Store::local_table($k, $id); };
    foreach (['product', 'unit', 'price'] as $k) { $wpdb->delete($t($k), ['global_product_sku' => $SKU]); }
    $wpdb->delete($t('price_list'), ['global_htsoft_price_list_id' => $LIST]);
    $nb = array_diff(array_map('intval', (array) $wpdb->get_col('SELECT global_htsoft_price_list_blog_id FROM `' . $t('price_list_blog') . '`')), $made[$id]['plb']);
    if ($nb) { $wpdb->query('DELETE FROM `' . $t('price_list_blog') . '` WHERE global_htsoft_price_list_blog_id IN (' . implode(',', $nb) . ')'); }
    if ($flags[$id] === null) { TGS_POS_Site::del($id, 'tgs_catalog_store'); } else { TGS_POS_Site::set($id, 'tgs_catalog_store', $flags[$id]); }
}
$left = 0;
foreach ($blogs as $id) { $left += (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM `' . TGS_Catalog_Store::local_table('product', $id) . '` WHERE global_product_sku = %s', $SKU)); }
$check('dọn, trả cờ như cũ', !$left && TGS_POS_Site::opt($B, 'tgs_catalog_store', null) === $flags[$B] && TGS_POS_Site::opt($C, 'tgs_catalog_store', null) === $flags[$C]);
echo ($fail ? 'KẾT QUẢ: SAI ' : 'KẾT QUẢ: ĐẠT ') . "{$ok}/" . ($ok + $fail) . "\n";
