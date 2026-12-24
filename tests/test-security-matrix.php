<?php
// [2026-12-22] Ma trận bảo mật WordPress (POS-03/04/05, ARCH-8, PH-7): vai trò × site × endpoint, gọi thẳng HTTP (không qua UI).
/**
 * Chạy trên WordPress multisite TẠM (≥ 3 site: 1 = mạng, 2 = shop thử, 3 = shop khác), DB tạm. KHÔNG chạy trên site thật:
 * bài kiểm tạo người dùng sec_*, phiên đăng nhập và gọi các handler ghi với ID không tồn tại.
 *
 *   php -S 127.0.0.1:8765 -t <WP> <WP>/wp-content/plugins/tgs_pos/tests/security-matrix-router.php
 *   POS_SECURITY_DISPOSABLE=1 POS_HTTP_BASE=http://127.0.0.1:8765 php <WP>/wp-content/plugins/tgs_pos/tests/test-security-matrix.php
 *
 * Biến môi trường: WP_HOST (localhost), POS_SITE (2), POS_OTHER_SITE (3), POS_MATRIX_JSON (đường dẫn ghi ma trận JSON).
 *
 * Kiểm (FAIL làm mã thoát 1):
 *  - Ẩn danh: mọi route tgs-pos/v1 trả 401/403 (route ký HMAC: 401/403/503), mọi action AJAX không nopriv bị WordPress từ chối.
 *  - Cookie không nonce, nonce của người khác, cookie hết hạn, phiên đã huỷ: bị coi là chưa đăng nhập.
 *  - Quản trị site và quản trị mạng không bị chặn ở GET.
 *    Ngoại lệ (G2, anh Hoàng chốt 23/12/2026): /source-mode và /ketoan-hold CHỈ quản trị mạng — quản trị site phải bị 403, quản trị mạng qua.
 *  - Chế độ phân quyền POS của site bật: người chưa được cấp không qua được REST màn sau bán (TGS_POS_Rest_Guard).
 *  - [22/12] SEC-01/02/03/07 (chủ chốt): site chưa bật phân quyền thì subscriber, customer, tài khoản không vai trò, nhân viên shop khác
 *    và quản trị shop khác bị chặn 403 POS-AUTH-FORBIDDEN_SITE ở MỌI route tgs-pos/v1 (gồm /ticket), mọi action AJAX của POS và trang /pos/;
 *    nhân viên shop (tmd_pos_user), người được cấp quyền POS, quản trị site, quản trị mạng thì qua.
 *  - Thăm dò SQLi / XSS trên tham số chuỗi của route đọc: không 500, không lộ lỗi SQL, không trễ SLEEP, không phản chiếu HTML.
 * Ghi nhận (KNOWN, không làm đỏ): các lỗ chính sách cần chủ quyết — in mã phát hiện SEC-xx kèm route để đối chiếu tài liệu.
 */
if (PHP_SAPI !== 'cli') exit;
if (getenv('POS_SECURITY_DISPOSABLE') !== '1') {
    fwrite(STDERR, "Chỉ chạy trên WordPress tạm: đặt POS_SECURITY_DISPOSABLE=1.\n");
    exit(2);
}
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
define('WP_ADMIN', true); // nạp hook admin_init như admin-ajax.php để liệt kê đủ action AJAX
define('DOING_AJAX', true);
ob_start();
require $dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
ob_end_clean();

$BASES = array_values(array_filter(array_map(static function ($b) { return rtrim(trim($b), '/'); }, explode(',', (string) getenv('POS_HTTP_BASE')))));
$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !get_site($OTHER) || !$BASES) {
    fwrite(STDERR, "Cần multisite có site $SITE, $OTHER và POS_HTTP_BASE.\n");
    exit(2);
}

$pass = 0; $fail = 0; $known = [];
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 400) . "\n"; } }
function known($id, $what) { global $known; $known[$id][] = $what . (approved_open($id, $what) ? ' [ngoại lệ chủ repo duyệt 23/12]' : ''); }

/**
 * Ngoại lệ chủ repo duyệt 23/12 (REGRESSIONS.md POS-SEC-04/05): 3 action mở có chủ đích, không ghi dữ liệu, không lộ thông tin.
 * Chỉ gắn nhãn vào dòng KNOWN cho khớp tài liệu; không đổi kết quả kiểm. Không thêm ngoại lệ khác vào đây.
 */
const APPROVED_OPEN_AJAX = [
    'SEC-04' => ['tgs_pos_check_session'],                               // đã đăng nhập, không nonce, 200 = phiên còn sống
    'SEC-05' => ['tgs_pos_check_session', 'tgs_pos_vtb_list_transactions'], // nopriv: 401 / chặn ở nonce 403
];
function approved_open($id, $what) {
    foreach (APPROVED_OPEN_AJAX[$id] ?? [] as $action) {
        if (preg_match('/(^|\s)' . preg_quote($action, '/') . '(\s|$)/', $what)) return true;
    }
    return false;
}

/* ------------------------------------------------------------------ */
/* Người dùng và phiên                                                 */
/* ------------------------------------------------------------------ */

function sec_user($login, array $roles) {
    $u = get_user_by('login', $login);
    $id = $u ? $u->ID : wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24), 'user_email' => $login . '@example.invalid', 'role' => '']);
    if (is_wp_error($id)) { fwrite(STDERR, $id->get_error_message() . "\n"); exit(2); }
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $b) remove_user_from_blog($id, $b);
    foreach ($roles as $blog => $role) add_user_to_blog($blog, $id, $role);
    clean_user_cache($id);
    return (int) $id;
}
$super = (int) (get_super_admins() ? get_user_by('login', get_super_admins()[0])->ID : 1);
// Vai trò "customer" của WooCommerce (chỉ quyền read): WP tạm không có WooCommerce thì tạo vai trò giống hệt ở site thử.
switch_to_blog($SITE);
if (!get_role('customer')) add_role('customer', 'Customer', ['read' => true]);
restore_current_blog();
$USERS = [
    'subscriber2' => sec_user('sec_sub2', [$SITE => 'subscriber']),
    'staff2' => sec_user('sec_staff2', [$SITE => 'tmd_pos_user']),
    'staff3' => sec_user('sec_staff3', [$OTHER => 'tmd_pos_user']),
    'admin2' => sec_user('sec_admin2', [$SITE => 'administrator']),
    'nobody' => sec_user('sec_nobody', []),
    'customer2' => sec_user('sec_customer2', [$SITE => 'customer']),
    // Không là thành viên site nào nhưng có dòng cấp quyền POS ở site thử (chế độ phân quyền vẫn tắt).
    'granted' => sec_user('sec_granted', []),
    'network_admin' => $super,
];
$PERM = class_exists('TGS_POS_Site_Permission') ? TGS_POS_Site_Permission::get_instance() : null;
$PERM_WAS = $PERM ? $PERM->is_permission_enabled($SITE) : false;
if ($PERM) {
    $PERM->disable_permission($SITE);
    $PERM->grant_permission($USERS['granted'], $SITE);
}
foreach (['subscriber2', 'staff2', 'staff3', 'admin2', 'nobody', 'customer2', 'granted'] as $k) check("không phải quản trị mạng: $k", !is_super_admin($USERS[$k]));
check('quản trị mạng', is_super_admin($super));

/** Cookie + nonce như trình duyệt sau khi đăng nhập ($ttl âm = phiên đã hết hạn). */
function sec_session($uid, $ttl = 3600) {
    $exp = time() + $ttl;
    $token = WP_Session_Tokens::get_instance($uid)->create(max($exp, time() + 60));
    $cookies = [
        AUTH_COOKIE => wp_generate_auth_cookie($uid, $exp, 'auth', $token),
        SECURE_AUTH_COOKIE => wp_generate_auth_cookie($uid, $exp, 'secure_auth', $token),
        LOGGED_IN_COOKIE => wp_generate_auth_cookie($uid, $exp, 'logged_in', $token),
    ];
    $saved = $_COOKIE;
    $_COOKIE[LOGGED_IN_COOKIE] = $cookies[LOGGED_IN_COOKIE];
    wp_set_current_user($uid);
    $nonces = [];
    foreach (['wp_rest', 'tmd_pos_nonce', 'tgs_pos_nonce', 'tgs_pos_site_perm_nonce'] as $a) $nonces[$a] = wp_create_nonce($a);
    $_COOKIE = $saved;
    wp_set_current_user(0);
    return ['uid' => $uid, 'token' => $token, 'cookies' => $cookies, 'nonces' => $nonces];
}
$S = [];
foreach ($USERS as $k => $uid) $S[$k] = sec_session($uid);

/* ------------------------------------------------------------------ */
/* HTTP                                                                */
/* ------------------------------------------------------------------ */

/** Yêu cầu chưa gửi: đường dẫn tương đối (gồm /shopN), gửi qua run_all() song song trên các máy chủ của POS_HTTP_BASE (phẩy). */
function spec($method, $path, $session = null, array $opt = []) { return compact('method', 'path', 'session', 'opt'); }
function run_all(array $specs) {
    global $BASES;
    $out = []; $queue = $specs; $active = []; $mh = curl_multi_init(); $i = 0; $limit = 2 * count($BASES);
    $add = static function ($key, $sp) use (&$active, $mh, &$i) {
        global $BASES;
        $h = curl_init($BASES[$i++ % count($BASES)] . $sp['path']);
        $headers = ['Accept: application/json'];
        $opt = $sp['opt']; $session = $sp['session'];
        if ($session && !empty($opt['nonce'])) $headers[] = 'X-WP-Nonce: ' . $opt['nonce'];
        if (isset($opt['json'])) { $headers[] = 'Content-Type: application/json'; curl_setopt($h, CURLOPT_POSTFIELDS, wp_json_encode($opt['json'])); }
        if (isset($opt['form'])) curl_setopt($h, CURLOPT_POSTFIELDS, http_build_query($opt['form']));
        $cookie = [];
        if ($session) foreach ($session['cookies'] as $n => $v) $cookie[] = $n . '=' . rawurlencode($v);
        if ($cookie) curl_setopt($h, CURLOPT_COOKIE, implode('; ', $cookie));
        curl_setopt_array($h, [CURLOPT_CUSTOMREQUEST => $sp['method'], CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 120, CURLOPT_HEADER => true]);
        curl_multi_add_handle($mh, $h);
        $active[(int) $h] = [$key, $h, microtime(true)];
    };
    while ($queue || $active) {
        while ($queue && count($active) < $limit) { $k = array_key_first($queue); $add($k, $queue[$k]); unset($queue[$k]); }
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.05);
        while ($info = curl_multi_info_read($mh)) {
            $h = $info['handle']; [$key, , $t] = $active[(int) $h];
            $raw = curl_multi_getcontent($h);
            $hs = (int) curl_getinfo($h, CURLINFO_HEADER_SIZE);
            $body = (string) substr((string) $raw, $hs);
            $out[$key] = ['status' => (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE), 'body' => $body, 'json' => json_decode($body, true),
                'type' => (string) curl_getinfo($h, CURLINFO_CONTENT_TYPE), 'ms' => (int) ((microtime(true) - $t) * 1000)];
            curl_multi_remove_handle($mh, $h); curl_close($h); unset($active[(int) $h]);
        }
    }
    curl_multi_close($mh);
    return $out;
}
function http_one($sp) { return run_all([$sp])[0]; }
function site_path($blog) { return rtrim((string) get_site($blog)->path, '/'); }
function rest_spec($method, $blog, $route, $session = null, array $opt = []) {
    return spec($method, site_path($blog) . '/wp-json' . $route . (isset($opt['query']) ? '?' . http_build_query($opt['query']) : ''), $session, $opt + ($session && !array_key_exists('nonce', $opt) ? ['nonce' => $session['nonces']['wp_rest']] : []));
}
function ajax_spec($blog, $action, $session = null, array $form = []) { return spec('POST', site_path($blog) . '/wp-admin/admin-ajax.php', $session, ['form' => ['action' => $action] + $form]); }
function rest($method, $blog, $route, $session = null, array $opt = []) { return http_one(rest_spec($method, $blog, $route, $session, $opt)); }
function ajax($blog, $action, $session = null, array $form = []) { return http_one(ajax_spec($blog, $action, $session, $form)); }
/** DENY = bị chặn vì xác thực / quyền; còn lại là đã vào tới xử lý nghiệp vụ. */
function denied($r) { return in_array($r['status'], [401, 403], true); }
/** Bị cổng quyền site chặn (403 POS-AUTH-FORBIDDEN_SITE ở REST và AJAX). */
function site_gate($r) {
    if ($r['status'] !== 403 || !is_array($r['json'])) return false;
    $code = $r['json']['code'] ?? ($r['json']['data']['code'] ?? '');
    return $code === 'POS-AUTH-FORBIDDEN_SITE';
}
/** Action AJAX cũ đã chuyển sang POS React: chốt chặn trả 409 moved_to_api trước khi chạy handler (không phải lỗ quyền). */
function retired($r) { return $r['status'] === 409 && is_array($r['json']) && ($r['json']['code'] ?? '') === 'moved_to_api'; }
function ajax_denied($r) {
    if (retired($r)) return true;
    if (in_array($r['status'], [400, 401, 403], true) && in_array(trim($r['body']), ['0', '-1'], true)) return true;
    if (in_array($r['status'], [401, 403], true)) return true;
    $m = is_array($r['json']) ? strtolower(wp_json_encode($r['json']['data'] ?? '', JSON_UNESCAPED_UNICODE)) : '';
    return is_array($r['json']) && empty($r['json']['success']) && preg_match('/nonce|đăng nhập|quyền|permission|forbidden|hết hạn|bảo mật|security/u', $m);
}

/* ------------------------------------------------------------------ */
/* Danh mục endpoint lấy lúc chạy                                      */
/* ------------------------------------------------------------------ */

switch_to_blog($SITE);
do_action('admin_init');
$plugin = wp_normalize_path(dirname(__DIR__)) . '/';
$routes = [];
foreach (rest_get_server()->get_routes() as $route => $eps) {
    if (strpos($route, '/tgs-pos/v1/') !== 0) continue;
    foreach ($eps as $ep) {
        // Tham số bắt buộc (WordPress kiểm trước permission_callback): điền giá trị giả đúng kiểu để tới được bước kiểm quyền.
        $req = [];
        foreach ((array) ($ep['args'] ?? []) as $name => $arg) {
            if (empty($arg['required'])) continue;
            $type = is_array($arg['type'] ?? null) ? reset($arg['type']) : ($arg['type'] ?? 'string');
            $req[$name] = $type === 'array' ? [] : ($type === 'integer' || $type === 'number' ? 999999999 : ($name === 'email' ? 'sec@example.invalid' : ($name === 'from' || $name === 'to' ? '2026-12-01' : 'zzsec')));
        }
        foreach (array_keys(array_filter($ep['methods'])) as $m) $routes[] = [$m, $route, $req];
    }
}
$signed = ['#^/tgs-pos/v1/cron/#', '#^/tgs-pos/v1/ledger-mirror$#', '#^/tgs-pos/v1/ketoan-events$#'];
$ajax_actions = [];
$nopriv = [];
foreach ($GLOBALS['wp_filter'] as $hook => $obj) {
    if (strpos($hook, 'wp_ajax_') !== 0) continue;
    foreach ($obj->callbacks as $cbs) foreach ($cbs as $c) {
        $f = $c['function'];
        try {
            $r = is_array($f) ? new ReflectionMethod(is_object($f[0]) ? get_class($f[0]) : $f[0], $f[1]) : new ReflectionFunction($f);
        } catch (Throwable $e) { continue; }
        if (strpos(wp_normalize_path((string) $r->getFileName()), $plugin) !== 0) continue;
        if (strpos($hook, 'wp_ajax_nopriv_') === 0) $nopriv[substr($hook, 15)] = true; else $ajax_actions[substr($hook, 8)] = true;
    }
}
restore_current_blog();
$ajax_actions = array_keys($ajax_actions);
sort($ajax_actions);
check('liệt kê route tgs-pos/v1 lúc chạy', count($routes) >= 100, count($routes));
check('liệt kê action AJAX của POS lúc chạy', count($ajax_actions) >= 100, count($ajax_actions));
echo '# ' . count($routes) . ' thao tác REST, ' . count($ajax_actions) . ' action AJAX, nopriv: ' . implode(', ', array_keys($nopriv)) . "\n";

function concrete($route) {
    $samples = ['job' => 'ping', 'orderId' => 'zzzzzzzz-0000', 'returnId' => 'zzzzzzzz-0000', 'code' => 'ZZSEC000', 'saleLedgerId' => '999999999',
        'returnLedgerId' => '999999999', 'queueId' => '999999999', 'id' => '999999999', 'ledgerId' => '999999999', 'poId' => '999999999',
        'itemId' => '999999999', 'blogId' => '999999999'];
    return preg_replace_callback('#\(\?P<([A-Za-z]+)>[^)]*\)#', static function ($m) use ($samples) { return $samples[$m[1]] ?? '1'; }, $route);
}

/* ------------------------------------------------------------------ */
/* 1. Ẩn danh và phiên hỏng — REST                                     */
/* ------------------------------------------------------------------ */

$expired = sec_session($USERS['staff2'], -7200);
$revoked = sec_session($USERS['staff2']);
WP_Session_Tokens::get_instance($USERS['staff2'])->destroy($revoked['token']);
$matrix = [];
$is_signed = static function ($route) use ($signed) { return (bool) array_filter($signed, static function ($p) use ($route) { return preg_match($p, $route); }); };
$body_of = static function ($m, $req = []) { return $m === 'GET' || $m === 'DELETE' ? ($req ? ['query' => $req] : []) : ['json' => $req ? $req : new stdClass()]; };
$specs = [];
foreach ($routes as $i => [$m, $route, $req]) {
    $url = concrete($route);
    $specs["$i|anon"] = rest_spec($m, $SITE, $url, null, $body_of($m, $req));
    if ($is_signed($route)) continue;
    $specs["$i|nononce"] = rest_spec($m, $SITE, $url, $S['admin2'], $body_of($m, $req) + ['nonce' => '']);
    $specs["$i|wrong"] = rest_spec($m, $SITE, $url, $S['admin2'], $body_of($m, $req) + ['nonce' => $S['subscriber2']['nonces']['wp_rest']]);
    $specs["$i|expired"] = rest_spec($m, $SITE, $url, $expired, $body_of($m, $req));
    $specs["$i|revoked"] = rest_spec($m, $SITE, $url, $revoked, $body_of($m, $req));
}
$res = run_all($specs);
foreach ($routes as $i => [$m, $route, $req]) {
    $url = concrete($route);
    $a = $res["$i|anon"];
    check("REST ẩn danh bị chặn: $m $url", $is_signed($route) ? in_array($a['status'], [401, 403, 503], true) : denied($a), $a['status'] . ' ' . $a['body']);
    $matrix[$m . ' ' . $route]['anonymous'] = $a['status'];
    if ($is_signed($route)) continue;
    foreach (['nononce' => 'cookie không nonce = chưa đăng nhập', 'wrong' => 'nonce của người khác bị từ chối', 'expired' => 'cookie hết hạn bị từ chối', 'revoked' => 'phiên đã huỷ bị từ chối'] as $k => $label) {
        check("REST $label: $m $url", denied($res["$i|$k"]), $res["$i|$k"]['status']);
    }
}

/* ------------------------------------------------------------------ */
/* 2. Vai trò × site — REST (ghi với ID không tồn tại, không đổi dữ liệu) */
/* ------------------------------------------------------------------ */

$roles_on_site = ['subscriber2' => $SITE, 'nobody' => $SITE, 'customer2' => $SITE, 'staff3_on_site2' => $SITE, 'staff2' => $SITE, 'granted' => $SITE,
    'admin2_on_site3' => $OTHER, 'admin2' => $SITE, 'network_admin' => $SITE];
$blocked_roles = ['subscriber2' => 'SEC-01', 'customer2' => 'SEC-01', 'staff3_on_site2' => 'SEC-02', 'admin2_on_site3' => 'SEC-02', 'nobody' => 'SEC-03'];
$who = ['staff3_on_site2' => 'staff3', 'admin2_on_site3' => 'admin2'];
// Lệnh ghi không có ID trong đường dẫn: thân rỗng; người có quyền thật không gọi (tránh tạo dữ liệu trên site thử).
$mutating_list_routes = ['#^/tgs-pos/v1/transfer-requests/delete-all$#', '#^/tgs-pos/v1/(cash-fund/entries|cash-fund/settings|cash-transfers|settings|shop-theme|shelf-layout|qr-config|stock-max/existing|stock-max/new|stock-max/sell-speed|adjustment-export|transfer-requests|customers|fallback-orders|qr)$#'];
$specs = [];
foreach ($routes as $i => [$m, $route, $req]) {
    if ($is_signed($route)) continue;
    $collection_write = $m !== 'GET' && (bool) array_filter($mutating_list_routes, static function ($p) use ($route) { return preg_match($p, $route); });
    foreach ($roles_on_site as $role => $blog) {
        if ($collection_write && in_array($role, ['admin2', 'network_admin', 'staff2', 'granted'], true)) { $matrix[$m . ' ' . $route][$role] = 'skip-write'; continue; }
        $specs["$i|$role"] = rest_spec($m, $blog, concrete($route), $S[$who[$role] ?? $role], $body_of($m, $req));
    }
}
$res = run_all($specs);
foreach ($routes as $i => [$m, $route, $req]) {
    if ($is_signed($route)) continue;
    $url = concrete($route);
    foreach ($roles_on_site as $role => $blog) {
        if (!isset($res["$i|$role"])) continue;
        $r = $res["$i|$role"];
        $matrix[$m . ' ' . $route][$role] = $r['status'];
        if ($r['status'] >= 500 && $r['status'] !== 503) check("REST không lỗi máy chủ: $role $m $url", false, $r['status'] . ' ' . substr($r['body'], 0, 300));
    }
    $row = $matrix[$m . ' ' . $route];
    if ($m === 'GET') {
        // [2026-12-23] G2: công tắc nguồn chứng từ và hàng chờ xem chỉ quản trị mạng (TGS_POS_Source_Mode::can_change) — quản trị site phải bị chặn.
        if (preg_match('#^/tgs-pos/v1/(source-mode|ketoan-hold)$#', $route)) {
            check("REST chỉ quản trị mạng: quản trị site bị chặn GET $url", $row['admin2'] === 403, $row['admin2']);
        } else {
            check("REST quản trị site không bị chặn: GET $url", !in_array($row['admin2'], [401, 403], true), $row['admin2']);
        }
        check("REST quản trị mạng không bị chặn: GET $url", !in_array($row['network_admin'], [401, 403], true), $row['network_admin']);
    }
    // SEC-01/02/03 đã đóng (22/12): người không được dùng POS ở site bị chặn ở MỌI thao tác, kể cả ghi và đọc; trước đây là KNOWN.
    foreach ($blocked_roles as $role => $id) {
        if (!isset($res["$i|$role"])) continue;
        $r = $res["$i|$role"];
        check("$id REST bị cổng quyền site chặn: $role $m $url", site_gate($r), $r['status'] . ' ' . substr($r['body'], 0, 200));
        if (!denied($r)) known($id, "$m $route → {$r['status']}");
    }
    // Người được dùng POS ở site không bị cổng chặn (route có thể tự chặn vì nghiệp vụ, nhưng không bằng mã cổng).
    foreach (['staff2', 'granted', 'admin2', 'network_admin'] as $role) {
        if (!isset($res["$i|$role"])) continue;
        check("REST người được dùng POS không bị cổng chặn: $role $m $url", !site_gate($res["$i|$role"]), $res["$i|$role"]['status'] . ' ' . substr($res["$i|$role"]['body'], 0, 200));
    }
}

/* ------------------------------------------------------------------ */
/* 2b. Vé SSO pos:sell (POS-SEC-07) và trang /pos/                      */
/* ------------------------------------------------------------------ */

$ticket_claims = static function ($t) {
    $b = explode('.', (string) $t)[0];
    return json_decode((string) base64_decode(strtr($b, '-_', '+/') . str_repeat('=', (4 - strlen($b) % 4) % 4)), true);
};
switch_to_blog($SITE);
$react_on = class_exists('TGS_POS_React_Shell') && TGS_POS_React_Shell::is_react();
restore_current_blog();
echo '# POS React ở site thử: ' . ($react_on ? 'bật' : 'tắt') . "\n";
$specs = [];
foreach ($roles_on_site as $role => $blog) {
    $specs["ticket|$role"] = rest_spec('GET', $blog, '/tgs-pos/v1/ticket', $S[$who[$role] ?? $role]);
    $specs["page|$role"] = spec('GET', site_path($blog) . '/pos/', $S[$who[$role] ?? $role]);
}
$res = run_all($specs);
foreach ($roles_on_site as $role => $blog) {
    $t = $res["ticket|$role"]; $pg = $res["page|$role"];
    $matrix['GET /tgs-pos/v1/ticket'][$role] = $t['status'];
    $matrix['GET /pos/'][$role] = $pg['status'];
    if (isset($blocked_roles[$role])) {
        check("POS-SEC-07 /ticket bị chặn 403 POS-AUTH-FORBIDDEN_SITE: $role", site_gate($t), $t['status'] . ' ' . substr($t['body'], 0, 200));
        check("POS-SEC-07 /ticket không trả vé: $role", !is_array($t['json']) || !array_key_exists('ticket', $t['json']), substr($t['body'], 0, 200));
        check("POS-SEC-07 câu lỗi tiếng Việt cho người dùng: $role", is_array($t['json']) && strpos((string) ($t['json']['message'] ?? ''), 'máy bán') !== false, substr($t['body'], 0, 200));
        if ($react_on) {
            check("POS-SEC-07 trang /pos/ trả 403 có mã lỗi, không có vé: $role", $pg['status'] === 403 && strpos($pg['body'], 'POS-AUTH-FORBIDDEN_SITE') !== false && strpos($pg['body'], '"ticket"') === false, $pg['status'] . ' ' . substr(strip_tags($pg['body']), 0, 200));
        }
    } else {
        check("/ticket không bị chặn: $role", !denied($t), $t['status'] . ' ' . substr($t['body'], 0, 200));
        if ($t['status'] === 200) {
            $c = $ticket_claims($t['json']['ticket'] ?? '');
            check("vé của $role mang pos:sell đúng site", is_array($c) && in_array('pos:sell', (array) ($c['perms'] ?? []), true) && (int) ($c['blog_id'] ?? 0) === $blog, wp_json_encode($c));
        }
        if ($react_on) check("trang /pos/ không bị chặn 403: $role", $pg['status'] !== 403, $pg['status'] . ' ' . substr(strip_tags($pg['body']), 0, 200));
    }
}

/* ------------------------------------------------------------------ */
/* 2c. Thu hồi cấp quyền: bị chặn ngay                                  */
/* ------------------------------------------------------------------ */

if ($PERM) {
    $PERM->revoke_permission($USERS['granted'], $SITE);
    $r = rest('GET', $SITE, '/tgs-pos/v1/settings', $S['granted']);
    check('thu hồi cấp quyền POS: bị chặn ngay ở REST', site_gate($r), $r['status']);
    $r = rest('GET', $SITE, '/tgs-pos/v1/ticket', $S['granted']);
    check('thu hồi cấp quyền POS: không còn vé', site_gate($r), $r['status']);
    $PERM->grant_permission($USERS['granted'], $SITE);
}

/* ------------------------------------------------------------------ */
/* 3. Chế độ phân quyền POS của site (bảng cấp quyền) — REST          */
/* ------------------------------------------------------------------ */

$perm = class_exists('TGS_POS_Site_Permission') ? TGS_POS_Site_Permission::get_instance() : null;
check('có lớp phân quyền site POS', (bool) $perm);
if ($perm) {
    $was = $perm->is_permission_enabled($SITE);
    $perm->enable_permission($SITE);
    $perm->grant_permission($USERS['staff2'], $SITE);
    $perm->revoke_permission($USERS['staff3'], $SITE);
    $perm->revoke_permission($USERS['subscriber2'], $SITE);
    $guarded = ['/tgs-pos/v1/settings', '/tgs-pos/v1/cskh', '/tgs-pos/v1/activity-log', '/tgs-pos/v1/shop-theme', '/tgs-pos/v1/training',
        '/tgs-pos/v1/ketoan-orders', '/tgs-pos/v1/internal-transfers', '/tgs-pos/v1/transfer-requests', '/tgs-pos/v1/transfer-requests/form-options',
        '/tgs-pos/v1/cash-fund', '/tgs-pos/v1/cash-transfers', '/tgs-pos/v1/stock-report', '/tgs-pos/v1/stock-ledger', '/tgs-pos/v1/stock-card',
        '/tgs-pos/v1/adjustment-export/context', '/tgs-pos/v1/stock-max/context', '/tgs-pos/v1/shelf-layout', '/tgs-pos/v1/shelf-layout/sources',
        '/tgs-pos/v1/payments/transactions', '/tgs-pos/v1/qr-config'];
    foreach ($guarded as $route) {
        $q = $route === '/tgs-pos/v1/payments/transactions' ? ['query' => ['from' => '2026-12-01', 'to' => '2026-12-01']] : [];
        $out = rest('GET', $SITE, $route, $S['staff3'], $q);
        check("phân quyền site bật: nhân viên shop khác bị chặn GET $route", denied($out), $out['status']);
        $sub = rest('GET', $SITE, $route, $S['subscriber2'], $q);
        check("phân quyền site bật: subscriber chưa cấp bị chặn GET $route", denied($sub), $sub['status']);
        $in = rest('GET', $SITE, $route, $S['staff2'], $q);
        check("phân quyền site bật: nhân viên được cấp vẫn qua GET $route", !denied($in), $in['status'] . ' ' . $in['body']);
    }
    foreach (['/tgs-pos/v1/cash-fund/entries' => 'POST', '/tgs-pos/v1/settings' => 'POST', '/tgs-pos/v1/cash-transfers' => 'POST'] as $route => $m) {
        $out = rest($m, $SITE, $route, $S['staff3'], ['json' => new stdClass()]);
        check("phân quyền site bật: nhân viên shop khác bị chặn $m $route", denied($out), $out['status']);
    }
    $perm->revoke_permission($USERS['staff2'], $SITE);
    $was ? $perm->enable_permission($SITE) : $perm->disable_permission($SITE);
}

/* ------------------------------------------------------------------ */
/* 4. AJAX — ẩn danh, không nonce, nonce + vai trò                     */
/* ------------------------------------------------------------------ */

$ajax_matrix = [];
$specs = [];
foreach ($ajax_actions as $action) {
    $specs["$action|anon"] = ajax_spec($SITE, $action);
    foreach (['subscriber2' => 'subscriber2', 'staff3_on_site2' => 'staff3', 'nobody' => 'nobody', 'customer2' => 'customer2'] as $role => $u) {
        $specs["$action|$role|no"] = ajax_spec($SITE, $action, $S[$u]);
        // Handler đọc trường nonce (tmd_pos_nonce / tgs_pos_nonce tuỳ handler): gửi cả hai bản.
        $specs["$action|$role|tmd"] = ajax_spec($SITE, $action, $S[$u], ['nonce' => $S[$u]['nonces']['tmd_pos_nonce']]);
        $specs["$action|$role|tgs"] = ajax_spec($SITE, $action, $S[$u], ['nonce' => $S[$u]['nonces']['tgs_pos_nonce'], '_ajax_nonce' => $S[$u]['nonces']['tgs_pos_nonce']]);
    }
}
$res = run_all($specs);
foreach ($ajax_actions as $action) {
    $a = $res["$action|anon"];
    $ajax_matrix[$action]['anonymous'] = $a['status'];
    if (isset($nopriv[$action])) {
        known('SEC-05', "nopriv $action → {$a['status']} " . substr($a['body'], 0, 80));
        check("AJAX nopriv không lỗi máy chủ: $action", $a['status'] < 500, $a['status']);
    } else {
        check("AJAX ẩn danh bị WordPress từ chối: $action", ($a['status'] === 400 && trim($a['body']) === '0') || retired($a), $a['status'] . ' ' . $a['body']);
    }
    foreach (['subscriber2' => 'SEC-01', 'staff3_on_site2' => 'SEC-02', 'nobody' => 'SEC-03', 'customer2' => 'SEC-01'] as $role => $id) {
        $no = $res["$action|$role|no"];
        $with = ajax_denied($res["$action|$role|tmd"]) ? $res["$action|$role|tgs"] : $res["$action|$role|tmd"];
        $ajax_matrix[$action][$role . '_no_nonce'] = retired($no) ? 'RETIRED' : (ajax_denied($no) ? 'DENY' : 'ALLOW:' . $no['status']);
        $ajax_matrix[$action][$role . '_nonce'] = retired($with) ? 'RETIRED' : (ajax_denied($with) ? 'DENY' : 'ALLOW:' . $with['status']);
        if ($no['status'] >= 500) check("AJAX không lỗi máy chủ: $role $action (không nonce)", false, $no['status'] . ' ' . substr($no['body'], 0, 200));
        if ($with['status'] >= 500) check("AJAX không lỗi máy chủ: $role $action (có nonce)", false, $with['status'] . ' ' . substr($with['body'], 0, 200));
        if ($role === 'subscriber2' && !ajax_denied($no)) known('SEC-04', "$action (không nonce) → {$no['status']}");
        if (in_array($action, TGS_POS_Rest_Guard::AJAX_OPEN, true)) {
            if (!ajax_denied($with)) known('AJAX-OPEN', "$role $action → {$with['status']}");
            continue;
        }
        // SEC-01/02/03 đã đóng: có nonce đúng vẫn bị cổng quyền site chặn trước handler (hoặc action đã chuyển sang API).
        $gated = site_gate($res["$action|$role|tmd"]) && site_gate($res["$action|$role|tgs"]) && site_gate($no);
        check("$id AJAX bị cổng quyền site chặn: $role $action", $gated || (retired($res["$action|$role|tmd"]) && retired($res["$action|$role|tgs"])), $with['status'] . ' ' . substr($with['body'], 0, 200));
        if (!ajax_denied($with)) known($id, "AJAX $action → {$with['status']}");
    }
}
// Các action chỉ quản trị mạng.
foreach (['tgs_pos_get_site_users', 'tgs_pos_save_site_permission', 'tgs_pos_get_user_site_permissions', 'tgs_pos_toggle_permission_mode'] as $action) {
    foreach (['admin2', 'staff2', 'subscriber2'] as $u) {
        $r = ajax($SITE, $action, $S[$u], ['nonce' => $S[$u]['nonces']['tgs_pos_site_perm_nonce'], 'user_id' => $USERS['staff3'], 'site_id' => $SITE, 'grant' => 'true', 'enable' => 'false']);
        check("AJAX chỉ quản trị mạng: $u bị chặn $action", $r['status'] === 403, $r['status'] . ' ' . $r['body']);
    }
}
check('quản trị site không tự cấp quyền POS cho người khác', !($perm && $perm->user_can_access_pos_site($USERS['staff3'], $SITE)));

/* ------------------------------------------------------------------ */
/* 5. Thăm dò SQLi / XSS trên tham số chuỗi của route đọc              */
/* ------------------------------------------------------------------ */

$probes = [
    'sqli' => "zz' OR '1'='1' -- ",
    'sqli_union' => "zz\" UNION SELECT user_pass FROM wp_users -- ",
    'sleep' => "zz' AND SLEEP(3) AND '1'='1",
    'xss' => '"><script>alert(1)</script><img src=x onerror=alert(1)>',
];
$string_reads = [
    ['/tgs-pos/v1/cskh', ['search']], ['/tgs-pos/v1/activity-log', ['act']], ['/tgs-pos/v1/internal-transfers', ['search', 'direction', 'status']],
    ['/tgs-pos/v1/internal-transfers/report', ['search']], ['/tgs-pos/v1/transfer-requests', ['search', 'status']],
    ['/tgs-pos/v1/transfer-requests/products', ['q', 'search', 'keyword']], ['/tgs-pos/v1/transfer-requests/customers', ['q', 'search', 'keyword']],
    ['/tgs-pos/v1/stock-report', ['search', 'q']], ['/tgs-pos/v1/stock-ledger', ['search', 'q']], ['/tgs-pos/v1/stock-card', ['sku']],
    ['/tgs-pos/v1/stock-card/search', ['q', 'search']], ['/tgs-pos/v1/adjustment-export/products', ['q', 'search', 'keyword']],
    ['/tgs-pos/v1/adjustment-export', ['search', 'status']], ['/tgs-pos/v1/stock-max/existing/products', ['q', 'search', 'keyword']],
    ['/tgs-pos/v1/stock-max/new/global-products', ['q', 'search', 'keyword']], ['/tgs-pos/v1/stock-max/existing', ['search', 'status']],
    ['/tgs-pos/v1/cash-transfers', ['search', 'q', 'status']], ['/tgs-pos/v1/cash-fund', ['from', 'to']], ['/tgs-pos/v1/ketoan-orders', ['from', 'to']],
];
foreach ($string_reads as [$route, $params]) {
    $benign = rest('GET', $SITE, $route, $S['staff2'], ['query' => array_fill_keys($params, 'zzsecnomatch')]);
    foreach ($probes as $kind => $payload) {
        $r = rest('GET', $SITE, $route, $S['staff2'], ['query' => array_fill_keys($params, $payload)]);
        $txt = $r['body'];
        $sqlerr = preg_match('/SQL syntax|mysqli|WordPress database error|You have an error in your SQL/i', $txt);
        check("thăm dò $kind không lỗi máy chủ / SQL: $route", $r['status'] < 500 && !$sqlerr, $r['status'] . ' ' . substr($txt, 0, 200));
        check("thăm dò $kind trả JSON: $route", stripos($r['type'], 'application/json') !== false, $r['type']);
        if ($kind === 'sleep') check("thăm dò SLEEP không làm trễ: $route", $r['ms'] < $benign['ms'] + 2500, $r['ms'] . 'ms / ' . $benign['ms'] . 'ms');
        if (strpos($kind, 'sqli') === 0 && is_array($r['json']) && is_array($benign['json'])) {
            $count = static function ($j) { foreach (['total', 'count'] as $k) if (isset($j[$k]) && is_numeric($j[$k])) return (int) $j[$k]; foreach (['rows', 'items', 'data', 'tickets', 'requests', 'transfers'] as $k) if (isset($j[$k]) && is_array($j[$k])) return count($j[$k]); return null; };
            $cb = $count($benign['json']); $cp = $count($r['json']);
            check("thăm dò $kind không mở rộng kết quả: $route", $cb === null || $cp === null || $cp <= $cb, "$cp > $cb");
        }
    }
}
// AJAX đọc có tham số chuỗi (nhân viên site 2, nonce đúng).
foreach ([['tgs_pos_search_products', 'keyword'], ['tgs_pos_search_customer', 'search'], ['tgs_pos_list_orders', 'search'], ['tgs_pos_list_return_orders', 'search'],
    ['tgs_pos_poa_list_requests', 'search'], ['tgs_pos_adj_export_list_requests', 'search'], ['tgs_pos_get_customer_orders', 'phone'], ['tgs_pos_stock_card_search', 'q'],
    ['tgs_pos_internal_transfer_list', 'search'], ['tgs_pos_smr_search_global_products', 'search'], ['tgs_pos_poa_search_products', 'search']] as [$action, $param]) {
    if (!in_array($action, $ajax_actions, true)) continue;
    foreach ($probes as $kind => $payload) {
        $r = ajax($SITE, $action, $S['staff2'], ['nonce' => $S['staff2']['nonces']['tmd_pos_nonce'], $param => $payload, 'keyword' => $payload, 'search' => $payload, 'q' => $payload, 'term' => $payload]);
        $sqlerr = preg_match('/SQL syntax|WordPress database error|You have an error in your SQL/i', $r['body']);
        check("AJAX nhân viên shop không bị cổng chặn: $kind $action", !site_gate($r), $r['status'] . ' ' . substr($r['body'], 0, 200));
        check("AJAX thăm dò $kind không lỗi SQL: $action", $r['status'] < 500 && !$sqlerr, $r['status'] . ' ' . substr($r['body'], 0, 200));
        if ($kind === 'sleep') check("AJAX thăm dò SLEEP không làm trễ: $action", $r['ms'] < 2500, $r['ms'] . 'ms');
        if ($kind === 'xss' && $r['body'] !== '') check("AJAX thăm dò XSS không trả HTML phản chiếu: $action", stripos($r['type'], 'json') !== false || strpos($r['body'], '<script>alert(1)</script>') === false, $r['type']);
    }
}

/* ------------------------------------------------------------------ */
/* 5b. POS-SEC-09 — action AJAX check_payment_status đã gỡ (23/12)      */
/* ------------------------------------------------------------------ */

// Action cũ nhận nonce đã cũ khi còn đăng nhập và có nhánh force_commit. Đã gỡ: không còn trong danh sách lúc chạy, WordPress trả
// "0" (không handler) cho cả nhân viên shop có nonce đúng — kể cả khi gửi force_commit=1.
check('POS-SEC-09: wp_ajax_tgs_pos_check_payment_status không còn đăng ký', !in_array('tgs_pos_check_payment_status', $ajax_actions, true)
    && !isset($nopriv['tgs_pos_check_payment_status']) && !has_action('wp_ajax_tgs_pos_check_payment_status') && !has_action('wp_ajax_nopriv_tgs_pos_check_payment_status'));
$sec09 = ajax($SITE, 'tgs_pos_check_payment_status', $S['staff2'], ['nonce' => $S['staff2']['nonces']['tmd_pos_nonce'], 'wc_order_id' => 999999999, 'force_commit' => 1]);
check('POS-SEC-09: nhân viên shop gọi check_payment_status (force_commit=1) → WordPress không có handler (400 "0")', $sec09['status'] === 400 && trim($sec09['body']) === '0', $sec09['status'] . ' ' . substr($sec09['body'], 0, 200));
$sec09anon = ajax($SITE, 'tgs_pos_check_payment_status', null, ['wc_order_id' => 999999999, 'force_commit' => 1]);
check('POS-SEC-09: ẩn danh gọi check_payment_status → 400 "0"', $sec09anon['status'] === 400 && trim($sec09anon['body']) === '0', $sec09anon['status'] . ' ' . substr($sec09anon['body'], 0, 200));
check('POS-SEC-09: tgs_pos_regenerate_payment_qr vẫn đăng ký (chỉ gỡ đúng một action)', in_array('tgs_pos_regenerate_payment_qr', $ajax_actions, true));

/* ------------------------------------------------------------------ */
/* 5c. G3 — API đọc ở WP cùng hợp đồng kế toán (tgs-pos/v1/pos/*)      */
/* ------------------------------------------------------------------ */

// [2026-12-23 Nguyễn Văn Thủy] G3: chỉ thành viên đúng shop đọc được shop đó; không có đường đọc shop khác qua tham số branch; lỗi mang
// khuôn kế toán { ok:false, error } qua HTTP (rest_post_dispatch). Các route này cũng đã nằm trong vòng 1–2 (liệt kê lúc chạy) (đóng góp)
if (class_exists('TGS_POS_Doc_Lap_Rest')) {
    switch_to_blog($SITE); $g3_b2 = TGS_POS_Doc_Lap_Rest::branch_code(); restore_current_blog();
    switch_to_blog($OTHER); $g3_b3 = TGS_POS_Doc_Lap_Rest::branch_code(); restore_current_blog();
    check('G3: hai shop có mã chi nhánh khác nhau', $g3_b2 !== '' && $g3_b3 !== '' && strtoupper($g3_b2) !== strtoupper($g3_b3), "$g3_b2 / $g3_b3");
    $g3 = ['/tgs-pos/v1/pos/bootstrap' => [], '/tgs-pos/v1/pos/catalog/snapshot' => [], '/tgs-pos/v1/pos/catalog/search' => ['q' => 'zz'],
        '/tgs-pos/v1/pos/stock' => ['skus' => 'ZZSEC000'], '/tgs-pos/v1/pos/customers' => ['q' => '0912']];
    foreach ($g3 as $route => $q) {
        $own = rest('GET', $SITE, $route, $S['staff2'], ['query' => $q]);
        check("G3 nhân viên shop đọc shop mình → 200 { ok:true }: $route", $own['status'] === 200 && ($own['json']['ok'] ?? null) === true, $own['status'] . ' ' . substr($own['body'], 0, 200));
        $own3 = rest('GET', $OTHER, $route, $S['staff3'], ['query' => $q]);
        check("G3 nhân viên shop khác đọc shop CỦA MÌNH → 200: $route", $own3['status'] === 200 && ($own3['json']['ok'] ?? null) === true, $own3['status'] . ' ' . substr($own3['body'], 0, 200));
        foreach (['staff3' => $SITE, 'admin2' => $OTHER] as $who => $blog) {
            $x = rest('GET', $blog, $route, $S[$who], ['query' => $q]);
            check("G3 thành viên shop khác bị 403 POS-AUTH-FORBIDDEN_SITE + khuôn { ok:false, error }: $who → site $blog $route",
                site_gate($x) && ($x['json']['ok'] ?? null) === false && ($x['json']['error']['code'] ?? '') === 'POS-AUTH-FORBIDDEN_SITE', $x['status'] . ' ' . substr($x['body'], 0, 200));
        }
        $anon = rest('GET', $SITE, $route, null, ['query' => $q]);
        check("G3 chưa đăng nhập → 401 + { ok:false }: $route", $anon['status'] === 401 && ($anon['json']['ok'] ?? null) === false, $anon['status'] . ' ' . substr($anon['body'], 0, 200));
        if ($route !== '/tgs-pos/v1/pos/customers') {
            $cross = rest('GET', $SITE, $route, $S['staff2'], ['query' => $q + ['branch' => $g3_b3]]);
            check("G3 branch của shop khác → 403 POS-AUTH-FORBIDDEN_BRANCH, không trả dữ liệu: $route",
                $cross['status'] === 403 && ($cross['json']['code'] ?? '') === 'POS-AUTH-FORBIDDEN_BRANCH' && !isset($cross['json']['data']['items']), $cross['status'] . ' ' . substr($cross['body'], 0, 200));
        }
    }
    $boot2 = rest('GET', $SITE, '/tgs-pos/v1/pos/bootstrap', $S['staff2']);
    $boot3 = rest('GET', $OTHER, '/tgs-pos/v1/pos/bootstrap', $S['staff3']);
    check('G3 bootstrap trả đúng chi nhánh của site đang mở', ($boot2['json']['data']['branch']['code'] ?? '') === $g3_b2 && ($boot3['json']['data']['branch']['code'] ?? '') === $g3_b3);
    foreach ([['/tgs-pos/v1/pos/catalog/search', 'q'], ['/tgs-pos/v1/pos/customers', 'q'], ['/tgs-pos/v1/pos/stock', 'skus']] as [$route, $param]) {
        foreach ($probes as $kind => $payload) {
            $r = rest('GET', $SITE, $route, $S['staff2'], ['query' => [$param => $payload]]);
            $sqlerr = preg_match('/SQL syntax|mysqli|WordPress database error|You have an error in your SQL/i', $r['body']);
            check("G3 thăm dò $kind không lỗi / không SQL / JSON: $route", $r['status'] < 500 && !$sqlerr && stripos($r['type'], 'application/json') !== false, $r['status'] . ' ' . substr($r['body'], 0, 200));
            if ($kind === 'sleep') check("G3 thăm dò SLEEP không làm trễ: $route", $r['ms'] < 2500, $r['ms'] . 'ms');
            if (strpos($kind, 'sqli') === 0 && $route !== '/tgs-pos/v1/pos/stock') check("G3 thăm dò $kind không mở rộng kết quả: $route", ($r['json']['data'] ?? null) === [], substr($r['body'], 0, 200));
        }
    }
} else {
    check('G3: lớp TGS_POS_Doc_Lap_Rest có nạp', false);
}

/* ------------------------------------------------------------------ */
/* 6. Dọn dẹp + kết quả                                                */
/* ------------------------------------------------------------------ */

if ($PERM) {
    $PERM->revoke_permission($USERS['granted'], $SITE);
    $PERM_WAS ? $PERM->enable_permission($SITE) : $PERM->disable_permission($SITE);
}
foreach ($USERS as $k => $uid) if ($k !== 'network_admin') WP_Session_Tokens::get_instance($uid)->destroy_all();
WP_Session_Tokens::get_instance($super)->destroy($S['network_admin']['token']);
if ($out = getenv('POS_MATRIX_JSON')) {
    file_put_contents($out, wp_json_encode(['rest' => $matrix, 'ajax' => $ajax_matrix, 'known' => $known], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}
foreach ($known as $id => $list) echo "KNOWN $id: " . count($list) . " endpoint\n";
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
