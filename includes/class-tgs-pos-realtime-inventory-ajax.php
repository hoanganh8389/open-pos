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
        add_action('wp_ajax_tgs_pos_get_snapshot_info', [__CLASS__, 'get_snapshot_info']);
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
