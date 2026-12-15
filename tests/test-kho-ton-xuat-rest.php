<?php
// [2026-11-25 Võ Hoàng] Kiểm REST màn kho React (TGS_POS_Kho_Ton_Xuat_Rest) khớp AJAX cũ trên DB local (đóng góp)
/**
 * Kiểm REST tgs-pos/v1 của 4 màn kho: stock-report, stock-report/moved, stock-ledger, stock-card (+ doc, search),
 * adjustment-export (context, products, list, detail, create).
 *
 * Cách kiểm "giống AJAX cũ": cùng tham số, gọi REST và gọi handler AJAX cũ (do_action('wp_ajax_…') qua TGS_POS_Ajax_Bridge — đúng
 * hàm trang cũ gọi) rồi so nguyên dữ liệu. Phiếu xuất điều chỉnh: tạo 1 phiếu qua REST và 1 phiếu qua AJAX cũ với cùng dòng hàng,
 * so các bảng bị ghi (wp_global_po_adjustment, _item, local_ledger, local_ledger_item) và mức trừ tồn; xong thì XOÁ hẳn các dòng
 * vừa tạo để trả tồn về như cũ. Chỉ chạy trên site local (LocalWP), không bao giờ chạy trên website thật.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-kho-ton-xuat-rest.php
 * Chạy được cả từ worktree: lớp REST mới chưa có ở bản plugin đang bật thì nạp từ thư mục chứa tệp này.
 * Biến môi trường: WP_HOST (mặc định thegioisua.local), WP_BLOG (mặc định 2), KHO_NO_WRITE=1 để bỏ phần tạo phiếu.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 600) . "\n"; } }
function norm($v) { return json_decode(wp_json_encode($v), true); }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
$PLUGIN = dirname(__DIR__);
foreach ([
    'TGS_POS_Ajax_Bridge' => 'includes/class-tgs-pos-ajax-bridge.php',
    'TGS_POS_Kho_Ton_Xuat_Rest' => 'includes/class-tgs-pos-kho-ton-xuat-rest.php',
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
    return [$res->get_status(), $data instanceof WP_Error ? $data : norm($data)];
}
/** Câu lỗi của phản hồi REST lỗi ({ code, message, data }). */
function msg($d) { return $d instanceof WP_Error ? $d->get_error_message() : (string) ($d['message'] ?? ''); }
const KHO_TEST_NOTE = 'Kiểm tự động REST kho';
/** Xoá hẳn mọi phiếu do bài kiểm này tạo (nhận theo ghi chú), kể cả phiếu sót lại từ lần chạy hỏng giữa chừng — site local. */
function kho_cleanup() {
    global $wpdb;
    $H = $wpdb->base_prefix . 'global_po_adjustment';
    $pos = $wpdb->get_results($wpdb->prepare("SELECT po_id, po_code FROM {$H} WHERE intent = 'shop_adjustment_export' AND note LIKE %s", '%' . $wpdb->esc_like(KHO_TEST_NOTE) . '%'), ARRAY_A) ?: [];
    foreach ($pos as $po) {
        foreach ($wpdb->get_col($wpdb->prepare("SELECT local_ledger_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_code = %s", $po['po_code'])) as $lid) {
            $wpdb->delete($wpdb->prefix . 'local_ledger_item', ['local_ledger_id' => (int) $lid]);
            $wpdb->delete($wpdb->prefix . 'local_ledger', ['local_ledger_id' => (int) $lid]);
        }
        $wpdb->delete($H . '_item', ['po_id' => (int) $po['po_id']]);
        $wpdb->delete($H, ['po_id' => (int) $po['po_id']]);
    }
    return count($pos);
}
/** Handler AJAX cũ, y như trình duyệt gọi admin-ajax.php (nonce tmd_pos_nonce). */
function ajax($action, array $fields = []) {
    $res = TGS_POS_Ajax_Bridge::call($action, $fields, 'tmd_pos_nonce');
    return is_wp_error($res) ? ['ok' => false, 'status' => 0, 'data' => ['message' => $res->get_error_message()]] : ['ok' => $res['ok'], 'status' => $res['status'], 'data' => norm($res['data'])];
}

try {
    // ── Quyền ──────────────────────────────────────────────────────────────────────────────────────────────────────────────
    wp_set_current_user(0);
    [$st] = req('GET', '/stock-report');
    check('chưa đăng nhập → 401 (tồn kho)', $st === 401, (string) $st);
    [$st] = req('POST', '/adjustment-export', ['reason_key' => 'XSD1', 'items' => [['sku' => 'X', 'quantity' => 1]]]);
    check('chưa đăng nhập → 401 (tạo phiếu xuất điều chỉnh, không ghi)', $st === 401, (string) $st);
    wp_set_current_user(1);

    $today = current_time('Y-m-d');
    $from = gmdate('Y-m-d', strtotime($today) - 30 * DAY_IN_SECONDS);

    // ── Báo cáo tồn kho: REST = dịch vụ ──────────────────────────────────────────────────────────────────────────────────
    // [2026-12-04 Võ Hoàng] AJAX cũ tgs_pos_stock_report / tgs_pos_stock_moved_skus đã gỡ cùng màn PHP cũ — so thẳng với dịch vụ
    // mà AJAX cũ gọi (TGS_POS_Stock_Report_Service::get_rows, TGS_POS_BCTK_Sales_Service::moved_skus) (đóng góp)
    [$st, $d] = req('GET', '/stock-report');
    check('stock-report 200', $st === 200 && is_array($d['rows'] ?? null), $st . ' ' . wp_json_encode($d));
    $svc = norm(array_values((array) TGS_POS_Stock_Report_Service::get_rows(get_current_blog_id(), '')));
    check('stock-report = dịch vụ (mọi dòng, mọi cột)', ($d['rows'] ?? null) === $svc, 'rest ' . count($d['rows'] ?? []) . ' / dịch vụ ' . count($svc));
    echo '  (tồn kho: ' . count($d['rows'] ?? []) . " mã)\n";
    [$st, $d] = req('GET', '/stock-report/moved', null, ['from' => $from, 'to' => $today]);
    $svc = (array) TGS_POS_BCTK_Sales_Service::moved_skus($from, $today);
    check('stock-report/moved = dịch vụ', $st === 200 && (array) ($d['items'] ?? []) == $svc, wp_json_encode([$d, $svc]));

    // ── Sổ kho theo mặt hàng ────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/stock-ledger', null, ['from' => $from, 'to' => $today]);
    $a = ajax('tgs_pos_stock_ledger_report', ['from' => $from, 'to' => $today]);
    check('stock-ledger rows = AJAX cũ', $st === 200 && $a['ok'] && $d['rows'] === $a['data']['rows'], $st . ' rest ' . count($d['rows'] ?? []) . ' / ajax ' . count($a['data']['rows'] ?? []));
    [$st] = req('GET', '/stock-ledger', null, ['from' => '25-11-2026']);
    check('ngày sai khuôn → 400', $st === 400, (string) $st);
    $ledger_rows = $d['rows'] ?? [];
    echo '  (sổ kho 30 ngày: ' . count($ledger_rows) . " mã)\n";

    // ── Thẻ kho chi tiết ────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/stock-card', null, ['sku' => '', 'from' => $from, 'to' => $today]);
    $a = ajax('tgs_pos_stock_card_report', ['sku' => '', 'from' => $from, 'to' => $today]);
    check('thẻ kho thiếu mã → 422 cùng câu AJAX', $st === 422 && !$a['ok'] && msg($d) === $a['data']['message'], (string) $st);
    $card_sku = '';
    foreach ($ledger_rows as $row) { if ((float) $row['xuat_ban'] > 0 || (float) $row['nhap'] > 0) { $card_sku = (string) $row['sku']; break; } }
    if ($card_sku === '' && $ledger_rows) $card_sku = (string) $ledger_rows[0]['sku'];
    if ($card_sku !== '') {
        [$st, $d] = req('GET', '/stock-card', null, ['sku' => $card_sku, 'from' => $from, 'to' => $today]);
        $a = ajax('tgs_pos_stock_card_report', ['sku' => $card_sku, 'from' => $from, 'to' => $today]);
        $rest_card = $d; unset($rest_card['from'], $rest_card['to']);
        check("stock-card $card_sku = AJAX cũ", $st === 200 && $a['ok'] && $rest_card === $a['data'], $st);
        $doc_id = 0;
        foreach ($d['rows'] ?? [] as $row) { if ((int) $row['phieu_id'] > 0) { $doc_id = (int) $row['phieu_id']; break; } }
        if ($doc_id) {
            [$st, $doc] = req('GET', '/stock-card/doc/' . $doc_id);
            $a = ajax('tgs_pos_stock_card_doc', ['ledger_id' => $doc_id]);
            check('stock-card/doc = AJAX cũ', $st === 200 && $a['ok'] && $doc === $a['data'], $st);
        } else {
            echo "SKIP stock-card/doc: thẻ kho không có phiếu\n";
        }
        [$st, $s] = req('GET', '/stock-card/search', null, ['query' => $card_sku]);
        $a = ajax('tgs_pos_stock_card_search', ['query' => $card_sku, 'limit' => '15']);
        check('stock-card/search = AJAX cũ', $st === 200 && $a['ok'] && $s === $a['data'], $st . ' ' . wp_json_encode($s));
    } else {
        echo "SKIP stock-card: sổ kho 30 ngày trống\n";
    }
    [$st] = req('GET', '/stock-card/doc/999999999');
    check('phiếu không có → 404', $st === 404, (string) $st);

    // ── Phiếu xuất điều chỉnh: đọc ──────────────────────────────────────────────────────────────────────────────────────
    [$st, $ctx] = req('GET', '/adjustment-export/context');
    check('context 200 + lý do xuất', $st === 200 && !empty($ctx['reason_options']['XSD1']) && preg_match('/^DC/', (string) ($ctx['code_preview'] ?? '')), $st . ' ' . wp_json_encode($ctx));
    [$st, $list] = req('GET', '/adjustment-export', null, ['page' => 1]);
    $a = ajax('tgs_pos_adj_export_list_requests', ['page' => '1', 'column_filters' => '{}']);
    check('list = AJAX cũ', $st === 200 && $a['ok'] && $list === $a['data'], $st);
    [$st, $l2] = req('GET', '/adjustment-export', null, ['page' => 1, 'status' => 'da duyet']);
    $a = ajax('tgs_pos_adj_export_list_requests', ['page' => '1', 'column_filters' => wp_json_encode(['status' => 'da duyet'])]);
    check('list lọc cột Trạng thái = AJAX cũ', $st === 200 && $a['ok'] && $l2 === $a['data'], $st);
    if (!empty($list['rows'][0]['po_id'])) {
        $po = (int) $list['rows'][0]['po_id'];
        [$st, $det] = req('GET', '/adjustment-export/' . $po);
        $a = ajax('tgs_pos_adj_export_get_request_detail', ['po_id' => (string) $po]);
        check('detail = AJAX cũ', $st === 200 && $a['ok'] && $det === $a['data'], $st);
    }
    [$st, $e] = req('GET', '/adjustment-export/999999999');
    check('detail không có → lỗi, cùng câu AJAX', $st >= 400 && msg($e) === 'Không tìm thấy phiếu.', $st);
    [$st, $prods] = req('GET', '/adjustment-export/products', null, ['query' => '', 'limit' => 50]);
    $a = ajax('tgs_pos_adj_export_search_products', ['query' => '', 'limit' => '50']);
    check('products = AJAX cũ', $st === 200 && $a['ok'] && $prods === $a['data'], $st);

    // ── Phiếu xuất điều chỉnh: lỗi kiểm tra (không ghi) ───────────────────────────────────────────────────────────────
    [$st, $e] = req('POST', '/adjustment-export', ['reason_key' => 'XSD1', 'note' => '', 'items' => []]);
    $a = ajax('tgs_pos_adj_export_create_request', ['reason_key' => 'XSD1', 'note' => '', 'items' => '[]']);
    check('không có dòng → 422 cùng câu AJAX', $st === 422 && !$a['ok'] && msg($e) === $a['data']['message'], $st . ' ' . msg($e));

    $pick = null;
    foreach ($prods['rows'] ?? [] as $p) { if ((float) $p['qty'] >= 2) { $pick = $p; break; } }
    // Site local chưa có mã nào được xuất điều chỉnh (cờ HTsoft BIT1 / MHTID=5): tạm bật BIT1 cho một mã còn tồn, kiểm xong trả lại.
    $flag_restore = null;
    if (!$pick && !getenv('KHO_NO_WRITE') && class_exists('TGS_POS_Material_Policy') && TGS_POS_Material_Policy::has_htsoft_columns()) {
        global $wpdb;
        $ptable = TGS_POS_Material_Policy::product_table();
        foreach (TGS_POS_Stock_Report_Service::get_rows(get_current_blog_id()) as $row) {
            if ((float) $row['qty'] < 2) continue;
            $old = $wpdb->get_var($wpdb->prepare("SELECT global_product_htsoft_bit1 FROM {$ptable} WHERE global_product_sku = %s", $row['sku']));
            if ($old === null) continue;
            $wpdb->update($ptable, ['global_product_htsoft_bit1' => 1], ['global_product_sku' => $row['sku']]);
            $flag_restore = [$ptable, (string) $row['sku'], $old];
            [, $found] = req('GET', '/adjustment-export/products', null, ['query' => (string) $row['sku'], 'limit' => 20]);
            foreach ($found['rows'] ?? [] as $p) { if ($p['sku'] === (string) $row['sku'] && (float) $p['qty'] >= 2) { $pick = $p; break; } }
            if ($pick) { echo "  (tạm bật BIT1 cho mã {$row['sku']} để kiểm tạo phiếu)
"; break; }
            $wpdb->update($ptable, ['global_product_htsoft_bit1' => $old], ['global_product_sku' => $row['sku']]);
            $flag_restore = null;
        }
    }
    if ($pick) {
        $over = [['sku' => $pick['sku'], 'name' => $pick['name'], 'unit' => $pick['unit'], 'unit_ratio' => 1, 'quantity' => (float) $pick['qty'] + 1000]];
        [$st, $e] = req('POST', '/adjustment-export', ['reason_key' => 'XSD1', 'note' => '', 'items' => $over]);
        $a = ajax('tgs_pos_adj_export_create_request', ['reason_key' => 'XSD1', 'note' => '', 'items' => wp_json_encode($over)]);
        check('vượt tồn → 422 cùng câu AJAX', $st === 422 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    }

    // ── Phiếu xuất điều chỉnh: tạo 1 phiếu qua REST + 1 qua AJAX cũ, so các bảng bị ghi rồi xoá ─────────────────────────
    if (getenv('KHO_NO_WRITE')) {
        echo "SKIP tạo phiếu: KHO_NO_WRITE=1\n";
    } elseif (!$pick) {
        echo "SKIP tạo phiếu: không có mã được xuất điều chỉnh còn tồn >= 2\n";
    } else {
        global $wpdb;
        $sku = (string) $pick['sku'];
        $base_unit = (string) $pick['unit'];
        $items = [['sku' => $sku, 'name' => $pick['name'], 'unit' => $base_unit, 'unit_ratio' => 1, 'quantity' => 1]];
        $note = KHO_TEST_NOTE . ' ' . gmdate('His');
        $qty0 = TGS_POS_Stock_Report_Service::local_qty_for_skus([$sku])[$sku] ?? 0;
        $created = [];

        [$st, $r1] = req('POST', '/adjustment-export', ['reason_key' => 'XMKT1', 'note' => $note, 'items' => $items]);
        check('REST tạo phiếu 200', $st === 200 && !empty($r1['po_id']) && !empty($r1['export_ledger_id']), $st . ' ' . wp_json_encode($r1));
        if (!empty($r1['po_id'])) $created[] = $r1;
        $qty1 = TGS_POS_Stock_Report_Service::local_qty_for_skus([$sku])[$sku] ?? 0;
        check('REST: tồn sổ kho trừ đúng 1', abs(($qty0 - $qty1) - 1) < 0.0001, "$qty0 → $qty1");

        $a = ajax('tgs_pos_adj_export_create_request', ['reason_key' => 'XMKT1', 'note' => $note, 'items' => wp_json_encode($items)]);
        check('AJAX cũ tạo phiếu', $a['ok'] && !empty($a['data']['po_id']), wp_json_encode($a));
        if ($a['ok']) $created[] = $a['data'];
        $qty2 = TGS_POS_Stock_Report_Service::local_qty_for_skus([$sku])[$sku] ?? 0;
        check('AJAX: tồn sổ kho trừ đúng 1', abs(($qty1 - $qty2) - 1) < 0.0001, "$qty1 → $qty2");
        check('câu báo thành công giống nhau', count($created) === 2 && $created[0]['message'] === $created[1]['message']);

        if (count($created) === 2) {
            $H = $wpdb->base_prefix . 'global_po_adjustment';
            $HI = $wpdb->base_prefix . 'global_po_adjustment_item';
            $L = $wpdb->prefix . 'local_ledger';
            $LI = $wpdb->prefix . 'local_ledger_item';
            $snap = static function ($res) use ($wpdb, $H, $HI, $L, $LI) {
                $h = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$H} WHERE po_id = %d", $res['po_id']), ARRAY_A);
                $hi = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$HI} WHERE po_id = %d ORDER BY item_id", $res['po_id']), ARRAY_A);
                $l = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$L} WHERE local_ledger_id = %d", $res['export_ledger_id']), ARRAY_A);
                $li = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$LI} WHERE local_ledger_id = %d ORDER BY local_ledger_item_id", $res['export_ledger_id']), ARRAY_A);
                // Bỏ cột khác nhau tự nhiên giữa 2 phiếu (id, mã, giờ); mã phiếu thay bằng dấu chỗ để so phần còn lại của ghi chú.
                $code = (string) $res['po_code'];
                foreach (['po_id', 'po_code', 'created_at', 'updated_at'] as $k) unset($h[$k]);
                foreach ($hi as &$x) { unset($x['item_id'], $x['po_id'], $x['created_at']); } unset($x);
                foreach (['local_ledger_id', 'local_ledger_item_id', 'created_at', 'updated_at'] as $k) unset($l[$k]);
                $l = json_decode(str_replace($code, '<CODE>', wp_json_encode($l)), true);
                foreach ($li as &$x) {
                    $meta = json_decode((string) $x['local_ledger_item_meta'], true) ?: [];
                    unset($meta['adjustment_po_id'], $meta['adjustment_po_code']);
                    $x['local_ledger_item_meta'] = $meta;
                    unset($x['local_ledger_item_id'], $x['local_ledger_id'], $x['created_at'], $x['updated_at']);
                } unset($x);
                return ['header' => $h, 'header_items' => $hi, 'ledger' => $l, 'ledger_items' => $li];
            };
            $s1 = $snap($created[0]);
            $s2 = $snap($created[1]);
            check('phiếu PO adjustment REST = AJAX (mọi cột trừ id/mã/giờ)', $s1['header'] === $s2['header'] && $s1['header']['status'] === 'approved' && $s1['header']['intent'] === 'shop_adjustment_export', wp_json_encode([$s1['header'], $s2['header']]));
            // Hai phiếu xuất liên tiếp. Phiếu sau phải lưu tồn sau khi phiếu trước đã trừ một đơn vị.
            $rest_items = $s1['header_items'];
            $ajax_items = $s2['header_items'];
            check('tồn trên mỗi phiếu khớp tồn ngay trước khi xuất',
                is_numeric($rest_items[0]['current_stock'] ?? null) && is_numeric($ajax_items[0]['current_stock'] ?? null)
                && abs((float) $rest_items[0]['current_stock'] - $qty0) < 0.0001
                && abs((float) $ajax_items[0]['current_stock'] - $qty1) < 0.0001);
            unset($rest_items[0]['current_stock'], $ajax_items[0]['current_stock']);
            check('dòng PO adjustment REST = AJAX', $rest_items === $ajax_items && count($rest_items) === 1, wp_json_encode([$rest_items, $ajax_items]));
            check('phiếu xuất local_ledger REST = AJAX', $s1['ledger'] === $s2['ledger'] && (int) $s1['ledger']['local_ledger_approver_status'] === 1, wp_json_encode([$s1['ledger'], $s2['ledger']]));
            check('dòng xuất local_ledger_item REST = AJAX', $s1['ledger_items'] === $s2['ledger_items'] && count($s1['ledger_items']) === 1, wp_json_encode([$s1['ledger_items'], $s2['ledger_items']]));
            check('ghi chú giữ mã lý do XMKT1', strpos((string) $wpdb->get_var($wpdb->prepare("SELECT note FROM {$H} WHERE po_id = %d", $created[0]['po_id'])), '[TGS_POS_ADJUSTMENT_EXPORT_REASON:XMKT1]') === 0);

            [$st, $det] = req('GET', '/adjustment-export/' . (int) $created[0]['po_id']);
            check('detail phiếu vừa tạo: lý do + ghi chú + ĐVT', $st === 200 && $det['header']['export_reason_key'] === 'XMKT1' && $det['header']['note'] === $note && ($det['items'][0]['unit'] ?? '') === $base_unit, wp_json_encode($det));
        }

        kho_cleanup();
        $qty3 = TGS_POS_Stock_Report_Service::local_qty_for_skus([$sku])[$sku] ?? 0;
        check('dọn xong: tồn về như cũ', abs($qty3 - $qty0) < 0.0001, "$qty0 → $qty3");
    }
} catch (Throwable $t) {
    check('không ném lỗi', false, get_class($t) . ': ' . $t->getMessage() . ' @' . $t->getFile() . ':' . $t->getLine());
} finally {
    if (!getenv('KHO_NO_WRITE') && ($n = kho_cleanup())) echo "  (dọn sót $n phiếu kiểm)
";
    if (!empty($flag_restore)) {
        global $wpdb;
        $wpdb->update($flag_restore[0], ['global_product_htsoft_bit1' => $flag_restore[2]], ['global_product_sku' => $flag_restore[1]]);
        echo "  (đã trả cờ BIT1 của mã {$flag_restore[1]} về {$flag_restore[2]})
";
    }
}

while (ob_get_level() > 0) ob_end_flush();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
