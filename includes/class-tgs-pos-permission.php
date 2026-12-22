<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Permission
{
    private static function get_blog_capabilities($user_id, $blog_id)
    {
        global $wpdb;

        $meta_key = $wpdb->get_blog_prefix($blog_id) . 'capabilities';
        $caps = get_user_meta($user_id, $meta_key, true);

        return is_array($caps) ? $caps : [];
    }

    private static function get_current_blog_capabilities($user_id)
    {
        return self::get_blog_capabilities($user_id, get_current_blog_id());
    }

    private static function has_pos_site_permission($user_id, $blog_id = null)
    {
        $user_id = (int) $user_id;
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();

        if ($user_id <= 0 || $blog_id <= 0) {
            return false;
        }

        if (class_exists('TGS_POS_Site_Permission')) {
            $manager = TGS_POS_Site_Permission::get_instance();
            if ($manager && method_exists($manager, 'is_permission_enabled') && method_exists($manager, 'user_can_access_pos_site')) {
                if ($manager->is_permission_enabled($blog_id)) {
                    return (bool) $manager->user_can_access_pos_site($user_id, $blog_id);
                }
            }
        }

        return false;
    }

    private static function is_pos_site_permission_enabled($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        if ($blog_id <= 0) {
            return false;
        }

        if (class_exists('TGS_POS_Site_Permission')) {
            $manager = TGS_POS_Site_Permission::get_instance();
            if ($manager && method_exists($manager, 'is_permission_enabled')) {
                return (bool) $manager->is_permission_enabled($blog_id);
            }
        }

        return false;
    }

    /** Mã lỗi ổn định khi tài khoản không được dùng POS ở site đang mở (REST, AJAX, trang /pos/, vé SSO). */
    const ERROR_FORBIDDEN_SITE = 'POS-AUTH-FORBIDDEN_SITE';
    /** Mã lỗi ổn định khi chưa đăng nhập. */
    const ERROR_NOT_LOGGED_IN = 'POS-AUTH-NOT_LOGGED_IN';
    const MESSAGE_FORBIDDEN_SITE = 'Tài khoản này không được dùng máy bán của cửa hàng này. Hãy nhờ quản trị thêm bạn vào cửa hàng với vai trò nhân viên (trên mức người đăng ký) hoặc cấp quyền POS.';

    /** Quyền chỉ của khách / người đăng ký (subscriber, customer của WooCommerce): không tính là nhân viên. */
    private static function is_baseline_cap($cap)
    {
        return $cap === 'read' || $cap === 'level_0';
    }

    /**
     * Người dùng có vai trò TRÊN mức người đăng ký ở site đang mở: role POS (tmd_pos_user) hoặc một vai trò (kể cả vai trò tự đặt)
     * có ít nhất một quyền ngoài `read` / `level_0`. subscriber và customer (chỉ `read`) không đạt. Chỉ hỏi site đang mở (wp_roles()).
     */
    private static function has_staff_role_on_current_blog($user_id)
    {
        $caps = self::get_current_blog_capabilities($user_id);
        if (!$caps) {
            return false;
        }
        $roles = function_exists('wp_roles') ? wp_roles() : null;
        foreach ($caps as $key => $granted) {
            if (!$granted) {
                continue;
            }
            if ($key === 'tmd_pos_user') {
                return true;
            }
            $role = $roles ? $roles->get_role($key) : null;
            if ($role) {
                foreach ((array) $role->capabilities as $cap => $on) {
                    if ($on && !self::is_baseline_cap($cap)) {
                        return true;
                    }
                }
                continue;
            }
            // Quyền gán thẳng cho người dùng (không qua vai trò): chỉ nhận quyền quản lý / soạn nội dung.
            if (in_array($key, ['manage_options', 'edit_posts'], true)) {
                return true;
            }
        }
        return false;
    }

    /** Có dòng cấp quyền POS cho người dùng ở site này (bảng {base_prefix}tgs_pos_site_permissions), bất kể chế độ phân quyền bật hay tắt. */
    private static function has_explicit_grant($user_id, $blog_id)
    {
        if (!class_exists('TGS_POS_Site_Permission')) {
            return false;
        }
        $manager = TGS_POS_Site_Permission::get_instance();
        if (!$manager || !method_exists($manager, 'user_can_access_pos_site')) {
            return false;
        }
        return (bool) $manager->user_can_access_pos_site((int) $user_id, (int) $blog_id);
    }

    /**
     * [2026-12-22] SEC-01/02/03/07 — chủ chốt 22/12: một chỗ duy nhất quyết ai được dùng POS ở site đang mở
     * (REST tgs-pos/v1, AJAX cũ, trang /pos/, vé SSO pos:sell).
     *
     *  - Chưa đăng nhập → 401 POS-AUTH-NOT_LOGGED_IN.
     *  - Site BẬT chế độ phân quyền POS (quản trị mạng bật) → chỉ người có tên trong bảng cấp quyền của site, không ngoại lệ
     *    (giữ đúng luật của trang POS check_pos_access và báo cáo AJAX từ trước).
     *  - Site TẮT chế độ phân quyền (mặc định) → qua khi: quản trị mạng; HOẶC được cấp quyền POS ở site này; HOẶC là thành viên site
     *    (is_user_member_of_blog) với vai trò trên mức người đăng ký. Còn lại (subscriber, customer, tài khoản không vai trò, nhân viên
     *    shop khác) → 403 POS-AUTH-FORBIDDEN_SITE.
     *  - Bộ lọc `tgs_pos_user_can_use_pos_site` (bool, user_id, blog_id) cho phép mở rộng.
     *
     * Chỉ quyết AI được dùng; không đổi cách tính, dữ liệu hay luồng bán.
     *
     * @return WP_Error|null null khi cho qua.
     */
    public static function site_access_error($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $user_id = (int) get_current_user_id();
        if (!is_user_logged_in() || $user_id <= 0) {
            return new WP_Error(self::ERROR_NOT_LOGGED_IN, 'Chưa đăng nhập.', ['status' => 401]);
        }

        if (self::is_pos_site_permission_enabled($blog_id)) {
            $ok = self::has_pos_site_permission($user_id, $blog_id);
        } else {
            $ok = (function_exists('is_super_admin') && is_super_admin($user_id))
                || self::has_explicit_grant($user_id, $blog_id)
                || ((!function_exists('is_user_member_of_blog') || is_user_member_of_blog($user_id, $blog_id))
                    && $blog_id === (int) get_current_blog_id()
                    && self::has_staff_role_on_current_blog($user_id));
        }
        $ok = (bool) apply_filters('tgs_pos_user_can_use_pos_site', $ok, $user_id, $blog_id);

        return $ok ? null : new WP_Error(self::ERROR_FORBIDDEN_SITE, self::MESSAGE_FORBIDDEN_SITE, ['status' => 403]);
    }

    public static function current_user_can_use_pos()
    {
        return self::site_access_error() === null;
    }
}
