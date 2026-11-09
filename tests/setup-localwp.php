<?php
/**
 * Dựng môi trường thử POS React trên một LocalWP TRỐNG (máy dev mới, chưa nạp dump): tạo blog 2 (shop2), bật mạng
 * các plugin TGS cần cho bản sao / hàng rào / QR / hoá đơn / chính sách, tạo bảng của tgs_shop_management cho blog 2,
 * bật POS React cho blog 2. Chạy lại nhiều lần không sao (chỉ thêm cái còn thiếu). CHỈ dùng trên máy dev.
 *
 * LocalWP: php.exe -c <site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/setup-localwp.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
if (!is_multisite()) { echo "Site không phải multisite.\n"; exit(1); }
wp_set_current_user(1);

$plugins = [
    'tgs_shop_management/tgs-shop-management.php',
    'tgs_pos/bizgpt-pos.php',
    'tgs_selling_policy/tgs-selling-policy.php',
    'thanh-toan-chuyen-khoan/ttck.php',
    'tgs-viettel-invoice/tgs-viettel-invoice.php',
];

// 1. Blog 2 = shop2
$domain = 'shop2.' . preg_replace('/^www\./', '', (string) get_network()->domain);
$blog2 = get_blog_id_from_url($domain, '/');
if (!$blog2) {
    $blog2 = wpmu_create_blog($domain, '/', 'Shop 2 (thử POS React)', 1, ['public' => 0], get_current_network_id());
    if (is_wp_error($blog2)) { echo 'Không tạo được blog 2: ' . $blog2->get_error_message() . "\n"; exit(1); }
    echo "Tạo blog {$blog2} ({$domain})\n";
} else {
    echo "Đã có blog {$blog2} ({$domain})\n";
}

// 2. Bật mạng các plugin (chạy hook kích hoạt ở blog chính)
foreach ($plugins as $p) {
    if (!file_exists(WP_PLUGIN_DIR . '/' . $p)) { echo "THIẾU tệp {$p}\n"; continue; }
    if (is_plugin_active_for_network($p)) { echo "Đã bật mạng: {$p}\n"; continue; }
    try {
        $r = activate_plugin($p, '', true, false);
        echo is_wp_error($r) ? "LỖI bật {$p}: " . $r->get_error_message() . "\n" : "Bật mạng: {$p}\n";
    } catch (Throwable $e) {
        echo "LỖI bật {$p}: " . $e->getMessage() . "\n";
    }
}

// 3. Bảng theo blog: chạy lại phần tạo bảng của tgs_shop_management + cài đặt POS cho blog 2
//    tgs_shop_management chốt tên bảng bằng hằng số theo blog LÚC NẠP (TGS_TABLE_LOCAL_LEDGER…), nên phải chạy trong
//    ngữ cảnh đúng blog: script tự gọi lại chính nó với host của shop2 (WP_HOST).
$cur = get_current_blog_id();
try {
    if (class_exists('TGS_Shop_Database')) { TGS_Shop_Database::activate(); echo "Bảng tgs_shop_management cho blog {$cur}: xong\n"; }
    if (function_exists('tmdpos_run_installers')) { tmdpos_run_installers(); echo "Cài đặt tgs_pos cho blog {$cur}: xong\n"; }
} catch (Throwable $e) {
    echo "LỖI tạo bảng blog {$cur}: " . $e->getMessage() . "\n";
}
if ($cur !== (int) $blog2) {
    putenv('WP_HOST=' . $domain);
    passthru(escapeshellarg(PHP_BINARY) . ' -c ' . escapeshellarg((string) php_ini_loaded_file()) . ' ' . escapeshellarg(__FILE__));
    exit;
}

// 4. POS React cho blog 2
update_blog_option((int) $blog2, 'tgs_pos_engine', 'react');
echo "Blog {$blog2}: tgs_pos_engine = react\n";

global $wpdb;
foreach (['wp_global_selling_policy', 'wp_global_product_name', $wpdb->get_blog_prefix($blog2) . 'local_ledger', $wpdb->get_blog_prefix($blog2) . 'local_ledger_item', $wpdb->get_blog_prefix($blog2) . 'local_ledger_person'] as $t) {
    echo str_pad($t, 40) . ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t ? 'có' : 'KHÔNG CÓ') . "\n";
}
