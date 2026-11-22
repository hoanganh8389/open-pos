<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Policy for products in the "Vật tư bán hàng" category.
 *
 * The category relation is stored as one or more category paths in the global
 * product table. The catalog remains global, while the category/allow-list
 * policy is resolved from the current site or its nearest configured parent.
 */
if (!class_exists('TGS_POS_Material_Policy')) {
    final class TGS_POS_Material_Policy
    {
        const MATERIAL_CATEGORY_NAME = 'Vật tư bán hàng';
        const DEFAULT_RETAIL_SKUS = ['VTTV01008', 'VTTV01009', 'VTTV01010', '19100307', '19100306'];
        const LEGACY_DEFAULT_RETAIL_SKUS = [
            'VTTB01004', 'VTTB01005', 'VTTB01006', 'VTTB01007',
            'VTTV01008', 'VTTV01009', 'VTTV01010',
        ];
        const RETAIL_SKUS_OPTION = 'tgs_pos_material_retail_skus';
        const BLOCK_CATEGORY_OPTION = 'tgs_pos_material_block_category';

        private static $root_path_loaded = false;
        private static $root_path = '';
        private static $root_paths = [];
        private static $allowed_skus = null;
        private static $effective_settings_loaded = false;
        private static $effective_settings = null;
        private static $hierarchy_loaded = false;
        private static $hierarchy = [];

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

            self::$root_path_loaded = true;
            $table = self::category_table();
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                return [];
            }

            $effective = self::get_effective_material_settings();
            $configured = $effective['category_option'] ?? [];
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
                   AND global_product_cat_name = %s
                 ORDER BY CHAR_LENGTH(global_product_cat_path) ASC
                 LIMIT 1",
                $name
                )));
                if ($default_path !== '') {
                    self::$root_paths[] = $default_path;
                }
            }
            self::$root_path = self::$root_paths[0] ?? '';

            return self::$root_paths;
        }

        public static function clear_category_cache()
        {
            self::$root_path_loaded = false;
            self::$root_path = '';
            self::$root_paths = [];
            self::$effective_settings_loaded = false;
            self::$effective_settings = null;
            self::$hierarchy_loaded = false;
            self::$hierarchy = [];
        }

        public static function get_block_category_option()
        {
            $effective = self::get_effective_material_settings();
            $configured = $effective['category_option'] ?? [];
            return is_array($configured) ? $configured : [];
        }

        public static function get_allowed_retail_skus()
        {
            if (self::$allowed_skus !== null) {
                return self::$allowed_skus;
            }

            $effective = self::get_effective_material_settings();
            $raw = $effective['retail_skus'] ?? [];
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

        /**
         * Resolve the material policy from the nearest configured site in the
         * multisite branch tree. A child may override its parent by saving its
         * own setting; otherwise the first configured ancestor is inherited.
         *
         * The hierarchy plugin stores [blog_id => parent_blog_id] in the
         * network option tgs_multisite_hierarchy_data. For installations that
         * have not populated that option yet, a subdomain fallback is used.
         */
        public static function get_effective_material_settings()
        {
            if (self::$effective_settings_loaded
                && is_array(self::$effective_settings)
                && (int) (self::$effective_settings['current_blog_id'] ?? 0) === (int) get_current_blog_id()) {
                return self::$effective_settings;
            }

            $current_blog_id = (int) get_current_blog_id();
            $chain = self::get_setting_scope_chain($current_blog_id);
            $source_blog_id = 0;
            $category_option = [];
            $retail_skus = null;
            $category_source_blog_id = 0;
            $sku_source_blog_id = 0;

            foreach ($chain as $blog_id) {
                $category = null;
                $skus = null;
                $switched = ((int) get_current_blog_id() !== (int) $blog_id);
                if ($switched) {
                    TGS_POS_Site::switch_to((int) $blog_id);
                }

                $category = get_option(self::BLOCK_CATEGORY_OPTION, null);
                $skus = get_option(self::RETAIL_SKUS_OPTION, null);

                if ($switched) {
                    TGS_POS_Site::restore();
                }

                // Resolve the two parts independently. Older child sites can
                // have only a SKU option; that must not hide a valid category
                // selected at the parent site.
                if ($category_source_blog_id === 0 && is_array($category) && !empty($category)) {
                    $category_source_blog_id = (int) $blog_id;
                    $category_option = $category;
                }
                if ($sku_source_blog_id === 0 && $skus !== null) {
                    $sku_source_blog_id = (int) $blog_id;
                    $retail_skus = self::migrate_legacy_default_skus($skus);
                    if ($retail_skus === self::DEFAULT_RETAIL_SKUS) {
                        // Persist the migration so a deployment receives the
                        // new defaults even after the runtime cache expires.
                        $switched = ((int) get_current_blog_id() !== (int) $blog_id);
                        if ($switched) {
                            TGS_POS_Site::switch_to((int) $blog_id);
                        }
                        update_option(self::RETAIL_SKUS_OPTION, $retail_skus);
                        if ($switched) {
                            TGS_POS_Site::restore();
                        }
                    }
                }
                if ($category_source_blog_id > 0 && $sku_source_blog_id > 0) {
                    break;
                }
            }

            if ($retail_skus === null) {
                $retail_skus = self::DEFAULT_RETAIL_SKUS;
            }
            $retail_skus = self::migrate_legacy_default_skus($retail_skus);
            $source_blog_id = $category_source_blog_id ?: $sku_source_blog_id;
            if ($category_source_blog_id === 0 && $sku_source_blog_id === 0) {
                $source_blog_id = 0;
            }

            self::$effective_settings = [
                'current_blog_id' => $current_blog_id,
                'source_blog_id' => $source_blog_id,
                'inherited' => $source_blog_id > 0 && $source_blog_id !== $current_blog_id,
                'category_option' => $category_option,
                'retail_skus' => $retail_skus,
                'scope_chain' => $chain,
            ];
            self::$effective_settings_loaded = true;

            return self::$effective_settings;
        }

        private static function migrate_legacy_default_skus($raw)
        {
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
            $skus = array_keys($skus);

            // Existing hosting databases may contain the previous defaults.
            // Convert only a list made entirely from those legacy codes; any
            // custom SKU keeps the site's explicit configuration untouched.
            if (!empty($skus) && empty(array_diff($skus, self::LEGACY_DEFAULT_RETAIL_SKUS))) {
                return self::DEFAULT_RETAIL_SKUS;
            }

            return $skus;
        }

        public static function get_effective_settings_cache_key()
        {
            $settings = self::get_effective_material_settings();
            return md5((string) wp_json_encode([
                'source_blog_id' => (int) ($settings['source_blog_id'] ?? 0),
                'category_option' => $settings['category_option'] ?? [],
                'retail_skus' => $settings['retail_skus'] ?? [],
            ]));
        }

        private static function get_setting_scope_chain($blog_id)
        {
            $blog_id = (int) $blog_id;
            if ($blog_id <= 0) {
                return [];
            }

            $chain = [];
            $seen = [];
            $current = $blog_id;
            while ($current > 0 && !isset($seen[$current])) {
                $seen[$current] = true;
                $chain[] = $current;
                $parent = self::get_parent_blog_id($current);
                if ($parent <= 0 || isset($seen[$parent])) {
                    break;
                }
                $current = $parent;
            }

            return $chain;
        }

        private static function load_hierarchy()
        {
            if (self::$hierarchy_loaded) {
                return self::$hierarchy;
            }

            $raw = get_site_option('tgs_multisite_hierarchy_data', []);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : [];
            }

            $map = is_array($raw) && isset($raw['hierarchy']) && is_array($raw['hierarchy'])
                ? $raw['hierarchy']
                : [];
            self::$hierarchy = [];
            foreach ($map as $child => $parent) {
                $child = (int) $child;
                $parent = ($parent === null || $parent === '' || (int) $parent <= 0) ? 0 : (int) $parent;
                if ($child > 0) {
                    self::$hierarchy[$child] = $parent;
                }
            }
            self::$hierarchy_loaded = true;

            return self::$hierarchy;
        }

        private static function get_parent_blog_id($blog_id)
        {
            $blog_id = (int) $blog_id;
            $hierarchy = self::load_hierarchy();
            if (array_key_exists($blog_id, $hierarchy)) {
                return (int) $hierarchy[$blog_id];
            }

            // Fallback for a plain subdomain network without hierarchy data.
            if (!is_multisite()) {
                return 0;
            }
            $current = TGS_POS_Site::details($blog_id);
            if (!$current) {
                return 0;
            }

            $current_domain = strtolower(rtrim((string) $current->domain, '.'));
            if ($current_domain === '') {
                return 0;
            }

            $best_id = 0;
            $best_length = -1;
            $sites = TGS_POS_Site::sites([
                'number' => 2000,
                'fields' => 'all',
                'archived' => 0,
                'deleted' => 0,
                'spam' => 0,
            ]);
            foreach ((array) $sites as $site) {
                $candidate_id = (int) ($site->blog_id ?? 0);
                if ($candidate_id <= 0 || $candidate_id === $blog_id) {
                    continue;
                }
                $candidate_domain = strtolower(rtrim((string) ($site->domain ?? ''), '.'));
                if ($candidate_domain === '' || $candidate_domain === $current_domain) {
                    continue;
                }
                if (substr($current_domain, -strlen('.' . $candidate_domain)) !== '.' . $candidate_domain) {
                    continue;
                }
                if (strlen($candidate_domain) > $best_length) {
                    $best_id = $candidate_id;
                    $best_length = strlen($candidate_domain);
                }
            }

            return $best_id;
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

        /* ─────────────────────────────────────────────────────────────────
         * LUẬT HTsoft (chuẩn, thay cho lọc theo nhóm "Vật tư bán hàng"):
         *  - Cấm bán: MATHANG.MHTID = 5 (sp_InsertBANCTHOADON "hệ thống quy định không được bán").
         *  - Được xuất điều chỉnh: MHTID = 5 HOẶC BIT1 = 1 (sp_InsertDIEUCHINHCT).
         * Mirror ở cột global_product_htsoft_type / global_product_htsoft_bit1 (tgs_htsoft_pull kéo về).
         * ───────────────────────────────────────────────────────────────── */
        const HTSOFT_TYPE_NO_SALE = 5;

        private static $has_htsoft_columns = null;
        private static $htsoft_flags_cache = [];

        /** Bảng global đã có cột mirror HTsoft chưa (migration shop_management 1.1.53). */
        public static function has_htsoft_columns()
        {
            if (self::$has_htsoft_columns === null) {
                global $wpdb;
                $table = self::product_table();
                self::$has_htsoft_columns = !empty($wpdb->get_results($wpdb->prepare(
                    "SHOW COLUMNS FROM `{$table}` LIKE %s",
                    'global_product_htsoft_type'
                )));
            }
            return self::$has_htsoft_columns;
        }

        /** Biểu thức SELECT an toàn khi chưa migrate (trả 0). */
        public static function htsoft_select_sql($alias = 'p')
        {
            return self::has_htsoft_columns()
                ? "{$alias}.global_product_htsoft_type AS htsoft_type, {$alias}.global_product_htsoft_bit1 AS htsoft_bit1"
                : '0 AS htsoft_type, 0 AS htsoft_bit1';
        }

        /** WHERE: chỉ mã được xuất điều chỉnh theo HTsoft. */
        public static function adjustable_sql($alias = 'p')
        {
            if (!self::has_htsoft_columns()) {
                return '0 = 1';
            }
            return "({$alias}.global_product_htsoft_type = " . self::HTSOFT_TYPE_NO_SALE
                . " OR {$alias}.global_product_htsoft_bit1 = 1)";
        }

        /** @return array sku => ['type'=>int,'bit1'=>int] */
        public static function htsoft_flags_for_skus(array $skus)
        {
            global $wpdb;
            $skus = array_values(array_unique(array_filter(array_map(static function ($s) {
                return trim((string) $s);
            }, $skus))));
            $missing = array_values(array_filter($skus, static function ($s) {
                return !isset(self::$htsoft_flags_cache[$s]);
            }));
            if (!empty($missing) && self::has_htsoft_columns()) {
                $table = self::product_table();
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT global_product_sku AS sku, global_product_htsoft_type AS t, global_product_htsoft_bit1 AS b
                     FROM {$table}
                     WHERE global_product_sku IN (" . implode(',', array_fill(0, count($missing), '%s')) . ')',
                    ...$missing
                ), ARRAY_A) ?: [];
                foreach ($rows as $r) {
                    self::$htsoft_flags_cache[(string) $r['sku']] = ['type' => (int) $r['t'], 'bit1' => (int) $r['b']];
                }
            }
            $out = [];
            foreach ($skus as $s) {
                $out[$s] = self::$htsoft_flags_cache[$s] ?? ['type' => 0, 'bit1' => 0];
            }
            return $out;
        }

        private static function product_flags($product)
        {
            if (is_object($product)) {
                $product = get_object_vars($product);
            }
            if (!is_array($product)) {
                return ['type' => 0, 'bit1' => 0];
            }
            foreach ([['htsoft_type', 'htsoft_bit1'], ['global_product_htsoft_type', 'global_product_htsoft_bit1']] as $k) {
                if (array_key_exists($k[0], $product)) {
                    return ['type' => (int) $product[$k[0]], 'bit1' => (int) ($product[$k[1]] ?? 0)];
                }
            }
            $sku = trim((string) ($product['global_product_sku'] ?? $product['sku'] ?? ''));
            if ($sku === '') {
                return ['type' => 0, 'bit1' => 0];
            }
            return self::htsoft_flags_for_skus([$sku])[$sku];
        }

        public static function is_no_sale_product($product)
        {
            return self::product_flags($product)['type'] === self::HTSOFT_TYPE_NO_SALE;
        }

        public static function is_adjustable_product($product)
        {
            $f = self::product_flags($product);
            return $f['type'] === self::HTSOFT_TYPE_NO_SALE || $f['bit1'] === 1;
        }

        public static function is_retail_sellable_product($product)
        {
            return !self::is_no_sale_product($product);
        }

        /**
         * Trước đây ẩn vật tư khỏi tìm kiếm bán lẻ. Nay KHÔNG ẩn nữa: tìm kiếm hiện
         * đủ, mã cấm bán có cột "Ghi chú" và bị chặn khi thêm giỏ / thanh toán.
         */
        public static function filter_retail_rows(array $rows)
        {
            return $rows;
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
            // Không lọc tìm kiếm bán lẻ theo nhóm nữa (xem filter_retail_rows).
            return ['sql' => '1 = 1', 'params' => []];
        }

        /** Xuất điều chỉnh (xuất giảm): chỉ mã HTsoft cho phép — MHTID=5 hoặc BIT1=1 (sp_InsertDIEUCHINHCT). */
        public static function validate_adjustment_skus(array $skus)
        {
            global $wpdb;

            $skus = array_values(array_unique(array_filter(array_map('trim', $skus))));
            if (empty($skus)) {
                return new WP_Error('adjustment_products_empty', 'Không có mã hàng để xuất điều chỉnh.');
            }
            if (!self::has_htsoft_columns()) {
                return new WP_Error('htsoft_type_missing', 'Chưa đồng bộ loại mặt hàng từ HTsoft (cần chạy migration + kéo lại danh mục).');
            }

            $table = self::product_table();
            $placeholders = implode(',', array_fill(0, count($skus), '%s'));
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT global_product_sku, global_product_htsoft_type, global_product_htsoft_bit1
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
                if (!self::is_adjustable_product($map[$sku])) {
                    return new WP_Error(
                        'adjustment_material_only',
                        'Mặt hàng ' . $sku . ' không thuộc loại vật tư/tài sản nên không được phép xuất điều chỉnh.'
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
                "SELECT p.global_product_name_id, p.global_product_sku, " . self::htsoft_select_sql('p') . "
                 FROM {$table} p
                 WHERE p.deleted_at IS NULL AND (" . implode(' OR ', $where) . ')',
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
                        'item_not_for_sale',
                        'Mặt hàng ' . ($catalog_product['global_product_sku'] ?: $sku) .
                            ' hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh). Xoá khỏi giỏ rồi thanh toán lại.',
                        ['sku' => (string) ($catalog_product['global_product_sku'] ?: $sku)]
                    );
                }
            }

            return $products;
        }
    }

    TGS_POS_Material_Policy::init();
}
