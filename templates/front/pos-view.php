<?php
/**
 * POS Front View - Always uses Tailwind Modern layout
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author BizGPT Team
 */

// Exit if accessed directly
defined('ABSPATH') || exit;

// Check login
if (!is_user_logged_in()) {
	wp_head();
	echo '<div id="tmdwppos">';
	include_once TMDPOS_PLUGIN_PATH . 'templates/front/pos-login.php';
	echo '</div>';
	wp_footer();
	exit;
}

global $product, $wpdb;

// Product query
$tmdposloop = new WP_Query(array('post_type' => 'product', 'posts_per_page' => -1));
$pos_table = $wpdb->prefix . "tmd_pos";
$stock_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'");
$stockdatas = !empty($stock_datas->tmd_option_value) ? json_decode($stock_datas->tmd_option_value) : '';
$general_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
$generalpotiondatas = !empty($general_data->tmd_option_value) ? json_decode($general_data->tmd_option_value) : '';

// Always use Tailwind layout (standalone template with its own HTML structure)
include_once TMDPOS_PLUGIN_PATH . 'templates/front/pos-layout-tailwind.php';
exit;