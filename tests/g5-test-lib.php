<?php
// [2026-12-24 Võ Hoàng] G5 — phần dùng chung của các bài kiểm G5 / G6 trên WordPress multisite TẠM (đóng góp)
/**
 * Nạp WP (tìm wp-load.php đi lên), chặn chạy ngoài máy dev, hàm check(), tạo người dùng thử, gọi REST có nonce.
 * Bài kiểm ghi bảng của shop thử rồi dọn ở cuối. KHÔNG chạy trên site thật: đòi POS_SECURITY_DISPOSABLE=1.
 *
 * Biến môi trường: POS_SITE (mặc định 2, shop thử), POS_OTHER_SITE (3, shop khác), G5_BRIDGE_OFF=1 (bỏ cầu nối open-ketoan-bridge khỏi
 * danh sách plugin trước khi WP nạp — P-0: tắt cầu nối vẫn bán), G5_TSM_OFF=1 (bỏ tsm).
 */
if (PHP_SAPI !== 'cli') exit;
if (getenv('POS_SECURITY_DISPOSABLE') !== '1') {
    fwrite(STDERR, "Chỉ chạy trên WordPress tạm: đặt POS_SECURITY_DISPOSABLE=1.\n");
    exit(2);
}
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = getenv('WP_PATH') ?: '/'; // [2027-01-02 Võ Hoàng] G9c: WP_PATH=/shop2/ nạp WP thẳng ở shop (multisite đường dẫn con) (đóng góp)
$G5_DROP = array_filter([getenv('G5_BRIDGE_OFF') === '1' ? 'open-ketoan-bridge/' : null, getenv('G5_TSM_OFF') === '1' ? 'tgs_shop_management/' : null]);
if ($G5_DROP) {
    $drop = static function ($list) use ($G5_DROP) {
        if (!is_array($list)) return $list;
        foreach ($list as $k => $v) {
            foreach ($G5_DROP as $p) {
                if ((is_string($v) && strpos($v, $p) === 0) || (is_string($k) && strpos($k, $p) === 0)) unset($list[$k]);
            }
        }
        return $list;
    };
    $GLOBALS['wp_filter'] = [
        'option_active_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
        'site_option_active_sitewide_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
    ];
}
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';
ob_end_clean();
if (!preg_match('/(\.local|127\.0\.0\.1|localhost)(:\d+)?$/i', (string) parse_url(network_site_url(), PHP_URL_HOST))) {
    fwrite(STDERR, "Từ chối: chỉ máy dev.\n");
    exit(1);
}

$pass = 0;
$fail = 0;
function check($name, $ok, $extra = '')
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr(is_string($extra) ? $extra : wp_json_encode($extra, JSON_UNESCAPED_UNICODE), 0, 800) . "\n"; }
}
function g5_done()
{
    global $pass, $fail;
    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail ? 1 : 0);
}

/** Người dùng thử với vai trò theo blog (dọn vai trò cũ). */
function g5_user($login, array $roles)
{
    $u = get_user_by('login', $login);
    $id = $u ? (int) $u->ID : (int) wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24), 'user_email' => $login . '@example.invalid', 'display_name' => 'Thu ngân ' . $login]);
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $b) remove_user_from_blog($id, $b);
    foreach ($roles as $blog => $role) add_user_to_blog($blog, $id, $role);
    clean_user_cache($id);
    return $id;
}

/**
 * Gọi REST tgs-pos/v1 với nonce wp_rest của người đang đặt (wp_set_current_user) — $nonce = false để thử thiếu nonce.
 * @return array{0:int, 1:array, 2:array}
 */
function g5_rest($method, $route, $body = null, array $headers = [], $nonce = true)
{
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $route);
    if ($nonce === true) $r->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    elseif (is_string($nonce)) $r->set_header('X-WP-Nonce', $nonce);
    foreach ($headers as $k => $v) $r->set_header($k, $v);
    if ($body !== null) {
        if ($method === 'GET') {
            foreach ($body as $k => $v) $r->set_param($k, $v);
        } else {
            $r->set_header('Content-Type', 'application/json');
            $r->set_body(wp_json_encode($body, JSON_UNESCAPED_UNICODE));
        }
    }
    // Như serve_request: chạy rest_post_dispatch (khuôn lỗi { ok:false, error } của các route /tgs-pos/v1/pos/*).
    $res = apply_filters('rest_post_dispatch', rest_ensure_response(rest_do_request($r)), rest_get_server(), $r);
    $data = rest_get_server()->response_to_data($res, false);
    return [$res->get_status(), is_array($data) ? $data : [], $res->get_headers()];
}

/** Đặt nguồn chứng từ của shop thẳng vào option (bài kiểm; đường thật chỉ quản trị mạng đổi qua TGS_POS_Source_Mode::set). */
function g5_mode($blog, $mode)
{
    if ($mode === null) TGS_POS_Site::del((int) $blog, 'tgs_pos_source_mode');
    else TGS_POS_Site::set((int) $blog, 'tgs_pos_source_mode', $mode);
}

// [2026-12-24 Võ Hoàng] G6 — dữ liệu thử dùng chung cho bài kiểm đơn gốc WP: mặt hàng G5T-*, phiếu nhập tồn, dọn sạch (đóng góp)
/** Dọn mặt hàng / phiếu thử (mã G5T…, khoá pg:a5e…), bảng G5 của blog đang đứng. Tháo hàng rào ghi lúc dọn. */
function g5_cleanup_shop()
{
    global $wpdb;
    $fence = remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
    $p = $wpdb->prefix;
    foreach (['global_product_name', 'global_htsoft_unit_base', 'global_htsoft_stock_convert'] as $t) {
        $wpdb->query("DELETE FROM {$wpdb->base_prefix}{$t} WHERE global_product_sku LIKE 'G5T-%'");
    }
    $lids = array_map('intval', (array) $wpdb->get_col("SELECT local_ledger_id FROM {$p}local_ledger WHERE local_ledger_code LIKE 'G5T%' OR local_ledger_source_id LIKE 'pg:a5e%'"));
    if ($lids) {
        $in = implode(',', $lids);
        $metas = array_filter(array_map('intval', (array) $wpdb->get_col("SELECT local_ledger_meta_id FROM {$p}local_ledger WHERE local_ledger_id IN ({$in})")));
        $wpdb->query("DELETE FROM {$p}local_ledger_item WHERE local_ledger_id IN ({$in})");
        $wpdb->query("DELETE FROM {$p}local_ledger WHERE local_ledger_id IN ({$in})");
        if ($metas) $wpdb->query("DELETE FROM {$p}local_ledger_meta WHERE local_ledger_meta_id IN (" . implode(',', $metas) . ')');
    }
    $wpdb->query("DELETE FROM {$p}local_ledger_person WHERE local_ledger_person_phone = '0912000999'");
    if ($wpdb->get_var("SHOW TABLES LIKE '{$p}tgs_pos_mirror'")) $wpdb->query("DELETE FROM {$p}tgs_pos_mirror WHERE pg_id LIKE 'a5e%'");
    foreach (['counters', 'code_ranges', 'code_uses', 'local_orders', 'outbox', 'shifts', 'local_returns', 'return_approvals', 'device_seen', 'offline_flags'] as $n) $wpdb->query('DROP TABLE IF EXISTS ' . TGS_POS_Local_Api::table($n));
    delete_option(TGS_POS_Local_Api::SCHEMA_OPTION);
    if ($fence) add_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
}

/** Mặt hàng thử G5T-SP1 (8%, Hộp 108.000) + G5T-SP2 (10%, Gói 22.000), nhập tồn 30 / 5. Gọi trong blog shop thử. */
function g5_seed_shop($site)
{
    global $wpdb;
    $lt = $wpdb->base_prefix . 'global_htsoft_price_list';
    $list_id = (int) $wpdb->get_var("SELECT global_htsoft_price_list_id FROM {$lt} WHERE is_default = 1 AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY global_htsoft_price_list_id LIMIT 1");
    $now = current_time('mysql');
    foreach (['G5T-SP1' => [8, 'Hộp', 108000], 'G5T-SP2' => [10, 'Gói', 22000]] as $sku => [$tax, $unit, $price]) {
        $wpdb->insert($wpdb->base_prefix . 'global_product_name', ['global_blog_id' => 1, 'global_product_sku' => $sku, 'global_product_name' => 'Hàng thử ' . $sku, 'global_product_unit' => $unit,
            'global_product_status' => '1', 'global_product_tax' => $tax, 'global_product_send_tax' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $wpdb->insert($wpdb->base_prefix . 'global_htsoft_unit_base', ['global_product_sku' => $sku, 'convert_unit' => $unit, 'convert_from_tgs' => 1, 'convert_to_htsoft' => 1, 'is_default_unit' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $wpdb->insert($wpdb->base_prefix . 'global_htsoft_stock_convert', ['price_list_id' => $list_id, 'global_product_sku' => $sku, 'convert_unit' => $unit, 'convert_from_tgs' => 1, 'convert_to_htsoft' => 1, 'unit_price' => $price, 'is_default_unit' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
    if (class_exists('TGS_POS_Price_List')) TGS_POS_Price_List::flush_cache();
    if (class_exists('TGS_POS_Cache')) { TGS_POS_Cache::invalidate('global.price', ['blog_id' => $site]); TGS_POS_Cache::invalidate('global.pricing', ['blog_id' => $site]); }
    $p = $wpdb->prefix;
    $wpdb->insert("{$p}local_ledger", ['local_ledger_code' => 'G5T-N1', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $nid = (int) $wpdb->insert_id;
    foreach ([['G5T-SP1', 30], ['G5T-SP2', 5]] as [$sku, $qty]) {
        $wpdb->insert("{$p}local_ledger_item", ['local_ledger_id' => $nid, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
    return $list_id;
}

/** Bản nháp đơn hợp lệ thứ $n (2 hộp SP1 + 1 gói SP2 = 238.000, tiền mặt 300.000), id dạng a5e…. */
function g5_draft($n, array $over = [])
{
    $d = [
        'id' => sprintf('a5e%05d-0000-4000-8000-000000000000', $n), 'businessDate' => TGS_POS_Local_Api::today(), 'shiftId' => 'x', 'exportReasonCode' => 'XBA',
        'customer' => ['retail' => true],
        'lines' => [
            ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 108000],
            ['lineId' => 'l2', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 22000],
        ],
        'promotionSelections' => [], 'payment' => ['mode' => 'cash', 'cashGiven' => 300000], 'clientTotal' => 238000, 'coreVersion' => '', 'promotionsVersion' => '',
    ];
    foreach ($over as $k => $v) {
        if ($v === null) unset($d[$k]); else $d[$k] = $v;
    }
    return $d;
}
