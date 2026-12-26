<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-26 Võ Hoàng] G9a — kiểm WP nhận đơn bán lúc máy mất mạng (offlineCreatedAt) của shop nguồn `local` (đóng góp)
/**
 * Kiểm POST /tgs-pos/v1/pos/orders với đơn máy bán lúc mất mạng gửi bù (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G9a, M3, T3) trên WordPress
 * multisite TẠM (site 2 = shop thử). Mặt hàng G5T-*, id đơn a5e9…, chương trình G9S-*, dọn ở cuối; shop trả về nguồn cũ.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g9a-mat-mang.php   (G5_BRIDGE_OFF=1 / G5_TSM_OFF=1)
 *
 * Trước / sau: đơn KHÔNG mang offlineCreatedAt giữ nguyên hành vi G5–G8 (lệch giá 422, hết hạn mức 422, thiếu tồn 409, số dải hết hạn → số
 * mới). Đơn mất mạng: khớp → 201 posted; lệch giá / quyền giảm tay / khuyến mại / hạn mức / tồn → 201 pending_approval kèm lý do, ghi theo
 * tiền đã thu; lỗi dữ liệu (tiền đưa thiếu, voucher, mã lạ) vẫn 422; gửi lại không ghi thêm; số trên bill giữ khi dải hết hạn sau giờ bán;
 * giờ bán sai khuôn / ở tương lai → 400; đối soát đêm báo offline_review; shop nguồn ketoan vẫn 409.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !method_exists('TGS_POS_Local_Orders', 'offline_at')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có G9a (TGS_POS_Local_Orders::offline_at).\n");
    exit(2);
}
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";
global $wpdb;
$O = 'TGS_POS_Local_Orders';
$S = 'TGS_POS_Promo_Store';

/* ---------------- hàm thuần ---------------- */
check('offline_at: không có → ""', $O::offline_at([]) === '' && $O::offline_at(['offlineCreatedAt' => null]) === '');
check('offline_at: ISO giờ VN → chuẩn UTC Z', $O::offline_at(['offlineCreatedAt' => '2026-12-26T10:15:00+07:00']) === '2026-12-26T03:15:00Z');
check('offline_at: có phần nghìn giây (toISOString) → giữ giây', $O::offline_at(['offlineCreatedAt' => '2026-12-26T03:15:07.123Z']) === '2026-12-26T03:15:07Z');
check('offline_at: sai khuôn → WP_Error', is_wp_error($O::offline_at(['offlineCreatedAt' => '26/12/2026 10:15'])) && is_wp_error($O::offline_at(['offlineCreatedAt' => 12345])));
check('offline_at: tương lai > 10 phút → WP_Error; lệch đồng hồ 5 phút → nhận', is_wp_error($O::offline_at(['offlineCreatedAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 3600)]))
    && !is_wp_error($O::offline_at(['offlineCreatedAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 300)])));
$cat = ['G5T-SP1' => ['sku' => 'G5T-SP1', 'taxRate' => 8, 'sellable' => true, 'units' => [['unit' => 'Hộp', 'ratio' => 1, 'price' => 108000]]]];
$ctx = ['catalog' => $cat, 'allowManual' => false, 'cashMethods' => ['TM'], 'payMethods' => [], 'qrMethods' => [], 'minTotal' => 0, 'allowDebt' => false];
$rd = ['lines' => [['lineId' => 'l1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 100000]], 'payment' => ['mode' => 'cash', 'cashGiven' => 200000], 'clientTotal' => 200000];
$res = TGS_POS_Order_Rules::check($rd, $ctx);
$x = $O::offline_rules($rd, $ctx, $res);
check('offline_rules: giá máy 100.000 ≠ bảng giá 108.000 → nhận theo giá máy, lý do PRICE_MISMATCH', !$res['ok'] && $x['res']['ok'] && (int) $x['res']['total'] === 200000
    && ($x['reasons'][0]['reason'] ?? '') === 'PRICE_MISMATCH' && ($x['reasons'][0]['items'][0]['shop'] ?? 0) === 108000, $x);
$rd2 = $rd; $rd2['payment'] = ['mode' => 'cash', 'cashGiven' => 1000];
$x = $O::offline_rules($rd2, $ctx, TGS_POS_Order_Rules::check($rd2, $ctx));
check('offline_rules: giá lệch + tiền đưa thiếu (lỗi dữ liệu) → không nhận', !$x['res']['ok'] && $x['reasons'] === []);
$rd3 = $rd; $rd3['clientTotal'] = 199999;
$x = $O::offline_rules($rd3, $ctx, TGS_POS_Order_Rules::check($rd3, $ctx));
check('offline_rules: tổng máy gửi không khớp chính giá máy → không nhận', !$x['res']['ok'] && $x['reasons'] === []);

/* ---------------- dữ liệu thử ---------------- */
$staff = g5_user('g9a_staff', [$SITE => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$promo_cleanup = static function () use ($wpdb, $S) {
    if (!class_exists($S) || !$S::has_schema()) return;
    foreach (['defs', 'limits', 'used', 'uses', 'log'] as $n) $wpdb->query('DELETE FROM ' . $S::table($n) . " WHERE policy_key LIKE 'G9S-%'" . ($n === 'log' ? " OR detail LIKE '%G9S-%'" : ''));
    $wpdb->query('DELETE FROM ' . $S::table('uses') . " WHERE ref_id LIKE 'pos:a5e9%'");
};
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
$promo_cleanup();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
// Thêm tồn để các ca sau không vướng thiếu tồn (ca thiếu tồn tự đo tồn trước khi bán).
$wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => 'G5T-N9', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
$n9 = (int) $wpdb->insert_id;
foreach ([['G5T-SP1', 50], ['G5T-SP2', 30]] as [$sku, $qty]) {
    $wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => $n9, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
}
g5_mode($SITE, 'local');
wp_set_current_user($staff);
$B = TGS_POS_Local_Api::branch_code();
$T = TGS_POS_Local_Api::table('local_orders');
$stock = static function ($sku) use ($SITE) { $r = TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE); return (float) $r[0]['available']; };
$n = 0;
$draft = static function (array $over = []) use (&$n) {
    $n++;
    return g5_draft(0, array_merge(['id' => sprintf('a5e9%04d-0000-4000-8000-000000000000', $n)], $over));
};
$ago = static function ($sec) { return gmdate('Y-m-d\TH:i:s\Z', time() - $sec); };
$post = static function (array $d, $device = 'MAY-G9') { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => $device, 'Idempotency-Key' => 'k-' . $d['id']]); };
$row = static function ($id) use ($wpdb, $T) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE order_id = %s", $id), ARRAY_A); };
$box = static function ($id) use ($wpdb) {
    $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE ref_id = %s', $id), ARRAY_A);
    return $r ? json_decode((string) $r['payload'], true) : null;
};
$ledgers = static function ($id) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $id)); };
$reasons = static function ($body) { return array_column((array) ($body['data']['order']['offlineReview']['reasons'] ?? []), 'reason'); };

[, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-G9']);
$codes = $d['data']['codes'] ?? [];
check('máy MAY-G9 giữ dải 200 số (đã có trước khi mất mạng)', count($codes) === 200);
// [2026-12-27 Võ Hoàng] G9a chặn dấu giả (TGS_POS_Local_Heartbeat): máy thật mất mạng = có dải từ trước giờ bán + không gọi WP quanh giờ bán.
// Dải của máy thử lùi về 2 giờ trước; xoá nhịp cũ của máy thử (lượt chạy trước / chế độ trước) để giờ bán ở các ca dưới là lúc máy không gọi WP.
$wpdb->query($wpdb->prepare('UPDATE ' . TGS_POS_Local_Api::table('code_ranges') . " SET issued_at = %s WHERE device_id IN ('MAY-G9', 'MAY-G9B') AND issued_at > %s", gmdate('Y-m-d H:i:s', time() - 7200), gmdate('Y-m-d H:i:s', time() - 7200)));
if (TGS_POS_Local_Api::has_table('device_seen')) $wpdb->query('DELETE FROM ' . TGS_POS_Local_Api::table('device_seen') . " WHERE device_id IN ('MAY-G9', 'MAY-G9B') AND bucket < " . (TGS_POS_Local_Heartbeat::bucket(time()) - 4));

/* ---------------- trước / sau: đơn có mạng không đổi ---------------- */
$price_lines = [['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 100000]];
[$st, $body] = $post($draft(['lines' => $price_lines, 'clientTotal' => 200000]));
check('có mạng (không offlineCreatedAt): giá máy cũ → 422 PRICE_CHANGED như G5', $st === 422 && ($body['code'] ?? '') === 'PRICE_CHANGED', [$st, $body['code'] ?? $body]);

/* ---------------- đơn mất mạng khớp ---------------- */
$sold = $ago(1800);
$d1 = $draft(['reservedCode' => $codes[0], 'offlineCreatedAt' => $sold]);
[$st, $body, $h] = $post($d1);
$o = $body['data']['order'] ?? [];
check('mất mạng, khớp → 201, số = số đã in, biên nhận posted không lý do', $st === 201 && ($o['code'] ?? '') === $codes[0] && ($o['offlineReview']['outcome'] ?? '') === 'posted'
    && $o['offlineReview']['reasons'] === [] && $o['offlineReview']['offlineCreatedAt'] === $sold && $o['flags'] === ['oversold' => false, 'promoMismatch' => false], [$st, $body]);
$r = $row($d1['id']);
check('dòng đơn: offline_at = giờ bán (UTC), review = posted', $r && $r['review'] === 'posted' && $r['offline_at'] === gmdate('Y-m-d H:i:s', strtotime($sold)), $r);
$pl = $box($d1['id']);
check('hộp thư đi: nháp gửi kế toán mang offlineCreatedAt = giờ bán trên máy (không phải giờ nhận)', ($pl['draft']['offlineCreatedAt'] ?? '') === $sold && ($pl['draft']['reservedCode'] ?? '') === $codes[0], $pl['draft'] ?? null);
[$st, $body, $h] = $post($d1);
check('gửi lại (mạng chập chờn) → 200 Idempotent-Replayed, cùng số, không thêm phiếu / dòng', $st === 200 && ($h['Idempotent-Replayed'] ?? '') === 'true' && ($body['data']['order']['code'] ?? '') === $codes[0]
    && $ledgers($d1['id']) === 3 && (int) $wpdb->get_var("SELECT COUNT(*) FROM {$T} WHERE order_id = '{$d1['id']}'") === 1);

/* ---------------- lệch giá: nhận theo tiền đã thu ---------------- */
$d2 = $draft(['reservedCode' => $codes[1], 'offlineCreatedAt' => $ago(1700), 'lines' => $price_lines, 'clientTotal' => 200000, 'payment' => ['mode' => 'cash', 'cashGiven' => 200000]]);
[$st, $body] = $post($d2);
$o = $body['data']['order'] ?? [];
check('mất mạng, giá máy 100.000 (bảng giá nay 108.000) → 201 pending_approval PRICE_MISMATCH', $st === 201 && ($o['offlineReview']['outcome'] ?? '') === 'pending_approval' && $reasons($body) === ['PRICE_MISMATCH'], [$st, $body]);
check('ghi theo tiền đã thu: tổng 200.000, đơn giá dòng 100.000, số đã in', ($o['total'] ?? 0) === 200000 && ($o['lines'][0]['unitPrice'] ?? 0) === 100000 && ($o['code'] ?? '') === $codes[1]);
$sale = (float) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_total_amount FROM {$wpdb->prefix}local_ledger WHERE local_ledger_code = %s AND local_ledger_type = 10", $codes[1]));
check('sổ: phiếu bán 200.000 (= bill đã in), review = pending_approval', $sale === 200000.0 && ($row($d2['id'])['review'] ?? '') === 'pending_approval', $sale);

/* ---------------- quyền giảm tay bị gỡ ---------------- */
$man = [['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000, 'manualDiscount' => ['kind' => 'amount', 'value' => 8000], 'manualReason' => 'khách quen']];
[$st, $body] = $post($draft(['lines' => $man, 'clientTotal' => 100000, 'payment' => ['mode' => 'cash', 'cashGiven' => 100000]]));
check('có mạng: giảm tay khi chưa có quyền → 422 MANUAL_DISCOUNT (như G5)', $st === 422 && ($body['code'] ?? '') === 'MANUAL_DISCOUNT', [$st, $body['code'] ?? '']);
[$st, $body] = $post($draft(['lines' => $man, 'clientTotal' => 100000, 'payment' => ['mode' => 'cash', 'cashGiven' => 100000], 'offlineCreatedAt' => $ago(1600)]));
check('mất mạng: giảm tay mà quyền đã gỡ khi gửi bù → 201 MANUAL_PROMO_NO_RIGHT, ghi chú dòng giữ lý do', $st === 201 && $reasons($body) === ['MANUAL_PROMO_NO_RIGHT']
    && ($body['data']['order']['total'] ?? 0) === 100000 && strpos((string) ($body['data']['order']['lines'][0]['note'] ?? ''), 'Giảm tay: khách quen') === 0, [$st, $body]);

/* ---------------- lỗi dữ liệu vẫn từ chối ---------------- */
[$st, $body] = $post($draft(['offlineCreatedAt' => $ago(100), 'payment' => ['mode' => 'cash', 'cashGiven' => 1000]]));
check('mất mạng mà tiền khách đưa thiếu → 422 CASH_INSUFFICIENT (lỗi dữ liệu, không nhận)', $st === 422 && ($body['code'] ?? '') === 'CASH_INSUFFICIENT', [$st, $body['code'] ?? '']);
[$st, $body] = $post($draft(['offlineCreatedAt' => $ago(100), 'loyalty' => ['redeem' => ['lp_1_x']]]));
check('mất mạng mà có đổi điểm / voucher → 422 VOUCHER_NOT_AVAILABLE', $st === 422 && ($body['code'] ?? '') === 'VOUCHER_NOT_AVAILABLE', [$st, $body['code'] ?? '']);
[$st, $body] = $post($draft(['offlineCreatedAt' => $ago(100), 'lines' => [['lineId' => 'l1', 'sku' => 'G5T-KHONGCO', 'unitName' => 'Cái', 'unitQty' => 1, 'clientUnitPrice' => 1]], 'clientTotal' => 1]));
check('mất mạng mà mã không có trong danh mục shop → 422 NOT_SELLABLE', $st === 422 && ($body['code'] ?? '') === 'NOT_SELLABLE', [$st, $body['code'] ?? '']);
[$st, $body] = $post($draft(['offlineCreatedAt' => '26/12 10:00']));
check('giờ bán sai khuôn → 400 VALIDATION_ERROR field offlineCreatedAt', $st === 400 && ($body['error']['details']['field'] ?? '') === 'offlineCreatedAt', [$st, $body]);
[$st] = $post($draft(['offlineCreatedAt' => gmdate('Y-m-d\TH:i:s\Z', time() + 7200)]));
check('giờ bán ở tương lai 2 giờ → 400', $st === 400, $st);

/* ---------------- khuyến mại + hạn mức ---------------- */
if (class_exists($S) && class_exists('TGS_POS_Promo_Check')) {
    $today = TGS_POS_Local_Api::today();
    $G = ['policyKey' => 'G9S-MUA2', 'policyId' => 'ban-hang:G9S-MUA2', 'version' => 1, 'ruleContract' => 'sale.promo.buy_x_get_y@2', 'ownerModule' => 'ban-hang', 'store' => 'inline',
        'scope' => new stdClass(), 'effectiveFrom' => $today, 'effectiveTo' => null, 'contentHash' => 'h1-G9S', 'params' => ['buy' => ['items' => [['sku' => 'G5T-SP1', 'qty' => 2]], 'mode' => 'each'], 'get' => ['options' => [['sku' => 'G5T-SP2', 'qty' => 1]], 'choose' => 1], 'repeat' => true]];
    $S::store_defs([$G], ['source' => 'test']);
    $sp1 = ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 108000];
    $gift = ['lineId' => 'g1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 0, 'isGift' => true, 'giftKey' => 'core:G9S-MUA2:G5T-SP2', 'policyRef' => ['key' => 'G9S-MUA2', 'version' => 1, 'line' => 'gift']];
    $stale = ['lines' => [$sp1, $gift], 'clientTotal' => 216000, 'payment' => ['mode' => 'cash', 'cashGiven' => 216000], 'policyRefs' => [['key' => 'G9S-MUA2', 'version' => 1, 'hash' => 'h0-cu']]];
    [$st, $body] = $post($draft($stale));
    check('có mạng: bản chương trình cũ → 422 PROMO_CHANGED như G7', $st === 422 && ($body['code'] ?? '') === 'PROMO_CHANGED', [$st, $body['code'] ?? '']);
    [$st, $body] = $post($draft($stale + ['offlineCreatedAt' => $ago(1400)]));
    check('mất mạng: bản chương trình cũ → 201 PROMO_VERSION_STALE, cờ promoMismatch, quà giữ trên đơn', $st === 201 && $reasons($body) === ['PROMO_VERSION_STALE']
        && ($body['data']['order']['flags']['promoMismatch'] ?? false) === true && count($body['data']['order']['lines'] ?? []) === 2, [$st, $body]);
    // Hạn mức: tổng 1 quà ở mọi shop; đơn trên đã trừ 1 → hết.
    $S::store_limits([['key' => 'G9S-MUA2', 'limits' => ['gift' => ['total' => 1]], 'used' => ['shops' => []]]]);
    $okp = ['lines' => [$sp1, $gift], 'clientTotal' => 216000, 'payment' => ['mode' => 'cash', 'cashGiven' => 216000], 'policyRefs' => [['key' => 'G9S-MUA2', 'version' => 1, 'hash' => 'h1-G9S']]];
    [$st, $body] = $post($draft($okp));
    check('có mạng: hết hạn mức → 422 PROMO_QUOTA như G7', $st === 422 && ($body['code'] ?? '') === 'PROMO_QUOTA', [$st, $body['code'] ?? '']);
    $dq = $draft($okp + ['offlineCreatedAt' => $ago(1300)]);
    [$st, $body] = $post($dq);
    $used = (float) $wpdb->get_var($wpdb->prepare('SELECT SUM(used) FROM ' . $S::table('used') . " WHERE policy_key = 'G9S-MUA2' AND kind = 'gift'"));
    check('mất mạng: hết hạn mức khi gửi bù → 201 PROMO_QUOTA, sổ hạn mức trừ đúng số đã tặng (vượt, đối soát báo)', $st === 201 && $reasons($body) === ['PROMO_QUOTA'] && $used === 2.0
        && (float) $wpdb->get_var($wpdb->prepare('SELECT gift FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $dq['id'])) === 1.0, [$st, $reasons($body), $used]);
} else {
    check('bỏ ca khuyến mại (thiếu lớp G7)', true);
}

/* ---------------- số trên bill khi dải hết hạn sau giờ bán ---------------- */
[, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-G9B']);
$c2 = $d['data']['codes'] ?? [];
check('máy thứ hai MAY-G9B giữ dải riêng', count($c2) === 200, $d);
$R = TGS_POS_Local_Api::table('code_ranges');
$issued = gmdate('Y-m-d H:i:s', time() - 8 * 86400);
$expired = gmdate('Y-m-d H:i:s', time() - 3600);
$wpdb->query($wpdb->prepare("UPDATE {$R} SET issued_at = %s, expires_at = %s WHERE device_id = 'MAY-G9B'", $issued, $expired));
[$st, $body] = $post($draft(['reservedCode' => $c2[0], 'offlineCreatedAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 2 * 86400)]), 'MAY-G9B');
check('mất mạng: bán khi dải còn hạn, gửi bù sau khi dải hết hạn → GIỮ số đã in, posted', $st === 201 && ($body['data']['order']['code'] ?? '') === $c2[0] && $reasons($body) === [], [$st, $body['data']['order']['code'] ?? $body]);
[$st, $body] = $post($draft(['reservedCode' => $c2[1]]), 'MAY-G9B');
check('có mạng: số của dải đã hết hạn → số mới (như G5)', $st === 201 && ($body['data']['order']['code'] ?? '') !== $c2[1], [$st, $body['data']['order']['code'] ?? '']);
[$st, $body] = $post($draft(['reservedCode' => $c2[2], 'offlineCreatedAt' => $ago(600)]), 'MAY-G9B');
check('mất mạng: bán SAU khi dải hết hạn → số mới + lý do CODE_REISSUED (nêu số đã in)', $st === 201 && ($body['data']['order']['code'] ?? '') !== $c2[2] && $reasons($body) === ['CODE_REISSUED']
    && ($body['data']['order']['offlineReview']['reasons'][0]['items']['printed'] ?? '') === $c2[2], [$st, $body]);
[$st, $body] = $post($draft(['reservedCode' => $codes[5], 'offlineCreatedAt' => $ago(500)]), 'MAY-G9B');
check('mất mạng: số thuộc dải máy khác → số mới + CODE_REISSUED (other_device)', $st === 201 && $reasons($body) === ['CODE_REISSUED']
    && ($body['data']['order']['offlineReview']['reasons'][0]['items']['why'] ?? '') === 'other_device', [$st, $reasons($body)]);

/* ---------------- thiếu tồn ---------------- */
$before = $stock('G5T-SP2');
$q = (int) $before + 4;
$big = [['lineId' => 'l1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => $q, 'clientUnitPrice' => 22000]];
[$st, $body] = $post($draft(['lines' => $big, 'clientTotal' => 22000 * $q, 'payment' => ['mode' => 'cash', 'cashGiven' => 22000 * $q]]));
check('có mạng: bán quá tồn → 409 OUT_OF_STOCK như G5', $st === 409 && ($body['code'] ?? '') === 'OUT_OF_STOCK', [$st, $body['code'] ?? '']);
[$st, $body] = $post($draft(['lines' => $big, 'clientTotal' => 22000 * $q, 'payment' => ['mode' => 'cash', 'cashGiven' => 22000 * $q], 'offlineCreatedAt' => $ago(1500)]));
check('mất mạng: quá tồn (hàng đã giao) → 201 STOCK_SHORT, cờ oversold', $st === 201 && $reasons($body) === ['STOCK_SHORT'] && ($body['data']['order']['flags']['oversold'] ?? false) === true, [$st, $body]);
check("tồn trừ đủ {$q} gói (còn {$before} → âm 4)", abs($stock('G5T-SP2') - ($before - $q)) < 0.0001 && $stock('G5T-SP2') < 0, $stock('G5T-SP2'));

/* ---------------- đối soát đêm ---------------- */
$rep = TGS_POS_Local_Reconcile::check(TGS_POS_Local_Api::today());
$ids = array_column($rep['issues']['offline_review'] ?? [], 'orderId');
check('đối soát đêm: offline_review liệt kê đơn chờ duyệt (có lệch giá), không liệt kê đơn khớp', in_array($d2['id'], $ids, true) && !in_array($d1['id'], $ids, true), $rep['issues']['offline_review'] ?? null);
$one = array_values(array_filter($rep['issues']['offline_review'] ?? [], static function ($x) use ($d2) { return $x['orderId'] === $d2['id']; }));
check('đối soát đêm: mục mang số + giờ bán + mã lý do', $one && $one[0]['code'] === $codes[1] && $one[0]['reasons'] === ['PRICE_MISMATCH'] && substr($one[0]['offlineAt'], -1) === 'Z', $one);

/* ---------------- shop nguồn ketoan ---------------- */
g5_mode($SITE, null);
[$st, $body] = $post($draft(['offlineCreatedAt' => $ago(100)]));
check('shop nguồn ketoan: đơn mất mạng gửi WP → 409 POS_SOURCE_KETOAN (đường cũ không đổi)', $st === 409 && ($body['code'] ?? '') === 'POS_SOURCE_KETOAN', [$st, $body['code'] ?? '']);

/* ---------------- dọn ---------------- */
g5_cleanup_shop();
$promo_cleanup();
$orig_mode === null ? TGS_POS_Site::del($SITE, 'tgs_pos_source_mode') : TGS_POS_Site::set($SITE, 'tgs_pos_source_mode', $orig_mode);
if ($orig_bt === null) delete_option('tgs_pos_sale_seq_bt'); else $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']);
wp_cache_delete('tgs_pos_sale_seq_bt', 'options');
restore_current_blog();
g5_done();
