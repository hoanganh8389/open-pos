<?php
// [2026-11-25 Võ Hoàng] Kiểm REST cho màn React thay trang phụ (TGS_POS_Backoffice_Rest) trên DB thật của site WP (đóng góp)
/**
 * Kiểm REST tgs-pos/v1: cskh, activity-log, settings, shop-theme, training — quyền, khuôn JSON, ghi đúng option như AJAX cũ.
 * Dữ liệu ghi (option tgs_shop_*, tgs_pos_shop_theme) được trả lại giá trị cũ sau khi chạy.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-backoffice-rest.php
 * (chạy được cả từ worktree: tự tìm wp-load.php ở thư mục cha; lớp chưa nạp thì nạp từ includes/ của bản đang kiểm).
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('BLOG_ID') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
if (!class_exists('TGS_POS_Backoffice_Rest')) require_once dirname(__DIR__) . '/includes/class-tgs-pos-backoffice-rest.php';
wp_set_current_user(1);
rest_get_server();

function req($method, $path, $body = null, $query = []) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $path);
    foreach ($query as $k => $v) $r->set_param($k, $v);
    if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r);
    return [$res->get_status(), $res->get_data()];
}

// Cài đặt: đọc, ghi đúng option, trường không gửi giữ nguyên.
$old = [];
foreach (['tgs_shop_name', 'tgs_shop_phone', 'tgs_shop_hours', 'tgs_shop_website', 'tgs_shop_logo'] as $o) $old[$o] = get_option($o, null);
[$st, $d] = req('GET', '/settings');
check('GET settings 200 + đủ khoá', $st === 200 && isset($d['storeName'], $d['siteName'], $d['storePhone'], $d['storeHours'], $d['storeWebsite'], $d['storeLogo']), wp_json_encode($d));
[$st, $d2] = req('POST', '/settings', ['storeHours' => ' 8h - 22h <b>x</b> ']);
check('POST settings làm sạch như AJAX cũ', $st === 200 && get_option('tgs_shop_hours') === '8h - 22h x', (string) get_option('tgs_shop_hours'));
check('trường không gửi giữ nguyên', $d2['storePhone'] === $d['storePhone'] && $d2['storeName'] === $d['storeName']);
[$st] = req('POST', '/settings', ['storeName' => str_repeat('a', 201)]);
check('tên quá dài → 422', $st === 422, (string) $st);
foreach ($old as $o => $v) { if ($v === null) delete_option($o); else update_option($o, $v); }

// Giao diện: danh sách chọn được, khoá lạ → mặc định.
if (class_exists('TGS_POS_Shop_Theme')) {
    $old_theme = get_option(TGS_POS_Shop_Theme::OPTION, null);
    [$st, $d] = req('GET', '/shop-theme');
    check('GET shop-theme', $st === 200 && !empty($d['themes']) && isset($d['saved'], $d['defaultKey']), wp_json_encode($d));
    [$st, $d] = req('POST', '/shop-theme', ['theme' => 'khong-co-that']);
    check('khoá lạ → mặc định', $st === 200 && $d['saved'] === TGS_POS_Shop_Theme::DEFAULT_KEY, wp_json_encode($d));
    // [2026-12-02 Võ Hoàng] Tên "Cổ điển" (bỏ HTsoft, giữ khoá co_dien) + 3 giao diện dịp lễ có tệp CSS và ảnh xem trước (đóng góp)
    $by = [];
    foreach ($d['themes'] as $t) $by[$t['key']] = $t;
    check('co_dien giữ khoá, tên "Cổ điển"', ($by['co_dien']['label'] ?? '') === 'Cổ điển', wp_json_encode($by['co_dien'] ?? null));
    $all = TGS_POS_Shop_Theme::themes();
    $base = dirname(__DIR__);
    foreach (['van_hoa_viet_nam' => 'Ngày Văn hoá Việt Nam', 'noel' => 'Noel', 'tet_am_lich' => 'Tết Âm lịch'] as $k => $label) {
        $t = $all[$k] ?? [];
        check("giao diện $k", ($by[$k]['label'] ?? '') === $label && is_file($base . '/templates/front/partials/shop-theme/' . ($t['file'] ?? '-'))
            && is_file($base . '/assets/images/' . ($t['preview'] ?? '-')) && str_ends_with((string) ($by[$k]['previewUrl'] ?? ''), (string) $t['preview']), wp_json_encode($by[$k] ?? null));
        [$st, $d3] = req('POST', '/shop-theme', ['theme' => $k]);
        check("lưu $k", $st === 200 && $d3['saved'] === $k && get_option(TGS_POS_Shop_Theme::OPTION) === $k, wp_json_encode($d3));
        ob_start();
        $_GET['shop_theme'] = $k;
        TGS_POS_Shop_Theme::render();
        unset($_GET['shop_theme']);
        $css = (string) ob_get_clean();
        check("CSS $k nằm dưới class giao diện", str_contains($css, '.' . $t['shell_class'] . '::before') && !preg_match('/^\s*\.pos-compact-/m', $css), substr($css, 0, 200));
    }
    if ($old_theme === null) delete_option(TGS_POS_Shop_Theme::OPTION); else update_option(TGS_POS_Shop_Theme::OPTION, $old_theme, false);
} else {
    echo "SKIP shop-theme: thiếu TGS_POS_Shop_Theme\n";
}

// Sổ CSKH + nhật ký + đào tạo: khuôn JSON.
$today = current_time('Y-m-d');
[$st, $d] = req('GET', '/cskh', null, ['from' => $today, 'to' => $today]);
check('GET cskh', ($st === 200 && is_array($d['rows'] ?? null)) || $st === 503, $st . ' ' . wp_json_encode($d));
[$st] = req('GET', '/cskh', null, ['from' => '20-11-2026']);
check('ngày sai khuôn → 400', $st === 400, (string) $st);
[$st, $d] = req('GET', '/activity-log');
check('GET activity-log', ($st === 200 && isset($d['summary']['byDay'], $d['board']['rows'], $d['log']['rows']) && $d['from'] <= $d['to']) || $st === 503, $st . ' ' . substr(wp_json_encode($d), 0, 300));
[$st, $d] = req('GET', '/training');
check('GET training', $st === 200 && is_array($d['items'] ?? null), wp_json_encode($d));
check('mã YouTube', TGS_POS_Backoffice_Rest::youtube_id('https://www.youtube.com/watch?v=abcDEF12345&t=1') === 'abcDEF12345' && TGS_POS_Backoffice_Rest::youtube_id('https://youtu.be/abcDEF12345?si=x') === 'abcDEF12345' && TGS_POS_Backoffice_Rest::youtube_id('x') === '');

// Chưa đăng nhập → 401.
wp_set_current_user(0);
[$st] = req('GET', '/settings');
check('chưa đăng nhập → 401', $st === 401, (string) $st);
[$st] = req('POST', '/shop-theme', ['theme' => 'mac_dinh']);
check('chưa đăng nhập không ghi được giao diện', $st === 401, (string) $st);

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
