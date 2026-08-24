<?php

/**
 * ĐO BỀ NGANG MÀN → GHI COOKIE → MÁY CHỦ DỰNG ĐÚNG GIAO DIỆN.
 * =============================================================================
 *
 * Giao diện điện thoại và máy tính bảng không chỉ đổi màu: chúng đổi cả MARKUP
 * (khối gập <details>, ảnh sản phẩm trong bảng gợi ý, thẻ nhân viên đưa lên
 * hàng logo, ô Hình thức TT nhảy xuống dải tiền). Markup do PHP sinh, mà PHP
 * chạy trên máy chủ thì không biết cái màn đang mở rộng bao nhiêu.
 *
 * Nên chia đôi việc:
 *
 *      JS đo bề ngang  →  ghi cookie tgs_pos_ux  →  lần dựng sau máy chủ đọc
 *                                                    cookie và sinh đúng markup
 *
 * Lần đầu một máy mở màn bán hàng mà đoán sai khổ thì tải lại đúng MỘT lần rồi
 * thôi — các lần sau đã có cookie, dựng đúng ngay từ đầu.
 *
 * ── VÌ SAO KHÔNG LÀM TẤT BẰNG CSS ──────────────────────────────────────────
 *
 * Làm bằng @media thì phải in cả ba bộ markup cùng lúc rồi ẩn bớt bằng CSS.
 * Hai cái giá phải trả:
 *
 *   • Giao diện PC đang chạy sẽ bị chèn thêm thẻ <details> vào giữa mấy khối
 *     lưới — đúng thứ không được phép đụng tới.
 *   • Ảnh sản phẩm: bảng gợi ý nằm trong x-show nên Alpine VẪN dựng DOM lúc
 *     đang ẩn. In ảnh rồi ẩn bằng CSS là mỗi phím gõ trình duyệt vẫn tải ảnh
 *     cho toàn bộ kết quả (ảnh nằm domain khác, phần lớn trả ERR_BLOCKED).
 *
 * ── VÌ SAO KHÔNG ĐOÁN BẰNG USER-AGENT ──────────────────────────────────────
 *
 * Cách bày phụ thuộc BỀ NGANG cửa sổ, không phụ thuộc máy là máy gì. Máy tính
 * kéo cửa sổ hẹp lại cũng cần bản điện thoại — mà User-Agent thì vẫn báo là máy
 * tính, và còn để debug trên máy tính nữa.
 *
 * @package tgs_pos
 *
 * @var string $tgs_ux_band   Khổ máy chủ vừa dựng theo: mobile | tablet | pc
 * @var bool   $tgs_ux_reload Có tải lại khi đo ra khổ khác không
 */

defined('ABSPATH') || exit;

$tgs_ux_band = isset($tgs_ux_band) ? (string) $tgs_ux_band : 'pc';
$tgs_ux_reload = !empty($tgs_ux_reload);
?>
<script>
    (function () {
        var COOKIE = <?php echo wp_json_encode(TGS_POS_Shop_Theme::COOKIE); ?>;
        var MAX_MOBILE = <?php echo (int) TGS_POS_Shop_Theme::MAX_MOBILE; ?>;
        var MAX_TABLET = <?php echo (int) TGS_POS_Shop_Theme::MAX_TABLET; ?>;
        var DUNG_THEO = <?php echo wp_json_encode($tgs_ux_band); ?>;
        var TAI_LAI = <?php echo $tgs_ux_reload ? 'true' : 'false'; ?>;

        function khoMan() {
            var w = window.innerWidth || document.documentElement.clientWidth || 0;

            /*
             * Quy về bề ngang THẬT của khung bày.
             *
             * dat-ti-le-man.php có thể đã đặt `zoom` lên <html> để bù tỉ lệ
             * phóng. Khi đó innerWidth vẫn báo con số của trình duyệt, còn chỗ
             * bày nội dung thì rộng hơn đúng bấy nhiêu lần — không chia ra thì
             * một máy phóng 250% bị xếp nhầm sang khổ máy tính bảng dù nhìn
             * trên màn nó đang rộng đúng bằng máy bàn.
             *
             * Chia cho phần đã bù luôn đúng kể cả sau khi người dùng tự
             * Ctrl+lăn tiếp: lúc đó innerWidth đã đổi theo, còn phần bù thì
             * đứng yên.
             */
            w = w / (window.tgsPosBuPhong || 1);
            if (w < MAX_MOBILE) { return 'mobile'; }
            if (w <= MAX_TABLET) { return 'tablet'; }
            return 'pc';
        }

        var kho = khoMan();
        if (kho === DUNG_THEO) { return; }

        document.cookie = COOKIE + '=' + kho + ';path=/;max-age=31536000;samesite=lax';

        /*
         * Cookie bị chặn thì DỪNG. Không kiểm lại chỗ này là vòng lặp vô tận:
         * ghi hụt → tải lại → máy chủ vẫn dựng khổ cũ → ghi hụt → tải lại…
         */
        if (document.cookie.indexOf(COOKIE + '=' + kho) === -1) { return; }

        if (!TAI_LAI) { return; }

        /*
         * Mỗi khổ chỉ tải lại một lần trong một phiên. Chốt chặn thứ hai, phòng
         * khi cookie ghi được nhưng máy chủ vẫn trả về khổ cũ (bản trang bị
         * cache chẳng hạn) — thà hiển thị sai còn hơn nhấp nháy không dứt.
         */
        try {
            var k = COOKIE + '_reload';
            if (sessionStorage.getItem(k) === kho) { return; }
            sessionStorage.setItem(k, kho);
        } catch (e) { /* trình duyệt khoá sessionStorage: cứ tải lại một lần */ }

        window.location.reload();
    })();
</script>
