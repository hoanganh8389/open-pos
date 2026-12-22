<?php
/**
 * Router cho `php -S` khi chạy tests/test-security-matrix.php trên WordPress multisite thư mục con (máy local, DB tạm).
 *   php -S 127.0.0.1:8765 -t <thư-mục-WP> <plugin>/tests/security-matrix-router.php
 * Bỏ tiền tố /shopN của site con như rewrite của multisite; mọi yêu cầu khác về index.php. Host luôn là DOMAIN_CURRENT_SITE.
 * Chỉ chạy dưới máy chủ dựng sẵn của PHP (`php -S`); gọi thẳng qua web server thật thì thoát ngay (GATE-4).
 */
if (PHP_SAPI !== 'cli-server') exit;
$root = $_SERVER['DOCUMENT_ROOT'];
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$inner = preg_match('#^/[a-z0-9_-]+(/(?:wp-admin|wp-includes|wp-content)/.*|/wp-[a-z-]+\.php)$#', $path, $m) && !is_file($root . $path) ? $m[1] : $path;
$file = $root . $inner;
if (is_dir($file)) $file = rtrim($file, '/') . '/index.php';
if (substr($inner, -4) === '.php' && is_file($file)) {
    $_SERVER['SCRIPT_FILENAME'] = $file;
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $path;
    chdir(dirname($file));
    require $file;
    return true;
}
if (is_file($file)) return false;
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
chdir($root);
require $root . '/index.php';
return true;
