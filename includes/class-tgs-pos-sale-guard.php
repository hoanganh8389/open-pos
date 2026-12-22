<?php

/**
 * CỔNG RA ĐƠN: KHUNG GIỜ BÁN + BÁN TRÊN THIẾT BỊ DI ĐỘNG.
 * =============================================================================
 *
 * Chạy ở đầu TGS_POS_Ajax_Order::save_order() — cổng DUY NHẤT tạo đơn bán của
 * POS (bán thường, ghi thu sau, đối trừ phiếu hoàn, tạo QR chuyển khoản, và cả
 * giao diện điện thoại mobile-v2 vì nó dùng chung submitOrder()). Chặn ở máy
 * chủ nên sửa giờ máy / gọi thẳng AJAX cũng không lọt.
 *
 * KHÔNG chặn lúc xác nhận QR (cổng QR; AJAX cũ check_payment_status đã gỡ 23/12): tới đó khách đã chuyển
 * tiền, đơn được tạo lúc còn trong giờ — chặn là kẹt tiền của khách.
 *
 * ── MẶC ĐỊNH ────────────────────────────────────────────────────────────
 *   Khung giờ: 06:30 → 22:15 (giờ của site shop, current_time)
 *   Di động:   ĐƯỢC bán
 * Cấu hình riêng từng shop (khai trương, sự kiện...) ở tgs_audit_log → Quản trị
 * → Gửi Zalo theo sự kiện, đưa vào qua hai filter:
 *   tgs_pos_sale_window         ['open' => 'HH:MM', 'close' => 'HH:MM'], $blog_id
 *   tgs_pos_mobile_sale_allowed bool, $blog_id
 * Không có plugin đó thì mặc định vẫn áp dụng.
 *
 * Giờ đóng < giờ mở = khung qua đêm (vd 18:00 → 02:00). Mở == đóng = cả ngày.
 *
 * ── "THIẾT BỊ DI ĐỘNG" ─────────────────────────────────────────────────
 * Điện thoại + máy tính bảng. Nhận theo HAI nguồn, một trong hai là đủ:
 *   1. cookie tgs_pos_ux = mobile|tablet — JS đo máy CHẠM thật (pointer:coarse),
 *      chính là cookie chọn giao diện điện thoại (TGS_POS_Shop_Theme)
 *   2. wp_is_mobile() theo trình duyệt — bắt được iPhone/Android/APK kể cả khi
 *      cookie bị xoá
 * Máy bàn tự bật giao diện chạm (mobile-v2 trên PC) vẫn là MÁY BÀN, không bị chặn.
 *
 * Bị chặn → do_action('tgs_pos_sale_blocked', $ctx) để tgs_audit_log báo nhóm
 * Zalo nếu shop bật.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Sale_Guard
{
    const DEFAULT_OPEN  = '06:30';
    const DEFAULT_CLOSE = '22:15';

    /** @return array{open:string,close:string,custom:bool} */
    public static function window($blog_id = 0)
    {
        $blog_id = $blog_id ?: get_current_blog_id();
        $def = ['open' => self::DEFAULT_OPEN, 'close' => self::DEFAULT_CLOSE];
        $w = apply_filters('tgs_pos_sale_window', $def, $blog_id);

        $open  = self::norm_time($w['open'] ?? '') ?: self::DEFAULT_OPEN;
        $close = self::norm_time($w['close'] ?? '') ?: self::DEFAULT_CLOSE;

        return [
            'open'   => $open,
            'close'  => $close,
            'custom' => $open !== self::DEFAULT_OPEN || $close !== self::DEFAULT_CLOSE,
        ];
    }

    public static function mobile_allowed($blog_id = 0)
    {
        return (bool) apply_filters('tgs_pos_mobile_sale_allowed', true, $blog_id ?: get_current_blog_id());
    }

    /** "6:5" / "06:05:00" → "06:05"; sai định dạng → '' */
    public static function norm_time($t)
    {
        if (!preg_match('/^\s*(\d{1,2}):(\d{1,2})/', (string) $t, $m)) {
            return '';
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        if ($h > 23 || $i > 59) {
            return '';
        }
        return sprintf('%02d:%02d', $h, $i);
    }

    /** $now 'HH:MM' có nằm trong khung [open, close) không (hỗ trợ qua đêm) */
    public static function in_window($now, $open, $close)
    {
        if ($open === $close) {
            return true;
        }
        if ($open < $close) {
            return $now >= $open && $now < $close;
        }
        return $now >= $open || $now < $close;
    }

    public static function device_band()
    {
        $band = class_exists('TGS_POS_Shop_Theme')
            ? TGS_POS_Shop_Theme::device_band()
            : sanitize_key((string) ($_COOKIE['tgs_pos_ux'] ?? ''));
        if (in_array($band, ['mobile', 'tablet'], true)) {
            return $band;
        }
        return function_exists('wp_is_mobile') && wp_is_mobile() ? 'mobile' : 'pc';
    }

    public static function is_mobile_request()
    {
        return self::device_band() !== 'pc';
    }

    /**
     * Kiểm tra trước khi ra đơn.
     *
     * @param array $ctx  Thông tin đơn để báo Zalo khi bị chặn: total, lines
     * @return WP_Error|null
     */
    public static function check(array $ctx = [])
    {
        $blog_id = get_current_blog_id();
        $now = current_time('H:i');

        if (self::is_mobile_request() && !self::mobile_allowed($blog_id)) {
            return self::block('mobile', $blog_id, $now, $ctx,
                'Shop này KHÔNG được ra đơn trên điện thoại / máy tính bảng. Vui lòng bán trên máy tính ở quầy.');
        }

        $w = self::window($blog_id);
        if (!self::in_window($now, $w['open'], $w['close'])) {
            return self::block('hours', $blog_id, $now, $ctx, sprintf(
                'Ngoài khung giờ bán hàng của shop (%s – %s). Bây giờ là %s nên không ra đơn được. Cần bán ngoài giờ thì báo quản trị mở khung giờ.',
                $w['open'],
                $w['close'],
                $now
            ));
        }
        return null;
    }

    private static function block($reason, $blog_id, $now, array $ctx, $message)
    {
        try {
            do_action('tgs_pos_sale_blocked', array_merge($ctx, [
                'blog_id' => $blog_id,
                'reason'  => $reason,
                'now'     => current_time('mysql'),
                'window'  => self::window($blog_id),
                'device'  => self::device_band(),
                'user_id' => get_current_user_id(),
                'message' => $message,
            ]));
        } catch (\Throwable $e) {
            error_log('[TGS POS] tgs_pos_sale_blocked lỗi: ' . $e->getMessage());
        }
        return new WP_Error('tgs_pos_sale_blocked_' . $reason, $message);
    }
}
