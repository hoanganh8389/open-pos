<?php
// [2026-12-25 Võ Hoàng] G8 — cổng hoàn / đổi: luật trả PHP phải ra đúng như TS (chép luật kế toán) trên giỏ mẫu (đóng góp)
/**
 * Chạy TGS_POS_Return_Rules::check() trên tests/golden-carts/tra-mau.json (pos-core returnRules.golden.ts sinh và đóng băng) và so với kết
 * quả TS ghi sẵn: tiền hoàn / chưa thuế / thuế từng dòng, kho nhận, hạn, mã lỗi + câu báo + chi tiết. Lệch 1 đồng / 1 chữ → mã thoát 1.
 * Không cần WordPress / CSDL (hàm thuần). GATE-8 chạy: php -n ../tests/test-tra-mau.php (từ thư mục react/).
 *
 *   php tests/test-tra-mau.php [--verbose]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-tgs-pos-return-rules.php';

$file = __DIR__ . '/golden-carts/tra-mau.json';
$golden = json_decode((string) file_get_contents($file), true);
if (!is_array($golden) || empty($golden['cases'])) {
    fwrite(STDERR, "Không đọc được tệp giỏ mẫu hoàn / đổi: {$file}\n");
    exit(2);
}
$verbose = in_array('--verbose', $argv, true);

/** So hai giá trị JSON: số so theo giá trị đúng tuyệt đối (1 và 1.0 bằng nhau), mảng so theo khoá + thứ tự, chuỗi / bool / null so chặt. */
function tgs_tra_mau_same($a, $b, $path, array &$diff)
{
    $num = static function ($v) { return is_int($v) || is_float($v); };
    if ($num($a) && $num($b)) {
        if ((float) $a !== (float) $b) $diff[] = "{$path}: PHP " . json_encode($a) . ' ≠ TS ' . json_encode($b);
        return;
    }
    if (is_array($a) && is_array($b)) {
        $ka = array_map('strval', array_keys($a));
        $kb = array_map('strval', array_keys($b));
        if ($ka !== $kb) {
            $diff[] = "{$path}: khoá PHP " . json_encode($ka) . ' ≠ TS ' . json_encode($kb);
            return;
        }
        foreach ($a as $k => $v) tgs_tra_mau_same($v, $b[$k], $path . '.' . $k, $diff);
        return;
    }
    if ($a !== $b) $diff[] = "{$path}: PHP " . json_encode($a, JSON_UNESCAPED_UNICODE) . ' ≠ TS ' . json_encode($b, JSON_UNESCAPED_UNICODE);
}

$bad = 0;
$ok = 0;
$reasons = [];
foreach ($golden['cases'] as $c) {
    $got = TGS_POS_Return_Rules::check($c['input']);
    $diff = [];
    tgs_tra_mau_same($got, $c['expected'], $c['id'], $diff);
    if ($diff) {
        $bad++;
        echo "  FAIL {$c['id']}\n       " . implode("\n       ", array_slice($diff, 0, 5)) . "\n";
    } else {
        $ok++;
        if ($verbose) echo "  PASS {$c['id']}\n";
    }
    $k = isset($got['problem']) ? $got['problem']['reason'] : 'OK';
    $reasons[$k] = ($reasons[$k] ?? 0) + 1;
}

// Ca cố định: làm tròn nửa xa số 0 như roundMoney của kế toán (khác Math.round với số âm), số in như JS.
$extra = [
    ['round_money(2.5) = 3', TGS_POS_Return_Rules::round_money(2.5), 3.0],
    ['round_money(-2.5) = -3', TGS_POS_Return_Rules::round_money(-2.5), -3.0],
    ['round_money(0.49999999999999994) = 1 (như roundMoney JS của kế toán)', TGS_POS_Return_Rules::round_money(0.49999999999999994), 1.0],
    ['js_num(2.0) = "2"', TGS_POS_Return_Rules::js_num(2.0), '2'],
    ['js_num(0.1 + 0.2) như JS', TGS_POS_Return_Rules::js_num(0.1 + 0.2), '0.30000000000000004'],
    ['hạn 2026-12-30 + 3 ngày = 2027-01-02', TGS_POS_Return_Rules::deadline_of('2026-12-30', 3), '2027-01-02'],
    ['same_approved_lines khớp theo tình trạng', TGS_POS_Return_Rules::same_approved_lines([['lineId' => 'L1', 'qty' => 2]], [['lineId' => 'L1', 'qty' => 1], ['lineId' => 'L1', 'qty' => 1, 'condition' => 'good']]), true],
    ['same_approved_lines khác tình trạng', TGS_POS_Return_Rules::same_approved_lines([['lineId' => 'L1', 'qty' => 2]], [['lineId' => 'L1', 'qty' => 2, 'condition' => 'bad']]), false],
];
foreach ($extra as [$name, $got, $want]) {
    $same = json_encode($got) === json_encode($want);
    echo ($same ? '  PASS ' : '  FAIL ') . $name . ($same ? '' : ' — được ' . json_encode($got)) . "\n";
    $same ? $ok++ : $bad++;
}

ksort($reasons);
echo "\nKết quả gặp: " . json_encode($reasons) . "\n";
echo "Giỏ hoàn / đổi TS == PHP: {$ok} đạt, {$bad} lệch (" . count($golden['cases']) . " giỏ + " . count($extra) . " ca cố định)\n";
exit($bad ? 1 : 0);
