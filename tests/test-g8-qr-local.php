<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-25 Võ Hoàng] G8 — kiểm đơn QR / chia tiền ở shop nguồn `local`: chờ tiền, WP tự xác nhận khi khớp sao kê, xác nhận tay, huỷ (đóng góp)
/**
 * Kiểm TGS_POS_Local_Orders (hình thức thu G8) + TGS_POS_Local_Qr trên WordPress multisite TẠM (site 2). Dữ liệu thử G5T / a5e…, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g8-qr-local.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT (kế toán không có: vẫn bán QR, WP tự xác nhận).
 *
 * Kiểm: danh mục chưa có QR → chặn như trước; trả hết bằng QR → 201 awaiting_payment, sổ có phiếu bán + xuất, chưa có phiếu thu QR, hộp
 * thư pos.order; chia TM + QR → phiếu thu TM ngay, cột payments; chia TM + CK → hoàn tất ngay; tiền / hình thức sai → 422; xác nhận
 * bank khi cổng chưa thấy tiền → 409 QR_NOT_PAID; cổng thấy tiền (bộ lọc notify_pre như TGS_POS_Qr_Gateway gọi) → WP tự xác nhận,
 * phiếu thu QR, hộp thư pos.qr; máy gọi lại → trả đơn (không ghi hai lần); xác nhận tay trong ngày → ghi người bấm; sau ngày bán →
 * 409 QR_EXPIRED; tiền sai → 422; huỷ đơn chờ → sổ xoá phiếu, tồn nhả, hộp thư pos.cancel; huỷ đơn đã thu → 409; xác nhận đơn đã huỷ →
 * 409; tạo mã mới trong ngày / sau ngày; ca: đơn chờ chặn chốt, tiền theo hình thức, đơn huỷ không tính; đối soát đêm báo đơn chờ +
 * xác nhận tay, đơn huỷ không phải "thiếu sổ"; shop ketoan → 409; người ngoài shop → chặn.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Qr')) {
    fwrite(STDERR, "Cần multisite có site $SITE và lớp TGS_POS_Local_Qr.\n");
    exit(2);
}
$A = 'TGS_POS_Local_Api';
$Q = 'TGS_POS_Local_Qr';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";

global $wpdb;
$staff = g5_user('g8q_staff2', [$SITE => 'tmd_pos_user']);
$other = g5_user('g8q_other3', [3 => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$pm = $wpdb->base_prefix . 'tgs_acc_md_payment_method';
$had_pm = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pm));
if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}` TO `{$pm}_g8bak`");
$make_pm = static function (array $codes) use ($wpdb, $pm) {
    $wpdb->query("DROP TABLE IF EXISTS `{$pm}`");
    $wpdb->query("CREATE TABLE `{$pm}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source_code VARCHAR(64) NOT NULL, name VARCHAR(191) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (id)) " . $wpdb->get_charset_collate());
    $names = ['TM' => 'Tiền mặt', 'CK' => 'Chuyển khoản', 'QR' => 'QR chuyển khoản', 'POS' => 'Thẻ', 'CONGNO' => 'Công nợ'];
    foreach ($codes as $i => $c) $wpdb->insert($pm, ['source_code' => $c, 'name' => $names[$c] ?? $c, 'sort_order' => $i]);
};
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
g5_mode($SITE, 'local');
wp_set_current_user($staff);
$T = $A::table('outbox');
$O = $A::table('local_orders');
$post = static function (array $d) { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'k-' . $d['id']]); };
$orow = static function ($id) use ($wpdb, $O) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$O} WHERE order_id = %s", $id), ARRAY_A); };
$box = static function ($id, $topic) use ($wpdb, $T) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE topic = %s AND ref_id = %s", $topic, $id), ARRAY_A); };
$ledgers = static function ($code) use ($wpdb) {
    return (array) $wpdb->get_results($wpdb->prepare("SELECT local_ledger_id, local_ledger_type, local_ledger_total_amount, is_deleted FROM {$wpdb->prefix}local_ledger
        WHERE local_ledger_code = %s OR local_ledger_title LIKE %s ORDER BY local_ledger_id", $code, '%' . $wpdb->esc_like($code) . '%'), ARRAY_A);
};
$receipts = static function ($code) use ($ledgers) { return array_values(array_filter($ledgers($code), static function ($l) { return (int) $l['local_ledger_type'] === 7 && (int) $l['is_deleted'] === 0; })); };
$stock = static function ($sku) use ($SITE) { foreach (TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE) as $s) return (float) $s['available']; return 0.0; };
$id = static function ($n) { return sprintf('a5e%05d-0000-4000-8000-000000000000', $n); };
$bank = null; // bộ lọc tgs_pos_local_qr_bank_paid: null = như thật (không có cổng TTCK → chưa thấy tiền)
add_filter('tgs_pos_local_qr_bank_paid', static function ($v) use (&$bank) { return $bank === null ? $v : $bank; });

try {
    /* ---------------- danh mục chưa có QR: như trước ---------------- */
    $make_pm(['TM']);
    [$st, $d] = $post(g5_draft(801, ['payment' => ['mode' => 'qr']]));
    check('danh mục chỉ TM → QR bị chặn 422 PAYMENT_METHOD_NOT_ALLOWED, không ghi', $st === 422 && ($d['code'] ?? '') === 'PAYMENT_METHOD_NOT_ALLOWED' && !$orow($id(801)), "$st " . wp_json_encode($d));
    $make_pm(['TM', 'CK', 'QR', 'POS', 'CONGNO']);

    /* ---------------- trả hết bằng QR ---------------- */
    $sp1 = $stock('G5T-SP1');
    [$st, $d] = $post(g5_draft(802, ['payment' => ['mode' => 'qr']]));
    $o = $d['data']['order'] ?? [];
    check('QR trả hết → 201, đơn chờ trả tiền, qr {amount = tổng, waiting, hạn 5 phút, phần QR}', $st === 201 && ($o['status'] ?? '') === 'awaiting_payment' && ($o['qr']['amount'] ?? 0) === 238000
        && ($o['qr']['status'] ?? '') === 'waiting' && ($o['qr']['parts'] ?? []) === [['methodCode' => 'QR', 'amount' => 238000]]
        && abs(strtotime($o['qr']['expiresAt']) - strtotime($o['createdAt']) - 300) <= 1 && ($o['payment']['mode'] ?? '') === 'qr', "$st " . wp_json_encode($d));
    $r802 = $orow($id(802));
    $code802 = (string) ($o['code'] ?? '');
    check('dòng đơn: status awaiting_payment, cash_in 0, payments rỗng', $r802 && $r802['status'] === 'awaiting_payment' && (int) $r802['cash_in'] === 0 && json_decode($r802['payments'], true) === [], $r802);
    check('sổ: phiếu bán + phiếu xuất có, chưa có phiếu thu QR (chỉ phiếu thu 0đ mặc định); tồn đã giữ', $receipts($code802) && (float) $receipts($code802)[0]['local_ledger_total_amount'] === 0.0
        && count(array_filter($ledgers($code802), static function ($l) { return (int) $l['local_ledger_type'] === 10; })) === 1 && abs($stock('G5T-SP1') - ($sp1 - 2)) < 0.001, $ledgers($code802));
    check('hộp thư: pos.order chờ gửi (thân payment.mode qr)', ($b = $box($id(802), 'pos.order')) && (json_decode($b['payload'], true)['draft']['payment']['mode'] ?? '') === 'qr');

    /* ---------------- chia tiền ---------------- */
    [$st, $d] = $post(g5_draft(803, ['payment' => ['mode' => 'split', 'parts' => [['method' => 'TM', 'amount' => 100000], ['method' => 'QR', 'amount' => 138000]]]]));
    $o3 = $d['data']['order'] ?? [];
    $r803 = $orow($id(803));
    check('chia TM 100.000 + QR 138.000 → chờ tiền, phần QR 138.000; cash_in 100.000; phiếu thu TM 100.000', $st === 201 && ($o3['status'] ?? '') === 'awaiting_payment' && ($o3['qr']['amount'] ?? 0) === 138000
        && (int) $r803['cash_in'] === 100000 && json_decode($r803['payments'], true) === ['TM' => 100000] && count($receipts($o3['code'])) === 1 && (float) $receipts($o3['code'])[0]['local_ledger_total_amount'] === 100000.0, "$st " . wp_json_encode($d));
    [$st, $d] = $post(g5_draft(804, ['payment' => ['mode' => 'split', 'parts' => [['method' => 'TM', 'amount' => 38000], ['method' => 'CK', 'amount' => 200000]]]]));
    $o4 = $d['data']['order'] ?? [];
    check('chia TM + CK → hoàn tất ngay (không QR), 2 phiếu thu, payments TM + CK', $st === 201 && ($o4['status'] ?? '') === 'completed' && !isset($o4['qr']) && count($receipts($o4['code'])) === 2
        && json_decode($orow($id(804))['payments'], true) === ['TM' => 38000, 'CK' => 200000], "$st " . wp_json_encode($d));
    [$st, $d] = $post(g5_draft(805, ['payment' => ['mode' => 'split', 'parts' => [['method' => 'TM', 'amount' => 100000], ['method' => 'QR', 'amount' => 137999]]]]));
    check('chia thiếu 1đ → 422 PAYMENT_MISMATCH', $st === 422 && ($d['code'] ?? '') === 'PAYMENT_MISMATCH', "$st");
    [$st, $d] = $post(g5_draft(806, ['payment' => ['mode' => 'split', 'parts' => [['method' => 'TM', 'amount' => 100000], ['method' => 'CONGNO', 'amount' => 138000]]]]));
    check('chia có công nợ (không phải hình thức thu) → 422 PAYMENT_METHOD_NOT_ALLOWED', $st === 422 && ($d['code'] ?? '') === 'PAYMENT_METHOD_NOT_ALLOWED', "$st");

    /* ---------------- xác nhận nguồn bank ---------------- */
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(802)}/qr/confirm", ['source' => 'bank', 'amount' => 238000]);
    check('bank khi cổng QR WP chưa thấy tiền → 409 QR_NOT_PAID, đơn vẫn chờ', $st === 409 && ($d['code'] ?? '') === 'QR_NOT_PAID' && $orow($id(802))['status'] === 'awaiting_payment', "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(802)}/qr/confirm", ['source' => 'bank', 'amount' => 230000]);
    check('tiền khác phần QR → 422 PAYMENT_MISMATCH', $st === 422 && ($d['code'] ?? '') === 'PAYMENT_MISMATCH', "$st");
    // Cổng QR thấy sao kê khớp (TGS_POS_Qr_Gateway::status → notify → bộ lọc tgs_pos_qr_notify_pre).
    $bank = true;
    wp_set_current_user(0); // việc canh / cổng chạy không có thu ngân
    $pre = apply_filters('tgs_pos_qr_notify_pre', null, ['orderId' => $id(802), 'paymentRef' => '77', 'amount' => 238000, 'paidAt' => gmdate('c'), 'bankTxn' => ['id' => 'T1']]);
    wp_set_current_user($staff);
    $r802 = $orow($id(802));
    $resp = json_decode($r802['response'], true)['order'];
    check('WP tự xác nhận khi cổng thấy tiền: notify_pre → done; đơn hoàn tất, qr paid / bank / paymentRef', ($pre['state'] ?? '') === 'done' && $r802['status'] === 'completed'
        && ($resp['qr']['status'] ?? '') === 'paid' && ($resp['qr']['source'] ?? '') === 'bank' && ($resp['qr']['paymentRef'] ?? '') === '77', [$pre, $resp['qr'] ?? null]);
    check('sau xác nhận: phiếu thu QR 238.000 (phiên bản sổ mới), payments QR', count($receipts($code802)) === 1 && (float) $receipts($code802)[0]['local_ledger_total_amount'] === 238000.0
        && json_decode($r802['payments'], true) === ['QR' => 238000], $ledgers($code802));
    $bq = $box($id(802), 'pos.qr');
    check('hộp thư pos.qr chờ gửi: {orderId, source bank, amount, paymentRef}', $bq && $bq['status'] === 'pending' && (json_decode($bq['payload'], true)['source'] ?? '') === 'bank' && (json_decode($bq['payload'], true)['amount'] ?? 0) === 238000, $bq);
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(802)}/qr/confirm", ['source' => 'bank', 'amount' => 238000, 'paymentRef' => '77']);
    check('máy gọi xác nhận sau khi WP đã xác nhận → 200 trả đơn, không thêm phiếu / dòng hộp thư', $st === 200 && ($d['data']['status'] ?? '') === 'completed' && count($receipts($code802)) === 1
        && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T} WHERE ref_id = %s AND topic = 'pos.qr'", $id(802))) === 1, "$st");
    check('notify_pre: đơn không phải của WP → để cổng chạy như cũ (null)', apply_filters('tgs_pos_qr_notify_pre', null, ['orderId' => 'khong-co-don-nay-000', 'amount' => 1]) === null);
    $bank = null;

    /* ---------------- xác nhận tay ---------------- */
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(803)}/qr/confirm", ['source' => 'manual', 'amount' => 138000, 'note' => 'Khách đưa màn hình']);
    $r803 = $orow($id(803));
    $q3 = json_decode($r803['response'], true)['order']['qr'];
    check('xác nhận tay trong ngày → 200, ghi người bấm / giờ / ghi chú, payments TM + QR, 2 phiếu thu', $st === 200 && $r803['status'] === 'completed' && ($q3['source'] ?? '') === 'manual'
        && ($q3['manual']['by'] ?? '') !== '' && ($q3['manual']['note'] ?? '') === 'Khách đưa màn hình' && json_decode($r803['payments'], true) === ['TM' => 100000, 'QR' => 138000]
        && count($receipts($o3['code'])) === 2, "$st " . wp_json_encode($d));

    // Đơn chờ của ngày hôm qua: xác nhận tay / tạo mã mới → QR_EXPIRED; ngân hàng báo có vẫn nhận.
    [$st, $d] = $post(g5_draft(807, ['payment' => ['mode' => 'qr']]));
    $wpdb->update($O, ['business_date' => gmdate('Y-m-d', strtotime(TGS_POS_Local_Api::today() . ' -1 day'))], ['order_id' => $id(807)]);
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(807)}/qr/confirm", ['source' => 'manual', 'amount' => 238000]);
    check('xác nhận tay sau ngày bán → 409 QR_EXPIRED', $st === 409 && ($d['code'] ?? '') === 'QR_EXPIRED', "$st " . wp_json_encode($d));
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(807)}/qr/renew", []);
    check('tạo mã mới sau ngày bán → 409 QR_EXPIRED', $st === 409 && ($d['code'] ?? '') === 'QR_EXPIRED', "$st");
    $rec = TGS_POS_Local_Reconcile::check(TGS_POS_Local_Api::today());
    check('đối soát: đơn QR còn chờ (qr_waiting) + xác nhận tay chưa đối chiếu sao kê (qr_manual)', in_array($id(807), array_column($rec['issues']['qr_waiting'] ?? [], 'orderId'), true)
        && in_array($id(803), array_column($rec['issues']['qr_manual'] ?? [], 'orderId'), true), $rec['issues'] ?? $rec);
    $bank = true;
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(807)}/qr/confirm", ['source' => 'bank', 'amount' => 238000]);
    check('ngân hàng báo có sau ngày bán → vẫn nhận (200)', $st === 200 && ($d['data']['status'] ?? '') === 'completed', "$st");
    $bank = null;

    /* ---------------- tạo mã mới + huỷ ---------------- */
    $sp1 = $stock('G5T-SP1');
    [$st, $d] = $post(g5_draft(808, ['payment' => ['mode' => 'qr']]));
    $o8 = $d['data']['order'] ?? [];
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(808)}/qr/renew", []);
    check('tạo mã mới trong ngày → hạn mới ≈ bây giờ + 5 phút', $st === 200 && abs(strtotime($d['data']['qr']['expiresAt'] ?? '') - time() - 300) <= 2, "$st " . wp_json_encode($d));
    $sum = TGS_POS_Local_Shift::summary(['shift_id' => $o8['shiftId'], 'opened_at' => gmdate('Y-m-d H:i:s'), 'cashier' => 'x', 'opening_cash' => 0]);
    check('ca: đơn QR còn chờ chặn chốt ca (blockers awaiting_payment)', in_array($o8['code'], array_column($sum['blockers'], 'ref'), true), $sum['blockers']);
    // Lượt hạn mức khuyến mại (G7) đã trừ cho đơn 808 — giả lập bằng dòng sổ hạn mức mã thử G8Q-KM.
    $PS = 'TGS_POS_Promo_Store';
    $PS::ensure_schema();
    $br = (string) TGS_POS_Local_Api::branch_code();
    $PU = $PS::table('uses'); $PD = $PS::table('used'); $PL = $PS::table('log');
    $wpdb->query("DELETE FROM {$PU} WHERE policy_key = 'G8Q-KM'");
    $wpdb->query("DELETE FROM {$PD} WHERE policy_key = 'G8Q-KM'");
    $wpdb->insert($PU, ['ref_id' => 'pos:' . $id(808), 'policy_key' => 'G8Q-KM', 'branch_code' => $br, 'source' => 'pos', 'gift' => 2, 'discount_qty' => 0, 'program_qty' => 0, 'created_at' => current_time('mysql')]);
    $wpdb->insert($PD, ['policy_key' => 'G8Q-KM', 'kind' => 'gift', 'branch_code' => $br, 'used' => 5, 'updated_at' => current_time('mysql')]);
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(808)}/cancel", ['reason' => 'Khách đổi ý']);
    check('huỷ đơn chờ → trả lượt hạn mức khuyến mại đã trừ (5 − 2 = 3), xoá dòng lượt của đơn', (float) $wpdb->get_var("SELECT used FROM {$PD} WHERE policy_key = 'G8Q-KM'") === 3.0
        && !(int) $wpdb->get_var("SELECT COUNT(*) FROM {$PU} WHERE policy_key = 'G8Q-KM'"));
    $wpdb->query("DELETE FROM {$PD} WHERE policy_key = 'G8Q-KM'");
    $wpdb->query("DELETE FROM {$PL} WHERE detail LIKE '%G8Q-KM%'");
    $live = array_filter($ledgers($o8['code']), static function ($l) { return (int) $l['is_deleted'] === 0; });
    check('huỷ đơn chờ → 200 cancelled; phiếu của đơn đã xoá; tồn nhả lại', $st === 200 && ($d['data']['status'] ?? '') === 'cancelled' && !$live && abs($stock('G5T-SP1') - $sp1) < 0.001, "$st " . wp_json_encode($live));
    $bc = $box($id(808), 'pos.cancel');
    check('hộp thư pos.cancel chờ gửi kèm lý do', $bc && (json_decode($bc['payload'], true)['reason'] ?? '') === 'Khách đổi ý', $bc);
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(808)}/qr/confirm", ['source' => 'manual', 'amount' => 238000]);
    check('xác nhận đơn đã huỷ → 409 ORDER_CANCELLED', $st === 409 && ($d['code'] ?? '') === 'ORDER_CANCELLED', "$st");
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(808)}/cancel", []);
    check('huỷ lại → 200 (trả đơn đã huỷ), không thêm dòng hộp thư', $st === 200 && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T} WHERE ref_id = %s AND topic = 'pos.cancel'", $id(808))) === 1, "$st");
    [$st, $d] = g5_rest('POST', "/pos/orders/{$id(804)}/cancel", []);
    check('huỷ đơn đã thu → 409 CANCEL_COMPLETED', $st === 409 && ($d['code'] ?? '') === 'CANCEL_COMPLETED', "$st");
    [$st] = g5_rest('POST', '/pos/orders/a5e09999-0000-4000-8000-000000000000/qr/confirm', ['source' => 'bank', 'amount' => 1]);
    check('đơn không có → 404', $st === 404, "$st");
    [$st] = g5_rest('POST', "/pos/orders/{$id(808)}/qr/confirm", ['source' => 'gio', 'amount' => 1]);
    check('nguồn lạ → 400', $st === 400, "$st");

    $rec = TGS_POS_Local_Reconcile::check(TGS_POS_Local_Api::today());
    check('đối soát: đơn đã huỷ không bị báo thiếu sổ', !in_array($id(808), array_column($rec['issues']['missing_ledger'] ?? [], 'orderId'), true), $rec['issues']['missing_ledger'] ?? []);
    $sum = TGS_POS_Local_Shift::summary(['shift_id' => $o8['shiftId'], 'opened_at' => gmdate('Y-m-d H:i:s'), 'cashier' => 'x', 'opening_cash' => 0]);
    $by = array_column($sum['byPayment'], 'amount', 'method');
    check('ca: tiền theo hình thức (TM / CK / QR), đơn huỷ không tính, tiền mặt dự kiến = phần TM', ($by['QR'] ?? 0) === 238000 * 2 + 138000 && ($by['CK'] ?? 0) === 200000
        && ($by['TM'] ?? 0) === 100000 + 38000 && $sum['expectedCash'] === 138000 && !in_array($o8['code'], array_column($sum['blockers'], 'ref'), true), $sum);

    /* ---------------- quyền / nguồn ---------------- */
    wp_set_current_user($other);
    [$st] = g5_rest('POST', "/pos/orders/{$id(802)}/qr/confirm", ['source' => 'manual', 'amount' => 238000]);
    check('người ngoài shop → bị chặn', $st >= 401 && $st <= 403, "$st");
    wp_set_current_user($staff);
    g5_mode($SITE, null);
    [$st] = g5_rest('POST', "/pos/orders/{$id(807)}/cancel", []);
    check('shop ketoan → 409 (đi kế toán như cũ)', $st === 409, "$st");
    check('notify_pre ở shop ketoan → để cổng chạy như cũ', apply_filters('tgs_pos_qr_notify_pre', null, ['orderId' => $id(807), 'amount' => 238000]) === null);
} finally {
    g5_cleanup_shop();
    $wpdb->query("DROP TABLE IF EXISTS `{$pm}`");
    if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}_g8bak` TO `{$pm}`");
    if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
    wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
    wp_clear_scheduled_hook(TGS_POS_Local_Qr::HOOK);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
}
g5_done();
