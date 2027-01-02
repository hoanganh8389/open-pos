<?php
if (PHP_SAPI !== 'cli') exit;
// [2027-01-02 Võ Hoàng] G10 — kiểm voucher / đổi điểm ở shop nguồn `local`: kế toán kiểm + trừ lúc bán qua cầu nối, WP ghi theo tiền kế toán tính (đóng góp)
/**
 * Kiểm TGS_POS_Local_Voucher + đường ghi đơn TGS_POS_Local_Orders trên WordPress multisite TẠM (site 2). Cầu nối thay bằng bộ lọc GIẢ
 * `tgs_pos_local_ketoan_order` của bài (bỏ bộ lọc thật nếu cầu nối bật) — đường thật của cầu nối kiểm ở open-ketoan-bridge
 * tests/g10-voucher-diem-local-wp-test.php (máy kế toán giả). Dữ liệu thử G5T / a5e…, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g10-voucher-local.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT (P-0: voucher / điểm bị chặn, vẫn bán).
 *
 * Kiểm: trước / sau — đơn không voucher giữ nguyên (201, hộp thư pending, không gọi kế toán); shop nguồn ketoan vẫn 409; không có cầu nối /
 * kế toán không trả lời → 409 câu "cần kết nối kế toán", không ghi gì; kế toán từ chối (voucher đã dùng) → 422 giữ lý do VOUCHER_USED + câu kế
 * toán; kế toán 403 → câu thiếu quyền; kế toán nhận voucher TGS → đơn theo tổng kế toán, voucherUses, hộp thư `sent` + biên nhận, thân gửi =
 * thân hộp thư (số WP, codeSource wp); gửi lại cùng id → đơn cũ, không gọi kế toán lần hai; voucher hãng → phiếu thu theo hình thức voucher,
 * tiền mặt chỉ phần khách trả; đổi điểm có quà `lp:` → 201, trừ tồn quà; công tắc tắt riêng shop / hằng mạng → chặn như trước G10; luật thuần
 * need / relax / payment_block / merge / message.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Voucher')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có G10 (TGS_POS_Local_Voucher).\n");
    exit(2);
}
global $wpdb;
$V = 'TGS_POS_Local_Voucher';

/* ---------------- luật thuần ---------------- */
check('need: không voucher / điểm → false', !$V::need(['promotionSelections' => []], '2027-01-02'));
check('need: vouchers → true; loyalty.redeem → true', $V::need(['vouchers' => ['VC1']], '2027-01-02') && $V::need(['loyalty' => ['redeem' => [['index' => '0']]]], '2027-01-02'));
check('need: mã giảm giá không thuộc chương trình nào (voucher đổi điểm) → true', $V::need(['promotionSelections' => [['kind' => 'coupon', 'code' => 'lp-abc']]], '2027-01-02'));
check('need: mảng rỗng / dòng khác coupon → false', !$V::need(['vouchers' => [], 'loyalty' => ['redeem' => []], 'promotionSelections' => [['kind' => 'row', 'rowKey' => 'x']]], '2027-01-02'));
$lp = ['lines' => [['lineId' => 'g1', 'isGift' => true, 'giftKey' => 'lp:0'], ['lineId' => 'g2', 'isGift' => true, 'giftKey' => 'core:x']]];
$rx = $V::relax(['ok' => false, 'issues' => [['code' => 'TOTAL_MISMATCH'], ['code' => 'CASH_INSUFFICIENT'], ['code' => 'VOUCHER_NOT_AVAILABLE'], ['code' => 'GIFT_WITHOUT_POLICY', 'lineId' => 'g1']]], $lp);
check('relax: bỏ lỗi phần kế toán tính (tổng, tiền khách trả, đổi điểm, quà lp:) → ok', $rx['ok'] === true && $rx['issues'] === [], $rx);
$rx = $V::relax(['ok' => false, 'issues' => [['code' => 'GIFT_WITHOUT_POLICY', 'lineId' => 'g2'], ['code' => 'PRICE_CHANGED', 'sku' => 'A'], ['code' => 'TOTAL_MISMATCH']]], $lp);
check('relax: quà không phải lp: + lệch giá vẫn là lỗi (WP vẫn kiểm giá / quà)', $rx['ok'] === false && array_column($rx['issues'], 'code') === ['GIFT_WITHOUT_POLICY', 'PRICE_CHANGED'], $rx);
check('payment_block: tiền mặt / chia tiền → được; QR / phần QR / ghi nợ → chặn', $V::payment_block(['payment' => ['mode' => 'cash']], []) === '' && $V::payment_block(['payment' => ['mode' => 'split']], ['qrAmount' => 0]) === ''
    && $V::payment_block(['payment' => ['mode' => 'qr']], []) === $V::MSG_PAYMENT && $V::payment_block(['payment' => ['mode' => 'split']], ['qrAmount' => 10]) === $V::MSG_PAYMENT
    && $V::payment_block(['payment' => ['mode' => 'cash', 'debt' => 1000]], []) === $V::MSG_PAYMENT);
check('message: bỏ phần chi tiết JSON cầu nối nối sau " — {"', $V::message('Voucher X đã dùng — {"reason":"VOUCHER_USED"}') === 'Voucher X đã dùng' && $V::message('Bận') === 'Bận');
$m = $V::merge(['lines' => [['lineId' => 'l1', 'sku' => 'A', 'unitQty' => 2, 'amount' => 100, 'taxAmount' => 8]], 'subtotal' => 100, 'taxTotal' => 8, 'total' => 108, 'payment' => ['mode' => 'cash', 'cashGiven' => 200, 'change' => 92], 'customer' => ['id' => '0912', 'name' => 'A']],
    ['lines' => [['lineId' => 'l1', 'sku' => 'A', 'unitQty' => 2, 'amount' => 90, 'taxAmount' => 7, 'voucherDiscount' => 11]], 'subtotal' => 90, 'taxTotal' => 7, 'total' => 97, 'payment' => ['mode' => 'cash', 'change' => 103],
        'voucherUses' => [['code' => 'V', 'kind' => 'discount', 'amount' => 11]], 'customer' => ['id' => 'KH1']]);
check('merge: tiền dòng / tổng / tiền thối / voucher theo kế toán, giữ đơn WP', $m['total'] === 97 && $m['lines'][0]['amount'] === 90 && $m['lines'][0]['voucherDiscount'] === 11 && $m['payment']['change'] === 103
    && $m['payment']['cashGiven'] === 200 && $m['voucherUses'][0]['code'] === 'V' && $m['customer']['id'] === 'KH1' && !isset($m['ketoanReview']), $m);
$m = $V::merge(['lines' => [['lineId' => 'l1', 'sku' => 'A', 'unitQty' => 2, 'amount' => 100, 'taxAmount' => 8]], 'total' => 108, 'payment' => ['mode' => 'cash']], ['lines' => [['lineId' => 'l1', 'sku' => 'A', 'unitQty' => 3, 'amount' => 1]], 'total' => 1]);
check('merge: dòng lệch số lượng → giữ tiền dòng WP, ghi ketoanReview để đối chiếu', $m['lines'][0]['amount'] === 100 && ($m['ketoanReview']['lines'] ?? []) === ['l1'], $m);
check('brand_parts: chỉ voucher hãng (kind payment) theo mã hình thức', $V::brand_parts(['voucherUses' => [['kind' => 'payment', 'methodCode' => 'VCH', 'amount' => 50000], ['kind' => 'discount', 'amount' => 20000]]]) === ['VCH' => 50000]);

/* ---------------- đường ghi đơn ---------------- */
$staff = g5_user('g10v_staff2', [$SITE => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_off = get_site_option($V::OFF_OPTION, null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$pm = $wpdb->base_prefix . 'tgs_acc_md_payment_method';
$had_pm = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pm));
if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}` TO `{$pm}_g10bak`");
$wpdb->query("CREATE TABLE `{$pm}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source_code VARCHAR(64) NOT NULL, name VARCHAR(191) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (id)) " . $wpdb->get_charset_collate());
foreach (['TM' => 'Tiền mặt', 'CK' => 'Chuyển khoản', 'VCH' => 'Voucher hãng'] as $c => $n) $wpdb->insert($pm, ['source_code' => $c, 'name' => $n]);
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
// Thêm tồn cho đủ các ca (mã G5T-N… dọn ở g5_cleanup_shop).
$wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => 'G5T-N10', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
$n10 = (int) $wpdb->insert_id;
foreach ([['G5T-SP1', 50], ['G5T-SP2', 30]] as [$sku, $qty]) {
    $wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => $n10, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
}
g5_mode($SITE, 'local');
delete_site_option($V::OFF_OPTION);
wp_set_current_user($staff);
remove_all_filters($V::FILTER); // bỏ cầu nối thật (nếu bật): bài tự đóng vai kế toán
remove_all_filters($V::READY);
add_filter($V::READY, '__return_true');
$uses_of = static function ($oid) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . TGS_POS_Local_Api::table('code_uses') . ' WHERE order_id = %s', $oid)); };
$O = TGS_POS_Local_Api::table('local_orders');
$T = TGS_POS_Local_Api::table('outbox');
$id = static function ($n) { return sprintf('a5e%05d-0000-4000-8000-000000000000', $n); };
$post = static function (array $d) { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-G10', 'Idempotency-Key' => 'k-' . $d['id']]); };
$orow = static function ($oid) use ($wpdb, $O) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$O} WHERE order_id = %s", $oid), ARRAY_A); };
$brow = static function ($oid) use ($wpdb, $T) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE ref_id = %s", $oid), ARRAY_A); };
$stock = static function ($sku) use ($SITE) { $r = TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE); return (float) ($r[0]['available'] ?? 0); };
$receipts = static function ($code) use ($wpdb) {
    return array_map('floatval', (array) $wpdb->get_col($wpdb->prepare("SELECT local_ledger_total_amount FROM {$wpdb->prefix}local_ledger WHERE local_ledger_type = 7 AND is_deleted = 0
        AND (local_ledger_code = %s OR local_ledger_title LIKE %s) ORDER BY local_ledger_id", $code, '%' . $wpdb->esc_like($code) . '%')));
};
$cust = ['partnerId' => 'KHG10', 'phone' => '0987654321', 'name' => 'Khách cũ G10'];
// Kế toán giả: $kt = mode (ok | down | reject | forbidden); ghi lại thân + người dùng mỗi lần gọi.
$kt = 'ok';
$calls = [];
$uses = [];
add_filter($V::FILTER, static function ($cur, $body, $user) use (&$kt, &$calls, &$uses) {
    $calls[] = ['body' => $body, 'user' => $user];
    if ($kt === 'down') return ['ok' => false, 'unreachable' => true, 'status' => 0, 'code' => 'http_request_failed', 'reason' => '', 'message' => 'cURL error 7', 'details' => null];
    if ($kt === 'reject') return ['ok' => false, 'unreachable' => false, 'status' => 422, 'code' => 'VALIDATION_ERROR', 'reason' => 'VOUCHER_USED',
        'message' => 'Voucher VC50K đã dùng ở đơn CN01BT0001 ngày 2027-01-01 (CN01)', 'details' => ['reason' => 'VOUCHER_USED', 'field' => 'vouchers', 'items' => [['code' => 'VC50K']]]];
    if ($kt === 'forbidden') return ['ok' => false, 'unreachable' => false, 'status' => 403, 'code' => 'FORBIDDEN', 'reason' => '', 'message' => 'Thiếu quyền voucher:use', 'details' => null];
    // Như kế toán: voucher TGS chia vào dòng (dòng đầu), voucher hãng là phần thanh toán; tổng tính lại.
    $tgs = 0;
    $brand = [];
    foreach ((array) ($body['vouchers'] ?? []) as $c) {
        if ($c === 'VC20K') $tgs += 20000;
        if ($c === 'HANG50') $brand[] = ['code' => $c, 'issuer' => 'brand', 'kind' => 'payment', 'amount' => 50000, 'methodCode' => 'VCH'];
    }
    $lines = [];
    $total = 0;
    foreach ($body['lines'] as $i => $l) {
        $g = empty($l['isGift']) ? (int) ($l['clientUnitPrice'] * $l['unitQty']) : 0;
        if ($i === 0) $g -= $tgs;
        $rate = $l['sku'] === 'G5T-SP2' ? 10 : 8;
        $net = (int) round($g / (1 + $rate / 100));
        $lines[] = ['lineId' => $l['lineId'], 'sku' => $l['sku'], 'unitQty' => $l['unitQty'], 'amount' => $net, 'taxAmount' => $g - $net] + ($i === 0 && $tgs ? ['voucherDiscount' => $tgs] : []);
        $total += $g;
    }
    $pay = $body['payment'];
    if ($pay['mode'] === 'cash') $pay['change'] = (int) $pay['cashGiven'] - ($total - array_sum(array_column($brand, 'amount')));
    $vu = array_merge($tgs ? [['code' => 'VC20K', 'issuer' => 'tgs', 'kind' => 'discount', 'amount' => $tgs]] : [], $brand);
    foreach ($vu as $u) $uses[$u['code']] = ($uses[$u['code']] ?? 0) + 1;
    return ['ok' => true, 'order' => ['id' => $body['id'], 'code' => $body['reservedCode'], 'status' => 'completed', 'lines' => $lines, 'subtotal' => array_sum(array_column($lines, 'amount')),
        'taxTotal' => array_sum(array_column($lines, 'taxAmount')), 'total' => $total, 'payment' => $pay, 'customer' => ['id' => 'KHG10', 'name' => 'Khách cũ G10', 'phone' => '0987654321'],
        'loyalty' => ['earned' => 2, 'redeemed' => !empty($body['loyalty']['redeem']) ? 200 : 0, 'balanceAfter' => 300]] + ($vu ? ['voucherUses' => $vu] : []),
        'receipt' => ['status' => 'accepted', 'orderId' => $body['id'], 'orderCode' => $body['reservedCode'], 'codeMatch' => true, 'at' => gmdate('c')]];
}, 10, 3);
$vdraft = static function ($n, array $over = []) use ($cust) {
    return g5_draft($n, $over + ['customer' => $cust, 'vouchers' => ['VC20K'], 'clientTotal' => 218000, 'payment' => ['mode' => 'cash', 'cashGiven' => 300000]]);
};

try {
    /* ---------------- trước / sau ---------------- */
    [$st, $d] = $post(g5_draft(1001));
    $b = $brow($id(1001));
    check('trước / sau: đơn không voucher → 201 như G5, hộp thư pending, không gọi kế toán', $st === 201 && $b && $b['status'] === 'pending' && !$calls, "$st " . wp_json_encode($d));
    g5_mode($SITE, 'ketoan');
    [$st, $d] = $post($vdraft(1002));
    check('trước / sau: shop nguồn ketoan → 409 POS_SOURCE_KETOAN (máy bán gọi kế toán thẳng như cũ)', $st === 409 && ($d['code'] ?? '') === 'POS_SOURCE_KETOAN' && !$calls, "$st " . wp_json_encode($d));
    g5_mode($SITE, 'local');
    check('công tắc mặc định bật cho shop local', $V::enabled($SITE));

    /* ---------------- kế toán không trả lời / từ chối ---------------- */
    $s1 = $stock('G5T-SP1');
    $kt = 'down';
    [$st, $d] = $post($vdraft(1003));
    check('kế toán không trả lời → 409 VOUCHER_NOT_AVAILABLE câu "cần kết nối kế toán", không ghi đơn / sổ / hộp thư, tồn giữ nguyên', $st === 409 && ($d['code'] ?? '') === 'VOUCHER_NOT_AVAILABLE'
        && ($d['message'] ?? '') === $V::MSG_DOWN && !$orow($id(1003)) && !$brow($id(1003)) && $stock('G5T-SP1') === $s1, "$st " . wp_json_encode($d));
    check('thân gửi kế toán = thân hộp thư: số WP, chi nhánh, ca, offlineCreatedAt, codeSource wp, giữ vouchers + khách', count($calls) === 1
        && ($calls[0]['body']['codeSource'] ?? '') === 'wp' && ($calls[0]['body']['reservedCode'] ?? '') !== '' && ($calls[0]['body']['branchCode'] ?? '') === TGS_POS_Local_Api::branch_code()
        && !empty($calls[0]['body']['offlineCreatedAt']) && ($calls[0]['body']['vouchers'] ?? []) === ['VC20K'] && ($calls[0]['body']['customer']['partnerId'] ?? '') === 'KHG10' && $calls[0]['user'] === $staff, $calls[0]['body'] ?? null);
    $code_down = (string) ($calls[0]['body']['reservedCode'] ?? '');
    $kt = 'reject';
    [, $rs] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-G10']);
    $rcode = (string) ($rs['data']['codes'][0] ?? '');
    [$st, $d] = $post($vdraft(1004, ['vouchers' => ['VC50K'], 'reservedCode' => $rcode]));
    check('kế toán từ chối (voucher đã dùng) → 422 VOUCHER_REJECTED, lý do VOUCHER_USED + câu kế toán, không ghi gì', $st === 422 && ($d['code'] ?? '') === 'VOUCHER_REJECTED'
        && ($d['error']['details']['reason'] ?? '') === 'VOUCHER_USED' && strpos((string) ($d['message'] ?? ''), 'VC50K đã dùng ở đơn CN01BT0001') !== false && !$orow($id(1004)), "$st " . wp_json_encode($d));
    check('kế toán từ chối hẳn → trả số máy vừa giữ lại (không tốn số); kế toán không trả lời → số vẫn giữ cho id đơn', $rcode !== '' && $uses_of($id(1004)) === 0 && $uses_of($id(1003)) === 1, [$rcode, $uses_of($id(1004)), $uses_of($id(1003))]);
    $kt = 'ok';
    [$st, $d] = $post($vdraft(1015, ['reservedCode' => $rcode]));
    check('số trả lại dùng được cho đơn sau (cùng số máy)', $st === 201 && ($d['data']['order']['code'] ?? '') === strtoupper($rcode), "$st " . wp_json_encode($d));
    $uses = [];
    $kt = 'reject';
    $kt = 'forbidden';
    [$st, $d] = $post($vdraft(1005));
    check('kế toán 403 (vé thu ngân thiếu quyền) → 409 câu báo thiếu quyền, không ghi', $st === 409 && ($d['message'] ?? '') === $V::MSG_FORBIDDEN && !$orow($id(1005)), "$st " . wp_json_encode($d));

    /* ---------------- kế toán nhận ---------------- */
    $kt = 'ok';
    $calls = [];
    [$st, $d] = $post($vdraft(1003));
    $o = $d['data']['order'] ?? [];
    $r = $orow($id(1003));
    $b = $brow($id(1003));
    check('gửi lại đơn bị chặn lúc kế toán sập (cùng id) khi kế toán sống → 201, cùng số WP đã giữ', $st === 201 && ($o['code'] ?? '') === $code_down, "$st " . wp_json_encode($d));
    check('voucher TGS: đơn theo tổng kế toán 218.000, voucherUses, tiền dòng đã trừ, tiền thối 82.000, điểm trên đơn', ($o['total'] ?? 0) === 218000 && ($o['voucherUses'][0]['code'] ?? '') === 'VC20K'
        && ($o['lines'][0]['voucherDiscount'] ?? 0) === 20000 && ($o['payment']['change'] ?? 0) === 82000 && ($o['loyalty']['earned'] ?? 0) === 2, $o);
    check('dòng đơn WP: total 218.000, cash_in 218.000; phiếu thu tiền mặt 218.000', $r && (int) $r['total'] === 218000 && (int) $r['cash_in'] === 218000 && $receipts((string) $o['code']) === [218000.0], [$r, $receipts((string) ($o['code'] ?? ''))]);
    $pl = $b ? json_decode((string) $b['payload'], true) : [];
    check('hộp thư: dòng `sent` + biên nhận kế toán, thân = thân đã gửi (bộ gửi không gửi lần hai)', $b && $b['status'] === 'sent' && (int) $b['attempts'] === 1 && !empty($b['sent_at'])
        && (json_decode((string) $b['receipt'], true)['orderCode'] ?? '') === $o['code'] && ($pl['draft'] ?? null) === $calls[0]['body'], $b);
    $sold = $wpdb->get_var($wpdb->prepare("SELECT local_ledger_total_amount FROM {$wpdb->prefix}local_ledger WHERE local_ledger_type = 10 AND local_ledger_source_id = %s", 'pg:' . $id(1003)));
    check('sổ: phiếu bán 218.000 (doanh thu đã trừ voucher TGS)', (float) $sold === 218000.0, $sold);
    [$st, $d, $h] = $post($vdraft(1003));
    check('gửi lại cùng id → 200 Idempotent-Replayed, đơn cũ, KHÔNG gọi kế toán lần hai (voucher không trừ hai lần)', $st === 200 && ($h['Idempotent-Replayed'] ?? '') === 'true' && count($calls) === 1
        && ($d['data']['order']['code'] ?? '') === $o['code'] && $uses === ['VC20K' => 1], [$st, $h, count($calls), $uses]);
    TGS_POS_Local_Outbox::run();
    check('bộ gửi hộp thư chạy: dòng đơn voucher vẫn `sent` (không gửi lại)', ($brow($id(1003))['status'] ?? '') === 'sent');

    [$st, $d] = $post($vdraft(1006, ['vouchers' => ['HANG50'], 'clientTotal' => 238000, 'payment' => ['mode' => 'cash', 'cashGiven' => 200000]]));
    $o = $d['data']['order'] ?? [];
    $r = $orow($id(1006));
    check('voucher hãng 50.000: đơn 238.000, khách đưa 200.000 thối 12.000 (WP bỏ lỗi "thiếu tiền" — kế toán tính phần voucher)', $st === 201 && ($o['total'] ?? 0) === 238000 && ($o['payment']['change'] ?? 0) === 12000, "$st " . wp_json_encode($d));
    check('voucher hãng: payments VCH 50.000 + TM 188.000, cash_in 188.000; phiếu thu 188.000 + 50.000', $r && json_decode($r['payments'], true) == ['VCH' => 50000, 'TM' => 188000] && (int) $r['cash_in'] === 188000
        && $receipts((string) $o['code']) === [188000.0, 50000.0], [$r['payments'] ?? null, $receipts((string) ($o['code'] ?? ''))]);

    $g1 = $stock('G5T-SP2');
    $redeem = g5_draft(1007, ['customer' => $cust, 'loyalty' => ['redeem' => [['index' => '0']]], 'lines' => [
        ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 108000],
        ['lineId' => 'g1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 0, 'isGift' => true, 'giftKey' => 'lp:0'],
    ], 'clientTotal' => 216000, 'payment' => ['mode' => 'cash', 'cashGiven' => 216000]]);
    [$st, $d] = $post($redeem);
    check('đổi điểm lấy quà (dòng quà lp:) → 201, điểm đã trừ trên đơn, tồn quà −1', $st === 201 && ($d['data']['order']['loyalty']['redeemed'] ?? 0) === 200 && $stock('G5T-SP2') === $g1 - 1
        && (end($calls)['body']['loyalty']['redeem'] ?? null) === [['index' => '0']], "$st " . wp_json_encode($d));
    [$st, $d] = $post($vdraft(1008, ['lines' => [['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 100000]], 'clientTotal' => 180000]));
    check('đơn voucher vẫn qua luật WP: giá máy cũ → 422 PRICE_CHANGED, không gọi kế toán', $st === 422 && ($d['code'] ?? '') === 'PRICE_CHANGED' && count($calls) === 3, "$st " . wp_json_encode($d));
    [$st, $d] = $post($vdraft(1009, ['payment' => ['mode' => 'cash', 'cashGiven' => 218000, 'debt' => 0.0]]));
    check('tiền mặt đưa đúng số phải trả sau voucher → 201', $st === 201, "$st " . wp_json_encode($d));

    $n = count($calls);
    [$st, $d] = $post($vdraft(1014, ['offlineCreatedAt' => gmdate('c', time() - 60)]));
    check('máy báo bán lúc mất mạng (offlineCreatedAt) → 422 câu mất mạng, không gọi kế toán (G9a vẫn chặn)', $st === 422 && ($d['code'] ?? '') === 'VOUCHER_NOT_AVAILABLE' && ($d['message'] ?? '') === $V::MSG_OFFLINE
        && count($calls) === $n && !$orow($id(1014)), "$st " . wp_json_encode($d));

    /* ---------------- công tắc (đường lùi) ---------------- */
    $admin = (int) (get_user_by('login', (string) (get_super_admins()[0] ?? ''))->ID ?? 0);
    check('người thường không đổi được công tắc', is_wp_error($V::set($SITE, false, $staff)) && $V::enabled($SITE));
    check('quản trị mạng tắt riêng shop', $V::set($SITE, false, $admin) === true);
    $n = count($calls);
    [$st, $d] = $post($vdraft(1010));
    check('tắt riêng shop (wp tgs-pos local-voucher disable) → 422 VOUCHER_NOT_AVAILABLE câu như trước G10, không gọi kế toán', $st === 422 && ($d['code'] ?? '') === 'VOUCHER_NOT_AVAILABLE'
        && ($d['message'] ?? '') === $V::MSG_OFF && count($calls) === $n && !$V::enabled($SITE), "$st " . wp_json_encode($d));
    [$st] = $post(g5_draft(1011));
    check('tắt riêng shop: đơn không voucher vẫn bán', $st === 201, "$st");
    $V::set($SITE, true, $admin);
    check('bật lại → enabled; nhật ký ghi hai lần đổi', $V::enabled($SITE) && count((array) get_site_option($V::LOG, [])) >= 2);
    remove_all_filters($V::FILTER);
    remove_all_filters($V::READY);
    $n = count($calls);
    [$st, $d] = $post($vdraft(1012));
    check('P-0: không có cầu nối / chưa nối kế toán → 422 VOUCHER_NOT_AVAILABLE câu "cần kết nối kế toán", không giữ số, vẫn bán đơn thường', $st === 422 && ($d['code'] ?? '') === 'VOUCHER_NOT_AVAILABLE'
        && ($d['message'] ?? '') === $V::MSG_DOWN && $uses_of($id(1012)) === 0 && count($calls) === $n && $post(g5_draft(1013))[0] === 201, "$st " . wp_json_encode($d));
} finally {
    g5_cleanup_shop();
    $wpdb->query("DROP TABLE IF EXISTS `{$pm}`");
    if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}_g10bak` TO `{$pm}`");
    if ($orig_off === null) delete_site_option($V::OFF_OPTION); else update_site_option($V::OFF_OPTION, $orig_off);
    if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
    wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
}
g5_done();
