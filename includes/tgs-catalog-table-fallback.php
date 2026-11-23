<?php
/**
 * Hàm dự phòng khi tsm (open-pos-backend) không chạy — chỉ nạp từ TGS_POS_Catalog_Table::define_fallback() lúc plugins_loaded,
 * khi tsm chưa khai `tgs_catalog_table`. Trả bảng mạng như trước SW1-8 (không có bảng theo blog khi không có tsm).
 *
 * @package tgs_pos
 */
// [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — dự phòng tgs_catalog_table.

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('tgs_catalog_table')) {
    function tgs_catalog_table($kind, $blog_id = null)
    {
        return TGS_POS_Catalog_Table::network($kind);
    }
}
