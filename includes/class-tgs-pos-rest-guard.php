<?php
// [2026-12-22] PH-7 / SEC-06: REST màn sau bán theo đúng chế độ phân quyền POS của site (bảng cấp quyền) như trang POS và báo cáo AJAX.
/**
 * Khi quản trị mạng BẬT "phân quyền POS" cho một site (TGS_POS_Site_Permission, tuỳ chọn tgs_pos_permission_enabled), trang POS
 * (check_pos_access) và báo cáo AJAX (TGS_POS_Ajax_BCTK_Sales::can_view_blog) chỉ cho người được cấp trong bảng
 * {base_prefix}tgs_pos_site_permissions — không ngoại lệ, kể cả quản trị mạng. REST tgs-pos/v1 của các màn sau bán trước đây chỉ hỏi
 * TGS_POS_Permission::current_user_can_use_pos(), hàm này coi quyền `read` ở BẤT KỲ site nào là đủ nên người chưa được cấp (nhân viên
 * shop khác, subscriber) vẫn gọi thẳng REST được. Lớp này chỉ thêm đúng điều kiện của bảng cấp quyền:
 *   - site chưa bật phân quyền → null (giữ nguyên luật cũ, không đổi hành vi);
 *   - đã bật mà người dùng chưa được cấp ở site đang mở → WP_Error 403.
 * Không sửa TGS_POS_Permission (đường bán AJAX cũng dùng — I-0) và không đụng REST của màn bán (qr, fallback, customers).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Rest_Guard
{
    /** @return WP_Error|null WP_Error khi site bật phân quyền POS mà người dùng hiện tại chưa được cấp; null khi cho qua. */
    public static function site_denied()
    {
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
        return new WP_Error('rest_forbidden', 'Tài khoản chưa được cấp quyền POS ở cửa hàng này.', ['status' => 403]);
    }
}
