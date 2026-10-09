<?php
/**
 * LẤP SỐ PHIẾU BÁN ĐÃ KHUYẾT — khai một số bị bỏ sót để ĐƠN KẾ TIẾP mang số đó.
 *
 * Dùng khi dãy mã đã thủng từ trước (vd Bảo Hà 09/10: có 20514, 20516 mà thiếu
 * 20515). Trang "cấu hình mã kế thừa" không làm được việc này: nó từ chối số
 * thấp hơn số cao nhất đang có trong sổ.
 *
 * Công cụ KHÔNG đổi mã phiếu nào và không đụng bộ đếm: chỉ ghi số khuyết vào sổ
 * giữ số; đơn bán kế tiếp của shop sẽ nhận đúng số đó, rồi dãy mã chạy tiếp
 * bình thường từ bộ đếm.
 *
 *   php wp-content/plugins/tgs_pos/tools/lap-so-khuyet.php --blog=95 --so=20515          # chạy thử
 *   php wp-content/plugins/tgs_pos/tools/lap-so-khuyet.php --blog=95 --so=20515 --apply  # ghi
 *   --so=20515,20531   nhiều số, cách nhau dấu phẩy (đơn kế tiếp lấy số nhỏ trước)
 *
 * Xem tgs_pos/docs/ma-phieu-hai-che-do.md.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) {
        $opt[$m[1]] = $m[2] ?? true;
    }
}

$cfg = (string) @file_get_contents(dirname(__DIR__, 4) . '/wp-config.php');
$def = function ($name, $fallback) use ($cfg) {
    return preg_match("/define\\(\\s*'" . $name . "'\\s*,\\s*'([^']*)'/", $cfg, $m) ? $m[1] : $fallback;
};
$_SERVER['HTTP_HOST']   = getenv('TGS_HOST') ?: $def('DOMAIN_CURRENT_SITE', 'localhost');
$_SERVER['REQUEST_URI'] = getenv('TGS_PATH') ?: $def('PATH_CURRENT_SITE', '/');
require dirname(__DIR__, 4) . '/wp-load.php';

$shop_blog = (int) ($opt['blog'] ?? 0);
$numbers = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($opt['so'] ?? ''))))));
$apply = !empty($opt['apply']);
if ($shop_blog <= 0 || !$numbers || !class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'offer_hole')) {
    fwrite(STDERR, "Dùng: php lap-so-khuyet.php --blog=<id shop> --so=<số>[,<số>…] [--apply]\n(hoặc tgs_pos trên máy này chưa phải bản có sổ giữ số)\n");
    exit(1);
}
if (is_multisite()) {
    switch_to_blog($shop_blog);
}

$C = 'TGS_POS_Sale_Code';
sort($numbers);
echo "═══ SHOP #{$shop_blog} — " . get_bloginfo('name') . ' — ' . ($apply ? 'GHI THẬT' : 'CHẠY THỬ (thêm --apply để ghi)') . " ═══\n";
echo 'Bộ đếm phiếu bán: ' . $C::current_sale_seq() . ' · mã kế tiếp hiện tại: ' . $C::peek() . "\n\n";

$bad = 0;
foreach ($numbers as $seq) {
    $code = $C::build_sale_code($C::site_prefix(), $seq, $C::sale_marker());
    $label = is_wp_error($code) ? (string) $seq : $code;
    if ($apply) {
        $why = $C::offer_hole($seq);
    } else {
        // chạy thử: cùng các điều kiện, không ghi
        $why = ($seq > $C::current_sale_seq()) ? 'Số này chưa tới lượt (lớn hơn bộ đếm) — không phải số khuyết.'
            : (($seq <= (int) $C::inherited_start()) ? 'Số này nằm dưới mốc kế thừa (thuộc phần mềm cũ).'
            : ((is_wp_error($code) || $C::sale_code_exists($code) || $C::sale_code_exists($code . 'Z')) ? 'Mã đã có phiếu bán — không khuyết.' : ''));
    }
    if ($why !== '') {
        $bad++;
        echo "  ✗ {$label}: {$why}\n";
    } else {
        echo "  ✓ {$label}: " . ($apply ? 'đã khai — đơn kế tiếp sẽ mang mã này' : 'khuyết thật, lấp được') . "\n";
    }
}

echo "\n" . ($apply ? 'Mã kế tiếp sẽ hiện trên tab: ' . $C::peek() : 'Chưa ghi gì.') . "\n";
if (is_multisite()) {
    restore_current_blog();
}
exit($bad ? 1 : 0);
