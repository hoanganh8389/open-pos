<?php
// [2026-11-25 Võ Hoàng] Màn React "Quản lý giao dịch thanh toán" thay trang pos-vietinbank-transactions (đóng góp)
/**
 * Giao dịch thanh toán VietinBank (QR / chuyển khoản) cho màn React — tab ghim đầu tiên của máy bán.
 *
 *   GET /wp-json/tgs-pos/v1/payments/transactions?from=yyyy-mm-dd&to=yyyy-mm-dd&page=0&size=50
 *   → 200 { rows: [...giao dịch nguyên khuôn VietinBank...], total, page, size }
 *
 * [ot-chuong: lõi AJAX cũ đã xoá — luôn trả 410] Cùng lõi với AJAX cũ `tgs_pos_vtb_list_transactions` (TGS_POS_VietinBank_Transactions::search — trang cũ vẫn chạy).
 * Quyền: đã đăng nhập (cookie + nonce `wp_rest`) và được dùng máy bán ở cửa hàng này (TGS_POS_Permission, có thì kiểm).
 * Plugin thanh-toan-chuyen-khoan tắt → 503, không lỗi PHP.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Payment_Transactions_Gateway
{
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/payments/transactions', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'list_transactions'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => [
                'from' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                'to' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
                'page' => ['type' => 'integer', 'default' => 0, 'minimum' => 0],
                'size' => ['type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 100],
            ],
        ]);
    }

    /** [2026-12-02 Võ Hoàng] ot-chuong: màn Quản lý giao dịch thanh toán không dùng ở bản này (đóng góp) */
    const DISABLED_MESSAGE = 'Màn Quản lý giao dịch thanh toán không dùng ở bản này';

    /** Bản ot-chuong luôn chặn; để hàm riêng cho test và nơi khác (chuyển hướng trang cũ) cùng hỏi một chỗ. */
    public static function disabled()
    {
        return true;
    }

    /** Đã đăng nhập + được dùng máy bán ở cửa hàng này. */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
            return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        }
        return true;
    }

    /** @param WP_REST_Request $r */
    public static function list_transactions($r)
    {
        // [2026-12-02 Võ Hoàng] ot-chuong: chặn hẳn màn "Quản lý giao dịch thanh toán" — REST trả 410 (đóng góp)
        if (self::disabled()) {
            return new WP_Error('pos_payments_disabled', self::DISABLED_MESSAGE, ['status' => 410]);
        }
        if (!class_exists('TGS_POS_VietinBank_Transactions') || !method_exists('TGS_POS_VietinBank_Transactions', 'search')) {
            return new WP_Error('unavailable', 'Chức năng tra giao dịch chưa nạp.', ['status' => 503]);
        }
        $res = TGS_POS_VietinBank_Transactions::search((string) $r['from'], (string) $r['to'], (int) $r['page'], (int) $r['size']);
        if (is_wp_error($res)) {
            $code = $res->get_error_code();
            $status = in_array($code, ['invalid_date', 'invalid_range'], true) ? 422
                : (in_array($code, ['ttck_missing', 'vtb_not_configured'], true) ? 503 : 502);
            return new WP_Error($code, $res->get_error_message(), ['status' => $status]);
        }
        return rest_ensure_response($res);
    }
}

TGS_POS_Payment_Transactions_Gateway::init();
