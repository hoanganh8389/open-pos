<?php
// [2026-12-30 Võ Hoàng] G7 — cổng bill Z: luật bill Z PHP phải ra đúng như TS trên bộ giỏ mẫu (đóng góp)
/**
 * Chạy TGS_POS_Bill_Z::apply() trên tests/golden-carts/z-mau.json (do pos-core TS sinh và đóng băng, billZ.golden.test.ts) và so với kết quả TS
 * ghi sẵn: mã lỗi, dòng lỗi, câu báo, cờ zBill / xuatVat / sendTax từng dòng, dòng bill chính / bill Z. Lệch 1 cờ → mã thoát 1.
 * Không cần WordPress / CSDL (hàm thuần). GATE-8 chạy: php -n ../tests/test-z-mau.php (từ thư mục react/).
 *
 *   php tests/test-z-mau.php [--verbose]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-tgs-pos-bill-z.php';

$file = __DIR__ . '/golden-carts/z-mau.json';
$golden = json_decode((string) file_get_contents($file), true);
if (!is_array($golden) || empty($golden['carts'])) {
    fwrite(STDERR, "Không đọc được tệp giỏ mẫu: {$file}\n");
    exit(2);
}
$verbose = in_array('--verbose', $argv, true);
$ok = 0;
$bad = 0;
$codes = [];
foreach ($golden['carts'] as $cart) {
    $got = TGS_POS_Bill_Z::apply($cart['input']);
    unset($got['tagged']);
    $a = json_encode($got, JSON_UNESCAPED_UNICODE);
    $b = json_encode($cart['expected'], JSON_UNESCAPED_UNICODE);
    if ($a !== $b) {
        $bad++;
        echo "  FAIL {$cart['id']}\n       PHP {$a}\n       TS  {$b}\n";
    } else {
        $ok++;
        if ($verbose) echo "  PASS {$cart['id']}\n";
    }
    $k = $got['ok'] ? ($got['z'] ? 'tach_z' : 'khong_tach') : $got['problem']['code'];
    $codes[$k] = ($codes[$k] ?? 0) + 1;
}

// Ca cố định ngoài bộ sinh: đọc tham số chương trình (khongVatCuaChinhSach) và khoá quà Z (zGiftKeysOf).
$extra = [
    ['noVatGifts + zGifts cũ, bỏ trùng / khoảng trắng', TGS_POS_Bill_Z::no_vat_of_params(['noVatGifts' => ['Q1', ' Q2 '], 'zGifts' => ['Q1', '', 'Q3'], 'noVatItems' => ['A', 'A']]), ['qua' => ['Q1', 'Q2', 'Q3'], 'hang' => ['A']]],
    ['tham số dạng đối tượng JSON', TGS_POS_Bill_Z::no_vat_of_params(json_decode('{"noVatItems":["B"]}')), ['qua' => [], 'hang' => ['B']]],
    ['không tham số', TGS_POS_Bill_Z::no_vat_of_params(null), ['qua' => [], 'hang' => []]],
    ['zGiftKeysOf: xuatVat false / z cũ, sắp xếp, bỏ trùng', TGS_POS_Bill_Z::z_gift_keys_of([
        ['sku' => 'Q2', 'xuatVat' => false, 'policyRef' => ['key' => 'KM-B']], ['sku' => 'Q1', 'z' => true, 'policyRef' => ['key' => 'KM-A']],
        ['sku' => 'Q1', 'z' => true, 'xuatVat' => false, 'policyRef' => ['key' => 'KM-A']], ['sku' => 'Q3', 'policyRef' => ['key' => 'KM-A']],
    ]), ['KM-A|Q1', 'KM-B|Q2']],
];
foreach ($extra as [$name, $got, $want]) {
    $same = json_encode($got) === json_encode($want);
    echo ($same ? '  PASS ' : '  FAIL ') . $name . ($same ? '' : ' — được ' . json_encode($got)) . "\n";
    $same ? $ok++ : $bad++;
}
ksort($codes);
echo "\nKết quả gặp: " . json_encode($codes) . "\n";
echo "Giỏ bill Z TS == PHP: {$ok} đạt, {$bad} lệch (" . count($golden['carts']) . ' giỏ + ' . count($extra) . " ca cố định)\n";
exit($bad ? 1 : 0);
