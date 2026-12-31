<?php
/**
 * [2027-01-01] Màn mạng "POS React" — cột "Kế toán" hiện trạng thái nối THẬT theo filter tgs_pos_ketoan_site_linked của cầu nối (#78),
 * không theo "có địa chỉ + khoá" (cầu nối dùng khoá chung của mạng → trước đây site nào cũng "đã nối").
 *
 *   U  chưa có địa chỉ + khoá                                → "chưa cấu hình"; không gọi kế toán
 *   K0 đã cấu hình, chưa bấm "Kiểm lại" lần nào               → "đã cấu hình, chưa nối thật — chưa kiểm"; không gọi filter / kế toán
 *   K1 kiểm lại: chưa mã chi nhánh                           → lý do thiếu mã chi nhánh
 *   K2 kiểm lại: có mã chi nhánh, chưa kéo danh mục           → lý do chưa kéo danh mục
 *   K3 kiểm lại: đã kéo danh mục, bắt tay hỏng                 → lý do bắt tay lỗi
 *   L  kiểm lại: đủ ba điều kiện                              → "đã nối"
 *   R  mở màn (render_network) chỉ đọc kết quả đã lưu: không gọi filter nối, không HTTP; có nút "Kiểm lại"
 *   S  chỉ hiển thị: kiểm lại không ghi dấu "đã từng nối"; kết quả lưu "đã nối" không mở cổng bán khi thực tế chưa nối
 *   X  cầu nối không trả lý do (bản cũ) → "không rõ lý do"
 *   P  admin-post "Kiểm lại": không phải quản trị mạng → 403
 *
 * Bắt tay giả bằng đệm kết nối 60 giây của cầu nối (site transient tgs_okt_conn_<blog>) — mọi HTTP bị chặn và đếm. Chạy trên WP multisite TẠM:
 *   TGS_TEST_API_BASE=http://accounting.invalid/api/v1/m php wp-content/plugins/tgs_pos/tests/test-mang-trang-thai-noi-ke-toan.php
 * Mọi tuỳ chọn đổi trong lúc chạy được trả lại.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$DROP = array_filter([getenv('G5_BRIDGE_OFF') === '1' ? 'open-ketoan-bridge/' : null, getenv('G5_TSM_OFF') === '1' ? 'tgs_shop_management/' : null]);
if ($DROP) {
    $drop = static function ($list) use ($DROP) {
        if (!is_array($list)) return $list;
        foreach ($list as $k => $v) {
            foreach ($DROP as $p) {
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
require dirname(__DIR__, 4) . '/wp-load.php';
if (!preg_match('/(\.local|127\.0\.0\.1|localhost)$/i', (string) parse_url(network_site_url(), PHP_URL_HOST))) {
    fwrite(STDERR, "Từ chối: chỉ chạy trên WordPress thử.\n");
    exit(1);
}
$pass = 0; $fail = 0; $skip = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }
function skip($name, $why) { global $skip; $skip++; echo "SKIP $name — $why\n"; }
function done() { global $pass, $fail, $skip; echo "\n$pass PASS, $fail FAIL, $skip SKIP\n"; exit($fail ? 1 : 0); }

$BLOG = (int) (getenv('TGS_TEST_BLOG') ?: 3);
$Shell = 'TGS_POS_React_Shell';
if (!$Shell::uses_accounting()) { skip('toàn bài', 'không có TGS_POS_API_BASE …/m (đặt TGS_TEST_API_BASE)'); done(); }
$BRIDGE = class_exists('TGS_Acc_Catalog_Sync') && class_exists('TGS_Acc_Connection');
$REASON_BRIDGE = $BRIDGE && has_filter('tgs_pos_ketoan_site_link_reason') !== false;
echo '· cầu nối: ' . ($BRIDGE ? 'có' : 'TẮT') . ' · cầu nối trả lý do: ' . ($REASON_BRIDGE ? 'có' : 'không') . "\n";

$LNK = $Shell::OPT_LINKED_AT;
$REQ = $Shell::OPT_REQUIRE_ACCOUNTING;
$BR = 'tgs_acc_branch_code';
$SEEN = defined('TGS_Acc_Catalog_Sync::BRANCHES_SEEN') ? TGS_Acc_Catalog_Sync::BRANCHES_SEEN : 'tgs_acc_catalog_branches_seen';
$CHK = $Shell::LINK_CHECKS_OPTION;
$TR = 'tgs_okt_conn_' . $BLOG;
$CODE = 'MANG-CN' . $BLOG;

$linked = function () use ($LNK, $BLOG) {
    global $wpdb;
    $t = $wpdb->get_blog_prefix($BLOG) . 'options';
    $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$t} WHERE option_name = %s", $LNK));
    return $v === null ? null : (string) $v;
};
$orig = [];
foreach ([$LNK, $REQ, $BR] as $o) { $orig[$o] = get_blog_option($BLOG, $o, null); }
$origSeen = get_site_option($SEEN, null);
$origChk = get_site_option($CHK, null);
register_shutdown_function(function () use ($orig, $origSeen, $origChk, $SEEN, $CHK, $BLOG, $TR) {
    foreach ($orig as $o => $v) { $v === null ? delete_blog_option($BLOG, $o) : update_blog_option($BLOG, $o, $v); }
    $origSeen === null ? delete_site_option($SEEN) : update_site_option($SEEN, $origSeen);
    $origChk === null ? delete_site_option($CHK) : update_site_option($CHK, $origChk);
    delete_site_transient($TR);
});
$http = [];
add_filter('pre_http_request', function ($pre, $args, $url) use (&$http) { $http[] = $url; return new WP_Error('tgs_test_blocked', 'chặn'); }, 1, 3);
// Đếm số lần ai đó hỏi filter nối thật (mở màn không được hỏi).
$asked = 0;
add_filter('tgs_pos_ketoan_site_linked', function ($v) use (&$asked) { $asked++; return $v; }, 1);

$cache = new ReflectionProperty($Shell, 'ready_cache');
$cache->setAccessible(true);
$connMemo = null;
if ($BRIDGE) {
    $connMemo = new ReflectionProperty('TGS_Acc_Connection', 'memo');
    $connMemo->setAccessible(true);
}
/** $ready = có địa chỉ + khoá; $branch = mã chi nhánh; $pulled = lượt kéo đã thấy chi nhánh; $hand = bắt tay (null = chưa có đệm). */
$state = function ($ready, $branch, $pulled, $hand) use ($cache, $connMemo, $BLOG, $BR, $SEEN, $TR, $CODE) {
    $cache->setValue(null, [$BLOG => (bool) $ready]);
    if ($connMemo) $connMemo->setValue(null, []);
    $branch ? update_blog_option($BLOG, $BR, $CODE) : delete_blog_option($BLOG, $BR);
    $pulled ? update_site_option($SEEN, [$CODE => time() - 60]) : delete_site_option($SEEN);
    if ($hand === null) {
        delete_site_transient($TR);
    } else {
        set_site_transient($TR, ['blog' => $BLOG, 'state' => $hand ? 'connected' : 'standalone', 'ok' => (bool) $hand, 'url' => 'http://ke-toan.invalid',
            'tenant' => $hand ? 'TGS-THU' : '', 'key_mode' => 'legacy', 'checked_at' => gmdate('c'), 'error' => $hand ? '' : 'UNREACHABLE', 'conditions' => []], 60);
    }
};
$txt = function () use ($Shell, $BLOG) { return $Shell::link_status_text($Shell::link_status($BLOG)); };

delete_site_option($CHK);
delete_blog_option($BLOG, $LNK);
update_blog_option($BLOG, $REQ, '1');

// U — chưa cấu hình
$state(false, false, false, null);
$http = []; $asked = 0;
$s = $Shell::link_status($BLOG);
check('U chưa có địa chỉ + khoá → chưa cấu hình', $s['state'] === 'unconfigured' && strpos($txt(), 'chưa cấu hình') === 0, wp_json_encode($s));
check('  U không gọi kế toán, không hỏi filter nối', $http === [] && $asked === 0, $asked . ' ' . wp_json_encode($http));
$s = $Shell::recheck_link($BLOG);
check('  U kiểm lại khi chưa cấu hình → vẫn chưa cấu hình, không lưu dòng', $s['state'] === 'unconfigured' && !isset(((array) get_site_option($CHK, []))[$BLOG]));

// K0 — đã cấu hình, chưa kiểm
$state(true, true, true, true);
$http = []; $asked = 0;
$s = $Shell::link_status($BLOG);
check('K0 đã cấu hình, chưa kiểm → đã cấu hình, chưa nối thật — chưa kiểm', $s['state'] === 'configured' && $s['reason'] === 'unchecked'
    && strpos($txt(), 'đã cấu hình, chưa nối thật') === 0 && strpos($txt(), 'chưa kiểm') !== false, $txt());
check('  K0 đọc trạng thái không hỏi filter nối, không HTTP (dù đủ điều kiện nối)', $asked === 0 && $http === [], $asked . ' ' . wp_json_encode($http));

if (!$BRIDGE) {
    skip('K1/K2/K3/L cần cầu nối', 'cầu nối tắt (G5_BRIDGE_OFF=1)');
} else {
    $cases = [
        ['K1 chưa mã chi nhánh', [true, false, false, true], 'no_branch', 'thiếu mã chi nhánh'],
        ['K2 có mã chi nhánh, chưa kéo danh mục', [true, true, false, true], 'not_pulled', 'chưa kéo danh mục'],
        ['K3 đã kéo danh mục, bắt tay hỏng', [true, true, true, false], 'handshake_failed', 'bắt tay kế toán lỗi'],
    ];
    foreach ($cases as [$name, $st, $reason, $words]) {
        $state(...$st);
        $s = $Shell::recheck_link($BLOG);
        $want = $REASON_BRIDGE ? $reason : 'unknown';
        check("$name → đã cấu hình, chưa nối thật — lý do $want", $s['state'] === 'configured' && $s['reason'] === $want && $s['at'] > time() - 60
            && (!$REASON_BRIDGE || strpos($txt(), $words) !== false), wp_json_encode($s) . ' ' . $txt());
        check("  $name: kiểm lại không ghi dấu đã từng nối", $linked() === null);
    }
    $state(true, true, true, true);
    $asked = 0;
    $s = $Shell::recheck_link($BLOG);
    check('L đủ ba điều kiện → đã nối', $s['state'] === 'linked' && $s['reason'] === '' && $txt() === 'đã nối', wp_json_encode($s));
    check('  L kiểm lại hỏi filter nối đúng một lần', $asked === 1, (string) $asked);
    check('  S kiểm lại "đã nối" vẫn KHÔNG ghi dấu đã từng nối (chỉ hiển thị)', $linked() === null, var_export($linked(), true));
    check('  L kiểm lại không gọi HTTP khi bắt tay có đệm', $http === [], wp_json_encode($http));

    // S — kết quả lưu "đã nối" không mở cổng bán khi thực tế chưa nối (cổng không đọc kết quả lưu)
    $state(true, false, false, null);
    $g = $Shell::sale_gate($BLOG);
    check('S kết quả lưu "đã nối" nhưng thực tế chưa nối → cổng bán vẫn not_connected, không ghi dấu', $g === 'not_connected' && $linked() === null, $g);
    $s = $Shell::link_status($BLOG);
    check('  S màn hiện kết quả lần kiểm gần nhất (đã nối) tới khi bấm Kiểm lại', $s['state'] === 'linked');
}

// X — cầu nối không trả lý do (bản cũ / tắt)
$savedReason = isset($GLOBALS['wp_filter']['tgs_pos_ketoan_site_link_reason']) ? clone $GLOBALS['wp_filter']['tgs_pos_ketoan_site_link_reason'] : null;
remove_all_filters('tgs_pos_ketoan_site_link_reason');
$state(true, false, false, null);
$s = $Shell::recheck_link($BLOG);
check('X cầu nối không trả lý do → đã cấu hình, chưa nối thật — không rõ lý do', $s['state'] === 'configured' && $s['reason'] === 'unknown' && strpos($txt(), 'không rõ') !== false, wp_json_encode($s));
add_filter('tgs_pos_ketoan_site_link_reason', function () { return 'lạ'; });
$s = $Shell::recheck_link($BLOG);
check('  X lý do lạ → không rõ (không in chữ lạ)', $s['reason'] === 'unknown', wp_json_encode($s));
remove_all_filters('tgs_pos_ketoan_site_link_reason');
if ($savedReason !== null) $GLOBALS['wp_filter']['tgs_pos_ketoan_site_link_reason'] = $savedReason;
update_site_option($CHK, [$BLOG => ['linked' => false, 'reason' => '<b>x</b>', 'at' => time()]]);
check('  X dòng lưu hỏng → không rõ', $Shell::link_status($BLOG)['reason'] === 'unknown');

// R — mở màn chỉ đọc kết quả đã lưu
update_site_option($CHK, [$BLOG => ['linked' => false, 'reason' => 'not_pulled', 'at' => time() - 120]]);
$state(true, true, true, true);
wp_set_current_user(1);
$http = []; $asked = 0;
ob_start();
try { $Shell::render_network(); } catch (Throwable $e) { echo 'LỖI ' . $e->getMessage(); }
$html = (string) ob_get_clean();
check('R mở màn mạng không hỏi filter nối, không HTTP', $asked === 0 && $http === [], $asked . ' ' . wp_json_encode($http));
check('  R hiện trạng thái đã lưu + lý do + giờ kiểm', strpos($html, 'đã cấu hình, chưa nối thật — chưa kéo danh mục') !== false && strpos($html, 'kiểm lúc') !== false && strpos($html, 'LỖI ') === false);
check('  R có nút Kiểm lại với action + nonce theo shop', strpos($html, 'value="tgs_pos_ketoan_link_recheck"') !== false && strpos($html, 'Kiểm lại') !== false);
check('  R không còn chữ "đã nối" chỉ vì có địa chỉ + khoá', strpos($html, '<td>đã nối</td>') === false);

// P — quyền admin-post
add_filter('wp_die_handler', function () { return function ($msg, $title = '', $args = []) { throw new RuntimeException('die:' . (is_array($args) ? ($args['response'] ?? '') : $args)); }; });
$sub = get_user_by('login', 'mang_noi_sub');
$sub_id = $sub ? $sub->ID : wp_insert_user(['user_login' => 'mang_noi_sub', 'user_pass' => wp_generate_password(24), 'user_email' => 'mang_noi_sub@example.invalid', 'role' => '']);
add_user_to_blog($BLOG, $sub_id, 'administrator');
wp_set_current_user($sub_id);
$_POST = ['blog_id' => (string) $BLOG];
$before = get_site_option($CHK);
$code = '';
try { $Shell::handle_recheck_link(); } catch (Throwable $e) { $code = $e->getMessage(); }
check('P quản trị site (không phải quản trị mạng) bấm Kiểm lại → 403, không ghi', $code === 'die:403' && get_site_option($CHK) === $before, $code);
wp_set_current_user(1);
$_POST = [];
if (function_exists('wpmu_delete_user')) { require_once ABSPATH . 'wp-admin/includes/ms.php'; wpmu_delete_user($sub_id); }

check('đã kiểm xong không gọi HTTP lần nào', $http === [], wp_json_encode($http));
done();
