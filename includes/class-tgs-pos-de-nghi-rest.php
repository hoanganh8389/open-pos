<?php
// [2026-11-25 Võ Hoàng] REST cho màn React "Tạo / sửa đề nghị chuyển kho" thay trang pos-transfer-request-create (đóng góp)
/**
 * REST `tgs-pos/v1` cho form tạo / sửa phiếu đề nghị điều chuyển (trang cũ templates/front/pos-transfer-request.php):
 *
 *   GET  /transfer-requests/form-options                   AJAX tgs_pos_poa_get_destinations (chi nhánh nguồn, nhân viên, chi nhánh nhận, lý do)
 *   GET  /transfer-requests/products?query=&limit=         AJAX tgs_pos_poa_search_products (tìm hàng + tồn của shop)
 *   GET  /transfer-requests/customers?q=                   AJAX tgs_pos_poa_search_customer (danh bạ khách toàn quốc)
 *   POST /transfer-requests       { htsoft_srid_to, htsoft_branch_to_code, htsoft_branch_to_name, htsoft_kh_code, htsoft_kh_name,
 *                                   htsoft_reason_code, note, receive_blog_id?, items: [{sku, name, unit, unit_price, amount, quantity, note, lot_no, exp_date}] }
 *                                                          AJAX tgs_pos_poa_create_request
 *   POST /transfer-requests/{id}  (cùng thân)              AJAX tgs_pos_poa_update_request (po_id = {id})
 *
 * (Chi tiết phiếu để nạp form sửa: GET /transfer-requests/{id} của TGS_POS_Kho_Chuyen_Rest.)
 *
 * KHÔNG viết lại nghiệp vụ: mỗi endpoint chạy ĐÚNG handler AJAX cũ (TGS_POS_Ajax_PO_Request) trong cùng yêu cầu qua
 * TGS_POS_Ajax_Bridge, nonce tmd_pos_nonce như trang cũ. Handler giữ mọi kiểm tra (đăng nhập, nonce, bắt buộc chi nhánh nhận
 * (khách hàng không bắt buộc từ 26/11), dòng hợp lệ, hạn dùng, KIỂM LẠI TỒN phía máy chủ, chỉ sửa phiếu của shop lập hôm nay còn chờ duyệt) và ghi cùng bảng
 * wp_global_po_adjustment / _item. AJAX cũ chạy như trước.
 *
 * Quyền: cookie đăng nhập + nonce `wp_rest`, tài khoản được dùng POS ở site này (TGS_POS_Permission::current_user_can_use_pos;
 * thiếu lớp đó thì đã đăng nhập + quyền read) — như các màn React kho khác.
 * [2026-11-26 Võ Hoàng] Shop POS React: tồn (tìm hàng + kiểm lại khi lưu) và danh sách chi nhánh nhận lấy từ kế toán — xem
 * TGS_POS_De_Nghi_Ketoan. `receive_blog_id` (website của chi nhánh nhận, 0 = không phải website) chỉ gửi xuống AJAX khi có trong thân. (đóng góp)
 * Thành công: trả nguyên `data` của AJAX. Lỗi: WP_Error, HTTP theo handler (không đặt thì 422), message = câu của handler.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_De_Nghi_Rest
{
    const NS = 'tgs-pos/v1';
    /** Loại nonce các handler AJAX của trang cũ kiểm (check_ajax_referer('tmd_pos_nonce', 'nonce')). */
    const NONCE = 'tmd_pos_nonce';

    /** Trường đầu phiếu trang cũ gửi lên (cùng tên). */
    const HEADER_FIELDS = ['htsoft_srid_to', 'htsoft_branch_to_code', 'htsoft_branch_to_name', 'htsoft_kh_code', 'htsoft_kh_name', 'htsoft_reason_code', 'note'];

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $text = ['type' => 'string'];
        $body = ['items' => ['type' => 'array', 'default' => []], 'receive_blog_id' => ['type' => 'integer', 'minimum' => 0]];
        foreach (self::HEADER_FIELDS as $field) {
            $body[$field] = $text;
        }

        self::route('/transfer-requests/form-options', 'GET', 'form_options');
        self::route('/transfer-requests/products', 'GET', 'products', [
            'query' => ['type' => 'string', 'default' => ''],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
        ]);
        self::route('/transfer-requests/customers', 'GET', 'customers', ['q' => ['type' => 'string', 'default' => '']]);
        // Cùng đường với GET danh sách / chi tiết của TGS_POS_Kho_Chuyen_Rest: WP gộp các phương thức của một đường.
        self::route('/transfer-requests', 'POST', 'create', $body);
        self::route('/transfer-requests/(?P<id>\d+)', 'POST', 'update', $body);
    }

    private static function route($path, $method, $callback, array $args = [])
    {
        register_rest_route(self::NS, $path, [
            'methods' => $method,
            'callback' => [__CLASS__, $callback],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => $args,
        ]);
    }

    /** Cùng cổng quyền với các màn React khác của máy bán: được dùng POS ở site đang mở. */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied;
        $ok = class_exists('TGS_POS_Permission') ? TGS_POS_Permission::current_user_can_use_pos() : current_user_can('read');
        if (!$ok) return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        return true;
    }

    /** Chạy handler AJAX cũ (cùng yêu cầu) rồi đổi kết quả thành phản hồi REST. */
    private static function ajax($action, array $fields, $code)
    {
        if (!class_exists('TGS_POS_Ajax_Bridge')) {
            return new WP_Error('not_ready', 'Thiếu cầu gọi chức năng của trang cũ (TGS_POS_Ajax_Bridge).', ['status' => 503]);
        }
        return TGS_POS_Ajax_Bridge::to_rest(TGS_POS_Ajax_Bridge::call($action, $fields, self::NONCE), $code);
    }

    /**
     * Thân phiếu như trang cũ gửi: các trường đầu phiếu (chuỗi) + `items` là JSON của mảng dòng hàng (JSON.stringify(items)).
     * Không lọc / sửa dòng ở đây — handler tự lọc dòng hợp lệ, kiểm hạn dùng và tồn.
     *
     * @param WP_REST_Request $r
     */
    private static function form_fields($r)
    {
        $fields = [];
        foreach (self::HEADER_FIELDS as $field) {
            $value = $r->get_param($field);
            $fields[$field] = is_scalar($value) ? (string) $value : '';
        }
        if ($r->get_param('receive_blog_id') !== null) {
            $fields['receive_blog_id'] = (string) (int) $r->get_param('receive_blog_id');
        }
        $items = $r->get_param('items');
        $fields['items'] = wp_json_encode(array_values(is_array($items) ? $items : []));
        return $fields;
    }

    /** @param WP_REST_Request $r */
    public static function form_options($r)
    {
        return self::ajax('tgs_pos_poa_get_destinations', [], 'transfer_request_options_failed');
    }

    /** @param WP_REST_Request $r */
    public static function products($r)
    {
        return self::ajax('tgs_pos_poa_search_products', [
            'query' => (string) $r->get_param('query'),
            'limit' => (int) ($r->get_param('limit') ?: 20),
        ], 'transfer_request_products_failed');
    }

    /** @param WP_REST_Request $r */
    public static function customers($r)
    {
        return self::ajax('tgs_pos_poa_search_customer', ['q' => (string) $r->get_param('q')], 'transfer_request_customers_failed');
    }

    /** @param WP_REST_Request $r */
    public static function create($r)
    {
        return self::ajax('tgs_pos_poa_create_request', self::form_fields($r), 'transfer_request_create_failed');
    }

    /** @param WP_REST_Request $r */
    public static function update($r)
    {
        return self::ajax('tgs_pos_poa_update_request', ['po_id' => (int) $r['id']] + self::form_fields($r), 'transfer_request_update_failed');
    }
}

TGS_POS_De_Nghi_Rest::init();
