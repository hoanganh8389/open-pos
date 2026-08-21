<?php

/**
 * GIAO DIỆN MÀN CHỜ — TRUNG THU
 * =============================================================================
 *
 * File này in ra: CSS riêng + các lớp trang trí động (đèn trời, sao, quầng
 * trăng, đom đóm). Không đụng tới markup gốc của màn chờ.
 *
 * Mọi selector đều bắt đầu bằng #pos-startup-splash.giao_dien_trung_thu nên:
 *   - không rò ra bất kỳ phần nào khác của POS;
 *   - thắng CSS gốc nhờ độ đặc hiệu (id + class), không phụ thuộc thứ tự nạp.
 *
 * Chuyển động chỉ dùng transform + opacity để trình duyệt chạy trên GPU — màn
 * chờ đang phải nhường CPU cho việc tải sản phẩm, không được giành tài nguyên.
 * Máy nào bật "giảm chuyển động" thì đứng yên hết.
 *
 * Đổi lại giao diện cũ: sửa hằng trong splash-config.php, file này tự không chạy.
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Ảnh nền: dùng bản nén, KHÔNG dùng file PNG gốc.
 *
 * Bản PNG gốc nặng 1,6 MB — đây là màn chờ trong lúc máy đang tải sản phẩm,
 * thêm 1,6 MB vào đúng lúc đó là làm chậm chính cái mình đang bảo người ta
 * chờ. Bản .webp 66 KB / .jpg 145 KB nhìn y hệt vì đây chỉ là tranh nền mờ.
 *
 * File PNG gốc vẫn nằm nguyên trong assets/images để sau này cần sửa lại ảnh.
 * Tạo lại hai bản nén sau khi thay ảnh gốc: xem docs/giao-dien-man-cho.md.
 */
$tt_bg_webp = TMDPOS_PLUGIN_URL . 'assets/images/anh_nen_trung_thu.webp';
$tt_bg_jpg  = TMDPOS_PLUGIN_URL . 'assets/images/anh_nen_trung_thu.jpg';
?>
<style id="pos-splash-theme-trung-thu">
    /* =========================================================
     * NỀN
     * ======================================================= */

    /* Nền chuyển sắc vẽ ngay lập tức, ảnh nền tải xong thì phủ lên. Nhờ vậy
       không có khoảnh khắc trắng xoá lúc ảnh chưa về. */
    #pos-startup-splash.giao_dien_trung_thu {
        background:
            radial-gradient(circle at 78% 18%, rgba(255, 236, 179, 0.55) 0%, rgba(255, 236, 179, 0) 42%),
            linear-gradient(180deg, #6a5ae0 0%, #8f7fe8 38%, #c3b6f2 68%, #e8e2fb 100%);
    }

    #pos-startup-splash.giao_dien_trung_thu::before {
        content: "";
        position: absolute;
        inset: 0;
        /* Khai jpg trước làm nền chắc chắn chạy, rồi đè image-set để trình
           duyệt nào hiểu thì lấy bản webp nhẹ hơn một nửa. Trình duyệt cũ bỏ
           qua dòng dưới, vẫn còn dòng trên. */
        background-image: url("<?php echo esc_url($tt_bg_jpg); ?>");
        background-image: -webkit-image-set(url("<?php echo esc_url($tt_bg_webp); ?>") type("image/webp"),
                url("<?php echo esc_url($tt_bg_jpg); ?>") type("image/jpeg"));
        background-image: image-set(url("<?php echo esc_url($tt_bg_webp); ?>") type("image/webp"),
                url("<?php echo esc_url($tt_bg_jpg); ?>") type("image/jpeg"));
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
        opacity: 0;
        animation: tt-nen-hien 900ms ease-out forwards;
        pointer-events: none;
    }

    @keyframes tt-nen-hien {
        to { opacity: 1; }
    }

    /* Lớp sáng mờ ở giữa để chữ trên tấm kính luôn đọc rõ, dù ảnh nền đậm nhạt
       chỗ nào. */
    #pos-startup-splash.giao_dien_trung_thu::after {
        content: "";
        position: absolute;
        inset: 0;
        background: radial-gradient(ellipse 60% 55% at 50% 50%, rgba(255, 255, 255, 0.62) 0%, rgba(255, 255, 255, 0) 70%);
        pointer-events: none;
    }

    /* Vòng tròn nét đứt của giao diện gốc trông lạc lõng trên nền tranh */
    #pos-startup-splash.giao_dien_trung_thu .pos-splash__decor {
        display: none;
    }

    /* =========================================================
     * TẤM KÍNH GIỮA MÀN HÌNH
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__panel {
        position: relative;
        z-index: 3;
        padding: 1.6rem 1.9rem 1.9rem;
        border-radius: 1.5rem;
        background: rgba(255, 255, 255, 0.42);
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        border: 1px solid rgba(255, 255, 255, 0.75);
        box-shadow: 0 20px 60px rgba(76, 46, 140, 0.22);
        /* Giữ lại hiệu ứng hiện ra của bản gốc, xong mới bắt đầu nhấp nhô */
        animation:
            pos-splash-fadein 500ms ease both,
            tt-panel-tho 7s ease-in-out 500ms infinite;
    }

    /* Nhấp nhô rất nhẹ, như đèn thả trên mặt nước */
    @keyframes tt-panel-tho {
        0%, 100% { transform: translateY(0); }
        50%      { transform: translateY(-6px); }
    }

    /* =========================================================
     * CHỮ
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__title {
        color: #3b2c8f;
        text-shadow: 0 2px 12px rgba(255, 255, 255, 0.85);
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__subtitle {
        font-weight: 700;
        background: linear-gradient(90deg, #b23fd0 0%, #e0479b 50%, #b23fd0 100%);
        background-size: 200% auto;
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
        animation: tt-chu-chay 5s linear infinite;
    }

    @keyframes tt-chu-chay {
        to { background-position: 200% center; }
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__subtitle-sm {
        color: #6b5b95;
    }

    /* =========================================================
     * 4 THẺ TRẠNG THÁI
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__card {
        background: rgba(255, 255, 255, 0.72);
        border-color: rgba(178, 63, 208, 0.16);
        box-shadow: 0 4px 16px rgba(76, 46, 140, 0.08);
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__card.is-active {
        background: rgba(255, 255, 255, 0.95);
        border-color: rgba(178, 63, 208, 0.4);
        box-shadow: 0 8px 24px rgba(178, 63, 208, 0.18);
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__card-icon {
        background: linear-gradient(135deg, #f3e8ff 0%, #fce7f3 100%);
        color: #9333ea;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__card-title {
        color: #3b2c8f;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__card-sub {
        color: #8b7aa8;
    }

    /* =========================================================
     * THANH TIẾN TRÌNH
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__progress-hint {
        color: #5b4a8a;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__percent {
        color: #9333ea;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__progress-track {
        background: rgba(255, 255, 255, 0.65);
        box-shadow: inset 0 1px 3px rgba(76, 46, 140, 0.12);
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__progress-bar {
        /* relative + overflow để vệt sáng chạy trong đúng phần đã tô, chứ không
           chạy suốt cả rãnh */
        position: relative;
        overflow: hidden;
        background: linear-gradient(90deg, #a855f7 0%, #d946ef 50%, #f472b6 100%);
    }

    /* Vệt sáng chạy dọc thanh, cho biết máy vẫn đang chạy chứ không treo */
    #pos-startup-splash.giao_dien_trung_thu .pos-splash__progress-bar::after {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(90deg, transparent 0%, rgba(255, 255, 255, 0.75) 50%, transparent 100%);
        animation: tt-vet-sang 1.8s linear infinite;
    }

    @keyframes tt-vet-sang {
        from { transform: translateX(-100%); }
        to   { transform: translateX(100%); }
    }

    /* =========================================================
     * HỘP LỜI CHÚC
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__thanks {
        background: rgba(255, 255, 255, 0.66);
        border-color: rgba(178, 63, 208, 0.24);
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__thanks strong {
        color: #a21caf;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__thanks span {
        color: #6b5b95;
    }

    /* Đèn lồng trong hộp lời chúc đung đưa */
    #pos-startup-splash.giao_dien_trung_thu .pos-splash__thanks-emoji {
        display: inline-block;
        transform-origin: 50% 0;
        animation: tt-dung-dua 3s ease-in-out infinite;
    }

    @keyframes tt-dung-dua {
        0%, 100% { transform: rotate(-9deg); }
        50%      { transform: rotate(9deg); }
    }

    /* =========================================================
     * CHÂN TRANG
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__footer {
        border-top-color: rgba(178, 63, 208, 0.18);
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__foot-item svg {
        color: #a855f7;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__foot-item strong {
        color: #3b2c8f;
    }

    #pos-startup-splash.giao_dien_trung_thu .pos-splash__foot-item span {
        color: #8b7aa8;
    }

    /* =========================================================
     * TRANG TRÍ ĐỘNG
     * ======================================================= */

    #pos-startup-splash.giao_dien_trung_thu .tt-lop-trang-tri {
        position: absolute;
        inset: 0;
        overflow: hidden;
        pointer-events: none;
        z-index: 2;
    }

    /* --- Quầng sáng quanh mặt trăng (góc trên phải của ảnh nền) --- */
    #pos-startup-splash.giao_dien_trung_thu .tt-quang-trang {
        position: absolute;
        top: 4%;
        right: 6%;
        width: 22vw;
        height: 22vw;
        max-width: 320px;
        max-height: 320px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(255, 236, 160, 0.5) 0%, rgba(255, 236, 160, 0) 68%);
        animation: tt-trang-tho 6s ease-in-out infinite;
    }

    @keyframes tt-trang-tho {
        0%, 100% { transform: scale(1);    opacity: 0.75; }
        50%      { transform: scale(1.12); opacity: 1; }
    }

    /* --- Đèn trời bay lên --- */
    #pos-startup-splash.giao_dien_trung_thu .tt-den {
        position: absolute;
        bottom: -12%;
        font-size: 1.6rem;
        line-height: 1;
        opacity: 0;
        filter: drop-shadow(0 0 10px rgba(255, 170, 80, 0.75));
        animation: tt-den-bay linear infinite;
    }

    /* Bay lên rồi mờ dần — mỗi cái lệch giờ, lệch tốc độ cho khỏi đều đặn máy móc */
    @keyframes tt-den-bay {
        0%   { transform: translate3d(0, 0, 0) rotate(-4deg);        opacity: 0; }
        12%  { opacity: 0.95; }
        50%  { transform: translate3d(26px, -52vh, 0) rotate(5deg);  opacity: 0.95; }
        88%  { opacity: 0.5; }
        100% { transform: translate3d(-14px, -105vh, 0) rotate(-3deg); opacity: 0; }
    }

    #pos-startup-splash.giao_dien_trung_thu .tt-den--1 { left: 12%; animation-duration: 15s; animation-delay: 0s;   font-size: 1.5rem; }
    #pos-startup-splash.giao_dien_trung_thu .tt-den--2 { left: 30%; animation-duration: 19s; animation-delay: 3.5s; font-size: 1.1rem; }
    #pos-startup-splash.giao_dien_trung_thu .tt-den--3 { left: 62%; animation-duration: 17s; animation-delay: 7s;   font-size: 1.7rem; }
    #pos-startup-splash.giao_dien_trung_thu .tt-den--4 { left: 82%; animation-duration: 21s; animation-delay: 11s;  font-size: 1.25rem; }
    #pos-startup-splash.giao_dien_trung_thu .tt-den--5 { left: 47%; animation-duration: 23s; animation-delay: 14s;  font-size: 0.95rem; }

    /* --- Sao nhấp nháy --- */
    #pos-startup-splash.giao_dien_trung_thu .tt-sao {
        position: absolute;
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background: #fff;
        box-shadow: 0 0 8px 2px rgba(255, 255, 255, 0.9);
        opacity: 0;
        animation: tt-sao-nhay ease-in-out infinite;
    }

    @keyframes tt-sao-nhay {
        0%, 100% { opacity: 0;    transform: scale(0.6); }
        50%      { opacity: 0.95; transform: scale(1.15); }
    }

    /* --- Cánh hoa rơi nhè nhẹ từ nhành hoa góc trên trái --- */
    #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa {
        position: absolute;
        top: -4%;
        font-size: 0.85rem;
        line-height: 1;
        opacity: 0;
        animation: tt-hoa-roi linear infinite;
    }

    @keyframes tt-hoa-roi {
        0%   { transform: translate3d(0, 0, 0) rotate(0deg);       opacity: 0; }
        10%  { opacity: 0.9; }
        100% { transform: translate3d(90px, 104vh, 0) rotate(300deg); opacity: 0; }
    }

    #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa--1 { left: 8%;  animation-duration: 13s; animation-delay: 1s; }
    #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa--2 { left: 17%; animation-duration: 16s; animation-delay: 6s; }
    #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa--3 { left: 25%; animation-duration: 18s; animation-delay: 10s; }

    /* =========================================================
     * MÀN HÌNH HẸP + CHẾ ĐỘ GIẢM CHUYỂN ĐỘNG
     * ======================================================= */

    @media (max-width: 640px) {
        /* Máy tính bảng/điện thoại của shop thường yếu — bớt việc cho nó, và
           màn nhỏ thì mấy thứ này cũng chen vào chữ chứ chẳng đẹp thêm. */
        #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa,
        #pos-startup-splash.giao_dien_trung_thu .tt-den--4,
        #pos-startup-splash.giao_dien_trung_thu .tt-den--5 {
            display: none;
        }

        #pos-startup-splash.giao_dien_trung_thu .pos-splash__panel {
            padding: 1.1rem 1rem 1.3rem;
            animation: none;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        #pos-startup-splash.giao_dien_trung_thu .pos-splash__panel,
        #pos-startup-splash.giao_dien_trung_thu .pos-splash__subtitle,
        #pos-startup-splash.giao_dien_trung_thu .pos-splash__thanks-emoji,
        #pos-startup-splash.giao_dien_trung_thu .pos-splash__progress-bar::after,
        #pos-startup-splash.giao_dien_trung_thu .tt-quang-trang,
        #pos-startup-splash.giao_dien_trung_thu .tt-den,
        #pos-startup-splash.giao_dien_trung_thu .tt-sao,
        #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa {
            animation: none !important;
        }

        #pos-startup-splash.giao_dien_trung_thu .tt-den,
        #pos-startup-splash.giao_dien_trung_thu .tt-canh-hoa {
            display: none;
        }

        #pos-startup-splash.giao_dien_trung_thu .tt-sao {
            opacity: 0.8;
        }
    }
</style>

<div class="tt-lop-trang-tri" aria-hidden="true">
    <div class="tt-quang-trang"></div>

    <?php
    // Sao rải sẵn vị trí cố định thay vì random — cùng một chỗ mỗi lần tải thì
    // mắt nhìn quen, không bị cảm giác giật khi mở lại trang.
    $tt_sao = [
        ['top' => '12%', 'left' => '18%', 'dur' => '3.1s', 'delay' => '0s'],
        ['top' => '8%',  'left' => '44%', 'dur' => '2.6s', 'delay' => '0.7s'],
        ['top' => '22%', 'left' => '58%', 'dur' => '3.6s', 'delay' => '1.4s'],
        ['top' => '15%', 'left' => '72%', 'dur' => '2.9s', 'delay' => '0.3s'],
        ['top' => '30%', 'left' => '9%',  'dur' => '3.3s', 'delay' => '2.1s'],
        ['top' => '6%',  'left' => '86%', 'dur' => '2.4s', 'delay' => '1.1s'],
        ['top' => '35%', 'left' => '90%', 'dur' => '3.8s', 'delay' => '1.8s'],
        ['top' => '26%', 'left' => '33%', 'dur' => '2.7s', 'delay' => '2.6s'],
        ['top' => '44%', 'left' => '5%',  'dur' => '3.4s', 'delay' => '0.9s'],
        ['top' => '18%', 'left' => '95%', 'dur' => '3.0s', 'delay' => '2.3s'],
    ];

    foreach ($tt_sao as $sao) {
        printf(
            '<span class="tt-sao" style="top:%s;left:%s;animation-duration:%s;animation-delay:%s"></span>',
            esc_attr($sao['top']),
            esc_attr($sao['left']),
            esc_attr($sao['dur']),
            esc_attr($sao['delay'])
        );
    }
    ?>

    <span class="tt-den tt-den--1">🏮</span>
    <span class="tt-den tt-den--2">🏮</span>
    <span class="tt-den tt-den--3">🏮</span>
    <span class="tt-den tt-den--4">🏮</span>
    <span class="tt-den tt-den--5">🏮</span>

    <span class="tt-canh-hoa tt-canh-hoa--1">🌼</span>
    <span class="tt-canh-hoa tt-canh-hoa--2">🌸</span>
    <span class="tt-canh-hoa tt-canh-hoa--3">🌼</span>
</div>
