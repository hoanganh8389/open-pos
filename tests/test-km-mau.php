<?php
// [2026-12-25 Võ Hoàng] G7 — cổng KM: luật khuyến mãi Core bản PHP phải ra đúng như bản TS trên vectors Core + ~1.000 giỏ BH18 (đóng góp)
/**
 * So TGS_POS_Promo_Core (includes/promo-core) với kết quả bản TS (react/packages/pos-core/src/promo-core — chép Core) đã đóng băng:
 *   (a) tests/golden-carts/km-vectors.json → vectors: khuôn nhận tham số và ra đúng tham số sau khuôn; evaluate / explain / treatment / window;
 *   (b) km-vectors.json → schema: tham số sai / thiếu / thừa — khuôn nhận hay từ chối, tham số sau khuôn, publishChecks;
 *   (c) tests/golden-carts/km-mau.json → evaluate_policies trên từng giỏ BH18 (bảng "còn áp được" lấy từ giỏ).
 *   (d) [2026-12-30] tests/golden-carts/km-ngu-canh.json → điền nhóm / nhãn (cây nhóm + nhóm / nhãn từng mã) và dự phân lô (lô đã kéo) như
 *       withClasses / withLots của Core, rồi evaluate_policies: dòng sau điền + kết quả phải khớp bản TS.
 * Số so theo giá trị (1 và 1.0 bằng nhau), đối tượng không kể thứ tự khoá, danh sách theo thứ tự. Lệch → mã thoát 1; tệp không đọc được → 2.
 * Không cần WordPress / CSDL. GATE-8 chạy: php -n ../tests/test-km-mau.php (từ thư mục react/).
 *
 *   php tests/test-km-mau.php [--verbose]
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/promo-core/class-tgs-pos-promo-js.php';
require dirname(__DIR__) . '/includes/promo-core/class-tgs-pos-promo-core.php';

$verbose = in_array('--verbose', $argv, true);

function tgs_km_mau_load($name)
{
    $file = __DIR__ . '/golden-carts/' . $name;
    $raw = is_readable($file) ? file_get_contents($file) : false;
    $data = $raw === false ? null : json_decode($raw, false, 4096);
    if (!is_object($data)) {
        fwrite(STDERR, "Không đọc được tệp ca khuyến mãi: {$file}\n");
        exit(2);
    }
    return $data;
}

function tgs_km_mau_json($v)
{
    $s = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    if ($s === false) return var_export($v, true);
    return strlen($s) > 300 ? substr($s, 0, 300) . '…' : $s;
}

/**
 * So giá trị PHP ($got) với giá trị TS giải mã bằng json_decode(…, false) ($exp — đối tượng là stdClass).
 * Mảng PHP rỗng khớp cả [] lẫn {} (PHP không phân biệt), ngoài ra mảng danh sách chỉ khớp [] và mảng có khoá chỉ khớp {}.
 */
function tgs_km_mau_same($got, $exp, $path, array &$diff)
{
    $num = static function ($v) { return is_int($v) || is_float($v); };
    if ($num($got) && $num($exp)) {
        if ((float) $got !== (float) $exp && !(is_nan((float) $got) && is_nan((float) $exp))) $diff[] = "{$path}: PHP " . tgs_km_mau_json($got) . ' ≠ TS ' . tgs_km_mau_json($exp);
        return;
    }
    if (is_object($exp)) {
        $e = get_object_vars($exp);
        if (!is_array($got)) {
            $diff[] = "{$path}: PHP " . tgs_km_mau_json($got) . ' ≠ TS ' . tgs_km_mau_json($exp);
            return;
        }
        if ($got && array_keys($got) === range(0, count($got) - 1) && $e && array_keys($e) !== range(0, count($e) - 1)) {
            $diff[] = "{$path}: PHP là danh sách, TS là đối tượng";
            return;
        }
        $kg = array_map('strval', array_keys($got));
        $ke = array_map('strval', array_keys($e));
        sort($kg);
        sort($ke);
        if ($kg !== $ke) {
            $diff[] = "{$path}: khoá PHP " . tgs_km_mau_json($kg) . ' ≠ TS ' . tgs_km_mau_json($ke);
            return;
        }
        foreach ($e as $k => $v) tgs_km_mau_same($got[$k], $v, $path . '.' . $k, $diff);
        return;
    }
    if (is_array($exp)) {
        if (!is_array($got) || ($got && array_keys($got) !== range(0, count($got) - 1))) {
            $diff[] = "{$path}: PHP " . tgs_km_mau_json($got) . ' ≠ TS (danh sách) ' . tgs_km_mau_json($exp);
            return;
        }
        if (count($got) !== count($exp)) {
            $diff[] = "{$path}: độ dài PHP " . count($got) . ' ≠ TS ' . count($exp) . ' — PHP ' . tgs_km_mau_json($got) . ' / TS ' . tgs_km_mau_json($exp);
            return;
        }
        foreach ($exp as $i => $v) tgs_km_mau_same($got[$i], $v, $path . '[' . $i . ']', $diff);
        return;
    }
    if ($got !== $exp) $diff[] = "{$path}: PHP " . tgs_km_mau_json($got) . ' ≠ TS ' . tgs_km_mau_json($exp);
}

$fail_total = 0;
$shown = 0;
$report = static function ($label, array $diff) use ($verbose, &$fail_total, &$shown) {
    if (!$diff) {
        if ($verbose) echo "  PASS {$label}\n";
        return;
    }
    $fail_total++;
    if ($verbose || $shown < 15) {
        $shown++;
        echo "  FAIL {$label}\n       " . implode("\n       ", array_slice($diff, 0, $verbose ? 20 : 5)) . "\n";
    }
};

// (a) + (b) vectors và ca khuôn ───────────────────────────────────────────────────────────────────────────────────────
$vec = tgs_km_mau_load('km-vectors.json');
$va_ok = 0;
$va_bad = 0;
foreach ($vec->vectors as $n => $v) {
    $diff = [];
    $label = "vector #{$n} {$v->contract} — {$v->name}";
    try {
        $r = TGS_POS_Promo_Core::parse($v->contract, $v->params);
        if (!$r['ok']) {
            $diff[] = 'khuôn PHP từ chối tham số của vector';
        } else {
            tgs_km_mau_same($r['data'], $v->parsed, 'parsed', $diff);
            // Như golden.ts: evaluate trên tham số sau khuôn của TS (tách lỗi khuôn khỏi lỗi tính).
            $p = TGS_POS_Promo_Core::to_array($v->parsed);
            $out = TGS_POS_Promo_Core::evaluate($v->contract, $p, $v->input);
            tgs_km_mau_same($out, $v->output, 'output', $diff);
            tgs_km_mau_same(TGS_POS_Promo_Core::explain($v->contract, $p, TGS_POS_Promo_Core::to_array($v->output)), $v->explain, 'explain', $diff);
            tgs_km_mau_same(TGS_POS_Promo_Core::treatment($v->contract, TGS_POS_Promo_Core::to_array($v->output)), $v->treatment, 'treatment', $diff);
            tgs_km_mau_same(TGS_POS_Promo_Core::window($v->contract, $p), $v->window, 'window', $diff);
        }
    } catch (Throwable $e) {
        $diff[] = 'lỗi PHP: ' . $e->getMessage() . ' @' . $e->getLine();
    }
    $report($label, $diff);
    $diff ? $va_bad++ : $va_ok++;
}

$sb_ok = 0;
$sb_bad = 0;
foreach ($vec->schema as $n => $s) {
    $diff = [];
    $label = "khuôn #{$n} {$s->contract} — {$s->name}";
    try {
        $r = TGS_POS_Promo_Core::parse($s->contract, $s->params);
        if ($r['ok'] !== $s->ok) {
            $diff[] = 'khuôn PHP ' . ($r['ok'] ? 'nhận' : 'từ chối') . ', TS ' . ($s->ok ? 'nhận' : 'từ chối') . ' — tham số ' . tgs_km_mau_json($s->params);
        } elseif ($r['ok']) {
            tgs_km_mau_same($r['data'], $s->data, 'data', $diff);
            tgs_km_mau_same(TGS_POS_Promo_Core::publish_checks($s->contract, $r['data']), $s->publishIssues, 'publishIssues', $diff);
        }
    } catch (Throwable $e) {
        $diff[] = 'lỗi PHP: ' . $e->getMessage() . ' @' . $e->getLine();
    }
    $report($label, $diff);
    $diff ? $sb_bad++ : $sb_ok++;
}

// (c) giỏ BH18 ─────────────────────────────────────────────────────────────────────────────────────────────────────────
$km = tgs_km_mau_load('km-mau.json');
$c_ok = 0;
$c_bad = 0;
$stat = ['gifts' => 0, 'discounts' => 0, 'skipped' => 0, 'capped' => 0, 'pendingChoices' => 0];
foreach ($km->carts as $cart) {
    $diff = [];
    try {
        // Tham số giữ nguyên dạng giải mã (stdClass) để khuôn phân biệt {} với [] như zod; phần còn lại thành mảng.
        $defs = [];
        foreach ($cart->defs as $d) {
            $a = TGS_POS_Promo_Core::to_array($d);
            if (property_exists($d, 'params')) $a['params'] = $d->params;
            $defs[] = $a;
        }
        $avail = TGS_POS_Promo_Core::to_array($cart->availability);
        $got = TGS_POS_Promo_Core::evaluate_policies($defs, $cart->request, [
            'availability' => static function ($def) use ($avail) { return $avail[$def['policyKey']] ?? []; },
        ]);
        tgs_km_mau_same($got, $cart->expected, $cart->id, $diff);
    } catch (Throwable $e) {
        $diff[] = 'lỗi PHP: ' . $e->getMessage() . ' @' . $e->getLine();
    }
    $report("giỏ {$cart->id}", $diff);
    $diff ? $c_bad++ : $c_ok++;
    foreach ($stat as $k => $_) $stat[$k] += isset($cart->expected->$k) ? count($cart->expected->$k) : 0;
}

// (d) điền nhóm / nhãn / lô như Core ───────────────────────────────────────────────────────────────────────────────────
// [2026-12-30 Võ Hoàng] G7 — shop local: nhóm / nhãn / lô kéo về từ kế toán, điền như withClasses / withLots (đóng góp)
$ctx = tgs_km_mau_load('km-ngu-canh.json');
$x_ok = 0;
$x_bad = 0;
foreach ($ctx->carts as $cart) {
    $diff = [];
    try {
        $defs = [];
        foreach ($cart->defs as $d) {
            $a = TGS_POS_Promo_Core::to_array($d);
            if (property_exists($d, 'params')) $a['params'] = $d->params;
            $defs[] = $a;
        }
        $avail = TGS_POS_Promo_Core::to_array($cart->availability);
        $lookup = TGS_POS_Promo_Core::class_lookup(TGS_POS_Promo_Core::to_array($cart->groupOf), TGS_POS_Promo_Core::to_array($cart->brandOf), TGS_POS_Promo_Core::to_array($cart->parent));
        $pool = TGS_POS_Promo_Core::to_array($cart->lots);
        $branch = $cart->request->branchCode ?? null;
        $wc = static function ($ls) use ($lookup) { return TGS_POS_Promo_Core::fill_classes(TGS_POS_Promo_Core::to_array($ls), $lookup); };
        $wl = static function ($ls) use ($branch, $pool) { return TGS_POS_Promo_Core::fill_lots(TGS_POS_Promo_Core::to_array($ls), $branch, $pool); };
        tgs_km_mau_same($wl($wc($cart->request->lines)), $cart->filled, $cart->id . '.filled', $diff);
        $got = TGS_POS_Promo_Core::evaluate_policies($defs, $cart->request, [
            'availability' => static function ($def) use ($avail) { return $avail[$def['policyKey']] ?? []; }, 'with_classes' => $wc, 'with_lots' => $wl,
        ]);
        tgs_km_mau_same($got, $cart->expected, $cart->id, $diff);
    } catch (Throwable $e) {
        $diff[] = 'lỗi PHP: ' . $e->getMessage() . ' @' . $e->getLine();
    }
    $report("giỏ {$cart->id}", $diff);
    $diff ? $x_bad++ : $x_ok++;
}

// Ca cố định của phép tính kiểu JS.
$js = [
    ['round(-2.5) = -2', TGS_POS_Promo_Js::round(-2.5), -2.0],
    ['round(0.49999999999999994) = 0', TGS_POS_Promo_Js::round(0.49999999999999994), 0.0],
    ['str(0.1 + 0.2)', TGS_POS_Promo_Js::str(0.1 + 0.2), '0.30000000000000004'],
    ['str(3.0)', TGS_POS_Promo_Js::str(3.0), '3'],
    ['str(2.25)', TGS_POS_Promo_Js::str(2.25), '2.25'],
    ['vnd(1234567.8915)', TGS_POS_Promo_Js::vnd(1234567.8915), '1.234.567,892'],
    ['vnd(-5000)', TGS_POS_Promo_Js::vnd(-5000), '-5.000'],
    ['vnd(0.6)', TGS_POS_Promo_Js::vnd(0.6), '0,6'],
    ['date_ms(2027-02-29) = 2027-03-01', TGS_POS_Promo_Js::date_ms('2027-02-29'), TGS_POS_Promo_Js::date_ms('2027-03-01')],
    ['date_ms(2026-13-01) = NaN', TGS_POS_Promo_Js::date_ms('2026-13-01'), null],
    ['date_ms(2026-11-27)', TGS_POS_Promo_Js::date_ms('2026-11-27'), 1795737600000],
    ['localeCompare(a, B) < 0', TGS_POS_Promo_Js::locale_compare('a', 'B'), -1],
    ['localeCompare(a, A) < 0', TGS_POS_Promo_Js::locale_compare('a', 'A'), -1],
    ['localeCompare(_, -) < 0', TGS_POS_Promo_Js::locale_compare('l_1', 'l-1'), -1],
    ['localeCompare(9, a) < 0', TGS_POS_Promo_Js::locale_compare('9', 'a'), -1],
];
$js_bad = 0;
foreach ($js as $c) {
    if ($c[1] !== $c[2]) {
        $js_bad++;
        echo "  FAIL {$c[0]}: " . var_export($c[1], true) . ' ≠ ' . var_export($c[2], true) . "\n";
    }
}
$doc_err = false;
try {
    TGS_POS_Promo_Core::evaluate_policies([], ['docDate' => '25/12/2026', 'lines' => []]);
} catch (InvalidArgumentException $e) {
    $doc_err = true;
}
if (!$doc_err) {
    $js_bad++;
    echo "  FAIL docDate sai khuôn phải ném lỗi\n";
}

echo "Vectors Core: {$va_ok} khớp, {$va_bad} lệch (trên " . count($vec->vectors) . ")\n";
echo "Ca khuôn:     {$sb_ok} khớp, {$sb_bad} lệch (trên " . count($vec->schema) . ")\n";
echo "Giỏ BH18:     {$c_ok} khớp, {$c_bad} lệch (trên " . count($km->carts) . ") — quà {$stat['gifts']}, giảm {$stat['discounts']}, bỏ qua {$stat['skipped']}, kẹp trần {$stat['capped']}, chờ chọn quà {$stat['pendingChoices']}\n";
echo "Điền nhóm / nhãn / lô: {$x_ok} khớp, {$x_bad} lệch (trên " . count($ctx->carts) . ")\n";
echo 'Phép tính JS: ' . (count($js) + 1 - $js_bad) . ' khớp, ' . $js_bad . " lệch\n";
if ($fail_total || $js_bad) {
    echo "LỆCH: luật khuyến mãi PHP chưa khớp bản TS (chép Core) — sửa includes/promo-core, KHÔNG sửa tệp ca.\n";
    exit(1);
}
echo "OK: luật khuyến mãi PHP khớp bản TS trên mọi ca.\n";
exit(0);
