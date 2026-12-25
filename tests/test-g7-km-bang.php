<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-25 Võ Hoàng] G7 — kiểm bảng mạng khuyến mãi tại chỗ: nhận / bỏ / gỡ chương trình, sổ hạn mức, API đọc cho máy bán (đóng góp)
/**
 * Kiểm TGS_POS_Promo_Store + TGS_POS_Promo_Rest trên WordPress multisite TẠM (site 2 = shop thử, site 3 = shop khác). Mã chương trình
 * thử mang tiền tố G7T-, dọn ở cuối; shop trả về nguồn ketoan.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g7-km-bang.php     (G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 cũng chạy)
 *
 * Kiểm: khuôn bản (key / version / khuôn luật lạ / kế toán báo lỗi / ngày / tham số sai khuôn → bỏ + nhật ký); nhận thẳng chương trình
 * giảm 100 % (chỉ kiểm khuôn); ghi lại không đổi; sửa cùng bản → ghi + nhật ký; kéo KHÔNG trọn vẹn không gỡ; kéo trọn vẹn gỡ bản vắng,
 * thấy lại thì khôi phục; bản hết hiệu lực không trả máy bán; hạn mức: còn lại = min(tổng, shop), used = max(WP, kế toán); trừ hạn mức hai
 * shop → shop sau nhận phần còn lại, cùng chứng từ không trừ hai lần, phiếu BH10 không chặn; chương trình bán BH12 (ngừng / chưa giao /
 * hết / còn); REST: shop ketoan 409, thiếu nonce 403, shop local 200 + ETag, /pos/promo/limits cùng khuôn kế toán, /local-promo chỉ quản
 * trị mạng; bootstrap mang promotionsVersion; luật PHP tính được trên bản đọc từ bảng (Mua 2 SUA400 tặng 1 BINH01).
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Promo_Store')) {
    fwrite(STDERR, "Cần multisite có site $SITE và lớp TGS_POS_Promo_Store.\n");
    exit(2);
}
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";
$S = 'TGS_POS_Promo_Store';
global $wpdb;

function g7_cleanup()
{
    global $wpdb;
    if (!TGS_POS_Promo_Store::has_schema()) return;
    foreach (['defs', 'limits', 'used', 'uses', 'log'] as $n) {
        $wpdb->query("DELETE FROM " . TGS_POS_Promo_Store::table($n) . " WHERE policy_key LIKE 'G7T-%'" . ($n === 'log' ? " OR detail LIKE '%G7T-%'" : ''));
    }
    delete_site_option(TGS_POS_Promo_Store::SYNC_OPTION);
    delete_site_transient(TGS_POS_Promo_Rest::WANTED_CACHE);
}
g7_cleanup();

$today = current_time('Y-m-d');
$yesterday = gmdate('Y-m-d', strtotime($today . ' -1 day'));
$def = static function ($key, $rc, $params, array $over = []) use ($today) {
    return array_merge(['policyKey' => $key, 'policyId' => 'ban-hang:' . $key, 'version' => 1, 'ruleContract' => $rc, 'ownerModule' => 'ban-hang', 'store' => 'inline',
        'scope' => new stdClass(), 'effectiveFrom' => $today, 'effectiveTo' => null, 'contentHash' => 'h-' . $key, 'params' => $params], $over);
};
$mua2 = ['buy' => ['items' => [['sku' => 'SUA400', 'qty' => 2]], 'mode' => 'each'], 'get' => ['options' => [['sku' => 'BINH01', 'qty' => 1]], 'choose' => 1], 'repeat' => true];

/* ---------------- khuôn bản ---------------- */
[$d, $why] = $S::check_def($def('G7T-A', 'sale.promo.buy_x_get_y@2', $mua2));
check('khuôn: bản đúng được nhận', $d !== null && $d['policy_key'] === 'G7T-A', $why);
$bad = [
    'key sai' => $def('G7T A!', 'sale.promo.buy_x_get_y@2', $mua2),
    'version 0' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', $mua2, ['version' => 0]),
    'version chuỗi' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', $mua2, ['version' => '1']),
    'khuôn luật lạ' => $def('G7T-B', 'sale.promo.khong_co@9', $mua2),
    'kế toán báo lỗi' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', $mua2, ['problem' => 'nội dung không đúng khuôn của Rule Contract']),
    'ngày sai' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', $mua2, ['effectiveTo' => '2026-02-30']),
    'tham số sai khuôn' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', ['buy' => ['items' => [], 'mode' => 'each']]),
    'không có nội dung' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', null),
    'thiếu băm' => $def('G7T-B', 'sale.promo.buy_x_get_y@2', $mua2, ['contentHash' => '']),
];
foreach ($bad as $name => $raw) {
    [$x, $why] = $S::check_def($raw);
    check("khuôn: bỏ bản $name", $x === null && $why !== '', $why);
}
// Quyết định 3: nhận thẳng — giảm 100 % đúng khuôn vẫn nhận (không duyệt theo ngưỡng).
[$x] = $S::check_def($def('G7T-FREE', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'SUA400', 'pct' => 100]]]));
check('cổng nhận thẳng: chương trình giảm 100 % đúng khuôn vẫn nhận', $x !== null);

/* ---------------- ghi bản ---------------- */
$items = [
    $def('G7T-A', 'sale.promo.buy_x_get_y@2', $mua2),
    $def('G7T-B', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'SUA900', 'pct' => 10]]], ['effectiveTo' => gmdate('Y-m-d', strtotime($today . ' +30 day'))]),
    $def('G7T-OLD', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'SUA900', 'pct' => 5]]], ['effectiveFrom' => '2026-01-01', 'effectiveTo' => $yesterday]),
    $def('G7T-BAD', 'sale.promo.khong_co@9', $mua2),
];
$r = $S::store_defs($items, ['complete' => false, 'source' => 'test']);
check('ghi bản: 3 nhận, 1 bỏ', $r['stored'] === 3 && $r['rejected'] === 1, $r);
$log = $wpdb->get_row("SELECT * FROM " . $S::table('log') . " WHERE event = 'reject' AND policy_key = 'G7T-BAD' ORDER BY log_id DESC LIMIT 1", ARRAY_A);
check('ghi bản: bản bỏ có nhật ký kèm lý do', $log && strpos((string) $log['detail'], 'khuôn luật') !== false, $log);
$r = $S::store_defs($items, ['complete' => false]);
check('ghi lại y nguyên: không đổi', $r['stored'] === 0 && $r['unchanged'] === 3 && $r['changed'] === 0, $r);
$live = $S::live_defs($today);
$keys = array_map(static function ($d) { return $d['policyKey'] . '@' . $d['version']; }, array_values(array_filter($live, static function ($d) { return strpos($d['policyKey'], 'G7T-') === 0; })));
check('máy bán chỉ thấy bản còn hiệu lực (bỏ bản hết hạn hôm qua)', $keys === ['G7T-A@1', 'G7T-B@1'], $keys);
$a = array_values(array_filter($live, static function ($d) { return $d['policyKey'] === 'G7T-A'; }))[0];
check('bản đọc từ bảng giữ đối tượng JSON (scope {} không thành [])', $a['scope'] instanceof stdClass && is_object($a['params']), $a);
$v1 = $S::version($today);

$items2 = $items;
$items2[1] = $def('G7T-B', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'SUA900', 'pct' => 15]]], ['contentHash' => 'h-G7T-B-2', 'effectiveTo' => $items[1]['effectiveTo']]);
$r = $S::store_defs($items2, ['complete' => false]);
check('sửa nội dung cùng bản ở kế toán: ghi đè + nhật ký change', $r['changed'] === 1 && (int) $wpdb->get_var("SELECT COUNT(*) FROM " . $S::table('log') . " WHERE event = 'change' AND policy_key = 'G7T-B'") === 1, $r);
check('phiên bản bộ chương trình đổi khi nội dung đổi', $S::version($today) !== $v1 && strpos($S::version($today), 'g7-') === 0);

// Kế toán sập / lần kéo hỏng một nửa: không trọn vẹn → không gỡ gì (chương trình chạy tới ngày kết thúc của nó).
$r = $S::store_defs([$items2[0]], ['complete' => false]);
check('kéo không trọn vẹn: không gỡ bản vắng', $r['removed'] === 0 && count(array_filter($S::live_defs($today), static function ($d) { return $d['policyKey'] === 'G7T-B'; })) === 1, $r);
$others = array_values(array_filter($S::live_defs($today), static function ($d) { return strpos($d['policyKey'], 'G7T-') !== 0; }));
$r = $S::store_defs(array_merge([$items2[0]], $others), ['complete' => true]);
check('kéo trọn vẹn: gỡ bản kế toán đã xoá (G7T-B, G7T-OLD)', $r['removed'] >= 2 && !array_filter($S::live_defs($today), static function ($d) { return $d['policyKey'] === 'G7T-B'; }), $r);
$r = $S::store_defs(array_merge($items2, $others), ['complete' => true]);
check('thấy lại ở lần kéo sau: khôi phục', $r['restored'] >= 1 && count(array_filter($S::live_defs($today), static function ($d) { return $d['policyKey'] === 'G7T-B'; })) === 1, $r);

/* ---------------- luật PHP trên bản đọc từ bảng ---------------- */
$out = TGS_POS_Promo_Core::evaluate_policies($S::live_defs($today), ['docDate' => $today, 'branchCode' => 'CN01', 'lines' => [['lineKey' => 'l1', 'sku' => 'SUA400', 'qty' => 4, 'price' => 216000]]]);
$g = array_values(array_filter($out['gifts'], static function ($x) { return ($x['policyRef']['key'] ?? '') === 'G7T-A'; }));
check('luật PHP trên bản đã kéo: mua 4 SUA400 → tặng 2 BINH01', $g && $g[0]['sku'] === 'BINH01' && (float) $g[0]['qty'] === 2.0, $out['gifts']);

/* ---------------- hạn mức số lượng ---------------- */
switch_to_blog($SITE);
$B1 = TGS_POS_Local_Api::branch_code() ?: 'G7S2';
restore_current_blog();
switch_to_blog($OTHER);
$B2 = TGS_POS_Local_Api::branch_code() ?: 'G7S3';
restore_current_blog();
if ($B1 === $B2) $B2 = $B1 . 'X';
$lim = [['key' => 'G7T-A', 'limits' => ['gift' => ['total' => 10, 'perShop' => 6]], 'used' => ['total' => ['gift' => 1, 'discountQty' => 0], 'shops' => [['branch' => $B1, 'gift' => 1, 'discountQty' => 0]]]]];
$r = $S::store_limits($lim, ['complete' => false]);
check('hạn mức: nhận mức tổng 10 / mỗi shop 6', $r['keys'] === 1, $r);
$lf = array_values(array_filter($S::limits_for($B1), static function ($x) { return $x['policyKey'] === 'G7T-A'; }));
check('còn lại shop 1 = min(10 − 1, 6 − 1) = 5', $lf && (float) $lf[0]['gift']['remaining'] === 5.0 && $lf[0]['discountQty']['remaining'] === null, $lf);

$gift = static function ($qty) { return [['lineId' => 'g', 'sku' => 'BINH01', 'isGift' => true, 'unitQty' => $qty, 'unitRatio' => 1, 'policyRef' => ['key' => 'G7T-A', 'version' => 1, 'line' => 'gift']]]; };
$wpdb->query('START TRANSACTION');
$c1 = $S::consume($B1, $gift(5), 'G7T-don-1', ['source' => 'pos']);
$wpdb->query('COMMIT');
check('shop 1 tặng 5 (đúng phần còn lại): trừ được', $c1['ok'] && !$c1['shorts'], $c1);
$wpdb->query('START TRANSACTION');
$c2 = $S::consume($B2, $gift(5), 'G7T-don-2', ['source' => 'pos']);
$wpdb->query('ROLLBACK');
check('shop 2 xin 5 khi tổng chỉ còn 4: từ chối kèm remaining 4', !$c2['ok'] && $c2['shorts'][0]['remaining'] == 4 && $c2['shorts'][0]['need'] == 5 && $c2['shorts'][0]['kind'] === 'gift', $c2);
check('câu báo như Core', strpos($S::short_message($c2['shorts'], $B2), 'G7T-A — SL quà tặng còn 4, đơn 5') !== false, $S::short_message($c2['shorts'], $B2));
$wpdb->query('START TRANSACTION');
$c3 = $S::consume($B2, $gift(4), 'G7T-don-3', ['source' => 'pos']);
$wpdb->query('COMMIT');
check('shop 2 nhận phần còn lại (4): trừ được', $c3['ok'], $c3);
$c4 = $S::consume($B2, $gift(4), 'G7T-don-3', ['own_tx' => true]);
check('cùng chứng từ gửi lại: không trừ hai lần', $c4['ok'] && !empty($c4['already']));
$lf = array_values(array_filter($S::limits_for($B2), static function ($x) { return $x['policyKey'] === 'G7T-A'; }));
check('hết hạn mức tổng: còn lại 0', $lf && (float) $lf[0]['gift']['remaining'] === 0.0, $lf);

// Đồng bộ: used = max(WP, kế toán) từng shop.
$S::store_limits([['key' => 'G7T-A', 'limits' => ['gift' => ['total' => 10, 'perShop' => 6]], 'used' => ['shops' => [['branch' => $B1, 'gift' => 3, 'discountQty' => 0], ['branch' => $B2, 'gift' => 7, 'discountQty' => 0]]]]]);
$u1 = (float) $wpdb->get_var($wpdb->prepare("SELECT used FROM " . $S::table('used') . " WHERE policy_key = 'G7T-A' AND kind = 'gift' AND branch_code = %s", $B1));
$u2 = (float) $wpdb->get_var($wpdb->prepare("SELECT used FROM " . $S::table('used') . " WHERE policy_key = 'G7T-A' AND kind = 'gift' AND branch_code = %s", $B2));
$k1 = (float) $wpdb->get_var($wpdb->prepare("SELECT ketoan_used FROM " . $S::table('used') . " WHERE policy_key = 'G7T-A' AND kind = 'gift' AND branch_code = %s", $B1));
check('đồng bộ: WP cao hơn kế toán giữ WP (6 > 3), kế toán cao hơn lấy kế toán (7 > 4)', $u1 === 6.0 && $u2 === 7.0 && $k1 === 3.0, [$u1, $u2, $k1]);

// Phiếu BH10 (kế toán lập, đã bán thật): không chặn, ghi nhật ký vượt.
$bh = tgs_pos_promo_consume_doc($B1, [['sku' => 'BINH01', 'isGift' => true, 'qty' => 2, 'policyRef' => ['key' => 'G7T-A']]], 'BH10-G7T-1');
check('phiếu BH10 vượt hạn mức: vẫn trừ (force) + có phần vượt', $bh['ok'] && $bh['shorts'], $bh);
check('phiếu BH10: nhật ký over', (int) $wpdb->get_var("SELECT COUNT(*) FROM " . $S::table('log') . " WHERE event = 'over' AND detail LIKE '%BH10-G7T-1%'") === 1);
$bh2 = tgs_pos_promo_consume_doc($B1, [['sku' => 'BINH01', 'isGift' => true, 'qty' => 2, 'policyRef' => ['key' => 'G7T-A']]], 'BH10-G7T-1');
check('phiếu BH10 quét lại: không trừ hai lần', !empty($bh2['already']));

// Hàng được giảm: promoQty hoặc cả dòng.
$q = $S::qty_uses([
    ['sku' => 'X', 'unitQty' => 2, 'unitRatio' => 12, 'promoDiscount' => 1000, 'policyRef' => ['key' => 'K1']],
    ['sku' => 'Y', 'unitQty' => 5, 'unitRatio' => 1, 'promoDiscount' => 1000, 'promoQty' => 3, 'policyRef' => ['key' => 'K1']],
    ['sku' => 'Z', 'unitQty' => 1, 'isGift' => true, 'unitRatio' => 6, 'policyRef' => ['key' => 'K2']],
]);
check('đếm số lượng như Core (ĐVT nhỏ nhất, promoQty)', $q['K1']['discountQty'] == 27 && $q['K2']['gift'] == 6, $q);

/* ---------------- chương trình bán BH12 ---------------- */
$prog = $def('G7T-CT', 'sale.program.gift@1', ['sku' => 'SUA400', 'buyQty' => 2, 'giftSku' => 'BINH01', 'giftQty' => 1], ['store' => 'module']);
$S::store_defs(array_merge($items2, [$prog], $others), ['complete' => false]);
$av = $S::availability_for($B1);
check('BH12 chưa kéo hạn mức: bỏ qua "không còn trong BH12"', ($av['G7T-CT']['skip'] ?? '') === 'chương trình bán không còn trong BH12', $av);
$S::store_programs([['program_code' => 'G7T-CT', 'branch_code' => $B1, 'quota_qty' => 3, 'used_qty' => 1, 'active' => true]]);
$av = $S::availability_for($B1);
check('BH12 còn hạn mức: info quota (3, đã dùng 1, còn 2)', ($av['G7T-CT']['info']['quota']['remaining'] ?? null) == 2, $av);
$av2 = $S::availability_for($B2);
check('BH12 shop không được giao: bỏ qua', strpos($av2['G7T-CT']['skip'] ?? '', 'không được giao hạn mức') !== false, $av2);
$wpdb->query('START TRANSACTION');
$S::consume($B1, [['sku' => 'BINH01', 'isGift' => true, 'unitQty' => 2, 'policyRef' => ['key' => 'G7T-CT']]], 'G7T-don-ct', ['source' => 'pos']);
$wpdb->query('COMMIT');
$av = $S::availability_for($B1);
check('BH12 bán hết hạn mức: bỏ qua "đã hết hạn mức … (đã dùng 3 / 3)"', ($av['G7T-CT']['skip'] ?? '') === "cửa hàng {$B1} đã hết hạn mức chương trình G7T-CT (đã dùng 3 / 3)", $av);
$S::store_programs([['program_code' => 'G7T-CT', 'branch_code' => $B1, 'quota_qty' => 10, 'used_qty' => 0, 'active' => false]]);
$av = $S::availability_for($B1);
check('BH12 ngừng: bỏ qua', ($av['G7T-CT']['skip'] ?? '') === 'chương trình G7T-CT đã ngừng', $av);

/* ---------------- REST ---------------- */
$staff = g5_user('g7_staff', [$SITE => 'tmd_pos_user']);
$boss = g5_user('g7_boss', [$SITE => 'administrator']);
switch_to_blog($SITE);
g5_mode($SITE, 'ketoan');
wp_set_current_user($staff);
[$st, $body] = g5_rest('GET', '/pos/promotions');
check('REST shop ketoan: 409 POS_SOURCE_KETOAN', $st === 409 && ($body['code'] ?? '') === 'POS_SOURCE_KETOAN', [$st, $body]);
g5_mode($SITE, 'local');
[$st] = g5_rest('GET', '/pos/promotions', null, [], false);
check('REST thiếu nonce: 403', $st === 403, $st);
[$st, $body, $h] = g5_rest('GET', '/pos/promotions');
$ks = array_map(static function ($d) { return $d['policyKey']; }, $body['data']['items'] ?? []);
check('REST shop local: 200, có G7T-A / G7T-B / G7T-CT, ETag = version', $st === 200 && in_array('G7T-A', $ks, true) && in_array('G7T-CT', $ks, true) && !in_array('G7T-OLD', $ks, true) && ($h['ETag'] ?? '') === '"' . $body['data']['version'] . '"', [$st, $ks, $h]);
check('REST: availability của BH12 + limits theo shop', isset($body['data']['availability']['G7T-CT']) && is_array($body['data']['limits']), $body['data']['availability'] ?? null);
[$st, $body] = g5_rest('GET', '/pos/promo/limits');
$lf = array_values(array_filter($body['data']['items'] ?? [], static function ($x) { return $x['policyKey'] === 'G7T-A'; }));
check('REST /pos/promo/limits: khuôn { items: [{ policyKey, gift: { remaining }, discountQty: { remaining } }] }', $st === 200 && $lf && array_key_exists('remaining', $lf[0]['gift']), $body);
[$st, $body] = g5_rest('GET', '/pos/bootstrap', ['branch' => $B1]);
check('bootstrap shop local: promotionsVersion = phiên bản bộ chương trình', $st === 200 && ($body['data']['promotionsVersion'] ?? '') === $S::version() && ($body['data']['sources']['promo'] ?? '') === 'g7', [$st, $body['data']['promotionsVersion'] ?? null, $body['data']['sources'] ?? null]);
[$st] = g5_rest('GET', '/local-promo');
check('REST /local-promo: thu ngân 403', $st === 403, $st);
wp_set_current_user($boss);
[$st] = g5_rest('GET', '/local-promo');
check('REST /local-promo: quản trị shop (không phải quản trị mạng) 403', $st === 403, $st);
$super = get_super_admins();
$su = $super ? get_user_by('login', $super[0]) : null;
if ($su) {
    wp_set_current_user($su->ID);
    [$st, $body] = g5_rest('GET', '/local-promo');
    check('REST /local-promo: quản trị mạng 200 + nhật ký', $st === 200 && !empty($body['data']['schema']) && is_array($body['data']['log']), [$st]);
}
delete_site_transient(TGS_POS_Promo_Rest::WANTED_CACHE);
check('tgs_pos_promo_wanted: có shop local → đáng kéo', tgs_pos_promo_wanted() === true);
g5_mode($SITE, 'ketoan');
restore_current_blog();
delete_site_transient(TGS_POS_Promo_Rest::WANTED_CACHE);

g7_cleanup();
g5_done();
