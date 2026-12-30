<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-27 Võ Hoàng] G9a — chặn lạm dụng dấu bán mất mạng (offlineCreatedAt) ở shop nguồn `local` (đóng góp)
/**
 * Kiểm TGS_POS_Local_Heartbeat + POST /tgs-pos/v1/pos/orders trên WordPress multisite TẠM (site 2 = shop thử). Mặt hàng G5T-*, id đơn a5ec…,
 * máy MAY-C*, dọn ở cuối; shop trả về nguồn cũ.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g9a-chan-dau.php   (G5_BRIDGE_OFF=1 / G5_TSM_OFF=1)
 *
 * - Nhịp: máy gọi WP thành công → một dòng (máy, ô 30 giây); gửi bù đơn mang offlineCreatedAt không tính; shop ketoan không ghi.
 * - Điều kiện bán mất mạng: có dải trước giờ bán, không quá 7 ngày, không gọi WP trong ±2 phút quanh giờ bán; lệch đồng hồ ±90 giây vẫn đúng.
 * - Dấu giả (máy đang gọi WP bình thường): lệch giá → 422 PRICE_CHANGED như đơn có mạng; khớp → nhận như đơn có mạng (không chờ duyệt);
 *   cả hai ghi offline_flags; đối soát báo offline_flag_rejected (đơn bị từ chối) / offline_flag_ignored (đơn vẫn nhận, chỉ báo tin). Đơn mất mạng thật: nhận + chờ duyệt PRICE_MISMATCH như G9a.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Heartbeat')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có TGS_POS_Local_Heartbeat.\n");
    exit(2);
}
global $wpdb;
$H = 'TGS_POS_Local_Heartbeat';

$staff = g5_user('g9a_chan', [$SITE => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
$wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => 'G5T-NC', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
$wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => (int) $wpdb->insert_id, 'local_product_sku' => 'G5T-SP1', 'local_ledger_item_type' => 1, 'quantity' => 50, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
g5_mode($SITE, 'local');
wp_set_current_user($staff);
TGS_POS_Local_Api::ensure_schema();
$SEEN = TGS_POS_Local_Api::table('device_seen');
$FLAGS = TGS_POS_Local_Api::table('offline_flags');
$RANGES = TGS_POS_Local_Api::table('code_ranges');
$clean = static function () use ($wpdb, $SEEN, $FLAGS, $RANGES) {
    $wpdb->query("DELETE FROM {$SEEN} WHERE device_id LIKE 'MAY-C%'");
    $wpdb->query("DELETE FROM {$FLAGS} WHERE order_id LIKE 'a5ec%'");
    $wpdb->query("DELETE FROM {$RANGES} WHERE device_id LIKE 'MAY-C%'");
};
$clean();
check('bảng nhịp + bảng dấu bị bỏ đã có (schema 2026-12-27.1)', TGS_POS_Local_Api::has_table('device_seen') && TGS_POS_Local_Api::has_table('offline_flags'));

$iso = static function ($ts) { return gmdate('Y-m-d\TH:i:s\Z', $ts); };
$reserve = static function ($device) use ($wpdb, $RANGES) {
    [, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => $device]);
    // Dải cấp từ 2 giờ trước (máy đã giữ số trước khi mất mạng).
    $wpdb->query($wpdb->prepare("UPDATE {$RANGES} SET issued_at = %s WHERE device_id = %s", gmdate('Y-m-d H:i:s', time() - 7200), $device));
    return $d['data']['codes'] ?? [];
};
$seen_now = static function ($device) use ($wpdb, $SEEN) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$SEEN} WHERE device_id = %s AND bucket >= %d", $device, TGS_POS_Local_Heartbeat::bucket(time()) - 1)); };
$n = 0;
$draft = static function (array $over = []) use (&$n) {
    $n++;
    return g5_draft(0, array_merge(['id' => sprintf('a5ec%04d-0000-4000-8000-000000000000', $n)], $over));
};
$post = static function (array $d, $device) { return g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => $device, 'Idempotency-Key' => 'k-' . $d['id']]); };
$drift = [['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 100000]];
$drift_pay = ['lines' => $drift, 'clientTotal' => 200000, 'payment' => ['mode' => 'cash', 'cashGiven' => 200000]];
$flag = static function ($id) use ($wpdb, $FLAGS) { return $wpdb->get_row($wpdb->prepare("SELECT reason, outcome, device_id FROM {$FLAGS} WHERE order_id = %s", $id), ARRAY_A); };

/* ---------------- nhịp ---------------- */
g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1'], ['X-Device-Id' => 'MAY-C1']);
check('máy gọi WP thành công → ghi nhịp (máy, ô 30 giây)', $seen_now('MAY-C1') >= 1);
$fixed = $H::bucket(time() - 3000) * $H::BUCKET; // đầu một ô 30 giây
$H::touch('MAY-C1', $fixed);
$H::touch('MAY-C1', $fixed + 29);
check('gọi nhiều lần trong một ô → vẫn một dòng', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$SEEN} WHERE device_id = 'MAY-C1' AND bucket BETWEEN %d AND %d", $H::bucket($fixed) - 1, $H::bucket($fixed) + 1)) === 1);
g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1']);
check('không có X-Device-Id → không ghi', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$SEEN} WHERE device_id = ''") === 0);
g5_rest('POST', '/pos/orders', ['id' => 'a5ecffff-0000-4000-8000-000000000000', 'offlineCreatedAt' => $iso(time() - 600)], ['X-Device-Id' => 'MAY-C9']);
check('gửi bù đơn mang offlineCreatedAt không tính là nhịp', $seen_now('MAY-C9') === 0);
g5_mode($SITE, 'ketoan');
g5_rest('GET', '/pos/stock', ['skus' => 'G5T-SP1'], ['X-Device-Id' => 'MAY-C8']);
check('shop ketoan: không ghi nhịp (trước / sau như nhau)', $seen_now('MAY-C8') === 0);
g5_mode($SITE, 'local');

/* ---------------- điều kiện (hàm thuần trên bảng) ---------------- */
$now = time();
check('không có mã máy → NO_DEVICE', $H::check('', $iso($now - 600)) === 'NO_DEVICE');
check('máy chưa từng được cấp dải → NO_RANGE', $H::check('MAY-C7', $iso($now - 600)) === 'NO_RANGE');
$reserve('MAY-C2');
check('giờ bán trước lần cấp dải đầu (trừ 2 phút dung sai) → BEFORE_RANGE', $H::check('MAY-C2', $iso($now - 7200 - 600)) === 'BEFORE_RANGE'
    && $H::check('MAY-C2', $iso($now - 7200 - 60)) !== 'BEFORE_RANGE');
check('quá 7 ngày → TOO_OLD', $H::check('MAY-C2', $iso($now - 8 * 86400)) === 'TOO_OLD');
// Máy C2 gọi WP lúc X = 30 phút trước rồi mất mạng (không gọi gì tới lúc xin dải vừa rồi = bây giờ).
$X = $now - 1800;
$H::touch('MAY-C2', $X);
check('bán 5 phút sau lần gọi cuối, đồng hồ máy đúng → được', $H::check('MAY-C2', $iso($X + 300)) === '');
check('lệch đồng hồ máy +90 giây → vẫn được', $H::check('MAY-C2', $iso($X + 300 + 90)) === '');
check('lệch đồng hồ máy −90 giây → vẫn được', $H::check('MAY-C2', $iso($X + 300 - 90)) === '');
check('giờ bán 60 giây sau lần gọi (trong ±2 phút) → ONLINE_AT_SALE', $H::check('MAY-C2', $iso($X + 60)) === 'ONLINE_AT_SALE');
check('giờ bán 90 giây trước lần gọi → ONLINE_AT_SALE', $H::check('MAY-C2', $iso($X - 90)) === 'ONLINE_AT_SALE');
// Máy C3 đang gọi WP đều mỗi 30 giây (máy có mạng) mà gắn dấu = bây giờ ± 90 giây.
$reserve('MAY-C3');
for ($t = $now - 600; $t <= $now; $t += 30) $H::touch('MAY-C3', $t);
check('dấu giả lúc máy đang gọi WP (bây giờ, ±90 giây) → ONLINE_AT_SALE', $H::check('MAY-C3', $iso($now)) === 'ONLINE_AT_SALE'
    && $H::check('MAY-C3', $iso($now - 90)) === 'ONLINE_AT_SALE' && $H::check('MAY-C3', $iso($now + 90)) === 'ONLINE_AT_SALE');

/* ---------------- REST: dấu giả ---------------- */
$codes3 = $reserve('MAY-C3');
$d = $draft($drift_pay + ['reservedCode' => $codes3[0], 'offlineCreatedAt' => $iso(time() - 30)]);
[$st, $body] = $post($d, 'MAY-C3');
check('dấu giả + lệch giá → 422 PRICE_CHANGED như đơn có mạng (không nhận chờ duyệt)', $st === 422 && ($body['code'] ?? '') === 'PRICE_CHANGED', [$st, $body['code'] ?? $body]);
check('dấu giả bị từ chối → ghi offline_flags ONLINE_AT_SALE / rejected', ($flag($d['id']) ?? []) == ['reason' => 'ONLINE_AT_SALE', 'outcome' => 'rejected', 'device_id' => 'MAY-C3'], $flag($d['id']));
$d = $draft(['reservedCode' => $codes3[1], 'offlineCreatedAt' => $iso(time() - 30)]);
[$st, $body] = $post($d, 'MAY-C3');
$o = $body['data']['order'] ?? [];
check('dấu giả + đơn khớp → nhận như đơn có mạng: không offlineReview, giờ gửi kế toán = giờ nhận', $st === 201 && !isset($o['offlineReview']) && ($o['code'] ?? '') === $codes3[1], [$st, $o['offlineReview'] ?? null]);
check('dấu giả nhận được → offline_flags outcome accepted', ($flag($d['id'])['outcome'] ?? '') === 'accepted');
$orow = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $d['id']), ARRAY_A);
check('dòng đơn không đánh dấu chờ duyệt, không giờ mất mạng', is_array($orow) && $orow['review'] === '' && $orow['offline_at'] === null, [$orow['review'] ?? 'không có dòng', $wpdb->last_query]);
// Dấu quá 7 ngày / máy không có dải cũng kiểm chặt.
$d = $draft($drift_pay + ['offlineCreatedAt' => $iso(time() - 8 * 86400)]);
[$st, $body] = $post($d, 'MAY-C2');
check('dấu cũ hơn 7 ngày + lệch giá → 422, flag TOO_OLD', $st === 422 && ($flag($d['id'])['reason'] ?? '') === 'TOO_OLD', [$st, $flag($d['id'])]);
$d = $draft($drift_pay + ['offlineCreatedAt' => $iso(time() - 900)]);
[$st] = $post($d, 'MAY-C6');
check('máy chưa từng có dải + lệch giá → 422, flag NO_RANGE', $st === 422 && ($flag($d['id'])['reason'] ?? '') === 'NO_RANGE', [$st, $flag($d['id'])]);

/* ---------------- REST: mất mạng thật ---------------- */
$codes4 = $reserve('MAY-C4');
// Máy C4 gọi lần cuối 20 phút trước, bán lúc 10 phút trước (không gọi WP quanh giờ đó), đồng hồ máy nhanh 90 giây.
$wpdb->query("DELETE FROM {$SEEN} WHERE device_id = 'MAY-C4'");
$H::touch('MAY-C4', time() - 1200);
$d = $draft($drift_pay + ['reservedCode' => $codes4[0], 'offlineCreatedAt' => $iso(time() - 600 + 90)]);
[$st, $body] = $post($d, 'MAY-C4');
$rv = $body['data']['order']['offlineReview'] ?? [];
check('mất mạng thật + lệch giá → 201 pending_approval PRICE_MISMATCH, giữ số đã in', $st === 201 && ($rv['outcome'] ?? '') === 'pending_approval'
    && array_column((array) ($rv['reasons'] ?? []), 'reason') === ['PRICE_MISMATCH'] && ($body['data']['order']['code'] ?? '') === $codes4[0], [$st, $rv]);
check('mất mạng thật → không ghi offline_flags', $flag($d['id']) === null);
[$st2, $body2] = $post($d, 'MAY-C4');
check('gửi lại cùng id → 200, không thêm dấu', $st2 === 200 && $flag($d['id']) === null);

/* ---------------- đối soát ---------------- */
$rep = TGS_POS_Local_Reconcile::check(TGS_POS_Local_Api::today());
$ours_of = static function ($kind) use ($rep) {
    return array_values(array_filter((array) ($rep['issues'][$kind] ?? []), static function ($r) { return strpos((string) $r['orderId'], 'a5ec') === 0; }));
};
// [2026-12-31 Võ Hoàng] UAT: đơn dấu giả mà website vẫn NHẬN (khớp) → mã báo tin offline_flag_ignored, không làm hỏng đối soát;
// offline_flag_rejected chỉ còn đơn bị từ chối 422 (đóng góp)
$ours = $ours_of('offline_flag_rejected');
check('đối soát đêm: offline_flag_rejected chỉ liệt kê 3 đơn bị từ chối (máy, lý do, kết quả rejected)', count($ours) === 3
    && array_unique(array_column($ours, 'outcome')) === ['rejected']
    && count(array_filter($ours, static function ($r) { return $r['reason'] === 'ONLINE_AT_SALE' && $r['deviceId'] === 'MAY-C3'; })) === 1, $ours);
$ign = $ours_of('offline_flag_ignored');
check('đối soát đêm: đơn dấu giả được nhận → offline_flag_ignored (1 đơn, MAY-C3, accepted)', count($ign) === 1
    && $ign[0]['outcome'] === 'accepted' && $ign[0]['deviceId'] === 'MAY-C3' && $ign[0]['reason'] === 'ONLINE_AT_SALE', $ign);
// Chỉ còn mã báo tin (bỏ mọi mã khác của ngày thử) → ok vẫn true: offline_flag_ignored không tính là lỗi.
$only_info = array_intersect_key($rep['issues'], ['offline_flag_ignored' => 1, 'unused_codes' => 1, 'code_no_order' => 1]);
check('offline_flag_ignored không tính lỗi đối soát (ok không thành false vì mã này)', method_exists('TGS_POS_Local_Reconcile', 'is_problem')
    && !TGS_POS_Local_Reconcile::is_problem('offline_flag_ignored') && TGS_POS_Local_Reconcile::is_problem('offline_flag_rejected')
    && isset($only_info['offline_flag_ignored']), array_keys($rep['issues']));

/* ---------------- dọn ---------------- */
$clean();
g5_mode($SITE, $orig_mode);
if ($orig_bt === null) delete_option('tgs_pos_sale_seq_bt');
else update_option('tgs_pos_sale_seq_bt', $orig_bt);
g5_cleanup_shop();
restore_current_blog();
g5_done();
