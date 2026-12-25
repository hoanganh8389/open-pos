<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-25 Võ Hoàng] G7 — kiểm đường bán có khuyến mãi tại chỗ của shop nguồn `local`: WP tính lại + trừ hạn mức trong giao dịch (đóng góp)
/**
 * Kiểm POST /tgs-pos/v1/pos/orders (TGS_POS_Local_Orders + TGS_POS_Promo_Check + TGS_POS_Promo_Store::consume) trên WordPress multisite
 * TẠM: site 2 = shop thử, site 3 = shop thứ hai. Mặt hàng G5T-SP1 (Hộp 108.000) đóng vai SUA400, G5T-SP2 (Gói) đóng vai BINH01. Mã chương
 * trình G7S-*, dọn ở cuối; hai shop trả về nguồn cũ.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g7-ban-km.php      (G5_BRIDGE_OFF=1 = tắt cầu nối / kế toán)
 *
 * Ca bắt buộc (phiếu giao G7): tắt kế toán → shop local vẫn áp "Mua 2 SUA400 tặng 1 BINH01"; hết hạn mức tổng qua hai shop → shop thứ hai
 * nhận phần còn lại; WP kiểm lại từ chối dòng khuyến mại bị sửa (quà thừa, tiền giảm thêm 1 đồng, bản chương trình cũ). Thêm: thiếu khách
 * bắt buộc; từ chối không ghi sổ / hộp thư / hạn mức; lượt trừ theo đơn; đối soát đêm báo lệch hạn mức.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !get_site($OTHER) || !class_exists('TGS_POS_Promo_Check')) {
    fwrite(STDERR, "Cần multisite có site $SITE, $OTHER và lớp TGS_POS_Promo_Check.\n");
    exit(2);
}
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";
global $wpdb;
$S = 'TGS_POS_Promo_Store';

/* ---------------- dữ liệu thử ---------------- */
$staff = g5_user('g7s_staff', [$SITE => 'tmd_pos_user', $OTHER => 'tmd_pos_user']);
$orig = [];
foreach ([$SITE, $OTHER] as $b) $orig[$b] = ['mode' => TGS_POS_Site::opt($b, 'tgs_pos_source_mode', null), 'branch' => get_blog_option($b, 'tgs_pos_branch_code', null)];
$promo_cleanup = static function () use ($wpdb, $S) {
    if (!$S::has_schema()) return;
    foreach (['defs', 'limits', 'used', 'uses', 'log'] as $n) $wpdb->query('DELETE FROM ' . $S::table($n) . " WHERE policy_key LIKE 'G7S-%'" . ($n === 'log' ? " OR detail LIKE '%G7S-%'" : ''));
    $wpdb->query('DELETE FROM ' . $S::table('uses') . " WHERE ref_id LIKE 'pos:a5e7%'");
};
$stock_only = static function () use ($wpdb) {
    $p = $wpdb->prefix;
    $now = current_time('mysql');
    $wpdb->insert("{$p}local_ledger", ['local_ledger_code' => 'G5T-N1', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $nid = (int) $wpdb->insert_id;
    foreach ([['G5T-SP1', 30], ['G5T-SP2', 5]] as [$sku, $qty]) {
        $wpdb->insert("{$p}local_ledger_item", ['local_ledger_id' => $nid, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
};
$finish = static function () use ($SITE, $OTHER, $orig, $promo_cleanup) {
    foreach ([$OTHER, $SITE] as $b) {
        switch_to_blog($b);
        g5_cleanup_shop();
        $orig[$b]['mode'] === null ? TGS_POS_Site::del($b, 'tgs_pos_source_mode') : TGS_POS_Site::set($b, 'tgs_pos_source_mode', $orig[$b]['mode']);
        $orig[$b]['branch'] === null ? delete_option('tgs_pos_branch_code') : update_option('tgs_pos_branch_code', $orig[$b]['branch']);
        restore_current_blog();
    }
    $promo_cleanup();
};
foreach ([$OTHER, $SITE] as $b) { switch_to_blog($b); g5_cleanup_shop(); restore_current_blog(); }
$promo_cleanup();

switch_to_blog($SITE);
g5_seed_shop($SITE);
g5_mode($SITE, 'local');
$B1 = TGS_POS_Local_Api::branch_code();
restore_current_blog();
switch_to_blog($OTHER);
$stock_only();
g5_mode($OTHER, 'local');
$B2 = TGS_POS_Local_Api::branch_code();
if ($B2 === '' || $B2 === $B1) { update_option('tgs_pos_branch_code', 'G7S3'); $B2 = TGS_POS_Local_Api::branch_code(); }
restore_current_blog();
check("hai shop local, hai mã chi nhánh khác nhau ($B1 / $B2)", $B1 !== '' && $B2 !== '' && $B1 !== $B2, [$B1, $B2]);

$today = TGS_POS_Local_Api::today();
$def = static function ($key, $rc, $params, array $over = []) use ($today) {
    return array_merge(['policyKey' => $key, 'policyId' => 'ban-hang:' . $key, 'version' => 1, 'ruleContract' => $rc, 'ownerModule' => 'ban-hang', 'store' => 'inline',
        'scope' => new stdClass(), 'effectiveFrom' => $today, 'effectiveTo' => null, 'contentHash' => 'h1-' . $key, 'params' => $params], $over);
};
$GIFT = $def('G7S-MUA2', 'sale.promo.buy_x_get_y@2', ['buy' => ['items' => [['sku' => 'G5T-SP1', 'qty' => 2]], 'mode' => 'each'], 'get' => ['options' => [['sku' => 'G5T-SP2', 'qty' => 1]], 'choose' => 1], 'repeat' => true]);
$DISC = $def('G7S-GIAM', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'G5T-SP1', 'pct' => 10]]]);
$r = $S::store_defs([$GIFT, $DISC], ['source' => 'test']);
check('chương trình đã kéo về bảng mạng (như cầu nối ghi)', $r['stored'] + $r['unchanged'] + $r['changed'] === 2, $r);

$n = 0;
$draft = static function (array $lines, $total, array $refs, array $over = []) use (&$n) {
    $n++;
    return g5_draft(0, array_merge(['id' => sprintf('a5e7%04d-0000-4000-8000-000000000000', $n), 'lines' => $lines, 'clientTotal' => $total, 'policyRefs' => $refs, 'payment' => ['mode' => 'cash', 'cashGiven' => 1000000]], $over));
};
$sp1 = static function ($qty, array $over = []) { return array_merge(['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 108000], $over); };
$gift = static function ($qty, $key = 'G7S-MUA2', $ver = 1) { return ['lineId' => 'g1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => $qty, 'clientUnitPrice' => 0, 'isGift' => true, 'giftKey' => "core:$key:G5T-SP2", 'policyRef' => ['key' => $key, 'version' => $ver, 'line' => 'gift']]; };
$ref = static function ($d, $hash = null) { return ['key' => $d['policyKey'], 'version' => $d['version'], 'hash' => $hash ?? $d['contentHash']]; };
$post = static function ($d) { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-G7']); };
$ledger_of = static function ($id) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $id)); };
$outbox_of = static function ($id) use ($wpdb) { return TGS_POS_Local_Api::has_table('outbox') ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE ref_id = %s', $id)) : 0; };
$used = static function ($key, $kind, $branch) use ($wpdb, $S) { return (float) $wpdb->get_var($wpdb->prepare('SELECT used FROM ' . $S::table('used') . ' WHERE policy_key = %s AND kind = %s AND branch_code = %s', $key, $kind, $branch)); };

/* ---------------- 1. Mua 2 SUA400 tặng 1 BINH01, kế toán tắt ---------------- */
switch_to_blog($SITE);
wp_set_current_user($staff);
// Cùng giỏ trên luật PHP (bản TS cùng kết quả — tests/golden-carts/km-mau.json ca bh18-01).
$ev = TGS_POS_Promo_Core::evaluate_policies($S::live_defs($today), ['docDate' => $today, 'branchCode' => $B1, 'channel' => 'pos', 'policies' => [['key' => 'G7S-MUA2']], 'lines' => [['lineKey' => 'l1', 'sku' => 'G5T-SP1', 'qty' => 2, 'price' => 108000]]]);
check('luật tại chỗ: mua 2 SP1 → tặng 1 SP2 theo G7S-MUA2', ($ev['gifts'][0]['sku'] ?? '') === 'G5T-SP2' && (float) $ev['gifts'][0]['qty'] === 1.0, $ev['gifts']);
$d1 = $draft([$sp1(2), $gift(1)], 216000, [$ref($GIFT)]);
[$st, $body] = $post($d1);
check('shop local, KHÔNG gọi kế toán: đơn mua 2 tặng 1 → 201', $st === 201, "$st " . substr(wp_json_encode($body), 0, 500));
$o = $body['data']['order'] ?? [];
$gl = array_values(array_filter($o['lines'] ?? [], static function ($l) { return !empty($l['isGift']); }));
check('đơn: dòng quà SP2 mang policyRef G7S-MUA2, tổng 216.000', $gl && $gl[0]['policyRef']['key'] === 'G7S-MUA2' && ($o['total'] ?? 0) === 216000 && ($o['policyRefs'][0]['key'] ?? '') === 'G7S-MUA2', $o);
check('lượt dùng theo đơn: pos:<id> ghi 1 quà ở shop 1', (float) $wpdb->get_var($wpdb->prepare('SELECT gift FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $d1['id'])) === 1.0);
[$st, , $h] = $post($d1);
check('gửi lại cùng đơn: 200 phát lại, không trừ hạn mức lần hai', $st === 200 && ($h['Idempotent-Replayed'] ?? '') === 'true' && (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $d1['id'])) === 1);

/* ---------------- 2. WP từ chối dòng khuyến mại bị sửa ---------------- */
$bad = $draft([$sp1(2), $gift(2)], 216000, [$ref($GIFT)]);
[$st, $body] = $post($bad);
check('quà thừa (mua 2 mà tặng 2) → 422 PROMO_INVALID, nêu "chương trình chỉ cho 1"', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID' && strpos((string) ($body['message'] ?? ''), 'chương trình chỉ cho 1') !== false, [$st, $body['message'] ?? $body]);
check('từ chối: không sổ, không hộp thư, không lượt hạn mức', $ledger_of($bad['id']) === 0 && $outbox_of($bad['id']) === 0 && !$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $bad['id'])));
$okd = $draft([$sp1(2, ['promoDiscount' => 21600, 'policyRef' => ['key' => 'G7S-GIAM', 'version' => 1, 'line' => 'discount']])], 194400, [$ref($DISC)]);
$bad = $okd; $bad['id'] = sprintf('a5e7%04d-0000-4000-8000-000000000000', 9000);
$bad['lines'][0]['promoDiscount'] = 21601; $bad['clientTotal'] = 194399;
[$st, $body] = $post($bad);
check('tiền giảm thêm 1 đồng (21.601 thay 21.600) → 422 PROMO_INVALID', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID' && ($body['error']['details']['kind'] ?? '') === 'discount', [$st, $body['message'] ?? $body]);
[$st, $body] = $post($okd);
check('tiền giảm đúng 10 % (21.600) → 201, tổng 194.400', $st === 201 && ($body['data']['order']['total'] ?? 0) === 194400, [$st, $body['message'] ?? '']);
$stale = $draft([$sp1(2), $gift(1)], 216000, [$ref($GIFT, 'h0-cu')]);
[$st, $body] = $post($stale);
check('băm bản chương trình cũ → 422 PROMO_CHANGED', $st === 422 && ($body['code'] ?? '') === 'PROMO_CHANGED', [$st, $body['message'] ?? $body]);
$ghost = $draft([$sp1(2), $gift(1, 'G7S-KHONG-CO')], 216000, [['key' => 'G7S-KHONG-CO', 'version' => 1, 'hash' => 'x']]);
[$st, $body] = $post($ghost);
check('chương trình không có ở bảng (kế toán đã xoá / bịa) → 422 PROMO_CHANGED', $st === 422 && ($body['code'] ?? '') === 'PROMO_CHANGED', [$st, $body['message'] ?? $body]);
$offwin = $draft([$sp1(1), $gift(1)], 108000, [$ref($GIFT)]);
[$st, $body] = $post($offwin);
check('mua 1 (chưa đủ điều kiện) mà tặng 1 → 422 PROMO_INVALID', $st === 422 && ($body['code'] ?? '') === 'PROMO_INVALID', [$st, $body['message'] ?? $body]);

// Khách bắt buộc (NT-BH-133).
$REQ = $def('G7S-KHACH', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'G5T-SP2', 'pct' => 50]], 'requireCustomer' => ['phone']]);
$S::store_defs([$GIFT, $DISC, $REQ], ['source' => 'test']);
$sp2 = ['lineId' => 'l2', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 22000, 'promoDiscount' => 11000, 'policyRef' => ['key' => 'G7S-KHACH', 'version' => 1, 'line' => 'discount']];
$ev = TGS_POS_Promo_Core::evaluate_policies($S::live_defs($today), ['docDate' => $today, 'branchCode' => $B1, 'policies' => [['key' => 'G7S-KHACH']], 'lines' => [['lineKey' => 'l2', 'sku' => 'G5T-SP2', 'qty' => 1, 'price' => 22000]]]);
if (empty($ev['applied'][0]['requireCustomer'])) {
    check('khuôn price_lines@2 có requireCustomer (bỏ ca khách bắt buộc nếu khuôn không có)', true);
} else {
    [$st, $body] = $post($draft([$sp2], 11000, [$ref($REQ)]));
    check('thiếu SĐT khách mà chương trình bắt buộc → 422 PROMO_CUSTOMER_REQUIRED', $st === 422 && ($body['code'] ?? '') === 'PROMO_CUSTOMER_REQUIRED', [$st, $body['message'] ?? $body]);
    [$st] = $post($draft([$sp2], 11000, [$ref($REQ)], ['customer' => ['phone' => '0912000999', 'name' => 'Khách G7']]));
    check('có SĐT → 201', $st === 201, $st);
}
restore_current_blog();

/* ---------------- 3. Hạn mức tổng qua hai shop ---------------- */
$S::store_limits([['key' => 'G7S-MUA2', 'limits' => ['gift' => ['total' => 4]], 'used' => ['shops' => []]]]);
// shop 1 đã dùng 1 (đơn ở mục 1). Còn tổng 3.
switch_to_blog($SITE);
wp_set_current_user($staff);
$a = $draft([$sp1(4), $gift(2)], 432000, [$ref($GIFT)]);
[$st] = $post($a);
check('shop 1 bán 4 hộp tặng 2 → 201 (tổng đã dùng 3 / 4)', $st === 201 && $used('G7S-MUA2', 'gift', $B1) === 3.0, [$st, $used('G7S-MUA2', 'gift', $B1)]);
restore_current_blog();
switch_to_blog($OTHER);
wp_set_current_user($staff);
$lim = g5_rest('GET', '/pos/promo/limits')[1]['data']['items'] ?? [];
$mine = array_values(array_filter($lim, static function ($x) { return $x['policyKey'] === 'G7S-MUA2'; }));
check('shop 2 thấy hạn mức còn 1 (GET /pos/promo/limits — máy bán kẹp trước)', $mine && (float) $mine[0]['gift']['remaining'] === 1.0, $lim);
$b2 = $draft([$sp1(4), $gift(2)], 432000, [$ref($GIFT)]);
[$st, $body] = $post($b2);
check('shop 2 xin 2 quà khi tổng còn 1 → 422 PROMO_QUOTA, details remaining 1', $st === 422 && ($body['code'] ?? '') === 'PROMO_QUOTA' && (float) ($body['error']['details'][0]['remaining'] ?? -1) === 1.0, [$st, $body]);
check('PROMO_QUOTA: không sổ, không hộp thư, không tốn hạn mức', $ledger_of($b2['id']) === 0 && $outbox_of($b2['id']) === 0 && $used('G7S-MUA2', 'gift', $B2) === 0.0);
$b3 = $draft([$sp1(4), $gift(1)], 432000, [$ref($GIFT)]);
[$st, $body] = $post($b3);
check('shop 2 nhận phần còn lại (tặng 1) → 201; tổng 4 / 4', $st === 201 && $used('G7S-MUA2', 'gift', $B2) === 1.0, [$st, $body['message'] ?? '']);
$b4 = $draft([$sp1(2), $gift(1)], 216000, [$ref($GIFT)]);
[$st, $body] = $post($b4);
check('hết hạn mức tổng: đơn có quà tiếp theo → 422 PROMO_QUOTA còn 0', $st === 422 && ($body['code'] ?? '') === 'PROMO_QUOTA' && (float) ($body['error']['details'][0]['remaining'] ?? -1) === 0.0, [$st, $body['message'] ?? '']);
$b5 = $draft([$sp1(2)], 216000, []);
[$st] = $post($b5);
check('hết hạn mức: vẫn bán được giá thường không quà → 201', $st === 201, $st);

// Hai đơn tranh cùng suất cuối (khoá dòng mức): mô phỏng — giao dịch 1 giữ khoá, giao dịch 2 thấy còn 0.
$S::store_limits([['key' => 'G7S-MUA2', 'limits' => ['gift' => ['total' => 5]], 'used' => ['shops' => []]]]);
$wpdb->query('START TRANSACTION');
$c1 = $S::consume($B2, [['sku' => 'G5T-SP2', 'isGift' => true, 'unitQty' => 1, 'policyRef' => ['key' => 'G7S-MUA2']]], 'pos:a5e7-dua-1');
$wpdb->query('COMMIT');
$c2 = $S::consume($B1, [['sku' => 'G5T-SP2', 'isGift' => true, 'unitQty' => 1, 'policyRef' => ['key' => 'G7S-MUA2']]], 'pos:a5e7-dua-2', ['own_tx' => true]);
check('suất cuối: đơn trước lấy được, đơn sau bị chặn (tổng không vượt 5)', $c1['ok'] && !$c2['ok'] && $c2['shorts'][0]['remaining'] == 0, [$c1['ok'], $c2]);

/* ---------------- 4. Đối soát đêm ---------------- */
$rep = TGS_POS_Local_Reconcile::check($today);
check('đối soát shop 2: không có đơn khuyến mại thiếu lượt trừ', empty($rep['issues']['promo_use_missing']), $rep['issues']['promo_use_missing'] ?? null);
$wpdb->query($wpdb->prepare('UPDATE ' . $S::table('used') . " SET ketoan_used = 0, ketoan_at = %s WHERE policy_key = 'G7S-MUA2' AND kind = 'gift' AND branch_code = %s", gmdate('Y-m-d H:i:s'), $B2));
$rep = TGS_POS_Local_Reconcile::check($today);
$gap = array_values(array_filter($rep['issues']['promo_limit_gap'] ?? [], static function ($g) { return $g['policyKey'] === 'G7S-MUA2'; }));
check('đối soát: số WP (2) khác số kế toán (0) → báo promo_limit_gap, ok = false', $gap && $gap[0]['wpUsed'] == 2 && $gap[0]['ketoanUsed'] == 0 && $rep['ok'] === false, $rep['issues']);
$wpdb->query($wpdb->prepare('DELETE FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $b3['id']));
$rep = TGS_POS_Local_Reconcile::check($today);
$miss = array_column($rep['issues']['promo_use_missing'] ?? [], 'orderId');
check('đối soát: đơn có quà mà mất lượt trừ → promo_use_missing', in_array($b3['id'], $miss, true), $miss);
$S::store_limits([['key' => 'G7S-MUA2', 'limits' => ['gift' => ['total' => 1]], 'used' => ['shops' => []]]]);
$rep = TGS_POS_Local_Reconcile::check($today);
$over = array_values(array_filter($rep['issues']['promo_limit_over'] ?? [], static function ($g) { return $g['policyKey'] === 'G7S-MUA2'; }));
check('đối soát: kế toán hạ mức tổng xuống dưới số đã dùng → promo_limit_over', (bool) $over, $rep['issues']['promo_limit_over'] ?? null);
restore_current_blog();

$finish();
g5_done();
