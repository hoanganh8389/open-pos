<?php
/**
 * Bản sao (ledger-mirror) gặp lỗi CSDL giữa chừng không được báo thành công (đơn CN01BT10000 mất khỏi sổ POS).
 *
 * 1. Giả deadlock: giữa lúc ghi, giao dịch bị MySQL huỷ (ROLLBACK) và câu đang chạy lỗi. Trước bản sửa: các câu sau tự
 *    commit, endpoint trả 200, bảng trạng thái trỏ phiếu không có. Nay: 500, không còn dấu vết nào; gửi lại thì ghi đủ.
 * 2. Tranh khoá thật: kết nối thứ hai giữ khoá bảng trạng thái, phiên này chờ quá hạn (1205) → tự chạy lại cả chứng từ
 *    khi khoá nhả, trả 200, đúng một bộ phiếu.
 * Chạy trên DB thật của site WP (blog 2), dọn sạch sau khi chạy. Chỉ chạy trên máy dev.
 *   php.exe -c <php.ini của site> wp-content/plugins/tgs_pos/tests/test-mirror-loi-giua-chung.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = 2;
$PG = '0192f000-0000-7000-a000-' . substr(md5((string) microtime(true)), 0, 12);
$PG2 = '0192f000-0000-7000-b000-' . substr(md5((string) microtime(true)), 0, 12);
$PHONE = '0987' . rand(100000, 999999);
$old_engine = get_blog_option($BLOG, 'tgs_pos_engine', null);
update_blog_option($BLOG, 'tgs_pos_engine', 'react');
rest_get_server();

function call($body) {
    $json = wp_json_encode($body, JSON_UNESCAPED_UNICODE);
    $ts = (string) time();
    $req = new WP_REST_Request('POST', '/tgs-pos/v1/ledger-mirror');
    $req->set_header('content-type', 'application/json');
    $req->set_header('x-tgs-timestamp', $ts);
    $req->set_header('x-tgs-signature', TGS_POS_Ledger_Mirror::sign($ts, $json));
    $req->set_body($json);
    $res = rest_do_request($req);
    return [$res->get_status(), $res->get_data()];
}
function doc($pg, $code) {
    global $BLOG, $PHONE;
    return ['blog_id' => $BLOG, 'entity' => 'order', 'id' => $pg, 'version' => 1, 'deleted' => false, 'rows' => [
        'ledger' => [
            ['role' => 'sale', 'local_ledger_type' => 10, 'local_ledger_code' => $code, 'local_ledger_total_amount' => 14000, 'item_ids_from' => 'export', 'user_id' => 1, 'meta' => ['created_via' => 'pos']],
            ['role' => 'export', 'local_ledger_type' => 2, 'local_ledger_code' => $code, 'parent_role' => 'sale'],
        ],
        'items' => [['ledger_role' => 'export', 'local_product_sku' => '160219002', 'quantity' => 1, 'price' => 14000]],
        'person' => ['local_ledger_person_phone' => $PHONE, 'local_ledger_person_name' => 'Khách bản sao (test lỗi)'],
    ]];
}
function count_of($pg) {
    global $wpdb;
    return [
        (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $pg)),
        (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}tgs_pos_mirror WHERE pg_id = %s", $pg)),
        (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}tgs_pos_mirror s LEFT JOIN {$wpdb->prefix}local_ledger l ON l.local_ledger_id = s.ledger_id WHERE s.pg_id = %s AND l.local_ledger_id IS NULL", $pg)),
    ];
}

$hook = null;
$other = null;
try {
    // ── 1. Giả deadlock giữa chừng ────────────────────────────────────────────────────────────────────
    $fired = false;
    $hook = function ($q) use (&$fired, $wpdb) {
        if (!$fired && preg_match('/^UPDATE `[^`]*local_ledger` SET `local_ledger_item_id`/', ltrim($q))) {
            $fired = true;
            mysqli_query($wpdb->dbh, 'ROLLBACK'); // MySQL huỷ cả giao dịch như khi chọn nạn nhân deadlock
            return 'SELECT * FROM `khong_co_bang_gia_loi`';
        }
        return $q;
    };
    add_filter('query', $hook, 1);
    [$s, $d] = call(doc($PG, '26002BT99998'));
    remove_filter('query', $hook, 1);
    switch_to_blog($BLOG);
    [$n_ledger, $n_state, $n_orphan] = count_of($PG);
    restore_current_blog();
    check('lỗi giữa chừng → không báo 200', $fired && $s >= 500, "status=$s " . wp_json_encode($d));
    check('không còn dòng trạng thái trỏ phiếu không có', $n_orphan === 0, "orphan=$n_orphan state=$n_state ledger=$n_ledger");
    check('không còn nửa chứng từ', $n_ledger === 0 && $n_state === 0, "ledger=$n_ledger state=$n_state");
    [$s, $d] = call(doc($PG, '26002BT99998'));
    switch_to_blog($BLOG);
    [$n_ledger, $n_state, $n_orphan] = count_of($PG);
    restore_current_blog();
    check('gửi lại → 200, đủ 2 phiếu + 2 dòng trạng thái', $s === 200 && empty($d['skipped']) && $n_ledger === 2 && $n_state === 2 && $n_orphan === 0,
        "status=$s ledger=$n_ledger state=$n_state " . wp_json_encode($d));

    // ── 2. Tranh khoá thật, tự chạy lại ──────────────────────────────────────────────────────────────
    switch_to_blog($BLOG);
    $state_t = $wpdb->prefix . 'tgs_pos_mirror';
    restore_current_blog();
    $other = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    $other->query('START TRANSACTION');
    $other->get_results($other->prepare("SELECT * FROM {$state_t} WHERE pg_id = %s FOR UPDATE", $PG2)); // khoá khe của pg_id chưa có
    $wpdb->query('SET SESSION innodb_lock_wait_timeout = 1');
    $starts = 0;
    $hook = function ($q) use (&$starts, &$other) {
        if (trim($q) === 'START TRANSACTION' && ++$starts === 2 && $other) {
            $other->query('COMMIT'); // lần chạy lại: bên kia đã nhả khoá
        }
        return $q;
    };
    add_filter('query', $hook, 1);
    [$s, $d] = call(doc($PG2, '26002BT99997'));
    remove_filter('query', $hook, 1);
    $other->query('ROLLBACK');
    switch_to_blog($BLOG);
    [$n_ledger, $n_state, $n_orphan] = count_of($PG2);
    restore_current_blog();
    check('chờ khoá quá hạn → tự chạy lại', $starts >= 2, "starts=$starts");
    check('chạy lại xong → 200, đúng một bộ phiếu', $s === 200 && $n_ledger === 2 && $n_state === 2 && $n_orphan === 0,
        "status=$s ledger=$n_ledger state=$n_state " . wp_json_encode($d));
} finally {
    if ($hook) remove_filter('query', $hook, 1);
    if ($other) { $other->query('ROLLBACK'); $other->close(); }
    if (!defined('TGS_POS_FENCE_BYPASS')) define('TGS_POS_FENCE_BYPASS', true);
    switch_to_blog($BLOG);
    $L = $wpdb->prefix . 'local_ledger';
    $ids_all = $wpdb->get_col($wpdb->prepare("SELECT local_ledger_id FROM $L WHERE local_ledger_source_id IN (%s, %s)", 'pg:' . $PG, 'pg:' . $PG2));
    if ($ids_all) {
        $in = implode(',', array_map('intval', $ids_all));
        $metas = $wpdb->get_col("SELECT local_ledger_meta_id FROM $L WHERE local_ledger_id IN ($in) AND local_ledger_meta_id > 0");
        $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_id IN ($in)");
        $wpdb->query("DELETE FROM $L WHERE local_ledger_id IN ($in)");
        if ($metas) $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id IN (" . implode(',', array_map('intval', $metas)) . ')');
    }
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_phone = %s", $PHONE));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}tgs_pos_mirror WHERE pg_id IN (%s, %s)", $PG, $PG2));
    restore_current_blog();
    if ($old_engine === null || $old_engine === false) delete_blog_option($BLOG, 'tgs_pos_engine'); else update_blog_option($BLOG, 'tgs_pos_engine', $old_engine);
}
echo "$pass PASS, $fail FAIL\n";
