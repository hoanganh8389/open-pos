<?php
/**
 * this template for pos pos-report Forcast Stock Report 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$pos_order_datass = tmdpos_get_orders();

tmdpos_render_admin_header(
	isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'bizgpt_tmd_pos_forcastreport',
	$GLOBALS['title'],
	__( 'Dự báo tồn kho dựa trên lịch sử bán hàng POS.', 'tmdpos' )
);
?>
	<div id="tmd-pos-report-container">
		<table class="tmd-pos-data-filter">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Image', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Product Name', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Current Stock', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Sale Stock', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Stock Status', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Date', 'tmdpos' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
					if ( ! empty( $pos_order_datass ) ){
						foreach( $pos_order_datass as $pos_order_datas ){
							$order_datas = wc_get_order( $pos_order_datas->order_meta );
							$order_items = tmdpos_get_order_items( $pos_order_datas->order_meta );
							
							foreach( $order_items as $product ){
								$products = wc_get_product($product['product_id']);
								?>
									<tr>
										<td><div class="tmd-pos-report-td-img"><?php echo get_the_post_thumbnail( $product['product_id'], array(50, 50) ); ?></div></td>
										<td><?php echo esc_html( $product['name'] ); ?></td>
										<td><mark><?php echo get_post_meta( $product['product_id'], '_stock', true ) != '' ? get_post_meta( $product['product_id'], '_stock', true ) : esc_html('Auto'); ?></mark></td>
										<td><?php echo esc_html( $product['qty'] ); ?></td>
										<td><mark class="<?php esc_attr_e( str_replace(' ', '', get_post_meta( $product['product_id'], '_stock_status', true ) ) ); ?>"><?php esc_html_e( get_post_meta( $product['product_id'], '_stock_status', true ) ); ?></mark></td>
										<td><?php echo esc_html( date_format( $order_datas->get_date_created(), 'M d Y' ) ); ?></td>
									</tr>
								<?php
							}
						}
					}
				?>
			</tbody>
		</table>
	</div>
</div>