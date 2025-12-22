<?php
/**
 * this template for pos Setting main. 
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;

$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'posgeneral';

?>
<div class="wrap tmd-pos-setting-container">
    <h2><?php echo esc_html( $GLOBALS['title'] ); ?></h2>
    <h2 class="nav-tab-wrapper">
        <a href="<?php echo esc_url( tmdpos_admin_url('posgeneral') ); ?>" class="nav-tab <?php echo $active_tab == 'posgeneral' ? 'nav-tab-active' : ''; ?>"><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e( 'General', 'tmdpos' ); ?></a>

        <a href="<?php echo esc_url( tmdpos_admin_url('checkout') ); ?>" class="nav-tab <?php echo $active_tab == 'checkout' ? 'nav-tab-active' : ''; ?>"><span class="dashicons dashicons-tag"></span><?php esc_html_e( 'Checkout', 'tmdpos' ); ?></a>

        <a href="<?php echo esc_url( tmdpos_admin_url('tmdposbarcode') ); ?>" class="nav-tab <?php echo $active_tab == 'tmdposbarcode' ? 'nav-tab-active' : ''; ?>"><span class="dashicons dashicons-printer"></span><?php esc_html_e( 'Inventory Barcode', 'tmdpos' ); ?></a>

        <a href="<?php echo esc_url( tmdpos_admin_url('tmdstock') ); ?>" class="nav-tab <?php echo $active_tab == 'tmdstock' ? 'nav-tab-active' : ''; ?>"><span class="dashicons dashicons-admin-home"></span><?php esc_html_e( 'Stock', 'tmdpos' ); ?></a>

        <a href="<?php echo esc_url( tmdpos_admin_url('invoice') ); ?>" class="nav-tab <?php echo $active_tab == 'invoice' ? 'nav-tab-active' : ''; ?>"><span class="dashicons dashicons-pdf"></span><?php esc_html_e( 'Invoice', 'tmdpos' ); ?></a>

        <a href="<?php echo esc_url( tmdpos_admin_url('payment') ); ?>" class="nav-tab <?php echo $active_tab == 'payment' ? 'nav-tab-active' : ''; ?>"><span class="dashicons dashicons-money-alt"></span><?php esc_html_e( 'Payment', 'tmdpos' ); ?></a>
    </h2>
	<form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
        <div id="tmd_pos_post_data" class="ui-sortable meta-box-sortables">
            <div class="tmd_pos_container">
            	
	            <?php 
	            	if($active_tab == 'posgeneral') { 
		                ?>
                        <input type="hidden" name="action" value="save_tmd_pos_general">
                        <?
                        include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/general.php'; 
		                submit_button( null, 'button-primary', 'tmd_pos_general_submit');
	        		} 

	        		if($active_tab == 'checkout') { 
	                    ?>
                        <input type="hidden" name="action" value="save_tmd_pos_checkout">
                        <? include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/checkout.php'; 
						
		                submit_button( null, 'button-primary', 'tmd_pos_checkout_submit');        
	            	} 

	            	if($active_tab == 'tmdbarcode') { 
                    	include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/barcode.php'; 
	            	} 

	              	if($active_tab == 'tmdstock') { 
						?>
                        <input type="hidden" name="action" value="save_tmd_pos_stock">
                        <?
						include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/stock.php'; 
						submit_button( null, 'button-primary', 'tmd_pos_stock_submit'); 
	            	} 

	            	if($active_tab == 'invoice') { 
				        ?>
                        <input type="hidden" name="action" value="save_tmd_pos_invoice">
                        <?
                        include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/invoice.php';   
				        submit_button( null, 'button-primary', 'tmd_pos_invoice_submit');
	            	} 
	            	
	            	if($active_tab == 'payment') {
                    	?>
                        <input type="hidden" name="action" value="save_tmd_pos_payment">
                        <?
						
						include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/payment.php';
        				submit_button( null, 'button-primary', 'tmd_pos_pay_submit'); 
	            	} 

		            if($active_tab == 'tmdposbarcode') { 
		            	include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/barcode-inventory.php';
			        } 
			    ?>
    		</div>
        </div>
	</form>
</div>