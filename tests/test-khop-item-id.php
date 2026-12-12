<?php
/**
 * F2 — bản sao đơn về website khớp mặt hàng theo item_id (định danh bất biến của kế toán), không có mới theo mã như cũ.
 * Chỉ gọi TGS_POS_Order_Mapper::to_mirror (không ghi phiếu). Dữ liệu tạm: mặt hàng TESTF2*; dọn sau.
 *
 * LocalWP: php.exe -c <run>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-khop-item-id.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($n, $ok, $x = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $n\n"; } else { $fail++; echo "FAIL $n $x\n"; } }

$BLOG = 2;
switch_to_blog($BLOG);
wp_set_current_user(1);
$t = tgs_catalog_table('product');
if (empty($wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM `{$t}` LIKE %s", 'global_product_item_id')))) {
    echo "SKIP website chưa có cột global_product_item_id\n";
    exit(0);
}

$run = strtoupper(substr(md5((string) microtime(true)), 0, 5));
$ULID_A = '01TESTF2A' . str_pad($run, 17, '0');   // 26 ký tự
$ULID_C = '01TESTF2C' . str_pad($run, 17, '0');
$created = [];
$add = function ($sku, $item_id, $parent_sku = null) use ($wpdb, $t, &$created) {
    $row = ['global_product_sku' => $sku, 'global_product_name' => "Hàng thử {$sku}", 'global_product_tax' => 8, 'global_product_is_kct' => 0, 'global_product_is_tracking' => 0, 'global_product_item_id' => $item_id];
    if ($parent_sku !== null) $row['global_product_parent_sku'] = $parent_sku;
    $wpdb->insert($t, $row);
    return $created[] = (int) $wpdb->insert_id;
};

$line = function ($sku, $item_id = null) {
    return array_filter([
        'lineId' => 'l-' . $sku, 'sku' => $sku, 'itemId' => $item_id, 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000,
        'name' => 'Hàng thử', 'unitRatio' => 1, 'unitPrice' => 108000, 'taxRate' => 8, 'amount' => 100000, 'taxAmount' => 8000,
        'promoDiscount' => 0, 'promotions' => [],
    ], static function ($v) { return $v !== null; });
};
$map = function (array $lines) use ($run) {
    $order = [
        'id' => sprintf('0192f000-0000-7000-c000-%012x', mt_rand()), 'code' => '26002BT8' . substr($run, 0, 4), 'status' => 'completed',
        'businessDate' => current_time('Y-m-d'), 'createdAt' => gmdate('c'), 'customer' => ['id' => '', 'name' => 'Khách lẻ', 'phone' => ''],
        'lines' => $lines, 'subtotal' => 100000 * count($lines), 'taxTotal' => 8000 * count($lines), 'total' => 108000 * count($lines),
        'payment' => ['mode' => 'cash', 'tendered' => 108000 * count($lines), 'change' => 0], 'promotions' => [],
    ];
    return TGS_POS_Order_Mapper::to_mirror($order, ['blog_id' => 2, 'user_id' => 1, 'sale_source_name' => '', 'version' => 1]);
};
$product_of = function ($doc, $sku) {
    foreach ((array) ($doc['rows']['items'] ?? []) as $it) if (($it['local_product_sku'] ?? '') === $sku) return (int) $it['local_product_name_id'];
    return 0;
};

try {
    // A: mặt hàng đã đổi mã ở kế toán — đơn mang mã MỚI, website vẫn mã CŨ, cùng item_id → khớp theo item_id
    $idA = $add('TESTF2OLD' . $run, $ULID_A);
    $doc = $map([$line('TESTF2NEW' . $run, $ULID_A)]);
    check('đổi mã: đơn mã mới + item_id → đúng mặt hàng mã cũ trên website', !is_wp_error($doc) && $product_of($doc, 'TESTF2NEW' . $run) === $idA, is_wp_error($doc) ? $doc->get_error_message() : '');

    // B: đơn không có item_id (đơn cũ / máy cũ) → khớp theo mã như trước
    $idB = $add('TESTF2B' . $run, null);
    $doc = $map([$line('TESTF2B' . $run)]);
    check('đơn không có item_id → khớp theo mã như cũ', !is_wp_error($doc) && $product_of($doc, 'TESTF2B' . $run) === $idB);

    // C: một item_id nhiều dòng (mã gốc + mã con HSD) → lấy dòng đúng mã nếu cùng item_id, không thì mã gốc
    $idC = $add('TESTF2C' . $run, $ULID_C);
    $idC2 = $add('TESTF2C' . $run . 'H1', $ULID_C, 'TESTF2C' . $run);
    $doc = $map([$line('TESTF2C' . $run . 'H1', $ULID_C)]);
    check('mã con HSD cùng item_id: giữ đúng dòng mã con', !is_wp_error($doc) && $product_of($doc, 'TESTF2C' . $run . 'H1') === $idC2);
    $doc = $map([$line('TESTF2CX' . $run, $ULID_C)]);
    check('mã lạ cùng item_id nhiều dòng → mã gốc (không có mã cha)', !is_wp_error($doc) && $product_of($doc, 'TESTF2CX' . $run) === $idC);

    // D: item_id website chưa có (chưa đồng bộ) nhưng mã có → khớp theo mã
    $doc = $map([$line('TESTF2B' . $run, '01TESTF2ZZ' . str_pad($run, 16, '0'))]);
    check('item_id website chưa có → khớp theo mã', !is_wp_error($doc) && $product_of($doc, 'TESTF2B' . $run) === $idB);

    // E: không khớp gì → 422 như trước, báo mã
    $doc = $map([$line('TESTF2KHONG' . $run, '01TESTF2YY' . str_pad($run, 16, '0'))]);
    check('không khớp item_id lẫn mã → 422 tgs_map_unknown_sku', is_wp_error($doc) && $doc->get_error_code() === 'tgs_map_unknown_sku' && strpos($doc->get_error_message(), 'TESTF2KHONG') !== false);
} finally {
    if ($created) $wpdb->query("DELETE FROM {$t} WHERE global_product_name_id IN (" . implode(',', $created) . ')');
    restore_current_blog();
}
echo "\n{$pass} đạt, {$fail} hỏng\n";
exit($fail ? 1 : 0);
