<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $pos_global_products_file = dirname(__DIR__) . '/functions/class-tgs-pos-global-products.php';
    if (file_exists($pos_global_products_file)) {
        require_once $pos_global_products_file;
    }
}

class TGS_POS_Expiring_Products
{
    private const CACHE_GROUP = 'tgs_pos_expiring';
    private const CACHE_TTL = 60;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_get_expiring_products', [__CLASS__, 'ajax_get_expiring_products']);
    }

    public static function ajax_get_expiring_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');
        nocache_headers();
        // [2026-12-22] Trang PHP cũ đã thay bằng màn React (REST GET tgs-pos/v1/expiring-products). Giữ action cho người gọi cũ còn sót,
        // nhưng kiểm cùng quyền với REST: trước đây chỉ kiểm nonce.
        if (!self::can_use_pos()) {
            wp_send_json_error(['message' => 'Tài khoản không được dùng máy bán ở cửa hàng này.'], 403);
        }

        $days = max(0, min(365, (int) ($_POST['days'] ?? 0)));
        $hsd_filter = sanitize_key($_POST['hsd_filter'] ?? 'all');
        if (!in_array($hsd_filter, ['all', 'has_hsd'], true)) {
            $hsd_filter = 'all';
        }

        $payload = self::build_date_monitor_payload($days, self::is_debug_requested(), $hsd_filter);
        if (is_wp_error($payload)) {
            $data = ['message' => $payload->get_error_message()];
            if (self::is_debug_requested()) {
                $data['debug'] = [
                    'days_filter' => $days,
                    'hsd_filter' => $hsd_filter,
                    'db_last_error' => self::get_db_last_error(),
                ];
            }
            wp_send_json_error($data);
        }

        wp_send_json_success($payload);
    }

    /**
     * [2026-12-22] Dữ liệu cho REST GET tgs-pos/v1/expiring-products (màn React "Theo dõi sản phẩm"): cùng hàm, cùng tham số mà
     * trang cũ gửi qua AJAX (days = 0, hsd_filter = all | has_hsd). Trả WP_Error khi nguồn sản phẩm global chưa sẵn sàng.
     *
     * @return array|WP_Error
     */
    public static function payload($hsd_filter = 'all')
    {
        $hsd_filter = in_array($hsd_filter, ['all', 'has_hsd'], true) ? $hsd_filter : 'all';
        return self::build_date_monitor_payload(0, false, $hsd_filter);
    }

    /** Cùng điều kiện với REST tgs-pos/v1: đã đăng nhập, site chưa chặn (bảng cấp quyền POS), được dùng máy bán ở cửa hàng này. */
    private static function can_use_pos()
    {
        if (!is_user_logged_in()) {
            return false;
        }
        // Tích hợp đợt 2: một lần luật quyền chung (TGS_POS_Permission::site_access_error qua site_denied); cổng AJAX trung tâm
        // (TGS_POS_Rest_Guard::ajax_gate) đã chặn trước handler, đây chỉ là lớp thứ hai khi thiếu cổng.
        if (class_exists('TGS_POS_Rest_Guard')) {
            return TGS_POS_Rest_Guard::site_denied() === null;
        }
        return !class_exists('TGS_POS_Permission') || TGS_POS_Permission::current_user_can_use_pos();
    }

    public static function get_expiring_products($days = 30)
    {
        return self::build_date_monitor_payload(max(0, min(365, (int) $days)), false, 'all');
    }

    private static function build_date_monitor_payload($days, $debug_enabled = false, $hsd_filter = 'all')
    {
        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return new WP_Error('missing_global_product_source', 'Nguon san pham global chua san sang');
        }

        $cache_key = self::get_payload_cache_key($days, $hsd_filter);
        if (!$debug_enabled) {
            $cached_payload = self::get_cached_payload($cache_key);
            if (is_array($cached_payload)) {
                return $cached_payload;
            }
        }

        $exp_date_limit = $days > 0 ? date('Y-m-d', strtotime("+{$days} days")) : null;
        $products = self::get_all_products($exp_date_limit, $hsd_filter);

        $payload = [
            'days_filter' => $days,
            'hsd_filter' => $hsd_filter,
            'summary' => self::build_summary($products),
            'products' => $products,
        ];

        if ($debug_enabled) {
            $payload['debug'] = self::build_debug_payload($exp_date_limit, $products);
        }

        if (!$debug_enabled) {
            self::set_cached_payload($cache_key, $payload);
        }

        return $payload;
    }

    private static function get_all_products($exp_date_limit, $hsd_filter = 'all')
    {
        global $wpdb;

        $blog_id = (int) get_current_blog_id();
        $product_table = TGS_POS_Global_Products::product_table();
        if (!TGS_POS_Global_Products::table_exists($product_table)) {
            return [];
        }

        $parent_rows = $wpdb->get_results(
            "SELECT *
             FROM {$product_table}
             WHERE (deleted_at IS NULL)
               AND (global_product_parent_sku IS NULL OR global_product_parent_sku = '')
               AND global_product_sku IS NOT NULL
               AND TRIM(global_product_sku) <> ''
             ORDER BY global_product_name ASC",
            ARRAY_A
        ) ?: [];

        if (empty($parent_rows)) {
            return [];
        }

        $parent_skus = array_values(array_filter(array_map(static function ($row) {
            return trim((string) ($row['global_product_sku'] ?? ''));
        }, $parent_rows)));

        $parent_stock_map = TGS_POS_Global_Products::get_stock_for_skus($parent_skus, $blog_id, [
            'include_projected' => false,
        ]);
        $child_groups = TGS_POS_Global_Products::get_children_by_parent_skus($parent_skus, $blog_id);
        $strategic_map = self::get_strategic_mapping_for_skus($parent_skus);
        $max_qty_map = self::get_max_qty_for_skus($parent_skus, $blog_id);

        $products = [];
        foreach ($parent_rows as $parent_row) {
            $parent_sku = trim((string) ($parent_row['global_product_sku'] ?? ''));
            if ($parent_sku === '') {
                continue;
            }

            $parent_row['actual_stock'] = (float) (($parent_stock_map[$parent_sku]['actual_stock'] ?? 0));
            $parent_row['projected_stock'] = 0;
            $parent_row['pending_stock_delta'] = 0;

            $is_tracking = (int) ($parent_row['global_product_is_tracking'] ?? 0) === 1;
            $entries = $is_tracking
                ? self::build_tracking_entries($parent_row, $blog_id, $exp_date_limit, $hsd_filter)
                : self::build_non_tracking_entries($parent_row, $child_groups[$parent_sku] ?? [], $exp_date_limit, $hsd_filter);

            if (empty($entries)) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($parent_row);
            $product_id = (int) ($pos['id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $strategic_info = $strategic_map[$parent_sku] ?? self::empty_strategic_mapping();
            $strategic_group_label = (string) ($strategic_info['group_label'] ?? '');
            $strategic_groups = $strategic_group_label !== '' ? [$strategic_group_label] : [];

            $summary = self::summarize_expiry_entries($entries);
            $products[] = [
                'product_id' => $product_id,
                'product_name' => (string) ($pos['base_name'] ?? $pos['name'] ?? ''),
                'barcode_main' => (string) ($pos['barcode_main'] ?? ''),
                'sku' => $parent_sku,
                'image' => (string) ($pos['image'] ?? ''),
                'sale_price' => (float) ($pos['price'] ?? 0),
                'is_tracking' => $is_tracking ? 1 : 0,
                'category_path' => (string) ($parent_row['global_product_category_path'] ?? ''),
                'product_tag' => (int) ($parent_row['global_product_tag'] ?? 0),
                'strategic_group_id' => (int) ($strategic_info['group_id'] ?? 0),
                'strategic_group_code' => (string) ($strategic_info['group_code'] ?? ''),
                'strategic_group_name' => (string) ($strategic_info['group_name'] ?? ''),
                'strategic_group_path' => (string) ($strategic_info['group_path'] ?? ''),
                'strategic_group_label' => $strategic_group_label,
                'strategic_sort_order' => (int) ($strategic_info['sort_order'] ?? PHP_INT_MAX),
                'strategic_groups' => $strategic_groups,
                'primary_strategic_group' => $strategic_group_label,
                'is_strategic_group' => !empty($strategic_groups),
                'total_qty' => TGS_POS_Global_Products::normalize_quantity($summary['total_qty']),
                'actual_stock' => TGS_POS_Global_Products::normalize_quantity((float) ($parent_row['actual_stock'] ?? 0)),
                'max_qty' => (float) ($max_qty_map[$parent_sku] ?? 0),
                'total_entries' => count($entries),
                'total_lots' => count($entries),
                'earliest_exp_date' => $summary['earliest_exp_date'],
                'earliest_exp_date_formatted' => $summary['earliest_exp_date_formatted'],
                'min_days_remaining' => $summary['min_days_remaining'],
                'expiry_entries' => $entries,
            ];
        }

        self::sort_products($products);
        return $products;
    }

    private static function build_tracking_entries(array $product, $blog_id, $exp_date_limit, $hsd_filter)
    {
        $lots = TGS_POS_Global_Products::get_lots_for_product($product, [], $blog_id);
        if (empty($lots)) {
            return [];
        }

        $entries = [];
        foreach ($lots as $lot) {
            $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($lot['exp_date'] ?? '');
            $is_no_hsd = empty($raw_exp_date);
            if (!self::matches_expiry_filter($raw_exp_date, $exp_date_limit, $hsd_filter)) {
                continue;
            }

            $entries[] = [
                'entry_type' => 'lot',
                'entry_id' => (int) ($lot['global_product_lot_id'] ?? 0),
                'lot_id' => (int) ($lot['global_product_lot_id'] ?? 0),
                'label' => $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date),
                'barcode' => (string) ($lot['global_product_lot_barcode'] ?? ''),
                'lot_code' => (string) ($lot['lot_code'] ?? ''),
                'quantity' => 1,
                'exp_date' => $raw_exp_date ?: '__NO_HSD__',
                'exp_date_formatted' => $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date),
                'mfg_date' => TGS_POS_Global_Products::normalize_empty_date($lot['mfg_date'] ?? '') ?: '',
                'days_remaining' => $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date),
                'child_count' => 0,
                'child_skus' => [],
            ];
        }

        usort($entries, static function ($left, $right) {
            $left_days = $left['days_remaining'];
            $right_days = $right['days_remaining'];
            if ($left_days === null && $right_days === null) {
                return strcmp((string) ($left['lot_code'] ?? ''), (string) ($right['lot_code'] ?? ''));
            }
            if ($left_days === null) {
                return 1;
            }
            if ($right_days === null) {
                return -1;
            }
            if ($left_days !== $right_days) {
                return $left_days <=> $right_days;
            }
            return strcmp((string) ($left['lot_code'] ?? ''), (string) ($right['lot_code'] ?? ''));
        });

        return $entries;
    }

    private static function build_non_tracking_entries(array $parent_product, array $children, $exp_date_limit, $hsd_filter)
    {
        $entries = [];
        $parent_stock = (float) ($parent_product['actual_stock'] ?? 0);

        if (!empty($children)) {
            foreach ($children as $child) {
                $qty = (float) ($child['actual_stock'] ?? 0);
                if ($qty <= 0) {
                    continue;
                }

                $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($child['global_product_hsd'] ?? '');
                if (!self::matches_expiry_filter($raw_exp_date, $exp_date_limit, $hsd_filter)) {
                    continue;
                }

                $is_no_hsd = empty($raw_exp_date);
                $entries[] = [
                    'entry_type' => 'hsd',
                    'entry_id' => trim((string) ($child['global_product_sku'] ?? '')) ?: ($raw_exp_date ?: '__NO_HSD__'),
                    'lot_id' => trim((string) ($child['global_product_sku'] ?? '')) ?: ($raw_exp_date ?: '__NO_HSD__'),
                    'label' => $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date),
                    'barcode' => '',
                    'lot_code' => '',
                    'quantity' => TGS_POS_Global_Products::normalize_quantity($qty),
                    'exp_date' => $raw_exp_date ?: '__NO_HSD__',
                    'exp_date_formatted' => $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date),
                    'mfg_date' => '',
                    'days_remaining' => $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date),
                    'child_count' => 1,
                    'child_skus' => [trim((string) ($child['global_product_sku'] ?? ''))],
                ];
            }
        } elseif ($parent_stock > 0 && $hsd_filter === 'all') {
            $entries[] = [
                'entry_type' => 'hsd',
                'entry_id' => '__NO_HSD__',
                'lot_id' => '__NO_HSD__',
                'label' => 'Không HSD',
                'barcode' => '',
                'lot_code' => '',
                'quantity' => TGS_POS_Global_Products::normalize_quantity($parent_stock),
                'exp_date' => '__NO_HSD__',
                'exp_date_formatted' => 'Không HSD',
                'mfg_date' => '',
                'days_remaining' => null,
                'child_count' => 0,
                'child_skus' => [],
            ];
        }

        usort($entries, static function ($left, $right) {
            $left_days = $left['days_remaining'];
            $right_days = $right['days_remaining'];
            if ($left_days === null && $right_days === null) {
                return strcmp((string) ($left['exp_date_formatted'] ?? ''), (string) ($right['exp_date_formatted'] ?? ''));
            }
            if ($left_days === null) {
                return 1;
            }
            if ($right_days === null) {
                return -1;
            }
            return $left_days <=> $right_days;
        });

        return $entries;
    }

    private static function matches_expiry_filter($raw_exp_date, $exp_date_limit, $hsd_filter)
    {
        $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($raw_exp_date);
        $is_no_hsd = empty($raw_exp_date);

        if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
            return false;
        }

        if ($exp_date_limit === null || $exp_date_limit === '') {
            return $hsd_filter !== 'has_hsd' || !$is_no_hsd;
        }

        if ($is_no_hsd) {
            return $hsd_filter === 'all';
        }

        return strcmp($raw_exp_date, (string) $exp_date_limit) <= 0;
    }

    private static function summarize_expiry_entries(array $entries)
    {
        $summary = [
            'total_qty' => 0,
            'earliest_exp_date' => '',
            'earliest_exp_date_formatted' => 'Không HSD',
            'min_days_remaining' => null,
        ];

        foreach ($entries as $entry) {
            $summary['total_qty'] += (float) ($entry['quantity'] ?? 0);
            $days_remaining = $entry['days_remaining'] ?? null;
            if ($days_remaining === null) {
                continue;
            }

            if ($summary['min_days_remaining'] === null || $days_remaining < $summary['min_days_remaining']) {
                $summary['min_days_remaining'] = (int) $days_remaining;
                $summary['earliest_exp_date'] = (string) ($entry['exp_date'] ?? '');
                $summary['earliest_exp_date_formatted'] = (string) ($entry['exp_date_formatted'] ?? '');
            }
        }

        return $summary;
    }

    private static function get_max_qty_for_skus(array $skus, $blog_id)
    {
        global $wpdb;

        $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
            return trim((string) $sku);
        }, $skus))));

        if (empty($skus)) {
            return [];
        }

        $table = $wpdb->base_prefix . 'global_sku_stock_config';
        if (!TGS_POS_Global_Products::table_exists($table)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $params = $skus;
        $params[] = (int) $blog_id;

        $sql = "SELECT product_sku, max_qty FROM {$table} WHERE product_sku IN ({$placeholders}) AND blog_id = %d";
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['product_sku'] ?? ''));
            if ($sku !== '') {
                $map[$sku] = (float) ($row['max_qty'] ?? 0);
            }
        }

        return $map;
    }

    private static function build_summary(array $products)
    {
        $total_qty = 0;
        $total_entries = 0;
        $tracking_count = 0;
        $non_tracking_count = 0;

        foreach ($products as $product) {
            $total_qty += (float) ($product['total_qty'] ?? 0);
            $total_entries += (int) ($product['total_entries'] ?? 0);
            if (!empty($product['is_tracking'])) {
                $tracking_count++;
            } else {
                $non_tracking_count++;
            }
        }

        return [
            'total_products' => count($products),
            'tracking_products' => $tracking_count,
            'non_tracking_products' => $non_tracking_count,
            'total_entries' => $total_entries,
            'total_qty' => TGS_POS_Global_Products::normalize_quantity($total_qty),
        ];
    }

    private static function calculate_days_remaining($date_value)
    {
        if (empty($date_value)) {
            return null;
        }

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
        $exp_date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date_value, $timezone);
        if (!$exp_date) {
            return null;
        }

        $today = new DateTimeImmutable('today', $timezone);
        return (int) $today->diff($exp_date)->format('%r%a');
    }

    private static function format_date($date_value)
    {
        $timestamp = strtotime((string) $date_value);
        return $timestamp === false ? '' : date('d/m/Y', $timestamp);
    }

    private static function sort_products(array &$products)
    {
        usort($products, static function ($left, $right) {
            $left_strategic = !empty($left['is_strategic_group']) ? 0 : 1;
            $right_strategic = !empty($right['is_strategic_group']) ? 0 : 1;
            $strategic_compare = $left_strategic <=> $right_strategic;
            if ($strategic_compare !== 0) {
                return $strategic_compare;
            }

            $left_order = (int) ($left['strategic_sort_order'] ?? PHP_INT_MAX);
            $right_order = (int) ($right['strategic_sort_order'] ?? PHP_INT_MAX);
            if ($left_order !== $right_order) {
                return $left_order <=> $right_order;
            }

            return strcasecmp((string) ($left['product_name'] ?? ''), (string) ($right['product_name'] ?? ''));
        });
    }

    private static function get_strategic_mapping_for_skus(array $skus)
    {
        global $wpdb;

        $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
            return trim((string) $sku);
        }, $skus))));

        if (empty($skus)) {
            return [];
        }

        $mapping_table = $wpdb->base_prefix . 'global_product_sci_mapping';
        $hcl_table = $wpdb->base_prefix . 'global_sci';
        if (!TGS_POS_Global_Products::table_exists($mapping_table) || !TGS_POS_Global_Products::table_exists($hcl_table)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $sql = "SELECT
                    m.sku,
                    m.global_sci_id,
                    s.sci_code,
                    s.name,
                    s.path
                FROM {$mapping_table} m
                INNER JOIN {$hcl_table} s ON s.id = m.global_sci_id
                WHERE m.sku IN ({$placeholders})
                  AND m.global_sci_id > 0
                  AND (s.is_deleted = 0 OR s.is_deleted IS NULL)";
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];

        if (empty($rows)) {
            return [];
        }

        $nodes = [];
        foreach ($rows as $row) {
            $group_id = (int) ($row['global_sci_id'] ?? 0);
            if ($group_id <= 0 || isset($nodes[$group_id])) {
                continue;
            }

            $group_path = trim((string) ($row['path'] ?? ''));
            $nodes[$group_id] = [
                'group_id' => $group_id,
                'path_sort_key' => self::normalize_path_for_sort($group_path),
            ];
        }

        uasort($nodes, static function ($left, $right) {
            $path_compare = strcmp((string) ($left['path_sort_key'] ?? ''), (string) ($right['path_sort_key'] ?? ''));
            if ($path_compare !== 0) {
                return $path_compare;
            }

            return ((int) ($left['group_id'] ?? 0)) <=> ((int) ($right['group_id'] ?? 0));
        });

        $sort_order_map = [];
        $sort_index = 0;
        foreach ($nodes as $group_id => $node) {
            $sort_order_map[(int) $group_id] = $sort_index++;
        }

        $mapping = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $group_id = (int) ($row['global_sci_id'] ?? 0);
            if ($sku === '' || $group_id <= 0 || isset($mapping[$sku])) {
                continue;
            }

            $mapping[$sku] = [
                'group_id' => $group_id,
                'group_code' => trim((string) ($row['sci_code'] ?? '')),
                'group_name' => trim((string) ($row['name'] ?? '')),
                'group_path' => trim((string) ($row['path'] ?? '')),
                'group_label' => self::build_strategic_group_label($row),
                'sort_order' => (int) ($sort_order_map[$group_id] ?? PHP_INT_MAX),
            ];
        }

        return $mapping;
    }

    private static function build_strategic_group_label(array $row)
    {
        $name = trim((string) ($row['name'] ?? ''));
        $code = trim((string) ($row['sci_code'] ?? ''));

        if ($name !== '' && $code !== '') {
            return $code . ' - ' . $name;
        }

        if ($name !== '') {
            return $name;
        }

        if ($code !== '') {
            return $code;
        }

        return trim((string) ($row['path'] ?? ''));
    }

    private static function normalize_path_for_sort($path)
    {
        $normalized = str_replace('\\', '/', trim((string) $path));
        $segments = array_values(array_filter(array_map('trim', explode('/', $normalized)), 'strlen'));
        if (empty($segments)) {
            return 'zzz';
        }

        $lowered = array_map(static function ($segment) {
            return function_exists('mb_strtolower') ? mb_strtolower($segment, 'UTF-8') : strtolower($segment);
        }, $segments);

        return implode('/', $lowered);
    }

    private static function empty_strategic_mapping()
    {
        return [
            'group_id' => 0,
            'group_code' => '',
            'group_name' => '',
            'group_path' => '',
            'group_label' => '',
            'sort_order' => PHP_INT_MAX,
        ];
    }

    private static function is_debug_requested()
    {
        return isset($_POST['debug']) && (string) $_POST['debug'] === '1';
    }

    private static function get_db_last_error()
    {
        global $wpdb;
        return !empty($wpdb->last_error) ? (string) $wpdb->last_error : '';
    }

    private static function build_debug_payload($exp_date_limit, array $products)
    {
        global $wpdb;
        $item_table = $wpdb->prefix . 'local_ledger_item';

        return [
            'blog_id' => (int) get_current_blog_id(),
            'days_filter' => isset($_POST['days']) ? (int) $_POST['days'] : null,
            'exp_date_limit' => $exp_date_limit,
            'has_product_table' => TGS_POS_Global_Products::table_exists(TGS_POS_Global_Products::product_table()),
            'has_item_table' => TGS_POS_Global_Products::table_exists($item_table),
            'total_products' => count($products),
            'first_product' => $products[0]['product_name'] ?? '',
            'db_last_error' => self::get_db_last_error(),
        ];
    }

    private static function get_payload_cache_key($days, $hsd_filter)
    {
        return 'payload:v2:' . get_current_blog_id() . ':' . (int) $days . ':' . sanitize_key((string) $hsd_filter);
    }

    private static function get_cached_payload($cache_key)
    {
        return null;
    }

    private static function set_cached_payload($cache_key, array $payload)
    {
        return;
    }
}

TGS_POS_Expiring_Products::init();
