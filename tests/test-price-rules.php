<?php
/**
 * Test LUẬT GIÁ THEO ĐVT — TGS_POS_Price_List::resolve_unit_prices() (hàm thuần, không cần DB).
 *
 *   php wp-content/plugins/tgs_pos/tests/test-price-rules.php
 *
 * Luật (chốt 29/09/2026):
 *   Hàng chính : CHỈ bảng giá công ty — đúng ĐVT → quy đổi từ ĐVT công ty đang bán →
 *                không có thì không có giá. TUYỆT ĐỐI không lấy giá chi nhánh.
 *   Hàng thường: chi nhánh đúng ĐVT → quy đổi từ chi nhánh → công ty đúng ĐVT →
 *                quy đổi từ công ty.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/functions/class-tgs-pos-price-list.php';

$failed = 0;
$check  = function ($name, $got, $want) use (&$failed) {
    $ok = $got === $want;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "\n       muốn " . json_encode($want) . "\n       được " . json_encode($got)) . "\n";
    if (!$ok) {
        $failed++;
    }
};
$p = function (array $prices) {
    $out = [];
    foreach ($prices as $unit => $price) {
        $out[$unit] = ['unit_price' => $price];
    }
    return $out;
};
$st = [
    ['unit' => 'Hộp', 'ratio' => 1],
    ['unit' => 'Lốc_4', 'ratio' => 4],
    ['unit' => 'Thùng_24', 'ratio' => 24],
];
$r = function ($is_main, $shop, $comp) use ($st, $p) {
    return TGS_POS_Price_List::resolve_unit_prices($is_main, $st, $p($shop), $p($comp));
};

echo "Hàng CHÍNH\n";
$check('công ty có đúng ĐVT → lấy giá công ty, bỏ qua chi nhánh',
    $r(true, ['Hộp' => 7500.0, 'Lốc_4' => 29000.0], ['Hộp' => 8500.0, 'Lốc_4' => 32000.0]),
    ['Hộp' => 8500.0, 'Lốc_4' => 32000.0, 'Thùng_24' => 192000.0]);
$check('công ty chỉ khai Lốc_4=32.000 → Hộp = 8.000, Thùng = 192.000 (KHÔNG lấy Hộp 7.500 của chi nhánh)',
    $r(true, ['Hộp' => 7500.0], ['Lốc_4' => 32000.0]),
    ['Hộp' => 8000.0, 'Lốc_4' => 32000.0, 'Thùng_24' => 192000.0]);
$check('quy đổi theo ĐVT công ty tỉ lệ LỚN nhất (ĐVT đang bán): Hộp 9.000 lẻ, Lốc 32.000 → Thùng 192.000',
    $r(true, [], ['Hộp' => 9000.0, 'Lốc_4' => 32000.0]),
    ['Hộp' => 9000.0, 'Lốc_4' => 32000.0, 'Thùng_24' => 192000.0]);
$check('công ty KHÔNG có giá nào, chi nhánh có → KHÔNG có giá (không fallback chi nhánh)',
    $r(true, ['Hộp' => 7500.0, 'Lốc_4' => 29000.0, 'Thùng_24' => 170000.0], []),
    ['Hộp' => null, 'Lốc_4' => null, 'Thùng_24' => null]);
$check('công ty khai Hộp = 0, không suy được → 0; chi nhánh có vẫn không lấy',
    $r(true, ['Hộp' => 7500.0], ['Hộp' => 0.0]),
    ['Hộp' => 0.0, 'Lốc_4' => null, 'Thùng_24' => null]);

echo "Hàng THƯỜNG\n";
$check('chi nhánh đúng ĐVT → lấy chi nhánh dù công ty có',
    $r(false, ['Hộp' => 7500.0], ['Hộp' => 8500.0]),
    ['Hộp' => 7500.0, 'Lốc_4' => 30000.0, 'Thùng_24' => 180000.0]);
$check('chi nhánh chỉ khai Lốc_4=30.000 → Hộp = 7.500 (quy đổi CHI NHÁNH trước), không lấy Hộp 8.000 của công ty',
    $r(false, ['Lốc_4' => 30000.0], ['Hộp' => 8000.0]),
    ['Hộp' => 7500.0, 'Lốc_4' => 30000.0, 'Thùng_24' => 180000.0]);
$check('chi nhánh không có gì → công ty đúng ĐVT, rồi quy đổi từ công ty',
    $r(false, [], ['Hộp' => 8000.0]),
    ['Hộp' => 8000.0, 'Lốc_4' => 32000.0, 'Thùng_24' => 192000.0]);
$check('chi nhánh khai Hộp = 0 (chưa có giá) → về công ty',
    $r(false, ['Hộp' => 0.0], ['Lốc_4' => 32000.0]),
    ['Hộp' => 8000.0, 'Lốc_4' => 32000.0, 'Thùng_24' => 192000.0]);
$check('không bên nào có giá → null',
    $r(false, [], []),
    ['Hộp' => null, 'Lốc_4' => null, 'Thùng_24' => null]);

echo $failed ? "\nCÓ LỖI ({$failed})\n" : "\nTẤT CẢ PASS\n";
exit($failed ? 1 : 0);
