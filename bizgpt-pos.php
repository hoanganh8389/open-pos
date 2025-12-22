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
define( 'TMDPOS_POS_ORDER', $wpdb->prefix . 'tmd_pos_order' );
define( 'TMDPOS_POS_ORDER_PRODUCTS', $wpdb->prefix . 'tmd_pos_order_products' );
define( 'TMDPOS_POS_OPTION', $wpdb->prefix . 'tmd_pos_option' );
define( 'TMDPOS_POS_CUSTOMER', $wpdb->prefix . 'tmd_pos_customers' );

if ( ! function_exists( 'tmdpos_run_installers' ) ) {
	/**
	 * Install DB tables and seed required POS pages on activation.
	 */
	function tmdpos_run_installers() {
		require_once TMDPOS_PLUGIN_PATH . 'pos-install.php';

		// Prepare default POS pages so the screen has a target.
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

if ( in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ){
	include_once TMDPOS_PLUGIN_PATH. 'include/class-tmdpos-init.php';
	new Tmdpos_Init;	
} 
else{
	add_action( 'admin_notices', 'tmd_if_woo_is_not_install_check_error_msg' );
	function tmd_if_woo_is_not_install_check_error_msg() {
    	?>
		    <div class="notice notice-error">
		        <p><strong><?php echo wp_kses_post( 'Bạn cần phải kích hoạt <a href="http://wordpress.org/plugins/woocommerce/">WooCommerce</a> để sử dụng POS.'); ?></strong></p>
		    </div>
    	<?php
	}
}