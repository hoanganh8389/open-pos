<?php

/**
 * LUỒNG BÁN HÀNG MÀN CHẠM — BẢN 2 (mobile-v2).
 * =============================================================================
 *
 * Bản màn chạm cũ (theme-dien-thoai.php) là CSS phủ lên đúng cái DOM của máy
 * bàn: mọi khối của màn PC bị nhét vào một màn 390px. Bản này đi hướng khác —
 * mỗi màn một việc, đi từng bước, như phần mềm bán hàng trên điện thoại.
 *
 * ── RANH GIỚI PHẢI GIỮ ────────────────────────────────────────────────────
 *
 * Đây CHỈ là lớp hiển thị. Nó dùng lại nguyên khối trạng thái và toàn bộ hàm
 * của màn PC (cùng một `x-data="initPosApp()"`):
 *
 *   - Thêm hàng      → addSelectedCompactSearchProducts(), selectProductFromSearch()
 *   - Khách hàng     → searchCustomer(), selectCustomer()
 *   - Khuyến mãi     → togglePromotionSelectionRow()
 *   - Thu tiền       → submitOrder() → tgs_pos_save_order
 *   - Cổng thuế      → viettelItemReview (modal cũ, chỉ bày lại cho khổ hẹp)
 *
 * Không có hàm nào ở đây tự lắp `products[]`, tự tính giảm giá hay tự gọi
 * `tgs_pos_save_order`. Đơn tạo từ điện thoại phải trùng từng cột với đơn tạo
 * từ máy bàn — đó là điều kiện để bản này còn được tồn tại.
 *
 * ── BẬT / TẮT ─────────────────────────────────────────────────────────────
 *
 * MẶC ĐỊNH BẬT. Mọi máy có bề ngang dưới 1024px đi luồng này; máy bàn không
 * đổi gì.
 *
 *   Tắt cho site này:  update_option('tgs_pos_mobile_v2', 0)
 *   Tắt cho tất cả:    add_filter('tgs_pos_mobile_v2_enabled', '__return_false');
 *   Xem thử trên máy tính: thêm ?shop_theme=dien_thoai_v2 vào URL màn POS
 *
 * Vẫn giữ công tắc dù đã bật mặc định: có shop nào dùng không quen thì tắt
 * riêng shop đó bằng một option, không phải revert code cho cả 650 shop.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Mobile_V2
{
    const OPTION = 'tgs_pos_mobile_v2';

    /** Khoá giao diện dùng cho việc xem thử qua ?shop_theme= */
    const KEY_PHONE  = 'dien_thoai_v2';
    const KEY_TABLET = 'may_tinh_bang_v2';

    /** Thư mục chứa toàn bộ màn của bản này */
    const DIR = 'templates/front/partials/mobile-v2/';

    public static function init()
    {
        add_filter('tgs_pos_shop_themes', [__CLASS__, 'register_themes']);
    }

    /**
     * Khai hai khoá giao diện để `?shop_theme=` xem thử được trên máy tính.
     *
     * Cả hai đánh dấu 'auto_only' nên KHÔNG hiện trong menu chọn và KHÔNG lưu
     * được vào option giao diện — giống hệt hai bản màn chạm cũ. Việc bật thật
     * đi qua option riêng (self::OPTION), không đi qua menu giao diện: đây là
     * đổi cả luồng thao tác chứ không phải đổi màu nền.
     */
    public static function register_themes($themes)
    {
        if (!is_array($themes)) {
            return $themes;
        }

        $themes[self::KEY_PHONE] = [
            'label'       => 'Điện thoại — bản 2',
            'note'        => 'Luồng từng bước: chọn hàng → giỏ → khách → khuyến mãi → thu tiền.',
            /*
             * Để RỖNG có chủ ý. Class của bản này do chính TGS_POS_Mobile_V2
             * gắn (shell_class() + body_class()), không đi qua bảng giao diện —
             * hai khoá ở đây chỉ tồn tại để ?shop_theme= nhận ra và xem thử
             * được. Khai class ở cả hai nơi là có ngày một nơi đổi, một nơi
             * quên, rồi CSS không ăn mà chẳng có lỗi nào báo.
             */
            'shell_class' => '',
            'file'        => '',
            'preview'     => '',
            'preview_bg'  => 'linear-gradient(150deg, #0B63CE 0%, #3E8BE8 45%, #EAF1FE 100%)',
            'auto_only'   => true,
        ];

        $themes[self::KEY_TABLET] = [
            'label'       => 'Máy tính bảng — bản 2',
            'note'        => 'Cùng bộ màn với bản điện thoại, nới rộng cho khổ ngang.',
            'shell_class' => '',
            'file'        => '',
            'preview'     => '',
            'preview_bg'  => 'linear-gradient(150deg, #0B63CE 0%, #3E8BE8 45%, #EAF1FE 100%)',
            'auto_only'   => true,
        ];

        return $themes;
    }

    /**
     * Site này có đang dùng luồng mới không.
     *
     * MẶC ĐỊNH BẬT (get_option trả 1 khi chưa ai lưu gì). Shop nào muốn quay về
     * bản cũ thì lưu 0 — chỉ shop đó đổi, không ai khác bị ảnh hưởng.
     */
    public static function enabled()
    {
        return (bool) apply_filters(
            'tgs_pos_mobile_v2_enabled',
            (int) get_option(self::OPTION, 1) === 1
        );
    }

    /**
     * Lần dựng trang NÀY có dùng luồng mới không.
     *
     * Hai đường vào, và chỉ hai:
     *
     *   1. ?shop_theme=dien_thoai_v2  — xem thử, chạy được cả trên máy tính,
     *      không phụ thuộc option. Để còn xem trước khi bật cho shop.
     *   2. Option đã bật VÀ khổ màn đang mở là màn chạm (< 1024px).
     *
     * Khổ màn đọc từ cookie tgs_pos_ux do JS đo — dùng lại đúng cơ chế của
     * TGS_POS_Shop_Theme, không đẻ thêm cách đo thứ hai.
     */
    public static function is_active()
    {
        if (!class_exists('TGS_POS_Shop_Theme')) {
            return false;
        }

        $key = TGS_POS_Shop_Theme::active_key();
        if ($key === self::KEY_PHONE || $key === self::KEY_TABLET) {
            return true;
        }

        if (!self::enabled()) {
            return false;
        }

        return in_array(TGS_POS_Shop_Theme::device_band(), ['mobile', 'tablet'], true);
    }

    /** Khổ đang dựng có phải máy tính bảng không — chỉ để nới bề ngang. */
    public static function is_tablet()
    {
        if (!class_exists('TGS_POS_Shop_Theme')) {
            return false;
        }

        if (TGS_POS_Shop_Theme::active_key() === self::KEY_TABLET) {
            return true;
        }

        return TGS_POS_Shop_Theme::device_band() === 'tablet';
    }

    /**
     * Class gắn ở KHUNG. Mọi CSS bày màn nằm dưới nó.
     *
     * Bản máy tính bảng mang CẢ HAI class: cách bày là của bản điện thoại,
     * class tablet chỉ dùng cho phần nới rộng. Nuôi hai bộ CSS song song thì
     * sớm muộn hai máy cũng hiện hai kiểu.
     */
    public static function shell_class()
    {
        return 'pos-mobile-v2' . (self::is_tablet() ? ' pos-mobile-v2--tablet' : '');
    }

    /**
     * Class gắn ở BODY, không chỉ ở khung.
     *
     * Các hộp thoại dùng chung (chọn lô, kiểm giỏ, cổng thuế) được in ở gốc
     * trang, NGOÀI khung — CSS bọc trong class của khung không với tới. Cần một
     * mốc neo ở ngoài cùng để bày lại chúng cho vừa khổ hẹp.
     */
    public static function body_class()
    {
        return 'pos-theme-mobile-v2' . (self::is_tablet() ? ' pos-theme-mobile-v2-tablet' : '');
    }

    /** Nạp một màn. Tên file không có đuôi. */
    public static function screen($name)
    {
        $path = TMDPOS_PLUGIN_PATH . self::DIR . $name . '.php';
        if (file_exists($path)) {
            include $path;
        }
    }

    /** Dựng cả vỏ + toàn bộ màn. Gọi trong khung POS, thay cho thân màn PC. */
    public static function render()
    {
        self::screen('vo-man');
    }
}

TGS_POS_Mobile_V2::init();
