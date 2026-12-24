<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-24 Võ Hoàng] G6 — kiểm hộp thư đi + đối soát hằng đêm của shop nguồn `local` (đóng góp)
/**
 * Kiểm TGS_POS_Local_Outbox + TGS_POS_Local_Reconcile trên WordPress multisite TẠM (site 2 = shop thử). Dữ liệu thử G5T / a5e…, dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g6-hop-thu-doi-soat.php
 *   G5_TSM_OFF=1 / G5_BRIDGE_OFF=1 … → tsm / cầu nối TẮT.
 *
 * Kiểm: giãn cách thử lại; chưa có đường gửi → chờ, không tính lần thử, không mất dòng; lỗi tạm → thử lại sau 10 giây; gửi được → sent +
 * biên nhận; lỗi hẳn → dead, gửi lại tay → sent; quá số lần → dead; đường gửi ném lỗi → thử lại; dòng kẹt 'sending' quá 10 phút trả về
 * hàng; dòng đang có tiến trình khác gửi không bị gửi trùng; thân gửi mang số WP + offlineCreatedAt; hẹn giờ sau đơn mới; đối soát ngày
 * sạch / có lệch (thiếu sổ, sổ mồ côi, trùng số, thiếu hộp thư, chờ quá 24 giờ, hỏng, số chưa dùng); lưu báo cáo + móc G6b; quyền REST.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Outbox') || !class_exists('TGS_POS_Local_Reconcile')) {
    fwrite(STDERR, "Cần multisite có site $SITE và lớp TGS_POS_Local_Outbox / TGS_POS_Local_Reconcile.\n");
    exit(2);
}
$A = 'TGS_POS_Local_Api';
$O = 'TGS_POS_Local_Outbox';
$R = 'TGS_POS_Local_Reconcile';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";

/* ---------------- hàm thuần ---------------- */
check('giãn cách: lần 1 = 10 giây, lần 2 = 30 giây, lần 7+ = 1 giờ', $O::backoff(1) === 10 && $O::backoff(2) === 30 && $O::backoff(7) === 3600 && $O::backoff(99) === 3600);
$nr = $R::next_run();
$local = (new DateTimeImmutable('@' . $nr))->setTimezone(wp_timezone());
check('đối soát hẹn 02:00 kế tiếp theo giờ site', $nr > time() && $nr - time() <= 86400 && $local->format('H:i') === '02:00', $local->format('c'));

/* ---------------- dữ liệu ---------------- */
global $wpdb;
$staff = g5_user('g6_staff2', [$SITE => 'tmd_pos_user']);
$admin = g5_user('g6_admin2', [$SITE => 'administrator']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$orig_rec = get_option($R::OPTION, null);
wp_clear_scheduled_hook($O::HOOK);
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
g5_mode($SITE, 'local');
wp_set_current_user($staff);
$T = $A::table('outbox');
[, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-1']);
$codes = $d['data']['codes'];
$orders = [];
foreach ([1, 2, 3] as $i) {
    [$st, $d] = g5_rest('POST', '/pos/orders', g5_draft($i, ['reservedCode' => $codes[$i - 1]]), ['X-Device-Id' => 'MAY-1']);
    $orders[$i] = $d['data']['order'] ?? [];
    check("đơn thử $i ghi được (201)", $st === 201, "$st " . substr(wp_json_encode($d), 0, 300));
}
check('sau đơn mới: đã hẹn lượt gửi (WP-Cron đơn, ≤ 10 giây)', ($at = wp_next_scheduled($O::HOOK)) && $at - time() <= 10);
$row = static function ($i) use ($wpdb, $T, $orders) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE ref_id = %s", $orders[$i]['id']), ARRAY_A); };
$due = static function () use ($wpdb, $T) { $wpdb->query($wpdb->prepare("UPDATE {$T} SET next_at = %s WHERE status = 'pending'", gmdate('Y-m-d H:i:s', time() - 1))); };
check('hộp thư: 3 dòng chờ gửi', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$T} WHERE status = 'pending'") === 3);

/* ---------------- chưa có đường gửi (P-0) ---------------- */
$r = $O::run();
$r1 = $row(1);
check('chưa có đường gửi: 3 dòng chờ, không tính lần thử, hẹn 1 giờ, ghi lý do', $r['waiting'] === 3 && $r1['status'] === 'pending' && (int) $r1['attempts'] === 0
    && strpos((string) $r1['last_error'], 'NO_TRANSPORT') === 0 && strtotime($r1['next_at'] . ' UTC') - time() > 3000, wp_json_encode($r) . wp_json_encode($r1));

/* ---------------- đường gửi giả ---------------- */
$calls = [];
$mode = [];
add_filter('tgs_pos_local_outbox_transport', static function () use (&$calls, &$mode) {
    return static function ($topic, array $payload, array $row) use (&$calls, &$mode) {
        $calls[] = [$topic, $payload, $row];
        $m = $mode[$row['ref_id']] ?? 'ok';
        if ($m === 'temp') return new WP_Error('HTTP_503', 'kế toán bận');
        if ($m === 'perm') return ['ok' => false, 'permanent' => true, 'error' => 'VALIDATION_ERROR: mã hàng lạ'];
        if ($m === 'throw') throw new RuntimeException('mất mạng giữa chừng');
        return ['ok' => true, 'receipt' => ['receiptId' => 'rc-' . substr($row['ref_id'], 0, 8), 'status' => 'accepted']];
    };
});
$sent = [];
add_action('tgs_pos_local_outbox_sent', static function ($id, $receipt) use (&$sent) { $sent[] = $id; }, 10, 2);
$mode = [$orders[1]['id'] => 'temp', $orders[2]['id'] => 'ok', $orders[3]['id'] => 'perm'];
$due();
$r = $O::run();
check('một lượt: 1 gửi được, 1 lỗi tạm (thử lại), 1 lỗi hẳn (dead)', $r['sent'] === 1 && $r['retry'] === 1 && $r['dead'] === 1, wp_json_encode($r));
[$topic, $payload] = $calls[1];
check('thân gửi: topic pos.order, nháp mang số WP + offlineCreatedAt + chi nhánh, kèm đơn + id sổ', $topic === 'pos.order' && $payload['draft']['reservedCode'] === $orders[2]['code']
    && $payload['draft']['offlineCreatedAt'] === $orders[2]['createdAt'] && $payload['draft']['branchCode'] === $A::branch_code() && !empty($payload['ledgerIds']['sale']), wp_json_encode($payload['draft']));
$r2 = $row(2);
check('gửi được → sent + biên nhận + sent_at + móc tgs_pos_local_outbox_sent', $r2['status'] === 'sent' && json_decode($r2['receipt'], true)['status'] === 'accepted' && $r2['sent_at'] && in_array((int) $r2['outbox_id'], $sent, true));
$r1 = $row(1);
check('lỗi tạm → pending, lần thử 1, hẹn sau ~10 giây, ghi lỗi', $r1['status'] === 'pending' && (int) $r1['attempts'] === 1 && abs(strtotime($r1['next_at'] . ' UTC') - time() - 10) <= 3 && strpos($r1['last_error'], 'HTTP_503') === 0, wp_json_encode($r1));
$r3 = $row(3);
check('lỗi hẳn → dead, giữ lỗi kế toán', $r3['status'] === 'dead' && strpos($r3['last_error'], 'VALIDATION_ERROR') === 0);
$r = $O::run();
check('chưa đến hạn → lượt sau không gửi lại', $r['sent'] + $r['retry'] + $r['dead'] === 0 && count($calls) === 3);

$mode[$orders[1]['id']] = 'throw';
$due();
$r = $O::run();
check('đường gửi ném lỗi → thử lại (không vỡ lượt), lần thử 2, chờ 30 giây', $r['retry'] === 1 && (int) $row(1)['attempts'] === 2 && strpos($row(1)['last_error'], 'POS_OUTBOX_TRANSPORT') === 0);
$mode[$orders[1]['id']] = 'temp';
$wpdb->update($T, ['attempts' => $O::MAX_ATTEMPTS - 1], ['outbox_id' => (int) $r1['outbox_id']]);
$due();
$r = $O::run();
check('quá ' . $O::MAX_ATTEMPTS . ' lần → dead', $r['dead'] === 1 && $row(1)['status'] === 'dead');

check('gửi lại tay dòng dead → pending ngay, đặt lại số lần thử', $O::replay((int) $r3['outbox_id']) && $row(3)['status'] === 'pending' && (int) $row(3)['attempts'] === 0);
check('gửi lại dòng đã sent → không nhận', !$O::replay((int) $r2['outbox_id']));
$mode[$orders[3]['id']] = 'ok';
$r = $O::run();
check('sau khi sửa: gửi lại → sent', $r['sent'] === 1 && $row(3)['status'] === 'sent');

// Kẹt / song song.
$wpdb->update($T, ['status' => 'sending', 'next_at' => gmdate('Y-m-d H:i:s', time() - 30)], ['outbox_id' => (int) $r1['outbox_id']]);
$n0 = count($calls);
$r = $O::run();
check('dòng đang có tiến trình khác gửi (sending < 10 phút) → không gửi trùng', $r['released'] === 0 && count($calls) === $n0 && $row(1)['status'] === 'sending');
$wpdb->update($T, ['next_at' => gmdate('Y-m-d H:i:s', time() - $O::STUCK_AFTER - 5)], ['outbox_id' => (int) $r1['outbox_id']]);
$mode[$orders[1]['id']] = 'ok';
$r = $O::run();
check('dòng kẹt sending quá 10 phút → trả về hàng rồi gửi', $r['released'] === 1 && $r['sent'] === 1 && $row(1)['status'] === 'sent');
$st = $O::stats();
check('thống kê: 3 sent, 0 chờ', $st['sent'] === 3 && $st['pending'] === 0 && $st['dead'] === 0 && $st['oldestPending'] === null, wp_json_encode($st));

/* ---------------- đối soát ---------------- */
$today = $A::today();
$rep = $R::check($today);
check('đối soát ngày sạch: ok, 3 đơn, 197 số còn hạn chưa dùng', $rep['ok'] === true && $rep['counts']['orders'] === 3 && $rep['counts']['unusedCodes']['reserved_unused'] === 197, wp_json_encode($rep['counts']));
$p = $wpdb->prefix;
$fence = remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
$o = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $A::table('local_orders') . ' WHERE order_id = %s', $orders[1]['id']), ARRAY_A);
$wpdb->update("{$p}local_ledger", ['is_deleted' => 1], ['local_ledger_id' => (int) $o['ledger_sale_id']]);
$wpdb->delete($T, ['ref_id' => $orders[2]['id']]);
$wpdb->delete($A::table('local_orders'), ['order_id' => $orders[3]['id']]);
$now = current_time('mysql');
$wpdb->insert("{$p}local_ledger", ['local_ledger_code' => $orders[2]['code'], 'local_ledger_type' => 10, 'local_ledger_approver_status' => 1, 'local_ledger_source_id' => 'pg:a5e-trung', 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-cu', 'ref_code' => 'G5TX', 'payload' => '{}', 'status' => 'pending', 'attempts' => 3, 'next_at' => $now, 'created_at' => gmdate('Y-m-d H:i:s', time() - 2 * 86400)]);
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-hong', 'ref_code' => 'G5TY', 'payload' => '{}', 'status' => 'dead', 'attempts' => 30, 'next_at' => $now, 'created_at' => $now, 'last_error' => 'x']);
if ($fence) add_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
$wpdb->update($A::table('code_ranges'), ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)], ['device_id' => 'MAY-1']);
$bh10 = [];
add_action('tgs_pos_local_reconcile_bh10_sweep', static function ($blog, $date) use (&$bh10) { $bh10[] = [$blog, $date]; }, 10, 2);
$rep = $R::run($today);
$kinds = static function ($k) use ($rep) { return array_column($rep['issues'][$k] ?? [], 'orderId'); };
check('đối soát có lệch: ok = false', $rep['ok'] === false, wp_json_encode($rep['counts']));
check('thiếu sổ: đơn 1 (phiếu bán đã xoá)', $kinds('missing_ledger') === [$orders[1]['id']], wp_json_encode($rep['issues']['missing_ledger'] ?? []));
check('thiếu hộp thư: đơn 2', $kinds('missing_outbox') === [$orders[2]['id']]);
check('sổ mồ côi: phiếu của đơn 3 không còn dòng đơn', $kinds('orphan_ledger') === [$orders[3]['id']], wp_json_encode($rep['issues']['orphan_ledger'] ?? []));
check('trùng số: số của đơn 2 có 2 phiếu bán', ($rep['issues']['duplicate_code'][0]['code'] ?? '') === $orders[2]['code'] && $rep['issues']['duplicate_code'][0]['count'] === 2);
check('hộp thư chờ quá 24 giờ + dòng hỏng', $kinds('outbox_stale') === ['a5e-cu'] && $kinds('outbox_dead') === ['a5e-hong']);
check('không có số dạng kế toán (BH/TL)', empty($rep['issues']['ketoan_code']));
check('số chưa dùng: dải hết hạn → 197 range_expired', $rep['counts']['unusedCodes']['range_expired'] === 197 && $rep['counts']['unusedCodes']['reserved_unused'] === 0);
$saved = get_option($R::OPTION);
check('lưu báo cáo (mới nhất đầu) + móc G6b quét BH10 (blog, ngày)', is_array($saved) && $saved[0]['date'] === $today && $saved[0]['ok'] === false && $bh10 === [[$SITE, $today]]);

/* ---------------- REST quản trị ---------------- */
wp_set_current_user($staff);
[$st] = g5_rest('GET', '/local-outbox');
check('nhân viên quầy xem hộp thư → 403', $st === 403, "$st");
wp_set_current_user(0);
[$st] = g5_rest('GET', '/local-reconcile');
check('chưa đăng nhập → 401', $st === 401, "$st");
wp_set_current_user($admin);
[$st] = g5_rest('GET', '/local-outbox', null, [], false);
check('quản trị shop không nonce → 403', $st === 403, "$st");
[$st, $d] = g5_rest('GET', '/local-outbox', ['status' => 'dead']);
check('quản trị shop: danh sách dòng hỏng + thống kê + có đường gửi', $st === 200 && count($d['data']['items']) === 1 && $d['data']['items'][0]['refId'] === 'a5e-hong' && $d['data']['transport'] === true, "$st " . substr(wp_json_encode($d), 0, 300));
[$st, $d] = g5_rest('POST', '/local-outbox/999999/replay');
check('gửi lại mã lạ → 404', $st === 404 && ($d['error']['code'] ?? '') === 'POS_OUTBOX_NOT_FOUND', "$st");
[$st, $d] = g5_rest('POST', '/local-outbox/run');
check('chạy lượt gửi tay → 200 kết quả lượt', $st === 200 && isset($d['data']['sent']), "$st");
[$st, $d] = g5_rest('POST', '/local-reconcile/run', ['date' => $today]);
[$st2, $d2] = g5_rest('GET', '/local-reconcile');
check('chạy đối soát tay + xem báo cáo gần nhất', $st === 200 && $d['data']['date'] === $today && $st2 === 200 && $d2['data']['last']['date'] === $today && count($d2['data']['history']) >= 2, "$st $st2");

/* ---------------- dọn ---------------- */
wp_clear_scheduled_hook($O::HOOK);
wp_clear_scheduled_hook($R::HOOK);
g5_cleanup_shop();
if ($orig_rec === null) delete_option($R::OPTION); else update_option($R::OPTION, $orig_rec, false);
if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
g5_mode($SITE, $orig_mode);
$left = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}local_ledger WHERE local_ledger_code LIKE 'G5T%' OR local_ledger_source_id LIKE 'pg:a5e%'");
restore_current_blog();
require_once ABSPATH . 'wp-admin/includes/ms.php';
wpmu_delete_user($staff);
wpmu_delete_user($admin);
check('dọn: về nguồn ketoan, không còn phiếu thử', TGS_POS_Source_Mode::get($SITE) === 'ketoan' && $left === 0, "left=$left");
g5_done();
