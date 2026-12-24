<?php
// [2026-12-24 Võ Hoàng] G5 — phần dùng chung của các bài kiểm G5 / G6 trên WordPress multisite TẠM (đóng góp)
/**
 * Nạp WP (tìm wp-load.php đi lên), chặn chạy ngoài máy dev, hàm check(), tạo người dùng thử, gọi REST có nonce.
 * Bài kiểm ghi bảng của shop thử rồi dọn ở cuối. KHÔNG chạy trên site thật: đòi POS_SECURITY_DISPOSABLE=1.
 *
 * Biến môi trường: POS_SITE (mặc định 2, shop thử), POS_OTHER_SITE (3, shop khác), G5_BRIDGE_OFF=1 (bỏ cầu nối open-ketoan-bridge khỏi
 * danh sách plugin trước khi WP nạp — P-0: tắt cầu nối vẫn bán), G5_TSM_OFF=1 (bỏ tsm).
 */
if (PHP_SAPI !== 'cli') exit;
if (getenv('POS_SECURITY_DISPOSABLE') !== '1') {
    fwrite(STDERR, "Chỉ chạy trên WordPress tạm: đặt POS_SECURITY_DISPOSABLE=1.\n");
    exit(2);
}
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$G5_DROP = array_filter([getenv('G5_BRIDGE_OFF') === '1' ? 'open-ketoan-bridge/' : null, getenv('G5_TSM_OFF') === '1' ? 'tgs_shop_management/' : null]);
if ($G5_DROP) {
    $drop = static function ($list) use ($G5_DROP) {
        if (!is_array($list)) return $list;
        foreach ($list as $k => $v) {
            foreach ($G5_DROP as $p) {
                if ((is_string($v) && strpos($v, $p) === 0) || (is_string($k) && strpos($k, $p) === 0)) unset($list[$k]);
            }
        }
        return $list;
    };
    $GLOBALS['wp_filter'] = [
        'option_active_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
        'site_option_active_sitewide_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
    ];
}
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';
ob_end_clean();
if (!preg_match('/(\.local|127\.0\.0\.1|localhost)(:\d+)?$/i', (string) parse_url(network_site_url(), PHP_URL_HOST))) {
    fwrite(STDERR, "Từ chối: chỉ máy dev.\n");
    exit(1);
}

$pass = 0;
$fail = 0;
function check($name, $ok, $extra = '')
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr(is_string($extra) ? $extra : wp_json_encode($extra, JSON_UNESCAPED_UNICODE), 0, 800) . "\n"; }
}
function g5_done()
{
    global $pass, $fail;
    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail ? 1 : 0);
}

/** Người dùng thử với vai trò theo blog (dọn vai trò cũ). */
function g5_user($login, array $roles)
{
    $u = get_user_by('login', $login);
    $id = $u ? (int) $u->ID : (int) wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24), 'user_email' => $login . '@example.invalid', 'display_name' => 'Thu ngân ' . $login]);
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $b) remove_user_from_blog($id, $b);
    foreach ($roles as $blog => $role) add_user_to_blog($blog, $id, $role);
    clean_user_cache($id);
    return $id;
}

/**
 * Gọi REST tgs-pos/v1 với nonce wp_rest của người đang đặt (wp_set_current_user) — $nonce = false để thử thiếu nonce.
 * @return array{0:int, 1:array, 2:array}
 */
function g5_rest($method, $route, $body = null, array $headers = [], $nonce = true)
{
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $route);
    if ($nonce === true) $r->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    elseif (is_string($nonce)) $r->set_header('X-WP-Nonce', $nonce);
    foreach ($headers as $k => $v) $r->set_header($k, $v);
    if ($body !== null) {
        if ($method === 'GET') {
            foreach ($body as $k => $v) $r->set_param($k, $v);
        } else {
            $r->set_header('Content-Type', 'application/json');
            $r->set_body(wp_json_encode($body, JSON_UNESCAPED_UNICODE));
        }
    }
    // Như serve_request: chạy rest_post_dispatch (khuôn lỗi { ok:false, error } của các route /tgs-pos/v1/pos/*).
    $res = apply_filters('rest_post_dispatch', rest_ensure_response(rest_do_request($r)), rest_get_server(), $r);
    $data = rest_get_server()->response_to_data($res, false);
    return [$res->get_status(), is_array($data) ? $data : [], $res->get_headers()];
}

/** Đặt nguồn chứng từ của shop thẳng vào option (bài kiểm; đường thật chỉ quản trị mạng đổi qua TGS_POS_Source_Mode::set). */
function g5_mode($blog, $mode)
{
    if ($mode === null) TGS_POS_Site::del((int) $blog, 'tgs_pos_source_mode');
    else TGS_POS_Site::set((int) $blog, 'tgs_pos_source_mode', $mode);
}
