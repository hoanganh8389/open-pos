<?php

/**
 * HIỆU ỨNG RIÊNG — GIAO DIỆN "MÈO THẦN TÀI" (luồng mobile-v2 / màn bán hàng PC)
 *
 * css.php ĐÃ lo phần chung: tông đỏ–vàng (mv2 tokens), khối tổng đổi màu + vệt
 * sáng quét, dải cờ mép trên, và ẢNH NỀN giaodienmeo1.webp. File này CHỈ thêm
 * phần "vía may mắn, nổ doanh số" mà bản chung không có:
 *
 *   1. Overlay nền RIÊNG cho theme mèo — nhạt & ấm hơn bản chung (radial), để
 *      KHUNG ĐỎ + mèo + tiền vàng bốn góc của ảnh HIỆN RÕ, còn giữa (nơi có lưới
 *      số) vẫn phủ đủ sáng để đọc.
 *   2. MƯA XU VÀNG rơi nhẹ + tia kim lấp lánh — trang trí, pointer-events:none,
 *      KHÔNG chặn thao tác, mờ vừa phải để không nuốt chữ.
 *   3. Nút "Thanh toán" khoác vầng sáng kim đập nhẹ (glow) — điểm chốt đơn.
 *
 * NGUYÊN TẮC GIỮ: mọi selector nằm dưới .pos-shop-theme--meo-than-tai (tắt theme
 * là sạch). Tôn trọng prefers-reduced-motion: máy yếu / người tắt hiệu ứng thì
 * bỏ hẳn animation, chỉ còn tông màu — màn bán hàng không được giật.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

// Số mảnh trang trí — đủ "rộn ràng" nhưng không thành bão. Vị trí/độ trễ rải đều.
// Chu kỳ 20s, cửa sổ rơi ~20% (4s), 5 đồng lệch pha đều ⇒ mỗi lúc gần như CHỈ
// một đồng đang rơi ("thi thoảng"). Không thành mưa, không che nội dung/nút.
$tgs_mtt_coins = [
    ['l' => 10, 'd' => 0.0,  's' => 20.0, 'z' => 14],
    ['l' => 30, 'd' => 4.0,  's' => 20.0, 'z' => 14],
    ['l' => 52, 'd' => 8.0,  's' => 20.0, 'z' => 14],
    ['l' => 74, 'd' => 12.0, 's' => 20.0, 'z' => 14],
    ['l' => 90, 'd' => 16.0, 's' => 20.0, 'z' => 14],
];
$tgs_mtt_sparks = [
    ['l' => 6,  't' => 12, 'd' => 0.6, 's' => 3.6],
    ['l' => 94, 't' => 9,  'd' => 2.4, 's' => 3.9],
    ['l' => 50, 't' => 7,  'd' => 3.6, 's' => 4.2],
];
?>
<style>
    /*
     * OVERLAY NỀN RIÊNG cho theme mèo — đè lên bản chung (2 class cùng phần tử →
     * đủ ưu tiên). ẢNH mèo đã có SẴN vùng giữa be sáng (đọc số tốt) + khung đỏ,
     * mèo, xèng vàng ở mép; nên phủ RẤT NHẸ thôi để ảnh HIỆN RÕ như ảnh mẫu — chỉ
     * một lớp veil kem mỏng dịu bớt phần trên (nơi có menu) rồi tan dần.
     * (Bản chung phủ trắng .74 làm rửa mất ảnh — đây là lý do trước nhìn "trống".)
     */
    .pos-shop-theme--meo-than-tai.pos-mobile-v2 {
        background-image:
            linear-gradient(180deg,
                rgba(255, 252, 246, .30) 0%,
                rgba(255, 250, 240, .12) 34%,
                rgba(255, 248, 235, .08) 100%),
            url('<?php echo esc_url(TGS_POS_Shop_Theme::bg_url()); ?>');
        background-size: cover, cover;
        background-position: center, center;
        background-repeat: no-repeat, no-repeat;
    }

    /*
     * ÉP KHỐI TỔNG ĐỎ–VÀNG + DẢI CỜ (không lệ thuộc luồng token của bản chung).
     * Ở khổ máy bàn, rule .pos-mobile-v2--pc .m-grand cùng độ ưu tiên với token
     * nên khối tổng dễ rớt về xanh mặc định — override có scope theme + !important
     * để CHẮC CHẮN ra đỏ, đúng ảnh mẫu.
     */
    .pos-shop-theme--meo-than-tai .m-grand {
        background: linear-gradient(135deg, #9E0C24 0%, #C8102E 48%, #E0A83A 100%) !important;
    }

    /* ── LỚP TRANG TRÍ ─────────────────────────────────────────────────────
     * Phủ toàn màn, KHÔNG bắt chuột, nằm trên nền nhưng dưới các hộp thoại (z 30
     * của mobile-v2). Overflow ẩn để xu không tạo thanh cuộn. */
    .pos-shop-theme--meo-than-tai .mtt-decor {
        position: fixed;
        inset: 0;
        z-index: 6;
        pointer-events: none;
        overflow: hidden;
    }

    /* XU VÀNG: đồng xu tròn viền kim, có lỗ vuông ở giữa (nét xu cổ) */
    .pos-shop-theme--meo-than-tai .mtt-coin {
        position: absolute;
        top: -6%;
        width: 15px;
        height: 15px;
        border-radius: 50%;
        background:
            radial-gradient(circle at 34% 30%, #FFF4C2 0%, #F6C64B 42%, #D99A1C 78%, #B97810 100%);
        box-shadow: 0 0 0 1px #B97810 inset, 0 1px 3px rgba(120, 70, 0, .3);
        opacity: 0;
        will-change: transform, opacity;
        animation-name: mtt-fall;
        animation-timing-function: linear;
        animation-iteration-count: infinite;
    }

    /* Lỗ vuông giữa đồng xu */
    .pos-shop-theme--meo-than-tai .mtt-coin::before {
        content: '';
        position: absolute;
        inset: 40%;
        border-radius: 2px;
        background: rgba(150, 92, 12, .55);
    }

    @keyframes mtt-fall {
        0%   { transform: translateY(-8vh) rotate(0deg);      opacity: 0; }
        2%   { opacity: .5; }
        16%  { opacity: .5; }
        20%  { transform: translateY(112vh) rotate(300deg);   opacity: 0; }
        100% { transform: translateY(112vh) rotate(300deg);   opacity: 0; }
    }

    /* TIA KIM lấp lánh — dấu cộng 4 cánh, đứng yên nhấp nháy ở góc */
    .pos-shop-theme--meo-than-tai .mtt-spark {
        position: absolute;
        width: 14px;
        height: 14px;
        opacity: 0;
        background:
            radial-gradient(circle, rgba(255, 246, 200, .95) 0%, rgba(255, 214, 90, .55) 40%, transparent 62%);
        will-change: transform, opacity;
        animation-name: mtt-twinkle;
        animation-timing-function: ease-in-out;
        animation-iteration-count: infinite;
    }
    .pos-shop-theme--meo-than-tai .mtt-spark::before,
    .pos-shop-theme--meo-than-tai .mtt-spark::after {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(#FFE08A, #FFB300);
        border-radius: 2px;
    }
    .pos-shop-theme--meo-than-tai .mtt-spark::before { clip-path: polygon(50% 0, 58% 42%, 100% 50%, 58% 58%, 50% 100%, 42% 58%, 0 50%, 42% 42%); }
    .pos-shop-theme--meo-than-tai .mtt-spark::after  { transform: scale(.55) rotate(45deg); opacity: .85; clip-path: polygon(50% 0, 58% 42%, 100% 50%, 58% 58%, 50% 100%, 42% 58%, 0 50%, 42% 42%); }

    @keyframes mtt-twinkle {
        0%, 100% { opacity: 0;   transform: scale(.4) rotate(0deg); }
        50%      { opacity: .55; transform: scale(.9) rotate(90deg); }
    }

    /*
     * NÚT "THANH TOÁN": giữ nguyên xanh (nút "chốt" phải quen mắt), chỉ khoác
     * vầng sáng KIM đập nhẹ — hút mắt về điểm chốt đơn mà không đổi ý nghĩa nút.
     */
    .pos-shop-theme--meo-than-tai .m-pc__pay {
        position: relative;
        animation: mtt-pay-glow 2.4s ease-in-out infinite;
    }
    @keyframes mtt-pay-glow {
        0%, 100% { box-shadow: 0 0 0 0 rgba(224, 168, 58, 0); }
        50%      { box-shadow: 0 0 18px 3px rgba(224, 168, 58, .55); }
    }

    /* Khối TỔNG: thêm viền kim mảnh cho ra dáng "hũ vàng" (bản chung đã lo nền) */
    .pos-shop-theme--meo-than-tai .m-grand {
        box-shadow: 0 0 0 1.5px rgba(255, 214, 90, .65) inset, 0 6px 18px rgba(158, 12, 36, .28);
    }

    /*
     * MÁY YẾU / TẮT HIỆU ỨNG: bỏ HẲN mọi animation + ẩn lớp trang trí. Tông màu
     * và ảnh nền (bản chung lo) vẫn còn — vẫn nhận ra là giao diện mèo thần tài.
     */
    @media (prefers-reduced-motion: reduce) {
        .pos-shop-theme--meo-than-tai .mtt-decor { display: none; }
        .pos-shop-theme--meo-than-tai .mtt-coin,
        .pos-shop-theme--meo-than-tai .mtt-spark,
        .pos-shop-theme--meo-than-tai .m-pc__pay { animation: none; }
    }

    /* Màn hẹp (điện thoại thật): lớp trang trí bỏ đi cho nhẹ + gọn */
    @media (max-width: 767px) {
        .pos-shop-theme--meo-than-tai .mtt-decor { display: none; }
    }
</style>

<div class="mtt-decor" aria-hidden="true">
    <?php foreach ($tgs_mtt_coins as $c) : ?>
        <span class="mtt-coin" style="left:<?php echo (float) $c['l']; ?>%;animation-duration:<?php echo (float) $c['s']; ?>s;animation-delay:<?php echo (float) $c['d']; ?>s;transform:scale(<?php echo max(0.6, min(1.4, (float) $c['z'] / 14)); ?>);"></span>
    <?php endforeach; ?>
    <?php foreach ($tgs_mtt_sparks as $sp) : ?>
        <span class="mtt-spark" style="left:<?php echo (float) $sp['l']; ?>%;top:<?php echo (float) $sp['t']; ?>%;animation-duration:<?php echo (float) $sp['s']; ?>s;animation-delay:<?php echo (float) $sp['d']; ?>s;"></span>
    <?php endforeach; ?>
</div>
