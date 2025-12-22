<?php
/**
 * Stock settings tab.
 *
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

global $wpdb;
$pos_table   = $wpdb->prefix . 'tmd_pos';
$stock_datas = $wpdb->get_row( "SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'" );

if ( ! empty( $stock_datas->tmd_option_value ) ) {
	$stockdatas = json_decode( $stock_datas->tmd_option_value );
}

?>
<div class="pos-setting-holder">
	<h3 class="mb-1"><?php esc_html_e( 'Cảnh báo tồn kho', 'tmdpos' ); ?></h3>
	<p class="text-muted mb-3">
		<?php esc_html_e( 'Bật cảnh báo khi sản phẩm hết hàng để nhân viên chủ động kiểm soát kho.', 'tmdpos' ); ?>
	</p>

	<table class="pos-stock-container form-table mb-0">
		<tbody>
			<tr>
				<th scope="row">
					<label><?php esc_html_e( 'Show Out Of Stock Warning', 'tmdpos' ); ?></label>
				</th>
				<td>
					<label class="me-3">
						<input type="radio" name="product_status" value="enable" <?php if ( isset( $stockdatas->product_status ) ) { checked( $stockdatas->product_status, 'enable' ); } ?> />
						<span class="ms-1"><?php esc_html_e( 'Enable', 'tmdpos' ); ?></span>
					</label>
					<label>
						<input type="radio" name="product_status" value="disable" <?php if ( isset( $stockdatas->product_status ) ) { checked( $stockdatas->product_status, 'disable' ); } ?> />
						<span class="ms-1"><?php esc_html_e( 'Disable', 'tmdpos' ); ?></span>
					</label>
				</td>
			</tr>
		</tbody>
	</table>
</div>