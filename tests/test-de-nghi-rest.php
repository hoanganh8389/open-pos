<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm REST của màn React "Tạo / sửa đề nghị chuyển kho" (đóng góp):
 *   tgs-pos/v1/transfer-requests/form-options | /products | /customers, POST /transfer-requests, POST /transfer-requests/{id}
 *
 * Chứng minh tương đương với trang cũ pos-transfer-request-create:
 *   - mỗi endpoint chạy ĐÚNG handler AJAX cũ tgs_pos_poa_* (gián điệp gắn vào wp_ajax_<action> ghi lại trường nhận được — trùng
 *     từng trường trang cũ gửi, `items` là JSON của mảng dòng);
 *   - dữ liệu đọc (chi nhánh / lý do, tìm hàng + tồn, tìm khách) = kết quả gọi thẳng handler AJAX;
 *   - TẠO qua REST và qua AJAX với cùng dữ liệu → hai phiếu có cùng dòng trong wp_global_po_adjustment / _item (trừ khoá, mã,
 *     giờ); SỬA qua REST và qua AJAX → cùng dòng; mọi câu kiểm tra (thiếu chi nhánh / khách / dòng, vượt tồn, hạn dùng sai,
 *     phiếu không sửa được) giữ nguyên câu của handler và KHÔNG ghi gì.
 *
 * AN TOÀN: chỉ chạy trên LocalWP (blog 2). Tồn thử = một phiếu nhập local_ledger tự tạo (đã duyệt) cho một mã hàng; xoá sạch phiếu
 * nhập + mọi phiếu đề nghị tạo ra ở cuối. Phiếu đề nghị không có hook đẩy kế toán (chỉ ghi bảng multisite).
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-de-nghi-rest.php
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
if (is_multisite()) switch_to_blog($BLOG);

$PLUGIN = dirname(__DIR__);
foreach ([
    'TGS_POS_Ajax_Bridge' => 'includes/class-tgs-pos-ajax-bridge.php',
    'TGS_POS_De_Nghi_Rest' => 'includes/class-tgs-pos-de-nghi-rest.php',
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
/** Gọi thẳng handler AJAX cũ như admin-ajax.php (trường form + nonce tmd_pos_nonce). */
function ajax($action, array $fields) {
    $r = TGS_POS_Ajax_Bridge::call($action, $fields, 'tmd_pos_nonce');
    return is_wp_error($r) ? ['ok' => false, 'data' => ['message' => $r->get_error_message()]] : $r;
}
function same($a, $b) { return json_decode(wp_json_encode($a), true) === json_decode(wp_json_encode($b), true); }

$GLOBALS['ran'] = [];
foreach (['tgs_pos_poa_get_destinations', 'tgs_pos_poa_search_products', 'tgs_pos_poa_search_customer', 'tgs_pos_poa_create_request', 'tgs_pos_poa_update_request'] as $a) {
    add_action('wp_ajax_' . $a, static function () use ($a) { $GLOBALS['ran'][] = [$a, wp_unslash($_POST)]; }, 1);
}
function ran($action) { foreach (array_reverse($GLOBALS['ran']) as $r) if ($r[0] === $action) return $r[1]; return null; }

global $wpdb;
$H = $wpdb->base_prefix . 'global_po_adjustment';
$IT = $wpdb->base_prefix . 'global_po_adjustment_item';
$LP = $wpdb->get_blog_prefix($BLOG);
$created = [];
$ledger_id = 0;
/** Dòng đầu phiếu + dòng hàng, bỏ khoá / mã / giờ để so hai phiếu. */
function snapshot($po_id) {
    global $wpdb, $H, $IT;
    $h = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$H} WHERE po_id = %d", $po_id), ARRAY_A);
    if (!$h) return null;
    foreach (['po_id', 'po_code', 'created_at', 'updated_at'] as $k) unset($h[$k]);
    $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$IT} WHERE po_id = %d ORDER BY item_id", $po_id), ARRAY_A);
    foreach ($items as &$i) { foreach (['item_id', 'po_id', 'created_at', 'updated_at'] as $k) unset($i[$k]); }
    return ['header' => $h, 'items' => $items];
}
function count_po() { global $wpdb, $H; return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$H}"); }

try {
    // ── Quyền ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    wp_set_current_user(0);
    foreach (['/transfer-requests/form-options', '/transfer-requests/products', '/transfer-requests/customers'] as $p) {
        [$st] = req('GET', $p);
        check("chưa đăng nhập: GET $p → 401", $st === 401, (string) $st);
    }
    [$st] = req('POST', '/transfer-requests', ['htsoft_srid_to' => 'X']);
    check('chưa đăng nhập: tạo phiếu → 401', $st === 401, (string) $st);
    [$st] = req('POST', '/transfer-requests/1', ['htsoft_srid_to' => 'X']);
    check('chưa đăng nhập: sửa phiếu → 401', $st === 401, (string) $st);
    wp_set_current_user(1);

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $H)) !== $H) throw new RuntimeException('Thiếu bảng wp_global_po_adjustment trên LocalWP.');

    // ── Đọc ────────────────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/transfer-requests/form-options');
    check('form-options: 200 = AJAX tgs_pos_poa_get_destinations', $st === 200 && same($d, ajax('tgs_pos_poa_get_destinations', [])['data']) && ran('tgs_pos_poa_get_destinations') !== null, $st . ' ' . substr(wp_json_encode($d), 0, 200));
    check('form-options: có lý do XCKho', in_array('XCKho', array_column((array) ($d['reasons'] ?? []), 'code'), true));

    // Tồn thử: phiếu nhập (đã duyệt) 5 đơn vị cho một mã hàng ở blog thử.
    $sku = (string) $wpdb->get_var("SELECT global_product_sku FROM {$wpdb->base_prefix}global_product_name WHERE deleted_at IS NULL AND global_product_sku <> '' ORDER BY global_product_name_id LIMIT 1");
    if ($sku === '') throw new RuntimeException('LocalWP không có mã hàng nào.');
    $now = current_time('mysql');
    $wpdb->insert($LP . 'local_ledger', ['local_ledger_code' => 'TEST-DE-NGHI-REST', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'local_ledger_status' => 1, 'local_ledger_ticket_date' => current_time('Y-m-d'), 'local_ledger_note' => 'TEST-DE-NGHI-REST', 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $ledger_id = (int) $wpdb->insert_id;
    $wpdb->insert($LP . 'local_ledger_item', ['local_ledger_id' => $ledger_id, 'local_ledger_item_type' => '1', 'local_product_sku' => $sku, 'quantity' => 5, 'price' => 1000, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);

    [$st, $d] = req('GET', '/transfer-requests/products', null, ['query' => $sku, 'limit' => 20]);
    $sent = ran('tgs_pos_poa_search_products');
    check('products: 200, AJAX tgs_pos_poa_search_products nhận query + limit', $st === 200 && ($sent['query'] ?? '') === $sku && ($sent['limit'] ?? '') === '20', $st . ' ' . wp_json_encode($sent));
    check('products: = AJAX trả', same($d, ajax('tgs_pos_poa_search_products', ['query' => $sku, 'limit' => 20])['data']));
    $hit = null;
    foreach ((array) ($d['rows'] ?? []) as $row) if ($row['sku'] === $sku) $hit = $row;
    $stock = (float) ($hit['qty'] ?? 0);
    check('products: mã thử có tồn ≥ 5 (phiếu nhập thử)', $hit !== null && $stock >= 5, wp_json_encode($hit));
    [$st] = req('GET', '/transfer-requests/products', null, ['limit' => 500]);
    check('products: limit > 100 → 400', $st === 400, (string) $st);

    [$st, $d] = req('GET', '/transfer-requests/customers', null, ['q' => 'a']);
    check('customers: dưới 2 ký tự → rows rỗng (như AJAX)', $st === 200 && ($d['rows'] ?? null) === [], $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('GET', '/transfer-requests/customers', null, ['q' => 'ng']);
    check('customers: = AJAX tgs_pos_poa_search_customer', $st === 200 && same($d, ajax('tgs_pos_poa_search_customer', ['q' => 'ng'])['data']) && (ran('tgs_pos_poa_search_customer')['q'] ?? '') === 'ng', $st);

    // ── Kiểm tra của handler: lỗi giữ nguyên câu, không ghi gì ─────────────────────────────────────────────────────────
    $item = ['sku' => $sku, 'name' => 'Hàng thử REST', 'unit' => 'Hộp', 'unit_price' => 1000, 'amount' => 2000, 'quantity' => 2, 'note' => 'Dòng "A"', 'lot_no' => 'L01', 'exp_date' => '2027-06-30'];
    $body = ['htsoft_srid_to' => 'SRID-TEST', 'htsoft_branch_to_code' => 'CNTEST', 'htsoft_branch_to_name' => 'Chi nhánh thử', 'htsoft_kh_code' => 'KH-TEST', 'htsoft_kh_name' => 'Khách thử', 'htsoft_reason_code' => 'XCKho', 'note' => "Ghi chú\nREST", 'items' => [$item]];
    $before = count_po();
    $cases = [
        'thiếu chi nhánh nhận' => [['htsoft_srid_to' => ''] + $body, 'Vui lòng chọn chi nhánh nhận.'],
        'thiếu khách hàng' => [['htsoft_kh_code' => ''] + $body, 'Vui lòng chọn Khách hàng.'],
        'không có dòng hợp lệ' => [['items' => [['sku' => $sku, 'quantity' => 0]]] + $body, 'Phiếu chưa có dòng sản phẩm hợp lệ.'],
        'hạn dùng sai' => [['items' => [['exp_date' => '31-12-2027'] + $item]] + $body, 'Dòng 1: Hạn dùng phải theo định dạng dd/mm/yyyy hoặc yyyy-mm-dd.'],
    ];
    foreach ($cases as $name => [$b, $msg]) {
        [$st, $d] = req('POST', '/transfer-requests', $b);
        check("tạo: $name → 422 \"$msg\"", $st === 422 && ($d['message'] ?? '') === $msg, $st . ' ' . wp_json_encode($d));
    }
    [$st, $d] = req('POST', '/transfer-requests', ['items' => [['quantity' => $stock + 1] + $item]] + $body);
    check('tạo: vượt tồn → 422 câu kiểm tồn phía máy chủ', $st === 422 && strpos((string) ($d['message'] ?? ''), "Sản phẩm {$sku} chỉ còn") === 0, $st . ' ' . wp_json_encode($d));
    check('tạo: các lỗi trên không ghi phiếu nào', count_po() === $before);

    // ── Tạo: REST = AJAX ──────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('POST', '/transfer-requests', $body);
    $rest_id = (int) ($d['po_id'] ?? 0);
    if ($rest_id) $created[] = $rest_id;
    check('tạo REST: 200 + câu / mã phiếu của handler', $st === 200 && $rest_id > 0 && ($d['message'] ?? '') === 'Đã tạo phiếu đề nghị điều chuyển thành công.' && strpos((string) ($d['po_code'] ?? ''), 'PCSH-') === 0, $st . ' ' . wp_json_encode($d));
    $sent = ran('tgs_pos_poa_create_request');
    check('tạo REST: AJAX nhận đúng trường trang cũ gửi, items = JSON mảng dòng', ($sent['htsoft_srid_to'] ?? '') === 'SRID-TEST' && ($sent['note'] ?? '') === "Ghi chú\nREST" && json_decode((string) ($sent['items'] ?? ''), true) === [$item] && !isset($sent['receive_blog_id']), wp_json_encode($sent));

    $form = $body;
    $form['items'] = wp_json_encode($body['items']); // như trang cũ: fd.append('items', JSON.stringify(items))
    $a = ajax('tgs_pos_poa_create_request', $form);
    $ajax_id = (int) ($a['data']['po_id'] ?? 0);
    if ($ajax_id) $created[] = $ajax_id;
    check('tạo AJAX: thành công', $a['ok'] && $ajax_id > 0, wp_json_encode($a));
    $sr = snapshot($rest_id);
    $sa = snapshot($ajax_id);
    check('tạo: phiếu REST và phiếu AJAX cùng dòng đầu phiếu + dòng hàng', $sr !== null && same($sr, $sa), wp_json_encode($sr) . ' <> ' . wp_json_encode($sa));
    check('tạo: dòng ghi đúng (chờ duyệt, PCSH, SL 2, lô / HSD, ghi chú)', ($sr['header']['status'] ?? '') === 'pending' && ($sr['header']['intent'] ?? '') === 'shop_transfer_to_shop' && (float) ($sr['items'][0]['quantity'] ?? 0) === 2.0 && ($sr['items'][0]['lot_no'] ?? '') === 'L01' && ($sr['items'][0]['exp_date'] ?? '') === '2027-06-30' && ($sr['items'][0]['note'] ?? '') === 'Dòng "A"', wp_json_encode($sr));

    // ── Sửa: REST = AJAX ──────────────────────────────────────────────────────────────────────────────────────────────
    $edit = ['htsoft_kh_code' => 'KH-TEST2', 'note' => 'Đã sửa', 'items' => [['quantity' => 3, 'exp_date' => '30/06/2027', 'lot_no' => 'L02'] + $item]] + $body;
    [$st, $d] = req('POST', "/transfer-requests/$rest_id", $edit);
    check('sửa REST: 200 "Đã cập nhật phiếu."', $st === 200 && ($d['message'] ?? '') === 'Đã cập nhật phiếu.', $st . ' ' . wp_json_encode($d));
    check('sửa REST: AJAX tgs_pos_poa_update_request nhận po_id', (int) (ran('tgs_pos_poa_update_request')['po_id'] ?? 0) === $rest_id);
    $form = $edit;
    $form['items'] = wp_json_encode($edit['items']);
    $a = ajax('tgs_pos_poa_update_request', ['po_id' => $ajax_id] + $form);
    check('sửa AJAX: thành công', $a['ok'], wp_json_encode($a));
    $sr = snapshot($rest_id);
    $sa = snapshot($ajax_id);
    check('sửa: phiếu REST và phiếu AJAX cùng dòng', same($sr, $sa), wp_json_encode($sr) . ' <> ' . wp_json_encode($sa));
    check('sửa: SL 3, HSD dd/mm/yyyy → 2027-06-30, khách / ghi chú mới', (float) ($sr['items'][0]['quantity'] ?? 0) === 3.0 && ($sr['items'][0]['exp_date'] ?? '') === '2027-06-30' && ($sr['header']['htsoft_kh_code'] ?? '') === 'KH-TEST2' && ($sr['header']['note'] ?? '') === 'Đã sửa' && (float) $sr['header']['total_quantity'] === 3.0, wp_json_encode($sr));

    $snap = snapshot($rest_id);
    [$st, $d] = req('POST', "/transfer-requests/$rest_id", ['htsoft_kh_code' => ''] + $edit);
    check('sửa: thiếu khách → 422 câu của handler, không đổi', $st === 422 && ($d['message'] ?? '') === 'Vui lòng chọn chi nhánh nhận và khách hàng.' && same(snapshot($rest_id), $snap), $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('POST', "/transfer-requests/$rest_id", ['items' => [['quantity' => $stock + 1] + $item]] + $edit);
    check('sửa: vượt tồn → 422, không đổi', $st === 422 && strpos((string) ($d['message'] ?? ''), "{$sku} chỉ còn") === 0 && same(snapshot($rest_id), $snap), $st . ' ' . wp_json_encode($d));
    $wpdb->update($H, ['status' => 'approved'], ['po_id' => $rest_id]);
    [$st, $d] = req('POST', "/transfer-requests/$rest_id", $edit);
    check('sửa: phiếu đã duyệt → 403 "Chỉ sửa được phiếu của shop lập hôm nay và đang chờ duyệt."', $st === 403 && ($d['message'] ?? '') === 'Chỉ sửa được phiếu của shop lập hôm nay và đang chờ duyệt.', $st . ' ' . wp_json_encode($d));
    [$st] = req('POST', '/transfer-requests/999999999', $edit);
    check('sửa: phiếu không có → 403', $st === 403, (string) $st);
} catch (Throwable $e) {
    check('không lỗi bất ngờ', false, $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
} finally {
    foreach ($created as $id) {
        $wpdb->delete($IT, ['po_id' => $id]);
        $wpdb->delete($H, ['po_id' => $id]);
    }
    if ($ledger_id) {
        $wpdb->delete($LP . 'local_ledger_item', ['local_ledger_id' => $ledger_id]);
        $wpdb->delete($LP . 'local_ledger', ['local_ledger_id' => $ledger_id]);
    }
    $left = $created ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$H} WHERE po_id IN (" . implode(',', array_map('intval', $created)) . ')') : 0;
    check('dọn dữ liệu thử: không còn phiếu / phiếu nhập thử', $left === 0 && !$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$LP}local_ledger WHERE local_ledger_id = %d", $ledger_id)));
}

ob_end_flush();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
