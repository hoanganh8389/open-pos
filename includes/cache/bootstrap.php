<?php
/**
 * Nạp tầng cache của tgs_pos: adapter + reader.
 *
 * Chỉ khai báo class — không đụng DB/Redis ở đây. Thêm reader mới:
 * tạo file trong readers/ rồi thêm tên vào danh sách dưới.
 *
 * Quy ước (xem tgs_cache/docs/README.md mục 5):
 *   - Reader = nơi DUY NHẤT query một miền dữ liệu; mọi chỗ khác gọi reader.
 *   - Template không tự $wpdb — nhận biến đã chuẩn bị.
 *   - Dữ liệu dùng để QUYẾT ĐỊNH lúc ghi (số phiếu, tồn lúc chốt…) không qua reader cache.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/class-tgs-pos-cache.php';

foreach ([
    'class-tgs-pos-site-reader.php',
    'class-tgs-pos-htsoft-reader.php',
] as $tgs_pos_reader_file) {
    require_once __DIR__ . '/readers/' . $tgs_pos_reader_file;
}
unset($tgs_pos_reader_file);
