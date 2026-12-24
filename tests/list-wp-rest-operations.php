<?php
/** Capture route registrations without loading WordPress or invoking handlers. */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__);

function add_action(...$args) {}
$operations = [];
function register_rest_route($namespace, $route, $options) {
    global $operations;
    $path = '/' . $namespace . $route;
    foreach (isset($options['methods']) ? [$options] : $options as $endpoint) {
        if (is_array($endpoint) && isset($endpoint['methods'])) {
            foreach (explode(',', $endpoint['methods']) as $method) {
                $operations[] = [trim($method), $path];
            }
        }
    }
}

foreach (array_merge(glob(__DIR__ . '/../includes/class-tgs-pos-*-rest.php'), [
    __DIR__ . '/../includes/class-tgs-pos-payment-transactions-gateway.php',
    __DIR__ . '/../includes/class-tgs-pos-qr-config-gateway.php',
    // [2026-12-24 Võ Hoàng] G5 — route ghi gốc của shop nguồn `local` (đóng góp)
    __DIR__ . '/../includes/class-tgs-pos-local-api.php',
    __DIR__ . '/../includes/class-tgs-pos-local-sequence.php',
    __DIR__ . '/../includes/class-tgs-pos-local-shift.php',
    __DIR__ . '/../includes/class-tgs-pos-local-orders.php',
    __DIR__ . '/../includes/class-tgs-pos-local-outbox.php',
    __DIR__ . '/../includes/class-tgs-pos-local-reconcile.php',
]) as $file) {
    require_once $file;
}
foreach (get_declared_classes() as $class) {
    if (str_starts_with($class, 'TGS_POS_') && is_callable([$class, 'routes'])) {
        $class::routes();
    }
}
echo json_encode($operations, JSON_THROW_ON_ERROR), PHP_EOL;
