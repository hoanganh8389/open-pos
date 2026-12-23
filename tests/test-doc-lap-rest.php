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

// Chốt 23/12 ý 1 — bảng cũ global_payment_method → khuôn kế toán (tên thật của bảng ở site local).
$lp = static function ($id, $name, $bank = 0, $qr = 0) use ($R) { return $R::legacy_payment(['pm_id' => $id, 'pm_name' => $name, 'via_bank' => $bank, 'via_qrcode' => $qr]); };
check('bảng cũ: Tiền mặt → TM / cash / accountingCode TM', $lp(15, 'Tiền mặt') === ['code' => 'TM', 'name' => 'Tiền mặt', 'kind' => 'cash', 'accountingCode' => 'TM']);
check('bảng cũ: Chuyển khoản → transfer, mã WP-PM-<id>, accountingCode rỗng (không map được)', $lp(1, 'Chuyển khoản', 1) === ['code' => 'WP-PM-1', 'name' => 'Chuyển khoản', 'kind' => 'transfer', 'accountingCode' => '']);
check('bảng cũ: QR (cờ QR hoặc tên QR…) → qr; POS … → card; VOUCHER / PMH → voucher; CPVC VTPOS → transfer',
    $lp(10, 'QR Agri CT', 1, 1)['kind'] === 'qr' && $lp(11, 'QR MBB CT', 1, 0)['kind'] === 'qr' && $lp(7, 'POS AGR CT', 1)['kind'] === 'card'
    && $lp(16, 'VOUCHER', 1)['kind'] === 'voucher' && $lp(17, 'Voucher 20K - TGS Dokma Eco', 1)['kind'] === 'voucher' && $lp(6, 'PMH-THECAO', 1)['kind'] === 'voucher'
    && $lp(3, 'CPVC VTPOS', 1)['kind'] === 'transfer');
check('bảng cũ: Công nợ / Đối trừ công nợ / Đa HTTT bị bỏ (như kế toán bỏ ghi nợ, đối trừ; Đa HTTT không có ở kế toán)',
    $lp(2, 'Công nợ') === null && $lp(5, 'Đối trừ công nợ') === null && $lp(4, 'Đa HTTT') === null && $lp(0, 'Tiền mặt') === null && $lp(9, '') === null);

// Ý 4 — cài đặt bán hàng: bảng G4b tgs_acc_md_sale_setting đúng khuôn cầu nối c3e3ddd (dòng <tenant>|pos + <tenant>|gift:<chi nhánh>).
$tRow = static function ($tenant, array $values, array $feat = [], $del = 0) {
    return ['source_code' => "$tenant|pos", 'tenant_ref' => $tenant, 'scope_type' => 'tenant', 'branch_code' => '', 'setting_group' => 'pos', 'is_deleted' => $del,
        'return_days' => $values['returnDays'] ?? null, 'return_cross_shop' => isset($values['returnCrossShop']) ? (int) $values['returnCrossShop'] : null,
        'features' => wp_json_encode($feat + ['customerEdit' => false, 'stockOthers' => false, 'manualPromoAll' => false, 'sellOnCredit' => false, 'onlineOrders' => false, 'invoiceHold' => false, 'shipCollect' => false]),
        'sale_warehouse' => null, 'gift_warehouse' => null, 'gift_issue' => null, 'payload' => wp_json_encode(['tenant' => $tenant, 'scope' => 'tenant', 'values' => $values])];
};
$gRow = static function ($tenant, $branch, $sale, $gift, $issue = null, $del = 0) {
    return ['source_code' => "$tenant|gift:$branch", 'tenant_ref' => $tenant, 'scope_type' => 'branch', 'branch_code' => $branch, 'setting_group' => 'gift_warehouse', 'is_deleted' => $del,
        'return_days' => null, 'return_cross_shop' => null, 'features' => null, 'sale_warehouse' => $sale, 'gift_warehouse' => $gift, 'gift_issue' => $issue, 'payload' => '{}'];
};
$vals = ['returnDays' => 7, 'returnDaysByShop' => ['TEST02=5', 'CN01=10'], 'returnCrossShop' => true, 'returnCrossShopOffShops' => ['CN09'], 'requireOpenShift' => true,
    'receiptLogoUrl' => 'javascript:x', 'receiptWebsite' => ' tgs.vn '];
$def = $R::settings_from_rows(null, null, 'TEST02');
check('không có dòng cài đặt → mặc định (3 ngày, same_shop, không bắt buộc ca, tính năng tắt trừ giftZ, chưa có kho)',
    $def['returnPolicy'] === ['days' => 3, 'crossShop' => 'same_shop'] && $def['requireOpenShift'] === false && $def['warehouses'] === ['sale' => '', 'gift' => null, 'giftIssue' => null]
    && $def['manualPromo'] === false && $def['features']['giftZ'] === true && !in_array(true, array_diff_key($def['features'], ['giftZ' => 1]), true) && $def['receipt'] === ['logoUrl' => '', 'website' => '']);
[$pt0, $pg0] = $R::pick_sale_setting_rows([$tRow('TGS', $vals, ['customerEdit' => true, 'manualPromoAll' => true]), $tRow('OC', ['returnDays' => 1]), $gRow('TGS', 'TEST02', 'KB01', 'KKM01'),
    $gRow('OC', 'CN01', 'X', null), $gRow('TGS', 'TEST02', 'OLD', 'OLD', null, 1)], 'TEST02');
check('chọn dòng: kho quà theo mã chi nhánh của shop (bỏ dòng xoá), dòng tenant cùng tenant_ref với dòng kho quà (nhiều tenant)',
    $pg0['sale_warehouse'] === 'KB01' && $pt0['tenant_ref'] === 'TGS');
[$pt1, $pg1] = $R::pick_sale_setting_rows([$tRow('TGS', $vals), $tRow('OC', ['returnDays' => 1])], 'TEST02');
[$pt2] = $R::pick_sale_setting_rows([$tRow('TGS', $vals)], 'TEST02');
[$pt3] = $R::pick_sale_setting_rows([$tRow('TGS', $vals, [], 1)], 'TEST02');
check('chọn dòng: nhiều tenant mà shop chưa có dòng kho quà → không đoán (null); một tenant → dòng đó; dòng tenant đã xoá → null',
    $pt1 === null && $pg1 === null && $pt2['tenant_ref'] === 'TGS' && $pt3 === null);
$bs = $R::settings_from_rows($pt0, $pg0, 'TEST02');
check('dòng tenant + kho quà → bootstrap: hạn riêng shop 5 ngày, same_tax_code, bắt buộc ca, kho bán KB01 / quà KKM01, tính năng + sửa KM tay theo cột features, logo lạ bỏ',
    $bs['returnPolicy'] === ['days' => 5, 'crossShop' => 'same_tax_code'] && $bs['requireOpenShift'] === true && $bs['warehouses'] === ['sale' => 'KB01', 'gift' => 'KKM01', 'giftIssue' => null]
    && $bs['features']['customerEdit'] === true && $bs['features']['sellOnCredit'] === false && $bs['manualPromo'] === true && $bs['receipt'] === ['logoUrl' => '', 'website' => 'tgs.vn'], wp_json_encode($bs));
$bo = $R::settings_from_rows($tRow('TGS', ['returnDays' => 4, 'returnCrossShop' => true, 'returnCrossShopOffShops' => ['TEST02']]), $gRow('TGS', 'TEST02', 'KB01', null, 'kho KKM02 đã ngừng dùng'), 'TEST02');
check('shop trong danh sách không nhận → same_shop; hạn công ty 4; kho quà null + lý do của kế toán', $bo['returnPolicy'] === ['days' => 4, 'crossShop' => 'same_shop'] && $bo['warehouses']['gift'] === null && $bo['warehouses']['giftIssue'] === 'kho KKM02 đã ngừng dùng');
$bh = $R::settings_from_rows($pt0, $pg0, 'TEST02', ['days' => 9, 'crossShop' => 'same_shop', 'tenant' => 'TGS', 'version' => 2]);
check('có kết quả TGS_Acc_Masterdata_Sync::return_policy() → dùng hạn trả / trả khác shop của cầu nối', $bh['returnPolicy'] === ['days' => 9, 'crossShop' => 'same_shop'] && $bh['warehouses']['gift'] === 'KKM01');
check('công tắc hiện mã HTSoft cũ: mặc định tắt', $R::show_legacy() === false || defined('TGS_POS_DOC_LAP_SHOW_LEGACY'));
check('công tắc hiện mã HTSoft cũ: mặc định tắt', $R::show_legacy() === false || defined('TGS_POS_DOC_LAP_SHOW_LEGACY'));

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
// Mã không bán: đã xoá / ngừng dùng ('0') / chỉ nhập (loại 5) / hàng HTSoft cũ ('publish', không do cầu nối kéo — chốt 23/12 ý 2).
// Mã con (HSD, Z) VẪN bán như kế toán (modules/pos/api/catalog.ts:33 không lọc biến thể / mã cha — chốt 23/12 ý 3).
foreach ([['DEL', ['is_deleted' => 1]], ['OFF', ['global_product_status' => '0']], ['NOSALE', ['global_product_htsoft_type' => 5]], ['LEGACY', ['global_product_status' => 'publish']],
    ['CHILD', ['global_product_parent_sku' => 'G3T-100021001', 'global_product_variant' => 'expiry']],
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
foreach (['DEL', 'OFF', 'NOSALE', 'LEGACY'] as $k) check("mã không bán / HTSoft cũ không có trong danh mục: $k", !isset($by['G3T-' . $k]));
check('mã con như kế toán: mã HSD (expiry) và mã Z (internal) có mã cha vẫn có trong danh mục; Z không gửi thuế',
    isset($by['G3T-CHILD'], $by['G3T-CHILDZ']) && $by['G3T-CHILD']['variant'] === 'expiry' && $by['G3T-CHILDZ']['variant'] === 'internal' && $by['G3T-CHILDZ']['sendTax'] === false);
check('header nguồn danh mục: catalog=bridge (chỉ mã cầu nối)', strpos($hdr['X-TGS-POS-Sources'] ?? '', 'catalog=bridge') !== false && strpos($hdr['X-TGS-POS-Sources'] ?? '', 'legacy') === false, $hdr['X-TGS-POS-Sources'] ?? '');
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
check('bootstrap: sources ghi nguồn payment / channel / setting / catalog', isset($boot['data']['sources']['payment'], $boot['data']['sources']['channel'], $boot['data']['sources']['setting']) && $boot['data']['sources']['catalog'] === 'bridge', wp_json_encode($boot['data']['sources'] ?? null));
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

// Ý 2 — công tắc hiện mã HTSoft cũ (tuỳ chọn MẠNG, chỉ quản trị mạng đổi được): bật → có G3T-LEGACY, tắt lại → ẩn.
if (!defined('TGS_POS_DOC_LAP_SHOW_LEGACY')) {
    update_site_option($R::OPT_SHOW_LEGACY, 1);
    [$st, $sl, $hl] = g3_get('catalog/snapshot');
    [, $ss] = g3_get('catalog/search', ['q' => 'G3T-LEGACY']);
    delete_site_option($R::OPT_SHOW_LEGACY);
    [, $sl0] = g3_get('catalog/search', ['q' => 'G3T-LEGACY']);
    check('công tắc bật: danh mục + tìm có mã HTSoft cũ, vẫn bỏ mã ngừng dùng; header catalog=bridge+legacy; tắt lại thì ẩn',
        in_array('G3T-LEGACY', array_column($sl['data']['items'], 'sku'), true) && !in_array('G3T-OFF', array_column($sl['data']['items'], 'sku'), true)
        && strpos($hl['X-TGS-POS-Sources'] ?? '', 'catalog=bridge+legacy') !== false && in_array('G3T-LEGACY', array_column($ss['data'], 'sku'), true) && $sl0['data'] === []
        && $sl['data']['version'] !== $snap['data']['version']);
}

// Ý 1 — hình thức TT: G4b → bảng cũ → Tiền mặt. Bảng tạm tạo / đổi tên trên WP tạm rồi trả lại.
$g4pm = $wpdb->base_prefix . 'tgs_acc_md_payment_method';
$legacy = $wpdb->base_prefix . 'global_payment_method';
$has = static function ($t) use ($wpdb) { return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t; };
$pay = static function () { [, $b, $h] = g3_get('bootstrap'); return [$b['data']['paymentMethods'], $b['data']['sources']['payment'] ?? '', $h['X-TGS-POS-Sources'] ?? '', $b]; };
if (!$has($g4pm)) {
    $wpdb->query("CREATE TABLE `{$g4pm}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL, name VARCHAR(191) NOT NULL DEFAULT '', is_active TINYINT(1) NOT NULL DEFAULT 1, sort_order INT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (id)) " . $wpdb->get_charset_collate());
    foreach ([['CK', 'Chuyển khoản', 1, 2, 0], ['TM', 'Tiền mặt', 1, 1, 0], ['CONGNO', 'Công nợ', 1, 3, 0], ['QR', 'QR tắt', 0, 4, 0], ['POS', 'Thẻ xoá', 1, 5, 1]] as [$c, $n, $a, $o, $d]) {
        $wpdb->insert($g4pm, ['source_code' => $c, 'name' => $n, 'is_active' => $a, 'sort_order' => $o, 'is_deleted' => $d]);
    }
    [$pm, $src, $hs] = $pay();
    check('hình thức TT từ bảng G4b: đang dùng, chưa xoá, theo thứ tự, bỏ ghi nợ; nguồn payment=g4b',
        array_column($pm, 'code') === ['TM', 'CK'] && $pm[1]['kind'] === 'transfer' && $pm[0]['accountingCode'] === 'TM' && $src === 'g4b' && strpos($hs, 'payment=g4b') !== false, wp_json_encode([$pm, $src]));
    $wpdb->query("DELETE FROM `{$g4pm}`");
    [, $src] = $pay();
    check('bảng G4b trống → xuống bảng cũ / Tiền mặt (không dùng bảng rỗng)', $src !== 'g4b');
    $wpdb->query("DROP TABLE `{$g4pm}`");
} else {
    check('SKIP hình thức TT G4b: bảng đã có trên site thử', true);
}
$bak = $legacy . '_g3bak';
if ($has($bak) && !$has($legacy)) $wpdb->query("RENAME TABLE `{$bak}` TO `{$legacy}`"); // lượt trước hỏng giữa chừng
$hadLegacy = $has($legacy);
if ($hadLegacy) $wpdb->query("RENAME TABLE `{$legacy}` TO `{$bak}`");
$wpdb->query("CREATE TABLE `{$legacy}` (pm_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, pm_name VARCHAR(191) NOT NULL, via_bank TINYINT NOT NULL DEFAULT 0, via_qrcode TINYINT NOT NULL DEFAULT 0, sort_order INT NOT NULL DEFAULT 0, pm_status TINYINT NOT NULL DEFAULT 1, is_deleted TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (pm_id)) " . $wpdb->get_charset_collate());
foreach ([['Chuyển khoản', 1, 0, 1, 1, 0], ['Công nợ', 0, 0, 2, 1, 0], ['Đa HTTT', 0, 0, 4, 1, 0], ['QR TCB CT', 1, 1, 12, 1, 0], ['Tiền mặt', 0, 0, 15, 1, 0], ['VOUCHER', 1, 0, 16, 1, 0], ['POS cũ tắt', 1, 0, 17, 0, 0], ['POS xoá', 1, 0, 18, 1, 1]] as [$n, $b, $q, $o, $stt, $d]) {
    $wpdb->insert($legacy, ['pm_name' => $n, 'via_bank' => $b, 'via_qrcode' => $q, 'sort_order' => $o, 'pm_status' => $stt, 'is_deleted' => $d]);
}
[$pm, $src, $hs, $bl] = $pay();
check('chưa có G4b → bảng cũ global_payment_method: đang dùng, chưa xoá, theo thứ tự, bỏ Công nợ / Đa HTTT; nguồn payment=legacy + dấu dự phòng',
    array_column($pm, 'name') === ['Chuyển khoản', 'QR TCB CT', 'Tiền mặt', 'VOUCHER'] && array_column($pm, 'kind') === ['transfer', 'qr', 'cash', 'voucher']
    && $pm[2]['code'] === 'TM' && strpos($pm[0]['code'], 'WP-PM-') === 0 && $src === 'legacy' && strpos($hs, 'payment=legacy') !== false, wp_json_encode([$pm, $src]));
$wpdb->query("DROP TABLE `{$legacy}`");
[$pm, $src, $hs] = $pay();
check('không có cả hai bảng → chỉ Tiền mặt TM; nguồn payment=cash-only', array_column($pm, 'code') === ['TM'] && $src === 'cash-only' && strpos($hs, 'payment=cash-only') !== false, wp_json_encode([$pm, $src]));
if ($hadLegacy) $wpdb->query("RENAME TABLE `{$bak}` TO `{$legacy}`");
check('bảng cũ hình thức TT đã trả lại như trước', $has($legacy) === $hadLegacy && !$has($bak));

// Ý 4 — bảng G4b tgs_acc_md_sale_setting: tạo bảng tạm theo ĐÚNG dbDelta của cầu nối c3e3ddd (cột chung + KINDS['sale_setting']['cols']).
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
if (!$has($sst)) {
    $wpdb->query("CREATE TABLE `{$sst}` (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            source VARCHAR(16) NOT NULL DEFAULT 'ketoan',
            source_code VARCHAR(191) NOT NULL,
            version INT UNSIGNED NOT NULL DEFAULT 1,
            content_hash CHAR(64) NOT NULL DEFAULT '',
            tenant_ref VARCHAR(64) NOT NULL DEFAULT '',
            scope_type VARCHAR(8) NOT NULL DEFAULT '',
            branch_code VARCHAR(32) NOT NULL DEFAULT '',
            setting_group VARCHAR(32) NOT NULL DEFAULT '',
            return_days INT NULL,
            return_cross_shop TINYINT(1) NULL,
            features TEXT NULL,
            sale_warehouse VARCHAR(32) NULL,
            gift_warehouse VARCHAR(32) NULL,
            gift_issue VARCHAR(255) NULL,
            payload LONGTEXT NULL,
            is_deleted TINYINT(1) NOT NULL DEFAULT 0,
            deleted_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            pulled_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY source_code (source, source_code),
            KEY is_deleted (is_deleted)
        ) " . $wpdb->get_charset_collate());
    $ins = static function (array $r) use ($wpdb, $sst) { $wpdb->insert($sst, $r); };
    $ins($tRow('TGS', ['returnDays' => 7, 'returnDaysByShop' => [$branch2 . '=5'], 'returnCrossShop' => true, 'returnCrossShopOffShops' => [], 'requireOpenShift' => true], ['customerEdit' => true]));
    $ins($tRow('OC', ['returnDays' => 1, 'returnCrossShop' => false]));
    $ins($gRow('TGS', $branch2, 'KB01', 'KKM01'));
    $ins($gRow('OC', 'CN01', 'X', null));
    $ins(['source_code' => 'XX|gift:' . $branch2] + $gRow('XX', $branch2, 'DEL', 'DEL', null, 1));
    [, $bset, $hset] = g3_get('bootstrap');
    $d = $bset['data'];
    // Cầu nối có hàm return_policy() và đã cài bảng (DB_VERSION) → nguồn helper; không thì tính từ bảng — cả hai phải ra cùng kết quả.
    $viaHelper = ($d['sources']['returnPolicy'] ?? '') === 'helper';
    check('bảng G4b (dbDelta thật) → bootstrap: tenant theo dòng kho quà của shop (bỏ dòng xoá, bỏ tenant khác), hạn 5 ngày riêng shop, same_tax_code, bắt buộc ca → openShift null, kho bán KB01 / quà KKM01, sửa khách bật; nguồn setting=g4b, gift=g4b',
        $d['returnPolicy'] === ['days' => 5, 'crossShop' => 'same_tax_code'] && $d['requireOpenShift'] === true && $d['openShift'] === null
        && $d['warehouses'] === ['sale' => 'KB01', 'gift' => 'KKM01', 'giftIssue' => null] && $d['features']['customerEdit'] === true && $d['features']['sellOnCredit'] === false
        && $d['sources']['setting'] === 'g4b' && $d['sources']['gift'] === 'g4b' && $d['sources']['returnPolicy'] === ($viaHelper ? 'helper' : 'table')
        && strpos($hset['X-TGS-POS-Sources'] ?? '', 'setting=g4b') !== false, wp_json_encode($d));
    // Có hàm của cầu nối → dùng nó cho hạn trả, gọi đúng tenant của shop (stub chỉ khi cầu nối không nạp trong WP tạm).
    if (!class_exists('TGS_Acc_Masterdata_Sync')) {
        eval('final class TGS_Acc_Masterdata_Sync { public static $calls = []; public static function return_policy($branch, $tenant = null) { self::$calls[] = [$branch, $tenant]; return ["days" => 9, "crossShop" => "same_shop", "tenant" => (string) $tenant, "version" => 3]; } }');
        [, $bh] = g3_get('bootstrap');
        check('có TGS_Acc_Masterdata_Sync::return_policy() → hạn trả theo cầu nối, gọi với chi nhánh + tenant của shop; nguồn returnPolicy=helper',
            $bh['data']['returnPolicy'] === ['days' => 9, 'crossShop' => 'same_shop'] && $bh['data']['sources']['returnPolicy'] === 'helper'
            && end(TGS_Acc_Masterdata_Sync::$calls) === [$branch2, 'TGS'] && $bh['data']['warehouses']['gift'] === 'KKM01', wp_json_encode([$bh['data']['returnPolicy'], TGS_Acc_Masterdata_Sync::$calls]));
    } else {
        check('SKIP stub return_policy: cầu nối đang nạp trong WP tạm (đã kiểm ở ca trên)', true);
    }
    // Không có dòng kho quà cho shop + 2 tenant → không đoán tenant → mặc định.
    $wpdb->query("UPDATE `{$sst}` SET is_deleted = 1 WHERE scope_type = 'branch'");
    [, $bamb] = g3_get('bootstrap');
    check('nhiều tenant, shop chưa có dòng kho quà → không đoán: mặc định, nguồn setting=default', $bamb['data']['returnPolicy'] === ['days' => 3, 'crossShop' => 'same_shop'] && $bamb['data']['sources']['setting'] === 'default' && $bamb['data']['warehouses']['sale'] === '');
    $wpdb->query("ALTER TABLE `{$sst}` DROP COLUMN gift_issue");
    [, $bbad, $hbad] = g3_get('bootstrap');
    check('bảng thiếu cột → không đọc, mặc định + dấu setting=bad-shape', $bbad['data']['sources']['setting'] === 'default' && strpos($hbad['X-TGS-POS-Fallback'] ?? '', 'setting=bad-shape') !== false);
    $wpdb->query("DROP TABLE `{$sst}`");
    [, $bdef] = g3_get('bootstrap');
    check('không có bảng cài đặt → mặc định, nguồn setting=default', $bdef['data']['returnPolicy'] === ['days' => 3, 'crossShop' => 'same_shop'] && $bdef['data']['openShift'] !== null && $bdef['data']['sources']['setting'] === 'default');
} else {
    check('SKIP cài đặt bán hàng G4b: bảng đã có trên site thử', true);
}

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
