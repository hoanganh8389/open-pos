<?php
/**
 * Main POS settings screen.
 *
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly.
defined('ABSPATH') || exit;

$active_tab = 'posgeneral';
if (isset($_GET['tab'])) {
	$active_tab = sanitize_key($_GET['tab']);
	// Also map back to main page slug when coming from sub-tabs.
} elseif (isset($_GET['tmd_tab'])) {
	// Backward compatibility with old param name used by tmdpos_admin_url().
	$active_tab = sanitize_key($_GET['tmd_tab']);
}

$current_page = isset($_GET['page']) ? sanitize_key($_GET['page']) : 'bizgpt-tmd-pos';

tmdpos_render_admin_header(
	$current_page,
	$GLOBALS['title'],
	__('Cấu hình bán hàng, kho và hoá đơn trong một giao diện quản lý kho hiện đại.', 'tmdpos')
);
?>
<div class="tmd-pos-layout row g-3">
	<div class="col-12">
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
			class="card shadow-sm tmd-pos-maincard">
			<div class="card-body">
				<div id="tmd_pos_post_data" class="ui-sortable meta-box-sortables">
					<div class="tmd_pos_container">
						<?php
						if ($active_tab === 'posgeneral') {
							?>
							<input type="hidden" name="action" value="save_tmd_pos_general">
							<?php
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/general.php';
							submit_button(null, 'button button-primary mt-3 tmd-pos-submit-btn', 'tmd_pos_general_submit');
						}

						if ($active_tab === 'checkout') {
							?>
							<input type="hidden" name="action" value="save_tmd_pos_checkout">
							<?php
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/checkout.php';
							submit_button(null, 'button button-primary mt-3 tmd-pos-submit-btn', 'tmd_pos_checkout_submit');
						}

						if ($active_tab === 'tmdbarcode') {
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/barcode.php';
						}

						if ($active_tab === 'tmdstock') {
							?>
							<input type="hidden" name="action" value="save_tmd_pos_stock">
							<?php
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/stock.php';
							submit_button(null, 'button button-primary mt-3 tmd-pos-submit-btn', 'tmd_pos_stock_submit');
						}

						if ($active_tab === 'invoice') {
							?>
							<input type="hidden" name="action" value="save_tmd_pos_invoice">
							<?php
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/invoice.php';
							submit_button(null, 'button button-primary mt-3 tmd-pos-submit-btn', 'tmd_pos_invoice_submit');
						}

						if ($active_tab === 'payment') {
							?>
							<input type="hidden" name="action" value="save_tmd_pos_payment">
							<?php
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/payment.php';
							submit_button(null, 'button button-primary mt-3 tmd-pos-submit-btn', 'tmd_pos_pay_submit');
						}

						if ($active_tab === 'tmdposbarcode') {
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/barcode-inventory.php';
						}

						if ($active_tab === 'bankqr') {
							?>
							<input type="hidden" name="action" value="save_tmd_pos_bank_settings">
							<?php
							include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/bank-qr.php';
							submit_button(null, 'button button-primary mt-3 tmd-pos-submit-btn', 'tmd_pos_bank_submit');
						}
						?>
					</div>
				</div>
			</div>
		</form>
	</div>
</div>
</div>