<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    /**
     * POS-facing adapter for the global product catalog.
     *
     * Reads directly from synced global tables (wp_global_product_name, wp_global_product_lots)
     * No dependency on tgs_shop_management plugin.
     */
    final class TGS_POS_Global_Products
    {
        private const SEARCH_ROWS_CACHE_TTL = 60; // Tăng từ 5s lên 60s
        private static $under24_cache = [];
        private static $table_exists_cache = [];
        private static $stock_context_cache = [];

        public static function product_table()
        {
            // Force wp_ prefix for global tables (shared across all blogs)
            return 'wp_global_product_name';
        }

        public static function lot_table()
        {
            // Force wp_ prefix for global tables (shared across all blogs)
            return 'wp_global_product_lots';
        }

        public static function milk_under24_table()
        {
            global $wpdb;
            return $wpdb->base_prefix . 'global_milk_under24m';
        }

        public static function category_table()
        {
            // Force wp_ prefix for global tables (shared across all blogs)
            return 'wp_global_product_cat';
        }

        public static function policy_table()
        {
            // Force wp_ prefix for global tables (shared across all blogs)
            return 'wp_global_selling_policy';
        }

        public static function active_lot_status()
        {
            return 1;
        }

        public static function default_image()
        {
            return defined('TMDPOS_PLUGIN_URL') ? TMDPOS_PLUGIN_URL . 'assets/images/default.png' : '';
        }

        public static function table_exists($table)
        {
            global $wpdb;

            $table = (string) $table;
            if ($table === '') {
                return false;
            }

            if (array_key_exists($table, self::$table_exists_cache)) {
                return self::$table_exists_cache[$table];
            }

            self::$table_exists_cache[$table] = ((string) $wpdb->get_var(
                $wpdb->prepare('SHOW TABLES LIKE %s', $table)
            ) === $table);

            return self::$table_exists_cache[$table];
        }

        public static function ensure_source()
        {
            return self::table_exists(self::product_table());
        }

        public static function ensure_category_helper()
        {
            return self::table_exists(self::category_table());
        }

        private static function search_rows_cache_key($query, $limit, array $args = [])
        {
            $signature = [
                'query' => trim((string) $query),
                'limit' => (int) $limit,
                'parent_only' => array_key_exists('parent_only', $args) ? (bool) $args['parent_only'] : true,
                'exclude_gift_z' => array_key_exists('exclude_gift_z', $args) ? (bool) $args['exclude_gift_z'] : false,
            ];

            return 'tgs_pos_search_rows_' . md5(wp_json_encode($signature));
        }

        private static function get_cached_search_rows($cache_key)
        {
            $cached = wp_cache_get($cache_key, 'tgs_pos');
            if ($cached !== false) {
                return is_array($cached) ? $cached : [];
            }

            $cached = get_site_transient($cache_key);
            if ($cached !== false) {
                wp_cache_set($cache_key, $cached, 'tgs_pos', self::SEARCH_ROWS_CACHE_TTL);
                return is_array($cached) ? $cached : [];
            }

            return null;
        }

        private static function set_cached_search_rows($cache_key, array $rows)
        {
            wp_cache_set($cache_key, $rows, 'tgs_pos', self::SEARCH_ROWS_CACHE_TTL);
            set_site_transient($cache_key, $rows, self::SEARCH_ROWS_CACHE_TTL);
        }

        private static function get_stock_context($blog_id)
        {
            global $wpdb;

            $blog_id = (int) $blog_id;
            if ($blog_id <= 0) {
                $blog_id = get_current_blog_id();
            }

            if (array_key_exists($blog_id, self::$stock_context_cache)) {
                return self::$stock_context_cache[$blog_id];
            }

            $prefix = $wpdb->get_blog_prefix($blog_id);
            $item_table = $prefix . 'local_ledger_item';
            $ledger_table = $prefix . 'local_ledger';

            if (!self::table_exists($item_table) || !self::table_exists($ledger_table)) {
                self::$stock_context_cache[$blog_id] = null;
                return null;
            }

            $has_qty_col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$item_table} LIKE %s", 'local_ledger_item_qty')) === 'local_ledger_item_qty';
            self::$stock_context_cache[$blog_id] = [
                'item_table' => $item_table,
                'ledger_table' => $ledger_table,
                'qty_col' => $has_qty_col ? 'li.local_ledger_item_qty' : 'li.quantity',
            ];

            return self::$stock_context_cache[$blog_id];
        }

        public static function get_stock_for_skus(array $skus, $blog_id = null, array $args = [])
        {
            $blog_id = $blog_id ?: get_current_blog_id();
            $include_projected = array_key_exists('include_projected', $args) ? (bool) $args['include_projected'] : true;
            $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
                return trim((string) $sku);
            }, $skus))));
            $stock_map = [];

            foreach ($skus as $sku) {
                $stock_map[$sku] = ['actual_stock' => 0, 'projected_stock' => 0, 'pending_stock_delta' => 0];
            }

            if (empty($skus)) {
                return $stock_map;
            }

            // Lấy tồn realtime CHỈ cho các SKU cần (nhẹ, không tính cả 20k kho)
            if (class_exists('TGS_POS_Realtime_Inventory')) {
                $inv = TGS_POS_Realtime_Inventory::get_inventory_for_skus($skus, $blog_id);

                foreach ($skus as $sku) {
                    if (isset($inv[$sku])) {
                        $stock_map[$sku]['actual_stock'] = max(0, (float) ($inv[$sku]['qty'] ?? 0));
                    }
                }

                // Nếu cần projected stock, vẫn phải query thêm
                if ($include_projected) {
                    global $wpdb;
                    $context = self::get_stock_context($blog_id);

                    if ($context) {
                        $item_table = $context['item_table'];
                        $ledger_table = $context['ledger_table'];
                        $qty_col = $context['qty_col'];
                        $placeholders = implode(',', array_fill(0, count($skus), '%s'));

                        $projected_sql = "
                            SELECT li.local_product_sku AS sku,
                                   SUM(CASE
                                        WHEN li.local_ledger_item_type = 1 THEN ABS({$qty_col})
                                        WHEN li.local_ledger_item_type = 2 THEN -ABS({$qty_col})
                                        WHEN li.local_ledger_item_type = 3 THEN ABS({$qty_col})
                                        WHEN li.local_ledger_item_type = 21 THEN {$qty_col}
                                        ELSE COALESCE({$qty_col}, 0)
                                   END) AS qty
                            FROM {$item_table} li
                            LEFT JOIN {$ledger_table} l ON l.local_ledger_id = li.local_ledger_id
                            WHERE li.local_product_sku IN ({$placeholders})
                              AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                              AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                            GROUP BY li.local_product_sku
                        ";

                        $projected_rows = $wpdb->get_results($wpdb->prepare($projected_sql, ...$skus), ARRAY_A) ?: [];

                        foreach ($projected_rows as $row) {
                            $sku = trim((string) ($row['sku'] ?? ''));
                            if ($sku === '' || !isset($stock_map[$sku])) {
                                continue;
                            }
                            $stock_map[$sku]['projected_stock'] = max(0, (float) ($row['qty'] ?? 0));
                        }
                    }
                }

                foreach ($stock_map as $sku => $stock) {
                    $stock_map[$sku]['pending_stock_delta'] = $include_projected
                        ? ($stock['projected_stock'] - $stock['actual_stock'])
                        : 0;
                }

                return $stock_map;
            }

            // Fallback: query cũ nếu TGS_POS_Realtime_Inventory chưa có
            global $wpdb;
            $context = self::get_stock_context($blog_id);
            if (!$context) {
                return $stock_map;
            }

            $item_table = $context['item_table'];
            $ledger_table = $context['ledger_table'];
            $qty_col = $context['qty_col'];
            $placeholders = implode(',', array_fill(0, count($skus), '%s'));

            $actual_sql = "
                SELECT li.local_product_sku AS sku,
                       SUM(CASE
                            WHEN li.local_ledger_item_type = 1 THEN ABS({$qty_col})
                            WHEN li.local_ledger_item_type = 2 THEN -ABS({$qty_col})
                            WHEN li.local_ledger_item_type = 3 THEN ABS({$qty_col})
                            WHEN li.local_ledger_item_type = 21 THEN {$qty_col}
                            ELSE COALESCE({$qty_col}, 0)
                       END) AS qty
                FROM {$item_table} li
                LEFT JOIN {$ledger_table} l ON l.local_ledger_id = li.local_ledger_id
                WHERE li.local_product_sku IN ({$placeholders})
                  AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                  AND l.local_ledger_approver_status = 1
                GROUP BY li.local_product_sku
            ";

            $actual_rows = $wpdb->get_results($wpdb->prepare($actual_sql, ...$skus), ARRAY_A) ?: [];
            $projected_rows = [];

            if ($include_projected) {
                $projected_sql = "
                    SELECT li.local_product_sku AS sku,
                           SUM(CASE
                                WHEN li.local_ledger_item_type = 1 THEN ABS({$qty_col})
                                WHEN li.local_ledger_item_type = 2 THEN -ABS({$qty_col})
                                WHEN li.local_ledger_item_type = 3 THEN ABS({$qty_col})
                                WHEN li.local_ledger_item_type = 21 THEN {$qty_col}
                                ELSE COALESCE({$qty_col}, 0)
                           END) AS qty
                    FROM {$item_table} li
                    LEFT JOIN {$ledger_table} l ON l.local_ledger_id = li.local_ledger_id
                    WHERE li.local_product_sku IN ({$placeholders})
                      AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                      AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                    GROUP BY li.local_product_sku
                ";

                $projected_rows = $wpdb->get_results($wpdb->prepare($projected_sql, ...$skus), ARRAY_A) ?: [];
            }

            foreach ($actual_rows as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                if ($sku === '' || !isset($stock_map[$sku])) {
                    continue;
                }
                $stock_map[$sku]['actual_stock'] = max(0, (float) ($row['qty'] ?? 0));
            }

            foreach ($projected_rows as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                if ($sku === '' || !isset($stock_map[$sku])) {
                    continue;
                }
                $stock_map[$sku]['projected_stock'] = max(0, (float) ($row['qty'] ?? 0));
            }

            foreach ($stock_map as $sku => $stock) {
                $stock_map[$sku]['pending_stock_delta'] = $include_projected
                    ? ($stock['projected_stock'] - $stock['actual_stock'])
                    : 0;
            }

            return $stock_map;
        }

        private static function normalize_rows_with_stock(array $rows, $blog_id, array $args = [])
        {
            if (empty($rows)) {
                return [];
            }

            $include_projected = array_key_exists('include_projected', $args) ? (bool) $args['include_projected'] : true;
            $hydrate_under24 = array_key_exists('hydrate_under24', $args) ? (bool) $args['hydrate_under24'] : true;
            $skus = array_values(array_filter(array_map(static function ($row) {
                return trim((string) ($row['global_product_sku'] ?? ''));
            }, $rows)));

            $stock_map = self::get_stock_for_skus($skus, $blog_id, [
                'include_projected' => $include_projected,
            ]);
            $items = [];

            foreach ($rows as $row) {
                $sku = (string) ($row['global_product_sku'] ?? '');
                $stock = $stock_map[$sku] ?? ['actual_stock' => 0, 'projected_stock' => 0, 'pending_stock_delta' => 0];

                $row['actual_stock'] = $stock['actual_stock'];
                $row['projected_stock'] = $stock['projected_stock'];
                $row['pending_stock_delta'] = $stock['pending_stock_delta'];

                $items[] = $row;
            }

            return $hydrate_under24 ? self::hydrate_under24($items) : $items;
        }

        public static function search_products($query, $limit = 20, array $args = [])
        {
            global $wpdb;

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [];
            }

            // Ensure indexes exist (auto-create nếu chưa có)
            if (class_exists('TGS_POS_Index_Helper')) {
                TGS_POS_Index_Helper::ensure_search_indexes();
            }

            $limit = max(1, min(100, (int) $limit));
            $query = trim((string) $query);
            $blog_id = (int) ($args['blog_id'] ?? get_current_blog_id());
            $parent_only = array_key_exists('parent_only', $args) ? (bool) $args['parent_only'] : true;
            $exclude_gift_z = array_key_exists('exclude_gift_z', $args) ? (bool) $args['exclude_gift_z'] : false;

            // Cache key bao gồm blog_id để mỗi shop có cache riêng
            $cache_key = self::search_rows_cache_key($query, $limit, [
                'parent_only' => $parent_only,
                'exclude_gift_z' => $exclude_gift_z,
                'blog_id' => $blog_id,
            ]);
            $rows = self::get_cached_search_rows($cache_key);

            // Nếu có cache, skip query
            if ($rows !== null) {
                return self::normalize_rows_with_stock($rows, $blog_id, [
                    'include_projected' => array_key_exists('include_projected_stock', $args) ? (bool) $args['include_projected_stock'] : true,
                ]);
            }

            $where = [
                '(p.deleted_at IS NULL)',
                "p.global_product_sku IS NOT NULL AND TRIM(p.global_product_sku) <> ''",
            ];
            $params = [];

            if ($parent_only) {
                $where[] = "(p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')";
            }

            if ($exclude_gift_z) {
                $where[] = "(p.global_product_name IS NULL OR p.global_product_name NOT LIKE '(Z)%')";
            }

            if ($query !== '') {
                $is_likely_code = (bool) preg_match('/^[a-z0-9._-]{4,}$/i', $query);
                $phrase_like = '%' . $wpdb->esc_like($query) . '%';

                if ($is_likely_code) {
                    // Tìm kiếm theo mã: barcode hoặc SKU
                    $prefix_like = $wpdb->esc_like($query) . '%';
                    $contains_like = '%' . $wpdb->esc_like($query) . '%';
                    $where[] = '(
                        p.global_product_barcode_main = %s
                        OR p.global_product_sku = %s
                        OR p.global_product_barcode_main LIKE %s
                        OR p.global_product_sku LIKE %s
                        OR p.global_product_barcode_main LIKE %s
                        OR p.global_product_sku LIKE %s
                        OR p.global_product_name LIKE %s
                    )';
                    $params[] = $query;
                    $params[] = $query;
                    $params[] = $prefix_like;
                    $params[] = $prefix_like;
                    $params[] = $contains_like;
                    $params[] = $contains_like;
                    $params[] = $phrase_like;
                } else {
                    // Tìm kiếm theo tên: tách từ khóa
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
            }

            $where_sql = implode(' AND ', $where);

            // Query sản phẩm với LEFT JOIN để lấy ĐVT lớn
            $convert_table = $wpdb->base_prefix . 'global_htsoft_stock_convert';
            $has_convert_table = self::table_exists($convert_table);

            if ($has_convert_table) {
                $sql = "SELECT p.*,
                            c.convert_unit AS large_unit,
                            c.unit_price AS large_unit_price,
                            c.convert_to_htsoft AS large_unit_ratio
                        FROM {$table} p
                        LEFT JOIN (
                            SELECT
                                global_product_sku,
                                convert_unit,
                                unit_price,
                                convert_to_htsoft,
                                -- Ưu tiên: ĐVT lớn (ratio>1) nhỏ nhất trước, nếu không có thì ĐVT cơ bản (ratio=1)
                                ROW_NUMBER() OVER (
                                    PARTITION BY global_product_sku
                                    ORDER BY CASE WHEN convert_to_htsoft > 1 THEN 0 ELSE 1 END ASC, convert_to_htsoft ASC
                                ) AS rn
                            FROM {$convert_table}
                            WHERE (is_deleted = 0 OR is_deleted IS NULL)
                              AND unit_price IS NOT NULL
                        ) c ON c.global_product_sku = p.global_product_sku AND c.rn = 1
                        WHERE {$where_sql}
                        ORDER BY
                            CASE
                                WHEN p.global_product_sku = %s THEN 1
                                WHEN p.global_product_barcode_main = %s THEN 2
                                WHEN p.global_product_sku LIKE %s THEN 3
                                WHEN p.global_product_barcode_main LIKE %s THEN 4
                                WHEN p.global_product_sku LIKE %s THEN 5
                                WHEN p.global_product_barcode_main LIKE %s THEN 6
                                ELSE 7
                            END,
                            CASE
                                WHEN p.global_product_name LIKE '(Z)%%' THEN 1
                                ELSE 0
                            END,
                            p.global_product_name ASC
                        LIMIT %d";
            } else {
                $sql = "SELECT p.* FROM {$table} p WHERE {$where_sql}
                        ORDER BY
                            CASE
                                WHEN p.global_product_sku = %s THEN 1
                                WHEN p.global_product_barcode_main = %s THEN 2
                                WHEN p.global_product_sku LIKE %s THEN 3
                                WHEN p.global_product_barcode_main LIKE %s THEN 4
                                WHEN p.global_product_sku LIKE %s THEN 5
                                WHEN p.global_product_barcode_main LIKE %s THEN 6
                                ELSE 7
                            END,
                            CASE
                                WHEN p.global_product_name LIKE '(Z)%%' THEN 1
                                ELSE 0
                            END,
                            p.global_product_name ASC
                        LIMIT %d";
            }
            $params[] = $query;
            $params[] = $query;
            $params[] = $wpdb->esc_like($query) . '%';
            $params[] = $wpdb->esc_like($query) . '%';
            $params[] = '%' . $wpdb->esc_like($query) . '%';
            $params[] = '%' . $wpdb->esc_like($query) . '%';
            $params[] = $limit;

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];

            // Cache kết quả search (chỉ cache product info, chưa có stock)
            self::set_cached_search_rows($cache_key, $rows);

            return self::normalize_rows_with_stock($rows, $blog_id, [
                'include_projected' => array_key_exists('include_projected_stock', $args) ? (bool) $args['include_projected_stock'] : true,
            ]);
        }

        private static function summarize_children_by_parent_skus(array $parent_skus, $blog_id = null)
        {
            global $wpdb;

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

            $blog_id = $blog_id ?: get_current_blog_id();
            $placeholders = implode(',', array_fill(0, count($parent_skus), '%s'));
            $child_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT global_product_parent_sku, global_product_sku
                 FROM {$table}
                 WHERE (deleted_at IS NULL)
                   AND global_product_parent_sku IN ({$placeholders})
                   AND global_product_sku IS NOT NULL
                   AND TRIM(global_product_sku) <> ''",
                ...$parent_skus
            ), ARRAY_A) ?: [];

            if (empty($child_rows)) {
                return [];
            }

            $child_skus = array_values(array_unique(array_filter(array_map(static function ($row) {
                return trim((string) ($row['global_product_sku'] ?? ''));
            }, $child_rows))));
            $stock_map = self::get_stock_for_skus($child_skus, $blog_id, [
                'include_projected' => false,
            ]);

            $summary = [];
            foreach ($child_rows as $row) {
                $parent_sku = trim((string) ($row['global_product_parent_sku'] ?? ''));
                $child_sku = trim((string) ($row['global_product_sku'] ?? ''));

                if ($parent_sku === '' || $child_sku === '') {
                    continue;
                }

                if (!isset($summary[$parent_sku])) {
                    $summary[$parent_sku] = [
                        'has_children_hsd' => true,
                        'stock_qty' => 0,
                    ];
                }

                $summary[$parent_sku]['stock_qty'] += (float) ($stock_map[$child_sku]['actual_stock'] ?? 0);
            }

            foreach ($summary as $parent_sku => $child_summary) {
                $summary[$parent_sku]['stock_qty'] = self::normalize_quantity(max(0, (float) $child_summary['stock_qty']));
            }

            return $summary;
        }

        public static function get_product($identifier, $by = 'id', $blog_id = null)
        {
            global $wpdb;

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return null;
            }

            $blog_id = $blog_id ?: get_current_blog_id();

            if ($by === 'sku') {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$table} WHERE global_product_sku = %s AND (deleted_at IS NULL) LIMIT 1",
                    $identifier
                ), ARRAY_A);
            } else {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT * FROM {$table} WHERE global_product_name_id = %d AND (deleted_at IS NULL) LIMIT 1",
                    (int) $identifier
                ), ARRAY_A);
            }

            if (!$row) {
                return null;
            }

            $items = self::normalize_rows_with_stock([$row], $blog_id);
            return $items[0] ?? null;
        }

        public static function find_one($keyword, array $args = [])
        {
            $results = self::search_products($keyword, 1, $args);
            return $results[0] ?? null;
        }

        public static function get_products_by_skus(array $skus, $blog_id = null)
        {
            global $wpdb;

            $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
                return trim((string) $sku);
            }, $skus))));

            if (empty($skus)) {
                return [];
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [];
            }

            $blog_id = $blog_id ?: get_current_blog_id();
            $placeholders = implode(',', array_fill(0, count($skus), '%s'));
            $sql = "SELECT * FROM {$table} WHERE global_product_sku IN ({$placeholders}) AND (deleted_at IS NULL)";

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];
            $items = self::normalize_rows_with_stock($rows, $blog_id);

            $map = [];
            foreach ($items as $item) {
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

            $blog_id = $blog_id ?: get_current_blog_id();
            $placeholders = implode(',', array_fill(0, count($parent_skus), '%s'));
            $sql = "SELECT * FROM {$table} WHERE (deleted_at IS NULL) AND global_product_parent_sku IN ({$placeholders}) ORDER BY global_product_hsd ASC";

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$parent_skus), ARRAY_A) ?: [];
            $items = self::normalize_rows_with_stock($rows, $blog_id);

            $grouped = [];
            foreach ($items as $item) {
                $parent_sku = (string) ($item['global_product_parent_sku'] ?? '');
                if ($parent_sku === '') continue;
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

        public static function find_by_special_barcode($barcode, $children_only = true, $blog_id = null)
        {
            global $wpdb;

            $barcode = trim((string) $barcode);
            if ($barcode === '') {
                return null;
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return null;
            }

            $where = [
                '(deleted_at IS NULL)',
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
                "SELECT * FROM {$lot_table}
                 WHERE (global_product_lot_barcode = %s OR global_product_lot_barcode = %s OR lot_code = %s)
                   AND to_blog_id = %d
                   AND (deleted_at IS NULL)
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
                return self::get_product($global_id, 'id', $blog_id ?: get_current_blog_id());
            }

            return null;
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
            $sku = trim((string) ($product['global_product_sku'] ?? ''));

            $where = [
                'l.to_blog_id = %d',
                '(l.deleted_at IS NULL)',
                'l.local_product_lot_is_active = %d',
            ];
            $params = [$blog_id, $active_status];

            if ($sku !== '') {
                $where[] = 'l.local_product_sku = %s';
                $params[] = $sku;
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

            $sql = "SELECT l.* FROM {$lot_table} l WHERE " . implode(' AND ', $where) . " ORDER BY l.exp_date ASC, l.mfg_date DESC, l.updated_at DESC";

            return $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
        }

        public static function query_products(array $args = [])
        {
            global $wpdb;

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 0, 'total_pages' => 0];
            }

            $args = wp_parse_args($args, [
                'blog_id' => get_current_blog_id(),
                'page' => 1,
                'per_page' => 24,
                'parent_only' => true,
                'category_path' => '',
                'tracking_filter' => 'all',
            ]);

            $blog_id = (int) $args['blog_id'];
            $page = max(1, (int) $args['page']);
            $per_page = max(1, (int) $args['per_page']);
            $offset = ($page - 1) * $per_page;

            $where = ['(p.deleted_at IS NULL)'];
            $params = [];

            if ($args['parent_only']) {
                $where[] = "(p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')";
            }

            if (!empty($args['category_path'])) {
                $where[] = "p.global_product_category_path LIKE %s";
                $params[] = '%' . $wpdb->esc_like($args['category_path']) . '%';
            }

            if ($args['tracking_filter'] === 'tracking') {
                $where[] = 'p.global_product_is_tracking = 1';
            } elseif ($args['tracking_filter'] === 'no-tracking') {
                $where[] = 'p.global_product_is_tracking = 0';
            }

            $where_sql = implode(' AND ', $where);
            $count_sql = "SELECT COUNT(*) FROM {$table} p WHERE {$where_sql}";
            $total = (int) $wpdb->get_var(empty($params) ? $count_sql : $wpdb->prepare($count_sql, ...$params));

            $sql = "SELECT p.* FROM {$table} p WHERE {$where_sql} ORDER BY p.global_product_name ASC LIMIT %d OFFSET %d";
            $params[] = $per_page;
            $params[] = $offset;

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
            $items = self::normalize_rows_with_stock($rows, $blog_id);

            return [
                'items' => $items,
                'total' => $total,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => max(1, (int) ceil($total / $per_page)),
            ];
        }

        public static function category_product_maps()
        {
            global $wpdb;

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [
                    'categories_with_products' => [],
                    'category_product_counts' => [],
                    'category_total_counts' => [],
                ];
            }

            $paths = $wpdb->get_col(
                "SELECT global_product_category_path FROM {$table}
                 WHERE (deleted_at IS NULL)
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
                    if ($path === '') continue;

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

            $child_summaries = self::summarize_children_by_parent_skus($parent_skus, $blog_id);
            $rows = [];

            foreach ($products as $product) {
                $sku = trim((string) ($product['global_product_sku'] ?? ''));
                $child_summary = $child_summaries[$sku] ?? ['has_children_hsd' => false, 'stock_qty' => null];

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
            $image = !empty($product['global_product_thumbnail']) ? (string) $product['global_product_thumbnail'] : self::default_image();
            $is_under24 = array_key_exists('is_under_24m', $options) ? (int) $options['is_under_24m'] : (int) ($product['is_under_24m'] ?? self::is_under24_sku($sku));
            $raw_tax = $product['global_product_tax'] ?? null;
            $default_tax = max(0.0, min(100.0, (float) apply_filters('tgs_pos_default_tax_percent', 8.0)));
            $tax = ($raw_tax === null || $raw_tax === '')
                ? $default_tax
                : max(0.0, min(100.0, (float) $raw_tax));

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
                // Chỉ dùng mặc định khi chưa khai; giá trị 0 là thuế suất hợp lệ.
                'tax' => $tax,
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
                'large_unit' => $product['large_unit'] ?? null,
                'large_unit_price' => isset($product['large_unit_price']) ? (float) $product['large_unit_price'] : null,
                'large_unit_ratio' => isset($product['large_unit_ratio']) ? (float) $product['large_unit_ratio'] : null,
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

        private static function hydrate_under24(array $items)
        {
            global $wpdb;

            $missing_skus = [];
            foreach ($items as $item) {
                $sku = trim((string) ($item['global_product_sku'] ?? ''));
                if ($sku === '' || array_key_exists($sku, self::$under24_cache)) {
                    continue;
                }
                $missing_skus[] = $sku;
            }

            $missing_skus = array_values(array_unique($missing_skus));
            if (!empty($missing_skus)) {
                $table = self::milk_under24_table();
                if (self::table_exists($table)) {
                    $placeholders = implode(',', array_fill(0, count($missing_skus), '%s'));
                    $rows = $wpdb->get_col($wpdb->prepare(
                        "SELECT global_product_sku
                         FROM {$table}
                         WHERE global_product_sku IN ({$placeholders})
                           AND (deleted_at IS NULL)",
                        ...$missing_skus
                    )) ?: [];

                    $found_map = [];
                    foreach ($rows as $sku) {
                        $found_map[trim((string) $sku)] = true;
                    }

                    foreach ($missing_skus as $sku) {
                        self::$under24_cache[$sku] = !empty($found_map[$sku]);
                    }
                } else {
                    foreach ($missing_skus as $sku) {
                        self::$under24_cache[$sku] = false;
                    }
                }
            }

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
                "SELECT 1 FROM {$table} WHERE global_product_sku = %s AND (deleted_at IS NULL) LIMIT 1",
                $sku
            ));

            return self::$under24_cache[$sku];
        }

        /**
         * Lấy toàn bộ sản phẩm cha (parent only) cho client-side product DB
         * Chỉ lấy các trường cần thiết cho search + display (ko lấy stock)
         * Cache 60s để tránh load lại DB liên tục
         */
        public static function get_all_products_for_search($blog_id = null)
        {
            global $wpdb;

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [];
            }

            $blog_id = (int) ($blog_id ?: get_current_blog_id());

            // Cache key theo blog
            $cache_key = 'tgs_pos_all_products_' . $blog_id;

            // Check PHP memory cache trước
            $cached = wp_cache_get($cache_key, 'tgs_pos');
            if ($cached !== false) {
                return is_array($cached) ? $cached : [];
            }

            // Query tất cả sản phẩm cha, chỉ lấy các trường cần cho search
            // LEFT JOIN với wp_global_htsoft_stock_convert để lấy ĐVT lớn (convert_to_htsoft > 1, lấy nhỏ nhất)
            $convert_table = $wpdb->base_prefix . 'global_htsoft_stock_convert';
            $has_convert_table = self::table_exists($convert_table);

            if ($has_convert_table) {
                $under24_table = self::milk_under24_table();
                $sql = "SELECT
                            p.global_product_name_id AS id,
                            p.global_product_sku AS sku,
                            p.global_product_barcode_main AS barcode_main,
                            p.global_product_name AS name,
                            p.global_product_price_after_tax AS price,
                            p.global_product_price AS price_before_tax,
                            p.global_product_thumbnail AS image,
                            p.global_product_category_path AS category_path,
                            p.global_product_is_tracking AS is_tracking,
                            CASE WHEN u.global_product_sku IS NOT NULL THEN 1 ELSE 0 END AS is_under_24m,
                            p.global_product_unit AS unit,
                            p.global_product_tax AS tax,
                            c.convert_unit AS large_unit,
                            c.unit_price AS large_unit_price,
                            c.convert_to_htsoft AS large_unit_ratio
                        FROM {$table} p
                        LEFT JOIN {$under24_table} u ON u.global_product_sku = p.global_product_sku
                        LEFT JOIN (
                            SELECT
                                global_product_sku,
                                convert_unit,
                                unit_price,
                                convert_to_htsoft,
                                -- Ưu tiên: ĐVT lớn (ratio>1) nhỏ nhất trước, nếu không có thì ĐVT cơ bản (ratio=1)
                                ROW_NUMBER() OVER (
                                    PARTITION BY global_product_sku
                                    ORDER BY CASE WHEN convert_to_htsoft > 1 THEN 0 ELSE 1 END ASC, convert_to_htsoft ASC
                                ) AS rn
                            FROM {$convert_table}
                            WHERE (is_deleted = 0 OR is_deleted IS NULL)
                              AND unit_price IS NOT NULL
                        ) c ON c.global_product_sku = p.global_product_sku AND c.rn = 1
                        WHERE (p.deleted_at IS NULL)
                          AND p.global_product_sku IS NOT NULL AND TRIM(p.global_product_sku) <> ''
                          AND (p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')
                        ORDER BY p.global_product_name ASC";
            } else {
                $under24_table = self::milk_under24_table();
                $sql = "SELECT
                            p.global_product_name_id AS id,
                            p.global_product_sku AS sku,
                            p.global_product_barcode_main AS barcode_main,
                            p.global_product_name AS name,
                            p.global_product_price_after_tax AS price,
                            p.global_product_price AS price_before_tax,
                            p.global_product_thumbnail AS image,
                            p.global_product_category_path AS category_path,
                            p.global_product_is_tracking AS is_tracking,
                            CASE WHEN u.global_product_sku IS NOT NULL THEN 1 ELSE 0 END AS is_under_24m,
                            p.global_product_unit AS unit,
                            p.global_product_tax AS tax,
                            NULL AS large_unit,
                            NULL AS large_unit_price,
                            NULL AS large_unit_ratio
                        FROM {$table} p
                        LEFT JOIN {$under24_table} u ON u.global_product_sku = p.global_product_sku
                        WHERE (p.deleted_at IS NULL)
                          AND p.global_product_sku IS NOT NULL AND TRIM(p.global_product_sku) <> ''
                          AND (p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')
                        ORDER BY p.global_product_name ASC";
            }

            $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];

            // Chuẩn hóa dữ liệu
            $default_tax = max(0.0, min(100.0, (float) apply_filters('tgs_pos_default_tax_percent', 8.0)));
            $products = array_map(static function ($row) use ($default_tax) {
                $raw_tax = $row['tax'] ?? null;
                $base = [
                    'id' => (int) ($row['id'] ?? 0),
                    'sku' => (string) ($row['sku'] ?? ''),
                    'barcode_main' => (string) ($row['barcode_main'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    'price' => (float) (($row['price'] ?? 0) ?: ($row['price_before_tax'] ?? 0)),
                    'price_before_tax' => (float) ($row['price_before_tax'] ?? 0),
                    'image' => (string) ($row['image'] ?? ''),
                    'category_path' => (string) ($row['category_path'] ?? ''),
                    'is_tracking' => (int) ($row['is_tracking'] ?? 0) === 1,
                    'is_under_24m' => (int) ($row['is_under_24m'] ?? 0),
                    'unit' => (string) ($row['unit'] ?? ''),
                    // NULL/rỗng là chưa khai; số 0 là một thuế suất hợp lệ.
                    'tax' => ($raw_tax === null || $raw_tax === '')
                        ? $default_tax
                        : max(0.0, min(100.0, (float) $raw_tax)),
                ];

                // Thêm thông tin ĐVT lớn nếu có giá từ bảng converter
                if (!empty($row['large_unit']) && !empty($row['large_unit_price'])) {
                    $base['large_unit'] = (string) $row['large_unit'];
                    $base['large_unit_price'] = (float) $row['large_unit_price'];
                    $base['large_unit_ratio'] = (float) ($row['large_unit_ratio'] ?? 1);
                } else {
                    $base['large_unit'] = null;
                    $base['large_unit_price'] = null;
                    $base['large_unit_ratio'] = null;
                }

                return $base;
            }, $rows);

            // Merge tồn kho realtime
            if (class_exists('TGS_POS_Realtime_Inventory')) {
                $inventory = TGS_POS_Realtime_Inventory::get_all_inventory($blog_id);
                foreach ($products as &$product) {
                    $sku = $product['sku'];
                    $product['stock_qty'] = isset($inventory[$sku]) ? (float) $inventory[$sku]['qty'] : 0;
                }
                unset($product);
            } else {
                // Fallback: không có tồn
                foreach ($products as &$product) {
                    $product['stock_qty'] = 0;
                }
                unset($product);
            }

            // Cache 60s trong PHP memory
            wp_cache_set($cache_key, $products, 'tgs_pos', 60);

            return $products;
        }
    }
}

