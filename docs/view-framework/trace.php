<?php
// CLI only, on a disposable WordPress installation. Prints plugin-relative paths only.
if (PHP_SAPI !== 'cli' || getenv('POS_TRACE_DISPOSABLE') !== '1') exit(1);
$root = realpath($argv[1] ?? '');
if (!$root || !is_file($root . '/wp-load.php')) exit(2);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/shop2/';
require $root . '/wp-load.php';
if (!defined('TMDPOS_PLUGIN_PATH')) exit(3);
$plugin = realpath(TMDPOS_PLUGIN_PATH) . DIRECTORY_SEPARATOR;
$found = [];
foreach (get_included_files() as $path) {
    if (strpos($path, $plugin) !== 0) continue;
    $file = str_replace('\\', '/', substr($path, strlen($plugin)));
    $found[$file] = hash('sha256', str_replace("\r\n", "\n", file_get_contents($path)));
}
ksort($found);
echo json_encode($found, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
