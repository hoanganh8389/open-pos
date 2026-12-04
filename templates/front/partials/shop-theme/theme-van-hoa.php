<?php

/**
 * GIAO DIỆN BÁN HÀNG — NGÀY VĂN HOÁ VIỆT NAM (24/11)
 *
 * [2026-12-02 Võ Hoàng] (đóng góp) Tông màu đồng (trống đồng) trên nền kem, điểm hoa sen hồng. Hoạ tiết tự vẽ bằng SVG:
 * mặt trống đồng (sao nhiều cánh, chim lạc cách điệu, vòng tròn tiếp tuyến) chìm sau vùng bảng hàng, cụm sen ở góc dưới.
 * Công thức CSS chung: dip-le-chung.php.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/dip-le-chung.php';

tgs_pos_render_dip_le_theme('pos-shop-theme--van-hoa', [
    // Nâu đồng: chữ trắng trên nền này tương phản ~6:1
    'primary'      => '#8A5A14',
    'primary_dark' => '#6B450F',
    'primary_weak' => '#FBF3E4',
    'primary_line' => '#E8D3AE',
    'ink'          => '#6B450F',
    'canvas'       => 'linear-gradient(180deg, #FBF6EC 0%, #F5EAD4 100%)',
    'decor'        => [
        ['van-hoa-trong-dong.svg', 'left 46% top 62%', '520px 520px'],
        ['van-hoa-sen.svg', 'left 1% bottom 0', '300px auto'],
        ['van-hoa-sen.svg', 'right 22% bottom -10px', '220px auto'],
    ],
    // Dải cờ: đồng – hồng sen
    'strip'        => ['#8A5A14', '#D9668A'],
    // Ba sắc đồng kề nhau — số tiền trắng nổi rõ ở mọi đoạn
    'grand'        => 'linear-gradient(135deg, #5C3A0C 0%, #8A5A14 55%, #A9782A 100%)',
    'foot'         => 'rgba(248, 234, 208, 0.9)',
    // [2026-12-04 Võ Hoàng] Hiệu ứng động (hieu-ung-dip-le.php): trống đồng xoay chậm, chim lạc bay, sen đung đưa.
    // Khi bật: trống đồng và hai cụm sen chuyển sang lớp động (cùng chỗ, cùng cỡ), nền tĩnh chỉ còn màu nền (đóng góp)
    'dong'         => 'van-hoa',
    'decor_dong'   => [],
]);
