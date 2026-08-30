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
 * ── HAI ĐIỀU KIỆN, KHÔNG PHẢI MỘT ─────────────────────────────────────────
 *
 * Bản đầu chỉ đo BỀ NGANG, với lý lẽ: "máy tính kéo cửa sổ hẹp lại cũng cần
 * bản điện thoại". Nghe hợp lý, nhưng ở quầy nó sai:
 *
 *   Chị bán hàng kéo hẹp cửa sổ để nhìn Zalo bên cạnh → tải lại trang → phần
 *   mềm ĐỔI MẶT thành bản điện thoại. Chị tưởng máy hỏng, gọi lên hỏi. Kéo
 *   rộng lại vẫn phải tải lại lần nữa mới về.
 *
 * Người dùng máy bàn không bao giờ muốn bản điện thoại — kể cả lúc cửa sổ hẹp.
 * Họ vẫn có chuột, vẫn rê được, vẫn bấm trúng nút 32px. Cái họ cần là bản máy
 * bàn CO LẠI CHO VỪA, không phải một phần mềm khác.
 *
 * Nên nay xét HAI điều kiện:
 *
 *      1. Máy này có phải máy CHẠM thật không   ← điều kiện bắt buộc
 *      2. Bề ngang bao nhiêu                     ← chỉ để chia mobile / tablet
 *
 * Điều kiện 1 hỏi trình duyệt bằng `pointer: coarse` / `hover: none` — tức là
 * "thiết bị trỏ chính có phải ngón tay không". Chuột và bàn di đều trả về
 * `fine`, nên máy bàn kéo hẹp cỡ nào cũng ở lại bản máy bàn.
 *
 * ── VẪN XEM THỬ ĐƯỢC TRÊN MÁY TÍNH ────────────────────────────────────────
 *
 *   • DevTools → bật chế độ thiết bị (Ctrl+Shift+M): Chrome giả lập luôn
 *     `pointer: coarse`, nên nó vào đúng bản điện thoại như máy thật.
 *   • Hoặc thêm `?shop_theme=dien_thoai_v2` vào URL — đường xem thử có sẵn,
 *     không phụ thuộc phép đo này.
 *
 * ── VÌ SAO KHÔNG ĐOÁN BẰNG USER-AGENT ──────────────────────────────────────
 *
 * User-Agent nói máy là máy gì, không nói người dùng đang dùng bằng cái gì —
 * mà thứ quyết định cách bày là cái thứ hai. Máy tính bảng có bàn phím rời cắm
 * vào thì nên bày như máy bàn, dù User-Agent vẫn là tablet. Chuỗi UA cũng bị
 * sửa, bị giả, và Chrome đang bỏ dần.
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

        /**
         * Máy này có dùng bằng NGÓN TAY không.
         *
         * `pointer: coarse`  — thiết bị trỏ CHÍNH là thứ thô (ngón tay, bút).
         *                      Chuột và bàn di trả về `fine`.
         * `hover: none`      — không rê chuột lên để xem trước được.
         *
         * Cố ý hỏi `pointer`, KHÔNG hỏi `any-pointer`: laptop màn cảm ứng có cả
         * chuột lẫn màn chạm, `any-pointer: coarse` sẽ trả true và đẩy nó sang
         * bản điện thoại — trong khi người ta đang ngồi gõ bàn phím.
         *
         * Trình duyệt quá cũ không hiểu hai truy vấn này thì trả về FALSE, tức
         * là coi như máy bàn. Đoán nhầm về phía máy bàn thì cùng lắm là chữ hơi
         * nhỏ; đoán nhầm về phía điện thoại là đổi hẳn cách bày trước mặt khách.
         */
        function layMayCham() {
            if (!window.matchMedia) { return false; }

            try {
                return window.matchMedia('(pointer: coarse)').matches
                    || window.matchMedia('(hover: none)').matches;
            } catch (e) {
                return false;
            }
        }

        /**
         * BỀ NGANG KHỔ BÀY — đo sao cho KHÔNG co giãn theo tỉ lệ phóng.
         *
         * `window.innerWidth` co theo Ctrl+lăn. Máy cảm ứng ở quầy lỡ tay phóng
         * lên 150% là innerWidth tụt xuống dưới 1024 → xếp nhầm sang khổ máy
         * tính bảng → đổi hẳn markup → phải về 100% + tải lại mới hết. Đây chính
         * là lỗi "vòng lặp 100% + F5".
         *
         * Máy cảm ứng gần như luôn chạy TOÀN MÀN HÌNH (app đã cài, hoặc tab phủ
         * kín). Khi đó đo bằng `window.screen` — kích thước màn hình vật lý theo
         * pixel CSS (đã gộp mức giãn Windows, KHÔNG đổi theo phóng trang):
         *
         *   • Cạnh NGẮN < 650  → điện thoại → luôn 'mobile', kể cả xoay ngang
         *     để quét mã vạch (không swap markup giữa chừng).
         *   • Còn lại → dùng bề ngang màn ở hướng hiện tại (screen.width): màn
         *     quầy 1366/1920 ra 'pc'; tablet dựng đứng ~800 ra 'tablet'.
         *
         * Chỉ khi KHÔNG phủ kín màn hình (hiếm — máy chạm chạy cửa sổ nhỏ) mới
         * quay lại cách cũ: innerWidth chia phần bù zoom.
         */
        function beNgangKho() {
            var trong = window.innerWidth || document.documentElement.clientWidth || 0;
            var manW = (window.screen && window.screen.width) || 0;
            var manH = (window.screen && window.screen.height) || 0;
            var ngoai = window.outerWidth || 0;

            var phuKin = window.matchMedia && (
                window.matchMedia('(display-mode: standalone)').matches ||
                window.matchMedia('(display-mode: minimal-ui)').matches ||
                window.matchMedia('(display-mode: fullscreen)').matches ||
                window.navigator.standalone === true
            );

            if (manW >= 200 && manH >= 200 && (phuKin || ngoai >= manW * 0.9)) {
                if (Math.min(manW, manH) < MAX_MOBILE) {
                    return MAX_MOBILE - 1;              // ép khổ 'mobile'
                }
                return manW;                           // bề ngang màn, không theo zoom
            }

            return trong / (window.tgsPosBuPhong || 1);
        }

        function khoMan() {
            /*
             * KHÔNG PHẢI MÁY CHẠM ⇒ LUÔN LÀ MÁY BÀN.
             *
             * Xét trước cả phép đo bề ngang: máy bàn kéo cửa sổ hẹp tới đâu vẫn
             * là máy bàn. Bề ngang chỉ còn nhiệm vụ chia mobile / tablet cho
             * đúng những máy thật sự dùng bằng ngón tay.
             */
            if (!layMayCham()) { return 'pc'; }

            var w = beNgangKho();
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
