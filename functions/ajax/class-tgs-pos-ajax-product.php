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

        // Danh mục & sản phẩm theo danh mục
        add_action('wp_ajax_tgs_pos_get_categories', [__CLASS__, 'get_categories']);
        add_action('wp_ajax_nopriv_tgs_pos_get_categories', [__CLASS__, 'get_categories']);
        add_action('wp_ajax_tgs_pos_get_products_by_category', [__CLASS__, 'get_products_by_category']);
        add_action('wp_ajax_nopriv_tgs_pos_get_products_by_category', [__CLASS__, 'get_products_by_category']);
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

        // Tìm lot theo barcode trong bảng global, filter theo to_blog_id
        // CHỈ tìm sản phẩm CÓ tracking (local_product_is_tracking = 1)
        // Hỗ trợ tìm theo suffix (nếu barcode là số, thử thêm prefix 'tgs_')
        $barcode_with_prefix = 'tgs_' . $barcode;

        $lot = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                l.global_product_lot_id AS lot_id,
                l.global_product_lot_barcode AS lot_barcode,
                l.local_product_name_id,
                l.local_product_lot_is_active,
                l.exp_date,
                l.lot_code,
                p.local_product_name,
                p.local_product_barcode_main,
                p.local_product_is_tracking,
                p.local_product_price,
                p.local_product_price_after_tax,
                p.local_product_thumbnail,
                p.local_product_tax
             FROM $lot_table l
             INNER JOIN $product_table p ON l.local_product_name_id = p.local_product_name_id
             WHERE (l.global_product_lot_barcode = %s OR l.global_product_lot_barcode = %s)
             AND l.to_blog_id = %d
             AND l.is_deleted = 0
             AND p.is_deleted = 0
             AND p.local_product_is_tracking = 1
             LIMIT 1",
            $barcode,
            $barcode_with_prefix,
            $blog_id
        ));

        if (!$lot) {
            wp_send_json_error(['message' => 'Không tìm thấy lot với barcode: ' . $barcode]);
        }

        // Kiểm tra lot có active không (sử dụng constant từ TGS_Shop_Constants)
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;
        if (intval($lot->local_product_lot_is_active) !== $active_status) {
            wp_send_json_error(['message' => 'Lot này đã được bán hoặc không còn hoạt động']);
        }

        // Lấy tồn kho thực tế (số lot active trong shop này)
        $stock_qty = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) 
             FROM $lot_table
             WHERE local_product_name_id = %d
             AND to_blog_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = %d",
            $lot->local_product_name_id,
            $blog_id,
            $active_status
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
            $image_url = TMDPOS_PLUGIN_URL . 'assets/images/default.png';
        }

        wp_send_json_success([
            'tgs_product_id' => intval($lot->local_product_name_id),
            'lot_id' => intval($lot->lot_id),
            'product_name' => $lot->local_product_name,
            'barcode_main' => $lot->local_product_barcode_main ?? '',
            'lot_barcode' => $lot->lot_barcode,
            'is_tracking' => intval($lot->local_product_is_tracking) === 1,
            'price' => floatval($lot->local_product_price_after_tax ?? $lot->local_product_price ?? 0),
            'price_before_tax' => floatval($lot->local_product_price ?? 0),
            'tax' => floatval($lot->local_product_tax ?? 0),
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
            "SELECT local_product_is_tracking, local_product_quantity_no_tracking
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

        // Sản phẩm CÓ tracking: lấy danh sách lot ACTIVE trong shop này
        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                global_product_lot_id AS lot_id,
                global_product_lot_barcode AS lot_barcode,
                lot_code,
                mfg_date,
                exp_date,
                local_product_lot_is_active
             FROM $lot_table
             WHERE local_product_name_id = %d
             AND to_blog_id = %d
             AND is_deleted = 0
             AND local_product_lot_is_active = %d
             ORDER BY exp_date ASC, mfg_date DESC",
            $tgs_product_id,
            $blog_id,
            $active_status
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
                "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path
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
                "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path
                 FROM $product_table
                 WHERE (is_deleted = 0 OR is_deleted IS NULL) AND local_product_cat_id = %d
                 ORDER BY local_product_name ASC",
                $cat_id
            );
        } else {
            // Không filter danh mục - lấy tất cả
            $sql = "SELECT local_product_name_id, local_product_name, local_product_price, local_product_price_after_tax, local_product_barcode_main, local_product_is_tracking, local_product_thumbnail, local_product_tax, local_product_category_path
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

