<?php
/**
 * Kiểm cổng QR của POS React (TGS_POS_Qr_Gateway, việc C2) trên DB thật của site WP, blog 2.
 * Ngân hàng và module pos được thay bằng filter (tgs_pos_qr_bank_search, tgs_pos_qr_notify_pre); tài khoản nhận lấy từ
 * file JSON tạm (ttck_account_file_path). Dữ liệu tạm: ttck_payments source = pos_react, source_ref test-qr-*; dọn sau khi chạy.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-qr-gateway.php
 *
 * [2027-01-01 Võ Hoàng] Môi trường: Cần thư mục plugin thanh-toan-chuyen-khoan trong wp-content/plugins (bài tự nạp ttck.php, không cần bật).
 * Cách dựng WP tạm + lệnh chạy: docs/view-framework/TEST-CAN-MOI-TRUONG.md.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = 2;
switch_to_blog($BLOG);
// Shop thật bật plugin chuyển khoản theo từng site; LocalWP chưa bật thì nạp tay để kiểm.
if (!class_exists('TTCK_API')) require_once WP_PLUGIN_DIR . '/thanh-toan-chuyen-khoan/ttck.php';
if (!class_exists('TTCK_API') || !class_exists('TGS_POS_Qr_Gateway')) { echo "SKIP: thiếu TTCK hoặc cổng QR\n"; exit(1); }
TTCK_Payments::maybe_install();
wp_set_current_user(1);

// Tài khoản nhận giả cho blog 2 + bật nhận chuyển khoản.
$file = sys_get_temp_dir() . '/tgs-qr-accounts.json';
file_put_contents($file, wp_json_encode(['shops' => [(string) $BLOG => ['accounts' => ['vietinbank' => ['account_number' => '108000000001', 'account_name' => 'TGS TEST', 'enabled' => true]]]]]));
add_filter('ttck_account_file_path', function () use ($file) { return $file; });
TTCK_Account_File::read(true);
add_filter('option_ttck', function ($v) { $v = is_array($v) ? $v : []; $v['bank_transfer']['enabled'] = 'yes'; return $v; });

// Ngân hàng giả + module pos giả.
$GLOBALS['bank'] = [];
$GLOBALS['pos_reply'] = ['state' => 'done', 'message' => ''];
$GLOBALS['notified'] = [];
add_filter('tgs_pos_qr_bank_search', function () { return ['ok' => true, 'list' => $GLOBALS['bank']]; });
add_filter('tgs_pos_qr_notify_pre', function ($pre, $body) { $GLOBALS['notified'][] = $body; return $GLOBALS['pos_reply']; }, 10, 2);
function bank($desc, $amount) { $GLOBALS['bank'][] = ['id' => 'FT' . rand(), 'amount' => $amount, 'transactionDescription' => $desc, 'tranTime' => current_time('mysql')]; delete_transient('tgs_pos_qr_bank_' . get_current_blog_id()); }

rest_get_server();
function req($method, $path, $body = null) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1/qr' . $path);
    if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r);
    return [$res->get_status(), $res->get_data()];
}
$RUN = substr(md5((string) microtime(true)), 0, 6);
function order_id($n) { global $RUN; return "test-qr-$RUN-$n"; }
$in5 = gmdate('c', time() + 300);

try {
    // 1. Tạo mã: nội dung theo mã phiếu, tài khoản của shop, hạn theo module pos.
    [$st, $s1] = req('POST', '', ['orderId' => order_id(1), 'code' => '26002BT77771', 'amount' => 325000, 'expiresAt' => $in5]);
    check('tạo mã 200', $st === 200, json_encode($s1));
    check('nội dung TT QR <mã phiếu> TGS<SHOP>', strpos($s1['content'] ?? '', 'TT QR 26002BT77771 TGS') === 0, $s1['content'] ?? '');
    check('tài khoản của shop', ($s1['accountNo'] ?? '') === '108000000001');
    check('hạn khớp module pos (±2s)', abs(strtotime($s1['expiresAt']) - strtotime($in5)) <= 2, $s1['expiresAt'] . ' vs ' . $in5);
    check('trạng thái chờ', $s1['status'] === 'waiting');
    [, $again] = req('POST', '', ['orderId' => order_id(1), 'code' => '26002BT77771', 'amount' => 325000, 'expiresAt' => $in5]);
    check('mở lại cùng hạn → cùng mã', $again['paymentId'] === $s1['paymentId']);

    // 2. Sao kê: sai tiền → lệch; mã nằm giữa chuỗi số dài hơn → không tính; đúng → báo module pos, đã trả.
    bank('CT TT QR 26002BT77771 TGS', 300000);
    bank('TT QR 926002BT777719', 325000);
    [, $s] = req('GET', '/' . order_id(1));
    check('đúng mã sai tiền → amount_mismatch', $s['status'] === 'amount_mismatch', $s['status']);
    check('chưa báo module pos', count($GLOBALS['notified']) === 0);
    bank('MBVCB.1 TT QR 26002BT77771 TGSSHOP chuyen', 325000);
    [, $s] = req('GET', '/' . order_id(1));
    check('khớp → paid + notify done', $s['status'] === 'paid' && ($s['notify'] ?? '') === 'done', json_encode($s));
    $n = end($GLOBALS['notified']);
    check('báo module pos đúng đơn / mã / tiền / giao dịch', $n['orderId'] === order_id(1) && $n['paymentRef'] === $s1['paymentId'] && $n['amount'] === 325000 && !empty($n['bankTxn']['description']) && empty($n['manual']));

    // 3. Bấm tay: module pos từ chối → 409, mã vẫn chờ; nhận → đã trả, lưu người bấm + ghi chú.
    [, $s2] = req('POST', '', ['orderId' => order_id(2), 'code' => '26002BT77772', 'amount' => 50000, 'expiresAt' => $in5]);
    $GLOBALS['pos_reply'] = ['state' => 'rejected', 'message' => 'Không còn đủ hàng để chốt đơn'];
    [$st, $e] = req('POST', '/' . order_id(2) . '/confirm', ['note' => 'thấy GD trên merchant']);
    check('module pos từ chối → 409 + lý do', $st === 409 && strpos($e['message'], 'đủ hàng') !== false, $st . json_encode($e));
    check('mã vẫn chờ', TTCK_API::get_payment((int) $s2['paymentId'])['status'] === 'pending');
    $GLOBALS['pos_reply'] = ['state' => 'pending', 'message' => 'timeout'];
    [$st] = req('POST', '/' . order_id(2) . '/confirm', ['note' => '']);
    check('module pos không trả lời → 503, chưa đánh dấu trả', $st === 503 && TTCK_API::get_payment((int) $s2['paymentId'])['status'] === 'pending');
    $GLOBALS['pos_reply'] = ['state' => 'done', 'message' => ''];
    [$st, $s] = req('POST', '/' . order_id(2) . '/confirm', ['note' => 'thấy GD trên merchant']);
    check('bấm tay → paid', $st === 200 && $s['status'] === 'paid', json_encode($s));
    $n = end($GLOBALS['notified']);
    check('lưu vết: người bấm, ghi chú, ngân hàng chưa thấy', ($n['manual']['by']['id'] ?? '') === '1' && $n['manual']['note'] === 'thấy GD trên merchant' && $n['manual']['bankSawPayment'] === false && $n['manual']['waitedSeconds'] >= 0, json_encode($n['manual'] ?? null));

    // 4. Ngân hàng báo có nhưng module pos không trả lời: vẫn ghi đã trả (tiền đã về), vào hàng đợi, cron báo lại.
    [, $s3] = req('POST', '', ['orderId' => order_id(3), 'code' => '26002BT77773', 'amount' => 70000, 'expiresAt' => $in5]);
    $GLOBALS['pos_reply'] = ['state' => 'pending', 'message' => 'timeout'];
    bank('TT QR 26002BT77773 TGS', 70000);
    [, $s] = req('GET', '/' . order_id(3));
    check('paid + notify pending', $s['status'] === 'paid' && $s['notify'] === 'pending', json_encode($s));
    $q = get_option(TGS_POS_Qr_Gateway::QUEUE_OPTION, []);
    check('vào hàng đợi báo lại', isset($q[(int) $s3['paymentId']]));
    $GLOBALS['pos_reply'] = ['state' => 'done', 'message' => ''];
    TGS_POS_Qr_Gateway::retry_queue();
    [, $s] = req('GET', '/' . order_id(3));
    check('cron báo lại xong → notify done, ra khỏi hàng đợi', $s['notify'] === 'done' && !isset(get_option(TGS_POS_Qr_Gateway::QUEUE_OPTION, [])[(int) $s3['paymentId']]), json_encode($s));

    // 5. Mã hết hạn rồi ngân hàng mới báo có: vẫn nhận (TTCK không settle mã hết hạn → ghi tay kèm giao dịch).
    [, $s4] = req('POST', '', ['orderId' => order_id(4), 'code' => '26002BT77774', 'amount' => 90000, 'expiresAt' => $in5]);
    $wpdb->update(TTCK_Payments::table(), ['expires_at' => date('Y-m-d H:i:s', strtotime(current_time('mysql')) - 60)], ['id' => (int) $s4['paymentId']]);
    [, $s] = req('GET', '/' . order_id(4));
    check('hết hạn → expired', $s['status'] === 'expired', $s['status']);
    bank('TT QR 26002BT77774 TGS', 90000);
    [, $s] = req('GET', '/' . order_id(4));
    check('báo có sau hạn → paid + notify done', $s['status'] === 'paid' && $s['notify'] === 'done', json_encode($s));

    // 6. Tạo mã mới: mã cũ huỷ, mã mới cùng nội dung, hạn mới; huỷ đơn → mã huỷ.
    [, $s5] = req('POST', '', ['orderId' => order_id(5), 'code' => '26002BT77775', 'amount' => 10000, 'expiresAt' => $in5]);
    $in10 = gmdate('c', time() + 600);
    [$st, $s] = req('POST', '/' . order_id(5) . '/regenerate', ['expiresAt' => $in10]);
    check('tạo mã mới: id mới, cùng nội dung, hạn mới', $st === 200 && $s['paymentId'] !== $s5['paymentId'] && $s['content'] === $s5['content'] && abs(strtotime($s['expiresAt']) - strtotime($in10)) <= 2, json_encode($s));
    check('mã cũ đã huỷ', TTCK_API::get_payment((int) $s5['paymentId'])['status'] === 'cancelled');
    [, $s] = req('DELETE', '/' . order_id(5));
    check('huỷ đơn → mã huỷ', $s['status'] === 'cancelled');

    // 7. Không đăng nhập → 401.
    wp_set_current_user(0);
    [$st] = req('GET', '/' . order_id(1));
    check('chưa đăng nhập → 401', $st === 401, (string) $st);
} finally {
    $wpdb->query($wpdb->prepare('DELETE FROM ' . TTCK_Payments::table() . ' WHERE source = %s AND source_ref LIKE %s', 'pos_react', 'test-qr-' . $RUN . '%'));
    $q = get_option(TGS_POS_Qr_Gateway::QUEUE_OPTION, []);
    if (is_array($q) && !$q) delete_option(TGS_POS_Qr_Gateway::QUEUE_OPTION);
    delete_transient('tgs_pos_qr_bank_' . $BLOG);
    wp_clear_scheduled_hook(TGS_POS_Qr_Gateway::RETRY_HOOK);
    @unlink($file);
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
