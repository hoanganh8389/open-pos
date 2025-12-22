<?php
/**
 * General settings tab.
 *
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

global $wpdb;

$pos_table        = $wpdb->prefix . 'tmd_pos';
$general_data     = $wpdb->get_row( "SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'" );
$tmd_pos_wp_users = $wpdb->get_results( "SELECT ID, display_name FROM $wpdb->users ORDER BY ID" );
$cat_list         = get_categories(
	array(
		'taxonomy' => 'product_cat',
		'title'    => '',
		'orderby'  => 'name',
	)
);
$layout_one_src   = TMDPOS_IMAGE_PATH . 'layout-1.png';
$layout_two_src   = TMDPOS_IMAGE_PATH . 'layout-2.png';
$layout_three_src = TMDPOS_IMAGE_PATH . 'layout-3.png';

if ( ! empty( $general_data->tmd_option_value ) ) {
	$generalpotiondatas = json_decode( $general_data->tmd_option_value );
}

$pos_layout        = ! empty( $generalpotiondatas->_pos_layout ) ? $generalpotiondatas->_pos_layout : '';
$catdata           = ! empty( $generalpotiondatas->_pos_categories ) ? $generalpotiondatas->_pos_categories : '';
$cat_image_status  = ! empty( $generalpotiondatas->cat_image_status ) ? $generalpotiondatas->cat_image_status : '';
?>

<div class="pos-setting-holder">
	<div class=" gap-3 align-items-start">
		<div class="flex-grow-1">
			<h3 class="mb-1"><?php esc_html_e( 'Danh mục sản phẩm', 'tmdpos' ); ?></h3>
			<p class="text-muted mb-2">
				<?php esc_html_e( 'Chọn các danh mục sẽ hiển thị bên trái màn hình POS để nhân viên bán hàng thao tác nhanh.', 'tmdpos' ); ?>
			</p>

			<table class="pos-gereral-container form-table mb-0">
				<tbody>
					<tr>
						<th scope="row">
							<label for="tmd-pos-category-list"><?php esc_html_e( 'Select Category', 'tmdpos' ); ?></label>
						</th>
						<td>
							<select id="tmd-pos-category-list" name="category_list[]" multiple class="pos_category_select">
								<?php
								if ( is_array( $cat_list ) ) {
									foreach ( $cat_list as $cat ) {
										?>
										<option value="<?php echo esc_attr( $cat->term_id ); ?>" <?php if ( is_array( $catdata ) ) { foreach ( $catdata as $cats ) { selected( $cats, $cat->term_id ); } } ?>><?php echo esc_html( $cat->name ); ?></option>
										<?php
									}
								}
								?>
							</select>
							<p class="description">
								<?php esc_html_e( 'Giữ Ctrl / Cmd để chọn nhiều danh mục.', 'tmdpos' ); ?>
							</p>

							<label class="d-inline-flex align-items-center mt-2">
								<input type="checkbox" name="cat_image_status" <?php checked( $cat_image_status, 'true' ); ?> value="true" />
								<span class="ms-1"><?php esc_html_e( 'Hiển thị ảnh danh mục trên màn hình POS.', 'tmdpos' ); ?></span>
							</label>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div class="tmd-pos-layout-card ms-lg-12">
			<h3 class="mb-1"><?php esc_html_e( 'Bố cục màn hình POS', 'tmdpos' ); ?></h3>
			<p class="text-muted mb-2">
				<?php esc_html_e( 'Xem trước và chọn layout phù hợp với quầy bán hàng của bạn.', 'tmdpos' ); ?>
			</p>

			<div class="pos-div-flex">
				<div class="pos_layout_box">
					<div class="layout_img">
						<label for="layout_one">
							<img class="<?php if ( $pos_layout === 'layout_one' ) { echo 'pod_layout_active'; } ?>" src="<?php echo esc_url( $layout_one_src ); ?>" alt="" />
							<strong class="d-block mt-1"><?php esc_html_e( 'Layout One', 'tmdpos' ); ?></strong>
						</label>
					</div>
					<div class="layout_select">
						<input id="layout_one" class="input-input-hidden" type="radio" name="pos_layout" value="layout_one" <?php checked( $pos_layout, 'layout_one' ); ?> />
					</div>
				</div>

				<div class="pos_layout_box">
					<div class="layout_img">
						<label for="layout_two">
							<img class="<?php if ( $pos_layout === 'layout_two' ) { echo 'pod_layout_active'; } ?>" src="<?php echo esc_url( $layout_two_src ); ?>" alt="" />
							<strong class="d-block mt-1"><?php esc_html_e( 'Layout Two', 'tmdpos' ); ?></strong>
						</label>
					</div>
					<div class="layout_select">
						<input class="input-input-hidden" id="layout_two" type="radio" name="pos_layout" value="layout_two" <?php checked( $pos_layout, 'layout_two' ); ?> />
					</div>
				</div>

				<div class="pos_layout_box">
					<div class="layout_img">
						<label for="layout_three">
							<img class="<?php if ( $pos_layout === 'layout_three' ) { echo 'pod_layout_active'; } ?>" src="<?php echo esc_url( $layout_three_src ); ?>" alt="" />
							<strong class="d-block mt-1"><?php esc_html_e( 'Layout Three', 'tmdpos' ); ?></strong>
						</label>
					</div>
					<div class="layout_select">
						<input class="input-input-hidden" id="layout_three" type="radio" name="pos_layout" value="layout_three" <?php checked( $pos_layout, 'layout_three' ); ?> />
					</div>
				</div>
			</div>
		</div>
	</div>
</div>