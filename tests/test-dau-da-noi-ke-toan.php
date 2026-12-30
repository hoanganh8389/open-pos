<?php
/**
 * [2026-12-30] G9b (phiếu UAT 8.1 / 8.2) — dấu "đã từng nối kế toán" (tgs_pos_ketoan_linked_at) chỉ ghi khi site THẬT SỰ đã nối:
 * bắt tay kế toán được bằng khoá của site VÀ đã kéo xong danh mục cho đúng site đó (cầu nối trả lời qua filter tgs_pos_ketoan_site_linked).
 *
 * Lỗi UAT: cầu nối dùng khoá chung của mạng cho mọi site → shop mới (chưa có mã chi nhánh, chưa kéo danh mục) "có địa chỉ + khoá" →
 * vừa mở /pos/ đã bị ghi dấu, chặn 8.1 không bao giờ bật.
 *
 * Chạy đủ 3 chế độ nguồn của shop (tgs_pos_source_mode chưa đặt = mặc định ketoan, `ketoan`, `local`), mỗi chế độ:
 *   A  có địa chỉ + khoá chung, chưa mã chi nhánh, chưa kéo danh mục, chưa bắt tay   → chưa nối, KHÔNG ghi dấu (bắt buộc bật / tắt)
 *   B  có mã chi nhánh + đã kéo danh mục, bắt tay hỏng (kế toán không trả lời)        → chưa nối, không ghi dấu
 *   C  bắt tay được, nhưng lượt kéo danh mục chưa thấy chi nhánh của site            → chưa nối, không ghi dấu
 *   D  bắt tay được + đã kéo danh mục cho site                                          → mở màn bán, ghi dấu
 *   E  shop ĐÃ CÓ DẤU (shop thật): cầu nối mất cấu hình / bắt tay hỏng / bật lại       → mở màn bán, dấu giữ nguyên (không xoá, không ghi đè)
 *   F  không có cầu nối trả lời filter (cầu nối tắt / bản cũ)                          → chưa nối, không ghi dấu
 *   G  đường lùi: add_filter('tgs_pos_ketoan_site_linked', '__return_true')            → như cũ (có địa chỉ + khoá là ghi dấu)
 *
 * Bắt tay giả bằng đệm kết nối 60 giây của cầu nối (site transient tgs_okt_conn_<blog>) — không gọi mạng; mọi HTTP bị chặn và đếm.
 * Cần: WP multisite TẠM, cầu nối open-ketoan-bridge đã nạp, TGS_POS_API_BASE …/m (wp-config đọc TGS_TEST_API_BASE). Thiếu → SKIP.
 *   TGS_TEST_API_BASE=http://accounting.invalid/api/v1/m php wp-content/plugins/tgs_pos/tests/test-dau-da-noi-ke-toan.php
 * Mọi tuỳ chọn đổi trong lúc chạy được trả lại.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
// Như g5-test-lib: G5_BRIDGE_OFF=1 bỏ cầu nối, G5_TSM_OFF=1 bỏ tsm khỏi danh sách plugin trước khi WP nạp (chạy 3 chế độ: bật / tắt cầu nối / tắt tsm).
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
if (!TGS_POS_React_Shell::uses_accounting()) { skip('toàn bài', 'không có TGS_POS_API_BASE …/m (đặt TGS_TEST_API_BASE)'); done(); }
$BRIDGE = class_exists('TGS_Acc_Catalog_Sync') && class_exists('TGS_Acc_Connection');
echo '· cầu nối: ' . ($BRIDGE ? 'có' : 'TẮT') . ' · tsm: ' . (function_exists('tgs_catalog_source') || class_exists('TGS_Shop_Management') ? 'có' : 'tắt/không rõ') . "\n";

$LNK = $Shell::OPT_LINKED_AT;
$REQ = $Shell::OPT_REQUIRE_ACCOUNTING;
$SRC = TGS_POS_Source_Mode::OPTION;
$BR = 'tgs_acc_branch_code';
$SEEN = defined('TGS_Acc_Catalog_Sync::BRANCHES_SEEN') ? TGS_Acc_Catalog_Sync::BRANCHES_SEEN : 'tgs_acc_catalog_branches_seen';
$TR = 'tgs_okt_conn_' . $BLOG;
$CODE = 'G9B-CN' . $BLOG;

// Đọc thẳng CSDL (không qua bộ đệm tuỳ chọn).
$linked = function () use ($LNK, $BLOG) {
    global $wpdb;
    $t = $wpdb->get_blog_prefix($BLOG) . 'options';
    $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$t} WHERE option_name = %s", $LNK));
    return $v === null ? null : (string) $v;
};
$orig = [];
foreach ([$LNK, $REQ, $SRC, $BR] as $o) { $orig[$o] = get_blog_option($BLOG, $o, null); }
$origSeen = get_site_option($SEEN, null);
register_shutdown_function(function () use ($orig, $origSeen, $SEEN, $BLOG, $TR) {
    foreach ($orig as $o => $v) { $v === null ? delete_blog_option($BLOG, $o) : update_blog_option($BLOG, $o, $v); }
    $origSeen === null ? delete_site_option($SEEN) : update_site_option($SEEN, $origSeen);
    delete_site_transient($TR);
});
$http = [];
add_filter('pre_http_request', function ($pre, $args, $url) use (&$http) { $http[] = $url; return new WP_Error('tgs_test_blocked', 'chặn'); }, 1, 3);

$cache = new ReflectionProperty($Shell, 'ready_cache');
$cache->setAccessible(true);
$connMemo = null;
if ($BRIDGE) {
    $connMemo = new ReflectionProperty('TGS_Acc_Connection', 'memo');
    $connMemo->setAccessible(true);
}
$branchMap = null; // TGS_Acc_Source::branch_of_blog đệm bản đồ phân cấp tĩnh — mã khai tay (option) thắng nên không ảnh hưởng

/** Dựng trạng thái: $ready = cầu nối có địa chỉ + khoá; $branch = mã chi nhánh của site; $pulled = lượt kéo đã thấy chi nhánh; $hand = bắt tay. */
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

foreach (['' => 'chưa đặt (mặc định ketoan)', 'ketoan' => 'ketoan', 'local' => 'local'] as $mode => $label) {
    $mode === '' ? delete_blog_option($BLOG, $SRC) : update_blog_option($BLOG, $SRC, $mode);
    $isLocal = $mode === 'local';
    $offWant = $isLocal ? 'shell' : 'standalone_not_ready';
    echo "--- nguồn: $label\n";

    // A — đúng ca UAT: có địa chỉ + khoá chung, shop mới
    foreach (['1' => 'not_connected', '0' => $offWant] as $req => $want) {
        update_blog_option($BLOG, $REQ, $req);
        delete_blog_option($BLOG, $LNK);
        $state(true, false, false, null);
        $http = [];
        $g = $Shell::sale_gate($BLOG);
        check("[$label] A shop mới, khoá chung, chưa mã chi nhánh / chưa kéo danh mục, bắt buộc=$req → $want", $g === $want, $g);
        check("[$label]   A → KHÔNG ghi dấu", $linked() === null, var_export($linked(), true));
        check("[$label]   A → cổng không gọi kế toán (chưa có mã chi nhánh thì không bắt tay)", $http === [], json_encode($http));
    }
    update_blog_option($BLOG, $REQ, '1');

    if (!$BRIDGE) {
        skip("[$label] B/C/D cần cầu nối", 'cầu nối tắt (G5_BRIDGE_OFF=1)');
    } else {
        // B — đã có mã chi nhánh + đã kéo danh mục nhưng bắt tay hỏng
        delete_blog_option($BLOG, $LNK);
        $state(true, true, true, false);
        $g = $Shell::sale_gate($BLOG);
        check("[$label] B bắt tay hỏng → not_connected, không ghi dấu", $g === 'not_connected' && $linked() === null, $g . ' ' . var_export($linked(), true));

        // C — bắt tay được nhưng lượt kéo danh mục chưa thấy chi nhánh của site
        delete_blog_option($BLOG, $LNK);
        $state(true, true, false, true);
        $g = $Shell::sale_gate($BLOG);
        check("[$label] C bắt tay được, chưa kéo danh mục cho site → not_connected, không ghi dấu", $g === 'not_connected' && $linked() === null, $g . ' ' . var_export($linked(), true));
        // C2 — đã kéo danh mục nhưng site chưa có mã chi nhánh
        $state(true, false, true, true);
        $g = $Shell::sale_gate($BLOG);
        check("[$label] C2 bắt tay được, kéo danh mục có, site chưa có mã chi nhánh → not_connected, không ghi dấu", $g === 'not_connected' && $linked() === null, $g);

        // D — đủ cả hai → mở màn bán, ghi dấu (8.2)
        delete_blog_option($BLOG, $LNK);
        $state(true, true, true, true);
        $g = $Shell::sale_gate($BLOG);
        $v = $linked();
        check("[$label] D bắt tay được + đã kéo danh mục cho site → shell, ghi dấu", $g === 'shell' && (int) $v > time() - 600 && (int) $v <= time(), $g . ' ' . var_export($v, true));
        // D2 — đủ điều kiện nhưng cầu nối chưa có địa chỉ + khoá (ready sai) → không ghi
        delete_blog_option($BLOG, $LNK);
        $state(false, true, true, true);
        $g = $Shell::sale_gate($BLOG);
        check("[$label] D2 cầu nối không có địa chỉ + khoá → not_connected, không ghi dấu", $g === 'not_connected' && $linked() === null, $g);
    }

    // E — shop đã có dấu: giữ nguyên hành vi, không xoá / ghi đè
    foreach ([[false, false, false, null, 'mất cấu hình cầu nối'], [true, false, false, false, 'bắt tay hỏng, chưa kéo danh mục'], [true, true, true, true, 'bật lại, đủ điều kiện']] as [$r, $b, $p, $h, $what]) {
        foreach (['1', '0'] as $req) {
            update_blog_option($BLOG, $REQ, $req);
            update_blog_option($BLOG, $LNK, '12345');
            $state($r, $b, $p, $h);
            $http = [];
            $g = $Shell::sale_gate($BLOG);
            check("[$label] E có dấu + $what, bắt buộc=$req → shell, dấu giữ 12345, không gọi kế toán", $g === 'shell' && $linked() === '12345' && $http === [], $g . ' ' . var_export($linked(), true) . ' ' . json_encode($http));
        }
    }
    update_blog_option($BLOG, $REQ, '1');

    // F — không ai trả lời filter (cầu nối tắt / cầu nối bản cũ)
    // remove_all_filters xoá ngay trong đối tượng WP_Hook → giữ một bản sao để trả lại
    $saved = isset($GLOBALS['wp_filter']['tgs_pos_ketoan_site_linked']) ? clone $GLOBALS['wp_filter']['tgs_pos_ketoan_site_linked'] : null;
    remove_all_filters('tgs_pos_ketoan_site_linked');
    delete_blog_option($BLOG, $LNK);
    $state(true, true, true, true);
    $g = $Shell::sale_gate($BLOG);
    check("[$label] F cầu nối không trả lời filter → not_connected, không ghi dấu", $g === 'not_connected' && $linked() === null, $g);

    // G — đường lùi về cách cũ
    add_filter('tgs_pos_ketoan_site_linked', '__return_true');
    delete_blog_option($BLOG, $LNK);
    $state(true, false, false, null);
    $g = $Shell::sale_gate($BLOG);
    check("[$label] G đường lùi __return_true → như cũ: có địa chỉ + khoá là shell + ghi dấu", $g === 'shell' && (int) $linked() > 0, $g);
    remove_all_filters('tgs_pos_ketoan_site_linked');
    if ($saved !== null) $GLOBALS['wp_filter']['tgs_pos_ketoan_site_linked'] = $saved;
}

// Cầu nối thật: lượt kéo danh mục (client giả) mới ghi "đã thấy chi nhánh"; chạy thử / lượt lỗi không ghi.
if (!$BRIDGE) { skip('lượt kéo thật ghi chi nhánh đã thấy', 'cầu nối tắt'); done(); }
delete_site_option($SEEN);
$mk = function ($fail) use ($CODE) {
    return new class($fail, $CODE) {
        private $fail; private $code;
        public function __construct($fail, $code) { $this->fail = $fail; $this->code = $code; }
        public function ready() { return true; }
        public function get($path, array $q = []) {
            if (substr($path, -5) === '/meta') {
                return ['data' => ['priceLists' => [], 'branches' => [], 'knownBranches' => [$this->code], 'groups' => [], 'tombstones' => [], 'serverTime' => '']];
            }
            if ($this->fail) return new WP_Error('UNREACHABLE', 'không tới được kế toán');
            return ['data' => ['items' => [], 'next' => '', 'more' => false]];
        }
    };
};
$S = 'TGS_Acc_Catalog_Sync';
$keepSync = [];
foreach ([$S::CURSOR, $S::CURSOR_VERSION_OPT, $S::LAST, $S::LOCK, $S::DIRTY] as $o) { $keepSync[$o] = get_site_option($o, null); }
global $wpdb;
$PLT = $wpdb->base_prefix . 'global_htsoft_price_list';
$ownList = 0;
if (!(int) $wpdb->get_var("SELECT COUNT(*) FROM {$PLT} WHERE COALESCE(is_deleted,0)=0 AND is_company_default = 1")) {
    // WP tạm chưa có bảng giá công ty → thêm một bảng giá thử (apply_branches cần), xoá khi xong
    $wpdb->insert($PLT, ['price_list_code' => 'G9BTEST', 'price_list_name' => 'G9B test', 'price_list_status' => 1, 'is_deleted' => 0, 'is_company_default' => 1]);
    $ownList = (int) $wpdb->insert_id;
}
register_shutdown_function(function () use ($wpdb, $PLT, &$ownList) { if ($ownList) $wpdb->delete($PLT, ['global_htsoft_price_list_id' => $ownList]); });
{
    (new $S())->sync(['api' => $mk(false), 'full' => true, 'dry' => true]);
    check('kéo thử (dry) không ghi chi nhánh đã thấy', !isset(((array) get_site_option($SEEN, []))[$CODE]));
    $r = (new $S())->sync(['api' => $mk(true), 'full' => true]);
    check('lượt kéo lỗi giữa chừng không ghi chi nhánh đã thấy', is_wp_error($r) && !isset(((array) get_site_option($SEEN, []))[$CODE]));
    $r = (new $S())->sync(['api' => $mk(false), 'full' => true]);
    check('lượt kéo thành công ghi chi nhánh kế toán báo', !is_wp_error($r) && isset(((array) get_site_option($SEEN, []))[$CODE]), is_wp_error($r) ? $r->get_error_message() : '');
    update_blog_option($BLOG, $BR, $CODE);
    check('pulled_for(site) đúng sau lượt kéo', $S::pulled_for($BLOG) === true);
}
foreach ($keepSync as $o => $v) { $v === null ? delete_site_option($o) : update_site_option($o, $v); }

done();
