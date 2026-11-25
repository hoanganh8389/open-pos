<?php
/**
 * Mặc định POS React (25/11/2026): shop chưa đặt cờ tgs_pos_engine chạy React khi kế toán đã nối, chưa nối thì POS cũ;
 * shop đã đặt cờ giữ nguyên. Chạy trên máy dev, blog 3 (dọn cờ về như cũ sau khi chạy).
 *   php.exe -c <php.ini của site> wp-content/plugins/tgs_pos/tests/test-mac-dinh-react.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('TGS_TEST_BLOG') ?: 3);
$old = get_blog_option($BLOG, 'tgs_pos_engine', null);
$cache = new ReflectionProperty('TGS_POS_React_Shell', 'ready_cache');
$cache->setAccessible(true);
$set_ready = function ($ok) use ($cache, $BLOG) { $c = $cache->getValue(); $c[$BLOG] = $ok; $cache->setValue(null, $c); };

try {
    delete_blog_option($BLOG, 'tgs_pos_engine');
    $set_ready(true);
    check('chưa đặt cờ + kế toán đã nối → React', TGS_POS_React_Shell::engine($BLOG) === 'react' && TGS_POS_React_Shell::is_react($BLOG));
    check('trang Máy bán của shop cũng thấy React', TGS_POS_Engine_Switch::engine($BLOG) === 'react');
    $set_ready(false);
    check('chưa đặt cờ + chưa nối kế toán → POS cũ (không dừng bán)', TGS_POS_React_Shell::engine($BLOG) === 'legacy');
    $set_ready(true);
    add_filter('tgs_pos_default_engine', $f = function () { return 'legacy'; });
    check('filter tgs_pos_default_engine = legacy → POS cũ', TGS_POS_React_Shell::engine($BLOG) === 'legacy');
    remove_filter('tgs_pos_default_engine', $f);
    update_blog_option($BLOG, 'tgs_pos_engine', 'legacy');
    check('đã đặt cờ legacy → giữ POS cũ dù kế toán đã nối', TGS_POS_React_Shell::engine($BLOG) === 'legacy');
    $set_ready(false);
    update_blog_option($BLOG, 'tgs_pos_engine', 'react');
    check('đã đặt cờ react → React (theo cờ, không xét kế toán)', TGS_POS_React_Shell::engine($BLOG) === 'react');
    $bridge = class_exists('TGS_Acc_Api_Client');
    $cache->setValue(null, []);
    check('kế toán thật của blog đọc được (không lỗi)', is_bool(TGS_POS_React_Shell::accounting_ready($BLOG)), $bridge ? '' : 'không có cầu nối');
} finally {
    if ($old === null || $old === false) delete_blog_option($BLOG, 'tgs_pos_engine'); else update_blog_option($BLOG, 'tgs_pos_engine', $old);
}
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
