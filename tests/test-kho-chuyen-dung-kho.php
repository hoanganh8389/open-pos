<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-26 Võ Hoàng] Nhiều kho — ghi / đọc đúng kho khi nhập và chuyển kho ở shop nguồn local (chốt anh Hoàng 26/12/2026) (đóng góp)
/**
 * Kiểm TGS_POS_Doc_Lap_Rest::transfer_net + stock_rows (chuyển kho mạng TGS_Global_Transfer theo phân kho của từng đầu) và móc
 * `tgs_pos_local_pull_stock_docs` (mời cầu nối kéo chuyển kho nội bộ chi nhánh khi máy bán đọc tồn) trên WordPress multisite TẠM (site 2,
 * site 3 = chi nhánh khác). Dữ liệu thử G5T / a5e… + phiếu chuyển mã G5T-*, dọn ở cuối; bảng cài đặt G4b + bảng phân kho đổi tên tạm rồi trả.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-kho-chuyen-dung-kho.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT (tsm tắt: không có chuyển kho mạng, tồn chỉ từ sổ).
 *
 * Shop 4 kho: KBX (bán), KKMX (quà), KTLX (lỗi), KPHU (phụ). Sổ: nhập G5T-SP1 30 không ghi kho (g5_seed_shop) + phiếu nhập mua 20 ghi KBX.
 * Chuyển kho mạng: site 3 → shop vào KKMX 4, vào kho trống 3, vào KPHU 7; shop KBX → site 3 2; shop KKMX → site 3 1.
 *   - trước PR: tồn bán = 50 + (4 + 3 + 7 − 2 − 1) = 61 (hàng vào KKM / kho phụ thành tồn bán), quà = sổ KKM (không cộng chuyển kho) = 0;
 *   - sau: bán = 50 + 3 − 2 = 51, quà = 4 − 1 = 3; KPHU không bán; shop một kho / ketoan: cộng cả shop như cũ (61).
 *   - điều chỉnh (loại 21) KKMX +2, KBX −1 → quà 5, bán 50; bán quà 5 được (KKM), quà 6 → 409; bán 51 → 409 (kho phụ không bán).
 *   - GET /pos/stock ở shop local (nhiều kho và — từ 26/12 — một kho) bắn móc mời kéo (blog, người dùng) một lần; ketoan / không mã hàng → không bắn.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Orders') || !method_exists('TGS_POS_Doc_Lap_Rest', 'transfer_net')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có tồn chuyển kho theo kho.\n");
    exit(2);
}
global $wpdb;
$GT = class_exists('TGS_Global_Transfer') && TGS_Global_Transfer::ready() && method_exists('TGS_Global_Transfer', 'movements_sql');
echo 'tsm chuyển kho mạng: ' . ($GT ? 'có' : 'không (tsm tắt)') . ' · cầu nối: ' . (class_exists('TGS_Acc_Kho_Chuyen_Local') ? 'bật' : 'tắt') . "\n";
$staff = g5_user('khochuyen_staff2', [$SITE => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
$zt = $wpdb->prefix . 'local_warehouse_zone';
$had_sst = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sst));
$had_zt = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $zt));
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}` TO `{$sst}_kcbak`");
if ($had_zt) $wpdb->query("RENAME TABLE `{$zt}` TO `{$zt}_kcbak`");
$wpdb->query("CREATE TABLE `{$sst}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1, content_hash CHAR(64) NOT NULL DEFAULT '', tenant_ref VARCHAR(64) NOT NULL DEFAULT '', scope_type VARCHAR(8) NOT NULL DEFAULT '',
    branch_code VARCHAR(32) NOT NULL DEFAULT '', setting_group VARCHAR(32) NOT NULL DEFAULT '', return_days INT NULL, return_cross_shop TINYINT(1) NULL, features TEXT NULL,
    sale_warehouse VARCHAR(32) NULL, gift_warehouse VARCHAR(32) NULL, gift_issue VARCHAR(255) NULL, payload LONGTEXT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL, created_at DATETIME NULL, updated_at DATETIME NULL, pulled_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY source_code (source, source_code)) " . $wpdb->get_charset_collate());
$wpdb->query("CREATE TABLE `{$zt}` (id BIGINT NOT NULL AUTO_INCREMENT, zone_code VARCHAR(50) NOT NULL, zone_name VARCHAR(255) NULL, sort_order INT DEFAULT 0,
    is_deleted TINYINT DEFAULT 0, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL, user_id BIGINT NULL, PRIMARY KEY (id), UNIQUE KEY uq_zone_code (zone_code)) " . $wpdb->get_charset_collate());
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
$BR = TGS_POS_Local_Api::branch_code();
$now = current_time('mysql');

/** Phiếu sổ thử (mã G5T-…, dọn bằng g5_cleanup_shop): [[mã hàng, loại dòng, SL, kho]…]. */
$ledger = static function ($code, $type, array $rows) use ($wpdb, $now) {
    $wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => $code, 'local_ledger_type' => $type, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $lid = (int) $wpdb->insert_id;
    foreach ($rows as [$sku, $it, $qty, $zone]) {
        $wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => $lid, 'local_product_sku' => $sku, 'local_ledger_item_type' => $it, 'quantity' => $qty,
            'local_ledger_item_warehouse_zone' => $zone, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
    return $lid;
};
// Phiếu nhập mua vào đúng kho bán (màn Tạo phiếu nhập kho của tsm ghi phân kho đã chọn vào dòng).
$ledger('G5T-NKBX', 1, [['G5T-SP1', 1, 20, 'KBX']]);

$gts = [];
$transfer = static function ($code, $from, $fz, $to, $tz, $qty) use ($wpdb, $now, &$gts) {
    $wpdb->insert(TGS_Global_Transfer::table(), ['transfer_code' => $code, 'transfer_type' => 1, 'doc_date' => substr($now, 0, 10), 'from_blog_id' => $from, 'from_zone' => $fz,
        'to_blog_id' => $to, 'to_zone' => $tz, 'export_status' => 1, 'export_approved_at' => $now, 'import_status' => 1, 'import_approved_at' => $now,
        'total_qty' => $qty, 'created_at' => $now, 'updated_at' => $now, 'is_deleted' => 0]);
    $id = (int) $wpdb->insert_id;
    $gts[] = $id;
    $wpdb->insert(TGS_Global_Transfer::item_table(), ['transfer_id' => $id, 'line_no' => 1, 'sku' => 'G5T-SP1', 'product_name' => 'Sữa thử', 'unit_name' => 'Hộp', 'quantity' => $qty,
        'unit_qty' => $qty, 'created_at' => $now, 'updated_at' => $now, 'is_deleted' => 0]);
    return $id;
};
if ($GT) {
    $transfer('G5T-GT1', $OTHER, 'X1', $SITE, 'KKMX', 4);
    $transfer('G5T-GT2', $OTHER, 'X1', $SITE, '', 3);
    $transfer('G5T-GT3', $OTHER, 'X1', $SITE, 'KPHU', 7);
    $transfer('G5T-GT4', $SITE, 'KBX', $OTHER, 'X1', 2);
    $transfer('G5T-GT5', $SITE, 'KKMX', $OTHER, 'X1', 1);
}
$net_all = $GT ? 11.0 : 0.0;   // 4 + 3 + 7 − 2 − 1
$net_sale = $GT ? 1.0 : 0.0;   // 3 − 2
$net_gift = $GT ? 3.0 : 0.0;   // 4 − 1

$settings = static function ($sale, $gift, $bad) use ($wpdb, $sst, $BR) {
    $wpdb->query("DELETE FROM `{$sst}`");
    $values = ['returnDays' => 3] + ($bad !== null ? ['returnBadWarehouses' => [$BR . '=' . $bad]] : []);
    $wpdb->insert($sst, ['source_code' => 'KCT|pos', 'tenant_ref' => 'KCT', 'scope_type' => 'tenant', 'setting_group' => 'pos', 'return_days' => 3, 'return_cross_shop' => 1,
        'features' => wp_json_encode(['manualPromoAll' => true]), 'payload' => wp_json_encode(['values' => $values])]);
    if ($sale !== null) {
        $wpdb->insert($sst, ['source_code' => 'KCT|gift:' . $BR, 'tenant_ref' => 'KCT', 'scope_type' => 'branch', 'branch_code' => $BR, 'setting_group' => 'gift_warehouse',
            'sale_warehouse' => $sale, 'gift_warehouse' => $gift]);
    }
};
$zones = static function (array $codes) use ($wpdb, $zt) {
    $wpdb->query("DELETE FROM `{$zt}`");
    foreach ($codes as $c) $wpdb->insert($zt, ['zone_code' => $c, 'zone_name' => 'Kho ' . $c, 'is_deleted' => 0]);
};
$stock = static function ($sku, $scope = 'sale') use ($SITE) { foreach (TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE, $scope) as $s) return (float) $s['available']; return null; };
$fired = [];
$listen = static function ($blog, $user) use (&$fired) { $fired[] = [(int) $blog, (int) $user]; };
add_action('tgs_pos_local_pull_stock_docs', $listen, 5, 2);
$sell = static function ($n, array $lines, $total) {
    $d = g5_draft($n, ['lines' => $lines, 'clientTotal' => $total, 'payment' => ['mode' => 'cash', 'cashGiven' => $total]]);
    return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'kc-' . $n]);
};
$sale_line = static function ($qty) { return ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 108000]; };
$gift_line = static function ($qty) { return ['lineId' => 'q1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 0,
    'isGift' => true, 'giftKey' => 'tay:1', 'manualReason' => 'quà khách quen']; };

try {
    /* ---------------- hàm thuần ---------------- */
    check('transfer_net: không mã → rỗng', TGS_POS_Doc_Lap_Rest::transfer_net($SITE, [], ['sale' => 'KBX', 'gift' => 'KKMX', 'bad' => null]) === []);
    if ($GT) {
        check('transfer_net $wh null = TGS_Global_Transfer::net cả shop (như cũ)', TGS_POS_Doc_Lap_Rest::transfer_net($SITE, ['G5T-SP1'], null) == TGS_Global_Transfer::net($SITE, ['G5T-SP1'])
            && (float) (TGS_Global_Transfer::net($SITE, ['G5T-SP1'])['G5T-SP1'] ?? 0) === $net_all);
        $wh = ['sale' => 'KBX', 'gift' => 'KKMX', 'bad' => 'KTLX'];
        check('transfer_net sale: kho trống + kho bán = 3 − 2 = 1', (float) (TGS_POS_Doc_Lap_Rest::transfer_net($SITE, ['G5T-SP1'], $wh, 'sale')['G5T-SP1'] ?? 0) === 1.0);
        check('transfer_net gift: chỉ KKMX = 4 − 1 = 3', (float) (TGS_POS_Doc_Lap_Rest::transfer_net($SITE, ['G5T-SP1'], $wh, 'gift')['G5T-SP1'] ?? 0) === 3.0);
        check('transfer_net gift khi chưa có kho quà → như kho bán', TGS_POS_Doc_Lap_Rest::transfer_net($SITE, ['G5T-SP1'], ['sale' => 'KBX', 'gift' => null, 'bad' => null], 'gift')
            == TGS_POS_Doc_Lap_Rest::transfer_net($SITE, ['G5T-SP1'], ['sale' => 'KBX', 'gift' => null, 'bad' => null], 'sale'));
    }

    /* ---------------- shop ketoan: như cũ ---------------- */
    g5_mode($SITE, 'ketoan');
    $settings('KBX', 'KKMX', 'KTLX');
    $zones(['KBX', 'KKMX', 'KTLX', 'KPHU']);
    $exp = 50 + $net_all;
    check("ketoan: tồn SP1 cộng cả shop như cũ = $exp (quà = bán)", $stock('G5T-SP1') === $exp && $stock('G5T-SP1', 'gift') === $exp, [$stock('G5T-SP1'), $stock('G5T-SP1', 'gift')]);
    wp_set_current_user($staff);
    $fired = [];
    [$st] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1']);
    check('ketoan: đọc tồn KHÔNG mời kéo chuyển kho', $st === 200 && $fired === [], $fired);

    /* ---------------- shop local một kho: như cũ ---------------- */
    g5_mode($SITE, 'local');
    $settings('KBX', null, null);
    $zones(['KBX']);
    check("local một kho: tồn SP1 = $exp, quà = $exp (như cũ)", $stock('G5T-SP1') === $exp && $stock('G5T-SP1', 'gift') === $exp, [$stock('G5T-SP1'), $stock('G5T-SP1', 'gift')]);
    $fired = [];
    [$st, $d] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1', 'scope' => 'gift']);
    check('local một kho: đọc tồn mời kéo chuyển kho đúng một lần (shop, thu ngân) — phiếu giữa hai chi nhánh đổi tổng tồn (26/12); số như cũ', $st === 200
        && $fired === [[$SITE, $staff]] && ($d['data'][0]['available'] ?? null) == $exp, [$fired, $d]);
    $fired = [];
    [$st] = g5_rest('GET', '/pos/stock', ['skus' => '']);
    check('local một kho: đọc tồn không mã hàng → không mời kéo', $st === 200 && $fired === [], $fired);

    /* ---------------- shop local nhiều kho ---------------- */
    $settings('KBX', 'KKMX', 'KTLX');
    $zones(['KBX', 'KKMX', 'KTLX', 'KPHU']);
    $s = 50 + $net_sale;
    $g = $net_gift;
    check("nhiều kho: tồn bán SP1 = sổ 50 (30 không kho + 20 nhập KBX) + chuyển kho vào kho trống / KBX ($net_sale) = $s — hàng vào KKM / KPHU không thành tồn bán", $stock('G5T-SP1') === (float) $s, $stock('G5T-SP1'));
    check("nhiều kho: tồn quà SP1 = chuyển vào KKMX − chuyển ra từ KKMX = $g", $stock('G5T-SP1', 'gift') === (float) $g, $stock('G5T-SP1', 'gift'));
    $fired = [];
    [$st, $d, $h] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1', 'scope' => 'gift']);
    check('nhiều kho: GET /pos/stock scope=gift → tồn KKM, không cờ stock-gift=sale; mời kéo đúng một lần (shop, thu ngân)', $st === 200 && ($d['data'][0]['available'] ?? null) == $g
        && strpos((string) ($h['X-TGS-POS-Fallback'] ?? ''), 'stock-gift') === false && $fired === [[$SITE, $staff]], [$st, $d, $h, $fired]);
    $fired = [];
    [$st] = g5_rest('GET', '/pos/stock', ['skus' => '']);
    check('nhiều kho: đọc tồn không mã → không mời kéo', $st === 200 && $fired === [], $fired);

    // Điều chỉnh tồn (loại 21) ghi đúng kho.
    $ledger('G5T-DC1', 21, [['G5T-SP1', 21, 2, 'KKMX'], ['G5T-SP1', 21, -1, 'KBX']]);
    $s -= 1;
    $g += 2;
    check("điều chỉnh: KKMX +2 → quà $g; KBX −1 → bán $s", $stock('G5T-SP1') === (float) $s && $stock('G5T-SP1', 'gift') === (float) $g, [$stock('G5T-SP1'), $stock('G5T-SP1', 'gift')]);

    [$st, $d] = $sell(7301, [$sale_line(1), $gift_line($g + 1)], 108000);
    check('bán 1 + quà vượt tồn KKM → 409 POS_STOCK_SHORT have = tồn KKM', $st === 409 && ($d['error']['details']['items'][0]['have'] ?? null) == $g, "$st " . wp_json_encode($d));
    $gsold = $g;
    [$st, $d] = $sell(7302, [$sale_line(1), $gift_line($g)], 108000);
    check("bán 1 + quà $g (đủ tồn KKM) → 201", $st === 201, "$st " . wp_json_encode($d));
    $s -= 1;
    check("sau đơn: bán $s, quà 0", $stock('G5T-SP1') === (float) $s && $stock('G5T-SP1', 'gift') === 0.0, [$stock('G5T-SP1'), $stock('G5T-SP1', 'gift')]);
    [$st, $d] = $sell(7303, [$sale_line($s + 1)], ($s + 1) * 108000);
    check("bán " . ($s + 1) . ' (kho bán còn ' . $s . ', kho phụ KPHU / KTL có hàng) → 409 have = ' . $s, $st === 409 && ($d['error']['details']['items'][0]['have'] ?? null) == $s, "$st " . wp_json_encode($d));

    /* ---------------- quay về ketoan: cộng cả shop ---------------- */
    g5_mode($SITE, 'ketoan');
    check('quay về ketoan: cộng cả shop như cũ = 50 + chuyển kho mạng + điều chỉnh 1 − đơn (1 + quà)', $stock('G5T-SP1') === 50 + $net_all + 1 - 1 - (float) $gsold, $stock('G5T-SP1'));
} finally {
    remove_action('tgs_pos_local_pull_stock_docs', $listen, 5);
    if ($gts) {
        $in = implode(',', array_map('intval', $gts));
        $wpdb->query('DELETE FROM ' . TGS_Global_Transfer::item_table() . " WHERE transfer_id IN ({$in})");
        $wpdb->query('DELETE FROM ' . TGS_Global_Transfer::table() . " WHERE transfer_id IN ({$in})");
    }
    g5_cleanup_shop();
    $wpdb->query("DROP TABLE IF EXISTS `{$sst}`");
    $wpdb->query("DROP TABLE IF EXISTS `{$zt}`");
    if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}_kcbak` TO `{$sst}`");
    if ($had_zt) $wpdb->query("RENAME TABLE `{$zt}_kcbak` TO `{$zt}`");
    if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
    wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    wpmu_delete_user($staff);
}
check('dọn: không còn phiếu chuyển thử', !$GT || !(int) $wpdb->get_var('SELECT COUNT(*) FROM ' . TGS_Global_Transfer::table() . " WHERE transfer_code LIKE 'G5T-%'"));
g5_done();
