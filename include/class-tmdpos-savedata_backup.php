<?php
/**
 * Tmd pos data insertion
 *
 * @package tmd pos general
 * @return $posgeneral,
 */
defined( 'ABSPATH' ) || exit;

if ( !class_exists( 'Tmdpos_Save_Data' ) ) {
	
	class Tmdpos_Save_Data {
		
		function __construct(){
			add_action('admin_init', array( $this, 'save_general_tab' ) );

			add_action('admin_init', array( $this, 'save_checkout_tab' ) );

			add_action('admin_init', array( $this, 'save_stock_tab' ) );

			add_action('admin_init', array( $this, 'save_invoice_tab' ) );

			add_action('admin_init', array( $this, 'save_payment_tab' ) );
		}

		/**
		 * Tmd pos data insertion
		 *
		 * @package tmd pos general
		 * @return $posgeneral,
		 */
		public function save_general_tab(){
			global $wpdb;
			$pos_table   = $wpdb->prefix . "tmd_pos";
			$generaldata = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
			
			if( isset( $_POST['tmd_pos_general_submit'] ) ){
				
				$categories  = !empty( $_POST['category_list'] ) ? $_POST['category_list'] : null;
				$pos_layout  = !empty( $_POST['pos_layout'] ) ? $_POST['pos_layout'] : null;	
				$cat_image_status  = !empty( $_POST['cat_image_status'] ) ? $_POST['cat_image_status'] : null;	

				$data = array(
					'_pos_categories'  => $categories,
					'_pos_layout'	   => $pos_layout,
					'cat_image_status' => $cat_image_status,
				);
				if( ! empty( $generaldata ) && $generaldata->tmd_option == 'tmd_general_option'){
					$pos_general_data = array( 'tmd_option_value' => wp_json_encode( $data ) );
					$wpdb->update( $pos_table, $pos_general_data, array('tmd_option' => 'tmd_general_option') );
				} 
				else {
					$pos_general_data = array('tmd_option' => 'tmd_general_option', 'tmd_option_value' => wp_json_encode($data));
					$wpdb->insert($pos_table,$pos_general_data);	
				}	
			}
		}

		/**
		 * Tmd pos data insertion
		 *
		 * @package tmd pos checkout
		 * @return $poscheckout,
		 */

		public function save_checkout_tab(){
			global $wpdb;
			$pos_table    = $wpdb->prefix . "tmd_pos";
			$checkoutdata = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_checkout_option'");

			if( isset( $_POST['tmd_pos_checkout_submit'] ) ){
				$mailtoadmin    = !empty( $_POST['order_mail_admin'] ) ? $_POST['order_mail_admin'] : null;
				$mailtocustomer = !empty( $_POST['order_mail_customer'] ) ? $_POST['order_mail_customer'] : null;
				$orderstatus    = !empty( $_POST['pos_order_status'] ) ? $_POST['pos_order_status'] : null;

				$data = array(
					'_order_mail_admin'		=> sanitize_text_field( $mailtoadmin ),
				  	'_order_mail_customer'	=> sanitize_text_field( $mailtocustomer ),
				  	'_order_status'			=> sanitize_text_field( $orderstatus ),
				);
				if(!empty($checkoutdata) && $checkoutdata->tmd_option == 'tmd_checkout_option'){
					$pos_checkout_data = array('tmd_option_value' => wp_json_encode( $data ) );
					$wpdb->update($pos_table ,$pos_checkout_data, array('tmd_option' => 'tmd_checkout_option') );
				}
				else {
					$pos_checkout_data = array('tmd_option' => 'tmd_checkout_option', 'tmd_option_value' => wp_json_encode($data));
					$poscheckout = $wpdb->insert( $pos_table, $pos_checkout_data );
				}	
			}
		}

		/**
		 * Tmd pos data insertion
		 *
		 * @package tmd pos stock
		 * @return $posstock,
		 */
		public function save_stock_tab(){

			global $wpdb;
			$pos_table   = $wpdb->prefix . "tmd_pos";
			$stock_datas = $wpdb->get_row( "SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'" );
			
			if(isset($_POST['tmd_pos_stock_submit'])){

				$status = !empty($_POST['product_status']) ? $_POST['product_status'] : null;  
				$data   = array('product_status' => sanitize_text_field( $status ) );
						
				if(!empty($stock_datas) && $stock_datas->tmd_option == 'tmd_stock_option'){
					$pos_stock_data = array('tmd_option_value' => wp_json_encode($data));
					$wpdb->update($pos_table, $pos_stock_data, array('tmd_option' => 'tmd_stock_option') );
				} 
				else{
					$pos_stock_data = array('tmd_option' => 'tmd_stock_option', 'tmd_option_value' => wp_json_encode($data));
					$posstock = $wpdb->insert($pos_table,$pos_stock_data);
				}	
			}
		}

		/**
		 * Tmd pos data insertion
		 *
		 * @package tmd pos invoice
		 * @return $posinvoice,
		 */
		function save_invoice_tab(){ 
			global $wpdb;
			$pos_table     = $wpdb->prefix . "tmd_pos";
			$invoice_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_invoice_option'");

			if( isset($_POST['tmd_pos_invoice_submit'] ) ){

				$reciept_logo           = !empty( $_POST['reciept_logo'] ) ? $_POST['reciept_logo'] : null;
				$logo_size_height       = !empty( $_POST['logo_size_height'] ) ? $_POST['logo_size_height'] : null;
				$logo_size_width        = !empty( $_POST['logo_size_width'] ) ? $_POST['logo_size_width'] : null;
				$reciept_formate        = !empty( $_POST['reciept_formate'] ) ? $_POST['reciept_formate'] : null;
				$reciept_width          = !empty( $_POST['reciept_width'] ) ? $_POST['reciept_width'] : null;
				$show_logo              = !empty( $_POST['show_logo'] ) ? $_POST['show_logo'] : null;
				$show_store_name        = !empty( $_POST['show_store_name'] ) ? $_POST['show_store_name'] : null;
				$show_store_address     = !empty( $_POST['show_store_address'] ) ? $_POST['show_store_address'] : null;
				$show_store_phone       = !empty( $_POST['show_store_phone'] ) ? $_POST['show_store_phone'] : null;
				$show_order_date        = !empty( $_POST['show_order_date'] ) ? $_POST['show_order_date'] : null;
				$show_invoice_number    = !empty( $_POST['show_invoice_number'] ) ? $_POST['show_invoice_number'] : null;
				$show_cashier_name      = !empty( $_POST['show_cashier_name'] ) ? $_POST['show_cashier_name'] : null;
				$show_customer_name     = !empty( $_POST['show_customer_name'] ) ? $_POST['show_customer_name'] : null;
				$show_shipping_address  = !empty( $_POST['show_shipping_address'] ) ? $_POST['show_shipping_address'] : null;
				$show_shipping_mode     = !empty( $_POST['show_shipping_mode'] ) ? $_POST['show_shipping_mode'] : null;
				$show_Payment_mode      = !empty( $_POST['show_Payment_mode'] ) ? $_POST['show_Payment_mode'] : null;
				$show_changes           = !empty( $_POST['show_changes'] ) ? $_POST['show_changes'] : null;
				$invoice_extra_info     = !empty( $_POST['invoice_extra_info'] ) ? $_POST['invoice_extra_info'] : null;
				$invoice_thanks_msg     = !empty( $_POST['invoice_thanks_msg'] ) ? $_POST['invoice_thanks_msg'] : null;
				
				$tmd_invoice = array(
					'reciept_logo'			=>	sanitize_text_field( $reciept_logo ),
					'logo_size_height' 		=>	sanitize_text_field( $logo_size_height ),
					'logo_size_width' 		=>	sanitize_text_field( $logo_size_width ),
					'reciept_formate' 		=>	sanitize_text_field( $reciept_formate ),
					'reciept_width' 		=>	sanitize_text_field( $reciept_width ),
					'show_logo' 			=>	sanitize_text_field( $show_logo ),
					'show_store_name' 		=>	sanitize_text_field( $show_store_name ),
					'show_store_address' 	=>	sanitize_text_field( $show_store_address ),
					'show_store_phone' 		=>	sanitize_text_field( $show_store_phone ),
					'show_order_date' 		=>	sanitize_text_field( $show_order_date ),
					'show_invoice_number' 	=>	sanitize_text_field( $show_invoice_number ),
					'show_cashier_name' 	=>	sanitize_text_field( $show_cashier_name ),
					'show_customer_name' 	=>	sanitize_text_field( $show_customer_name ),
					'show_shipping_address' =>	sanitize_text_field( $show_shipping_address ),
					'show_shipping_mode' 	=>	sanitize_text_field( $show_shipping_mode ),
					'show_Payment_mode' 	=>	sanitize_text_field( $show_Payment_mode ),
					'show_changes' 			=>	sanitize_text_field( $show_changes ),
					'invoice_extra_info' 	=>	sanitize_text_field( $invoice_extra_info ),
					'invoice_thanks_msg' 	=>	sanitize_text_field( $invoice_thanks_msg ),
				);
				
				if(!empty($invoice_datas) && $invoice_datas->tmd_option == 'tmd_invoice_option'){
					$pos_invoice_data = array('tmd_option_value' => wp_json_encode( $tmd_invoice ) );
					$wpdb->update($pos_table, $pos_invoice_data, array( 'tmd_option' => 'tmd_invoice_option' ) );
				} 
				else {
					$pos_invoice_data = array('tmd_option' => 'tmd_invoice_option', 'tmd_option_value' => wp_json_encode($tmd_invoice));
					$wpdb->insert($pos_table,$pos_invoice_data);	
				}
			}
		}

		/**
		 * Tmd pos data insertion
		 *
		 * @package tmd pos payment
		 * @return $pospayment
		 */
		function save_payment_tab(){

			global $wpdb;
			$pos_table     = $wpdb->prefix . "tmd_pos";
			$payment_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_payment_option'");
			
			if( isset($_POST['tmd_pos_pay_submit'] ) ){

				$tmd_pos_gateway = !empty($_POST['tmd_pos_gateway']) ? $_POST['tmd_pos_gateway'] : null;
				$tmd_payment     = array('tmd_pos_gateway' 	=>	sanitize_text_field( $tmd_pos_gateway ) );

				if(!empty($payment_datas) && $payment_datas->tmd_option == 'tmd_payment_option'){
					$pos_payment_data = array('tmd_option' => 'tmd_payment_option', 'tmd_option_value' => wp_json_encode($tmd_payment));
					$wpdb->update( $pos_table, $pos_payment_data, array('tmd_option' => 'tmd_payment_option') );
				} 
				else {
					$pos_payment_data = array('tmd_option' => 'tmd_payment_option', 'tmd_option_value' => wp_json_encode($tmd_payment));
					$wpdb->insert($pos_table, $pos_payment_data);	
				}	
			}
		}
	}
	
	new Tmdpos_Save_Data;
}