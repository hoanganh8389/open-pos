<?php

defined('ABSPATH') || exit;

final class TGS_POS_Ajax_Stock_Report
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_stock_report', [__CLASS__, 'get_report']);
    }

    public static function get_report()
    {
        ob_start();
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        }

        try {
            $search = isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '';
            $rows = TGS_POS_Stock_Report_Service::get_rows(get_current_blog_id(), $search);
        } catch (\Throwable $e) {
            $noise = trim((string) ob_get_clean());
            error_log('[TGS POS Stock Report] AJAX failed: ' . $e->getMessage()
                . ($noise !== '' ? ' | output: ' . wp_strip_all_tags($noise) : ''));
            wp_send_json_error(['message' => 'Không tải được báo cáo tồn kho. Vui lòng thử lại hoặc kiểm tra nhật ký hệ thống.'], 500);
        }
        $noise = trim((string) ob_get_clean());
        if ($noise !== '') {
            error_log('[TGS POS Stock Report] Unexpected output suppressed: ' . wp_strip_all_tags($noise));
        }
        wp_send_json_success([
            'rows' => is_array($rows) ? $rows : [],
            'shop' => get_bloginfo('name'),
        ]);
    }
}

TGS_POS_Ajax_Stock_Report::init();
