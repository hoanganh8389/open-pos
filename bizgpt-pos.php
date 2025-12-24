<?php
/**
 * Plugin Name: BizGPT - POS - TMD PM Bán hàng
 * Description: Phần mềm hỗ trợ bán lẻ. Phù hợp cho cửa hàng bán lẻ, hoặc nhà hàng. Thay thế cho Kiot Việt hoặc Sapo, Nhanh.
 * Plugin URI: http://bizgpt.vn/
 * Version: 1.0.1
 * Author: BizGPT Team
 * Author URI: http://bizgpt.vn/
 * Text Domain: tmdpos
 * Domain Path: /languages/
 * Requires at least: 5.1
 * Requires PHP: 7.4
 * Wp tested up to: 6.4.1
 *
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;
global $wpdb;

define( 'TMDPOS_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'TMDPOS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TMDPOS_IMAGE_PATH', TMDPOS_PLUGIN_URL . 'assets/images/' );
define( 'TMD_POS_PLUGIN_VERSION', '1.0.1' );

define( 'TMDPOS_POS_TABLE', $wpdb->prefix . 'tmd_pos' );

if ( ! function_exists( 'tmdpos_run_installers' ) ) {
	/**
	 * Install POS pages on activation.
     * Không tạo thêm bảng database riêng cho POS nữa.
	 */
	function tmdpos_run_installers() {
        // Chỉ chuẩn bị các trang POS cần thiết, không đụng vào database.
        if ( class_exists( 'Tmdpos_Init' ) ) {
            $bootstrap = new Tmdpos_Init();
            if ( method_exists( $bootstrap, 'tmdpos_add_pos_screen' ) ) {
                $bootstrap->tmdpos_add_pos_screen();
            }
        }
	}
}

// Ensure installers run when plugin is activated.
register_activation_hook( __FILE__, 'tmdpos_run_installers' );

// Load POS plugin (không cần WooCommerce nữa)
include_once TMDPOS_PLUGIN_PATH. 'include/class-tmdpos-init.php';
new Tmdpos_Init;