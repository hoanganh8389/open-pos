<?php
/**
 * OKT-TOPO-4: TGS_POS_Site — WordPress MỘT SITE (không có hàm multisite) và MULTISITE (chuyển thẳng sang hàm gốc, cùng tham số).
 * Mỗi chế độ một tiến trình (hàm WP không định nghĩa lại được).
 *
 *   php tests/shop-site-test.php      mã thoát 0 = đạt hết
 */
// [2026-11-23 05:50 PM Johnny Chu - Chu Hoàng Anh] OKT-TOPO-4 — test lớp bao kiểu cài.

if (PHP_SAPI !== 'cli') {
    exit;
}

if ($argc < 2) {
    $fail = 0;
    foreach (['single', 'multi'] as $m) {
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $m . ' 2>&1', $out, $code);
        echo implode("\n", $out), "\n";
        $fail += $code ? 1 : 0;
    }
    echo $fail ? "KẾT QUẢ: SAI\n" : "KẾT QUẢ: ĐẠT 2/2 chế độ\n";
    exit($fail ? 1 : 0);
}

define('ABSPATH', __DIR__ . '/');
$GLOBALS['OPT'] = ['blogname' => 'Shop một site', 'home' => 'http://127.0.0.1:8096', 'siteurl' => 'http://127.0.0.1:8096'];
$GLOBALS['CALLS'] = [];
function get_current_blog_id() { return 1; }
function get_option($k, $d = false) { return $GLOBALS['OPT'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['OPT'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['OPT'][$k]); return true; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
if ($argv[1] === 'multi') {
    function is_multisite() { return true; }
    function get_main_site_id() { return 1; }
    foreach (['get_blog_option', 'update_blog_option', 'delete_blog_option', 'switch_to_blog', 'restore_current_blog', 'get_sites', 'get_blog_details'] as $f) {
        eval("function {$f}(...\$a) { \$GLOBALS['CALLS'][] = ['{$f}', \$a]; return '{$f}'; }");
    }
} else {
    function is_multisite() { return false; }
}
require dirname(__DIR__) . '/includes/class-tgs-pos-site.php';

$ok = 0; $fail = 0;
function check($n, $c) { global $ok, $fail; if ($c) { $ok++; } else { $fail++; echo "SAI [{$GLOBALS['argv'][1]}]: {$n}\n"; } }

if ($argv[1] === 'single') {
    check('không phải multisite', !TGS_POS_Site::is_ms() && TGS_POS_Site::current() === 1 && TGS_POS_Site::main() === 1);
    check('opt(blog hiện tại) = option của site', TGS_POS_Site::opt(1, 'blogname') === 'Shop một site' && TGS_POS_Site::opt(null, 'blogname') === 'Shop một site');
    check('opt(blog khác) = mặc định, không đọc nhầm option của site', TGS_POS_Site::opt(7, 'blogname', 'x') === 'x');
    check('set / del blog hiện tại; blog khác → false, không ghi', TGS_POS_Site::set(1, 'k', 'v') === true && $GLOBALS['OPT']['k'] === 'v' && TGS_POS_Site::set(7, 'k', 'w') === false && $GLOBALS['OPT']['k'] === 'v' && TGS_POS_Site::del(1, 'k') && !isset($GLOBALS['OPT']['k']));
    check('sites(ids) = [1]', TGS_POS_Site::sites(['fields' => 'ids', 'number' => 0]) === [1]);
    $s = TGS_POS_Site::sites(['number' => 0, 'deleted' => 0]);
    check('sites() = một đối tượng như WP_Site (blog_id, domain có cổng, path, cờ)', count($s) === 1 && $s[0]->blog_id === '1' && $s[0]->domain === '127.0.0.1:8096' && $s[0]->path === '/' && $s[0]->archived === '0');
    check('sites(count) = 1', TGS_POS_Site::sites(['count' => true]) === 1);
    check('details(1) có blogname / siteurl; details(7) = false', TGS_POS_Site::details(1)->blogname === 'Shop một site' && TGS_POS_Site::details(7) === false);
    check('switch_to(blog hiện tại) = true, blog khác = false; restore không lỗi', TGS_POS_Site::switch_to(1) === true && TGS_POS_Site::switch_to(7) === false && TGS_POS_Site::restore() === false);
    check('name()', TGS_POS_Site::name(1) === 'Shop một site');
} else {
    check('là multisite', TGS_POS_Site::is_ms());
    TGS_POS_Site::opt(5, 'blogname', 'd');
    TGS_POS_Site::set(5, 'k', 'v');
    TGS_POS_Site::del(5, 'k');
    TGS_POS_Site::switch_to(1); // cùng blog: VẪN gọi switch_to_blog (không đổi hành vi)
    TGS_POS_Site::restore();
    TGS_POS_Site::sites(['number' => 0, 'fields' => 'ids']);
    TGS_POS_Site::details(5);
    TGS_POS_Site::details();
    $want = [
        ['get_blog_option', [5, 'blogname', 'd']], ['update_blog_option', [5, 'k', 'v']], ['delete_blog_option', [5, 'k']],
        ['switch_to_blog', [1]], ['restore_current_blog', []], ['get_sites', [['number' => 0, 'fields' => 'ids']]],
        ['get_blog_details', [5]], ['get_blog_details', []],
    ];
    check('mọi hàm chuyển THẲNG sang hàm WordPress gốc, đúng tham số, đúng thứ tự', $GLOBALS['CALLS'] === $want);
    check('trả đúng giá trị của hàm gốc', TGS_POS_Site::opt(5, 'x') === 'get_blog_option' && TGS_POS_Site::switch_to(3) === 'switch_to_blog');
}
echo "  [{$argv[1]}] {$ok}/" . ($ok + $fail) . "\n";
exit($fail ? 1 : 0);
