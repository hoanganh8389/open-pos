<?php
/**
 * S-CD-5 (25/11/2026): website thôi đẩy chính sách tích điểm sang kế toán; shop POS React khoá màn khai tích điểm (chỉ xem).
 * Từ 26/11 mọi shop là POS React (không còn cờ tgs_pos_engine) → mọi shop khoá; bỏ nạp số dư điểm cũ ("tất cả bắt đầu từ 0").
 * Chạy trên máy dev, blog 2 và blog 3.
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
check('blog 2: màn tích điểm khoá', apply_filters('tgs_loyalty_admin_locked', false) === true);
restore_current_blog();
update_blog_option(3, 'tgs_pos_engine', 'legacy'); // cờ cũ còn sót trong DB không còn tác dụng
switch_to_blog(3);
check('blog 3 dù còn cờ legacy cũ: vẫn React, màn tích điểm khoá', apply_filters('tgs_loyalty_admin_locked', false) === true);
restore_current_blog();
if ($old3 === null || $old3 === false) delete_blog_option(3, 'tgs_pos_engine'); else update_blog_option(3, 'tgs_pos_engine', $old3);

check('bỏ nạp số dư điểm cũ: không còn push_opening', !method_exists('TGS_POS_Loyalty_Push', 'push_opening'));
check('không còn móc nạp số dư theo cờ tgs_pos_engine', has_action('update_option_tgs_pos_engine') === false && has_action('add_option_tgs_pos_engine') === false);
check('lịch nạp số dư còn sót được dọn ở init', has_action('init', ['TGS_POS_Loyalty_Push', 'unschedule_opening']) !== false);

add_filter('tgs_pos_loyalty_push_enabled', '__return_true');
check('filter bật lại được việc đẩy', TGS_POS_Loyalty_Push::push_enabled() === true);
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
