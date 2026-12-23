<?php
/**
 * Census MS0 (OKT-TOPO-4, open-setup 80 §4, P3): mã chạy của open-pos KHÔNG gọi thẳng hàm chỉ có ở multisite —
 * phải qua TGS_POS_Site (includes/class-tgs-pos-site.php). Gọi thẳng = fatal ở WordPress một site (okt-wp1 23/11).
 * Quét mọi tệp .php trừ tests/, tools/, vendor/, docs/ và chính lớp bao. Bỏ chú thích, chuỗi, phương thức (->, ::).
 *
 *   php tests/ms0-census-test.php      mã thoát 0 = xanh
 */
// [2026-11-23 05:45 PM Johnny Chu - Chu Hoàng Anh] OKT-TOPO-4 — census cùng luật với bridge / open-pos-backend. Hai tệp đường bán D002-6 được miễn (không sửa theo I-0; lời gọi trong đó đã có is_multisite() bao ngoài).

if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$fn = '/^(get_blog_option|update_blog_option|delete_blog_option|add_blog_option|switch_to_blog|restore_current_blog|get_sites|get_blog_details|wpmu_\w+|get_blog_permalink|get_site_url_by_id)$/';
$skip = '#^(tests|tools|vendor|node_modules|docs|assets|react)/#';
$hits = [];
$n = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $rel = ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($f->getPathname(), strlen($root))), '/');
    if (substr($rel, -4) !== '.php' || preg_match($skip, $rel) || in_array($rel, ['includes/class-tgs-pos-site.php', 'includes/class-tgs-pos-ketoan-events.php', 'includes/class-tgs-pos-ledger-mirror.php'], true) || strpos($rel, '.git/') === 0) {
        continue;
    }
    $n++;
    $tok = token_get_all(file_get_contents($f->getPathname()));
    foreach ($tok as $i => $t) {
        if (!is_array($t) || $t[0] !== T_STRING || !preg_match($fn, $t[1])) {
            continue;
        }
        // lời gọi hàm: token kế (bỏ khoảng trắng) là "(", token trước không phải ->, ::, function, new
        $j = $i + 1;
        while (isset($tok[$j]) && is_array($tok[$j]) && $tok[$j][0] === T_WHITESPACE) { $j++; }
        $k = $i - 1;
        while (isset($tok[$k]) && is_array($tok[$k]) && $tok[$k][0] === T_WHITESPACE) { $k--; }
        $prev = $tok[$k] ?? null;
        $prev_id = is_array($prev) ? $prev[0] : $prev;
        if (($tok[$j] ?? null) !== '(' || in_array($prev_id, [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true) || (defined('T_NULLSAFE_OBJECT_OPERATOR') && $prev_id === T_NULLSAFE_OBJECT_OPERATOR)) {
            continue;
        }
        $hits[] = "{$rel}:{$t[2]} {$t[1]}()";
    }
}
echo $hits ? 'SAI MS0: ' . count($hits) . " lời gọi thẳng hàm multisite ngoài TGS_POS_Site\n  " . implode("\n  ", $hits) . "\n" : "KẾT QUẢ: ĐẠT MS0 — 0 lời gọi thẳng hàm multisite ngoài TGS_POS_Site ({$n} tệp)\n";
exit($hits ? 1 : 0);
