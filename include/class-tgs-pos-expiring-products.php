<?php
/**
 * TGS POS Expiring Products Handler
 * 
 * Quản lý sản phẩm sắp hết hạn trong POS
 * 
 * @package tgs_pos
 * @subpackage Integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Expiring_Products
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // AJAX endpoint để lấy danh sách sản phẩm sắp hết hạn
        add_action('wp_ajax_tgs_pos_get_expiring_products', [__CLASS__, 'ajax_get_expiring_products']);
        add_action('wp_ajax_nopriv_tgs_pos_get_expiring_products', [__CLASS__, 'ajax_get_expiring_products']);
    }

    /**
     * AJAX: Lấy danh sách sản phẩm sắp hết hạn
     * Sử dụng bảng wp_global_product_lots
     * 
     * @param int $days Số ngày (mặc định 30)
     * @return array
     */
    public static function ajax_get_expiring_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $days = intval($_POST['days'] ?? 30);
        $days = max(1, min(365, $days)); // Giới hạn từ 1-365 ngày

        global $wpdb;

        // Sử dụng bảng GLOBAL lots
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $product_table = $wpdb->prefix . 'local_product_name';
        $blog_id = get_current_blog_id();

        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_error(['message' => 'Bảng sản phẩm không tồn tại']);
        }

        // Tính ngày hết hạn giới hạn
        $exp_date_limit = date('Y-m-d', strtotime("+{$days} days"));

        // Query lấy các lot sắp hết hạn trong shop hiện tại
        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                l.global_product_lot_id AS lot_id,
                l.global_product_lot_barcode AS lot_barcode,
                l.lot_code,
                l.exp_date,
                l.mfg_date,
                l.local_product_lot_is_active,
                l.local_product_name_id,
                p.local_product_name,
                p.local_product_barcode_main,
                p.local_product_is_tracking
             FROM $lot_table l
             INNER JOIN $product_table p ON l.local_product_name_id = p.local_product_name_id
             WHERE l.is_deleted = 0
             AND p.is_deleted = 0
             AND l.to_blog_id = %d
             AND l.local_product_lot_is_active = 1
             AND l.exp_date IS NOT NULL
             AND l.exp_date <= %s
             AND l.exp_date >= CURDATE()
             ORDER BY l.exp_date ASC, p.local_product_name ASC
             LIMIT 500",
            $blog_id,
            $exp_date_limit
        ));

        $products = [];
        $product_groups = [];

        foreach ($lots as $lot) {
            $product_id = $lot->local_product_name_id;

            // Tính số ngày còn lại
            $exp_timestamp = strtotime($lot->exp_date);
            $now_timestamp = current_time('timestamp');
            $days_remaining = floor(($exp_timestamp - $now_timestamp) / (60 * 60 * 24));

            // Nhóm theo sản phẩm
            if (!isset($product_groups[$product_id])) {
                $product_groups[$product_id] = [
                    'product_id' => $product_id,
                    'product_name' => $lot->local_product_name,
                    'barcode_main' => $lot->local_product_barcode_main ?? '',
                    'is_tracking' => intval($lot->local_product_is_tracking) === 1,
                    'lots' => [],
                    'min_days_remaining' => $days_remaining,
                    'total_lots' => 0,
                ];
            }

            $product_groups[$product_id]['lots'][] = [
                'lot_id' => $lot->lot_id,
                'barcode' => $lot->lot_barcode ?? '',
                'lot_code' => $lot->lot_code ?? '',
                'exp_date' => $lot->exp_date,
                'exp_date_formatted' => date('d/m/Y', strtotime($lot->exp_date)),
                'mfg_date' => $lot->mfg_date ? date('d/m/Y', strtotime($lot->mfg_date)) : '',
                'days_remaining' => $days_remaining,
            ];

            $product_groups[$product_id]['total_lots']++;

            // Cập nhật min days remaining
            if ($days_remaining < $product_groups[$product_id]['min_days_remaining']) {
                $product_groups[$product_id]['min_days_remaining'] = $days_remaining;
            }
        }

        // Chuyển về array và sắp xếp theo min_days_remaining
        $products = array_values($product_groups);
        usort($products, function ($a, $b) {
            return $a['min_days_remaining'] - $b['min_days_remaining'];
        });

        // Lấy WooCommerce Product ID cho mỗi sản phẩm
        foreach ($products as &$product) {
            $woo_product_id = get_post_meta($product['product_id'], '_tgs_product_id', true);
            if (!$woo_product_id) {
                // Tìm ngược lại từ TGS product ID
                $woo_product_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta}
                     WHERE meta_key = '_tgs_product_id'
                     AND meta_value = %d
                     LIMIT 1",
                    $product['product_id']
                ));
            }
            $product['woo_product_id'] = $woo_product_id ? intval($woo_product_id) : null;
        }

        wp_send_json_success([
            'products' => $products,
            'total' => count($products),
            'days_filter' => $days,
        ]);
    }

    /**
     * Lấy danh sách sản phẩm sắp hết hạn (PHP function, không qua AJAX)
     * Sử dụng bảng wp_global_product_lots
     * 
     * @param int $days Số ngày
     * @return array
     */
    public static function get_expiring_products($days = 30)
    {
        global $wpdb;

        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $product_table = $wpdb->prefix . 'local_product_name';
        $blog_id = get_current_blog_id();

        $exp_date_limit = date('Y-m-d', strtotime("+{$days} days"));

        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                l.global_product_lot_id AS lot_id,
                l.global_product_lot_barcode AS lot_barcode,
                l.exp_date,
                l.local_product_name_id,
                p.local_product_name
             FROM $lot_table l
             INNER JOIN $product_table p ON l.local_product_name_id = p.local_product_name_id
             WHERE l.is_deleted = 0
             AND p.is_deleted = 0
             AND l.to_blog_id = %d
             AND l.local_product_lot_is_active = 1
             AND l.exp_date IS NOT NULL
             AND l.exp_date <= %s
             AND l.exp_date >= CURDATE()
             ORDER BY l.exp_date ASC
             LIMIT 500",
            $blog_id,
            $exp_date_limit
        ));

        return $lots;
    }
}

// Initialize
TGS_POS_Expiring_Products::init();
