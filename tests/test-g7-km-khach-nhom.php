<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-30 Võ Hoàng] G7 — kiểm lượt khuyến mại theo khách + chương trình phạm vi nhóm / lọc lô của shop nguồn `local` (đóng góp)
/**
 * Kiểm POST /tgs-pos/v1/pos/orders của shop `local` trên WordPress multisite TẠM (site 2 = shop thử). Mã chương trình G7K-*, id đơn a5e9…, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g7-km-khach-nhom.php      (G5_BRIDGE_OFF=1 = tắt cầu nối)
 *
 * 1. Lượt theo khách (hạn mức `@khach`, như checkCustomerQuota của kế toán NT-BH-049): mức chung cầu nối kéo; đơn có SĐT khách → bộ lọc
 *    tgs_pos_promo_customer_refresh được gọi (SĐT chuẩn, mã hạn mức theo khách) trước khi kiểm; chưa hỏi được kế toán → đếm đơn WP; hết →
 *    422 PROMO_QUOTA câu như kế toán ("Khách … đã dùng hết lượt khuyến mại: … (đã dùng 2/2)"), không sổ / hộp thư / lượt / số phiếu; khách khác,
 *    khách lẻ không bị tính; số kế toán đếm (mọi shop + BH10) cộng đơn WP sau lần kéo, câu báo mã khách chính; trả lượt khi huỷ; consume ép
 *    (đơn mất mạng) ghi vượt + đối soát promo_customer_over / promo_customer_unchecked; GET /pos/promo/quota?phone=.
 * 2. Phạm vi nhóm (scope.groupCodes, nhóm cha): chưa kéo nhóm → chương trình bỏ qua (tiền giảm gửi lên bị chặn PROMO_INVALID như trước); kéo
 *    nhóm → mã thuộc nhóm con được giảm (201), GET /pos/promotions trả bảng tra (chỉ mã liên quan); dữ liệu quá cũ → như chưa kéo.
 * 3. Lọc lô (lotFilter.lotNos): dự phân lô theo thứ tự kế toán (lô LOT-A 1 hộp rồi LOT-B) → chỉ 1 hộp được giảm; gửi giảm 2 hộp → PROMO_INVALID.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Promo_Store') || !method_exists('TGS_POS_Promo_Store', 'customer_state')) {
    fwrite(STDERR, "Cần multisite có site $SITE và TGS_POS_Promo_Store có lượt theo khách.\n");
    exit(2);
}
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";
global $wpdb;
$S = 'TGS_POS_Promo_Store';

$staff = g5_user('g7k_staff', [$SITE => 'tmd_pos_user']);
$orig = ['mode' => TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null)];
$orig_sync = get_site_option($S::SYNC_OPTION, null);
$promo_cleanup = static function () use ($wpdb, $S) {
    $S::ensure_schema();
    foreach (['defs', 'limits', 'used', 'uses', 'log', 'quota', 'cust_def', 'cust_quota'] as $n) $wpdb->query('DELETE FROM ' . $S::table($n) . " WHERE policy_key LIKE 'G7K-%'" . ($n === 'log' ? " OR detail LIKE '%G7K-%' OR detail LIKE '%a5e9%'" : ''));
    $wpdb->query('DELETE FROM ' . $S::table('uses') . " WHERE ref_id LIKE 'pos:a5e9%' OR ref_id LIKE 'G7K-%'");
    $wpdb->query('DELETE FROM ' . $S::table('cls_group') . " WHERE code LIKE 'G7K-%'");
    $wpdb->query('DELETE FROM ' . $S::table('cls_item') . " WHERE sku LIKE 'G5T-%'");
    $wpdb->query('DELETE FROM ' . $S::table('lots') . " WHERE lot_no LIKE 'G7K-%'");
};
$finish = static function () use ($SITE, $orig, $promo_cleanup, $S, $orig_sync) {
    switch_to_blog($SITE);
    g5_cleanup_shop();
    $orig['mode'] === null ? TGS_POS_Site::del($SITE, 'tgs_pos_source_mode') : TGS_POS_Site::set($SITE, 'tgs_pos_source_mode', $orig['mode']);
    restore_current_blog();
    $promo_cleanup();
    $orig_sync === null ? delete_site_option($S::SYNC_OPTION) : update_site_option($S::SYNC_OPTION, $orig_sync);
};
switch_to_blog($SITE);
g5_cleanup_shop();
restore_current_blog();
$promo_cleanup();

switch_to_blog($SITE);
g5_seed_shop($SITE);
$now = current_time('mysql');
$wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => 'G5T-N7K', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
$wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => (int) $wpdb->insert_id, 'local_product_sku' => 'G5T-SP1', 'local_ledger_item_type' => 1, 'quantity' => 200, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
g5_mode($SITE, 'local');
$B1 = TGS_POS_Local_Api::branch_code();
wp_set_current_user($staff);
check("shop local có mã chi nhánh ($B1), bảng bản mới", $B1 !== '' && $S::context_ready(), $B1);

$today = TGS_POS_Local_Api::today();
$def = static function ($key, $params) use ($today) {
    return ['policyKey' => $key, 'policyId' => 'ban-hang:' . $key, 'version' => 1, 'ruleContract' => 'sale.promo.price_lines@2', 'ownerModule' => 'ban-hang', 'store' => 'inline',
        'scope' => new stdClass(), 'effectiveFrom' => $today, 'effectiveTo' => null, 'contentHash' => 'h1-' . $key, 'params' => $params];
};
$KH = $def('G7K-KHACH', ['lines' => [['sku' => 'G5T-SP1', 'pct' => 10]]]);
$NH = $def('G7K-NHOM', ['scope' => ['groupCodes' => ['G7K-SUA']], 'lines' => [['sku' => 'G5T-SP1', 'pct' => 10]]]);
$LO = $def('G7K-LO', ['lines' => [['sku' => 'G5T-SP1', 'pct' => 20, 'lotFilter' => ['lotNos' => ['G7K-LOT-A']]]]]);
$r = $S::store_defs([$KH, $NH, $LO], ['source' => 'test']);
check('chương trình đã kéo về bảng mạng (3)', $r['stored'] + $r['unchanged'] + $r['changed'] === 3, $r);

$n = 0;
$id_of = static function ($k) { return sprintf('a5e9%04d-0000-4000-8000-000000000000', $k); };
$draft = static function (array $lines, $total, array $refs, array $over = []) use (&$n, $id_of) {
    $n++;
    return g5_draft(0, array_merge(['id' => $id_of($n), 'lines' => $lines, 'clientTotal' => $total, 'policyRefs' => $refs, 'payment' => ['mode' => 'cash', 'cashGiven' => 2000000]], $over));
};
$disc = static function ($qty, $key, $amount) { return ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 108000, 'promoDiscount' => $amount, 'policyRef' => ['key' => $key, 'version' => 1, 'line' => 'discount']]; };
$ref = static function ($d) { return ['key' => $d['policyKey'], 'version' => $d['version'], 'hash' => $d['contentHash']]; };
$post = static function ($d) { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-G7K']); };
$ledger_of = static function ($id) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $id)); };
$outbox_of = static function ($id) use ($wpdb) { return TGS_POS_Local_Api::has_table('outbox') ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE ref_id = %s', $id)) : 0; };
$uses_of = static function ($id) use ($wpdb, $S) { return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $id)); };
$code_of = static function ($id) { return TGS_POS_Local_Api::has_table('code_uses') ? TGS_POS_Local_Sequence::code_of_order($id) : null; };
$kh = static function ($phone) { return ['customer' => ['phone' => $phone, 'name' => 'Khách thử']]; };
$seen = [];
add_filter('tgs_pos_promo_customer_refresh', static function ($v, $branch, $phone, $keys) use (&$seen) { $seen[] = [$branch, $phone, $keys]; return $v; }, 5, 4);

/* ---------------- 1. Lượt theo khách ---------------- */
$q = tgs_pos_promo_store_customer_quota(['phone' => '', 'items' => [['key' => 'G7K-KHACH', 'quota' => 2, 'used' => 0, 'left' => 2]]], ['keys' => ['G7K-KHACH', 'G7K-NHOM'], 'complete' => true]);
check('cầu nối ghi mức chung: G7K-KHACH 2 lượt mỗi khách', $q['keys'] === 1 && tgs_pos_promo_customer_keys(['G7K-KHACH', 'G7K-NHOM']) === ['G7K-KHACH'], $q);
check('khuôn sai bị bỏ (lượt âm / lẻ / mã lạ)', tgs_pos_promo_store_customer_quota(['phone' => '', 'items' => [['key' => 'G7K-X', 'quota' => -1], ['key' => 'G7K-Y', 'quota' => 1.5], ['key' => 'có dấu', 'quota' => 1]]])['rejected'] === 3);
$A = '0901111001';
$okA = [];
foreach ([1, 2] as $i) {
    $d = $draft([$disc(1, 'G7K-KHACH', 10800)], 97200, [$ref($KH)], $kh('0901 111 001'));
    [$st, $body] = $post($d);
    $okA[] = $d['id'];
    check("khách A lượt $i / 2 → 201", $st === 201, "$st " . substr(wp_json_encode($body, JSON_UNESCAPED_UNICODE), 0, 400));
}
check('bộ lọc hỏi kế toán được gọi trước khi kiểm: đúng shop, SĐT chỉ chữ số, mã hạn mức theo khách', ($seen[0] ?? null) === [$B1, $A, ['G7K-KHACH']], $seen);
check('dòng lượt ghi SĐT khách (đếm lượt theo khách)', $wpdb->get_var($wpdb->prepare('SELECT customer_ref FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $okA[0])) === $A);
$d = $draft([$disc(1, 'G7K-KHACH', 10800)], 97200, [$ref($KH)], $kh($A));
[$st, $body] = $post($d);
check('khách A lượt 3 → 422 PROMO_QUOTA, câu như kế toán, details [{ key, quota 2, used 2, customer }]', $st === 422 && ($body['code'] ?? '') === 'PROMO_QUOTA'
    && strpos((string) ($body['message'] ?? ''), "Khách $A đã dùng hết lượt khuyến mại: G7K-KHACH (đã dùng 2/2) — bỏ khuyến mại đó khỏi đơn rồi thanh toán lại") === 0
    && ($body['error']['details'] ?? null) === [['key' => 'G7K-KHACH', 'quota' => 2, 'used' => 2, 'customer' => $A]], [$st, $body]);
check('hết lượt: không sổ, không hộp thư, không lượt, không số phiếu', $ledger_of($d['id']) === 0 && $outbox_of($d['id']) === 0 && $uses_of($d['id']) === 0 && $code_of($d['id']) === null);
[$st] = $post($draft([$disc(1, 'G7K-KHACH', 10800)], 97200, [$ref($KH)], $kh('0902222002')));
check('khách B (SĐT khác) → 201', $st === 201, $st);
$cnt = count($seen);
[$st] = $post($draft([$disc(1, 'G7K-KHACH', 10800)], 97200, [$ref($KH)]));
check('khách lẻ (không SĐT) → 201, không xét lượt theo khách, không hỏi kế toán', $st === 201 && count($seen) === $cnt, $st);
[$st] = $post($draft([['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000]], 108000, [], $kh($A)));
check('khách A hết lượt: vẫn mua giá thường → 201, không hỏi kế toán (đơn không có mã hạn mức theo khách)', $st === 201 && count($seen) === $cnt, $st);
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7K-KHACH,G7K-NHOM', 'phone' => $A]);
check('GET /pos/promo/quota?phone=: lượt của khách A 2/2, còn 0', $st === 200 && ($body['data']['customer'] ?? null) === ['phone' => $A, 'items' => [['key' => 'G7K-KHACH', 'quota' => 2, 'used' => 2, 'left' => 0]]], [$st, $body]);
[$st] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7K-KHACH', 'phone' => '1234']);
check('GET /pos/promo/quota?phone= dưới 9 số → 400', $st === 400, $st);
// Kế toán đếm (mọi shop + BH10): khách C đã dùng 1, mã khách chính KH-C.
$C = '0903333003';
tgs_pos_promo_store_customer_quota(['phone' => $C, 'code' => 'KH-C', 'items' => [['key' => 'G7K-KHACH', 'quota' => 2, 'used' => 1]]], ['keys' => ['G7K-KHACH']]);
[$st] = $post($draft([$disc(1, 'G7K-KHACH', 10800)], 97200, [$ref($KH)], $kh($C)));
check('khách C: kế toán đã đếm 1 → còn 1 lượt → 201', $st === 201, $st);
[$st, $body] = $post($draft([$disc(1, 'G7K-KHACH', 10800)], 97200, [$ref($KH)], $kh($C)));
check('khách C: 1 (kế toán) + 1 (đơn WP sau lần kéo) = 2 → 422, câu báo mã khách chính KH-C', $st === 422 && strpos((string) ($body['message'] ?? ''), 'Khách KH-C đã dùng hết lượt khuyến mại: G7K-KHACH (đã dùng 2/2)') === 0, [$st, $body['message'] ?? $body]);
// Trả lượt khi huỷ.
$S::release('pos:' . $okA[0]);
$st1 = $S::customer_state($A, ['G7K-KHACH']);
check('huỷ một đơn của khách A → trả lượt (còn 1)', ($st1[0]['left'] ?? -1) === 1, $st1);
// Đơn mất mạng gửi bù (consume ép): ghi vượt, đối soát báo.
$wpdb->query('START TRANSACTION');
$S::consume($B1, [], 'G7K-bu-1', ['source' => 'pos', 'quotaKeys' => ['G7K-KHACH'], 'customer' => $A]);
$f = $S::consume($B1, [], 'G7K-bu-2', ['source' => 'pos', 'quotaKeys' => ['G7K-KHACH'], 'customer' => $A]);
$wpdb->query('COMMIT');
check('consume không ép khi khách hết lượt → ok false + customer', $f['ok'] === false && ($f['customer'][0]['key'] ?? '') === 'G7K-KHACH', $f);
$wpdb->query('START TRANSACTION');
$f = $S::consume($B1, [], 'G7K-bu-2', ['source' => 'pos', 'quotaKeys' => ['G7K-KHACH'], 'customer' => $A, 'force' => true]);
$wpdb->query('COMMIT');
$rep = $S::reconcile($B1);
$over = array_values(array_filter($rep['promo_customer_over'], static function ($x) use ($A) { return $x['phone'] === $A; }));
$unch = array_column($rep['promo_customer_unchecked'], 'phone');
check('đơn mất mạng gửi bù (ép): ghi vượt (3/2), nhật ký customer-over', $f['ok'] && !empty($f['customer']) && ($S::customer_state($A, ['G7K-KHACH'])[0]['used'] ?? 0) === 3, $f);
check('đối soát: promo_customer_over khách A 3/2; promo_customer_unchecked có A (chỉ đếm đơn WP), không có C (đã hỏi kế toán)', $over && $over[0]['used'] === 3 && $over[0]['quota'] === 2
    && in_array($A, $unch, true) && !in_array($C, $unch, true), $rep);

/* ---------------- 2. Phạm vi nhóm ---------------- */
$d = $draft([$disc(1, 'G7K-NHOM', 10800)], 97200, [$ref($NH)]);
[$st, $body] = $post($d);
check('chưa kéo nhóm: chương trình nhóm không áp → tiền giảm gửi lên bị chặn PROMO_INVALID (như trước)', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID', [$st, $body['code'] ?? $body]);
[$st, $body] = g5_rest('GET', '/pos/promotions');
check('GET /pos/promotions khi chưa kéo: classes / lots = null', $st === 200 && array_key_exists('classes', $body['data'] ?? []) && $body['data']['classes'] === null && $body['data']['lots'] === null, $body['data'] ?? $body);
$r = tgs_pos_promo_store_classes([['code' => 'G7K-SUA', 'parentCode' => null, 'name' => 'Sữa'], ['code' => 'G7K-SUA-CON', 'parentCode' => 'G7K-SUA', 'name' => 'Sữa con'], ['code' => '', 'name' => 'x']],
    [['sku' => 'G5T-SP1', 'groupCode' => 'G7K-SUA-CON', 'brandCode' => null], ['sku' => 'G5T-SP2', 'groupCode' => 'G7K-KHAC', 'brandCode' => null]]);
check('cầu nối ghi nhóm + mã: 2 nhóm, 2 mã, 1 bỏ', $r === ['groups' => 2, 'items' => 2, 'rejected' => 1], $r);
$d = $draft([$disc(1, 'G7K-NHOM', 10800)], 97200, [$ref($NH)]);
[$st, $body] = $post($d);
check('đã kéo nhóm: SP1 thuộc nhóm con của G7K-SUA → giảm 10% → 201', $st === 201, "$st " . substr(wp_json_encode($body, JSON_UNESCAPED_UNICODE), 0, 400));
[$st, $body] = $post($draft([$disc(1, 'G7K-NHOM', 10801)], 97199, [$ref($NH)]));
check('lệch 1 đồng (10.801 > 10.800) → PROMO_INVALID', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID', [$st, $body['code'] ?? $body]);
[$st, $body] = g5_rest('GET', '/pos/promotions');
check('GET /pos/promotions: bảng tra chỉ mã liên quan (SP1 kèm nhóm cha), không SP2', $st === 200 && ($body['data']['classes'] ?? null) === ['G5T-SP1' => ['g' => ['G7K-SUA-CON', 'G7K-SUA'], 'b' => null]], $body['data']['classes'] ?? $body);
$sync = get_site_option($S::SYNC_OPTION, []);
update_site_option($S::SYNC_OPTION, array_merge($sync, ['classesAt' => gmdate('Y-m-d\TH:i:s\Z', time() - 8 * 86400)]));
[$st, $body] = $post($draft([$disc(1, 'G7K-NHOM', 10800)], 97200, [$ref($NH)]));
check('nhóm kéo quá 7 ngày: như chưa kéo → PROMO_INVALID; máy bán nhận classes null', $st === 422 && g5_rest('GET', '/pos/promotions')[1]['data']['classes'] === null, [$st, $body['code'] ?? $body]);
update_site_option($S::SYNC_OPTION, $sync);

/* ---------------- 3. Lọc lô ---------------- */
[$st, $body] = $post($draft([$disc(1, 'G7K-LO', 21600)], 86400, [$ref($LO)]));
check('chưa kéo lô: chương trình lọc lô không áp → PROMO_INVALID', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID', [$st, $body['code'] ?? $body]);
$r = tgs_pos_promo_store_lots($B1, ['warehouseCode' => 'KBX', 'items' => [
    ['sku' => 'G5T-SP1', 'itemId' => null, 'lotNo' => 'G7K-LOT-A', 'expDate' => '2027-01-31', 'qty' => 1],
    ['sku' => 'G5T-SP1', 'itemId' => null, 'lotNo' => 'G7K-LOT-B', 'expDate' => null, 'qty' => 5],
    ['sku' => 'G5T-SP1', 'lotNo' => 'G7K-LOT-X', 'expDate' => '31/01/2027', 'qty' => 1],
]]);
check('cầu nối ghi lô của shop: 2 lô, 1 bỏ (HSD sai khuôn)', $r === ['lots' => 2, 'rejected' => 1], $r);
[$st, $body] = g5_rest('GET', '/pos/promotions');
check('GET /pos/promotions: lô theo thứ tự kế toán', $st === 200 && array_column((array) ($body['data']['lots'] ?? []), 'lotNo') === ['G7K-LOT-A', 'G7K-LOT-B'], $body['data']['lots'] ?? $body);
[$st, $body] = $post($draft([$disc(2, 'G7K-LO', 21600)], 194400, [$ref($LO)]));
check('mua 2 hộp: dự phân LOT-A 1 + LOT-B 1 → chỉ 1 hộp được giảm 20% (21.600) → 201', $st === 201, "$st " . substr(wp_json_encode($body, JSON_UNESCAPED_UNICODE), 0, 400));
[$st, $body] = $post($draft([$disc(2, 'G7K-LO', 43200)], 172800, [$ref($LO)]));
check('gửi giảm cả 2 hộp (43.200) → PROMO_INVALID, chương trình chỉ cho 21.600', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID' && strpos((string) ($body['message'] ?? ''), '21.600') !== false, [$st, $body['message'] ?? $body]);

restore_current_blog();
$finish();
g5_done();
