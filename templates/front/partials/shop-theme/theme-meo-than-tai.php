<?php

/**
 * GIAO DIỆN BÁN HÀNG — MÈO THẦN TÀI (bản bày CỔ ĐIỂN / pos-compact)
 *
 * Bản này dùng cho khung pos-compact cũ. Luồng màn chạm (mobile-v2) KHÔNG nạp
 * file này — nó tự lo qua mv2 tokens + partial hiệu ứng riêng (theme-meo-than-tai
 * trong mobile-v2/). Xem chú thích ở vo-man.php và class-tgs-pos-shop-theme.php.
 *
 * Hai nguyên tắc giữ như theme-trung-thu.php: (1) mọi selector dưới
 * .pos-shop-theme--meo-than-tai; (2) nền phải CHÌM để đọc được mã hàng + tiền.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

$tgs_mtt_bg = TGS_POS_Shop_Theme::bg_url();
// Mèo góc phải header: cắt sẵn (nền trong suốt) từ chính ảnh nền, cùng thư mục.
$tgs_mtt_cat = str_replace('giaodienmeo1.webp', 'meo-header-corner.webp', $tgs_mtt_bg);
// ?v= để phá PWA cache-first mỗi lần đổi ảnh mèo (đổi ảnh -> tăng số này).
$tgs_mtt_cat .= (strpos($tgs_mtt_cat, '?') !== false ? '&' : '?') . 'v=4';
?>

<style>
    .pos-shop-theme--meo-than-tai {
        position: relative;
        isolation: isolate;
        background: transparent;
        /*
         * ĐỔI BIẾN MÀU CHỦ ĐẠO của layout pos-compact sang ĐỎ LỘC — recolor MỘT
         * PHÁT mọi thứ dùng var(--pos-c-primary): khối TỔNG THANH TOÁN
         * (.pos-compact-summary__line--grand), viền focus, accent… Biến gốc khai
         * ở :root #2563EB; đặt lại trên shell theme thì chỉ đè trong khung POS.
         */
        --pos-c-primary: #C8102E;
        --pos-c-primary-dark: #9E0C24;
    }

    /*
     * Nền: overlay KEM ẤM dạng radial — giữa (bảng số) phủ đủ sáng để đọc, mép
     * nhạt để KHUNG ĐỎ + mèo + xèng vàng của ảnh hiện rõ.
     */
    .pos-shop-theme--meo-than-tai::before {
        content: '';
        position: fixed;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        /*
         * Phủ RẤT NHẸ để ảnh mèo (khung đỏ + mèo + xèng vàng) HIỆN MẠNH như ảnh
         * mẫu. Ảnh vốn có vùng giữa be sáng; panel bên trên còn phủ thêm nền mờ
         * riêng cho chỗ đọc số, nên ở đây gần như để ảnh nguyên bản.
         */
        /*
         * VIỀN ĐỎ khó chịu ở ĐỈNH + 2 MÉP: ảnh nền có khung đỏ đậm bao ngoài; khi
         * để header trong (khoe mèo) thì dải đỏ đỉnh + mép chọc lên nhìn rối. Phủ
         * 2 lớp fade KEM ở đỉnh (~11%) và trái/phải (~3%) để "nuốt" viền đỏ đó,
         * GIỮ nguyên vùng giữa (mây/mèo) + dải sóng đỏ ĐÁY (làm nền chân trang).
         */
        background-image:
            linear-gradient(180deg,
                rgba(255, 249, 240, .95) 0%,
                rgba(255, 249, 240, .42) 4.5%,
                rgba(255, 250, 242, 0) 11.5%),
            linear-gradient(90deg,
                rgba(255, 249, 240, .92) 0%,
                rgba(255, 250, 242, 0) 3.2%,
                rgba(255, 250, 242, 0) 96.8%,
                rgba(255, 249, 240, .92) 100%),
            linear-gradient(180deg,
                rgba(255, 252, 246, .16) 0%,
                rgba(255, 250, 240, .06) 40%,
                rgba(255, 248, 235, .03) 100%),
            url('<?php echo esc_url($tgs_mtt_bg); ?>');
        background-size: cover;
        background-position: center;
    }

    .pos-shop-theme--meo-than-tai > * {
        position: relative;
        z-index: 1;
    }

    .pos-shop-theme--meo-than-tai .pos-compact-panel {
        background: rgba(255, 251, 245, 0.56);
        border-color: rgba(241, 198, 192, 0.7);
    }

    /*
     * PANEL ĐẦU TRANG (logo + menu + thẻ NV + hàng thông tin phiếu) — để RẤT
     * TRONG, chỉ một lớp veil kem mỏng. Ảnh mẫu: đầu trang KHOE trang trí Tết —
     * MÈO THẦN TÀI + thỏi vàng + lồng đèn 福語 góc phải, hoa đào góc trái. Bản
     * trước phủ kem .56 kín đầu trang → RỬA TRẮNG hết mèo, nhìn "trống" đúng như
     * user phản ánh ("phần trên chưa giống"). Nhãn ô để chữ đậm sẫm, ô nhập nền
     * trắng riêng nên vẫn đọc tốt trên lớp veil này.
     */
    .pos-shop-theme--meo-than-tai .pos-compact-panel--header {
        background: linear-gradient(180deg,
            rgba(255, 249, 240, 0.10) 0%,
            rgba(255, 247, 235, 0.04) 100%);
        border-color: rgba(236, 201, 136, 0.5);
    }

    /*
     * MÈO THẦN TÀI GÓC PHẢI — dán như ảnh mẫu. Ảnh nền thật CÓ mèo góc phải
     * nhưng trên màn rộng nó rơi sau dải nút menu nên bị che; đây là bản CẮT SẴN
     * (nền trong suốt) ghim cố định vào KHOẢNG TRỐNG giữa menu và thẻ NV. z-index
     * thấp (2): nổi trên nền nhưng NẰM DƯỚI thẻ NV + ô thông tin phiếu → mèo nép
     * sau thẻ (như mẫu), tên NV và các ô vẫn đọc rõ, không bị mèo đè.
     */
    .pos-shop-theme--meo-than-tai .pos-compact-panel--header::after {
        content: '';
        position: absolute;
        top: -4px;
        right: 338px;
        width: 156px;
        height: 80px;
        background: url('<?php echo esc_url($tgs_mtt_cat); ?>') no-repeat right top;
        background-size: contain;
        pointer-events: none;
        z-index: 2;
        transform-origin: bottom center;
        animation: mtt-cat-sway 3s ease-in-out infinite;
    }
    /* Mèo đung đưa nhẹ như đang vẫy gọi lộc */
    @keyframes mtt-cat-sway {
        0%, 100% { transform: rotate(-2.6deg); }
        50%      { transform: rotate(2.6deg); }
    }
    /* Màn hẹp: khoảng trống co lại, mèo dễ đè lên nút → ẩn cho gọn */
    @media (max-width: 1180px) {
        .pos-shop-theme--meo-than-tai .pos-compact-panel--header::after { display: none; }
    }

    /* Vùng bảng hàng: để TRONG để lộ ảnh (mèo + mây + xèng) ở khoảng trống */
    .pos-shop-theme--meo-than-tai .pos-compact-panel--table {
        background: rgba(255, 251, 245, 0.24);
    }

    .pos-shop-theme--meo-than-tai .pos-compact-table thead th {
        background: rgba(253, 244, 240, 0.96);
    }

    .pos-shop-theme--meo-than-tai .pos-compact-table tbody tr td {
        background: rgba(255, 252, 247, 0.87);
    }

    .pos-shop-theme--meo-than-tai .pos-compact-table tbody tr.pos-compact-table__empty-row td,
    .pos-shop-theme--meo-than-tai .pos-compact-table__empty {
        background: transparent;
    }

    /*
     * Nút nhóm điều hướng (Đề nghị / Quỹ / Báo cáo / Thiết lập…): theo ĐÚNG ảnh
     * mẫu — VIÊN THUỐC SÁNG viền kim, CHỮ + ICON đỏ lộc (icon dùng currentColor
     * nên tự đỏ). Bản trước tô ĐẶC đỏ nguyên khối, nặng và che mất khung đỏ đặc
     * trưng của nền ("menu che đi màu đặc trưng"); đổi sang nền sáng để menu nhẹ,
     * vẫn giữ chất đỏ ở chữ, và để lộ nền phía sau như mẫu.
     */
    .pos-shop-theme--meo-than-tai .pos-compact-menu__group-toggle {
        background: rgba(255, 248, 236, 0.92) !important;
        border-color: #E4B15A !important;
        color: #D01324 !important;
        font-weight: 700 !important;
    }
    .pos-shop-theme--meo-than-tai .pos-compact-menu__group-toggle:hover {
        background: #FFF0DC !important;
        border-color: #E0A83A !important;
        color: #B01021 !important;
    }
    /* Chữ trong nút (span) + mũi tên ▾ ăn theo màu đỏ của nút */
    .pos-shop-theme--meo-than-tai .pos-compact-menu__group-toggle span,
    .pos-shop-theme--meo-than-tai .pos-compact-menu__group-toggle::after {
        color: #D01324 !important;
    }

    .pos-shop-theme--meo-than-tai .pos-compact-menu__btn--promoted {
        background: #FDF1EF;
        border-color: #F1C6C0;
        color: #9E0C24;
    }
    .pos-shop-theme--meo-than-tai .pos-compact-menu__btn--promoted:hover {
        background: #FBE3DF;
        border-color: #E9A79E;
    }

    /* Xóa giỏ (phá hoại): giữ trung tính */
    .pos-shop-theme--meo-than-tai .pos-compact-menu__btn--danger {
        background: #FFFFFF;
        border-color: #E5E7EB;
        color: #6B7280;
    }
    .pos-shop-theme--meo-than-tai .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    .pos-shop-theme--meo-than-tai .pos-compact-menu__btn--child {
        background: #FDF1EF;
        border-color: #F1C6C0;
        color: #9E0C24;
    }

    /*
     * Thẻ nhân viên (góc phải trên) để BÁN TRONG: ảnh mẫu khoe MÈO THẦN TÀI +
     * lồng đèn ngay góc phải — mà ảnh nền thật CŨNG có mèo đúng chỗ đó, chỉ bị
     * thẻ NV nền đặc che kín. Hạ độ đục để mèo lộ ra bên/qua thẻ. Chữ tên vẫn
     * đậm sẫm, phía sau là mây sáng nên đọc được.
     */
    .pos-shop-theme--meo-than-tai .pos-compact-account {
        background: rgba(255, 250, 244, 0.82);
        border-color: rgba(236, 201, 136, 0.6);
    }
    .pos-shop-theme--meo-than-tai .pos-compact-account__avatar {
        background: #C8102E;
    }

    /*
     * KHỐI TỔNG THANH TOÁN — đỏ → vàng kim (layout pos-compact dùng class
     * .pos-compact-summary__line--grand; nền mặc định = var(--pos-c-primary)).
     * Đè gradient + viền kim + đổ bóng đỏ (thay bóng xanh mặc định).
     */
    .pos-shop-theme--meo-than-tai .pos-compact-summary__line--grand {
        background: linear-gradient(135deg, #9E0C24 0%, #C8102E 48%, #E0A83A 100%) !important;
        box-shadow: 0 0 0 1.5px rgba(255, 214, 90, 0.6) inset,
            0 3px 10px rgba(158, 12, 36, 0.28) !important;
        position: relative;
        overflow: hidden;
    }
    /*
     * ÁNH VÀNG QUÉT ngang khối tổng — vệt sáng kim lướt qua rồi nghỉ (chu kỳ 5.5s,
     * quét ~1.2s). Cho cảm giác "vàng lấp lánh" đúng như user mong. Vệt nghiêng,
     * clip trong bo góc (overflow:hidden ở trên), KHÔNG bắt chuột.
     */
    .pos-shop-theme--meo-than-tai .pos-compact-summary__line--grand::after {
        content: '';
        position: absolute;
        top: -20%;
        left: -70%;
        width: 45%;
        height: 140%;
        background: linear-gradient(105deg,
            transparent 0%,
            rgba(255, 240, 190, 0.12) 38%,
            rgba(255, 250, 224, 0.72) 50%,
            rgba(255, 240, 190, 0.12) 62%,
            transparent 100%);
        transform: skewX(-16deg);
        pointer-events: none;
        animation: mtt-grand-shine 5.5s ease-in-out infinite;
    }
    @keyframes mtt-grand-shine {
        0%   { left: -70%; }
        22%  { left: 130%; }
        100% { left: 130%; }
    }

    .pos-shop-theme--meo-than-tai .pos-compact-customer-action {
        background: #FEF3F0;
        border-color: #F1C6C0;
        color: #9E0C24;
    }

    /* Hàng tổng bảng: vàng kim nhạt */
    .pos-shop-theme--meo-than-tai .pos-compact-table tfoot,
    .pos-shop-theme--meo-than-tai .pos-compact-table tfoot td {
        background: rgba(255, 240, 204, 0.78);
    }

    /* ── HIỆU ỨNG "VÍA MAY MẮN, NỔ DOANH SỐ" ──────────────────────────────── */

    /* Lớp trang trí phủ màn, KHÔNG bắt chuột, dưới hộp thoại */
    .mtt-decor {
        position: fixed;
        inset: 0;
        z-index: 40;
        pointer-events: none;
        overflow: hidden;
    }

    /*
     * XU VÀNG rơi — đồng xu tròn viền kim, lỗ vuông cổ. Ở ẢNH MẪU xèng là trang
     * trí TĨNH dồn ở mép; nên hiệu ứng động chỉ để "lộc rơi" THI THOẢNG: mỗi đồng
     * chỉ RƠI trong ~20% chu kỳ rồi NGHỈ 80% còn lại (nằm khuất dưới đáy). 5 đồng
     * lệch pha đều nhau ⇒ gần như CHỈ MỘT đồng đang rơi tại một thời điểm — không
     * thành mưa, không chói mắt, không che nội dung.
     */
    .mtt-decor .mtt-coin {
        position: absolute;
        top: -6%;
        width: 15px;
        height: 15px;
        border-radius: 50%;
        background: radial-gradient(circle at 34% 30%, #FFF4C2 0%, #F6C64B 42%, #D99A1C 78%, #B97810 100%);
        box-shadow: 0 0 0 1px #B97810 inset, 0 1px 3px rgba(120, 70, 0, .3);
        opacity: 0;
        will-change: transform, opacity;
        animation: mtt-fall linear infinite;
    }
    .mtt-decor .mtt-coin::before {
        content: '';
        position: absolute;
        inset: 40%;
        border-radius: 2px;
        background: rgba(150, 92, 12, .5);
    }
    @keyframes mtt-fall {
        0%   { transform: translateY(-8vh) rotate(0deg);      opacity: 0; }
        2%   { opacity: .5; }
        16%  { opacity: .5; }
        20%  { transform: translateY(112vh) rotate(300deg);   opacity: 0; }
        100% { transform: translateY(112vh) rotate(300deg);   opacity: 0; }
    }

    /* TIA KIM lấp lánh */
    .mtt-decor .mtt-spark {
        position: absolute;
        width: 14px;
        height: 14px;
        opacity: 0;
        will-change: transform, opacity;
        animation: mtt-twinkle ease-in-out infinite;
    }
    .mtt-decor .mtt-spark::before,
    .mtt-decor .mtt-spark::after {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(#FFE08A, #FFB300);
        clip-path: polygon(50% 0, 58% 42%, 100% 50%, 58% 58%, 50% 100%, 42% 58%, 0 50%, 42% 42%);
    }
    .mtt-decor .mtt-spark::after { transform: scale(.55) rotate(45deg); opacity: .85; }
    @keyframes mtt-twinkle {
        0%, 100% { opacity: 0;   transform: scale(.4) rotate(0deg); }
        50%      { opacity: .55; transform: scale(.9) rotate(90deg); }
    }

    /* Nút "Thanh toán" (.pos-compact-submit): vầng sáng kim đập nhẹ */
    .pos-shop-theme--meo-than-tai .pos-compact-submit {
        animation: mtt-pay-glow 2.4s ease-in-out infinite;
    }
    @keyframes mtt-pay-glow {
        0%, 100% { box-shadow: 0 0 0 0 rgba(224, 168, 58, 0); }
        50%      { box-shadow: 0 0 18px 3px rgba(224, 168, 58, .55); }
    }

    /*
     * "TIA LỘC" bùng sáng — hiệu ứng THI THOẢNG: mỗi mảnh idle ~90% chu kỳ, chỉ
     * loé ~1s rồi tắt. Vài mảnh lệch pha ⇒ chốc chốc một tia loé lên gần mèo /
     * nút thanh toán, tạo cảm giác "lộc tới" mà không rối.
     */
    .mtt-decor .mtt-burst {
        position: absolute;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        opacity: 0;
        background: radial-gradient(circle, rgba(255, 245, 205, .95) 0%, rgba(255, 206, 90, .6) 38%, transparent 66%);
        box-shadow: 0 0 12px 3px rgba(255, 210, 110, .55);
        will-change: transform, opacity;
        animation: mtt-burst ease-out infinite;
    }
    @keyframes mtt-burst {
        0%, 84%, 100% { opacity: 0;   transform: scale(.2); }
        88%           { opacity: .95; transform: scale(1.5); }
        94%           { opacity: 0;   transform: scale(2.1); }
    }

    /*
     * MÈO NÓI CHUYỆN — bong bóng thoại THI THOẢNG hiện câu chúc rồi tắt. Mỗi bong
     * bóng idle phần lớn chu kỳ, chỉ hiện ~3s; nhiều câu lệch pha ⇒ chốc chốc mèo
     * "nói" một câu khác nhau. Đặt nép trái con mèo (góc phải trên), đuôi trỏ sang
     * mèo. Trang trí thuần, pointer-events:none.
     */
    .mtt-decor .mtt-say {
        position: absolute;
        top: 88px;
        right: 344px;
        width: max-content;
        max-width: 150px;
        padding: 6px 11px;
        border-radius: 12px;
        background: rgba(255, 252, 246, 0.98);
        border: 1.5px solid #E4B15A;
        color: #C8102E;
        font-weight: 800;
        font-size: 12px;
        line-height: 1.2;
        text-align: center;
        box-shadow: 0 5px 16px rgba(158, 12, 36, 0.22);
        opacity: 0;
        transform: translateY(-6px) scale(0.9);
        transform-origin: top center;
        will-change: opacity, transform;
        animation: mtt-say-pop 36s ease-in-out infinite;
    }
    /* đuôi bong bóng trỏ LÊN (về phía mèo ở trên) */
    .mtt-decor .mtt-say::after {
        content: '';
        position: absolute;
        top: -6px;
        left: calc(50% - 6px);
        width: 12px;
        height: 12px;
        background: rgba(255, 252, 246, 0.98);
        border-top: 1.5px solid #E4B15A;
        border-left: 1.5px solid #E4B15A;
        transform: rotate(45deg);
    }
    @keyframes mtt-say-pop {
        0%, 4%    { opacity: 0; transform: translateY(-6px) scale(0.9); }
        7%        { opacity: 1; transform: translateY(0) scale(1); }
        16%       { opacity: 1; transform: translateY(0) scale(1); }
        20%, 100% { opacity: 0; transform: translateY(-4px) scale(0.95); }
    }

    @media (prefers-reduced-motion: reduce) {
        .pos-shop-theme--meo-than-tai::before { display: none; }
        .mtt-decor { display: none; }
        .mtt-decor .mtt-coin,
        .mtt-decor .mtt-spark,
        .mtt-decor .mtt-burst,
        .mtt-decor .mtt-say,
        .pos-shop-theme--meo-than-tai .pos-compact-summary__line--grand::after,
        .pos-shop-theme--meo-than-tai .pos-compact-panel--header::after,
        .pos-shop-theme--meo-than-tai .pos-compact-submit { animation: none; }
        .pos-shop-theme--meo-than-tai .pos-compact-summary__line--grand::after { display: none; }
    }

    /* Màn chưa đủ rộng: khoảng trống co lại, ẩn bong bóng thoại kẻo đè menu */
    @media (max-width: 1180px) {
        .mtt-decor .mtt-say { display: none; }
    }

    @media (max-width: 767px) {
        .pos-shop-theme--meo-than-tai::before { display: none; }
        .mtt-decor { display: none; }
    }
</style>

<div class="mtt-decor" aria-hidden="true">
    <?php
    /*
     * [left%, delay, duration]. Chu kỳ 20s, cửa sổ rơi ~20% (=4s). 5 đồng lệch pha
     * đều 4s (0,4,8,12,16) ⇒ mỗi lúc gần như chỉ MỘT đồng đang rơi — "thi thoảng".
     * Vị trí rải ngang, TRÁNH vùng giữa (bảng hàng) và mép phải (khối tổng).
     */
    $tgs_mtt_coins = [
        [10, 0.0, 20.0], [30, 4.0, 20.0], [52, 8.0, 20.0], [74, 12.0, 20.0], [90, 16.0, 20.0],
    ];
    foreach ($tgs_mtt_coins as $c) {
        printf('<span class="mtt-coin" style="left:%.0f%%;animation-duration:%.1fs;animation-delay:%.1fs"></span>', $c[0], $c[2], $c[1]);
    }
    $tgs_mtt_sparks = [[6, 12, 0.6, 3.6], [94, 9, 2.4, 3.9], [50, 7, 3.6, 4.2]];
    foreach ($tgs_mtt_sparks as $s) {
        printf('<span class="mtt-spark" style="left:%.0f%%;top:%.0f%%;animation-duration:%.1fs;animation-delay:%.1fs"></span>', $s[0], $s[1], $s[3], $s[2]);
    }
    // Tia lộc bùng sáng — [left%, top%, delay, duration]. Lệch pha ⇒ ~mỗi 6s một tia loé.
    $tgs_mtt_bursts = [[83, 7, 0.0, 13.0], [90, 84, 6.5, 13.0], [46, 12, 3.2, 15.0]];
    foreach ($tgs_mtt_bursts as $b) {
        printf('<span class="mtt-burst" style="left:%.0f%%;top:%.0f%%;animation-duration:%.1fs;animation-delay:%.1fs"></span>', $b[0], $b[1], $b[3], $b[2]);
    }
    // Mèo nói chuyện — luân phiên câu chúc; chu kỳ 36s, delay đều 7.2s ⇒ ~mỗi 7s một câu.
    $tgs_mtt_says = [
        'Chúc bán đắt hàng! 🧧',
        'Lộc phát, tiền vô! 🪙',
        'Vạn sự như ý nha!',
        'May mắn cả ngày! ✨',
        'Đông khách nhé! 🎉',
    ];
    foreach ($tgs_mtt_says as $i => $msg) {
        printf('<span class="mtt-say" style="animation-delay:%.1fs">%s</span>', $i * 7.2, esc_html($msg));
    }
    ?>
</div>
