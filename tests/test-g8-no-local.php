<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-25 Võ Hoàng] G8 — kiểm ghi nợ ở shop nguồn `local` theo công tắc BH17 sellOnCredit đã kéo về (chốt anh Hoàng 25/12 ý 4) (đóng góp)
/**
 * Kiểm luật ghi nợ của TGS_POS_Local_Orders trên WordPress multisite TẠM (site 2). Dữ liệu thử G5T / a5e…, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g8-no-local.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT.
 *
 * Kiểm: chưa kéo cài đặt bao giờ → không nợ; công tắc tắt (TGS) → DEBT_NOT_ALLOWED; bật (Ớt Chuông): khách lẻ / thiếu tên → DEBT_NEED_CUSTOMER;
 * tiền mặt + nợ = phải trả → 201, order.debt, phiếu thu chỉ phần trả, hộp thư mang payment.debt; tiền đưa lệch / nợ quá → DEBT_MISMATCH;
 * chia tiền + nợ; nợ hết đơn; khách chọn theo mã ở sổ khách shop; ca: debtSales / debtOrderCount, tiền mặt dự kiến không gồm nợ.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Orders') || !method_exists('TGS_POS_Local_Orders', 'debtor_ready')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có G8 ghi nợ.\n");
    exit(2);
}
global $wpdb;
$staff = g5_user('g8n_staff2', [$SITE => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$pm = $wpdb->base_prefix . 'tgs_acc_md_payment_method';
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
$had_pm = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pm));
$had_sst = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sst));
if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}` TO `{$pm}_g8bak`");
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}` TO `{$sst}_g8bak`");
$wpdb->query("CREATE TABLE `{$pm}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source_code VARCHAR(64) NOT NULL, name VARCHAR(191) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (id)) " . $wpdb->get_charset_collate());
foreach (['TM' => 'Tiền mặt', 'CK' => 'Chuyển khoản'] as $c => $n) $wpdb->insert($pm, ['source_code' => $c, 'name' => $n]);
$credit = static function ($on) use ($wpdb, $sst) {
    $wpdb->query("DROP TABLE IF EXISTS `{$sst}`");
    if ($on === null) return; // chưa kéo bao giờ
    $wpdb->query("CREATE TABLE `{$sst}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1, content_hash CHAR(64) NOT NULL DEFAULT '', tenant_ref VARCHAR(64) NOT NULL DEFAULT '', scope_type VARCHAR(8) NOT NULL DEFAULT '',
        branch_code VARCHAR(32) NOT NULL DEFAULT '', setting_group VARCHAR(32) NOT NULL DEFAULT '', return_days INT NULL, return_cross_shop TINYINT(1) NULL, features TEXT NULL,
        sale_warehouse VARCHAR(32) NULL, gift_warehouse VARCHAR(32) NULL, gift_issue VARCHAR(255) NULL, payload LONGTEXT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0,
        deleted_at DATETIME NULL, created_at DATETIME NULL, updated_at DATETIME NULL, pulled_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY source_code (source, source_code)) " . $wpdb->get_charset_collate());
    $wpdb->insert($sst, ['source_code' => 'G8NT|pos', 'tenant_ref' => 'G8NT', 'scope_type' => 'tenant', 'setting_group' => 'pos', 'features' => wp_json_encode(['sellOnCredit' => (bool) $on]), 'payload' => '{}']);
};
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
g5_mode($SITE, 'local');
wp_set_current_user($staff);
$O = TGS_POS_Local_Api::table('local_orders');
$T = TGS_POS_Local_Api::table('outbox');
$id = static function ($n) { return sprintf('a5e%05d-0000-4000-8000-000000000000', $n); };
$post = static function ($n, array $payment, array $customer = ['phone' => '0912000999', 'name' => 'Khách nợ G8']) {
    return g5_rest('POST', '/pos/orders', g5_draft($n, ['payment' => $payment, 'customer' => $customer]), ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'k-' . $n]);
};
$orow = static function ($oid) use ($wpdb, $O) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$O} WHERE order_id = %s", $oid), ARRAY_A); };
$receipts = static function ($code) use ($wpdb) {
    return array_map('floatval', (array) $wpdb->get_col($wpdb->prepare("SELECT local_ledger_total_amount FROM {$wpdb->prefix}local_ledger WHERE local_ledger_type = 7 AND is_deleted = 0
        AND (local_ledger_code = %s OR local_ledger_title LIKE %s) ORDER BY local_ledger_id", $code, '%' . $wpdb->esc_like($code) . '%')));
};
$debt_cash = ['mode' => 'cash', 'cashGiven' => 138000, 'debt' => 100000];

try {
    /* ---------------- công tắc ---------------- */
    $credit(null);
    [$st, $d] = $post(901, $debt_cash);
    check('chưa kéo cài đặt BH17 bao giờ → không ghi nợ (422 DEBT_NOT_ALLOWED), không ghi đơn', $st === 422 && ($d['code'] ?? '') === 'DEBT_NOT_ALLOWED' && !$orow($id(901)), "$st " . wp_json_encode($d));
    $credit(false);
    [$st, $d] = $post(902, $debt_cash);
    check('công tắc sellOnCredit tắt (TGS: không nợ) → 422 DEBT_NOT_ALLOWED, câu báo nói BH17', $st === 422 && ($d['code'] ?? '') === 'DEBT_NOT_ALLOWED' && strpos((string) ($d['message'] ?? ''), 'BH17') !== false, "$st " . wp_json_encode($d));
    [$st] = $post(903, ['mode' => 'cash', 'cashGiven' => 238000], ['retail' => true]);
    check('công tắc tắt: trả đủ vẫn bán bình thường', $st === 201, "$st");

    $credit(true);
    [$st, $d] = $post(904, $debt_cash, ['retail' => true]);
    check('bật: khách lẻ → 422 DEBT_NEED_CUSTOMER', $st === 422 && ($d['code'] ?? '') === 'DEBT_NEED_CUSTOMER', "$st " . wp_json_encode($d));
    [$st, $d] = $post(905, $debt_cash, ['phone' => '0912000999', 'name' => '  ']);
    check('bật: có SĐT mà không tên (sổ khách chưa có) → 422 DEBT_NEED_CUSTOMER', $st === 422 && ($d['code'] ?? '') === 'DEBT_NEED_CUSTOMER', "$st");
    [$st, $d] = $post(906, ['mode' => 'cash', 'cashGiven' => 140000, 'debt' => 100000]);
    check('tiền đưa + nợ ≠ phải trả (không thối khi nợ) → 422 DEBT_MISMATCH', $st === 422 && ($d['code'] ?? '') === 'DEBT_MISMATCH', "$st " . wp_json_encode($d));
    [$st, $d] = $post(907, ['mode' => 'cash', 'cashGiven' => 0, 'debt' => 300000]);
    check('nợ lớn hơn số phải trả → 422 DEBT_MISMATCH', $st === 422 && ($d['code'] ?? '') === 'DEBT_MISMATCH', "$st");

    /* ---------------- ghi nợ được ---------------- */
    [$st, $d] = $post(908, $debt_cash);
    $o = $d['data']['order'] ?? [];
    $r = $orow($id(908));
    check('tiền mặt 138.000 + nợ 100.000 → 201 hoàn tất, order.debt.amount 100.000, payment.debt, khách theo SĐT', $st === 201 && ($o['status'] ?? '') === 'completed' && ($o['debt']['amount'] ?? 0) === 100000
        && ($o['payment']['debt'] ?? 0) === 100000 && ($o['payment']['change'] ?? -1) === 0 && ($o['customer']['phone'] ?? '') === '0912000999', "$st " . wp_json_encode($d));
    check('dòng đơn: cash_in 138.000, payments TM 138.000; phiếu thu chỉ phần trả', $r && (int) $r['cash_in'] === 138000 && json_decode($r['payments'], true) === ['TM' => 138000]
        && $receipts((string) $o['code']) === [138000.0], [$r['payments'] ?? null, $receipts((string) ($o['code'] ?? ''))]);
    $b = $wpdb->get_row($wpdb->prepare("SELECT payload FROM {$T} WHERE topic = 'pos.order' AND ref_id = %s", $id(908)), ARRAY_A);
    check('hộp thư pos.order mang payment.debt + khách cho kế toán ghi công nợ', $b && (json_decode($b['payload'], true)['draft']['payment']['debt'] ?? 0) === 100000
        && (json_decode($b['payload'], true)['draft']['customer']['phone'] ?? '') === '0912000999');
    [$st, $d] = $post(909, ['mode' => 'split', 'parts' => [['method' => 'TM', 'amount' => 100000], ['method' => 'CK', 'amount' => 38000]], 'debt' => 100000]);
    check('chia tiền TM + CK + nợ → 201, payments TM + CK, debt 100.000', $st === 201 && ($d['data']['order']['debt']['amount'] ?? 0) === 100000
        && json_decode($orow($id(909))['payments'], true) === ['TM' => 100000, 'CK' => 38000], "$st " . wp_json_encode($d));
    [$st, $d] = $post(910, ['mode' => 'split', 'parts' => [['method' => 'TM', 'amount' => 100000]], 'debt' => 100000]);
    check('chia tiền + nợ thiếu → 422 PAYMENT_MISMATCH', $st === 422 && ($d['code'] ?? '') === 'PAYMENT_MISMATCH', "$st");
    TGS_POS_Ledger_Mirror::save_person(['local_ledger_person_phone' => '0912000999', 'local_ledger_person_code' => 'KHG8NO', 'local_ledger_person_name' => 'Khách nợ trong sổ']);
    [$st, $d] = $post(911, ['mode' => 'cash', 'cashGiven' => 0, 'debt' => 238000], ['partnerId' => 'KHG8NO']);
    check('khách chọn theo mã ở sổ khách shop (đủ tên + SĐT) + nợ hết đơn → 201, cash_in 0, không phiếu thu tiền', $st === 201 && ($d['data']['order']['debt']['amount'] ?? 0) === 238000
        && (int) $orow($id(911))['cash_in'] === 0 && array_sum($receipts((string) $d['data']['order']['code'])) === 0.0, "$st " . wp_json_encode($d));
    [$st, $d] = $post(912, $debt_cash, ['phone' => '0912000999']);
    check('có SĐT, tên lấy từ sổ khách shop → ghi nợ được', $st === 201, "$st " . wp_json_encode($d));

    /* ---------------- ca ---------------- */
    $sid = (string) ($o['shiftId'] ?? '');
    $sum = TGS_POS_Local_Shift::summary(['shift_id' => $sid, 'opened_at' => gmdate('Y-m-d H:i:s'), 'cashier' => 'x', 'opening_cash' => 0]);
    check('ca: debtSales = 100.000 × 3 + 238.000, debtOrderCount 4, tiền mặt dự kiến không gồm nợ', $sum['debtSales'] === 538000 && $sum['debtOrderCount'] === 4
        && $sum['expectedCash'] === 238000 + 138000 + 100000 + 0 + 138000, $sum);
    check('TGS_POS_Order_Rules::debtor_ready: tên trắng / không SĐT → false', !TGS_POS_Order_Rules::debtor_ready(' ', '0912000999') && !TGS_POS_Order_Rules::debtor_ready('A', '') && TGS_POS_Order_Rules::debtor_ready('A', '0912000999'));
} finally {
    g5_cleanup_shop();
    $wpdb->query("DROP TABLE IF EXISTS `{$pm}`");
    $wpdb->query("DROP TABLE IF EXISTS `{$sst}`");
    if ($had_pm) $wpdb->query("RENAME TABLE `{$pm}_g8bak` TO `{$pm}`");
    if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}_g8bak` TO `{$sst}`");
    if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
    wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
}
g5_done();
