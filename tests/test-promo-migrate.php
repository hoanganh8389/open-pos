<?php
/**
 * Test ÁNH XẠ khuyến mại cũ → khuôn sale.promo.* — TGS_POS_Promo_Migrate::map_policy() (hàm thuần, không cần DB) — NT-BH-025.
 *
 *   php wp-content/plugins/tgs_pos/tests/test-promo-migrate.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-tgs-pos-promo-migrate.php';

$failed = 0;
$check  = function ($name, $got, $want) use (&$failed) {
    $ok = $got === $want;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "\n       muốn " . json_encode($want, JSON_UNESCAPED_UNICODE) . "\n       được " . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $failed++;
    }
};
$ts = function ($d) {
    return (new DateTime($d . ' 00:00:00', new DateTimeZone('Asia/Ho_Chi_Minh')))->getTimestamp();
};
$row = function (array $over) use ($ts) {
    return $over + [
        'selling_policy_id' => 7, 'selling_policy_title' => 'CT thử', 'selling_policy_code' => 'KM-7', 'selling_policy_type' => 1,
        'selling_policy_status' => 1, 'selling_policy_priority' => 2, 'auto_apply' => 1,
        'selling_policy_start_date' => $ts('2026-11-01'), 'selling_policy_end_date' => $ts('2026-12-31') + 86399,
        'apply_to_blog_ids' => '[]', 'apply_to_batch_ids' => '[]', 'product_skus' => '[]', 'selling_rules' => '[]', 'selling_policy_meta' => '{}',
    ];
};
$opts = ['today' => '2026-11-18', 'branch_of' => [3 => 'CN01', 4 => '']];
$map = function (array $over) use ($row, $opts) {
    return TGS_POS_Promo_Migrate::map_policy($row($over), $opts);
};

echo "Giá cố định (1) → tiered\n";
$r = $map(['selling_rules' => json_encode([['type' => 'fixed_price', 'sku' => 'A', 'price' => 90000, 'min_qty' => 2]]), 'apply_to_blog_ids' => '[3]']);
$check('một mã → một mục, giữ mã cũ', [$r['reason'], count($r['items']), $r['items'][0]['key'], $r['items'][0]['ruleContract']], [null, 1, 'KM-7', 'sale.promo.tiered@1']);
$check('params: bậc unitPrice, ưu tiên đảo dấu, áp riêng, ngày VN', $r['items'][0]['params'], [
    'priority' => -2, 'exclusive' => true, 'skus' => ['A'], 'basis' => 'qty', 'tiers' => [['min' => 2, 'unitPrice' => 90000.0]],
    'validFrom' => '2026-11-01', 'validTo' => '2026-12-31']);
$check('chi nhánh + áp từ hôm nay (đã chạy)', [$r['items'][0]['branchCodes'], $r['items'][0]['effectiveFrom'], $r['items'][0]['sourceRef']], [['CN01'], '2026-11-18', 'tgs_selling_policy:7']);
$r = $map(['selling_rules' => json_encode([['type' => 'fixed_price', 'sku' => 'A', 'price' => 1, 'unit_ratio' => 4, 'unit_name' => 'Lốc']])]);
$check('ĐVT quy đổi ≠ 1 → không chuyển', $r['items'] === [] && strpos((string) $r['reason'], 'ĐVT') !== false, true);

echo "Giảm % / tiền (5) → tiered, mỗi mã một mục\n";
$r = $map(['selling_policy_type' => 5, 'selling_policy_code' => 'có dấu cách', 'selling_rules' => json_encode([
    ['type' => 'percent_discount', 'sku' => 'A', 'discount_percent' => 5, 'min_qty' => 1],
    ['type' => 'percent_discount', 'sku' => 'A', 'discount_percent' => 10, 'min_qty' => 6],
    ['type' => 'percent_discount', 'sku' => 'B', 'fixed_discount_amount' => 2000, 'min_qty' => 1],
])]);
$check('mã cũ sai khuôn → TSP-<id>-<n>, sourceRef theo mã hàng', array_map(function ($i) { return [$i['key'], $i['sourceRef']]; }, $r['items']),
    [['TSP-7-1', 'tgs_selling_policy:7:A'], ['TSP-7-2', 'tgs_selling_policy:7:B']]);
$check('bậc % tăng dần + amountPerUnit', [$r['items'][0]['params']['tiers'], $r['items'][1]['params']['tiers']],
    [[['min' => 1, 'pct' => 5.0], ['min' => 6, 'pct' => 10.0]], [['min' => 1, 'amountPerUnit' => 2000.0]]]);
$r = $map(['selling_policy_type' => 5, 'selling_rules' => json_encode([['type' => 'percent_discount', 'sku' => 'A', 'discount_percent' => 10, 'max_discount' => 5000]])]);
$check('% có trần tiền → không chuyển', $r['items'] === [] && $r['reason'] !== null, true);

echo "Mua X tặng Y (2)\n";
$r = $map(['selling_policy_type' => 2, 'selling_rules' => json_encode([['type' => 'buy_x_get_y', 'buy_items' => [['sku' => 'A', 'qty' => 2], ['sku' => 'A', 'qty' => 2], ['sku' => 'B', 'qty' => 3]], 'gift_options' => [['sku' => 'G', 'qty' => 1]]]])]);
$check('mỗi mã mua một mục, mã trùng tính một lần, không khối chung', array_map(function ($i) { return $i['params']; }, $r['items']), [
    ['buy' => ['sku' => 'A', 'qty' => 2.0], 'get' => ['sku' => 'G', 'qty' => 1.0], 'repeat' => true, 'validFrom' => '2026-11-01', 'validTo' => '2026-12-31'],
    ['buy' => ['sku' => 'B', 'qty' => 3.0], 'get' => ['sku' => 'G', 'qty' => 1.0], 'repeat' => true, 'validFrom' => '2026-11-01', 'validTo' => '2026-12-31'],
]);
$r = $map(['selling_policy_type' => 2, 'selling_rules' => json_encode([['type' => 'buy_x_get_y', 'buy_skus' => ['A'], 'buy_qty' => 1, 'gift_options' => [['sku' => 'G'], ['sku' => 'H']]]])]);
$check('nhiều quà cho chọn → không chuyển', $r['items'] === [] && $r['reason'] !== null, true);
$r = $map(['selling_policy_type' => 2, 'selling_policy_meta' => json_encode(['conditions' => ['min_order_total' => 100000]]), 'selling_rules' => json_encode([['type' => 'buy_x_get_y', 'buy' => ['sku' => 'A', 'qty' => 1], 'get' => ['sku' => 'G', 'qty' => 1]]])]);
$check('mua X tặng Y có điều kiện đơn tối thiểu → không chuyển', $r['items'] === [] && $r['reason'] !== null, true);

echo "Món rẻ nhất (15), voucher (10)\n";
$r = $map(['selling_policy_type' => 15, 'selling_policy_meta' => json_encode(['schedule' => ['weekdays_enabled' => 1, 'weekdays' => [6, 7], 'time_range_enabled' => 1, 'time_start' => '8:00', 'time_end' => '20:30']]),
    'selling_rules' => json_encode([['type' => 'buy_any_lowest_gift', 'eligible_skus' => ['A', ['sku' => 'B']], 'required_quantity' => 3, 'gift_quantity' => 1]])]);
$check('cheapest_free + thứ / giờ', [$r['items'][0]['ruleContract'], $r['items'][0]['params']['skus'], $r['items'][0]['params']['buyQty'], $r['items'][0]['params']['conditions']],
    ['sale.promo.cheapest_free@1', ['A', 'B'], 3, ['weekdays' => [6, 7], 'timeFrom' => '08:00', 'timeTo' => '20:30']]);
$r = $map(['selling_policy_type' => 10, 'selling_policy_code' => 'GIAM50K', 'apply_to_blog_ids' => '[3]', 'selling_policy_start_date' => $ts('2026-12-01'),
    'selling_policy_meta' => json_encode(['total_used' => 30]),
    'selling_rules' => json_encode([['type' => 'voucher', 'discount_type' => 'percent', 'discount_value' => 10, 'max_discount' => 50000, 'min_order_amount' => 300000, 'total_qty' => 100, 'per_customer' => 0]])]);
$check('voucher → order_discount + mã, quota còn lại, áp từ ngày bắt đầu tương lai', [
    $r['items'][0]['ruleContract'], $r['items'][0]['params']['tiers'], $r['items'][0]['params']['conditions'], $r['items'][0]['quota'], $r['items'][0]['effectiveFrom'], $r['warnings']],
    ['sale.promo.order_discount@1', [['minOrder' => 300000.0, 'pct' => 10.0, 'maxDiscount' => 50000.0]], ['couponCodes' => ['GIAM50K']], ['perBranch' => 70], '2026-12-01', []]);

echo "Không chuyển / cảnh báo\n";
$check('quà theo tổng đơn (14) → không chuyển', $map(['selling_policy_type' => 14, 'selling_rules' => '[{"type":"order_total_gift"}]'])['reason'] !== null, true);
$check('giá theo lô (4) → không chuyển', $map(['selling_policy_type' => 4, 'selling_rules' => '[{"type":"batch_price"}]'])['reason'] !== null, true);
$check('loại đơn chỉ sỉ → không chuyển', $map(['selling_rules' => '[{"type":"fixed_price","sku":"A","price":1}]', 'selling_policy_meta' => '{"conditions":{"order_types":{"wholesale":1}}}'])['reason'] !== null, true);
$r = $map(['selling_rules' => '[{"type":"fixed_price","sku":"A","price":1}]', 'apply_to_blog_ids' => '[3,4]']);
$check('site chưa nối chi nhánh → để trống cửa hàng + cảnh báo', [isset($r['items'][0]['branchCodes']), count($r['warnings'])], [false, 1]);
$r = $map(['selling_rules' => '[{"type":"fixed_price","sku":"A","price":1}]', 'auto_apply' => 0, 'selling_policy_code' => 'MA1']);
$check('không tự áp → điều kiện mã', $r['items'][0]['params']['conditions'], ['couponCodes' => ['MA1']]);

// [2026-11-29 02:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-064: lọc HSD cũ (hsd_filter) → price_lines@2 + lotFilter (trước bị bỏ qua) (đóng góp)
echo "Lọc HSD (NT-BH-064)\n";
$r = $map(['selling_rules' => json_encode([['type' => 'fixed_price', 'sku' => 'A', 'price' => 80000, 'hsd_filter' => ['mode' => 'month_year', 'year' => 2027, 'month' => 6]]])]);
$check('giá cố định lọc tháng HSD → price_lines@2 + expMonth', [$r['reason'], $r['items'][0]['ruleContract'], $r['items'][0]['params']['lines']], [null, 'sale.promo.price_lines@2', [['sku' => 'A', 'tiers' => [['min' => 1, 'unitPrice' => 80000.0]], 'lotFilter' => ['expMonth' => '2027-06']]]]);
$r = $map(['selling_policy_type' => 5, 'selling_rules' => json_encode([['type' => 'percent_discount', 'sku' => 'B', 'discount_percent' => 10, 'hsd_filter' => ['mode' => 'year', 'year' => 2027]], ['type' => 'percent_discount', 'sku' => 'C', 'discount_percent' => 5]])]);
$check('giảm % lọc năm HSD: mã B price_lines@2 expYear, mã C vẫn tiered', array_map(function ($i) { return [$i['ruleContract'], $i['params']['lines'][0]['lotFilter'] ?? null]; }, $r['items']), [['sale.promo.price_lines@2', ['expYear' => '2027']], ['sale.promo.tiered@1', null]]);
$r = $map(['selling_policy_type' => 5, 'selling_rules' => json_encode([['type' => 'percent_discount', 'sku' => 'B', 'discount_percent' => 10, 'min_qty' => 1, 'hsd_filter' => ['mode' => 'year', 'year' => 2027]], ['type' => 'percent_discount', 'sku' => 'B', 'discount_percent' => 20, 'min_qty' => 3]])]);
$check('cùng mã, luật lọc HSD khác nhau → không chuyển, nói rõ', strpos((string) $r['reason'], 'lọc hạn sử dụng khác nhau') !== false, true);
$check('giá theo lô (4) → hướng dẫn khai lại ở BH18', strpos((string) $map(['selling_policy_type' => 4, 'selling_rules' => '[{"type":"batch_price"}]'])['reason'], 'Theo lô hàng') !== false, true);

echo $failed ? "\n{$failed} ca FAIL\n" : "\nTất cả PASS\n";
exit($failed ? 1 : 0);
