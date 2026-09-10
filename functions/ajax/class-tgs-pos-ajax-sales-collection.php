<?php

defined('ABSPATH') || exit;

final class TGS_POS_Ajax_Sales_Collection
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_sales_collection_report', [__CLASS__, 'report']);
    }

    public static function report()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }

        $from = sanitize_text_field(wp_unslash($_POST['from'] ?? ''));
        $to = sanitize_text_field(wp_unslash($_POST['to'] ?? ''));
        wp_send_json_success([
            'rows' => TGS_POS_Sales_Collection_Service::report($from, $to),
        ]);
    }
}

TGS_POS_Ajax_Sales_Collection::init();
