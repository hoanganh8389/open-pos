<?php

/**
 * GIAO DIỆN BÁN HÀNG — TẾT ÂM LỊCH
 *
 * [2026-12-02 Võ Hoàng] (đóng góp) Tông đỏ Tết, dải cờ đỏ – vàng kim, nền hồng đào rất nhạt; cành mai vàng xen hoa đào hồng
 * vươn vào vùng bảng hàng, đôi bao lì xì ở góc dưới. Hoạ tiết tự vẽ bằng SVG (khác "Mèo Thần Tài" — bản đó dùng ảnh).
 * Công thức CSS chung: dip-le-chung.php.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/dip-le-chung.php';

tgs_pos_render_dip_le_theme('pos-shop-theme--tet', [
    // Đỏ Tết: chữ trắng tương phản ~6.6:1
    'primary'      => '#B3141B',
    'primary_dark' => '#8E0F15',
    'primary_weak' => '#FFF4EC',
    'primary_line' => '#F4C7B8',
    'ink'          => '#8E0F15',
    'canvas'       => 'linear-gradient(180deg, #FFF7EE 0%, #FCE9DC 100%)',
    'decor'        => [
        ['tet-mai-dao.svg', 'left 0 top 34%', '560px auto'],
        ['tet-li-xi.svg', 'right 30% bottom 6px', '200px auto'],
        ['tet-mai-dao.svg', 'left 30% bottom -60px', '360px auto'],
    ],
    'strip'        => ['#B3141B', '#E0A83A'],
    // Đỏ sẫm → đỏ → đỏ cam: các sắc kề nhau, không qua vùng đục
    'grand'        => 'linear-gradient(135deg, #7A0C12 0%, #B3141B 55%, #D9452B 100%)',
    'foot'         => 'rgba(253, 230, 214, 0.92)',
    // [2026-12-04 Võ Hoàng] Hiệu ứng động (hieu-ung-dip-le.php): cánh mai / đào rơi, đèn lồng + lì xì đung đưa, pháo hoa nhẹ.
    // Khi bật: bao lì xì chuyển sang lớp động, nền tĩnh giữ hai cành mai đào (đóng góp)
    'dong'         => 'tet',
    'decor_dong'   => [
        ['tet-mai-dao.svg', 'left 0 top 34%', '560px auto'],
        ['tet-mai-dao.svg', 'left 30% bottom -60px', '360px auto'],
    ],
]);
