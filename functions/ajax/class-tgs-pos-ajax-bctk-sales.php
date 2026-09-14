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

    public static function cskh()
    {
        [$from, $to, , $search] = self::input();
        wp_send_json_success(['rows' => TGS_POS_BCTK_Sales_Service::cskh($from, $to, $search)]);
    }

    public static function sales()
    {
        [$from, $to, $kind, $search] = self::input();
        wp_send_json_success(['rows' => TGS_POS_BCTK_Sales_Service::sales($from, $to, $kind, $search)]);
    }

    public static function summary()
    {
        [$from, $to, $kind, $search] = self::input();
        wp_send_json_success(['rows' => TGS_POS_BCTK_Sales_Service::sales_summary($from, $to, $kind, $search)]);
    }

    public static function ledger()
    {
        [$from, $to, , $search] = self::input();
        wp_send_json_success(['rows' => TGS_POS_BCTK_Sales_Service::ledger($from, $to, $search)]);
    }
}

TGS_POS_Ajax_BCTK_Sales::init();
