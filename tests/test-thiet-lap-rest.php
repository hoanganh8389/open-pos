<?php
// [2026-11-25 Võ Hoàng] Kiểm REST màn Thiết lập React (TGS_POS_Thiet_Lap_Rest) khớp AJAX cũ trên DB local (đóng góp)
/**
 * Kiểm REST tgs-pos/v1: stock-max/* (đăng ký max hàng có sẵn + hàng mới) và shelf-layout/* (sắp xếp kệ kiểm kho).
 *
 * Cách kiểm "giống AJAX cũ": cùng tham số, gọi REST và gọi handler AJAX cũ (do_action('wp_ajax_…') qua TGS_POS_Ajax_Bridge — đúng
 * hàm trang cũ gọi) rồi so nguyên dữ liệu. Phần ghi: chạy cùng một chuỗi thao tác (tạo → shop sửa → kho rà soát → duyệt → áp dụng)
 * trên 1 phiếu tạo qua REST và 1 phiếu tạo qua AJAX cũ, so các bảng bị ghi (wp_global_stock_max_existing_*, wp_global_sku_stock_config);
 * xong thì XOÁ hẳn phiếu kiểm và trả cấu hình max / option kệ về như cũ. Chỉ chạy trên site local (LocalWP).
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-thiet-lap-rest.php
 * Chạy được cả từ worktree: lớp REST mới chưa có ở bản plugin đang bật thì nạp từ thư mục chứa tệp này.
 * Biến môi trường: WP_HOST (mặc định thegioisua.local), WP_BLOG (mặc định 2), TL_NO_WRITE=1 để bỏ phần ghi.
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
    'TGS_POS_Thiet_Lap_Rest' => 'includes/class-tgs-pos-thiet-lap-rest.php',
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
function msg($d) { return $d instanceof WP_Error ? $d->get_error_message() : (string) ($d['message'] ?? ''); }
/** Handler AJAX cũ, y như trình duyệt gọi admin-ajax.php (nonce tmd_pos_nonce). */
function ajax($action, array $fields = []) {
    $res = TGS_POS_Ajax_Bridge::call($action, $fields, 'tmd_pos_nonce');
    return is_wp_error($res) ? ['ok' => false, 'status' => 0, 'data' => ['message' => $res->get_error_message()]] : ['ok' => $res['ok'], 'status' => $res['status'], 'data' => norm($res['data'])];
}

const TL_TEST_NOTE = 'Kiểm tự động REST thiết lập';
/** Xoá hẳn phiếu đăng ký max (hàng có sẵn) do bài kiểm tạo (nhận theo ghi chú) — kể cả phiếu sót từ lần chạy hỏng. */
function tl_cleanup() {
    global $wpdb;
    $R = TGS_POS_Stock_Max_Helper::table('existing_request');
    $ids = $wpdb->get_col($wpdb->prepare("SELECT request_id FROM {$R} WHERE note LIKE %s", '%' . $wpdb->esc_like(TL_TEST_NOTE) . '%')) ?: [];
    foreach ($ids as $id) {
        $wpdb->delete(TGS_POS_Stock_Max_Helper::table('existing_item'), ['request_id' => (int) $id]);
        $wpdb->delete(TGS_POS_Stock_Max_Helper::table('existing_log'), ['request_id' => (int) $id]);
        $wpdb->delete($R, ['request_id' => (int) $id]);
    }
    return count($ids);
}

$cfg_backup = null; $cfg_skus = [];
$shelf_backup = null;
try {
    // ── Quyền ──────────────────────────────────────────────────────────────────────────────────────────────────────────────
    wp_set_current_user(0);
    [$st] = req('GET', '/stock-max/existing');
    check('chưa đăng nhập → 401 (danh sách phiếu max)', $st === 401, (string) $st);
    [$st] = req('POST', '/stock-max/existing', ['items' => [['product_sku' => 'X', 'proposed_max_qty' => 1]]]);
    check('chưa đăng nhập → 401 (tạo phiếu, không ghi)', $st === 401, (string) $st);
    [$st] = req('POST', '/shelf-layout', ['shelves' => []]);
    check('chưa đăng nhập → 401 (lưu kệ, không ghi)', $st === 401, (string) $st);
    wp_set_current_user(1);

    // ── Bối cảnh ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $ctx] = req('GET', '/stock-max/context');
    $is_wh = TGS_POS_Stock_Max_Helper::is_warehouse_blog(get_current_blog_id());
    check('context = phép tính của template cũ', $st === 200 && $ctx['blog_id'] === get_current_blog_id() && $ctx['is_warehouse'] === $is_wh && $ctx['blog_name'] === TGS_POS_Stock_Max_Helper::current_blog_name(), wp_json_encode($ctx));
    $mode = $is_wh ? 'warehouse' : 'shop';

    // ── Hàng có sẵn: đọc ─────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/stock-max/existing');
    $a = ajax('tgs_pos_smr_existing_list_requests', ['mode' => $mode, 'status' => '', 'search' => '']);
    check('existing list = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st . ' ' . wp_json_encode([$d, $a]));
    [$st, $d] = req('GET', '/stock-max/existing', null, ['status' => 'submitted', 'search' => 'abc']);
    $a = ajax('tgs_pos_smr_existing_list_requests', ['mode' => $mode, 'status' => 'submitted', 'search' => 'abc']);
    check('existing list lọc trạng thái + tìm = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st);

    [$st, $prods] = req('GET', '/stock-max/existing/products', null, ['search' => 'sua']);
    $a = ajax('tgs_pos_smr_existing_products', ['all' => '0', 'search' => 'sua']);
    check('existing products (tìm) = AJAX cũ', $st === 200 && $a['ok'] && $prods === $a['data'], $st . ' ' . count($prods['items'] ?? []));
    [$st, $all] = req('GET', '/stock-max/existing/products', null, ['all' => 1]);
    $a = ajax('tgs_pos_smr_existing_products', ['all' => '1', 'search' => '']);
    check('existing products (toàn bộ) = AJAX cũ', $st === 200 && $a['ok'] && $all === $a['data'], $st . ' ' . count($all['items'] ?? []));
    echo '  (toàn bộ sản phẩm: ' . count($all['items'] ?? []) . " mã)\n";

    $skus = array_slice(array_column($all['items'] ?? [], 'product_sku'), 0, 300);
    [$st, $d] = req('POST', '/stock-max/sell-speed', ['skus' => $skus]);
    $a = ajax('tgs_pos_smr_sell_speed', ['skus_json' => wp_json_encode($skus)]);
    check('sell-speed = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st . ' ' . wp_json_encode($d));
    if ($skus) {
        [$st, $d] = req('GET', '/stock-max/sell-speed/detail', null, ['sku' => $skus[0]]);
        $a = ajax('tgs_pos_smr_sell_speed_detail', ['product_sku' => $skus[0]]);
        check('sell-speed/detail = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st);
    }

    [$st, $e] = req('GET', '/stock-max/existing/999999999');
    $a = ajax('tgs_pos_smr_existing_get_request', ['request_id' => '999999999']);
    check('phiếu không có → 404 cùng câu AJAX', $st === 404 && !$a['ok'] && msg($e) === $a['data']['message'], $st . ' ' . msg($e));

    // ── Hàng có sẵn: lỗi kiểm tra (không ghi) ───────────────────────────────────────────────────────────────────────────
    [$st, $e] = req('POST', '/stock-max/existing', ['request_title' => '', 'note' => '', 'items' => []]);
    $a = ajax('tgs_pos_smr_existing_create_request', ['request_title' => '', 'note' => '', 'items_json' => '[]']);
    check('tạo phiếu không dòng → 400 cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], $st . ' ' . msg($e));
    $bad = [['product_sku' => '__khong_co_ma__', 'proposed_max_qty' => 5]];
    [$st, $e] = req('POST', '/stock-max/existing', ['items' => $bad]);
    $a = ajax('tgs_pos_smr_existing_create_request', ['items_json' => wp_json_encode($bad)]);
    check('SKU không có → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));

    // ── Hàng có sẵn: ghi — cùng chuỗi thao tác qua REST và qua AJAX cũ, so bảng ──────────────────────────────────────────
    $pick = array_slice($all['items'] ?? [], 0, 2);
    if (getenv('TL_NO_WRITE')) {
        echo "SKIP ghi phiếu max: TL_NO_WRITE=1\n";
    } elseif (count($pick) < 2) {
        echo "SKIP ghi phiếu max: danh mục chưa có 2 mã\n";
    } else {
        global $wpdb;
        $CFG = $wpdb->base_prefix . 'global_sku_stock_config';
        $cfg_skus = array_column($pick, 'product_sku');
        $ph = implode(',', array_fill(0, count($cfg_skus), '%s'));
        $cfg_backup = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$CFG} WHERE blog_id = %d AND product_sku IN ({$ph})", get_current_blog_id(), ...$cfg_skus), ARRAY_A) ?: [];
        $items = [];
        foreach ($pick as $i => $p) {
            $items[] = ['product_sku' => $p['product_sku'], 'proposed_max_qty' => (float) $p['current_max_qty'] + 7 + $i, 'shop_note' => 'dòng ' . ($i + 1)];
        }
        $note = TL_TEST_NOTE . ' ' . gmdate('His');
        $title = 'Phiếu kiểm REST';

        // Chuỗi thao tác của trang cũ; $via = 'rest' | 'ajax'.
        $flow = static function ($via) use ($items, $note, $title) {
            $out = [];
            if ($via === 'rest') {
                [$st, $c] = req('POST', '/stock-max/existing', ['request_title' => $title, 'note' => $note, 'items' => $items]);
                $id = (int) ($c['request_id'] ?? 0);
                $out['create'] = $st === 200 && $id > 0;
            } else {
                $c = ajax('tgs_pos_smr_existing_create_request', ['request_title' => $title, 'note' => $note, 'items_json' => wp_json_encode($items)]);
                $id = (int) ($c['data']['request_id'] ?? 0);
                $out['create'] = $c['ok'] && $id > 0;
            }
            $out['id'] = $id;
            if (!$id) return $out;
            // shop sửa: đổi max dòng 2 + ghi chú
            $edit = $items;
            $edit[1]['proposed_max_qty'] += 3;
            $edit[1]['shop_note'] = 'shop sửa';
            if ($via === 'rest') {
                [$s1] = req('POST', "/stock-max/existing/$id/save", ['request_title' => $title, 'note' => $note . ' (sửa)', 'items' => $edit]);
                // dòng đã bị xoá + chèn lại khi lưu → lấy lại item_id
                $review = array_map(static function ($it, $k) { return ['item_id' => (int) $it['item_id'], 'warehouse_max_qty' => $k === 0 ? '' : (string) ((float) $it['proposed_max_qty'] + 1), 'warehouse_note' => 'kho ' . $k]; }, TGS_POS_Stock_Max_Repository::get_request($id)['items'], [0, 1]);
                [$s2] = req('POST', "/stock-max/existing/$id/review", ['warehouse_note' => 'kho rà soát', 'items' => $review]);
                [$s3] = req('POST', "/stock-max/existing/$id/status", ['status' => 'approved']);
                [$s4, $ap] = req('POST', "/stock-max/existing/$id/apply");
                $out['steps'] = [$s1, $s2, $s3, $s4];
                $out['applied'] = $ap['applied_count'] ?? null;
            } else {
                $s1 = ajax('tgs_pos_smr_existing_save_request', ['request_id' => (string) $id, 'request_title' => $title, 'note' => $note . ' (sửa)', 'items_json' => wp_json_encode($edit)]);
                $review = array_map(static function ($it, $k) { return ['item_id' => (int) $it['item_id'], 'warehouse_max_qty' => $k === 0 ? '' : (string) ((float) $it['proposed_max_qty'] + 1), 'warehouse_note' => 'kho ' . $k]; }, TGS_POS_Stock_Max_Repository::get_request($id)['items'], [0, 1]);
                $s2 = ajax('tgs_pos_smr_existing_save_warehouse_review', ['request_id' => (string) $id, 'warehouse_note' => 'kho rà soát', 'items_json' => wp_json_encode($review)]);
                $s3 = ajax('tgs_pos_smr_existing_update_status', ['request_id' => (string) $id, 'status' => 'approved']);
                $s4 = ajax('tgs_pos_smr_existing_apply_request', ['request_id' => (string) $id]);
                $out['steps'] = [$s1['ok'] ? 200 : 400, $s2['ok'] ? 200 : 400, $s3['ok'] ? 200 : 400, $s4['ok'] ? 200 : 400];
                $out['applied'] = $s4['data']['applied_count'] ?? null;
            }
            return $out;
        };
        $snap = static function ($id) use ($wpdb) {
            $R = TGS_POS_Stock_Max_Helper::table('existing_request');
            $I = TGS_POS_Stock_Max_Helper::table('existing_item');
            $L = TGS_POS_Stock_Max_Helper::table('existing_log');
            $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$R} WHERE request_id = %d", $id), ARRAY_A);
            $code = (string) $r['request_code'];
            foreach (['request_id', 'request_code', 'created_at', 'updated_at', 'submitted_at', 'approved_at', 'applied_at', 'cancelled_at'] as $k) unset($r[$k]);
            $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$I} WHERE request_id = %d ORDER BY item_order", $id), ARRAY_A) ?: [];
            foreach ($items as &$x) { unset($x['item_id'], $x['request_id'], $x['created_at'], $x['updated_at']); } unset($x);
            $logs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$L} WHERE request_id = %d ORDER BY log_id", $id), ARRAY_A) ?: [];
            foreach ($logs as &$x) {
                unset($x['log_id'], $x['request_id'], $x['created_at']);
                $x = json_decode(preg_replace('/(item_id\\\\*"):\d+/', '$1:0',str_replace($code, '<CODE>', wp_json_encode($x))), true);
            } unset($x);
            return ['request' => $r, 'items' => $items, 'logs' => $logs, 'code' => $code];
        };
        $cfg_of = static function () use ($wpdb, $CFG, $cfg_skus, $ph) {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT product_sku, product_name, blog_id, site_type, blog_name_cache, min_qty, max_qty, is_active, config_note FROM {$CFG} WHERE blog_id = %d AND product_sku IN ({$ph}) ORDER BY product_sku", get_current_blog_id(), ...$cfg_skus), ARRAY_A) ?: [];
            return $rows;
        };

        $restore_cfg = static function () use ($wpdb, $CFG, $cfg_skus, $cfg_backup) {
            foreach ($cfg_skus as $sku) $wpdb->delete($CFG, ['blog_id' => get_current_blog_id(), 'product_sku' => $sku]);
            foreach ((array) $cfg_backup as $row) $wpdb->insert($CFG, $row);
        };
        $f1 = $flow('rest');
        check('REST: tạo → sửa → rà soát → duyệt → áp dụng đều 200', $f1['create'] && ($f1['steps'] ?? []) === [200, 200, 200, 200] && (int) $f1['applied'] === 2, wp_json_encode($f1));
        $cfg1 = $f1['id'] ? $cfg_of() : [];
        // Trả cấu hình max về như trước để chuỗi AJAX cũ chạy trên đúng dữ liệu xuất phát như chuỗi REST.
        $restore_cfg();
        $f2 = $flow('ajax');
        check('AJAX cũ: cùng chuỗi thao tác thành công', $f2['create'] && ($f2['steps'] ?? []) === [200, 200, 200, 200] && (int) $f2['applied'] === 2, wp_json_encode($f2));
        $cfg2 = $f2['id'] ? $cfg_of() : [];

        if ($f1['id'] && $f2['id']) {
            [$st, $g] = req('GET', '/stock-max/existing/' . $f1['id']);
            $a = ajax('tgs_pos_smr_existing_get_request', ['request_id' => (string) $f1['id']]);
            check('get phiếu = AJAX cũ', $st === 200 && $a['ok'] && $g === $a['data'] && $g['request']['status'] === 'applied', $st);
            $s1 = $snap($f1['id']);
            $s2 = $snap($f2['id']);
            check('phiếu (request) REST = AJAX (trừ id/mã/giờ)', $s1['request'] === $s2['request'], wp_json_encode([$s1['request'], $s2['request']]));
            check('dòng phiếu REST = AJAX', $s1['items'] === $s2['items'] && count($s1['items']) === 2, wp_json_encode([$s1['items'], $s2['items']]));
            check('nhật ký phiếu REST = AJAX', $s1['logs'] === $s2['logs'] && count($s1['logs']) === 5, wp_json_encode([$s1['logs'], $s2['logs']]));
            // Cấu hình max sau áp dụng: giống nhau trừ ghi chú (mang mã phiếu).
            $strip = static function ($rows, $code) { return array_map(static function ($r) use ($code) { $r['config_note'] = str_replace($code, '<CODE>', $r['config_note']); return $r; }, $rows); };
            check('cấu hình max (global_sku_stock_config) REST = AJAX', count($cfg1) === 2 && $strip($cfg1, $s1['code']) === $strip($cfg2, $s2['code']), wp_json_encode([$cfg1, $cfg2]));
            $want = (float) $items[1]['proposed_max_qty'] + 3 + 1;
            check('áp dụng lấy max kho chốt (dòng 2) / max shop đề xuất (dòng 1)', abs((float) $cfg1[array_search($cfg_skus[1], array_column($cfg1, 'product_sku'), true)]['max_qty'] - $want) < 0.0001, wp_json_encode($cfg1));

            [$st, $e] = req('POST', '/stock-max/existing/' . $f1['id'] . '/status', ['status' => 'cancelled']);
            $a = ajax('tgs_pos_smr_existing_update_status', ['request_id' => (string) $f2['id'], 'status' => 'cancelled']);
            check('phiếu đã áp dụng không huỷ được — cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
        }
    }

    // ── Hàng mới: đọc + lỗi kiểm tra (không ghi) ──────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/stock-max/new');
    $a = ajax('tgs_pos_smr_list_requests', ['mode' => $mode, 'status' => '', 'search' => '']);
    check('new list = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st);
    // Handler cũ tgs_pos_smr_payload_shops / create_request (khi có sản phẩm hợp lệ) gọi TGS_POS_Stock_Max_Helper::real_target_sites()
    // — hàm này KHÔNG có trong mã (trang cũ hỏng ở đây). REST phải trả lỗi 500 gọn, không lỗi PHP; có hàm thì so với AJAX cũ.
    $legacy_broken = !method_exists('TGS_POS_Stock_Max_Helper', 'real_target_sites');
    [$st, $d] = req('GET', '/stock-max/new/shops');
    if ($legacy_broken) {
        check('new shops: handler cũ hỏng (thiếu real_target_sites) → REST 500 gọn', $st === 500 && strpos(msg($d), 'real_target_sites') !== false, $st . ' ' . msg($d));
    } else {
        $a = ajax('tgs_pos_smr_payload_shops');
        check('new shops = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st);
    }
    [$st, $d] = req('GET', '/stock-max/new/global-products', null, ['keyword' => 'sua']);
    $a = ajax('tgs_pos_smr_search_global_products', ['keyword' => 'sua']);
    check('new global-products = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st . ' ' . count($d['items'] ?? []));
    [$st, $e] = req('POST', '/stock-max/new', ['products' => [], 'shop_ids' => []]);
    $a = ajax('tgs_pos_smr_create_request', ['products_json' => '[]', 'shop_ids_json' => '[]']);
    check('new tạo phiếu không sản phẩm → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    $np = [['product_name' => 'Hàng kiểm', 'thumbnail_url' => '', 'suggested_price' => '0']];
    [$st, $e] = req('POST', '/stock-max/new', ['products' => $np, 'shop_ids' => []]);
    $a = ajax('tgs_pos_smr_create_request', ['products_json' => wp_json_encode($np), 'shop_ids_json' => '[]']);
    check('new tạo phiếu thiếu ảnh → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    $np[0]['thumbnail_url'] = 'https://example.com/a.png';
    [$st, $e] = req('POST', '/stock-max/new', ['products' => $np, 'shop_ids' => [999999]]);
    if ($legacy_broken) {
        check('new tạo phiếu: handler cũ hỏng (thiếu real_target_sites) → REST 500 gọn, không ghi', $st === 500 && strpos(msg($e), 'real_target_sites') !== false, $st . ' ' . msg($e));
    } else {
        $a = ajax('tgs_pos_smr_create_request', ['products_json' => wp_json_encode($np), 'shop_ids_json' => '[999999]']);
        check('new tạo phiếu không shop con → cùng câu AJAX (không ghi)', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    }
    [$st, $e] = req('GET', '/stock-max/new/999999999');
    $a = ajax('tgs_pos_smr_get_request', ['request_id' => '999999999']);
    check('new phiếu không có → 404 cùng câu AJAX', $st === 404 && !$a['ok'] && msg($e) === $a['data']['message'], $st);
    [$st, $e] = req('POST', '/stock-max/new/999999999/status', ['status' => 'approved']);
    $a = ajax('tgs_pos_smr_update_status', ['request_id' => '999999999', 'status' => 'approved']);
    check('new đổi trạng thái phiếu không có → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    [$st, $e] = req('DELETE', '/stock-max/new/999999999/items/1');
    $a = ajax('tgs_pos_smr_delete_item', ['request_id' => '999999999', 'request_item_id' => '1']);
    check('new xoá dòng phiếu không có → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    [$st, $e] = req('POST', '/stock-max/new/999999999/cell', ['request_item_id' => 1, 'request_shop_id' => 1, 'max_qty' => '-1']);
    $a = ajax('tgs_pos_smr_save_cell', ['request_id' => '999999999', 'request_item_id' => '1', 'request_shop_id' => '1', 'max_qty' => '-1', 'note' => '', 'source' => 'shop']);
    check('new ô max âm → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    [$st, $e] = req('POST', '/stock-max/new/999999999/apply');
    $a = ajax('tgs_pos_smr_apply_request', ['request_id' => '999999999']);
    check('new áp dụng phiếu không có → cùng câu AJAX', $st === 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));

    // ── Kệ kiểm kho ──────────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/shelf-layout');
    $a = ajax('tgs_pos_shelf_layout_get');
    check('shelf-layout get = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st);
    [$st, $d] = req('GET', '/shelf-layout/sources');
    $a = ajax('tgs_pos_shelf_layout_sources');
    check('shelf-layout sources = AJAX cũ', $st === 200 && $a['ok'] && $d === $a['data'], $st);
    [$st, $e] = req('GET', '/shelf-layout/from/999999');
    $a = ajax('tgs_pos_shelf_layout_from', ['blog_id' => '999999']);
    check('shelf-layout from shop không có → cùng câu AJAX', $st >= 400 && !$a['ok'] && msg($e) === $a['data']['message'], msg($e));
    if (!is_multisite()) {
        check('single site rejects cross-shop shelf requests', $st >= 400 && msg($e) === 'Shop không hợp lệ.', $st);
    }
    foreach (is_multisite() ? get_sites(['number' => 20]) : [] as $site) {
        if ((int) $site->blog_id === get_current_blog_id()) continue;
        [$st, $d] = req('GET', '/shelf-layout/from/' . $site->blog_id);
        $a = ajax('tgs_pos_shelf_layout_from', ['blog_id' => (string) $site->blog_id]);
        check('shelf-layout from shop ' . $site->blog_id . ' = AJAX cũ', $st === 200 ? ($a['ok'] && $d === $a['data']) : (!$a['ok'] && msg($d) === $a['data']['message']), $st . ' ' . msg($d));
        break;
    }

    if (getenv('TL_NO_WRITE')) {
        echo "SKIP lưu kệ: TL_NO_WRITE=1\n";
    } else {
        $shelf_backup = ['option' => get_option('tgs_pos_shelf_layout', null), 'index' => get_site_option('tgs_pos_shelf_layout_index', null)];
        $layout = [
            ['name' => '  Kệ sữa bột <b>A</b>  ', 'skus' => ['SKU-A1', 'SKU-A2', 'SKU-A1', '']],
            ['name' => '', 'skus' => ['SKU-B1']],
            ['name' => 'Kệ rỗng', 'skus' => []],
        ];
        $a = ajax('tgs_pos_shelf_layout_save', ['shelves' => wp_json_encode($layout)]);
        $opt_ajax = get_option('tgs_pos_shelf_layout');
        $idx_ajax = (get_site_option('tgs_pos_shelf_layout_index') ?: [])[get_current_blog_id()] ?? null;
        [$st, $d] = req('POST', '/shelf-layout', ['shelves' => $layout]);
        $opt_rest = get_option('tgs_pos_shelf_layout');
        $idx_rest = (get_site_option('tgs_pos_shelf_layout_index') ?: [])[get_current_blog_id()] ?? null;
        $no_time = static function ($v) { if (is_array($v)) unset($v['updated_at']); return $v; };
        check('lưu kệ REST 200 + câu báo = AJAX', $st === 200 && $a['ok'] && $d['message'] === $a['data']['message'] && $d['shelves'] === $a['data']['shelves'], wp_json_encode([$d, $a]));
        check('option tgs_pos_shelf_layout REST = AJAX (chuẩn hoá tên, bỏ trùng, bỏ kệ rỗng)', $no_time($opt_rest) === $no_time($opt_ajax) && count($opt_rest['shelves']) === 2 && $opt_rest['shelves'][0]['name'] === 'Kệ sữa bột A' && $opt_rest['shelves'][1]['name'] === 'Kệ 2', wp_json_encode([$opt_rest, $opt_ajax]));
        check('chỉ mục shop tham khảo REST = AJAX', $no_time($idx_rest) === $no_time($idx_ajax) && (int) $idx_rest['count'] === 3, wp_json_encode([$idx_rest, $idx_ajax]));
        [$st, $d] = req('POST', '/shelf-layout', ['shelves' => []]);
        check('lưu rỗng = xoá cấu hình (như AJAX cũ)', $st === 200 && $d['message'] === 'Đã xoá cấu hình kệ.' && get_option('tgs_pos_shelf_layout', null) === null, wp_json_encode($d));
    }
} catch (Throwable $t) {
    check('không ném lỗi', false, get_class($t) . ': ' . $t->getMessage() . ' @' . $t->getFile() . ':' . $t->getLine());
} finally {
    if (!getenv('TL_NO_WRITE')) {
        global $wpdb;
        if (($n = tl_cleanup())) echo "  (đã xoá $n phiếu kiểm)\n";
        if ($cfg_skus) {
            $CFG = $wpdb->base_prefix . 'global_sku_stock_config';
            foreach ($cfg_skus as $sku) $wpdb->delete($CFG, ['blog_id' => get_current_blog_id(), 'product_sku' => $sku]);
            foreach ((array) $cfg_backup as $row) $wpdb->insert($CFG, $row);
            echo '  (đã trả cấu hình max của ' . count($cfg_skus) . " mã về như cũ)\n";
        }
        if ($shelf_backup !== null) {
            if ($shelf_backup['option'] === null) delete_option('tgs_pos_shelf_layout'); else update_option('tgs_pos_shelf_layout', $shelf_backup['option'], false);
            if ($shelf_backup['index'] === null) delete_site_option('tgs_pos_shelf_layout_index'); else update_site_option('tgs_pos_shelf_layout_index', $shelf_backup['index']);
            echo "  (đã trả cấu hình kệ về như cũ)\n";
        }
    }
}

while (ob_get_level() > 0) ob_end_flush();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
