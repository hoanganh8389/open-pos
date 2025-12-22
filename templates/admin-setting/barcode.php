<?php
/**
 * this template for barcode print 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$layout_src 	= TMDPOS_IMAGE_PATH.'barcode.png';
$layout_one_src = TMDPOS_IMAGE_PATH.'barcode-2.png';
$layout_two_src = TMDPOS_IMAGE_PATH.'barcode-1.png';
$productid 		= !empty( $_GET['id'] ) ? absint( $_GET['id'] ) : ''; 

if (!empty($productid)) {
	$products 	=  wc_get_product( $productid );
	$pd_name 	=  $products->get_name();
	$pd_sku 	=  $products->get_sku();
}

?>
<?php if ( !empty( $productid ) && !empty( $pd_sku ) ): ?>
	<input type="hidden" name="product_sku" value="<?php echo esc_attr( $pd_sku ); ?>">
	<div class="pos-setting-holder">	
	<div id="pos-barcode-setting-main-cont">
		<div class="pos-barcode-setting">
			<table class="pos-barcode-container form-table pos-gereral-container">
				<tbody>
					<tr>
						<th><?php esc_html_e( 'Format', 'tmdpos' ); ?></th>
					<td>
							<div class="pos-div-flex">
								<div class="pos_layout_box">
									<div class="layout_img"><label for="layout"><img class="pod_layout_active" src="<?php echo esc_url( $layout_src ); ?>" alt="" /></label></div>
									<div class="layout_select"><input id="layout" class="input-input-hidden pos-barcode-inputs" type="radio" name="barcode_layout" value="CODE128" /></div>
								</div>

								<div class="pos_layout_box">
									<div class="layout_img"><label for="layout_one"><img src="<?php echo esc_url( $layout_one_src ); ?>" alt="" /></label></div>
									<div class="layout_select"><input id="layout_one" class="input-input-hidden pos-barcode-inputs" type="radio" name="barcode_layout" value="CODE39" /></div>
								</div>

								<div class="pos_layout_box">
									<div class="layout_img"><label for="layout_two"><img src="<?php echo esc_url( $layout_two_src ); ?>" alt="" /></label></div>
									<div class="layout_select"><input class="input-input-hidden pos-barcode-inputs" id="layout_two" type="radio" name="barcode_layout" value="CODE128B" /></div>
								</div>
							</div>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Number Of Labels','tmdpos'); ?></th>
						<td>
							<input class="small-text pos-barcode-inputs" min="1" max="1000" type="number" value="10" name="label_number" />
							
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Text Margin','tmdpos'); ?></th>
						<td>
							<input min="1"  type="number" value="2" name="text_margin" class="small-text pos-barcode-inputs" />
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Font Size','tmdpos'); ?></th>
						<td>
							<input min="1" type="number" value="20" name="font_size" class="small-text pos-barcode-inputs" />
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Barcode Size (H X W)','tmdpos'); ?></th>
						<td>
							<input class="small-text pos-barcode-inputs" min="1" type="number" value="60" name="label_height" placeholder="Height" />
							<input class="small-text pos-barcode-inputs" min="1" type="number" value="2" name="label_width" placeholder="Width" />
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Barcode Text','tmdpos'); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" class="pos-barcode-inputs" name="barcode_text" value="<?php echo esc_attr( $pd_sku ); ?>" checked="checked"><?php esc_html_e('Product SKU','tmdpos'); ?></span></label><br>

								<label><input type="radio" class="pos-barcode-inputs" name="barcode_text" value="<?php echo esc_attr( $pd_name ); ?>"><span class="date-time-text"><?php esc_html_e('Product Name','tmdpos'); ?></span></label><br>

								<label><input type="radio" class="pos-barcode-inputs barcode-custom-text" name="barcode_text" value=" "><?php esc_html_e('Custome Text: ','tmdpos'); ?>

								<input type="text" name="barcode_custome_text" value="" class="small-text pos-barcode-inputs">	
							</fieldset>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Text Position','tmdpos'); ?></th>
						<td>
							<fieldset>
								<label><input class="pos-barcode-inputs" type="radio" name="text-position" value="top"><?php esc_html_e('Top','tmdpos'); ?></span></label><br>
								<label><input class="pos-barcode-inputs" type="radio" checked="checked" name="text-position" value="bottom" ><?php esc_html_e('Bottom','tmdpos'); ?></label><br>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Font Options','tmdpos'); ?></th>
						<td>
							<select class="pos-barcode-inputs" name="font_option">
								<option value="" selected><?php esc_html_e('Select Options','tmdpos'); ?></option>
								<option value="bold"><?php esc_html_e('Bold','tmdpos'); ?></option>
								<option value="italic"><?php esc_html_e('Italic','tmdpos'); ?></option>
								<option value="bold italic"><?php esc_html_e('Both','tmdpos'); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e('Text Align','tmdpos'); ?></th>
						<td>
							<select class="pos-barcode-inputs" name="text_align">
								<option disabled><?php esc_html_e('Select Options','tmdpos'); ?></option>
								<option value="center" selected><?php esc_html_e('Center','tmdpos'); ?></option>
								<option value="left"><?php esc_html_e('Left','tmdpos'); ?></option>
								<option value="right"><?php esc_html_e('Right','tmdpos'); ?></option>
							</select>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div class="pos-barcode-preview">
			<div class="pos-barcode-div">
				<!-- data from js -->
			</div>
		</div>
	</div>
	</div>
	<br/>
	<button id="tmd-print-pos-barcode" class="button-primary"><?php esc_html_e('Print Barcode', 'tmdpos'); ?></button>
<?php else: ?>
	<div class="notice notice-error">
        <p><strong><?php esc_html_e( 'Warning! Product "ID" or Product "SKU" is Empty.', 'tmdpos' ); ?></strong></p>
    </div>
<?php endif;