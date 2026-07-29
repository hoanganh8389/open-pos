<?php
/**
 * TGS POS Realtime Inventory AJAX Handler
 *
 * AJAX endpoints để frontend lấy tồn kho realtime
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tgs-pos-realtime-inventory.php';

class TGS_POS_Realtime_Inventory_Ajax {

    public static function init() {
        add_action('wp_ajax_tgs_pos_get_realtime_inventory', [__CLASS__, 'get_realtime_inventory']);
        add_action('wp_ajax_tgs_pos_get_sku_stock', [__CLASS__, 'get_sku_stock']);
        add_action('wp_ajax_tgs_pos_get_stock_for_skus', [__CLASS__, 'get_stock_for_skus']);
        add_action('wp_ajax_tgs_pos_get_snapshot_info', [__CLASS__, 'get_snapshot_info']);
    }

    /**
     * Lấy TỒN + GIÁ + ĐVT realtime cho một danh sách SKU đang hiển thị.
     * - Tồn: từ TGS_POS_Realtime_Inventory (tính từ ledger).
     * - Giá/ĐVT: từ bảng quy đổi HTSoft (ưu tiên ĐVT lớn ratio>1 nhỏ nhất, có giá).
     * Chỉ query cho ~50-100 SKU đang hiển thị nên nhẹ.
     */
    public static function get_stock_for_skus() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $raw = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($raw, true);
        if (!is_array($skus) || empty($skus)) {
            wp_send_json_success(['inventory' => (object) []]);
        }

        // Giới hạn số lượng để tránh payload quá lớn
        $skus = array_slice(array_values(array_unique(array_filter(array_map('sanitize_text_field', $skus)))), 0, 100);
        if (empty($skus)) {
            wp_send_json_success(['inventory' => (object) []]);
        }

        $blog_id = get_current_blog_id();

        // 1) Tồn realtime — CHỈ query cho các SKU này (nhẹ, không tính cả 20k kho)
        $inv = TGS_POS_Realtime_Inventory::get_inventory_for_skus($skus, $blog_id);

        // 2) Giá + ĐVT từ bảng quy đổi (chỉ cho các SKU này)
        $price_map = self::get_price_unit_map($skus);

        $result = [];
        foreach ($skus as $sku) {
            $row = [
                'qty' => isset($inv[$sku]) ? round($inv[$sku]['qty'], 2) : 0,
            ];
            if (isset($price_map[$sku])) {
                $row['large_unit'] = $price_map[$sku]['large_unit'];
                $row['large_unit_price'] = $price_map[$sku]['large_unit_price'];
                $row['large_unit_ratio'] = $price_map[$sku]['large_unit_ratio'];
                $row['price'] = $price_map[$sku]['price'];
            }
            $result[$sku] = $row;
        }

        wp_send_json_success(['inventory' => $result]);
    }

    /**
     * Lấy giá + ĐVT từ bảng quy đổi HTSoft cho danh sách SKU.
     * Ưu tiên ĐVT lớn (ratio>1) nhỏ nhất có giá; nếu không có thì ĐVT cơ bản (ratio=1) có giá.
     * @return array [sku => ['large_unit','large_unit_price','large_unit_ratio','price']]
     */
    private static function get_price_unit_map(array $skus) {
        global $wpdb;

        $convert_table = $wpdb->base_prefix . 'global_htsoft_stock_convert';
        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::table_exists($convert_table)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $sql = "SELECT sku, large_unit, large_unit_price, large_unit_ratio FROM (
                    SELECT
                        global_product_sku AS sku,
                        convert_unit AS large_unit,
                        unit_price AS large_unit_price,
                        convert_to_htsoft AS large_unit_ratio,
                        ROW_NUMBER() OVER (
                            PARTITION BY global_product_sku
                            ORDER BY CASE WHEN convert_to_htsoft > 1 THEN 0 ELSE 1 END ASC, convert_to_htsoft ASC
                        ) AS rn
                    FROM {$convert_table}
                    WHERE (is_deleted = 0 OR is_deleted IS NULL)
                      AND unit_price IS NOT NULL
                      AND global_product_sku IN ({$placeholders})
                ) t WHERE t.rn = 1";

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];

        $map = [];
        foreach ($rows as $r) {
            $sku = (string) ($r['sku'] ?? '');
            if ($sku === '') {
                continue;
            }
            $ratio = (float) ($r['large_unit_ratio'] ?? 0);
            $unitPrice = (float) ($r['large_unit_price'] ?? 0);
            $map[$sku] = [
                'large_unit' => (string) ($r['large_unit'] ?? ''),
                'large_unit_price' => $unitPrice,
                'large_unit_ratio' => $ratio,
                // price = giá đơn vị cơ bản (dùng khi không có ĐVT lớn); suy từ unit_price/ratio
                'price' => $ratio > 0 ? round($unitPrice / $ratio, 4) : $unitPrice,
            ];
        }

        return $map;
    }

    /**
     * Lấy tồn kho realtime toàn bộ SKU
     * Response được cache 30s ở client để giảm tải server
     */
    public static function get_realtime_inventory() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $blog_id = get_current_blog_id();
        $inventory = TGS_POS_Realtime_Inventory::get_all_inventory($blog_id);

        // Chuyển sang format dễ sử dụng cho JavaScript
        $result = [];
        foreach ($inventory as $sku => $data) {
            $result[$sku] = [
                'qty' => round($data['qty'], 2),
                'value' => round($data['value'], 2),
                'avg_cost' => round($data['avg_cost'], 2),
            ];
        }

        wp_send_json_success([
            'inventory' => $result,
            'total_skus' => count($result),
            'timestamp' => time(),
        ]);
    }

    /**
     * Lấy tồn kho của 1 SKU cụ thể (nhanh hơn)
     */
    public static function get_sku_stock() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $sku = sanitize_text_field($_POST['sku'] ?? '');
        if ($sku === '') {
            wp_send_json_error(['message' => 'SKU không được để trống']);
        }

        $blog_id = get_current_blog_id();
        $stock = TGS_POS_Realtime_Inventory::get_sku_inventory($sku, $blog_id);

        wp_send_json_success([
            'sku' => $sku,
            'qty' => round($stock['qty'], 2),
            'value' => round($stock['value'], 2),
            'avg_cost' => round($stock['avg_cost'], 2),
            'timestamp' => time(),
        ]);
    }

    /**
     * Lấy thông tin về snapshot gần nhất
     */
    public static function get_snapshot_info() {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $blog_id = get_current_blog_id();
        $metadata = TGS_POS_Realtime_Inventory::get_snapshot_metadata($blog_id);

        if (!$metadata) {
            wp_send_json_error(['message' => 'Chưa có dữ liệu rollup']);
        }

        wp_send_json_success([
            'snapshot_date' => $metadata['rollup_date'],
            'total_skus' => $metadata['total_skus'],
            'rollup_version' => $metadata['rollup_version'],
            'is_fresh' => (strtotime($metadata['rollup_date']) >= strtotime('-1 day')),
        ]);
    }
}

// Register AJAX handlers
TGS_POS_Realtime_Inventory_Ajax::init();
