<?php

if (!defined('ABSPATH')) {
    exit;
}

$pos_material_policy_file = __DIR__ . '/class-tgs-pos-material-policy.php';
if (file_exists($pos_material_policy_file)) {
    require_once $pos_material_policy_file;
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
        private static $stock_context_cache = [];

        public static function product_table()
        {
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ)
            return tgs_catalog_table('product');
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
            // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8b — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ)
            return tgs_catalog_table('cat');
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

        /** Metadata bảng qua tầng cache — không SHOW TABLES trong request thường. */
        public static function table_exists($table)
        {
            $table = (string) $table;
            if ($table === '') {
                return false;
            }

            return TGS_POS_Cache::table_exists($table);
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
                'category_path' => is_array($args['category_path'] ?? null)
                    ? array_values(array_map('strval', $args['category_path']))
                    : trim((string) ($args['category_path'] ?? '')),
                'retail_only' => !empty($args['retail_only']),
                'adjustable_only' => !empty($args['adjustable_only']),
                'retail_skus' => !empty($args['retail_only']) && class_exists('TGS_POS_Material_Policy')
                    ? TGS_POS_Material_Policy::get_allowed_retail_skus()
                    : [],
                'retail_category_path' => !empty($args['retail_only']) && class_exists('TGS_POS_Material_Policy')
                    ? TGS_POS_Material_Policy::get_material_root_paths()
                    : '',
            ];

            // Đổi namespace sau khi sửa bind params của truy vấn tên, tránh lấy
            // lại kết quả rỗng đã cache từ câu SQL cũ.
            return 'tgs_pos_search_rows_v2_' . md5(wp_json_encode($signature));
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

            $has_qty_col = TGS_POS_Cache::column_exists($item_table, 'local_ledger_item_qty');
            self::$stock_context_cache[$blog_id] = [
                'item_table' => $item_table,
                'ledger_table' => $ledger_table,
                'qty_col' => $has_qty_col ? 'li.local_ledger_item_qty' : 'li.quantity',
            ];

            return self::$stock_context_cache[$blog_id];
        }

        /**
         * TỒN theo SKU — CHOKEPOINT chung (màn tìm hàng, refresh barcode, giỏ, con…). Tồn local.
         */
        public static function get_stock_for_skus(array $skus, $blog_id = null, array $args = [])
        {
            return self::get_stock_for_skus_local($skus, $blog_id, $args);
        }

        private static function get_stock_for_skus_local(array $skus, $blog_id = null, array $args = [])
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

                        // Dự kiến = ledger (kể cả chưa duyệt) + chuyển kho global (không còn ghi local_ledger)
                        $projected_raw = class_exists('TGS_Global_Transfer') ? TGS_Global_Transfer::net($blog_id, $skus) : [];
                        foreach ($projected_rows as $row) {
                            $sku = trim((string) ($row['sku'] ?? ''));
                            if ($sku === '' || !isset($stock_map[$sku])) {
                                continue;
                            }
                            $projected_raw[$sku] = ($projected_raw[$sku] ?? 0) + (float) ($row['qty'] ?? 0);
                        }
                        foreach ($projected_raw as $sku => $qty) {
                            if (isset($stock_map[$sku])) {
                                $stock_map[$sku]['projected_stock'] = max(0, (float) $qty);
                            }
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

            // Cộng chuyển kho global (không còn ghi local_ledger) vào cả tồn thực và tồn dự kiến
            $gt_net = class_exists('TGS_Global_Transfer') ? TGS_Global_Transfer::net($blog_id, $skus) : [];
            $actual_raw = $gt_net;
            foreach ($actual_rows as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                if ($sku === '' || !isset($stock_map[$sku])) {
                    continue;
                }
                $actual_raw[$sku] = ($actual_raw[$sku] ?? 0) + (float) ($row['qty'] ?? 0);
            }
            foreach ($actual_raw as $sku => $qty) {
                if (isset($stock_map[$sku])) {
                    $stock_map[$sku]['actual_stock'] = max(0, (float) $qty);
                }
            }

            $projected_raw = $include_projected ? $gt_net : [];
            foreach ($projected_rows as $row) {
                $sku = trim((string) ($row['sku'] ?? ''));
                if ($sku === '' || !isset($stock_map[$sku])) {
                    continue;
                }
                $projected_raw[$sku] = ($projected_raw[$sku] ?? 0) + (float) ($row['qty'] ?? 0);
            }
            foreach ($projected_raw as $sku => $qty) {
                if (isset($stock_map[$sku])) {
                    $stock_map[$sku]['projected_stock'] = max(0, (float) $qty);
                }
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

            // get_stock_for_skus() ĐÃ phủ tồn HTsoft (chokepoint) — không phủ lại ở đây.
            $stock_map = self::get_stock_for_skus($skus, $blog_id, [
                'include_projected' => $include_projected,
            ]);

            // Giá + ĐVT bán chính theo BẢNG GIÁ của website (không dùng giá global)
            $pricing_map = class_exists('TGS_POS_Price_List')
                ? TGS_POS_Price_List::pricing_for_skus($skus, $blog_id)
                : [];

            $items = [];

            foreach ($rows as $row) {
                $sku = (string) ($row['global_product_sku'] ?? '');
                $stock = $stock_map[$sku] ?? ['actual_stock' => 0, 'projected_stock' => 0, 'pending_stock_delta' => 0];

                $row['actual_stock'] = $stock['actual_stock'];
                $row['projected_stock'] = $stock['projected_stock'];
                $row['pending_stock_delta'] = $stock['pending_stock_delta'];

                $price = $pricing_map[$sku] ?? null;
                $row['price_list_price'] = $price ? (float) $price['price'] : 0.0;
                $row['price_list_has_price'] = $price ? (bool) $price['has_price'] : false;
                $row['large_unit'] = ($price && $price['sale_unit'] !== null) ? (string) $price['sale_unit'] : null;
                $row['large_unit_price'] = ($price && $price['sale_unit_price'] !== null)
                    ? (float) $price['sale_unit_price'] : null;
                $row['large_unit_ratio'] = ($price && $price['sale_unit_ratio'] !== null)
                    ? (float) $price['sale_unit_ratio'] : null;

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
                'category_path' => $args['category_path'] ?? '',
                'retail_only' => !empty($args['retail_only']),
                'adjustable_only' => !empty($args['adjustable_only']),
            ]);
            $rows = self::get_cached_search_rows($cache_key);

            // Nếu có cache, skip query
            if ($rows !== null) {
                if (!empty($args['retail_only']) && class_exists('TGS_POS_Material_Policy')) {
                    $rows = TGS_POS_Material_Policy::filter_retail_rows(is_array($rows) ? $rows : []);
                }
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

            if (!empty($args['category_path']) && class_exists('TGS_POS_Material_Policy')) {
                $category_filter = TGS_POS_Material_Policy::category_match_sql(
                    'p.global_product_category_path',
                    $args['category_path']
                );
                $where[] = $category_filter['sql'];
                $params = array_merge($params, $category_filter['params']);
            }

            if (!empty($args['retail_only']) && class_exists('TGS_POS_Material_Policy')) {
                $visibility_filter = TGS_POS_Material_Policy::retail_visibility_sql(
                    'p.global_product_category_path',
                    'p.global_product_sku'
                );
                $where[] = $visibility_filter['sql'];
                $params = array_merge($params, $visibility_filter['params']);
            }

            if (!empty($args['adjustable_only']) && class_exists('TGS_POS_Material_Policy')) {
                // Xuất điều chỉnh: đúng luật HTsoft sp_InsertDIEUCHINHCT (MHTID=5 hoặc BIT1=1).
                $where[] = TGS_POS_Material_Policy::adjustable_sql('p');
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
                    $name_params = [];
                    foreach ($tokens as $token) {
                        $name_parts[] = 'p.global_product_name LIKE %s';
                        $name_params[] = '%' . $wpdb->esc_like($token) . '%';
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
                        $name_params[] = $phrase_like;
                    }

                    $where[] = '(' . implode(' OR ', $search_sql) . ')';
                    // Các placeholder của bộ lọc danh mục nằm trước phần search
                    // trong WHERE, nên giữ nguyên params hiện có rồi mới nối
                    // barcode/SKU và token tên. Nếu đảo thứ tự, từ khóa sẽ bị
                    // dùng để bind vào điều kiện category và trả về rỗng.
                    $params = array_merge($params, $search_params, $name_params);
                }
            }

            $where_sql = implode(' AND ', $where);

            // Giá + ĐVT bán chính được lấy riêng qua TGS_POS_Price_List (theo bảng
            // giá của website) → câu này chỉ cần lấy thông tin sản phẩm.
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

        /**
         * Bản gộp của get_product(..., 'id') — tra nhiều sản phẩm bằng MỘT query.
         *
         * Dùng khi phải tra cả rổ id một lúc (VD: chuẩn hoá danh sách quà tặng
         * của khuyến mãi). Gọi get_product() từng cái thì mỗi cái là một lượt
         * query sản phẩm + query tồn + query bảng giá.
         *
         * @return array map global_product_name_id => row đã có tồn & giá
         */
        public static function get_products_by_ids(array $ids, $blog_id = null)
        {
            global $wpdb;

            $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static function ($id) {
                return $id > 0;
            })));

            if (empty($ids)) {
                return [];
            }

            $table = self::product_table();
            if (!self::table_exists($table)) {
                return [];
            }

            $blog_id = $blog_id ?: get_current_blog_id();
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $sql = "SELECT * FROM {$table} WHERE global_product_name_id IN ({$placeholders}) AND (deleted_at IS NULL)";

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$ids), ARRAY_A) ?: [];
            $items = self::normalize_rows_with_stock($rows, $blog_id);

            $map = [];
            foreach ($items as $item) {
                $id = (int) ($item['global_product_name_id'] ?? 0);
                if ($id > 0) {
                    $map[$id] = $item;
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
                'retail_only' => false,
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
                if (class_exists('TGS_POS_Material_Policy')) {
                    $category_filter = TGS_POS_Material_Policy::category_match_sql(
                        'p.global_product_category_path',
                        $args['category_path']
                    );
                    $where[] = $category_filter['sql'];
                    $params = array_merge($params, $category_filter['params']);
                } else {
                    $where[] = "p.global_product_category_path LIKE %s";
                    $params[] = '%' . $wpdb->esc_like($args['category_path']) . '%';
                }
            }

            if (!empty($args['retail_only']) && class_exists('TGS_POS_Material_Policy')) {
                $visibility_filter = TGS_POS_Material_Policy::retail_visibility_sql(
                    'p.global_product_category_path',
                    'p.global_product_sku'
                );
                $where[] = $visibility_filter['sql'];
                $params = array_merge($params, $visibility_filter['params']);
            }

            if (!empty($args['adjustable_only']) && class_exists('TGS_POS_Material_Policy')) {
                // Xuất điều chỉnh: đúng luật HTsoft sp_InsertDIEUCHINHCT (MHTID=5 hoặc BIT1=1).
                $where[] = TGS_POS_Material_Policy::adjustable_sql('p');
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

            // ── GIÁ: chỉ lấy từ bảng giá của website ───────────────────────────
            // Tuyệt đối KHÔNG dùng global_product_price / _after_tax nữa.
            // SKU nào bảng giá chưa khai ⇒ giá 0 (POS hiển thị trống).
            if (array_key_exists('price_list_price', $product)) {
                $price_after_tax = (float) $product['price_list_price'];
                $has_list_price  = !empty($product['price_list_has_price']);
            } else {
                $pricing = ($sku !== '' && class_exists('TGS_POS_Price_List'))
                    ? TGS_POS_Price_List::pricing_for_sku($sku)
                    : null;
                $price_after_tax = $pricing ? (float) $pricing['price'] : 0.0;
                $has_list_price  = $pricing ? (bool) $pricing['has_price'] : false;

                if ($pricing && !array_key_exists('large_unit', $product)) {
                    $product['large_unit'] = $pricing['sale_unit'];
                    $product['large_unit_price'] = $pricing['sale_unit_price'];
                    $product['large_unit_ratio'] = $pricing['sale_unit_ratio'];
                }
            }

            $stock = array_key_exists('stock_qty', $options) && $options['stock_qty'] !== null
                ? $options['stock_qty']
                : self::actual_stock($product);
            $stock = self::normalize_quantity(max(0, (float) $stock));
            $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
            $image = !empty($product['global_product_thumbnail']) ? (string) $product['global_product_thumbnail'] : self::default_image();
            $is_under24 = array_key_exists('is_under_24m', $options) ? (int) $options['is_under_24m'] : (int) ($product['is_under_24m'] ?? self::is_under24_sku($sku));
            /*
             * ─── THUẾ SUẤT CHỈ LẤY TỪ CATALOG, KHÔNG CÓ MẶC ĐỊNH ────────────
             *
             * Trước đây mã chưa khai `global_product_tax` được lặng lẽ gán 8%.
             * Thuế suất theo TỪNG MÃ HÀNG (dữ liệu thật đã có 8% · 0% · chưa
             * khai), nên đoán 8% là ghi số sai vào phiếu và vào dữ liệu kê khai
             * mà không ai biết.
             *
             * Nay: chưa khai ⇒ đánh dấu `tax_missing`, POS cảnh báo và CHẶN
             * không cho ra đơn cho tới khi quản trị khai thuế suất cho mã đó.
             * Số 0 vẫn là một thuế suất hợp lệ (hàng miễn thuế), khác hẳn
             * "chưa khai".
             */
            $raw_tax = $product['global_product_tax'] ?? null;
            $tax_missing = ($raw_tax === null || $raw_tax === '');
            $tax = $tax_missing ? 0.0 : max(0.0, min(100.0, (float) $raw_tax));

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
                // Co "Hang chinh" (MATHANG.MAINITEM) keo tu HTsoft (read-only ben minh).
                'is_main' => (int) ($product['global_product_is_main'] ?? 0),
                // Loại mặt hàng HTsoft: 5 = chỉ nhập, không bán; BIT1=1 = được xuất điều chỉnh.
                'htsoft_type' => (int) ($product['global_product_htsoft_type'] ?? 0),
                // Ô Biến thể + định danh bất biến (TGS_Item_Variant): JS tách hàng Nội bộ theo variant, không theo đuôi mã.
                'variant' => (string) (($product['global_product_variant'] ?? '') ?: 'normal'),
                'item_id' => ($product['global_product_item_id'] ?? '') ?: null,
                'send_tax' => TGS_Item_Variant::sends_tax($sku) ? 1 : 0,
                'htsoft_bit1' => (int) ($product['global_product_htsoft_bit1'] ?? 0),
                'barcode_main' => (string) ($product['global_product_barcode_main'] ?? ''),
                'price' => $price_after_tax,
                'price_before_tax' => $tax > 0
                    ? round($price_after_tax / (1 + $tax / 100), 4)
                    : $price_after_tax,
                'has_price' => $has_list_price,
                // 0 là thuế suất hợp lệ; `tax_missing` mới là "chưa khai".
                'tax' => $tax,
                'tax_missing' => $tax_missing ? 1 : 0,
                /*
                 * KCT (không chịu thuế) là trạng thái RIÊNG, không phải mức 0%.
                 * Hàng KCT cũng lưu tax = 0 nên thiếu cờ này thì hoá đơn điện tử
                 * kê khai nhầm thành "thuế suất 0%".
                 * Xem tgs_shop_management/docs/quan-ly-thue-suat.md
                 */
                'is_kct' => (int) ($product['global_product_is_kct'] ?? 0),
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

        /**
         * Lọc ra những SKU thuộc nhóm SỮA DƯỚI 24 THÁNG (wp_global_milk_under24m).
         *
         * Bản gộp của is_under24_sku(): hỏi một lượt cho cả giỏ hàng thay vì
         * từng mã một. Dùng lúc chốt đơn — chỗ đó phải quyết định ngay dòng nào
         * là quà đi kèm sữa dưới 24 tháng để đánh dấu không gửi thuế.
         *
         * @return array map [sku => true] cho những mã thuộc nhóm này
         */
        public static function find_under24_skus(array $skus)
        {
            global $wpdb;

            $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
                return trim((string) $sku);
            }, $skus))));
            if (empty($skus)) {
                return [];
            }

            $found = [];
            $missing = [];
            foreach ($skus as $sku) {
                if (array_key_exists($sku, self::$under24_cache)) {
                    if (self::$under24_cache[$sku]) {
                        $found[$sku] = true;
                    }
                } else {
                    $missing[] = $sku;
                }
            }

            if (empty($missing)) {
                return $found;
            }

            $table = self::milk_under24_table();
            if (!self::table_exists($table)) {
                foreach ($missing as $sku) {
                    self::$under24_cache[$sku] = false;
                }
                return $found;
            }

            $placeholders = implode(',', array_fill(0, count($missing), '%s'));
            $rows = $wpdb->get_col($wpdb->prepare(
                "SELECT global_product_sku FROM {$table}
                 WHERE global_product_sku IN ({$placeholders}) AND (deleted_at IS NULL)",
                ...$missing
            )) ?: [];

            $hit = [];
            foreach ($rows as $sku) {
                $hit[trim((string) $sku)] = true;
            }
            foreach ($missing as $sku) {
                self::$under24_cache[$sku] = isset($hit[$sku]);
                if (isset($hit[$sku])) {
                    $found[$sku] = true;
                }
            }

            return $found;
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
            $policy_key = class_exists('TGS_POS_Material_Policy')
                && method_exists('TGS_POS_Material_Policy', 'get_effective_settings_cache_key')
                ? TGS_POS_Material_Policy::get_effective_settings_cache_key()
                : 'default';
            // v7: gộp cờ HTsoft (htsoft_type/bit1) + lọc mã theo mọi giao dịch của website.
            // v8: thêm variant + item_id (mã số cha – con, docs/ma-hang-so-va-bien-the.md ở tgs_shop_management).
            // v9: thêm send_tax (ô Gửi lên thuế).
            $cache_key = 'tgs_pos_all_products_v9_' . $blog_id . '_' . $policy_key;

            // Check PHP memory cache trước
            $cached = wp_cache_get($cache_key, 'tgs_pos');
            if ($cached !== false) {
                $cached = is_array($cached) ? $cached : [];
                return class_exists('TGS_POS_Material_Policy')
                    ? TGS_POS_Material_Policy::filter_retail_rows($cached)
                    : $cached;
            }

            // ── B1: Lấy danh sách MÃ HÀNG THỰC SỰ CÓ Ở WEBSITE NÀY ────────────
            //
            // Trước đây nạp TOÀN BỘ ~20k sản phẩm của bảng global — phần lớn là
            // hàng shop này chưa từng nhập/xuất/điều chỉnh ⇒ dữ liệu thừa, tải chậm.
            // Nay gom mã hàng từ mọi giao dịch của website rồi mới
            // JOIN sang bảng sản phẩm global để lấy tên/barcode/ảnh… Trạng thái
            // duyệt và xóa mềm của phiếu/item không dùng để loại SKU khỏi tìm kiếm;
            // các trạng thái này chỉ ảnh hưởng phép tính tồn kho.
            $ledger_item_table = $wpdb->get_blog_prefix($blog_id) . 'local_ledger_item';
            $under24_table     = self::milk_under24_table();
            $has_ledger        = self::table_exists($ledger_item_table);

            $select_cols = "p.global_product_name_id AS id,
                            p.global_product_sku AS sku,
                            p.global_product_barcode_main AS barcode_main,
                            p.global_product_name AS name,
                            p.global_product_thumbnail AS image,
                            p.global_product_category_path AS category_path,
                            p.global_product_is_tracking AS is_tracking,
                            CASE WHEN u.global_product_sku IS NOT NULL THEN 1 ELSE 0 END AS is_under_24m,
                            p.global_product_unit AS unit,
                            p.global_product_tax AS tax,
                            p.global_product_is_kct AS is_kct,
                            p.global_product_is_main AS is_main,
                            p.global_product_variant AS variant,
                            p.global_product_item_id AS item_id";
            if (class_exists('TGS_POS_Material_Policy')) {
                // Loại mặt hàng HTsoft (MHTID/BIT1) → cột "Ghi chú" + chặn thêm giỏ mã cấm bán.
                $select_cols .= ', ' . TGS_POS_Material_Policy::htsoft_select_sql('p');
            }

            if ($has_ledger) {
                // Mã nhận / gửi qua chuyển kho global (không còn dòng local_ledger_item) cũng là mã của website.
                $gt_skus = class_exists('TGS_Global_Transfer')
                    ? "UNION SELECT gt.sku FROM (" . TGS_Global_Transfer::movements_sql($blog_id) . ") gt WHERE gt.sku IS NOT NULL AND TRIM(gt.sku) <> ''"
                    : '';
                $sql = "SELECT {$select_cols}
                        FROM (
                            SELECT local_product_sku AS sku
                            FROM {$ledger_item_table}
                            WHERE local_product_sku IS NOT NULL
                              AND TRIM(local_product_sku) <> ''
                            GROUP BY local_product_sku
                            {$gt_skus}
                        ) s
                        INNER JOIN {$table} p ON p.global_product_sku = s.sku
                        LEFT JOIN {$under24_table} u ON u.global_product_sku = p.global_product_sku
                        WHERE (p.deleted_at IS NULL)
                          AND (p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')
                        ORDER BY p.global_product_name ASC";
            } else {
                // Không có bảng phiếu (site mới tinh) → giữ hành vi cũ để không trắng POS
                $sql = "SELECT {$select_cols}
                        FROM {$table} p
                        LEFT JOIN {$under24_table} u ON u.global_product_sku = p.global_product_sku
                        WHERE (p.deleted_at IS NULL)
                          AND p.global_product_sku IS NOT NULL AND TRIM(p.global_product_sku) <> ''
                          AND (p.global_product_parent_sku IS NULL OR p.global_product_parent_sku = '')
                        ORDER BY p.global_product_name ASC";
            }

            $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];

            // Lọc trước khi chuẩn hóa/cache để search trong RAM không bao giờ
            // thấy vật tư chưa được cho phép bán lẻ.
            if (class_exists('TGS_POS_Material_Policy')) {
                $rows = TGS_POS_Material_Policy::filter_retail_rows($rows);
            }

            // ── B2: Giá LẤY HOÀN TOÀN TỪ BẢNG GIÁ của website này ─────────────
            // Không dùng global_product_price / _after_tax nữa. SKU nào bảng giá
            // không khai ⇒ để giá 0 (trống) chứ không mượn giá bảng global.
            $skus = array_values(array_filter(array_map(static function ($row) {
                return (string) ($row['sku'] ?? '');
            }, $rows)));

            $pricing = class_exists('TGS_POS_Price_List')
                ? TGS_POS_Price_List::pricing_for_skus($skus, $blog_id)
                : [];
            // Ô Gửi lên thuế của cả danh sách: 1 lượt truy vấn.
            TGS_Item_Variant::prime($skus);

            // Chuẩn hóa dữ liệu
            $products = array_map(static function ($row) use ($pricing) {
                $raw_tax = $row['tax'] ?? null;
                $sku     = (string) ($row['sku'] ?? '');
                $price   = $pricing[$sku] ?? null;

                /*
                 * Thuế suất chỉ lấy từ `global_product_tax`. KHÔNG có mặc định
                 * 8%: mã chưa khai bị đánh dấu để POS chặn ra đơn — xem chú
                 * thích dài ở product_to_pos().
                 */
                $tax_missing = ($raw_tax === null || $raw_tax === '');
                $tax = $tax_missing ? 0.0 : max(0.0, min(100.0, (float) $raw_tax));

                $base_price = $price ? (float) $price['price'] : 0.0;

                $base = [
                    'id' => (int) ($row['id'] ?? 0),
                    'sku' => $sku,
                    'barcode_main' => (string) ($row['barcode_main'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    // Giá 1 ĐVT nhỏ nhất theo bảng giá (đã gồm thuế như cấu hình)
                    'price' => $base_price,
                    'price_before_tax' => $tax > 0 ? round($base_price / (1 + $tax / 100), 4) : $base_price,
                    'image' => (string) ($row['image'] ?? ''),
                    'category_path' => (string) ($row['category_path'] ?? ''),
                    'is_tracking' => (int) ($row['is_tracking'] ?? 0) === 1,
                    'is_under_24m' => (int) ($row['is_under_24m'] ?? 0),
                    'unit' => (string) ($row['unit'] ?? ''),
                    // NULL/rỗng là chưa khai; số 0 là một thuế suất hợp lệ.
                    'tax' => $tax,
                    'tax_missing' => $tax_missing ? 1 : 0,
                    // KCT khác mức 0% — xem tgs_shop_management/docs/quan-ly-thue-suat.md
                    'is_kct' => (int) ($row['is_kct'] ?? 0),
                    // Co "Hang chinh" (MATHANG.MAINITEM) keo tu HTsoft: 1 -> uu tien bang gia cong ty.
                    'is_main' => (int) ($row['is_main'] ?? 0),
                    'htsoft_type' => (int) ($row['htsoft_type'] ?? 0),
                    'variant' => (string) (($row['variant'] ?? '') ?: 'normal'),
                    'item_id' => ($row['item_id'] ?? '') ?: null,
                    'send_tax' => TGS_Item_Variant::sends_tax((string) ($row['sku'] ?? '')) ? 1 : 0,
                    'htsoft_bit1' => (int) ($row['htsoft_bit1'] ?? 0),
                    'has_price' => $price ? (bool) $price['has_price'] : false,
                ];

                // ĐVT bán chính (is_default_unit) — POS ưu tiên hiển thị & thêm giỏ
                if ($price && $price['sale_unit'] !== null) {
                    $base['large_unit'] = (string) $price['sale_unit'];
                    $base['large_unit_price'] = $price['sale_unit_price'] !== null
                        ? (float) $price['sale_unit_price'] : null;
                    $base['large_unit_ratio'] = (float) $price['sale_unit_ratio'];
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
