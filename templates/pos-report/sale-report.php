<?php
/**
 * this template for pos Product Sale Report 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */
defined('ABSPATH') || exit;
$pos_order_datass = tmdpos_get_orders();

tmdpos_render_admin_header(
	isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'bizgpt_tmd_pos_salereport',
	$GLOBALS['title'],
	__( 'Theo dõi doanh số theo sản phẩm tại quầy POS.', 'tmdpos' )
);
?>
	<div id="tmd-pos-report-container">
		<table class="tmd-pos-data-filter" data-order='[[ 0, "desc" ]]'>
			<thead>
				<tr>
					<th><?php esc_html_e( 'Invoice No', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Product Image', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Product Name', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Product Qty', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Date', 'tmdpos' ); ?></th>
				</tr>
			</thead>
			<tbody>
		    <?php
				if ( !empty( $pos_order_datass ) ){
					foreach( $pos_order_datass as $pos_order_datas ):
						$order_datas = wc_get_order( $pos_order_datas->order_meta );
						$order_items = tmdpos_get_order_items( $pos_order_datas->order_meta );
						foreach( $order_items as $product ):
							?>
								<tr>
									<td><?php esc_html_e( $product['order_id'] ); ?></td>
									<td><div class="tmd-pos-report-td-img"><?php echo get_the_post_thumbnail( $product['product_id'], array(50, 50) ); ?></div></td>
									<td><?php esc_html_e( $product['name'] ); ?></td>
									<td><?php esc_html_e( $product['qty'] ); ?></td>
									<td><?php esc_html_e( date_format( $order_datas->get_date_created(), 'M d Y' ) ); ?></td>
								</tr>
							<?php
						endforeach;
					endforeach;
				}
				?>
			</tbody>
		</table>
	</div>
</div>