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
$args = [
    'blog_id' => 1,
    'role'    => 'customer',
    'orderby' => 'id',
    'order'   => 'DESC',
    'fields'  => 'all',
];
#$customers = get_users($args);
$customers = tmd_pos_get_customer_on_front(false);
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
				<div id="tmd-pos-progress-bar-main"><div id="tmd-pos-progress-bar"> </div></div>
				<!-- customer List -->
					<div class="tmd_pos_order_list_main">
						<div class="tmdpos-title-left"><?php esc_html_e( 'Danh sách khách hàng', 'tmdpos' ); ?></div>
						<div class="tmdpos-customer-main-container">
						  <div class="tmdpos-customer-left-container">
						 	<table id="tmd_pos_customer_list">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Tên', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'SDT', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Địa chỉ', 'tmdpos' ); ?></th> 
										<th><?php esc_html_e( 'Công cụ', 'tmdpos' ); ?></th>
									 </tr>
								</thead>
								<tbody>
									<?php 
										$row = 1;
										foreach ($customers as $key => $customer){
											#$address = get_user_meta( $customer->customer_id, 'billing_address_1', true );
											#$image   = get_avatar_url($customer->customer_id, array('size' => 50));
											if($customer->customer_phone ):
											?>
												<tr>
												
													<td><?php echo esc_html( $customer->customer_name ); ?></td>
													<td><?php echo esc_html( $customer->customer_phone ); ?></td>
													<td><?php echo esc_html( $customer->customer_address_1 ); ?></td>
													<td><button id="tmdpos-edit-customer" data-id="<?php echo esc_html($customer->customer_id); ?>" class="button">Edit</button></td>
												</tr>
											<?php 
											endif; 
										} 
									?>	
								</tbody>
							  </table>
							</div>
							<div id="tmdpos-customer-right">
								<h2><?php esc_html_e( 'Thêm mới', 'tmdpos' ); ?></h2>
								<!-- j -->
							</div>
						</div>
					</div>
		
				<!-- customer List end -->
			<?php		
		#}
		#else{
		#	include_once TMDPOS_PLUGIN_PATH. 'templates/front/access-404.php'; //404 access denined
		#}
	?>
   </div>
 </div>