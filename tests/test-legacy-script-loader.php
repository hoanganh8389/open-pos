<?php
// Run from an installed plugin on disposable WordPress. No database writes.
if (PHP_SAPI !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$root = __DIR__;
while ($root !== dirname($root) && !is_file($root . '/wp-load.php')) {
    $root = dirname($root);
}
if (!is_file($root . '/wp-load.php')) {
    fwrite(STDERR, "Install the plugin in a disposable WordPress site first.\n");
    exit(1);
}
ob_start();
require $root . '/wp-load.php';
ob_end_clean();

if (is_multisite()) switch_to_blog((int) (getenv('WP_BLOG') ?: 2));

function check_loader($label, $positive, $enqueue)
{
    $GLOBALS['wp_scripts'] = new WP_Scripts();
    $enqueue();
    $scripts = wp_scripts();
    $scripts->all_deps($scripts->queue);
    $unknown = ['ajax.js', 'gift-product-functions.js', 'tgs-barcode-scanner.js', 'tgs-pos-lot-handler.js'];
    $retired = ['pos-bctk-reports.js', 'pos-return-payment-modal.js', 'pos-vietinbank-transactions.js', 'pos-stock-max.js', 'pos-stock-max-new.js', 'pos-stock-report.js', 'pos-internal-transfers.js', 'pos-order-recon.js', 'pos-shift-close.js',
        // Theo dõi sản phẩm 22/12: Pos Expiring moved to React; the shared PHP layout and these twelve are gone.
        'pos-ui-system.js', 'pos-pagination.js', 'pos-order-detail-modal.js', 'pos-return-modal.js', 'pos-table-excel-tools.js',
        'pos-column-resizer.js', 'pos-smart-grid.js', 'pos-tab-sync.js', 'pos-mobile-subpage.js', 'pos-return-tax-preview.js',
        'pos-font-scale.js', 'pos-auto-reload.js'];
    $pluginPath = wp_parse_url(TMDPOS_PLUGIN_URL, PHP_URL_PATH);
    // 'jquery' = the front loader adds no plugin script at all; only the core jQuery handle is expected.
    $seenPositive = $positive === 'jquery' && in_array('jquery', $scripts->queue, true);
    foreach (array_unique(array_merge($scripts->queue, $scripts->to_do)) as $handle) {
        $path = wp_parse_url($scripts->registered[$handle]->src ?? '', PHP_URL_PATH);
        if (!is_string($path) || !str_starts_with($path, $pluginPath . 'assets/js/')) continue;
        $file = basename($path);
        if (in_array($file, $unknown, true) || in_array($file, $retired, true)) {
            throw new RuntimeException("$label enqueued $file");
        }
        $seenPositive = $seenPositive || $file === $positive;
    }
    if (!$seenPositive) throw new RuntimeException("$label did not enqueue expected $positive");
    echo "PASS $label\n";
}

// Exercise the current plugin callbacks without creating pages in the database.
$loader = (new ReflectionClass(Tmdpos_Init::class))->newInstanceWithoutConstructor();
$routes = [
    // Since 22/12 POS front pages enqueue no plugin script (font-scale / auto-reload retired with the PHP layout).
    'pos' => 'jquery',
    'pos-stock-card' => 'jquery',
    'pos-stock-max-existing' => 'jquery',
    'pos-vietinbank-transactions' => 'jquery',
    // Pos Expiring now redirects to the React route expiring-products.
    'pos-expiring' => 'jquery',
];
foreach ($routes as $slug => $positive) {
    $query = new WP_Query();
    $query->is_page = true;
    $query->queried_object = (object) ['post_name' => $slug, 'post_title' => $slug, 'ID' => 0];
    $GLOBALS['wp_query'] = $query;
    check_loader($slug, $positive, [$loader, 'front_style_script']);
}
$_GET['page'] = 'bizgpt-tmd-pos';
check_loader('admin POS', 'front-script.js', static function () use ($loader) {
    $loader->admin_scrit_style('toplevel_page_bizgpt-tmd-pos');
});
echo "6 PASS, 0 FAIL\n";
