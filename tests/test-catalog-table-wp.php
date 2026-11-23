<?php
/**
 * SW1-8 (PR 1, ngoài tệp đường bán): POS đọc bảng danh mục theo cờ của blog qua tgs_catalog_table(); hàm dự phòng khi tsm tắt;
 * huỷ đệm theo tgs_catalog_changed. Chạy TRONG WordPress thử (.local / 127.0.0.1); tự dọn.
 *
 *   wp eval-file wp-content/plugins/tgs_pos/tests/test-catalog-table-wp.php --url=shop-b.okt.local
 *   wp eval-file wp-content/plugins/tgs_pos/tests/test-catalog-table-wp.php           (okt-wp1, một site)
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — test trên CSDL thật.

if (!defined('ABSPATH')) { exit(1); }
$tgs_host = (string) parse_url(network_site_url(), PHP_URL_HOST);
if (!preg_match('/\.local$/i', $tgs_host) && !(!is_multisite() && in_array($tgs_host, ['127.0.0.1', 'localhost'], true))) {
    fwrite(STDERR, "Từ chối: chỉ chạy trên WordPress thử (.local / 127.0.0.1).\n");
    exit(1);
}
global $wpdb;
$ok = 0; $fail = 0;
$check = function ($name, $cond) use (&$ok, &$fail) { if ($cond) { $ok++; echo "  ok  {$name}\n"; } else { $fail++; echo "SAI: {$name}\n"; } };
$B = get_current_blog_id();
$tag = 'SW18-' . substr(md5((string) microtime(true)), 0, 6);
$now = current_time('mysql');

// 1. hàm thật của tsm thắng; dự phòng trả bảng mạng; nạp tệp dự phòng khi đã có hàm thì không khai lại
$rf = new ReflectionFunction('tgs_catalog_table');
$check('tgs_catalog_table là hàm của tsm (tgs_pos nạp trước nhưng không giành tên)', strpos(str_replace('\\', '/', $rf->getFileName()), 'tgs_shop_management/') !== false);
$check('dự phòng: TGS_POS_Catalog_Table::network(product / price) = bảng mạng như trước', TGS_POS_Catalog_Table::network('product') === $wpdb->base_prefix . 'global_product_name'
    && TGS_POS_Catalog_Table::network('price') === $wpdb->base_prefix . 'global_htsoft_stock_convert');
TGS_POS_Catalog_Table::define_fallback();
$check('define_fallback khi tsm có hàm: không khai lại, không lỗi', (new ReflectionFunction('tgs_catalog_table'))->getFileName() === $rf->getFileName());
// dự phòng thật, chạy ở tiến trình riêng (không có tsm): hàm trả bảng mạng
$probe = sys_get_temp_dir() . '/tgs-sw18-probe-' . $tag . '.php';
file_put_contents($probe, "<?php define('ABSPATH', '/'); class W { public \$base_prefix = 'wpx_'; } \$GLOBALS['wpdb'] = new W();\n"
    . "function add_action() {}\nrequire '" . addslashes(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-catalog-table.php') . "';\n"
    . "TGS_POS_Catalog_Table::define_fallback(); echo tgs_catalog_table('product', 7), '|', tgs_catalog_table('unit');\n");
$out = (string) shell_exec(escapeshellarg(PHP_BINARY ?: 'php') . ' ' . escapeshellarg($probe) . ' 2>&1');
@unlink($probe);
$check('không có tsm: tgs_catalog_table dự phòng → wpx_global_product_name | wpx_global_htsoft_unit_base', trim($out) === 'wpx_global_product_name|wpx_global_htsoft_unit_base');

// 2. đọc theo cờ
$flag_before = TGS_POS_Site::opt($B, 'tgs_catalog_store', null);
TGS_POS_Site::del($B, 'tgs_catalog_store');
TGS_Catalog_Store::ensure($B);
$NET = TGS_Catalog_Store::global_table('product');
$LOC = TGS_Catalog_Store::local_table('product', $B);
$LCAT = TGS_Catalog_Store::local_table('cat', $B);
$idL = (int) $wpdb->get_var("SELECT GREATEST(COALESCE((SELECT MAX(global_product_name_id) FROM `{$NET}`), 0), COALESCE((SELECT MAX(global_product_name_id) FROM `{$LOC}`), 0))") + 9000;
$wpdb->insert($LOC, ['global_product_name_id' => $idL, 'global_product_sku' => $tag . 'L', 'global_product_name' => 'Riêng shop ' . $tag, 'global_product_unit' => 'Cái',
    'global_product_status' => 1, 'is_deleted' => 0, 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
$cat_id = (int) $wpdb->get_var("SELECT COALESCE(MAX(global_product_cat_id), 0) FROM `{$LCAT}`") + 9000;
$wpdb->insert($LCAT, ['global_product_cat_id' => $cat_id, 'global_product_cat_code' => $tag, 'global_product_cat_name' => 'Nhóm riêng ' . $tag, 'global_product_cat_path' => 'Nhóm riêng ' . $tag,
    'global_product_cat_status' => 1, 'is_deleted' => 0, 'user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
$cat_names = function () { return array_map(function ($c) { return (string) ($c['name'] ?? ''); }, (array) TGS_POS_Category_Sales_Service::categories()); };
$flat = function ($tree) use (&$flat) { $o = []; foreach ((array) $tree as $n) { $o[] = (string) ($n['name'] ?? ''); if (!empty($n['children'])) { $o = array_merge($o, $flat($n['children'])); } } return $o; };

$check('cờ global: stock-max đọc bảng mạng', TGS_POS_Stock_Max_Helper::global_product_table() === $NET);
$check('cờ global: tra mã ở báo cáo tồn không thấy mã riêng của shop', TGS_POS_Stock_Report_Service::lookup_code($tag . 'L', $B) === null);
$check('cờ global: cây nhóm của báo cáo bán theo nhóm không có nhóm riêng', !in_array('Nhóm riêng ' . $tag, $flat(TGS_POS_Category_Sales_Service::categories()), true));

TGS_Catalog_Store::set_store($B, 'local', true);
$check('cờ local: stock-max đọc bảng của blog', TGS_POS_Stock_Max_Helper::global_product_table() === $LOC);
$lk = TGS_POS_Stock_Report_Service::lookup_code($tag . 'L', $B);
$check('cờ local: tra mã ở báo cáo tồn thấy mã riêng của shop', is_array($lk) && (string) ($lk['sku'] ?? '') === $tag . 'L');
$check('cờ local: cây nhóm của báo cáo bán theo nhóm có nhóm riêng', in_array('Nhóm riêng ' . $tag, $flat(TGS_POS_Category_Sales_Service::categories()), true));

// 3. huỷ đệm theo tgs_catalog_changed
$key = TGS_POS_Catalog_Table::list_cache_key($B);
wp_cache_set($key, ['thử'], 'tgs_pos', 60);
$inv = [];
$spy = function ($group) use (&$inv) { $inv[] = $group; };
add_action('tgs_cache_invalidate', $spy, 10, 1);
TGS_Catalog_Rules::changed('product', [$idL], $B);   // đúng đường tsm phát sau mỗi lần ghi
remove_action('tgs_cache_invalidate', $spy, 10);
$check('tgs_catalog_changed: xoá đệm danh sách hàng tgs_pos_all_products_v9_' . $B . '_*', wp_cache_get($key, 'tgs_pos') === false);
$check('tgs_catalog_changed: làm mới nhóm đệm global.price + global.pricing', in_array('global.price', $inv, true) && in_array('global.pricing', $inv, true));
wp_cache_set($key, ['thử'], 'tgs_pos', 60);
TGS_Catalog_Store::set_store($B, 'global');
$check('tắt cờ (tgs_catalog_store_changed): xoá đệm danh sách hàng của blog', wp_cache_get($key, 'tgs_pos') === false);
TGS_Catalog_Store::set_store($B, 'local', true);
if (is_multisite()) {
    $other = 0;
    foreach ((array) TGS_POS_Site::sites(['fields' => 'ids', 'number' => 20]) as $id) { if ((int) $id !== $B) { $other = (int) $id; break; } }
    if ($other) {
        $k2 = TGS_POS_Catalog_Table::list_cache_key($other);
        wp_cache_set($k2, ['thử'], 'tgs_pos', 60);
        do_action('tgs_catalog_changed', $other, 'price', [1]);
        $check("blog khác ({$other}) đổi danh mục: xoá đúng khoá của blog đó, blog đang chạy không đổi", wp_cache_get($k2, 'tgs_pos') === false && get_current_blog_id() === $B);
    }
}

// dọn
$wpdb->delete($LOC, ['global_product_name_id' => $idL]);
$wpdb->delete($LCAT, ['global_product_cat_id' => $cat_id]);
if ($flag_before === null) { TGS_POS_Site::del($B, 'tgs_catalog_store'); } else { TGS_POS_Site::set($B, 'tgs_catalog_store', $flag_before); }
$check('dọn', !(int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$LOC}` WHERE global_product_sku LIKE %s", $tag . '%')) && TGS_POS_Site::opt($B, 'tgs_catalog_store', null) === $flag_before);

echo ($fail ? 'KẾT QUẢ: SAI ' : 'KẾT QUẢ: ĐẠT ') . "{$ok}/" . ($ok + $fail) . "\n";
