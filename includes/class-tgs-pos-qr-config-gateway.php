<?php
// [2026-11-25 Võ Hoàng] Màn React "Cấu hình QR và bill bán hàng" thay modal #tgs-qr-config của màn cũ (đóng góp)
/**
 * Khai báo ảnh mã QR + ảnh phiếu bán hàng của cửa hàng cho màn React (mục menu "Cấu hình QR và bill bán hàng").
 *
 *   GET  /wp-json/tgs-pos/v1/qr-config → { config, missing, configured, canEdit, banks, shopName }
 *   POST /wp-json/tgs-pos/v1/qr-config (multipart/form-data — cùng tên ô như modal cũ: qr_image, bill_image, submitter_name,
 *        contact_phone, submitter_role, bill_shop_name, bill_address, bill_phone, bank_pick, account_number, account_holder,
 *        shop_note, confirm) → { message, qr_image_url, bill_image_url, submitted_by, submitted_at, config, missing, configured }
 *
 * Lưu bằng đúng lõi TGS_POS_QR_Config::save_config() mà modal cũ (AJAX tgs_pos_qr_front_save) và trang wp-admin dùng: luật bắt
 * buộc (2 ảnh + người điền), kiểm ảnh theo nội dung (JPG/PNG/WEBP/GIF ≤ 8MB), về "chờ duyệt" khi gửi lại — không có bản thứ hai.
 * Quyền: TGS_POS_QR_Config::can_submit() (đã đăng nhập, filter tgs_pos_qr_can_submit) như modal cũ.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Qr_Config_Gateway
{
    const NS = 'tgs-pos/v1';

    /** Khoá cấu hình trả cho màn React (bỏ id đính kèm / người gửi nội bộ). */
    const PUBLIC_KEYS = [
        'qr_image_url', 'bill_image_url', 'bill_shop_name', 'bill_address', 'bill_phone', 'bank_bin', 'bank_code', 'bank_name',
        'account_number', 'account_holder', 'submitter_name', 'submitter_role', 'contact_phone', 'shop_note', 'submitted_by_name',
        'submitted_at', 'submit_count',
    ];

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/qr-config', [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'read'], 'permission_callback' => [__CLASS__, 'can_use']],
            ['methods' => 'POST', 'callback' => [__CLASS__, 'save'], 'permission_callback' => [__CLASS__, 'can_use']],
        ]);
    }

    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (!class_exists('TGS_POS_QR_Config')) return new WP_Error('unavailable', 'Chức năng cấu hình QR chưa nạp.', ['status' => 503]);
        if (!TGS_POS_QR_Config::can_submit()) {
            return new WP_Error('rest_forbidden', 'Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang rồi gửi lại.', ['status' => 403]);
        }
        return true;
    }

    /** Cấu hình đang lưu + những thứ còn thiếu (đủ cho màn React vẽ lại như modal cũ). */
    public static function state()
    {
        $config = TGS_POS_QR_Config::get_shop_config();
        $public = [];
        foreach (self::PUBLIC_KEYS as $k) {
            $public[$k] = $k === 'submit_count' ? (int) ($config[$k] ?? 0) : (string) ($config[$k] ?? '');
        }
        $missing = TGS_POS_QR_Config::missing_items();
        return [
            'config' => $public,
            'missing' => (object) $missing,
            'configured' => count($missing) === 0,
            'canEdit' => (bool) TGS_POS_QR_Config::can_submit(),
            'banks' => array_values(TGS_POS_QR_Config::banks()),
            'shopName' => get_bloginfo('name'),
        ];
    }

    public static function read()
    {
        return rest_ensure_response(self::state());
    }

    /** @param WP_REST_Request $r */
    public static function save($r)
    {
        // save_config() tự wp_unslash() từng ô (nhận $_POST thô); REST đã bỏ slash → thêm lại cho đúng một lần.
        $result = TGS_POS_QR_Config::save_config(wp_slash((array) $r->get_body_params()));
        if (is_wp_error($result)) {
            $code = $result->get_error_code();
            $status = in_array($code, ['missing', 'not_confirmed', 'bad_type', 'too_big', 'upload_error'], true) ? 422 : 500;
            return new WP_Error($code, $result->get_error_message(), ['status' => $status]);
        }
        return rest_ensure_response(array_merge([
            'message' => 'Đã gửi đủ thông tin. Cảm ơn cửa hàng!',
            'qr_image_url' => $result['qr_image_url'],
            'bill_image_url' => $result['bill_image_url'],
            'submitted_by' => $result['submitter_name'] !== '' ? $result['submitter_name'] : $result['submitted_by_name'],
            'submitted_at' => mysql2date('H:i d/m/Y', $result['submitted_at']),
        ], self::state()));
    }
}

TGS_POS_Qr_Config_Gateway::init();
