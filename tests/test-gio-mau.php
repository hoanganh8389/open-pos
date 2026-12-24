<?php
// [2026-12-24 Võ Hoàng] G5 — cổng TG: luật kiểm đơn PHP phải ra đúng như TS trên ~1.000 giỏ mẫu (đóng góp)
/**
 * Chạy TGS_POS_Order_Rules::check() trên tests/golden-carts/gio-mau.json (do pos-core TS sinh và đóng băng, orderRules.golden.test.ts)
 * và so với kết quả TS ghi sẵn trong tệp: mã lỗi (thứ tự, dòng), tiền từng dòng, tổng, tiền thối. Lệch 1 đồng hoặc 1 mã → mã thoát 1.
 * Không cần WordPress / CSDL (hàm thuần). GATE-8 chạy: php -n ../tests/test-gio-mau.php (từ thư mục react/).
 *
 *   php tests/test-gio-mau.php [--verbose]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-tgs-pos-order-rules.php';

$file = __DIR__ . '/golden-carts/gio-mau.json';
$golden = json_decode((string) file_get_contents($file), true);
if (!is_array($golden) || empty($golden['carts'])) {
    fwrite(STDERR, "Không đọc được tệp giỏ mẫu: {$file}\n");
    exit(2);
}
$verbose = in_array('--verbose', $argv, true);

/** So hai giá trị JSON: số so theo giá trị (1 và 1.0 bằng nhau), mảng so theo khoá + thứ tự phần tử danh sách. */
function tgs_gio_mau_same($a, $b, $path, array &$diff)
{
    $num = static function ($v) { return is_int($v) || is_float($v); };
    if ($num($a) && $num($b)) {
        if ((float) $a !== (float) $b) $diff[] = "{$path}: PHP " . json_encode($a) . ' ≠ TS ' . json_encode($b);
        return;
    }
    if (is_array($a) && is_array($b)) {
        $ka = array_keys($a);
        $kb = array_keys($b);
        if ($ka !== $kb) {
            $diff[] = "{$path}: khoá PHP " . json_encode($ka) . ' ≠ TS ' . json_encode($kb);
            return;
        }
        foreach ($a as $k => $v) tgs_gio_mau_same($v, $b[$k], $path . '.' . $k, $diff);
        return;
    }
    if ($a !== $b) $diff[] = "{$path}: PHP " . json_encode($a, JSON_UNESCAPED_UNICODE) . ' ≠ TS ' . json_encode($b, JSON_UNESCAPED_UNICODE);
}

/** TS bỏ khoá undefined khi ghi JSON; PHP ghi null cho lineId / sku thiếu — bỏ null cùng cách trước khi so. */
function tgs_gio_mau_strip_null(array $issues)
{
    return array_map(static function ($i) {
        return array_filter($i, static function ($v) { return $v !== null; });
    }, $issues);
}

$bad = 0;
$ok = 0;
$codes = [];
foreach ($golden['carts'] as $cart) {
    $ctx = $cart['ctx'];
    $ctx['catalog'] = $golden['catalog'];
    $got = TGS_POS_Order_Rules::check($cart['draft'], $ctx);
    $got['issues'] = tgs_gio_mau_strip_null($got['issues']);
    $diff = [];
    tgs_gio_mau_same($got, $cart['expected'], $cart['id'], $diff);
    if ($diff) {
        $bad++;
        echo "  FAIL {$cart['id']}\n       " . implode("\n       ", array_slice($diff, 0, 5)) . "\n";
    } else {
        $ok++;
        if ($verbose) echo "  PASS {$cart['id']}\n";
    }
    foreach ($got['issues'] as $i) $codes[$i['code']] = ($codes[$i['code']] ?? 0) + 1;
}

// Ca cố định ngoài bộ sinh: làm tròn nửa đồng như Math.round (round() của PHP làm tròn trước tới 15 chữ số).
$extra = [
    ['js_round(5087.5) = 5088', TGS_POS_Order_Rules::js_round(5087.5), 5088.0],
    ['js_round(0.49999999999999994) = 0', TGS_POS_Order_Rules::js_round(0.49999999999999994), 0.0],
    ['js_round(-2.5) = -2', TGS_POS_Order_Rules::js_round(-2.5), -2.0],
    ['5.500 giảm 7,5% thuế 0% → 5.088 / 5.088 / 0', TGS_POS_Order_Rules::money(5500, 1, ['kind' => 'percent', 'value' => 7.5], 0), ['gross' => 5088.0, 'net' => 5088.0, 'tax' => 0.0]],
    ['3 hộp 216.000 thuế 8% → 648.000 / 600.000 / 48.000', TGS_POS_Order_Rules::money(216000, 3, null, 8), ['gross' => 648000.0, 'net' => 600000.0, 'tax' => 48000.0]],
];
foreach ($extra as [$name, $got, $want]) {
    $same = json_encode($got) === json_encode($want);
    echo ($same ? '  PASS ' : '  FAIL ') . $name . ($same ? '' : ' — được ' . json_encode($got)) . "\n";
    $same ? $ok++ : $bad++;
}

// [2026-12-24 Võ Hoàng] Câu báo thu ngân: PHP (TGS_POS_Order_Rules::message) == pos-core ruleMessage trên tệp cau-bao.json (đóng góp)
$msg = json_decode((string) file_get_contents(__DIR__ . '/golden-carts/cau-bao.json'), true);
$msg_bad = [];
if (!is_array($msg) || empty($msg['samples'])) {
    $msg_bad[] = 'không đọc được cau-bao.json';
} else {
    if ($msg['messages'] !== TGS_POS_Order_Rules::MESSAGES) $msg_bad[] = 'bảng câu báo PHP khác TS (khoá / thứ tự / chữ)';
    foreach ($msg['samples'] as [$code, $sku, $want]) {
        $got = TGS_POS_Order_Rules::message($code, $sku);
        if ($got !== $want) $msg_bad[] = "$code/$sku: PHP \"$got\" ≠ TS \"$want\"";
    }
}
echo ($msg_bad ? '  FAIL ' : '  PASS ') . 'câu báo PHP == TS (' . count($msg['samples'] ?? []) . ' mẫu)' . ($msg_bad ? "\n       " . implode("\n       ", array_slice($msg_bad, 0, 5)) : '') . "\n";
$msg_bad ? $bad++ : $ok++;

ksort($codes);
echo "\nMã lỗi gặp: " . json_encode($codes) . "\n";
echo "Giỏ mẫu TS == PHP: {$ok} đạt, {$bad} lệch (" . count($golden['carts']) . " giỏ + " . count($extra) . " ca cố định + câu báo)\n";
exit($bad ? 1 : 0);
