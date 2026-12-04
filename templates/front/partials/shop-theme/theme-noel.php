<?php

/**
 * GIAO DIỆN BÁN HÀNG — NOEL
 *
 * [2026-12-02 Võ Hoàng] (đóng góp) Tông xanh thông, thẻ hoá đơn đang mở đỏ Noel, nền xanh rất nhạt rắc bông tuyết, cụm cây
 * thông có sao + quả châu ở góc dưới trái. Hoạ tiết tự vẽ bằng SVG. Công thức CSS chung: dip-le-chung.php.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/dip-le-chung.php';

tgs_pos_render_dip_le_theme('pos-shop-theme--noel', [
    // Xanh thông: chữ trắng tương phản ~6.5:1
    'primary'      => '#1E6B3A',
    'primary_dark' => '#155230',
    'primary_weak' => '#EEF7F1',
    'primary_line' => '#C5E1CF',
    'ink'          => '#155230',
    // Đỏ Noel cho thẻ hoá đơn đang mở (chữ trắng ~6:1)
    'tab'          => '#B71C1C',
    'canvas'       => 'linear-gradient(180deg, #F3F9F5 0%, #E4F0E8 100%)',
    'decor'        => [
        ['noel-thong.svg', 'left 1% bottom 0', '340px auto'],
        ['noel-thong.svg', 'right 24% bottom 0', '220px auto'],
        ['noel-tuyet.svg', '0 0', '240px 240px', 'repeat'],
    ],
    // Dải cờ: đỏ – trắng như kẹo gậy Noel
    'strip'        => ['#B71C1C', '#FFFFFF'],
    // Ba sắc xanh kề nhau
    'grand'        => 'linear-gradient(135deg, #0F3F24 0%, #1E6B3A 55%, #2E8B57 100%)',
    'foot'         => 'rgba(226, 241, 231, 0.92)',
    // [2026-12-04 Võ Hoàng] Hiệu ứng động (hieu-ung-dip-le.php): tuyết rơi, tuần lộc kéo xe, người tuyết vẫy tay, đèn thông nhấp nháy.
    // Khi bật: cây thông lớn và lớp tuyết tĩnh chuyển sang lớp động, nền tĩnh chỉ giữ cây thông nhỏ (đóng góp)
    'dong'         => 'noel',
    'decor_dong'   => [
        ['noel-thong.svg', 'right 24% bottom 0', '220px auto'],
    ],
]);
