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

        // Tìm sản phẩm từ barcode chính, tên, hoặc SKU
        add_action('wp_ajax_tgs_pos_search_products', [__CLASS__, 'search_products']);

        // Lấy thông tin sản phẩm
        add_action('wp_ajax_tgs_pos_get_product_info', [__CLASS__, 'get_product_info']);

        // Lấy danh sách lot của sản phẩm
        add_action('wp_ajax_tgs_pos_get_product_lots', [__CLASS__, 'get_product_lots']);

        // Lấy danh sách sản phẩm con HSD
        add_action('wp_ajax_tgs_pos_get_hsd_children', [__CLASS__, 'get_hsd_children']);

        // Danh mục & sản phẩm theo danh mục
        add_action('wp_ajax_tgs_pos_get_categories', [__CLASS__, 'get_categories']);
        add_action('wp_ajax_tgs_pos_get_products_by_category', [__CLASS__, 'get_products_by_category']);

        // Lô sắp hết hạn / đã hết hạn
        add_action('wp_ajax_tgs_pos_get_expiring_lots', [__CLASS__, 'get_expiring_lots']);
    }

    /**
     * Tìm sản phẩm từ barcode lot (ưu tiên)
     * Sử dụng bảng wp_global_product_lots thay vì local_product_lot
     */
    public static function search_by_lot_barcode()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $barcode = sanitize_text_field($_POST['barcode'] ?? '');

        if (empty($barcode)) {
            wp_send_json_error(['message' => 'Barcode không được để trống']);
        }

        global $wpdb;

        // Sử dụng bảng GLOBAL lots
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $product_table = $wpdb->prefix . 'local_product_name';
        $blog_id = get_current_blog_id();

        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_error(['message' => 'Bảng sản phẩm không tồn tại']);
        }

        // Tìm lot theo barcode trong bảng global, filter theo to_blog_id.
        // Hỗ trợ tìm theo suffix (nếu barcode là số, thử thêm prefix 'tgs_').
        $barcode_with_prefix = 'tgs_' . $barcode;

        $lot = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                l.global_product_lot_id AS lot_id,
                l.global_product_lot_barcode AS lot_barcode,
                l.local_product_name_id,
                l.local_product_sku,
                l.local_product_lot_is_active,
                l.exp_date,
                l.mfg_date,
                l.lot_code,
                COALESCE(psku.local_product_name_id, pid.local_product_name_id, l.local_product_name_id) AS product_id,
                COALESCE(psku.local_product_name, pid.local_product_name) AS local_product_name,
                COALESCE(psku.local_product_sku, pid.local_product_sku, l.local_product_sku) AS product_sku,
                COALESCE(psku.local_product_barcode_main, pid.local_product_barcode_main, l.local_product_barcode_main) AS local_product_barcode_main,
                COALESCE(psku.local_product_is_tracking, pid.local_product_is_tracking, 0) AS local_product_is_tracking,
                COALESCE(psku.local_product_price, pid.local_product_price, 0) AS local_product_price,
                COALESCE(psku.local_product_price_after_tax, pid.local_product_price_after_tax, COALESCE(psku.local_product_price, pid.local_product_price, 0)) AS local_product_price_after_tax,
                COALESCE(psku.local_product_thumbnail, pid.local_product_thumbnail, '') AS local_product_thumbnail,
                COALESCE(psku.local_product_tax, pid.local_product_tax, 0) AS local_product_tax,
                COALESCE(psku.is_under_24m, pid.is_under_24m, 0) AS is_under_24m
             FROM $lot_table l
             LEFT JOIN $product_table psku
                ON l.local_product_sku IS NOT NULL
               AND l.local_product_sku != ''
               AND psku.local_product_sku = l.local_product_sku
               AND psku.is_deleted = 0
             LEFT JOIN $product_table pid
                ON (psku.local_product_name_id IS NULL)
               AND l.local_product_name_id = pid.local_product_name_id
               AND pid.is_deleted = 0
             WHERE (l.global_product_lot_barcode = %s OR l.global_product_lot_barcode = %s)
             AND l.to_blog_id = %d
             AND l.is_deleted = 0
             LIMIT 1",
            $barcode,
            $barcode_with_prefix,
            $blog_id
        ));

        if (!$lot) {
            // Fallback: tìm sản phẩm con HSD theo special_barcode hoặc SKU (KHÔNG tìm theo barcode_main,
            // vì barcode_main có thể trùng với barcode NSX của cha — khi đó cần mở modal chọn HSD)
            $child_product = $wpdb->get_row($wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_sku,
                        local_product_barcode_main, local_product_is_tracking,
                        local_product_price, local_product_price_after_tax,
                        local_product_thumbnail, local_product_tax,
                        local_product_quantity_no_tracking,
                        local_product_parent_sku, local_product_hsd,
                        local_product_special_barcode, is_under_24m
                 FROM $product_table
                 WHERE (local_product_special_barcode = %s
                        OR local_product_sku = %s)
                 AND local_product_parent_sku IS NOT NULL
                 AND local_product_parent_sku != ''
                 AND is_deleted = 0
                 LIMIT 1",
                $barcode,
                $barcode
            ));

            if ($child_product) {
                $parent_product_id = 0;
                $parent_is_under_24m = 0;

                if (!empty($child_product->local_product_parent_sku)) {
                    $parent_row = $wpdb->get_row($wpdb->prepare(
                        "SELECT local_product_name_id, is_under_24m
                         FROM $product_table
                         WHERE local_product_sku = %s
                         AND is_deleted = 0
                         LIMIT 1",
                        $child_product->local_product_parent_sku
                    ));

                    if ($parent_row) {
                        $parent_product_id = intval($parent_row->local_product_name_id ?? 0);
                        $parent_is_under_24m = intval($parent_row->is_under_24m ?? 0);
                    }
                }

                $child_stock = intval($child_product->local_product_quantity_no_tracking ?? 0);
                $image_url = !empty($child_product->local_product_thumbnail)
                    ? $child_product->local_product_thumbnail
                    : TMDPOS_PLUGIN_URL . 'assets/images/default.png';
                $hsd_display = $child_product->local_product_hsd
                    ? date('d/m/Y', strtotime($child_product->local_product_hsd))
                    : '';
                $display_name = $child_product->local_product_name;
                if ($hsd_display) {
                    $display_name .= ' (HSD: ' . date('d/m/y', strtotime($child_product->local_product_hsd)) . ')';
                }

                wp_send_json_success([
                    'tgs_product_id' => intval($child_product->local_product_name_id),
                    'product_name' => $display_name,
                    'sku' => $child_product->local_product_sku ?? '',
                    'barcode_main' => $child_product->local_product_barcode_main ?? '',
                    'lot_barcode' => null,
                    'is_tracking' => false,
                    'is_hsd_child' => true,
                    'hsd' => $child_product->local_product_hsd,
                    'hsd_display' => $hsd_display,
                    'parent_sku' => $child_product->local_product_parent_sku,
                    'parent_product_id' => $parent_product_id,
                    'special_barcode' => $child_product->local_product_special_barcode,
                    'price' => floatval($child_product->local_product_price_after_tax ?? $child_product->local_product_price ?? 0),
                    'price_before_tax' => floatval($child_product->local_product_price ?? 0),
                    'tax' => floatval($child_product->local_product_tax ?? 0),
                    'image' => $image_url,
                    'stock_qty' => $child_stock,
                    'is_under_24m' => intval($child_product->is_under_24m ?? $parent_is_under_24m ?? 0),
                ]);
            }

            wp_send_json_error([
                'message' => 'Không tìm thấy lot với barcode: ' . $barcode,
                'error_code' => 'lot_not_found',
            ]);
        }

        if (intval($lot->local_product_is_tracking) !== 1) {
            wp_send_json_error([
                'message' => 'Mã này không thuộc sản phẩm theo dõi lot.',
                'error_code' => 'lot_invalid_product',
            ]);
        }

        // Kiểm tra lot có active không (sử dụng constant từ TGS_Shop_Constants)
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;
        if (intval($lot->local_product_lot_is_active) !== $active_status) {
            $status = intval($lot->local_product_lot_is_active);
            $message = 'Lot này không còn hoạt động';
            $error_code = 'lot_inactive';

            if ($status === 0) {
                $message = 'Mã này đã được bán, không thể bán lại';
                $error_code = 'lot_sold';
            } elseif ($status === 100) {
                $message = 'Mã này đang ở trạng thái trống, chưa định danh';
                $error_code = 'lot_blank';
            }

            wp_send_json_error([
                'message' => $message,
                'error_code' => $error_code,
                'lot_status' => $status,
            ]);
        }

        // Lấy tồn kho thực tế (số lot active trong shop này)
        if (!empty($lot->product_sku)) {
            $stock_qty = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) 
                 FROM $lot_table
                 WHERE local_product_sku = %s
                 AND to_blog_id = %d
                 AND is_deleted = 0
                 AND local_product_lot_is_active = %d",
                $lot->product_sku,
                $blog_id,
                $active_status
            ));
        } else {
            $stock_qty = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) 
                 FROM $lot_table
                 WHERE local_product_name_id = %d
                 AND to_blog_id = %d
                 AND is_deleted = 0
                 AND local_product_lot_is_active = %d",
                $lot->product_id,
                $blog_id,
                $active_status
            ));
        }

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
            $image_url = TMDPOS_PLUGIN_URL . 'assets/images/default.png';
        }

        wp_send_json_success([
            'tgs_product_id' => intval($lot->product_id),
            'lot_id' => intval($lot->lot_id),
            'product_name' => $lot->local_product_name,
            'sku' => $lot->product_sku ?? '',
            'barcode_main' => $lot->local_product_barcode_main ?? '',
            'lot_barcode' => $lot->lot_barcode,
            'lot_code' => $lot->lot_code ?? '',
            'is_tracking' => intval($lot->local_product_is_tracking) === 1,
            'price' => floatval($lot->local_product_price_after_tax ?? $lot->local_product_price ?? 0),
            'price_before_tax' => floatval($lot->local_product_price ?? 0),
            'tax' => floatval($lot->local_product_tax ?? 0),
            'image' => $image_url,
            'stock_qty' => intval($stock_qty),
            'mfg_date' => $lot->mfg_date ? date('d/m/Y', strtotime($lot->mfg_date)) : null,
            'exp_date' => $lot->exp_date ? date('d/m/Y', strtotime($lot->exp_date)) : null,
            'days_remaining' => $days_remaining,
            'is_under_24m' => intval($lot->is_under_24m ?? 0),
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
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id = get_current_blog_id();
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_success(['products' => []]);
        }

        // Tìm trong bảng local_product_name (loại bỏ sản phẩm con HSD)
        $like = '%' . $query . '%';
        $products = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                local_product_name_id,
                local_product_name,
                local_product_barcode_main,
                local_product_sku,
                local_product_is_tracking,
                local_product_price,
                local_product_price_after_tax,
                local_product_thumbnail,
                local_product_status,
                local_product_quantity_no_tracking,
                local_product_tax,
                is_under_24m
             FROM $product_table
             WHERE (local_product_barcode_main LIKE %s 
                    OR local_product_name LIKE %s
                    OR local_product_sku LIKE %s)
             AND is_deleted = 0
             AND local_product_status != 'inactive'
             AND (local_product_parent_sku IS NULL OR local_product_parent_sku = '')
             LIMIT 20",
            $like,
            $like,
            $like
        ));

        $results = [];

        foreach ($products as $product) {
            $is_tracking = intval($product->local_product_is_tracking) === 1;

            // Tính tồn kho dựa trên tracking status
            if ($is_tracking) {
                // Sản phẩm CÓ tracking: đếm số lot active trong shop hiện tại
                $stock_qty = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) 
                     FROM $lot_table
                     WHERE local_product_name_id = %d
                     AND to_blog_id = %d
                     AND is_deleted = 0
                     AND local_product_lot_is_active = %d",
                    $product->local_product_name_id,
                    $blog_id,
                    $active_status
                ));
            } else {
                // Sản phẩm KHÔNG tracking: lấy từ cột local_product_quantity_no_tracking
                $stock_qty = intval($product->local_product_quantity_no_tracking ?? 0);
            }

            // Lấy hình ảnh
            $image_url = '';
            if (!empty($product->local_product_thumbnail)) {
                $image_url = $product->local_product_thumbnail;
            } else {
                $image_url = TMDPOS_PLUGIN_URL . 'assets/images/default.png';
            }

            // Kiểm tra sản phẩm không tracking có con HSD không
            $has_children_hsd = false;
            if (!$is_tracking && !empty($product->local_product_sku)) {
                $child_count = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $product_table
                     WHERE local_product_parent_sku = %s
                     AND is_deleted = 0",
                    $product->local_product_sku
                ));
                $has_children_hsd = intval($child_count) > 0;

                // Nếu có con HSD, tồn kho parent = tổng tồn con
                if ($has_children_hsd) {
                    $stock_qty = $wpdb->get_var($wpdb->prepare(
                        "SELECT COALESCE(SUM(local_product_quantity_no_tracking), 0)
                         FROM $product_table
                         WHERE local_product_parent_sku = %s
                         AND is_deleted = 0",
                        $product->local_product_sku
                    ));
                }
            }

            $results[] = [
                'id' => intval($product->local_product_name_id),
                'name' => $product->local_product_name,
                'price' => floatval($product->local_product_price_after_tax ?? $product->local_product_price ?? 0),
                'price_before_tax' => floatval($product->local_product_price ?? 0),
                'tax' => floatval($product->local_product_tax ?? 0),
                'image' => $image_url,
                'barcode_main' => $product->local_product_barcode_main ?? '',
                'sku' => $product->local_product_sku ?? '',
                'is_tracking' => $is_tracking,
                'stock_qty' => intval($stock_qty),
                'tgs_product_id' => intval($product->local_product_name_id),
                'has_children_hsd' => $has_children_hsd,
                'is_under_24m' => intval($product->is_under_24m ?? 0),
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
                local_product_thumbnail,
                local_product_tax,
                is_under_24m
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
            'sku' => $product->local_product_sku ?? '',
            'is_tracking' => intval($product->local_product_is_tracking) === 1,
            'price' => floatval($product->local_product_price ?? 0),
            'tax' => floatval($product->local_product_tax ?? 0),
            'image' => !empty($product->local_product_thumbnail) ? $product->local_product_thumbnail : (TMDPOS_PLUGIN_URL . 'assets/images/default.png'),
            'is_under_24m' => intval($product->is_under_24m ?? 0),
        ]);
    }

    /**
     * Lấy danh sách lot của sản phẩm (CHỈ cho sản phẩm CÓ tracking)
     * Sản phẩm KHÔNG tracking chỉ trả về số lượng tối đa
     */
    public static function get_product_lots()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $tgs_product_id = intval($_POST['product_id'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 1);
        $lot_code_filter = sanitize_text_field($_POST['lot_code'] ?? '');
        $exp_date_filter = sanitize_text_field($_POST['exp_date'] ?? '');
        $search_filter = sanitize_text_field($_POST['search'] ?? '');

        if (!$tgs_product_id) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        global $wpdb;

        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id = get_current_blog_id();
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        // Kiểm tra sản phẩm có tracking không
        $product = $wpdb->get_row($wpdb->prepare(
            "SELECT local_product_name_id, local_product_is_tracking, local_product_quantity_no_tracking, local_product_sku
             FROM $product_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0",
            $tgs_product_id
        ));

        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm']);
        }

        $is_tracking = intval($product->local_product_is_tracking) === 1;

        if (!$is_tracking) {
            // Sản phẩm KHÔNG tracking: chỉ trả về số lượng tối đa
            $max_quantity = intval($product->local_product_quantity_no_tracking ?? 0);

            wp_send_json_success([
                'is_tracking' => false,
                'max_quantity' => $max_quantity,
                'lots' => [], // Không có danh sách lot
                'total' => 0,
            ]);
            return;
        }

        $where = [
            'l.to_blog_id = %d',
            'l.is_deleted = 0',
            'l.local_product_lot_is_active = %d',
        ];
        $params = [$blog_id, $active_status];

        if (!empty($product->local_product_sku)) {
            $where[] = 'l.local_product_sku = %s';
            $params[] = $product->local_product_sku;
        } else {
            $where[] = 'l.local_product_name_id = %d';
            $params[] = $tgs_product_id;
        }

        if ($lot_code_filter !== '') {
            $where[] = 'l.lot_code = %s';
            $params[] = $lot_code_filter;
        }

        if ($exp_date_filter !== '') {
            $normalized_exp_date = self::normalize_date_string($exp_date_filter);
            if (!empty($normalized_exp_date)) {
                $where[] = 'l.exp_date = %s';
                $params[] = $normalized_exp_date;
            }
        }

        if ($search_filter !== '') {
            $search_like = '%' . $wpdb->esc_like($search_filter) . '%';
            $where[] = '(l.global_product_lot_barcode LIKE %s OR l.lot_code LIKE %s)';
            $params[] = $search_like;
            $params[] = $search_like;
        }

        $sql = "SELECT 
                l.global_product_lot_id AS lot_id,
                l.global_product_lot_barcode AS lot_barcode,
                l.lot_code,
                l.mfg_date,
                l.exp_date,
                l.local_product_lot_is_active
             FROM $lot_table l
             WHERE " . implode(' AND ', $where) . "
             ORDER BY l.exp_date ASC, l.mfg_date DESC, l.updated_at DESC";

        $lots = $wpdb->get_results($wpdb->prepare($sql, ...$params));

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
                'lot_id' => intval($lot->lot_id),
                'barcode' => $lot->lot_barcode ?? '',
                'lot_code' => $lot->lot_code ?? '',
                'mfg_date' => $mfg_date,
                'exp_date' => $exp_date,
                'days_remaining' => $days_remaining,
                'is_active' => intval($lot->local_product_lot_is_active) === $active_status,
            ];
        }

        wp_send_json_success([
            'is_tracking' => true,
            'lots' => $lot_list,
            'total' => count($lot_list),
            'requested_quantity' => $quantity,
        ]);
    }

    /**
     * Lấy tồn kho thực tế của sản phẩm
     * - Nếu CÓ tracking: đếm số lot active trong shop hiện tại (wp_global_product_lots)
     * - Nếu KHÔNG tracking: lấy từ local_product_quantity_no_tracking
     */
    public static function get_current_stock($tgs_product_id)
    {
        global $wpdb;

        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id = get_current_blog_id();
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        // Kiểm tra xem sản phẩm có tracking không
        $is_tracking = $wpdb->get_var($wpdb->prepare(
            "SELECT local_product_is_tracking 
             FROM $product_table
             WHERE local_product_name_id = %d
             AND is_deleted = 0",
            $tgs_product_id
        ));

        if (intval($is_tracking) === 1) {
            // Sản phẩm CÓ tracking: đếm số lot active trong shop hiện tại
            $stock = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) 
                 FROM $lot_table
                 WHERE local_product_name_id = %d
                 AND to_blog_id = %d
                 AND is_deleted = 0
                 AND local_product_lot_is_active = %d",
                $tgs_product_id,
                $blog_id,
                $active_status
            ));
        } else {
            // Sản phẩm KHÔNG tracking: lấy từ cột local_product_quantity_no_tracking
            $stock = $wpdb->get_var($wpdb->prepare(
                "SELECT local_product_quantity_no_tracking 
                 FROM $product_table
                 WHERE local_product_name_id = %d
                 AND is_deleted = 0",
                $tgs_product_id
            ));
        }

        return intval($stock ?: 0);
    }

    /**
     * Hỗ trợ nhận ngày theo nhiều định dạng filter đơn giản.
     */
    private static function normalize_date_string($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $value, $matches)) {
            return $matches[3] . '-' . $matches[2] . '-' . $matches[1];
        }

        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return null;
        }

        return gmdate('Y-m-d', $timestamp);
    }

    /**
     * Lấy danh sách danh mục dạng cây (sử dụng global_product_cat_path)
     * 
     * Trả về cây danh mục đệ quy từ bảng wp_global_product_cat
     * Mỗi node có: id, code, path, is_virtual, children, has_children
     */
    public static function get_categories()
    {
        // Chấp nhận cả tmd_pos_nonce và tgs_pos_nonce để tránh lỗi 403
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }

        global $wpdb;
        $product_table = $wpdb->prefix . 'local_product_name';

        // Tính toán danh mục nào có sản phẩm + đếm số lượng SP mỗi danh mục
        $categories_with_products = [];
        $category_product_counts = []; // Đếm SP trực tiếp cho mỗi category path
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") === $product_table) {
            $product_paths = $wpdb->get_col(
                "SELECT local_product_category_path 
                 FROM `$product_table` 
                 WHERE (is_deleted = 0 OR is_deleted IS NULL) 
                 AND local_product_category_path IS NOT NULL 
                 AND local_product_category_path != ''"
            );

            foreach ($product_paths as $product_path) {
                $individual_paths = explode('|', $product_path);
                foreach ($individual_paths as $p) {
                    $p = trim($p);
                    if (empty($p)) continue;
                    $categories_with_products[$p] = true;
                    // Đếm SP trực tiếp cho path này
                    if (!isset($category_product_counts[$p])) {
                        $category_product_counts[$p] = 0;
                    }
                    $category_product_counts[$p]++;
                    // Đánh dấu tất cả danh mục cha
                    $parts = explode('\\', $p);
                    $current = '';
                    foreach ($parts as $part) {
                        $current = $current === '' ? $part : $current . '\\' . $part;
                        $categories_with_products[$current] = true;
                    }
                }
            }

            // Tính total counts (bao gồm tất cả descendants) bằng cách cộng dồn lên cha
            $category_total_counts = [];
            foreach ($category_product_counts as $path => $count) {
                // Cộng cho chính path này
                if (!isset($category_total_counts[$path])) {
                    $category_total_counts[$path] = 0;
                }
                $category_total_counts[$path] += $count;
                // Cộng dồn cho tất cả path cha
                $parts = explode('\\', $path);
                $current = '';
                for ($i = 0; $i < count($parts) - 1; $i++) {
                    $current = $current === '' ? $parts[$i] : $current . '\\' . $parts[$i];
                    if (!isset($category_total_counts[$current])) {
                        $category_total_counts[$current] = 0;
                    }
                    $category_total_counts[$current] += $count;
                }
            }
        }

        // Thử sử dụng TGS_Global_Category_Helper nếu có
        if (class_exists('TGS_Global_Category_Helper')) {
            try {
                $tree = TGS_Global_Category_Helper::build_category_tree(false);
                // Chuyển đổi tree sang format phù hợp cho POS
                $formatted_tree = self::format_category_tree_for_pos($tree, $categories_with_products, $category_product_counts, $category_total_counts);
                wp_send_json_success($formatted_tree);
                return;
            } catch (Exception $e) {
                // Fallback to old method if helper fails
            }
        }

        // Fallback: sử dụng bảng local_product_cat như cũ
        $cat_table = $wpdb->prefix . 'local_product_cat';
        if ($wpdb->get_var("SHOW TABLES LIKE '$cat_table'") !== $cat_table) {
            wp_send_json_success([]);
        }
        $rows = $wpdb->get_results("SELECT local_product_cat_id AS id, local_product_cat_name AS name, local_cat_parent_id AS parent_id FROM $cat_table WHERE (local_product_cat_status != 0 OR local_product_cat_status IS NULL) ORDER BY local_cat_parent_id ASC, local_product_cat_name ASC", ARRAY_A);

        // Đánh dấu danh mục có sản phẩm cho fallback (dùng cat_id)
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") === $product_table) {
            $cat_ids_with_products = [];
            $cat_ids = $wpdb->get_col(
                "SELECT DISTINCT local_product_cat_id 
                 FROM `$product_table` 
                 WHERE (is_deleted = 0 OR is_deleted IS NULL) 
                 AND local_product_cat_id IS NOT NULL 
                 AND local_product_cat_id > 0"
            );
            foreach ($cat_ids as $cid) {
                $cat_ids_with_products[intval($cid)] = true;
            }

            // Đánh dấu danh mục cha (nếu con có sản phẩm)
            $parent_of = [];
            foreach ($rows as $row) {
                $parent_of[intval($row['id'])] = intval($row['parent_id'] ?? 0);
            }
            $cats_with_products_subtree = $cat_ids_with_products;
            foreach ($cat_ids_with_products as $cat_id => $_) {
                $current_id = $cat_id;
                while (isset($parent_of[$current_id]) && $parent_of[$current_id] > 0) {
                    $current_id = $parent_of[$current_id];
                    if (isset($cats_with_products_subtree[$current_id])) break;
                    $cats_with_products_subtree[$current_id] = true;
                }
            }

            foreach ($rows as &$row) {
                $row['has_products_in_subtree'] = isset($cats_with_products_subtree[intval($row['id'])]);
            }
            unset($row);
        }

        wp_send_json_success($rows);
    }

    /**
     * Format cây danh mục từ TGS_Global_Category_Helper cho POS
     * 
     * @param array $tree Cây từ build_category_tree()
     * @return array Cây đã format
     */
    private static function format_category_tree_for_pos($tree, $categories_with_products = [], $category_product_counts = [], $category_total_counts = [])
    {
        $result = [];
        foreach ($tree as $node) {
            $cat_path = $node['path'] ?? '';
            $has_products = empty($categories_with_products) ? true : isset($categories_with_products[$cat_path]);
            $direct_count = $category_product_counts[$cat_path] ?? 0;

            $formatted_node = [
                'id' => intval($node['id']),
                'code' => $node['code'],
                'name' => $node['code'], // Sử dụng code làm tên hiển thị
                'path' => $cat_path,
                'is_virtual' => $node['is_virtual'] ?? false,
                'has_children' => !empty($node['children']),
                'children' => [],
                'has_products_in_subtree' => $has_products,
                'product_count' => $direct_count, // SP trực tiếp
                'total_product_count' => $direct_count // SP bao gồm cả con cháu (sẽ cộng dồn bên dưới)
            ];

            if (!empty($node['children'])) {
                $formatted_node['children'] = self::format_category_tree_for_pos($node['children'], $categories_with_products, $category_product_counts, $category_total_counts);
                // Cộng dồn total_product_count từ children (bao gồm tất cả cháu chắt)
                $children_total = 0;
                foreach ($formatted_node['children'] as $child) {
                    $children_total += ($child['total_product_count'] ?? 0);
                    if (!$has_products && !empty($child['has_products_in_subtree'])) {
                        $formatted_node['has_products_in_subtree'] = true;
                    }
                }
                $formatted_node['total_product_count'] = $direct_count + $children_total;
            }

            $result[] = $formatted_node;
        }
        return $result;
    }

    /**
     * Chuẩn hóa category path trước khi dùng trong SQL.
     */
    private static function normalize_category_path($category_path)
    {
        if (empty($category_path)) {
            return '';
        }

        return str_replace('\\\\', chr(92), $category_path);
    }

    /**
     * Build điều kiện lọc sản phẩm theo category path hoặc cat_id.
     */
    private static function build_category_filter_clause($category_path, $cat_id, $path_column = 'local_product_category_path', $cat_id_column = 'local_product_cat_id')
    {
        if (!empty($category_path)) {
            global $wpdb;

            $backslash = chr(92);
            $escaped_path = $wpdb->esc_like($category_path);

            $like_child = $escaped_path . $backslash . '%';
            $like_pipe_start = $escaped_path . '|%';
            $like_pipe_end = '%|' . $escaped_path;
            $like_pipe_middle = '%|' . $escaped_path . '|%';
            $like_child_in_multi = '%|' . $escaped_path . $backslash . '%';

            return [
                'sql' => "(
                    {$path_column} = %s
                    OR {$path_column} LIKE %s
                    OR {$path_column} LIKE %s
                    OR {$path_column} LIKE %s
                    OR {$path_column} LIKE %s
                    OR {$path_column} LIKE %s
                )",
                'params' => [
                    $category_path,
                    $like_child,
                    $like_pipe_start,
                    $like_pipe_end,
                    $like_pipe_middle,
                    $like_child_in_multi,
                ],
            ];
        }

        if ($cat_id > 0) {
            return [
                'sql' => "{$cat_id_column} = %d",
                'params' => [$cat_id],
            ];
        }

        return [
            'sql' => '1=1',
            'params' => [],
        ];
    }

    /**
     * Tính biểu thức số lượng item tương thích với nhiều schema.
     */
    private static function get_sales_item_qty_expression($item_table)
    {
        global $wpdb;

        $has_local_item_qty_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'local_ledger_item_qty'
        )) === 'local_ledger_item_qty';
        $has_quantity_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'quantity'
        )) === 'quantity';

        if ($has_local_item_qty_column && $has_quantity_column) {
            return 'COALESCE(li.local_ledger_item_qty, li.quantity)';
        }
        if ($has_local_item_qty_column) {
            return 'li.local_ledger_item_qty';
        }
        if ($has_quantity_column) {
            return 'li.quantity';
        }

        return '1';
    }

    /**
     * Lấy sản phẩm bán chạy trong 30 ngày gần nhất, có hỗ trợ lọc theo category.
     */
    private static function get_best_selling_products_by_category($category_path, $cat_id)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $product_table = $wpdb->prefix . 'local_product_name';

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            return [];
        }
        if ($wpdb->get_var("SHOW TABLES LIKE '$item_table'") !== $item_table) {
            return [];
        }
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            return [];
        }

        $item_qty_expression = self::get_sales_item_qty_expression($item_table);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $timezone = wp_timezone();
        $end_date = new DateTimeImmutable('now', $timezone);
        $start_date = $end_date->sub(new DateInterval('P30D'));

        $category_filter = self::build_category_filter_clause(
            $category_path,
            $cat_id,
            'pn.local_product_category_path',
            'pn.local_product_cat_id'
        );

        $sql = "SELECT
                    COALESCE(parent_p.local_product_name_id, pn.local_product_name_id) AS effective_id,
                    COALESCE(parent_p.local_product_name, pn.local_product_name) AS effective_name,
                    COALESCE(parent_p.local_product_barcode_main, pn.local_product_barcode_main) AS effective_barcode,
                    COALESCE(parent_p.local_product_sku, pn.local_product_sku) AS effective_sku,
                    COALESCE(parent_p.local_product_price, pn.local_product_price) AS effective_price,
                    COALESCE(parent_p.local_product_price_after_tax, pn.local_product_price_after_tax) AS effective_price_after_tax,
                    COALESCE(parent_p.local_product_is_tracking, pn.local_product_is_tracking) AS effective_is_tracking,
                    COALESCE(parent_p.local_product_thumbnail, pn.local_product_thumbnail) AS effective_thumbnail,
                    COALESCE(parent_p.local_product_tax, pn.local_product_tax) AS effective_tax,
                    COALESCE(parent_p.local_product_category_path, pn.local_product_category_path) AS effective_category_path,
                    COALESCE(parent_p.is_under_24m, pn.is_under_24m) AS effective_under_24m,
                    li.local_ledger_item_meta,
                    li.local_ledger_item_note,
                    {$item_qty_expression} AS item_qty,
                    pn.local_product_price_after_tax AS line_price_after_tax,
                    pn.local_product_price AS line_price_before_tax
                FROM $ledger_table parent_l
                LEFT JOIN $item_table li ON li.local_ledger_id = COALESCE(
                    (
                        SELECT child_l.local_ledger_id
                        FROM $ledger_table child_l
                        WHERE child_l.local_ledger_parent_id = parent_l.local_ledger_id
                          AND child_l.local_ledger_type = %d
                          AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                        ORDER BY child_l.local_ledger_id DESC
                        LIMIT 1
                    ),
                    parent_l.local_ledger_id
                )
                INNER JOIN $product_table pn ON li.local_product_name_id = pn.local_product_name_id
                LEFT JOIN $product_table parent_p
                    ON pn.local_product_parent_sku IS NOT NULL
                   AND pn.local_product_parent_sku != ''
                   AND parent_p.local_product_sku = pn.local_product_parent_sku
                   AND (parent_p.local_product_parent_sku IS NULL OR parent_p.local_product_parent_sku = '')
                   AND (parent_p.is_deleted = 0 OR parent_p.is_deleted IS NULL)
                WHERE parent_l.local_ledger_type = %d
                  AND parent_l.local_ledger_source = %d
                  AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
                  AND parent_l.created_at >= %s
                  AND parent_l.created_at < %s
                  AND li.local_ledger_id IS NOT NULL
                  AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                  AND (pn.is_deleted = 0 OR pn.is_deleted IS NULL)";

        $params = [
            $type_sale,
            $type_sale_order,
            $source_pos,
            $start_date->format('Y-m-d H:i:s'),
            $end_date->format('Y-m-d H:i:s'),
        ];

        if ($category_filter['sql'] !== '1=1') {
            $sql .= ' AND ' . $category_filter['sql'];
            $params = array_merge($params, $category_filter['params']);
        }

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
        $products = [];

        foreach ($rows as $row) {
            $item_meta = [];
            if (!empty($row['local_ledger_item_meta'])) {
                $item_meta = json_decode($row['local_ledger_item_meta'], true) ?: [];
            }

            $item_note = (string) ($row['local_ledger_item_note'] ?? '');
            $is_gift = !empty($item_meta['is_gift']) || stripos($item_note, 'Quà tặng KM') !== false;
            if ($is_gift) {
                continue;
            }

            $product_id = intval($row['effective_id'] ?? 0);
            $qty_sold = max(0, intval($row['item_qty'] ?? 0));
            if ($product_id <= 0 || $qty_sold <= 0) {
                continue;
            }

            if (!isset($products[$product_id])) {
                $products[$product_id] = [
                    'id' => $product_id,
                    'tgs_product_id' => $product_id,
                    'name' => $row['effective_name'] ?: ('Sản phẩm #' . $product_id),
                    'price' => floatval($row['effective_price_after_tax'] ?? $row['effective_price'] ?? 0),
                    'price_before_tax' => floatval($row['effective_price'] ?? 0),
                    'tax' => floatval($row['effective_tax'] ?? 0),
                    'barcode_main' => $row['effective_barcode'] ?? '',
                    'sku' => $row['effective_sku'] ?? '',
                    'is_tracking' => intval($row['effective_is_tracking'] ?? 0) === 1,
                    'image' => $row['effective_thumbnail'] ?: (TMDPOS_PLUGIN_URL . 'assets/images/default.png'),
                    'category_path' => $row['effective_category_path'] ?? '',
                    'is_under_24m' => intval($row['effective_under_24m'] ?? 0),
                    'qty_sold' => 0,
                    'revenue' => 0,
                ];
            }

            $unit_price = floatval($row['line_price_after_tax'] ?? 0);
            if ($unit_price <= 0) {
                $unit_price = floatval($row['line_price_before_tax'] ?? 0);
            }

            $products[$product_id]['qty_sold'] += $qty_sold;
            $products[$product_id]['revenue'] += ($unit_price * $qty_sold);
        }

        $products = array_values($products);
        usort($products, static function ($left, $right) {
            if (intval($left['qty_sold']) === intval($right['qty_sold'])) {
                if (floatval($left['revenue']) === floatval($right['revenue'])) {
                    return strcmp((string) $left['name'], (string) $right['name']);
                }

                return floatval($right['revenue']) <=> floatval($left['revenue']);
            }

            return intval($right['qty_sold']) <=> intval($left['qty_sold']);
        });

        foreach ($products as &$product) {
            $product['stock_qty'] = self::get_current_stock(intval($product['id']));
        }
        unset($product);

        return $products;
    }

    /**
     * Lấy sản phẩm theo danh mục (sử dụng category_path với LIKE)
     * 
     * Khi chọn một danh mục, sẽ lấy cả sản phẩm của danh mục đó
     * VÀ sản phẩm của tất cả danh mục con (dựa trên path LIKE)
     * 
     * Backslash (\) là separator trong path
     */
    public static function get_products_by_category()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }
        global $wpdb;

        // Nhận category_path thay vì cat_id
        $category_path = self::normalize_category_path(sanitize_text_field($_POST['category_path'] ?? ''));
        $cat_id = intval($_POST['cat_id'] ?? 0); // Fallback cho tương thích ngược
        $product_filter = sanitize_key($_POST['product_filter'] ?? 'strategic');

        if (!in_array($product_filter, ['strategic', 'under_24m', 'all', 'best_selling'], true)) {
            $product_filter = 'strategic';
        }

        $product_table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_success([]);
        }

        if ($product_filter === 'best_selling') {
            wp_send_json_success(self::get_best_selling_products_by_category($category_path, $cat_id));
        }

        $category_filter = self::build_category_filter_clause($category_path, $cat_id);
        $sql = "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_sku, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path, is_under_24m
                FROM $product_table
                WHERE (is_deleted = 0 OR is_deleted IS NULL)
                AND (local_product_parent_sku IS NULL OR local_product_parent_sku = '')";
        $params = [];

        if ($product_filter === 'strategic') {
            $sql .= ' AND local_product_is_tracking = 1';
        }

        if ($product_filter === 'under_24m') {
            $sql .= ' AND is_under_24m = 1';
        }

        if ($category_filter['sql'] !== '1=1') {
            $sql .= ' AND ' . $category_filter['sql'];
            $params = array_merge($params, $category_filter['params']);
        }

        $sql .= ' ORDER BY local_product_name ASC';

        if (!empty($params)) {
            $products = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
        } else {
            $products = $wpdb->get_results($sql, ARRAY_A);
        }

        $result = [];
        foreach ($products as $p) {
            $stock_qty = self::get_current_stock(intval($p['local_product_name_id']));
            $is_tracking = intval($p['local_product_is_tracking']) === 1;
            $has_children_hsd = false;
            if (!$is_tracking && !empty($p['local_product_sku'])) {
                $child_count = $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM $product_table
                     WHERE local_product_parent_sku = %s AND is_deleted = 0",
                    $p['local_product_sku']
                ));
                $has_children_hsd = intval($child_count) > 0;
                if ($has_children_hsd) {
                    $stock_qty = intval($wpdb->get_var($wpdb->prepare(
                        "SELECT COALESCE(SUM(local_product_quantity_no_tracking), 0)
                         FROM $product_table WHERE local_product_parent_sku = %s AND is_deleted = 0",
                        $p['local_product_sku']
                    )));
                }
            }

            $result[] = [
                'id' => intval($p['local_product_name_id']),
                'tgs_product_id' => intval($p['local_product_name_id']),
                'name' => $p['local_product_name'],
                'price' => floatval($p['local_product_price_after_tax'] ?? $p['local_product_price'] ?? 0),
                'price_before_tax' => floatval($p['local_product_price'] ?? 0),
                'tax' => floatval($p['local_product_tax'] ?? 0),
                'barcode_main' => $p['local_product_barcode_main'],
                'sku' => $p['local_product_sku'] ?? '',
                'is_tracking' => $is_tracking,
                'stock_qty' => $stock_qty,
                'image' => $p['local_product_thumbnail'] ?: (TMDPOS_PLUGIN_URL . 'assets/images/default.png'),
                'category_path' => $p['local_product_category_path'] ?? '',
                'has_children_hsd' => $has_children_hsd,
                'is_under_24m' => intval($p['is_under_24m'] ?? 0),
            ];
        }

        wp_send_json_success($result);
    }

    /**
     * Lấy danh sách sản phẩm con HSD của một sản phẩm cha
     * Dành cho sản phẩm không tracking có chia theo HSD
     */
    public static function get_hsd_children()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $parent_product_id = intval($_POST['product_id'] ?? 0);

        if (!$parent_product_id) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        global $wpdb;
        $product_table = $wpdb->prefix . 'local_product_name';

        // Lấy thông tin sản phẩm cha
        $parent = $wpdb->get_row($wpdb->prepare(
            "SELECT local_product_name_id, local_product_name, local_product_sku,
                    local_product_barcode_main, local_product_price,
                    local_product_price_after_tax, local_product_thumbnail,
                    local_product_tax, local_product_is_tracking, is_under_24m
             FROM $product_table
             WHERE local_product_name_id = %d AND is_deleted = 0",
            $parent_product_id
        ));

        if (!$parent) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm cha']);
        }

        if (empty($parent->local_product_sku)) {
            wp_send_json_error(['message' => 'Sản phẩm cha không có SKU']);
        }

        // Lấy danh sách con, sort theo HSD gần nhất (FIFO)
        $children = $wpdb->get_results($wpdb->prepare(
            "SELECT local_product_name_id, local_product_name, local_product_sku,
                    local_product_barcode_main, local_product_price,
                    local_product_price_after_tax, local_product_thumbnail,
                    local_product_tax, local_product_quantity_no_tracking,
                    local_product_hsd, local_product_special_barcode,
                    local_product_special_barcode_url, is_under_24m
             FROM $product_table
             WHERE local_product_parent_sku = %s
             AND is_deleted = 0
             AND local_product_status != 'inactive'
             ORDER BY local_product_hsd ASC",
            $parent->local_product_sku
        ));

        $child_list = [];
        $total_stock = 0;

        foreach ($children as $child) {
            $child_stock = intval($child->local_product_quantity_no_tracking ?? 0);
            $total_stock += $child_stock;

            $hsd_display = $child->local_product_hsd
                ? date('d/m/Y', strtotime($child->local_product_hsd))
                : '';
            $hsd_short = $child->local_product_hsd
                ? date('d/m/y', strtotime($child->local_product_hsd))
                : '';

            $days_remaining = null;
            if ($child->local_product_hsd) {
                $exp_timestamp = strtotime($child->local_product_hsd);
                $now_timestamp = current_time('timestamp');
                $days_remaining = floor(($exp_timestamp - $now_timestamp) / (60 * 60 * 24));
            }

            $image_url = !empty($child->local_product_thumbnail)
                ? $child->local_product_thumbnail
                : (!empty($parent->local_product_thumbnail)
                    ? $parent->local_product_thumbnail
                    : TMDPOS_PLUGIN_URL . 'assets/images/default.png');

            $display_name = $parent->local_product_name;
            if ($hsd_short) {
                $display_name .= ' (HSD: ' . $hsd_short . ')';
            }

            $child_list[] = [
                'id' => intval($child->local_product_name_id),
                'tgs_product_id' => intval($child->local_product_name_id),
                'name' => $child->local_product_name,
                'display_name' => $display_name,
                'sku' => $child->local_product_sku ?? '',
                'barcode_main' => $child->local_product_barcode_main ?? '',
                'special_barcode' => $child->local_product_special_barcode ?? '',
                'price' => floatval($child->local_product_price_after_tax ?? $child->local_product_price ?? 0),
                'price_before_tax' => floatval($child->local_product_price ?? 0),
                'tax' => floatval($child->local_product_tax ?? 0),
                'image' => $image_url,
                'stock_qty' => $child_stock,
                'hsd' => $child->local_product_hsd,
                'hsd_display' => $hsd_display,
                'hsd_short' => $hsd_short,
                'days_remaining' => $days_remaining,
                'is_tracking' => false,
                'is_hsd_child' => true,
                'parent_product_id' => intval($parent->local_product_name_id),
                'parent_sku' => $parent->local_product_sku,
                'is_under_24m' => intval($child->is_under_24m ?? $parent->is_under_24m ?? 0),
            ];
        }

        $parent_image = !empty($parent->local_product_thumbnail)
            ? $parent->local_product_thumbnail
            : TMDPOS_PLUGIN_URL . 'assets/images/default.png';

        wp_send_json_success([
            'parent' => [
                'id' => intval($parent->local_product_name_id),
                'name' => $parent->local_product_name,
                'sku' => $parent->local_product_sku,
                'image' => $parent_image,
            ],
            'children' => $child_list,
            'total_stock' => $total_stock,
            'total_children' => count($child_list),
        ]);
    }

    /**
     * Lấy danh sách lô sắp hết hạn / đã hết hạn
     * Filter: days_threshold (mặc định 30), bucket: all|expired|critical|warning|safe, search
     */
    public static function get_expiring_lots()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        global $wpdb;

        $days = max(1, intval($_REQUEST['days'] ?? 30));
        $bucket = sanitize_text_field($_REQUEST['bucket'] ?? 'all');
        $search = sanitize_text_field($_REQUEST['search'] ?? '');
        $limit = min(500, max(20, intval($_REQUEST['limit'] ?? 200)));

        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id = get_current_blog_id();
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        $where = [
            'l.to_blog_id = %d',
            'l.is_deleted = 0',
            'l.local_product_lot_is_active = %d',
            'l.exp_date IS NOT NULL',
            "l.exp_date != '0000-00-00'",
        ];
        $params = [$blog_id, $active_status];

        // Bucket vs days threshold
        $today = date('Y-m-d');
        $cutoff = date('Y-m-d', strtotime("+{$days} days"));

        if ($bucket === 'expired') {
            $where[] = 'l.exp_date < %s';
            $params[] = $today;
        } elseif ($bucket === 'critical') {
            // 0–7 ngày
            $cutoff7 = date('Y-m-d', strtotime('+7 days'));
            $where[] = 'l.exp_date >= %s AND l.exp_date <= %s';
            $params[] = $today;
            $params[] = $cutoff7;
        } elseif ($bucket === 'warning') {
            // 8–30 ngày
            $start = date('Y-m-d', strtotime('+8 days'));
            $cutoff30 = date('Y-m-d', strtotime('+30 days'));
            $where[] = 'l.exp_date >= %s AND l.exp_date <= %s';
            $params[] = $start;
            $params[] = $cutoff30;
        } elseif ($bucket === 'safe') {
            $start = date('Y-m-d', strtotime('+31 days'));
            $where[] = 'l.exp_date >= %s';
            $params[] = $start;
        } else {
            // all: <= cutoff (bao gồm cả đã hết hạn)
            $where[] = 'l.exp_date <= %s';
            $params[] = $cutoff;
        }

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(l.global_product_lot_barcode LIKE %s OR l.lot_code LIKE %s OR p.local_product_name LIKE %s OR p.local_product_sku LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT
                    l.global_product_lot_id AS lot_id,
                    l.global_product_lot_barcode AS lot_barcode,
                    l.lot_code,
                    l.mfg_date,
                    l.exp_date,
                    l.local_product_sku AS lot_sku,
                    l.local_product_name_id,
                    p.local_product_name AS product_name,
                    p.local_product_sku AS product_sku,
                    p.local_product_barcode_main AS barcode_main,
                    p.local_product_thumbnail AS thumbnail
                FROM $lot_table l
                LEFT JOIN $product_table p
                    ON (l.local_product_name_id = p.local_product_name_id
                        OR (l.local_product_sku IS NOT NULL AND l.local_product_sku != '' AND l.local_product_sku = p.local_product_sku))
                WHERE " . implode(' AND ', $where) . "
                ORDER BY l.exp_date ASC
                LIMIT %d";

        $params[] = $limit;
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params));

        $items = [];
        $now_ts = current_time('timestamp');
        $stats = ['expired' => 0, 'critical' => 0, 'warning' => 0, 'safe' => 0];

        foreach ($rows as $row) {
            $exp_ts = strtotime($row->exp_date);
            $days_remaining = $exp_ts ? floor(($exp_ts - $now_ts) / 86400) : null;

            $level = 'safe';
            if ($days_remaining !== null) {
                if ($days_remaining < 0) {
                    $level = 'expired';
                } elseif ($days_remaining <= 7) {
                    $level = 'critical';
                } elseif ($days_remaining <= 30) {
                    $level = 'warning';
                }
            }
            $stats[$level]++;

            $items[] = [
                'lot_id' => intval($row->lot_id),
                'barcode' => (string) ($row->lot_barcode ?? ''),
                'lot_code' => (string) ($row->lot_code ?? ''),
                'mfg_date' => $row->mfg_date && $row->mfg_date !== '0000-00-00' ? date('d/m/Y', strtotime($row->mfg_date)) : '',
                'exp_date' => $row->exp_date && $row->exp_date !== '0000-00-00' ? date('d/m/Y', strtotime($row->exp_date)) : '',
                'exp_date_iso' => $row->exp_date,
                'days_remaining' => $days_remaining,
                'level' => $level,
                'product_id' => intval($row->local_product_name_id ?? 0),
                'product_name' => (string) ($row->product_name ?? 'Sản phẩm #' . intval($row->local_product_name_id ?? 0)),
                'product_sku' => (string) ($row->product_sku ?? $row->lot_sku ?? ''),
                'barcode_main' => (string) ($row->barcode_main ?? ''),
                'thumbnail' => (string) ($row->thumbnail ?? ''),
            ];
        }

        wp_send_json_success([
            'items' => $items,
            'total' => count($items),
            'stats' => $stats,
            'days_threshold' => $days,
            'bucket' => $bucket,
        ]);
    }
}

// Initialize
TGS_POS_Ajax_Product::init();
