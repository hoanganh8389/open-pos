<?php

/**
 * TGS POS - HTSoft Import AJAX Handler
 *
 * Xử lý các AJAX request liên quan đến tính năng Import hóa đơn từ HTSoft:
 * - tgs_pos_htsoft_map_skus: Map mã SKU từ HTSoft sang sản phẩm nội bộ
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_HTSoft
{
    /**
     * Đăng ký AJAX actions
     */
    public static function register()
    {
        add_action('wp_ajax_tgs_pos_htsoft_map_skus', [self::class, 'map_skus']);
    }

    /**
     * Map danh sách SKU từ HTSoft sang sản phẩm trong hệ thống
     *
     * Input POST:
     *   nonce  — tgs_pos_nonce
     *   skus   — JSON array of HTSoft SKU strings
     *
     * Output JSON array:
     * [
     *   {
     *     "htsoft_sku": "100861014B",
     *     "mapped_sku": "100861014",
     *     "product_id": 123,
     *     "product_name": "Bimbosan 4 Junior milk 900g B",
     *     "is_tracking": 1,
     *     "found": true,
     *     "is_gift_type": 0,     // 1 nếu mã kết thúc Z
     *     "is_z_sku": false,
     *     "note": "Từ mã 100861014B → quy về 100861014 (sản phẩm có theo dõi)"
     *   },
     *   ...
     * ]
     */
    public static function map_skus()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }

        $skus_raw = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($skus_raw, true);

        if (!is_array($skus) || empty($skus)) {
            wp_send_json_error(['message' => 'Danh sách SKU không hợp lệ.']);
        }

        // Sanitize input
        $skus = array_map('sanitize_text_field', $skus);
        $skus = array_unique(array_filter($skus));

        if (empty($skus)) {
            wp_send_json_success(['results' => []]);
        }

        global $wpdb;
        $product_table = $wpdb->prefix . 'local_product_name';

        $results = [];

        foreach ($skus as $htsoft_sku) {
            $result = self::map_single_sku($htsoft_sku, $product_table, $wpdb);
            $results[] = $result;
        }

        wp_send_json_success(['results' => $results]);
    }

    /**
     * Map một SKU từ HTSoft sang sản phẩm nội bộ
     *
     * Logic:
     * 1. Tìm chính xác local_product_sku = htsoft_sku
     * 2. Nếu không tìm thấy: strip suffix ([A-Z]+\d*$) và tìm base SKU
     * 3. Đánh dấu Z: mã kết thúc Z → gift_type=1
     *
     * @param string $htsoft_sku  Mã SKU từ HTSoft (ví dụ: 100861014B, 100861014, 211132001Z)
     * @param string $table       Tên bảng wp_local_product_name
     * @param wpdb   $wpdb
     * @return array
     */
    private static function map_single_sku($htsoft_sku, $table, $wpdb)
    {
        $base_result = [
            'htsoft_sku'   => $htsoft_sku,
            'mapped_sku'   => $htsoft_sku,
            'product_id'   => null,
            'product_name' => '',
            'unit'         => '',
            'is_tracking'  => 0,
            'found'        => false,
            'is_gift_type' => 0,
            'is_z_sku'     => false,
            'note'         => '',
        ];

        // Xác định xem có kết thúc Z không (dù chưa quy đổi)
        $ends_with_z = (bool) preg_match('/Z$/i', $htsoft_sku);
        $base_result['is_z_sku']     = $ends_with_z;
        $base_result['is_gift_type'] = $ends_with_z ? 1 : 0;

        // ===== STEP 1: Tìm chính xác =====
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_sku,
                        local_product_unit, local_product_is_tracking
                 FROM {$table}
                 WHERE local_product_sku = %s
                   AND (is_deleted IS NULL OR is_deleted != 1)
                 LIMIT 1",
                $htsoft_sku
            ),
            ARRAY_A
        );

        if ($row) {
            $base_result['product_id']   = (int) $row['local_product_name_id'];
            $base_result['mapped_sku']   = $row['local_product_sku'];
            $base_result['product_name'] = $row['local_product_name'];
            $base_result['unit']         = $row['local_product_unit'] ?? '';
            $base_result['is_tracking']  = (int) $row['local_product_is_tracking'];
            $base_result['found']        = true;
            return $base_result;
        }

        // ===== STEP 2: Strip suffix và tìm base SKU =====
        // Suffix pattern: chữ cái in hoa cuối cùng (có thể có số phía sau chữ): B, Z, C, 2B, ...
        $base_sku = preg_replace('/[A-Z]+\d*$/i', '', $htsoft_sku);

        if ($base_sku === $htsoft_sku || empty($base_sku)) {
            // Không có suffix để strip
            $base_result['note'] = 'Không tìm thấy SKU "' . esc_html($htsoft_sku) . '" trong hệ thống.';
            return $base_result;
        }

        $row_base = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_sku,
                        local_product_unit, local_product_is_tracking
                 FROM {$table}
                 WHERE local_product_sku = %s
                   AND (is_deleted IS NULL OR is_deleted != 1)
                 LIMIT 1",
                $base_sku
            ),
            ARRAY_A
        );

        if ($row_base) {
            $is_tracking = (int) $row_base['local_product_is_tracking'];
            $base_result['product_id']   = (int) $row_base['local_product_name_id'];
            $base_result['mapped_sku']   = $row_base['local_product_sku'];
            $base_result['product_name'] = $row_base['local_product_name'];
            $base_result['unit']         = $row_base['local_product_unit'] ?? '';
            $base_result['is_tracking']  = $is_tracking;
            $base_result['found']        = true;

            if ($is_tracking === 1) {
                $base_result['note'] = 'Từ mã ' . esc_html($htsoft_sku) . ' → quy về ' . esc_html($base_sku) . ' (sản phẩm có theo dõi, giá theo HTSoft)';
            } else {
                $base_result['note'] = 'Đã fill mã chính ' . esc_html($base_sku) . ' từ ' . esc_html($htsoft_sku) . ' (sản phẩm không theo dõi)';
            }

            return $base_result;
        }

        // Không tìm thấy cả 2 bước
        $base_result['note'] = 'Không tìm thấy SKU "' . esc_html($htsoft_sku) . '" (cũng đã thử "' . esc_html($base_sku) . '") trong hệ thống.';
        return $base_result;
    }
}
