<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-30 Võ Hoàng] G7 — kiểm bill Z + hạn mức lượt theo shop + hai đơn tranh suất / lượt cuối của shop nguồn `local` (đóng góp)
/**
 * Kiểm POST /tgs-pos/v1/pos/orders của shop `local` (TGS_POS_Local_Orders + TGS_POS_Bill_Z + TGS_POS_Promo_Store) trên WordPress multisite
 * TẠM: site 2 = shop thử, site 3 = shop thứ hai. Mã chương trình G7Z-*, id đơn a5e8…, dọn ở cuối; hai shop trả về nguồn cũ.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g7-bill-z-luot.php      (G5_BRIDGE_OFF=1 = tắt cầu nối)
 *
 * 1. Bill Z như kế toán NT-BH-127 / 019: quà của chương trình bỏ tích Xuất VAT → tách bill Z (mã <số>Z, phiếu zsale + zexport ở sổ), máy
 *    không gửi cờ vẫn tách; cờ xuatVat máy gửi bị bỏ (WP tính lại từ chương trình); hàng bán bỏ tích → không lên hoá đơn, không tách; bill Z
 *    dòng còn thu tiền → BILLZ_ONLY_GIFT; chế độ BH17 'any' (cầu nối kéo) ghi / đọc; trả hàng thấy dòng quà Z.
 * 2. Hạn mức lượt NT-BH-025 theo shop: GET /pos/promo/quota; hết lượt → 422 PROMO_QUOTA [{ key, quota, used }], không sổ / hộp thư / lượt;
 *    số kế toán đếm (ketoan_used) cộng đơn WP sau lần kéo; trả lượt khi huỷ; phiếu BH10 quét về đếm lượt; shop khác không bị tính; đối soát.
 * 3. Hai đơn gửi CÙNG LÚC qua REST (hai tiến trình PHP riêng) tranh lượt cuối / suất quà cuối: đúng một đơn được, đơn kia nhận PROMO_QUOTA
 *    (phần còn lại); gửi lại cùng đơn theo phần còn lại → được, cùng số phiếu đã ghi (không bỏ số); đơn bỏ hẳn → đối soát báo code_no_order.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !get_site($OTHER) || !class_exists('TGS_POS_Bill_Z') || !class_exists('TGS_POS_Promo_Store')) {
    fwrite(STDERR, "Cần multisite có site $SITE, $OTHER và lớp TGS_POS_Bill_Z / TGS_POS_Promo_Store.\n");
    exit(2);
}
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";
global $wpdb;
$S = 'TGS_POS_Promo_Store';

/* ---------------- dữ liệu thử ---------------- */
$staff = g5_user('g7z_staff', [$SITE => 'tmd_pos_user', $OTHER => 'tmd_pos_user']);
$orig = [];
foreach ([$SITE, $OTHER] as $b) $orig[$b] = ['mode' => TGS_POS_Site::opt($b, 'tgs_pos_source_mode', null), 'branch' => get_blog_option($b, 'tgs_pos_branch_code', null)];
$orig_mode = get_site_option(TGS_POS_Bill_Z::MODE_OPTION, null);
$promo_cleanup = static function () use ($wpdb, $S) {
    $S::ensure_schema();
    foreach (['defs', 'limits', 'used', 'uses', 'log', 'quota'] as $n) $wpdb->query('DELETE FROM ' . $S::table($n) . " WHERE policy_key LIKE 'G7Z-%'" . ($n === 'log' ? " OR detail LIKE '%G7Z-%' OR detail LIKE '%a5e8%'" : ''));
    $wpdb->query('DELETE FROM ' . $S::table('uses') . " WHERE ref_id LIKE 'pos:a5e8%' OR ref_id LIKE 'bh10:G7Z%'");
};
$more_stock = static function () use ($wpdb) {
    $p = $wpdb->prefix;
    $now = current_time('mysql');
    $wpdb->insert("{$p}local_ledger", ['local_ledger_code' => 'G5T-N7Z', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $nid = (int) $wpdb->insert_id;
    foreach ([['G5T-SP1', 200], ['G5T-SP2', 100]] as [$sku, $qty]) {
        $wpdb->insert("{$p}local_ledger_item", ['local_ledger_id' => $nid, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
};
$finish = static function () use ($SITE, $OTHER, $orig, $promo_cleanup, $orig_mode) {
    foreach ([$OTHER, $SITE] as $b) {
        switch_to_blog($b);
        g5_cleanup_shop();
        $orig[$b]['mode'] === null ? TGS_POS_Site::del($b, 'tgs_pos_source_mode') : TGS_POS_Site::set($b, 'tgs_pos_source_mode', $orig[$b]['mode']);
        $orig[$b]['branch'] === null ? delete_option('tgs_pos_branch_code') : update_option('tgs_pos_branch_code', $orig[$b]['branch']);
        restore_current_blog();
    }
    $promo_cleanup();
    $orig_mode === null ? delete_site_option(TGS_POS_Bill_Z::MODE_OPTION) : update_site_option(TGS_POS_Bill_Z::MODE_OPTION, $orig_mode);
};
foreach ([$OTHER, $SITE] as $b) { switch_to_blog($b); g5_cleanup_shop(); restore_current_blog(); }
$promo_cleanup();
delete_site_option(TGS_POS_Bill_Z::MODE_OPTION);

switch_to_blog($SITE);
g5_seed_shop($SITE);
$more_stock();
g5_mode($SITE, 'local');
$B1 = TGS_POS_Local_Api::branch_code();
restore_current_blog();
switch_to_blog($OTHER);
$more_stock();
g5_mode($OTHER, 'local');
$B2 = TGS_POS_Local_Api::branch_code();
if ($B2 === '' || $B2 === $B1) { update_option('tgs_pos_branch_code', 'G7Z3'); $B2 = TGS_POS_Local_Api::branch_code(); }
restore_current_blog();
check("hai shop local, hai mã chi nhánh khác nhau ($B1 / $B2)", $B1 !== '' && $B2 !== '' && $B1 !== $B2, [$B1, $B2]);

$today = TGS_POS_Local_Api::today();
$def = static function ($key, $rc, $params) use ($today) {
    return ['policyKey' => $key, 'policyId' => 'ban-hang:' . $key, 'version' => 1, 'ruleContract' => $rc, 'ownerModule' => 'ban-hang', 'store' => 'inline',
        'scope' => new stdClass(), 'effectiveFrom' => $today, 'effectiveTo' => null, 'contentHash' => 'h1-' . $key, 'params' => $params];
};
$buy2 = ['buy' => ['items' => [['sku' => 'G5T-SP1', 'qty' => 2]], 'mode' => 'each'], 'get' => ['options' => [['sku' => 'G5T-SP2', 'qty' => 1]], 'choose' => 1], 'repeat' => true];
$ZQ = $def('G7Z-QUAZ', 'sale.promo.buy_x_get_y@2', $buy2 + ['noVatGifts' => ['G5T-SP2']]);   // quà bỏ tích Xuất VAT → bill Z
$VQ = $def('G7Z-QUAV', 'sale.promo.buy_x_get_y@2', $buy2);                                   // quà thường (lên hoá đơn)
$HK = $def('G7Z-HANGK', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'G5T-SP1', 'pct' => 10]], 'noVatItems' => ['G5T-SP1']]);
$LU = $def('G7Z-LUOT', 'sale.promo.price_lines@2', ['lines' => [['sku' => 'G5T-SP1', 'pct' => 10]]]);
$r = $S::store_defs([$ZQ, $VQ, $HK, $LU], ['source' => 'test']);
check('chương trình đã kéo về bảng mạng', $r['stored'] + $r['unchanged'] + $r['changed'] === 4, $r);

$n = 0;
$id_of = static function ($k) { return sprintf('a5e8%04d-0000-4000-8000-000000000000', $k); };
$draft = static function (array $lines, $total, array $refs, array $over = []) use (&$n, $id_of) {
    $n++;
    return g5_draft(0, array_merge(['id' => $id_of($n), 'lines' => $lines, 'clientTotal' => $total, 'policyRefs' => $refs, 'payment' => ['mode' => 'cash', 'cashGiven' => 2000000]], $over));
};
$sp1 = static function ($qty, array $over = []) { return array_merge(['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 108000], $over); };
$gift = static function ($qty, $key, array $over = []) { return array_merge(['lineId' => 'g1', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => $qty, 'clientUnitPrice' => 0, 'isGift' => true, 'giftKey' => "core:$key:G5T-SP2", 'policyRef' => ['key' => $key, 'version' => 1, 'line' => 'gift']], $over); };
$disc = static function ($qty, $key) { return ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => $qty, 'clientUnitPrice' => 108000, 'promoDiscount' => (int) round($qty * 10800), 'policyRef' => ['key' => $key, 'version' => 1, 'line' => 'discount']]; };
$ref = static function ($d) { return ['key' => $d['policyKey'], 'version' => $d['version'], 'hash' => $d['contentHash']]; };
$post = static function ($d) { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-G7Z']); };
$ledger_of = static function ($id) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $id)); };
$doc_code = static function ($code, $type) use ($wpdb) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_code = %s AND local_ledger_type = %d AND (is_deleted = 0 OR is_deleted IS NULL)", $code, $type)); };
$outbox_of = static function ($id) use ($wpdb) { return TGS_POS_Local_Api::has_table('outbox') ? (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE ref_id = %s', $id)) : 0; };
$uses_of = static function ($id) use ($wpdb, $S) { return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $S::table('uses') . ' WHERE ref_id = %s', 'pos:' . $id)); };
$code_of = static function ($id) { return TGS_POS_Local_Api::has_table('code_uses') ? TGS_POS_Local_Sequence::code_of_order($id) : null; };

/* ---------------- 1. Bill Z ---------------- */
switch_to_blog($SITE);
wp_set_current_user($staff);
$d = $draft([$sp1(2), $gift(1, 'G7Z-QUAZ')], 216000, [$ref($ZQ)]);
[$st, $body] = $post($d);
$o = $body['data']['order'] ?? [];
check('quà chương trình bỏ tích Xuất VAT, máy KHÔNG gửi cờ Z → 201', $st === 201, "$st " . substr(wp_json_encode($body, JSON_UNESCAPED_UNICODE), 0, 600));
$zl = $o['zBill']['lines'] ?? [];
check('đơn tách bill Z: bill chính chỉ SP1, bill Z mã <số>Z mang quà SP2 zBill', count($o['lines'] ?? []) === 1 && ($o['lines'][0]['sku'] ?? '') === 'G5T-SP1'
    && ($o['zBill']['code'] ?? '') === ($o['code'] ?? '?') . 'Z' && count($zl) === 1 && $zl[0]['sku'] === 'G5T-SP2' && !empty($zl[0]['zBill']) && ($zl[0]['policyRef']['key'] ?? '') === 'G7Z-QUAZ', $o);
check('tổng tiền không đổi (216.000), quà Z không lên thuế (sendTax false)', ($o['total'] ?? 0) === 216000 && isset($zl[0]) && $zl[0]['sendTax'] === false, [$o['total'] ?? null, $zl]);
check('sổ: phiếu bán Z (loại 10) + phiếu xuất Z, mã <số>Z', $doc_code(($o['code'] ?? '?') . 'Z', 10) === 1 && $ledger_of($d['id']) >= 4, [$doc_code(($o['code'] ?? '?') . 'Z', 10), $ledger_of($d['id'])]);
$box = TGS_POS_Local_Api::has_table('outbox') ? json_decode((string) $wpdb->get_var($wpdb->prepare('SELECT payload FROM ' . TGS_POS_Local_Api::table('outbox') . ' WHERE ref_id = %s', $d['id'])), true) : null;
$zout = array_values(array_filter((array) ($box['draft']['lines'] ?? []), static function ($l) { return !empty($l['zBill']); }));
check('hộp thư gửi kế toán: nháp mang dòng quà zBill (kế toán tách như máy gửi)', count($zout) === 1 && $zout[0]['sku'] === 'G5T-SP2', $box['draft']['lines'] ?? $box);
$ret = g5_rest('GET', '/pos/orders/' . $d['id'] . '/returnable');
$rl = array_values(array_filter((array) ($ret[1]['data']['lines'] ?? []), static function ($l) { return ($l['sku'] ?? '') === 'G5T-SP2'; }));
check('trả hàng: phần còn trả được có dòng quà Z (SP2)', $ret[0] === 200 && count($rl) === 1, [$ret[0], $ret[1]['data']['lines'] ?? $ret[1]]);

$d = $draft([$sp1(2), $gift(1, 'G7Z-QUAV', ['xuatVat' => false])], 216000, [$ref($VQ)]);
[$st, $body] = $post($d);
$o = $body['data']['order'] ?? [];
check('quà thường mà máy gửi xuatVat false → bỏ cờ máy, quà lên bill chính, không bill Z', $st === 201 && empty($o['zBill']) && count($o['lines'] ?? []) === 2, [$st, $o]);

$d = $draft([$disc(2, 'G7Z-HANGK')], 194400, [$ref($HK)]);
[$st, $body] = $post($d);
$o = $body['data']['order'] ?? [];
check('hàng bán chương trình bỏ tích Xuất VAT → 201, không tách Z (bill Z phải 0đ), dòng không lên hoá đơn', $st === 201 && empty($o['zBill']) && ($o['lines'][0]['sendTax'] ?? null) === false && ($o['lines'][0]['xuatVat'] ?? null) === false, [$st, $o['lines'] ?? $body]);
$d = $draft([$sp1(2, ['zBill' => true])], 216000, []);
[$st, $body] = $post($d);
check('bill Z dòng còn thu tiền → 422 BILLZ_ONLY_GIFT, không ghi sổ', $st === 422 && ($body['code'] ?? '') === 'BILLZ_ONLY_GIFT' && $ledger_of($d['id']) === 0, [$st, $body['code'] ?? $body]);
check('chế độ bill Z chưa kéo = gift_only; cầu nối ghi any → any; giá trị lạ bị bỏ', TGS_POS_Bill_Z::mode() === 'gift_only'
    && tgs_pos_store_bill_z_mode('any') && TGS_POS_Bill_Z::mode() === 'any' && !tgs_pos_store_bill_z_mode('lung-tung') && TGS_POS_Bill_Z::mode() === 'any');
$d = $draft([$sp1(2, ['zBill' => true])], 216000, []);
[$st, $body] = $post($d);
check('BH17 "bill Z nhận mọi dòng" (any): dòng thu tiền gắn Z → 201', $st === 201, [$st, $body['message'] ?? '']);
delete_site_option(TGS_POS_Bill_Z::MODE_OPTION);

/* ---------------- 2. Hạn mức lượt theo shop ---------------- */
$lb = tgs_pos_promo_local_branches();
$lk = tgs_pos_promo_live_keys();
check('hàm cho cầu nối: mã chi nhánh các shop local + mã chương trình đang chạy', in_array($B1, $lb, true) && in_array($B2, $lb, true) && !array_diff(['G7Z-HANGK', 'G7Z-LUOT', 'G7Z-QUAV', 'G7Z-QUAZ'], $lk), [$lb, $lk]);
$q = tgs_pos_promo_store_quotas($B1, [['key' => 'G7Z-LUOT', 'quota' => 2, 'used' => 0, 'left' => 2]], ['keys' => ['G7Z-LUOT', 'G7Z-QUAZ']]);
check('cầu nối ghi hạn mức lượt của shop 1 (2 lượt)', $q['keys'] === 1 && $q['rejected'] === 0, $q);
check('khuôn sai bị bỏ (lượt âm / lẻ / mã lạ)', tgs_pos_promo_store_quotas($B1, [['key' => 'G7Z-X', 'quota' => -1, 'used' => 0], ['key' => 'G7Z-Y', 'quota' => 1.5, 'used' => 0], ['key' => 'có dấu', 'quota' => 1, 'used' => 0]])['rejected'] === 3);
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7Z-LUOT,G7Z-QUAZ']);
check('GET /pos/promo/quota: chỉ mã có hạn mức, còn 2 / 2', $st === 200 && ($body['data']['branch'] ?? '') === $B1 && ($body['data']['items'] ?? null) === [['key' => 'G7Z-LUOT', 'quota' => 2, 'used' => 0, 'left' => 2]], [$st, $body]);
$okids = [];
foreach ([1, 2] as $i) {
    $d = $draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]);
    [$st] = $post($d);
    $okids[] = $d['id'];
    check("đơn lượt $i / 2 → 201", $st === 201, $st);
}
$d = $draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]);
[$st, $body] = $post($d);
check('lượt thứ 3 → 422 PROMO_QUOTA, details [{ key, quota 2, used 2 }], câu như kế toán', $st === 422 && ($body['code'] ?? '') === 'PROMO_QUOTA'
    && ($body['error']['details'] ?? null) === [['key' => 'G7Z-LUOT', 'quota' => 2, 'used' => 2]]
    && strpos((string) ($body['message'] ?? ''), "hết lượt ở $B1: G7Z-LUOT (đã dùng 2/2)") !== false, [$st, $body]);
check('hết lượt: không sổ, không hộp thư, không lượt, không số phiếu (chặn trước khi cấp số)', $ledger_of($d['id']) === 0 && $outbox_of($d['id']) === 0 && $uses_of($d['id']) === 0 && $code_of($d['id']) === null);
[$st] = $post($draft([$sp1(1)], 108000, []));
check('hết lượt: vẫn bán giá thường → 201', $st === 201, $st);
$S::release('pos:' . $okids[0]);
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7Z-LUOT']);
check('trả lượt của một đơn (huỷ) → còn 1', ($body['data']['items'][0]['left'] ?? -1) === 1, $body);
tgs_pos_promo_consume_doc($B1, [['policyRef' => ['key' => 'G7Z-LUOT'], 'qty' => 1, 'discount' => 10800]], 'G7Z-PB1');
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7Z-LUOT']);
check('phiếu bán BH10 kế toán lập (quét về) đếm lượt như kế toán → còn 0', ($body['data']['items'][0]['used'] ?? -1) === 2 && ($body['data']['items'][0]['left'] ?? -1) === 0, $body);
tgs_pos_promo_store_quotas($B1, [['key' => 'G7Z-LUOT', 'quota' => 6, 'used' => 5]], ['keys' => ['G7Z-LUOT']]);
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7Z-LUOT']);
check('kế toán đếm 5 (gồm đơn trước khi chuyển local) > WP đếm 2 → dùng 5, còn 1', ($body['data']['items'][0]['used'] ?? -1) === 5 && ($body['data']['items'][0]['left'] ?? -1) === 1, $body);
// Lần kéo ghi giờ ketoan_at = bây giờ; đơn WP ghi SAU lần kéo (giây sau) cộng thêm.
sleep(1);
$d = $draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]);
[$st] = $post($d);
check('đơn lượt cuối sau lần kéo → 201', $st === 201, $st);
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7Z-LUOT']);
check('dùng = kế toán 5 + đơn WP sau lần kéo 1 = 6 / 6', ($body['data']['items'][0]['used'] ?? -1) === 6, $body);
[$st, $body] = $post($draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]));
check('→ đơn tiếp theo hết lượt (6/6)', $st === 422 && ($body['error']['details'][0]['used'] ?? -1) === 6, [$st, $body['message'] ?? '']);
$rep = TGS_POS_Local_Reconcile::check($today);
check('đối soát: WP đếm 3 lượt + 1 sau lần kéo ≠ kế toán — chưa báo lệch khi còn đơn WP mới sau lần kéo', empty($rep['issues']['promo_quota_gap']), $rep['issues']['promo_quota_gap'] ?? null);
tgs_pos_promo_store_quotas($B1, [['key' => 'G7Z-LUOT', 'quota' => 2, 'used' => 1]], ['keys' => ['G7Z-LUOT']]);
$rep = TGS_POS_Local_Reconcile::check($today);
$gap = array_values(array_filter($rep['issues']['promo_quota_gap'] ?? [], static function ($g) { return $g['policyKey'] === 'G7Z-LUOT'; }));
$over = array_values(array_filter($rep['issues']['promo_quota_over'] ?? [], static function ($g) { return $g['policyKey'] === 'G7Z-LUOT'; }));
check('đối soát: lượt WP (3) ≠ kế toán (1) → promo_quota_gap; đã dùng 3 > hạn mức 2 → promo_quota_over', $gap && $gap[0]['wpUsed'] === 3 && $gap[0]['ketoanUsed'] === 1 && $over && $over[0]['used'] === 3, $rep['issues']);
restore_current_blog();
switch_to_blog($OTHER);
wp_set_current_user($staff);
[$st, $body] = g5_rest('GET', '/pos/promo/quota', ['keys' => 'G7Z-LUOT']);
[$st2] = $post($draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]));
check('shop 2 không có hạn mức lượt (hạn mức theo shop) → items rỗng, bán được', ($body['data']['items'] ?? null) === [] && $st2 === 201, [$body, $st2]);
$q = tgs_pos_promo_store_quotas($B2, [], ['keys' => ['G7Z-LUOT']]);
check('kéo trọn: mã đã hỏi mà kế toán không trả → không có dòng để xoá (0)', $q['cleared'] === 0, $q);
restore_current_blog();
switch_to_blog($SITE);
$q = tgs_pos_promo_store_quotas($B1, [], ['keys' => ['G7Z-LUOT']]);
check('kế toán bỏ hạn mức lượt ở shop 1 → xoá dòng, bán lại không giới hạn', $q['cleared'] === 1 && $S::quota_state($B1, ['G7Z-LUOT']) === [], $q);
restore_current_blog();

/* ---------------- 3. Hai đơn gửi cùng lúc qua REST (hai tiến trình) ---------------- */
$race = static function (array $da, array $db) use ($SITE, $staff) {
    $dir = sys_get_temp_dir();
    $files = [];
    foreach ([$da, $db] as $i => $d) { $files[$i] = $dir . '/g7z-dua-' . getmypid() . "-$i.json"; file_put_contents($files[$i], wp_json_encode($d, JSON_UNESCAPED_UNICODE)); }
    $at = microtime(true) + 6; // đủ cho hai tiến trình nạp WP rồi cùng bắt đầu
    $procs = [];
    $pipes = [];
    foreach ($files as $i => $f) {
        $procs[$i] = proc_open([PHP_BINARY, __DIR__ . '/g7-dua-worker.php', (string) $SITE, (string) $staff, $f, sprintf('%.6f', $at)], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
        fclose($pipes[$i][0]);
    }
    $out = [];
    foreach ($procs as $i => $p) {
        $raw = stream_get_contents($pipes[$i][1]);
        $err = stream_get_contents($pipes[$i][2]);
        fclose($pipes[$i][1]); fclose($pipes[$i][2]);
        proc_close($p);
        $line = trim((string) substr($raw, (int) strrpos("\n" . trim($raw), "\n")));
        $out[$i] = json_decode($line, true) ?: ['status' => 0, 'raw' => substr($raw . $err, -600)];
        @unlink($files[$i]);
    }
    return $out;
};

// 3a. Lượt cuối: hạn mức 1 lượt, hai đơn cùng gửi.
switch_to_blog($SITE);
wp_set_current_user($staff);
tgs_pos_promo_store_quotas($B1, [['key' => 'G7Z-LUOT', 'quota' => 1, 'used' => 0]], ['keys' => ['G7Z-LUOT']]);
$wpdb->query($wpdb->prepare('DELETE FROM ' . $S::table('uses') . ' WHERE policy_key = %s AND branch_code = %s', 'G7Z-LUOT', $B1));
$ra = $draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]);
$rb = $draft([$disc(1, 'G7Z-LUOT')], 97200, [$ref($LU)]);
$res = $race($ra, $rb);
echo '   lượt cuối: ' . wp_json_encode(array_map(static function ($x) { return [$x['status'] ?? 0, $x['code'] ?? null, $x['number'] ?? null, round(($x['start'] ?? 0) - floor($x['start'] ?? 0), 3)]; }, $res), JSON_UNESCAPED_UNICODE) . "\n";
$wins = array_keys(array_filter($res, static function ($x) { return ($x['status'] ?? 0) === 201; }));
$loss = array_keys(array_filter($res, static function ($x) { return ($x['status'] ?? 0) === 422 && ($x['code'] ?? '') === 'PROMO_QUOTA'; }));
check('hai đơn cùng lúc tranh lượt cuối: đúng một 201, một 422 PROMO_QUOTA (đã dùng 1/1)', count($wins) === 1 && count($loss) === 1 && ($res[$loss[0]]['details'][0]['used'] ?? -1) === 1, $res);
check('hai tiến trình chạy chồng nhau (cùng bắt đầu, lệch < 0,5 giây)', abs(($res[0]['start'] ?? 0) - ($res[1]['start'] ?? 9)) < 0.5, [$res[0]['start'] ?? null, $res[1]['start'] ?? null]);
check('lượt ghi đúng 1 (không vượt hạn mức)', (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $S::table('uses') . ' WHERE policy_key = %s AND branch_code = %s', 'G7Z-LUOT', $B1)) === 1);
if ($loss) {
    $lid = [$ra, $rb][$loss[0]]['id'];
    $held = $code_of($lid);
    echo '   đơn thua ' . ($held !== null ? "đã qua kiểm trước, bị chặn ở bước trừ trong giao dịch — số $held đã ghi cho id đơn" : 'bị chặn ở bước kiểm trước (chưa cấp số)') . "\n";
    check('đơn thua: không sổ, không hộp thư, không lượt', $ledger_of($lid) === 0 && $outbox_of($lid) === 0 && $uses_of($lid) === 0);
    // Thu ngân bỏ khuyến mại (phần còn lại = 0 lượt) rồi thanh toán lại CÙNG đơn (máy giữ id đơn của tab).
    $retry = [$ra, $rb][$loss[0]];
    $retry['lines'] = [$sp1(1)]; $retry['clientTotal'] = 108000; $retry['policyRefs'] = [];
    [$st, $body] = $post($retry);
    check('đơn thua gửi lại cùng id, bỏ khuyến mại → 201' . ($held !== null ? ', đúng số đã ghi (không bỏ số)' : ''), $st === 201 && ($held === null || ($body['data']['order']['code'] ?? '') === $held), [$st, $held, $body['data']['order']['code'] ?? $body]);
}

// 3b. Suất quà cuối (hạn mức số lượng): còn 3 quà, hai đơn cùng xin 2.
$S::store_limits([['key' => 'G7Z-QUAZ', 'limits' => ['gift' => ['total' => 3]], 'used' => ['shops' => []]]]);
$wpdb->query("UPDATE " . $S::table('used') . " SET used = 0 WHERE policy_key = 'G7Z-QUAZ'");
$wpdb->query("DELETE FROM " . $S::table('uses') . " WHERE policy_key = 'G7Z-QUAZ'");
$ga = $draft([$sp1(4), $gift(2, 'G7Z-QUAZ')], 432000, [$ref($ZQ)]);
$gb = $draft([$sp1(4), $gift(2, 'G7Z-QUAZ')], 432000, [$ref($ZQ)]);
$res = $race($ga, $gb);
echo '   suất quà cuối: ' . wp_json_encode(array_map(static function ($x) { return [$x['status'] ?? 0, $x['code'] ?? null, $x['number'] ?? null]; }, $res), JSON_UNESCAPED_UNICODE) . "\n";
$wins = array_keys(array_filter($res, static function ($x) { return ($x['status'] ?? 0) === 201; }));
$loss = array_keys(array_filter($res, static function ($x) { return ($x['status'] ?? 0) === 422 && ($x['code'] ?? '') === 'PROMO_QUOTA'; }));
check('hai đơn cùng xin 2 quà khi còn 3: đúng một 201, một 422 PROMO_QUOTA còn 1', count($wins) === 1 && count($loss) === 1 && (float) ($res[$loss[0]]['details'][0]['remaining'] ?? -1) === 1.0, $res);
if ($loss) {
    $lose = [$ga, $gb][$loss[0]];
    $held = $code_of($lose['id']);
    $lose['lines'] = [$sp1(4), $gift(1, 'G7Z-QUAZ')];
    [$st, $body] = $post($lose);
    check('đơn thua tặng tới phần còn lại (1 quà), gửi lại cùng id → 201' . ($held !== null ? ', đúng số đã ghi' : ''), $st === 201 && ($held === null || ($body['data']['order']['code'] ?? '') === $held), [$st, $held, $body['message'] ?? '']);
    check('tổng quà đã dùng 3 / 3, bill Z của đơn gửi lại có 1 quà', (float) $wpdb->get_var($wpdb->prepare('SELECT used FROM ' . $S::table('used') . " WHERE policy_key = 'G7Z-QUAZ' AND kind = 'gift' AND branch_code = %s", $B1)) === 3.0
        && count($body['data']['order']['zBill']['lines'] ?? []) === 1);
}

// 3c. Đơn bị từ chối ở bước trừ trong giao dịch rồi bỏ hẳn: số đã ghi cho id đơn không có đơn → đối soát báo code_no_order (số bỏ trống).
$wpdb->query($wpdb->prepare('INSERT INTO ' . TGS_POS_Local_Api::table('code_uses') . " (code, kind, order_id, device_id, range_id, used_at) VALUES (%s, 'sale', %s, 'MAY-G7Z', 0, %s)", 'G7ZBO1', $id_of(9999), current_time('mysql')));
$rep = TGS_POS_Local_Reconcile::check($today);
$bo = array_column($rep['issues']['code_no_order'] ?? [], 'code');
check('đối soát: số đã ghi mà đơn không ghi được, máy không gửi lại → code_no_order (báo cáo số bỏ trống, không làm đỏ)', in_array('G7ZBO1', $bo, true) && !array_intersect([$ra['id'], $rb['id'], $ga['id'], $gb['id']], array_column($rep['issues']['code_no_order'] ?? [], 'orderId')), $rep['issues']['code_no_order'] ?? null);
restore_current_blog();

$finish();
g5_done();
