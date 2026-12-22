<?php
// [2026-11-25 Võ Hoàng] REST cho 4 màn React thay trang kho cũ: Báo cáo tồn kho, Sổ kho theo mặt hàng, Thẻ kho chi tiết, Phiếu xuất điều chỉnh (đóng góp)
/**
 * REST `tgs-pos/v1` cho các màn kho mở từ menu đầu máy bán React. Không viết lại cách tính hay cách ghi: mỗi endpoint gọi ĐÚNG
 * hàm mà AJAX cũ đang gọi, nên số liệu khớp trang cũ và chứng từ ghi ra y hệt.
 *
 * Đọc (gọi thẳng hàm dịch vụ mà handler AJAX cũ gọi — hàm chỉ đọc, không đổi gì):
 *   GET  /stock-report?search=                 TGS_POS_Stock_Report_Service::get_rows        (AJAX tgs_pos_stock_report)
 *   GET  /stock-report/moved?from=&to=         TGS_POS_BCTK_Sales_Service::moved_skus        (AJAX tgs_pos_stock_moved_skus — "Kiểm đặc biệt")
 *   GET  /stock-ledger?from=&to=&search=       TGS_POS_BCTK_Sales_Service::ledger            (AJAX tgs_pos_stock_ledger_report)
 *   GET  /stock-card?sku=&from=&to=            TGS_POS_BCTK_Sales_Service::stock_card        (AJAX tgs_pos_stock_card_report)
 *   GET  /stock-card/doc/{ledgerId}            TGS_POS_BCTK_Sales_Service::doc_detail        (AJAX tgs_pos_stock_card_doc)
 *   GET  /expiring-products?hsd_filter=        TGS_POS_Expiring_Products::payload            (AJAX tgs_pos_get_expiring_products,
 *        trang "Theo dõi sản phẩm" pos-expiring.php — đã thay bằng màn React expiring-products 22/12)
 *
 * Qua cầu AJAX (TGS_POS_Ajax_Bridge — chạy CHÍNH handler AJAX cũ trong cùng yêu cầu, giữ mọi kiểm tra của handler):
 *   GET  /stock-card/search?query=             ← tgs_pos_stock_card_search                (tìm mã cho thẻ kho)
 *   GET  /adjustment-export/context            ← tgs_pos_adj_export_get_context           (mã phiếu xem trước, lý do xuất, cửa hàng)
 *   GET  /adjustment-export/products?query=    ← tgs_pos_adj_export_search_products       (mã được xuất điều chỉnh + ĐVT)
 *   GET  /adjustment-export?page=&code=&reason=&status=&items=&quantity=&created=  ← tgs_pos_adj_export_list_requests
 *   GET  /adjustment-export/{poId}             ← tgs_pos_adj_export_get_request_detail
 *   POST /adjustment-export { reason_key, note, items:[{sku,name,unit,unit_ratio,quantity}] } ← tgs_pos_adj_export_create_request
 *        (GHI CHỨNG TỪ: phiếu PO adjustment đã duyệt + phiếu xuất local_ledger trừ tồn — đúng một đường ghi của trang cũ;
 *        kiểm mã vật tư, quy đổi ĐVT theo bảng gốc, kiểm tồn, giao dịch START/COMMIT/ROLLBACK đều do handler cũ làm.)
 *
 * Nguồn số liệu: sổ kho của website (wp_<blog>_local_ledger / _item, đã duyệt, + chuyển kho global) — cùng nguồn trang cũ.
 * Quyền: đã đăng nhập + được dùng máy bán ở cửa hàng này (TGS_POS_Permission), như các REST tgs-pos/v1 khác; handler AJAX cũ chỉ
 * đòi đăng nhập + nonce (cầu tự tạo nonce đúng loại tmd_pos_nonce). Thiếu lớp dịch vụ / cầu → 503, không lỗi PHP. AJAX cũ giữ nguyên.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Kho_Ton_Xuat_Rest
{
    const NS = 'tgs-pos/v1';
    /** Handler AJAX của các trang kho kiểm nonce này (check_ajax_referer('tmd_pos_nonce', 'nonce')). */
    const NONCE = 'tmd_pos_nonce';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        $date = ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field', 'validate_callback' => [__CLASS__, 'valid_date']];
        $text = ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'];

        register_rest_route(self::NS, '/stock-report', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'stock_report'],
            'permission_callback' => $perm,
            'args' => ['search' => $text],
        ]);
        register_rest_route(self::NS, '/stock-report/moved', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'stock_moved'],
            'permission_callback' => $perm,
            'args' => ['from' => $date, 'to' => $date],
        ]);
        register_rest_route(self::NS, '/stock-ledger', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'stock_ledger'],
            'permission_callback' => $perm,
            'args' => ['from' => $date, 'to' => $date, 'search' => $text],
        ]);
        register_rest_route(self::NS, '/stock-card', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'stock_card'],
            'permission_callback' => $perm,
            'args' => ['sku' => $text, 'from' => $date, 'to' => $date],
        ]);
        register_rest_route(self::NS, '/stock-card/doc/(?P<ledgerId>\d{1,12})', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'stock_card_doc'],
            'permission_callback' => $perm,
        ]);
        register_rest_route(self::NS, '/stock-card/search', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'stock_card_search'],
            'permission_callback' => $perm,
            'args' => ['query' => $text],
        ]);

        register_rest_route(self::NS, '/adjustment-export/context', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'adj_context'],
            'permission_callback' => $perm,
        ]);
        register_rest_route(self::NS, '/adjustment-export/products', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'adj_products'],
            'permission_callback' => $perm,
            'args' => ['query' => $text, 'limit' => ['type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100]],
        ]);
        register_rest_route(self::NS, '/adjustment-export', [
            [
                'methods' => 'GET',
                'callback' => [__CLASS__, 'adj_list'],
                'permission_callback' => $perm,
                'args' => [
                    'page' => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                    'code' => $text,
                    'reason' => $text,
                    'status' => $text,
                    'items' => $text,
                    'quantity' => $text,
                    'created' => $text,
                ],
            ],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'adj_create'],
                'permission_callback' => $perm,
                'args' => [
                    'reason_key' => ['type' => 'string', 'default' => 'XSD1'],
                    'note' => ['type' => 'string', 'default' => ''],
                    'items' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'object']],
                ],
            ],
        ]);
        // [2026-12-22] Theo dõi sản phẩm theo hạn dùng (thay trang pos-expiring.php + AJAX tgs_pos_get_expiring_products).
        register_rest_route(self::NS, '/expiring-products', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'expiring_products'],
            'permission_callback' => $perm,
            'args' => ['hsd_filter' => ['type' => 'string', 'default' => 'all', 'enum' => ['all', 'has_hsd']]],
        ]);
        register_rest_route(self::NS, '/adjustment-export/(?P<poId>\d{1,12})', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'adj_detail'],
            'permission_callback' => $perm,
        ]);
    }

    /** Đã đăng nhập + được dùng máy bán ở cửa hàng này (thiếu lớp quyền thì đã đăng nhập là đủ, như handler AJAX cũ). */
    public static function can_use()
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        }
        // Tích hợp đợt 2: luật quyền chung chỉ hỏi một lần (site_denied = TGS_POS_Permission::site_access_error).
        if (class_exists('TGS_POS_Rest_Guard')) {
            $denied = TGS_POS_Rest_Guard::site_denied();
            return $denied ? $denied : true;
        }
        if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
            return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        }
        return true;
    }

    public static function valid_date($value)
    {
        return $value === '' || $value === null || (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value);
    }

    private static function err($status, $code, $message)
    {
        return new WP_Error($code, $message, ['status' => $status]);
    }

    /** Ngày trống → hôm nay (như các trang cũ: ô ngày mặc định hôm nay, dịch vụ cũng tự về hôm nay khi ngày sai). */
    private static function range($r)
    {
        $today = current_time('Y-m-d');
        $from = (string) ($r->get_param('from') ?: $today);
        $to = (string) ($r->get_param('to') ?: $from);
        return [$from, $to];
    }

    private static function sales_service()
    {
        return class_exists('TGS_POS_BCTK_Sales_Service')
            ? null
            : self::err(503, 'not_ready', 'Chưa nạp dịch vụ sổ kho của POS.');
    }

    /* ------------------------------------------------------------------ */
    /* Theo dõi sản phẩm theo hạn dùng                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Cùng dữ liệu trang cũ nhận qua AJAX (TGS_POS_Expiring_Products::build_date_monitor_payload, days = 0): sản phẩm cha có tồn,
     * từng lô / HSD, số ngày còn lại theo múi giờ cửa hàng, nhóm hàng chiến lược, tồn max. Thiếu lớp hoặc nguồn global → 503.
     *
     * @param WP_REST_Request $r
     */
    public static function expiring_products($r)
    {
        if (!class_exists('TGS_POS_Expiring_Products') || !method_exists('TGS_POS_Expiring_Products', 'payload')) {
            return self::err(503, 'not_ready', 'Chưa nạp chức năng theo dõi hạn dùng của POS.');
        }
        nocache_headers();
        $payload = TGS_POS_Expiring_Products::payload((string) $r->get_param('hsd_filter'));
        if (is_wp_error($payload)) {
            return self::err(503, 'not_ready', $payload->get_error_message());
        }
        return rest_ensure_response($payload);
    }

    /* ------------------------------------------------------------------ */
    /* Báo cáo tồn kho                                                     */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function stock_report($r)
    {
        if (!class_exists('TGS_POS_Stock_Report_Service')) {
            return self::err(503, 'not_ready', 'Chưa nạp dịch vụ báo cáo tồn kho của POS.');
        }
        $rows = TGS_POS_Stock_Report_Service::get_rows(get_current_blog_id(), (string) $r->get_param('search'));
        return rest_ensure_response([
            'rows' => array_values((array) $rows),
            'shop' => get_bloginfo('name'),
        ]);
    }

    /** "Kiểm đặc biệt": mã có phát sinh ở sổ kho trong kỳ (mặc định hôm nay). */
    public static function stock_moved($r)
    {
        if (!class_exists('TGS_POS_BCTK_Sales_Service') || !method_exists('TGS_POS_BCTK_Sales_Service', 'moved_skus')) {
            return self::err(503, 'not_ready', 'Chưa nạp được dữ liệu sổ kho.');
        }
        [$from, $to] = self::range($r);
        return rest_ensure_response([
            'from' => $from,
            'to' => $to,
            'items' => (object) TGS_POS_BCTK_Sales_Service::moved_skus($from, $to),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Sổ kho theo mặt hàng                                                */
    /* ------------------------------------------------------------------ */

    public static function stock_ledger($r)
    {
        if ($e = self::sales_service()) return $e;
        [$from, $to] = self::range($r);
        $rows = TGS_POS_BCTK_Sales_Service::ledger($from, $to, (string) $r->get_param('search'));
        $shop = trim((string) get_option('tgs_shop_name', ''));
        return rest_ensure_response([
            'from' => $from,
            'to' => $to,
            'shop' => $shop !== '' ? $shop : get_bloginfo('name'),
            'rows' => array_values((array) $rows),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Thẻ kho chi tiết                                                    */
    /* ------------------------------------------------------------------ */

    public static function stock_card($r)
    {
        if ($e = self::sales_service()) return $e;
        $sku = (string) $r->get_param('sku');
        if (trim($sku) === '') {
            return self::err(422, 'missing_sku', 'Chưa chọn mã hàng.');
        }
        [$from, $to] = self::range($r);
        $card = TGS_POS_BCTK_Sales_Service::stock_card($sku, $from, $to);
        $card['from'] = $from;
        $card['to'] = $to;
        return rest_ensure_response($card);
    }

    public static function stock_card_doc($r)
    {
        if ($e = self::sales_service()) return $e;
        $doc = TGS_POS_BCTK_Sales_Service::doc_detail((int) $r['ledgerId']);
        if (!$doc) {
            return self::err(404, 'not_found', 'Không tìm thấy phiếu.');
        }
        return rest_ensure_response($doc);
    }

    public static function stock_card_search($r)
    {
        return self::bridge('tgs_pos_stock_card_search', ['query' => (string) $r->get_param('query'), 'limit' => '15']);
    }

    /* ------------------------------------------------------------------ */
    /* Phiếu xuất điều chỉnh                                               */
    /* ------------------------------------------------------------------ */

    public static function adj_context($r)
    {
        return self::bridge('tgs_pos_adj_export_get_context', []);
    }

    public static function adj_products($r)
    {
        return self::bridge('tgs_pos_adj_export_search_products', [
            'query' => (string) $r->get_param('query'),
            'limit' => (string) (int) $r->get_param('limit'),
        ]);
    }

    public static function adj_list($r)
    {
        $filters = [];
        foreach (['code', 'reason', 'status', 'items', 'quantity', 'created'] as $key) {
            $value = (string) $r->get_param($key);
            if ($value !== '') {
                $filters[$key] = $value;
            }
        }
        return self::bridge('tgs_pos_adj_export_list_requests', [
            'page' => (string) max(1, (int) $r->get_param('page')),
            'column_filters' => (object) $filters,
        ]);
    }

    public static function adj_detail($r)
    {
        return self::bridge('tgs_pos_adj_export_get_request_detail', ['po_id' => (string) (int) $r['poId']]);
    }

    /** Tạo phiếu: chuyển nguyên thân yêu cầu sang handler AJAX cũ (khuôn trường y như trang cũ gửi). */
    public static function adj_create($r)
    {
        $items = [];
        foreach ((array) $r->get_param('items') as $item) {
            if (!is_array($item)) {
                continue;
            }
            $items[] = [
                'sku' => (string) ($item['sku'] ?? ''),
                'name' => (string) ($item['name'] ?? ''),
                'unit' => (string) ($item['unit'] ?? ''),
                'unit_ratio' => (float) ($item['unit_ratio'] ?? 1),
                'quantity' => (float) ($item['quantity'] ?? 0),
            ];
        }
        return self::bridge('tgs_pos_adj_export_create_request', [
            'reason_key' => (string) $r->get_param('reason_key'),
            'note' => (string) $r->get_param('note'),
            'items' => $items,
        ]);
    }

    private static function bridge($action, array $fields)
    {
        if (!class_exists('TGS_POS_Ajax_Bridge')) {
            return self::err(503, 'not_ready', 'Chưa nạp cầu gọi chức năng cũ của POS.');
        }
        return TGS_POS_Ajax_Bridge::to_rest(TGS_POS_Ajax_Bridge::call($action, $fields, self::NONCE), 'kho_failed');
    }
}

TGS_POS_Kho_Ton_Xuat_Rest::init();
