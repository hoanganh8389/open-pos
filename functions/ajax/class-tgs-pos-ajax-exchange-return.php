<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Exchange_Return_Service')) {
    $service_file = dirname(__DIR__) . '/class-tgs-pos-exchange-return-service.php';
    if (file_exists($service_file)) {
        require_once $service_file;
    }
}

class TGS_POS_Ajax_Exchange_Return
{
    private static function bootstrap_requested_blog_context()
    {
        if (!is_multisite()) {
            return;
        }

        $requested_blog_id = (int) ($_REQUEST['blog_id'] ?? 0);
        if ($requested_blog_id <= 0 || $requested_blog_id === get_current_blog_id()) {
            return;
        }

        if (TGS_POS_Site::details($requested_blog_id)) {
            TGS_POS_Site::switch_to($requested_blog_id);
        }
    }

    private static function current_user_can_access_pos()
    {
        if (class_exists('TGS_POS_Permission')) {
            return TGS_POS_Permission::current_user_can_use_pos();
        }

        return is_user_logged_in() && current_user_can('read');
    }

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_exchange_list_customer_orders', [__CLASS__, 'list_customer_orders']);
        add_action('wp_ajax_tgs_pos_exchange_prepare_sale', [__CLASS__, 'prepare_sale']);
        add_action('wp_ajax_tgs_pos_exchange_commit', [__CLASS__, 'commit']);
    }

    public static function list_customer_orders()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        $customer_id = (int) ($_POST['customer_id'] ?? 0);
        $result = TGS_POS_Exchange_Return_Service::list_customer_orders($customer_id);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }

    public static function prepare_sale()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        $sale_ledger_id = (int) ($_POST['sale_ledger_id'] ?? 0);
        $result = TGS_POS_Exchange_Return_Service::prepare_sale($sale_ledger_id);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }

    public static function commit()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        $payload = [
            'sale_ledger_id' => (int) ($_POST['sale_ledger_id'] ?? 0),
            'export_ledger_id' => (int) ($_POST['export_ledger_id'] ?? 0),
            'return_items' => json_decode(stripslashes($_POST['return_items'] ?? '[]'), true),
            'reason' => sanitize_textarea_field($_POST['reason'] ?? ''),
            'payment_method' => sanitize_text_field($_POST['payment_method'] ?? 'cash'),
            'replacement_products' => json_decode(stripslashes($_POST['replacement_products'] ?? '[]'), true),
            'replacement_total' => (float) ($_POST['replacement_total'] ?? 0),
            'replacement_sale_code' => sanitize_text_field($_POST['replacement_sale_code'] ?? ''),
            'replacement_note' => sanitize_textarea_field($_POST['replacement_note'] ?? ''),
            'applied_promotions' => json_decode(stripslashes($_POST['applied_promotions'] ?? '[]'), true),
            'split_payments' => json_decode(stripslashes($_POST['split_payments'] ?? '[]'), true),
            'discount' => (float) ($_POST['discount'] ?? 0),
            'customer_cash_given' => (float) ($_POST['customer_cash_given'] ?? 0),
            'idempotency_key' => sanitize_text_field($_POST['idempotency_key'] ?? ''),
            'customer' => [
                'id' => (int) ($_POST['customer_id'] ?? 0),
                'tgs_person_id' => (int) ($_POST['tgs_person_id'] ?? 0),
                'name' => sanitize_text_field($_POST['customer_name'] ?? ''),
                'phone' => sanitize_text_field($_POST['customer_phone'] ?? ''),
                'email' => sanitize_email($_POST['customer_email'] ?? ''),
                'address' => sanitize_text_field($_POST['customer_address'] ?? ''),
            ],
        ];

        $result = TGS_POS_Exchange_Return_Service::commit_exchange($payload);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        if (class_exists('TGS_POS_Ajax_Order')) {
            TGS_POS_Ajax_Order::invalidate_dashboard_cache();
        }

        wp_send_json_success($result);
    }
}

TGS_POS_Ajax_Exchange_Return::init();
