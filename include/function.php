<?php
defined( 'ABSPATH' ) || exit;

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