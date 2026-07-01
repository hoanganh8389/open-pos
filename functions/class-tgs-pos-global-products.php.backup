<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    /**
     * POS-facing adapter for the global product catalog.
     *
     * Catalog data comes from TGS_Global_Product_Source/global tables.
     * POS stock is always approved stock (actual_stock) for the current shop.
     */
    final class TGS_POS_Global_Products
    {
        private static $source_ready = null;
        private static $under24_cache = [];

        public static function ensure_source()
        {
            if (self::$source_ready !== null) {
                return self::$source_ready;
            }

            $shop_dir = WP_PLUGIN_DIR . '/tgs_shop_management/';

            if (!defined('TGS_TABLE_GLOBAL_PRODUCT_NAME')) {
                $constants_file = $shop_dir . 'includes/class-tgs-constants.php';
                if (file_exists($constants_file)) {
                    require_once $constants_file;
                    if (class_exists('TGS_Shop_Constants')) {
                        TGS_Shop_Constants::init();
                    }
                }
            }

            if (!class_exists('TGS_Global_Product_Source')) {
                $source_file = $shop_dir . 'functions/class-tgs-global-product-source.php';
                if (file_exists($source_file)) {
                    require_once $source_file;
                }
            }

            self::$source_ready = class_exists('TGS_Global_Product_Source') && defined('TGS_TABLE_GLOBAL_PRODUCT_NAME');
            return self::$source_ready;
        }

        public static function ensure_category_helper()
        {
            if (class_exists('TGS_Global_Category_Helper')) {
                return true;
            }

            $helper_file = WP_PLUGIN_DIR . '/tgs_shop_management/functions/class-tgs-global-category-helper.php';
            if (file_exists($helper_file)) {
                require_once $helper_file;
            }

            return class_exists('TGS_Global_Category_Helper');
        }

        public static function table_exists($table)
        {
            global $wpdb;
            return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === (string) $table;
        }

        public static function product_table()
        {
            global $wpdb;
            return defined('TGS_TABLE_GLOBAL_PRODUCT_NAME') ? TGS_TABLE_GLOBAL_PRODUCT_NAME : $wpdb->base_prefix . 'global_product_name';
        }

        public static function lot_table()
        {
            global $wpdb;
            return defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : $wpdb->base_prefix . 'global_product_lots';
        }

        public static function milk_under24_table()
        {
            global $wpdb;
            return defined('TGS_TABLE_GLOBAL_MILK_UNDER24M') ? TGS_TABLE_GLOBAL_MILK_UNDER24M : $wpdb->base_prefix . 'global_milk_under24m';
        }

        public static function active_lot_status()
        {
            return defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;
        }

        public static function default_image()
        {
            return defined('TMDPOS_PLUGIN_URL') ? TMDPOS_PLUGIN_URL . 'assets/images/default.png' : '';
        }

        public static function query_products(array $args = [])
        {
            if (!self::ensure_source()) {
                return [
                    'items' => [],
                    'total' => 0,
                    'page' => 1,
                    'per_page' => 0,
                    'total_pages' => 0,
                ];
            }

            $args = wp_parse_args($args, [
                'blog_id' => get_current_blog_id(),
                'with_stock' => true,
                'with_local_aliases' => false,
                'require_sku' => true,
                'status_filter' => 'active',
            ]);

            $result = TGS_Global_Product_Source::query_products($args);
            if (!empty($result['items'])) {
                $result['items'] = self::hydrate_under24($result['items']);
            }

            return $result;
        }

        public static function search_products($query, $limit = 20, array $args = [])
        {
            global $wpdb;

            if (!self::ensure_source()) {
                return [];
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [];
            }

            $limit = max(1, min(100, (int) $limit));
            $query = trim((string) $query);
            $blog_id = (int) ($args['blog_id'] ?? get_current_blog_id());
            $parent_only = array_key_exists('parent_only', $args) ? (bool) $args['parent_only'] : true;
            $tracking_filter = (string) ($args['tracking_filter'] ?? 'all');

            $where = [
                '(p.is_deleted = 0 OR p.is_deleted IS NULL)',
                "p.global_product_sku IS NOT NULL AND TRIM(p.global_product_sku) <> ''",
                "(p.global_product_status = '1' OR p.global_product_status IS NULL OR p.global_product_status = '')",
            ];
            $params = [];

            if ($parent_only) {
                $where[] = "(p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')";
            }

            if ($tracking_filter === 'tracking') {
                $where[] = 'p.global_product_is_tracking = 1';
            } elseif ($tracking_filter === 'no-tracking') {
                $where[] = '(p.global_product_is_tracking = 0 OR p.global_product_is_tracking IS NULL)';
            } elseif ($tracking_filter === 'under-24m') {
                $milk_table = self::milk_under24_table();
                if (self::table_exists($milk_table)) {
                    $where[] = "EXISTS (
                        SELECT 1 FROM {$milk_table} m
                        WHERE m.global_product_sku = p.global_product_sku
                          AND (m.is_deleted = 0 OR m.is_deleted IS NULL)
                    )";
                } else {
                    $where[] = '1=0';
                }
            }

            if ($query !== '') {
                $phrase_like = '%' . $wpdb->esc_like($query) . '%';
                $tokens = array_values(array_filter(preg_split('/\s+/u', $query) ?: [], static function ($token) {
                    return trim((string) $token) !== '';
                }));
                $tokens = array_slice($tokens, 0, 6);

                $name_parts = [];
                foreach ($tokens as $token) {
                    $name_parts[] = 'p.global_product_name LIKE %s';
                    $params[] = '%' . $wpdb->esc_like($token) . '%';
                }

                $search_sql = [
                    'p.global_product_barcode_main LIKE %s',
                    'p.global_product_sku LIKE %s',
                ];
                $search_params = [$phrase_like, $phrase_like];
                if (!empty($name_parts)) {
                    $search_sql[] = '(' . implode(' AND ', $name_parts) . ')';
                } else {
                    $search_sql[] = 'p.global_product_name LIKE %s';
                    $params[] = $phrase_like;
                }

                $where[] = '(' . implode(' OR ', $search_sql) . ')';
                $params = array_merge($search_params, $params);
            }

            $where_sql = implode(' AND ', $where);
            $sql = "SELECT p.*
                    FROM {$table} p
                    WHERE {$where_sql}
                    ORDER BY
                        CASE
                            WHEN p.global_product_sku = %s THEN 1
                            WHEN p.global_product_barcode_main = %s THEN 2
                            WHEN p.global_product_sku LIKE %s THEN 3
                            ELSE 4
                        END,
                        p.global_product_name ASC
                    LIMIT %d";

            $order_params = [$query, $query, $wpdb->esc_like($query) . '%', $limit];
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...array_merge($params, $order_params)), ARRAY_A) ?: [];

            return self::normalize_rows_with_stock($rows, $blog_id);
        }

        public static function get_product($identifier, $by = 'id', $blog_id = null)
        {
            if (!self::ensure_source()) {
                return null;
            }

            $product = TGS_Global_Product_Source::get_product($identifier, [
                'by' => $by,
                'blog_id' => $blog_id ?: get_current_blog_id(),
                'with_stock' => true,
                'with_local_aliases' => false,
            ]);

            if (!$product) {
                return null;
            }

            $items = self::hydrate_under24([$product]);
            return $items[0] ?? $product;
        }

        public static function find_one($keyword, array $args = [])
        {
            if (!self::ensure_source()) {
                return null;
            }

            $args = wp_parse_args($args, [
                'blog_id' => get_current_blog_id(),
                'with_stock' => true,
                'with_local_aliases' => false,
            ]);

            $product = TGS_Global_Product_Source::find_one($keyword, $args);
            if (!$product) {
                return null;
            }

            $items = self::hydrate_under24([$product]);
            return $items[0] ?? $product;
        }

        public static function find_by_special_barcode($barcode, $children_only = true, $blog_id = null)
        {
            global $wpdb;

            if (!self::ensure_source()) {
                return null;
            }

            $barcode = trim((string) $barcode);
            if ($barcode === '') {
                return null;
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return null;
            }

            $where = [
                '(is_deleted = 0 OR is_deleted IS NULL)',
                "(global_product_status = '1' OR global_product_status IS NULL OR global_product_status = '')",
                '(global_product_special_barcode = %s OR global_product_sku = %s)',
            ];
            $params = [$barcode, $barcode];

            if ($children_only) {
                $where[] = "global_product_parent_sku IS NOT NULL AND global_product_parent_sku <> ''";
            }

            $row = $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM ' . $table . ' WHERE ' . implode(' AND ', $where) . ' LIMIT 1',
                ...$params
            ), ARRAY_A);

            if (!$row) {
                return null;
            }

            $items = self::normalize_rows_with_stock([$row], $blog_id ?: get_current_blog_id());
            return $items[0] ?? null;
        }

        public static function get_products_by_skus(array $skus, $blog_id = null)
        {
            $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
                return trim((string) $sku);
            }, $skus))));

            if (empty($skus)) {
                return [];
            }

            $result = self::query_products([
                'skus' => $skus,
                'parent_only' => false,
                'per_page' => count($skus),
                'blog_id' => $blog_id ?: get_current_blog_id(),
                'order_by' => 'global_product_name',
                'order_dir' => 'ASC',
            ]);

            $map = [];
            foreach ($result['items'] as $item) {
                $sku = (string) ($item['global_product_sku'] ?? '');
                if ($sku !== '') {
                    $map[$sku] = $item;
                }
            }

            return $map;
        }

        public static function get_children_by_parent_skus(array $parent_skus, $blog_id = null)
        {
            global $wpdb;

            if (!self::ensure_source()) {
                return [];
            }

            $parent_skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
                return trim((string) $sku);
            }, $parent_skus))));

            if (empty($parent_skus)) {
                return [];
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [];
            }

            $placeholders = implode(',', array_fill(0, count($parent_skus), '%s'));
            $sql = "SELECT *
                    FROM {$table}
                    WHERE (is_deleted = 0 OR is_deleted IS NULL)
                      AND global_product_parent_sku IN ({$placeholders})
                      AND (global_product_status = '1' OR global_product_status IS NULL OR global_product_status = '')
                    ORDER BY global_product_hsd ASC, global_product_name ASC";

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$parent_skus), ARRAY_A) ?: [];
            $items = self::normalize_rows_with_stock($rows, $blog_id ?: get_current_blog_id());

            $grouped = [];
            foreach ($items as $item) {
                $parent_sku = (string) ($item['global_product_parent_sku'] ?? '');
                if ($parent_sku === '') {
                    continue;
                }
                if (!isset($grouped[$parent_sku])) {
                    $grouped[$parent_sku] = [];
                }
                $grouped[$parent_sku][] = $item;
            }

            return $grouped;
        }

        public static function has_hsd_children($sku, $blog_id = null)
        {
            $children = self::get_children_by_parent_skus([$sku], $blog_id ?: get_current_blog_id());
            return !empty($children[$sku]);
        }

        public static function get_current_stock($identifier, $by = 'id', $blog_id = null)
        {
            $product = self::get_product($identifier, $by, $blog_id ?: get_current_blog_id());
            if (!$product) {
                return 0;
            }

            $sku = trim((string) ($product['global_product_sku'] ?? ''));
            $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
            if (!$is_tracking && $sku !== '') {
                $children = self::get_children_by_parent_skus([$sku], $blog_id ?: get_current_blog_id());
                if (!empty($children[$sku])) {
                    $sum = 0;
                    foreach ($children[$sku] as $child) {
                        $sum += (float) ($child['actual_stock'] ?? 0);
                    }
                    return self::normalize_quantity(max(0, $sum));
                }
            }

            return self::actual_stock($product);
        }

        public static function get_stock_for_skus(array $skus, $blog_id = null)
        {
            if (!self::ensure_source()) {
                return [];
            }

            $blog_id = $blog_id ?: get_current_blog_id();
            return TGS_Global_Product_Source::get_stock_for_skus($skus, $blog_id);
        }

        public static function find_lot_by_barcode($barcode, $blog_id = null)
        {
            global $wpdb;

            $barcode = trim((string) $barcode);
            if ($barcode === '') {
                return null;
            }

            $lot_table = self::lot_table();
            if (!self::table_exists($lot_table)) {
                return null;
            }

            $barcode_with_prefix = 'tgs_' . $barcode;
            $blog_id = (int) ($blog_id ?: get_current_blog_id());

            return $wpdb->get_row($wpdb->prepare(
                "SELECT *
                 FROM {$lot_table}
                 WHERE (
                    global_product_lot_barcode = %s
                    OR global_product_lot_barcode = %s
                    OR lot_code = %s
                 )
                 AND to_blog_id = %d
                 AND (is_deleted = 0 OR is_deleted IS NULL)
                 LIMIT 1",
                $barcode,
                $barcode_with_prefix,
                $barcode,
                $blog_id
            ), ARRAY_A);
        }

        public static function product_from_lot(array $lot, $blog_id = null)
        {
            $sku = trim((string) ($lot['local_product_sku'] ?? ''));
            if ($sku !== '') {
                $product = self::get_product($sku, 'sku', $blog_id ?: get_current_blog_id());
                if ($product) {
                    return $product;
                }
            }

            $global_id = (int) ($lot['global_product_name_id'] ?? 0);
            if ($global_id > 0) {
                $product = self::get_product($global_id, 'id', $blog_id ?: get_current_blog_id());
                if ($product) {
                    return $product;
                }
            }

            $legacy_id = (int) ($lot['local_product_name_id'] ?? 0);
            return $legacy_id > 0 ? self::get_product($legacy_id, 'id', $blog_id ?: get_current_blog_id()) : null;
        }

        public static function get_lots_for_product(array $product, array $filters = [], $blog_id = null)
        {
            global $wpdb;

            $lot_table = self::lot_table();
            if (!self::table_exists($lot_table)) {
                return [];
            }

            $blog_id = (int) ($blog_id ?: get_current_blog_id());
            $active_status = self::active_lot_status();
            $product_id = (int) ($product['global_product_name_id'] ?? 0);
            $sku = trim((string) ($product['global_product_sku'] ?? ''));

            $where = [
                'l.to_blog_id = %d',
                '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
                'l.local_product_lot_is_active = %d',
            ];
            $params = [$blog_id, $active_status];

            if ($sku !== '') {
                $where[] = 'l.local_product_sku = %s';
                $params[] = $sku;
            } else {
                $where[] = '(l.global_product_name_id = %d OR l.local_product_name_id = %d)';
                $params[] = $product_id;
                $params[] = $product_id;
            }

            if (!empty($filters['lot_code'])) {
                $where[] = 'l.lot_code = %s';
                $params[] = (string) $filters['lot_code'];
            }

            if (!empty($filters['exp_date'])) {
                $where[] = 'l.exp_date = %s';
                $params[] = (string) $filters['exp_date'];
            }

            if (!empty($filters['search'])) {
                $like = '%' . $wpdb->esc_like((string) $filters['search']) . '%';
                $where[] = '(l.global_product_lot_barcode LIKE %s OR l.lot_code LIKE %s)';
                $params[] = $like;
                $params[] = $like;
            }

            $sql = "SELECT l.*
                    FROM {$lot_table} l
                    WHERE " . implode(' AND ', $where) . "
                    ORDER BY l.exp_date ASC, l.mfg_date DESC, l.updated_at DESC";

            return $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
        }

        public static function category_product_maps()
        {
            global $wpdb;

            if (!self::ensure_source()) {
                return [
                    'categories_with_products' => [],
                    'category_product_counts' => [],
                    'category_total_counts' => [],
                ];
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [
                    'categories_with_products' => [],
                    'category_product_counts' => [],
                    'category_total_counts' => [],
                ];
            }

            $paths = $wpdb->get_col(
                "SELECT global_product_category_path
                 FROM {$table}
                 WHERE (is_deleted = 0 OR is_deleted IS NULL)
                   AND (global_product_parent_sku IS NULL OR global_product_parent_sku = '')
                   AND global_product_category_path IS NOT NULL
                   AND global_product_category_path <> ''"
            ) ?: [];

            $categories_with_products = [];
            $category_product_counts = [];

            foreach ($paths as $path_string) {
                $individual_paths = explode('|', (string) $path_string);
                foreach ($individual_paths as $path) {
                    $path = trim($path);
                    if ($path === '') {
                        continue;
                    }

                    $categories_with_products[$path] = true;
                    if (!isset($category_product_counts[$path])) {
                        $category_product_counts[$path] = 0;
                    }
                    $category_product_counts[$path]++;

                    $parts = explode('\\', $path);
                    $current = '';
                    foreach ($parts as $part) {
                        $current = $current === '' ? $part : $current . '\\' . $part;
                        $categories_with_products[$current] = true;
                    }
                }
            }

            $category_total_counts = [];
            foreach ($category_product_counts as $path => $count) {
                if (!isset($category_total_counts[$path])) {
                    $category_total_counts[$path] = 0;
                }
                $category_total_counts[$path] += $count;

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

            return [
                'categories_with_products' => $categories_with_products,
                'category_product_counts' => $category_product_counts,
                'category_total_counts' => $category_total_counts,
            ];
        }

        public static function pos_rows_from_products(array $products, $blog_id = null)
        {
            $blog_id = $blog_id ?: get_current_blog_id();
            $parent_skus = [];

            foreach ($products as $product) {
                $sku = trim((string) ($product['global_product_sku'] ?? ''));
                $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
                if (!$is_tracking && $sku !== '') {
                    $parent_skus[] = $sku;
                }
            }

            $children_by_parent = self::get_children_by_parent_skus($parent_skus, $blog_id);
            $rows = [];

            foreach ($products as $product) {
                $sku = trim((string) ($product['global_product_sku'] ?? ''));
                $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
                $child_summary = [
                    'has_children_hsd' => false,
                    'stock_qty' => null,
                ];

                if (!$is_tracking && $sku !== '' && !empty($children_by_parent[$sku])) {
                    $stock = 0;
                    foreach ($children_by_parent[$sku] as $child) {
                        $stock += (float) ($child['actual_stock'] ?? 0);
                    }
                    $child_summary['has_children_hsd'] = true;
                    $child_summary['stock_qty'] = self::normalize_quantity(max(0, $stock));
                }

                $rows[] = self::product_to_pos($product, $child_summary);
            }

            return $rows;
        }

        public static function product_to_pos(array $product, array $options = [])
        {
            $id = (int) ($product['global_product_name_id'] ?? 0);
            $sku = (string) ($product['global_product_sku'] ?? '');
            $name = (string) ($product['global_product_name'] ?? '');
            $parent_sku = trim((string) ($product['global_product_parent_sku'] ?? ''));
            $hsd = self::normalize_empty_date($product['global_product_hsd'] ?? null);
            $hsd_display = $hsd ? date('d/m/Y', strtotime($hsd)) : '';
            $hsd_short = $hsd ? date('d/m/y', strtotime($hsd)) : '';
            $display_name = (string) ($options['display_name'] ?? $name);

            if (!empty($options['append_hsd']) && $hsd_short !== '') {
                $display_name .= ' (HSD: ' . $hsd_short . ')';
            }

            $price_before_tax = (float) ($product['global_product_price'] ?? 0);
            $price_after_tax = (float) ($product['global_product_price_after_tax'] ?? 0);
            if ($price_after_tax <= 0) {
                $price_after_tax = $price_before_tax;
            }

            $stock = array_key_exists('stock_qty', $options) && $options['stock_qty'] !== null
                ? $options['stock_qty']
                : self::actual_stock($product);
            $stock = self::normalize_quantity(max(0, (float) $stock));
            $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
            $image = !empty($product['global_product_thumbnail'])
                ? (string) $product['global_product_thumbnail']
                : self::default_image();
            $is_under24 = array_key_exists('is_under_24m', $options)
                ? (int) $options['is_under_24m']
                : (int) ($product['is_under_24m'] ?? self::is_under24_sku($sku));

            return [
                'id' => $id,
                'tgs_product_id' => $id,
                'local_product_name_id' => $id,
                'name' => $display_name,
                'product_name' => $display_name,
                'base_name' => $name,
                'sku' => $sku,
                'local_product_sku' => $sku,
                'unit' => (string) ($product['global_product_unit'] ?? ''),
                'barcode_main' => (string) ($product['global_product_barcode_main'] ?? ''),
                'price' => $price_after_tax,
                'price_before_tax' => $price_before_tax,
                'tax' => (float) ($product['global_product_tax'] ?? 0),
                'image' => $image,
                'is_tracking' => $is_tracking,
                'stock_qty' => $stock,
                'actual_stock' => self::normalize_quantity(max(0, (float) ($product['actual_stock'] ?? $stock))),
                'projected_stock' => self::normalize_quantity(max(0, (float) ($product['projected_stock'] ?? 0))),
                'pending_stock_delta' => self::normalize_quantity((float) ($product['pending_stock_delta'] ?? 0)),
                'local_product_quantity_no_tracking' => $stock,
                'category_path' => (string) ($product['global_product_category_path'] ?? ''),
                'has_children_hsd' => !empty($options['has_children_hsd']),
                'is_hsd_child' => $parent_sku !== '',
                'parent_sku' => $parent_sku,
                'parent_product_id' => (int) ($options['parent_product_id'] ?? 0),
                'hsd' => $hsd,
                'hsd_display' => $hsd_display,
                'hsd_short' => $hsd_short,
                'days_remaining' => $hsd ? self::days_remaining($hsd) : null,
                'special_barcode' => (string) ($product['global_product_special_barcode'] ?? ''),
                'special_barcode_url' => (string) ($product['global_product_special_barcode_url'] ?? ''),
                'is_under_24m' => $is_under24,
            ];
        }

        public static function actual_stock(array $product)
        {
            return self::normalize_quantity(max(0, (float) ($product['actual_stock'] ?? 0)));
        }

        public static function normalize_quantity($qty)
        {
            $qty = (float) $qty;
            if (abs($qty - round($qty)) < 0.00001) {
                return (int) round($qty);
            }
            return $qty;
        }

        public static function normalize_date_for_sql($value)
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
            return $timestamp === false ? null : gmdate('Y-m-d', $timestamp);
        }

        public static function days_remaining($date_value)
        {
            $date_value = self::normalize_empty_date($date_value);
            if (!$date_value) {
                return null;
            }

            $timestamp = strtotime($date_value);
            if ($timestamp === false) {
                return null;
            }

            return (int) floor(($timestamp - current_time('timestamp')) / DAY_IN_SECONDS);
        }

        public static function normalize_empty_date($value)
        {
            $value = trim((string) $value);
            if ($value === '' || $value === '0000-00-00' || $value === '0000-00-00 00:00:00') {
                return null;
            }
            return $value;
        }

        private static function normalize_rows_with_stock(array $rows, $blog_id)
        {
            if (empty($rows) || !self::ensure_source()) {
                return [];
            }

            $skus = array_values(array_filter(array_map(static function ($row) {
                return trim((string) ($row['global_product_sku'] ?? ''));
            }, $rows)));
            $stock_map = TGS_Global_Product_Source::get_stock_for_skus($skus, (int) $blog_id);
            $items = [];

            foreach ($rows as $row) {
                $sku = (string) ($row['global_product_sku'] ?? '');
                $stock = $stock_map[$sku] ?? TGS_Global_Product_Source::empty_stock($sku, (int) $blog_id);
                $items[] = TGS_Global_Product_Source::normalize_product($row, $stock, false);
            }

            return self::hydrate_under24($items);
        }

        private static function hydrate_under24(array $items)
        {
            foreach ($items as &$item) {
                $sku = (string) ($item['global_product_sku'] ?? '');
                $item['is_under_24m'] = self::is_under24_sku($sku) ? 1 : 0;
            }
            unset($item);

            return $items;
        }

        private static function is_under24_sku($sku)
        {
            global $wpdb;

            $sku = trim((string) $sku);
            if ($sku === '') {
                return false;
            }

            if (array_key_exists($sku, self::$under24_cache)) {
                return self::$under24_cache[$sku];
            }

            $table = self::milk_under24_table();
            if (!self::table_exists($table)) {
                self::$under24_cache[$sku] = false;
                return false;
            }

            self::$under24_cache[$sku] = (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT 1
                 FROM {$table}
                 WHERE global_product_sku = %s
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 LIMIT 1",
                $sku
            ));

            return self::$under24_cache[$sku];
        }
    }
}
