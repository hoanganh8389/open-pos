<?php

defined('ABSPATH') || exit;

final class TGS_POS_Ajax_Stock_Report
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_stock_report', [__CLASS__, 'get_report']);
        add_action('wp_ajax_tgs_pos_stock_moved_skus', [__CLASS__, 'moved_skus']);
    }

    /**
     * Nút "Kiểm đặc biệt": các mã có phát sinh ở sổ kho trong kỳ (mặc định hôm nay).
     * Cùng cách phân loại với màn "Sổ kho theo mặt hàng".
     */
    public static function moved_skus()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }
        if (!class_exists('TGS_POS_BCTK_Sales_Service') || !method_exists('TGS_POS_BCTK_Sales_Service', 'moved_skus')) {
            wp_send_json_error(['message' => 'Chưa nạp được dữ liệu sổ kho.']);
        }
        $today = current_time('Y-m-d');
        $from = sanitize_text_field(wp_unslash($_POST['from'] ?? $today));
        $to = sanitize_text_field(wp_unslash($_POST['to'] ?? $today));
        wp_send_json_success([
            'from'  => $from,
            'to'    => $to,
            'items' => (object) TGS_POS_BCTK_Sales_Service::moved_skus($from, $to),
        ]);
    }

    public static function get_report()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }

        $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
        $rows = TGS_POS_Stock_Report_Service::get_rows(get_current_blog_id(), $search);
        wp_send_json_success([
            'rows' => $rows,
            'shop' => get_bloginfo('name'),
        ]);
    }
}

TGS_POS_Ajax_Stock_Report::init();
