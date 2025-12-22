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
global $wpdb, $woocommerce; 
$pos_order_datass   = tmdpos_get_orders();
$table_order        = $wpdb->prefix . 'tmd_pos_order';
$order_datas        = $wpdb->get_results(" SELECT * FROM $table_order ");
$ccurrency 			= get_woocommerce_currency_symbol();
$grand_tax_total 	= '0';
$grand_order_total 	= '0';
$current_user = wp_get_current_user(); 
?>
<div id="tmdwppos">
	<span id="tmdpos_data_loaders" class="tmd_data_loader" style="display: none;"></span>
	<input type="hidden" name="selected_customer" value="" class="tmd-pos-selected-customer">
	<?php
		if( !is_user_logged_in() ){
			include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-login.php'; //pos login 
		}
		#if( is_array( $current_user->roles ) && isset($current_user->roles[0]) && (current_user_can( 'manage_options' ) || $current_user->roles[0] == 'administrator' || $current_user->roles[0] == 'tmd_pos_user' )  ){	// inclued header 
			include ( TMDPOS_PLUGIN_PATH ) . 'templates/front/header.php';
			?>
			<div class="tmdpos-global-holder">
				<div id="tmd-pos-progress-bar-main"><div id="tmd-pos-progress-bar"></div></div>
				<!-- sale report  -->
				<div class="tmd_pos_report_list_main">
					<div class="tmdpos-order-right">
						<div class="tmdpos-title-left"> <?php esc_html_e('Sales Report','tmdpos'); ?> </div>
						
						<div class="tmdpos-order-main-container">
							
							<table id="tmd_pos_repost_list" data-order='[[ 0, "desc" ]]' class="tmd_pos_repost_list display nowrap">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Order ID', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Payment Mode', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'VAT', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Date', 'tmdpos' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php 
										foreach( $order_datas as $order_data ){ 
										  	$order_details = json_decode( $order_data->order_value );
										  	$cashier_id    = !empty( $order_details->cashier_id ) ? $order_details->cashier_id : 1;
										  	if( $cashier_id == get_current_user_id() || $current_user->roles[0] == 'administrator' ){
										  		$tax_total   = !empty($order_details->tax_total) ? $order_details->tax_total : 0;
										  		$order_total = !empty($order_details->order_total) ? $order_details->order_total : 0;
										 		
										 		$grand_tax_total   += $tax_total;
										 		$grand_order_total += $order_total;
												?>
													<tr id="tmdpos-order-row" data-id="<?php echo esc_attr( $order_data->order_meta ); ?>">
														<td><?php echo esc_html( $order_data->order_meta ); ?></td>
														<td><?php echo esc_html( $order_details->payment_method ); ?></td>
														<td><?php echo wc_price( $order_details->tax_total ); ?></td>
														<td><?php echo wc_price( $order_details->order_total ); ?></td>
														<td><?php echo esc_html( date('Y-m-d', strtotime( $order_data->order_date ) ) ); ?></td>
													</tr>
												<?php 
											}
										} 
									?>
								</tbody>
								<tfoot>
									<tr>
										<th></th>
										<th></th>
										<th><?php esc_html_e( 'Grand Total', 'tmdpos' );  ?></th>
										<th><?php echo wc_price( $grand_tax_total ); ?></th>
										<th><?php echo wc_price( $grand_order_total ); ?></th>
									</tr>
								</tfoot>
							</table>
							<div id="tmdpos-order-right">
								<!-- j -->
							</div>
						</div>
					</div>
				</div>
				<!-- sale report List end -->
				<!-- print data div -->
				<div class="tmd_pos_order_print_div"></div>

				<!-- order not complete print msg div -->
				<div class="error_to_print_order_receipt">
					<div class="tmd_print_errro_main_div">
						<div class="close_tmd_print_error_dilog">&#10006;</div>
						<div class="tmd_print_error_message"></div>
					</div>
				</div>
				<!-- order not complete print msg div end -->
				<!-- print data div end-->
			<?php			
		#}
		#else{
		#	include_once TMDPOS_PLUGIN_PATH. 'templates/front/access-404.php'; //404 access denined
		#}
	?>
</div>
</div>
<!-- stock print sale report data -->
<div class="tmd_pos_sale_report_main_div"></div>
<!-- stock print sale report data end -->