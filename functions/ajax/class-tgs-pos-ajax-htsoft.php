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
        $lot_table     = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id       = get_current_blog_id();

        $results = [];

        foreach ($skus as $htsoft_sku) {
            $result = self::map_single_sku($htsoft_sku, $product_table, $wpdb, $lot_table, $blog_id);
            $results[] = $result;
        }

        wp_send_json_success(['results' => $results]);
    }

    /**
     * Map một SKU từ HTSoft sang sản phẩm nội bộ.
     *
     * Logic:
     * - Mã kết thúc B → luôn bỏ B, tìm base (không thử exact)
     * - Mã kết thúc Z → is_gift_type=1
     * - Các mã khác: thử exact → nếu ko có thì bỏ suffix → thử lại
     */
    private static function map_single_sku($htsoft_sku, $table, $wpdb, $lot_table, $blog_id)
    {
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;
        $default_image = defined('TMDPOS_PLUGIN_URL') ? TMDPOS_PLUGIN_URL . 'assets/images/default.png' : '';

        $base_result = [
            'htsoft_sku'      => $htsoft_sku,
            'mapped_sku'      => $htsoft_sku,
            'product_id'      => null,
            'product_name'    => '',
            'unit'            => '',
            'is_tracking'     => 0,
            'stock_qty'       => 0,
            'thumbnail'       => '',
            'found'           => false,
            'is_gift_type'    => (bool) preg_match('/Z$/i', $htsoft_sku) ? 1 : 0,
            'suffix_stripped' => false,
            'note'            => '',
        ];

        // ── Mã kết thúc B: bỏ B ngay, không thử exact ──────────────
        if (preg_match('/B$/i', $htsoft_sku)) {
            $base_sku = preg_replace('/B$/i', '', $htsoft_sku);
            $row = self::find_product($base_sku, $table, $wpdb);
            if ($row) {
                $base_result['suffix_stripped'] = true;
                $base_result['note'] = 'Bỏ đuôi B: ' . $htsoft_sku . ' → ' . $base_sku;
                return self::fill_result($base_result, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image);
            }
            $base_result['note'] = 'Không tìm thấy "' . esc_html($htsoft_sku) . '" (đã thử bỏ B: "' . esc_html($base_sku) . '")';
            return $base_result;
        }

        // ── Thử exact match ─────────────────────────────────────────
        $row = self::find_product($htsoft_sku, $table, $wpdb);
        if ($row) {
            return self::fill_result($base_result, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image);
        }

        // ── Bỏ suffix cuối, thử lại ─────────────────────────────────
        $base_sku = preg_replace('/[A-Z]+\d*$/i', '', $htsoft_sku);
        if ($base_sku === $htsoft_sku || empty($base_sku)) {
            $base_result['note'] = 'Không tìm thấy SKU "' . esc_html($htsoft_sku) . '" trong hệ thống.';
            return $base_result;
        }

        $row = self::find_product($base_sku, $table, $wpdb);
        if ($row) {
            $base_result['suffix_stripped'] = true;
            $base_result['note'] = 'Bỏ đuôi: ' . $htsoft_sku . ' → ' . $base_sku;
            return self::fill_result($base_result, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image);
        }

        $base_result['note'] = 'Không tìm thấy "' . esc_html($htsoft_sku) . '" (đã thử bỏ đuôi: "' . esc_html($base_sku) . '")';
        return $base_result;
    }

    /** Query 1 row từ bảng sản phẩm theo SKU */
    private static function find_product($sku, $table, $wpdb)
    {
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_sku,
                        local_product_unit, local_product_is_tracking,
                        local_product_quantity_no_tracking, local_product_thumbnail
                 FROM {$table}
                 WHERE local_product_sku = %s
                   AND (is_deleted IS NULL OR is_deleted != 1)
                 LIMIT 1",
                $sku
            ),
            ARRAY_A
        );
    }

    /** Fill $base_result với dữ liệu từ $row tìm được */
    private static function fill_result($base, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image)
    {
        $base['product_id']   = (int) $row['local_product_name_id'];
        $base['mapped_sku']   = $row['local_product_sku'];
        $base['product_name'] = $row['local_product_name'];
        $base['unit']         = $row['local_product_unit'] ?? '';
        $base['is_tracking']  = (int) $row['local_product_is_tracking'];
        $base['thumbnail']    = !empty($row['local_product_thumbnail']) ? $row['local_product_thumbnail'] : $default_image;
        $base['stock_qty']    = self::get_stock($row, $lot_table, $wpdb, $blog_id, $active_status);
        $base['found']        = true;
        return $base;
    }

    /**
     * Lấy tồn kho:
     * - Không theo dõi: local_product_quantity_no_tracking
     * - Có theo dõi: COUNT lot active trong wp_global_product_lots
     */
    private static function get_stock(array $row, $lot_table, $wpdb, $blog_id, $active_status)
    {
        $is_tracking = (int) ($row['local_product_is_tracking'] ?? 0);

        if ($is_tracking !== 1) {
            return (int) ($row['local_product_quantity_no_tracking'] ?? 0);
        }

        // Tracking: đếm lot active
        $product_id = (int) ($row['local_product_name_id'] ?? 0);
        if ($product_id <= 0) return 0;

        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$lot_table}
             WHERE local_product_name_id = %d
               AND to_blog_id = %d
               AND local_product_lot_is_active = %d
               AND (is_deleted IS NULL OR is_deleted = 0)",
            $product_id,
            $blog_id,
            $active_status
        ));

        return (int) $count;
    }
}
