<?php
/**
 * [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: luật mật khẩu mới khi đổi trên POS (đóng góp)
 * Test TGS_POS_Password_Gateway::validate_next() (hàm thuần, không cần WP / DB).
 *
 *   php wp-content/plugins/tgs_pos/tests/test-password-rules.php
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/class-tgs-pos-password-gateway.php';

$failed = 0;
$check = function ($name, $got, $want) use (&$failed) {
    $ok = $got === $want;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . ($ok ? '' : "\n       muốn " . json_encode($want) . "\n       được " . json_encode($got)) . "\n";
    if (!$ok) $failed++;
};
$code = function ($current, $next) {
    $r = TGS_POS_Password_Gateway::validate_next($current, $next);
    return $r === null ? null : $r['code'] . '@' . $r['field'];
};

$check('thiếu mật khẩu hiện tại', $code('', 'abcdefgh'), 'missing_current@current');
$check('mới 7 ký tự → ngắn', $code('cu123456', 'abcdefg'), 'password_too_short@next');
$check('mới rỗng → ngắn', $code('cu123456', ''), 'password_too_short@next');
$check('mới đúng 8 ký tự → được', $code('cu123456', 'abcdefgh'), null);
$check('8 ký tự có dấu (đếm theo ký tự, không theo byte)', $code('cu123456', 'mậtkhẩuu'), null);
$check('7 ký tự có dấu → ngắn dù > 8 byte', $code('cu123456', 'mậtkhẩu'), 'password_too_short@next');
$check('trùng mật khẩu cũ → từ chối', $code('matkhau123', 'matkhau123'), 'password_same@next');
$check('khác hoa thường là khác', $code('matkhau123', 'MatKhau123'), null);
$check('câu báo tiếng Việt', TGS_POS_Password_Gateway::validate_next('a', 'b')['message'], 'Mật khẩu mới cần ít nhất 8 ký tự');

echo $failed ? "\n$failed FAIL\n" : "\nTất cả PASS\n";
exit($failed ? 1 : 0);
