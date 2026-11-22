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
        add_action('wp_ajax_tgs_pos_stock_card_report', [__CLASS__, 'stock_card']);
        add_action('wp_ajax_tgs_pos_stock_card_doc', [__CLASS__, 'stock_card_doc']);
        add_action('wp_ajax_tgs_pos_stock_card_search', [__CLASS__, 'stock_card_search']);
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
        $blog_id = isset($_POST['blog_id']) ? (int) $_POST['blog_id'] : get_current_blog_id();
        if (!self::can_view_blog($blog_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền xem chi nhánh này.'], 403);
        }

        $switched = $blog_id !== (int) get_current_blog_id();
        if ($switched) TGS_POS_Site::switch_to($blog_id);
        try {
            $rows = TGS_POS_BCTK_Sales_Service::sales($from, $to, $kind, $search);
            foreach ($rows as &$row) $row['report_blog_id'] = $blog_id;
            unset($row);
        } finally {
            if ($switched) TGS_POS_Site::restore();
        }
        wp_send_json_success(['rows' => $rows, 'blog_id' => $blog_id]);
    }

    private static function can_view_blog($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0 || !get_site($blog_id)) return false;
        // Báo cáo tại shop chỉ được đọc dữ liệu của chính site đang mở. Danh
        // sách site khác vẫn hiện ở UI để nhận biết nhưng không được lựa chọn.
        if ($blog_id !== (int) get_current_blog_id()) return false;
        if (class_exists('TGS_POS_Site_Permission')) {
            $manager = TGS_POS_Site_Permission::get_instance();
            if ($manager && $manager->is_permission_enabled($blog_id)) {
                return (bool) $manager->user_can_access_pos_site(get_current_user_id(), $blog_id);
            }
        }
        if ($blog_id === (int) get_current_blog_id()) return true;
        $blogs = (array) get_blogs_of_user(get_current_user_id());
        return isset($blogs[$blog_id]);
    }

    public static function summary()
    {
        [$from, $to, $kind, $search] = self::input();
        $blog_id = isset($_POST['blog_id']) ? (int) $_POST['blog_id'] : get_current_blog_id();
        if (!self::can_view_blog($blog_id)) {
            wp_send_json_error(['message' => 'Bạn không có quyền xem chi nhánh này.'], 403);
        }

        $switched = $blog_id !== (int) get_current_blog_id();
        if ($switched) TGS_POS_Site::switch_to($blog_id);
        try {
            $rows = TGS_POS_BCTK_Sales_Service::sales_summary($from, $to, $kind, $search);
            foreach ($rows as &$row) $row['report_blog_id'] = $blog_id;
            unset($row);
        } finally {
            if ($switched) TGS_POS_Site::restore();
        }
        wp_send_json_success(['rows' => $rows, 'blog_id' => $blog_id]);
    }

    public static function ledger()
    {
        [$from, $to, , $search] = self::input();
        wp_send_json_success(['rows' => TGS_POS_BCTK_Sales_Service::ledger($from, $to, $search)]);
    }

    public static function stock_card()
    {
        [$from, $to] = self::input();
        $sku = isset($_POST['sku']) ? sanitize_text_field(wp_unslash($_POST['sku'])) : '';
        if (trim($sku) === '') {
            wp_send_json_error(['message' => 'Chưa chọn mã hàng.']);
        }
        wp_send_json_success(TGS_POS_BCTK_Sales_Service::stock_card($sku, $from, $to));
    }

    public static function stock_card_doc()
    {
        self::input();
        $ledger_id = isset($_POST['ledger_id']) ? (int) $_POST['ledger_id'] : 0;
        $doc = TGS_POS_BCTK_Sales_Service::doc_detail($ledger_id);
        if (!$doc) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu.']);
        }
        wp_send_json_success($doc);
    }

    /**
     * Tìm mã hàng cho thẻ kho — KHÔNG giới hạn vật tư/bán lẻ (thẻ kho soi được MỌI mã có tồn/lịch sử).
     */
    public static function stock_card_search()
    {
        self::input();
        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        if (trim($query) === '' || !class_exists('TGS_POS_Global_Products')) {
            wp_send_json_success(['rows' => []]);
        }
        $blog_id = get_current_blog_id();
        $products = TGS_POS_Global_Products::search_products($query, 15, [
            'parent_only' => true,
            'blog_id' => $blog_id,
            'include_projected_stock' => false,
        ]);
        $rows = [];
        foreach (TGS_POS_Global_Products::pos_rows_from_products($products, $blog_id) as $r) {
            $rows[] = [
                'sku' => (string) ($r['sku'] ?? ''),
                'name' => (string) ($r['base_name'] ?? ''),
                'unit' => (string) ($r['unit'] ?? ''),
                'qty' => TGS_POS_Global_Products::normalize_quantity($r['stock_qty'] ?? 0),
            ];
        }
        wp_send_json_success(['rows' => $rows]);
    }
}

TGS_POS_Ajax_BCTK_Sales::init();
