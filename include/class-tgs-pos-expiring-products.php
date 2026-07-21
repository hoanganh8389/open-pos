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
            return new WP_Error('missing_global_product_source', 'Nguồn sản phẩm global chưa sẵn sàng');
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

        // Query tất cả sản phẩm từ local_ledger_item, chỉ lấy phiếu đã duyệt
        $where = [
            '(i.is_deleted = 0 OR i.is_deleted IS NULL)',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
            'l.local_ledger_approver_status = 1'
        ];
        $params = [];

        if ($hsd_filter === 'has_hsd') {
            $where[] = "i.exp_date IS NOT NULL AND TRIM(i.exp_date) <> '' AND i.exp_date <> '0000-00-00'";
            if (!empty($exp_date_limit)) {
                $where[] = "i.exp_date <= %s";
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

        $sql = "SELECT i.local_product_sku, i.exp_date, {$qty_sum} as total_qty, MAX(i.is_tracking) as is_tracking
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

        // Lấy thông tin sản phẩm từ global table
        $skus = array_unique(array_column($items, 'local_product_sku'));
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
                        global_product_is_tracking
                    FROM {$table}
                    WHERE global_product_sku IN ({$placeholders}) AND (deleted_at IS NULL)";
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];

            foreach ($rows as $row) {
                $sku = (string) ($row['global_product_sku'] ?? '');
                if ($sku !== '') {
                    $product_map[$sku] = $row;
                }
            }
        }

        // Lấy tồn kho thực tế cho tất cả SKU
        $stock_map = TGS_POS_Global_Products::get_stock_for_skus($skus, $blog_id, [
            'include_projected' => false,
        ]);

        // Lấy cấu hình tồn max theo SKU + blog hiện tại
        $max_qty_map = self::get_max_qty_for_skus($skus, $blog_id);

        $products = [];
        foreach ($items as $item) {
            $sku = (string) $item['local_product_sku'];
            $global_product = $product_map[$sku] ?? null;
            if (!$global_product) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($global_product);
            $product_id = (int) $pos['id'];
            $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($item['exp_date'] ?? '');
            $is_no_hsd = empty($raw_exp_date);

            if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
                continue;
            }

            $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
            $exp_label = $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date);
            $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);
            $qty = (float) ($item['total_qty'] ?? 0);
            $is_tracking = (int) ($item['is_tracking'] ?? 1);

            // Lấy tồn kho thực tế từ stock_map
            $stock = $stock_map[$sku] ?? ['actual_stock' => 0];
            $actual_stock = (float) ($stock['actual_stock'] ?? 0);

            if (!isset($products[$product_id])) {
                $products[$product_id] = [
                    'product_id' => $product_id,
                    'product_name' => (string) $pos['base_name'],
                    'barcode_main' => (string) $pos['barcode_main'],
                    'sku' => $sku,
                    'image' => (string) $pos['image'],
                    'sale_price' => (float) $pos['price'],
                    'is_tracking' => $is_tracking,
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
            $sku = (string) ($row['product_sku'] ?? '');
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
            if ($product['is_tracking']) {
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
            $left_days = $left['min_days_remaining'] ?? PHP_INT_MAX;
            $right_days = $right['min_days_remaining'] ?? PHP_INT_MAX;
            $days_compare = (int) $left_days <=> (int) $right_days;
            if ($days_compare !== 0) {
                return $days_compare;
            }

            return strcasecmp((string) ($left['product_name'] ?? ''), (string) ($right['product_name'] ?? ''));
        });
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
        return 'payload:' . get_current_blog_id() . ':' . (int) $days . ':' . sanitize_key((string) $hsd_filter);
    }

    private static function get_cached_payload($cache_key)
    {
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        if ($cached !== false) {
            return is_array($cached) ? $cached : null;
        }

        $cached = get_transient('tgs_pos_expiring_' . md5($cache_key));
        if ($cached !== false) {
            wp_cache_set($cache_key, $cached, self::CACHE_GROUP, self::CACHE_TTL);
            return is_array($cached) ? $cached : null;
        }

        return null;
    }

    private static function set_cached_payload($cache_key, array $payload)
    {
        wp_cache_set($cache_key, $payload, self::CACHE_GROUP, self::CACHE_TTL);
        set_transient('tgs_pos_expiring_' . md5($cache_key), $payload, self::CACHE_TTL);
    }
}

TGS_POS_Expiring_Products::init();
