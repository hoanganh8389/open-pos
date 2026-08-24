<?php

/**
 * TGS POS Activity Hook
 *
 * Hook vào các AJAX endpoints để log hoạt động
 *
 * @package tgs_pos
 * @subpackage Includes
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Activity_Hook
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // Hook vào các AJAX actions
        add_action('wp_login', [__CLASS__, 'log_user_login'], 10, 2);
        add_action('wp_logout', [__CLASS__, 'log_user_logout']);

        // Hook sau khi các AJAX handlers chạy
        add_action('wp_ajax_tgs_pos_save_order', [__CLASS__, 'log_save_order'], 1);
        add_action('wp_ajax_tgs_pos_save_customer', [__CLASS__, 'log_save_customer'], 1);
        add_action('wp_ajax_tgs_pos_search_customer', [__CLASS__, 'log_search_customer'], 1);
        add_action('wp_ajax_tgs_pos_mark_order_printed', [__CLASS__, 'log_mark_order_printed'], 1);
        add_action('wp_ajax_tgs_pos_get_dashboard_stats', [__CLASS__, 'log_dashboard_view'], 1);
        add_action('wp_ajax_tgs_pos_export_orders', [__CLASS__, 'log_export_orders'], 1);
        add_action('wp_ajax_tgs_pos_save_receipt_settings', [__CLASS__, 'log_receipt_settings'], 1);
        add_action('wp_ajax_tgs_pos_save_theme_color', [__CLASS__, 'log_theme_color'], 1);

        // Return handlers
        add_action('wp_ajax_tgs_pos_save_return', [__CLASS__, 'log_return_create'], 1);
        add_action('wp_ajax_tgs_pos_update_return', [__CLASS__, 'log_return_update'], 1);

        // Transfer handlers
        add_action('wp_ajax_tgs_pos_save_transfer', [__CLASS__, 'log_transfer_create'], 1);
        add_action('wp_ajax_tgs_pos_update_transfer', [__CLASS__, 'log_transfer_update'], 1);

        // PO Request handlers
        add_action('wp_ajax_tgs_pos_save_po_request', [__CLASS__, 'log_po_request_create'], 1);
        add_action('wp_ajax_tgs_pos_update_po_request', [__CLASS__, 'log_po_request_update'], 1);

        // Internal Transfer handlers
        add_action('wp_ajax_tgs_pos_save_internal_transfer', [__CLASS__, 'log_internal_transfer_create'], 1);
        add_action('wp_ajax_tgs_pos_update_internal_transfer', [__CLASS__, 'log_internal_transfer_update'], 1);

        // Stock Max handlers
        add_action('wp_ajax_tgs_pos_stock_max_export', [__CLASS__, 'log_stock_max_export'], 1);

        // Product search
        /*
         * TÌM SẢN PHẨM GHI Ở TRÌNH DUYỆT, KHÔNG GHI Ở ĐÂY NỮA.
         *
         * Hook cũ nằm ở đây nhưng gần như không bao giờ chạy: màn bán hàng đã
         * chuyển sang tìm trong RAM (pos-product-simple-search), chỉ hỏi server
         * khi trong RAM không có. Mà nó lại đọc $_POST['search'] trong khi JS
         * gửi lên 'query' — nên dòng log nào ghi được cũng chỉ có từ khoá rỗng.
         *
         * Nay trình duyệt tự gom rồi gửi theo lô, xem
         * assets/js/pos-activity-beacon.js. Để lại hook ở đây sẽ ghi trùng.
         */

        // Mở lại đơn cũ để xem bill — chạy sẵn qua server nên hook thẳng, không tốn thêm gì
        add_action('wp_ajax_tgs_pos_get_order_detail', [__CLASS__, 'log_order_reopen'], 1);
    }

    /**
     * Log user login
     */
    public static function log_user_login($user_login, $user)
    {
        // Log tất cả login (bỏ điều kiện DOING_AJAX và is_admin)
        $logger = TGS_POS_Activity_Logger::instance();
        $logger->log('user_login', [
            'user_login' => $user_login,
            'roles' => $user->roles,
        ], $user->ID);
    }

    /**
     * Log user logout
     */
    public static function log_user_logout()
    {
        $logger = TGS_POS_Activity_Logger::instance();
        $logger->log('user_logout', []);
    }

    /**
     * Log save order (hook vào đầu AJAX)
     */
    public static function log_save_order()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $order_data = [
            'cart_items' => isset($_POST['items']) ? count(json_decode(stripslashes($_POST['items']), true)) : 0,
            'total' => isset($_POST['total']) ? floatval($_POST['total']) : 0,
            'payment_method' => isset($_POST['payment_method']) ? sanitize_text_field($_POST['payment_method']) : '',
            'customer_id' => isset($_POST['customer_id']) ? intval($_POST['customer_id']) : 0,
        ];

        $logger->log('order_create', $order_data);
    }

    /**
     * Log save customer
     */
    public static function log_save_customer()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $customer_data = [
            'customer_name' => isset($_POST['customer_name']) ? sanitize_text_field($_POST['customer_name']) : '',
            'customer_phone' => isset($_POST['customer_phone']) ? sanitize_text_field($_POST['customer_phone']) : '',
        ];

        $logger->log('customer_create', $customer_data);
    }

    /**
     * Log search customer
     */
    public static function log_search_customer()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $search_data = [
            'search_term' => isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '',
        ];

        $logger->log('customer_search', $search_data);
    }

    /**
     * Log mark order printed
     */
    public static function log_mark_order_printed()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $print_data = [
            'order_id' => isset($_POST['order_id']) ? intval($_POST['order_id']) : 0,
        ];

        $logger->log('order_print', $print_data);
    }

    /**
     * Log dashboard view
     */
    public static function log_dashboard_view()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $dashboard_data = [
            'date_from' => isset($_POST['date_from']) ? sanitize_text_field($_POST['date_from']) : '',
            'date_to' => isset($_POST['date_to']) ? sanitize_text_field($_POST['date_to']) : '',
        ];

        $logger->log('dashboard_view', $dashboard_data);
    }

    /**
     * Log export orders
     */
    public static function log_export_orders()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $export_data = [
            'date_from' => isset($_POST['date_from']) ? sanitize_text_field($_POST['date_from']) : '',
            'date_to' => isset($_POST['date_to']) ? sanitize_text_field($_POST['date_to']) : '',
            'format' => 'excel',
        ];

        $logger->log('report_export', $export_data);
    }

    /**
     * Log receipt settings update
     */
    public static function log_receipt_settings()
    {
        $logger = TGS_POS_Activity_Logger::instance();
        $logger->log('receipt_settings_update', []);
    }

    /**
     * Log theme color update
     */
    public static function log_theme_color()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $color_data = [
            'color' => isset($_POST['color']) ? sanitize_text_field($_POST['color']) : '',
        ];

        $logger->log('theme_color_update', $color_data);
    }

    /**
     * Log return create
     */
    public static function log_return_create()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $return_data = [
            'order_id' => isset($_POST['order_id']) ? intval($_POST['order_id']) : 0,
            'items_count' => isset($_POST['items']) ? count(json_decode(stripslashes($_POST['items']), true)) : 0,
        ];

        $logger->log('return_create', $return_data);
    }

    /**
     * Log return update
     */
    public static function log_return_update()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $return_data = [
            'return_id' => isset($_POST['return_id']) ? intval($_POST['return_id']) : 0,
        ];

        $logger->log('return_update', $return_data);
    }

    /**
     * Log transfer create
     */
    public static function log_transfer_create()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $transfer_data = [
            'items_count' => isset($_POST['items']) ? count(json_decode(stripslashes($_POST['items']), true)) : 0,
        ];

        $logger->log('transfer_create', $transfer_data);
    }

    /**
     * Log transfer update
     */
    public static function log_transfer_update()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $transfer_data = [
            'transfer_id' => isset($_POST['transfer_id']) ? intval($_POST['transfer_id']) : 0,
        ];

        $logger->log('transfer_update', $transfer_data);
    }

    /**
     * Log PO request create
     */
    public static function log_po_request_create()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $po_data = [
            'items_count' => isset($_POST['items']) ? count(json_decode(stripslashes($_POST['items']), true)) : 0,
        ];

        $logger->log('po_request_create', $po_data);
    }

    /**
     * Log PO request update
     */
    public static function log_po_request_update()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $po_data = [
            'po_id' => isset($_POST['po_id']) ? intval($_POST['po_id']) : 0,
        ];

        $logger->log('po_request_update', $po_data);
    }

    /**
     * Log internal transfer create
     */
    public static function log_internal_transfer_create()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $transfer_data = [
            'items_count' => isset($_POST['items']) ? count(json_decode(stripslashes($_POST['items']), true)) : 0,
        ];

        $logger->log('internal_transfer_create', $transfer_data);
    }

    /**
     * Log internal transfer update
     */
    public static function log_internal_transfer_update()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $transfer_data = [
            'transfer_id' => isset($_POST['transfer_id']) ? intval($_POST['transfer_id']) : 0,
        ];

        $logger->log('internal_transfer_update', $transfer_data);
    }

    /**
     * Log stock max export
     */
    public static function log_stock_max_export()
    {
        $logger = TGS_POS_Activity_Logger::instance();
        $logger->log('stock_max_export', []);
    }

    /**
     * Nhân viên bấm lại vào một đơn cũ để xem bill.
     *
     * Hook thẳng vào AJAX lấy chi tiết đơn: đường này vốn đã phải gọi server,
     * nên ghi thêm một dòng log không làm chậm thêm gì cả.
     */
    public static function log_order_reopen()
    {
        $logger = TGS_POS_Activity_Logger::instance();

        $logger->log('order_reopen', [
            'order_id' => isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0,
            'source' => 'server',
        ]);
    }
}

// Initialize hooks
add_action('init', ['TGS_POS_Activity_Hook', 'init'], 20);
