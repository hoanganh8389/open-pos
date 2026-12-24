<?php
/**
 * POS chạy trên Cổng kế toán mới (open-ketoan-bridge, 26/11/2026) — không sửa cầu nối, chỉ sửa POS:
 * 1. Vé SSO: có sub = wp:<ID>, aud = TGS_Acc_Config::sso_aud(), tenant theo blog (điều kế toán báo), ký đúng khoá.
 * 2. Thêm khách: lệnh core.partner.upsert gửi kèm createdBy, đi client của đúng blog.
 * 3. Đẩy chính sách tích điểm: client của đúng blog; bỏ nạp số dư điểm cũ.
 * 4. Chuyển khuyến mại cũ: client của blog + Idempotency-Key (khoá cài đặt có X-OKT-Blog).
 * 5. Phiếu chuyển tiền: đệm danh mục kế toán theo kết nối của blog, không dùng chung giữa các blog.
 * Không gọi mạng thật: chặn mọi lượt HTTP bằng pre_http_request. Không in khoá.
 *   WP_HOST=shop2.thegioisua.local php.exe … wp-content/plugins/tgs_pos/tests/test-bridge-moi.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'shop2.thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

if (!class_exists('TGS_Acc_Api_Client') || !method_exists('TGS_Acc_Api_Client', 'for_blog')) {
    echo "Không có Cổng kế toán mới (TGS_Acc_Api_Client::for_blog) — bỏ qua.\n";
    exit(0);
}

// Chặn HTTP: ghi lại lượt gọi, trả lời giả theo đường.
$calls = [];
add_filter('pre_http_request', function ($pre, $args, $url) use (&$calls) {
    $calls[] = ['url' => $url, 'method' => $args['method'] ?? 'GET', 'headers' => (array) ($args['headers'] ?? []), 'body' => isset($args['body']) ? json_decode((string) $args['body'], true) : null];
    $path = (string) parse_url($url, PHP_URL_PATH);
    $data = [];
    if (strpos($path, '/api/v1/partners/upsert') !== false) $data = ['id' => 'x', 'code' => '0900000000'];
    elseif (strpos($path, '/api/v1/partners') !== false) $data = [];
    elseif (strpos($path, '/api/v1/branches') !== false) $data = [['code' => 'CN-' . get_current_blog_id(), 'name' => 'CN', 'isActive' => true]];
    elseif (strpos($path, '/promo/drafts/import') !== false) $data = ['created' => [], 'skipped' => []];
    elseif (strpos($path, '/loyalty/program') !== false) $data = ['changed' => false];
    elseif (strpos($path, '/api/v1/tenant') !== false) $data = ['code' => 'demo'];
    return ['headers' => [], 'body' => wp_json_encode(['ok' => true, 'data' => $data]), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
}, 1, 3);
$last = function ($needle) use (&$calls) { foreach (array_reverse($calls) as $c) { if (strpos($c['url'], $needle) !== false) return $c; } return null; };

$B = (int) get_current_blog_id();
$admin = get_users(['role' => 'administrator', 'number' => 1, 'blog_id' => $B]);
$uid = $admin ? (int) $admin[0]->ID : 1;
wp_set_current_user($uid);

echo "== 1. Vé SSO\n";
$t = TGS_POS_React_Shell::ticket();
[$b64, $sig] = explode('.', (string) $t) + ['', ''];
$claims = json_decode(base64_decode(strtr($b64, '-_', '+/')), true);
check('vé có sub = wp:<ID>', ($claims['sub'] ?? '') === 'wp:' . $uid, (string) ($claims['sub'] ?? ''));
check('vé có aud = TGS_Acc_Config::sso_aud()', ($claims['aud'] ?? null) === TGS_Acc_Config::sso_aud());
check('sub đúng khuôn kế toán kiểm (wp:<số>)', (bool) preg_match('/^wp:[0-9]+$/', (string) ($claims['sub'] ?? '')));
check('vé vẫn có email / perms / blog_id / exp', !empty($claims['email']) && isset($claims['perms']) && (int) $claims['blog_id'] === $B && $claims['exp'] - $claims['iat'] <= 300);
$tenant = TGS_POS_React_Shell::sso_tenant($B);
$expect = function_exists('tgs_tenant_of_blog') ? (string) tgs_tenant_of_blog($B, true) : '';
// Vé ghi tenant = null khi chưa biết tenant (TGS_POS_React_Shell::ticket) → so với null, không ép về chuỗi rỗng.
$claimTenant = array_key_exists('tenant', (array) $claims) ? $claims['tenant'] : 'THIẾU-KHOÁ';
check('tenant theo blog (điều kế toán báo, chưa có thì tenant chung)', $claimTenant === ($tenant !== '' ? $tenant : null) && ($expect === '' || $tenant === $expect), "tenant={$tenant} vé=" . var_export($claimTenant, true));

echo "== 2. Thêm khách kèm createdBy\n";
$calls = [];
$client = TGS_Acc_Api_Client::for_blog($B);
if ($client->ready()) {
    $r = TGS_POS_Customer_Gateway::upsert_partner($client, ['code' => '0900000000', 'name' => 'Khách thử', 'kind' => 'customer', 'phone' => '0900000000', 'address' => '', 'createdBy' => 'nv-thu']);
    $c = $last('/api/v1/partners/upsert');
    check('gọi POST /api/v1/partners/upsert', $c && $c['method'] === 'POST');
    check('thân lệnh có createdBy', $c && ($c['body']['createdBy'] ?? '') === 'nv-thu', wp_json_encode($c['body'] ?? null));
    check('trường rỗng không gửi', $c && !array_key_exists('address', (array) $c['body']));
    $want = method_exists($client, 'mode') && $client->mode() === 'install';
    check('đi khoá của blog (khoá cài đặt thì có X-OKT-Blog)', $c && (!$want || (string) ($c['headers']['X-OKT-Blog'] ?? '') === (string) $B));
    check('quyền: không còn chặn "Shop chưa bật POS React"', TGS_POS_Customer_Gateway::can_use() === true || (TGS_POS_Customer_Gateway::can_use() instanceof WP_Error && TGS_POS_Customer_Gateway::can_use()->get_error_code() !== 'not_react'));
} else {
    echo "(blog {$B} chưa nối kế toán — bỏ qua phần gửi)\n";
}

echo "== 3. Tích điểm chỉ ở kế toán (gỡ đẩy chính sách tgs_loyalty_points — 04/12/2026)\n";
check('không còn lớp đẩy chính sách tích điểm', !class_exists('TGS_POS_Loyalty_Push') && !is_file(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-loyalty-push.php'));

echo "== 4. Chuyển khuyến mại cũ\n";
$calls = [];
$send = new ReflectionMethod('TGS_POS_Promo_Migrate', 'send');
$send->setAccessible(true);
if ($client->ready()) {
    $res = $send->invoke(null, [['key' => 'KM-THU', 'sourceRef' => 'tgs_selling_policy:1']]);
    $c = $last('/promo/drafts/import');
    check('gửi lô qua client của blog', $c && !is_wp_error($res), is_wp_error($res) ? $res->get_error_message() : '');
    check('có Idempotency-Key', $c && strpos((string) ($c['headers']['Idempotency-Key'] ?? ''), 'promo-migrate-') === 0);
    $want = method_exists($client, 'mode') && $client->mode() === 'install';
    check('khoá cài đặt → có X-OKT-Blog', $c && (!$want || (string) ($c['headers']['X-OKT-Blog'] ?? '') === (string) $B));
    $res2 = $send->invoke(null, [['key' => 'KM-THU', 'sourceRef' => 'tgs_selling_policy:1']]);
    $c2 = $last('/promo/drafts/import');
    check('cùng lô → cùng Idempotency-Key', $c2 && $c2['headers']['Idempotency-Key'] === $c['headers']['Idempotency-Key']);
}

echo "== 5. Phiếu chuyển tiền: đệm theo blog\n";
$src = (string) file_get_contents(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cash-transfer-service.php');
check('khoá đệm không còn md5(url) chung', strpos($src, "md5(TGS_Acc_Config::url() . \$path)") === false && strpos($src, 'identity()') !== false);
if ($client->ready()) {
    $key = 'tgs_pos_ct_erp_' . md5($client->identity() . '|/api/v1/branches');
    delete_site_transient($key);
    $calls = [];
    $br = TGS_POS_Cash_Transfer_Service::branches();
    check('đọc chi nhánh qua client của blog', count($calls) === 1 && is_array(get_site_transient($key)), 'calls=' . count($calls));
    $other = null;
    foreach (TGS_POS_Site::sites(['fields' => 'ids', 'number' => 20]) as $id) {
        if ((int) $id !== $B && TGS_Acc_Api_Client::for_blog((int) $id)->ready()) { $other = (int) $id; break; }
    }
    if ($other) {
        $c2 = TGS_Acc_Api_Client::for_blog($other);
        $k2 = 'tgs_pos_ct_erp_' . md5($c2->identity() . '|/api/v1/branches');
        // Cùng khoá đệm chỉ khi hai blog đi CÙNG kết nối (cùng URL + khoá, không X-OKT-Blog) = cùng tenant.
        $same_conn = $c2->identity() === $client->identity();
        check("blog {$other}: khoá đệm riêng, trừ khi cùng một kết nối (cùng tenant)", $k2 !== $key || $same_conn);
        echo "  (blog {$B} và {$other}: " . ($same_conn ? 'cùng kết nối' : 'kết nối riêng') . ")
";
    }
    delete_site_transient($key);
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
