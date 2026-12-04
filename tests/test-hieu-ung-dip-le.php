<?php
/**
 * [2026-12-04 Võ Hoàng] Hiệu ứng động của giao diện theo dịp (Noel, Tết, Ngày Văn hoá Việt Nam) (đóng góp)
 * - Mỗi giao diện in <template id="pos-dip-le-hieu-ung"> đúng loại + nạp CSS hiệu ứng + nền tĩnh khi bật (has-hieu-ung).
 * - Phần tử chính có mặt: Noel (tuyết rơi, tuần lộc, người tuyết vẫy tay, đèn thông), Văn hoá (trống đồng xoay, chim lạc,
 *   sen), Tết (cánh hoa rơi, đèn lồng, lì xì, pháo hoa). Template không có script.
 * - Giao diện không có hiệu ứng (Trung Thu) không in template → máy bán không hiện nút.
 * - CSS hiệu ứng: mọi selector dưới class giao diện; keyframes chỉ đổi transform / opacity.
 *   php.exe -c <php.ini của site> wp-content/plugins/tgs_pos/tests/test-hieu-ung-dip-le.php
 */
if (php_sapi_name() !== 'cli') exit;
if (!defined('ABSPATH')) {
    $_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
    $_SERVER['REQUEST_URI'] = '/';
    require dirname(__DIR__, 4) . '/wp-load.php';
}
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$dir = dirname(__DIR__) . '/templates/front/partials/shop-theme/';
$cases = [
    ['theme-noel.php', 'noel', 'pos-shop-theme--noel', ['tgs-dl-tuyet--to', 'tgs-dl-tuyet--nho', 'tgs-dl-xe', 'tgs-dl-tuan-loc', 'tgs-dl-chan--a', 'tgs-dl-nguoi-tuyet__tay', 'tgs-dl-nguoi-tuyet__dau', 'tgs-dl-den--1']],
    ['theme-van-hoa.php', 'van-hoa', 'pos-shop-theme--van-hoa', ['tgs-dl-trong', 'van-hoa-trong-dong-xoay.svg', 'tgs-dl-chim__canh', 'tgs-dl-sen--trai', 'tgs-dl-sen--phai']],
    ['theme-tet.php', 'tet', 'pos-shop-theme--tet', ['tgs-dl-canh--mai', 'tgs-dl-canh--dao', 'tgs-dl-den-long--1', 'tgs-dl-li-xi', 'tgs-dl-phao--3']],
];
foreach ($cases as [$file, $loai, $cls, $marks]) {
    ob_start();
    include $dir . $file;
    $out = (string) ob_get_clean();
    check("$loai: in template đúng loại", substr_count($out, '<template id="pos-dip-le-hieu-ung" data-giao-dien="' . $loai . '">') === 1);
    check("$loai: nạp CSS hiệu ứng", strpos($out, 'assets/css/dip-le-hieu-ung.css?v=') !== false);
    check("$loai: nền tĩnh riêng khi bật hiệu ứng", strpos($out, ".$cls.has-hieu-ung::before") !== false);
    preg_match('#<template id="pos-dip-le-hieu-ung"[^>]*>(.*)</template>#s', $out, $m);
    $tpl = $m[1] ?? '';
    $miss = array_values(array_filter($marks, static function ($k) use ($tpl) { return strpos($tpl, $k) === false; }));
    check("$loai: đủ phần tử động", $miss === [], implode(', ', $miss));
    check("$loai: template không có script", stripos($tpl, '<script') === false && stripos($tpl, 'on' . 'load=') === false);
}

ob_start();
include $dir . 'theme-trung-thu.php';
$out = (string) ob_get_clean();
check('Trung Thu (không có hiệu ứng): không in template', strpos($out, 'pos-dip-le-hieu-ung') === false);

$css = (string) file_get_contents(dirname(__DIR__) . '/assets/css/dip-le-hieu-ung.css');
$body = preg_replace('#/\*.*?\*/#s', '', $css);
$bad = [];
// Selector: mọi khối quy tắc (ngoài @keyframes / @media) bắt đầu bằng class giao diện
$noKf = preg_replace('#@keyframes[^{]+\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}#s', '', $body);
$noKf = preg_replace('#@media[^{]+\{#', '', $noKf);
foreach (preg_split('/\}/', $noKf) as $blk) {
    $sel = trim((string) strstr($blk, '{', true));
    if ($sel === '') continue;
    foreach (explode(',', $sel) as $one) {
        if (!preg_match('/^\.pos-shop-theme--(noel|tet|van-hoa)\b/', trim($one))) $bad[] = trim($one);
    }
}
check('CSS: mọi selector dưới class giao diện', $bad === [], implode(' | ', array_slice($bad, 0, 5)));
preg_match_all('#@keyframes\s+([\w-]+)\s*\{((?:[^{}]*\{[^{}]*\})*)[^{}]*\}#s', $body, $kf, PREG_SET_ORDER);
$props = [];
foreach ($kf as $k) {
    preg_match_all('/([a-z-]+)\s*:/', $k[2], $pm);
    foreach ($pm[1] as $p) $props[$p] = true;
}
check('CSS: có keyframes', count($kf) >= 10, (string) count($kf));
check('CSS: keyframes chỉ đổi transform / opacity', array_diff(array_keys($props), ['transform', 'opacity']) === [], implode(',', array_keys($props)));
check('CSS: lớp động không nhận chuột / chạm', strpos($css, 'pointer-events: none') !== false);

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
