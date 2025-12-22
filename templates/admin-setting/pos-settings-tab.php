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

$active_tab = 'posgeneral';
if ( isset( $_GET['tab'] ) ) {
	$active_tab = sanitize_key( $_GET['tab'] );
} elseif ( isset( $_GET['tmd_tab'] ) ) {
	// Backward compatibility with old param name used by tmdpos_admin_url()
	$active_tab = sanitize_key( $_GET['tmd_tab'] );
}

?>
<div class="wrap tmd-pos-setting-container container-fluid py-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between mb-3">
        <h2 class="mb-2 mb-md-0"><?php echo esc_html( $GLOBALS['title'] ); ?></h2>
        <p class="text-muted mb-0"><?php esc_html_e( 'Cấu hình POS nhanh với giao diện mới', 'tmdpos' ); ?></p>
    </div>

    <ul class="nav nav-pills gap-2 mb-3">
        <li class="nav-item">
            <a href="<?php echo esc_url( tmdpos_admin_url('posgeneral') ); ?>" class="nav-link <?php echo $active_tab == 'posgeneral' ? 'active' : 'bg-light'; ?>"><span class="dashicons dashicons-admin-generic me-1"></span><?php esc_html_e( 'General', 'tmdpos' ); ?></a>
        </li>
        <li class="nav-item">
            <a href="<?php echo esc_url( tmdpos_admin_url('checkout') ); ?>" class="nav-link <?php echo $active_tab == 'checkout' ? 'active' : 'bg-light'; ?>"><span class="dashicons dashicons-tag me-1"></span><?php esc_html_e( 'Checkout', 'tmdpos' ); ?></a>
        </li>
        <li class="nav-item">
            <a href="<?php echo esc_url( tmdpos_admin_url('tmdposbarcode') ); ?>" class="nav-link <?php echo $active_tab == 'tmdposbarcode' ? 'active' : 'bg-light'; ?>"><span class="dashicons dashicons-printer me-1"></span><?php esc_html_e( 'Inventory Barcode', 'tmdpos' ); ?></a>
        </li>
        <li class="nav-item">
            <a href="<?php echo esc_url( tmdpos_admin_url('tmdstock') ); ?>" class="nav-link <?php echo $active_tab == 'tmdstock' ? 'active' : 'bg-light'; ?>"><span class="dashicons dashicons-admin-home me-1"></span><?php esc_html_e( 'Stock', 'tmdpos' ); ?></a>
        </li>
        <li class="nav-item">
            <a href="<?php echo esc_url( tmdpos_admin_url('invoice') ); ?>" class="nav-link <?php echo $active_tab == 'invoice' ? 'active' : 'bg-light'; ?>"><span class="dashicons dashicons-pdf me-1"></span><?php esc_html_e( 'Invoice', 'tmdpos' ); ?></a>
        </li>
        <li class="nav-item">
            <a href="<?php echo esc_url( tmdpos_admin_url('payment') ); ?>" class="nav-link <?php echo $active_tab == 'payment' ? 'active' : 'bg-light'; ?>"><span class="dashicons dashicons-money-alt me-1"></span><?php esc_html_e( 'Payment', 'tmdpos' ); ?></a>
        </li>
    </ul>

	<form method="post" action="<?php echo admin_url('admin-post.php'); ?>" class="card shadow-sm">
        <div class="card-body">
            <div id="tmd_pos_post_data" class="ui-sortable meta-box-sortables">
                <div class="tmd_pos_container">
                	
    	            <?php 
    	            	if($active_tab == 'posgeneral') { 
    		                ?>
                            <input type="hidden" name="action" value="save_tmd_pos_general">
                            <?php
                            include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/general.php'; 
    		                submit_button( null, 'button button-primary mt-3', 'tmd_pos_general_submit');
    	        		} 

    	        		if($active_tab == 'checkout') { 
    	                    ?>
                            <input type="hidden" name="action" value="save_tmd_pos_checkout">
                            <?php include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/checkout.php'; 
    						
    		                submit_button( null, 'button button-primary mt-3', 'tmd_pos_checkout_submit');        
    	            	} 

    	            	if($active_tab == 'tmdbarcode') { 
                        	include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/barcode.php'; 
    	            	} 

    	              	if($active_tab == 'tmdstock') { 
    						?>
                            <input type="hidden" name="action" value="save_tmd_pos_stock">
                            <?php
    						include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/stock.php'; 
    						submit_button( null, 'button button-primary mt-3', 'tmd_pos_stock_submit'); 
    	            	} 

    	            	if($active_tab == 'invoice') { 
    				        ?>
                            <input type="hidden" name="action" value="save_tmd_pos_invoice">
                            <?php
                            include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/invoice.php';   
    				        submit_button( null, 'button button-primary mt-3', 'tmd_pos_invoice_submit');
    	            	} 
    	            	
    	            	if($active_tab == 'payment') {
                        	?>
                            <input type="hidden" name="action" value="save_tmd_pos_payment">
                            <?php
    						
    						include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/payment.php';
            				submit_button( null, 'button button-primary mt-3', 'tmd_pos_pay_submit'); 
    	            	} 

    		            if($active_tab == 'tmdposbarcode') { 
    		            	include_once TMDPOS_PLUGIN_PATH. 'templates/admin-setting/barcode-inventory.php';
    			        } 
    			    ?>
        		</div>
            </div>
        </div>
	</form>
</div>