<?php
// [2026-11-25 Võ Hoàng] Kiểm vé đăng nhập POS React mang quyền MH17 (phiếu đăng ký tồn max) + thử thật trên kế toán local (đóng góp)
/**
 * 1. Vé SSO của POS React (TGS_POS_React_Shell::ticket) có đủ quyền mua-hang:dang-ky-max-{xem,lap,sua,huy}, KHÔNG có quyền duyệt.
 * 2. MAX_LIVE=1: đổi vé lấy phiên ở Core kế toán (POST /api/v1/auth/wp-sso — Core chỉ giữ quyền có trong sổ quyền) rồi chạy đúng các
 *    lệnh màn Đăng ký max gọi: lập phiếu NHÁP hàng có sẵn cho chi nhánh của shop → đọc lại → huỷ. Không in vé / phiên / mật khẩu.
 *
 * LocalWP: php.exe -c <php.ini của site> <thư mục plugin>/tests/test-max-mh17-ticket.php
 * Chạy được từ worktree: nạp bản plugin của worktree thay bản đang bật (lọc active_plugins trước khi WP nạp plugin).
 * Biến môi trường: WP_HOST (mặc định thegioisua.local), WP_BLOG (mặc định 2), WP_USER (đăng nhập WP, mặc định quản trị đầu tiên),
 * MAX_LIVE=1 (thử thật), MAX_SKU (mã hàng để thử, mặc định mã đầu tiên của danh mục kế toán).
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);

// Bản plugin của thư mục chứa tệp test (worktree) thay cho bản đang bật.
$plugins = str_replace('\\', '/', $dir . '/wp-content/plugins');
$self = str_replace('\\', '/', dirname(__DIR__));
$rel = ltrim(substr($self, strlen($plugins)), '/');
if ($rel !== 'tgs_pos' && strpos($self, $plugins) === 0) {
    $swap = function ($list) use ($rel) {
        if (!is_array($list)) return $list;
        $out = [];
        foreach ($list as $k => $v) {
            if (is_string($v) && $v === 'tgs_pos/bizgpt-pos.php') $out[$k] = $rel . '/bizgpt-pos.php';
            elseif ($k === 'tgs_pos/bizgpt-pos.php') $out[$rel . '/bizgpt-pos.php'] = $v;
            else $out[$k] = $v;
        }
        return $out;
    };
    $GLOBALS['wp_filter'] = [
        'option_active_plugins' => [10 => [['function' => $swap, 'accepted_args' => 1]]],
        'site_option_active_sitewide_plugins' => [10 => [['function' => $swap, 'accepted_args' => 1]]],
    ];
}
ob_start();
require $dir . '/wp-load.php';
ob_end_clean();

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 600) . "\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
$file = str_replace('\\', '/', (new ReflectionClass('TGS_POS_React_Shell'))->getFileName());
check('nạp đúng bản plugin đang kiểm', strpos($file, $self . '/') === 0, $file);

$login = getenv('WP_USER');
$user = $login ? get_user_by('login', $login) : null;
if (!$user) {
    $admins = get_users(['role' => 'administrator', 'number' => 1, 'blog_id' => $BLOG]);
    $user = $admins ? $admins[0] : get_user_by('id', 1);
}
wp_set_current_user($user ? $user->ID : 0);

$ticket = TGS_POS_React_Shell::ticket();
check('cấp được vé', is_string($ticket) && strpos($ticket, '.') !== false);
$body = json_decode(base64_decode(strtr(explode('.', (string) $ticket)[0], '-_', '+/')), true);
$perms = (array) ($body['perms'] ?? []);
$mh17 = ['mua-hang:dang-ky-max-xem', 'mua-hang:dang-ky-max-lap', 'mua-hang:dang-ky-max-sua', 'mua-hang:dang-ky-max-huy'];
$base = defined('TGS_POS_API_BASE') ? (string) TGS_POS_API_BASE : '';
if (preg_match('#/m/?$#', $base)) {
    check('vé có đủ quyền MH17 xem / lập / sửa / huỷ', !array_diff($mh17, $perms), wp_json_encode($perms));
    check('vé KHÔNG có quyền duyệt MH17', !in_array('mua-hang:dang-ky-max-duyet', $perms, true));
    check('vẫn giữ quyền bán của máy bán', in_array('pos:sell', $perms, true));
} else {
    check('gốc API không phải module pos → vé không mang quyền', $perms === []);
}
check('vé ghi chi nhánh của shop', !empty($body['branch_code']), wp_json_encode($body['branch_code'] ?? null));

if (getenv('MAX_LIVE') === '1' && preg_match('#/m/?$#', $base)) {
    $core = preg_replace('#/m/?$#', '', $base);
    $call = function ($method, $path, $data = null, $token = null, $extra = []) use ($core) {
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'] + $extra;
        if ($token) $headers['Authorization'] = 'Bearer ' . $token;
        $res = wp_remote_request($core . $path, ['method' => $method, 'headers' => $headers, 'body' => $data === null ? null : wp_json_encode($data), 'timeout' => 20]);
        if (is_wp_error($res)) return [0, ['error' => ['message' => $res->get_error_message()]]];
        return [(int) wp_remote_retrieve_response_code($res), json_decode(wp_remote_retrieve_body($res), true)];
    };
    [$st, $j] = $call('POST', '/auth/wp-sso', ['ticket' => $ticket]);
    $token = $j['data']['token'] ?? null;
    check('Core nhận vé (wp-sso)', $st === 200 && $token, "HTTP $st " . ($j['error']['message'] ?? ''));
    $granted = (array) ($j['data']['user']['permissions'] ?? []);
    check('Core giữ đủ 4 quyền MH17 trong phiên', !array_diff($mh17, $granted), wp_json_encode($granted));
    $branch = (string) $body['branch_code'];
    if ($token) {
        $sku = getenv('MAX_SKU');
        if (!$sku) {
            [, $c] = $call('GET', '/m/pos/catalog/search?q=1&branch=' . rawurlencode($branch), null, $token);
            $sku = $c['data'][0]['sku'] ?? '';
        }
        check('có mã hàng để thử', $sku !== '');
        [$st, $list] = $call('GET', '/stock/max-requests?kind=existing&branchCode=' . rawurlencode($branch), null, $token);
        check('đọc danh sách phiếu MH17 bằng phiên máy bán', $st === 200 && is_array($list['data'] ?? null), "HTTP $st " . ($list['error']['message'] ?? ''));
        $draft = ['kind' => 'existing', 'branchCode' => $branch, 'title' => 'Thử từ máy bán (test-max-mh17-ticket)', 'note' => 'Phiếu thử — test tự huỷ', 'submit' => false, 'source' => 'pos',
            'items' => [['key' => $sku, 'sku' => $sku, 'name' => $sku, 'proposedMax' => 7, 'note' => 'thử']]];
        [$st, $c] = $call('POST', '/stock/max-requests', $draft, $token, ['Idempotency-Key' => wp_generate_uuid4()]);
        $id = $c['data']['id'] ?? null;
        check('lập phiếu NHÁP hàng có sẵn ở MH17', in_array($st, [200, 201], true) && $id && ($c['data']['status'] ?? '') === 'draft', "HTTP $st " . ($c['error']['message'] ?? ''));
        if ($id) {
            echo "  phiếu thử: " . ($c['data']['code'] ?? '') . " (id $id), nguồn " . ($c['data']['source'] ?? '') . "\n";
            [$st, $g] = $call('GET', '/stock/max-requests/' . rawurlencode($id), null, $token);
            check('đọc lại phiếu', $st === 200 && ($g['data']['items'][0]['proposedMax'] ?? null) == 7 && ($g['data']['source'] ?? '') === 'pos', "HTTP $st " . ($g['error']['message'] ?? ''));
            [$st, $e] = $call('PUT', '/stock/max-requests/' . rawurlencode($id), ['items' => [['key' => $sku, 'sku' => $sku, 'name' => $sku, 'proposedMax' => 8]]] + $draft, $token);
            check('sửa nháp (PUT)', $st === 200 && ($e['data']['items'][0]['proposedMax'] ?? null) == 8, "HTTP $st " . ($e['error']['message'] ?? ''));
            // Duyệt thử trên mã phiếu không có: quyền chặn trước (403); có quyền thì chỉ ra 404, không ghi tồn max thật.
            [$st, $a] = $call('POST', '/stock/max-requests/999999999/approve', new stdClass(), $token);
            check('phiên máy bán KHÔNG duyệt được (403)', $st === 403, "HTTP $st");
            [$st, $x] = $call('POST', '/stock/max-requests/' . rawurlencode($id) . '/cancel', new stdClass(), $token);
            check('huỷ phiếu thử', $st === 200 && ($x['data']['status'] ?? '') === 'cancelled', "HTTP $st " . ($x['error']['message'] ?? ''));
        }
        // Chỉ báo (không tính đạt / trượt): phân cấp chi nhánh (phiếu hàng mới cần chi nhánh cha) và dòng gợi ý của shop.
        [$st, $h] = $call('GET', '/stock/hierarchy', null, $token);
        echo "  INFO đọc phân cấp chi nhánh bằng phiên máy bán: HTTP $st " . ($h['error']['message'] ?? '') . "
";
        [$st, $sg] = $call('GET', '/stock/max-requests/suggest?branchCode=' . rawurlencode($branch), null, $token);
        echo "  INFO gợi ý dòng của shop: HTTP $st " . ($st === 200 ? count((array) $sg['data']) . ' dòng' : ($sg['error']['message'] ?? '')) . "
";
        [$st, $bad] = $call('POST', '/stock/max-requests', ['items' => [['key' => 'X', 'sku' => 'KHONG-CO-MA-NAY', 'name' => 'x', 'proposedMax' => 1]]] + $draft, $token, ['Idempotency-Key' => wp_generate_uuid4()]);
        check('mã lạ bị kế toán từ chối, câu lỗi tiếng Việt', $st >= 400 && $st < 500 && strpos((string) ($bad['error']['message'] ?? ''), 'KHONG-CO-MA-NAY') !== false, "HTTP $st " . ($bad['error']['message'] ?? ''));
    }
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
