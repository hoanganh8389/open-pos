<?php
/**
 * Inventory barcode tab.
 *
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

global $wpdb;
$pos_table     = $wpdb->prefix . 'tmd_pos';
$barcode_data  = $wpdb->get_row( "SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_barcod_option'" );
$barcode_datas = ! empty( $barcode_data->tmd_option_value ) ? json_decode( $barcode_data->tmd_option_value ) : '';
?>

<div class="pos-setting-holder">
	<h3 class="mb-1"><?php esc_html_e( 'Kho mã vạch sản phẩm', 'tmdpos' ); ?></h3>
	<p class="text-muted mb-3">
		<?php esc_html_e( 'Xem nhanh toàn bộ sản phẩm và in mã vạch trực tiếp cho từng mặt hàng trong kho.', 'tmdpos' ); ?>
	</p>

	<div class="tmd_pos_barcode_inventory_main">
		<table id="tmd_barcode_inventory_tbl" class="widefat striped">
			<thead>
				<tr class="tmd_barcode_invet_head">
					<th class="text-left"><?php esc_html_e( 'Image', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Name', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'Category', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'ID', 'tmdpos' ); ?></th>
					<th><?php esc_html_e( 'SKU', 'tmdpos' ); ?></th>
					<th class="tmd_btn_right"><?php esc_html_e( 'Action', 'tmdpos' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$loop = new WP_Query(
					array(
						'post_type'      => 'product',
						'posts_per_page' => -1,
					)
				);

				while ( $loop->have_posts() ) :
					$loop->the_post();
					global $product;
					$products = wc_get_product( $product->get_id() );
					$terms    = get_the_terms( $product->get_id(), 'product_cat' );
					?>
					<tr class="tmd_barcode_invet_body">
						<td class="product_name_brcd">
							<img class="tmd_product_img" src="<?php echo esc_url( get_the_post_thumbnail_url() ); ?>" alt="" />
						</td>
						<td class="product_name_brcd">
							<a href="<?php the_permalink(); ?>" target="_blank"><?php the_title(); ?></a>
						</td>
						<td class="product_name_brcd">
							<?php
							if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
								$names = wp_list_pluck( $terms, 'name' );
								echo esc_html( implode( ', ', $names ) );
							}
							?>
						</td>
						<td class="product_name_option">
							<input type="number" name="pd_variation_id" value="<?php echo esc_attr( $product->get_id() ); ?>" placeholder="<?php esc_attr_e( 'Product Id', 'tmdpos' ); ?>" class="input_td" disabled="disabled" readonly />
						</td>

						<td class="product_name_option">
							<input type="text" name="product_sku" value="<?php echo esc_attr( $products->get_sku() ); ?>" placeholder="<?php esc_attr_e( 'Product sku', 'tmdpos' ); ?>" class="input_td" disabled="disabled" readonly />
						</td>

						<td class="product_name_brcd tmd_btn_right">
							<a target="_blank" href="<?php echo esc_url( tmdpos_admin_url( 'tmdbarcode' ) . '&id=' . $product->get_id() ); ?>" class="button-primary">
								<?php esc_html_e( 'Generate Barcode', 'tmdpos' ); ?>
							</a>
						</td>
					</tr>
					<?php
				endwhile;
				wp_reset_query();
				?>
			</tbody>
		</table>
	</div>
</div>