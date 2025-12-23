<?php
/**
 * TGS POS AJAX Product Handler
 * 
 * Xử lý AJAX liên quan đến sản phẩm TGS (không dùng WooCommerce)
 * 
 * @package tgs_pos
 * @subpackage Functions\AJAX
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Product
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // Tìm sản phẩm từ barcode lot
        add_action('wp_ajax_tgs_pos_search_by_lot_barcode', [__CLASS__, 'search_by_lot_barcode']);
        add_action('wp_ajax_nopriv_tgs_pos_search_by_lot_barcode', [__CLASS__, 'search_by_lot_barcode']);
        
        // Tìm sản phẩm từ barcode chính, tên, hoặc SKU
        add_action('wp_ajax_tgs_pos_search_products', [__CLASS__, 'search_products']);
        add_action('wp_ajax_nopriv_tgs_pos_search_products', [__CLASS__, 'search_products']);
        
        // Lấy thông tin sản phẩm
        add_action('wp_ajax_tgs_pos_get_product_info', [__CLASS__, 'get_product_info']);
        add_action('wp_ajax_nopriv_tgs_pos_get_product_info', [__CLASS__, 'get_product_info']);
        
        // Lấy danh sách lot của sản phẩm
        add_action('wp_ajax_tgs_pos_get_product_lots', [__CLASS__, 'get_product_lots']);
        add_action('wp_ajax_nopriv_tgs_pos_get_product_lots', [__CLASS__, 'get_product_lots']);
    }

    /**
     * Tìm sản phẩm từ barcode lot (ưu tiên)
     */
    public static function search_by_lot_barcode()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $barcode = sanitize_text_field($_POST['barcode'] ?? '');
        
        if (empty($barcode)) {
            wp_send_json_error(['message' => 'Barcode không được để trống']);
        }

        global $wpdb;
        
        // Kiểm tra bảng tồn tại
        $lot_table = $wpdb->prefix . 'local_product_lot';
        $product_table = $wpdb->prefix . 'local_product_name';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") !== $lot_table ||
            $wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_error(['message' => 'Bảng TGS không tồn tại']);
        }

        // Tìm lot theo barcode
        $lot = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                l.local_product_lot_id,
                l.local_product_lot_barcode,
                l.local_product_name_id,
                l.local_product_lot_is_active,
                l.exp_date,
                p.local_product_name,
                p.local_product_barcode_main,
                p.local_product_is_tracking,
                p.local_product_price,
                p.local_product_thumbnail
             FROM $lot_table l
             INNER JOIN $product_table p ON l.local_product_name_id = p.local_product_name_id
             WHERE l.local_product_lot_barcode = %s
             AND l.is_deleted = 0
             AND p.is_deleted = 0
             LIMIT 1",
            $barcode
        ));

        if (!$lot) {
            wp_send_json_error(['message' => 'Không tìm thấy lot với barcode: ' . $barcode]);
        }

        // Kiểm tra lot có active không
        if (intval($lot->local_product_lot_is_active) !== 1) {
            wp_send_json_error(['message' => 'Lot này đã được bán hoặc không còn hoạt động']);
        }

        // Lấy tồn kho thực tế (số lot active)
        $stock_qty = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) 
             FROM $lot_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = 1",
            $lot->local_product_name_id
        ));

        // Tính số ngày còn lại
        $days_remaining = null;
        if ($lot->exp_date) {
            $exp_timestamp = strtotime($lot->exp_date);
            $now_timestamp = current_time('timestamp');
            $days_remaining = floor(($exp_timestamp - $now_timestamp) / (60 * 60 * 24));
        }

        // Lấy hình ảnh (từ thumbnail hoặc placeholder)
        $image_url = '';
        if (!empty($lot->local_product_thumbnail)) {
            $image_url = $lot->local_product_thumbnail;
        } else {
            // Placeholder image URL
            $image_url = TMDPOS_PLUGIN_URL . 'assets/images/barcode.png';
        }

        wp_send_json_success([
            'tgs_product_id' => intval($lot->local_product_name_id),
            'lot_id' => intval($lot->local_product_lot_id),
            'product_name' => $lot->local_product_name,
            'barcode_main' => $lot->local_product_barcode_main ?? '',
            'lot_barcode' => $lot->local_product_lot_barcode,
            'is_tracking' => intval($lot->local_product_is_tracking) === 1,
            'price' => floatval($lot->local_product_price ?? 0),
            'image' => $image_url,
            'stock_qty' => intval($stock_qty),
            'exp_date' => $lot->exp_date ? date('d/m/Y', strtotime($lot->exp_date)) : null,
            'days_remaining' => $days_remaining,
        ]);
    }

    /**
     * Tìm sản phẩm từ barcode chính, tên, hoặc SKU
     */
    public static function search_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $query = sanitize_text_field($_POST['query'] ?? '');
        
        if (empty($query) || strlen($query) < 2) {
            wp_send_json_success(['products' => []]);
        }

        global $wpdb;
        
        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table = $wpdb->prefix . 'local_product_lot';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_success(['products' => []]);
        }

        // Tìm trong bảng local_product_name
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                local_product_name_id,
                local_product_name,
                local_product_barcode_main,
                local_product_is_tracking,
                local_product_price,
                local_product_thumbnail,
                local_product_status
             FROM $product_table
             WHERE (local_product_barcode_main LIKE %s 
                    OR local_product_name LIKE %s)
             AND is_deleted = 0
             AND local_product_status != 'inactive'
             LIMIT 20",
            '%' . $query . '%',
            '%' . $query . '%'
        ));

        $results = [];
        
        foreach ($products as $product) {
            // Đếm tồn kho (số lot active)
            $stock_qty = 0;
            if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") === $lot_table) {
                $stock_qty = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) 
                     FROM $lot_table
                     WHERE local_product_name_id = %d
                     AND is_deleted = 0
                     AND local_product_lot_is_active = 1",
                    $product->local_product_name_id
                ));
            }

            // Lấy hình ảnh
            $image_url = '';
            if (!empty($product->local_product_thumbnail)) {
                $image_url = $product->local_product_thumbnail;
            } else {
                $image_url = TMDPOS_PLUGIN_URL . 'assets/images/barcode.png';
            }

            $results[] = [
                'id' => intval($product->local_product_name_id),
                'name' => $product->local_product_name,
                'price' => floatval($product->local_product_price ?? 0),
                'image' => $image_url,
                'barcode_main' => $product->local_product_barcode_main ?? '',
                'is_tracking' => intval($product->local_product_is_tracking) === 1,
                'stock_qty' => intval($stock_qty),
                'tgs_product_id' => intval($product->local_product_name_id)
            ];
        }

        wp_send_json_success(['products' => $results]);
    }

    /**
     * Lấy thông tin sản phẩm
     */
    public static function get_product_info()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $tgs_product_id = intval($_POST['product_id'] ?? 0);
        
        if (!$tgs_product_id) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        global $wpdb;
        
        $product_table = $wpdb->prefix . 'local_product_name';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_error(['message' => 'Bảng TGS không tồn tại']);
        }

        $product = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                local_product_name_id,
                local_product_name,
                local_product_barcode_main,
                local_product_is_tracking,
                local_product_price,
                local_product_thumbnail
             FROM $product_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0",
            $tgs_product_id
        ));

        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm']);
        }

        wp_send_json_success([
            'tgs_product_id' => intval($product->local_product_name_id),
            'product_name' => $product->local_product_name,
            'barcode_main' => $product->local_product_barcode_main ?? '',
            'is_tracking' => intval($product->local_product_is_tracking) === 1,
            'price' => floatval($product->local_product_price ?? 0),
            'image' => !empty($product->local_product_thumbnail) ? $product->local_product_thumbnail : (TMDPOS_PLUGIN_URL . 'assets/images/barcode.png'),
        ]);
    }

    /**
     * Lấy danh sách lot của sản phẩm
     */
    public static function get_product_lots()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $tgs_product_id = intval($_POST['product_id'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 1);
        
        if (!$tgs_product_id) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        global $wpdb;
        
        $lot_table = $wpdb->prefix . 'local_product_lot';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") !== $lot_table) {
            wp_send_json_error(['message' => 'Bảng lot không tồn tại']);
        }

        // Lấy toàn bộ lot ACTIVE (không giới hạn) để đồng bộ đúng tồn kho
        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                local_product_lot_id,
                local_product_lot_barcode,
                lot_code,
                mfg_date,
                exp_date,
                local_product_lot_is_active
             FROM $lot_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = 1
             ORDER BY exp_date ASC, mfg_date DESC",
            $tgs_product_id
        ));

        $lot_list = [];
        foreach ($lots as $lot) {
            $exp_date = $lot->exp_date ? date('d/m/Y', strtotime($lot->exp_date)) : '—';
            $mfg_date = $lot->mfg_date ? date('d/m/Y', strtotime($lot->mfg_date)) : '—';
            
            // Tính số ngày còn lại
            $days_remaining = null;
            if ($lot->exp_date) {
                $exp_timestamp = strtotime($lot->exp_date);
                $now_timestamp = current_time('timestamp');
                $days_remaining = floor(($exp_timestamp - $now_timestamp) / (60 * 60 * 24));
            }

            $lot_list[] = [
                'lot_id' => intval($lot->local_product_lot_id),
                'barcode' => $lot->local_product_lot_barcode ?? '',
                'lot_code' => $lot->lot_code ?? '',
                'mfg_date' => $mfg_date,
                'exp_date' => $exp_date,
                'days_remaining' => $days_remaining,
                'is_active' => intval($lot->local_product_lot_is_active) === 1,
            ];
        }

        wp_send_json_success([
            'lots' => $lot_list,
            'total' => count($lot_list),
        ]);
    }

    /**
     * Lấy tồn kho thực tế của sản phẩm (số lot active)
     */
    public static function get_current_stock($tgs_product_id)
    {
        global $wpdb;
        
        $lot_table = $wpdb->prefix . 'local_product_lot';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") !== $lot_table) {
            return 0;
        }

        $stock = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) 
             FROM $lot_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = 1",
            $tgs_product_id
        ));

        return intval($stock ?: 0);
    }
}

// Initialize
TGS_POS_Ajax_Product::init();

