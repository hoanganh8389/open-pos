<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($pos_global_products_file)) {
        require_once $pos_global_products_file;
    }
}

class TGS_POS_Ajax_Product
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_search_by_lot_barcode', [__CLASS__, 'search_by_lot_barcode']);
        add_action('wp_ajax_tgs_pos_search_products', [__CLASS__, 'search_products']);
        add_action('wp_ajax_tgs_pos_get_product_info', [__CLASS__, 'get_product_info']);
        add_action('wp_ajax_tgs_pos_get_product_lots', [__CLASS__, 'get_product_lots']);
        add_action('wp_ajax_tgs_pos_get_hsd_children', [__CLASS__, 'get_hsd_children']);
        add_action('wp_ajax_tgs_pos_get_categories', [__CLASS__, 'get_categories']);
        add_action('wp_ajax_tgs_pos_get_products_by_category', [__CLASS__, 'get_products_by_category']);
    }

    public static function search_by_lot_barcode()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $barcode = sanitize_text_field(wp_unslash($_POST['barcode'] ?? ''));
        if ($barcode === '') {
            wp_send_json_error(['message' => 'Barcode không được để trống']);
        }

        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            wp_send_json_error(['message' => 'Nguồn sản phẩm global chưa sẵn sàng']);
        }

        $blog_id = get_current_blog_id();
        $lot = TGS_POS_Global_Products::find_lot_by_barcode($barcode, $blog_id);

        if (!$lot) {
            $child_product = TGS_POS_Global_Products::find_by_special_barcode($barcode, true, $blog_id);
            if ($child_product) {
                $parent_product_id = 0;
                $parent_is_under24 = (int) ($child_product['is_under_24m'] ?? 0);
                $parent_sku = (string) ($child_product['global_product_parent_sku'] ?? '');

                if ($parent_sku !== '') {
                    $parent = TGS_POS_Global_Products::get_product($parent_sku, 'sku', $blog_id);
                    if ($parent) {
                        $parent_product_id = (int) ($parent['global_product_name_id'] ?? 0);
                        $parent_is_under24 = (int) ($parent['is_under_24m'] ?? $parent_is_under24);
                    }
                }

                $payload = TGS_POS_Global_Products::product_to_pos($child_product, [
                    'append_hsd' => true,
                    'parent_product_id' => $parent_product_id,
                    'is_under_24m' => (int) ($child_product['is_under_24m'] ?? $parent_is_under24),
                ]);
                $payload['lot_barcode'] = null;
                $payload['is_tracking'] = false;
                $payload['is_hsd_child'] = true;

                wp_send_json_success($payload);
            }

            wp_send_json_error([
                'message' => 'Không tìm thấy lot với barcode: ' . $barcode,
                'error_code' => 'lot_not_found',
            ]);
        }

        $product = TGS_POS_Global_Products::product_from_lot($lot, $blog_id);
        if (!$product) {
            wp_send_json_error([
                'message' => 'Không tìm thấy sản phẩm global của lot này.',
                'error_code' => 'product_not_found',
            ]);
        }

        if ((int) ($product['global_product_is_tracking'] ?? 0) !== 1) {
            wp_send_json_error([
                'message' => 'Mã này không thuộc sản phẩm theo dõi lot.',
                'error_code' => 'lot_invalid_product',
            ]);
        }

        $active_status = TGS_POS_Global_Products::active_lot_status();
        $lot_status = (int) ($lot['local_product_lot_is_active'] ?? 0);
        if ($lot_status !== (int) $active_status) {
            $message = 'Lot này không còn hoạt động';
            $error_code = 'lot_inactive';
            if ($lot_status === 0) {
                $message = 'Mã này đã được bán, không thể bán lại';
                $error_code = 'lot_sold';
            } elseif ($lot_status === 100) {
                $message = 'Mã này đang ở trạng thái trống, chưa định danh';
                $error_code = 'lot_blank';
            }

            wp_send_json_error([
                'message' => $message,
                'error_code' => $error_code,
                'lot_status' => $lot_status,
            ]);
        }

        $exp_date_raw = TGS_POS_Global_Products::normalize_empty_date($lot['exp_date'] ?? null);
        $mfg_date_raw = TGS_POS_Global_Products::normalize_empty_date($lot['mfg_date'] ?? null);
        $payload = TGS_POS_Global_Products::product_to_pos($product);
        $payload['lot_id'] = (int) ($lot['global_product_lot_id'] ?? 0);
        $payload['lot_barcode'] = (string) ($lot['global_product_lot_barcode'] ?? '');
        $payload['lot_code'] = (string) ($lot['lot_code'] ?? '');
        $payload['mfg_date'] = $mfg_date_raw ? date('d/m/Y', strtotime($mfg_date_raw)) : null;
        $payload['exp_date'] = $exp_date_raw ? date('d/m/Y', strtotime($exp_date_raw)) : null;
        $payload['days_remaining'] = $exp_date_raw ? TGS_POS_Global_Products::days_remaining($exp_date_raw) : null;

        wp_send_json_success($payload);
    }

    public static function search_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $query = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));
        if ($query === '') {
            wp_send_json_success(['products' => []]);
        }

        $products = TGS_POS_Global_Products::search_products($query, 20, [
            'parent_only' => true,
            'blog_id' => get_current_blog_id(),
        ]);

        wp_send_json_success([
            'products' => TGS_POS_Global_Products::pos_rows_from_products($products, get_current_blog_id()),
        ]);
    }

    public static function get_product_info()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $product_id = (int) ($_POST['product_id'] ?? 0);
        if ($product_id <= 0) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        $product = TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id());
        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm']);
        }

        wp_send_json_success(TGS_POS_Global_Products::product_to_pos($product));
    }

    public static function get_product_lots()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $product_id = (int) ($_POST['product_id'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 1);
        $lot_code_filter = sanitize_text_field(wp_unslash($_POST['lot_code'] ?? ''));
        $exp_date_filter = sanitize_text_field(wp_unslash($_POST['exp_date'] ?? ''));
        $search_filter = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));

        if ($product_id <= 0) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        $product = TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id());
        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm']);
        }

        $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
        if (!$is_tracking) {
            wp_send_json_success([
                'is_tracking' => false,
                'max_quantity' => self::get_current_stock($product_id),
                'lots' => [],
                'total' => 0,
            ]);
            return;
        }

        $lots = TGS_POS_Global_Products::get_lots_for_product($product, [
            'lot_code' => $lot_code_filter,
            'exp_date' => self::normalize_date_string($exp_date_filter),
            'search' => $search_filter,
        ], get_current_blog_id());

        $active_status = TGS_POS_Global_Products::active_lot_status();
        $lot_list = [];
        foreach ($lots as $lot) {
            $exp_date = TGS_POS_Global_Products::normalize_empty_date($lot['exp_date'] ?? null);
            $mfg_date = TGS_POS_Global_Products::normalize_empty_date($lot['mfg_date'] ?? null);
            $lot_list[] = [
                'lot_id' => (int) ($lot['global_product_lot_id'] ?? 0),
                'barcode' => (string) ($lot['global_product_lot_barcode'] ?? ''),
                'lot_code' => (string) ($lot['lot_code'] ?? ''),
                'mfg_date' => $mfg_date ? date('d/m/Y', strtotime($mfg_date)) : '—',
                'exp_date' => $exp_date ? date('d/m/Y', strtotime($exp_date)) : '—',
                'days_remaining' => $exp_date ? TGS_POS_Global_Products::days_remaining($exp_date) : null,
                'is_active' => (int) ($lot['local_product_lot_is_active'] ?? 0) === (int) $active_status,
            ];
        }

        wp_send_json_success([
            'is_tracking' => true,
            'lots' => $lot_list,
            'total' => count($lot_list),
            'requested_quantity' => $quantity,
        ]);
    }

    public static function get_current_stock($tgs_product_id)
    {
        return TGS_POS_Global_Products::get_current_stock((int) $tgs_product_id, 'id', get_current_blog_id());
    }

    private static function normalize_date_string($value)
    {
        return TGS_POS_Global_Products::normalize_date_for_sql($value);
    }

    public static function get_categories()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }

        $maps = TGS_POS_Global_Products::category_product_maps();
        if (TGS_POS_Global_Products::ensure_category_helper()) {
            try {
                $tree = TGS_Global_Category_Helper::build_category_tree(false);
                wp_send_json_success(self::format_category_tree_for_pos(
                    $tree,
                    $maps['categories_with_products'],
                    $maps['category_product_counts'],
                    $maps['category_total_counts']
                ));
                return;
            } catch (Exception $e) {
                error_log('[TGS POS] global category helper failed: ' . $e->getMessage());
            }
        }

        wp_send_json_success(self::build_category_tree_from_paths($maps['category_product_counts']));
    }

    private static function build_category_tree_from_paths(array $category_product_counts)
    {
        $root = [];
        foreach ($category_product_counts as $path => $count) {
            $parts = array_values(array_filter(explode('\\', (string) $path), static function ($part) {
                return trim((string) $part) !== '';
            }));
            $current_path = '';
            $ref =& $root;
            foreach ($parts as $part) {
                $current_path = $current_path === '' ? $part : $current_path . '\\' . $part;
                if (!isset($ref[$part])) {
                    $ref[$part] = [
                        'id' => crc32($current_path),
                        'code' => $part,
                        'name' => $part,
                        'path' => $current_path,
                        'is_virtual' => false,
                        'has_children' => false,
                        'children' => [],
                        'has_products_in_subtree' => true,
                        'product_count' => 0,
                        'total_product_count' => 0,
                    ];
                }
                $ref[$part]['total_product_count'] += (int) $count;
                $ref =& $ref[$part]['children'];
            }
            if (!empty($parts)) {
                $leaf =& $root;
                foreach ($parts as $part) {
                    $leaf =& $leaf[$part];
                }
                $leaf['product_count'] += (int) $count;
            }
            unset($ref, $leaf);
        }

        $normalize = static function ($nodes) use (&$normalize) {
            $out = [];
            foreach ($nodes as $node) {
                $node['children'] = $normalize($node['children']);
                $node['has_children'] = !empty($node['children']);
                $out[] = $node;
            }
            usort($out, static function ($a, $b) {
                return strcasecmp((string) $a['name'], (string) $b['name']);
            });
            return $out;
        };

        return $normalize($root);
    }

    private static function format_category_tree_for_pos($tree, $categories_with_products = [], $category_product_counts = [], $category_total_counts = [])
    {
        $result = [];
        foreach ($tree as $node) {
            $cat_path = (string) ($node['path'] ?? '');
            $has_products = empty($categories_with_products) ? true : isset($categories_with_products[$cat_path]);
            $direct_count = (int) ($category_product_counts[$cat_path] ?? 0);

            $formatted = [
                'id' => (int) ($node['id'] ?? 0),
                'code' => (string) ($node['code'] ?? ''),
                'name' => (string) ($node['code'] ?? $node['name'] ?? ''),
                'path' => $cat_path,
                'is_virtual' => !empty($node['is_virtual']),
                'has_children' => !empty($node['children']),
                'children' => [],
                'has_products_in_subtree' => $has_products,
                'product_count' => $direct_count,
                'total_product_count' => (int) ($category_total_counts[$cat_path] ?? $direct_count),
            ];

            if (!empty($node['children'])) {
                $formatted['children'] = self::format_category_tree_for_pos($node['children'], $categories_with_products, $category_product_counts, $category_total_counts);
                foreach ($formatted['children'] as $child) {
                    if (!$formatted['has_products_in_subtree'] && !empty($child['has_products_in_subtree'])) {
                        $formatted['has_products_in_subtree'] = true;
                    }
                }
            }

            $result[] = $formatted;
        }

        return $result;
    }

    private static function normalize_category_path($category_path)
    {
        return str_replace('\\\\', chr(92), (string) $category_path);
    }

    private static function get_sales_item_qty_expression($item_table)
    {
        global $wpdb;

        $has_local_item_qty_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $item_table LIKE %s", 'local_ledger_item_qty')) === 'local_ledger_item_qty';
        $has_quantity_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $item_table LIKE %s", 'quantity')) === 'quantity';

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

    private static function get_best_selling_products_by_category($category_path, $cat_id)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if (!TGS_POS_Global_Products::table_exists($ledger_table) || !TGS_POS_Global_Products::table_exists($item_table)) {
            return [];
        }

        $item_qty_expression = self::get_sales_item_qty_expression($item_table);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $timezone = wp_timezone();
        $end_date = new DateTimeImmutable('now', $timezone);
        $start_date = $end_date->sub(new DateInterval('P30D'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                li.local_product_name_id,
                li.global_product_name_id,
                li.local_product_sku,
                li.local_ledger_item_meta,
                li.local_ledger_item_note,
                li.price AS item_price_snapshot,
                li.local_ledger_item_price_after_discount AS item_price_after_discount,
                {$item_qty_expression} AS item_qty
             FROM {$ledger_table} parent_l
             LEFT JOIN {$item_table} li ON li.local_ledger_id = COALESCE(
                (
                    SELECT child_l.local_ledger_id
                    FROM {$ledger_table} child_l
                    WHERE child_l.local_ledger_parent_id = parent_l.local_ledger_id
                      AND child_l.local_ledger_type = %d
                      AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                    ORDER BY child_l.local_ledger_id DESC
                    LIMIT 1
                ),
                parent_l.local_ledger_id
             )
             WHERE parent_l.local_ledger_type = %d
               AND parent_l.local_ledger_source = %d
               AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
               AND parent_l.created_at >= %s
               AND parent_l.created_at < %s
               AND li.local_ledger_id IS NOT NULL
               AND (li.is_deleted = 0 OR li.is_deleted IS NULL)",
            $type_sale,
            $type_sale_order,
            $source_pos,
            $start_date->format('Y-m-d H:i:s'),
            $end_date->format('Y-m-d H:i:s')
        ), ARRAY_A) ?: [];

        $products = [];
        foreach ($rows as $row) {
            $meta = [];
            if (!empty($row['local_ledger_item_meta'])) {
                $meta = json_decode((string) $row['local_ledger_item_meta'], true) ?: [];
            }
            $note = (string) ($row['local_ledger_item_note'] ?? '');
            if (!empty($meta['is_gift']) || stripos($note, 'Quà tặng KM') !== false) {
                continue;
            }

            $qty_sold = max(0, (int) ($row['item_qty'] ?? 0));
            if ($qty_sold <= 0) {
                continue;
            }

            $sku = trim((string) ($row['local_product_sku'] ?? ''));
            $product = $sku !== '' ? TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id()) : null;
            if (!$product) {
                $product_id = (int) ($row['global_product_name_id'] ?: $row['local_product_name_id']);
                $product = $product_id > 0 ? TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id()) : null;
            }
            if (!$product) {
                continue;
            }

            $parent_sku = trim((string) ($product['global_product_parent_sku'] ?? ''));
            if ($parent_sku !== '') {
                $parent = TGS_POS_Global_Products::get_product($parent_sku, 'sku', get_current_blog_id());
                if ($parent) {
                    $product = $parent;
                }
            }

            if (!self::category_matches((string) ($product['global_product_category_path'] ?? ''), $category_path, $cat_id)) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($product);
            $key = !empty($pos['sku']) ? 'sku_' . md5($pos['sku']) : 'product_' . $pos['id'];
            if (!isset($products[$key])) {
                $products[$key] = [
                    'id' => (int) $pos['id'],
                    'tgs_product_id' => (int) $pos['id'],
                    'name' => (string) $pos['name'],
                    'price' => (float) $pos['price'],
                    'price_before_tax' => (float) $pos['price_before_tax'],
                    'tax' => (float) $pos['tax'],
                    'barcode_main' => (string) $pos['barcode_main'],
                    'sku' => (string) $pos['sku'],
                    'is_tracking' => (bool) $pos['is_tracking'],
                    'image' => (string) $pos['image'],
                    'category_path' => (string) $pos['category_path'],
                    'is_under_24m' => (int) $pos['is_under_24m'],
                    'stock_qty' => (int) self::get_current_stock((int) $pos['id']),
                    'qty_sold' => 0,
                    'revenue' => 0,
                ];
            }

            $unit_price = (float) ($pos['price'] ?: ($row['item_price_after_discount'] ?? $row['item_price_snapshot'] ?? 0));
            $products[$key]['qty_sold'] += $qty_sold;
            $products[$key]['revenue'] += $unit_price * $qty_sold;
        }

        $products = array_values($products);
        $default_img = TGS_POS_Global_Products::default_image();
        usort($products, static function ($left, $right) use ($default_img) {
            if ((int) $left['qty_sold'] !== (int) $right['qty_sold']) {
                return (int) $right['qty_sold'] <=> (int) $left['qty_sold'];
            }
            $left_has_img  = !empty($left['image'])  && $left['image']  !== $default_img;
            $right_has_img = !empty($right['image']) && $right['image'] !== $default_img;
            if ($left_has_img !== $right_has_img) {
                return $right_has_img ? 1 : -1;
            }
            if ((float) $left['revenue'] !== (float) $right['revenue']) {
                return (float) $right['revenue'] <=> (float) $left['revenue'];
            }
            return strcmp((string) $left['name'], (string) $right['name']);
        });

        return $products;
    }

    private static function category_matches($product_category_path, $category_path, $cat_id = 0)
    {
        $category_path = trim((string) $category_path);
        if ($category_path === '') {
            return true;
        }

        $paths = array_map('trim', explode('|', (string) $product_category_path));
        foreach ($paths as $path) {
            if ($path === '') {
                continue;
            }
            if ($path === $category_path || strpos($path, $category_path . '\\') === 0) {
                return true;
            }
        }

        return false;
    }

    private static function query_all_products(array $query_args)
    {
        $base_query = array_merge([
            'per_page' => 1000,
        ], $query_args);

        $all_items = [];
        $page = 1;
        $total_pages = 1;

        do {
            $page_result = TGS_POS_Global_Products::query_products(array_merge($base_query, [
                'page' => $page,
            ]));

            $page_items = $page_result['items'] ?? [];
            if (empty($page_items)) {
                break;
            }

            $all_items = array_merge($all_items, $page_items);
            $total_pages = max(1, (int) ($page_result['total_pages'] ?? 1));
            $page++;
        } while ($page <= $total_pages);

        return $all_items;
    }

    private static function sort_pos_rows_by_stock_priority(array $rows)
    {
        usort($rows, static function ($left, $right) {
            $left_in_stock = (float) ($left['stock_qty'] ?? 0) > 0 ? 1 : 0;
            $right_in_stock = (float) ($right['stock_qty'] ?? 0) > 0 ? 1 : 0;

            if ($left_in_stock !== $right_in_stock) {
                return $right_in_stock <=> $left_in_stock;
            }

            return strcmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        return $rows;
    }

    public static function get_products_by_category()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }

        $category_path = self::normalize_category_path(sanitize_text_field(wp_unslash($_POST['category_path'] ?? '')));
        $cat_id = (int) ($_POST['cat_id'] ?? 0);
        $product_filter = sanitize_key($_POST['product_filter'] ?? 'strategic');

        if (!in_array($product_filter, ['strategic', 'under_24m', 'all', 'best_selling'], true)) {
            $product_filter = 'strategic';
        }

        if ($product_filter === 'best_selling') {
            wp_send_json_success(self::get_best_selling_products_by_category($category_path, $cat_id));
        }

        $tracking_filter = 'all';
        if ($product_filter === 'strategic') {
            $tracking_filter = 'tracking';
        } elseif ($product_filter === 'under_24m') {
            $tracking_filter = 'under-24m';
        }

        $items = self::query_all_products([
            'category_path' => $category_path,
            'tracking_filter' => $tracking_filter,
            'parent_only' => true,
            'order_by' => 'thumbnail_priority',
            'order_dir' => 'ASC',
            'order_by_2' => 'global_product_name',
            'order_dir_2' => 'ASC',
            'blog_id' => get_current_blog_id(),
        ]);

        $rows = TGS_POS_Global_Products::pos_rows_from_products($items, get_current_blog_id());
        wp_send_json_success(self::sort_pos_rows_by_stock_priority($rows));
    }

    public static function get_hsd_children()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $parent_product_id = (int) ($_POST['product_id'] ?? 0);
        if ($parent_product_id <= 0) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        $parent = TGS_POS_Global_Products::get_product($parent_product_id, 'id', get_current_blog_id());
        if (!$parent) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm cha']);
        }

        $parent_sku = (string) ($parent['global_product_sku'] ?? '');
        if ($parent_sku === '') {
            wp_send_json_error(['message' => 'Sản phẩm cha không có SKU']);
        }

        $children_map = TGS_POS_Global_Products::get_children_by_parent_skus([$parent_sku], get_current_blog_id());
        $children = $children_map[$parent_sku] ?? [];
        $child_list = [];
        $total_stock = 0;
        $parent_pos = TGS_POS_Global_Products::product_to_pos($parent);

        foreach ($children as $child) {
            $child_stock = TGS_POS_Global_Products::actual_stock($child);
            $total_stock += (float) $child_stock;
            $child_pos = TGS_POS_Global_Products::product_to_pos($child, [
                'append_hsd' => true,
                'parent_product_id' => $parent_product_id,
                'is_under_24m' => (int) ($child['is_under_24m'] ?? $parent['is_under_24m'] ?? 0),
            ]);
            $child_pos['display_name'] = $parent_pos['name'] . (!empty($child_pos['hsd_short']) ? ' (HSD: ' . $child_pos['hsd_short'] . ')' : '');
            $child_pos['stock_qty'] = $child_stock;
            $child_pos['is_tracking'] = false;
            $child_pos['is_hsd_child'] = true;
            $child_list[] = $child_pos;
        }

        wp_send_json_success([
            'parent' => [
                'id' => (int) $parent_pos['id'],
                'name' => (string) $parent_pos['name'],
                'sku' => (string) $parent_pos['sku'],
                'image' => (string) $parent_pos['image'],
            ],
            'children' => $child_list,
            'total_stock' => TGS_POS_Global_Products::normalize_quantity($total_stock),
            'total_children' => count($child_list),
        ]);
    }
}

TGS_POS_Ajax_Product::init();
