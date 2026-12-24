<?php
// [2026-12-22] PH-7 / SEC-06: REST màn sau bán theo đúng chế độ phân quyền POS của site (bảng cấp quyền) như trang POS và báo cáo AJAX.
// [2026-12-22] SEC-01/02/03/07 (chủ chốt 22/12, PR đường bán riêng): cổng chung cho MỌI route tgs-pos/v1 (trừ route ký HMAC) và mọi action
// AJAX của plugin. Luật nằm ở một chỗ: TGS_POS_Permission::site_access_error().
/**
 * Ai được dùng POS ở site đang mở (chi tiết ở TGS_POS_Permission::site_access_error):
 *   - site bật chế độ phân quyền POS → chỉ người có trong bảng cấp quyền của site (như trang POS từ trước);
 *   - site tắt (mặc định) → quản trị mạng, người được cấp quyền POS ở site, hoặc thành viên site có vai trò trên mức người đăng ký.
 * Người khác nhận 403 mã POS-AUTH-FORBIDDEN_SITE (REST: WP_Error; AJAX: {success:false, data:{code, message}}).
 *
 * Cổng chạy TRƯỚC permission_callback / handler (rest_request_before_callbacks, admin_init ưu tiên 0) nên không cần sửa từng lớp REST;
 * can_use() cũ của từng lớp vẫn gọi site_denied() (cùng luật), giữ làm lớp thứ hai. Chỉ quyết AI được gọi, không đổi dữ liệu hay luồng bán.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Rest_Guard
{
    const NS = '/tgs-pos/v1/';

    /** Route có khoá / chữ ký riêng (không dùng cookie người dùng): cron, gương sổ, sự kiện kế toán. */
    const SIGNED_ROUTES = ['#^/tgs-pos/v1/cron/#', '#^/tgs-pos/v1/ledger-mirror$#', '#^/tgs-pos/v1/ketoan-events$#'];

    /**
     * Action AJAX không qua cổng: kiểm phiên (trả 401 riêng khi hết phiên), ghi lý do bị đăng xuất (SEC-05, xử lý riêng),
     * các màn chỉ quản trị mạng (đã tự kiểm is_super_admin, phải dùng được cả khi site bật phân quyền) và trang xem khoá cron (có mật khẩu).
     */
    const AJAX_OPEN = [
        'tgs_pos_check_session', 'tgs_pos_log_logout_reason',
        'tgs_pos_get_site_users', 'tgs_pos_save_site_permission', 'tgs_pos_get_user_site_permissions', 'tgs_pos_toggle_permission_mode',
        'tgs_pos_cron_info',
    ];

    public static function init()
    {
        add_filter('rest_request_before_callbacks', [__CLASS__, 'rest_gate'], 10, 3);
        add_action('admin_init', [__CLASS__, 'ajax_gate'], 0);
    }

    /** @return WP_Error|null WP_Error khi người dùng hiện tại không được dùng POS ở site đang mở; null khi cho qua. */
    public static function site_denied()
    {
        if (class_exists('TGS_POS_Permission') && method_exists('TGS_POS_Permission', 'site_access_error')) {
            return TGS_POS_Permission::site_access_error();
        }
        // Dự phòng khi thiếu lớp quyền: luật cũ của bảng cấp quyền.
        if (!class_exists('TGS_POS_Site_Permission')) {
            return null;
        }
        $manager = TGS_POS_Site_Permission::get_instance();
        $blog_id = (int) get_current_blog_id();
        if (!$manager || !method_exists($manager, 'is_permission_enabled') || !$manager->is_permission_enabled($blog_id)) {
            return null;
        }
        if ($manager->user_can_access_pos_site((int) get_current_user_id(), $blog_id)) {
            return null;
        }
        return new WP_Error('POS-AUTH-FORBIDDEN_SITE', 'Tài khoản chưa được cấp quyền POS ở cửa hàng này.', ['status' => 403]);
    }

    public static function is_signed_route($route)
    {
        foreach (self::SIGNED_ROUTES as $p) {
            if (preg_match($p, (string) $route)) {
                return true;
            }
        }
        return false;
    }

    /**
     * REST: chặn trước permission_callback cho mọi route tgs-pos/v1 dùng cookie người dùng.
     * @param mixed $response
     * @param array $handler
     * @param WP_REST_Request $request
     */
    public static function rest_gate($response, $handler, $request)
    {
        // Ẩn danh để permission_callback của từng route trả 401 như cũ (ma trận mục 1 kiểm mọi route đều chặn ẩn danh).
        if (is_wp_error($response) || !$request instanceof WP_REST_Request || !is_user_logged_in()) {
            return $response;
        }
        $route = (string) $request->get_route();
        if (strpos($route, self::NS) !== 0 || self::is_signed_route($route)) {
            return $response;
        }
        // Route công khai có tài liệu (mặc định không có).
        foreach ((array) apply_filters('tgs_pos_rest_public_routes', []) as $p) {
            if (is_string($p) && $p !== '' && @preg_match($p, $route)) {
                return $response;
            }
        }
        $denied = self::site_denied();
        return $denied ? $denied : $response;
    }

    /** Action AJAX này do plugin POS đăng ký (callback nằm trong thư mục plugin). */
    private static function is_pos_ajax_action($action)
    {
        global $wp_filter;
        $hook = 'wp_ajax_' . $action;
        if (empty($wp_filter[$hook]) || !is_object($wp_filter[$hook])) {
            return false;
        }
        $base = wp_normalize_path(dirname(__DIR__)) . '/';
        foreach ($wp_filter[$hook]->callbacks as $cbs) {
            foreach ($cbs as $c) {
                $f = $c['function'];
                try {
                    if (is_string($f) && strpos($f, '::') !== false) {
                        $f = explode('::', $f, 2);
                    }
                    $r = is_array($f) ? new ReflectionMethod(is_object($f[0]) ? get_class($f[0]) : $f[0], $f[1]) : new ReflectionFunction($f);
                } catch (\Throwable $e) {
                    continue;
                }
                if (strpos(wp_normalize_path((string) $r->getFileName()), $base) === 0) {
                    return true;
                }
            }
        }
        return false;
    }

    /** AJAX cũ: admin-ajax.php gọi admin_init trước wp_ajax_{action}; chặn ở đây, nonce của từng handler vẫn giữ. */
    public static function ajax_gate()
    {
        if (!function_exists('wp_doing_ajax') || !wp_doing_ajax() || !is_user_logged_in()) {
            return; // ẩn danh: WordPress chỉ chạy nopriv
        }
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash((string) $_REQUEST['action'])) : '';
        if ($action === '' || in_array($action, (array) apply_filters('tgs_pos_ajax_open_actions', self::AJAX_OPEN), true)) {
            return;
        }
        if (!self::is_pos_ajax_action($action)) {
            return;
        }
        $denied = self::site_denied();
        if (!$denied) {
            return;
        }
        $data = $denied->get_error_data();
        $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : 403;
        wp_send_json(['success' => false, 'data' => ['code' => $denied->get_error_code(), 'message' => $denied->get_error_message()]], $status);
    }
}
