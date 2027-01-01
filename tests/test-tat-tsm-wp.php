<?php
/**
 * P-0 ý 4 — "tắt tsm thì POS vẫn bán, đọc bảng mạng như cũ, không lỗi". Chạy TRONG WordPress thử (.local / 127.0.0.1).
 *
 * Hai chế độ, tự nhận theo tsm (tgs_shop_management) đang bật hay tắt:
 *   tsm BẬT  → lớp TGS_Item_Variant thật là của tsm; bản dự phòng của POS (nạp dưới tên khác) cho KẾT QUẢ Y HỆT lớp thật
 *              trên mọi mã của bảng mặt hàng + các dòng thử phủ đủ nhánh (Nội bộ, không gửi thuế, đã xoá, biến thể trống, mã lạ).
 *   tsm TẮT  → TGS_Item_Variant là bản dự phòng; tgs_catalog_table = bảng mạng; danh sách hàng màn bán chạy; chốt một đơn
 *              tiền mặt (đúng đơn của ca L2 lát dọc) qua đường bán React / G5 hiện hành (REST POST /pos/orders) → có phiếu bán.
 *
 *   wp plugin deactivate tgs_shop_management && wp eval-file wp-content/plugins/tgs_pos/tests/test-tat-tsm-wp.php; wp plugin activate tgs_shop_management
 *   wp eval-file wp-content/plugins/tgs_pos/tests/test-tat-tsm-wp.php                       (tsm bật)
 *   SALE=1 → chế độ tsm bật cũng chốt đơn đó (để chụp sổ hai lần rồi so, I-0). SALE_SKU = mã bán (mặc định 900000001, seed bằng
 *   tgs_shop_management/tools/lat-doc-seed.php). Bán trong khung giờ bán của shop (06:30–22:15 theo giờ site).
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] P-0 ý 4 — test tắt tsm thì POS vẫn bán.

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
$tsm_on = class_exists('TGS_Catalog_Store') || class_exists('TGS_Global_Product_Source');
$net = $wpdb->base_prefix . 'global_product_name';
echo 'tsm: ' . ($tsm_on ? 'BẬT' : 'TẮT') . ", blog {$B}\n";

/**
 * Chốt một đơn tiền mặt 1 Cái × 11.000 (đơn của ca L2 lát dọc), tìm mã không qua tsm.
 * [2027-01-01 Võ Hoàng] Hoàng đồng ý 01/01: bán qua ĐƯỜNG BÁN REACT / G5 hiện hành (REST tgs-pos/v1 POST /pos/orders, shop nguồn
 * `local` — WP ghi gốc đơn, TGS_POS_Local_Orders) thay cho AJAX POS cũ TGS_POS_Ajax_Order::save_order: từ chốt 26/11 mọi shop là
 * React, hàng rào ghi chặn ghi local_ledger của đường cũ nên kiểm "có phiếu bán" đỏ ở mọi shop. Ý nghĩa giữ nguyên: tắt tsm vẫn bán
 * được và ra phiếu bán (10). Shop chưa ở nguồn `local` thì đặt tạm rồi trả lại; chưa có ca thì mở ca, bán xong chốt ca. Phiếu bán để lại
 * (như trước — để chụp sổ hai lần rồi so, I-0).
 */
$sale_sku = (string) (getenv('SALE_SKU') ?: '900000001');
$rest = function ($method, $route, $body = null, array $headers = []) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $route);
    $r->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    foreach ($headers as $k => $v) { $r->set_header($k, $v); }
    if ($body !== null) { $r->set_header('Content-Type', 'application/json'); $r->set_body(wp_json_encode($body, JSON_UNESCAPED_UNICODE)); }
    $res = apply_filters('rest_post_dispatch', rest_ensure_response(rest_do_request($r)), rest_get_server(), $r);
    $data = rest_get_server()->response_to_data($res, false);
    return [$res->get_status(), is_array($data) ? $data : []];
};
$sale = function () use ($wpdb, $sale_sku, $rest, $B) {
    $t   = tgs_catalog_table('product');
    $pid = (int) $wpdb->get_var($wpdb->prepare("SELECT global_product_name_id FROM `{$t}` WHERE global_product_sku = %s AND (is_deleted = 0 OR is_deleted IS NULL)", $sale_sku));
    if (!$pid) { return ['err' => 'chưa seed mã ' . $sale_sku]; }
    if (!class_exists('TGS_POS_Local_Orders') || !class_exists('TGS_POS_Local_Api')) { return ['err' => 'thiếu đường bán G5 (TGS_POS_Local_Orders)']; }
    $before = (int) $wpdb->get_var("SELECT COALESCE(MAX(local_ledger_id), 0) FROM {$wpdb->prefix}local_ledger");
    $mode_before = TGS_POS_Site::opt($B, 'tgs_pos_source_mode', null);
    if ($mode_before !== 'local') { TGS_POS_Site::set($B, 'tgs_pos_source_mode', 'local'); }
    $opened = '';
    $out = ['success' => false, 'types' => []];
    try {
        [$st, $d] = $rest('GET', '/pos/shifts/current');
        $shift = $st === 200 ? (string) ($d['data']['id'] ?? '') : '';
        if ($shift === '') {
            [$st, $d] = $rest('POST', '/pos/shifts/open', ['openingCash' => 0]);
            $shift = $opened = (string) ($d['data']['id'] ?? '');
            if ($st !== 201 || $shift === '') { return ['err' => "mở ca {$st} " . substr(wp_json_encode($d), 0, 300)]; }
        }
        [, $d] = $rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'TAT-TSM']);
        $code = (string) (($d['data']['codes'] ?? [])[0] ?? '');
        $id = wp_generate_uuid4();
        $draft = [
            'id' => $id, 'businessDate' => TGS_POS_Local_Api::today(), 'shiftId' => $shift, 'exportReasonCode' => 'XBA', 'customer' => ['retail' => true],
            'lines' => [['lineId' => 'l1', 'productId' => $sale_sku, 'sku' => $sale_sku, 'unitName' => 'Cái', 'unitQty' => 1, 'clientUnitPrice' => 11000]],
            'promotionSelections' => [], 'payment' => ['mode' => 'cash', 'cashGiven' => 11000], 'clientTotal' => 11000, 'coreVersion' => '', 'promotionsVersion' => '',
        ] + ($code !== '' ? ['reservedCode' => $code] : []);
        [$st, $d] = $rest('POST', '/pos/orders', $draft, ['X-Device-Id' => 'TAT-TSM', 'Idempotency-Key' => 'k-' . $id]);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT local_ledger_id id, local_ledger_type type FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id > %d ORDER BY local_ledger_id", $before), ARRAY_A);
        $out = ['success' => $st === 201 && ($d['ok'] ?? null) === true, 'out' => $st . ' ' . substr(wp_json_encode($d), 0, 300), 'types' => array_map('intval', array_column((array) $rows, 'type'))];
    } catch (Throwable $e) {
        $out = ['err' => get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()];
    } finally {
        if ($opened !== '') {
            [, $cur] = $rest('GET', '/pos/shifts/current');
            $rest('POST', '/pos/shifts/close', ['shiftId' => $opened, 'countedCash' => (int) ($cur['data']['expectedCash'] ?? 11000)]);
        }
        if ($mode_before !== 'local') { $mode_before === null ? TGS_POS_Site::del($B, 'tgs_pos_source_mode') : TGS_POS_Site::set($B, 'tgs_pos_source_mode', $mode_before); }
    }
    return $out;
};

if ($tsm_on) {
    $check('tsm bật: TGS_Item_Variant là lớp thật của tsm (không nạp dự phòng)', class_exists('TGS_Item_Variant') && !TGS_POS_Tsm_Fallback::is_fallback('TGS_Item_Variant'));

    // Nạp bản dự phòng dưới tên khác để so trên cùng dữ liệu.
    $src = file_get_contents(TMDPOS_PLUGIN_PATH . 'includes/tsm-fallback/class-tgs-item-variant.php');
    $src = preg_replace('/^<\?php/', '', $src);
    $src = str_replace(["class_exists('TGS_Item_Variant', false)", 'final class TGS_Item_Variant'], ["class_exists('TGS_POS_Item_Variant_Check', false)", 'final class TGS_POS_Item_Variant_Check'], $src);
    eval($src);
    $check('nạp được bản dự phòng (tên thử)', class_exists('TGS_POS_Item_Variant_Check', false));

    // Dòng thử phủ đủ nhánh, ghi vào bảng mạng (đúng bảng lớp thật đọc), dọn ở cuối.
    $tag = 'TATTSM' . substr(md5((string) microtime(true)), 0, 6);
    $now = current_time('mysql');
    $id0 = (int) $wpdb->get_var("SELECT COALESCE(MAX(global_product_name_id), 0) FROM `{$net}`") + 9300;
    $cases = [
        ['N1', 'normal', 1, 0], ['N0', 'normal', 0, 0], ['I1', 'internal', 1, 0], ['I0', 'internal', 0, 0],
        ['C1', 'clip', 1, 0], ['E1', '', 1, 0], ['D0', 'normal', 0, 1], ['P1', 'promo', 1, 0],
    ];
    foreach ($cases as $i => $c) {
        $wpdb->insert($net, ['global_product_name_id' => $id0 + $i, 'global_product_sku' => $tag . $c[0], 'global_product_name' => 'Thử tắt tsm ' . $c[0],
            'global_product_unit' => 'Cái', 'global_product_variant' => $c[1], 'global_product_send_tax' => $c[2],
            'global_product_item_id' => $c[0] === 'N1' ? strtoupper($tag) . 'ITEM' : '', 'global_product_status' => 1, 'is_deleted' => $c[3],
            'user_id' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }
    $check('chuẩn bị: ' . count($cases) . ' dòng thử', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$net}` WHERE global_product_sku LIKE %s", $tag . '%')) === count($cases));

    $skus = array_values(array_unique(array_merge(
        array_map('strval', (array) $wpdb->get_col("SELECT global_product_sku FROM `{$net}` ORDER BY global_product_name_id LIMIT 3000")),
        ['MA-KHONG-CO-' . $tag, '', '  ' . $tag . 'N1  ']
    )));
    TGS_Item_Variant::flush();
    TGS_Item_Variant::prime($skus);
    TGS_POS_Item_Variant_Check::prime($skus);
    $diff = [];
    foreach ($skus as $s) {
        $a = [TGS_Item_Variant::describe($s), TGS_Item_Variant::sends_tax($s), TGS_Item_Variant::is_internal($s), TGS_Item_Variant::of($s), TGS_Item_Variant::item_id($s)];
        $b = [TGS_POS_Item_Variant_Check::describe($s), TGS_POS_Item_Variant_Check::sends_tax($s), TGS_POS_Item_Variant_Check::is_internal($s), TGS_POS_Item_Variant_Check::of($s), TGS_POS_Item_Variant_Check::item_id($s)];
        if ($a !== $b) { $diff[] = $s; }
    }
    $check('dự phòng = lớp thật trên ' . count($skus) . ' mã (describe, sends_tax, is_internal, of, item_id)' . ($diff ? ' — lệch: ' . implode(', ', array_slice($diff, 0, 5)) : ''), !$diff);
    $want = ['N1' => [true, 'normal'], 'N0' => [false, 'normal'], 'I1' => [false, 'internal'], 'I0' => [false, 'internal'], 'C1' => [true, 'clip'], 'E1' => [true, 'normal'], 'D0' => [true, 'normal'], 'P1' => [true, 'promo']];
    $got = [];
    foreach ($want as $k => $_) { $got[$k] = [TGS_POS_Item_Variant_Check::sends_tax($tag . $k), TGS_POS_Item_Variant_Check::of($tag . $k)]; }
    $check('quy tắc: Nội bộ không gửi thuế dù cột = 1; cột 0 không gửi; biến thể trống = normal; dòng đã xoá = như mã lạ (gửi)', $got === $want);
    $check('mã lạ: gửi thuế, normal, không item_id', TGS_POS_Item_Variant_Check::sends_tax('MA-KHONG-CO-' . $tag) && TGS_POS_Item_Variant_Check::of('MA-KHONG-CO-' . $tag) === 'normal' && TGS_POS_Item_Variant_Check::item_id('MA-KHONG-CO-' . $tag) === null);
    $check('item_id đọc đúng', TGS_POS_Item_Variant_Check::item_id($tag . 'N1') === strtoupper($tag) . 'ITEM');

    $wpdb->query($wpdb->prepare("DELETE FROM `{$net}` WHERE global_product_sku LIKE %s", $tag . '%'));
    $check('dọn dòng thử', !(int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$net}` WHERE global_product_sku LIKE %s", $tag . '%')));
    if (getenv('SALE') === '1') {
        $r = $sale();
        $check('tsm bật: chốt đơn ca L2 qua đường bán G5 (POST /pos/orders) — có phiếu bán (10)' . (isset($r['err']) ? ' — ' . $r['err'] : (empty($r['success']) ? ' — ' . ($r['out'] ?? '') : '')), !empty($r['success']) && in_array(10, $r['types'] ?? [], true));
    }
} else {
    $check('tsm tắt: không có lớp của tsm', !class_exists('TGS_Catalog_Store') && !class_exists('TGS_Global_Product_Source'));
    $check('TGS_Item_Variant là bản dự phòng của POS', class_exists('TGS_Item_Variant') && TGS_POS_Tsm_Fallback::is_fallback('TGS_Item_Variant'));
    $check('tgs_catalog_table(product) = bảng mạng như cũ', function_exists('tgs_catalog_table') && tgs_catalog_table('product') === $net);
    $sku1 = (string) $wpdb->get_var("SELECT global_product_sku FROM `{$net}` WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY global_product_name_id LIMIT 1");
    $want_tax = (int) $wpdb->get_var($wpdb->prepare("SELECT global_product_send_tax = 1 AND COALESCE(global_product_variant, '') <> 'internal' FROM `{$net}` WHERE global_product_sku = %s AND (is_deleted = 0 OR is_deleted IS NULL)", $sku1)) === 1;
    $check("sends_tax({$sku1}) đúng theo bảng mạng", $sku1 !== '' && TGS_Item_Variant::sends_tax($sku1) === $want_tax);

    $err = null; $list = null;
    try {
        if (class_exists('TGS_POS_Cache')) { TGS_POS_Cache::invalidate('global.pricing'); }
        wp_cache_delete(TGS_POS_Catalog_Table::list_cache_key($B), 'tgs_pos');
        $list = TGS_POS_Global_Products::get_all_products_for_search($B);
    } catch (Throwable $e) {
        $err = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    }
    $rows = is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    $check('danh sách hàng màn bán chạy, có hàng, có ô send_tax' . ($err ? ' — ' . $err : ''), !$err && $rows && array_key_exists('send_tax', $rows[0]));

    $r = $sale();
    $check('chốt đơn tiền mặt ca L2 qua đường bán G5 (POST /pos/orders) — có phiếu bán (10)' . (isset($r['err']) ? ' — ' . $r['err'] : (empty($r['success']) ? ' — ' . ($r['out'] ?? '') : '')), !empty($r['success']) && in_array(10, $r['types'] ?? [], true));
}

echo ($fail ? 'KẾT QUẢ: SAI ' : 'KẾT QUẢ: ĐẠT ') . "{$ok}/" . ($ok + $fail) . "\n";
