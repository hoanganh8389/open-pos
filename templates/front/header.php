<?php
/**
 * this template for pos header layout
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author TMD Studio
 */

// Exit if accessed directly
defined( 'ABSPATH' ) || exit;
    // Get the current post/page ID
    $post_id = get_queried_object_id();
   // Get the post/page slug using the post/page ID
    $slug = get_post_field('post_name', $post_id);  

?>
<!-- pos_topheader start here -->
<link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet">
<link rel="stylesheet" type="text/css" href="https://fonts.cdnfonts.com/css/roboto">
<div class="tmdpos_topheader">
    <ul>
        <li class="cursor_pointer pos-title tmdpos-toggal-sidebar">
            <i class="material-icons">menu</i>
        </li>
	    <li class="tmd_pos-menu-right">
            <ul>
                <li class="header-button">
                    <span class="tmd-fullscreen-button cursor_pointer">
						<a class="full-scrreen" href="javascript:void(0)"><i class="material-icons">zoom_out_map</i></a>
					</span>
                </li>

                <li class="header-button">
                    <span class="tmd_back_button cursor_pointer">
						<a class="admin_back" href="javascript:void(0)">
						<i class="material-icons">cached</i></a>
					</span>
                </li>
            </ul>   
        </li>
    </ul>
	<div class="clearfix"> </div>
</div>

<!-- menu -->
<div class="pos-layout-one-menu close">
    <div class="logo-details">
        <i><?php esc_html_e( 'BizGPT POS', 'tmdpos' ); ?> </i>
    </div>
    <ul class="nav-links">
        <li>
            <a href="<?php echo esc_url( home_url('pos-screen') ); ?>" class="<?php if($slug == 'pos-screen'){ echo esc_html('current-menu'); } ?>">
                <i class="material-icons">home</i>
                <span class="link_name"><?php esc_html_e('Home', 'tmdpos'); ?></span>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url( home_url('pos-orders') ); ?>" class="<?php if($slug == 'pos-orders'){ echo esc_html('current-menu'); } ?>">
                <i class="material-icons">list_alt</i>
                <span class="link_name"><?php esc_html_e( 'Orders', 'tmdpos' ); ?></span>
            </a>
        </li>
     
        <li>
            <a href="<?php echo esc_url( home_url('pos-customer') ); ?>" class="<?php if($slug == 'pos-customer'){ echo esc_html('current-menu'); } ?>">
                <i class="material-icons">account_circle</i>
                <span class="link_name"><?php esc_html_e( 'Customer', 'tmdpos' ); ?></span>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url( home_url('pos-products') ); ?>" class="<?php if($slug == 'pos-products'){ echo esc_html('current-menu'); } ?>">
                <i class="material-icons">archive</i>
                <span class="link_name"><?php esc_html_e( 'Add Stock', 'tmdpos' ); ?></span>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url( home_url('pos-reports') ); ?>" class="<?php if($slug == 'pos-reports'){ echo esc_html('current-menu'); } ?>">
                <i class="material-icons">summarize</i>
                <span class="link_name"><?php esc_html_e( 'Report', 'tmdpos' ); ?></span>
            </a>
        </li>
        <li>
            <a href="<?php echo esc_url( home_url('pos-expiring') ); ?>" class="<?php if($slug == 'pos-expiring'){ echo esc_html('current-menu'); } ?>">
                <i class="material-icons">schedule</i>
                <span class="link_name"><?php esc_html_e( 'Theo dõi sản phẩm', 'tmdpos' ); ?></span>
            </a>
        </li>
        <li>
           <a class="tmdpos_refresh" href="javascript:void(0)">
                <i class="material-icons">refresh</i>
                <span class="link_name"><?php esc_html_e( 'Reload', 'tmdpos' ); ?></span>
            </a> 
        </li>
        <li>
            <a href="<?php echo esc_url( wp_logout_url( home_url().'/pos-screen/' ) ); ?>">
                <i class="material-icons">logout</i>
                <span class="link_name"><?php esc_html_e( 'Logout', 'tmdpos' ); ?></span>
            </a>
        </li>
    </ul>
    <div class="clearfix"></div>
</div>


<script type="text/javascript">

jQuery(document).on('click', '.tmdpos-toggal-sidebar', function(){
    if(jQuery(this).find('.material-icons').text() === 'menu' ){
        jQuery(this).find('.material-icons').text('close');
    }
    else{
        jQuery(this).find('.material-icons').text('menu');
    }
    jQuery('.pos-layout-one-menu').toggleClass('close');
    jQuery('#tmdwppos .tmdpos_topheader').toggleClass('open');
    jQuery('#tmdwppos .tmdpos-global-holder').toggleClass('open');
});

</script>