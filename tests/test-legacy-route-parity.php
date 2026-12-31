<?php
/** Run with php tests/test-legacy-route-parity.php in the repository. */
if (PHP_SAPI !== 'cli') exit;

define('ABSPATH', __DIR__);
define('TMDPOS_PLUGIN_PATH', dirname(__DIR__) . '/');
require TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-react-shell.php';

function add_action(...$args) {}
function add_filter(...$args) {}
function is_page($slug) { return false; }
function get_query_var($key) { return ''; }
function home_url($path) { return 'https://shop.example.test/branch' . $path; }
function wp_normalize_path($path) { return str_replace('\\', '/', $path); }
function nocache_headers() {}
function status_header($status) { echo "status=$status\n"; }
function esc_url($url) { return htmlspecialchars($url, ENT_QUOTES); }
function wp_safe_redirect($url, $status) { echo "status=$status\n$url\n"; }
// [2026-12-23] Q1: cổng mở màn bán (sale_gate). Mặc định mô phỏng shop ĐÃ nối kế toán (đường 302 / 410 như trước);
// TGS_TEST_GATE=on|off mô phỏng shop chưa từng nối với công tắc "Bắt buộc nối kế toán mới cho bán" bật / tắt.
define('TGS_POS_API_BASE', 'https://ketoan.example.test/api/v1/m');
function get_current_blog_id() { return 1; }
// [2026-12-23] Dấu "đã từng nối": shop đã nối thì cổng ghi dấu (add_option một lần). TGS_TEST_GATE=linked mô phỏng shop có dấu mà cầu nối tắt.
function is_multisite() { return false; }
function add_option($key, $value = '', $deprecated = '', $autoload = 'yes') { return true; }
// [2027-01-01] G9b (#325): shop chưa có dấu chỉ coi là đã nối khi cầu nối trả lời filter tgs_pos_ketoan_site_linked = true (bắt tay được +
// đã kéo danh mục cho site). Mặc định (TGS_TEST_GATE trống) mô phỏng shop ĐÃ nối nên cầu nối trả true; các ca on / off / linked giữ như cũ.
function apply_filters($tag, $value) {
    if ($tag === 'tgs_pos_ketoan_site_linked' && !in_array(getenv('TGS_TEST_GATE'), ['on', 'off', 'linked'], true)) return true;
    return $value;
}
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function get_bloginfo($key) { return 'Shop thử'; }
function current_user_can($cap) { return false; }
function admin_url($path = '') { return 'https://shop.example.test/branch/wp-admin/' . $path; }
final class TGS_Acc_Api_Client {
    public static function for_blog($id) { return new self(); }
    public function ready() { return !in_array(getenv('TGS_TEST_GATE'), ['on', 'off', 'linked'], true); }
}
final class TGS_POS_Site {
    public static function opt($blog_id, $key, $default = false) {
        if ($key === 'tgs_pos_ketoan_linked_at') return getenv('TGS_TEST_GATE') === 'linked' ? '1766448000' : $default;
        return getenv('TGS_TEST_GATE') === 'off' ? '0' : $default;
    }
}
function remove_query_arg($key, $url) {
    $parts = explode('?', $url, 2);
    parse_str($parts[1] ?? '', $query);
    unset($query[$key]);
    return $parts[0] . ($query ? '?' . http_build_query($query) : '');
}

if (($argv[1] ?? '') === '--request') {
    $_SERVER['QUERY_STRING'] = $argv[3];
    parse_str($_SERVER['QUERY_STRING'], $_GET);
    if (($argv[4] ?? '') === 'iframe') $_SERVER['HTTP_SEC_FETCH_DEST'] = 'iframe';
    if (($argv[5] ?? '') === 'marked') {
        // RULE-7-F3: page_template only marks the retired page; WordPress hands the theme template to template_include.
        TGS_POS_React_Shell::mark_retired_page($argv[2]);
        $kept = TGS_POS_React_Shell::redirect_legacy_page('/theme/page.php');
        echo "kept=$kept\n";
        exit;
    }
    TGS_POS_React_Shell::redirect_legacy_page(TMDPOS_PLUGIN_PATH . 'templates/front/' . $argv[2]);
    exit;
}

$passes = 0;
function expect($ok, $label) {
    global $passes;
    $passes++;
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function simulate($file, $query, $destination = '', $marked = '') {
    $cmd = array_map('escapeshellarg', [PHP_BINARY, __FILE__, '--request', $file, $query, $destination, $marked]);
    $process = proc_open(implode(' ', $cmd), [1 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start redirect scenario');
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0) throw new RuntimeException('Redirect scenario failed');
    return $out;
}

$routes = TGS_POS_React_Shell::LEGACY_ROUTES;
$router = file_get_contents(TMDPOS_PLUGIN_PATH . 'react/src/app/router.tsx');
preg_match_all("/path:\s*'([^']+)'/", $router, $paths);
expect(array_diff(array_values($routes), $paths[1]) === [], count($routes) . ' template mappings target registered React routes');

$base = 'https://shop.example.test/branch/pos/';
foreach ([
    ['pos-internal-transfers.php', 'status=pending', 'internal-transfers'],
    ['pos-stock-card.php', 'sku=100021001&from=2026-11-24&to=2026-11-25', 'stock-card'],
    ['pos-stock-ledger.php', 'from=2026-11-24&to=2026-11-25', 'stock-ledger'],
    ['pos-money-transfer.php', 'edit_ct_id=42', 'money-transfer-create'],
    ['pos-transfer-request.php', 'edit_po_id=71', 'transfer-request-form'],
    ['pos-sales-report.php', 'from=2026-12-01&to=2026-12-18&phone=0912345678', 'sales-report'],
    ['pos-sales-summary.php', 'from=2026-12-01&to=2026-12-18', 'sales-summary'],
    ['pos-sales-collection-report.php', 'from=2026-12-01&to=2026-12-18', 'sales-collection'],
    ['pos-category-sales-report.php', 'from=2026-12-01&to=2026-12-18', 'category-sales'],
    ['pos-daily-sales-report.php', 'from=2026-12-01&to=2026-12-18', 'daily-sales'],
    ['pos-expiring.php', 'hsd_filter=has_hsd', 'expiring-products'],
] as [$file, $params, $route]) {
    $target = $base . $route . '/?' . $params;
    expect(simulate($file, $params) === "status=302\n$target\n", "$route direct redirect preserves query");
    foreach (['iframe', 'compact_embed'] as $mode) {
        $out = $mode === 'iframe' ? simulate($file, $params, 'iframe') : simulate($file, $params . '&compact_embed=1');
        expect(str_starts_with($out, "status=410\n")
            && str_contains($out, 'href="' . esc_url($target) . '" target="_top"')
            && !str_contains($out, 'compact_embed'), "$route $mode keeps query in top-level link");
    }
}
$loader = file_get_contents(TMDPOS_PLUGIN_PATH . 'include/class-tmdpos-init.php');
$retired = [
    'assets/js/pos-sales-collection-report.js',
    'assets/js/pos-category-sales-report.js',
    'assets/js/pos-daily-sales-report.js',
    'assets/css/pos-category-sales-report.css',
];
foreach ($retired as $asset) {
    expect(!str_contains($loader, $asset) && !is_file(TMDPOS_PLUGIN_PATH . $asset),
        "retired report asset is absent from loader and release source: $asset");
}
// Legacy JS batch 22/12: only scripts with no loader left are retired. Scan every shipped text source
// (PHP, JS, CSS, JSON, templates, React bundle) except docs and tests for the exact file name.
function shipped_sources() {
    $skip = '#/(\.git|node_modules|docs|tests|react/src|react/e2e[^/]*|react/scripts|react/public)(/|$)#';
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TMDPOS_PLUGIN_PATH, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $rel = '/' . str_replace('\\', '/', substr($file->getPathname(), strlen(TMDPOS_PLUGIN_PATH)));
        if (preg_match($skip, $rel) || !preg_match('/\.(php|js|mjs|css|json|html|ps1)$/', $rel)) continue;
        $out[$rel] = file_get_contents($file->getPathname());
    }
    return $out;
}
$sources = shipped_sources();
// Theo dõi sản phẩm 22/12: Pos Expiring moved to React, so the shared PHP layout, its partials and the
// 12 remaining scripts + 3 stylesheets of the batch lost their last loader and were removed.
$retiredFiles = ['assets/js/pos-order-recon.js', 'assets/js/pos-shift-close.js'];
foreach (['pos-ui-system', 'pos-pagination', 'pos-order-detail-modal', 'pos-return-modal', 'pos-table-excel-tools',
    'pos-column-resizer', 'pos-smart-grid', 'pos-tab-sync', 'pos-mobile-subpage', 'pos-return-tax-preview',
    'pos-font-scale', 'pos-auto-reload'] as $js) $retiredFiles[] = "assets/js/$js.js";
foreach (['pos-ui-system', 'pos-column-resizer', 'pos-mobile-subpage'] as $css) $retiredFiles[] = "assets/css/$css.css";
foreach (['pos-layout-common', 'pos-ui-components', 'dat-ti-le-man', 'pos-change-password-modal'] as $partial)
    $retiredFiles[] = "templates/front/partials/$partial.php";
foreach ($retiredFiles as $asset) {
    $name = basename($asset);
    $hits = array_keys(array_filter($sources, fn($code) => str_contains($code, $name)));
    expect(!is_file(TMDPOS_PLUGIN_PATH . $asset) && $hits === [],
        "retired legacy file has no file and no shipped reference: $asset" . ($hits ? ' (' . implode(', ', $hits) . ')' : ''));
}
expect(!is_file(TMDPOS_PLUGIN_PATH . 'templates/front/pos-expiring.php')
    && ($routes['pos-expiring.php'] ?? '') === 'expiring-products', 'Pos Expiring template is retired and maps to the React route');
// Tích hợp đợt 2 (22/12): Pos Expiring goes through the same legacy-page table as every other retired page
// (mark_retired_page → redirect_legacy_page → redirect_retired), no special case and no literal template path.
expect(str_contains($loader, "array('', 'Pos Expiring', 'pos-expiring.php')")
    && str_contains($loader, 'TGS_POS_React_Shell::mark_retired_page($matched)')
    && !str_contains($loader, "redirect_retired('pos-expiring.php')")
    && !str_contains($loader, 'templates/front/pos-expiring.php'), 'page-title router marks Pos Expiring like every retired page instead of returning a missing template');
expect(!preg_match('/wp_enqueue_script\([^;]*(font-scale|auto-reload)/s', $loader), 'front loader no longer enqueues the font-scale or auto-reload script');
foreach (['pos-theme-accent.php', 'pos-sidebar.php'] as $kept) {
    expect(is_file(TMDPOS_PLUGIN_PATH . "templates/front/partials/$kept"), "partial still used by the React shell is kept: $kept");
}
foreach (['ajax.js', 'gift-product-functions.js', 'tgs-barcode-scanner.js', 'tgs-pos-lot-handler.js'] as $unknown) {
    expect(is_file(TMDPOS_PLUGIN_PATH . "assets/js/$unknown"), "UNKNOWN legacy script left untouched: $unknown");
}
$sale = simulate('pos-layout-tailwind.php', '');
expect(trim($sale) === "status=302\n" . rtrim($base, '/') . '/', 'old checkout layout opens the React entry point');
$embedded = simulate('pos-layout-tailwind.php', '', 'iframe');
expect(str_starts_with($embedded, "status=410\n") && str_contains($embedded, 'href="' . esc_url($base) . '" target="_top"'),
    'embedded old checkout layout links to the top-level React entry point');
// [2026-12-23] Q1: shop chưa từng nối → màn bán cũ trong khung báo giống /pos/ (không mở vỏ, không 410).
putenv('TGS_TEST_GATE=on');
$unconnected = simulate('pos-layout-tailwind.php', '', 'iframe');
expect(str_starts_with($unconnected, "status=503\n") && str_contains($unconnected, 'Cửa hàng chưa nối phần mềm kế toán'),
    'embedded old checkout layout, never connected + switch on: not-connected notice');
putenv('TGS_TEST_GATE=off');
$standalone = simulate('pos-layout-tailwind.php', '', 'iframe');
expect(str_starts_with($standalone, "status=503\n") && str_contains($standalone, 'Chế độ bán độc lập chưa sẵn sàng') && !str_contains($standalone, 'G3+G5'),
    'embedded old checkout layout, never connected + switch off: standalone-not-ready notice');
putenv('TGS_TEST_GATE=linked');
$linkedFrame = simulate('pos-layout-tailwind.php', '', 'iframe');
expect(str_starts_with($linkedFrame, "status=410\n") && str_contains($linkedFrame, 'target="_top"'),
    'embedded old checkout layout, once connected but bridge off: same 410 link to the React sale screen (not the not-connected notice)');
putenv('TGS_TEST_GATE');
expect(!is_dir(TMDPOS_PLUGIN_PATH . 'templates/front/partials/mobile-v2'), 'retired checkout templates are absent from release source');
// RULE-7-F3 (22/12): the page_template filter no longer hands removed template paths to WordPress. It marks the retired
// page by its old template name and the React shell redirects exactly as it did for the missing file.
preg_match('/function tmdpos_legacy_pages\(\)(.*?)\n\s*\}/s', $loader, $block);
preg_match_all("/array\('([^']*)', '([^']+)', '([^']+\.php)'\)/u", $block[1] ?? '', $pages, PREG_SET_ORDER);
expect(count($pages) === 35, count($pages) . ' legacy POS pages listed in Tmdpos_Init::tmdpos_legacy_pages (35 expected)');
preg_match_all("/(?:TMDPOS_PLUGIN_PATH)\s*\.\s*'templates\/front\/([^'\$]+\.php)'/", $loader, $literal);
$missingLiteral = array_values(array_filter($literal[1], fn($f) => !is_file(TMDPOS_PLUGIN_PATH . 'templates/front/' . $f)));
expect($missingLiteral === [], 'page_template filter hands no removed template path to WordPress' . ($missingLiteral ? ' (' . implode(', ', $missingLiteral) . ')' : ''));
$real = array_values(array_filter($pages, fn($p) => is_file(TMDPOS_PLUGIN_PATH . 'templates/front/' . $p[3])));
expect(count($real) === 0, 'no legacy POS page resolves to a real template any more (Pos Expiring retired 22/12)' . ($real ? ' (' . implode(', ', array_column($real, 3)) . ')' : ''));
$withoutRoute = [];
foreach ($pages as [$all, $slug, $title, $file]) {
    if ($file !== TGS_POS_React_Shell::LEGACY_SALE_TEMPLATE && !isset($routes[$file])) $withoutRoute[] = $file;
    $params = 'from=2026-12-01&to=2026-12-18';
    $before = simulate($file, $params);
    $after = simulate($file, $params, '', 'marked');
    expect($after === $before && str_starts_with($after, "status=302\n"), "$title: marked page redirects like the removed template ($file)");
    $beforeFrame = simulate($file, $params, 'iframe');
    $afterFrame = simulate($file, $params, 'iframe', 'marked');
    expect($afterFrame === $beforeFrame && str_starts_with($afterFrame, "status=410\n"), "$title: marked page inside the tab frame links to the top window");
}
expect($withoutRoute === [], 'every retired page has a React route' . ($withoutRoute ? ' (' . implode(', ', $withoutRoute) . ' fall back to /pos/)' : ''));
$plain = simulate('', '', '', 'marked');
expect($plain === "kept=/theme/page.php\n", 'pages that are not marked keep their template');
echo "$passes PASS, 0 FAIL\n";
