<?php
// [2026-12-07 05:30 PM Võ Hoàng] NGHIEM-THU — kiểm REST phiếu BH10 kế toán lập trên màn Đơn hàng máy bán (đóng góp)
/**
 * Kiểm TGS_POS_Ketoan_Orders_Rest (GET tgs-pos/v1/ketoan-orders):
 *   - luật hiện (hàm thuần listed): Bán lẻ + đã duyệt + nguồn kế toán; loại nháp / xoá mềm (bỏ duyệt) / Bán buôn / phiếu trả / đơn máy bán;
 *   - khuôn dòng (to_order / to_line): tiền dòng, đã thu, khách, nguồn "ke-toan";
 *   - REST thật trên site shop (mặc định blog 2 = CN02): quyền, khoảng ngày, mọi dòng trả về đều qua luật hiện;
 *     KT_CODE=<số phiếu> KT_DATE=<ngày> → phiếu đó phải có (vd BH2612000003 ngày 2026-12-07 ở Shop 2).
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-ketoan-orders-rest.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

if (!class_exists('TGS_POS_Ketoan_Orders_Rest')) require_once dirname(__DIR__) . '/includes/class-tgs-pos-ketoan-orders-rest.php';
$R = 'TGS_POS_Ketoan_Orders_Rest';

// ── Luật hiện (hàm thuần) ──
$base = ['local_ledger_type' => 10, 'is_deleted' => 0, 'local_ledger_approver_status' => 1, 'local_ledger_software_source' => '["ketoan"]', 'local_ledger_source_id' => 'pg:abc'];
check('Bán lẻ đã duyệt của kế toán → hiện', $R::listed($base, []));
check('Bán lẻ (meta sale_type khác wholesale) → hiện', $R::listed($base, ['sale_type' => 'retail']));
check('Bán buôn → không hiện', !$R::listed($base, ['sale_type' => 'wholesale']));
check('bỏ duyệt (bản sao xoá mềm) → không hiện', !$R::listed(['is_deleted' => 1] + $base, []));
check('chưa duyệt → không hiện', !$R::listed(['local_ledger_approver_status' => 0] + $base, []));
check('phiếu trả BH11 (loại 11) → không hiện', !$R::listed(['local_ledger_type' => 11] + $base, []));
check('đơn máy bán (nguồn pos) → không hiện', !$R::listed(['local_ledger_software_source' => '["pos"]'] + $base, []));
check('không khoá pg: → không hiện', !$R::listed(['local_ledger_source_id' => ''] + $base, []));
check('nguồn dạng mảng cũng đọc được', $R::listed(['local_ledger_software_source' => ['ketoan']] + $base, []));

// ── Khuôn dòng (hàm thuần) ──
$line = $R::to_line(['local_ledger_item_id' => 492, 'global_product_name_id' => 1, 'local_product_sku' => '100021001', 'quantity' => 2, 'price' => 300926,
    'local_ledger_item_unit_quantity' => 2, 'local_ledger_item_unit_ratio' => 1, 'local_ledger_item_unit_name' => 'Lon', 'local_ledger_item_discount_amount' => 0,
    'local_ledger_item_tax_percent' => 8, 'local_ledger_item_tax_amount' => 48148, 'local_ledger_item_gift_type' => 0], 'Biomil');
check('dòng: giá gồm thuế một ĐVT, tiền chưa thuế, thuế', $line['unitPrice'] === 325000 && $line['amount'] === 601852 && $line['taxAmount'] === 48148 && $line['unitQty'] == 2 && $line['name'] === 'Biomil', wp_json_encode($line));
$gift = $R::to_line(['local_ledger_item_id' => 9, 'quantity' => 1, 'price' => 10000, 'local_ledger_item_tax_percent' => 8, 'local_ledger_item_tax_amount' => 0, 'local_ledger_item_gift_type' => 1, 'local_product_sku' => 'Q1'], '');
check('dòng quà: 0đ, tên = mã khi thiếu tên', $gift['isGift'] && $gift['amount'] === 0 && $gift['taxAmount'] === 0 && $gift['name'] === 'Q1');
$o = $R::to_order($base + ['local_ledger_code' => 'BH2612000003', 'local_ledger_total_amount' => '650000.000', 'created_at' => '2026-12-07 08:48:23',
    'local_ledger_person_meta' => '{"name":"Trà","phone":"0325899288"}'], ['payment_receipts' => [['method' => 'cash', 'label' => 'Tiền mặt', 'amount' => 600000], ['method' => 'transfer', 'amount' => 0]]], [$line]);
check('đơn: id kt:<phiếu>, nguồn ke-toan, mã, ngày', $o['id'] === 'kt:abc' && $o['source'] === 'ke-toan' && $o['sourceName'] === 'Kế toán' && $o['code'] === 'BH2612000003' && $o['businessDate'] === '2026-12-07', wp_json_encode($o));
check('đơn: đã thu = tổng phiếu thu > 0 (không vượt tổng), bỏ phần 0đ', $o['paid'] === 600000 && count($o['payments']) === 1 && $o['total'] === 650000);
check('đơn: khách theo SĐT', $o['customer'] === ['name' => 'Trà', 'phone' => '0325899288']);
$le = $R::to_order($base + ['local_ledger_total_amount' => 10, 'created_at' => '2026-12-07 08:00:00', 'local_ledger_person_meta' => '{"name":"Khách lẻ","phone":""}'], [], []);
check('đơn khách lẻ: không SĐT (máy bán không có nút Bán tiếp)', $le['customer'] === ['name' => 'Khách lẻ', 'phone' => ''] && $le['paid'] === 0);

// ── REST thật trên site shop ──
$BLOG = (int) (getenv('BLOG_ID') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
rest_get_server();
function req($query) {
    $r = new WP_REST_Request('GET', '/tgs-pos/v1/ketoan-orders');
    foreach ($query as $k => $v) $r->set_param($k, $v);
    $res = rest_do_request($r);
    return [$res->get_status(), $res->get_data()];
}
wp_set_current_user(0);
[$st] = req([]);
check('chưa đăng nhập → 401', $st === 401, "status $st");
wp_set_current_user(1);
[$st] = req(['from' => '2026-12-08', 'to' => '2026-12-01']);
check('đến trước từ → 422', $st === 422, "status $st");
[$st] = req(['from' => '2026-01-01', 'to' => '2026-12-31']);
check('quá 92 ngày → 422', $st === 422, "status $st");
$date = getenv('KT_DATE') ?: current_time('Y-m-d');
[$st, $data] = req(['from' => $date, 'to' => $date]);
check("blog $BLOG ngày $date → 200 mảng", $st === 200 && is_array($data), "status $st");
$ok = true;
foreach ((array) $data as $d) $ok = $ok && strpos($d['id'], 'kt:') === 0 && $d['source'] === 'ke-toan' && $d['businessDate'] === $date && is_array($d['lines']);
check('mọi dòng: id kt:, nguồn ke-toan, đúng ngày', $ok);
// Đối chiếu với bảng: mỗi dòng trả về là bản sao chưa xoá, nguồn kế toán, không bán buôn.
global $wpdb;
$bad = 0;
foreach ((array) $data as $d) {
    $row = $wpdb->get_row($wpdb->prepare("SELECT l.*, m.local_ledger_meta_value FROM {$wpdb->prefix}local_ledger l LEFT JOIN {$wpdb->prefix}local_ledger_meta m ON m.local_ledger_meta_id = l.local_ledger_meta_id WHERE l.local_ledger_source_id = %s AND l.local_ledger_type = 10", 'pg:' . $d['docId']), ARRAY_A);
    if (!$row || !$R::listed($row, (array) json_decode((string) $row['local_ledger_meta_value'], true))) $bad++;
}
check('đối chiếu bảng: mọi dòng qua luật hiện', $bad === 0, "$bad dòng lệch");
if ($code = getenv('KT_CODE')) {
    $hit = array_values(array_filter((array) $data, static function ($d) use ($code) { return $d['code'] === $code; }));
    check("phiếu $code có trong danh sách ngày $date", count($hit) === 1);
    if ($hit) echo '  ' . wp_json_encode(['code' => $hit[0]['code'], 'customer' => $hit[0]['customer'], 'total' => $hit[0]['total'], 'paid' => $hit[0]['paid'], 'lines' => count($hit[0]['lines'])], JSON_UNESCAPED_UNICODE) . "\n";
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
