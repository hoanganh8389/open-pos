<?php
/**
 * Payment settings tab.
 *
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;
global $wpdb;

$tmd_pos_wc_gateway       = new WC_Payment_Gateways();
$tmd_pos_payment_gateways = $tmd_pos_wc_gateway->payment_gateways();
$pos_table                = $wpdb->prefix . 'tmd_pos';
$paymentdatas             = $wpdb->get_row( "SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_payment_option'" );

if ( ! empty( $paymentdatas->tmd_option_value ) ) {
	$payment_datas = json_decode( $paymentdatas->tmd_option_value );
}
?>
<div class="pos-setting-holder">
	<h3 class="mb-1"><?php esc_html_e( 'Cổng thanh toán tại quầy', 'tmdpos' ); ?></h3>
	<p class="text-muted mb-3">
		<?php esc_html_e( 'Chọn phương thức thanh toán sẽ hiển thị trên màn hình POS và đặt một cổng mặc định.', 'tmdpos' ); ?>
	</p>

	<table class="pos-payment-container form-table mb-0" id="tmd-pos-payment">
		<tbody>
			<tr>
				<td class="body-wth-textarea">
					<table class="tmd-pos-pay-gateway widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Gateway', 'tmdpos' ); ?></th>
								<th><?php esc_html_e( 'Default', 'tmdpos' ); ?></th>
								<th><?php esc_html_e( 'POS Pay ID', 'tmdpos' ); ?></th>
							</tr>
						</thead>

						<tbody>
							<?php foreach ( $tmd_pos_payment_gateways as $payment_gateway_id => $tmd_pos_gateway ) : ?>
								<tr>
									<td class="tmd_pos_gateway_title">
										<label><?php echo esc_html( $tmd_pos_gateway->get_title() ); ?></label>
									</td>
									<td class="text-center">
										<input
											type="radio"
											name="tmd_pos_gateway"
											<?php
											if ( ! empty( $payment_datas ) ) :
												foreach ( $payment_datas as $paymentdatas_item ) {
													if ( ! empty( $paymentdatas_item ) && $paymentdatas_item === 'default' . '_' . $payment_gateway_id ) {
														echo 'checked';
													}
												}
											endif;
											?>
											value="default<?php echo '_' . esc_attr( $payment_gateway_id ); ?>"
										/>
									</td>
									<td>
										<code><?php echo esc_html( $payment_gateway_id ); ?></code>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</td>
			</tr>
		</tbody>
	</table>
</div>