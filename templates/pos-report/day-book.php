<?php
/**
 * this template for pos-report Day Book 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$pos_order_datass = tmdpos_get_orders();

tmdpos_render_admin_header(
	isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : 'bizgpt_tmd_pos_daybook',
	$GLOBALS['title'],
	__( 'Sổ thu chi tổng hợp cho các giao dịch POS.', 'tmdpos' )
);
?>
	<div id="tmd-pos-report-container">
		<table class="tmd-pos-data-filter" data-order='[[ 0, "desc" ]]'>
			<thead>
				<tr>
					<th><?php esc_html_e( 'Order ID', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Details', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Credit', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Debit', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Date', 'tmdpos' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
					$g_total = 0;
					if ( ! empty( $pos_order_datass ) ){
						foreach( $pos_order_datass as $pos_order_datas ):
							$order_datas = wc_get_order( $pos_order_datas->order_meta );
							$order_items = tmdpos_get_order_items( $pos_order_datas->order_meta );
							?>
								<tr>
									<td><?php echo esc_html( $pos_order_datas->order_meta ); ?></td>
									<td><?php echo esc_html( tmdpos_get_order_payment_title( $order_datas->get_payment_method() ) ); ?></td>
									<td><?php echo html_entity_decode( wc_price( $order_datas->get_total() ) ); ?></td>
									<td><?php echo esc_html( '' ); ?></td>
									<td><?php echo esc_html( date_format( $order_datas->get_date_created(), 'M d Y' ) ); ?></td>
								</tr>
							<?php
							$g_total += $order_datas->get_total();
						endforeach;
					}
				?>
			</tbody>
			<tfoot>
				<tr>
					<th></th>
					<th><?php esc_html_e( 'Grand Total', 'tmdpos' ); ?></th>
					<th><?php echo html_entity_decode( wc_price( $g_total ) ); ?></th>
					<th></th>
					<th></th>
				</tr>
			</tfoot>
		</table>
	</div>
</div>