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

        // Lấy danh sách combo biến thể còn hàng của sản phẩm tracking
        add_action('wp_ajax_tgs_pos_get_product_variant_combos', [__CLASS__, 'get_product_variant_combos']);

        // Danh mục & sản phẩm theo danh mục
        add_action('wp_ajax_tgs_pos_get_categories', [__CLASS__, 'get_categories']);
        add_action('wp_ajax_tgs_pos_get_products_by_category', [__CLASS__, 'get_products_by_category']);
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
                l.variant_combo_hash,
                COALESCE(psku.local_product_name_id, pid.local_product_name_id, l.local_product_name_id) AS product_id,
                COALESCE(psku.local_product_name, pid.local_product_name) AS local_product_name,
                COALESCE(psku.local_product_sku, pid.local_product_sku, l.local_product_sku) AS product_sku,
                COALESCE(psku.local_product_barcode_main, pid.local_product_barcode_main, l.local_product_barcode_main) AS local_product_barcode_main,
                COALESCE(psku.local_product_is_tracking, pid.local_product_is_tracking, 0) AS local_product_is_tracking,
                COALESCE(psku.local_product_price, pid.local_product_price, 0) AS local_product_price,
                COALESCE(psku.local_product_price_after_tax, pid.local_product_price_after_tax, COALESCE(psku.local_product_price, pid.local_product_price, 0)) AS local_product_price_after_tax,
                COALESCE(psku.local_product_thumbnail, pid.local_product_thumbnail, '') AS local_product_thumbnail,
                COALESCE(psku.local_product_tax, pid.local_product_tax, 0) AS local_product_tax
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

        $variant_map = self::get_variant_map_for_lot_ids([intval($lot->lot_id)]);
        $variant_info = $variant_map[intval($lot->lot_id)] ?? [];
        $variant_summary = self::build_variant_summary($variant_info);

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
            'variant_combo_hash' => $lot->variant_combo_hash,
            'variant_info' => $variant_info,
            'variant_summary' => $variant_summary,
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

        // Tìm trong bảng local_product_name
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
                local_product_tax
             FROM $product_table
             WHERE (local_product_barcode_main LIKE %s 
                    OR local_product_name LIKE %s
                    OR local_product_sku LIKE %s)
             AND is_deleted = 0
             AND local_product_status != 'inactive'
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
                local_product_thumbnail,
                local_product_tax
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
        $variant_combo_hash = sanitize_text_field($_POST['variant_combo_hash'] ?? '');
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

        if ($variant_combo_hash !== '') {
            if ($variant_combo_hash === '__NONE__') {
                $where[] = '(l.variant_combo_hash IS NULL OR l.variant_combo_hash = "")';
            } else {
                $where[] = 'l.variant_combo_hash = %s';
                $params[] = $variant_combo_hash;
            }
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
                l.variant_combo_hash,
                l.lot_code,
                l.mfg_date,
                l.exp_date,
                l.local_product_lot_is_active
             FROM $lot_table l
             WHERE " . implode(' AND ', $where) . "
             ORDER BY l.exp_date ASC, l.mfg_date DESC, l.updated_at DESC";

        $lots = $wpdb->get_results($wpdb->prepare($sql, ...$params));

        $variant_map = self::get_variant_map_for_lot_ids(wp_list_pluck($lots, 'lot_id'));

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

            $lot_variant_info = $variant_map[intval($lot->lot_id)] ?? [];

            $lot_list[] = [
                'lot_id' => intval($lot->lot_id),
                'barcode' => $lot->lot_barcode ?? '',
                'lot_code' => $lot->lot_code ?? '',
                'mfg_date' => $mfg_date,
                'exp_date' => $exp_date,
                'days_remaining' => $days_remaining,
                'is_active' => intval($lot->local_product_lot_is_active) === $active_status,
                'variant_combo_hash' => $lot->variant_combo_hash,
                'variant_info' => $lot_variant_info,
                'variant_summary' => self::build_variant_summary($lot_variant_info),
            ];
        }

        wp_send_json_success([
            'is_tracking' => true,
            'lots' => $lot_list,
            'total' => count($lot_list),
            'variant_combo_hash' => $variant_combo_hash,
            'requested_quantity' => $quantity,
        ]);
    }

    /**
     * Lấy danh sách combo biến thể theo sản phẩm/SKU cho POS.
     */
    public static function get_product_variant_combos()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $tgs_product_id = intval($_POST['product_id'] ?? 0);
        $product_sku = sanitize_text_field($_POST['product_sku'] ?? '');

        if ($tgs_product_id <= 0 && $product_sku === '') {
            wp_send_json_error(['message' => 'Thiếu product_id hoặc product_sku']);
        }

        global $wpdb;

        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id = get_current_blog_id();

        if ($product_sku === '' && $tgs_product_id > 0) {
            $product_sku = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT local_product_sku
                 FROM $product_table
                 WHERE local_product_name_id = %d
                   AND is_deleted = 0
                 LIMIT 1",
                $tgs_product_id
            ));
        }

        $where = [
            'to_blog_id = %d',
            'is_deleted = 0',
            'local_product_lot_is_active IN (0, 1)',
        ];
        $params = [$blog_id];

        if ($product_sku !== '') {
            $where[] = 'local_product_sku = %s';
            $params[] = $product_sku;
        } else {
            $where[] = 'local_product_name_id = %d';
            $params[] = $tgs_product_id;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                MIN(global_product_lot_id) AS sample_lot_id,
                variant_combo_hash,
                SUM(CASE WHEN local_product_lot_is_active = 1 THEN 1 ELSE 0 END) AS available_count,
                SUM(CASE WHEN local_product_lot_is_active = 0 THEN 1 ELSE 0 END) AS sold_count,
                MIN(exp_date) AS sample_exp_date,
                MIN(lot_code) AS sample_lot_code
             FROM {$lot_table}
             WHERE " . implode(' AND ', $where) . "
             GROUP BY variant_combo_hash
             ORDER BY available_count DESC, sample_exp_date ASC, sample_lot_code ASC",
            ...$params
        ), ARRAY_A);

        $sample_lot_ids = array_values(array_filter(array_map('intval', wp_list_pluck($rows, 'sample_lot_id'))));
        $variant_map = self::get_variant_map_for_lot_ids($sample_lot_ids);

        $combos = [];
        foreach ($rows as $row) {
            $sample_lot_id = intval($row['sample_lot_id'] ?? 0);
            $variant_info = $variant_map[$sample_lot_id] ?? [];
            $combos[] = [
                'variant_combo_hash' => $row['variant_combo_hash'],
                'variant_key' => self::normalize_variant_combo_key($row['variant_combo_hash']),
                'variant_info' => $variant_info,
                'variant_summary' => self::build_variant_summary($variant_info),
                'available_count' => intval($row['available_count'] ?? 0),
                'sold_count' => intval($row['sold_count'] ?? 0),
                'sample_exp_date' => !empty($row['sample_exp_date']) ? date('d/m/Y', strtotime($row['sample_exp_date'])) : null,
                'sample_lot_code' => $row['sample_lot_code'] ?: '',
                'sample_lot_id' => $sample_lot_id,
            ];
        }

        wp_send_json_success([
            'product_id' => $tgs_product_id,
            'product_sku' => $product_sku,
            'combos' => $combos,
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
     * Lấy variant info cho danh sách lot IDs.
     */
    private static function get_variant_map_for_lot_ids($lot_ids)
    {
        $lot_ids = array_values(array_filter(array_map('intval', (array) $lot_ids)));
        if (empty($lot_ids)) {
            return [];
        }

        global $wpdb;

        $map_table = defined('TGS_TABLE_GLOBAL_LOT_VARIANT_MAP') ? TGS_TABLE_GLOBAL_LOT_VARIANT_MAP : 'wp_global_lot_variant_map';
        $variants_table = defined('TGS_TABLE_GLOBAL_PRODUCT_VARIANTS') ? TGS_TABLE_GLOBAL_PRODUCT_VARIANTS : 'wp_global_product_variants';
        $placeholders = implode(',', array_fill(0, count($lot_ids), '%d'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.global_product_lot_id, v.variant_id, v.variant_type, v.variant_label, v.variant_value
             FROM {$map_table} m
             INNER JOIN {$variants_table} v ON m.variant_id = v.variant_id
             WHERE m.global_product_lot_id IN ({$placeholders})
               AND (v.is_deleted = 0 OR v.is_deleted IS NULL)
               AND (v.is_active = 1 OR v.is_active IS NULL)
             ORDER BY v.variant_sort_order ASC, v.variant_type ASC, v.variant_id ASC",
            ...$lot_ids
        ), ARRAY_A);

        $variant_map = [];
        foreach ($rows as $row) {
            $lot_id = intval($row['global_product_lot_id'] ?? 0);
            if ($lot_id <= 0) {
                continue;
            }

            $variant_map[$lot_id][] = [
                'variant_id' => intval($row['variant_id'] ?? 0),
                'variant_type' => $row['variant_type'] ?? '',
                'variant_label' => $row['variant_label'] ?? '',
                'variant_value' => $row['variant_value'] ?? '',
            ];
        }

        return $variant_map;
    }

    /**
     * Tạo chuỗi hiển thị gọn cho danh sách biến thể.
     */
    private static function build_variant_summary($variant_info)
    {
        if (empty($variant_info) || !is_array($variant_info)) {
            return 'Khong co bien the';
        }

        $parts = [];
        foreach ($variant_info as $variant) {
            $label = trim((string) ($variant['variant_label'] ?? ''));
            $value = trim((string) ($variant['variant_value'] ?? ''));

            if ($label !== '' && $value !== '') {
                $parts[] = $label . ': ' . $value;
            } elseif ($value !== '') {
                $parts[] = $value;
            }
        }

        return !empty($parts) ? implode(' | ', $parts) : 'Khong co bien the';
    }

    /**
     * Chuẩn hóa key cho combo không có biến thể.
     */
    private static function normalize_variant_combo_key($variant_combo_hash)
    {
        return ($variant_combo_hash === null || $variant_combo_hash === '') ? '__NONE__' : $variant_combo_hash;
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
        $category_path = sanitize_text_field($_POST['category_path'] ?? '');
        $cat_id = intval($_POST['cat_id'] ?? 0); // Fallback cho tương thích ngược

        $product_table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            wp_send_json_success([]);
        }

        // FIX: Normalize backslash - chuyển double backslash (\\) thành single backslash (\)
        // Frontend JavaScript gửi path qua JSON tự động escape: "Nhóm hàng\\BỈM" (2 backslashes)
        // Database lưu path với single backslash: "Nhóm hàng\BỈM" (1 backslash)
        if (!empty($category_path)) {
            $category_path = str_replace('\\\\', chr(92), $category_path);
        }

        // Sử dụng category_path để lọc (ưu tiên)
        if (!empty($category_path)) {
            // Sản phẩm có thể thuộc NHIỀU danh mục, path phân cách bởi dấu |
            // VD: "Nhóm hàng\BỈM\Pampers|Nhóm hàng\SỮA\Vinamilk"
            // 
            // Khi chọn danh mục "Nhóm hàng\BỈM", cần match:
            // 1. Exact match: path = 'X'
            // 2. Path ở đầu chuỗi multi-path: path LIKE 'X|%'
            // 3. Path ở cuối chuỗi multi-path: path LIKE '%|X'
            // 4. Path ở giữa chuỗi multi-path: path LIKE '%|X|%'
            // 5. Danh mục con (với backslash): path LIKE 'X\%'
            // 6. Danh mục con ở đầu multi-path: path LIKE 'X\%' (đã cover bởi case 5)
            // 7. Danh mục con ở giữa/cuối multi-path: path LIKE '%|X\%'

            $backslash = chr(92); // Backslash character
            $escaped_path = $wpdb->esc_like($category_path);

            // Pattern cho danh mục con: path\ + wildcard
            $like_child = $escaped_path . $wpdb->esc_like($backslash) . '%';

            // Pattern cho multi-path (sản phẩm thuộc nhiều danh mục)
            $like_pipe_start = $escaped_path . '|%';           // X|...
            $like_pipe_end = '%|' . $escaped_path;             // ...|X
            $like_pipe_middle = '%|' . $escaped_path . '|%';   // ...|X|...
            $like_child_in_multi = '%|' . $escaped_path . $wpdb->esc_like($backslash) . '%'; // ...|X\...

            $sql = $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_sku, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path
                 FROM $product_table
                 WHERE (is_deleted = 0 OR is_deleted IS NULL) 
                 AND (
                     local_product_category_path = %s 
                     OR local_product_category_path LIKE %s
                     OR local_product_category_path LIKE %s
                     OR local_product_category_path LIKE %s
                     OR local_product_category_path LIKE %s
                     OR local_product_category_path LIKE %s
                 )
                 ORDER BY local_product_name ASC",
                $category_path,       // Exact match
                $like_child,          // Danh mục con: X\...
                $like_pipe_start,     // Đầu multi-path: X|...
                $like_pipe_end,       // Cuối multi-path: ...|X
                $like_pipe_middle,    // Giữa multi-path: ...|X|...
                $like_child_in_multi  // Danh mục con trong multi-path: ...|X\...
            );
        } elseif ($cat_id > 0) {
            // Fallback: sử dụng cat_id như cũ (tương thích ngược)
            $sql = $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_sku, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path
                 FROM $product_table
                 WHERE (is_deleted = 0 OR is_deleted IS NULL) AND local_product_cat_id = %d
                 ORDER BY local_product_name ASC",
                $cat_id
            );
        } else {
            // Không filter danh mục - lấy tất cả
            $sql = "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_sku, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path
                    FROM $product_table
                    WHERE (is_deleted = 0 OR is_deleted IS NULL)
                    ORDER BY local_product_name ASC";
        }

        $products = $wpdb->get_results($sql, ARRAY_A);

        $result = [];
        foreach ($products as $p) {
            $stock_qty = self::get_current_stock(intval($p['local_product_name_id']));
            $result[] = [
                'id' => intval($p['local_product_name_id']),
                'tgs_product_id' => intval($p['local_product_name_id']),
                'name' => $p['local_product_name'],
                'price' => floatval($p['local_product_price_after_tax'] ?? $p['local_product_price'] ?? 0),
                'price_before_tax' => floatval($p['local_product_price'] ?? 0),
                'tax' => floatval($p['local_product_tax'] ?? 0),
                'barcode_main' => $p['local_product_barcode_main'],
                'sku' => $p['local_product_sku'] ?? '',
                'is_tracking' => intval($p['local_product_is_tracking']) === 1,
                'stock_qty' => $stock_qty,
                'image' => $p['local_product_thumbnail'] ?: (TMDPOS_PLUGIN_URL . 'assets/images/default.png'),
                'category_path' => $p['local_product_category_path'] ?? '',
            ];
        }

        wp_send_json_success($result);
    }
}

// Initialize
TGS_POS_Ajax_Product::init();
