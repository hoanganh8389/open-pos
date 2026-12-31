<?php
/**
 * [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: kiểm REST đổi mật khẩu trên POS (đóng góp)
 *   POST tgs-pos/v1/me/password — chưa đăng nhập 401; sai mật khẩu hiện tại 400; luật 422; đổi được → phiên hiện tại còn, phiên khác
 *   mất; sai 5 lần → 429.
 * AN TOÀN: chạy trên người dùng TẠM tạo trong lúc kiểm (xoá ở cuối), không đụng tài khoản thật.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-password-rest.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
if (getenv('WP_ROOT')) $dir = getenv('WP_ROOT'); // chạy từ worktree ngoài cây WP
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

if (!class_exists('TGS_POS_Password_Gateway')) require_once dirname(__DIR__) . '/includes/class-tgs-pos-password-gateway.php';
rest_get_server();
function req($body) {
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/me/password');
    $r->set_header('content-type', 'application/json');
    $r->set_body(wp_json_encode($body));
    $res = rest_do_request($r);
    $data = $res->get_data();
    return [$res->get_status(), json_decode(wp_json_encode($data), true)];
}

$login = 'tgs_pos_pw_test_' . wp_generate_password(6, false);
$uid = wp_insert_user(['user_login' => $login, 'user_pass' => 'cu-123456', 'user_email' => $login . '@example.invalid']);
if (is_wp_error($uid)) { echo 'FAIL tạo người dùng tạm: ' . $uid->get_error_message() . "\n"; exit(1); }
try {
    wp_set_current_user(0);
    [$st] = req(['current' => 'x', 'next' => 'y']);
    check('chưa đăng nhập → 401', $st === 401, (string) $st);

    // [2026-12-31 Võ Hoàng] Gộp main→dev: cổng chung TGS_POS_Rest_Guard chặn mọi route tgs-pos/v1 với người không được dùng POS ở site
    // (người đăng ký → 403 POS-AUTH-FORBIDDEN_SITE). Người dùng tạm cần vai trò trên mức người đăng ký như nhân viên POS thật.
    wp_set_current_user($uid);
    [$st, $b] = req(['current' => 'cu-123456', 'next' => 'moi-12345']);
    check('người đăng ký (không được dùng POS ở site) → 403 POS-AUTH-FORBIDDEN_SITE, không đổi', $st === 403 && ($b['code'] ?? '') === 'POS-AUTH-FORBIDDEN_SITE' && wp_check_password('cu-123456', get_userdata($uid)->user_pass, $uid), $st . ' ' . json_encode($b));
    (new WP_User($uid))->set_role('editor');
    clean_user_cache($uid);
    wp_set_current_user(0);
    wp_set_current_user($uid);
    $sessions = WP_Session_Tokens::get_instance($uid);
    $exp = time() + 14 * DAY_IN_SECONDS;
    $mine = $sessions->create($exp);
    $other = $sessions->create($exp);
    $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($uid, $exp, 'logged_in', $mine);

    [$st, $b] = req(['current' => 'sai-mat-khau', 'next' => 'moi-12345']);
    check('sai mật khẩu hiện tại → 400 wrong_password', $st === 400 && ($b['code'] ?? '') === 'wrong_password', $st . ' ' . json_encode($b));
    check('lỗi gắn ô current', ($b['data']['details']['field'] ?? '') === 'current', json_encode($b));
    [$st, $b] = req(['current' => 'cu-123456', 'next' => 'ngan']);
    check('mới < 8 ký tự → 422', $st === 422 && ($b['code'] ?? '') === 'password_too_short', $st . ' ' . json_encode($b));
    [$st, $b] = req(['current' => 'cu-123456', 'next' => 'cu-123456']);
    check('mới trùng cũ → 422', $st === 422 && ($b['code'] ?? '') === 'password_same', $st . ' ' . json_encode($b));

    [$st, $b] = req(['current' => 'cu-123456', 'next' => 'moi-12345']);
    check('đổi được → 200', $st === 200 && !empty($b['ok']), $st . ' ' . json_encode($b));
    $u = get_userdata($uid);
    check('mật khẩu mới có hiệu lực', wp_check_password('moi-12345', $u->user_pass, $uid));
    $sessions = WP_Session_Tokens::get_instance($uid);
    check('phiên hiện tại còn', $sessions->verify($mine));
    check('phiên khác đã bị xoá', !$sessions->verify($other));
    check('lần sai đã xoá khi đổi được', get_site_transient('tgs_pos_pw_fail_' . $uid) === false);

    for ($i = 1; $i <= 4; $i++) req(['current' => 'sai', 'next' => 'moi-99999']);
    [$st] = req(['current' => 'sai', 'next' => 'moi-99999']);
    check('sai lần 5 → 429', $st === 429, (string) $st);
    [$st] = req(['current' => 'moi-12345', 'next' => 'moi-99999']);
    check('đang bị khoá thì đúng mật khẩu cũng 429', $st === 429, (string) $st);
} finally {
    delete_site_transient('tgs_pos_pw_fail_' . $uid);
    require_once ABSPATH . 'wp-admin/includes/user.php';
    if (is_multisite()) { require_once ABSPATH . 'wp-admin/includes/ms.php'; wpmu_delete_user($uid); } else { wp_delete_user($uid); }
}
ob_end_flush();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
