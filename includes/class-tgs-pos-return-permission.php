<?php
/**
 * QUYỀN "HOÀN HÀNG (KHÔNG ĐỔI TRẢ)" THEO CHỨC VỤ.
 * =============================================================================
 *
 * Chức vụ lấy từ plugin tgs-multisite-hierarchy (Quản lý nhân viên →
 * Sửa thông tin → Chức vụ), lưu ở site option tgs_staff_management_data.
 *
 *   - Chức vụ "Nhân viên" (position_id = 'staff', cũng là MẶC ĐỊNH — user chưa
 *     được thêm vào danh sách cũng tính là Nhân viên) → KHÔNG được hoàn.
 *   - Mọi chức vụ khác (Giám đốc, Quản lý cửa hàng… hoặc chức vụ tự thêm như
 *     "Kế toán") → được hoàn.
 *   - Super admin KHÔNG được miễn — bắt buộc khai chức vụ như mọi người.
 *   - Không có plugin tgs-multisite-hierarchy → không chặn ai.
 *
 * CHỈ chặn luồng "Hoàn hàng (không đổi trả)". Luồng "Hoàn hàng kết hợp đổi
 * trả" không đi qua endpoint tgs_pos_commit_return_order nên không bị ảnh hưởng.
 *
 * Chặn ở MÁY CHỦ (tgs_pos_commit_return_order, và tgs_pos_prepare_return_order
 * khi JS gửi mode=plain để báo ngay lúc bấm nút) — giao diện chỉ hiện lời báo.
 *
 * Đổi luật: add_filter('tgs_pos_plain_return_blocked', fn($blocked, $user_id, $position_id) => ..., 10, 3);
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Return_Permission
{
    const MESSAGE = 'Chức năng này dành cho kế toán, vui lòng liên hệ admin nếu cần gấp.';
    const ERROR_CODE = 'return_forbidden';

    /** Chức vụ của user theo cấu hình nhân viên ('' nếu không có plugin). */
    public static function position_id($user_id = 0)
    {
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        if (!class_exists('TGS_Staff_Data')) {
            return '';
        }
        $staff = TGS_Staff_Data::get_staff($user_id);
        $pos = is_array($staff) ? trim((string) ($staff['position_id'] ?? '')) : '';
        return $pos !== '' ? $pos : 'staff'; // chưa khai = mặc định Nhân viên
    }

    /** User có bị chặn "Hoàn hàng (không đổi trả)" không. */
    public static function plain_return_blocked($user_id = 0)
    {
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        $position = self::position_id($user_id);
        // Không miễn trừ Super Admin: ai cũng phải được khai chức vụ khác "Nhân viên".
        $blocked = $user_id > 0 && $position === 'staff';
        return (bool) apply_filters('tgs_pos_plain_return_blocked', $blocked, $user_id, $position);
    }

    /** Dừng request AJAX nếu user bị chặn. */
    public static function guard_ajax()
    {
        if (self::plain_return_blocked()) {
            wp_send_json_error([
                'message' => self::MESSAGE,
                'code'    => self::ERROR_CODE,
            ], 403);
        }
    }
}
