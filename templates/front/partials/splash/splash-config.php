<?php

/**
 * CẤU HÌNH GIAO DIỆN MÀN CHỜ POS
 * =============================================================================
 *
 * 👉 MUỐN ĐỔI GIAO DIỆN THÌ SỬA ĐÚNG MỘT DÒNG: hằng TGS_POS_SPLASH_THEME bên dưới.
 *
 *      'mac_dinh'  → giao diện xanh dương nguyên bản
 *      'trung_thu' → giao diện Trung Thu (trăng, đèn lồng, thỏ ngọc)
 *      'tu_dong'   → tự đổi theo lịch trong năm, hết mùa tự quay về mặc định
 *
 * Chỉ MÀN CHỜ bị ảnh hưởng. Toàn bộ code bán hàng, tính tiền, tồn kho phía sau
 * không đụng tới một dòng nào.
 *
 * Thêm giao diện mới cho mùa khác (Tết, Noel, sinh nhật công ty…):
 *   1. Copy templates/front/partials/splash/theme-trung-thu.php thành file mới
 *   2. Khai thêm một khối vào mảng trong tgs_pos_splash_themes()
 *   3. Đổi hằng bên dưới, hoặc thêm mốc ngày vào tgs_pos_splash_auto_theme()
 *
 * Xem thử nhanh không cần sửa file: thêm ?splash_theme=trung_thu vào URL.
 */

if (!defined('ABSPATH')) {
    exit;
}

/* -----------------------------------------------------------------------------
 * 🎨 CHỌN GIAO DIỆN Ở ĐÂY
 * -------------------------------------------------------------------------- */
if (!defined('TGS_POS_SPLASH_THEME')) {
    define('TGS_POS_SPLASH_THEME', 'mac_dinh');
}

/* -----------------------------------------------------------------------------
 * Lịch tự đổi giao diện theo mùa (chỉ dùng khi để 'tu_dong')
 *
 * Trung Thu là rằm tháng 8 âm lịch nên rơi vào ngày dương khác nhau mỗi năm →
 * ghi thẳng khoảng ngày dương cho từng năm, chắc chắn đúng và dễ kiểm tra hơn
 * là đi tính lịch âm trong code.
 * -------------------------------------------------------------------------- */
if (!function_exists('tgs_pos_splash_seasons')) {
    function tgs_pos_splash_seasons()
    {
        /*
         * [ ngày bắt đầu, ngày kết thúc, giao diện ] — tính theo giờ Việt Nam
         *
         * ⚠ HÀM LẤY KHOẢNG ĐẦU TIÊN KHỚP, KHÔNG PHẢI KHOẢNG KHỚP NHẤT. Hai mùa
         * chồng ngày lên nhau thì mùa đứng sau không bao giờ chạy, mà chẳng có
         * gì báo lỗi. Đã dính đúng lỗi này hai lần: mốc chạy thử Trung Thu
         * 01–31/8 nuốt trọn mùa Quốc Khánh, và Trung Thu 2027 mở từ 30/8 đè lên
         * 2/9. Có test soi chồng ngày trong test-splash-theme.js.
         *
         * Lịch này phải TRÙNG với TGS_Seasonal_Login::seasons() bên plugin
         * tgs-seasonal-login — màn đăng nhập và màn chờ nối tiếp nhau trong cùng
         * một lần vào ca, hai bên lệch mùa thì nhân viên đăng nhập thấy cờ đỏ
         * rồi chờ thấy đèn lồng.
         */
        return [
            /*
             * Quốc Khánh: 20/8 → 3/9, rồi nối thẳng sang Trung Thu. Quốc Khánh
             * rơi đúng 2/9 dương lịch hằng năm nên khai một lần dùng mãi, không
             * như Trung Thu phải ghi từng năm theo rằm tháng 8 âm.
             */
            ['2026-08-20', '2026-09-03', 'quoc_khanh'],
            ['2027-08-20', '2027-09-03', 'quoc_khanh'],

            ['2025-09-20', '2025-10-08', 'trung_thu'],
            ['2026-09-04', '2026-09-28', 'trung_thu'],
            ['2027-09-04', '2027-09-17', 'trung_thu'],
        ];
    }
}

if (!function_exists('tgs_pos_splash_auto_theme')) {
    /** Giao diện hợp với ngày hôm nay, không rơi vào mùa nào thì về mặc định. */
    function tgs_pos_splash_auto_theme()
    {
        $today = current_time('Y-m-d');

        foreach (tgs_pos_splash_seasons() as $season) {
            list($from, $to, $theme) = $season;
            if ($today >= $from && $today <= $to) {
                return $theme;
            }
        }

        return 'mac_dinh';
    }
}

/* -----------------------------------------------------------------------------
 * Danh mục giao diện
 * -------------------------------------------------------------------------- */
if (!function_exists('tgs_pos_splash_themes')) {
    /**
     * Mỗi giao diện khai:
     *   label        — tên hiển thị, để người sau đọc code biết đây là gì
     *   wrap_class   — class bọc ngoài #pos-startup-splash. Đặt riêng biệt để
     *                  CSS giao diện không đụng vào chỗ nào khác trong POS.
     *   file         — file CSS + trang trí riêng (nằm cùng thư mục này)
     *   title        — dòng tiêu đề lớn
     *   subtitle     — dòng chữ màu ngay dưới tiêu đề
     *   subtitle_sm  — dòng chữ nhỏ mờ
     *   thanks_*     — hộp lời nhắn ở giữa màn hình
     */
    function tgs_pos_splash_themes()
    {
        return [
            'mac_dinh' => [
                'label'        => 'Mặc định (xanh dương)',
                'wrap_class'   => 'giao_dien_mac_dinh',
                'file'         => '',   // dùng nguyên CSS gốc, không cần file riêng
                'title'        => 'POS Bán Hàng',
                'subtitle'     => 'Đang chuẩn bị mọi thứ cho bạn...',
                'subtitle_sm'  => 'Hệ thống sẽ sẵn sàng trong giây lát 💙',
                'thanks_emoji' => '👋',
                'thanks_title' => 'Cảm ơn bạn đã kiên nhẫn chờ đợi!',
                'thanks_text'  => 'Chúng tôi đang chuẩn bị trải nghiệm tốt nhất cho bạn.',
            ],

            'quoc_khanh' => [
                'label'        => 'Quốc Khánh 2/9',
                'wrap_class'   => 'giao_dien_quoc_khanh',
                'file'         => 'theme-quoc-khanh.php',
                'title'        => 'POS Bán Hàng',
                'subtitle'     => 'Chào mừng Quốc Khánh 2/9 — Tự hào là người Việt Nam!',
                'subtitle_sm'  => 'Hệ thống sẽ sẵn sàng trong giây lát 🇻🇳',
                'thanks_emoji' => '🇻🇳',
                'thanks_title' => 'Tự hào hàng Việt — Vững bước tương lai ❤️',
                'thanks_text'  => 'Chúc bạn một ngày làm việc hiệu quả và tràn đầy năng lượng!',
            ],

            'trung_thu' => [
                'label'        => 'Trung Thu',
                'wrap_class'   => 'giao_dien_trung_thu',
                'file'         => 'theme-trung-thu.php',
                'title'        => 'POS Bán Hàng',
                'subtitle'     => 'Chúc bạn một mùa Trung Thu an lành và trọn vẹn!',
                'subtitle_sm'  => 'Hệ thống sẽ sẵn sàng trong giây lát 🏮',
                'thanks_emoji' => '🏮',
                'thanks_title' => 'Trung Thu là tết đoàn viên 🌕',
                'thanks_text'  => 'Chúc bạn và gia đình có những khoảnh khắc ấm áp bên nhau!',
            ],
        ];
    }
}

if (!function_exists('tgs_pos_splash_active_theme')) {
    /**
     * Giao diện đang dùng. Thứ tự ưu tiên, cái trên đè cái dưới:
     *   1. ?splash_theme=... trên URL   — xem thử, không ảnh hưởng ai khác
     *   2. Bộ lọc tgs_pos_splash_theme  — cho code khác can thiệp nếu cần
     *   3. Hằng TGS_POS_SPLASH_THEME    — chỗ chỉnh tay thường ngày
     *
     * @return array Mảng mô tả giao diện, luôn hợp lệ.
     */
    function tgs_pos_splash_active_theme()
    {
        $themes = tgs_pos_splash_themes();
        $key = TGS_POS_SPLASH_THEME;

        $key = apply_filters('tgs_pos_splash_theme', $key);

        if (!empty($_GET['splash_theme'])) {
            $key = sanitize_key(wp_unslash($_GET['splash_theme']));
        }

        if ($key === 'tu_dong') {
            $key = tgs_pos_splash_auto_theme();
        }

        if (!isset($themes[$key])) {
            $key = 'mac_dinh';
        }

        $theme = $themes[$key];
        $theme['key'] = $key;

        return $theme;
    }
}

if (!function_exists('tgs_pos_splash_render_theme_assets')) {
    /**
     * In CSS + phần trang trí riêng của giao diện đang dùng.
     * Gọi ngay trước khối markup màn chờ.
     */
    function tgs_pos_splash_render_theme_assets(array $theme)
    {
        if (empty($theme['file'])) {
            return;
        }

        $path = TMDPOS_PLUGIN_PATH . 'templates/front/partials/splash/' . $theme['file'];
        if (file_exists($path)) {
            include $path;
        }
    }
}
