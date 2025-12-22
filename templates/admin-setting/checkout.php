<?php
/**
 * this template for checkout setting 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

global $wpdb;
$pos_table     = $wpdb->prefix . "tmd_pos";
$checkout_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_checkout_option'");

if(!empty($checkout_data->tmd_option_value)){
	$data = json_decode($checkout_data->tmd_option_value);
}
?>
<div class="pos-setting-holder">
<table class="pos-checkout-container form-table">
	<tbody>
		<tr>
			<th><?php esc_html_e('Tmd Pos Order Status', 'tmdpos'); ?></th>
			<td>
				<select name="pos_order_status">
					<?php 
						foreach (wc_get_order_statuses() as $key => $value){
							?>
								<option value="<?php echo esc_attr($key); ?>" <?php if(isset($data->_order_status)){selected($data->_order_status, $key);} ?>><?php echo esc_html( $value ); ?></option>
							<?php 
						};
					?>
				</select>
			</td>
		</tr>
	</tbody>
</table>
</div>