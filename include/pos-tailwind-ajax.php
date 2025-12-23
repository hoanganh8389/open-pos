<?php
/**
 * POS Tailwind AJAX Handlers
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 */

defined('ABSPATH') || exit;

/**
 * Search customer by phone number or name (returns list)
 */
add_action('wp_ajax_tmd_pos_search_customer', 'tmd_pos_search_customer');
function tmd_pos_search_customer()
{
    check_ajax_referer('tmd_pos_nonce', 'nonce');

    global $wpdb;
    $query = sanitize_text_field($_POST['query'] ?? '');

    if (empty($query) || strlen($query) < 2) {
        wp_send_json_success([]);
    }

    $results = [];

    // Search in tmd_pos_customers table (uses TMDPOS_POS_CUSTOMER constant)
    $customer_table = $wpdb->prefix . 'tmd_pos_customers';
    $customers = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $customer_table WHERE customer_phone LIKE %s OR customer_name LIKE %s LIMIT 10",
        '%' . $query . '%',
        '%' . $query . '%'
    ));

    foreach ($customers as $customer) {
        $results[] = [
            'id' => $customer->customer_id,
            'name' => $customer->customer_name ?: 'Khách hàng',
            'phone' => $customer->customer_phone,
            'address' => $customer->customer_address_1 ?? '',
            'email' => $customer->customer_email ?? ''
        ];
    }

    // Also search in WP users by phone or name
    $users_by_phone = get_users([
        'meta_key' => 'billing_phone',
        'meta_value' => $query,
        'meta_compare' => 'LIKE',
        'number' => 5
    ]);

    foreach ($users_by_phone as $user) {
        $exists = false;
        $phone = get_user_meta($user->ID, 'billing_phone', true);
        foreach ($results as $r) {
            if ($r['phone'] === $phone) {
                $exists = true;
                break;
            }
        }
        if (!$exists) {
            $results[] = [
                'id' => 'wp_' . $user->ID,
                'name' => $user->display_name,
                'phone' => $phone,
                'address' => get_user_meta($user->ID, 'billing_address_1', true),
                'email' => $user->user_email,
                'is_wp_user' => true
            ];
        }
    }

    // Search by display name
    $users_by_name = get_users([
        'search' => '*' . $query . '*',
        'search_columns' => ['display_name'],
        'number' => 5
    ]);

    foreach ($users_by_name as $user) {
        $phone = get_user_meta($user->ID, 'billing_phone', true);
        $exists = false;
        foreach ($results as $r) {
            if (isset($r['is_wp_user']) && $r['id'] === 'wp_' . $user->ID) {
                $exists = true;
                break;
            }
        }
        if (!$exists && $phone) {
            $results[] = [
                'id' => 'wp_' . $user->ID,
                'name' => $user->display_name,
                'phone' => $phone,
                'address' => get_user_meta($user->ID, 'billing_address_1', true),
                'email' => $user->user_email,
                'is_wp_user' => true
            ];
        }
    }

    wp_send_json_success(array_slice($results, 0, 10));
}

/**
 * Save new customer
 */
add_action('wp_ajax_tmd_pos_save_customer', 'tmd_pos_save_customer');
function tmd_pos_save_customer()
{
    check_ajax_referer('tmd_pos_nonce', 'nonce');

    global $wpdb;

    $phone = sanitize_text_field($_POST['phone'] ?? '');
    $name = sanitize_text_field($_POST['name'] ?? '');
    $address = sanitize_text_field($_POST['address'] ?? '');
    $email = sanitize_email($_POST['email'] ?? '');
    $note = sanitize_textarea_field($_POST['note'] ?? '');

    if (empty($phone)) {
        wp_send_json_error(['message' => 'Số điện thoại là bắt buộc']);
    }

    $customer_table = $wpdb->prefix . 'tmd_pos_customers';

    // Check if phone already exists
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT customer_id FROM $customer_table WHERE customer_phone = %s",
        $phone
    ));

    if ($existing) {
        // Update existing
        $wpdb->update(
            $customer_table,
            [
                'customer_name' => $name,
                'customer_address_1' => $address,
                'customer_email' => $email,
                'order_note' => $note
            ],
            ['customer_id' => $existing]
        );
        $customer_id = $existing;
    } else {
        // Insert new
        $wpdb->insert(
            $customer_table,
            [
                'customer_name' => $name ?: 'Khách hàng',
                'customer_phone' => $phone,
                'customer_address_1' => $address,
                'customer_email' => $email,
                'order_note' => $note
            ]
        );
        $customer_id = $wpdb->insert_id;
    }

    wp_send_json_success([
        'id' => $customer_id,
        'name' => $name ?: 'Khách hàng',
        'phone' => $phone,
        'address' => $address,
        'email' => $email
    ]);
}

/**
 * Save order from new POS layout
 */
add_action('wp_ajax_tmd_pos_save_order', 'tmd_pos_save_order_new');
function tmd_pos_save_order_new()
{
    check_ajax_referer('tmd_pos_nonce', 'nonce');

    global $wpdb;

    $items = json_decode(stripslashes($_POST['items'] ?? '[]'), true);
    $total = floatval($_POST['total'] ?? 0);
    $payment_method = sanitize_text_field($_POST['payment_method'] ?? 'cash');
    $cash = floatval($_POST['cash'] ?? 0);
    $change = floatval($_POST['change'] ?? 0);
    $receipt_no = sanitize_text_field($_POST['receipt_no'] ?? '');
    $customer_id = sanitize_text_field($_POST['customer_id'] ?? '');
    $customer_phone = sanitize_text_field($_POST['customer_phone'] ?? '');

    if (empty($items)) {
        wp_send_json_error(['message' => 'Không có sản phẩm']);
    }

    // Create WooCommerce order
    $order = wc_create_order();
    $pos_order_id = $order->get_id();

    // Add products
    foreach ($items as $item) {
        $product = wc_get_product($item['productId']);
        if ($product) {
            $order->add_product($product, $item['qty']);

            // Reduce stock
            $current_stock = $product->get_stock_quantity();
            if ($current_stock !== null) {
                $product->set_stock_quantity($current_stock - $item['qty']);
                $product->save();
            }
        }
    }

    // Payment method mapping
    $payment_methods = [
        'cash' => 'cod',
        'transfer' => 'bacs',
        'card' => 'cheque'
    ];

    $payment_gateways = WC()->payment_gateways->payment_gateways();
    $gateway_id = $payment_methods[$payment_method] ?? 'cod';
    if (isset($payment_gateways[$gateway_id])) {
        $order->set_payment_method($payment_gateways[$gateway_id]);
    }

    // Set customer info
    $customer_table = $wpdb->prefix . 'tmd_pos_customers';

    // Handle both POS customers and WP users
    if (strpos($customer_id, 'wp_') === 0) {
        $wp_user_id = intval(str_replace('wp_', '', $customer_id));
        $order->set_customer_id($wp_user_id);
    } elseif ($customer_id) {
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $customer_table WHERE customer_id = %d",
            intval($customer_id)
        ));

        if ($customer) {
            $order->set_address([
                'first_name' => $customer->customer_name,
                'phone' => $customer->customer_phone,
                'address_1' => $customer->customer_address_1 ?? '',
                'email' => $customer->customer_email ?? ''
            ], 'billing');
        }
    } elseif ($customer_phone) {
        $order->set_address([
            'first_name' => 'Khách lẻ',
            'phone' => $customer_phone
        ], 'billing');
    } else {
        $order->set_address([
            'first_name' => 'POS Order'
        ], 'billing');
    }

    $order->set_created_via('pos_tailwind');
    $order->add_order_note('Đơn hàng từ POS - ' . $receipt_no);

    $order->calculate_totals();
    $order->update_status('completed');
    $order->save();

    // Save to POS order table
    $tmd_pos_order = $wpdb->prefix . 'tmd_pos_order';
    $current_user = wp_get_current_user();

    $order_data = [
        'payment_method' => $payment_method,
        'cash_received' => $cash,
        'change_given' => $change,
        'receipt_no' => $receipt_no,
        'cashier' => $current_user->display_name
    ];

    $wpdb->insert($tmd_pos_order, [
        'customer_id' => is_numeric($customer_id) ? intval($customer_id) : 0,
        'order_meta' => $pos_order_id,
        'order_value' => wp_json_encode($order_data)
    ]);

    wp_send_json_success([
        'order_id' => $pos_order_id,
        'message' => 'Đã tạo đơn hàng thành công'
    ]);
}

/**
 * Save bank settings
 */
add_action('wp_ajax_tmd_pos_save_bank_settings', 'tmd_pos_save_bank_settings');
function tmd_pos_save_bank_settings()
{
    check_ajax_referer('tmd_pos_nonce', 'nonce');

    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => 'Không có quyền']);
    }

    global $wpdb;

    $bank_id = sanitize_text_field($_POST['bank_id'] ?? '');
    $account_no = sanitize_text_field($_POST['account_no'] ?? '');
    $account_name = sanitize_text_field($_POST['account_name'] ?? '');

    $pos_table = $wpdb->prefix . 'tmd_pos';

    $settings = json_encode([
        'bank_id' => $bank_id,
        'account_no' => $account_no,
        'account_name' => $account_name
    ]);

    // Check if exists
    $existing = $wpdb->get_var("SELECT id FROM $pos_table WHERE tmd_option = 'tmd_bank_settings'");

    if ($existing) {
        $wpdb->update($pos_table, ['tmd_option_value' => $settings], ['id' => $existing]);
    } else {
        $wpdb->insert($pos_table, [
            'tmd_option' => 'tmd_bank_settings',
            'tmd_option_value' => $settings
        ]);
    }

    wp_send_json_success(['message' => 'Đã lưu cài đặt']);
}

/**
 * Get bank settings
 */
add_action('wp_ajax_tmd_pos_get_bank_settings', 'tmd_pos_get_bank_settings');
function tmd_pos_get_bank_settings()
{
    check_ajax_referer('tmd_pos_nonce', 'nonce');

    global $wpdb;
    $pos_table = $wpdb->prefix . 'tmd_pos';

    $data = $wpdb->get_row("SELECT * FROM $pos_table WHERE tmd_option = 'tmd_bank_settings'");

    if ($data && !empty($data->tmd_option_value)) {
        wp_send_json_success(json_decode($data->tmd_option_value));
    } else {
        wp_send_json_success([
            'bank_id' => '',
            'account_no' => '',
            'account_name' => ''
        ]);
    }
}
