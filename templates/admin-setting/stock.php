<?php
/**
 * this template for pos stock seeting tab. 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

global $wpdb;
$pos_table   = $wpdb->prefix . "tmd_pos";
$stock_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'");

if(!empty($stock_datas->tmd_option_value)){
	$stockdatas = json_decode($stock_datas->tmd_option_value);
}

?>
<div class="pos-setting-holder">
<table class="pos-stock-container form-table">
	<tbody>
		<tr>
			<th><label><?php esc_html_e( 'Show Out Of Stock Warning', 'tmdpos' ); ?></label></th>
			<td>
				<input type="radio" name="product_status" value="enable" <?php if(isset($stockdatas->product_status)){checked( $stockdatas->product_status, 'enable' );} ?> /><?php esc_html_e( 'Enable', 'tmdpos' ); ?> &nbsp; 
				<input type="radio" name="product_status" value="disable" <?php if(isset($stockdatas->product_status)){checked( $stockdatas->product_status, 'disable' );} ?> /><?php esc_html_e( 'Disable', 'tmdpos' ); ?>
			</td>
		</tr>
	</tbody>
</table>
</div>