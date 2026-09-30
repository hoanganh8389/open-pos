<?php
/**
 * Cổng HTsoft trước khi ra đơn — TGS_POS_HTsoft_Price_Guard::lines() + compare() (hàm thuần).
 *
 *   php wp-content/plugins/tgs_pos/tests/test-htsoft-price-guard.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/functions/class-tgs-pos-htsoft-price-guard.php';

$failed = 0;
$check = function ($name, $cond, $detail = '') use (&$failed) {
    echo ($cond ? '  PASS ' : '  FAIL ') . $name . ($cond || $detail === '' ? '' : "\n       " . $detail) . "\n";
    if (!$cond) {
        $failed++;
    }
};
$types = function (array $mm) {
    return array_map(function ($m) {
        return $m['sku'] . ':' . $m['type'];
    }, $mm);
};

// price = giá TRƯỚC thuế / ĐVT nhỏ nhất. Hộp 8% : 25.000 trước thuế → 27.000 gồm thuế.
$meta    = ['S1' => ['name' => 'Sữa 1', 'tax' => 8, 'is_kct' => 0], 'S2' => ['name' => 'Sữa 2', 'tax' => 8, 'is_kct' => 0]];
$catalog = ['S1' => ['name' => 'Sữa 1', 'tax' => 8, 'is_kct' => 0], 'S2' => ['name' => 'Sữa 2', 'tax' => 8, 'is_kct' => 0]];
$prices  = ['S1' => ['Hộp' => 27000.0, 'Lốc_4' => 108000.0], 'S2' => ['Hộp' => 27000.0]];

$lines = TGS_POS_HTsoft_Price_Guard::lines([
    ['sku' => 'S1', 'price' => 25000, 'unit_name' => 'Hộp', 'unit_ratio' => 1],
    ['sku' => 'S1', 'price' => 25000, 'unit_name' => 'Lốc_4', 'unit_ratio' => 4],
    ['sku' => 'S2', 'price' => 0, 'unit_name' => 'Hộp', 'unit_ratio' => 1],          // giá 0 → bỏ
    ['sku' => 'S2', 'price' => 25000, 'unit_name' => 'Hộp', 'unit_ratio' => 1, 'is_gift' => 1], // quà → bỏ
]);
$check('lines(): bỏ quà và dòng giá 0', count($lines) === 2);
$check('khớp hoàn toàn → không lệch', TGS_POS_HTsoft_Price_Guard::compare($lines, $prices, $meta, $catalog) === []);

$l = TGS_POS_HTsoft_Price_Guard::lines([['sku' => 'S1', 'price' => 25000.46, 'unit_name' => 'Hộp', 'unit_ratio' => 1]]);
$check('lệch làm tròn ≤ 1đ → coi như khớp', TGS_POS_HTsoft_Price_Guard::compare($l, $prices, $meta, $catalog) === []);

$l  = TGS_POS_HTsoft_Price_Guard::lines([['sku' => 'S1', 'price' => 24074.07, 'unit_name' => 'Hộp', 'unit_ratio' => 1]]); // 26.000 gồm thuế
$mm = TGS_POS_HTsoft_Price_Guard::compare($l, $prices, $meta, $catalog);
$check('giá giỏ 26.000 vs HTsoft 27.000 → lệch giá', $types($mm) === ['S1:price'] && $mm[0]['local'] == 26000 && $mm[0]['htsoft'] == 27000, json_encode($mm));

$mm = TGS_POS_HTsoft_Price_Guard::compare($lines, $prices, ['S1' => ['name' => 'Sữa 1', 'tax' => 10, 'is_kct' => 0]] + $meta, $catalog);
$check('HTsoft đổi thuế 8% → 10% → lệch thuế, báo MỘT lần cho mã dù giỏ có 2 ĐVT', count(array_keys($types($mm), 'S1:tax')) === 1, json_encode($types($mm)));

$mm = TGS_POS_HTsoft_Price_Guard::compare($lines, $prices, ['S1' => ['name' => 'Sữa 1', 'tax' => 0, 'is_kct' => 1]] + $meta, ['S1' => ['name' => 'Sữa 1', 'tax' => 0, 'is_kct' => 0]] + $catalog);
$check('KCT ↔ 0% (cùng %) vẫn là lệch thuế', in_array('S1:tax', $types($mm), true), json_encode($types($mm)));

$l  = TGS_POS_HTsoft_Price_Guard::lines([['sku' => 'S2', 'price' => 25000, 'unit_name' => 'Thùng', 'unit_ratio' => 24]]);
$mm = TGS_POS_HTsoft_Price_Guard::compare($l, $prices, $meta, $catalog);
$check('ĐVT không có trên HTsoft → lệch ĐVT', $types($mm) === ['S2:unit'], json_encode($mm));

$mm = TGS_POS_HTsoft_Price_Guard::compare($lines, ['S1' => ['Hộp' => null, 'Lốc_4' => null]] + $prices, $meta, $catalog);
$check('HTsoft không có giá (vd hàng chính công ty chưa khai) → chặn', $types($mm) === ['S1:price', 'S1:price'], json_encode($types($mm)));

$mm = TGS_POS_HTsoft_Price_Guard::compare($lines, $prices, ['S2' => $meta['S2']], $catalog);
$check('mã không có trên HTsoft → chặn, báo một lần', $types($mm) === ['S1:missing'], json_encode($types($mm)));

$msg = TGS_POS_HTsoft_Price_Guard::message([['sku' => 'S1', 'name' => 'Sữa 1', 'unit' => 'Hộp', 'type' => 'price', 'local' => 26000, 'htsoft' => 27000]]);
$check('thông báo rõ dòng: "Sữa 1 (Hộp): giá 26.000 → HTsoft 27.000"', strpos($msg, 'Sữa 1 (Hộp): giá 26.000 → HTsoft 27.000') !== false, $msg);

echo $failed ? "\nCÓ LỖI ({$failed})\n" : "\nTẤT CẢ PASS\n";
exit($failed ? 1 : 0);
