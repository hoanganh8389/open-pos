<?php
// [2026-11-25 Võ Hoàng] REST cho các màn React kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ (đóng góp)
/**
 * REST `tgs-pos/v1` cho bốn màn React thay trang cũ (menu Kho của máy bán):
 *
 *   GET  /internal-transfers?direction=&status=&search=&date_from=&date_to=&page=&per_page=   AJAX tgs_pos_internal_transfer_list
 *   GET  /internal-transfers/{id}                                                      AJAX tgs_pos_internal_transfer_detail
 *   POST /internal-transfers/{id}/approve    { note }                                  AJAX tgs_pos_internal_transfer_approve
 *   POST /internal-transfers/{id}/reject     { password, reason }                      AJAX tgs_pos_internal_transfer_reject
 *   POST /internal-transfers/{id}/restore    { password }                              AJAX tgs_pos_internal_transfer_restore
 *   POST /internal-transfers/{id}/unapprove  { password }                              AJAX tgs_pos_internal_transfer_unapprove
 *   POST /internal-transfers/{id}/notes      { note, item_notes: {item_id: ghi chú} }  AJAX tgs_pos_internal_transfer_save_notes
 *   GET  /internal-transfers/log?limit=                                                AJAX tgs_pos_transfer_log (nhật ký JSONL 10 ngày)
 *   GET  /internal-transfers/report?direction=&status=&date_from=&date_to=&page=&per_page=  AJAX tgs_pos_internal_transfer_report
 *   GET  /transfer-requests?page=&created_from=&created_to=&status=&code=&from_shop=&to_shop=  AJAX tgs_pos_poa_list_requests
 *   GET  /transfer-requests/{id}                                                       AJAX tgs_pos_poa_get_request_detail
 *   POST /transfer-requests/delete-all       { password }                              AJAX tgs_pos_poa_delete_all_requests
 *
 * KHÔNG viết lại nghiệp vụ: mỗi endpoint chạy ĐÚNG handler AJAX cũ trong cùng yêu cầu qua TGS_POS_Ajax_Bridge (nonce
 * tmd_pos_nonce như trang cũ). Handler giữ nguyên mọi kiểm tra (đăng nhập, nonce, mật khẩu hủy / khôi phục / làm sạch, quyền xem
 * phiếu theo shop, kiểm ngày) và gọi cùng lớp dịch vụ (TGS_POS_Internal_Transfer_Service → TGS_Global_Transfer, hook
 * tgs_global_transfer_changed đẩy sang cầu kế toán) / cùng bảng wp_global_po_adjustment. AJAX cũ chạy như trước.
 *
 * Quyền: cookie đăng nhập + nonce `wp_rest`, tài khoản được dùng POS ở site này (TGS_POS_Permission::current_user_can_use_pos;
 * thiếu lớp đó thì đã đăng nhập + quyền read) — như các màn React khác; handler AJAX kiểm thêm đăng nhập + nonce của nó.
 * Thành công: trả nguyên `data` của AJAX. Lỗi: WP_Error, HTTP theo handler (không đặt thì 422), message = câu của handler.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Kho_Chuyen_Rest
{
    const NS = 'tgs-pos/v1';
    /** Loại nonce các handler AJAX của ba trang cũ kiểm (check_ajax_referer('tmd_pos_nonce', 'nonce')). */
    const NONCE = 'tmd_pos_nonce';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $text = ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'];
        $date = ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'validate_callback' => [__CLASS__, 'valid_date']];
        $int = ['type' => 'integer', 'minimum' => 0];
        $filters = [
            'direction' => ['type' => 'string', 'enum' => ['all', 'in', 'out'], 'default' => 'all'],
            'status' => ['type' => 'string', 'enum' => ['all', 'pending', 'approved', 'rejected'], 'default' => 'all'],
            'search' => $text,
            'date_from' => $date,
            'date_to' => $date,
            'page' => $int,
            'per_page' => $int,
        ];

        self::route('/internal-transfers', 'GET', 'transfers', $filters);
        self::route('/internal-transfers/log', 'GET', 'transfer_log', ['limit' => $int]);
        self::route('/internal-transfers/report', 'GET', 'transfer_report', $filters);
        self::route('/internal-transfers/(?P<id>\d+)', 'GET', 'transfer_detail');
        self::route('/internal-transfers/(?P<id>\d+)/approve', 'POST', 'transfer_approve', ['note' => ['type' => 'string']]);
        self::route('/internal-transfers/(?P<id>\d+)/reject', 'POST', 'transfer_reject', ['password' => ['type' => 'string'], 'reason' => ['type' => 'string']]);
        self::route('/internal-transfers/(?P<id>\d+)/restore', 'POST', 'transfer_restore', ['password' => ['type' => 'string']]);
        self::route('/internal-transfers/(?P<id>\d+)/unapprove', 'POST', 'transfer_unapprove', ['password' => ['type' => 'string']]);
        self::route('/internal-transfers/(?P<id>\d+)/notes', 'POST', 'transfer_notes', ['note' => ['type' => 'string'], 'item_notes' => ['type' => 'object']]);

        self::route('/transfer-requests', 'GET', 'requests', [
            'page' => $int,
            'created_from' => $date,
            'created_to' => $date,
            'status' => $text,
            'code' => $text,
            'from_shop' => $text,
            'to_shop' => $text,
        ]);
        self::route('/transfer-requests/delete-all', 'POST', 'requests_delete_all', ['password' => ['type' => 'string']]);
        self::route('/transfer-requests/(?P<id>\d+)', 'GET', 'request_detail');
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

    public static function valid_date($value)
    {
        return $value === '' || $value === null || (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value);
    }

    /** Chạy handler AJAX cũ (cùng yêu cầu) rồi đổi kết quả thành phản hồi REST. */
    private static function ajax($action, array $fields, $code)
    {
        if (!class_exists('TGS_POS_Ajax_Bridge')) {
            return new WP_Error('not_ready', 'Thiếu cầu gọi chức năng của trang cũ (TGS_POS_Ajax_Bridge).', ['status' => 503]);
        }
        return TGS_POS_Ajax_Bridge::to_rest(TGS_POS_Ajax_Bridge::call($action, $fields, self::NONCE), $code);
    }

    /** Tham số bộ lọc danh sách / báo cáo — cùng tên trường trang cũ gửi lên. */
    private static function list_fields($r, $default_per_page)
    {
        return [
            'direction' => (string) ($r->get_param('direction') ?: 'all'),
            'status' => (string) ($r->get_param('status') ?: 'all'),
            'search' => (string) $r->get_param('search'),
            'date_from' => (string) $r->get_param('date_from'),
            'date_to' => (string) $r->get_param('date_to'),
            'page' => max(1, (int) $r->get_param('page')),
            'per_page' => (int) ($r->get_param('per_page') ?: $default_per_page),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Phiếu chuyển kho (pos-internal-transfers)                           */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function transfers($r)
    {
        return self::ajax('tgs_pos_internal_transfer_list', self::list_fields($r, 50), 'transfer_list_failed');
    }

    /** @param WP_REST_Request $r */
    public static function transfer_detail($r)
    {
        return self::ajax('tgs_pos_internal_transfer_detail', ['ledger_id' => (int) $r['id']], 'transfer_detail_failed');
    }

    /** @param WP_REST_Request $r */
    public static function transfer_approve($r)
    {
        return self::ajax('tgs_pos_internal_transfer_approve', ['ledger_id' => (int) $r['id'], 'note' => (string) $r->get_param('note')], 'transfer_approve_failed');
    }

    /** @param WP_REST_Request $r */
    public static function transfer_reject($r)
    {
        return self::ajax('tgs_pos_internal_transfer_reject', [
            'ledger_id' => (int) $r['id'],
            'password' => (string) $r->get_param('password'),
            'reason' => (string) $r->get_param('reason'),
        ], 'transfer_reject_failed');
    }

    /** @param WP_REST_Request $r */
    public static function transfer_restore($r)
    {
        return self::ajax('tgs_pos_internal_transfer_restore', ['ledger_id' => (int) $r['id'], 'password' => (string) $r->get_param('password')], 'transfer_restore_failed');
    }

    /** @param WP_REST_Request $r */
    public static function transfer_unapprove($r)
    {
        return self::ajax('tgs_pos_internal_transfer_unapprove', ['ledger_id' => (int) $r['id'], 'password' => (string) $r->get_param('password')], 'transfer_unapprove_failed');
    }

    /**
     * Lưu ghi chú phiếu + ghi chú từng dòng. Như trang cũ: luôn gửi `note` (ô ghi chú chung luôn có), `item_notes` là JSON
     * {item_id: ghi chú}. Không gửi `note` thì không đổi ghi chú phiếu (handler chỉ đổi khi có trường này).
     *
     * @param WP_REST_Request $r
     */
    public static function transfer_notes($r)
    {
        $fields = ['ledger_id' => (int) $r['id']];
        if ($r->has_param('note') && $r->get_param('note') !== null) {
            $fields['note'] = (string) $r->get_param('note');
        }
        $items = $r->get_param('item_notes');
        $notes = [];
        foreach ((is_array($items) ? $items : []) as $item_id => $note) {
            $notes[(string) (int) $item_id] = is_scalar($note) ? (string) $note : '';
        }
        $fields['item_notes'] = $notes ? wp_json_encode($notes) : '';
        return self::ajax('tgs_pos_internal_transfer_save_notes', $fields, 'transfer_notes_failed');
    }

    /* ------------------------------------------------------------------ */
    /* Nhật ký thay đổi (pos-internal-transfers#nhat-ky)                    */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function transfer_log($r)
    {
        return self::ajax('tgs_pos_transfer_log', ['limit' => (int) ($r->get_param('limit') ?: 300)], 'transfer_log_failed');
    }

    /* ------------------------------------------------------------------ */
    /* Báo cáo chuyển kho nội bộ (pos-internal-transfer-report)            */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function transfer_report($r)
    {
        return self::ajax('tgs_pos_internal_transfer_report', self::list_fields($r, 50), 'transfer_report_failed');
    }

    /* ------------------------------------------------------------------ */
    /* Đề nghị chuyển kho (pos-transfer-request)                           */
    /* ------------------------------------------------------------------ */

    /**
     * Danh sách phiếu đề nghị: lọc ngày tạo (created_from / created_to) + lọc cột (column_filters JSON như lưới cũ).
     *
     * @param WP_REST_Request $r
     */
    public static function requests($r)
    {
        $columns = [];
        foreach (['status', 'code', 'from_shop', 'to_shop'] as $key) {
            $value = (string) $r->get_param($key);
            if ($value !== '') {
                $columns[$key] = $value;
            }
        }
        return self::ajax('tgs_pos_poa_list_requests', [
            'page' => max(1, (int) $r->get_param('page')),
            'column_filters' => wp_json_encode((object) $columns),
            'created_from' => (string) $r->get_param('created_from'),
            'created_to' => (string) $r->get_param('created_to'),
        ], 'transfer_request_list_failed');
    }

    /** @param WP_REST_Request $r */
    public static function request_detail($r)
    {
        return self::ajax('tgs_pos_poa_get_request_detail', ['po_id' => (int) $r['id']], 'transfer_request_detail_failed');
    }

    /** @param WP_REST_Request $r */
    public static function requests_delete_all($r)
    {
        return self::ajax('tgs_pos_poa_delete_all_requests', ['password' => (string) $r->get_param('password')], 'transfer_request_delete_failed');
    }
}

TGS_POS_Kho_Chuyen_Rest::init();
