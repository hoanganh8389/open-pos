<?php
// [2026-11-25 Võ Hoàng] Kiểm vé đăng nhập POS React mang quyền KHO01 (phiếu chuyển kho) để chuyển hàng sang kho quà + thử thật trên kế toán local (đóng góp)
/**
 * 1. Vé SSO của POS React (TGS_POS_React_Shell::ticket) có quyền kho:chuyen-kho-{xem,lap}, KHÔNG có quyền sửa / nhận / huỷ phiếu chuyển kho.
 * 2. KHO_LIVE=1: đổi vé lấy phiên ở Core kế toán (POST /api/v1/auth/wp-sso — Core chỉ giữ quyền có trong sổ quyền), đọc kho bán / kho quà
 *    của shop ở GET /m/pos/bootstrap, rồi chạy đúng lệnh hộp "Chuyển sang kho quà" gọi: lập phiếu chuyển kho KHO_QTY (mặc định 1) mã KHO_SKU
 *    từ kho bán sang kho quà → đọc lại (cùng chi nhánh: đã nhận). PHIẾU THẬT, KHÔNG HUỶ (shop cần tồn quà). Không in vé / phiên / mật khẩu.
 *
 * LocalWP: php.exe -c <php.ini của site> <thư mục plugin>/tests/test-kho-qua-ticket.php
 * Chạy được từ worktree: nạp bản plugin của worktree thay bản đang bật (lọc active_plugins trước khi WP nạp plugin).
 * Biến môi trường: WP_HOST (mặc định thegioisua.local), WP_BLOG (mặc định 2), WP_USER (đăng nhập WP, mặc định quản trị đầu tiên),
 * KHO_LIVE=1 (thử thật), KHO_SKU (mã hàng chuyển, bắt buộc khi thử thật), KHO_QTY (số lượng, mặc định 1).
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
$kho = ['kho:transfer-read', 'kho:transfer-create']; // mã mới (kế toán 0264); vé mang thêm mã cũ cho kế toán chưa đổi
$base = defined('TGS_POS_API_BASE') ? (string) TGS_POS_API_BASE : '';
if (preg_match('#/m/?$#', $base)) {
    check('vé có quyền KHO01 xem / lập', !array_diff($kho, $perms), wp_json_encode($perms));
    check('vé KHÔNG có quyền sửa phiếu chuyển kho', !array_intersect(['kho:transfer-update', 'kho:chuyen-kho-sua'], $perms), wp_json_encode($perms));
    check('vé mang cả mã cũ cho kế toán chưa đổi mã', in_array('kho:chuyen-kho-xem', $perms, true) && in_array('xuat-dieu-chinh:phieu-xem', $perms, true), wp_json_encode($perms));
    check('vẫn giữ quyền bán + quyền MH17', in_array('pos:sell', $perms, true) && in_array('mua-hang:max-stock-request-create', $perms, true));
} else {
    check('gốc API không phải module pos → vé không mang quyền', $perms === []);
}
check('vé ghi chi nhánh của shop', !empty($body['branch_code']), wp_json_encode($body['branch_code'] ?? null));

if (getenv('KHO_LIVE') === '1' && preg_match('#/m/?$#', $base)) {
    $core = preg_replace('#/m/?$#', '', $base);
    $call = function ($method, $path, $data = null, $token = null, $extra = []) use ($core) {
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'] + $extra;
        if ($token) $headers['Authorization'] = 'Bearer ' . $token;
        $res = wp_remote_request($core . $path, ['method' => $method, 'headers' => $headers, 'body' => $data === null ? null : wp_json_encode($data), 'timeout' => 30]);
        if (is_wp_error($res)) return [0, ['error' => ['message' => $res->get_error_message()]]];
        return [(int) wp_remote_retrieve_response_code($res), json_decode(wp_remote_retrieve_body($res), true)];
    };
    [$st, $j] = $call('POST', '/auth/wp-sso', ['ticket' => $ticket]);
    $token = $j['data']['token'] ?? null;
    check('Core nhận vé (wp-sso)', $st === 200 && $token, "HTTP $st " . ($j['error']['message'] ?? ''));
    $granted = (array) ($j['data']['user']['permissions'] ?? []);
    check('Core giữ quyền KHO01 xem / lập trong phiên', !array_diff($kho, $granted), wp_json_encode($granted));
    $branch = (string) $body['branch_code'];
    $sku = (string) getenv('KHO_SKU');
    $qty = (float) (getenv('KHO_QTY') ?: 1);
    check('có mã hàng để thử (KHO_SKU)', $sku !== '');
    if ($token && $sku !== '') {
        $h = ['X-Branch' => $branch];
        [$st, $b] = $call('GET', '/m/pos/bootstrap?branch=' . rawurlencode($branch), null, $token, $h);
        $sale = (string) ($b['data']['warehouses']['sale'] ?? '');
        $gift = (string) ($b['data']['warehouses']['gift'] ?? '');
        check('khởi động máy bán trả kho bán + kho quà', $st === 200 && $sale !== '' && $gift !== '', "HTTP $st " . wp_json_encode($b['data']['warehouses'] ?? ($b['error'] ?? null)));
        echo "  kho bán $sale -> kho quà $gift, chi nhánh $branch\n";
        // Đúng thân hộp "Chuyển sang kho quà" gửi (react/src/api/khoTransfer.ts).
        $doc = ['docDate' => wp_date('Y-m-d'), 'fromBranchCode' => $branch, 'fromWarehouse' => $sale, 'toBranchCode' => $branch, 'toWarehouse' => $gift,
            'note' => 'Chuyển hàng sang kho quà từ máy bán (test-kho-qua-ticket)', 'mode' => 'ship',
            'lines' => [['lineKey' => '1', 'sku' => $sku, 'name' => $sku, 'qty' => $qty]]];
        if ($sale !== '' && $gift !== '') {
            [$st, $c] = $call('POST', '/kho/transfers', $doc, $token, $h);
            $id = $c['data']['id'] ?? null;
            check('lập phiếu chuyển kho bằng phiên máy bán (cùng chi nhánh: đã nhận)', in_array($st, [200, 201], true) && $id && ($c['data']['status'] ?? '') === 'received', "HTTP $st " . ($c['error']['message'] ?? '') . ' ' . wp_json_encode($c['error']['details'] ?? null));
            if ($id) {
                echo "  phiếu chuyển kho: " . ($c['data']['docNo'] ?? '') . " (id $id)\n";
                [$st, $g] = $call('GET', '/kho/transfers/' . rawurlencode((string) $id), null, $token, $h);
                check('đọc lại phiếu', $st === 200 && ($g['data']['toWarehouse'] ?? '') === $gift && ($g['data']['fromWarehouse'] ?? '') === $sale && ($g['data']['status'] ?? '') === 'received', "HTTP $st " . ($g['error']['message'] ?? ''));
            }
            // Kho xuất = kho nhập: kế toán từ chối, câu lỗi tiếng Việt.
            [$st, $bad] = $call('POST', '/kho/transfers', ['toWarehouse' => $sale] + $doc, $token, $h);
            check('kho xuất trùng kho nhập bị từ chối, câu lỗi tiếng Việt', $st >= 400 && $st < 500 && strpos((string) ($bad['error']['message'] ?? ''), 'kho xuất') !== false, "HTTP $st " . ($bad['error']['message'] ?? ''));
        }
        // Phiên máy bán KHÔNG huỷ được phiếu chuyển kho (mã không có: quyền chặn trước → 403).
        [$st] = $call('POST', '/kho/transfers/999999999/cancel', ['reason' => 'thử quyền'], $token, $h);
        check('phiên máy bán KHÔNG huỷ được phiếu chuyển kho (403)', $st === 403, "HTTP $st");
    }
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
