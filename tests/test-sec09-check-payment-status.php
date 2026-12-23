<?php
/**
 * [2026-12-23] POS-SEC-09 — action AJAX tgs_pos_check_payment_status (TGS_POS_Ajax_Order::check_payment_status) đã gỡ.
 *
 * Chạy độc lập, không cần WordPress: php tests/test-sec09-check-payment-status.php
 *
 * Action cũ nhận nonce đã cũ khi người dùng còn đăng nhập và có nhánh force_commit (đánh dấu yêu cầu thanh toán đã trả rồi ghi phiếu
 * bán từ payload chờ). Nơi gọi cuối cùng (assets/js/pos-payment.js) đã gỡ ở b1147284. Test này giữ cho action không quay lại:
 *  1. Không tệp PHP nào của plugin đăng ký wp_ajax_(nopriv_)tgs_pos_check_payment_status (quét token chuỗi, kể cả ghép chuỗi đơn giản).
 *  2. Lớp TGS_POS_Ajax_Order không còn hàm check_payment_status.
 *  3. Không mã chạy nào phía trình duyệt (assets, templates, React src + dist, service worker) gửi action đó.
 *  4. Bộ quét tự kiểm: chuỗi đăng ký cài thử phải bị bắt (tránh đạt rỗng).
 * Kiểm lúc chạy trên WordPress thật: tests/test-security-matrix.php (mục POS-SEC-09).
 */
if (PHP_SAPI !== 'cli') exit;

$root = dirname(__DIR__);
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 400) . "\n"; } }

const ACTION = 'tgs_pos_check_payment_status';

function files_under($root, $dirs, $re) {
    $out = [];
    foreach ($dirs as $d) {
        $p = $root . '/' . $d;
        if (is_file($p)) { if (preg_match($re, $p)) $out[] = $p; continue; }
        if (!is_dir($p)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($p, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $path = str_replace('\\', '/', $f->getPathname());
            if (preg_match('#/(node_modules|\.git|vendor)/#', $path)) continue;
            if (preg_match($re, $path)) $out[] = $path;
        }
    }
    return $out;
}

/** Các chuỗi hằng trong mã PHP (ghép 'a' . 'b' liền nhau thành một), bỏ chú thích. */
function php_strings($code) {
    $out = []; $buf = null;
    foreach (token_get_all($code) as $t) {
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
        if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) { $s = substr($t[1], 1, -1); $buf = $buf === null ? $s : $buf . $s; continue; }
        if ($t === '.' && $buf !== null) continue;
        if ($buf !== null) { $out[] = $buf; $buf = null; }
    }
    if ($buf !== null) $out[] = $buf;
    return $out;
}

function registers_action($code) {
    foreach (php_strings($code) as $s) if (preg_match('/^wp_ajax_(nopriv_)?' . ACTION . '$/', $s)) return true;
    return false;
}

function defines_method($code, $method) {
    $toks = token_get_all($code);
    for ($i = 0, $n = count($toks); $i < $n; $i++) {
        if (!is_array($toks[$i]) || $toks[$i][0] !== T_FUNCTION) continue;
        for ($j = $i + 1; $j < $n && is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE; $j++);
        if (isset($toks[$j]) && is_array($toks[$j]) && $toks[$j][0] === T_STRING && strcasecmp($toks[$j][1], $method) === 0) return true;
    }
    return false;
}

// 4. Tự kiểm bộ quét trước.
check('bộ quét bắt đăng ký trực tiếp', registers_action("<?php add_action('wp_ajax_" . ACTION . "', [__CLASS__, 'x']);"));
check('bộ quét bắt đăng ký ghép chuỗi', registers_action("<?php add_action('wp_ajax_' . '" . ACTION . "', 'x');"));
check('bộ quét bắt bản nopriv', registers_action("<?php add_action(\"wp_ajax_nopriv_" . ACTION . "\", 'x');"));
check('bộ quét bỏ qua chú thích', !registers_action("<?php // add_action('wp_ajax_" . ACTION . "', 'x');\n/* 'wp_ajax_" . ACTION . "' */"));
check('bộ quét bắt định nghĩa hàm', defines_method("<?php class A { public static function check_payment_status() {} }", 'check_payment_status'));

// 1. PHP của plugin.
$php = files_under($root, ['bizgpt-pos.php', 'uninstall.php', 'functions', 'include', 'includes', 'templates'], '/\.php$/');
check('có tệp PHP để quét', count($php) > 50, count($php));
$hits = [];
foreach ($php as $f) if (registers_action(file_get_contents($f))) $hits[] = substr($f, strlen($root) + 1);
check('không tệp PHP nào đăng ký wp_ajax_(nopriv_)' . ACTION, !$hits, implode(', ', $hits));

// 2. Hàm cũ đã gỡ, các hàm bên cạnh còn nguyên.
$order = file_get_contents($root . '/functions/ajax/class-tgs-pos-ajax-order.php');
check('TGS_POS_Ajax_Order không còn hàm check_payment_status', !defines_method($order, 'check_payment_status'));
foreach (['regenerate_payment_qr', 'get_payment_gateways', 'save_order', 'commit_pos_sale'] as $keep) {
    check("TGS_POS_Ajax_Order còn hàm $keep (chỉ gỡ đúng một action)", defines_method($order, $keep));
}
check('vẫn đăng ký tgs_pos_regenerate_payment_qr', in_array('wp_ajax_tgs_pos_regenerate_payment_qr', php_strings($order), true));

// 3. Mã phía trình duyệt.
$client = files_under($root, ['assets', 'templates', 'react/src', 'react/dist', 'react/e2e', 'react/e2e-wp', 'pos-sw.js'], '/\.(m?js|tsx?|html?|php)$/');
check('có tệp phía trình duyệt để quét', count($client) > 100, count($client));
$callers = [];
foreach ($client as $f) {
    $text = file_get_contents($f);
    if (strpos($text, ACTION) === false) continue;
    // Tệp PHP: chỉ tính chuỗi hằng (không tính chú thích).
    if (substr($f, -4) === '.php' && !in_array(ACTION, php_strings($text), true)) continue;
    $callers[] = substr($f, strlen($root) + 1);
}
check('không mã phía trình duyệt nào gọi ' . ACTION, !$callers, implode(', ', $callers));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
