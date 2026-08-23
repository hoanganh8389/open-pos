<?php

/**
 * GHI VẾT ĐÃ XEM HƯỚNG DẪN LẦN ĐẦU.
 *
 * Lưu vào option CỦA SHOP, không phải của từng nhân viên: cả quầy dùng chung
 * một máy và nhiều tài khoản, hướng dẫn lại từ đầu cho mỗi người là phiền.
 *
 * Muốn bật lại hướng dẫn cho một shop (ví dụ sau khi đổi giao diện lớn) thì
 * xoá option này là xong — không có trạng thái nào khác.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Onboarding
{
    const OPTION_SEEN = 'tgs_pos_tour_seen';

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_tour_seen', [__CLASS__, 'mark_seen']);
    }

    /**
     * Đánh dấu shop này đã xem hướng dẫn.
     *
     * Trả 204 rỗng: trình duyệt gửi bằng sendBeacon nên không đọc phản hồi,
     * trả JSON ở đây chỉ tốn byte.
     */
    public static function mark_seen()
    {
        if (!check_ajax_referer('tmd_pos_nonce', 'nonce', false) || !is_user_logged_in()) {
            status_header(204);
            exit;
        }

        update_option(self::OPTION_SEEN, current_time('mysql'), false);

        status_header(204);
        exit;
    }
}

TGS_POS_Onboarding::init();
