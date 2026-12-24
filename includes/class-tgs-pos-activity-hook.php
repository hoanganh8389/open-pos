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

        // [2026-12-22] SEC-04: gỡ 9 hook ghi nhật ký của action không còn handler (save/update return, transfer,
        // po_request, internal_transfer, stock_max_export — màn PHP cũ đã gỡ): WordPress vẫn nhận các action này chỉ để
        // ghi một dòng nhật ký giả, không nonce, không quyền. Các hook còn lại chỉ ghi khi yêu cầu qua đúng nonce
        // (và quyền, nếu handler có kiểm) mà handler chính kiểm — xem request_passes().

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
     * [2026-12-22] SEC-04: hook ghi nhật ký chạy ở ưu tiên 1, TRƯỚC handler chính. Chỉ ghi khi yêu cầu qua đúng kiểm tra
     * của handler đó (đăng nhập, nonce đúng loại ở đúng trường, quyền nếu handler có kiểm) — không thì yêu cầu giả / CSRF
     * vẫn để lại dòng nhật ký dù handler từ chối. Không chặn, không đổi gì của handler: chỉ quyết định có ghi hay không.
     *
     * @param string   $nonce_action Loại nonce handler kiểm (tmd_pos_nonce / tgs_pos_nonce).
     * @param string   $field        Trường POST chứa nonce.
     * @param string[] $any_caps     Quyền handler đòi (chỉ cần một), rỗng = handler không kiểm quyền.
     */
    public static function request_passes($nonce_action, $field = 'nonce', array $any_caps = [])
    {
        if (!is_user_logged_in()) {
            return false;
        }
        $nonce = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, $nonce_action)) {
            return false;
        }
        if ($any_caps) {
            foreach ($any_caps as $cap) {
                if (current_user_can($cap)) {
                    return true;
                }
            }
            return false;
        }
        return true;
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
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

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
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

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
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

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
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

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
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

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
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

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
        if (!self::request_passes('tgs_pos_nonce', 'tgs_nonce')) {
            return;
        }

        $logger = TGS_POS_Activity_Logger::instance();
        $logger->log('receipt_settings_update', []);
    }

    /**
     * Log theme color update
     */
    public static function log_theme_color()
    {
        if (!self::request_passes('tgs_pos_nonce', 'tgs_nonce', ['manage_options', 'edit_posts'])) {
            return;
        }

        $logger = TGS_POS_Activity_Logger::instance();

        $color_data = [
            'color' => isset($_POST['color']) ? sanitize_text_field($_POST['color']) : '',
        ];

        $logger->log('theme_color_update', $color_data);
    }

    /**
     * Nhân viên bấm lại vào một đơn cũ để xem bill.
     *
     * Hook thẳng vào AJAX lấy chi tiết đơn: đường này vốn đã phải gọi server,
     * nên ghi thêm một dòng log không làm chậm thêm gì cả.
     */
    public static function log_order_reopen()
    {
        if (!self::request_passes('tmd_pos_nonce')) {
            return;
        }

        $logger = TGS_POS_Activity_Logger::instance();

        $logger->log('order_reopen', [
            'order_id' => isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0,
            'source' => 'server',
        ]);
    }
}

// Initialize hooks
add_action('init', ['TGS_POS_Activity_Hook', 'init'], 20);
