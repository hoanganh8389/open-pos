<?php

/**
 * GIAO DIỆN MÀN CHỜ — QUỐC KHÁNH 2/9
 * =============================================================================
 *
 * In ra: CSS riêng + các lớp trang trí động (pháo hoa, phi đội bay, bồ câu,
 * bóng bay, kim tuyến, sao). Không đụng tới markup gốc của màn chờ.
 *
 * Mọi selector đều bắt đầu bằng #pos-startup-splash.giao_dien_quoc_khanh nên:
 *   - không rò ra bất kỳ phần nào khác của POS;
 *   - thắng CSS gốc nhờ độ đặc hiệu (id + class), không phụ thuộc thứ tự nạp.
 *
 * ── VÌ SAO TẤM PANEL PHẢI THU HẸP VÀ TRONG BỚT ─────────────────────────────
 *
 * Bản đầu để nguyên panel gốc: rộng 60rem, nền trắng đặc 0.94. Ảnh nền có lá cờ
 * ở mép trái và khối chữ "2/9 — CHÀO MỪNG QUỐC KHÁNH" ở mép phải, nhưng cả
 * khoảng giữa bị tấm trắng đó chùm kín — nhìn ra một hộp trắng nằm giữa nền đỏ,
 * không ra không khí lễ.
 *
 * Nay: panel còn 46rem, nền 0.88 + làm mờ nhẹ phía sau, viền vàng kim, có dải
 * cờ đỏ–vàng chạy ở mép trên và huy hiệu ★ 2·9 gắn phía trên. Ảnh nền lộ rộng
 * hai bên, mà chữ trong panel vẫn nằm trên nền sáng đặc nên không khó đọc hơn.
 *
 * ── VỀ LIỀU LƯỢNG TRANG TRÍ ────────────────────────────────────────────────
 *
 * Đây là màn CHỜ — người ta đứng nhìn chứ không thao tác, nên trang trí được
 * phép nhiều. Khác hẳn màn bán hàng (partials/shop-theme/theme-quoc-khanh.php),
 * chỗ đó nhân viên đang đọc số nên gần như không cho động gì.
 *
 * Chuyển động chỉ dùng transform + opacity để chạy trên GPU — màn chờ đang phải
 * nhường CPU cho việc tải sản phẩm. Máy bật "giảm chuyển động" thì đứng yên hết.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Ảnh nền: dùng bản .webp 115 KB, KHÔNG dùng PNG gốc 1,8 MB.
 *
 * Đây là màn chờ trong lúc máy đang tải sản phẩm — thêm 1,8 MB vào đúng lúc đó
 * là làm chậm chính cái mình đang bảo người ta chờ. File PNG gốc vẫn nằm trong
 * assets/images để sau này cần sửa ảnh.
 */
$qk_bg = TMDPOS_PLUGIN_URL . 'assets/images/banner_vao_chinh_quoc_khanh.webp';
?>
<style id="pos-splash-theme-quoc-khanh">
    /* =========================================================
     * NỀN
     * ======================================================= */

    /* Nền chuyển sắc vẽ ngay, ảnh phủ lên khi tải xong — không có khoảnh khắc
       trắng xoá lúc ảnh chưa về. */
    #pos-startup-splash.giao_dien_quoc_khanh {
        background:
            radial-gradient(circle at 76% 20%, rgba(255, 214, 130, 0.45) 0%, rgba(255, 214, 130, 0) 45%),
            linear-gradient(180deg, #c1121f 0%, #d92b2b 40%, #e8582f 72%, #f5a15c 100%);
    }

    #pos-startup-splash.giao_dien_quoc_khanh::before {
        content: "";
        position: absolute;
        inset: 0;
        background-image: url("<?php echo esc_url($qk_bg); ?>");
        background-size: cover;
        background-position: center;
        opacity: 0;
        animation: qk-nen-hien 1.1s ease-out 0.1s forwards;
    }

    @keyframes qk-nen-hien {
        to { opacity: 1; }
    }

    /*
     * Ba vòng tròn nét đứt của bản gốc là tông xanh dương — nằm trên nền đỏ
     * nhìn ra vệt xanh lạc lõng. Đổi sang vàng kim.
     */
    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__decor {
        border-color: rgba(255, 214, 130, 0.35);
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__decor--2 {
        border-color: rgba(255, 236, 190, 0.22);
    }

    /* =========================================================
     * KHỐI GIỮA
     * ======================================================= */

    /*
     * Hẹp lại còn 46rem (bản gốc 60rem): chừa hai bên cho lá cờ bên trái và
     * khối chữ 2/9 bên phải của ảnh nền lộ ra.
     */
    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__panel {
        width: min(46rem, 100%);
        padding: 1.6rem 1.5rem 1.25rem;
        border-radius: 20px;
        background: rgba(255, 252, 248, 0.88);
        -webkit-backdrop-filter: blur(6px);
        backdrop-filter: blur(6px);
        border: 1px solid rgba(244, 165, 33, 0.55);
        box-shadow:
            0 0 0 4px rgba(255, 255, 255, 0.35),
            0 26px 70px rgba(120, 12, 12, 0.4);
        animation: qk-panel-len 0.75s cubic-bezier(.21, 1.02, .38, 1) both;
        overflow: hidden;
    }

    @keyframes qk-panel-len {
        from { opacity: 0; transform: translateY(20px) scale(.985); }
        to   { opacity: 1; transform: none; }
    }

    /* Dải cờ đỏ–vàng chạy ngang mép trên panel */
    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__panel::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 5px;
        background-image: repeating-linear-gradient(90deg,
                #C1121F 0px, #C1121F 42px,
                #F4A521 42px, #F4A521 72px);
        background-size: 144px 100%;
        animation: qk-dai-co-chay 18s linear infinite;
    }

    @keyframes qk-dai-co-chay {
        to { background-position: 144px 0; }
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__title {
        color: #b01118;
        letter-spacing: .5px;
    }

    /*
     * Dòng chúc: chuyển sắc đỏ → vàng sao, chạy chậm một vòng dài.
     * Đây là dòng duy nhất trong panel được phép "động" về màu — thêm nữa thì
     * thành nhấp nháy, mà màn này người ta nhìn suốt lúc chờ.
     */
    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__subtitle {
        background: linear-gradient(90deg, #b01118 0%, #e63946 30%, #f4a521 55%, #e63946 80%, #b01118 100%);
        background-size: 220% 100%;
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        font-weight: 700;
        animation: qk-chu-chay 7s ease-in-out infinite;
    }

    @keyframes qk-chu-chay {
        0%, 100% { background-position: 0% 50%; }
        50%      { background-position: 100% 50%; }
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__subtitle-sm {
        color: #8a4b2a;
    }

    /* =========================================================
     * BỐN THẺ TIẾN TRÌNH
     * ======================================================= */

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__card {
        background: rgba(255, 245, 238, 0.9);
        border-color: rgba(224, 122, 95, 0.35);
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__card-icon {
        background: rgba(230, 57, 70, 0.12);
        color: #c1121f;
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__card-title {
        color: #8f1116;
    }

    /* =========================================================
     * THANH TIẾN TRÌNH
     * ======================================================= */

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__progress-track {
        background: rgba(193, 18, 31, 0.14);
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__progress-bar {
        background: linear-gradient(90deg, #c1121f 0%, #e63946 45%, #f4a521 100%);
        position: relative;
        overflow: hidden;
    }

    /* Vệt sáng chạy dọc thanh — báo "đang chạy" kể cả khi % đứng vài giây */
    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__progress-bar::after {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(90deg,
                transparent 0%, rgba(255, 255, 255, 0.55) 50%, transparent 100%);
        transform: translateX(-100%);
        animation: qk-vet-sang 1.7s ease-in-out infinite;
    }

    @keyframes qk-vet-sang {
        to { transform: translateX(100%); }
    }

    /* =========================================================
     * HỘP LỜI NHẮN + CHÂN TRANG
     * ======================================================= */

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__thanks {
        background: rgba(255, 240, 232, 0.92);
        border-color: rgba(224, 122, 95, 0.4);
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__thanks-text strong {
        color: #b01118;
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__thanks-emoji {
        display: inline-block;
        animation: qk-co-bay 3.2s ease-in-out infinite;
        transform-origin: 12% 60%;
    }

    /* Cờ phất nhẹ, biên độ nhỏ — trang trọng chứ không nhún nhảy */
    @keyframes qk-co-bay {
        0%, 100% { transform: rotate(-4deg); }
        50%      { transform: rotate(4deg); }
    }

    /* =========================================================
     * LỚP TRANG TRÍ
     * ======================================================= */

    .qk-lop-trang-tri {
        position: absolute;
        inset: 0;
        overflow: hidden;
        pointer-events: none;
        z-index: 0;
    }

    /*
     * Huy hiệu ★ 2·9 — nằm TRÊN panel (z-index 3) chứ không ở lớp trang trí,
     * vì nó là mốc nhận diện chính của ngày lễ.
     */
    .qk-huy-hieu {
        position: absolute;
        top: max(2.5vh, 14px);
        left: 50%;
        z-index: 3;
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 7px 20px 7px 14px;
        border-radius: 999px;
        background: linear-gradient(135deg, #C1121F 0%, #E0492E 60%, #F4A521 100%);
        border: 1px solid rgba(255, 236, 190, 0.9);
        box-shadow: 0 10px 26px rgba(120, 12, 12, 0.45);
        color: #FFF6E5;
        font-weight: 800;
        font-size: 15px;
        letter-spacing: 1px;
        white-space: nowrap;
        transform: translate(-50%, 0);
        animation: qk-huy-hieu-vao 0.8s cubic-bezier(.18, 1.1, .38, 1) 0.2s both;
    }

    @keyframes qk-huy-hieu-vao {
        from { opacity: 0; transform: translate(-50%, -14px) scale(.9); }
        to   { opacity: 1; transform: translate(-50%, 0) scale(1); }
    }

    .qk-huy-hieu__sao {
        font-size: 19px;
        line-height: 1;
        color: #FFD84D;
        text-shadow: 0 0 10px rgba(255, 216, 77, 0.9);
        animation: qk-sao-xoay 9s linear infinite;
        display: inline-block;
    }

    @keyframes qk-sao-xoay {
        to { transform: rotate(360deg); }
    }

    /* ── Pháo hoa: nở ra rồi tắt, mỗi cụm lệch nhịp nhau ─────────────────── */
    .qk-phao {
        position: absolute;
        width: 6px;
        height: 6px;
        border-radius: 50%;
        opacity: 0;
        animation: qk-phao-no 4.5s ease-out infinite;
    }

    .qk-phao::before,
    .qk-phao::after {
        content: "";
        position: absolute;
        inset: 0;
        border-radius: 50%;
        box-shadow:
            0 -26px 0 -2px currentColor, 0 26px 0 -2px currentColor,
            -26px 0 0 -2px currentColor, 26px 0 0 -2px currentColor,
            -18px -18px 0 -2px currentColor, 18px -18px 0 -2px currentColor,
            -18px 18px 0 -2px currentColor, 18px 18px 0 -2px currentColor;
    }

    .qk-phao::after {
        transform: rotate(22.5deg) scale(.72);
    }

    @keyframes qk-phao-no {
        0%   { opacity: 0; transform: scale(.2); }
        12%  { opacity: 1; transform: scale(1); }
        34%  { opacity: 0; transform: scale(1.35); }
        100% { opacity: 0; transform: scale(1.35); }
    }

    .qk-phao--1 { top: 16%; left: 10%; color: #ffd166; animation-delay: 0s; }
    .qk-phao--2 { top: 24%; left: 86%; color: #ff8fa3; animation-delay: 1.4s; }
    .qk-phao--3 { top: 11%; left: 66%; color: #ffe6a7; animation-delay: 2.6s; }
    .qk-phao--4 { top: 34%; left: 22%; color: #ffd166; animation-delay: 3.5s; }
    .qk-phao--5 { top: 58%; left: 92%; color: #ffe6a7; animation-delay: 2.0s; }
    .qk-phao--6 { top: 62%; left: 6%;  color: #ff8fa3; animation-delay: 4.0s; }

    /* ── Sao lấp lánh ────────────────────────────────────────────────────── */
    .qk-sao {
        position: absolute;
        width: 3px;
        height: 3px;
        border-radius: 50%;
        background: #fff3c4;
        box-shadow: 0 0 6px 1px rgba(255, 226, 150, 0.9);
        animation: qk-sao-nhay 2.6s ease-in-out infinite;
    }

    @keyframes qk-sao-nhay {
        0%, 100% { opacity: .25; transform: scale(.7); }
        50%      { opacity: 1;   transform: scale(1.25); }
    }

    /* ── Bồ câu bay ngang, rất chậm ──────────────────────────────────────── */
    .qk-bo-cau {
        position: absolute;
        font-size: 20px;
        opacity: .85;
        animation: qk-bay-ngang linear infinite;
        will-change: transform;
    }

    @keyframes qk-bay-ngang {
        0%   { transform: translate(-8vw, 0) scaleX(-1); }
        50%  { transform: translate(50vw, -22px) scaleX(-1); }
        100% { transform: translate(108vw, 0) scaleX(-1); }
    }

    .qk-bo-cau--1 { top: 18%; animation-duration: 26s; animation-delay: 0s; }
    .qk-bo-cau--2 { top: 30%; animation-duration: 34s; animation-delay: 6s; font-size: 15px; opacity: .6; }

    /*
     * ── PHI ĐỘI BAY QUA ─────────────────────────────────────────────────────
     *
     * Ba chiếc bay theo đội hình, mỗi chiếc kéo một vệt khói màu cờ. Bay ở dải
     * trên (4–13% chiều cao) để không cắt ngang panel.
     *
     * Máy bay và vệt khói nằm CHUNG một thẻ và cùng dịch chuyển, nên khói luôn
     * dính đuôi máy bay dù nhanh chậm thế nào — tách hai thẻ rồi cho chạy riêng
     * là kiểu gì cũng có lúc lệch nhau.
     */
    .qk-phi-doi {
        position: absolute;
        display: flex;
        align-items: center;
        animation: qk-phi-doi-bay linear infinite;
        will-change: transform;
    }

    @keyframes qk-phi-doi-bay {
        0%   { transform: translateX(-18vw); }
        100% { transform: translateX(120vw); }
    }

    .qk-phi-doi__khoi {
        width: 92px;
        height: 5px;
        border-radius: 999px;
        margin-right: -4px;
        transform-origin: right center;
        animation: qk-khoi-tan 2.6s ease-in-out infinite;
    }

    /* Vệt khói loãng dần rồi đậm lại — trông như khói đang tan trong gió */
    @keyframes qk-khoi-tan {
        0%, 100% { opacity: .75; transform: scaleX(1); }
        50%      { opacity: .35; transform: scaleX(.82); }
    }

    .qk-phi-doi__may-bay {
        font-size: 22px;
        line-height: 1;
        filter: drop-shadow(0 2px 5px rgba(120, 12, 12, 0.35));
    }

    /* Chiếc dẫn đầu — khói đỏ */
    .qk-phi-doi--1 {
        top: 8%;
        animation-duration: 15s;
        animation-delay: 1s;
    }

    .qk-phi-doi--1 .qk-phi-doi__khoi {
        background: linear-gradient(90deg, rgba(193, 18, 31, 0) 0%, rgba(193, 18, 31, .85) 100%);
    }

    /* Hai chiếc bay kèm — khói vàng, nhỏ hơn, chậm hơn nửa giây */
    .qk-phi-doi--2 {
        top: 12.5%;
        animation-duration: 15s;
        animation-delay: 1.55s;
    }

    .qk-phi-doi--2 .qk-phi-doi__khoi {
        width: 70px;
        background: linear-gradient(90deg, rgba(244, 165, 33, 0) 0%, rgba(244, 165, 33, .8) 100%);
    }

    .qk-phi-doi--2 .qk-phi-doi__may-bay { font-size: 17px; }

    .qk-phi-doi--3 {
        top: 4.2%;
        animation-duration: 15s;
        animation-delay: 1.55s;
    }

    .qk-phi-doi--3 .qk-phi-doi__khoi {
        width: 70px;
        background: linear-gradient(90deg, rgba(255, 236, 190, 0) 0%, rgba(255, 236, 190, .85) 100%);
    }

    .qk-phi-doi--3 .qk-phi-doi__may-bay { font-size: 17px; }

    /* ── Bóng bay thả lên ────────────────────────────────────────────────── */
    .qk-bong-bay {
        position: absolute;
        bottom: -14%;
        font-size: 26px;
        line-height: 1;
        opacity: 0;
        animation: qk-bong-len linear infinite;
        will-change: transform;
    }

    @keyframes qk-bong-len {
        0%   { transform: translate3d(0, 0, 0) rotate(-5deg);           opacity: 0; }
        10%  { opacity: .9; }
        50%  { transform: translate3d(22px, -60vh, 0) rotate(6deg);     opacity: .9; }
        90%  { opacity: .35; }
        100% { transform: translate3d(-12px, -118vh, 0) rotate(-4deg);  opacity: 0; }
    }

    .qk-bong-bay--1 { left: 6%;  animation-duration: 19s; animation-delay: 0s; }
    .qk-bong-bay--2 { left: 27%; animation-duration: 24s; animation-delay: 5s;  font-size: 18px; }
    .qk-bong-bay--3 { left: 72%; animation-duration: 21s; animation-delay: 9s;  font-size: 22px; }
    .qk-bong-bay--4 { left: 93%; animation-duration: 26s; animation-delay: 13s; font-size: 16px; }

    /*
     * ── KIM TUYẾN RƠI ───────────────────────────────────────────────────────
     *
     * Vẽ bằng thẻ rỗng tô màu, KHÔNG dùng emoji: emoji mỗi hệ điều hành vẽ một
     * kiểu, mà ở đây cần đúng hai màu đỏ và vàng của lá cờ.
     */
    .qk-kim-tuyen {
        position: absolute;
        top: -8%;
        width: 7px;
        height: 12px;
        border-radius: 2px;
        opacity: .85;
        animation: qk-kim-tuyen-roi linear infinite;
        will-change: transform;
    }

    @keyframes qk-kim-tuyen-roi {
        0%   { transform: translate3d(0, 0, 0) rotate(0deg); }
        100% { transform: translate3d(38px, 118vh, 0) rotate(540deg); }
    }

    /* =========================================================
     * MÀN HẸP
     *
     * Máy tính bảng ở shop vừa yếu vừa hẹp: phi đội và bóng bay chen thẳng vào
     * panel, mà panel là chỗ có chữ.
     * ======================================================= */
    @media (max-width: 767px) {

        .qk-phi-doi--2,
        .qk-phi-doi--3,
        .qk-bong-bay--2,
        .qk-bong-bay--4,
        .qk-phao--5,
        .qk-phao--6 {
            display: none;
        }

        .qk-huy-hieu {
            font-size: 13px;
            padding: 5px 14px 5px 10px;
        }
    }

    /* =========================================================
     * TÔN TRỌNG NGƯỜI ĐÃ TẮT HIỆU ỨNG
     *
     * Không phải sở thích — có người bị chóng mặt vì chuyển động. Tắt hết,
     * chỉ giữ lại màu và ảnh nền.
     * ======================================================= */
    @media (prefers-reduced-motion: reduce) {

        #pos-startup-splash.giao_dien_quoc_khanh::before,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__panel,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__panel::before,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__subtitle,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__progress-bar::after,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__thanks-emoji,
        .qk-huy-hieu,
        .qk-huy-hieu__sao,
        .qk-phao,
        .qk-sao,
        .qk-bo-cau,
        .qk-phi-doi,
        .qk-phi-doi__khoi,
        .qk-bong-bay,
        .qk-kim-tuyen {
            animation: none !important;
        }

        #pos-startup-splash.giao_dien_quoc_khanh::before {
            opacity: 1;
        }

        /* Chữ chuyển sắc mà tắt animation thì đứng ở một màu — ép về đỏ đặc
           cho chắc chắn đọc được */
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__subtitle {
            background: none;
            -webkit-background-clip: border-box;
            background-clip: border-box;
            color: #b01118;
        }

        .qk-phao { opacity: .55; transform: scale(1); }

        /*
         * Mấy thứ bay ngang / rơi xuống mà đứng im thì thành vật thể lơ lửng
         * giữa màn hình, khó hiểu hơn là không có. Bỏ hẳn.
         */
        .qk-bo-cau,
        .qk-phi-doi,
        .qk-bong-bay,
        .qk-kim-tuyen {
            display: none;
        }
    }
</style>

<div class="qk-huy-hieu" aria-hidden="true">
    <span class="qk-huy-hieu__sao">★</span>
    <span>QUỐC KHÁNH 2 · 9 · 1945</span>
</div>

<div class="qk-lop-trang-tri" aria-hidden="true">

    <span class="qk-phao qk-phao--1"></span>
    <span class="qk-phao qk-phao--2"></span>
    <span class="qk-phao qk-phao--3"></span>
    <span class="qk-phao qk-phao--4"></span>
    <span class="qk-phao qk-phao--5"></span>
    <span class="qk-phao qk-phao--6"></span>

    <?php
    /*
     * Sao rải bằng vòng lặp thay vì viết tay 22 thẻ: sửa số lượng chỉ cần đổi
     * một con số, và mỗi ngôi sao lệch nhịp nhau nên không thấy "nhấp nháy đều".
     * Toạ độ cố định theo chỉ số, không ngẫu nhiên — để mỗi lần tải trông giống
     * nhau, tránh cảm giác giao diện tự đổi.
     */
    for ($i = 0; $i < 22; $i++) {
        printf(
            '<span class="qk-sao" style="top:%s;left:%s;animation-duration:%s;animation-delay:%s"></span>',
            esc_attr((5 + ($i * 37) % 66) . '%'),
            esc_attr((3 + ($i * 53) % 94) . '%'),
            esc_attr((2.0 + ($i % 5) * 0.45) . 's'),
            esc_attr((($i % 7) * 0.33) . 's')
        );
    }

    /*
     * Kim tuyến: 16 mảnh, xen kẽ đỏ và vàng, rơi lệch giờ nhau. Cũng tính theo
     * chỉ số chứ không ngẫu nhiên, cùng lý do với sao.
     */
    for ($i = 0; $i < 16; $i++) {
        printf(
            '<span class="qk-kim-tuyen" style="left:%s;background:%s;animation-duration:%s;animation-delay:%s"></span>',
            esc_attr((2 + ($i * 61) % 96) . '%'),
            esc_attr($i % 2 === 0 ? '#C1121F' : '#F4A521'),
            esc_attr((9 + ($i % 4) * 2.5) . 's'),
            esc_attr((($i % 8) * 1.4) . 's')
        );
    }
    ?>

    <span class="qk-bo-cau qk-bo-cau--1">🕊️</span>
    <span class="qk-bo-cau qk-bo-cau--2">🕊️</span>

    <span class="qk-bong-bay qk-bong-bay--1">🎈</span>
    <span class="qk-bong-bay qk-bong-bay--2">🎈</span>
    <span class="qk-bong-bay qk-bong-bay--3">🎈</span>
    <span class="qk-bong-bay qk-bong-bay--4">🎈</span>

    <div class="qk-phi-doi qk-phi-doi--1">
        <span class="qk-phi-doi__khoi"></span>
        <span class="qk-phi-doi__may-bay">✈️</span>
    </div>
    <div class="qk-phi-doi qk-phi-doi--2">
        <span class="qk-phi-doi__khoi"></span>
        <span class="qk-phi-doi__may-bay">✈️</span>
    </div>
    <div class="qk-phi-doi qk-phi-doi--3">
        <span class="qk-phi-doi__khoi"></span>
        <span class="qk-phi-doi__may-bay">✈️</span>
    </div>
</div>
