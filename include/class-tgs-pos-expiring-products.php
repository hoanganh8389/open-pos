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
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $ledger_table = $wpdb->prefix . 'local_ledger';

        if (!TGS_POS_Global_Products::table_exists($item_table) || !TGS_POS_Global_Products::table_exists($ledger_table)) {
            return [];
        }

        $where = [
            '(i.is_deleted = 0 OR i.is_deleted IS NULL)',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
            'l.local_ledger_approver_status = 1',
        ];
        $params = [];

        if ($hsd_filter === 'has_hsd') {
            $where[] = "i.exp_date IS NOT NULL AND TRIM(i.exp_date) <> '' AND i.exp_date <> '0000-00-00'";
            if (!empty($exp_date_limit)) {
                $where[] = 'i.exp_date <= %s';
                $params[] = $exp_date_limit;
            }
        } else {
            if (!empty($exp_date_limit)) {
                $where[] = "(i.exp_date IS NULL OR TRIM(i.exp_date) = '' OR i.exp_date = '0000-00-00' OR i.exp_date <= %s)";
                $params[] = $exp_date_limit;
            }
        }

        $has_qty_col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$item_table} LIKE %s", 'local_ledger_item_qty')) === 'local_ledger_item_qty';
        $qty_col = $has_qty_col ? 'i.local_ledger_item_qty' : 'i.quantity';
        $qty_sum = "SUM(CASE
                        WHEN i.local_ledger_item_type = 1 THEN ABS({$qty_col})
                        WHEN i.local_ledger_item_type = 2 THEN -ABS({$qty_col})
                        WHEN i.local_ledger_item_type = 3 THEN ABS({$qty_col})
                        WHEN i.local_ledger_item_type = 21 THEN {$qty_col}
                        ELSE COALESCE({$qty_col}, 0)
                    END)";

        $sql = "SELECT i.local_product_sku, i.exp_date, {$qty_sum} AS total_qty, MAX(i.is_tracking) AS is_tracking
                FROM {$item_table} i
                INNER JOIN {$ledger_table} l ON l.local_ledger_id = i.local_ledger_id
                WHERE " . implode(' AND ', $where) . "
                  AND i.local_product_sku IS NOT NULL AND TRIM(i.local_product_sku) <> ''
                GROUP BY i.local_product_sku, i.exp_date
                ORDER BY i.exp_date ASC";

        $items = $wpdb->get_results(
            empty($params) ? $sql : $wpdb->prepare($sql, ...$params),
            ARRAY_A
        ) ?: [];

        return self::build_products_from_items($items, $blog_id, $hsd_filter);
    }

    private static function build_products_from_items(array $items, $blog_id, $hsd_filter)
    {
        if (empty($items)) {
            return [];
        }

        $skus = array_values(array_unique(array_filter(array_map(static function ($item) {
            return trim((string) ($item['local_product_sku'] ?? ''));
        }, $items))));

        $product_map = [];
        if (!empty($skus)) {
            global $wpdb;
            $table = TGS_POS_Global_Products::product_table();
            $placeholders = implode(',', array_fill(0, count($skus), '%s'));
            $sql = "SELECT
                        global_product_name_id,
                        global_product_sku,
                        global_product_name,
                        global_product_parent_sku,
                        global_product_hsd,
                        global_product_price,
                        global_product_price_after_tax,
                        global_product_tax,
                        global_product_unit,
                        global_product_barcode_main,
                        global_product_thumbnail,
                        global_product_is_tracking,
                        global_product_category_path,
                        global_product_tag
                    FROM {$table}
                    WHERE global_product_sku IN ({$placeholders}) AND (deleted_at IS NULL)";
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];

            foreach ($rows as $row) {
                $sku = trim((string) ($row['global_product_sku'] ?? ''));
                if ($sku !== '') {
                    $product_map[$sku] = $row;
                }
            }
        }

        $strategic_map = self::get_strategic_mapping_for_skus($skus);
        $stock_map = TGS_POS_Global_Products::get_stock_for_skus($skus, $blog_id, [
            'include_projected' => false,
        ]);
        $max_qty_map = self::get_max_qty_for_skus($skus, $blog_id);

        $products = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['local_product_sku'] ?? ''));
            $global_product = $product_map[$sku] ?? null;
            if (!$global_product) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($global_product);
            $product_id = (int) ($pos['id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $strategic_info = $strategic_map[$sku] ?? self::empty_strategic_mapping();
            $strategic_group_label = (string) ($strategic_info['group_label'] ?? '');
            $strategic_groups = $strategic_group_label !== '' ? [$strategic_group_label] : [];

            $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($item['exp_date'] ?? '');
            $is_no_hsd = empty($raw_exp_date);
            if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
                continue;
            }

            $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
            $exp_label = $is_no_hsd ? 'Khong HSD' : self::format_date($raw_exp_date);
            $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);
            $qty = (float) ($item['total_qty'] ?? 0);
            $is_tracking = (int) ($item['is_tracking'] ?? 1);

            $stock = $stock_map[$sku] ?? ['actual_stock' => 0];
            $actual_stock = (float) ($stock['actual_stock'] ?? 0);

            if (!isset($products[$product_id])) {
                $products[$product_id] = [
                    'product_id' => $product_id,
                    'product_name' => (string) ($pos['base_name'] ?? ''),
                    'barcode_main' => (string) ($pos['barcode_main'] ?? ''),
                    'sku' => $sku,
                    'image' => (string) ($pos['image'] ?? ''),
                    'sale_price' => (float) ($pos['price'] ?? 0),
                    'is_tracking' => $is_tracking,
                    'category_path' => (string) ($global_product['global_product_category_path'] ?? ''),
                    'product_tag' => (int) ($global_product['global_product_tag'] ?? 0),
                    'strategic_group_id' => (int) ($strategic_info['group_id'] ?? 0),
                    'strategic_group_code' => (string) ($strategic_info['group_code'] ?? ''),
                    'strategic_group_name' => (string) ($strategic_info['group_name'] ?? ''),
                    'strategic_group_path' => (string) ($strategic_info['group_path'] ?? ''),
                    'strategic_group_label' => $strategic_group_label,
                    'strategic_sort_order' => (int) ($strategic_info['sort_order'] ?? PHP_INT_MAX),
                    'strategic_groups' => $strategic_groups,
                    'primary_strategic_group' => $strategic_group_label,
                    'is_strategic_group' => !empty($strategic_groups),
                    'total_qty' => 0,
                    'actual_stock' => $actual_stock,
                    'max_qty' => (float) ($max_qty_map[$sku] ?? 0),
                    'total_entries' => 0,
                    'earliest_exp_date' => $is_no_hsd ? '' : $raw_exp_date,
                    'earliest_exp_date_formatted' => $exp_label,
                    'min_days_remaining' => $days_remaining,
                    'expiry_entries' => [],
                    '_expiry_index' => [],
                ];
            }

            if ($days_remaining !== null && ($products[$product_id]['min_days_remaining'] === null || $days_remaining < $products[$product_id]['min_days_remaining'])) {
                $products[$product_id]['min_days_remaining'] = $days_remaining;
                $products[$product_id]['earliest_exp_date'] = $raw_exp_date;
                $products[$product_id]['earliest_exp_date_formatted'] = $exp_label;
            }

            if (!isset($products[$product_id]['_expiry_index'][$exp_key])) {
                $products[$product_id]['total_qty'] += $qty;
                $products[$product_id]['_expiry_index'][$exp_key] = count($products[$product_id]['expiry_entries']);
                $products[$product_id]['expiry_entries'][] = [
                    'entry_type' => 'hsd',
                    'entry_id' => $exp_key,
                    'lot_id' => $exp_key,
                    'label' => $exp_label,
                    'barcode' => '',
                    'lot_code' => '',
                    'quantity' => $qty,
                    'exp_date' => $exp_key,
                    'exp_date_formatted' => $exp_label,
                    'mfg_date' => '',
                    'days_remaining' => $days_remaining,
                    'child_count' => 0,
                    'child_skus' => [],
                ];
            }
        }

        foreach ($products as &$product) {
            $product['total_entries'] = count($product['expiry_entries']);
            $product['total_lots'] = $product['total_entries'];
            unset($product['_expiry_index']);
        }
        unset($product);

        $products = array_values($products);
        self::sort_products($products);

        return $products;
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
