<?php
/**
 * S-CD-5 (25/11/2026): website thôi đẩy chính sách tích điểm sang kế toán; shop POS React khoá màn khai tích điểm (chỉ xem),
 * shop POS cũ không đổi. Chạy trên máy dev, blog 2 (React) và blog 3.
 *   php.exe -c <php.ini của site> wp-content/plugins/tgs_pos/tests/test-cat-day-tich-diem.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

check('mặc định thôi đẩy', TGS_POS_Loyalty_Push::push_enabled() === false);
check('không còn lịch đẩy hằng giờ được đăng ký', has_action(TGS_POS_Loyalty_Push::HOOK, ['TGS_POS_Loyalty_Push', 'push_all']) === false);
check('lưu chính sách không còn hẹn đẩy', has_action('wp_ajax_tgs_loyalty_policy_save', ['TGS_POS_Loyalty_Push', 'soon']) === false);
foreach (TGS_POS_Loyalty_Push::LOCKED_ACTIONS as $a) {
    check("chặn ghi wp_ajax_tgs_loyalty_{$a} trước handler gốc", has_action('wp_ajax_tgs_loyalty_' . $a, ['TGS_POS_Loyalty_Push', 'block_write']) === 0);
}
check('chỉ xem / đọc không bị chặn', has_action('wp_ajax_tgs_loyalty_policy_list', ['TGS_POS_Loyalty_Push', 'block_write']) === false);

$old3 = get_blog_option(3, 'tgs_pos_engine', null);
switch_to_blog(2);
check('shop POS React (blog 2): màn tích điểm khoá', apply_filters('tgs_loyalty_admin_locked', false) === true);
restore_current_blog();
update_blog_option(3, 'tgs_pos_engine', 'legacy');
switch_to_blog(3);
check('shop POS cũ (blog 3): màn tích điểm không khoá', apply_filters('tgs_loyalty_admin_locked', false) === false);
restore_current_blog();
if ($old3 === null || $old3 === false) delete_blog_option(3, 'tgs_pos_engine'); else update_blog_option(3, 'tgs_pos_engine', $old3);

add_filter('tgs_pos_loyalty_push_enabled', '__return_true');
check('filter bật lại được việc đẩy', TGS_POS_Loyalty_Push::push_enabled() === true);
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
