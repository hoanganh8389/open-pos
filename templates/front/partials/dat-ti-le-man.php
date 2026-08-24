<?php

/**
 * TRẢ TỈ LỆ PHÓNG CỦA TRÌNH DUYỆT VỀ MẶC ĐỊNH MỖI LẦN TẢI TRANG.
 * =============================================================================
 *
 * Tỉ lệ phóng (Ctrl + lăn chuột) được Chrome NHỚ THEO TÊN MIỀN và giữ mãi. Một
 * lần lỡ tay ở quầy là từ đó máy nào cũng mở màn bán hàng ở 150%: chữ to, lưới
 * hàng còn ba cột, giỏ bị đẩy khuất — mà người bán thường không biết vì sao,
 * cũng không biết đường bấm Ctrl+0.
 *
 * JS KHÔNG đặt được tỉ lệ phóng của trình duyệt (không có API nào, và cố tình
 * như vậy). Nên ở đây làm đường vòng: ĐO xem đang phóng bao nhiêu, rồi đặt
 * `zoom` ngược lại lên thẻ <html> cho bù đúng phần chênh.
 *
 *      Trình duyệt phóng 150%  →  html { zoom: 0.667 }  →  nhìn ra 100%
 *
 * ── CHỈ BÙ MỘT LẦN, LÚC TẢI TRANG ─────────────────────────────────────────
 *
 * Không theo dõi resize, không bù lại khi người dùng Ctrl+lăn tiếp. Phóng to
 * giữa ca là việc CÓ CHỦ Ý (soi mã lô, đọc số tiền cho khách xem) — giằng lại
 * là cướp quyền của người đang dùng. Chỉ mỗi lần mở trang mới trả về mốc.
 *
 * ── ĐO BẰNG outerWidth / innerWidth ────────────────────────────────────────
 *
 * `outerWidth` là bề ngang cửa sổ tính theo pixel màn hình, KHÔNG đổi khi
 * phóng. `innerWidth` là bề ngang vùng nội dung tính theo pixel CSS, CÓ đổi.
 * Chia ra là ra tỉ lệ.
 *
 * Không dùng `devicePixelRatio`: nó gộp cả tỉ lệ phóng LẪN mức giãn của
 * Windows. Màn 4K đặt giãn 150% ở mức hệ điều hành cũng cho dpr 1.5 y hệt máy
 * thường phóng 150% — bù theo nó là bóp nhỏ màn của một máy vốn đang đúng.
 *
 * ── HAI CHỖ PHẢI TRÁNH ─────────────────────────────────────────────────────
 *
 *   • TRONG IFRAME: `outerWidth` là của cửa sổ ngoài còn `innerWidth` là của
 *     khung — chia ra một con số chẳng nghĩa gì. Trang con ở khổ điện thoại
 *     chạy trong iframe, nên phải bỏ qua.
 *   • MÁY CẢM ỨNG: ở đó "phóng to" là chụm hai ngón, thuộc visual viewport,
 *     đo kiểu này ra số khác hẳn. Phần đó `meta viewport` đã lo rồi.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

/**
 * Tỉ lệ muốn thấy mỗi lần mở trang, tính theo phần trăm.
 *
 * ĐỔI Ở ĐÂY nếu muốn mốc khác 100%. Có filter để một site riêng đặt khác mà
 * không phải sửa file.
 */
$tgs_ti_le = (int) apply_filters('tgs_pos_ti_le_man_mac_dinh', 100);
$tgs_ti_le = max(25, min(300, $tgs_ti_le));
?>
<?php
/*
 * BẢN IN KHÔNG ĐƯỢC DÍNH PHẦN BÙ.
 *
 * Hoá đơn vốn in từ một cửa sổ riêng (pos-receipt-template.js tự dựng document
 * mới) nên không ảnh hưởng. Nhưng ai đó bấm Ctrl+P thẳng trên màn bán hàng thì
 * `zoom` sẽ co cả tờ giấy — khổ giấy 80mm mà co lại là hỏng tờ bill.
 *
 * `!important` trong stylesheet thắng được style gắn thẳng vào thẻ, nên một
 * dòng này đủ gỡ phần bù lúc in.
 */
?>
<style>
    @media print {
        html { zoom: 1 !important; }
    }
</style>
<script>
    (function () {
        /*
         * Phần đã bù, để chỗ khác quy đổi ngược ra bề ngang thật. Gán trước mọi
         * lệnh thoát, nhờ vậy nơi dùng cứ chia thẳng, không phải kiểm tra có hay
         * không.
         */
        window.tgsPosBuPhong = 1;

        var MONG_MUON = <?php echo (int) $tgs_ti_le; ?> / 100;

        /* Các nấc phóng Chrome cho chọn — đo xong nắn về nấc gần nhất. */
        var NAC = [.25, .33, .5, .67, .75, .8, .9, 1, 1.1, 1.25, 1.5, 1.75, 2, 2.5, 3, 4, 5];

        /**
         * Nắn số đo thô về nấc phóng gần nhất.
         *
         * Lệch quá nửa nấc thì phép đo không đáng tin — cửa sổ có viền lạ, hoặc
         * DevTools cắm bên cạnh làm innerWidth hụt đi. Lúc đó trả về null để
         * KHÔNG làm gì: thà để nguyên còn hơn phóng bừa một con số bịa.
         */
        function nanVeNac(tho) {
            var tot = null;
            var lech = Infinity;

            for (var i = 0; i < NAC.length; i++) {
                var d = Math.abs(NAC[i] - tho);
                if (d < lech) { lech = d; tot = NAC[i]; }
            }

            return lech <= 0.05 ? tot : null;
        }

        if (window.top !== window.self) { return; }   // trong iframe — xem chú thích đầu file

        if (!window.matchMedia ||
            !window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
            return;                                    // máy cảm ứng
        }

        var goc = document.documentElement;
        if (!goc || typeof goc.style.zoom === 'undefined') { return; }

        var ngoai = window.outerWidth || 0;
        var trong = window.innerWidth || 0;
        if (ngoai < 200 || trong < 200) { return; }    // cửa sổ chưa dựng xong

        var dangPhong = nanVeNac(ngoai / trong);
        if (!dangPhong) { return; }

        var bu = MONG_MUON / dangPhong;
        if (Math.abs(bu - 1) < 0.01) { return; }       // đang đúng mốc, đừng đụng vào

        goc.style.zoom = bu;
        window.tgsPosBuPhong = bu;
    })();
</script>
