<?php
/**
 * [2026-12-24 02:44 PM Võ Hoàng] Góp ý 24/12: trang đăng nhập POS + chặn wp-admin — test trong WordPress thử (.local) (đóng góp)
 * Tạo tạm một tài khoản thu ngân (vai trò không có manage_options) ở shop đang chạy, kiểm:
 *   - thu ngân bị chặn wp-admin, ẩn thanh quản trị; quản trị mạng không bị;
 *   - login_redirect / logout_redirect với WP_User thật;
 *   - đăng nhập qua form POS (wp_signon thật): nonce sai, sai mật khẩu 5 lần → khoá 15 phút, đúng → vào được.
 * Xoá tài khoản tạm khi xong.
 *
 *   WP_HOST=shop2.thegioisua.local php.exe -c <php.ini> wp-content/plugins/tgs_pos/tests/test-pos-login-wp.php
 *   (chạy từ worktree ngoài thư mục WP: đặt WP_LOAD=<đường dẫn wp-load.php>)
 */
if (PHP_SAPI !== 'cli') exit;
if (!defined('ABSPATH')) {
    $_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
    $_SERVER['REQUEST_URI'] = '/';
    require getenv('WP_LOAD') ?: dirname(__DIR__, 4) . '/wp-load.php';
}
$tgs_host = (string) parse_url(network_site_url(), PHP_URL_HOST);
if (!preg_match('/\.local$/i', $tgs_host)) {
    fwrite(STDERR, "Từ chối: chỉ chạy trên WordPress thử (.local).\n");
    exit(1);
}
if (!class_exists('TGS_POS_Login')) {
    require dirname(__DIR__) . '/includes/class-tgs-pos-login.php';
}
add_filter('send_auth_cookies', '__return_false'); // CLI: không gửi cookie

$failed = 0;
$check = function ($name, $got, $want) use (&$failed) {
    $ok = $got === $want;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "\n       muốn " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n       được " . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) $failed++;
};

$blog = get_current_blog_id();
echo "Site {$blog}: " . home_url('/') . "\n";
$login = 'tgs_pos_login_test_' . wp_generate_password(6, false);
$pass = wp_generate_password(16, false);
$uid = wp_create_user($login, $pass, $login . '@example.invalid');
if (is_wp_error($uid)) { echo 'Không tạo được tài khoản thử: ' . $uid->get_error_message() . "\n"; exit(1); }
$role = get_role('author') ? 'author' : 'subscriber';
if (is_multisite()) add_user_to_blog($blog, $uid, $role); else (new WP_User($uid))->set_role($role);
$cashier = new WP_User($uid);
$admin = get_user_by('id', 1);
$pos = home_url('/pos/');

try {
    echo "Quyền wp-admin\n";
    wp_set_current_user($uid);
    $check("thu ngân ({$role}) không dùng wp-admin", TGS_POS_Login::current_can_use_admin(), false);
    $check('thu ngân: ẩn thanh quản trị', TGS_POS_Login::filter_admin_bar(true), false);
    wp_set_current_user(1);
    $check('quản trị (user 1) dùng wp-admin', TGS_POS_Login::current_can_use_admin(), true);
    $check('quản trị: giữ thanh quản trị', TGS_POS_Login::filter_admin_bar(true), true);

    echo "Đích chuyển hướng\n";
    $check('thu ngân đăng nhập wp-login.php → POS', TGS_POS_Login::filter_login_redirect(admin_url(), '', $cashier), $pos);
    $check('quản trị đăng nhập → wp-admin', TGS_POS_Login::filter_login_redirect(admin_url(), '', $admin), admin_url());
    $check('lỗi đăng nhập (WP_Error) → giữ', TGS_POS_Login::filter_login_redirect(admin_url(), '', new WP_Error('x')), admin_url());
    $check('đăng xuất từ máy bán → trang đăng nhập POS', TGS_POS_Login::filter_logout_redirect(home_url('pos'), home_url('pos'), $admin), $pos . '?dang_xuat=1');
    $check('thu ngân đăng xuất ở wp-login.php → POS', TGS_POS_Login::filter_logout_redirect('wp-login.php?loggedout=true', '', $cashier), $pos . '?dang_xuat=1');

    echo "Form đăng nhập POS (wp_signon thật)\n";
    wp_set_current_user(0);
    $post = new ReflectionMethod('TGS_POS_Login', 'handle_post');
    $post->setAccessible(true);
    $_POST[TGS_POS_Login::NONCE_FIELD] = 'sai';
    $check('nonce sai', $post->invoke(null, $login, $pass, false), TGS_POS_Login::error_text('bad_nonce'));
    $_POST[TGS_POS_Login::NONCE_FIELD] = wp_create_nonce(TGS_POS_Login::NONCE_ACTION);
    $key = TGS_POS_Login::fail_key($login);
    delete_site_transient($key);
    $check('thiếu mật khẩu', $post->invoke(null, $login, '', false), 'Nhập mật khẩu.');
    for ($i = 1; $i <= 4; $i++) {
        $check("sai mật khẩu lần {$i}", $post->invoke(null, $login, 'sai-' . $i, false), 'Tài khoản hoặc mật khẩu không đúng.');
    }
    $check('sai lần 5 → khoá', $post->invoke(null, strtoupper($login), 'sai-5', false), 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.');
    $check('đang khoá: đúng mật khẩu vẫn chặn', $post->invoke(null, $login, $pass, false), 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.');
    $check('đang khoá: gõ email cũng chặn', $post->invoke(null, $login . '@example.invalid', $pass, false), 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.');
    delete_site_transient($key);
    $check('tài khoản không có', $post->invoke(null, 'khong_co_' . $login, 'x', false), 'Tài khoản hoặc mật khẩu không đúng.');
    delete_site_transient(TGS_POS_Login::fail_key('khong_co_' . $login));
    $check('đúng mật khẩu → vào', $post->invoke(null, $login, $pass, true), true);
    $check('đã đăng nhập đúng người', get_current_user_id(), (int) $uid);
    $check('đếm lần sai đã xoá', get_site_transient($key), false);
} finally {
    wp_set_current_user(1);
    if (is_multisite()) {
        require_once ABSPATH . 'wp-admin/includes/ms.php';
        wpmu_delete_user($uid);
    } else {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($uid);
    }
    unset($_POST[TGS_POS_Login::NONCE_FIELD]);
}

echo $failed ? "\n$failed FAIL\n" : "\nTất cả PASS\n";
exit($failed ? 1 : 0);
