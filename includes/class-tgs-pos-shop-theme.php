<?php

/**
 * GIAO DIỆN MÀN BÁN HÀNG — chọn riêng cho từng website.
 * =============================================================================
 *
 * Khác với giao diện MÀN CHỜ (templates/front/partials/splash/splash-config.php):
 * màn chờ chọn bằng hằng số trong code, cả hệ thống dùng chung. Còn cái này lưu
 * bằng option nên MỖI SITE tự chọn kiểu của mình — shop này để Trung Thu, shop
 * kia vẫn mặc định, không ai ảnh hưởng ai.
 *
 * Giao diện chỉ đổi NỀN và MÀU. Toàn bộ code bán hàng, tính tiền, tồn kho phía
 * sau không đụng tới một dòng nào — đây là ranh giới phải giữ, đổi giao diện mà
 * sờ vào logic bán hàng thì mỗi mùa lễ lại thành một đợt sửa nghiệp vụ.
 *
 * ── THÊM MỘT GIAO DIỆN MỚI (Tết, Noel…) ────────────────────────────────────
 *
 *   1. Copy templates/front/partials/shop-theme/theme-trung-thu.php thành file mới
 *   2. Khai thêm một khối vào mảng trong themes()
 *   3. Xong. Menu "Giao diện bán hàng" tự hiện thêm lựa chọn.
 *
 * Xem thử nhanh không cần lưu: thêm ?shop_theme=trung_thu vào URL màn POS.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Shop_Theme
{
    const OPTION = 'tgs_pos_shop_theme';
    const DEFAULT_KEY = 'mac_dinh';

    /**
     * Site này đã có người mở menu chọn giao diện lần nào chưa.
     *
     * Dùng để tắt phần tô nổi bật trên nút menu: nổi bật là để BÁO CÓ TÍNH NĂNG
     * MỚI, xem một lần là hết việc của nó. Để nổi mãi thì thành nhiễu, và nhân
     * viên bắt đầu bỏ qua mọi thứ được tô nổi bật — kể cả cái thật sự cần.
     */
    const SEEN_OPTION = 'tgs_pos_shop_theme_seen';

    /**
     * Danh mục giao diện.
     *
     *   label       — tên hiển thị trong menu chọn
     *   note        — mô tả ngắn, để người chọn biết mình sắp thấy gì
     *   shell_class — class gắn vào khung POS. Mọi CSS của giao diện PHẢI nằm
     *                 dưới class này, để tắt giao diện là sạch hoàn toàn.
     *   file        — file CSS + lớp nền riêng (trong partials/shop-theme/)
     *   preview     — ảnh nền dùng làm hình xem trước ở menu chọn
     *   preview_bg  — dùng khi giao diện KHÔNG có ảnh: một giá trị CSS
     *                 background để vẽ ô xem trước, thay vì bỏ trống
     */
    public static function themes()
    {
        $themes = [
            self::DEFAULT_KEY => [
                'label'       => 'Mặc định',
                'note'        => 'Nền trắng xanh nguyên bản, không ảnh nền.',
                'shell_class' => '',
                'file'        => '',
                'preview'     => '',
            ],

            'trung_thu' => [
                'label'       => 'Trung Thu',
                'note'        => 'Ảnh nền trăng rằm làm chìm, tông tím sen.',
                'shell_class' => 'pos-shop-theme--trung-thu',
                'file'        => 'theme-trung-thu.php',
                'preview'     => 'anh_nen_ban_hang.webp',
            ],

            'quoc_khanh' => [
                'label'       => 'Quốc Khánh 2/9',
                'note'        => 'Ảnh nền cờ hoa làm chìm, tông đỏ — vàng sao, dải cờ chạy ở mép trên.',
                'shell_class' => 'pos-shop-theme--quoc-khanh',
                'file'        => 'theme-quoc-khanh.php',
                'preview'     => 'banner_ban_hang_quoc_khanh.webp',
            ],

            /*
             * HAI BẢN CHO MÀN CHẠM.
             *
             * Khác các giao diện còn lại ở chỗ: chúng không chỉ đổi màu mà đổi
             * cả CÁCH BÀY — nút to lên, cột ít đi, bảng hàng thành thẻ. Shop tự
             * chọn theo máy đang dùng ở quầy; hệ thống không tự đoán.
             */
            'may_tinh_bang' => [
                'label'       => 'Máy tính bảng',
                'note'        => 'Nút to, chữ lớn, màn hẹp tự giấu bớt cột. Tông xanh mòng két.',
                'shell_class' => 'pos-shop-theme--tablet',
                'file'        => 'theme-may-tinh-bang.php',
                'preview'     => '',
                'preview_bg'  => 'linear-gradient(150deg, #0F766E 0%, #14B8A6 45%, #E7F1F0 100%)',
            ],

            'dien_thoai' => [
                'label'       => 'Điện thoại',
                'note'        => 'Bảng hàng thành thẻ, tổng tiền và nút Thanh toán dính đáy màn.',
                'shell_class' => 'pos-shop-theme--mobile',
                'file'        => 'theme-dien-thoai.php',
                'preview'     => '',
                'preview_bg'  => 'linear-gradient(150deg, #4F46E5 0%, #7C3AED 45%, #EDECFD 100%)',
            ],

            'xanh_la' => [
                'label'       => 'Xanh lá',
                'note'        => 'Tông xanh lá trên nền trắng ngà, nhẹ mắt cho ca dài.',
                'shell_class' => 'pos-shop-theme--xanh-la',
                'file'        => 'theme-xanh-la.php',
                'preview'     => '',
                'preview_bg'  => 'radial-gradient(120% 100% at 0% 100%, #CFE6C7 0%, transparent 62%), '
                                 . 'radial-gradient(120% 100% at 100% 0%, #DCEFD6 0%, transparent 62%), #F5FAF3',
            ],

            'co_dien' => [
                'label'       => 'Cổ điển — HTsoft',
                'note'        => 'Nền xanh thép, khung vuông, bảng kẻ ô như phần mềm cũ.',
                'shell_class' => 'pos-shop-theme--co-dien',
                'file'        => 'theme-co-dien.php',
                'preview'     => '',
                // Không có ảnh nền — vẽ ô xem trước bằng chính tông màu của nó
                'preview_bg'  => 'linear-gradient(160deg, #DCE9F7 0%, #CFE0F5 55%, #F2F7FD 100%)',
            ],
        ];

        return apply_filters('tgs_pos_shop_themes', $themes);
    }

    /**
     * Khoá giao diện đang dùng của site này.
     *
     * Thứ tự ưu tiên:
     *   1. ?shop_theme=... trên URL — xem thử, KHÔNG lưu, không ảnh hưởng ai
     *   2. Option của site
     *   3. Mặc định
     */
    public static function active_key()
    {
        $themes = self::themes();

        if (!empty($_GET['shop_theme'])) {
            $preview = sanitize_key(wp_unslash($_GET['shop_theme']));
            if (isset($themes[$preview])) {
                return $preview;
            }
        }

        $key = sanitize_key((string) get_option(self::OPTION, self::DEFAULT_KEY));

        return isset($themes[$key]) ? $key : self::DEFAULT_KEY;
    }

    /** Mô tả giao diện đang dùng, luôn hợp lệ. */
    public static function active()
    {
        $key = self::active_key();
        $themes = self::themes();

        $theme = $themes[$key];
        $theme['key'] = $key;

        return $theme;
    }

    /**
     * Lưu lựa chọn cho site này.
     *
     * Khoá lạ thì quay về mặc định chứ không lưu nguyên trạng: option chứa một
     * khoá không có trong danh mục thì mỗi lần đọc lại phải rơi về mặc định,
     * mà menu chọn lại không sáng ô nào — nhìn như hỏng.
     *
     * @return string Khoá thực sự được lưu.
     */
    public static function save($key)
    {
        $key = sanitize_key((string) $key);
        if (!isset(self::themes()[$key])) {
            $key = self::DEFAULT_KEY;
        }

        update_option(self::OPTION, $key, false);

        return $key;
    }

    /** Site này đã mở menu chọn giao diện lần nào chưa. */
    public static function has_been_seen()
    {
        return (bool) get_option(self::SEEN_OPTION, 0);
    }

    /**
     * Ghi nhận đã xem. Gọi lúc TRANG CHỌN được mở, không phải lúc lưu — chỉ cần
     * biết là có tính năng đó, xem xong không đổi gì cũng là đã biết.
     */
    public static function mark_seen()
    {
        if (!self::has_been_seen()) {
            update_option(self::SEEN_OPTION, 1, false);
        }
    }

    /** Quay về giao diện mặc định. */
    public static function reset()
    {
        return self::save(self::DEFAULT_KEY);
    }

    /**
     * Nạp CSS + lớp nền của giao diện đang dùng.
     *
     * Gọi TRONG khung POS. Giao diện mặc định không có file nên không nạp gì —
     * site nào không chọn gì thì không tốn thêm một byte nào.
     */
    public static function render()
    {
        $theme = self::active();
        $file = (string) ($theme['file'] ?? '');
        if ($file === '') {
            return;
        }

        $path = TMDPOS_PLUGIN_PATH . 'templates/front/partials/shop-theme/' . $file;
        if (file_exists($path)) {
            include $path;
        }
    }

    /* -------------------------------------------------------------------------
     * Lưu lựa chọn từ trang cấu hình
     * ---------------------------------------------------------------------- */

    public static function register()
    {
        add_action('wp_ajax_tgs_pos_save_shop_theme', [__CLASS__, 'ajax_save']);
    }

    /**
     * Đây là cài đặt của CẢ SITE, không phải của riêng người bấm — nên chặn
     * bằng đúng quyền dùng POS, không nhận mọi người đã đăng nhập.
     */
    private static function current_user_can_access_pos()
    {
        if (class_exists('TGS_POS_Permission')) {
            return TGS_POS_Permission::current_user_can_use_pos();
        }

        return is_user_logged_in() && current_user_can('read');
    }

    public static function ajax_save()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền đổi giao diện.'], 403);
        }

        $saved = self::save($_POST['theme'] ?? '');

        wp_send_json_success([
            'theme' => $saved,
            'label' => (string) (self::themes()[$saved]['label'] ?? $saved),
        ]);
    }

    /** Đường dẫn ảnh xem trước, rỗng nếu giao diện không khai. */
    public static function preview_url($theme)
    {
        $file = is_array($theme) ? (string) ($theme['preview'] ?? '') : '';
        if ($file === '') {
            return '';
        }

        return TMDPOS_PLUGIN_URL . 'assets/images/' . $file;
    }

    /**
     * Giá trị CSS background cho ô xem trước.
     *
     * Ưu tiên ảnh; không có ảnh thì dùng preview_bg. Giao diện không khai gì cả
     * (bản mặc định) thì trả rỗng và ô xem trước hiện chữ "Nền trắng".
     */
    public static function preview_style($theme)
    {
        $url = self::preview_url($theme);
        if ($url !== '') {
            return "url('" . esc_url($url) . "')";
        }

        $bg = is_array($theme) ? trim((string) ($theme['preview_bg'] ?? '')) : '';

        return $bg;
    }
}
