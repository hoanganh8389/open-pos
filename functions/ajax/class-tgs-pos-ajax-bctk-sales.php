<?php

defined('ABSPATH') || exit;

final class TGS_POS_Ajax_BCTK_Sales
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_cskh_report', [__CLASS__, 'cskh']);
        add_action('wp_ajax_tgs_pos_sales_report', [__CLASS__, 'sales']);
        add_action('wp_ajax_tgs_pos_sales_summary_report', [__CLASS__, 'summary']);
        add_action('wp_ajax_tgs_pos_stock_ledger_report', [__CLASS__, 'ledger']);
    }

    private static function input()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
        return [
            isset($_POST['from']) ? sanitize_text_field(wp_unslash($_POST['from'])) : '',
            isset($_POST['to']) ? sanitize_text_field(wp_unslash($_POST['to'])) : '',
            isset($_POST['kind']) ? sanitize_text_field(wp_unslash($_POST['kind'])) : 'sale',
            isset($_POST['search']) ? sanitize_text_field(wp_unslash($_POST['search'])) : '',
        ];
    }

    /**
     * Báo cáo là AJAX JSON: tuyệt đối không để warning/notice hoặc Throwable
     * biến response thành trang HTML, vì browser sẽ chỉ báo "Unexpected token <".
     * Nội dung thô chỉ ghi error_log để không lộ SQL/stack trace cho người bán.
     */
    private static function respond(callable $work): void
    {
        ob_start();
        try {
            $data = $work();
        } catch (\Throwable $e) {
            $noise = trim((string) ob_get_clean());
            error_log('[TGS POS BC_TK] report AJAX failed: ' . $e->getMessage()
                . ($noise !== '' ? ' | output: ' . wp_strip_all_tags($noise) : ''));
            wp_send_json_error(['message' => 'Không tải được báo cáo. Vui lòng thử lại hoặc kiểm tra nhật ký hệ thống.'], 500);
        }

        $noise = trim((string) ob_get_clean());
        if ($noise !== '') {
            error_log('[TGS POS BC_TK] Unexpected report output suppressed: ' . wp_strip_all_tags($noise));
        }
        wp_send_json_success(['rows' => is_array($data) ? $data : []]);
    }

    public static function cskh()
    {
        self::respond(static function () {
            [$from, $to, , $search] = self::input();
            return TGS_POS_BCTK_Sales_Service::cskh($from, $to, $search);
        });
    }

    public static function sales()
    {
        self::respond(static function () {
            [$from, $to, $kind, $search] = self::input();
            return TGS_POS_BCTK_Sales_Service::sales($from, $to, $kind, $search);
        });
    }

    public static function summary()
    {
        self::respond(static function () {
            [$from, $to, $kind, $search] = self::input();
            return TGS_POS_BCTK_Sales_Service::sales_summary($from, $to, $kind, $search);
        });
    }

    public static function ledger()
    {
        self::respond(static function () {
            [$from, $to, , $search] = self::input();
            return TGS_POS_BCTK_Sales_Service::ledger($from, $to, $search);
        });
    }
}

TGS_POS_Ajax_BCTK_Sales::init();
