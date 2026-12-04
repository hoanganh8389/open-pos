<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm REST của các màn React kho (đóng góp):
 *   tgs-pos/v1/internal-transfers (+ /{id}, /{id}/approve|reject|restore|unapprove|notes, /log, /report)
 *   tgs-pos/v1/transfer-requests (+ /{id}, /delete-all)
 *
 * Chứng minh tương đương với trang cũ:
 *   - mỗi endpoint chạy ĐÚNG handler AJAX cũ (gián điệp gắn vào wp_ajax_<action> ghi lại lần chạy + trường nhận được);
 *   - dữ liệu đọc = kết quả lớp dịch vụ mà AJAX cũ gọi (TGS_POS_Internal_Transfer_Service::get_list / get_detail / get_report);
 *   - thao tác ghi đổi đúng dòng trong wp_global_transfer / _item như service (duyệt xuất, quay lại chờ duyệt, ghi chú, hủy),
 *     bắn hook tgs_global_transfer_changed (cổng sang cầu kế toán) đúng số lần; sai mật khẩu → 403 và KHÔNG đổi gì.
 *
 * AN TOÀN: chỉ dùng dữ liệu thử tự tạo trên LocalWP (blog 2 → blog 3), xoá sạch ở cuối. Hook tgs_global_transfer_changed bị THAY
 * bằng bộ đếm trong lúc kiểm (không đẩy gì sang kế toán). Không gọi "Xóa toàn bộ" với mật khẩu đúng.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-kho-chuyen-rest.php
 * Chạy được cả từ worktree: lớp mới chưa có ở bản plugin đang bật thì nạp từ thư mục chứa tệp này.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
$TO_BLOG = (int) (getenv('WP_TO_BLOG') ?: 3);
if (is_multisite()) switch_to_blog($BLOG);

$PLUGIN = dirname(__DIR__);
foreach ([
    'TGS_POS_Ajax_Bridge' => 'includes/class-tgs-pos-ajax-bridge.php',
    'TGS_POS_Kho_Chuyen_Rest' => 'includes/class-tgs-pos-kho-chuyen-rest.php',
] as $cls => $file) {
    if (!class_exists($cls)) require_once $PLUGIN . '/' . $file;
}

rest_get_server();
function req($method, $path, $body = null, $query = []) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $path);
    if ($query) $r->set_query_params($query);
    if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r);
    $data = $res->get_data();
    return [$res->get_status(), $data instanceof WP_Error ? $data : json_decode(wp_json_encode($data), true)];
}
/** So sánh sau khi chuẩn hoá JSON (REST trả qua json như AJAX). */
function same($a, $b) { return json_decode(wp_json_encode($a), true) === json_decode(wp_json_encode($b), true); }

// Gián điệp: handler AJAX cũ nào đã chạy, với trường gì (chạy trước handler thật, không dừng nó).
$GLOBALS['ran'] = [];
foreach ([
    'tgs_pos_internal_transfer_list', 'tgs_pos_internal_transfer_detail', 'tgs_pos_internal_transfer_approve',
    'tgs_pos_internal_transfer_reject', 'tgs_pos_internal_transfer_restore', 'tgs_pos_internal_transfer_unapprove',
    'tgs_pos_internal_transfer_save_notes', 'tgs_pos_transfer_log', 'tgs_pos_internal_transfer_report',
    'tgs_pos_poa_list_requests', 'tgs_pos_poa_get_request_detail', 'tgs_pos_poa_delete_all_requests',
] as $a) {
    add_action('wp_ajax_' . $a, static function () use ($a) { $GLOBALS['ran'][] = [$a, wp_unslash($_POST)]; }, 1);
}
function ran($action) { foreach (array_reverse($GLOBALS['ran']) as $r) if ($r[0] === $action) return $r[1]; return null; }

global $wpdb;
$transfer_id = 0;
$po_id = 0;
try {
    // ── Quyền ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    wp_set_current_user(0);
    foreach (['/internal-transfers', '/internal-transfers/log', '/internal-transfers/report', '/transfer-requests'] as $p) {
        [$st] = req('GET', $p);
        check("chưa đăng nhập: GET $p → 401", $st === 401, (string) $st);
    }
    [$st] = req('POST', '/internal-transfers/1/approve', ['note' => '']);
    check('chưa đăng nhập: duyệt → 401', $st === 401, (string) $st);
    wp_set_current_user(1);

    if (!class_exists('TGS_Global_Transfer') || !TGS_Global_Transfer::ready()) {
        throw new RuntimeException('Thiếu TGS_Global_Transfer (tgs_shop_management) trên LocalWP.');
    }

    // Không đẩy gì sang cầu kế toán trong lúc kiểm: thay hook bằng bộ đếm.
    remove_all_actions('tgs_global_transfer_changed');
    $GLOBALS['changed'] = 0;
    add_action('tgs_global_transfer_changed', static function () { $GLOBALS['changed']++; });

    // ── Dữ liệu thử: một phiếu chuyển kho blog 2 → blog 3 ─────────────────────────────────────────────────────────────
    $sku = (string) $wpdb->get_var("SELECT global_product_sku FROM {$wpdb->base_prefix}global_product_name WHERE (is_deleted = 0 OR is_deleted IS NULL) AND global_product_sku <> '' ORDER BY global_product_name_id LIMIT 1");
    $today = current_time('Y-m-d');
    $t = TGS_Global_Transfer::create(['from_blog_id' => $BLOG, 'to_blog_id' => $TO_BLOG, 'doc_date' => $today, 'note' => 'TEST-REST-KHO'], [['sku' => $sku, 'quantity' => 2, 'price' => 1000]]);
    if (is_wp_error($t)) throw new RuntimeException('Không tạo được phiếu thử: ' . $t->get_error_message());
    $transfer_id = (int) $t['transfer_id'];
    $T = TGS_Global_Transfer::table();
    $I = TGS_Global_Transfer::item_table();
    $row = static function () use ($wpdb, $T, &$transfer_id) { return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE transfer_id = %d", $transfer_id), ARRAY_A); };
    $GLOBALS['changed'] = 0;

    // ── Đọc: danh sách / chi tiết / báo cáo = service mà AJAX cũ gọi ──────────────────────────────────────────────────
    $args = ['direction' => 'all', 'status' => 'all', 'search' => '', 'date_from' => $today, 'date_to' => $today, 'page' => 1, 'per_page' => 100];
    [$st, $d] = req('GET', '/internal-transfers', null, $args);
    check('danh sách: 200, chạy AJAX tgs_pos_internal_transfer_list', $st === 200 && ran('tgs_pos_internal_transfer_list')['date_from'] === $today, $st . ' ' . substr(wp_json_encode($d), 0, 200));
    check('danh sách: = TGS_POS_Internal_Transfer_Service::get_list', same($d, TGS_POS_Internal_Transfer_Service::get_list($args)));
    check('danh sách: có phiếu thử, hướng xuất, chờ duyệt', (bool) array_filter($d['items'] ?? [], static function ($i) use ($transfer_id) { return $i['ledger_id'] === $transfer_id && $i['direction'] === 'out' && $i['state'] === 'pending' && $i['can_approve']; }));
    [$st] = req('GET', '/internal-transfers', null, ['direction' => 'xyz']);
    check('danh sách: hướng lạ → 400', $st === 400, (string) $st);
    [$st] = req('GET', '/internal-transfers', null, ['date_from' => '25/11/2026']);
    check('danh sách: ngày sai khuôn → 400', $st === 400, (string) $st);

    [$st, $d] = req('GET', "/internal-transfers/$transfer_id");
    check('chi tiết: 200 = service get_detail', $st === 200 && same($d, TGS_POS_Internal_Transfer_Service::get_detail($transfer_id)), $st . ' ' . substr(wp_json_encode($d), 0, 200));
    $item_id = (int) ($d['items'][0]['item_id'] ?? 0);
    [$st, $d] = req('GET', '/internal-transfers/999999999');
    check('chi tiết: phiếu không có → lỗi kèm câu của service', $st >= 400 && !empty($d['message']), $st . ' ' . wp_json_encode($d));

    [$st, $d] = req('GET', '/internal-transfers/report', null, $args);
    check('báo cáo: 200 = service get_report (AJAX tgs_pos_internal_transfer_report)', $st === 200 && same($d, TGS_POS_Internal_Transfer_Service::get_report($args)) && ran('tgs_pos_internal_transfer_report') !== null, $st);

    // ── Ghi: duyệt / quay lại / ghi chú / hủy ─────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/approve", ['note' => '']);
    check('duyệt xuất: 200 + câu của service', $st === 200 && strpos((string) ($d['message'] ?? ''), 'Đã duyệt xuất') === 0, $st . ' ' . wp_json_encode($d));
    check('duyệt xuất: export_status = 1, hook đẩy kế toán bắn 1 lần', (int) $row()['export_status'] === 1 && $GLOBALS['changed'] === 1, wp_json_encode($row()) . ' changed=' . $GLOBALS['changed']);
    check('duyệt xuất: chạy đúng AJAX tgs_pos_internal_transfer_approve', (int) (ran('tgs_pos_internal_transfer_approve')['ledger_id'] ?? 0) === $transfer_id);
    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/approve", ['note' => '']);
    check('duyệt lần 2: 400 "Phiếu đã duyệt xuất rồi."', $st === 400 && ($d['message'] ?? '') === 'Phiếu đã duyệt xuất rồi.', $st . ' ' . wp_json_encode($d));

    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/unapprove", ['password' => 'sai']);
    check('quay lại chờ duyệt: sai mật khẩu → 403, không đổi', $st === 403 && (int) $row()['export_status'] === 1 && $GLOBALS['changed'] === 1, $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/unapprove", ['password' => 'Thuy!@#']);
    check('quay lại chờ duyệt: đúng mật khẩu → export_status = 0', $st === 200 && (int) $row()['export_status'] === 0 && $GLOBALS['changed'] === 2, $st . ' ' . wp_json_encode($d));

    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/notes", ['note' => 'Ghi chú "REST"', 'item_notes' => [$item_id => 'Dòng A']]);
    $item_note = $wpdb->get_var($wpdb->prepare("SELECT note FROM {$I} WHERE item_id = %d", $item_id));
    check('ghi chú: 200, ghi đúng phiếu + dòng như AJAX', $st === 200 && ($d['message'] ?? '') === 'Đã lưu ghi chú.' && $row()['note'] === 'Ghi chú "REST"' && $item_note === 'Dòng A', $st . ' ' . wp_json_encode($d) . ' ' . $item_note);
    check('ghi chú: AJAX nhận item_notes JSON {item_id: ghi chú}', json_decode((string) (ran('tgs_pos_internal_transfer_save_notes')['item_notes'] ?? ''), true) === [(string) $item_id => 'Dòng A']);

    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/reject", ['password' => '', 'reason' => '']);
    check('hủy: thiếu mật khẩu → 403, phiếu còn', $st === 403 && (int) $row()['is_deleted'] === 0, $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/restore", ['password' => 'Thuy!@#']);
    check('khôi phục phiếu xuất → lỗi trạng thái của service', $st === 400 && ($d['message'] ?? '') === 'Chỉ khôi phục được phiếu nhận đã từ chối.', $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('POST', "/internal-transfers/$transfer_id/reject", ['password' => 'Thuy!@#', 'reason' => '']);
    check('hủy: đúng mật khẩu → xoá mềm phiếu (is_deleted = 1)', $st === 200 && (int) $row()['is_deleted'] === 1 && $GLOBALS['changed'] === 3, $st . ' ' . wp_json_encode($d));
    check('hủy: lý do trống → AJAX tự đặt như trang cũ', (ran('tgs_pos_internal_transfer_reject')['reason'] ?? null) === '');

    // ── Nhật ký thay đổi ──────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/internal-transfers/log', null, ['limit' => 50]);
    check('nhật ký: 200 (rows), AJAX tgs_pos_transfer_log nhận limit', $st === 200 && is_array($d['rows'] ?? null) && (ran('tgs_pos_transfer_log')['limit'] ?? '') === '50', $st . ' ' . substr(wp_json_encode($d), 0, 200));

    // ── Đề nghị chuyển kho ────────────────────────────────────────────────────────────────────────────────────────────
    $H = $wpdb->base_prefix . 'global_po_adjustment';
    $HI = $wpdb->base_prefix . 'global_po_adjustment_item';
    if ((string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $H)) === $H) {
        $now = current_time('mysql');
        $wpdb->insert($H, ['po_code' => 'TEST-REST-PO-' . time(), 'source_kind' => 'shop', 'intent' => 'shop_transfer_to_shop', 'request_blog_id' => $BLOG, 'request_blog_name' => 'Shop thử', 'transfer_blog_id' => $BLOG, 'transfer_blog_name' => 'Shop thử', 'receive_blog_id' => $TO_BLOG, 'receive_blog_name' => 'Shop nhận', 'status' => 'pending', 'note' => 'TEST', 'total_items' => 1, 'total_quantity' => 3, 'created_by' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $po_id = (int) $wpdb->insert_id;
        $wpdb->insert($HI, ['po_id' => $po_id, 'product_sku' => $sku, 'product_name' => 'Hàng thử', 'quantity' => 3, 'current_stock' => 0, 'min_qty' => 0, 'max_qty' => 0, 'note' => '', 'created_at' => $now]);

        [$st, $d] = req('GET', '/transfer-requests', null, ['created_from' => $today, 'created_to' => $today, 'status' => 'pending']);
        $mine = array_values(array_filter($d['rows'] ?? [], static function ($r) use ($po_id) { return (int) $r['po_id'] === $po_id; }));
        check('đề nghị: danh sách 200, có phiếu thử, sửa được (hôm nay, chờ duyệt)', $st === 200 && count($mine) === 1 && $mine[0]['editable'] === true && isset($d['pagination']['total_pages']), $st . ' ' . substr(wp_json_encode($d), 0, 300));
        $sent = ran('tgs_pos_poa_list_requests');
        check('đề nghị: AJAX nhận column_filters JSON + created_from/to như lưới cũ', json_decode((string) ($sent['column_filters'] ?? ''), true) === ['status' => 'pending'] && ($sent['created_from'] ?? '') === $today);
        [$st, $d] = req('GET', '/transfer-requests', null, ['created_from' => $today, 'created_to' => '2000-01-01']);
        check('đề nghị: từ ngày > đến ngày → 400 "Khoảng ngày tạo không hợp lệ."', $st === 400 && ($d['message'] ?? '') === 'Khoảng ngày tạo không hợp lệ.', $st . ' ' . wp_json_encode($d));
        [$st, $d] = req('GET', "/transfer-requests/$po_id");
        check('đề nghị: chi tiết 200 (header + items, ĐVT)', $st === 200 && (int) $d['header']['po_id'] === $po_id && count($d['items']) === 1 && array_key_exists('unit', $d['items'][0]), $st . ' ' . substr(wp_json_encode($d), 0, 300));
        // [2026-12-04 04:58 PM Võ Hoàng] Mỗi shop chỉ thấy tồn của mình: shop gửi (blog lập) còn cột tồn; shop nhận mở cùng phiếu thì
        // dòng không mang current_stock. Chỉ kiểm khi bản AJAX đang nạp là bản của thư mục này (chạy từ worktree thì bỏ qua) (đóng góp)
        $po_file = class_exists('TGS_POS_Ajax_PO_Request') ? (string) (new ReflectionClass('TGS_POS_Ajax_PO_Request'))->getFileName() : '';
        if (wp_normalize_path(dirname($po_file, 3)) === wp_normalize_path($PLUGIN)) {
            check('đề nghị: shop gửi xem chi tiết → dòng có tồn của mình', array_key_exists('current_stock', $d['items'][0] ?? []), substr(wp_json_encode($d), 0, 300));
            if (is_multisite()) switch_to_blog($TO_BLOG);
            [$st, $d2] = req('GET', "/transfer-requests/$po_id");
            if (is_multisite()) restore_current_blog();
            $leak = array_filter($d2['items'] ?? [], static function ($it) { return array_key_exists('current_stock', $it); });
            check('đề nghị: shop nhận xem chi tiết → 200, KHÔNG có tồn shop gửi (current_stock)', $st === 200 && count($d2['items'] ?? []) === 1 && !$leak, $st . ' ' . substr(wp_json_encode($d2), 0, 300));
        } else {
            echo "SKIP đề nghị: tồn shop gửi ẩn với shop nhận (AJAX đang nạp từ $po_file)
";
        }
        [$st, $d] = req('GET', '/transfer-requests/999999999');
        check('đề nghị: chi tiết không có → 422 "Không tìm thấy phiếu."', $st === 422 && ($d['message'] ?? '') === 'Không tìm thấy phiếu.', $st . ' ' . wp_json_encode($d));
        [$st, $d] = req('POST', '/transfer-requests/delete-all', ['password' => 'sai']);
        $still = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$H} WHERE po_id = %d", $po_id));
        check('đề nghị: xóa toàn bộ sai mật khẩu → 403 "Mật khẩu không đúng.", không xoá', $st === 403 && ($d['message'] ?? '') === 'Mật khẩu không đúng.' && $still === 1, $st . ' ' . wp_json_encode($d));
    } else {
        check('đề nghị: thiếu bảng PO → danh sách rỗng', req('GET', '/transfer-requests')[0] === 200);
    }
} catch (Throwable $e) {
    check('không ném lỗi', false, get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
} finally {
    // Dọn dữ liệu thử.
    if ($transfer_id > 0 && class_exists('TGS_Global_Transfer')) {
        $wpdb->delete(TGS_Global_Transfer::item_table(), ['transfer_id' => $transfer_id]);
        $wpdb->delete(TGS_Global_Transfer::table(), ['transfer_id' => $transfer_id]);
    }
    if ($po_id > 0) {
        $wpdb->delete($wpdb->base_prefix . 'global_po_adjustment_item', ['po_id' => $po_id]);
        $wpdb->delete($wpdb->base_prefix . 'global_po_adjustment', ['po_id' => $po_id]);
    }
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
