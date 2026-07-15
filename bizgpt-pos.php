<?php
/**
 * Plugin Name: TGS - POS Bán hàng
 * Description: Giao diện bán hàng mới, tích hợp với TGS Sync để đồng bộ dữ liệu sản phẩm và đơn hàng.
 * Plugin URI: http://bizgpt.vn/
 * Version: Beta 1.0.1
 * Author: TGS Team
 * Author URI: http://bizgpt.vn/
 * Text Domain: tgs-pos
 * Domain Path: /languages/
 * Requires at least: 5.1
 * Requires PHP: 7.4
 * Wp tested up to: 6.4.1
 *
 */

// Exit if accessed directly
defined('ABSPATH') || exit;
global $wpdb;

if (!defined('TMDPOS_PLUGIN_PATH')) {
    define('TMDPOS_PLUGIN_PATH', plugin_dir_path(__FILE__));
}

if (!defined('TMDPOS_PLUGIN_URL')) {
    define('TMDPOS_PLUGIN_URL', plugin_dir_url(__FILE__));
}

if (!defined('TMDPOS_IMAGE_PATH')) {
    define('TMDPOS_IMAGE_PATH', TMDPOS_PLUGIN_URL . 'assets/images/');
}

if (!defined('TMDPOS_PLUGIN_VERSION')) {
    define('TMDPOS_PLUGIN_VERSION', '1.2.1');
}

if (!defined('TMDPOS_POS_TABLE')) {
    define('TMDPOS_POS_TABLE', $wpdb->prefix . 'tmd_pos');
}

if (!function_exists('tmdpos_run_installers')) {
    /**
     * Install POS pages on activation.
     * Không tạo thêm bảng database riêng cho POS nữa.
     */
    function tmdpos_run_installers()
    {
        // Chỉ chuẩn bị các trang POS cần thiết, không đụng vào database.
        if (class_exists('Tmdpos_Init')) {
            $bootstrap = new Tmdpos_Init();
            if (method_exists($bootstrap, 'tmdpos_add_pos_screen')) {
                $bootstrap->tmdpos_add_pos_screen();
            }
        }
    }
}

// Ensure installers run when plugin is activated.
register_activation_hook(__FILE__, 'tmdpos_run_installers');

// Load POS plugin (không cần WooCommerce nữa)
include_once TMDPOS_PLUGIN_PATH . 'include/class-tmdpos-init.php';
if (class_exists('Tmdpos_Init') && empty($GLOBALS['tmdpos_init_instance'])) {
    $GLOBALS['tmdpos_init_instance'] = new Tmdpos_Init();
}

// Load Sync Integration (hook vào tgs-pos-sync)
$sync_integration_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-sync-integration.php';
if (file_exists($sync_integration_file)) {
    require_once $sync_integration_file;
}

// Load POS permission helper
$permission_helper_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-permission.php';
if (file_exists($permission_helper_file)) {
    require_once $permission_helper_file;
}

// Load Activity Logger (JSONL logging system)
$activity_logger_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-logger.php';
if (file_exists($activity_logger_file)) {
    require_once $activity_logger_file;
}

// Load Activity Hook (hook vào các AJAX endpoints)
$activity_hook_file = TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-hook.php';
if (file_exists($activity_hook_file)) {
    require_once $activity_hook_file;
}