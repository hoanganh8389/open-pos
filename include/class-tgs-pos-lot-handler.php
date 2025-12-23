<?php
/**
 * TGS POS Lot Handler
 * 
 * Xử lý lot barcode cho sản phẩm tracking trong POS
 * 
 * @package tgs_pos
 * @subpackage Integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Lot_Handler
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // AJAX endpoint để lấy danh sách lot của sản phẩm
        add_action('wp_ajax_tgs_pos_get_product_lots', [__CLASS__, 'ajax_get_product_lots']);
        add_action('wp_ajax_nopriv_tgs_pos_get_product_lots', [__CLASS__, 'ajax_get_product_lots']);
        
        // AJAX endpoint để lấy thông tin sản phẩm (có tracking không)
        add_action('wp_ajax_tgs_pos_get_product_info', [__CLASS__, 'ajax_get_product_info']);
        add_action('wp_ajax_nopriv_tgs_pos_get_product_info', [__CLASS__, 'ajax_get_product_info']);
    }

    /**
     * AJAX: Lấy thông tin sản phẩm (có tracking không, barcode chính)
     * 
     * @param int $woo_product_id WooCommerce Product ID
     * @return array|null
     */
    public static function ajax_get_product_info()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $woo_product_id = intval($_POST['product_id'] ?? 0);
        
        if (!$woo_product_id) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        // Lấy TGS Product ID từ WooCommerce product meta
        $tgs_product_id = get_post_meta($woo_product_id, '_tgs_product_id', true);
        
        if (!$tgs_product_id) {
            wp_send_json_error(['message' => 'Sản phẩm chưa được liên kết với TGS']);
        }

        global $wpdb;
        
        // Lấy thông tin sản phẩm từ TGS
        $table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            wp_send_json_error(['message' => 'Bảng TGS không tồn tại']);
        }

        $product = $wpdb->get_row($wpdb->prepare(
            "SELECT local_product_name_id, local_product_name, local_product_barcode_main, local_product_is_tracking
             FROM $table
             WHERE local_product_name_id = %d
             AND is_deleted = 0",
            $tgs_product_id
        ));

        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm trong TGS']);
        }

        wp_send_json_success([
            'tgs_product_id' => $product->local_product_name_id,
            'product_name' => $product->local_product_name,
            'barcode_main' => $product->local_product_barcode_main ?? '',
            'is_tracking' => intval($product->local_product_is_tracking) === 1,
        ]);
    }

    /**
     * AJAX: Lấy danh sách lot của sản phẩm
     * 
     * @param int $woo_product_id WooCommerce Product ID
     * @param int $quantity Số lượng cần (để lấy đủ lot)
     * @return array
     */
    public static function ajax_get_product_lots()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $woo_product_id = intval($_POST['product_id'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 1);
        
        if (!$woo_product_id) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        // Lấy TGS Product ID
        $tgs_product_id = get_post_meta($woo_product_id, '_tgs_product_id', true);
        
        if (!$tgs_product_id) {
            wp_send_json_error(['message' => 'Sản phẩm chưa được liên kết với TGS']);
        }

        global $wpdb;
        
        // Lấy danh sách lot còn active
        $lot_table = $wpdb->prefix . 'local_product_lot';
        if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") !== $lot_table) {
            wp_send_json_error(['message' => 'Bảng lot không tồn tại']);
        }

        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                local_product_lot_id,
                local_product_lot_barcode,
                lot_code,
                mfg_date,
                exp_date,
                local_product_lot_is_active,
                local_product_lot_condition
             FROM $lot_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = 1
             ORDER BY exp_date ASC, mfg_date DESC
             LIMIT %d",
            $tgs_product_id,
            $quantity * 10 // Lấy nhiều hơn để có đủ lựa chọn
        ));

        $lot_list = [];
        foreach ($lots as $lot) {
            $exp_date = $lot->exp_date ? date('d/m/Y', strtotime($lot->exp_date)) : '—';
            $mfg_date = $lot->mfg_date ? date('d/m/Y', strtotime($lot->mfg_date)) : '—';
            
            // Tính số ngày còn lại đến hết hạn
            $days_remaining = null;
            if ($lot->exp_date) {
                $exp_timestamp = strtotime($lot->exp_date);
                $now_timestamp = current_time('timestamp');
                $days_remaining = floor(($exp_timestamp - $now_timestamp) / (60 * 60 * 24));
            }

            $lot_list[] = [
                'lot_id' => $lot->local_product_lot_id,
                'barcode' => $lot->local_product_lot_barcode ?? '',
                'lot_code' => $lot->lot_code ?? '',
                'mfg_date' => $mfg_date,
                'exp_date' => $exp_date,
                'days_remaining' => $days_remaining,
                'is_active' => intval($lot->local_product_lot_is_active) === 1,
                'condition' => intval($lot->local_product_lot_condition),
            ];
        }

        wp_send_json_success([
            'lots' => $lot_list,
            'total' => count($lot_list),
        ]);
    }

    /**
     * Lấy TGS Product ID từ WooCommerce Product ID
     * 
     * @param int $woo_product_id
     * @return int|null
     */
    public static function get_tgs_product_id($woo_product_id)
    {
        return get_post_meta($woo_product_id, '_tgs_product_id', true);
    }

    /**
     * Kiểm tra sản phẩm có tracking không
     * 
     * @param int $woo_product_id
     * @return bool
     */
    public static function is_product_tracking($woo_product_id)
    {
        $tgs_product_id = self::get_tgs_product_id($woo_product_id);
        if (!$tgs_product_id) {
            return false;
        }

        global $wpdb;
        $table = $wpdb->prefix . 'local_product_name';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return false;
        }

        $is_tracking = $wpdb->get_var($wpdb->prepare(
            "SELECT local_product_is_tracking
             FROM $table
             WHERE local_product_name_id = %d
             AND is_deleted = 0",
            $tgs_product_id
        ));

        return intval($is_tracking) === 1;
    }
}

// Initialize
TGS_POS_Lot_Handler::init();

