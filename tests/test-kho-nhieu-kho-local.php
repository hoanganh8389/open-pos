<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-26 Võ Hoàng] Nhiều kho ở shop nguồn local (chốt anh Hoàng 26/12/2026): tồn bán chỉ kho bán, quà chỉ kho KKM, kho lỗi KTL không bán (đóng góp)
/**
 * Kiểm TGS_POS_Doc_Lap_Rest::warehouse_scope / stock_rows (scope sale | gift) + so tồn theo (kho, mã) khi ghi đơn gốc WP
 * (TGS_POS_Local_Orders) trên WordPress multisite TẠM (site 2). Dữ liệu thử G5T / a5e…, dọn ở cuối; bảng cài đặt G4b + bảng phân kho của
 * shop đổi tên tạm rồi trả lại.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-kho-nhieu-kho-local.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 → cầu nối / tsm TẮT.
 *
 * Shop thử có 4 kho: KBX (kho bán), KKMX (kho quà), KTLX (kho hàng lỗi), KPHU (kho phụ). Tồn SP1: 30 không ghi kho + 3 KBX + 7 KKMX + 4 KTLX;
 * SP2: 5 không ghi kho + 1 KKMX + 2 KPHU.
 *   - shop nguồn ketoan: cộng cả shop như cũ (SP1 44), quà = bán (cờ stock-gift=sale) — không đổi hành vi;
 *   - shop local một kho (không kho quà, không kho lỗi, bảng phân kho chỉ có kho bán / bảng mẫu cũ chưa chép) và chưa biết kho bán: như cũ;
 *   - shop local nhiều kho: bán SP1 33 (KTL, KKM, kho phụ không bán), quà SP1 7 (chỉ KKM, không cờ dự phòng);
 *   - ghi đơn: dòng quà so tồn KKM, dòng bán so tồn kho bán (trước đây cộng gộp → lọt), dòng ghi sổ đúng kho đã so (mã máy gửi sai → sửa);
 *   - hoàn hàng lỗi → dòng KTLX, tồn bán KHÔNG tăng; hoàn hàng tốt → tồn bán tăng;
 *   - quay về: chuyển shop về ketoan → cộng cả shop như cũ, sổ không xoá;
 *   - đơn kế toán chép về (pos.order.recorded, shop ketoan): dòng bán không mang kho ghi kho bán đã kéo, dòng quà giữ KKM; chưa kéo kho bán → như cũ.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Orders') || !method_exists('TGS_POS_Doc_Lap_Rest', 'warehouse_scope')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có tồn nhiều kho.\n");
    exit(2);
}
global $wpdb;
$staff = g5_user('kho_staff2', [$SITE => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
$zt = $wpdb->prefix . 'local_warehouse_zone';
$had_sst = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sst));
$had_zt = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $zt));
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}` TO `{$sst}_khobak`");
if ($had_zt) $wpdb->query("RENAME TABLE `{$zt}` TO `{$zt}_khobak`");
$wpdb->query("CREATE TABLE `{$sst}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1, content_hash CHAR(64) NOT NULL DEFAULT '', tenant_ref VARCHAR(64) NOT NULL DEFAULT '', scope_type VARCHAR(8) NOT NULL DEFAULT '',
    branch_code VARCHAR(32) NOT NULL DEFAULT '', setting_group VARCHAR(32) NOT NULL DEFAULT '', return_days INT NULL, return_cross_shop TINYINT(1) NULL, features TEXT NULL,
    sale_warehouse VARCHAR(32) NULL, gift_warehouse VARCHAR(32) NULL, gift_issue VARCHAR(255) NULL, bad_warehouse VARCHAR(32) NULL, bad_issue VARCHAR(255) NULL, payload LONGTEXT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0,
    deleted_at DATETIME NULL, created_at DATETIME NULL, updated_at DATETIME NULL, pulled_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY source_code (source, source_code)) " . $wpdb->get_charset_collate());
$wpdb->query("CREATE TABLE `{$zt}` (id BIGINT NOT NULL AUTO_INCREMENT, zone_code VARCHAR(50) NOT NULL, zone_name VARCHAR(255) NULL, sort_order INT DEFAULT 0,
    is_deleted TINYINT DEFAULT 0, created_at DATETIME NULL, updated_at DATETIME NULL, deleted_at DATETIME NULL, user_id BIGINT NULL, PRIMARY KEY (id), UNIQUE KEY uq_zone_code (zone_code)) " . $wpdb->get_charset_collate());
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
$BR = TGS_POS_Local_Api::branch_code();
$now = current_time('mysql');
$wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => 'G5T-N2', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
$n2 = (int) $wpdb->insert_id;
foreach ([['G5T-SP1', 3, 'KBX'], ['G5T-SP1', 7, 'KKMX'], ['G5T-SP1', 4, 'KTLX'], ['G5T-SP2', 1, 'KKMX'], ['G5T-SP2', 2, 'KPHU']] as [$sku, $qty, $zone]) {
    $wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => $n2, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty,
        'local_ledger_item_warehouse_zone' => $zone, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
}

/**
 * Cài đặt đã kéo: dòng tenant + dòng kho của chi nhánh (kho bán / kho quà / kho lỗi KTL như cầu nối #62 ghi: cột bad_warehouse + payload.badWarehouse).
 * $bad === false → kế toán chưa trả trường kho lỗi (payload không có badWarehouse). $bad_issue: lý do kế toán báo khai sai.
 */
$settings = static function ($sale, $gift, $bad, $bad_issue = null) use ($wpdb, $sst, $BR) {
    $wpdb->query("DELETE FROM `{$sst}`");
    $wpdb->insert($sst, ['source_code' => 'KHOT|pos', 'tenant_ref' => 'KHOT', 'scope_type' => 'tenant', 'setting_group' => 'pos', 'return_days' => 3, 'return_cross_shop' => 1,
        'features' => wp_json_encode(['manualPromoAll' => true]), 'payload' => wp_json_encode(['values' => ['returnDays' => 3]])]);
    if ($sale !== null) {
        $payload = ['branch' => $BR, 'saleWarehouse' => $sale, 'giftWarehouse' => $gift, 'issue' => null] + ($bad !== false ? ['badWarehouse' => $bad, 'badIssue' => $bad_issue] : []);
        $wpdb->insert($sst, ['source_code' => 'KHOT|gift:' . $BR, 'tenant_ref' => 'KHOT', 'scope_type' => 'branch', 'branch_code' => $BR, 'setting_group' => 'gift_warehouse',
            'sale_warehouse' => $sale, 'gift_warehouse' => $gift, 'bad_warehouse' => $bad === false ? null : $bad, 'bad_issue' => $bad_issue, 'payload' => wp_json_encode($payload)]);
    }
};
$zones = static function (array $codes) use ($wpdb, $zt) {
    $wpdb->query("DELETE FROM `{$zt}`");
    foreach ($codes as $c) $wpdb->insert($zt, ['zone_code' => $c, 'zone_name' => 'Kho ' . $c, 'is_deleted' => 0]);
};
$stock = static function ($sku, $scope = 'sale') use ($SITE) { foreach (TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE, $scope) as $s) return (float) $s['available']; return null; };
$zone_sum = static function ($sku, $zone) use ($wpdb) {
    return (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(CASE WHEN li.local_ledger_item_type IN (1, 3, 21) THEN li.quantity WHEN li.local_ledger_item_type = 2 THEN -li.quantity ELSE 0 END), 0)
        FROM {$wpdb->prefix}local_ledger_item li JOIN {$wpdb->prefix}local_ledger l ON l.local_ledger_id = li.local_ledger_id
        WHERE l.local_ledger_approver_status = 1 AND li.is_deleted = 0 AND l.is_deleted = 0 AND li.local_product_sku = %s AND li.local_ledger_item_warehouse_zone = %s", $sku, $zone));
};
$id = static function ($n) { return sprintf('a5e%05d-0000-4000-8000-000000000000', $n); };
$sell = static function ($n, array $lines, $total) {
    $d = g5_draft($n, ['lines' => $lines, 'clientTotal' => $total, 'payment' => ['mode' => 'cash', 'cashGiven' => $total]]);
    return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'k-' . $n]);
};
$sale_line = static function ($qty, array $over = []) { return array_merge(['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 108000], $over); };
$gift_line = static function ($qty, array $over = []) { return array_merge(['lineId' => 'q1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 0,
    'isGift' => true, 'giftKey' => 'tay:1', 'manualReason' => 'quà khách quen'], $over); };
$items_of = static function ($order_id) use ($wpdb) {
    $sale = (int) $wpdb->get_var($wpdb->prepare('SELECT ledger_sale_id FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $order_id));
    $exp = $sale ? (array) $wpdb->get_col($wpdb->prepare("SELECT local_ledger_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_parent_id = %d AND local_ledger_type = 2", $sale)) : [];
    if (!$exp) return [];
    return (array) $wpdb->get_results("SELECT local_ledger_item_gift_type AS g, local_ledger_item_warehouse_zone AS zone, quantity FROM {$wpdb->prefix}local_ledger_item
        WHERE local_ledger_id IN (" . implode(',', array_map('intval', $exp)) . ') ORDER BY local_ledger_item_gift_type', ARRAY_A);
};

try {
    /* ---------------- hàm thuần: shop một kho không đổi gì ---------------- */
    $L = [$sale_line(2, ['warehouseCode' => 'KTLX']), $gift_line(1)];
    check('place_lines: $wh null → dòng giữ nguyên (shop một kho như cũ)', TGS_POS_Local_Orders::place_lines($L, null) === $L);
    $rl = [['lineId' => 'l1', 'unitRatio' => 1], ['lineId' => 'q1', 'unitRatio' => 1]];
    check('base_qty_by_warehouse: $wh null → mọi dòng vào kho bán = base_qty cũ (bán + quà cộng gộp)',
        TGS_POS_Local_Orders::base_qty_by_warehouse($L, $rl, null) === ['sale' => TGS_POS_Local_Orders::base_qty($L, $rl), 'gift' => []]);
    check('base_qty_by_warehouse: có kho bán, chưa có kho quà → vẫn cộng gộp vào kho bán',
        TGS_POS_Local_Orders::base_qty_by_warehouse($L, $rl, ['sale' => 'KBX', 'gift' => null, 'bad' => 'KTLX']) === ['sale' => ['G5T-SP1' => 3.0], 'gift' => []]);
    $P = TGS_POS_Local_Orders::place_lines($L, ['sale' => 'KBX', 'gift' => 'KKMX', 'bad' => null]);
    check('place_lines nhiều kho: dòng bán mã kho lạ (KTLX) → bỏ mã (kho bán); dòng quà → KKMX', !isset($P[0]['warehouseCode']) && ($P[1]['warehouseCode'] ?? '') === 'KKMX', $P);
    $P = TGS_POS_Local_Orders::place_lines([$sale_line(1, ['warehouseCode' => 'kbx'])], ['sale' => 'KBX', 'gift' => null, 'bad' => null]);
    check('place_lines: dòng bán ghi đúng kho bán (khác hoa thường) → giữ', ($P[0]['warehouseCode'] ?? '') === 'kbx', $P);

    /* ---------------- shop nguồn ketoan: không đổi hành vi ---------------- */
    g5_mode($SITE, 'ketoan');
    $settings('KBX', 'KKMX', 'KTLX');
    $zones(['KBX', 'KKMX', 'KTLX', 'KPHU']);
    check('ketoan: warehouse_scope = null', TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE) === null);
    check('ketoan: tồn SP1 cộng cả shop như cũ = 44, SP2 = 8', $stock('G5T-SP1') === 44.0 && $stock('G5T-SP2') === 8.0, [$stock('G5T-SP1'), $stock('G5T-SP2')]);
    wp_set_current_user($staff);
    [$st, $d, $h] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1', 'scope' => 'gift']);
    check('ketoan: GET /pos/stock scope=gift → 44 + cờ stock-gift=sale như cũ', $st === 200 && ($d['data'][0]['available'] ?? null) == 44 && strpos((string) ($h['X-TGS-POS-Fallback'] ?? ''), 'stock-gift=sale') !== false, [$st, $d, $h]);
    [$st, $d, $h] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1']);
    check('ketoan: GET /pos/stock (bán) → 44, không cờ stock-gift', $st === 200 && ($d['data'][0]['available'] ?? null) == 44 && strpos((string) ($h['X-TGS-POS-Fallback'] ?? ''), 'stock-gift') === false, [$st, $d, $h]);
    [$st] = $sell(7001, [$sale_line(1)], 108000);
    check('ketoan: ghi đơn WP vẫn 409 (nguồn kế toán)', $st === 409, $st);

    /* ---------------- shop local MỘT KHO: như cũ ---------------- */
    g5_mode($SITE, 'local');
    $settings('KBX', null, null);
    $zones(['KBX']);
    check('local một kho (kho bán, không kho quà, không kho lỗi, bảng phân kho chỉ có kho bán): warehouse_scope = null', TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE) === null);
    check('local một kho: tồn SP1 = 44, quà = 44 (như cũ)', $stock('G5T-SP1') === 44.0 && $stock('G5T-SP1', 'gift') === 44.0);
    $zones(['08CC', '08-KM', '08-XL']);
    check('local, bảng phân kho mẫu cũ chưa chép từ kế toán (không có kho bán) → không coi là nhiều kho', TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE) === null);
    $settings(null, null, null);
    check('local, chưa kéo kho bán (không có dòng kho của chi nhánh) → như cũ', TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE) === null && $stock('G5T-SP1') === 44.0);
    $settings('KBX', null, null);
    $zones(['KBX']);
    [$st, $d] = $sell(7002, [$sale_line(45)], 45 * 108000);
    check('local một kho: bán 45 SP1 (tồn 44) → 409 OUT_OF_STOCK have 44 (như cũ)', $st === 409 && ($d['error']['details']['items'][0]['have'] ?? null) == 44, "$st " . wp_json_encode($d));
    [$st, $d] = $sell(7003, [$sale_line(1), $gift_line(1)], 108000);
    $I = $items_of($id(7003));
    check('local một kho: bán 1 + quà 1 → 201, dòng quà không ghi kho (như cũ, quà trừ kho bán)', $st === 201 && count($I) === 2 && $I[1]['zone'] === null && $I[0]['zone'] === null, "$st " . wp_json_encode([$d, $I]));
    check('local một kho: tồn SP1 còn 42', $stock('G5T-SP1') === 42.0);

    /* ---------------- shop local NHIỀU KHO ---------------- */
    $settings('KBX', 'KKMX', 'KTLX');
    $zones(['KBX', 'KKMX', 'KTLX', 'KPHU']);
    check('local nhiều kho: warehouse_scope = kho bán KBX, kho quà KKMX, kho lỗi KTLX', TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE) === ['sale' => 'KBX', 'gift' => 'KKMX', 'bad' => 'KTLX'],
        TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE));
    check('local nhiều kho: tồn bán SP1 = 30 − 2 (đơn trước) + 3 KBX = 31 (KKM, KTL không bán)', $stock('G5T-SP1') === 31.0, $stock('G5T-SP1'));
    check('local nhiều kho: tồn quà SP1 = 7 (chỉ KKMX)', $stock('G5T-SP1', 'gift') === 7.0, $stock('G5T-SP1', 'gift'));
    check('local nhiều kho: SP2 bán = 5 (kho phụ KPHU không bán), quà = 1', $stock('G5T-SP2') === 5.0 && $stock('G5T-SP2', 'gift') === 1.0, [$stock('G5T-SP2'), $stock('G5T-SP2', 'gift')]);
    [$st, $d, $h] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1,G5T-SP2', 'scope' => 'gift']);
    check('local nhiều kho: GET /pos/stock scope=gift → 7 / 1, KHÔNG cờ stock-gift=sale', $st === 200 && ($d['data'][0]['available'] ?? null) == 7 && ($d['data'][1]['available'] ?? null) == 1
        && strpos((string) ($h['X-TGS-POS-Fallback'] ?? ''), 'stock-gift=sale') === false, [$st, $d, $h]);
    [$st, $d] = g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1']);
    check('local nhiều kho: GET /pos/stock (bán) → 31', $st === 200 && ($d['data'][0]['available'] ?? null) == 31, [$st, $d]);
    $settings('KBX', null, 'KTLX');
    check('local có kho lỗi, chưa khai kho quà: tồn bán 31, tồn quà = tồn bán 31 (như kế toán giftWarehouse null)', $stock('G5T-SP1') === 31.0 && $stock('G5T-SP1', 'gift') === 31.0);
    $settings('KBX', null, null);
    check('local chỉ có thêm kho phụ (bảng phân kho đã chép có KBX + KPHU): nhiều kho, kho phụ không bán', TGS_POS_Doc_Lap_Rest::warehouse_scope($SITE) === ['sale' => 'KBX', 'gift' => null, 'bad' => null]
        && $stock('G5T-SP2') === 5.0);
    $settings('KBX', 'KKMX', 'KTLX');

    // Ghi đơn: so tồn theo (kho, mã).
    [$st, $d] = $sell(7010, [$sale_line(1), $gift_line(8)], 108000);
    check('quà 8 SP1 > tồn KKM 7 → 409 OUT_OF_STOCK need 8 have 7 (trước đây cộng gộp 9 ≤ 42 → lọt)', $st === 409 && ($d['error']['details']['reason'] ?? '') === 'POS_STOCK_SHORT'
        && ($d['error']['details']['items'][0]['need'] ?? 0) == 8 && ($d['error']['details']['items'][0]['have'] ?? 0) == 7, "$st " . wp_json_encode($d));
    [$st, $d] = $sell(7011, [$sale_line(32)], 32 * 108000);
    check('bán 32 SP1 > tồn kho bán 31 → 409 have 31 (trước đây tồn cả shop 42 → lọt, bán cả hàng KTL / KKM)', $st === 409 && ($d['error']['details']['items'][0]['have'] ?? 0) == 31, "$st " . wp_json_encode($d));
    [$st, $d] = $sell(7012, [$sale_line(2, ['warehouseCode' => 'KTLX']), $gift_line(1, ['warehouseCode' => 'KBX'])], 2 * 108000);
    $I = $items_of($id(7012));
    check('bán 2 (máy gửi mã kho KTLX) + quà 1 (máy gửi KBX) → 201; sổ: dòng bán không ghi kho (kho bán), dòng quà KKMX', $st === 201 && count($I) === 2
        && $I[0]['zone'] === null && $I[1]['zone'] === 'KKMX', "$st " . wp_json_encode([$d['error'] ?? null, $I]));
    check('sau đơn: tồn bán 29, tồn quà 6, kho lỗi KTLX còn 4', $stock('G5T-SP1') === 29.0 && $stock('G5T-SP1', 'gift') === 6.0 && $zone_sum('G5T-SP1', 'KTLX') === 4.0,
        [$stock('G5T-SP1'), $stock('G5T-SP1', 'gift'), $zone_sum('G5T-SP1', 'KTLX')]);
    $ob = $wpdb->get_row($wpdb->prepare('SELECT payload FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE ref_id = %s', $id(7012)), ARRAY_A);
    $pl = $ob ? json_decode($ob['payload'], true) : [];
    check('hộp thư đi: dòng quà mang kho KKMX, dòng bán không mang mã kho lạ', ($pl['draft']['lines'][1]['warehouseCode'] ?? '') === 'KKMX' && !isset($pl['draft']['lines'][0]['warehouseCode']), $pl['draft']['lines'] ?? $pl);
    [$st, $d] = $sell(7013, [$sale_line(29), $gift_line(6)], 29 * 108000);
    check('vừa đủ: bán 29 + quà 6 → 201; tồn bán 0, quà 0', $st === 201 && $stock('G5T-SP1') === 0.0 && $stock('G5T-SP1', 'gift') === 0.0, "$st " . wp_json_encode($d['error'] ?? null));
    [$st, $d] = $sell(7014, [$sale_line(1)], 108000);
    check('hết kho bán dù KTLX còn 4 → 409 (hàng lỗi không bán)', $st === 409 && ($d['error']['details']['items'][0]['have'] ?? -1) == 0, "$st " . wp_json_encode($d));

    // Hoàn hàng: lỗi → KTLX (không tăng tồn bán); tốt → tồn bán tăng.
    $ret = static function ($rid, $oid, array $lines) use ($id) {
        return g5_rest('POST', '/pos/returns', ['id' => $id($rid), 'orderId' => $oid, 'lines' => $lines, 'refundMethod' => 'TM', 'reason' => 'thử nhiều kho'],
            ['X-Device-Id' => 'MAY-1', 'Idempotency-Key' => 'r-' . $rid]);
    };
    // Kho lỗi KTL: chỉ lấy kho cầu nối đã kéo, phải là kho đang dùng của shop và khác kho bán (bộ lọc tạm đã bỏ).
    $bad_try = static function ($n) use ($ret, $id) { return $ret($n, $id(7012), [['lineId' => 'l1', 'qty' => 1, 'condition' => 'bad']]); };
    $settings('KBX', 'KKMX', false);
    add_filter('tgs_pos_local_bad_warehouse', $kf = static function () { return 'KTLX'; });
    [$st, $d] = $bad_try(7030);
    remove_filter('tgs_pos_local_bad_warehouse', $kf);
    check('kế toán chưa trả kho lỗi → trả hàng lỗi 422 POS_RETURN_NO_BAD_WAREHOUSE; bộ lọc tgs_pos_local_bad_warehouse KHÔNG còn tác dụng',
        $st === 422 && ($d['error']['details']['reason'] ?? '') === 'POS_RETURN_NO_BAD_WAREHOUSE', "$st " . wp_json_encode($d));
    $settings('KBX', 'KKMX', null, 'Kho KTL9 không thuộc chi nhánh');
    [$st, $d] = $bad_try(7031);
    check('kế toán báo kho lỗi khai sai (null + lý do) → 422, câu báo kèm lý do của kế toán', $st === 422 && strpos((string) ($d['message'] ?? ''), 'Kho KTL9 không thuộc chi nhánh') !== false, "$st " . wp_json_encode($d));
    $settings('KBX', 'KKMX', 'KTL-LA');
    [$st, $d] = $bad_try(7032);
    check('kho lỗi không có trong danh mục kho đang dùng của shop → 422 kèm lý do', $st === 422 && strpos((string) ($d['message'] ?? ''), 'không có trong danh mục kho') !== false, "$st " . wp_json_encode($d));
    $settings('KBX', 'KKMX', 'kbx');
    [$st, $d] = $bad_try(7033);
    check('kho lỗi trùng kho bán → 422 kèm lý do', $st === 422 && strpos((string) ($d['message'] ?? ''), 'là kho bán mặc định') !== false, "$st " . wp_json_encode($d));
    $settings('KBX', 'KKMX', 'ktlx');
    [$st, $d] = g5_rest('GET', '/pos/orders/' . $id(7012) . '/returnable');
    check('kho lỗi đã kéo, đang dùng (khác hoa thường) → returnable báo kho lỗi KTLX (mã như bảng phân kho)', $st === 200 && ($d['data']['badWarehouse'] ?? '') === 'KTLX', "$st " . wp_json_encode($d['data']['badWarehouse'] ?? $d));
    [$st, $d] = $ret(7020, $id(7012), [['lineId' => 'l1', 'qty' => 1, 'condition' => 'bad']]);
    check('hoàn 1 SP1 hàng lỗi → 201, dòng về kho KTLX', $st === 201 && ($d['data']['lines'][0]['warehouseCode'] ?? '') === 'KTLX', "$st " . wp_json_encode($d));
    check('hoàn hàng lỗi: tồn bán KHÔNG tăng (0), KTLX 5', $stock('G5T-SP1') === 0.0 && $zone_sum('G5T-SP1', 'KTLX') === 5.0, [$stock('G5T-SP1'), $zone_sum('G5T-SP1', 'KTLX')]);
    [$st, $d] = $ret(7021, $id(7012), [['lineId' => 'l1', 'qty' => 1], ['lineId' => 'q1', 'qty' => 1]]);
    check('hoàn 1 SP1 hàng tốt + quà kèm → 201; tồn bán tăng lên 1, quà về KKMX (tồn quà 1)', $st === 201 && $stock('G5T-SP1') === 1.0 && $stock('G5T-SP1', 'gift') === 1.0,
        "$st " . wp_json_encode([$d['error'] ?? null, $stock('G5T-SP1'), $stock('G5T-SP1', 'gift')]));

    /* ---------------- quay về: chuyển shop về ketoan ---------------- */
    g5_mode($SITE, 'ketoan');

    check('quay về ketoan: tồn cộng cả shop như cũ (sổ giữ nguyên) = 44 − 2 − 3 − 35 + 3 = 7', $stock('G5T-SP1') === 7.0, $stock('G5T-SP1'));

    /* ---------------- đơn kế toán chép về (shop ketoan): dòng bán ghi kho bán ---------------- */
    if (method_exists('TGS_POS_Doc_Lap_Rest', 'sale_warehouse')) {
        $kev = static function (array $order, $version = 1) use ($BR) {
            $evt = ['id' => wp_generate_uuid4(), 'type' => 'pos.order.recorded', 'version' => 1, 'tenantId' => 't', 'occurredAt' => gmdate('c'), 'subject' => 'pos.order.recorded',
                'data' => ['branchCode' => $BR, 'version' => $version, 'docKey' => 'pos-order:' . $order['id'], 'order' => $order, 'cashier' => ['name' => '']]];
            $body = wp_json_encode($evt, JSON_UNESCAPED_UNICODE);
            $r = new WP_REST_Request('POST', '/tgs-pos/v1/ketoan-events');
            $r->set_header('content-type', 'application/json');
            $r->set_header('bizcity_signature', TGS_POS_Ketoan_Events::sign((string) time(), $body));
            $r->set_body($body);
            $res = rest_do_request($r);
            return [$res->get_status(), (array) $res->get_data()];
        };
        $korder = static function ($n, array $lines) {
            $total = 0;
            foreach ($lines as $l) $total += (int) $l['amount'];
            return ['id' => sprintf('a5e%05d-0000-4000-8000-000000000000', $n), 'code' => 'G5T-KT' . $n, 'status' => 'completed', 'businessDate' => current_time('Y-m-d'), 'createdAt' => gmdate('c'),
                'lines' => $lines, 'subtotal' => $total, 'taxTotal' => 0, 'total' => $total, 'payment' => ['mode' => 'TM'], 'saleSource' => ''];
        };
        $kl = static function ($id, $qty, array $over = []) { return array_merge(['lineId' => $id, 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'unitRatio' => 1, 'unitPrice' => 108000, 'taxRate' => 8,
            'amount' => 100000 * $qty, 'taxAmount' => 8000 * $qty, 'promotions' => []], $over); };
        $before = $stock('G5T-SP1');
        check('sale_warehouse(): kho bán đã kéo = KBX', TGS_POS_Doc_Lap_Rest::sale_warehouse() === 'KBX');
        wp_set_current_user(1);
        [$st, $d] = $kev($korder(7100, [$kl('l1', 2), $kl('l2', 1, ['warehouseCode' => 'KBX']), $kl('q1', 1, ['isGift' => true, 'warehouseCode' => 'KKMX', 'amount' => 0, 'taxAmount' => 0, 'unitPrice' => 0])]));
        $kz = (array) $wpdb->get_results($wpdb->prepare("SELECT li.local_ledger_item_gift_type AS g, li.local_ledger_item_warehouse_zone AS zone FROM {$wpdb->prefix}tgs_pos_mirror s
            JOIN {$wpdb->prefix}local_ledger_item li ON li.local_ledger_id = s.ledger_id WHERE s.pg_id = %s AND s.role = 'export' ORDER BY li.local_ledger_item_id", $id(7100)), ARRAY_A);
        check('đơn kế toán chép về: dòng bán không mang kho → KBX, dòng bán có KBX giữ, dòng quà KKMX giữ', $st === 200 && ($d['status'] ?? '') === 'applied' && count($kz) === 3
            && $kz[0]['zone'] === 'KBX' && $kz[1]['zone'] === 'KBX' && $kz[2]['zone'] === 'KKMX', [$st, $d, $kz]);
        check('shop ketoan: tồn cộng cả shop vẫn như cũ (trừ đúng 4 hộp)', $stock('G5T-SP1') === $before - 4.0, [$before, $stock('G5T-SP1')]);
        $settings(null, null, null);
        check('chưa kéo kho bán → sale_warehouse() rỗng', TGS_POS_Doc_Lap_Rest::sale_warehouse() === '');
        [$st, $d] = $kev($korder(7101, [$kl('l1', 1)]));
        $kz = (array) $wpdb->get_col($wpdb->prepare("SELECT li.local_ledger_item_warehouse_zone FROM {$wpdb->prefix}tgs_pos_mirror s JOIN {$wpdb->prefix}local_ledger_item li
            ON li.local_ledger_id = s.ledger_id WHERE s.pg_id = %s AND s.role = 'export'", $id(7101)));
        check('chưa kéo kho bán: dòng bán chép về không ghi kho (như cũ)', $st === 200 && count($kz) === 1 && $kz[0] === null, [$st, $d, $kz]);
        $settings('KBX', 'KKMX', 'KTLX');
        wp_set_current_user($staff);
    }
} finally {
    g5_cleanup_shop();
    $wpdb->query("DROP TABLE IF EXISTS `{$sst}`");
    $wpdb->query("DROP TABLE IF EXISTS `{$zt}`");
    if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}_khobak` TO `{$sst}`");
    if ($had_zt) $wpdb->query("RENAME TABLE `{$zt}_khobak` TO `{$zt}`");
    if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
    wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
}
g5_done();
