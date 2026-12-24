<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-24 Võ Hoàng] G5 — kiểm WP ghi gốc đơn bán + ca bán cho shop nguồn `local` (đóng góp)
/**
 * Kiểm TGS_POS_Local_Orders + TGS_POS_Local_Shift + phần G5 của TGS_POS_Ledger_Mirror / TGS_POS_Source_Mode trên WordPress multisite TẠM
 * (site 2 = shop thử). Mặt hàng / phiếu thử mang tiền tố G5T, dọn ở cuối; shop trả về nguồn ketoan.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g5-ghi-don.php
 *   G5_TSM_OFF=1 / G5_BRIDGE_OFF=1 … → tsm / cầu nối TẮT (P-0: vẫn bán).
 *
 * Kiểm: nguồn ketoan 409; ca (mở, mở trùng, ca hiện tại, chốt sai ca, chốt, số liệu ca); không đổi nguồn khi còn ca mở; đơn hợp lệ → sổ
 * (phiếu bán / xuất / thu), tồn trừ, dòng đơn, hộp thư đi một dòng mang số WP + offlineCreatedAt; gửi trùng → 200 Idempotent-Replayed, không
 * ghi thêm; luật (tổng lệch 1 đồng, giá đổi, QR, voucher, giảm tay, số BH kế toán, chưa khai thuế) → 422 không ghi gì, không tốn số;
 * thiếu tồn 409; ĐVT thùng trừ đúng tỉ lệ; số của máy khác / dải hết hạn → vẫn bán bằng số mới; kênh lạ 400; bản sao kế toán cùng khoá
 * không ghi đè đơn gốc; bootstrap của shop local đọc ca + số của WP; quyền giảm tay / quà tay theo vai trò WP (chốt 24/12 ý 3: chưa cấp
 * 422, cấp 201 + ghi chú dòng, lý do, hạ quà bắt lý do, vai trò shop khác không tính, manualPromoAll của kế toán); BH17 bắt buộc mở ca →
 * bootstrap openShift null, đơn 409 SHIFT_NOT_OPEN, mở ca rồi bán được.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Orders')) {
    fwrite(STDERR, "Cần multisite có site $SITE và lớp TGS_POS_Local_Orders.\n");
    exit(2);
}
$A = 'TGS_POS_Local_Api';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";

/* ---------------- hàm thuần ---------------- */
$c = TGS_POS_Local_Orders::customer(['retail' => true]);
check('khách lẻ → id rỗng, "Khách lẻ"', $c === ['id' => '', 'name' => 'Khách lẻ', 'phone' => '']);
$c = TGS_POS_Local_Orders::customer(['phone' => '84 912 000 999', 'name' => 'A', 'email' => 'a@b.c']);
check('khách có SĐT → chuẩn hoá 0…, id = SĐT', $c['phone'] === '0912000999' && $c['id'] === '0912000999' && $c['email'] === 'a@b.c', wp_json_encode($c));
$q = TGS_POS_Local_Orders::base_qty([['lineId' => 'a', 'sku' => 'X', 'unitQty' => 2], ['lineId' => 'b', 'sku' => 'X', 'unitQty' => 1]], [['lineId' => 'a', 'unitRatio' => 1], ['lineId' => 'b', 'unitRatio' => 12]]);
check('số lượng theo đơn vị nhỏ nhất cộng theo mã (2 hộp + 1 thùng 12 = 14)', $q === ['X' => 14.0], wp_json_encode($q));
check('câu báo luật có mã hàng', TGS_POS_Local_Orders::rule_message('NO_PRICE', 'SP1') === 'Mã chưa có giá bán: SP1.');

/* ---------------- dữ liệu thử ---------------- */
global $wpdb;
$staff = g5_user('g5o_staff2', [$SITE => 'tmd_pos_user']);
$boss = g5_user('g5o_boss', [$SITE => 'administrator']);
grant_super_admin($boss);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$pt = $wpdb->base_prefix . 'global_product_name';
$ut = $wpdb->base_prefix . 'global_htsoft_unit_base';
$ct = $wpdb->base_prefix . 'global_htsoft_stock_convert';
$lt = $wpdb->base_prefix . 'global_htsoft_price_list';
$p = $wpdb->prefix;
$cleanup = static function () use ($wpdb, $pt, $ut, $ct, $p) {
    // Hàng rào ghi (TGS_POS_Write_Fence) chặn xoá phiếu bán ngoài bản sao: tháo riêng lúc dọn dữ liệu thử, gắn lại ngay sau.
    $fence = remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
    $wpdb->query("DELETE FROM {$pt} WHERE global_product_sku LIKE 'G5T-%'");
    $wpdb->query("DELETE FROM {$ut} WHERE global_product_sku LIKE 'G5T-%'");
    $wpdb->query("DELETE FROM {$ct} WHERE global_product_sku LIKE 'G5T-%'");
    $lids = array_map('intval', (array) $wpdb->get_col("SELECT local_ledger_id FROM {$p}local_ledger WHERE local_ledger_code LIKE 'G5T%' OR local_ledger_source_id LIKE 'pg:a5e%'"));
    if ($lids) {
        $in = implode(',', $lids);
        $metas = array_filter(array_map('intval', (array) $wpdb->get_col("SELECT local_ledger_meta_id FROM {$p}local_ledger WHERE local_ledger_id IN ({$in})")));
        $wpdb->query("DELETE FROM {$p}local_ledger_item WHERE local_ledger_id IN ({$in})");
        $wpdb->query("DELETE FROM {$p}local_ledger WHERE local_ledger_id IN ({$in})");
        if ($metas) $wpdb->query("DELETE FROM {$p}local_ledger_meta WHERE local_ledger_meta_id IN (" . implode(',', $metas) . ')');
    }
    $wpdb->query("DELETE FROM {$p}local_ledger_person WHERE local_ledger_person_phone = '0912000999'");
    if ($wpdb->get_var("SHOW TABLES LIKE '{$p}tgs_pos_mirror'")) $wpdb->query("DELETE FROM {$p}tgs_pos_mirror WHERE pg_id LIKE 'a5e%'");
    foreach (['counters', 'code_ranges', 'code_uses', 'local_orders', 'outbox', 'shifts'] as $n) $wpdb->query('DROP TABLE IF EXISTS ' . TGS_POS_Local_Api::table($n));
    delete_option(TGS_POS_Local_Api::SCHEMA_OPTION);
    if ($fence) add_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
};
$cleanup();
$list_id = (int) $wpdb->get_var("SELECT global_htsoft_price_list_id FROM {$lt} WHERE is_default = 1 AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY global_htsoft_price_list_id LIMIT 1");
check('có bảng giá mặc định', $list_id > 0);
$now = current_time('mysql');
$products = [
    'G5T-SP1' => [8, 'Hộp', [['Hộp', 1, 108000, 1], ['Thùng', 12, 1200000, 0]]],
    'G5T-SP2' => [10, 'Gói', [['Gói', 1, 22000, 1]]],
    'G5T-NOTAX' => [null, 'Cái', [['Cái', 1, 10000, 1]]],
];
foreach ($products as $sku => [$tax, $unit, $units]) {
    $wpdb->insert($pt, ['global_blog_id' => 1, 'global_product_sku' => $sku, 'global_product_name' => 'Hàng thử ' . $sku, 'global_product_unit' => $unit,
        'global_product_status' => '1', 'global_product_tax' => $tax, 'global_product_send_tax' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    foreach ($units as [$u, $ratio, $price, $def]) {
        $wpdb->insert($ut, ['global_product_sku' => $sku, 'convert_unit' => $u, 'convert_from_tgs' => 1, 'convert_to_htsoft' => $ratio, 'is_default_unit' => $def, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $wpdb->insert($ct, ['price_list_id' => $list_id, 'global_product_sku' => $sku, 'convert_unit' => $u, 'convert_from_tgs' => 1, 'convert_to_htsoft' => $ratio, 'unit_price' => $price, 'is_default_unit' => $def, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }
}
if (class_exists('TGS_POS_Price_List')) TGS_POS_Price_List::flush_cache();
if (class_exists('TGS_POS_Cache')) { TGS_POS_Cache::invalidate('global.price', ['blog_id' => $SITE]); TGS_POS_Cache::invalidate('global.pricing', ['blog_id' => $SITE]); }
$wpdb->insert("{$p}local_ledger", ['local_ledger_code' => 'G5T-N1', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
$nid = (int) $wpdb->insert_id;
foreach ([['G5T-SP1', 30], ['G5T-SP2', 5], ['G5T-NOTAX', 5]] as [$sku, $qty]) {
    $wpdb->insert("{$p}local_ledger_item", ['local_ledger_id' => $nid, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => $now, 'updated_at' => $now]);
}
$stock = static function ($sku) use ($SITE) {
    $r = TGS_POS_Doc_Lap_Rest::stock_rows([$sku], $SITE);
    return (float) $r[0]['available'];
};
check('tồn đầu: SP1 30, SP2 5', $stock('G5T-SP1') === 30.0 && $stock('G5T-SP2') === 5.0);

$today = $A::today();
$n = 0;
$draft = static function (array $over = []) use (&$n, $today) {
    $n++;
    $d = [
        'id' => sprintf('a5e%05d-0000-4000-8000-000000000000', $n), 'businessDate' => $today, 'shiftId' => 'x', 'exportReasonCode' => 'XBA',
        'customer' => ['phone' => '0912000999', 'name' => 'Khách thử G5'],
        'lines' => [
            ['lineId' => 'l1', 'productId' => 'G5T-SP1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 2, 'clientUnitPrice' => 108000],
            ['lineId' => 'l2', 'productId' => 'G5T-SP2', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 1, 'clientUnitPrice' => 22000],
        ],
        'promotionSelections' => [], 'payment' => ['mode' => 'cash', 'cashGiven' => 300000], 'clientTotal' => 238000, 'coreVersion' => '', 'promotionsVersion' => '',
    ];
    foreach ($over as $k => $v) {
        if ($v === null) unset($d[$k]); else $d[$k] = $v;
    }
    return $d;
};
$post = static function (array $d, $device = 'MAY-1', array $h = []) {
    return g5_rest('POST', '/pos/orders', $d, $h + ['X-Device-Id' => $device, 'Idempotency-Key' => 'k-' . $d['id']]);
};
$count = static function ($table, $where = '1=1') use ($wpdb) { return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . TGS_POS_Local_Api::table($table) . " WHERE {$where}"); };

// G5_DUMP=<thư mục>: ghi phản hồi WP làm tệp mẫu cho lớp kiểm G1 của máy bán (react/src/api/inbound/__fixtures__/wp-g5, dữ liệu thử G5T).
$DUMP = (string) getenv('G5_DUMP');
$dump = [];
$keep = static function ($name, $data) use (&$dump, $DUMP) { if ($DUMP !== '') $dump[$name] = $data; };

/* ---------------- nguồn ketoan ---------------- */
g5_mode($SITE, null);
wp_set_current_user($staff);
[$st, $d] = $post($draft());
check('nguồn ketoan (mặc định) → 409 POS_SOURCE_KETOAN', $st === 409 && ($d['code'] ?? '') === 'POS_SOURCE_KETOAN', "$st");
[$st] = g5_rest('POST', '/pos/shifts/open', ['openingCash' => 0]);
check('nguồn ketoan: mở ca WP → 409', $st === 409, "$st");
g5_mode($SITE, 'local');

/* ---------------- ca ---------------- */
[$st, $d] = g5_rest('GET', '/pos/shifts/current');
check('chưa có ca → 404 SHIFT_NOT_FOUND', $st === 404 && ($d['error']['code'] ?? '') === 'SHIFT_NOT_FOUND', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('POST', '/pos/shifts/open', ['openingCash' => -1]);
check('tiền đầu ca âm → 422', $st === 422, "$st");
[$st, $d] = g5_rest('POST', '/pos/shifts/open', ['openingCash' => 500000]);
$shift = $d['data']['id'] ?? '';
$keep('shift-open', $d['data'] ?? null);
check('mở ca → 201 ShiftRef', $st === 201 && strpos($shift, 'ca-') === 0 && substr($d['data']['openedAt'] ?? '', -1) === 'Z', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('POST', '/pos/shifts/open', ['openingCash' => 1]);
check('mở ca khi đã có ca → 409 SHIFT_ALREADY_OPEN', $st === 409 && ($d['code'] ?? '') === 'SHIFT_ALREADY_OPEN' && ($d['error']['details']['shift']['id'] ?? '') === $shift, "$st " . wp_json_encode($d));
$r = TGS_POS_Source_Mode::set($SITE, 'ketoan', $boss);
check('còn ca mở → quản trị mạng không đổi được nguồn (409, chốt 24/12 ý 5)', is_wp_error($r) && $r->get_error_code() === 'tgs_pos_source_mode_shift_open' && TGS_POS_Source_Mode::get($SITE) === 'local');
$r = TGS_POS_Source_Mode::set($SITE, 'local', $boss);
check('đặt lại đúng nguồn đang có (không đổi) → không bị chặn', !is_wp_error($r));
check('shop local: đường bán độc lập sẵn sàng (trang vỏ mở màn bán khi đã tắt bắt buộc nối kế toán)', TGS_POS_React_Shell::standalone_ready($SITE) === true);

/* ---------------- đơn hợp lệ ---------------- */
[, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-1']);
$codes = $d['data']['codes'] ?? [];
$keep('reserve', isset($d['data']) ? ['codes' => array_slice($d['data']['codes'], 0, 5)] + $d['data'] : null);
check('máy 1 giữ 200 số', count($codes) === 200);
$d1 = $draft(['reservedCode' => $codes[0]]);
[$st, $d, $h] = $post($d1);
$order = $d['data']['order'] ?? [];
$keep('order-draft', $d1);
$keep('order-create', isset($d['data']) ? ['nextReservedCodes' => array_slice($d['data']['nextReservedCodes'], 0, 5)] + $d['data'] : null);
check('đơn hợp lệ → 201 { ok, data: { order, nextReservedCodes, einvoiceReview } }', $st === 201 && ($d['ok'] ?? null) === true && isset($d['data']['einvoiceReview']) && ($h['X-TGS-POS-Source'] ?? '') === 'wp-local', "$st " . substr(wp_json_encode($d), 0, 600));
check('đơn: số = số máy gửi, hoàn tất, tổng 238.000, thối 62.000, ca WP', ($order['code'] ?? '') === $codes[0] && $order['status'] === 'completed' && $order['total'] === 238000 && $order['payment']['change'] === 62000 && $order['shiftId'] === $shift, wp_json_encode($order));
check('đơn: thuế tách ngược (SP1 8%: 216.000 → 200.000 + 16.000)', $order['lines'][0]['amount'] === 200000 && $order['lines'][0]['taxAmount'] === 16000 && $order['subtotal'] + $order['taxTotal'] === 238000);
check('nextReservedCodes: 199 số còn lại, không có số vừa dùng', count($d['data']['nextReservedCodes']) === 199 && !in_array($codes[0], $d['data']['nextReservedCodes'], true));
$sale = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}local_ledger WHERE local_ledger_code = %s AND local_ledger_type = 10", $codes[0]), ARRAY_A);
check('sổ: phiếu bán loại 10 khoá pg:<id>, tổng 238.000', $sale && $sale['local_ledger_source_id'] === 'pg:' . $d1['id'] && (float) $sale['local_ledger_total_amount'] === 238000.0);
$kids = (array) $wpdb->get_col($wpdb->prepare("SELECT local_ledger_type FROM {$p}local_ledger WHERE local_ledger_source_id = %s ORDER BY local_ledger_type", 'pg:' . $d1['id']));
check('sổ: phiếu xuất (2) + phiếu thu (7) + phiếu bán (10)', $kids === ['2', '7', '10'], wp_json_encode($kids));
check('tồn trừ ngay: SP1 30 → 28, SP2 5 → 4', $stock('G5T-SP1') === 28.0 && $stock('G5T-SP2') === 4.0);
$ent = $wpdb->get_var($wpdb->prepare("SELECT entity FROM {$p}tgs_pos_mirror WHERE pg_id = %s LIMIT 1", $d1['id']));
check('bảng trạng thái bản sao: entity local_order', $ent === 'local_order', (string) $ent);
$ob = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $A::table('outbox') . ' WHERE ref_id = %s', $d1['id']), ARRAY_A);
$pl = $ob ? json_decode($ob['payload'], true) : [];
check('hộp thư đi: một dòng pos.order chờ gửi, mang số WP + offlineCreatedAt + chi nhánh + codeSource "wp"', $ob && $ob['topic'] === 'pos.order' && $ob['status'] === 'pending' && $pl['draft']['reservedCode'] === $codes[0] && !empty($pl['draft']['offlineCreatedAt']) && $pl['draft']['branchCode'] === $A::branch_code() && ($pl['draft']['codeSource'] ?? '') === 'wp', wp_json_encode($ob));
check('dòng đơn gốc: số, ca, tiền mặt vào két = tổng', $count('local_orders', "order_id = '{$d1['id']}' AND shift_id = '{$shift}' AND cash_in = 238000") === 1);

/* ---------------- gửi trùng ---------------- */
[$st, $d, $h] = $post($d1);
check('gửi trùng → 200 Idempotent-Replayed: true, đúng đơn cũ', $st === 200 && ($h['Idempotent-Replayed'] ?? '') === 'true' && ($d['data']['order']['code'] ?? '') === $codes[0], "$st");
check('gửi trùng: không thêm phiếu / dòng hộp thư / dòng đơn; tồn giữ 28', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}local_ledger WHERE local_ledger_source_id = %s", 'pg:' . $d1['id'])) === 3
    && $count('outbox') === 1 && $count('local_orders') === 1 && $stock('G5T-SP1') === 28.0);

/* ---------------- luật: 422, không ghi, không tốn số ---------------- */
$before = [$count('local_orders'), $count('outbox'), $count('code_uses')];
$rules = [
    'tổng lệch 1 đồng → TOTAL_MISMATCH' => [['clientTotal' => 237999], 'TOTAL_MISMATCH'],
    'giá máy cũ → PRICE_CHANGED' => [['lines' => [['lineId' => 'l1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 100000]], 'clientTotal' => 108000], 'PRICE_CHANGED'],
    'QR → PAYMENT_METHOD_NOT_ALLOWED (trước G8 chỉ tiền mặt)' => [['payment' => ['mode' => 'qr']], 'PAYMENT_METHOD_NOT_ALLOWED'],
    'ghi nợ một phần → DEBT_NOT_ALLOWED' => [['payment' => ['mode' => 'cash', 'cashGiven' => 238000, 'debt' => 1000]], 'DEBT_NOT_ALLOWED'],
    'đổi điểm / voucher → VOUCHER_NOT_AVAILABLE' => [['loyalty' => ['redeem' => ['lp_1_x']]], 'VOUCHER_NOT_AVAILABLE'],
    'giảm tay (chưa có quyền ở WP) → MANUAL_DISCOUNT' => [['lines' => [['lineId' => 'l1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000, 'manualDiscount' => ['kind' => 'amount', 'value' => 8000], 'manualReason' => 'quen']], 'clientTotal' => 100000], 'MANUAL_DISCOUNT'],
    'số BH… của kế toán → CODE_FROM_KETOAN' => [['reservedCode' => 'BH2612000001'], 'CODE_FROM_KETOAN'],
    'mã chưa khai thuế → TAX_NOT_DECLARED' => [['lines' => [['lineId' => 'l1', 'sku' => 'G5T-NOTAX', 'unitName' => 'Cái', 'unitQty' => 1, 'clientUnitPrice' => 10000]], 'clientTotal' => 10000], 'TAX_NOT_DECLARED'],
    'mã không có trong danh mục shop → NOT_SELLABLE' => [['lines' => [['lineId' => 'l1', 'sku' => 'G5T-KHONGCO', 'unitName' => 'Cái', 'unitQty' => 1, 'clientUnitPrice' => 1]], 'clientTotal' => 1], 'NOT_SELLABLE'],
    'tiền khách đưa thiếu → CASH_INSUFFICIENT' => [['payment' => ['mode' => 'cash', 'cashGiven' => 200000]], 'CASH_INSUFFICIENT'],
];
foreach ($rules as $name => [$over, $code]) {
    [$st, $d] = $post($draft($over + ['reservedCode' => $codes[1]]));
    check("luật: {$name}", $st === 422 && ($d['code'] ?? '') === $code && ($d['error']['details']['reason'] ?? '') === 'POS_' . $code && is_array($d['error']['details']['items'] ?? null) && !empty($d['error']['message']), "$st " . wp_json_encode($d));
}
check('đơn bị luật từ chối: không dòng đơn, không hộp thư, không tốn số', [$count('local_orders'), $count('outbox'), $count('code_uses')] === $before);
[$st, $d] = $post($draft(['saleSource' => 'KENH-KHONG-CO']));
check('kênh bán lạ → 400 POS_SALE_SOURCE', $st === 400 && ($d['error']['details']['reason'] ?? '') === 'POS_SALE_SOURCE', "$st " . wp_json_encode($d));
[$st, $d] = $post(['id' => 'x']);
check('thân thiếu id UUID → 400', $st === 400, "$st");

/* ---------------- tồn ---------------- */
[$st, $d] = $post($draft(['lines' => [['lineId' => 'l1', 'sku' => 'G5T-SP2', 'unitName' => 'Gói', 'unitQty' => 5, 'clientUnitPrice' => 22000]], 'clientTotal' => 110000, 'payment' => ['mode' => 'cash', 'cashGiven' => 110000]]));
check('thiếu tồn (SP2 còn 4, bán 5) → 409, details { reason: POS_STOCK_SHORT, items: [{ sku, need 5, have 4 }] }', $st === 409 && ($d['code'] ?? '') === 'OUT_OF_STOCK' && ($d['error']['details']['reason'] ?? '') === 'POS_STOCK_SHORT'
    && ($d['error']['details']['items'][0]['sku'] ?? '') === 'G5T-SP2' && (float) $d['error']['details']['items'][0]['need'] === 5.0 && (float) $d['error']['details']['items'][0]['have'] === 4.0, "$st " . wp_json_encode($d));
[$st, $d] = $post($draft(['lines' => [['lineId' => 'n1', 'sku' => 'G5T-NOTAX', 'unitName' => 'Cái', 'unitQty' => 1, 'clientUnitPrice' => 10000]], 'clientTotal' => 10000]));
check('luật: mã hàng của dòng lỗi nằm ở details.items (TAX_NOT_DECLARED → G5T-NOTAX, dòng n1)', $st === 422 && ($d['error']['details']['items'] ?? null) === [['sku' => 'G5T-NOTAX', 'lineId' => 'n1']], "$st " . wp_json_encode($d));
$d2 = $draft(['lines' => [['lineId' => 'l1', 'sku' => 'G5T-SP1', 'unitName' => 'thùng', 'unitQty' => 1, 'clientUnitPrice' => 1200000]], 'clientTotal' => 1200000, 'payment' => ['mode' => 'cash', 'cashGiven' => 1200000], 'reservedCode' => $codes[1], 'customer' => ['retail' => true]]);
[$st, $d] = $post($d2);
check('ĐVT thùng (tỉ lệ 12, viết thường vẫn nhận) → 201, tồn SP1 28 → 16', $st === 201 && $stock('G5T-SP1') === 16.0 && ($d['data']['order']['customer']['name'] ?? '') === 'Khách lẻ', "$st " . substr(wp_json_encode($d), 0, 400));

/* ---------------- số phiếu: P-0 không chặn bán vì số ---------------- */
[, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-2']);
$codes2 = $d['data']['codes'];
$d3 = $draft(['reservedCode' => $codes2[0]]);
[$st, $d] = $post($d3, 'MAY-1');
$c3 = $d['data']['order']['code'] ?? '';
check('số của máy khác → vẫn bán, WP cấp số mới (không lấy số máy kia)', $st === 201 && $c3 !== '' && $c3 !== $codes2[0] && !in_array($c3, $codes, true), "$st $c3");
$wpdb->update($A::table('code_ranges'), ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)], ['device_id' => 'MAY-1']);
$d4 = $draft(['reservedCode' => $codes[5]]);
[$st, $d] = $post($d4);
$c4 = $d['data']['order']['code'] ?? '';
check('dải của máy đã hết hạn → vẫn bán bằng số mới', $st === 201 && $c4 !== $codes[5] && $c4 !== '' && $c4 !== $c3, "$st $c4");
check('nextReservedCodes rỗng khi máy hết dải còn hạn', ($d['data']['nextReservedCodes'] ?? null) === []);
$dupc = (int) $wpdb->get_var("SELECT COUNT(*) FROM (SELECT local_ledger_code FROM {$p}local_ledger WHERE local_ledger_type = 10 AND local_ledger_source_id LIKE 'pg:a5e%' GROUP BY local_ledger_code HAVING COUNT(*) > 1) x");
check('không hai phiếu bán cùng số', $dupc === 0);

/* ---------------- bản sao kế toán không ghi đè đơn gốc ---------------- */
$doc = TGS_POS_Order_Mapper::to_mirror(array_merge($order, ['total' => 1]), ['blog_id' => $SITE, 'user_id' => $staff, 'entity' => 'order', 'version' => 99]);
$r = TGS_POS_Ledger_Mirror::apply($doc);
$total_now = (float) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_total_amount FROM {$p}local_ledger WHERE local_ledger_id = %d", (int) $sale['local_ledger_id']));
check('bản sao entity order (version cao hơn) cùng khoá → bỏ qua, phiếu giữ 238.000', !is_wp_error($r) && !empty($r['skipped']) && ($r['refused'] ?? '') === 'local_origin' && $total_now === 238000.0, wp_json_encode($r));
$doc['on_write'] = 'phpinfo';
$doc['entity'] = 'local_order';
$doc['id'] = 'a5e99999-0000-4000-8000-000000000000';
ob_start();
$r = TGS_POS_Ledger_Mirror::apply($doc);
$out = ob_get_clean();
check('on_write không phải Closure (chuỗi tên hàm) → không gọi', strpos($out, 'phpinfo') === false && !is_wp_error($r));
$wpdb->query($wpdb->prepare("UPDATE {$p}local_ledger SET local_ledger_code = CONCAT('G5T', local_ledger_code) WHERE local_ledger_source_id = %s", 'pg:' . $doc['id']));

/* ---------------- bootstrap của shop local ---------------- */
[$st, $d] = g5_rest('GET', '/pos/bootstrap', null, ['X-Device-Id' => 'MAY-2']);
if (isset($d['data'])) { $b = $d['data']; $b['reservedCodes']['sale'] = array_slice($b['reservedCodes']['sale'], 0, 5); $keep('bootstrap', $b); }
check('bootstrap shop local: openShift = ca WP, reservedCodes = số còn hạn của máy', $st === 200 && ($d['data']['openShift']['id'] ?? '') === $shift && count($d['data']['reservedCodes']['sale'] ?? []) === 200 && ($d['data']['sources']['source'] ?? '') === 'wp-local', "$st " . substr(wp_json_encode($d['data'] ?? $d), 0, 400));

/* ---------------- chốt ca ---------------- */
[$st, $d] = g5_rest('GET', '/pos/shifts/current');
$sum = $d['data'] ?? [];
$keep('shift-current', $d['data'] ?? null);
$sales = 238000 + 1200000 + 238000 + 238000;
check('ca hiện tại: 4 đơn, tổng, tiền mặt, két dự kiến = đầu ca + tiền mặt', $st === 200 && $sum['orderCount'] === 4 && $sum['total'] === $sales && $sum['cashSales'] === $sales && $sum['expectedCash'] === 500000 + $sales && $sum['blockers'] === [], wp_json_encode($sum));
[$st, $d] = g5_rest('POST', '/pos/shifts/close', ['shiftId' => 'ca-sai', 'countedCash' => 1]);
check('chốt sai ca → 409 SHIFT_MISMATCH', $st === 409 && ($d['code'] ?? '') === 'SHIFT_MISMATCH', "$st");
[$st, $d] = g5_rest('POST', '/pos/shifts/close', ['shiftId' => $shift, 'countedCash' => 500000 + $sales - 2000, 'note' => 'thiếu 2 nghìn']);
$keep('shift-close', $d['data'] ?? null);
check('chốt ca → báo cáo, chênh lệch −2.000', $st === 200 && ($d['data']['difference'] ?? null) === -2000 && ($d['data']['forced'] ?? null) === false && !empty($d['data']['closedAt']), "$st " . wp_json_encode($d));
[$st] = g5_rest('GET', '/pos/shifts/current');
check('sau chốt: không còn ca (404)', $st === 404);
[$st] = g5_rest('POST', '/pos/shifts/close', ['shiftId' => $shift, 'countedCash' => 1]);
check('chốt lại ca đã chốt → 404', $st === 404, "$st");

/* ---------------- quyền giảm tay / quà tay theo vai trò WP (chốt 24/12 ý 3) ---------------- */
$M = 'TGS_POS_Local_Manual';
$orig_roles = get_site_option($M::OPTION, null);
$orig_log = get_site_option($M::LOG, null);
delete_site_option($M::OPTION);
delete_site_option($M::LOG);
check('quyền giảm tay: mặc định không vai trò nào → nhân viên không có quyền', $M::roles() === [] && $M::allowed($staff) === false && $M::allowed($boss) === false);
$r = $M::set_roles(['tmd_pos_user'], $staff);
check('nhân viên shop tự cấp quyền → từ chối (403), không đổi', is_wp_error($r) && $r->get_error_code() === 'tgs_pos_manual_roles_forbidden' && $M::roles() === []);
$r = $M::set_roles(['tmd_pos_user', 'vai-tro-khong-co'], $boss);
check('vai trò lạ → từ chối cả lượt (422), không đổi', is_wp_error($r) && $r->get_error_code() === 'tgs_pos_manual_roles_invalid' && $M::roles() === []);
$md = $draft(['lines' => [['lineId' => 'm1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000, 'manualDiscount' => ['kind' => 'amount', 'value' => 8000], 'manualReason' => '  khách quen  ']],
    'clientTotal' => 100000, 'payment' => ['mode' => 'cash', 'cashGiven' => 100000]]);
[$st, $d] = $post($md);
check('chưa cấp: giảm tay → 422 MANUAL_DISCOUNT, câu báo như máy bán (RULE_MESSAGES)', $st === 422 && ($d['code'] ?? '') === 'MANUAL_DISCOUNT' && ($d['error']['message'] ?? '') === TGS_POS_Order_Rules::message('MANUAL_DISCOUNT', 'G5T-SP1'), "$st " . wp_json_encode($d));
[, $d] = g5_rest('GET', '/pos/bootstrap', null, ['X-Device-Id' => 'MAY-1']);
check('chưa cấp: bootstrap shop local manualPromo = false', ($d['data']['manualPromo'] ?? null) === false);
$r = $M::set_roles(['tmd_pos_user'], $boss);
$log = $M::log();
check('quản trị mạng cấp vai trò tmd_pos_user → lưu + nhật ký (người, cũ → mới)', !is_wp_error($r) && $M::roles() === ['tmd_pos_user'] && ($log[0]['user'] ?? 0) === $boss && $log[0]['from'] === [] && $log[0]['to'] === ['tmd_pos_user'], wp_json_encode([$r, $log]));
$M::set_roles(['tmd_pos_user'], $boss);
check('lưu lại đúng danh sách cũ → không thêm dòng nhật ký', count($M::log()) === 1);
check('có quyền = vai trò Ở SHOP ĐANG BÁN: nhân viên được, quản trị mạng (administrator, không trong danh sách) không tự có', $M::allowed($staff) === true && $M::allowed($boss) === false);
switch_to_blog(1);
check('vai trò ở shop khác không tính: nhân viên không có vai trò ở site 1 → không có quyền ở đó', $M::allowed($staff) === false);
restore_current_blog();
[, $d] = g5_rest('GET', '/pos/bootstrap', null, ['X-Device-Id' => 'MAY-1']);
check('đã cấp: bootstrap shop local manualPromo = true', ($d['data']['manualPromo'] ?? null) === true);
[$st, $d] = $post($md);
$ml = $d['data']['order']['lines'][0] ?? [];
check('đã cấp: giảm tay 8.000 (không trần) → 201, tổng 100.000, ghi chú dòng "Giảm tay: khách quen" như kế toán', $st === 201 && ($d['data']['order']['total'] ?? 0) === 100000 && ($ml['note'] ?? '') === 'Giảm tay: khách quen', "$st " . substr(wp_json_encode($d), 0, 600));
$ob = $wpdb->get_row($wpdb->prepare('SELECT payload FROM ' . $A::table('outbox') . ' WHERE ref_id = %s', $md['id']), ARRAY_A);
$pl = $ob ? json_decode($ob['payload'], true) : [];
check('hộp thư đi mang manualDiscount + lý do (kế toán hạch toán như KM, mã lý do riêng)', ($pl['draft']['lines'][0]['manualDiscount']['value'] ?? 0) === 8000 && trim((string) ($pl['draft']['lines'][0]['manualReason'] ?? '')) === 'khách quen');
[$st, $d] = $post($draft(['lines' => [['lineId' => 'm1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000, 'manualDiscount' => ['kind' => 'amount', 'value' => 8000], 'manualReason' => '   ']], 'clientTotal' => 100000]));
check('đã cấp nhưng lý do toàn khoảng trắng → 422 MANUAL_REASON_REQUIRED', $st === 422 && ($d['code'] ?? '') === 'MANUAL_REASON_REQUIRED', "$st");
[$st, $d] = $post($draft(['lines' => [['lineId' => 'm1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000, 'manualDiscount' => ['kind' => 'amount', 'value' => 8000], 'manualReason' => str_repeat('ă', 201)]], 'clientTotal' => 100000]));
check('lý do 201 ký tự → 422 MANUAL_REASON_TOO_LONG', $st === 422 && ($d['code'] ?? '') === 'MANUAL_REASON_TOO_LONG', "$st");
$gd = $draft(['lines' => [['lineId' => 'm1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000],
    ['lineId' => 'q1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 0, 'isGift' => true, 'giftKey' => 'tay:1', 'manualReason' => 'đền hàng móp']],
    'clientTotal' => 108000, 'payment' => ['mode' => 'cash', 'cashGiven' => 108000]]);
[$st, $d] = $post($gd);
$gl = $d['data']['order']['lines'][1] ?? [];
check('đã cấp: quà tay (giftKey tay:…) → 201, dòng quà 0đ, ghi chú "Quà ngoài CTKM: đền hàng móp"', $st === 201 && ($gl['amount'] ?? -1) === 0 && ($gl['note'] ?? '') === 'Quà ngoài CTKM: đền hàng móp', "$st " . substr(wp_json_encode($d), 0, 600));
[$st, $d] = $post($draft(['giftEntitlements' => [['policyKey' => 'BH18-1', 'sku' => 'G5T-SP2', 'given' => 0, 'entitled' => 1]]]));
check('hạ quà chương trình (given < entitled) không lý do → 422 GIFT_SHORT_REASON_REQUIRED', $st === 422 && ($d['code'] ?? '') === 'GIFT_SHORT_REASON_REQUIRED', "$st " . wp_json_encode($d));
$M::set_roles([], $boss);
[$st, $d] = $post($draft(['giftEntitlements' => [['policyKey' => 'BH18-1', 'sku' => 'G5T-SP2', 'given' => 0, 'entitled' => 1, 'reason' => 'khách không lấy']]]));
check('hạ quà có lý do → 201 kể cả khi không có quyền giảm tay (như kế toán)', $st === 201, "$st " . substr(wp_json_encode($d), 0, 300));
[$st, $d] = $post(array_merge($gd, ['id' => sprintf('a5e%05d-0000-4000-8000-000000000000', 90001)]));
check('thu lại quyền → quà tay bị chặn lại (422 MANUAL_DISCOUNT)', $st === 422 && ($d['code'] ?? '') === 'MANUAL_DISCOUNT', "$st");

/* ---------------- bắt buộc mở ca (BH17 requireOpenShift) + "mọi người" giảm tay từ kế toán ---------------- */
$sst = $wpdb->base_prefix . 'tgs_acc_md_sale_setting';
$sst_bak = $sst . '_g5bak';
$had_sst = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $sst));
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst}` TO `{$sst_bak}`");
$wpdb->query("CREATE TABLE `{$sst}` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, source VARCHAR(16) NOT NULL DEFAULT 'ketoan', source_code VARCHAR(191) NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1, content_hash CHAR(64) NOT NULL DEFAULT '', tenant_ref VARCHAR(64) NOT NULL DEFAULT '',
        scope_type VARCHAR(8) NOT NULL DEFAULT '', branch_code VARCHAR(32) NOT NULL DEFAULT '', setting_group VARCHAR(32) NOT NULL DEFAULT '',
        return_days INT NULL, return_cross_shop TINYINT(1) NULL, features TEXT NULL, sale_warehouse VARCHAR(32) NULL, gift_warehouse VARCHAR(32) NULL,
        gift_issue VARCHAR(255) NULL, payload LONGTEXT NULL, is_deleted TINYINT(1) NOT NULL DEFAULT 0, deleted_at DATETIME NULL, created_at DATETIME NULL,
        updated_at DATETIME NULL, pulled_at DATETIME NULL, PRIMARY KEY (id), UNIQUE KEY source_code (source, source_code), KEY is_deleted (is_deleted)
    ) " . $wpdb->get_charset_collate());
$feat = ['customerEdit' => false, 'stockOthers' => false, 'manualPromoAll' => false, 'sellOnCredit' => false, 'onlineOrders' => false, 'invoiceHold' => false, 'shipCollect' => false];
$wpdb->insert($sst, ['source_code' => 'G5TT|pos', 'tenant_ref' => 'G5TT', 'scope_type' => 'tenant', 'setting_group' => 'pos', 'features' => wp_json_encode($feat),
    'payload' => wp_json_encode(['tenant' => 'G5TT', 'scope' => 'tenant', 'values' => ['requireOpenShift' => true]])]);
[$st, $d] = g5_rest('GET', '/pos/bootstrap', null, ['X-Device-Id' => 'MAY-1']);
check('BH17 bắt buộc mở ca, chưa có ca WP → bootstrap requireOpenShift true, openShift null', ($d['data']['requireOpenShift'] ?? null) === true && array_key_exists('openShift', $d['data'] ?? []) && $d['data']['openShift'] === null, "$st " . substr(wp_json_encode($d['data'] ?? $d), 0, 300));
$before = [$count('local_orders'), $count('outbox')];
[$st, $d] = $post($draft());
check('bắt buộc mở ca, chưa mở → 409 SHIFT_NOT_OPEN, không ghi đơn / hộp thư', $st === 409 && ($d['code'] ?? '') === 'SHIFT_NOT_OPEN' && [$count('local_orders'), $count('outbox')] === $before, "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('POST', '/pos/shifts/open', ['openingCash' => 0]);
$shift2 = $d['data']['id'] ?? '';
$d5 = $draft(['lines' => [['lineId' => 'l1', 'sku' => 'G5T-SP1', 'unitName' => 'Hộp', 'unitQty' => 1, 'clientUnitPrice' => 108000]], 'clientTotal' => 108000, 'payment' => ['mode' => 'cash', 'cashGiven' => 108000]]);
[$st5, $d] = $post($d5);
check("mở ca rồi bán → 201, đơn thuộc ca mới", $st5 === 201 && ($d["data"]["order"]["shiftId"] ?? "") === $shift2 && $shift2 !== "", "$st5 $shift2 " . wp_json_encode($d));
$wpdb->update($sst, ['features' => wp_json_encode(['manualPromoAll' => true] + $feat)], ['source_code' => 'G5TT|pos']);
[, $d] = g5_rest('GET', '/pos/bootstrap', null, ['X-Device-Id' => 'MAY-1']);
check('kế toán bật "mọi người được giảm tay" (manualPromoAll) → shop local manualPromo = true dù vai trò chưa được chọn', ($d['data']['manualPromo'] ?? null) === true && $M::roles() === []);
[$st, $d] = $post(array_merge($gd, ['id' => sprintf('a5e%05d-0000-4000-8000-000000000000', 90002)]));
check('manualPromoAll → quà tay ghi được (201)', $st === 201, "$st");
[, $d] = g5_rest('GET', '/pos/shifts/current');
[$st] = g5_rest('POST', '/pos/shifts/close', ['shiftId' => $shift2, 'countedCash' => (int) ($d['data']['expectedCash'] ?? 0)]);
check('chốt ca thứ hai', $st === 200, "$st");
$wpdb->query("DROP TABLE `{$sst}`");
if ($had_sst) $wpdb->query("RENAME TABLE `{$sst_bak}` TO `{$sst}`");
if ($orig_roles === null) delete_site_option($M::OPTION); else update_site_option($M::OPTION, $orig_roles);
if ($orig_log === null) delete_site_option($M::LOG); else update_site_option($M::LOG, $orig_log);
$r = TGS_POS_Source_Mode::set($SITE, 'ketoan', $boss);
check('hết ca mở → quản trị mạng đổi được nguồn về ketoan', !is_wp_error($r) && TGS_POS_Source_Mode::get($SITE) === 'ketoan');
check('về ketoan → đường bán độc lập không sẵn sàng (như trước G5)', TGS_POS_React_Shell::standalone_ready($SITE) === false);
wp_set_current_user($staff);
[$st, $d] = $post($draft());
check('về ketoan → đường ghi WP đóng (409)', $st === 409 && ($d['code'] ?? '') === 'POS_SOURCE_KETOAN');

if ($DUMP !== '') {
    if (!is_dir($DUMP)) mkdir($DUMP, 0777, true);
    foreach ($dump as $name => $data) file_put_contents("$DUMP/$name.json", wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    echo '# đã ghi ' . count($dump) . " tệp mẫu vào $DUMP\n";
}

/* ---------------- dọn ---------------- */
$cleanup();
if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
else { $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']); wp_cache_delete('tgs_pos_sale_seq_bt', 'options'); }
g5_mode($SITE, $orig_mode);
restore_current_blog();
revoke_super_admin($boss);
require_once ABSPATH . 'wp-admin/includes/ms.php';
wpmu_delete_user($staff);
wpmu_delete_user($boss);
switch_to_blog($SITE);
$left = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}local_ledger WHERE local_ledger_code LIKE 'G5T%' OR local_ledger_source_id LIKE 'pg:a5e%'");
$tables = $A::has_table('local_orders') || $A::has_table('outbox');
restore_current_blog();
check('dọn: site thử về nguồn ketoan, không còn phiếu thử / bảng G5', TGS_POS_Source_Mode::get($SITE) === 'ketoan' && $left === 0 && !$tables, "left=$left");
g5_done();
