<?php
/**
 * [2026-12-24 02:44 PM Võ Hoàng] Góp ý 24/12: trang đăng nhập POS + chặn wp-admin cho nhân viên (đóng góp)
 * Test các hàm thuần của TGS_POS_Login (không cần WP / DB): ai bị chặn wp-admin, cổng nào được miễn, đích sau đăng nhập /
 * đăng xuất, câu báo lỗi, khoá đếm lần sai, đường quay lại.
 *
 *   php wp-content/plugins/tgs_pos/tests/test-pos-login-rules.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-tgs-pos-login.php';

$failed = 0;
$check = function ($name, $got, $want) use (&$failed) {
    $ok = $got === $want;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "\n       muốn " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n       được " . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) $failed++;
};
$L = 'TGS_POS_Login';

echo "Ai được dùng wp-admin\n";
$check('quản trị mạng', $L::can_use_admin_rule(true, false), true);
$check('quản trị shop (manage_options)', $L::can_use_admin_rule(false, true), true);
$check('thu ngân / bán hàng → chặn', $L::can_use_admin_rule(false, false), false);

echo "Cổng được miễn\n";
$check('admin-ajax.php', $L::is_exempt_admin_request('admin-ajax.php', []), true);
$check('admin-post.php', $L::is_exempt_admin_request('admin-post.php', []), true);
$check('async-upload.php', $L::is_exempt_admin_request('async-upload.php', []), true);
$check('cờ DOING_AJAX', $L::is_exempt_admin_request('index.php', ['ajax' => true]), true);
$check('cron', $L::is_exempt_admin_request('index.php', ['cron' => true]), true);
$check('REST', $L::is_exempt_admin_request('index.php', ['rest' => true]), true);
$check('WP-CLI', $L::is_exempt_admin_request('index.php', ['cli' => true]), true);
$check('bảng tin index.php → không miễn', $L::is_exempt_admin_request('index.php', []), false);
$check('profile.php → không miễn', $L::is_exempt_admin_request('profile.php', ['ajax' => false]), false);
$check('admin.php?page=… → không miễn', $L::is_exempt_admin_request('admin.php', []), false);

echo "Trang wp-admin được mở riêng (filter tgs_pos_login_open_admin_pages)\n";
$open = ['tgs-pos-return-approvals'];
$check('admin.php?page=tgs-pos-return-approvals có trong danh sách → mở', $L::admin_page_open_rule('admin.php', 'tgs-pos-return-approvals', $open), true);
$check('đường đầy đủ /wp-admin/admin.php → mở', $L::admin_page_open_rule('/wp-admin/admin.php', 'tgs-pos-return-approvals', $open), true);
$check('trang khác → chặn', $L::admin_page_open_rule('admin.php', 'tgs-pos-engine', $open), false);
$check('không có page → chặn', $L::admin_page_open_rule('admin.php', '', $open), false);
$check('danh sách rỗng → chặn', $L::admin_page_open_rule('admin.php', 'tgs-pos-return-approvals', []), false);
$check('cùng slug nhưng không phải admin.php (options-general.php) → chặn', $L::admin_page_open_rule('options-general.php', 'tgs-pos-return-approvals', $open), false);

echo "Địa chỉ wp-admin\n";
$admin = 'http://shop2.tgs.local/wp-admin/';
$check('admin_url()', $L::is_admin_target($admin, $admin), true);
$check('https cùng đường dẫn', $L::is_admin_target('https://shop2.tgs.local/wp-admin/profile.php', $admin), true);
$check('wp-admin tương đối', $L::is_admin_target('wp-admin/', $admin), true);
$check('/wp-admin-x không phải', $L::is_admin_target('http://shop2.tgs.local/wp-admin-x/', $admin), false);
$check('/pos/ không phải', $L::is_admin_target('http://shop2.tgs.local/pos/', $admin), false);
$check('multisite thư mục con', $L::is_admin_target('http://tgs.local/shop2/wp-admin/', 'http://tgs.local/shop2/wp-admin/'), true);

echo "Đích sau đăng nhập wp-login.php\n";
$pos = 'http://shop2.tgs.local/pos/';
$check('thu ngân, đích mặc định wp-admin → POS', $L::login_target_rule($admin, '', true, $pos, $admin), $pos);
$check('thu ngân, xin wp-admin/profile.php → POS', $L::login_target_rule($admin . 'profile.php', $admin . 'profile.php', true, $pos, $admin), $pos);
$check('thu ngân, xin /pos/orders/ → giữ', $L::login_target_rule('http://shop2.tgs.local/pos/orders/', 'http://shop2.tgs.local/pos/orders/', true, $pos, $admin), 'http://shop2.tgs.local/pos/orders/');
$check('quản trị, wp-admin → giữ', $L::login_target_rule($admin, '', false, $pos, $admin), $admin);

echo "Đích sau đăng xuất\n";
$check('đăng xuất từ POS (home_url(\'pos\'))', $L::logout_target_rule('http://shop2.tgs.local/pos', 'http://shop2.tgs.local/pos', false, $pos), $pos . '?dang_xuat=1');
$check('đăng xuất từ màn con POS → giữ màn', $L::logout_target_rule('http://shop2.tgs.local/pos/orders/', 'http://shop2.tgs.local/pos/orders/', false, $pos), 'http://shop2.tgs.local/pos/orders/?dang_xuat=1');
$check('thu ngân đăng xuất ở wp-login.php → POS', $L::logout_target_rule('wp-login.php?loggedout=true', '', true, $pos), $pos . '?dang_xuat=1');
$check('quản trị đăng xuất wp-admin → giữ', $L::logout_target_rule('wp-login.php?loggedout=true', '', false, $pos), 'wp-login.php?loggedout=true');
$check('/position không phải POS', $L::logout_target_rule('http://shop2.tgs.local/position/', 'http://shop2.tgs.local/position/', false, $pos), 'http://shop2.tgs.local/position/');

echo "Câu báo lỗi\n";
$check('sai mật khẩu', $L::error_text('incorrect_password', '<strong>Error:</strong> The password…'), 'Tài khoản hoặc mật khẩu không đúng.');
$check('không có tài khoản (không lộ tài khoản có hay không)', $L::error_text('invalid_username'), 'Tài khoản hoặc mật khẩu không đúng.');
$check('thiếu tài khoản', $L::error_text('empty_username'), 'Nhập tài khoản.');
$check('khoá tạm', $L::error_text('too_many_attempts'), 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.');
$check('nonce hết hạn', $L::error_text('bad_nonce'), 'Trang đăng nhập đã hết hạn. Tải lại trang rồi đăng nhập lại.');
$check('lỗi plugin bảo vệ: bỏ thẻ HTML', $L::error_text('limit_login', '<b>Lỗi:</b> Quá nhiều lần.   Đợi 20 phút.'), 'Lỗi: Quá nhiều lần. Đợi 20 phút.');
$check('lỗi lạ rỗng', $L::error_text('x', ''), 'Không đăng nhập được. Thử lại.');

echo "Khoá đếm lần sai\n";
$check('không phân biệt hoa thường / khoảng trắng', $L::fail_key(' ThuNgan01 '), $L::fail_key('thungan01'));
$check('tài khoản khác → khoá khác', $L::fail_key('a') === $L::fail_key('b'), false);
$check('độ dài khoá transient ≤ 172', strlen($L::fail_key(str_repeat('x', 500))) <= 172, true);

echo "Đường quay lại sau đăng nhập\n";
$check('gốc', $L::return_path(''), '/pos/');
$check('màn con', $L::return_path('orders'), '/pos/orders/');
$check('nhiều cấp', $L::return_path('sale/abc/'), '/pos/sale/abc/');
$check('bỏ ..', $L::return_path('../../wp-admin'), '/pos/wp-admin/');

echo $failed ? "\n$failed FAIL\n" : "\nTất cả PASS\n";
exit($failed ? 1 : 0);
