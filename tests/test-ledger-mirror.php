<?php
/**
 * Kiểm D1 (ledger-mirror), D2 (hàng rào ghi), D5 (bridge không hứng) trên DB thật của site WP, blog 2.
 * Dữ liệu tạm (mã 26002BT99999, khách "Khách bản sao (test)"), dọn sạch sau khi chạy. Chỉ chạy trên máy dev.
 *
 * LocalWP: dùng php + php.ini của site (để có cổng MySQL), ví dụ
 *   php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-ledger-mirror.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = 2;
$PG = '0192f000-0000-7000-8000-' . substr(md5((string) microtime(true)), 0, 12);
$PHONE = '0988' . rand(100000, 999999);
$PG2 = '0192f000-0000-7000-9000-' . substr(md5((string) microtime(true)), 0, 12);
$GUEST_BEFORE = null;
$old_engine = get_blog_option($BLOG, 'tgs_pos_engine', null); // null = shop chưa đặt cờ (chạy theo mặc định)
function restore_engine($blog, $old) { if ($old === null || $old === false) delete_blog_option($blog, 'tgs_pos_engine'); else update_blog_option($blog, 'tgs_pos_engine', $old); }
update_blog_option($BLOG, 'tgs_pos_engine', 'react');
rest_get_server();

function call($body, $ts = null, $sig = null) {
    $json = wp_json_encode($body, JSON_UNESCAPED_UNICODE);
    $ts = $ts ?? (string) time();
    $req = new WP_REST_Request('POST', '/tgs-pos/v1/ledger-mirror');
    $req->set_header('content-type', 'application/json');
    $req->set_header('x-tgs-timestamp', $ts);
    $req->set_header('x-tgs-signature', $sig ?? TGS_POS_Ledger_Mirror::sign($ts, $json));
    $req->set_body($json);
    $res = rest_do_request($req);
    return [$res->get_status(), $res->get_data()];
}
function doc($version, $withReceipt = true, $items = 2) {
    global $BLOG, $PG, $PHONE;
    $ledger = [
        ['role' => 'sale', 'local_ledger_type' => 10, 'local_ledger_code' => '26002BT99999', 'local_ledger_total_amount' => 28000, 'item_ids_from' => 'export', 'user_id' => 1,
         'local_ledger_advance_meta' => ['pos_sale_source' => 'Gần shop', 'export_reason' => ['code' => 'XBA']], 'meta' => ['created_via' => 'pos', 'v' => $version]],
        ['role' => 'export', 'local_ledger_type' => 2, 'local_ledger_code' => '26002BT99999', 'parent_role' => 'sale'],
    ];
    if ($withReceipt) $ledger[] = ['role' => 'receipt', 'local_ledger_type' => 7, 'local_ledger_code' => '26002BT99999', 'parent_role' => 'sale', 'item_ids_from' => 'export', 'local_ledger_total_amount' => 28000];
    $rows = [];
    for ($i = 0; $i < $items; $i++) $rows[] = ['ledger_role' => 'export', 'local_product_sku' => '160219002', 'quantity' => 1, 'price' => 14000, 'local_ledger_item_product_name_cache' => "Kun 'XX', (dòng $i)"];
    return ['blog_id' => $BLOG, 'entity' => 'order', 'id' => $PG, 'version' => $version, 'deleted' => false,
        'rows' => ['ledger' => $ledger, 'items' => $rows, 'person' => ['local_ledger_person_phone' => $PHONE, 'local_ledger_person_name' => 'Khách bản sao (test)']]];
}

$bridge_before = class_exists('TGS_Acc_Events') ? has_filter('query', ['TGS_Acc_Events', 'on_query']) : 'none';
try {
    // Chữ ký
    [$s] = call(doc(1), null, 'sai');
    check('sai chữ ký → 401', $s === 401);
    $old = (string) (time() - 600);
    [$s] = call(doc(1), $old, TGS_POS_Ledger_Mirror::sign($old, wp_json_encode(doc(1), JSON_UNESCAPED_UNICODE)));
    check('chữ ký quá 5 phút → 401', $s === 401);

    // Ghi lần đầu
    [$s, $d] = call(doc(1));
    check('ghi bản sao → 200', $s === 200, wp_json_encode($d));
    $ids = $d['ledger_ids'] ?? [];
    switch_to_blog($BLOG);
    $L = $wpdb->prefix . 'local_ledger';
    $I = $wpdb->prefix . 'local_ledger_item';
    $sale = $wpdb->get_row("SELECT * FROM $L WHERE local_ledger_id = " . (int) $ids['sale']);
    $exp = $wpdb->get_row("SELECT * FROM $L WHERE local_ledger_id = " . (int) $ids['export']);
    $rec = $wpdb->get_row("SELECT * FROM $L WHERE local_ledger_id = " . (int) $ids['receipt']);
    $exp_items = $wpdb->get_col("SELECT local_ledger_item_id FROM $I WHERE local_ledger_id = " . (int) $ids['export']);
    check('khoá pg:<uuid>, nguồn POS', $sale->local_ledger_source_id === 'pg:' . $PG && (int) $sale->local_ledger_source === 1);
    check('phiếu con trỏ về phiếu bán', (int) $exp->local_ledger_parent_id === (int) $ids['sale'] && (int) $rec->local_ledger_parent_id === (int) $ids['sale']);
    check('2 dòng hàng ở phiếu xuất; phiếu bán + phiếu thu giữ cùng danh sách id dòng', count($exp_items) === 2
        && json_decode($sale->local_ledger_item_id, true) === array_map('intval', $exp_items) && json_decode($rec->local_ledger_item_id, true) === array_map('intval', $exp_items));
    check('chuỗi có nháy / dấu phẩy ghi đúng', $wpdb->get_var("SELECT local_ledger_item_product_name_cache FROM $I WHERE local_ledger_item_id = " . (int) $exp_items[0]) === "Kun 'XX', (dòng 0)");
    $meta = json_decode((string) $wpdb->get_var("SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id = " . (int) $sale->local_ledger_meta_id), true);
    check('meta phiếu bán', ($meta['created_via'] ?? '') === 'pos');
    $meta_row = $wpdb->get_row("SELECT user_id, is_deleted FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id = " . (int) $sale->local_ledger_meta_id);
    check('meta mang người lập + is_deleted 0 như POS cũ', (int) $meta_row->user_id === 1 && $meta_row->is_deleted !== null && (int) $meta_row->is_deleted === 0, wp_json_encode($meta_row));
    check('nguồn bán nằm ở advance_meta như POS cũ', (json_decode((string) $sale->local_ledger_advance_meta, true)['pos_sale_source'] ?? '') === 'Gần shop');
    check('khách theo SĐT, gắn vào phiếu', (int) $sale->local_ledger_person_id === (int) $d['person_id'] && $d['person_id'] > 0);
    restore_current_blog();

    // Gửi lại cùng version → bỏ qua
    [$s, $d2] = call(doc(1));
    check('gửi lại cùng version → bỏ qua, cùng id', $s === 200 && $d2['skipped'] === true && $d2['ledger_ids'] == $ids);

    // Version 2: còn 1 dòng, bỏ phiếu thu → ghi đè tại chỗ
    [$s, $d3] = call(doc(2, false, 1));
    switch_to_blog($BLOG);
    check('version mới: giữ nguyên id phiếu bán / xuất', $d3['ledger_ids']['sale'] === $ids['sale'] && $d3['ledger_ids']['export'] === $ids['export']);
    check('dòng hàng thay hẳn (còn 1)', (int) $wpdb->get_var("SELECT COUNT(*) FROM $I WHERE local_ledger_id = " . (int) $ids['export']) === 1);
    check('phiếu thu không còn trong bản mới → xoá mềm', (int) $wpdb->get_var("SELECT is_deleted FROM $L WHERE local_ledger_id = " . (int) $ids['receipt']) === 1);
    check('meta sửa tại chỗ', (json_decode((string) $wpdb->get_var("SELECT local_ledger_meta_value FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id = " . (int) $sale->local_ledger_meta_id), true)['v'] ?? 0) === 2);
    check('không tạo khách trùng', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_phone = %s", $PHONE)) === 1);
    restore_current_blog();

    [$s, $d4] = call(doc(1));
    check('bản cũ tới sau bản mới → bỏ qua', $d4['skipped'] === true && $d4['version'] === 2);

    [$s] = call(array_merge(doc(3), ['rows' => ['ledger' => [['role' => 'export', 'local_ledger_type' => 2, 'parent_role' => 'khongco']]]]));
    check('phiếu cha không có → 422', $s === 422);

    // D5: bridge vẫn gắn lại sau khi ghi
    $bridge_after = class_exists('TGS_Acc_Events') ? has_filter('query', ['TGS_Acc_Events', 'on_query']) : 'none';
    check('bộ bắt query của bridge gắn lại đúng ưu tiên', $bridge_before === $bridge_after, var_export([$bridge_before, $bridge_after], true));

    // D2: hàng rào ghi trên shop React (ngoài luồng bản sao)
    switch_to_blog($BLOG);
    $wpdb->suppress_errors(true);
    check('chặn thêm phiếu bán (10)', $wpdb->insert($L, ['local_ledger_type' => 10, 'local_ledger_code' => 'FENCE-TEST', 'created_at' => current_time('mysql')]) === false);
    $kho = $wpdb->insert($L, ['local_ledger_type' => 1, 'local_ledger_code' => 'FENCE-KHO', 'local_ledger_source_id' => 'fence-test', 'created_at' => current_time('mysql')]);
    $kho_id = (int) $wpdb->insert_id;
    check('cho thêm phiếu kho (1)', $kho === 1 && $kho_id > 0);
    check('chặn sửa phiếu bán bản sao', $wpdb->update($L, ['local_ledger_note' => 'sửa tay'], ['local_ledger_id' => $ids['sale']]) === false);
    check('chặn thêm dòng vào phiếu xuất có cha là phiếu bán', $wpdb->insert($I, ['local_ledger_id' => $ids['export'], 'quantity' => 1]) === false);
    check('chặn xoá dòng phiếu xuất của đơn', $wpdb->delete($I, ['local_ledger_id' => $ids['export']]) === false);
    check('cho thêm dòng vào phiếu kho', $wpdb->insert($I, ['local_ledger_id' => $kho_id, 'quantity' => 1]) === 1);
    check('chặn ghi khách', $wpdb->insert($wpdb->prefix . 'local_ledger_person', ['local_ledger_person_phone' => '0900000000']) === false);
    $seq = TGS_POS_Sale_Code::sale_seq_option($BLOG);
    $before = get_option($seq);
    update_option($seq, ((int) $before) + 100);
    check('chặn tăng số phiếu cũ', get_option($seq) == $before);
    $log = get_option('tgs_pos_write_fence');
    check('có log chặn', is_array($log) && ($log[0]['kind'] ?? '') === 'blocked');
    $wpdb->suppress_errors(false);
    restore_current_blog();

    // Khách lẻ: dùng chung dòng CUS-GUEST như POS cũ
    switch_to_blog($BLOG);
    $GUEST_BEFORE = (int) $wpdb->get_var("SELECT local_ledger_person_id FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_code = 'CUS-GUEST' AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_person_id LIMIT 1");
    restore_current_blog();
    $g = doc(1, false, 1);
    $g['id'] = $PG2;
    $g['rows']['person'] = ['guest' => true];
    $g['rows']['ledger'][0]['local_ledger_code'] = '26002BT99998';
    $g['rows']['ledger'][1]['local_ledger_code'] = '26002BT99998';
    [$s, $dg] = call($g);
    [$s2, $dg2] = call(array_merge($g, ['version' => 2]));
    check('khách lẻ → một dòng CUS-GUEST dùng chung', $s === 200 && $dg['person_id'] > 0 && $dg2['person_id'] === $dg['person_id'] && (!$GUEST_BEFORE || $dg['person_id'] === $GUEST_BEFORE), wp_json_encode([$dg, $GUEST_BEFORE]));

    // [2026-11-26 Võ Hoàng] Bỏ ca "shop chưa bật React → 409": từ 26/11 mọi shop chạy POS React (không còn cờ tgs_pos_engine).
    check('mọi shop là React (không còn cờ POS cũ)', TGS_POS_React_Shell::is_react($BLOG) === true);
} finally {
    // Hàng rào ghi chặn cả câu dọn: trước tắt React bằng cờ, nay cờ đã bỏ (26/11) → đi qua hàng rào bằng hằng của script dọn.
    if (!defined('TGS_POS_FENCE_BYPASS')) define('TGS_POS_FENCE_BYPASS', true);
    switch_to_blog($BLOG);
    $L = $wpdb->prefix . 'local_ledger';
    $ids_all = $wpdb->get_col($wpdb->prepare("SELECT local_ledger_id FROM $L WHERE local_ledger_source_id IN (%s, %s, 'fence-test')", 'pg:' . $PG, 'pg:' . $PG2));
    if ($ids_all) {
        $in = implode(',', array_map('intval', $ids_all));
        $metas = $wpdb->get_col("SELECT local_ledger_meta_id FROM $L WHERE local_ledger_id IN ($in) AND local_ledger_meta_id > 0");
        $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_id IN ($in)");
        $wpdb->query("DELETE FROM $L WHERE local_ledger_id IN ($in)");
        if ($metas) $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_meta WHERE local_ledger_meta_id IN (" . implode(',', array_map('intval', $metas)) . ')');
    }
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_phone = %s", $PHONE));
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}tgs_pos_mirror WHERE pg_id IN (%s, %s)", $PG, $PG2));
    // Dòng CUS-GUEST do bài kiểm tạo (blog chưa có sẵn) thì xoá.
    if ($GUEST_BEFORE === 0) $wpdb->query("DELETE FROM {$wpdb->prefix}local_ledger_person WHERE local_ledger_person_code = 'CUS-GUEST'");
    $left = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $L WHERE local_ledger_source_id IN (%s, 'fence-test')", 'pg:' . $PG));
    restore_current_blog();
    restore_engine($BLOG, $old_engine); // trả cờ cũ — trước đây quên, làm shop thử bị tắt React sau mỗi lần chạy
    echo "Dọn: còn $left phiếu tạm\n";
}
echo "$pass PASS, $fail FAIL\n";
