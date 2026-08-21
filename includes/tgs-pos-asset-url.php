<?php

/**
 * ĐƯỜNG DẪN ẢNH / TỆP TĨNH KÈM DẤU PHIÊN BẢN
 * =============================================================================
 *
 * VÌ SAO CẦN: thay ảnh nền nhưng GIỮ NGUYÊN TÊN FILE thì trình duyệt không tải
 * lại — nó thấy đúng cái URL đã có trong bộ nhớ đệm và dùng luôn bản cũ. Máy ở
 * shop có thể giữ bản cũ hàng tuần, còn người vừa up ảnh lên thì tưởng deploy
 * hỏng. Đã xảy ra đúng như vậy với banner Quốc Khánh.
 *
 * Cách xử lý: nối `?v=<thời điểm sửa file>` vào URL. Sửa ảnh là con số đổi, tức
 * là URL đổi, tức là trình duyệt buộc phải tải bản mới. Không sửa gì thì con số
 * giữ nguyên và bộ nhớ đệm vẫn phát huy tác dụng như thường.
 *
 * Đây đúng là cách plugin đang dùng cho CSS/JS (xem pos-layout-common.php) —
 * file này chỉ gom lại một chỗ để ảnh cũng được như vậy.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

if (!function_exists('tgs_pos_asset_url')) {
    /**
     * URL của một tệp tĩnh trong plugin, kèm dấu phiên bản theo thời điểm sửa.
     *
     * @param string $relative Đường dẫn tính từ gốc plugin, ví dụ
     *                         'assets/images/banner_ban_hang_quoc_khanh.webp'.
     * @return string
     */
    function tgs_pos_asset_url($relative)
    {
        $relative = ltrim((string) $relative, '/');
        $url = TMDPOS_PLUGIN_URL . $relative;
        $path = TMDPOS_PLUGIN_PATH . $relative;

        /*
         * Không có file thật thì trả URL trơn. Nối ?v=0 vào chỉ làm khó chẩn
         * đoán: nhìn URL tưởng đã có dấu phiên bản, mà thật ra file không tồn
         * tại nên trình duyệt vẫn 404.
         */
        if (!file_exists($path)) {
            return $url;
        }

        return $url . '?v=' . filemtime($path);
    }
}
