<?php
/**
 * Chỉ còn POS React (anh Hoàng chốt 26/11/2026: "Chỉ dùng React thôi, không có đổi qua lại giữa màn mới cũ nữa").
 * - Mọi shop là React, kể cả shop còn cờ tgs_pos_engine = legacy cũ trong DB, kể cả shop chưa nối kế toán.
 * - Bỏ màn "POS → Máy bán" (TGS_POS_Engine_Switch) và ô chọn React / POS cũ ở màn mạng.
 * - Shop chưa nối kế toán: /pos/ báo cách nối (render_not_connected), không quay về màn bán PHP cũ.
 * - Màn bán PHP cũ (pos-layout-tailwind.php) không mở được: chuyển về /pos/.
 * Chạy trên máy dev, blog 3 (dọn cờ về như cũ sau khi chạy).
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
    $set_ready(false);
    check('chưa nối kế toán → vẫn React (không quay về POS cũ)', TGS_POS_React_Shell::engine($BLOG) === 'react');
    add_filter('tgs_pos_default_engine', $f = function () { return 'legacy'; });
    check('filter tgs_pos_default_engine = legacy không còn tác dụng', TGS_POS_React_Shell::engine($BLOG) === 'react' && TGS_POS_React_Shell::default_engine($BLOG) === 'react');
    remove_filter('tgs_pos_default_engine', $f);
    update_blog_option($BLOG, 'tgs_pos_engine', 'legacy');
    check('cờ legacy còn sót trong DB → vẫn React', TGS_POS_React_Shell::is_react($BLOG) === true);
    check('shop đang mở cũng React', TGS_POS_React_Shell::is_react() === true);
    check('bỏ màn "POS → Máy bán" (TGS_POS_Engine_Switch)', !class_exists('TGS_POS_Engine_Switch'));
    check('màn mạng chỉ xem — bỏ lưu cờ', !method_exists('TGS_POS_React_Shell', 'save_network') && has_action('network_admin_edit_tgs_pos_engine') === false);
    check('có màn báo chưa nối kế toán', method_exists('TGS_POS_React_Shell', 'render_not_connected'));

    // Màn báo chưa nối: tiếng Việt, có cách nối, không có vỏ React
    ob_start();
    TGS_POS_React_Shell::render_not_connected(true);
    $html = (string) ob_get_clean();
    check('màn báo chưa nối có tiêu đề + cách nối', strpos($html, 'Cửa hàng chưa nối phần mềm kế toán') !== false && strpos($html, 'Cổng kế toán') !== false);
    check('màn báo chưa nối không nạp máy bán / màn cũ', strpos($html, 'id="root"') === false && strpos($html, '__POS_BOOT__') === false);
    // [2026-12-23] RULE-4-F1: bản dựng hybrid commit ở dist không mang API giả → shop không có gốc kế toán thì báo chưa nối.
    $dist = defined('TGS_POS_REACT_DIST_DIR') ? TGS_POS_REACT_DIST_DIR : TMDPOS_PLUGIN_PATH . 'react/dist';
    check('bundle_has_mock_api theo dist/mockServiceWorker.js', TGS_POS_React_Shell::bundle_has_mock_api() === is_readable($dist . '/mockServiceWorker.js'));

    // Màn bán PHP cũ: template_include đổi hướng về /pos/ (bắt wp_redirect để không exit)
    $to = null;
    add_filter('wp_redirect', $rf = function ($loc) use (&$to) { $to = $loc; throw new RuntimeException('redirect'); }, 1);
    try {
        TGS_POS_React_Shell::redirect_legacy_page(TMDPOS_PLUGIN_PATH . 'templates/front/' . TGS_POS_React_Shell::LEGACY_SALE_TEMPLATE);
    } catch (RuntimeException $e) {
    }
    remove_filter('wp_redirect', $rf, 1);
    check('màn bán PHP cũ (slug khác pos) → chuyển về /pos/', is_string($to) && preg_match('#/pos/$#', $to), (string) $to);
    // [2026-12-22] Theo dõi sản phẩm sang React: template pos-expiring.php đã gỡ → /pos/expiring-products/
    $to = null;
    add_filter('wp_redirect', $rf = function ($loc) use (&$to) { $to = $loc; throw new RuntimeException('redirect'); }, 1);
    try {
        TGS_POS_React_Shell::redirect_legacy_page(TMDPOS_PLUGIN_PATH . 'templates/front/pos-expiring.php');
    } catch (RuntimeException $e) {
    }
    remove_filter('wp_redirect', $rf, 1);
    check('Theo dõi sản phẩm (pos-expiring.php) → /pos/expiring-products/', !is_file(TMDPOS_PLUGIN_PATH . 'templates/front/pos-expiring.php') && is_string($to) && preg_match('#/pos/expiring-products/$#', $to), (string) $to);
    // [2026-12-04 Võ Hoàng] Gỡ mã POS PHP cũ: template đã xoá → màn React tương ứng, không nạp tệp mất
    $to = null;
    add_filter('wp_redirect', $rf = function ($loc) use (&$to) { $to = $loc; throw new RuntimeException('redirect'); }, 1);
    try {
        TGS_POS_React_Shell::redirect_legacy_page(TMDPOS_PLUGIN_PATH . 'templates/front/pos-orders.php');
    } catch (RuntimeException $e) {
    }
    remove_filter('wp_redirect', $rf, 1);
    check('template cũ đã xoá (pos-orders.php) → /pos/orders/', !is_file(TMDPOS_PLUGIN_PATH . 'templates/front/pos-orders.php') && is_string($to) && preg_match('#/pos/orders/$#', $to), (string) $to);

    $bridge = class_exists('TGS_Acc_Api_Client');
    $cache->setValue(null, []);
    check('kế toán thật của blog đọc được (không lỗi)', is_bool(TGS_POS_React_Shell::accounting_ready($BLOG)), $bridge ? '' : 'không có cầu nối');
} finally {
    if ($old === null || $old === false) delete_blog_option($BLOG, 'tgs_pos_engine'); else update_blog_option($BLOG, 'tgs_pos_engine', $old);
}
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
