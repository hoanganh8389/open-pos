<?php

/**
 * GIAO DIỆN MÀN CHỜ — QUỐC KHÁNH 2/9
 * =============================================================================
 *
 * In ra: CSS riêng + các lớp trang trí động (pháo hoa, sao lấp lánh, chim bồ
 * câu bay, dải lụa). Không đụng tới markup gốc của màn chờ.
 *
 * Mọi selector đều bắt đầu bằng #pos-startup-splash.giao_dien_quoc_khanh nên:
 *   - không rò ra bất kỳ phần nào khác của POS;
 *   - thắng CSS gốc nhờ độ đặc hiệu (id + class), không phụ thuộc thứ tự nạp.
 *
 * ── VỀ CÁCH TRANG TRÍ ──────────────────────────────────────────────────────
 *
 * Đây là ngày lễ của đất nước, không phải một mùa khuyến mãi. Trang trí giữ ở
 * mức trang trọng: pháo hoa nở chậm, sao lấp lánh nhẹ, bồ câu bay ngang. Không
 * dùng emoji cờ nhảy nhót hay chữ đổi màu liên tục.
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

    /* =========================================================
     * KHỐI GIỮA
     * ======================================================= */

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__panel {
        background: rgba(255, 252, 248, 0.94);
        border: 1px solid rgba(255, 255, 255, 0.7);
        box-shadow: 0 26px 70px rgba(120, 12, 12, 0.32);
        animation: qk-panel-len 0.75s cubic-bezier(.21, 1.02, .38, 1) both;
    }

    @keyframes qk-panel-len {
        from { opacity: 0; transform: translateY(20px) scale(.985); }
        to   { opacity: 1; transform: none; }
    }

    #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__title {
        color: #b01118;
    }

    /*
     * Dòng chúc: chuyển sắc đỏ → vàng sao, chạy chậm một vòng dài.
     * Đây là dòng duy nhất được phép "động" về màu — thêm nữa thì thành nhấp
     * nháy, mà màn này người ta nhìn suốt lúc chờ.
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

    .qk-phao--1 { top: 16%; left: 14%; color: #ffd166; animation-delay: 0s; }
    .qk-phao--2 { top: 24%; left: 82%; color: #ff8fa3; animation-delay: 1.4s; }
    .qk-phao--3 { top: 11%; left: 62%; color: #ffe6a7; animation-delay: 2.6s; }
    .qk-phao--4 { top: 34%; left: 30%; color: #ffd166; animation-delay: 3.5s; }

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

    /* ── Dải lụa đỏ dưới đáy, gợn rất chậm ───────────────────────────────── */
    .qk-dai-lua {
        position: absolute;
        left: -10%;
        right: -10%;
        bottom: -6%;
        height: 26%;
        background: linear-gradient(180deg, rgba(193, 18, 31, 0) 0%, rgba(193, 18, 31, 0.35) 100%);
        border-radius: 50% 50% 0 0 / 30% 30% 0 0;
        animation: qk-lua-gon 9s ease-in-out infinite;
    }

    @keyframes qk-lua-gon {
        0%, 100% { transform: translateY(0) scaleY(1); }
        50%      { transform: translateY(-6px) scaleY(1.04); }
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
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__subtitle,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__progress-bar::after,
        #pos-startup-splash.giao_dien_quoc_khanh .pos-splash__thanks-emoji,
        .qk-phao,
        .qk-sao,
        .qk-bo-cau,
        .qk-dai-lua {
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
    }
</style>

<div class="qk-lop-trang-tri" aria-hidden="true">
    <div class="qk-dai-lua"></div>

    <span class="qk-phao qk-phao--1"></span>
    <span class="qk-phao qk-phao--2"></span>
    <span class="qk-phao qk-phao--3"></span>
    <span class="qk-phao qk-phao--4"></span>

    <?php
    /*
     * Sao rải bằng vòng lặp thay vì viết tay 18 thẻ: sửa số lượng chỉ cần đổi
     * một con số, và mỗi ngôi sao lệch nhịp nhau nên không thấy "nhấp nháy đều".
     * Toạ độ cố định theo chỉ số, không ngẫu nhiên — để mỗi lần tải trông giống
     * nhau, tránh cảm giác giao diện tự đổi.
     */
    for ($i = 0; $i < 18; $i++) {
        printf(
            '<span class="qk-sao" style="top:%s;left:%s;animation-duration:%s;animation-delay:%s"></span>',
            esc_attr((6 + ($i * 37) % 62) . '%'),
            esc_attr((4 + ($i * 53) % 92) . '%'),
            esc_attr((2.0 + ($i % 5) * 0.45) . 's'),
            esc_attr((($i % 7) * 0.33) . 's')
        );
    }
    ?>

    <span class="qk-bo-cau qk-bo-cau--1">🕊️</span>
    <span class="qk-bo-cau qk-bo-cau--2">🕊️</span>
</div>
