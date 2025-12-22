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
global $wpdb;
$pos_order_datass = tmdpos_get_orders();
$icon_url = TMDPOS_IMAGE_PATH. 'searchicon.png'; 
$args     = array( 'post_type' => 'product', 'posts_per_page' => -1 );
$loop     = new WP_Query( $args );
?>
<div id="tmdwppos">
	<span id="tmdpos_data_loaders" class="tmd_data_loader" style="display: none;"></span>
	<input type="hidden" name="selected_customer" value="" class="tmd-pos-selected-customer">
	<?php
		if( !is_user_logged_in() ){
			include_once TMDPOS_PLUGIN_PATH. 'templates/front/pos-login.php'; //pos login 
		}
				
		#if( is_array( $current_user->roles ) && isset($current_user->roles[0]) && (current_user_can( 'manage_options' ) || $current_user->roles[0] == 'administrator' || $current_user->roles[0] == 'tmd_pos_user' )  ){
			// inclued header 
			include ( TMDPOS_PLUGIN_PATH ) . 'templates/front/header.php';
			?>
			<div class="tmdpos-global-holder">
				<div id="tmd-pos-progress-bar-main"><div id="tmd-pos-progress-bar"></div></div>
				<!-- product List -->
				<div class="tmd_pos_product_list_main">
					<div class="tmdpos-order-right">
						<div class="tmdpos-title-left"><?php esc_html_e( 'Add Stock', 'tmdpos' ); ?></div> 

						<div class="tmdpos-product-main-container">
							<table id="tmd_product_list" class="display nowrap">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Id', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Product Img', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Name', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'SKU', 'tmdpos' ); ?></th>
										<th><?php esc_html_e( 'Stock', 'tmdpos' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php 
										while ( $loop->have_posts() ) : $loop->the_post();
								        	global $product;
									        $products     = wc_get_product( $product->get_id() );
											$product_qty  = $products->get_stock_quantity();
									        $stock_status = $product->get_stock_status();  
									        $terms        = get_the_terms( $product->get_id(), 'product_cat' );
											?>
												<tr>
													<td><?php echo esc_html($product->get_id()); ?></td>
													<td><a><img class="tmd_product_img" src="<?php echo esc_url( get_the_post_thumbnail_url() ); ?>"></a></td>
													<td><a><?php the_title(); ?></a></td>
													<td><a><?php echo esc_html( $product->get_sku() ); ?></a></td>
													<td>
														<?php echo esc_html( $product_qty ); ?>&nbsp;<br>
														<span class="<?php if( $stock_status == 'instock' ){ echo 'tmd_instock'; } if( $stock_status == 'onbackorder' ){ echo 'tmd_onbackorder'; } if( $stock_status == 'outofstock' ){ echo 'tmd_outofstock'; } ?>"><?php echo esc_attr( $stock_status ); ?></span>
													</td>
												</tr>
											<?php 
										endwhile;   
										wp_reset_query(); 
									?>
								</tbody>
							</table>
							<div id="tmdpos-product-right">
								<div class="tmd_update_stock">		
									<div class="inline_items">
										<input type="text" name="scan_product" class="tmd_scan_product" vaue="" placeholder="Enter product SKU to stock in" />
										<span class="tmd_pos_barcode_icon" aria-hidden="true"><img class="tmd_barcode_icon" src="<?php echo esc_url( $icon_url ); ?>"></span>
									</div>
								</div>
								<div class="stock_in_success_msg"></div>
								<div class="tmd_stock_in_popup2"></div>
								<!-- j -->
							</div>
						</div>
					</div>
				</div>
				<!-- product List end -->
			<?php
		#}
		#else{
		#	include_once TMDPOS_PLUGIN_PATH. 'templates/front/access-404.php'; //404 access denined
		#}
	?>
 </div>
</div>
<!-- stock in poup div -->
<div class="tmd_stock_in_popup"></div>
<!-- stock in poup div end -->