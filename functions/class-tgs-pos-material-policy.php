<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Policy for products in the "Vật tư bán hàng" category.
 *
 * The category relation is stored as one or more category paths in the global
 * product table. The policy deliberately keeps the category lookup and the
 * allow-list per site, while the catalog itself remains global.
 */
if (!class_exists('TGS_POS_Material_Policy')) {
    final class TGS_POS_Material_Policy
    {
        const MATERIAL_CATEGORY_NAME = 'Vật tư bán hàng';
        const RETAIL_SKUS_OPTION = 'tgs_pos_material_retail_skus';
        const BLOCK_CATEGORY_OPTION = 'tgs_pos_material_block_category';

        private static $root_path_loaded = false;
        private static $root_path = '';
        private static $root_paths = [];
        private static $allowed_skus = null;

        public static function init()
        {
            add_filter('tgs_pos_validate_order_products', [__CLASS__, 'validate_retail_order_products'], 99, 2);
        }

        public static function product_table()
        {
            global $wpdb;
            return $wpdb->base_prefix . 'global_product_name';
        }

        public static function category_table()
        {
            global $wpdb;
            return $wpdb->base_prefix . 'global_product_cat';
        }

        public static function get_material_root_path()
        {
            $paths = self::get_material_root_paths();
            return $paths[0] ?? '';
        }

        public static function get_material_root_paths()
        {
            global $wpdb;

            if (self::$root_path_loaded) {
                return self::$root_paths;
            }

            $cached = wp_cache_get('tgs_pos_material_root_paths', 'tgs_pos');
            if ($cached !== false) {
                self::$root_paths = array_values(array_filter(array_map('strval', (array) $cached)));
                self::$root_path = self::$root_paths[0] ?? '';
                self::$root_path_loaded = true;
                return self::$root_paths;
            }

            self::$root_path_loaded = true;
            $table = self::category_table();
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                return [];
            }

            $configured = get_option(self::BLOCK_CATEGORY_OPTION, []);
            if (is_array($configured) && array_key_exists('id', $configured)) {
                $configured = [$configured];
            }

            foreach ((array) $configured as $category) {
                if (is_numeric($category)) {
                    $category = ['id' => (int) $category];
                }
                if (!is_array($category)) {
                    continue;
                }

                $category_id = (int) ($category['id'] ?? 0);
                $path = '';
                if ($category_id > 0) {
                    $path = trim((string) $wpdb->get_var($wpdb->prepare(
                        "SELECT global_product_cat_path
                         FROM {$table}
                         WHERE global_product_cat_id = %d
                           AND is_deleted = 0
                           AND global_product_cat_status = 1
                         LIMIT 1",
                        $category_id
                    )));
                }
                if ($path === '') {
                    $path = trim((string) ($category['path'] ?? ''));
                }
                if ($path !== '' && !in_array($path, self::$root_paths, true)) {
                    self::$root_paths[] = $path;
                }
            }

            // Mặc định: tự chọn đúng category có tên “Vật tư bán hàng”.
            $name = self::MATERIAL_CATEGORY_NAME;
            if (empty(self::$root_paths)) {
                $default_path = trim((string) $wpdb->get_var($wpdb->prepare(
                "SELECT global_product_cat_path
                 FROM {$table}
                 WHERE is_deleted = 0
                   AND global_product_cat_status = 1
                   AND (global_product_cat_name = %s OR global_product_cat_code = %s)
                 ORDER BY CASE WHEN global_product_cat_name = %s THEN 0 ELSE 1 END,
                          CHAR_LENGTH(global_product_cat_path) ASC
                 LIMIT 1",
                $name,
                $name,
                $name
                )));
                if ($default_path !== '') {
                    self::$root_paths[] = $default_path;
                }
            }
            self::$root_path = self::$root_paths[0] ?? '';
            wp_cache_set('tgs_pos_material_root_paths', self::$root_paths, 'tgs_pos', 60);

            return self::$root_paths;
        }

        public static function clear_category_cache()
        {
            self::$root_path_loaded = false;
            self::$root_path = '';
            self::$root_paths = [];
            wp_cache_delete('tgs_pos_material_root_path', 'tgs_pos');
            wp_cache_delete('tgs_pos_material_root_paths', 'tgs_pos');
        }

        public static function get_block_category_option()
        {
            $configured = get_option(self::BLOCK_CATEGORY_OPTION, []);
            return is_array($configured) ? $configured : [];
        }

        public static function get_allowed_retail_skus()
        {
            if (self::$allowed_skus !== null) {
                return self::$allowed_skus;
            }

            $raw = get_option(self::RETAIL_SKUS_OPTION, []);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : [];
            }

            $skus = [];
            foreach ((array) $raw as $sku) {
                $sku = trim((string) $sku);
                if ($sku !== '') {
                    $skus[$sku] = true;
                }
            }

            self::$allowed_skus = array_keys($skus);
            return self::$allowed_skus;
        }

        public static function clear_allowed_skus_cache()
        {
            self::$allowed_skus = null;
        }

        public static function is_material_category_path($category_path, $root_path = null)
        {
            $root_paths = $root_path === null
                ? self::get_material_root_paths()
                : (is_array($root_path) ? $root_path : [$root_path]);
            $root_paths = array_values(array_filter(array_map(static function ($path) {
                return trim((string) $path);
            }, $root_paths)));
            if (empty($root_paths)) {
                return false;
            }

            foreach (explode('|', (string) $category_path) as $path) {
                $path = trim($path);
                foreach ($root_paths as $root) {
                    if ($path === $root || strpos($path, $root . chr(92)) === 0) {
                        return true;
                    }
                }
            }

            return false;
        }

        public static function is_material_product($product)
        {
            if (is_object($product)) {
                $product = get_object_vars($product);
            }
            if (!is_array($product)) {
                return false;
            }

            return self::is_material_category_path(
                $product['global_product_category_path'] ?? $product['category_path'] ?? ''
            );
        }

        public static function is_retail_sellable_product($product)
        {
            if (!self::is_material_product($product)) {
                return true;
            }

            $sku = is_object($product)
                ? (string) ($product->global_product_sku ?? '')
                : (string) ($product['global_product_sku'] ?? $product['sku'] ?? '');

            return in_array(trim($sku), self::get_allowed_retail_skus(), true);
        }

        public static function filter_retail_rows(array $rows)
        {
            return array_values(array_filter($rows, static function ($row) {
                return self::is_retail_sellable_product($row);
            }));
        }

        /**
         * SQL fragment matching the root category and all descendants.
         * @return array{sql:string,params:array}
         */
        public static function category_match_sql($column, $root_path = null)
        {
            global $wpdb;

            $root_paths = $root_path === null
                ? self::get_material_root_paths()
                : (is_array($root_path) ? $root_path : [$root_path]);
            $root_paths = array_values(array_filter(array_map(static function ($path) {
                return trim((string) $path);
            }, $root_paths)));
            if (empty($root_paths)) {
                return ['sql' => '0 = 1', 'params' => []];
            }

            $separator = chr(92);
            $escaped_separator = $wpdb->esc_like($separator);
            $conditions = [];
            $params = [];
            foreach ($root_paths as $root) {
                $escaped_root = $wpdb->esc_like($root);
                $conditions[] = "(CONCAT('|', {$column}, '|') LIKE %s
                    OR CONCAT('|', {$column}, '|') LIKE %s)";
                $params[] = '%|' . $escaped_root . '|%';
                $params[] = '%|' . $escaped_root . $escaped_separator . '%';
            }
            return [
                'sql' => '(' . implode(' OR ', $conditions) . ')',
                'params' => $params,
            ];
        }

        /**
         * SQL fragment for products visible in the retail POS.
         * @return array{sql:string,params:array}
         */
        public static function retail_visibility_sql($category_column, $sku_column)
        {
            global $wpdb;

            $roots = self::get_material_root_paths();
            if (empty($roots)) {
                return ['sql' => '1 = 1', 'params' => []];
            }

            $material = self::category_match_sql($category_column, $roots);
            $allowed = self::get_allowed_retail_skus();
            $allowed_sql = '0 = 1';
            $params = $material['params'];

            if (!empty($allowed)) {
                $allowed_sql = $sku_column . ' IN (' . implode(',', array_fill(0, count($allowed), '%s')) . ')';
                $params = array_merge($params, $allowed);
            }

            return [
                'sql' => '(' . $category_column . ' IS NULL
                    OR ' . $category_column . " = ''
                    OR NOT " . $material['sql'] . ' OR ' . $allowed_sql . ')',
                'params' => $params,
            ];
        }

        public static function validate_adjustment_skus(array $skus)
        {
            global $wpdb;

            $roots = self::get_material_root_paths();
            if (empty($roots)) {
                return new WP_Error('material_category_missing', 'Không tìm thấy nhóm hàng "Vật tư bán hàng".');
            }

            $skus = array_values(array_unique(array_filter(array_map('trim', $skus))));
            if (empty($skus)) {
                return new WP_Error('adjustment_products_empty', 'Không có mã hàng để xuất điều chỉnh.');
            }

            $table = self::product_table();
            $placeholders = implode(',', array_fill(0, count($skus), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT global_product_sku, global_product_category_path
                 FROM {$table}
                 WHERE global_product_sku IN ({$placeholders})
                   AND deleted_at IS NULL",
                ...$skus
            ), ARRAY_A) ?: [];

            $map = [];
            foreach ($rows as $row) {
                $map[trim((string) ($row['global_product_sku'] ?? ''))] = $row;
            }

            foreach ($skus as $sku) {
                if (!isset($map[$sku])) {
                    return new WP_Error('product_not_found', 'Không tìm thấy sản phẩm SKU ' . $sku . '.');
                }
                if (!self::is_material_category_path($map[$sku]['global_product_category_path'] ?? '', $roots)) {
                    return new WP_Error(
                        'adjustment_material_only',
                        'Chỉ được xuất điều chỉnh sản phẩm thuộc nhóm hàng "Vật tư bán hàng". Mã ' . $sku . ' không hợp lệ.'
                    );
                }
            }

            return true;
        }

        /**
         * Final server-side gate for normal retail orders.
         * The UI/cache filters are intentionally not trusted here.
         */
        public static function validate_retail_order_products($products, $request_items = [])
        {
            if (!is_array($products)) {
                return $products;
            }

            global $wpdb;
            $ids = [];
            $skus = [];
            foreach ($products as $product) {
                if (!is_array($product)) {
                    continue;
                }
                $id = (int) ($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
                $sku = trim((string) ($product['sku'] ?? ''));
                if ($id > 0) {
                    $ids[$id] = $id;
                }
                if ($sku !== '') {
                    $skus[$sku] = $sku;
                }
            }

            if (empty($ids) && empty($skus)) {
                return $products;
            }

            $where = [];
            $params = [];
            if (!empty($ids)) {
                $where[] = 'global_product_name_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
                $params = array_merge($params, array_values($ids));
            }
            if (!empty($skus)) {
                $where[] = 'global_product_sku IN (' . implode(',', array_fill(0, count($skus), '%s')) . ')';
                $params = array_merge($params, array_values($skus));
            }

            $table = self::product_table();
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT global_product_name_id, global_product_sku, global_product_category_path
                 FROM {$table}
                 WHERE deleted_at IS NULL AND (" . implode(' OR ', $where) . ')',
                ...$params
            ), ARRAY_A) ?: [];

            $by_id = [];
            $by_sku = [];
            foreach ($rows as $row) {
                $by_id[(int) ($row['global_product_name_id'] ?? 0)] = $row;
                $by_sku[(string) ($row['global_product_sku'] ?? '')] = $row;
            }

            foreach ($products as $product) {
                if (!is_array($product)) {
                    continue;
                }
                $id = (int) ($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
                $sku = trim((string) ($product['sku'] ?? ''));
                $catalog_product = $by_id[$id] ?? ($by_sku[$sku] ?? null);
                if ($catalog_product && !self::is_retail_sellable_product($catalog_product)) {
                    return new WP_Error(
                        'material_not_retail_sellable',
                        'Mã hàng ' . ($catalog_product['global_product_sku'] ?: $sku) .
                            ' thuộc nhóm "Vật tư bán hàng" và chưa được cho phép bán lẻ.'
                    );
                }
            }

            return $products;
        }
    }

    TGS_POS_Material_Policy::init();
}
