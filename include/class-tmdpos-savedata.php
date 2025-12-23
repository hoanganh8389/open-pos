<?php
/**
 * Tmd pos data insertion
 *
 * @package tmd pos general
 * @return $posgeneral,
 */

defined('ABSPATH') || exit;

if (!class_exists('Tmdpos_Save_Data')) {

	class Tmdpos_Save_Data
	{

		public function __construct()
		{
			// Register handlers for admin-post actions
			add_action('admin_post_save_tmd_pos_general', array($this, 'save_general_tab'));
			add_action('admin_post_save_tmd_pos_checkout', array($this, 'save_checkout_tab'));
			add_action('admin_post_save_tmd_pos_stock', array($this, 'save_stock_tab'));
			add_action('admin_post_save_tmd_pos_invoice', array($this, 'save_invoice_tab'));
			add_action('admin_post_save_tmd_pos_payment', array($this, 'save_payment_tab'));
			add_action('admin_post_save_tmd_pos_bank_settings', array($this, 'save_bank_settings_tab'));
		}

		public function save_general_tab()
		{
			#back_trace('NOTICE', 'SAVE GENERAL TAB');
			global $wpdb;
			$pos_table = $wpdb->prefix . "tmd_pos";
			$generaldata = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");

			// Optional: Kiểm tra nonce nếu có
			// check_admin_referer('tmd_pos_general'); 

			$categories = !empty($_POST['category_list']) ? $_POST['category_list'] : null;
			$pos_layout = !empty($_POST['pos_layout']) ? $_POST['pos_layout'] : null;
			$cat_image_status = !empty($_POST['cat_image_status']) ? $_POST['cat_image_status'] : null;

			$data = array(
				'_pos_categories' => $categories,
				'_pos_layout' => $pos_layout,
				'cat_image_status' => $cat_image_status,
			);
			if (!empty($generaldata) && $generaldata->tmd_option == 'tmd_general_option') {
				$pos_general_data = array('tmd_option_value' => wp_json_encode($data));
				$wpdb->update($pos_table, $pos_general_data, array('tmd_option' => 'tmd_general_option'));
			} else {
				$pos_general_data = array(
					'tmd_option' => 'tmd_general_option',
					'tmd_option_value' => wp_json_encode($data)
				);
				$wpdb->insert($pos_table, $pos_general_data);
			}
			wp_redirect(admin_url('admin.php?page=bizgpt-tmd-pos&tab=posgeneral&saved=1'));
			exit;
		}

		public function save_checkout_tab()
		{

			global $wpdb;
			$pos_table = $wpdb->prefix . "tmd_pos";
			$checkoutdata = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_checkout_option'");

			$mailtoadmin = !empty($_POST['order_mail_admin']) ? $_POST['order_mail_admin'] : null;
			$mailtocustomer = !empty($_POST['order_mail_customer']) ? $_POST['order_mail_customer'] : null;
			$orderstatus = !empty($_POST['pos_order_status']) ? $_POST['pos_order_status'] : null;

			$data = array(
				'_order_mail_admin' => sanitize_text_field($mailtoadmin),
				'_order_mail_customer' => sanitize_text_field($mailtocustomer),
				'_order_status' => sanitize_text_field($orderstatus),
			);

			if (!empty($checkoutdata) && $checkoutdata->tmd_option == 'tmd_checkout_option') {
				$pos_checkout_data = array('tmd_option_value' => wp_json_encode($data));
				$wpdb->update($pos_table, $pos_checkout_data, array('tmd_option' => 'tmd_checkout_option'));
			} else {
				$pos_checkout_data = array(
					'tmd_option' => 'tmd_checkout_option',
					'tmd_option_value' => wp_json_encode($data)
				);
				$wpdb->insert($pos_table, $pos_checkout_data);
			}
			wp_redirect(admin_url('admin.php?page=bizgpt-tmd-pos&tab=checkout&saved=1'));
			exit;
		}

		public function save_stock_tab()
		{

			global $wpdb;
			$pos_table = $wpdb->prefix . "tmd_pos";
			$stock_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_stock_option'");

			$status = !empty($_POST['product_status']) ? $_POST['product_status'] : null;
			$data = array('product_status' => sanitize_text_field($status));

			if (!empty($stock_datas) && $stock_datas->tmd_option == 'tmd_stock_option') {
				$pos_stock_data = array('tmd_option_value' => wp_json_encode($data));
				$wpdb->update($pos_table, $pos_stock_data, array('tmd_option' => 'tmd_stock_option'));
			} else {
				$pos_stock_data = array(
					'tmd_option' => 'tmd_stock_option',
					'tmd_option_value' => wp_json_encode($data)
				);
				$wpdb->insert($pos_table, $pos_stock_data);
			}
			wp_redirect(admin_url('admin.php?page=bizgpt-tmd-pos&tab=tmdstock&saved=1'));
			exit;
		}

		public function save_invoice_tab()
		{

			global $wpdb;
			$pos_table = $wpdb->prefix . "tmd_pos";
			$invoice_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_invoice_option'");

			$tmd_invoice = array(
				'reciept_logo' => sanitize_text_field(!empty($_POST['reciept_logo']) ? $_POST['reciept_logo'] : null),
				'logo_size_height' => sanitize_text_field(!empty($_POST['logo_size_height']) ? $_POST['logo_size_height'] : null),
				'logo_size_width' => sanitize_text_field(!empty($_POST['logo_size_width']) ? $_POST['logo_size_width'] : null),
				'reciept_formate' => sanitize_text_field(!empty($_POST['reciept_formate']) ? $_POST['reciept_formate'] : null),
				'reciept_width' => sanitize_text_field(!empty($_POST['reciept_width']) ? $_POST['reciept_width'] : null),
				'show_logo' => sanitize_text_field(!empty($_POST['show_logo']) ? $_POST['show_logo'] : null),
				'show_store_name' => sanitize_text_field(!empty($_POST['show_store_name']) ? $_POST['show_store_name'] : null),
				'show_store_address' => sanitize_text_field(!empty($_POST['show_store_address']) ? $_POST['show_store_address'] : null),
				'show_store_phone' => sanitize_text_field(!empty($_POST['show_store_phone']) ? $_POST['show_store_phone'] : null),
				'show_order_date' => sanitize_text_field(!empty($_POST['show_order_date']) ? $_POST['show_order_date'] : null),
				'show_invoice_number' => sanitize_text_field(!empty($_POST['show_invoice_number']) ? $_POST['show_invoice_number'] : null),
				'show_cashier_name' => sanitize_text_field(!empty($_POST['show_cashier_name']) ? $_POST['show_cashier_name'] : null),
				'show_customer_name' => sanitize_text_field(!empty($_POST['show_customer_name']) ? $_POST['show_customer_name'] : null),
				'show_shipping_address' => sanitize_text_field(!empty($_POST['show_shipping_address']) ? $_POST['show_shipping_address'] : null),
				'show_shipping_mode' => sanitize_text_field(!empty($_POST['show_shipping_mode']) ? $_POST['show_shipping_mode'] : null),
				'show_Payment_mode' => sanitize_text_field(!empty($_POST['show_Payment_mode']) ? $_POST['show_Payment_mode'] : null),
				'show_changes' => sanitize_text_field(!empty($_POST['show_changes']) ? $_POST['show_changes'] : null),
				'invoice_extra_info' => sanitize_text_field(!empty($_POST['invoice_extra_info']) ? $_POST['invoice_extra_info'] : null),
				'invoice_thanks_msg' => sanitize_text_field(!empty($_POST['invoice_thanks_msg']) ? $_POST['invoice_thanks_msg'] : null),
			);

			if (!empty($invoice_datas) && $invoice_datas->tmd_option == 'tmd_invoice_option') {
				$pos_invoice_data = array('tmd_option_value' => wp_json_encode($tmd_invoice));
				$wpdb->update($pos_table, $pos_invoice_data, array('tmd_option' => 'tmd_invoice_option'));
			} else {
				$pos_invoice_data = array(
					'tmd_option' => 'tmd_invoice_option',
					'tmd_option_value' => wp_json_encode($tmd_invoice)
				);
				$wpdb->insert($pos_table, $pos_invoice_data);
			}
			wp_redirect(admin_url('admin.php?page=bizgpt-tmd-pos&tab=invoice&saved=1'));
			exit;
		}

		public function save_payment_tab()
		{

			global $wpdb;
			$pos_table = $wpdb->prefix . "tmd_pos";
			$payment_datas = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_payment_option'");

			$tmd_pos_gateway = !empty($_POST['tmd_pos_gateway']) ? $_POST['tmd_pos_gateway'] : null;
			$tmd_payment = array('tmd_pos_gateway' => sanitize_text_field($tmd_pos_gateway));

			if (!empty($payment_datas) && $payment_datas->tmd_option == 'tmd_payment_option') {
				$pos_payment_data = array('tmd_option_value' => wp_json_encode($tmd_payment));
				$wpdb->update($pos_table, $pos_payment_data, array('tmd_option' => 'tmd_payment_option'));
			} else {
				$pos_payment_data = array(
					'tmd_option' => 'tmd_payment_option',
					'tmd_option_value' => wp_json_encode($tmd_payment)
				);
				$wpdb->insert($pos_table, $pos_payment_data);
			}
			wp_redirect(admin_url('admin.php?page=bizgpt-tmd-pos&tab=payment&saved=1'));
			exit;
		}

		public function save_bank_settings_tab()
		{

			global $wpdb;
			$pos_table = $wpdb->prefix . "tmd_pos";
			$bank_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_bank_settings'");

			$bank_id = !empty($_POST['tmd_bank_id']) ? sanitize_text_field($_POST['tmd_bank_id']) : '';
			$account_no = !empty($_POST['tmd_account_no']) ? sanitize_text_field($_POST['tmd_account_no']) : '';
			$account_name = !empty($_POST['tmd_account_name']) ? sanitize_text_field($_POST['tmd_account_name']) : '';

			$tmd_bank = array(
				'bank_id' => $bank_id,
				'account_no' => $account_no,
				'account_name' => $account_name
			);

			if (!empty($bank_data) && $bank_data->tmd_option == 'tmd_bank_settings') {
				$pos_bank_data = array('tmd_option_value' => wp_json_encode($tmd_bank));
				$wpdb->update($pos_table, $pos_bank_data, array('tmd_option' => 'tmd_bank_settings'));
			} else {
				$pos_bank_data = array(
					'tmd_option' => 'tmd_bank_settings',
					'tmd_option_value' => wp_json_encode($tmd_bank)
				);
				$wpdb->insert($pos_table, $pos_bank_data);
			}
			wp_redirect(admin_url('admin.php?page=bizgpt-tmd-pos&tab=bankqr&saved=1'));
			exit;
		}
	}

	new Tmdpos_Save_Data;

}