<?php
defined( 'ABSPATH' ) || exit;

/**
 * Common POS admin layout helpers.
 */
if ( ! function_exists( 'tmdpos_get_primary_nav_items' ) ) {
	/**
	 * Get primary POS admin navigation items.
	 *
	 * @return array[]
	 */
	function tmdpos_get_primary_nav_items() {
		return array(
			array(
				'slug'     => 'bizgpt-tmd-pos',
				'label'    => __( 'Settings', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt-tmd-pos' ),
				'external' => false,
			),
			array(
				'slug'     => 'pos-screen',
				'label'    => __( 'Màn hình POS', 'tmdpos' ),
				'url'      => home_url( 'pos-screen' ),
				'external' => true,
			),
			array(
				'slug'     => 'bizgpt_tmd_pos_salereport',
				'label'    => __( 'Báo cáo bán hàng', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt_tmd_pos_salereport' ),
				'external' => false,
			),
			array(
				'slug'     => 'bizgpt_tmd_pos_forcastreport',
				'label'    => __( 'Báo cáo Forecast', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt_tmd_pos_forcastreport' ),
				'external' => false,
			),
			array(
				'slug'     => 'bizgpt_tmd_pos_daybook',
				'label'    => __( 'Sổ thu chi tổng hợp', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt_tmd_pos_daybook' ),
				'external' => false,
			),
			array(
				'slug'     => 'bizgpt_tmd_pos_paymentreport',
				'label'    => __( 'Sổ thu tiền theo KH', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt_tmd_pos_paymentreport' ),
				'external' => false,
			),
			array(
				'slug'     => 'bizgpt_tmd_pos_user',
				'label'    => __( 'Tài khoản nhân viên', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt_tmd_pos_user' ),
				'external' => false,
			),
			array(
				'slug'     => 'bizgpt-tmd-pos-setting',
				'label'    => __( 'Cấu hình phân loại khách hàng', 'tmdpos' ),
				'url'      => admin_url( 'admin.php?page=bizgpt-tmd-pos-setting' ),
				'external' => false,
			),
		);
	}
}

if ( ! function_exists( 'tmdpos_get_settings_subnav_items' ) ) {
	/**
	 * Sub navigation items under Settings.
	 *
	 * @return array[]
	 */
	function tmdpos_get_settings_subnav_items() {
		return array(
			array(
				'slug'  => 'posgeneral',
				'label' => __( 'General', 'tmdpos' ),
				'url'   => admin_url( 'admin.php?page=bizgpt-tmd-pos&tmd_tab=posgeneral' ),
			),
			array(
				'slug'  => 'checkout',
				'label' => __( 'Checkout', 'tmdpos' ),
				'url'   => admin_url( 'admin.php?page=bizgpt-tmd-pos&tmd_tab=checkout' ),
			),
			array(
				'slug'  => 'tmdposbarcode',
				'label' => __( 'Inventory Barcode', 'tmdpos' ),
				'url'   => admin_url( 'admin.php?page=bizgpt-tmd-pos&tmd_tab=tmdposbarcode' ),
			),
			array(
				'slug'  => 'tmdstock',
				'label' => __( 'Stock', 'tmdpos' ),
				'url'   => admin_url( 'admin.php?page=bizgpt-tmd-pos&tmd_tab=tmdstock' ),
			),
			array(
				'slug'  => 'invoice',
				'label' => __( 'Invoice', 'tmdpos' ),
				'url'   => admin_url( 'admin.php?page=bizgpt-tmd-pos&tmd_tab=invoice' ),
			),
			array(
				'slug'  => 'payment',
				'label' => __( 'Payment', 'tmdpos' ),
				'url'   => admin_url( 'admin.php?page=bizgpt-tmd-pos&tmd_tab=payment' ),
			),
		);
	}
}

if ( ! function_exists( 'tmdpos_render_admin_header' ) ) {
	/**
	 * Render unified POS admin header with top navigation.
	 *
	 * @param string $current_page Current page slug (from $_GET['page']).
	 * @param string $title        Page title.
	 * @param string $subtitle     Page subtitle/description.
	 */
	function tmdpos_render_admin_header( $current_page, $title, $subtitle = '' ) {
		$nav_items = tmdpos_get_primary_nav_items();
		$is_settings = ( 'bizgpt-tmd-pos' === $current_page );
		?>
		<div class="wrap tmd-pos-setting-container container-fluid py-4">
			<nav class="tmd-pos-topnav mb-3" aria-label="<?php esc_attr_e( 'POS navigation', 'tmdpos' ); ?>">
				<ul class="tmd-pos-topnav-list">
					<?php foreach ( $nav_items as $item ) : ?>
						<?php
						$is_active = ( 'bizgpt-tmd-pos' === $item['slug'] && 'bizgpt-tmd-pos' === $current_page )
							|| ( 'bizgpt-tmd-pos' !== $item['slug'] && $current_page === $item['slug'] );
						?>
						<li class="tmd-pos-topnav-item">
							<a
								class="tmd-pos-topnav-link <?php echo $is_active ? 'is-active' : ''; ?>"
								href="<?php echo esc_url( $item['url'] ); ?>"
								<?php echo $item['external'] ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
							>
								<?php echo esc_html( $item['label'] ); ?>
								<?php if ( $item['external'] ) : ?>
									<span class="dashicons dashicons-external"></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<div class="tmd-pos-page-header d-flex flex-column flex-md-row align-items-md-center justify-content-between mb-3">
				<div>
					<p class="tmd-pos-kicker text-uppercase mb-1"><?php esc_html_e( 'BizGPT POS', 'tmdpos' ); ?></p>
					<h2 class="tmd-pos-title mb-1"><?php echo esc_html( $title ); ?></h2>
					<?php if ( $subtitle ) : ?>
						<p class="tmd-pos-subtitle mb-0 text-muted"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $is_settings ) : ?>
				<nav class="tmd-pos-subsettings-nav mb-3" aria-label="<?php esc_attr_e( 'POS settings navigation', 'tmdpos' ); ?>">
					<ul class="tmd-pos-subsettings-list">
						<?php
						$sub_items   = tmdpos_get_settings_subnav_items();
						$active_tab  = isset( $_GET['tmd_tab'] ) ? sanitize_key( $_GET['tmd_tab'] ) : 'posgeneral';
						foreach ( $sub_items as $sub ) :
							$is_sub_active = ( $active_tab === $sub['slug'] );
							?>
							<li class="tmd-pos-subsettings-item">
								<a class="tmd-pos-subsettings-link <?php echo $is_sub_active ? 'is-active' : ''; ?>" href="<?php echo esc_url( $sub['url'] ); ?>">
									<?php echo esc_html( $sub['label'] ); ?>
								</a>
							</li>
						<?php endforeach; ?>
					</ul>
				</nav>
			<?php endif; ?>
		<?php
	}
}

/**
 * Tmd pos get admin url page slug  
 * 
 * @since 1.0.1
 **/
if ( !function_exists( 'tmdpos_admin_url' ) ) {
    function tmdpos_admin_url( $id = null ){
        if ( ! empty( $_GET['page'] ) && $_GET['page'] == 'bizgpt-tmd-pos' ){
            $url = $id ? admin_url().'admin.php?page=bizgpt-tmd-pos&tmd_tab='.$id : admin_url().'admin.php?page=bizgpt-tmd-pos';
        }
        else if ( ! empty( $_GET['page'] ) && $_GET['page'] == 'bizgpt_tmd_pos' ){
            $url = $id ? admin_url().'admin.php?page=bizgpt_tmd_pos&tab='.$id : admin_url().'admin.php?page=bizgpt_tmd_pos';
        }
        else{
            $url = '';
        }
        return $url;
    }
}

/**
 * Tmd pos get total order product quantities  
 * 
 * @since 1.0.1
 **/
if ( !function_exists( 'tmdpos_get_order_total_product_qty' ) ) {
    function tmdpos_get_order_total_product_qty( $order_item ){
        $total_qty = 0;
        foreach ( $order_item as $item_id => $item ){
            $total_qty += $item['quantity'];
        }
        return $total_qty;
    }
}
if ( !function_exists( 'user_has_role' ) ) {
	function user_has_role($user_id, $blog_id){
		global $globaldb;
		$check = $globaldb->get_row($globaldb->prepare("SELECT meta_value FROM wp_usermeta WHERE user_id = %d AND meta_key = 'wp_".$blog_id."_user_level' ", $user_id));
		
		return $check->meta_value;
	}

}
/**
 * Tmd pos get payment method title by payment id 
 * 
 * @since 1.0.1
 */
if ( !function_exists( 'tmdpos_get_order_payment_title' ) ) {
    function tmdpos_get_order_payment_title( $id ){   
        $payment_title = '';
        if( $id ){
            $tmd_pos_wc_gateway       = new WC_Payment_Gateways();
            $tmd_pos_payment_gateways = $tmd_pos_wc_gateway->payment_gateways();

            if( ! empty( $tmd_pos_payment_gateways ) ){
                foreach( $tmd_pos_payment_gateways as $gateway_id => $gateway ){ 
                    if ( $gateway_id === $id ){
                        $payment_title = $gateway->get_title();
                        break;
                    }
                }
            }
        }
        return $payment_title;
    }
}

function tmd_pos_order_creat_customer($customer_data=array()){
    global $wpdb;
	$table = TMDPOS_POS_CUSTOMER;
    	$customer_phone 	= sanitize_text_field($customer_data['biz_customer_phone']);
        $customer_from 	    = sanitize_text_field($customer_data['biz_customer_from']);
		$customer_name 		= sanitize_text_field($customer_data['biz_customer_name']);
		$customer_email		= sanitize_text_field($customer_data['biz_customer_email']);
		$customer_address_1 = sanitize_text_field($customer_data['biz_customer_address']);
		// check dữ liệu
		$check_customer = $wpdb->get_row($wpdb->prepare("SELECT customer_id FROM `$table` WHERE customer_phone = '$customer_phone' "));
		if(!$check_customer->customer_id):
			$wpdb->insert(
				$table,
				array(
					'customer_name' 		=> $customer_name,
					'customer_phone' 		=> $customer_phone,
                    'customer_from' 		=> $customer_from,
					'customer_email' 		=> $customer_email,
					'customer_address_1' 	=> $customer_address_1,
					'customer_address_2' 	=> $customer_address_2,
					'order_date' 			=> current_time('mysql') // Thời gian hiện tại
				),
				array(
					'%s',
					'%s',
                    '%s',
					'%s',
					'%s',
					'%s',
					'%s'
				)
			);
			$customer_id =  $wpdb->insert_id;
		else:
			$customer_id = $check_customer->customer_id;
			$wpdb->update(
                $table,
                [
                    'customer_name' 		=> $customer_name,
					'customer_phone' 		=> $customer_phone,
                    'customer_from' 		=> $customer_from,
					'customer_email' 		=> $customer_email,
					'customer_address_1' 	=> $customer_address_1,
					'customer_address_2' 	=> $customer_address_2,
					
                ],
                ['customer_id' => $customer_id],
                ['%s', '%s', '%s', '%s', '%s', '%s'],
                ['%d']
            );
		endif;
	return $customer_id;	
}
function tmd_pos_get_customer_on_front($args=false){
    global $wpdb;
	$table = TMDPOS_POS_CUSTOMER;
    $result = $wpdb->get_results($wpdb->prepare("SELECT * FROM `$table`   "));
	return $result;	
}
function tmd_pos_get_customer_by_id($customer_id){
    global $wpdb;
	$table = TMDPOS_POS_CUSTOMER;
    $check_customer = $wpdb->get_row($wpdb->prepare("SELECT * FROM `$table` WHERE customer_id = '$customer_id' "));
	return $check_customer;	
}
/**
 * Tmd pos get tmd pos order data 
 * 
 * @since 1.0.1
 **/
if ( !function_exists( 'tmdpos_get_orders' ) ) {
    function tmdpos_get_orders(){
        global $wpdb;
        $pos_table_order    = $wpdb->prefix . 'tmd_pos_order';
        $pos_order_datass   = $wpdb->get_results(" SELECT * FROM $pos_table_order ");
        return $pos_order_datass;
    }
}

/**
 * Tmd pos get order total payment type 
 * 
 * @since 1.0.1
 **/
if ( !function_exists( 'tmdpos_get_order_total_by_payment_type' ) ) {
    function tmdpos_get_order_total_by_payment_type(){
        $datas      = tmdpos_get_orders();
        $wc_gateway = new WC_Payment_Gateways();
        $gateways   = $wc_gateway->payment_gateways();
        $data       = [];

        if( !empty( $datas ) ){
			foreach( $gateways as $id => $type ){
				$g_total    = 0;
				$total_tax  = 0;
				$total      = 0;
				foreach( $datas as $pos_order_datas ){
					$pos_order_id   = $pos_order_datas->order_meta;
					$order          = wc_get_order( $pos_order_id );
					if(!$order) continue; // Bỏ qua đơn không hợp lệ
					$order_data     = $order->get_data();
					$payment_method = $order_data['payment_method'];
					$payment_title  = $order_data['payment_method_title'];
					$customer_id    = $order_data['customer_id'];
					#$user           = get_user_by( 'id', $customer_id );
					$order_qty      = tmdpos_get_order_total_product_qty( $order->get_items() );
					if( $payment_method == $id ){
						$total_tax  += $order->get_total_tax();
						$total      += $order->get_total();
					}
				}
				$g_total = $total + $total_tax;
				$data[]  = array( 'id' =>  $id, 'total' => $g_total );
			}
		}

        return $data;
    }
}

/**
 * Tmd pos get order total by payment type 
 * 
 * @since 1.0.1
 **/
if ( !function_exists( 'tmdpos_get_order_by_chasier' ) ) {
    function tmdpos_get_order_by_chasier( $user_id ){
        $order_datas     = tmdpos_get_orders();
        $orders          = [];
        $orders['total'] = 0;
        foreach ( $order_datas as $pos_order_datas ){
            $pos_order_id  = $pos_order_datas->order_meta;
            $order_details = json_decode( $pos_order_datas->order_value );
            $cashier_id    = !empty( $order_details->cashier_id ) ? $order_details->cashier_id : 1;

            if( $cashier_id == $user_id ){
                $order       = wc_get_order( $pos_order_id );
                $order_data  = $order->get_data();
                #$customer    = new WP_User( $order_data['customer_id'] );
				$customer    = $order_data['customer_id'] ;
               # $orders['cashier']  = get_user_by( 'id', $user_id )->display_name;
			    $orders['cashier']  = $user_id;
                $orders['total']    += $order->get_total();
            }
        }
        return $orders;
    }
}

/**
 * Tmd pos get recent sale 
 * 
 * @since 1.0.1
 **/
if ( ! function_exists( 'tmdpos_get_recent_sale' ) ) {
    function tmdpos_get_recent_sale(){
        global $wpdb;
        $pos_table_order    = $wpdb->prefix . 'tmd_pos_order';
        $pos_order_datass   = $wpdb->get_results("SELECT * FROM $pos_table_order ORDER BY tmd_order_id DESC LIMIT  5");
        return $pos_order_datass;
    }
}

/**
 * Tmd pos get tmd pos order items meta data relation with woocommerce 
 * 
 * @since 1.0.1
 **/
if ( !function_exists('tmdpos_get_order_items') ) {
    function tmdpos_get_order_items( $id ){
        global $wpdb, $woocommerce;
        $order        = wc_get_order( $id );
        $order_item   = $order->get_items();
        return $order_item;
    }
}