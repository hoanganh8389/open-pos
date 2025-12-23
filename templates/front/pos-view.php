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

global $wpdb;

// Lấy settings từ POS table (nếu cần)
$pos_table = $wpdb->prefix . "tmd_pos";
$general_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
$generalpotiondatas = !empty($general_data->tmd_option_value) ? json_decode($general_data->tmd_option_value) : '';

// Load Tailwind layout (không cần query WooCommerce products nữa)
include_once TMDPOS_PLUGIN_PATH . 'templates/front/pos-layout-tailwind.php';
exit;