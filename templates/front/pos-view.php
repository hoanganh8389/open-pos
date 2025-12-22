<?php
/**
 * this template for pos front view
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

wp_head();
echo html_entity_decode('<style> html { margin-top: 0 !important; } </style>');
 
?>
<div id="tmdwppos">
	<!-- loader -->
	<span id="tmdpos_data_loaders" class="tmd_data_loader" style="display: none;"></span>
	<input type="hidden" name="selected_customer" value="" class="tmd-pos-selected-customer" />

	<?php	
		if( !is_user_logged_in()  ){
			include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-login.php';
		}
				
		#if( is_array( $current_user->roles ) && isset($current_user->roles[0]) && (current_user_can( 'manage_options' ) || $current_user->roles[0] == 'administrator' || $current_user->roles[0] == 'tmd_pos_user' )  ){
			global $product, $wpdb;
			
			/*product detail */
			$tmdposloop   = new WP_Query( array('post_type' => 'product', 'posts_per_page' => 18) );
			$pos_table 	  = $wpdb->prefix . "tmd_pos";
			$stock_datas  = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'");
			$stockdatas   = ! empty( $stock_datas->tmd_option_value ) ? json_decode($stock_datas->tmd_option_value) : '';
			$general_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
			$generalpotiondatas = !empty( $general_data->tmd_option_value ) ?  json_decode($general_data->tmd_option_value) : '';
			$pos_layout  		= ! empty( $generalpotiondatas->_pos_layout ) ? $generalpotiondatas->_pos_layout : '';

			// inclued header 
			include ( TMDPOS_PLUGIN_PATH ) . 'templates/front/header.php';
			if ( $pos_layout == 'layout_three' ){
				// include layout 3
				include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-layout-three.php';
			}
			else if ( $pos_layout == 'layout_two' ){
				// include layout 2
				include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-layout-two.php';
			}
			else{
				// include layout 1
				include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-layout-one.php' ;
			}
			?>
				<!-- tmd pos coupon modal  -->
				<div class="tmd_pos_coupon_model"></div>
				<!-- tmd pos coupon modal end  -->
				<!-- tmd pos non-catelog modal  -->
				<div class="tmd_pos_non_catelog_modal"></div>
				<!-- tmd pos non-catelog modal end  -->
				<!-- tmd pos hold order modal -->
				<div class="tmd_pos_hold_order_modal"></div>
				<!-- tmd pos hold order modal end -->
				<!-- print order div-->
				<div class="tmd_order_invoice_print"></div>
				<!-- print order div end-->
				<!-- order not complete print msg div -->
				<div class="error_to_print_order_receipt">
					<div class="tmd_print_errro_main_div">
						<div class="close_tmd_print_error_dilog">&#10006;</div>
						<div class="tmd_print_error_message"></div>
					</div>
				</div>
				<!-- order not complete print msg div end -->
			<?php
			include_once TMDPOS_PLUGIN_PATH . 'templates/front/pos-checkout.php'; //order checkout
			include_once TMDPOS_PLUGIN_PATH . 'templates/front/pos-hold-orderlist.php'; //hold orders list
		#}
		#else{
		#	include_once TMDPOS_PLUGIN_PATH. 'templates/front/access-404.php'; //404 access denined
		#}
	?>
</div>	