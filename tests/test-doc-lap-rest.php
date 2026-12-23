<?php
// [2026-12-23 Nguyễn Văn Thủy] G3 — kiểm API đọc ở WP cùng hợp đồng /pos/* của kế toán (đóng góp)
/**
 * Kiểm TGS_POS_Doc_Lap_Rest (GET /tgs-pos/v1/pos/{bootstrap, catalog/snapshot, catalog/search, stock, customers}) trên WordPress
 * multisite TẠM (site 2 = shop thử, site 3 = shop khác). KHÔNG chạy trên site thật: bài kiểm ghi dòng thử G3T-* vào bảng mạng / sổ của
 * shop rồi xoá ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 [G3_OUT=<thư mục ghi JSON phản hồi>] php <WP>/wp-content/plugins/tgs_pos/tests/test-doc-lap-rest.php
 *   G3_TSM_OFF=1 …  → chạy với tsm (tgs_shop_management) TẮT (lọc danh sách plugin trước khi WP nạp): API vẫn trả lời bằng bảng dự phòng.
 *
 * Kiểm:
 *  - hàm thuần: to_product (luật toProducts của kế toán), thuế, danh sách mã, SĐT, loại hình thức TT, khuôn lỗi { ok:false, error };
 *  - dữ liệu: 6 mặt hàng chép từ phản hồi kế toán local-staging (react/src/api/inbound/__fixtures__/catalog-local-staging.json), ghi vào
 *    bảng mạng đúng cách cầu nối ghi (mặt hàng, Bảng gốc, bảng giá) → snapshot WP trả ĐÚNG các trường của kế toán (giá, thuế, ĐVT, tỉ lệ,
 *    ĐVT mặc định, biến thể, gửi thuế, itemId, nhóm, mã vạch);
 *  - tồn: phiếu đã duyệt cộng / trừ, phiếu chưa duyệt và dòng xoá không tính, tồn âm giữ âm, mã không có sổ = 0, shop khác không lẫn;
 *  - khách: SĐT một phần, tên, mã; khách shop khác không lộ; danh bạ mạng bù SĐT chưa có; số đơn;
 *  - quyền: chưa đăng nhập 401; nhân viên shop khác 403 POS-AUTH-FORBIDDEN_SITE; branch của shop khác 403 POS-AUTH-FORBIDDEN_BRANCH;
 *  - P-0: chế độ G3_TSM_OFF — tgs_catalog_table là bản dự phòng của POS, snapshot vẫn 200 và trùng bản tsm bật (nếu có G3_OUT của lượt bật).
 */
if (PHP_SAPI !== 'cli') exit;
if (getenv('POS_SECURITY_DISPOSABLE') !== '1') {
    fwrite(STDERR, "Chỉ chạy trên WordPress tạm: đặt POS_SECURITY_DISPOSABLE=1.\n");
    exit(2);
}
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$TSM_OFF = getenv('G3_TSM_OFF') === '1';
if ($TSM_OFF) {
    // Tắt tsm cho riêng tiến trình này: bỏ tgs_shop_management khỏi danh sách plugin trước khi WP nạp (không đổi CSDL).
    $drop = static function ($list) {
        if (!is_array($list)) return $list;
        foreach ($list as $k => $v) {
            if ($k === 'tgs_shop_management/tgs-shop-management.php' || (is_string($v) && strpos($v, 'tgs_shop_management/') === 0)
                || (is_string($k) && strpos($k, 'tgs_shop_management/') === 0)) unset($list[$k]);
        }
        return $list;
    };
    $GLOBALS['wp_filter'] = [
        'option_active_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
        'site_option_active_sitewide_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
    ];
}
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';
ob_end_clean();

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 600) . "\n"; } }

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !get_site($OTHER) || !class_exists('TGS_POS_Doc_Lap_Rest')) {
    fwrite(STDERR, "Cần multisite có site $SITE, $OTHER và lớp TGS_POS_Doc_Lap_Rest.\n");
    exit(2);
}
$R = 'TGS_POS_Doc_Lap_Rest';
$OUT = rtrim((string) getenv('G3_OUT'), '/\\');
echo '# tsm: ' . ($TSM_OFF ? 'TẮT' : (class_exists('TGS_Catalog_Store') || class_exists('TGS_Global_Product_Source') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'BẬT' : 'không thấy lớp tsm')) . "\n";

/* ------------------------------------------------------------------ */
/* 1. Hàm thuần                                                        */
/* ------------------------------------------------------------------ */

check('thuế: 8 → 8, "10.000" → 10, KCT → 0', $R::tax_rate('8.000') === 8 && $R::tax_rate('10.000') === 10 && $R::tax_rate('8', true) === 0);
check('thuế: trống / 7 / 37 / chữ → null (chưa khai)', $R::tax_rate(null) === null && $R::tax_rate('') === null && $R::tax_rate('7') === null && $R::tax_rate('37') === null && $R::tax_rate('x') === null);
check('danh sách mã: bỏ khoảng trắng, trùng, rỗng; tối đa 200', $R::sku_list(' A, B,A,,C ') === ['A', 'B', 'C'] && count($R::sku_list(implode(',', range(1, 500)))) === 200);
check('SĐT: +84 / dấu cách → 0…', $R::normalize_phone('+84 912 345 678') === '0912345678' && $R::normalize_phone('0912.345.678') === '0912345678');
check('loại hình thức TT theo mã kế toán', $R::payment_kind('TM') === 'cash' && $R::payment_kind('qr') === 'qr' && $R::payment_kind('POS') === 'card' && $R::payment_kind('CONGNO') === 'credit' && $R::payment_kind('QR-VTB-CT') === 'transfer');
$p = $R::to_product(['sku' => 'X1', 'name' => 'Sữa', 'unit' => 'Hộp', 'barcode' => '893', 'tax' => '8.000', 'kct' => 0, 'item_id' => '01ABC', 'parent_item_id' => '', 'variant' => '', 'send_tax' => null, 'group_code' => 'G'],
    [['unit' => 'Thùng', 'ratio' => '48.000', 'unit_price' => '1200000.00', 'is_default_unit' => 0], ['unit' => 'Hộp', 'ratio' => 1, 'unit_price' => 25000.4, 'is_default_unit' => 1], ['unit' => 'Lốc_4', 'ratio' => 4, 'unit_price' => null, 'is_default_unit' => 0]], 'Hộp');
check('to_product: ĐVT sắp theo tỉ lệ, giá ĐVT tỉ lệ 1, tiền nguyên đồng, giá trống = null, tỉ lệ số nguyên',
    $p['price'] === 25000 && array_column($p['units'], 'unit') === ['Hộp', 'Lốc_4', 'Thùng'] && $p['units'][1]['price'] === null && $p['units'][2]['ratio'] === 48 && $p['units'][2]['price'] === 1200000 && $p['units'][0]['isDefault'] === true, wp_json_encode($p, JSON_UNESCAPED_UNICODE));
check('to_product: id = itemId, biến thể trống = normal, gửi thuế mặc định, khai thuế = gửi thuế, thuế 8',
    $p['id'] === '01ABC' && $p['itemId'] === '01ABC' && $p['parentItemId'] === null && $p['variant'] === 'normal' && $p['sendTax'] === true && $p['declareTax'] === true && $p['taxRate'] === 8);
$z = $R::to_product(['sku' => 'X1Z', 'name' => '(Z) quà', 'unit' => 'Cái', 'variant' => 'internal', 'send_tax' => 1, 'tax' => null], []);
check('to_product: Nội bộ không gửi thuế; không ĐVT → giá 0, units [], id = mã', $z['sendTax'] === false && $z['declareTax'] === false && $z['price'] === 0 && $z['units'] === [] && $z['id'] === 'X1Z' && $z['taxRate'] === null);
$noBase = $R::to_product(['sku' => 'X2', 'name' => 'Thùng', 'unit' => '', 'send_tax' => 0], [['unit' => 'Thùng', 'ratio' => 12, 'unit_price' => 100, 'is_default_unit' => 1]]);
check('to_product: không có ĐVT tỉ lệ 1 → giá 0, unitName = ĐVT đầu; send_tax 0 → không gửi thuế', $noBase['price'] === 0 && $noBase['unitName'] === 'Thùng' && $noBase['sendTax'] === false);
$resp = new WP_REST_Response(['code' => 'POS-AUTH-FORBIDDEN_SITE', 'message' => 'x', 'data' => ['status' => 403]], 403);
$req = new WP_REST_Request('GET', '/tgs-pos/v1/pos/bootstrap');
$e = $R::envelope_error($resp, null, $req)->get_data();
check('khuôn lỗi: thêm ok:false + error{code,message}, giữ code của WP', $e['ok'] === false && $e['error']['code'] === 'POS-AUTH-FORBIDDEN_SITE' && $e['code'] === 'POS-AUTH-FORBIDDEN_SITE');
$other = $R::envelope_error(new WP_REST_Response(['code' => 'x', 'message' => 'y'], 403), null, new WP_REST_Request('GET', '/tgs-pos/v1/settings'))->get_data();
check('khuôn lỗi: route khác không đổi', !isset($other['ok']));

/* ------------------------------------------------------------------ */
/* 2. Dữ liệu thử                                                      */
/* ------------------------------------------------------------------ */

global $wpdb;
$fixture = json_decode((string) file_get_contents(dirname(__DIR__) . '/react/src/api/inbound/__fixtures__/catalog-local-staging.json'), true);
$pick = ['4909411086299', '8809041428826', '11005100103Z', '100021001', '160219002'];
$kt = [];
foreach ((array) $fixture['items'] as $it) if (in_array($it['sku'], $pick, true)) $kt[$it['sku']] = $it;
foreach ((array) $fixture['items'] as $it) if (count($kt) < 6 && !isset($kt[$it['sku']]) && array_filter($it['units'], static function ($u) { return $u['price'] === null; })) $kt[$it['sku']] = $it;
check('chọn 6 mặt hàng mẫu kế toán (2 nhiều ĐVT, Nội bộ, thuế 8, giá trống)', count($kt) === 6, implode(',', array_keys($kt)));
// Mã thử có tiền tố để dọn: G3T-<mã kế toán>.
$T = static function ($sku) { return 'G3T-' . $sku; };

$pt = $wpdb->base_prefix . 'global_product_name';
$ut = $wpdb->base_prefix . 'global_htsoft_unit_base';
$ct = $wpdb->base_prefix . 'global_htsoft_stock_convert';
$lt = $wpdb->base_prefix . 'global_htsoft_price_list';
$cat = $wpdb->base_prefix . 'global_product_cat';
$dirt = $wpdb->base_prefix . 'global_customer_directory';
$cleanup = static function () use ($wpdb, $pt, $ut, $ct, $cat, $dirt, $SITE, $OTHER) {
    $wpdb->query("DELETE FROM {$pt} WHERE global_product_sku LIKE 'G3T-%'");
    $wpdb->query("DELETE FROM {$ut} WHERE global_product_sku LIKE 'G3T-%'");
    $wpdb->query("DELETE FROM {$ct} WHERE global_product_sku LIKE 'G3T-%'");
    $wpdb->query("DELETE FROM {$cat} WHERE id_sync_api LIKE 'G3T-%'");
    $wpdb->query("DELETE FROM {$dirt} WHERE customer_code LIKE 'G3T%'");
    foreach ([$SITE, $OTHER] as $b) {
        $p = $wpdb->get_blog_prefix($b);
        $wpdb->query("DELETE i FROM {$p}local_ledger_item i JOIN {$p}local_ledger l ON l.local_ledger_id = i.local_ledger_id WHERE l.local_ledger_code LIKE 'G3T%'");
        $wpdb->query("DELETE FROM {$p}local_ledger WHERE local_ledger_code LIKE 'G3T%'");
        $wpdb->query("DELETE FROM {$p}local_ledger_person WHERE local_ledger_person_note = 'G3T'");
    }
};
$cleanup();
$list_id = (int) $wpdb->get_var("SELECT global_htsoft_price_list_id FROM {$lt} WHERE is_default = 1 AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY global_htsoft_price_list_id LIMIT 1");
check('có bảng giá mặc định (shop chưa gán bảng riêng → dùng bảng này)', $list_id > 0);
$now = current_time('mysql');
foreach ($kt as $sku => $it) {
    $cat_id = null;
    if ($it['groupCode'] !== '') {
        $wpdb->insert($cat, ['global_product_cat_code' => 'G3T', 'global_product_cat_name' => 'G3T ' . $it['groupCode'], 'id_sync_api' => 'G3T-' . $it['groupCode'], 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $cat_id = (int) $wpdb->insert_id;
    }
    $wpdb->insert($pt, [
        'global_blog_id' => 1, 'global_product_sku' => $T($sku), 'global_product_name' => $it['name'], 'global_product_unit' => $it['unitName'],
        'global_product_barcode_main' => $it['barcode'], 'global_product_status' => '1', 'global_product_tax' => $it['taxRate'],
        'global_product_item_id' => $it['itemId'], 'global_product_parent_item_id' => $it['parentItemId'], 'global_product_variant' => $it['variant'],
        'global_product_send_tax' => $it['sendTax'] ? 1 : 0, 'global_product_cat_id' => $cat_id, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now,
    ]);
    foreach ($it['units'] as $u) {
        $wpdb->insert($ut, ['global_product_sku' => $T($sku), 'convert_unit' => $u['unit'], 'convert_from_tgs' => 1, 'convert_to_htsoft' => $u['ratio'], 'is_default_unit' => $u['isDefault'] ? 1 : 0, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $wpdb->insert($ct, ['price_list_id' => $list_id, 'global_product_sku' => $T($sku), 'convert_unit' => $u['unit'], 'convert_from_tgs' => 1, 'convert_to_htsoft' => $u['ratio'], 'unit_price' => $u['price'], 'is_default_unit' => $u['isDefault'] ? 1 : 0, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
}
// Mã không bán: đã xoá / ngừng dùng ('0') / chỉ nhập (loại 5) / mã con theo HSD → không có trong danh mục.
foreach ([['DEL', ['is_deleted' => 1]], ['OFF', ['global_product_status' => '0']], ['NOSALE', ['global_product_htsoft_type' => 5]], ['CHILD', ['global_product_parent_sku' => 'G3T-100021001', 'global_product_variant' => 'expiry']],
    ['CHILDZ', ['global_product_parent_sku' => 'G3T-100021001', 'global_product_variant' => 'internal']]] as [$k, $extra]) {
    $wpdb->insert($pt, $extra + ['global_blog_id' => 1, 'global_product_sku' => 'G3T-' . $k, 'global_product_name' => 'G3T ' . $k, 'global_product_status' => '1', 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
}
if (class_exists('TGS_POS_Price_List')) TGS_POS_Price_List::flush_cache();
if (class_exists('TGS_POS_Cache')) { TGS_POS_Cache::invalidate('global.price', ['blog_id' => $SITE]); TGS_POS_Cache::invalidate('global.pricing', ['blog_id' => $SITE]); }

// Sổ: shop 2 — mã A nhập 10 (duyệt), xuất 3 (duyệt), nhập 100 (CHƯA duyệt), dòng xoá 50; mã B xuất 5 (âm). Shop 3 — mã A nhập 999.
$A = $T('100021001'); $B = $T('160219002');
$ledger = static function ($blog, $code, $type, $approved, array $lines, $person = 0) use ($wpdb, $now) {
    $p = $wpdb->get_blog_prefix($blog);
    $wpdb->insert("{$p}local_ledger", ['local_ledger_code' => $code, 'local_ledger_type' => $type, 'local_ledger_approver_status' => $approved, 'local_ledger_person_id' => $person, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    $id = (int) $wpdb->insert_id;
    foreach ($lines as [$sku, $itype, $qty, $deleted]) {
        $wpdb->insert("{$p}local_ledger_item", ['local_ledger_id' => $id, 'local_product_sku' => $sku, 'local_ledger_item_type' => $itype, 'quantity' => $qty, 'is_deleted' => $deleted, 'created_at' => $now, 'updated_at' => $now]);
    }
    return $id;
};
$ledger($SITE, 'G3T-N1', 1, 1, [[$A, 1, 10, 0], [$A, 1, 50, 1]]);
$ledger($SITE, 'G3T-X1', 2, 1, [[$A, 2, 3, 0], [$B, 2, 5, 0]]);
$ledger($SITE, 'G3T-N2', 1, 0, [[$A, 1, 100, 0]]);
$ledger($OTHER, 'G3T-N3', 1, 1, [[$A, 1, 999, 0]]);

// Khách: shop 2 có 1 khách (1 đơn bán); shop 3 có 1 khách riêng; danh bạ mạng 1 khách.
$person = static function ($blog, $code, $name, $phone) use ($wpdb, $now) {
    $p = $wpdb->get_blog_prefix($blog);
    $wpdb->insert("{$p}local_ledger_person", ['local_ledger_person_code' => $code, 'local_ledger_person_name' => $name, 'local_ledger_person_phone' => $phone, 'local_ledger_person_type' => 2, 'local_ledger_person_status' => 1, 'local_ledger_person_address' => 'HN', 'local_ledger_person_note' => 'G3T', 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    return (int) $wpdb->insert_id;
};
$c2 = $person($SITE, '0912000111', 'Nguyễn Văn Gbaa', '0912 000 111');
$person($OTHER, '0912000333', 'Lê Văn Gbaa Shop3', '0912000333');
$ledger($SITE, 'G3T-B1', 10, 1, [[$A, 2, 1, 0]], $c2);
$wpdb->insert($dirt, ['customer_code' => 'G3T0988000222', 'customer_name' => 'Trần Thị Gbaa Mạng', 'customer_phone' => '0988000222', 'order_count' => 4, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);

/* ------------------------------------------------------------------ */
/* 3. REST                                                             */
/* ------------------------------------------------------------------ */

function g3_user($login, array $roles) {
    $u = get_user_by('login', $login);
    $id = $u ? $u->ID : wp_insert_user(['user_login' => $login, 'user_pass' => wp_generate_password(24), 'user_email' => $login . '@example.invalid', 'role' => '']);
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $b) remove_user_from_blog($id, $b);
    foreach ($roles as $blog => $role) add_user_to_blog($blog, $id, $role);
    clean_user_cache($id);
    return (int) $id;
}
$staff2 = g3_user('g3_staff2', [$SITE => 'tmd_pos_user']);
$staff3 = g3_user('g3_staff3', [$OTHER => 'tmd_pos_user']);
switch_to_blog($SITE);
rest_get_server();
function g3_get($route, array $q = []) {
    $r = new WP_REST_Request('GET', '/tgs-pos/v1/pos/' . $route);
    foreach ($q as $k => $v) $r->set_param($k, $v);
    $res = rest_do_request($r);
    $data = rest_get_server()->response_to_data($res, false);
    return [$res->get_status(), $data, $res->get_headers()];
}
$routes = ['bootstrap' => [], 'catalog/snapshot' => [], 'catalog/search' => ['q' => 'Kirin'], 'stock' => ['skus' => $A], 'customers' => ['q' => '0912']];
$branch2 = $R::branch_code();
check("shop $SITE có mã chi nhánh", $branch2 !== '', $branch2);
foreach ($routes as $route => $q) {
    wp_set_current_user(0);
    [$st] = g3_get($route, $q);
    check("chưa đăng nhập → 401: $route", $st === 401, "status $st");
    wp_set_current_user($staff3);
    [$st, $d] = g3_get($route, $q);
    check("nhân viên shop khác → 403 POS-AUTH-FORBIDDEN_SITE: $route", $st === 403 && ($d['code'] ?? '') === 'POS-AUTH-FORBIDDEN_SITE', "status $st " . wp_json_encode($d));
    wp_set_current_user($staff2);
    if ($route !== 'customers') {
        [$st, $d] = g3_get($route, $q + ['branch' => 'ZZOTHER']);
        check("branch của shop khác → 403 POS-AUTH-FORBIDDEN_BRANCH: $route", $st === 403 && ($d['code'] ?? '') === 'POS-AUTH-FORBIDDEN_BRANCH', "status $st");
        [$st] = g3_get($route, $q + ['branch' => strtolower($branch2)]);
        check("branch đúng shop (không phân biệt hoa thường) → 200: $route", $st === 200, "status $st");
    }
}
wp_set_current_user($staff2);
$out = [];
$t0 = microtime(true);
[$st, $snap, $hdr] = g3_get('catalog/snapshot');
$ms_snap = (microtime(true) - $t0) * 1000;
check('snapshot 200 { ok:true, data:{items, version, cursor} }', $st === 200 && $snap['ok'] === true && is_array($snap['data']['items']) && $snap['data']['version'] === $snap['data']['cursor'] && strpos($snap['data']['version'], 'wp-') === 0, "status $st");
check('header nguồn X-TGS-POS-Source: wp, không đệm', ($hdr['X-TGS-POS-Source'] ?? '') === 'wp' && ($hdr['Cache-Control'] ?? '') === 'no-store');
$by = [];
foreach ($snap['data']['items'] as $it) $by[$it['sku']] = $it;
foreach (['DEL', 'OFF', 'NOSALE', 'CHILD'] as $k) check("mã không bán không có trong danh mục: $k", !isset($by['G3T-' . $k]));
check('mã Z có mã cha (biến thể internal) vẫn có trong danh mục như kế toán, không gửi thuế', isset($by['G3T-CHILDZ']) && $by['G3T-CHILDZ']['variant'] === 'internal' && $by['G3T-CHILDZ']['sendTax'] === false);
$fields = ['name', 'unitName', 'price', 'taxRate', 'barcode', 'itemId', 'parentItemId', 'variant', 'sendTax', 'units'];
foreach ($kt as $sku => $it) {
    $w = $by[$T($sku)] ?? null;
    check("mặt hàng có trong snapshot WP: $sku", $w !== null);
    if (!$w) continue;
    $diff = [];
    foreach ($fields as $f) if ($w[$f] !== $it[$f]) $diff[] = $f . ': WP ' . wp_json_encode($w[$f], JSON_UNESCAPED_UNICODE) . ' ≠ KT ' . wp_json_encode($it[$f], JSON_UNESCAPED_UNICODE);
    check("trùng kế toán (giá, thuế, ĐVT, tỉ lệ, mặc định, biến thể, gửi thuế, itemId…): $sku", !$diff, implode(' | ', $diff));
    check("id = itemId, nhóm hàng = mã nhóm kế toán: $sku", $w['id'] === $it['id'] && $w['groupCode'] === ($it['groupCode'] === '' ? $w['groupCode'] : 'G3T-' . $it['groupCode']), $w['id'] . ' / ' . $w['groupCode']);
}
$keys = array_map('strtoupper', array_column($snap['data']['items'], 'sku'));
check('không trùng mã trong snapshot (G1 duplicate-sku)', count($keys) === count(array_unique($keys)));
[$st, $boot] = g3_get('bootstrap');
check('bootstrap 200: branch đúng shop, user, hình thức TT có mã, reservedCodes rỗng, catalogVersion = snapshot.version',
    $st === 200 && $boot['data']['branch']['code'] === $branch2 && $boot['data']['user']['id'] === (string) $staff2 && count($boot['data']['paymentMethods']) >= 1
    && $boot['data']['reservedCodes']['sale'] === [] && $boot['data']['catalogVersion'] === $snap['data']['version'], wp_json_encode($boot));
check('bootstrap: chưa có bảng G4b → chỉ Tiền mặt TM + dấu dự phòng', $boot['data']['paymentMethods'][0]['code'] === 'TM' || $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->base_prefix . 'tgs_acc_md_payment_method')));
[$st, $search] = g3_get('catalog/search', ['q' => 'Kirin 1500']);
check('tìm theo tên (đủ mọi từ) → có mã Kirin', $st === 200 && in_array($T('4909411086299'), array_column($search['data'], 'sku'), true), wp_json_encode(array_column((array) $search['data'], 'sku')));
[$st, $s2] = g3_get('catalog/search', ['q' => $T('100021')]);
check('tìm theo mã một phần', $st === 200 && in_array($A, array_column($s2['data'], 'sku'), true));
[$st, $s3] = g3_get('catalog/search', ['q' => '5412996110352']);
check('tìm theo mã vạch', $st === 200 && in_array($A, array_column($s3['data'], 'sku'), true));
[$st, $s4] = g3_get('catalog/search', ['q' => '']);
check('q rỗng → []', $st === 200 && $s4['data'] === []);
[$st, $s5] = g3_get('catalog/search', ['q' => "zz' OR '1'='1"]);
check('tìm chuỗi SQLi → 200, không mở rộng kết quả', $st === 200 && $s5['data'] === []);
[$st, $stock] = g3_get('stock', ['skus' => "$A,$B,G3T-NONE, $A"]);
$sm = [];
foreach ((array) $stock['data'] as $row) $sm[$row['sku']] = $row;
check('tồn: đúng thứ tự mã hỏi, bỏ trùng', $st === 200 && array_column($stock['data'], 'sku') === [$A, $B, 'G3T-NONE'], wp_json_encode($stock));
check('tồn A = 10 − 3 − 1 bán (bỏ phiếu chưa duyệt, dòng xoá, shop khác)', ($sm[$A]['available'] ?? null) == 6 && $sm[$A]['held'] === 0 && $sm[$A]['total'] == 6 && $sm[$A]['z'] === 0, wp_json_encode($sm[$A] ?? null));
check('tồn âm giữ âm (B = −5), mã không sổ = 0', ($sm[$B]['available'] ?? null) == -5 && ($sm['G3T-NONE']['available'] ?? null) == 0);
[$st, $stg, $hg] = g3_get('stock', ['skus' => $A, 'scope' => 'gift']);
check('tồn quà (scope=gift) = tồn shop + dấu dự phòng', $st === 200 && $stg['data'][0]['available'] == 6 && strpos($hg['X-TGS-POS-Fallback'] ?? '', 'stock-gift=sale') !== false);
[$st, $cs] = g3_get('customers', ['q' => '0912']);
$phones = array_column((array) $cs['data'], 'phone');
check('khách theo SĐT một phần: có khách shop, KHÔNG có khách shop khác', $st === 200 && in_array('0912000111', $phones, true) && !in_array('0912000333', $phones, true), wp_json_encode($phones));
$c = $cs['data'][array_search('0912000111', $phones, true)] ?? [];
check('khách: id = mã khách (SĐT), số đơn 1, lần mua cuối dạng ISO', ($c['id'] ?? '') === '0912000111' && ($c['orderCount'] ?? -1) === 1 && !empty($c['lastOrderAt']) && $c['address'] === 'HN', wp_json_encode($c, JSON_UNESCAPED_UNICODE));
[$st, $cn] = g3_get('customers', ['q' => 'Gbaa']);
$names = array_column((array) $cn['data'], 'name');
check('khách theo tên: có khách shop + danh bạ mạng, không có khách shop khác', in_array('Nguyễn Văn Gbaa', $names, true) && in_array('Trần Thị Gbaa Mạng', $names, true) && !in_array('Lê Văn Gbaa Shop3', $names, true), wp_json_encode($names, JSON_UNESCAPED_UNICODE));
[$st, $cr] = g3_get('customers', ['q' => '']);
check('q rỗng → khách mua gần nhất ở shop', $st === 200 && in_array('0912000111', array_column((array) $cr['data'], 'phone'), true));

// Shop 3 đọc shop 3 (đúng shop của mình): mã A tồn 999, mã chi nhánh khác shop 2.
restore_current_blog();
switch_to_blog($OTHER);
wp_set_current_user($staff3);
[$st, $st3] = g3_get('stock', ['skus' => $A]);
[$st_b3, $b3] = g3_get('bootstrap');
check('nhân viên shop khác đọc shop của mình: tồn riêng (999), mã chi nhánh riêng', $st === 200 && $st3['data'][0]['available'] == 999 && $st_b3 === 200 && $b3['data']['branch']['code'] !== $branch2, wp_json_encode([$st3, $b3['data']['branch'] ?? null]));
restore_current_blog();
switch_to_blog($SITE);
wp_set_current_user($staff2);

// Hiệu năng (trên dữ liệu đang có của site thử).
$times = [];
for ($i = 0; $i < 3; $i++) { $t0 = microtime(true); g3_get('catalog/snapshot'); $times[] = (microtime(true) - $t0) * 1000; }
sort($times);
echo sprintf("# snapshot %d mã: lần đầu %.0f ms, trung vị 3 lần %.0f ms, %d byte JSON\n", count($snap['data']['items']), $ms_snap, $times[1], strlen(wp_json_encode($snap)));

if ($OUT !== '') {
    if (!is_dir($OUT)) mkdir($OUT, 0777, true);
    $sfx = $TSM_OFF ? '-tsm-off' : '';
    $only = static function (array $items) { return array_values(array_filter($items, static function ($p) { return strpos($p['sku'], 'G3T-') === 0; })); };
    $put = static function ($name, $data) use ($OUT, $sfx) { file_put_contents("$OUT/$name$sfx.json", wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"); };
    // Ngày / giờ / người dùng của site tạm thay bằng giá trị cố định để tệp mẫu ổn định giữa các lần chạy.
    $bootFix = $boot['data'];
    $bootFix['openShift'] = ['id' => 'ngay-2026-12-23', 'openedAt' => '2026-12-23T00:00:00+07:00'];
    $bootFix['user'] = ['id' => '0', 'name' => 'g3_staff2', 'roles' => []];
    $bootFix['catalogVersion'] = 'wp-fixture';
    $put('bootstrap', $bootFix);
    $put('catalog-snapshot', ['items' => $only($snap['data']['items']), 'version' => 'wp-fixture', 'cursor' => 'wp-fixture']);
    $put('catalog-search', $search['data']);
    $put('stock', $stock['data']);
    $put('customers', array_map(static function ($c) { $c['lastOrderAt'] = $c['lastOrderAt'] ? '2026-12-23T00:00:00+00:00' : null; return $c; }, $cs['data']));
    echo "# đã ghi JSON vào $OUT\n";
    if ($TSM_OFF && is_file("$OUT/catalog-snapshot.json")) {
        $on = json_decode((string) file_get_contents("$OUT/catalog-snapshot.json"), true);
        check('P-0: tsm tắt → snapshot mặt hàng thử trùng lượt tsm bật', $on['items'] === $only($snap['data']['items']));
    }
}
if ($TSM_OFF) {
    check('P-0: tsm tắt → tgs_catalog_table là bản dự phòng của POS (bảng mạng)', function_exists('tgs_catalog_table') && tgs_catalog_table('product') === $wpdb->base_prefix . 'global_product_name' && !class_exists('TGS_Catalog_Store'));
}

/* ------------------------------------------------------------------ */
/* 4. Dọn                                                              */
/* ------------------------------------------------------------------ */
restore_current_blog();
$cleanup();
require_once ABSPATH . 'wp-admin/includes/user.php';
if (is_multisite()) require_once ABSPATH . 'wp-admin/includes/ms.php';
foreach ([$staff2, $staff3] as $uid) (is_multisite() ? wpmu_delete_user($uid) : wp_delete_user($uid));
check('đã dọn dòng thử G3T-*', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$pt} WHERE global_product_sku LIKE 'G3T-%'") === 0);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
