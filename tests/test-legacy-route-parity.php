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

function simulate($file, $query, $destination = '') {
    $cmd = array_map('escapeshellarg', [PHP_BINARY, __FILE__, '--request', $file, $query, $destination]);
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
$sale = simulate('pos-layout-tailwind.php', '');
expect(trim($sale) === "status=302\n" . rtrim($base, '/') . '/', 'old checkout layout opens the React entry point');
$embedded = simulate('pos-layout-tailwind.php', '', 'iframe');
expect(str_starts_with($embedded, "status=410\n") && str_contains($embedded, 'href="' . esc_url($base) . '" target="_top"'),
    'embedded old checkout layout links to the top-level React entry point');
expect(!is_dir(TMDPOS_PLUGIN_PATH . 'templates/front/partials/mobile-v2'), 'retired checkout templates are absent from release source');
echo "$passes PASS, 0 FAIL\n";
