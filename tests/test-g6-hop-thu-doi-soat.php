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
 * sạch / có lệch (thiếu sổ, sổ mồ côi, trùng số, thiếu hộp thư, chờ quá 24 giờ, hỏng, số chưa dùng); lưu báo cáo + móc G6b; quyền REST;
 * đơn dự phòng (/fallback-orders): shop ketoan như cũ (không hộp thư), shop local ghi hộp thư cùng giao dịch, đối soát đêm đánh dấu đơn
 * dự phòng còn sót (idempotent), máy gửi lại thì dòng về chờ gửi, đã gửi thì giữ nguyên (chốt 24/12 ý 4).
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
        // Lỗi tạm do kế toán TRẢ LỜI (đã tới được kế toán) — tính lần thử. Chưa tới được kế toán → các mode down-* (không tính lần thử).
        if ($m === 'temp') return ['ok' => false, 'status' => 409, 'error' => 'POS_ORDER_IN_PROGRESS: đơn đang xử lý'];
        if ($m === 'down-net') return new WP_Error('http_request_failed', 'cURL error 7: Failed to connect');
        if ($m === 'down-503') return ['ok' => false, 'status' => 503, 'error' => 'HTTP_503: kế toán bận'];
        if ($m === 'down-401') return ['ok' => false, 'status' => 401, 'error' => 'UNAUTHORIZED'];
        if ($m === 'down-403') return ['ok' => false, 'status' => 403, 'error' => 'FORBIDDEN'];
        if ($m === 'down-timeout') return ['ok' => false, 'error' => 'cURL error 28: Operation timed out'];
        if ($m === 'down-nc') return ['ok' => false, 'unreachable' => true, 'error' => 'NOT_CONNECTED: shop chưa nối kế toán'];
        // Đúng khuôn cầu nối open-ketoan-bridge (TGS_Acc_Pos_Local::send / classify): không có `status`, mã HTTP nằm trong error.
        if ($m === 'bridge-502') return ['ok' => false, 'error' => 'ketoan_error HTTP 502'];
        if ($m === 'bridge-net') return ['ok' => false, 'error' => 'http_request_failed (không tới được kế toán)'];
        if ($m === 'bridge-nc') return ['ok' => false, 'error' => 'KETOAN_NOT_CONFIGURED: blog chưa có URL / khoá kế toán / khoá đăng nhập WordPress'];
        if ($m === 'bridge-401') return ['ok' => false, 'error' => 'UNAUTHORIZED HTTP 401'];
        // Chốt 24/12 (câu mở): kế toán trả HTML → chờ; lỗi cấu hình phía WP (thu ngân bị xoá …) → chờ mãi; kỳ đã khoá → chờ, mã riêng.
        if ($m === 'bridge-html') return ['ok' => false, 'error' => 'ketoan_bad_response (kế toán trả không phải JSON)'];
        if ($m === 'bridge-nouser') return ['ok' => false, 'error' => 'KETOAN_SESSION_NO_USER (không tới được kế toán)'];
        if ($m === 'locked') return ['ok' => false, 'error' => 'PERIOD_LOCKED HTTP 409 PERIOD_LOCKED'];
        if ($m === 'mismatch') return ['ok' => true, 'receipt' => ['status' => 'accepted', 'codeMatch' => false, 'code' => 'BH2612000777']];
        if ($m === 'othercode') return ['ok' => true, 'receipt' => ['status' => 'accepted', 'order' => ['code' => 'KHAC00001']]];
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
check('nháp gửi kế toán mang codeSource "wp" (kế toán giữ số WP, NT-BH-140)', ($calls[1][1]['draft']['codeSource'] ?? '') === 'wp');
[$topic, $payload] = $calls[1];
check('thân gửi: topic pos.order, nháp mang số WP + offlineCreatedAt + chi nhánh, kèm đơn + id sổ', $topic === 'pos.order' && $payload['draft']['reservedCode'] === $orders[2]['code']
    && $payload['draft']['offlineCreatedAt'] === $orders[2]['createdAt'] && $payload['draft']['branchCode'] === $A::branch_code() && !empty($payload['ledgerIds']['sale']), wp_json_encode($payload['draft']));
$r2 = $row(2);
check('gửi được → sent + biên nhận + sent_at + móc tgs_pos_local_outbox_sent', $r2['status'] === 'sent' && json_decode($r2['receipt'], true)['status'] === 'accepted' && $r2['sent_at'] && in_array((int) $r2['outbox_id'], $sent, true));
$r1 = $row(1);
check('lỗi tạm (kế toán trả lời 409) → pending, lần thử 1, hẹn sau ~10 giây, ghi lỗi', $r1['status'] === 'pending' && (int) $r1['attempts'] === 1 && abs(strtotime($r1['next_at'] . ' UTC') - time() - 10) <= 3 && strpos($r1['last_error'], 'POS_ORDER_IN_PROGRESS') === 0, wp_json_encode($r1));
$r3 = $row(3);
check('lỗi hẳn → dead, giữ lỗi kế toán', $r3['status'] === 'dead' && strpos($r3['last_error'], 'VALIDATION_ERROR') === 0);
$r = $O::run();
check('chưa đến hạn → lượt sau không gửi lại', $r['sent'] + $r['retry'] + $r['dead'] === 0 && count($calls) === 3);

$mode[$orders[1]['id']] = 'throw';
$due();
$r = $O::run();
check('đường gửi ném lỗi (mất mạng giữa chừng) → chờ kế toán, không vỡ lượt, KHÔNG tính lần thử (vẫn 1), lượt chờ 1', $r['waiting'] === 1 && (int) $row(1)['attempts'] === 1 && (int) $row(1)['waits'] === 1
    && $row(1)['status'] === 'pending' && strpos($row(1)['last_error'], 'UNREACHABLE: POS_OUTBOX_TRANSPORT') === 0, wp_json_encode($row(1)));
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

/* ---------------- kế toán sập lâu (chốt 24/12 mục B) ---------------- */
// [2026-12-24 Võ Hoàng] G6 — chưa tới được kế toán thì dòng chờ, không tính vào MAX_ATTEMPTS; chỉ từ chối nghiệp vụ hẳn mới dead (đóng góp)
$U = static function ($res) use ($O) { return $O::unreachable($res); };
check('phân loại "chưa tới được kế toán": lỗi mạng WP, 5xx, 401, 408, quá giờ, chưa nối, NO_TRANSPORT (403 không còn ở nhóm này — chốt 31/12)',
    $U(new WP_Error('http_request_failed', 'x')) && $U(['ok' => false, 'status' => 502]) && $U(['ok' => false, 'status' => 401]) && !$U(['ok' => false, 'status' => 403])
    && $U(['ok' => false, 'status' => 408]) && $U(['ok' => false, 'error' => 'cURL error 28: Operation timed out'])
    && $U(['ok' => false, 'unreachable' => true]) && $U(['ok' => false, 'error' => 'NOT_CONNECTED']) && $U(['ok' => false, 'code' => 'NO_TRANSPORT']));
check('phân loại: kế toán trả lời (409 / 422 / 429) hoặc từ chối hẳn (permanent, kể cả kèm 503) → không phải "chưa tới được"',
    !$U(['ok' => false, 'status' => 409]) && !$U(['ok' => false, 'status' => 422, 'error' => 'VALIDATION']) && !$U(['ok' => false, 'status' => 429])
    && !$U(['ok' => false, 'status' => 404]) && !$U(['ok' => false, 'permanent' => true, 'status' => 503]) && !$U(['ok' => true]) && !$U(new WP_Error('POS_X', 'y', ['status' => 422])) && !$U('lạ'));
check('phân loại theo khuôn lỗi cầu nối ("HTTP nnn" / chưa nối / "không tới được kế toán" trong error): chờ (chưa nối thắng mọi mã HTTP; HTML / không phải JSON cũng chờ); 409 / 422 / 404 → tính lần thử; PERIOD_LOCKED không thuộc nhóm này (nhóm riêng bên dưới)',
    $U(['ok' => false, 'error' => 'ketoan_error HTTP 503']) && $U(['ok' => false, 'error' => 'UNAUTHORIZED HTTP 401']) && !$U(['ok' => false, 'error' => 'FORBIDDEN HTTP 403 BRANCH_OUT_OF_SCOPE'])
    && $U(['ok' => false, 'error' => 'ketoan_error HTTP 403 BLOG_NOT_LINKED'])
    && $U(['ok' => false, 'error' => 'KETOAN_NOT_CONFIGURED: blog chưa có URL']) && $U(['ok' => false, 'error' => 'BLOG_NOT_LINKED HTTP 0'])
    && $U(['ok' => false, 'error' => 'ketoan_error HTTP 409 BLOG_UNKNOWN'])
    && $U(['ok' => false, 'error' => 'KETOAN_SESSION_BACKOFF (không tới được kế toán)']) && $U(['ok' => false, 'error' => 'http_request_failed (không tới được kế toán)'])
    && !$U(['ok' => false, 'error' => 'POS_ORDER_IN_PROGRESS HTTP 409']) && !$U(['ok' => false, 'error' => 'VALIDATION_ERROR HTTP 422'])
    && $U(['ok' => false, 'error' => 'ketoan_bad_response (kế toán trả không phải JSON)']) && $U(new WP_Error('ketoan_bad_response', 'Phần mềm kế toán trả về không phải JSON (HTTP 200)'))
    && $U(['ok' => false, 'error' => 'ketoan_bad_response HTTP 502'])
    && !$U(['ok' => false, 'error' => 'NOT_FOUND HTTP 404']) && !$U(['ok' => false, 'error' => 'PERIOD_LOCKED HTTP 409 PERIOD_LOCKED']));
$L = static function ($res) use ($O) { return $O::period_locked($res); };
check('kỳ kế toán đã khoá (PERIOD_LOCKED, mã / lý do, WP_Error hay khuôn cầu nối) → nhóm chờ riêng; permanent / ok / lỗi khác → không',
    $L(['ok' => false, 'error' => 'PERIOD_LOCKED HTTP 409 PERIOD_LOCKED']) && $L(new WP_Error('PERIOD_LOCKED', 'Kỳ đã khoá', ['status' => 409]))
    && $L(new WP_Error('ketoan_error', 'x', ['status' => 409, 'reason' => 'PERIOD_LOCKED'])) && !$L(['ok' => false, 'permanent' => true, 'error' => 'PERIOD_LOCKED'])
    && !$L(['ok' => true]) && !$L(['ok' => false, 'error' => 'POS_ORDER_IN_PROGRESS HTTP 409']) && !$L('lạ'));
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-sap', 'ref_code' => 'G5TSAP', 'payload' => wp_json_encode(['draft' => ['reservedCode' => 'G5TSAP', 'codeSource' => 'wp']]),
    'status' => 'pending', 'attempts' => 0, 'next_at' => gmdate('Y-m-d H:i:s', time() - 1), 'created_at' => gmdate('Y-m-d H:i:s')]);
$sap = (int) $wpdb->insert_id;
$downs = ['down-net', 'down-503', 'down-401', 'down-timeout', 'down-nc', 'bridge-502', 'bridge-net', 'bridge-nc', 'bridge-401', 'bridge-html', 'bridge-nouser'];
$waited = 0; $rounds = 0; $maxGap = 0; $okRound = true;
while ($waited < 28 * 3600 && $rounds < 400) {
    $mode['a5e-sap'] = $downs[$rounds % count($downs)];
    $wpdb->update($T, ['next_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['outbox_id' => $sap]);
    $r = $O::run();
    $rounds++;
    $x = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE outbox_id = %d", $sap), ARRAY_A);
    $gap = strtotime($x['next_at'] . ' UTC') - time();
    $maxGap = max($maxGap, $gap);
    $waited += $gap;
    if ($r['waiting'] !== 1 || $x['status'] !== 'pending' || (int) $x['attempts'] !== 0 || (int) $x['waits'] !== $rounds) { $okRound = false; break; }
}
check("kế toán sập > 27 giờ ({$rounds} lượt, cộng dồn " . round($waited / 3600, 1) . " giờ chờ, đủ 11 kiểu lỗi, có khuôn cầu nối, HTML, thu ngân bị xoá): dòng vẫn pending, lần thử 0, không dead",
    $okRound && $waited >= 27 * 3600 && $rounds > $O::MAX_ATTEMPTS, wp_json_encode($x));
check('giãn cách khi chờ kế toán có trần 1 giờ', $maxGap <= 3600 + 2 && $maxGap >= 3600 - 2, (string) $maxGap);
$mode['a5e-sap'] = 'ok';
$wpdb->update($T, ['next_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['outbox_id' => $sap]);
$r = $O::run();
$x = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE outbox_id = %d", $sap), ARRAY_A);
check('kế toán sống lại → gửi được ngay lượt đầu (sent, lần thử 1)', $r['sent'] === 1 && $x['status'] === 'sent' && (int) $x['attempts'] === 1, wp_json_encode($x));
$wpdb->delete($T, ['outbox_id' => $sap]);

// [2026-12-24 Võ Hoàng] kỳ kế toán khoá > 27 giờ: chờ, không tính lần thử, không dead, lỗi đầu PERIOD_LOCKED (chốt 24/12) (đóng góp)
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-khoa', 'ref_code' => 'G5TKHOA', 'payload' => wp_json_encode(['draft' => ['reservedCode' => 'G5TKHOA', 'codeSource' => 'wp']]),
    'status' => 'pending', 'attempts' => 0, 'next_at' => gmdate('Y-m-d H:i:s', time() - 1), 'created_at' => gmdate('Y-m-d H:i:s')]);
$khoa = (int) $wpdb->insert_id;
$mode['a5e-khoa'] = 'locked';
$waited = 0; $rounds = 0; $okRound = true;
while ($waited < 28 * 3600 && $rounds < 400) {
    $wpdb->update($T, ['next_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['outbox_id' => $khoa]);
    $r = $O::run();
    $rounds++;
    $x = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE outbox_id = %d", $khoa), ARRAY_A);
    $waited += strtotime($x['next_at'] . ' UTC') - time();
    if ($r['waiting'] !== 1 || $x['status'] !== 'pending' || (int) $x['attempts'] !== 0 || strpos((string) $x['last_error'], $O::PERIOD_LOCKED_PREFIX) !== 0) { $okRound = false; break; }
}
check("kỳ kế toán khoá > 27 giờ ({$rounds} lượt): dòng vẫn pending, lần thử 0, không dead, lỗi đầu PERIOD_LOCKED",
    $okRound && $waited >= 27 * 3600 && $rounds > $O::MAX_ATTEMPTS, wp_json_encode($x));
$mode['a5e-khoa'] = 'ok';
$wpdb->update($T, ['next_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['outbox_id' => $khoa]);
$r = $O::run();
check('kế toán mở lại kỳ → gửi được (sent)', $r['sent'] === 1 && $wpdb->get_var($wpdb->prepare("SELECT status FROM {$T} WHERE outbox_id = %d", $khoa)) === 'sent');
$wpdb->delete($T, ['outbox_id' => $khoa]);

// [2026-12-31 Võ Hoàng] chốt Hoàng 31/12: kế toán trả 403 (thiếu quyền) → không thử lại mãi: dòng hỏng ngay, lý do "thiếu quyền" rõ,
// đối soát báo outbox_forbidden; 401 / 5xx / mất kết nối vẫn chờ như cũ; 403 kèm "chưa nối" (BLOG_NOT_LINKED …) vẫn chờ (đóng góp)
$F = static function ($res) use ($O) { return method_exists($O, 'forbidden') && $O::forbidden($res); };
check('phân loại thiếu quyền: 403 (mã hoặc "HTTP 403" trong lỗi cầu nối, WP_Error) → có; 401 / 503 / 403 chưa nối / permanent / ok → không',
    $F(['ok' => false, 'status' => 403, 'error' => 'FORBIDDEN']) && $F(['ok' => false, 'error' => 'FORBIDDEN HTTP 403 BRANCH_OUT_OF_SCOPE'])
    && $F(new WP_Error('ketoan_error', 'x', ['status' => 403])) && !$F(['ok' => false, 'status' => 401]) && !$F(['ok' => false, 'error' => 'ketoan_error HTTP 503'])
    && !$F(['ok' => false, 'error' => 'ketoan_error HTTP 403 BLOG_NOT_LINKED']) && !$F(['ok' => true]) && !$F('lạ'));
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-cam', 'ref_code' => 'G5TCAM', 'payload' => wp_json_encode(['draft' => ['reservedCode' => 'G5TCAM', 'codeSource' => 'wp']]),
    'status' => 'pending', 'attempts' => 0, 'next_at' => gmdate('Y-m-d H:i:s', time() - 1), 'created_at' => gmdate('Y-m-d H:i:s')]);
$cam = (int) $wpdb->insert_id;
$deadHook = [];
add_action('tgs_pos_local_outbox_dead', static function ($id, $err) use (&$deadHook) { $deadHook[] = [$id, $err]; }, 10, 2);
$mode['a5e-cam'] = 'down-403';
$r = $O::run();
$x = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE outbox_id = %d", $cam), ARRAY_A);
check('kế toán trả 403 → dòng hỏng NGAY (dead, 1 lần thử, không chờ), lý do đầu FORBIDDEN: … thiếu quyền, bắn tgs_pos_local_outbox_dead',
    $r['dead'] === 1 && $x['status'] === 'dead' && (int) $x['attempts'] === 1 && (int) $x['waits'] === 0
    && defined($O . '::FORBIDDEN_PREFIX') && strpos((string) $x['last_error'], $O::FORBIDDEN_PREFIX) === 0 && mb_strpos((string) $x['last_error'], 'thiếu quyền') !== false
    && in_array($cam, array_column($deadHook, 0), true), wp_json_encode([$r, $x]));
$repF = $R::check($A::today());
check('đối soát: dòng hỏng vì thiếu quyền → mã riêng outbox_forbidden (không lẫn outbox_dead), làm ok = false',
    in_array('a5e-cam', array_column($repF['issues']['outbox_forbidden'] ?? [], 'orderId'), true)
    && !in_array('a5e-cam', array_column($repF['issues']['outbox_dead'] ?? [], 'orderId'), true) && $repF['ok'] === false
    && method_exists($R, 'is_problem') && $R::is_problem('outbox_forbidden'), wp_json_encode(array_intersect_key($repF['issues'], array_flip(['outbox_forbidden', 'outbox_dead']))));
$mode['a5e-cam'] = 'ok';
check('sửa quyền rồi bấm gửi lại → gửi được', $O::replay($cam) && ($wpdb->update($T, ['next_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['outbox_id' => $cam]) !== false)
    && $O::run()['sent'] === 1 && $wpdb->get_var($wpdb->prepare("SELECT status FROM {$T} WHERE outbox_id = %d", $cam)) === 'sent');
$wpdb->delete($T, ['outbox_id' => $cam]);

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
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-khoa2', 'ref_code' => 'G5TK2', 'payload' => '{}', 'status' => 'pending', 'attempts' => 0, 'waits' => 40, 'next_at' => $now, 'created_at' => gmdate('Y-m-d H:i:s', time() - 2 * 86400), 'last_error' => 'PERIOD_LOCKED: PERIOD_LOCKED HTTP 409 PERIOD_LOCKED']);
$wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => 'a5e-cauhinh', 'ref_code' => 'G5TCH', 'payload' => '{}', 'status' => 'pending', 'attempts' => 0, 'waits' => 40, 'next_at' => $now, 'created_at' => gmdate('Y-m-d H:i:s', time() - 2 * 86400), 'last_error' => 'UNREACHABLE: KETOAN_SESSION_NO_USER (không tới được kế toán)']);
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
check('hộp thư chờ quá 24 giờ (kể cả lỗi cấu hình WP) + dòng hỏng; chờ vì kỳ khoá → mã riêng outbox_period_locked', $kinds('outbox_stale') === ['a5e-cauhinh', 'a5e-cu'] && $kinds('outbox_dead') === ['a5e-hong']
    && $kinds('outbox_period_locked') === ['a5e-khoa2'], wp_json_encode(array_intersect_key($rep['issues'], array_flip(['outbox_stale', 'outbox_dead', 'outbox_period_locked']))));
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

/* ---------------- số kế toán khác số WP (chốt 24/12 mục D) ---------------- */
// [2026-12-24 Võ Hoàng] G6 — đối soát đọc biên nhận: codeMatch = false hoặc số kế toán ≠ số WP → code_mismatch (đóng góp)
check('số trên biên nhận: code / orderCode / order.code / data.order.code', $R::receipt_code(['code' => 'A']) === 'A' && $R::receipt_code(['orderCode' => 'B']) === 'B'
    && $R::receipt_code(['order' => ['code' => 'C']]) === 'C' && $R::receipt_code(['data' => ['order' => ['code' => 'D']]]) === 'D' && $R::receipt_code(['status' => 'x']) === '' && $R::receipt_code(null) === '');
$now = gmdate('Y-m-d H:i:s');
foreach (['a5e-cm1' => 'mismatch', 'a5e-cm2' => 'othercode', 'a5e-cm3' => 'ok'] as $rid => $m) {
    $wpdb->insert($T, ['topic' => 'pos.order', 'ref_id' => $rid, 'ref_code' => strtoupper('G5T' . substr($rid, -3)), 'payload' => '{}', 'status' => 'pending', 'attempts' => 0, 'next_at' => gmdate('Y-m-d H:i:s', time() - 1), 'created_at' => $now]);
    $mode[$rid] = $m;
}
$O::run();
$rep = $R::check($today);
$cm = array_column($rep['issues']['code_mismatch'] ?? [], null, 'orderId');
check('đối soát: biên nhận codeMatch = false → code_mismatch (kèm số kế toán)', isset($cm['a5e-cm1']) && $cm['a5e-cm1']['codeMatch'] === false && $cm['a5e-cm1']['ketoanCode'] === 'BH2612000777' && $cm['a5e-cm1']['code'] === 'G5TCM1', wp_json_encode($cm));
check('đối soát: số trên biên nhận khác số WP → code_mismatch; biên nhận không nói số → không báo', isset($cm['a5e-cm2']) && $cm['a5e-cm2']['ketoanCode'] === 'KHAC00001' && !isset($cm['a5e-cm3']) && $rep['ok'] === false);
$wpdb->query("DELETE FROM {$T} WHERE ref_id IN ('a5e-cm1', 'a5e-cm2', 'a5e-cm3')");
check('hết dòng lệch số → không còn code_mismatch', empty($R::check($today)['issues']['code_mismatch']));

/* ---------------- đơn dự phòng ở shop local (chốt 24/12 ý 4) ---------------- */
// [2026-12-24 Võ Hoàng] G6 — đơn /fallback-orders ở shop nguồn local phải vào hộp thư đi; đối soát đêm bắt đơn dự phòng còn sót (đóng góp)
$fb = static function ($n, array $over = []) use ($orders) {
    $o = $orders[2];
    $o['id'] = sprintf('a5ef%04d-0000-4000-8000-000000000000', $n);
    $o['code'] = sprintf('G5TDP%04d', $n);
    $o['createdAt'] = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
    $o['mirror'] = ['status' => 'pending'];
    return array_replace($o, $over);
};
$fbrow = static function ($id) use ($wpdb, $T) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE topic = 'pos.order' AND ref_id = %s", $id), ARRAY_A); };
$fbcount = static function ($id) use ($wpdb, $T) { return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$T} WHERE ref_id = %s", $id)); };
$post_fb = static function (array $o) { return g5_rest('POST', '/fallback-orders', ['order' => $o, 'context' => ['saleSourceName' => '', 'paymentNames' => ['cash' => 'Tiền mặt']]]); };

// Hàm thuần: nháp dựng lại từ đơn (bill Z gộp lại kèm cờ, khách, tiền mặt bỏ tiền thối).
$o = $fb(90, ['zBill' => ['code' => 'G5TDPZ', 'lines' => [['lineId' => 'z1', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'unitPrice' => 0, 'clientUnitPrice' => 0, 'isGift' => true, 'policyRef' => ['key' => 'CT1', 'version' => 1, 'line' => 'gift']]]],
    'customer' => ['id' => '', 'name' => 'Khách lẻ', 'phone' => ''], 'payment' => ['mode' => 'cash', 'cashGiven' => 300000, 'change' => 62000]]);
$dr = $O::draft_from_order($o);
check('nháp từ đơn: số, ngày, offlineCreatedAt, tổng, chi nhánh, codeSource "wp"', ($dr['codeSource'] ?? '') === 'wp' && $dr['id'] === $o['id'] && $dr['reservedCode'] === $o['code'] && $dr['offlineCreatedAt'] === $o['createdAt'] && $dr['clientTotal'] === (int) $o['total'] && $dr['businessDate'] === $o['businessDate'] && $dr['branchCode'] === $A::branch_code(), wp_json_encode($dr));
check('nháp từ đơn: dòng bill Z gộp lại kèm zBill, quà giữ policyRef', count($dr['lines']) === count($o['lines']) + 1 && end($dr['lines'])['zBill'] === true && end($dr['lines'])['policyRef']['key'] === 'CT1' && !isset($dr['lines'][0]['zBill']), wp_json_encode($dr['lines']));
check('nháp từ đơn: khách lẻ → retail; tiền mặt bỏ tiền thối', $dr['customer'] === ['retail' => true] && $dr['payment'] === ['mode' => 'cash', 'cashGiven' => 300000], wp_json_encode([$dr['customer'], $dr['payment']]));
check('nháp từ đơn: khách có SĐT → phone + name', $O::draft_from_order($fb(91, ['customer' => ['id' => '0912000999', 'name' => 'A', 'phone' => '0912000999']]))['customer'] === ['phone' => '0912000999', 'name' => 'A']);

// Nhật ký đổi nguồn: để trống cho chắc (không có dòng của shop → quét mọi đơn dự phòng); trả lại ở cuối mục.
$orig_srclog = get_site_option(TGS_POS_Source_Mode::LOG, null);
update_site_option(TGS_POS_Source_Mode::LOG, []);
check('nhật ký không có lần sang local của shop → không giới hạn thời điểm', $R::local_since($SITE) === '');

// Trước: shop ketoan — đơn dự phòng vào sổ, KHÔNG có dòng hộp thư (đường cũ không đổi), đối soát không báo.
g5_mode($SITE, null);
wp_set_current_user($staff);
$f1 = $fb(1);
[$st, $d] = $post_fb($f1);
check('shop ketoan: /fallback-orders ghi sổ (như trước)', $st === 200 && empty($d['skipped']) && !empty($d['ledgerIds']['sale']), "$st " . wp_json_encode($d));
check('shop ketoan: không ghi dòng hộp thư đi (máy bán tự gửi kế toán, D4)', $fbcount($f1['id']) === 0);
$rep = $R::check($today);
check('shop ketoan: đối soát không báo đơn dự phòng', empty($rep['issues']['fallback_missing_outbox']));

// Sau: shop sang local — đối soát đêm bắt đơn dự phòng còn sót, đánh dấu vào hộp thư (dead + FALLBACK_NO_PAYLOAD), chạy lại không thêm.
g5_mode($SITE, 'local');
$rep = $R::check($today);
check('shop local: đối soát (chỉ đọc) báo đơn dự phòng thiếu hộp thư, ok = false, chưa ghi gì', in_array($f1['id'], array_column($rep['issues']['fallback_missing_outbox'] ?? [], 'orderId'), true) && $rep['ok'] === false && $fbcount($f1['id']) === 0, wp_json_encode($rep['issues']['fallback_missing_outbox'] ?? []));
$rep = $R::run($today);
$r = $fbrow($f1['id']);
$pl = $r ? json_decode($r['payload'], true) : [];
check('đối soát đêm: đánh dấu 1 dòng hộp thư dead, FALLBACK_NO_PAYLOAD, cần người xem', ($rep['repaired']['fallbackFlagged'] ?? null) === 1 && $r && $r['status'] === 'dead' && strpos((string) $r['last_error'], 'FALLBACK_NO_PAYLOAD') === 0
    && $pl['needsReview'] === true && $pl['draft'] === null && $pl['code'] === $f1['code'] && (int) $pl['ledgerIds']['sale'] > 0, wp_json_encode([$rep['repaired'] ?? null, $r]));
$rep = $R::run($today);
check('chạy lại đối soát: không thêm dòng (idempotent), đơn không còn ở danh sách thiếu, vẫn hiện ở dòng hỏng', ($rep['repaired']['fallbackFlagged'] ?? null) === 0 && $fbcount($f1['id']) === 1
    && !in_array($f1['id'], array_column($rep['issues']['fallback_missing_outbox'] ?? [], 'orderId'), true) && in_array($f1['id'], array_column($rep['issues']['outbox_dead'] ?? [], 'orderId'), true), wp_json_encode($rep['counts']));
$n0 = count($calls);
$O::run();
check('dòng đánh dấu (dead) không tự gửi', count($calls) === $n0);
// Máy bán gửi lại đúng đơn dự phòng đó → dòng được thay thân đơn, về chờ gửi.
[$st, $d] = $post_fb($f1);
$r = $fbrow($f1['id']);
$pl = json_decode($r['payload'], true);
check('gửi lại đơn dự phòng đã đánh dấu → dòng về pending, có nháp (số, offlineCreatedAt), vẫn 1 dòng', $st === 200 && $r['status'] === 'pending' && (int) $r['attempts'] === 0 && $r['last_error'] === null
    && $pl['origin'] === 'fallback' && $pl['draft']['reservedCode'] === $f1['code'] && $pl['draft']['offlineCreatedAt'] === $f1['createdAt'] && $fbcount($f1['id']) === 1, wp_json_encode($r));

// Shop local nhận đơn dự phòng mới → dòng hộp thư pending NGAY, cùng giao dịch với sổ; gửi lại không thêm dòng; đã gửi thì giữ nguyên.
wp_clear_scheduled_hook($O::HOOK);
$f2 = $fb(2);
[$st, $d] = $post_fb($f2);
$r = $fbrow($f2['id']);
$pl = $r ? json_decode($r['payload'], true) : [];
check('shop local: /fallback-orders → sổ + dòng hộp thư pos.order pending có nháp + id sổ', $st === 200 && $r && $r['status'] === 'pending' && $r['ref_code'] === $f2['code'] && $pl['draft']['id'] === $f2['id'] && (int) $pl['ledgerIds']['sale'] === (int) $d['ledgerIds']['sale'], wp_json_encode([$d, $r]));
check('shop local: đã hẹn lượt gửi sau đơn dự phòng', (bool) wp_next_scheduled($O::HOOK));
[$st] = $post_fb($f2);
check('gửi lại đơn dự phòng → vẫn 1 dòng hộp thư', $st === 200 && $fbcount($f2['id']) === 1);
$wpdb->query($wpdb->prepare("UPDATE {$T} SET next_at = %s WHERE ref_id IN (%s, %s)", gmdate('Y-m-d H:i:s', time() - 1), $f1['id'], $f2['id']));
$n0 = count($calls);
$r = $O::run();
$got = array_slice($calls, $n0);
check('đường gửi nhận đơn dự phòng như đơn gốc (topic pos.order, nháp có số)', $r['sent'] >= 2 && count(array_filter($got, static function ($c) use ($f2) { return $c[0] === 'pos.order' && ($c[1]['draft']['reservedCode'] ?? '') === $f2['code']; })) === 1 && $fbrow($f2['id'])['status'] === 'sent', wp_json_encode($r));
$before = $fbrow($f2['id']);
[$st] = $post_fb($f2);
$after = $fbrow($f2['id']);
check('đã gửi kế toán rồi gửi lại đơn dự phòng → dòng giữ sent, thân không đổi', $st === 200 && $after['status'] === 'sent' && $after['payload'] === $before['payload'] && $after['sent_at'] === $before['sent_at']);
$rep = $R::check($today);
check('đối soát: đơn dự phòng đã có dòng hộp thư → không báo', empty($rep['issues']['fallback_missing_outbox']), wp_json_encode($rep['issues']['fallback_missing_outbox'] ?? []));
// Đơn dự phòng thời shop còn `ketoan` (máy đã tự phát lại lên kế toán) → không gắn cờ sau khi sang local; đơn dự phòng từ lúc sang local mà mất dòng hộp thư → gắn cờ.
g5_mode($SITE, null);
$f4 = $fb(4);
[$st] = $post_fb($f4);
check('shop ketoan: thêm đơn dự phòng (không dòng hộp thư)', $st === 200 && $fbcount($f4['id']) === 0);
$at = date('Y-m-d H:i:s', strtotime(current_time('mysql')) + 1);
update_site_option(TGS_POS_Source_Mode::LOG, [['blog' => $SITE, 'from' => 'ketoan', 'to' => 'local', 'user' => 1, 'at' => $at], ['blog' => $SITE, 'from' => 'local', 'to' => 'ketoan', 'user' => 1, 'at' => '2020-01-01 00:00:00']]);
check('lúc sang local = dòng nhật ký mới nhất của shop có to = local', $R::local_since($SITE) === $at);
g5_mode($SITE, 'local');
$rep = $R::check($today);
check('đơn dự phòng ghi TRƯỚC lúc shop sang local → không báo / không gắn cờ', !in_array($f4['id'], array_column($rep['issues']['fallback_missing_outbox'] ?? [], 'orderId'), true), wp_json_encode($rep['issues']['fallback_missing_outbox'] ?? []));
// Đơn dự phòng bán SAU lúc sang local (giờ bán trên đơn) mà mất dòng hộp thư (vd. ghi trước khi bản này lên) → báo.
$f5 = $fb(5, ['createdAt' => gmdate('Y-m-d\\TH:i:s\\Z', strtotime($at . ' UTC') + 120)]);
[$st] = $post_fb($f5);
$wpdb->query($wpdb->prepare("DELETE FROM {$T} WHERE ref_id = %s", $f5['id']));
$rep = $R::check($today);
$miss = array_column($rep['issues']['fallback_missing_outbox'] ?? [], 'orderId');
check('đơn dự phòng bán SAU lúc sang local mà thiếu dòng hộp thư → báo (đơn trước lúc đó vẫn không báo)', $st === 200 && in_array($f5['id'], $miss, true) && !in_array($f4['id'], $miss, true), wp_json_encode([$st, $miss]));
if ($orig_srclog === null) delete_site_option(TGS_POS_Source_Mode::LOG); else update_site_option(TGS_POS_Source_Mode::LOG, $orig_srclog);

// Lỗi ghi hộp thư (bảng hỏng) → huỷ cả bản sao (không có sổ mà thiếu hộp thư).
$f3 = $fb(3);
$wpdb->query("RENAME TABLE {$T} TO {$T}_tam");
$wpdb->suppress_errors(true);
[$st] = $post_fb($f3);
$wpdb->suppress_errors(false);
$wpdb->query("RENAME TABLE {$T}_tam TO {$T}");
$has = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $f3['id']));
check('ghi hộp thư lỗi → 500, sổ không ghi (một giao dịch)', $st >= 500 && $has === 0, "$st has=$has");
wp_set_current_user($admin);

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
