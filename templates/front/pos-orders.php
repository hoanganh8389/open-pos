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
$pos_order_datass = tmdpos_get_orders();
?>
<div id="tmdwppos">
    <span id="tmdpos_data_loaders" class="tmd_data_loader" style="display: none;"></span>
    <input type="hidden" name="selected_customer" value="" class="tmd-pos-selected-customer">
    <?php
		if( !is_user_logged_in() ){
			include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-login.php'; //pos login 
		}
		#if( is_array( $current_user->roles ) && isset($current_user->roles[0]) && (current_user_can( 'manage_options' ) || $current_user->roles[0] == 'administrator' || $current_user->roles[0] == 'tmd_pos_user' )  ){	global $product, $wpdb;
			/*product detail */
			$tmdposloop   = new WP_Query( array('post_type' => 'product', 'posts_per_page' => 10) );
			$pos_table 	  = $wpdb->prefix . "tmd_pos";
			$stock_datas  = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'");
			$stockdatas   = ! empty( $stock_datas->tmd_option_value ) ? json_decode($stock_datas->tmd_option_value) : '';
			$general_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
			$generalpotiondatas = !empty( $general_data->tmd_option_value ) ?  json_decode($general_data->tmd_option_value) : '';
			$pos_layout  		= ! empty( $generalpotiondatas->_pos_layout ) ? $generalpotiondatas->_pos_layout : '';
			// inclued header 
			include ( TMDPOS_PLUGIN_PATH ) . 'templates/front/header.php';
			?>
    <!-- Order List -->
    <div class="tmdpos-global-holder">
        <div id="tmd-pos-progress-bar-main">
            <div id="tmd-pos-progress-bar"></div>
        </div>
        <div class="tmd_pos_order_list_main">
            <div class="tmdpos-order-right">
                <div class="tmdpos-title-left"><?php esc_html_e( 'Order List', 'tmdpos' ); ?> 
					<span>
					<?php
						if ( isset( $_POST['delete_order'] ) && isset( $_POST['order_id'] ) ) {
							$order_id_to_delete = intval( $_POST['order_id'] );
						
							if ( current_user_can( 'delete_posts' ) || current_user_can( 'administrator' ) ) {
								$order = wc_get_order( $order_id_to_delete );
								
								if ( $order ) {
									$order->delete( true );
						
									global $wpdb;
									$pos_table_order = $wpdb->prefix . 'tmd_pos_order';
						
									$wpdb->delete( 
										$pos_table_order, 
										array( 'order_meta' => $order_id_to_delete ), 
										array( '%d' )
									);
						
									echo '<div class="notice notice-success"><p>' . esc_html__( 'Đơn hàng đã được xóa thành công.', 'tmdpos' ) . '</p></div>';
								} else {
									echo '<div class="notice notice-error"><p>' . esc_html__( 'Không tìm thấy đơn hàng để xóa.', 'tmdpos' ) . '</p></div>';
								}
							} else {
								echo '<div class="notice notice-error"><p>' . esc_html__( 'Bạn không có quyền xóa đơn hàng.', 'tmdpos' ) . '</p></div>';
							}
						}
					?>
					</span>
				</div>
                <div class="tmdpos-order-main-container">
                    
                    <table id="tmd_pos_order_list" data-order='[[ 0, "desc" ]]'
                        class="tmd_pos_order_list display nowrap">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Order ID', 'tmdpos' ); ?></th>
                                <th><?php esc_html_e( 'Customer', 'tmdpos' ); ?></th>
                                <th><?php esc_html_e( 'Date Added', 'tmdpos' ); ?></th>
                                <th><?php esc_html_e( 'Total', 'tmdpos' ); ?></th>
                                <th><?php esc_html_e( 'Status', 'tmdpos' ); ?></th>
                                <th><?php esc_html_e( 'Action', 'tmdpos' ); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
										foreach ( $pos_order_datass as $pos_order_datas ){
											$pos_order_id  = $pos_order_datas->order_meta;
											$order_details = json_decode( $pos_order_datas->order_value );
										  	$cashier_id    = !empty( $order_details->cashier_id ) ? $order_details->cashier_id : 1;

										  	if( $cashier_id == get_current_user_id() || $current_user->roles[0] == 'administrator' ){
												$order 		  = wc_get_order( $pos_order_id );
												$order_data   = $order->get_data();
												$customer 	  = new WP_User( $order_data['customer_id'] );

												?>
                            <tr id="tmdpos-order-row" data-id="<?php echo esc_attr( $pos_order_id ); ?>">
                                <td><?php echo esc_html( $pos_order_id ); ?></td>
                                <td>
                                    <?php 
																if( ($customer->user_nicename == 'admin') ){  
																	esc_html_e( 'Guest', 'tmdpos' );  
																}
																else{ 
																	echo esc_html( $customer->user_nicename ); 
																}
															?>
                                </td>
                                <td>
                                    <?php echo esc_html( $order_data['date_created']->date('Y-m-d H:i:s') ); ?></td>

                                <td><?php echo wc_price( $order->get_total() ); ?></td>

                                <?php 
															$color ='#3703b6';
															if ($order_data['status'] == 'completed') {
																$color = 'green';
															}
															if ($order_data['status'] == 'processing') {
																$color = '#0571f7';
															}
															if ($order_data['status'] == 'on-hold' || $order_data['status'] == 'checkout-draft') {
																$color = '#f7ce05';
															}
															if ($order_data['status'] == 'cancelled' || $order_data['status'] == 'failed' || $order_data['status']== 'refunded' ) {
																$color = 'red';
															}
														?>
                                <td class="text-right">
                                    <div class="order_status_indi" style="background: <?php echo esc_attr($color); ?>;">
                                    </div>
                                    <?php echo esc_html( $order_data['status'] ); ?>
                                </td>
                                <td>
                                    <form method="post" action="">
                                        <input type="hidden" name="order_id"
                                            value="<?php echo esc_attr($pos_order_id); ?>" />
                                        <button type="submit" name="delete_order" class="button delete-order-btn"
                                            onclick="return confirm('Bạn có chắc chắn muốn xóa đơn hàng này không?');">Xóa</button>
                                    </form>
                                </td>
                            </tr>
                            <?php
											}
										}
									?>
                        </tbody>
                    </table>
                    <div id="tmdpos-order-right">
                        <!-- j -->
                    </div>
                </div>
            </div>
        </div>
        <!-- Order List end -->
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
        <?php
		#}
		#else{
		#	include_once TMDPOS_PLUGIN_PATH. 'templates/front/access-404.php'; //404 access denined
		#}
	?>
    </div>
</div>

<!-- order_update form -->
<div class="tmd_pos_order_update_container"></div>
<!-- order_update form end -->