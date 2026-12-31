<?php
/**
 * Kiểm #26 (bộ dựng đơn → local_ledger theo docs 20) + D4 (POST tgs-pos/v1/fallback-orders) + C5 (tra phiếu bán cho
 * hoá đơn) trên DB thật của site WP, blog 2 (POS React bật). Dữ liệu tạm: 2 mã hàng TESTMAP*, đơn pg:<uuid> tạm; dọn sau.
 *
 * LocalWP: php.exe -c <site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-fallback-mapper.php
 * (máy mới: chạy tests/setup-localwp.php trước)
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($n, $ok, $x = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $n\n"; } else { $fail++; echo "FAIL $n $x\n"; } }

$BLOG = 2;
$old_engine = get_blog_option($BLOG, 'tgs_pos_engine', null); // null = shop chưa đặt cờ (chạy theo mặc định)
function restore_engine($blog, $old) { if ($old === null || $old === false) delete_blog_option($blog, 'tgs_pos_engine'); else update_blog_option($blog, 'tgs_pos_engine', $old); }
update_blog_option($BLOG, 'tgs_pos_engine', 'react');
switch_to_blog($BLOG);
wp_set_current_user(1);
rest_get_server();

$run = strtoupper(substr(md5((string) microtime(true)), 0, 5));
$SKU = 'TESTMAP' . $run;
$SKUZ = 'TESTMAP' . $run . 'Z';
// [2027-01-01] Bảng danh mục lấy đúng bảng bộ ghi đơn đọc (tgs_catalog_table — D002-7, như test-khop-item-id), không ghi cứng
// 'wp_global_product_name': site có tiền tố bảng khác 'wp_' thì mã thử vào nhầm bảng, bộ ghi đơn báo 422 mã hàng lạ.
$PT = tgs_catalog_table('product');
foreach ([[$SKU, 8, 0], [$SKUZ, 8, 0]] as [$sku, $tax, $kct]) {
    $wpdb->insert($PT, ['global_product_sku' => $sku, 'global_product_name' => "Hàng thử {$sku}", 'global_product_tax' => $tax, 'global_product_is_kct' => $kct, 'global_product_is_tracking' => 0]);
}
$PG = sprintf('0192f000-0000-7000-a000-%012x', mt_rand());
$PHONE = '0977' . rand(100000, 999999);
// Đơn: 2 hộp × 108.000đ (gồm VAT 8%), giảm CTKM 10.800đ trên dòng; quà mã Z ở bill Z; trả 100.000 tiền mặt + phần còn lại QR.
$amount = 190000; $tax = 15200; // (216.000 − 10.800) = 205.200 = 190.000 + 15.200
$order = [
    'id' => $PG, 'code' => '26002BT9' . substr($run, 0, 4), 'status' => 'completed', 'businessDate' => current_time('Y-m-d'),
    'createdAt' => gmdate('c'), 'customer' => ['id' => 'c1', 'name' => 'Khách thử bản sao', 'phone' => $PHONE],
    'lines' => [[
        'lineId' => 'l1', 'productId' => 'p1', 'sku' => $SKU, 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 108000,
        'name' => 'Hàng thử', 'unitRatio' => 1, 'unitPrice' => 108000, 'taxRate' => 8, 'amount' => $amount, 'taxAmount' => $tax,
        'promoDiscount' => 10800, 'promotions' => [['promotionId' => 101, 'amount' => 10800]],
        'policyRef' => ['key' => 'SALE-PROMO-001', 'version' => 3, 'line' => 'discount'],
    ]],
    'zBill' => ['code' => '26002BT9' . substr($run, 0, 4) . 'Z', 'lines' => [[
        'lineId' => 'g1', 'productId' => 'p2', 'sku' => $SKUZ, 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 0, 'isGift' => true,
        'name' => 'Quà Z', 'unitRatio' => 1, 'unitPrice' => 0, 'taxRate' => 8, 'amount' => 0, 'taxAmount' => 0, 'promoDiscount' => 0, 'promotions' => [], 'promotionId' => 101,
    ]]],
    'subtotal' => $amount, 'taxTotal' => $tax, 'total' => $amount + $tax,
    'payment' => ['mode' => 'split', 'parts' => [['method' => 'cash', 'amount' => 100000], ['method' => 'qr', 'amount' => $amount + $tax - 100000]]],
    'flags' => ['oversold' => false, 'promoMismatch' => false], 'saleSource' => 'src01',
    'promotions' => [['promotionId' => 101, 'code' => 'SALE-PROMO-001', 'name' => 'Giảm 5%', 'type' => 5, 'viaCoupon' => false, 'discount' => 10800, 'giftQty' => 1]],
    'policyRefs' => [['key' => 'SALE-PROMO-001', 'version' => 3, 'hash' => 'sha256:abc']],
    'invoiceBuyer' => ['name' => 'Cty Thử', 'taxCode' => '0101234567'],
    'mirror' => ['status' => 'pending'],
];
$ctx = ['saleSourceName' => 'Gần shop', 'paymentNames' => ['cash' => 'Tiền mặt', 'qr' => 'QR VTB CT']];
function post_fallback($order, $ctx) {
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/fallback-orders');
    $r->set_header('content-type', 'application/json');
    $r->set_body(wp_json_encode(['order' => $order, 'context' => $ctx], JSON_UNESCAPED_UNICODE));
    $res = rest_do_request($r);
    return [$res->get_status(), $res->get_data()];
}
$L = $wpdb->prefix . 'local_ledger';
$I = $wpdb->prefix . 'local_ledger_item';
$M = $wpdb->prefix . 'local_ledger_meta';

try {
    // Mã lạ → 422, không ghi gì (như L3 IN-ITEM-*)
    $bad = $order; $bad['id'] = sprintf('0192f000-0000-7000-b000-%012x', mt_rand()); $bad['lines'][0]['sku'] = 'KHONGCO' . $run;
    [$s, $d] = post_fallback($bad, $ctx);
    check('mã hàng lạ → 422, không tự tạo mặt hàng', $s === 422 && strpos(wp_json_encode($d, JSON_UNESCAPED_UNICODE), 'KHONGCO') !== false, (string) $s);

    // Ghi đơn dự phòng
    [$s, $d] = post_fallback($order, $ctx);
    check('POST fallback-orders → 200', $s === 200, wp_json_encode($d, JSON_UNESCAPED_UNICODE));
    $ids = (array) ($d['ledgerIds'] ?? []);
    check('đủ vai trò: sale, receipt_1, receipt_2, export, zsale, zexport', count(array_intersect(['sale', 'receipt_1', 'receipt_2', 'export', 'zsale', 'zexport'], array_keys($ids))) === 6, wp_json_encode($ids));
    $sale = $wpdb->get_row("SELECT * FROM {$L} WHERE local_ledger_id = " . (int) $ids['sale']);
    $exp = $wpdb->get_row("SELECT * FROM {$L} WHERE local_ledger_id = " . (int) $ids['export']);
    $r1 = $wpdb->get_row("SELECT * FROM {$L} WHERE local_ledger_id = " . (int) $ids['receipt_1']);
    $r2 = $wpdb->get_row("SELECT * FROM {$L} WHERE local_ledger_id = " . (int) $ids['receipt_2']);
    check('phiếu bán: loại 10, mã PG, tổng đơn, khoá pg:<uuid>, đã duyệt', (int) $sale->local_ledger_type === 10 && $sale->local_ledger_code === $order['code'] && (float) $sale->local_ledger_total_amount === 205200.0 && $sale->local_ledger_source_id === 'pg:' . $PG && (int) $sale->local_ledger_status === 4);
    check('tiêu đề có tên CTKM như POS cũ', $sale->local_ledger_title === 'Phiếu bán hàng ' . $order['code'] . ' | KM: Giảm 5%', $sale->local_ledger_title);
    $adv = json_decode((string) $sale->local_ledger_advance_meta, true);
    check('advance_meta: nguồn bán, lý do xuất XBA, pos_payment chia tiền', ($adv['pos_sale_source'] ?? '') === 'Gần shop' && ($adv['export_reason']['code'] ?? '') === 'XBA' && ($adv['pos_payment']['is_split_payment'] ?? 0) === 1);
    check('CTKM đã áp: id + bản chụp', json_decode((string) $sale->local_ledger_applied_policies, true) === [101]);
    $meta = json_decode((string) $wpdb->get_var("SELECT local_ledger_meta_value FROM {$M} WHERE local_ledger_meta_id = " . (int) $sale->local_ledger_meta_id), true);
    check('meta phiếu bán: Hỗn hợp, 2 phiếu thu, policyRefs + người mua đi theo', ($meta['payment_method_label'] ?? '') === 'Hỗn hợp' && count($meta['payment_receipts'] ?? []) === 2 && ($meta['policy_refs'][0]['version'] ?? 0) === 3 && ($meta['invoice_buyer']['taxCode'] ?? '') === '0101234567');
    // NT-BH-034: plugin Viettel đọc người mua ở khoá tax_invoice_buyer (customer_*) — gửi lại / cron / màn review điền sẵn.
    check('meta phiếu bán: tax_invoice_buyer dạng plugin Viettel', ($meta['tax_invoice_buyer'] ?? null) === ['customer_name' => 'Cty Thử', 'customer_tax_code' => '0101234567'], wp_json_encode($meta['tax_invoice_buyer'] ?? null, JSON_UNESCAPED_UNICODE));
    if (class_exists('TGS_Viettel_Invoice_Flow_Service')) {
        check('plugin Viettel đọc lại được người mua của bản sao', (TGS_Viettel_Invoice_Flow_Service::public_saved_invoice_buyer((int) $ids['sale'], (int) $sale->local_ledger_meta_id)['customer_tax_code'] ?? '') === '0101234567');
    }
    $m2 = json_decode((string) $wpdb->get_var("SELECT local_ledger_meta_value FROM {$M} WHERE local_ledger_meta_id = " . (int) $r2->local_ledger_meta_id), true);
    check('phiếu thu: 100.000 tiền mặt + QR (bank_transfer, nhãn "QR VTB CT"), cha = phiếu bán', (float) $r1->local_ledger_total_amount === 100000.0 && (float) $r2->local_ledger_total_amount === 105200.0 && ($m2['receipt_method'] ?? '') === 'bank_transfer' && ($m2['payment_method_label'] ?? '') === 'QR VTB CT' && (int) $r2->local_ledger_parent_id === (int) $ids['sale'], wp_json_encode($m2, JSON_UNESCAPED_UNICODE));
    check('mã phiếu thu 12 ký tự BTT…', strlen($r1->local_ledger_code) === 12 && strpos($r1->local_ledger_code, 'BTT') === 0, $r1->local_ledger_code);
    check('phiếu xuất: PX{yymmdd}_{blog}_####, tổng cả đơn', (int) $exp->local_ledger_type === 2 && preg_match('/^PX\d{6}_' . $BLOG . '_\d{4}$/', $exp->local_ledger_code) && (float) $exp->local_ledger_total_amount === 205200.0, $exp->local_ledger_code);
    $it = $wpdb->get_row("SELECT * FROM {$I} WHERE local_ledger_id = " . (int) $ids['export']);
    check('dòng hàng: SL gốc 2, giá chưa thuế chưa giảm 100.000, giảm 10.000 trước thuế, thuế 15.200', (float) $it->quantity === 2.0 && abs((float) $it->price - 100000) < 0.01 && abs((float) $it->local_ledger_item_discount_amount - 10000) < 0.01 && (float) $it->local_ledger_item_tax_amount === 15200.0, wp_json_encode($it));
    $im = json_decode((string) $it->local_ledger_item_meta, true);
    check('meta dòng: promotion_id + policy_ref', ($im['promotion_id'] ?? 0) === 101 && ($im['policy_ref']['key'] ?? '') === 'SALE-PROMO-001');
    check('phiếu bán + phiếu thu giữ danh sách id dòng của phiếu xuất', json_decode((string) $sale->local_ledger_item_id, true) === [(int) $it->local_ledger_item_id] && json_decode((string) $r1->local_ledger_item_id, true) === [(int) $it->local_ledger_item_id]);
    $zs = $wpdb->get_row("SELECT * FROM {$L} WHERE local_ledger_id = " . (int) $ids['zsale']);
    $zi = $wpdb->get_row("SELECT * FROM {$L} l JOIN {$I} i ON i.local_ledger_id = l.local_ledger_id WHERE l.local_ledger_id = " . (int) $ids['zexport']);
    check('bill Z: phiếu bán <mã>Z 0đ, cha = phiếu bán; dòng quà gift_type 1', $zs->local_ledger_code === $order['zBill']['code'] && (float) $zs->local_ledger_total_amount === 0.0 && (int) $zs->local_ledger_parent_id === (int) $ids['sale'] && (int) $zi->local_ledger_item_gift_type === 1);
    $person = $wpdb->get_var($wpdb->prepare("SELECT local_ledger_person_id FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_phone = %s", $PHONE));
    check('khách theo SĐT gắn vào phiếu', (int) $sale->local_ledger_person_id === (int) $person && $person > 0);

    // Gửi lại → ghi đè đúng dòng, không trùng
    [$s, $d2] = post_fallback($order, $ctx);
    check('gửi lại cùng đơn → cùng id phiếu, không sinh dòng mới', $s === 200 && ($d2['ledgerIds'] ?? []) == $ids && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$L} WHERE local_ledger_source_id = 'pg:{$PG}'") === 6);
    $px1 = $exp->local_ledger_code;

    // Hoá đơn: tra phiếu bán từ id đơn PG (đơn dự phòng)
    $res = rest_do_request(new WP_REST_Request('GET', '/tgs-pos/v1/einvoice/sale/' . $PG));
    $e = $res->get_data();
    check('einvoice/sale: phiếu bán + bill Z, đánh dấu dự phòng', $res->get_status() === 200 && $e['saleLedgerId'] === (int) $ids['sale'] && $e['zSaleLedgerId'] === (int) $ids['zsale'] && $e['fallback'] === true, wp_json_encode($e));
    $pending = rest_do_request(new WP_REST_Request('GET', '/tgs-pos/v1/fallback-orders'))->get_data();
    check('danh sách đơn dự phòng chờ có đơn này', in_array($PG, array_column((array) $pending, 'orderId'), true));

    // Kế toán sống lại: bản sao chính thức (entity order) ghi đè, giữ id; hết là dự phòng
    $doc = TGS_POS_Order_Mapper::to_mirror($order, ['blog_id' => $BLOG, 'user_id' => 1, 'sale_source_name' => 'Gần shop', 'version' => 1]);
    $r = TGS_POS_Ledger_Mirror::apply($doc);
    check('bản sao chính thức thay bản dự phòng, giữ local_ledger_id', !is_wp_error($r) && $r['skipped'] === false && $r['ledger_ids'] == $ids, is_wp_error($r) ? $r->get_error_message() : wp_json_encode($r));
    check('mã phiếu xuất giữ nguyên khi ghi đè', $wpdb->get_var("SELECT local_ledger_code FROM {$L} WHERE local_ledger_id = " . (int) $ids['export']) === $px1);
    $res = rest_do_request(new WP_REST_Request('GET', '/tgs-pos/v1/einvoice/sale/' . $PG));
    check('sau bản sao chính thức: không còn là dự phòng', $res->get_data()['fallback'] === false);
    [$s, $d3] = post_fallback($order, $ctx);
    check('dự phòng gửi muộn sau bản chính thức → bỏ qua, không đè bản chính thức', $s === 200 && $d3['skipped'] === true);
} finally {
    // [2026-11-26 Võ Hoàng] Cờ React / POS cũ đã bỏ: đi qua hàng rào ghi bằng hằng của script dọn (thay cho đặt cờ legacy).
    if (!defined('TGS_POS_FENCE_BYPASS')) define('TGS_POS_FENCE_BYPASS', true);
    $all = $wpdb->get_col("SELECT local_ledger_id FROM {$L} WHERE local_ledger_source_id = 'pg:{$PG}'");
    if ($all) {
        $in = implode(',', array_map('intval', $all));
        $metas = $wpdb->get_col("SELECT local_ledger_meta_id FROM {$L} WHERE local_ledger_id IN ({$in}) AND local_ledger_meta_id > 0");
        $wpdb->query("DELETE FROM {$I} WHERE local_ledger_id IN ({$in})");
        $wpdb->query("DELETE FROM {$L} WHERE local_ledger_id IN ({$in})");
        if ($metas) $wpdb->query("DELETE FROM {$M} WHERE local_ledger_meta_id IN (" . implode(',', array_map('intval', $metas)) . ')');
    }
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_phone = %s", $PHONE));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}tgs_pos_mirror WHERE pg_id = %s", $PG));
    $wpdb->query($wpdb->prepare("DELETE FROM {$PT} WHERE global_product_sku IN (%s, %s)", $SKU, $SKUZ));
    $left = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$L} WHERE local_ledger_source_id = 'pg:{$PG}'");
    restore_engine($BLOG, $old_engine);
    restore_current_blog();
    echo "Dọn: còn {$left} phiếu tạm\n";
}
echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
