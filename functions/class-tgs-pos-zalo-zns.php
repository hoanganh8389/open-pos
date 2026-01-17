<?php
/**
 * Zalo ZNS Integration for TGS POS
 *
 * Handles sending Zalo notification messages when orders are completed
 *
 * @package TGS_POS
 * @since 1.0.2
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class TGS_POS_Zalo_ZNS {

    /**
     * Zalo API endpoint
     */
    private const API_ENDPOINT = 'https://api-fns.fpt.work/api/send-message';

    /**
     * Initialize the Zalo ZNS integration
     */
    public static function init() {
        // Hook into order creation success
        add_action('tgs_shop_sale_created_from_pos', [__CLASS__, 'send_order_notification'], 10, 2);
    }

    /**
     * Send Zalo ZNS notification after order is created
     *
     * @param array $order_data The order data
     * @param array $result The result from TGS shop (contains sale_ledger_id, sale_code)
     */
    public static function send_order_notification($order_data, $result) {
        // Check if ZNS is enabled
        if (!self::is_zns_enabled()) {
            return;
        }

        // Validate customer phone
        $phone = self::format_phone_number($order_data['person_phone'] ?? '');
        if (empty($phone)) {
            error_log('TGS POS Zalo ZNS: No valid phone number for order ' . ($result['sale_code'] ?? 'unknown'));
            return;
        }

        // Get settings
        $app_id = get_option('tgs_pos_zalo_app_id', '');
        $secret_key = get_option('tgs_pos_zalo_secret_key', '');
        $template_id = get_option('tgs_pos_zalo_template_id', '');

        if (empty($app_id) || empty($secret_key) || empty($template_id)) {
            error_log('TGS POS Zalo ZNS: Missing configuration settings');
            return;
        }

        // Prepare template data
        $template_data = [
            'customer_name' => $order_data['person_name'] ?? 'Khách hàng',
            'service_name' => self::get_service_name($order_data),
            'reg_date' => current_time('d/m/Y H:i'),
            'customer_id' => $result['sale_code'] ?? ($order_data['sale_code'] ?? 'N/A')
        ];

        // Send the message
        $response = self::send_zns_message(
            $phone,
            $template_id,
            $template_data,
            $result['sale_code'] ?? uniqid('pos_'),
            $app_id,
            $secret_key
        );

        // Log the result
        if (is_wp_error($response)) {
            error_log('TGS POS Zalo ZNS Error: ' . $response->get_error_message());
        } else {
            error_log('TGS POS Zalo ZNS: Message sent successfully for order ' . ($result['sale_code'] ?? 'unknown'));
        }
    }

    /**
     * Send ZNS message via FPT API
     *
     * @param string $phone Phone number (format: 84xxxxxxxxx)
     * @param string $template_id Template ID
     * @param array $template_data Template data
     * @param string $ref_id Reference ID (order code)
     * @param string $app_id App ID
     * @param string $secret_key Secret key
     * @return array|WP_Error Response array or WP_Error on failure
     */
    private static function send_zns_message($phone, $template_id, $template_data, $ref_id, $app_id, $secret_key) {
        error_log('--- Sending ZNS Message ---');

        $payload = [
            'phone' => $phone,
            'template_id' => $template_id,
            'template_data' => $template_data,
            'ref_id' => $ref_id
        ];

        error_log('Request payload: ' . json_encode($payload, JSON_UNESCAPED_UNICODE));

        $args = [
            'headers' => [
                'app-id' => $app_id,
                'secret-key' => substr($secret_key, 0, 5) . '...', // Log only first 5 chars for security
                'Content-Type' => 'application/json'
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 15,
            'method' => 'POST'
        ];

        error_log('Sending POST request to: ' . self::API_ENDPOINT);
        error_log('Headers (secret masked): ' . json_encode($args['headers']));

        // Restore full secret key for actual request
        $args['headers']['secret-key'] = $secret_key;

        $response = wp_remote_post(self::API_ENDPOINT, $args);

        if (is_wp_error($response)) {
            error_log('WP_Error during request: ' . $response->get_error_message());
            return $response;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        error_log('Response code: ' . $response_code);
        error_log('Response body: ' . $response_body);

        if ($response_code !== 200) {
            error_log('API returned non-200 status code');
            return new WP_Error(
                'zns_api_error',
                sprintf('Zalo ZNS API returned error code %d: %s', $response_code, $response_body)
            );
        }

        $decoded = json_decode($response_body, true);
        error_log('Decoded response: ' . json_encode($decoded, JSON_UNESCAPED_UNICODE));

        return $decoded;
    }

    /**
     * Format phone number to Zalo format (84xxxxxxxxx)
     *
     * @param string $phone Raw phone number
     * @return string Formatted phone number or empty string if invalid
     */
    private static function format_phone_number($phone) {
        // Remove all non-digit characters
        $phone = preg_replace('/[^0-9]/', '', $phone);

        if (empty($phone)) {
            return '';
        }

        // Convert to 84 format
        if (substr($phone, 0, 1) === '0') {
            // Remove leading 0 and add 84
            $phone = '84' . substr($phone, 1);
        } elseif (substr($phone, 0, 2) === '84') {
            // Already in correct format
            $phone = $phone;
        } elseif (substr($phone, 0, 3) === '+84') {
            // Remove +
            $phone = substr($phone, 1);
        } else {
            // Assume it's missing country code
            $phone = '84' . $phone;
        }

        // Validate length (should be 11-12 digits for Vietnam: 84 + 9-10 digits)
        if (strlen($phone) < 11 || strlen($phone) > 12) {
            return '';
        }

        return $phone;
    }

    /**
     * Get service name from order data
     *
     * @param array $order_data Order data
     * @return string Service name/description
     */
    private static function get_service_name($order_data) {
        $products = $order_data['products'] ?? [];

        if (empty($products)) {
            return 'Đơn hàng POS';
        }

        // Get first product name or count of products
        $product_count = count($products);

        if ($product_count === 1) {
            return $products[0]['product_name'] ?? 'Sản phẩm';
        } else {
            return sprintf('Đơn hàng %d sản phẩm', $product_count);
        }
    }

    /**
     * Check if ZNS is enabled
     *
     * @return bool
     */
    private static function is_zns_enabled() {
        return get_option('tgs_pos_zalo_zns_enabled', 'no') === 'yes';
    }

    /**
     * Test ZNS connection
     *
     * @param string $phone Test phone number
     * @return array|WP_Error
     */
    public static function test_connection($phone = '') {
        error_log('=== TGS POS Zalo ZNS Test Connection Started ===');

        $app_id = get_option('tgs_pos_zalo_app_id', '');
        $secret_key = get_option('tgs_pos_zalo_secret_key', '');
        $template_id = get_option('tgs_pos_zalo_template_id', '');

        error_log('Config loaded - App ID: ' . ($app_id ? 'SET' : 'EMPTY') . ', Secret Key: ' . ($secret_key ? 'SET' : 'EMPTY') . ', Template ID: ' . ($template_id ? $template_id : 'EMPTY'));

        if (empty($app_id) || empty($secret_key) || empty($template_id)) {
            error_log('ERROR: Missing configuration');
            return new WP_Error('missing_config', 'Thiếu thông tin cấu hình');
        }

        if (empty($phone)) {
            $phone = '84987654321'; // Default test number
            error_log('Using default test phone: ' . $phone);
        } else {
            error_log('Test phone provided: ' . $phone);
        }

        $phone = self::format_phone_number($phone);
        error_log('Phone after formatting: ' . ($phone ? $phone : 'INVALID'));

        if (empty($phone)) {
            error_log('ERROR: Invalid phone number after formatting');
            return new WP_Error('invalid_phone', 'Số điện thoại không hợp lệ');
        }

        $template_data = [
            'customer_name' => 'Test Customer',
            'service_name' => 'Test Service',
            'reg_date' => current_time('d/m/Y H:i'),
            'customer_id' => 'TEST-' . time()
        ];

        error_log('Template data: ' . json_encode($template_data, JSON_UNESCAPED_UNICODE));

        $result = self::send_zns_message(
            $phone,
            $template_id,
            $template_data,
            'test_' . time(),
            $app_id,
            $secret_key
        );

        if (is_wp_error($result)) {
            error_log('ERROR: ' . $result->get_error_message());
        } else {
            error_log('SUCCESS: Response - ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        }

        error_log('=== TGS POS Zalo ZNS Test Connection Ended ===');

        return $result;
    }
}

// Initialize the Zalo ZNS integration
TGS_POS_Zalo_ZNS::init();
