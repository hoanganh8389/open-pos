<?php
/**
 * SW1-8b (D002-7): màn bán đọc mã hàng / nhóm / giá / ĐVT theo cờ của blog — CHỈ đổi tên bảng trong
 * class-tgs-pos-global-products.php + class-tgs-pos-price-list.php. Cờ global → bảng mạng như cũ (cờ lùi); cờ local → bảng của blog.
 * Chạy TRONG WordPress thử (.local / 127.0.0.1); tự dọn.
 *
 *   wp eval-file wp-content/plugins/tgs_pos/tests/test-d002-7-ten-bang-wp.php --url=shop-b.okt.local
 *   wp eval-file wp-content/plugins/tgs_pos/tests/test-d002-7-ten-bang-wp.php           (okt-wp1, một site)
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — test trên CSDL thật.

if (!defined('ABSPATH')) { exit(1); }
$tgs_host = (string) parse_url(network_site_url(), PHP_URL_HOST);
if (!preg_match('/\.local$/i', $tgs_host) && !(!is_multisite() && in_array($tgs_host, ['127.0.0.1', 'localhost'], true))) {
    fwrite(STDERR, "Từ chối: chỉ chạy trên WordPress thử (.local / 127.0.0.1).\n");
    exit(1);
}
global $wpdb;
$ok = 0; $fail = 0;
$check = function ($name, $cond) use (&$ok, &$fail) { if ($cond) { $ok++; echo "  ok  {$name}\n"; } else { $fail++; echo "SAI: {$name}\n"; } };
wp_set_current_user(1);
$B = get_current_blog_id();
$tag = 'SW18B-' . substr(md5((string) microtime(true)), 0, 6);
$now = current_time('mysql');
$G = function ($k) { return TGS_Catalog_Store::global_table($k); };
$L = function ($k) use ($B) { return TGS_Catalog_Store::local_table($k, $B); };
$flag_before = TGS_POS_Site::opt($B, 'tgs_catalog_store', null);
TGS_POS_Site::del($B, 'tgs_catalog_store');
TGS_Catalog_Store::ensure($B);
$lists_before = array_map('intval', (array) $wpdb->get_col('SELECT global_htsoft_price_list_id FROM `' . $L('price_list') . '`'));
$lb_before = array_map('intval', (array) $wpdb->get_col('SELECT global_htsoft_price_list_blog_id FROM `' . $L('price_list_blog') . '`'));
$fresh = function () { TGS_POS_Price_List::flush_cache(); if (class_exists('TGS_POS_Cache')) { TGS_POS_Cache::invalidate('global.price'); TGS_POS_Cache::invalidate('global.pricing'); } TGS_Price_List::flush_cache(); };

// mã chỉ có ở bảng của blog, giá 27.000 ở bảng giá của blog (ghi bằng đường tsm thật, cờ local)
TGS_Catalog_Store::set_store($B, 'local', true);
$fresh();
$idL = (int) $wpdb->get_var('SELECT GREATEST(COALESCE((SELECT MAX(global_product_name_id) FROM `' . $G('product') . '`), 0), COALESCE((SELECT MAX(global_product_name_id) FROM `' . $L('product') . '`), 0))') + 9100;
$wpdb->insert($L('product'), ['global_product_name_id' => $idL, 'global_product_sku' => $tag . 'L', 'global_product_name' => 'Riêng shop ' . $tag, 'global_product_unit' => 'Hộp',
    'global_product_price_after_tax' => 27000, 'global_product_tax' => 8, 'global_product_status' => 1, 'is_deleted' => 0, 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
$w = TGS_Catalog_Price::write_new($tag . 'L', 'Hộp', 27000, $B);
$check('chuẩn bị: tsm ghi dòng giá 27.000 + ĐVT Hộp vào bảng của blog', !empty($w['price']) && !empty($w['unit']) && $w['list'] > 0);
$fresh();

// cờ local
$check('cờ local: TGS_POS_Global_Products::product_table / category_table = bảng của blog', TGS_POS_Global_Products::product_table() === $L('product') && TGS_POS_Global_Products::category_table() === $L('cat'));
$check('cờ local: TGS_POS_Price_List convert / price_list / price_list_blog / unit_base = bảng của blog', TGS_POS_Price_List::convert_table() === $L('price')
    && TGS_POS_Price_List::price_list_table() === $L('price_list') && TGS_POS_Price_List::price_list_blog_table() === $L('price_list_blog') && TGS_POS_Price_List::unit_base_table() === $L('unit'));
$p = TGS_POS_Global_Products::get_product($tag . 'L', 'sku', $B);
$check('cờ local: màn bán thấy mã riêng của shop (get_product theo SKU)', is_array($p) && (string) ($p['sku'] ?? $p['global_product_sku'] ?? '') === $tag . 'L');
$check('cờ local: bảng giá đang áp của shop = bảng giá vừa tạo ở bảng của blog', (int) TGS_POS_Price_List::current_id($B) === (int) $w['list']);
$pr = (array) TGS_POS_Price_List::pricing_for_sku($tag . 'L', $B);
$check('cờ local: POS pricing_for_sku = 27.000 (giá gồm VAT ở bảng giá của shop)', (float) ($pr['price'] ?? 0) === 27000.0);

// cờ global (cờ lùi): bảng mạng như cũ
TGS_Catalog_Store::set_store($B, 'global');
$fresh();
$check('cờ global: helper trả đúng bảng mạng như trước (cờ lùi)', TGS_POS_Global_Products::product_table() === $G('product') && TGS_POS_Global_Products::category_table() === $G('cat')
    && TGS_POS_Price_List::convert_table() === $G('price') && TGS_POS_Price_List::unit_base_table() === $G('unit'));
$check('cờ global: mã riêng của shop không có ở màn bán', TGS_POS_Global_Products::get_product($tag . 'L', 'sku', $B) === null);
$pr = (array) TGS_POS_Price_List::pricing_for_sku($tag . 'L', $B);
$check('cờ global: không có giá cho mã riêng (đọc bảng giá mạng)', (float) ($pr['price'] ?? 0) === 0.0);

// dọn
foreach (['product', 'price', 'unit'] as $k) { $wpdb->query($wpdb->prepare('DELETE FROM `' . $L($k) . '` WHERE global_product_sku LIKE %s', $tag . '%')); }
$nl = array_diff(array_map('intval', (array) $wpdb->get_col('SELECT global_htsoft_price_list_id FROM `' . $L('price_list') . '`')), $lists_before);
if ($nl) { $wpdb->query('DELETE FROM `' . $L('price_list') . '` WHERE global_htsoft_price_list_id IN (' . implode(',', $nl) . ')'); }
$nb = array_diff(array_map('intval', (array) $wpdb->get_col('SELECT global_htsoft_price_list_blog_id FROM `' . $L('price_list_blog') . '`')), $lb_before);
if ($nb) { $wpdb->query('DELETE FROM `' . $L('price_list_blog') . '` WHERE global_htsoft_price_list_blog_id IN (' . implode(',', $nb) . ')'); }
if ($flag_before === null) { TGS_POS_Site::del($B, 'tgs_catalog_store'); } else { TGS_POS_Site::set($B, 'tgs_catalog_store', $flag_before); }
$fresh();
$check('dọn', !(int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM `' . $L('product') . '` WHERE global_product_sku LIKE %s', $tag . '%')) && TGS_POS_Site::opt($B, 'tgs_catalog_store', null) === $flag_before);

echo ($fail ? 'KẾT QUẢ: SAI ' : 'KẾT QUẢ: ĐẠT ') . "{$ok}/" . ($ok + $fail) . "\n";
