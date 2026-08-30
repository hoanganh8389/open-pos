<?php

/**
 * TRẢ TỈ LỆ PHÓNG CỦA TRÌNH DUYỆT VỀ MẶC ĐỊNH.
 * =============================================================================
 *
 * Tỉ lệ phóng (Ctrl + lăn chuột) được Chrome NHỚ THEO TÊN MIỀN / theo app và
 * giữ mãi. Một lần lỡ tay ở quầy là màn bán hàng mở ở 150–175%: chữ to, lưới
 * hàng vỡ cột, panel thanh toán đè lên nội dung. Người bán không biết đường
 * bấm Ctrl+0.
 *
 * JS KHÔNG đặt được tỉ lệ phóng của trình duyệt. Đường vòng: ĐO mức phóng rồi
 * đặt `zoom` ngược lại lên <html> cho bù đúng phần chênh.
 *
 *      Phóng 175%  →  html { zoom: 0.571 }  →  nhìn ra 100%
 *
 * ── VÌ SAO BẢN TRƯỚC HỎNG ────────────────────────────────────────────────────
 *
 *   • Chỉ đo bằng `outerWidth / innerWidth`. Trong CỬA SỔ APP ĐÃ CÀI không có
 *     khung/tab nên hai số này gần bằng nhau → tỉ số ≈ 1 → tưởng đang 100% →
 *     không bù → trang vỡ ở mức zoom thật.
 *   • Chỉ chạy 1 lần lúc tải, không bao giờ gỡ `html{zoom}`. Bấm Ctrl+0 về 100%
 *     thì phần bù cũ vẫn dính → phải F5 mới hết.
 *
 * ── HAI CÁCH ĐO, DÙNG CÁI NÀO CHẮC HƠN ───────────────────────────────────────
 *
 *   A. `outerWidth / innerWidth` — đúng cho TAB trình duyệt (có khung). Chỉ tin
 *      khi outer hơn inner đủ nhiều (có khung thật).
 *   B. `screen.availWidth / innerWidth` — đúng cho CỬA SỔ APP / cửa sổ phủ kín
 *      màn hình. availWidth là bề ngang màn hình (KHÔNG đổi theo phóng trang,
 *      có tính mức giãn Windows); innerWidth đổi theo phóng. Chia ra là tỉ lệ,
 *      và mức giãn Windows tự triệt tiêu vì có ở cả hai vế.
 *
 * ── TỰ GỠ + CHẠY LẠI ────────────────────────────────────────────────────────
 *
 * Mỗi lần đánh giá đều XOÁ phần bù cũ trước khi đo. Chạy lại khi cửa sổ đổi
 * kích thước (Chrome bắn 'resize' khi Ctrl+lăn), khi tab hiện lại, khi khôi
 * phục bfcache → về 100% là tự gỡ, KHÔNG cần F5.
 *
 * ── CHỈ BÙ KHI LỆCH NHIỀU ────────────────────────────────────────────────────
 *
 * Chỉ đụng vào khi mức phóng ≤ 80% hoặc ≥ 125% — đó là chỗ layout thật sự vỡ.
 * Quanh mốc (90–110%) để yên: bù nhầm quanh 1 (do nhiễu đo) còn hại hơn.
 *
 * ── BỎ QUA ───────────────────────────────────────────────────────────────────
 *   • Trong iframe (trang con khổ điện thoại).
 *   • Máy cảm ứng — "phóng" là chụm hai ngón, meta viewport đã lo.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

$tgs_ti_le = (int) apply_filters('tgs_pos_ti_le_man_mac_dinh', 100);
$tgs_ti_le = max(25, min(300, $tgs_ti_le));

/* Chặn phóng bằng Ctrl + lăn chuột (nguyên nhân lỡ tay số 1). Ctrl +/- bàn
   phím vẫn dùng được để cố ý phóng. Tắt bằng filter nếu không muốn. */
$tgs_chan_wheel = (bool) apply_filters('tgs_pos_chan_zoom_lan_chuot', true);
?>
<style>
    /* Bản in không được dính phần bù — khổ 80mm co lại là hỏng bill. */
    @media print { html { zoom: 1 !important; } }
</style>
<script>
    (function () {
        window.tgsPosBuPhong = 1;

        var MONG_MUON = <?php echo (int) $tgs_ti_le; ?> / 100;
        var CHAN_WHEEL = <?php echo $tgs_chan_wheel ? 'true' : 'false'; ?>;
        var NAC = [.25, .33, .5, .67, .75, .8, .9, 1, 1.1, 1.25, 1.5, 1.75, 2, 2.5, 3, 4, 5];

        function nanVeNac(tho, dungSai) {
            var tot = null, lech = Infinity;
            for (var i = 0; i < NAC.length; i++) {
                var d = Math.abs(NAC[i] - tho);
                if (d < lech) { lech = d; tot = NAC[i]; }
            }
            return lech <= (dungSai || 0.05) ? tot : null;
        }

        function phuKinManHinh() {
            if (!window.matchMedia) return false;
            if (window.matchMedia('(display-mode: standalone)').matches ||
                window.matchMedia('(display-mode: minimal-ui)').matches ||
                window.matchMedia('(display-mode: fullscreen)').matches ||
                window.navigator.standalone === true) return true;
            var man = (window.screen && window.screen.availWidth) || 0;
            return man > 0 && (window.outerWidth || 0) >= man * 0.92;
        }

        /* Trả mức phóng đã nắn về nấc, hoặc null nếu không đo chắc được. */
        function doMucPhong() {
            var ngoai = window.outerWidth || 0;
            var trong = window.innerWidth || 0;
            if (trong < 200) return null;

            /* A — có khung (tab trình duyệt). */
            if (ngoai - trong >= 14) {
                var a = nanVeNac(ngoai / trong, 0.05);
                if (a) return a;
            }

            /* B — cửa sổ app / phủ kín màn hình. */
            var man = (window.screen && window.screen.availWidth) || 0;
            if (man >= 200 && phuKinManHinh()) {
                var b = nanVeNac(man / trong, 0.07);
                if (b) return b;
            }
            return null;
        }

        function chayDuoc() {
            if (window.top !== window.self) return false;
            if (!window.matchMedia ||
                !window.matchMedia('(hover: hover) and (pointer: fine)').matches) return false;
            var goc = document.documentElement;
            return !!(goc && typeof goc.style.zoom !== 'undefined');
        }

        /* Các số đo (outerWidth/innerWidth/availWidth) ở tầng CỬA SỔ, KHÔNG bị
           `html{zoom}` tác động — nên không cần gỡ bù trước khi đo. */
        var boQuaDenLuc = 0;

        function danhGia() {
            if (!chayDuoc()) return;
            if (Date.now() < boQuaDenLuc) return;   // vừa tự đổi zoom -> bỏ resize dội lại

            var phong = doMucPhong();

            var buMoi;
            if (!phong || (phong >= 0.9 && phong <= 1.1)) {
                buMoi = 1;                          // ~100% -> không bù
            } else {
                buMoi = MONG_MUON / phong;
                if (Math.abs(buMoi - 1) < 0.02) buMoi = 1;
            }

            /* Chỉ đụng DOM khi giá trị THỰC SỰ đổi -> gọi lại bao nhiêu lần cũng
               không thrash, không vòng lặp. */
            if (Math.abs(buMoi - (window.tgsPosBuPhong || 1)) < 0.005) return;

            document.documentElement.style.zoom = (buMoi === 1) ? '' : buMoi;
            window.tgsPosBuPhong = buMoi;
            boQuaDenLuc = Date.now() + 400;
        }

        var hen = null;
        function henLai() { clearTimeout(hen); hen = setTimeout(danhGia, 150); }

        danhGia();
        window.addEventListener('resize', henLai);
        window.addEventListener('pageshow', function (e) { if (e.persisted) henLai(); });
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') henLai();
        });

        if (CHAN_WHEEL) {
            window.addEventListener('wheel', function (e) {
                if (e.ctrlKey) e.preventDefault();
            }, { passive: false, capture: true });
        }
    })();
</script>
