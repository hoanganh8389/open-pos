<?php
/**
 * [2026-12-23] Q1 (Hoàng chốt 23/12): công tắc site "Bắt buộc nối kế toán mới cho bán" (tgs_pos_require_accounting, mặc định BẬT).
 *
 * Ba nhánh của cổng mở màn bán /pos/ (TGS_POS_React_Shell::sale_gate + maybe_render, chạy THẬT trong tiến trình con vì maybe_render exit):
 *   1. BẬT + chưa từng nối (không TGS_POS_API_BASE …/m, hoặc cầu nối chưa có địa chỉ + khoá) → "Cửa hàng chưa nối phần mềm kế toán", 503.
 *   2. TẮT + chưa từng nối → không chặn, nhưng chưa có đường bán độc lập (G3+G5) → "Chế độ bán độc lập chưa sẵn sàng", 503, không vỏ
 *      React, không API giả. Filter tgs_pos_standalone_sale_ready = true → mở vỏ.
 *   3. Đã nối nhưng kế toán sập (cầu nối trỏ localhost:9 — cổng đóng) → mở vỏ React (bán dự phòng), 200, cổng KHÔNG gọi kế toán.
 * [2026-12-23] P-0: dấu "đã từng nối" (tgs_pos_ketoan_linked_at) — cổng thấy đã nối thì ghi một lần (không ghi đè); có dấu thì cầu nối
 * tắt / mất cấu hình vẫn mở vỏ (bán dự phòng); kích hoạt plugin không tạo dấu; chỉ quản trị mạng xoá tay (có nonce).
 * [2026-12-30] G9b: "thấy đã nối" = có địa chỉ + khoá VÀ cầu nối trả lời filter tgs_pos_ketoan_site_linked (bắt tay + đã kéo danh mục cho
 * site) — chỉ có địa chỉ + khoá (khoá chung của mạng) thì CHƯA nối, không ghi dấu (3d). Ma trận đủ 3 nguồn: test-dau-da-noi-ke-toan.php.
 * Quyền đổi công tắc: quản trị mạng (mọi shop) hoặc quản trị đúng shop (manage_options); có nonce theo shop.
 *
 * Chạy trên WP multisite tạm (có blog 2 và 3), không chạy trên site thật:
 *   php [-c php.ini] wp-content/plugins/tgs_pos/tests/test-cong-tac-noi-ke-toan.php
 * Nhánh "không TGS_POS_API_BASE": wp-config phải bỏ qua define khi có biến môi trường TGS_TEST_NO_API_BASE=1
 *   (vd: if (!getenv('TGS_TEST_NO_API_BASE')) define('TGS_POS_API_BASE', '…/api/v1/m');) — thiếu thì nhánh đó báo SKIP.
 * Nhánh "kế toán sập" cần mã cầu nối open-ketoan-bridge: TGS_BRIDGE_DIR hoặc wp-content/plugins/open-ketoan-bridge — thiếu thì SKIP.
 * Mọi tuỳ chọn đổi trong lúc chạy được trả lại; người dùng thử (cttest_*) bị xoá.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$CHILD = $argv[1] ?? '';
$BLOG = (int) (getenv('TGS_TEST_BLOG') ?: 2);
$OTHER = (int) (getenv('TGS_TEST_BLOG_OTHER') ?: 3);

/* -------------------------------------------------------------- */
/* Tiến trình con: chạy maybe_render thật, in kết quả ở shutdown   */
/* -------------------------------------------------------------- */
if ($CHILD !== '') {
    $down = strpos($CHILD, 'down') !== false;
    if (getenv('TGS_TEST_DEBUG')) define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
    if ($down) {
        // Cầu nối "đã nối" nhưng kế toán sập: địa chỉ trỏ cổng đóng, có khoá riêng cho shop.
        define('TGS_KETOAN_API_URL', 'http://localhost:9'); // localhost: WP_HTTP_BLOCK_EXTERNAL vẫn cho qua
        define('TGS_KETOAN_API_KEYS', [$BLOG => 'khoa-thu-cong-tac']);
    }
    require dirname(__DIR__, 4) . '/wp-load.php';
    $health = null;
    // 'lost': có mã cầu nối nhưng mất cấu hình (không địa chỉ / khoá) → ready() sai.
    if (($down || strpos($CHILD, 'lost') !== false) && !class_exists('TGS_Acc_Api_Client')) {
        $dir = getenv('TGS_BRIDGE_DIR') ?: WP_PLUGIN_DIR . '/open-ketoan-bridge';
        // Chỉ nạp 3 lớp cầu nối cần cho "đã nối?" + gọi thử health (không kích hoạt plugin trên WP tạm).
        $need = ['class-tgs-acc-site.php', 'class-tgs-acc-config.php', 'class-tgs-acc-api-client.php'];
        if (count(array_filter($need, function ($n) use ($dir) { return is_file($dir . '/includes/' . $n); })) === 3) {
            foreach ($need as $n) require_once $dir . '/includes/' . $n;
            // [2026-12-24] Như WP thật có bật cầu nối: nạp cả lớp kết nối (tgs_okt_connection — vé SSO hỏi tenant) + bản đồ tenant, có thì nạp.
            foreach (['class-tgs-acc-selfcheck.php', 'class-tgs-acc-connection.php'] as $n) {
                if (is_file($dir . '/includes/' . $n)) require_once $dir . '/includes/' . $n;
            }
        }
    }
    switch_to_blog($BLOG);
    $admins = get_super_admins();
    wp_set_current_user((int) get_user_by('login', $admins[0])->ID);
    if ($down) {
        // Bằng chứng kế toán đúng là sập: mở kết nối thẳng tới địa chỉ cầu nối (không qua WP HTTP — WP tạm có thể thiếu thư viện).
        $u = wp_parse_url(TGS_KETOAN_API_URL);
        $sock = @fsockopen($u['host'], (int) $u['port'], $errno, $errstr, 3);
        $health = $sock ? 'up' : 'down:' . $errno . ' ' . $errstr;
        if ($sock) fclose($sock);
    }
    update_option(TGS_POS_React_Shell::OPT_REQUIRE_ACCOUNTING, strpos($CHILD, 'off') !== false ? '0' : '1');
    if (strpos($CHILD, 'standalone') !== false) {
        add_filter('tgs_pos_standalone_sale_ready', '__return_true');
    }
    // [2026-12-30] G9b: 'linked' = cầu nối trả lời đã bắt tay + đã kéo danh mục cho site (ép bằng filter, không gọi kế toán)
    if (strpos($CHILD, 'linked') !== false) {
        add_filter('tgs_pos_ketoan_site_linked', '__return_true', 999);
    }
    $http = [];
    add_filter('pre_http_request', function ($pre, $args, $url) use (&$http) { $http[] = $url; return new WP_Error('tgs_test_blocked', 'chặn'); }, 1, 3);
    set_query_var('tgs_pos_react_path', 'sale');
    $state = [
        'api_base' => defined('TGS_POS_API_BASE') ? (string) TGS_POS_API_BASE : null,
        'bridge' => class_exists('TGS_Acc_Api_Client'),
        'ready' => TGS_POS_React_Shell::accounting_ready($BLOG),
        'linked_before' => TGS_POS_React_Shell::linked_at($BLOG),
        'health' => $health,
        'gate' => TGS_POS_React_Shell::sale_gate($BLOG),
    ];
    // WP xả mọi bộ đệm ở shutdown (wp_ob_end_flush_all) trước hàm của test → gom bằng callback.
    $html = '';
    ob_start(function ($buf) use (&$html) { $html .= $buf; return ''; });
    register_shutdown_function(function () use (&$state, &$http, &$html) {
        while (ob_get_level() > 0) ob_end_flush();
        $state['status'] = http_response_code();
        $state['not_connected'] = strpos($html, 'id="tgs-pos-chua-noi-ke-toan"') !== false;
        // [2026-12-24] trang cho thu ngân không còn chữ nội bộ "(giai đoạn G3+G5)"
        $state['standalone_page'] = strpos($html, 'Chế độ bán độc lập chưa sẵn sàng') !== false && strpos($html, 'G3+G5') === false;
        $state['shell'] = strpos($html, '__POS_BOOT__') !== false;
        $state['mock'] = (bool) preg_match('/mockServiceWorker\.js|__mockApi|setupWorker/', $html);
        $state['http'] = $http;
        echo "\nCHILD_RESULT " . json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    });
    TGS_POS_React_Shell::maybe_render();
    exit;
}

/* -------------------------------------------------------------- */
/* Tiến trình chính                                                */
/* -------------------------------------------------------------- */
require dirname(__DIR__, 4) . '/wp-load.php';
$pass = 0; $fail = 0; $skip = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }
function skip($name, $why) { global $skip; $skip++; echo "SKIP $name — $why\n"; }

function run_child($case, array $env = [])
{
    $cmd = [PHP_BINARY];
    $ini = php_ini_loaded_file();
    if ($ini) {
        array_push($cmd, '-c', $ini);
    } else {
        array_push($cmd, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'memory_limit=' . ini_get('memory_limit'));
        foreach (['mysqli', 'mbstring', 'openssl', 'curl', 'fileinfo', 'intl', 'zip', 'gd', 'exif'] as $e) {
            if (extension_loaded($e)) array_push($cmd, '-d', 'extension=' . $e);
        }
    }
    array_push($cmd, __FILE__, $case);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), $env));
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    wp_cache_flush(); // tiến trình con đã ghi CSDL: bỏ bộ đệm tuỳ chọn cũ trước khi tiến trình này đọc / ghi tiếp
    if (!preg_match('/^CHILD_RESULT (.+)$/m', $out, $m)) {
        return ['error' => substr($out, -600)];
    }
    return json_decode($m[1], true);
}

class TgsTestDie extends Exception {}
class TgsTestRedirect extends Exception {}

$OPT = TGS_POS_React_Shell::OPT_REQUIRE_ACCOUNTING;
$LNK = TGS_POS_React_Shell::OPT_LINKED_AT;
$orig = [];
$origLinked = [];
$origSource = [];
foreach ([$BLOG, $OTHER] as $b) {
    $orig[$b] = get_blog_option($b, $OPT, null);
    $origLinked[$b] = get_blog_option($b, $LNK, null);
    $origSource[$b] = get_blog_option($b, TGS_POS_Source_Mode::OPTION, null);
}
// Đọc thẳng từ CSDL (tiến trình con ghi CSDL; bộ đệm tuỳ chọn của tiến trình này có thể cũ).
$linked = function ($b) use ($LNK) {
    global $wpdb;
    $t = is_multisite() ? $wpdb->get_blog_prefix((int) $b) . 'options' : $wpdb->options;
    $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$t} WHERE option_name = %s", $LNK));
    return $v === null ? null : (string) $v;
};
$made = [];

try {
    /* ---------- Mặc định + đọc tuỳ chọn ---------- */
    delete_blog_option($BLOG, $OPT);
    check('chưa có tuỳ chọn → mặc định BẬT', TGS_POS_React_Shell::require_accounting($BLOG) === true);
    update_blog_option($BLOG, $OPT, '0');
    check("lưu '0' → TẮT", TGS_POS_React_Shell::require_accounting($BLOG) === false);
    update_blog_option($BLOG, $OPT, 'rac');
    check('giá trị lạ → vẫn BẬT (an toàn)', TGS_POS_React_Shell::require_accounting($BLOG) === true);
    delete_blog_option($BLOG, $OPT);
    check('bỏ đường mở màn bán bằng API giả', !method_exists('TGS_POS_React_Shell', 'bundle_has_mock_api'));
    check('đường bán độc lập chưa sẵn sàng (mặc định)', TGS_POS_React_Shell::standalone_ready($BLOG) === false);

    /* ---------- Bảng quyết định sale_gate (giả cầu nối sẵn sàng / chưa qua cache) ---------- */
    $cache = new ReflectionProperty('TGS_POS_React_Shell', 'ready_cache');
    $cache->setAccessible(true);
    $uses = TGS_POS_React_Shell::uses_accounting();
    // [2026-12-30] G9b: "có địa chỉ + khoá" (cầu nối) chưa đủ — phải thêm bắt tay + đã kéo danh mục cho site (filter
    // tgs_pos_ketoan_site_linked, cầu nối trả lời; ở đây ép đúng / sai bằng filter ưu tiên cao). Chi tiết: test-dau-da-noi-ke-toan.php.
    foreach ([true, false] as $ready) {
        foreach ([false, true] as $linkOk) {
            $force = $linkOk ? '__return_true' : '__return_false';
            add_filter('tgs_pos_ketoan_site_linked', $force, 999);
            foreach (['1', '0'] as $req) {
                $cache->setValue(null, [$BLOG => $ready]);
                update_blog_option($BLOG, $OPT, $req);
                delete_blog_option($BLOG, $LNK);
                $want = ($uses && $ready && $linkOk) ? 'shell' : ($req === '1' ? 'not_connected' : 'standalone_not_ready');
                $got = TGS_POS_React_Shell::sale_gate($BLOG);
                check("sale_gate chưa có dấu, gốc=" . ($uses ? '…/m' : 'không') . " cầu nối=" . ($ready ? 'có' : 'chưa') . " bắt tay+danh mục=" . ($linkOk ? 'xong' : 'chưa') . " bắt buộc=$req → $want", $got === $want, $got);
                $after = $linked($BLOG);
                if ($uses && $ready && $linkOk) {
                    check("  → đã nối thật thì ghi dấu đã từng nối (bắt buộc=$req)", (int) $after > time() - 600 && (int) $after <= time(), var_export($after, true));
                } else {
                    check("  → chưa nối thật thì KHÔNG ghi dấu (bắt buộc=$req)", $after === null, var_export($after, true));
                }
            }
            remove_filter('tgs_pos_ketoan_site_linked', $force, 999);
        }
    }
    // Có dấu: cầu nối chưa sẵn sàng vẫn mở vỏ, cả khi công tắc bật lẫn tắt; dấu không bị ghi đè
    foreach (['1', '0'] as $req) {
        $cache->setValue(null, [$BLOG => false]);
        update_blog_option($BLOG, $OPT, $req);
        update_blog_option($BLOG, $LNK, '12345');
        check("sale_gate có dấu + cầu nối chưa sẵn sàng, bắt buộc=$req → shell", TGS_POS_React_Shell::sale_gate($BLOG) === 'shell');
    }
    if ($uses) {
        $cache->setValue(null, [$BLOG => true]);
        TGS_POS_React_Shell::sale_gate($BLOG);
        check('đã nối lại khi đã có dấu → dấu giữ nguyên (không ghi đè)', $linked($BLOG) === '12345', var_export($linked($BLOG), true));
    }
    delete_blog_option($BLOG, $LNK);
    $cache->setValue(null, [$BLOG => false]);
    update_blog_option($BLOG, $OPT, '0');
    add_filter('tgs_pos_standalone_sale_ready', '__return_true');
    check('TẮT + đường bán độc lập sẵn sàng (filter) → mở vỏ', TGS_POS_React_Shell::sale_gate($BLOG) === 'shell');
    update_blog_option($BLOG, $OPT, '1');
    check('BẬT + filter độc lập → vẫn chặn (bật thì phải nối)', TGS_POS_React_Shell::sale_gate($BLOG) === 'not_connected');
    remove_filter('tgs_pos_standalone_sale_ready', '__return_true');
    $cache->setValue(null, []);
    delete_blog_option($BLOG, $OPT);

    /* ---------- Ba nhánh chạy thật (tiến trình con, maybe_render) ---------- */
    delete_blog_option($BLOG, $LNK);
    // 1a. BẬT + không TGS_POS_API_BASE
    $r = run_child('on', ['TGS_TEST_NO_API_BASE' => '1']);
    if (isset($r['error'])) {
        check('con chạy được (on, không gốc)', false, $r['error']);
    } elseif ($r['api_base'] !== null) {
        skip('nhánh 1a BẬT + không TGS_POS_API_BASE', 'wp-config không bỏ define khi TGS_TEST_NO_API_BASE=1');
    } else {
        check('1a BẬT + không gốc kế toán → trang chưa nối, 503, không vỏ', $r['gate'] === 'not_connected' && $r['not_connected'] && !$r['shell'] && $r['status'] === 503 && !$r['mock'], json_encode($r));
    }
    // 1b. BẬT + có gốc …/m nhưng cầu nối chưa có địa chỉ + khoá cho shop
    $r = run_child('on');
    if (isset($r['error'])) {
        check('con chạy được (on)', false, $r['error']);
    } elseif (!$uses || $r['bridge']) {
        skip('nhánh 1b BẬT + gốc …/m + cầu nối chưa cấu hình', $uses ? 'WP có sẵn cầu nối (có thể đã cấu hình)' : 'không có TGS_POS_API_BASE …/m');
    } else {
        check('1b BẬT + gốc …/m, cầu nối chưa có → trang chưa nối, 503', $r['gate'] === 'not_connected' && $r['not_connected'] && !$r['shell'] && $r['status'] === 503, json_encode($r));
    }
    // 2. TẮT + chưa từng nối
    $r = run_child('off', ['TGS_TEST_NO_API_BASE' => '1']);
    if (isset($r['error'])) {
        check('con chạy được (off)', false, $r['error']);
    } else {
        check('2 TẮT + chưa nối → "Chế độ bán độc lập chưa sẵn sàng", 503, không vỏ, không API giả', $r['gate'] === 'standalone_not_ready' && $r['standalone_page'] && !$r['not_connected'] && !$r['shell'] && !$r['mock'] && $r['status'] === 503, json_encode($r));
        check('2 TẮT + chưa nối: cổng không gọi mạng', $r['http'] === [], json_encode($r['http']));
    }
    $r = run_child('off-standalone', ['TGS_TEST_NO_API_BASE' => '1']);
    if (isset($r['error'])) {
        check('con chạy được (off-standalone)', false, $r['error']);
    } else {
        check('2b TẮT + filter đường bán độc lập → mở vỏ React (200)', $r['gate'] === 'shell' && $r['shell'] && in_array($r['status'], [200, false], true), json_encode($r));
    }
    // 3. Đã nối, kế toán sập — cả BẬT lẫn TẮT. Đệm kết nối 60 giây của cầu nối để trống (như lúc đệm hết hạn); bản đồ blog → tenant của
    // cầu nối (lần kiểm kết nối gần nhất) có blog này → vé SSO lấy tenant ở đó, không hỏi kế toán.
    $MAPOPT = 'tgs_acc_tenant_map';
    $origMap = get_site_option($MAPOPT, null);
    $map = is_array($origMap) ? $origMap : [];
    $map[$BLOG] = 'TGS-THU';
    update_site_option($MAPOPT, $map);
    delete_site_transient('tgs_okt_conn_' . $BLOG);
    // 3e. [2026-12-30] G9b — lần đầu đã nối thật (bắt tay + kéo danh mục xong, cầu nối trả lời filter) → mở vỏ + ghi dấu (tiến trình thật)
    delete_blog_option($BLOG, $LNK);
    $r = run_child('on-down-linked');
    if (isset($r['error'])) {
        check('con chạy được (on-down-linked)', false, $r['error']);
    } elseif (!$uses || !$r['bridge']) {
        skip('nhánh 3e lần đầu nối thật', 'không có TGS_POS_API_BASE …/m hoặc mã cầu nối');
    } else {
        $v = $linked($BLOG);
        check('3e lần đầu nối thật (bắt tay + kéo danh mục xong) → mở vỏ, ghi dấu đã từng nối (chưa có trước đó)', $r['gate'] === 'shell' && $r['shell'] && (int) $r['linked_before'] === 0 && (int) $v > time() - 600, json_encode($r) . ' ' . var_export($v, true));
    }
    // 3d. [2026-12-30] G9b — có địa chỉ + khoá nhưng CHƯA có dấu và chưa bắt tay được (kế toán sập ngay từ đầu) = chưa từng nối
    foreach (['on-down' => 'not_connected', 'off-down' => 'standalone_not_ready'] as $case => $want) {
        delete_blog_option($BLOG, $LNK);
        delete_site_transient('tgs_okt_conn_' . $BLOG);
        $r = run_child($case);
        if (isset($r['error'])) {
            check("con chạy được (3d $case)", false, $r['error']);
        } elseif (!$uses || !$r['bridge']) {
            skip("nhánh 3d $case", 'không có TGS_POS_API_BASE …/m hoặc mã cầu nối');
        } else {
            $other = array_values(array_filter($r['http'], function ($u) { return !preg_match('#/api/v1/tenant$#', (string) $u); }));
            check("3d $case: chưa có dấu + chưa bắt tay được → $want, không vỏ React", $r['gate'] === $want && !$r['shell'] && $r['status'] === 503, json_encode($r));
            check("3d $case: không ghi dấu", $linked($BLOG) === null, var_export($linked($BLOG), true));
            check("3d $case: nhiều nhất một lượt hỏi tenant (bắt tay), không lượt nào khác", count($r['http']) <= 1 && $other === [], json_encode($r['http']));
        }
    }
    // 3. Đã nối (có dấu — chốt 23/12: "đã nối" = dấu đã từng nối), kế toán sập — cả BẬT lẫn TẮT.
    update_blog_option($BLOG, $LNK, '23122026');
    foreach (['on-down', 'off-down'] as $case) {
        delete_site_transient('tgs_okt_conn_' . $BLOG);
        $r = run_child($case);
        if (isset($r['error'])) {
            check("con chạy được ($case)", false, $r['error']);
        } elseif (!$uses) {
            skip("nhánh 3 $case", 'không có TGS_POS_API_BASE …/m');
        } elseif (!$r['bridge']) {
            skip("nhánh 3 $case", 'không tìm thấy mã cầu nối open-ketoan-bridge (TGS_BRIDGE_DIR)');
        } else {
            check("3 $case: kế toán thật sự không phản hồi (mở kết nối tới địa chỉ cầu nối bị từ chối)", is_string($r['health']) && strpos($r['health'], 'down:') === 0, (string) $r['health']);
            check("3 $case: đã nối + kế toán sập → mở vỏ React (bán dự phòng), 200, không trang chưa nối", $r['gate'] === 'shell' && $r['shell'] && !$r['not_connected'] && !$r['standalone_page'] && in_array($r['status'], [200, false], true), json_encode($r));
            check("3 $case: cổng mở màn bán không gọi kế toán", $r['http'] === [], json_encode($r['http']));
            check("3 $case: dấu giữ nguyên (không ghi đè)", $linked($BLOG) === '23122026', var_export($linked($BLOG), true));
        }
    }
    // 3c. Blog chưa từng kiểm được tenant (không có trong bản đồ, đệm trống): vé SSO hỏi kế toán /api/v1/tenant MỘT lượt (thiết kế 26/11,
    // tối đa 3 giây) — cổng vẫn mở vỏ React, ngoài lượt đó không gọi gì.
    unset($map[$BLOG]);
    update_site_option($MAPOPT, $map);
    delete_site_transient('tgs_okt_conn_' . $BLOG);
    $r = run_child('on-down');
    if (isset($r['error'])) {
        check('con chạy được (on-down, chưa biết tenant)', false, $r['error']);
    } elseif (!$uses || !$r['bridge']) {
        skip('nhánh 3c chưa biết tenant', 'không có TGS_POS_API_BASE …/m hoặc mã cầu nối');
    } else {
        $other = array_values(array_filter($r['http'], function ($u) { return !preg_match('#/api/v1/tenant$#', (string) $u); }));
        check('3c chưa biết tenant: vẫn mở vỏ React (bán dự phòng)', $r['gate'] === 'shell' && $r['shell'], json_encode($r));
        check('3c chưa biết tenant: chỉ vé SSO hỏi tenant, nhiều nhất một lượt, không lượt nào khác', count($r['http']) <= 1 && $other === [], json_encode($r['http']));
    }
    if ($origMap === null) delete_site_option($MAPOPT); else update_site_option($MAPOPT, $origMap);
    delete_site_transient('tgs_okt_conn_' . $BLOG);
    // 4. Đã từng nối (có dấu) nhưng cầu nối tắt / mất cấu hình
    update_blog_option($BLOG, $LNK, '12345');
    foreach (['on' => 'cầu nối tắt (không có lớp cầu nối)', 'on-lost' => 'mất cấu hình cầu nối (ready() sai)', 'off-lost' => 'mất cấu hình, công tắc TẮT'] as $case => $label) {
        $r = run_child($case);
        if (isset($r['error'])) {
            check("con chạy được (dấu, $case)", false, $r['error']);
            continue;
        }
        if ($case === 'on' && $r['bridge']) { skip("4 $label", 'WP có sẵn lớp cầu nối'); continue; }
        if ($case !== 'on' && !$r['bridge']) { skip("4 $label", 'không tìm thấy mã cầu nối (TGS_BRIDGE_DIR)'); continue; }
        check("4 có dấu + $label → mở vỏ React (bán dự phòng), không trang chưa nối", $r['ready'] === false && $r['gate'] === 'shell' && $r['shell'] && !$r['not_connected'] && !$r['standalone_page'] && in_array($r['status'], [200, false], true), json_encode($r));
        check("4 có dấu + $label: cổng không gọi kế toán", $r['http'] === [], json_encode($r['http']));
    }
    $r = run_child('on-down');
    if (!isset($r['error']) && $r['bridge']) {
        check('4 đã nối lại khi có dấu (tiến trình thật) → dấu giữ nguyên 12345', $linked($BLOG) === '12345', var_export($linked($BLOG), true));
    }
    // 5. Không dấu + BẬT (gốc có, cầu nối mất cấu hình) → trang chưa nối
    delete_blog_option($BLOG, $LNK);
    $r = run_child('on-lost');
    if (isset($r['error'])) {
        check('con chạy được (on-lost, không dấu)', false, $r['error']);
    } else {
        check('5 không dấu + BẬT + cầu nối mất cấu hình → trang chưa nối, 503', $r['gate'] === 'not_connected' && $r['not_connected'] && !$r['shell'] && $r['status'] === 503, json_encode($r));
        check('5 không dấu: trang chưa nối không ghi dấu', $linked($BLOG) === null);
    }

    // 6. Vòng đời: tắt / bật plugin toàn mạng không tạo dấu (chỉ trên WP tạm)
    if (getenv('POS_SECURITY_DISPOSABLE') === '1' && is_multisite()) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        delete_blog_option($BLOG, $LNK);
        delete_blog_option($OTHER, $LNK);
        $plugin = 'tgs_pos/bizgpt-pos.php';
        $was = is_plugin_active_for_network($plugin);
        if ($was) deactivate_plugins($plugin, true, true);
        $act = activate_plugin($plugin, '', true, true);
        $ok = !is_wp_error($act) && is_plugin_active_for_network($plugin);
        $none = true;
        foreach (TGS_POS_Site::sites(['number' => 1000]) as $site) {
            if ($linked((int) $site->blog_id) !== null) $none = false;
        }
        check('6 tắt rồi kích hoạt plugin toàn mạng: không shop nào có dấu đã nối', $ok && $none, is_wp_error($act) ? $act->get_error_message() : '');
    } else {
        skip('6 vòng đời kích hoạt không tạo dấu', 'chỉ chạy khi POS_SECURITY_DISPOSABLE=1 (WP tạm, multisite)');
    }

    /* ---------- Quyền đổi tuỳ chọn (admin-post) ---------- */
    $mk = function ($login, $blog, $role) use (&$made) {
        $id = wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(20), 'user_email' => $login . '@example.invalid', 'role' => '']);
        if (is_wp_error($id)) throw new RuntimeException($id->get_error_message());
        $made[] = $id;
        if ($blog) add_user_to_blog($blog, $id, $role);
        return $id;
    };
    $sfx = substr(md5((string) microtime(true)), 0, 6);
    $admin2 = $mk("cttest_admin2_$sfx", $BLOG, 'administrator');
    $editor2 = $mk("cttest_editor2_$sfx", $BLOG, 'editor');
    $admin3 = $mk("cttest_admin3_$sfx", $OTHER, 'administrator');
    $super = (int) get_user_by('login', get_super_admins()[0])->ID;

    add_filter('wp_die_handler', $dh = function () { return function ($msg) { throw new TgsTestDie(is_string($msg) ? $msg : 'die'); }; }, 99);
    add_filter('wp_redirect', $rh = function ($loc) { throw new TgsTestRedirect($loc); }, 1);

    $save = function ($user, $ctx, $target, $require, $nonce = 'ok', $back = 'site') {
        switch_to_blog($ctx);
        wp_set_current_user($user);
        $action = TGS_POS_React_Shell::REQUIRE_ACCOUNTING_ACTION . '_' . $target;
        $_POST = ['action' => TGS_POS_React_Shell::REQUIRE_ACCOUNTING_ACTION, 'blog_id' => (string) $target, 'back' => $back];
        if ($require) $_POST['require'] = '1';
        $_POST['_wpnonce'] = $nonce === 'ok' ? wp_create_nonce($action) : ($nonce === 'other' ? wp_create_nonce(TGS_POS_React_Shell::REQUIRE_ACCOUNTING_ACTION . '_9999') : 'sai');
        $_REQUEST = $_POST;
        $out = ['kind' => 'none', 'msg' => ''];
        try {
            TGS_POS_React_Shell::handle_require_accounting_save();
        } catch (TgsTestDie $e) {
            $out = ['kind' => 'die', 'msg' => $e->getMessage()];
        } catch (TgsTestRedirect $e) {
            $out = ['kind' => 'redirect', 'msg' => $e->getMessage()];
        }
        restore_current_blog();
        wp_set_current_user(0);
        $_POST = $_REQUEST = [];
        return $out;
    };
    $val = function ($b) use ($OPT) { return get_blog_option($b, $OPT, null); };

    delete_blog_option($BLOG, $OPT);
    delete_blog_option($OTHER, $OPT);
    check('hook admin-post có, không có bản nopriv', has_action('admin_post_' . TGS_POS_React_Shell::REQUIRE_ACCOUNTING_ACTION) !== false && has_action('admin_post_nopriv_' . TGS_POS_React_Shell::REQUIRE_ACCOUNTING_ACTION) === false);

    $o = $save(0, $BLOG, $BLOG, false);
    check('ẩn danh → bị từ chối, không đổi', $o['kind'] === 'die' && $val($BLOG) === null, json_encode($o));
    $o = $save($editor2, $BLOG, $BLOG, false);
    check('biên tập viên shop (không manage_options) → bị từ chối, không đổi', $o['kind'] === 'die' && $val($BLOG) === null, json_encode($o));
    $o = $save($admin2, $BLOG, $BLOG, false, 'sai');
    check('quản trị shop, nonce sai → bị từ chối, không đổi', $o['kind'] === 'die' && $val($BLOG) === null, json_encode($o));
    $o = $save($admin2, $BLOG, $BLOG, false, 'other');
    check('quản trị shop, nonce của shop khác → bị từ chối, không đổi', $o['kind'] === 'die' && $val($BLOG) === null, json_encode($o));
    $o = $save($admin2, $BLOG, $BLOG, false);
    check('quản trị shop tắt công tắc của shop mình → lưu "0", về trang shop', $o['kind'] === 'redirect' && $val($BLOG) === '0' && strpos($o['msg'], 'page=' . TGS_POS_React_Shell::REQUIRE_ACCOUNTING_PAGE) !== false, json_encode($o));
    $o = $save($admin2, $BLOG, $BLOG, true);
    check('quản trị shop bật lại → lưu "1"', $o['kind'] === 'redirect' && $val($BLOG) === '1', json_encode($o));
    $o = $save($admin2, $BLOG, $OTHER, false);
    check('quản trị shop A đổi shop B → bị từ chối, shop B không đổi', $o['kind'] === 'die' && $val($OTHER) === null, json_encode($o));
    $o = $save($admin3, $BLOG, $BLOG, false);
    check('quản trị shop B (không vai trò ở A) đổi shop A → bị từ chối', $o['kind'] === 'die' && $val($BLOG) === '1', json_encode($o));
    $o = $save($admin2, $BLOG, $BLOG, false, 'ok', 'network');
    check('quản trị shop gửi back=network → vẫn về trang shop (không vào trang mạng)', $o['kind'] === 'redirect' && strpos($o['msg'], '/network/') === false && $val($BLOG) === '0', json_encode($o));
    $o = $save($super, get_main_site_id(), $OTHER, false, 'ok', 'network');
    check('quản trị mạng tắt công tắc shop B từ trang mạng → lưu "0", về trang mạng', $o['kind'] === 'redirect' && $val($OTHER) === '0' && strpos($o['msg'], 'settings.php?page=tgs-pos-engine') !== false, json_encode($o));
    $o = $save($super, get_main_site_id(), 999999, false);
    check('shop không tồn tại → bị từ chối', $o['kind'] === 'die' && get_blog_option(999999, $OPT, null) === null, json_encode($o));

    // Xoá dấu đã nối: chỉ quản trị mạng, nonce theo shop
    $clear = function ($user, $ctx, $target, $nonce = 'ok') {
        switch_to_blog($ctx);
        wp_set_current_user($user);
        $action = TGS_POS_React_Shell::CLEAR_LINKED_ACTION . '_' . $target;
        $_POST = ['action' => TGS_POS_React_Shell::CLEAR_LINKED_ACTION, 'blog_id' => (string) $target];
        $_POST['_wpnonce'] = $nonce === 'ok' ? wp_create_nonce($action) : ($nonce === 'other' ? wp_create_nonce(TGS_POS_React_Shell::CLEAR_LINKED_ACTION . '_9999') : 'sai');
        $_REQUEST = $_POST;
        $out = ['kind' => 'none', 'msg' => ''];
        try {
            TGS_POS_React_Shell::handle_clear_linked();
        } catch (TgsTestDie $e) {
            $out = ['kind' => 'die', 'msg' => $e->getMessage()];
        } catch (TgsTestRedirect $e) {
            $out = ['kind' => 'redirect', 'msg' => $e->getMessage()];
        }
        restore_current_blog();
        wp_set_current_user(0);
        $_POST = $_REQUEST = [];
        return $out;
    };
    check('hook xoá dấu có, không có bản nopriv', has_action('admin_post_' . TGS_POS_React_Shell::CLEAR_LINKED_ACTION) !== false && has_action('admin_post_nopriv_' . TGS_POS_React_Shell::CLEAR_LINKED_ACTION) === false);
    update_blog_option($BLOG, $LNK, '12345');
    $o = $clear(0, $BLOG, $BLOG);
    check('xoá dấu: ẩn danh → bị từ chối, dấu còn', $o['kind'] === 'die' && $linked($BLOG) === '12345', json_encode($o));
    $o = $clear($admin2, $BLOG, $BLOG);
    check('xoá dấu: quản trị shop (không phải quản trị mạng) → bị từ chối, dấu còn', $o['kind'] === 'die' && $linked($BLOG) === '12345', json_encode($o));
    $o = $clear($super, get_main_site_id(), $BLOG, 'sai');
    check('xoá dấu: quản trị mạng, nonce sai → bị từ chối, dấu còn', $o['kind'] === 'die' && $linked($BLOG) === '12345', json_encode($o));
    $o = $clear($super, get_main_site_id(), $BLOG, 'other');
    check('xoá dấu: quản trị mạng, nonce của shop khác → bị từ chối, dấu còn', $o['kind'] === 'die' && $linked($BLOG) === '12345', json_encode($o));
    $o = $clear($super, get_main_site_id(), 999999);
    check('xoá dấu: shop không tồn tại → bị từ chối', $o['kind'] === 'die', json_encode($o));
    $o = $clear($super, get_main_site_id(), $BLOG);
    check('xoá dấu: quản trị mạng + nonce đúng → xoá, về màn mạng', $o['kind'] === 'redirect' && $linked($BLOG) === null && strpos($o['msg'], 'settings.php?page=tgs-pos-engine') !== false, json_encode($o));
    update_blog_option($BLOG, $LNK, (string) time());

    // Trang của shop: chỉ quản trị shop / mạng mở được
    $page = function ($user, $ctx) {
        switch_to_blog($ctx);
        wp_set_current_user($user);
        ob_start();
        $kind = 'ok';
        try {
            TGS_POS_React_Shell::render_site_page();
        } catch (TgsTestDie $e) {
            $kind = 'die';
        }
        $html = (string) ob_get_clean();
        restore_current_blog();
        wp_set_current_user(0);
        return [$kind, $html];
    };
    [$k, $h] = $page($editor2, $BLOG);
    check('trang "Nối kế toán": biên tập viên → bị từ chối', $k === 'die');
    [$k, $h] = $page($admin2, $BLOG);
    check('trang "Nối kế toán": quản trị shop → có công tắc + nonce đúng shop', $k === 'ok' && strpos($h, 'Bắt buộc nối kế toán mới cho bán') !== false && strpos($h, 'name="blog_id" value="' . $BLOG . '"') !== false && strpos($h, '_wpnonce') !== false);

    // Màn mạng "POS React" (settings.php?page=tgs-pos-engine, menu manage_network_options): mỗi shop một công tắc
    switch_to_blog(get_main_site_id());
    wp_set_current_user($super);
    ob_start();
    TGS_POS_React_Shell::render_network();
    $h = (string) ob_get_clean();
    restore_current_blog();
    wp_set_current_user(0);
    $nsites = count(TGS_POS_Site::sites(['number' => 1000]));
    check("màn mạng: $nsites shop, mỗi shop một công tắc có nonce riêng", substr_count($h, 'name="require"') === $nsites && substr_count($h, '_wpnonce') >= $nsites && strpos($h, 'value="network"') !== false, (string) substr_count($h, 'name="require"'));
    check('màn mạng: shop B (đã tắt) hiện "bán độc lập chưa sẵn sàng"', strpos($h, 'bán độc lập chưa sẵn sàng') !== false);
    check('màn mạng: shop có dấu có nút "Xoá dấu đã nối" với nonce riêng', substr_count($h, 'Xoá dấu đã nối</button>') === count(array_filter(array_map(function ($x) use ($linked) { return $linked((int) $x->blog_id); }, TGS_POS_Site::sites(['number' => 1000])))) && strpos($h, 'value="' . TGS_POS_React_Shell::CLEAR_LINKED_ACTION . '"') !== false);

    // [2026-12-24 Võ Hoàng] G5 — cột "Nguồn ghi đơn" ở màn mạng: chỉ quản trị mạng, nonce theo shop, còn ca mở thì từ chối (đóng góp)
    $SRC = TGS_POS_React_Shell::SOURCE_MODE_ACTION;
    check('nguồn ghi đơn: hook admin-post có, không có bản nopriv', has_action('admin_post_' . $SRC) !== false && has_action('admin_post_nopriv_' . $SRC) === false);
    check("màn mạng: $nsites shop, mỗi shop một ô chọn nguồn ghi đơn (mặc định Kế toán)", substr_count($h, 'name="mode"') === $nsites && strpos($h, 'value="' . $SRC . '"') !== false && strpos($h, 'Website (local)') !== false, (string) substr_count($h, 'name="mode"'));
    $mode = function ($b) { global $wpdb; $t = is_multisite() ? $wpdb->get_blog_prefix((int) $b) . 'options' : $wpdb->options; return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$t} WHERE option_name = %s", TGS_POS_Source_Mode::OPTION)); };
    $src = function ($user, $target, $m, $nonce = 'ok') use ($SRC) {
        switch_to_blog(get_main_site_id());
        wp_set_current_user($user);
        $_POST = ['action' => $SRC, 'blog_id' => (string) $target, 'mode' => $m];
        $_POST['_wpnonce'] = $nonce === 'ok' ? wp_create_nonce($SRC . '_' . $target) : ($nonce === 'other' ? wp_create_nonce($SRC . '_9999') : 'sai');
        $_REQUEST = $_POST;
        $out = ['kind' => 'none', 'msg' => ''];
        try {
            TGS_POS_React_Shell::handle_source_mode_save();
        } catch (TgsTestDie $e) {
            $out = ['kind' => 'die', 'msg' => $e->getMessage()];
        } catch (TgsTestRedirect $e) {
            $out = ['kind' => 'redirect', 'msg' => $e->getMessage()];
        }
        restore_current_blog();
        wp_set_current_user(0);
        $_POST = $_REQUEST = [];
        return $out;
    };
    delete_blog_option($BLOG, TGS_POS_Source_Mode::OPTION);
    $o = $src(0, $BLOG, 'local');
    check('nguồn ghi đơn: ẩn danh → bị từ chối, không đổi', $o['kind'] === 'die' && $mode($BLOG) === null, json_encode($o));
    $o = $src($admin2, $BLOG, 'local');
    check('nguồn ghi đơn: quản trị shop (không phải quản trị mạng) → bị từ chối, không đổi', $o['kind'] === 'die' && $mode($BLOG) === null, json_encode($o));
    $o = $src($super, $BLOG, 'local', 'sai');
    check('nguồn ghi đơn: quản trị mạng, nonce sai → bị từ chối', $o['kind'] === 'die' && $mode($BLOG) === null, json_encode($o));
    $o = $src($super, $BLOG, 'local', 'other');
    check('nguồn ghi đơn: nonce của shop khác → bị từ chối', $o['kind'] === 'die' && $mode($BLOG) === null, json_encode($o));
    $o = $src($super, 999999, 'local');
    check('nguồn ghi đơn: shop không tồn tại → bị từ chối', $o['kind'] === 'die', json_encode($o));
    add_filter('tgs_pos_source_mode_shift_open', $open = function () { return true; });
    $o = $src($super, $BLOG, 'local');
    remove_filter('tgs_pos_source_mode_shift_open', $open);
    check('nguồn ghi đơn: còn ca mở → không đổi, về màn mạng kèm lỗi ca mở', $o['kind'] === 'redirect' && $mode($BLOG) === null && strpos($o['msg'], 'tgs_source_error=tgs_pos_source_mode_shift_open') !== false, json_encode($o));
    $o = $src($super, $BLOG, 'xyz');
    check('nguồn ghi đơn: giá trị lạ → không đổi, báo lỗi', $o['kind'] === 'redirect' && $mode($BLOG) === null && strpos($o['msg'], 'tgs_source_error=tgs_pos_source_mode_invalid') !== false, json_encode($o));
    $before = count(TGS_POS_Source_Mode::log());
    $o = $src($super, $BLOG, 'local');
    check('nguồn ghi đơn: quản trị mạng + nonce đúng + không ca mở → local, ghi nhật ký, về màn mạng', $o['kind'] === 'redirect' && $mode($BLOG) === 'local' && strpos($o['msg'], 'tgs_saved=1') !== false && count(TGS_POS_Source_Mode::log()) >= min($before + 1, TGS_POS_Source_Mode::LOG_KEEP) && TGS_POS_Source_Mode::log()[0]['to'] === 'local', json_encode($o));
    check('nguồn ghi đơn: shop khác không bị đổi theo', TGS_POS_Source_Mode::get($OTHER) === ($origSource[$OTHER] === 'local' ? 'local' : 'ketoan'));
    $o = $src($super, $BLOG, 'ketoan');
    check('nguồn ghi đơn: đổi về ketoan', $o['kind'] === 'redirect' && $mode($BLOG) === 'ketoan', json_encode($o));
    $_GET['tgs_source_error'] = 'tgs_pos_source_mode_shift_open';
    switch_to_blog(get_main_site_id());
    wp_set_current_user($super);
    ob_start();
    TGS_POS_React_Shell::render_network();
    $h = (string) ob_get_clean();
    restore_current_blog();
    wp_set_current_user(0);
    unset($_GET['tgs_source_error']);
    check('màn mạng: báo lỗi ca mở bằng câu cho người đọc', strpos($h, 'cửa hàng đang có ca mở') !== false);
    check('màn mạng: không còn chữ nội bộ "giai đoạn G3+G5"', strpos($h, 'G3+G5') === false);

    // [2026-12-24 Võ Hoàng] G5 — quyền giảm tay / quà tay theo vai trò (chốt 24/12 ý 3) ở cùng màn mạng: chỉ quản trị mạng, nonce, nhật ký (đóng góp)
    $MAN = 'TGS_POS_Local_Manual';
    $origRoles = get_site_option($MAN::OPTION, null);
    $origRolesLog = get_site_option($MAN::LOG, null);
    delete_site_option($MAN::OPTION);
    check('quyền giảm tay: hook admin-post có, không có bản nopriv', has_action('admin_post_' . $MAN::ACTION) !== false && has_action('admin_post_nopriv_' . $MAN::ACTION) === false);
    check('màn mạng: mục chọn vai trò giảm tay / quà tay có form + nonce riêng, mặc định không chọn vai trò nào',
        strpos($h, 'id="tgs-pos-manual-roles"') !== false && strpos($h, 'value="' . $MAN::ACTION . '"') !== false && strpos($h, 'name="roles[]"') !== false && !preg_match('/name="roles\\[\\]" value="[^"]+"\s+checked=/', $h));
    $man = function ($user, array $roles, $nonce = 'ok') use ($MAN) {
        switch_to_blog(get_main_site_id());
        wp_set_current_user($user);
        $_POST = ['action' => $MAN::ACTION, 'roles' => $roles, '_wpnonce' => $nonce === 'ok' ? wp_create_nonce($MAN::ACTION) : 'sai'];
        $_REQUEST = $_POST;
        $out = ['kind' => 'none', 'msg' => ''];
        try {
            $MAN::handle_save();
        } catch (TgsTestDie $e) {
            $out = ['kind' => 'die', 'msg' => $e->getMessage()];
        } catch (TgsTestRedirect $e) {
            $out = ['kind' => 'redirect', 'msg' => $e->getMessage()];
        }
        restore_current_blog();
        wp_set_current_user(0);
        $_POST = $_REQUEST = [];
        return $out;
    };
    $o = $man(0, ['editor']);
    check('quyền giảm tay: ẩn danh → bị từ chối, không đổi', $o['kind'] === 'die' && $MAN::roles() === [], json_encode($o));
    $o = $man($admin2, ['editor']);
    check('quyền giảm tay: quản trị shop (không phải quản trị mạng) → bị từ chối, không đổi', $o['kind'] === 'die' && $MAN::roles() === [], json_encode($o));
    $o = $man($super, ['editor'], 'sai');
    check('quyền giảm tay: quản trị mạng, nonce sai → bị từ chối', $o['kind'] === 'die' && $MAN::roles() === [], json_encode($o));
    $o = $man($super, ['editor', 'vai-tro-khong-co']);
    check('quyền giảm tay: vai trò lạ → không đổi, về màn mạng kèm lỗi', $o['kind'] === 'redirect' && $MAN::roles() === [] && strpos($o['msg'], 'tgs_manual_error=tgs_pos_manual_roles_invalid') !== false, json_encode($o));
    $o = $man($super, ['editor']);
    check('quyền giảm tay: quản trị mạng + nonce đúng → lưu, nhật ký, về đúng mục màn mạng', $o['kind'] === 'redirect' && $MAN::roles() === ['editor'] && strpos($o['msg'], 'tgs_saved=1') !== false
        && strpos($o['msg'], '#tgs-pos-manual-roles') !== false && ($MAN::log()[0]['to'] ?? null) === ['editor'], json_encode($o));
    $_GET['tgs_manual_error'] = 'tgs_pos_manual_roles_invalid';
    switch_to_blog(get_main_site_id());
    wp_set_current_user($super);
    ob_start();
    TGS_POS_React_Shell::render_network();
    $h = (string) ob_get_clean();
    wp_set_current_user($admin2);
    ob_start();
    $MAN::render_network_section();
    $h2 = (string) ob_get_clean();
    restore_current_blog();
    wp_set_current_user(0);
    unset($_GET['tgs_manual_error']);
    check('màn mạng: vai trò đã chọn hiện tick + nhật ký lần đổi; lỗi lưu là câu cho người đọc', (bool) preg_match('/value="editor"\s+checked=/', $h) && strpos($h, 'Lần đổi gần nhất') !== false && strpos($h, 'vai trò không còn trên mạng') !== false);
    check('mục chọn vai trò không hiện cho quản trị shop', $h2 === '');
    if ($origRoles === null) delete_site_option($MAN::OPTION); else update_site_option($MAN::OPTION, $origRoles);
    if ($origRolesLog === null) delete_site_option($MAN::LOG); else update_site_option($MAN::LOG, $origRolesLog);

    // [2026-12-25 Võ Hoàng] G8 — người duyệt trả / đổi ở shop local theo vai trò (chốt 25/12 ý 3): chỉ quản trị mạng, nonce, nhật ký (đóng góp)
    $APR = 'TGS_POS_Local_Return_Approvers';
    $origApr = get_site_option($APR::OPTION, null);
    $origAprLog = get_site_option($APR::LOG, null);
    delete_site_option($APR::OPTION);
    switch_to_blog(get_main_site_id());
    wp_set_current_user($super);
    ob_start();
    TGS_POS_React_Shell::render_network();
    $h = (string) ob_get_clean();
    restore_current_blog();
    wp_set_current_user(0);
    check('duyệt trả: hook admin-post có, không có bản nopriv', has_action('admin_post_' . $APR::ACTION) !== false && has_action('admin_post_nopriv_' . $APR::ACTION) === false);
    check('màn mạng: mục người duyệt trả / đổi có form + nonce riêng, mặc định không chọn vai trò nào',
        strpos($h, 'id="tgs-pos-return-approvers"') !== false && strpos($h, 'value="' . $APR::ACTION . '"') !== false
        && !preg_match('/id="tgs-pos-return-approvers".*name="roles\\[\\]" value="[^"]+"\s+checked=/s', $h));
    check('duyệt trả: mặc định không ai được duyệt (kể cả quản trị mạng, quản trị shop)', !$APR::allowed($super, $BLOG) && !$APR::allowed($admin2, $BLOG) && !$APR::allowed($editor2, $BLOG));
    $apr = function ($user, array $roles, $nonce = 'ok') use ($APR) {
        switch_to_blog(get_main_site_id());
        wp_set_current_user($user);
        $_POST = ['action' => $APR::ACTION, 'roles' => $roles, '_wpnonce' => $nonce === 'ok' ? wp_create_nonce($APR::ACTION) : 'sai'];
        $_REQUEST = $_POST;
        $out = ['kind' => 'none', 'msg' => ''];
        try {
            $APR::handle_save();
        } catch (TgsTestDie $e) {
            $out = ['kind' => 'die', 'msg' => $e->getMessage()];
        } catch (TgsTestRedirect $e) {
            $out = ['kind' => 'redirect', 'msg' => $e->getMessage()];
        }
        restore_current_blog();
        wp_set_current_user(0);
        $_POST = $_REQUEST = [];
        return $out;
    };
    $o = $apr(0, ['editor']);
    check('duyệt trả: ẩn danh → bị từ chối, không đổi', $o['kind'] === 'die' && $APR::roles() === [], json_encode($o));
    $o = $apr($admin2, ['editor']);
    check('duyệt trả: quản trị shop → bị từ chối, không đổi', $o['kind'] === 'die' && $APR::roles() === [], json_encode($o));
    $o = $apr($super, ['editor'], 'sai');
    check('duyệt trả: quản trị mạng, nonce sai → bị từ chối', $o['kind'] === 'die' && $APR::roles() === [], json_encode($o));
    $o = $apr($super, ['editor', 'vai-tro-khong-co']);
    check('duyệt trả: vai trò lạ → không đổi, về màn mạng kèm lỗi', $o['kind'] === 'redirect' && $APR::roles() === [] && strpos($o['msg'], 'tgs_return_approvers_error=tgs_pos_return_approvers_invalid') !== false, json_encode($o));
    $r = $APR::set_roles(['editor'], $admin2);
    check('duyệt trả: set_roles bởi quản trị shop → lỗi 403', is_wp_error($r) && $r->get_error_code() === 'tgs_pos_return_approvers_forbidden' && $APR::roles() === []);
    $o = $apr($super, ['editor']);
    check('duyệt trả: quản trị mạng + nonce đúng → lưu, nhật ký (cũ → mới, người), về đúng mục', $o['kind'] === 'redirect' && $APR::roles() === ['editor'] && strpos($o['msg'], 'tgs_saved=1') !== false
        && strpos($o['msg'], '#tgs-pos-return-approvers') !== false && ($APR::log()[0]['to'] ?? null) === ['editor'] && ($APR::log()[0]['from'] ?? null) === [] && (int) ($APR::log()[0]['user'] ?? 0) === $super, json_encode($o));
    $n = count($APR::log());
    $APR::set_roles(['editor'], $super);
    check('duyệt trả: lưu lại y nguyên → không thêm dòng nhật ký', count($APR::log()) === $n);
    check('duyệt trả: vai trò Ở ĐÚNG SHOP quyết định (biên tập shop 2 được ở shop 2, không được ở shop 3; quản trị không tự có)',
        $APR::allowed($editor2, $BLOG) && !$APR::allowed($editor2, $OTHER) && !$APR::allowed($admin2, $BLOG) && !$APR::allowed($super, $BLOG) && !$APR::allowed(0, $BLOG));
    $f = function ($ok, $uid) use ($editor2) { return $uid === $editor2 ? false : $ok; };
    add_filter('tgs_pos_local_return_approver', $f, 10, 2);
    check('duyệt trả: bộ lọc tgs_pos_local_return_approver chạy cuối', !$APR::allowed($editor2, $BLOG));
    remove_filter('tgs_pos_local_return_approver', $f, 10);
    $_GET['tgs_return_approvers_error'] = 'tgs_pos_return_approvers_invalid';
    switch_to_blog(get_main_site_id());
    wp_set_current_user($super);
    ob_start();
    TGS_POS_React_Shell::render_network();
    $h = (string) ob_get_clean();
    wp_set_current_user($admin2);
    ob_start();
    $APR::render_network_section();
    $h2 = (string) ob_get_clean();
    restore_current_blog();
    wp_set_current_user(0);
    unset($_GET['tgs_return_approvers_error']);
    $sec = (string) substr($h, (int) strpos($h, 'id="tgs-pos-return-approvers"'));
    check('màn mạng: vai trò duyệt trả đã chọn hiện tick + nhật ký; lỗi lưu là câu cho người đọc', (bool) preg_match('/value="editor"\s+checked=/', $sec) && strpos($sec, 'Lần đổi gần nhất') !== false
        && strpos($h, 'Không lưu được người duyệt trả / đổi') !== false);
    check('mục người duyệt trả không hiện cho quản trị shop', $h2 === '');
    if ($origApr === null) delete_site_option($APR::OPTION); else update_site_option($APR::OPTION, $origApr);
    if ($origAprLog === null) delete_site_option($APR::LOG); else update_site_option($APR::LOG, $origAprLog);

    remove_filter('wp_die_handler', $dh, 99);
    remove_filter('wp_redirect', $rh, 1);
} finally {
    foreach ($origSource as $b => $v) {
        if ($v === null) delete_blog_option($b, TGS_POS_Source_Mode::OPTION); else update_blog_option($b, TGS_POS_Source_Mode::OPTION, $v);
    }
    foreach ($orig as $b => $v) {
        if ($v === null) delete_blog_option($b, $OPT); else update_blog_option($b, $OPT, $v);
    }
    foreach ($origLinked as $b => $v) {
        if ($v === null) delete_blog_option($b, $LNK); else update_blog_option($b, $LNK, $v);
    }
    if ($made) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        if (is_multisite()) require_once ABSPATH . 'wp-admin/includes/ms.php';
        foreach ($made as $id) {
            is_multisite() ? wpmu_delete_user($id) : wp_delete_user($id);
        }
    }
}
echo "\n$pass PASS, $fail FAIL, $skip SKIP\n";
exit($fail ? 1 : 0);
