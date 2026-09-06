<?php

defined('ABSPATH') || exit;

final class TGS_POS_Ajax_Category_Sales
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_category_sales_categories', [__CLASS__, 'categories']);
        add_action('wp_ajax_tgs_pos_category_sales_report', [__CLASS__, 'report']);
        add_action('wp_ajax_tgs_pos_category_daily_sales_report', [__CLASS__, 'daily_report']);
    }

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!is_user_logged_in()) wp_send_json_error(['message' => 'Phiên đăng nhập đã hết.'], 403);
    }

    public static function categories()
    {
        self::guard();
        wp_send_json_success(['categories' => TGS_POS_Category_Sales_Service::categories()]);
    }

    public static function report()
    {
        self::guard();
        $selected = isset($_POST['categories']) ? json_decode(wp_unslash($_POST['categories']), true) : [];
        $excluded = isset($_POST['excluded']) ? json_decode(wp_unslash($_POST['excluded']), true) : [];
        if (!is_array($selected)) $selected = [];
        if (!is_array($excluded)) $excluded = [];
        $from = sanitize_text_field(wp_unslash($_POST['from'] ?? ''));
        $to = sanitize_text_field(wp_unslash($_POST['to'] ?? ''));
        $display = sanitize_key(wp_unslash($_POST['display'] ?? 'all'));
        wp_send_json_success([
            'rows' => TGS_POS_Category_Sales_Service::report($from, $to, $selected, $excluded, $display),
        ]);
    }

    public static function daily_report()
    {
        self::guard();
        $selected = isset($_POST['categories']) ? json_decode(wp_unslash($_POST['categories']), true) : [];
        $excluded = isset($_POST['excluded']) ? json_decode(wp_unslash($_POST['excluded']), true) : [];
        if (!is_array($selected)) $selected = [];
        if (!is_array($excluded)) $excluded = [];

        $year = absint($_POST['year'] ?? 0);
        $month = absint($_POST['month'] ?? 0);
        if ($year < 2000 || $year > 2100) $year = (int) current_time('Y');
        if ($month < 1 || $month > 12) $month = (int) current_time('n');
        $from = sprintf('%04d-%02d-01', $year, $month);
        $to = gmdate('Y-m-t', strtotime($from . ' 12:00:00'));
        $today = current_time('Y-m-d');
        if ($from > $today) {
            $to = $from;
        } elseif (substr($today, 0, 7) === sprintf('%04d-%02d', $year, $month) && $to > $today) {
            $to = $today;
        }

        wp_send_json_success([
            'rows' => TGS_POS_Category_Sales_Service::daily_report($from, $to, $selected, $excluded),
        ]);
    }
}

TGS_POS_Ajax_Category_Sales::init();
