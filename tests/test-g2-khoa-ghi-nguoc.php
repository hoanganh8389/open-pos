<?php
/**
 * G2 — khoá đường kế toán ghi ngược vào sổ POS (KE-HOACH-DOC-LAP-KE-TOAN §5). Chạy trên bản sao WP tạm (blog 2, mã hàng có sẵn trong
 * danh mục), KHÔNG chạy trên site thật. Cầu nối bật hay tắt đều chạy được (ca 8: tắt cầu nối POS vẫn bán).
 *   php wp-content/plugins/tgs_pos/tests/test-g2-khoa-ghi-nguoc.php        (env WP_HOST, G2_BLOG, G2_SKU tuỳ chọn)
 * Ca: 6 công tắc ketoan = như cũ · 2 lệch nội dung → biên nhận + cảnh báo, sổ không đổi · 3 huỷ / xoá → từ chối · 4 gửi lặp không ghi thêm
 *     · chờ xem đơn lạ · chống chéo nguồn · 7 quyền đổi công tắc · 8 POS vẫn bán (dự phòng ghi sổ) ở shop local.
 */
// [2026-12-23 Nguyễn Văn Thủy] G2 — test khoá đường ghi ngược (đóng góp)
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
if (!preg_match('/(\.local|127\.0\.0\.1|localhost)(:\d+)?$/i', (string) parse_url(network_site_url(), PHP_URL_HOST))) { fwrite(STDERR, "Từ chối: chỉ máy dev.\n"); exit(1); }
global $wpdb;
$pass = 0; $fail = 0;
function check($n, $ok, $x = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $n\n"; } else { $fail++; echo "FAIL $n $x\n"; } }

$BLOG = (int) (getenv('G2_BLOG') ?: 2);
$BR = TGS_POS_React_Shell::branch_code($BLOG);
$SKU = getenv('G2_SKU') ?: (string) $wpdb->get_var('SELECT global_product_sku FROM ' . tgs_catalog_table('product', $BLOG) . ' WHERE COALESCE(is_deleted,0)=0 ORDER BY global_product_sku LIMIT 1');
echo 'cầu nối: ' . (class_exists('TGS_Acc_Ketoan_Events') ? 'bật' : 'TẮT') . " · blog {$BLOG} · chi nhánh {$BR} · mã {$SKU}\n";
wp_set_current_user(1);
rest_get_server();
$mode_before = get_blog_option($BLOG, TGS_POS_Source_Mode::OPTION, null);
$run = substr(md5((string) microtime(true)), 0, 8);
$pg = function ($n) use ($run) { return sprintf('0192f000-0000-7000-a%03d-0000%s', $n, $run); };
$P1 = $pg(1); $P2 = $pg(2); $P3 = $pg(3); $PX = $pg(4); $PF = $pg(5);
$made_users = [];

function order($id, $code, $qty, $price, $sku) {
    $amt = $qty * $price;
    return ['id' => $id, 'code' => $code, 'status' => 'completed', 'businessDate' => current_time('Y-m-d'), 'createdAt' => gmdate('c'),
        'lines' => [['lineId' => 'l1', 'sku' => $sku, 'unitName' => 'Hộp', 'unitQty' => $qty, 'unitRatio' => 1, 'unitPrice' => $price, 'taxRate' => 0, 'amount' => $amt, 'taxAmount' => 0, 'promotions' => []]],
        'subtotal' => $amt, 'taxTotal' => 0, 'total' => $amt, 'payment' => ['mode' => 'TM'], 'saleSource' => ''];
}
function ev($type, $data, $id = null) {
    $evt = ['id' => $id ?? wp_generate_uuid4(), 'type' => $type, 'version' => 1, 'tenantId' => 't', 'occurredAt' => gmdate('c'), 'subject' => $type, 'data' => $data];
    $body = wp_json_encode($evt, JSON_UNESCAPED_UNICODE);
    $ts = (string) time();
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/ketoan-events');
    $r->set_header('content-type', 'application/json');
    $r->set_header('bizcity_signature', TGS_POS_Ketoan_Events::sign($ts, $body));
    $r->set_body($body);
    $res = rest_do_request($r);
    return [$res->get_status(), (array) $res->get_data(), $evt['id']];
}
function oev($type, $order, $version, $id = null) {
    global $BR;
    return ev($type, ['branchCode' => $BR, 'version' => $version, 'docKey' => 'pos-order:' . $order['id'], 'order' => $order, 'cashier' => ['name' => '']], $id);
}
/** Ảnh chụp sổ của một chứng từ (phiếu + dòng), để so "không đổi". */
function snap($blog, $pgid) {
    global $wpdb;
    $p = $wpdb->get_blog_prefix($blog);
    $ids = $wpdb->get_col($wpdb->prepare("SELECT ledger_id FROM {$p}tgs_pos_mirror WHERE pg_id = %s ORDER BY role", $pgid));
    if (!$ids) return '';
    $in = implode(',', array_map('intval', $ids));
    return md5(wp_json_encode([
        $wpdb->get_results("SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount, is_deleted, local_ledger_meta_id, updated_at FROM {$p}local_ledger WHERE local_ledger_id IN ({$in}) ORDER BY local_ledger_id", ARRAY_A),
        $wpdb->get_results("SELECT local_ledger_item_id, local_product_sku, quantity, price, updated_at FROM {$p}local_ledger_item WHERE local_ledger_id IN ({$in}) ORDER BY local_ledger_item_id", ARRAY_A),
    ]));
}
function sale_row($blog, $pgid) {
    global $wpdb;
    $p = $wpdb->get_blog_prefix($blog);
    return $wpdb->get_row($wpdb->prepare("SELECT l.* FROM {$p}tgs_pos_mirror s JOIN {$p}local_ledger l ON l.local_ledger_id = s.ledger_id WHERE s.pg_id = %s AND s.role = 'sale'", $pgid));
}
function mirror_req($doc) {
    $json = wp_json_encode($doc, JSON_UNESCAPED_UNICODE);
    $ts = (string) time();
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/ledger-mirror');
    $r->set_header('content-type', 'application/json');
    $r->set_header('x-tgs-timestamp', $ts);
    $r->set_header('x-tgs-signature', TGS_POS_Ledger_Mirror::sign($ts, $json));
    $r->set_body($json);
    $res = rest_do_request($r);
    return [$res->get_status(), (array) $res->get_data()];
}
/** Gọi từ site $from (REST của máy bán chặn người không thuộc site đang mở — gọi đúng site như trình duyệt). */
function mode_req($mode, $nonce, $blog, $from = null) {
    switch_to_blog($from ?? $blog);
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/source-mode');
    $r->set_header('content-type', 'application/json');
    if ($nonce !== null) $r->set_header('x_wp_nonce', $nonce);
    $r->set_body(wp_json_encode(['blogId' => $blog, 'mode' => $mode]));
    $res = rest_do_request($r);
    restore_current_blog();
    return [$res->get_status(), (array) $res->get_data()];
}

try {
    delete_blog_option($BLOG, TGS_POS_Source_Mode::OPTION);
    check('mặc định công tắc = ketoan (giữ hành vi cũ)', TGS_POS_Source_Mode::get($BLOG) === 'ketoan');

    /* ---- Ca 6: công tắc ketoan → hành vi như cũ (ghi đè, huỷ được) ---- */
    [$s, $d] = oev('pos.order.recorded', order($P1, 'G2A' . $run, 2, 10000, $SKU), 1);
    check('ketoan: pos.order.recorded v1 → applied', $s === 200 && ($d['status'] ?? '') === 'applied', wp_json_encode($d, JSON_UNESCAPED_UNICODE));
    [$s, $d] = oev('pos.order.recorded', order($P1, 'G2A' . $run, 3, 10000, $SKU), 2);
    $row = sale_row($BLOG, $P1);
    check('ketoan: v2 khác tiền → ghi đè như cũ (tổng 30.000)', ($d['status'] ?? '') === 'applied' && $row && (float) $row->local_ledger_total_amount === 30000.0, wp_json_encode($d, JSON_UNESCAPED_UNICODE));
    [$s, $d] = oev('pos.order.recorded', order($P1, 'G2A' . $run, 3, 10000, $SKU), 2);
    check('ketoan: gửi lặp cùng bản số (id sự kiện mới) → skipped', ($d['status'] ?? '') === 'skipped', wp_json_encode($d));
    [$s, $d] = oev('pos.order.cancelled', order($P1, 'G2A' . $run, 3, 10000, $SKU), 3);
    $row = sale_row($BLOG, $P1);
    check('ketoan: pos.order.cancelled → xoá mềm như cũ', ($d['status'] ?? '') === 'applied' && $row && (int) $row->is_deleted === 1, wp_json_encode($d));

    /* ---- Đơn POS P2 có trong sổ, rồi chuyển shop sang local ---- */
    [$s, $d] = oev('pos.order.recorded', order($P2, 'G2B' . $run, 2, 10000, $SKU), 1);
    check('đơn POS P2 có trong sổ (bản 1)', ($d['status'] ?? '') === 'applied', wp_json_encode($d));
    $r = TGS_POS_Source_Mode::set($BLOG, 'local', 1);
    check('quản trị mạng chuyển shop sang local', !is_wp_error($r) && TGS_POS_Source_Mode::is_local($BLOG));
    $before = snap($BLOG, $P2);

    /* ---- Ca 2: kế toán gửi khác tiền / dòng → sổ không đổi, chỉ biên nhận + cảnh báo ---- */
    $log_n = count(TGS_POS_Ketoan_Guard::log());
    [$s, $d, $eid2] = oev('pos.order.recorded', order($P2, 'G2B' . $run, 9, 77777, $SKU), 5);
    $rc = TGS_POS_Ketoan_Guard::get_receipt($BLOG, $P2);
    check('local: lệch tiền/dòng → receipted, sổ KHÔNG đổi', ($d['status'] ?? '') === 'receipted' && snap($BLOG, $P2) === $before, wp_json_encode($d, JSON_UNESCAPED_UNICODE));
    check('biên nhận: docKey, bản 5, recorded, trường lệch total+lines', $rc && $rc['doc_key'] === 'pos-order:' . $P2 && (int) $rc['ketoan_version'] === 5 && $rc['status'] === 'recorded' && strpos($rc['mismatch'], 'total') !== false && strpos($rc['mismatch'], 'lines') !== false, wp_json_encode($rc));
    $top = TGS_POS_Ketoan_Guard::log()[0] ?? [];
    $logjson = wp_json_encode($top, JSON_UNESCAPED_UNICODE);
    check('cảnh báo content-mismatch chỉ mã / trường / luật, không có giá trị', count(TGS_POS_Ketoan_Guard::log()) > $log_n && ($top['rule'] ?? '') === 'content-mismatch' && strpos($logjson, '77777') === false && strpos($logjson, '699993') === false, $logjson);
    [$s, $d] = oev('pos.order.recorded', order($P2, 'G2B' . $run, 2, 10000, $SKU), 6);
    $rc = TGS_POS_Ketoan_Guard::get_receipt($BLOG, $P2);
    check('local: nội dung khớp → biên nhận không trường lệch, sổ không đổi', ($d['status'] ?? '') === 'receipted' && $rc['mismatch'] === '' && (int) $rc['ketoan_version'] === 6 && snap($BLOG, $P2) === $before, wp_json_encode($rc));

    /* ---- Ca 4: gửi lặp ---- */
    [$s, $d] = oev('pos.order.recorded', order($P2, 'G2B' . $run, 9, 77777, $SKU), 5, $eid2);
    check('gửi lặp cùng id sự kiện → replayed, không ghi thêm', !empty($d['replayed']) && snap($BLOG, $P2) === $before, wp_json_encode($d));
    [$s, $d] = oev('pos.order.recorded', order($P2, 'G2B' . $run, 9, 77777, $SKU), 5);
    $rc = TGS_POS_Ketoan_Guard::get_receipt($BLOG, $P2);
    check('bản cũ (5) đến sau bản 6 → biên nhận giữ bản 6, sổ không đổi', (int) $rc['ketoan_version'] === 6 && snap($BLOG, $P2) === $before, wp_json_encode($rc));

    /* ---- Ca 3: huỷ / xoá đơn POS ---- */
    [$s, $d] = oev('pos.order.cancelled', order($P2, 'G2B' . $run, 2, 10000, $SKU), 7);
    $row = sale_row($BLOG, $P2);
    check('local: pos.order.cancelled → refused, phiếu không xoá', ($d['status'] ?? '') === 'refused' && (int) $row->is_deleted === 0 && snap($BLOG, $P2) === $before, wp_json_encode($d, JSON_UNESCAPED_UNICODE));
    check('biên nhận cancel_refused + cảnh báo cancel-pos-doc', (TGS_POS_Ketoan_Guard::get_receipt($BLOG, $P2)['status'] ?? '') === 'cancel_refused' && (TGS_POS_Ketoan_Guard::log()[0]['rule'] ?? '') === 'cancel-pos-doc');
    $doc = ['blog_id' => $BLOG, 'entity' => 'order', 'id' => $P2, 'version' => 99, 'deleted' => true,
        'rows' => ['ledger' => [['role' => 'sale', 'local_ledger_type' => 10, 'local_ledger_code' => 'G2B' . $run, 'local_ledger_total_amount' => 1]], 'items' => []]];
    [$s, $d] = mirror_req($doc);
    check('local: REST ledger-mirror deleted:true → 200 bỏ qua (local_source), sổ không đổi', $s === 200 && ($d['refused'] ?? '') === 'local_source' && snap($BLOG, $P2) === $before, $s . ' ' . wp_json_encode($d));
    $doc['deleted'] = false;
    [$s, $d] = mirror_req($doc);
    check('local: REST ledger-mirror ghi đè tiền → bỏ qua, sổ không đổi', $s === 200 && ($d['refused'] ?? '') === 'local_source' && snap($BLOG, $P2) === $before);

    /* ---- Shop local: kế toán không kích phát hành hoá đơn cho đơn POS (chốt 23/12) ---- */
    $n_before = count(TGS_POS_Ketoan_Guard::log());
    [$s, $d] = ev('pos.einvoice.requested', ['orderId' => $P2, 'code' => 'G2B' . $run, 'branchCode' => $BR, 'version' => 1, 'buyer' => ['name' => 'Cty Thử', 'taxCode' => '0101234567']]);
    $top = TGS_POS_Ketoan_Guard::log()[0] ?? [];
    check('local: pos.einvoice.requested đơn POS → refused + cảnh báo einvoice-pos-doc, sổ không đổi', $s === 200 && ($d['status'] ?? '') === 'refused' && ($top['rule'] ?? '') === 'einvoice-pos-doc' && count(TGS_POS_Ketoan_Guard::log()) > $n_before && snap($BLOG, $P2) === $before, $s . ' ' . wp_json_encode($d, JSON_UNESCAPED_UNICODE));
    check('cảnh báo hoá đơn không ghi người mua / MST', strpos(wp_json_encode($top, JSON_UNESCAPED_UNICODE), '0101234567') === false && strpos(wp_json_encode($top, JSON_UNESCAPED_UNICODE), 'Cty') === false);

    /* ---- Đơn lạ ở shop local → chờ xem ---- */
    [$s, $d, $eid3] = oev('pos.order.recorded', order($P3, 'G2C' . $run, 1, 10000, $SKU), 1);
    check('local: đơn POS website chưa có → held, không ghi', ($d['status'] ?? '') === 'held' && snap($BLOG, $P3) === '', wp_json_encode($d));
    $held = array_column(TGS_POS_Ketoan_Events::held($BLOG), 'event_id');
    check('đơn lạ nằm trong hàng chờ xem', in_array($eid3, $held, true));
    $sub = wp_insert_user(['user_login' => 'g2sub' . $run, 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
    $made_users[] = $sub;
    add_user_to_blog($BLOG, $sub, 'subscriber');
    $r = TGS_POS_Ketoan_Events::decide_held($eid3, 'approve', $sub);
    check('nhân viên thường duyệt chờ xem → 403', is_wp_error($r) && ($r->get_error_data()['status'] ?? 0) === 403);
    $shopadm = wp_insert_user(['user_login' => 'g2adm' . $run, 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
    $made_users[] = $shopadm;
    add_user_to_blog($BLOG, $shopadm, 'administrator');
    $r = TGS_POS_Ketoan_Events::decide_held($eid3, 'approve', $shopadm);
    check('quản trị shop (không phải quản trị mạng) duyệt chờ xem → 403', is_wp_error($r) && ($r->get_error_data()['status'] ?? 0) === 403);
    $r = TGS_POS_Ketoan_Events::decide_held($eid3, 'approve', 1);
    check('quản trị duyệt → ghi như chế độ ketoan', !is_wp_error($r) && ($r['status'] ?? '') === 'applied' && snap($BLOG, $P3) !== '', wp_json_encode($r));

    /* ---- Chống chéo nguồn (mọi chế độ): khoá của phiếu kế toán lập ---- */
    TGS_POS_Source_Mode::set($BLOG, 'ketoan', 1);
    $r = TGS_POS_Ketoan_Events::process(['id' => wp_generate_uuid4(), 'type' => 'pos.einvoice.requested', 'data' => ['orderId' => $pg(9), 'code' => 'G2Z', 'branchCode' => $BR, 'version' => 1]]);
    check('ketoan: pos.einvoice.requested đi đường cũ NT-BH-110 (đơn chưa có bản sao → 409 chờ phát lại, không bị từ chối)', is_wp_error($r) && $r->get_error_code() === 'tgs_ketoan_mirror_not_ready', wp_json_encode($r));
    $p = $wpdb->get_blog_prefix($BLOG);
    $wpdb->insert("{$p}tgs_pos_mirror", ['pg_id' => $PX, 'role' => 'sale', 'ledger_id' => 0, 'entity' => 'manual_sale', 'version' => 1, 'updated_at' => current_time('mysql')]);
    [$s, $d] = oev('pos.order.recorded', order($PX, 'G2X' . $run, 1, 10000, $SKU), 9);
    check('ketoan: pos.order.* nhắm khoá phiếu BH10 → refused', ($d['status'] ?? '') === 'refused' && (TGS_POS_Ketoan_Guard::log()[0]['rule'] ?? '') === 'cross-source', wp_json_encode($d));
    $doc = ['blog_id' => $BLOG, 'entity' => 'order', 'id' => $PX, 'version' => 9, 'rows' => ['ledger' => [['role' => 'sale', 'local_ledger_type' => 10, 'local_ledger_code' => 'X']], 'items' => []]];
    [$s, $d] = mirror_req($doc);
    check('ketoan: REST ledger-mirror lên khoá phiếu BH10 → 409 cross_source', $s === 409 && ($d['code'] ?? '') === 'tgs_mirror_cross_source', $s . ' ' . wp_json_encode($d));

    /* ---- Ca 7: quyền đổi công tắc — CHỈ quản trị mạng (chốt 23/12) ---- */
    check('nhân viên thường không đổi được', !TGS_POS_Source_Mode::can_change($BLOG, $sub) && is_wp_error(TGS_POS_Source_Mode::set($BLOG, 'local', $sub)) && TGS_POS_Source_Mode::get($BLOG) === 'ketoan');
    $e = TGS_POS_Source_Mode::set($BLOG, 'local', $shopadm);
    check('quản trị đúng shop KHÔNG đổi được (403), công tắc giữ nguyên', !TGS_POS_Source_Mode::can_change($BLOG, $shopadm) && is_wp_error($e) && ($e->get_error_data()['status'] ?? 0) === 403 && TGS_POS_Source_Mode::get($BLOG) === 'ketoan');
    check('quản trị mạng đổi được', TGS_POS_Source_Mode::can_change($BLOG, 1));
    check('chế độ lạ → 422', is_wp_error($e = TGS_POS_Source_Mode::set($BLOG, 'xyz', 1)) && ($e->get_error_data()['status'] ?? 0) === 422);
    wp_set_current_user($shopadm);
    [$s] = mode_req('local', wp_create_nonce('wp_rest'), $BLOG);
    check('REST quản trị shop + nonce → 403, không đổi', $s === 403 && TGS_POS_Source_Mode::get($BLOG) === 'ketoan', (string) $s);
    wp_set_current_user(1);
    [$s] = mode_req('local', null, $BLOG);
    check('REST quản trị mạng không nonce → 403', $s === 403, (string) $s);
    [$s] = mode_req('local', 'sai', $BLOG);
    check('REST quản trị mạng sai nonce → 403', $s === 403, (string) $s);
    [$s, $d] = mode_req('local', wp_create_nonce('wp_rest'), $BLOG);
    check('REST quản trị mạng + nonce → 200, đổi sang local', $s === 200 && TGS_POS_Source_Mode::get($BLOG) === 'local', $s . ' ' . wp_json_encode($d));
    $last = TGS_POS_Source_Mode::log()[0] ?? [];
    check('nhật ký đổi công tắc ghi shop, cũ → mới, người', (int) ($last['blog'] ?? 0) === $BLOG && ($last['from'] ?? '') === 'ketoan' && ($last['to'] ?? '') === 'local' && (int) ($last['user'] ?? 0) === 1, wp_json_encode($last));

    /* ---- Ca 8: shop local, POS vẫn ghi sổ được (đơn dự phòng — đường bán WP hiện có) ---- */
    switch_to_blog($BLOG);
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/fallback-orders');
    $r->set_header('content-type', 'application/json');
    $r->set_body(wp_json_encode(['order' => order($PF, 'G2F' . $run, 1, 10000, $SKU), 'context' => ['paymentNames' => ['cash' => 'Tiền mặt']]], JSON_UNESCAPED_UNICODE));
    $res = rest_do_request($r);
    restore_current_blog();
    check('shop local: máy bán ghi đơn dự phòng vào sổ → 200 (cầu nối ' . (class_exists('TGS_Acc_Ketoan_Events') ? 'bật' : 'tắt') . ')', $res->get_status() === 200 && snap($BLOG, $PF) !== '', $res->get_status() . ' ' . wp_json_encode($res->get_data(), JSON_UNESCAPED_UNICODE));
} catch (Throwable $e) {
    check('không lỗi PHP', false, $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
} finally {
    // Dọn: phiếu + dòng + trạng thái + biên nhận của các khoá thử, người dùng tạm, công tắc về như trước.
    $p = $wpdb->get_blog_prefix($BLOG);
    foreach ([$P1, $P2, $P3, $PX, $PF] as $id) {
        foreach ($wpdb->get_col($wpdb->prepare("SELECT ledger_id FROM {$p}tgs_pos_mirror WHERE pg_id = %s", $id)) as $lid) {
            $wpdb->delete("{$p}local_ledger_item", ['local_ledger_id' => (int) $lid]);
            $wpdb->delete("{$p}local_ledger", ['local_ledger_id' => (int) $lid]);
        }
        $wpdb->delete("{$p}tgs_pos_mirror", ['pg_id' => $id]);
        if ($wpdb->get_var("SHOW TABLES LIKE '{$p}tgs_pos_ketoan_receipt'")) $wpdb->delete("{$p}tgs_pos_ketoan_receipt", ['pg_id' => $id]);
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ($made_users as $u) { if ($u && !is_wp_error($u)) wpmu_delete_user($u); }
    if ($mode_before === null || $mode_before === false) delete_blog_option($BLOG, TGS_POS_Source_Mode::OPTION); else update_blog_option($BLOG, TGS_POS_Source_Mode::OPTION, $mode_before);
}
echo "\n" . ($fail ? 'KẾT QUẢ: SAI ' : 'KẾT QUẢ: ĐẠT ') . "{$pass}/" . ($pass + $fail) . "\n";
exit($fail ? 1 : 0);
