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
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_get_expiring_products', [__CLASS__, 'ajax_get_expiring_products']);
    }

    public static function ajax_get_expiring_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $days = max(0, min(365, (int) ($_POST['days'] ?? 0)));
        $hsd_filter = sanitize_key($_POST['hsd_filter'] ?? 'all');
        $tracking_filter = sanitize_key($_POST['tracking_filter'] ?? 'all');
        if (!in_array($hsd_filter, ['all', 'has_hsd'], true)) {
            $hsd_filter = 'all';
        }
        if (!in_array($tracking_filter, ['all', 'tracking', 'non_tracking'], true)) {
            $tracking_filter = 'all';
        }

        $payload = self::build_date_monitor_payload($days, self::is_debug_requested(), $hsd_filter, $tracking_filter);
        if (is_wp_error($payload)) {
            $data = ['message' => $payload->get_error_message()];
            if (self::is_debug_requested()) {
                $data['debug'] = [
                    'days_filter' => $days,
                    'hsd_filter' => $hsd_filter,
                    'tracking_filter' => $tracking_filter,
                    'db_last_error' => self::get_db_last_error(),
                ];
            }
            wp_send_json_error($data);
        }

        wp_send_json_success($payload);
    }

    public static function get_expiring_products($days = 30)
    {
        return self::build_date_monitor_payload(max(0, min(365, (int) $days)), false, 'all', 'all');
    }

    private static function build_date_monitor_payload($days, $debug_enabled = false, $hsd_filter = 'all', $tracking_filter = 'all')
    {
        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return new WP_Error('missing_global_product_source', 'Nguồn sản phẩm global chưa sẵn sàng');
        }

        $exp_date_limit = $days > 0 ? date('Y-m-d', strtotime("+{$days} days")) : null;
        $tracking_products = self::get_tracking_products($exp_date_limit, $hsd_filter);
        $non_tracking_products = self::get_non_tracking_products($exp_date_limit, $hsd_filter);

        if ($tracking_filter === 'tracking') {
            $non_tracking_products = [];
        } elseif ($tracking_filter === 'non_tracking') {
            $tracking_products = [];
        }

        $payload = [
            'days_filter' => $days,
            'hsd_filter' => $hsd_filter,
            'tracking_filter' => $tracking_filter,
            'summary' => self::build_summary($tracking_products, $non_tracking_products),
            'products' => self::build_legacy_products($tracking_products, $non_tracking_products),
            'tracking_products' => $tracking_products,
            'non_tracking_products' => $non_tracking_products,
            'sections' => [
                [
                    'key' => 'non_tracking',
                    'label' => 'Sản phẩm không theo dõi',
                    'description' => 'Nhóm sản phẩm không quản lý theo từng mã riêng, hiển thị số lượng theo hạn dùng.',
                    'items' => $non_tracking_products,
                ],
                [
                    'key' => 'tracking',
                    'label' => 'Sản phẩm có theo dõi',
                    'description' => 'Nhóm sản phẩm quản lý theo từng mã riêng để xem hạn dùng chi tiết.',
                    'items' => $tracking_products,
                ],
            ],
        ];

        if ($debug_enabled) {
            $payload['debug'] = self::build_debug_payload($exp_date_limit, $tracking_products, $non_tracking_products);
        }

        return $payload;
    }

    private static function get_tracking_products($exp_date_limit, $hsd_filter = 'all')
    {
        global $wpdb;

        $blog_id = (int) get_current_blog_id();
        // Dùng $wpdb->prefix để lấy tiền tố blog hiện tại (wp_X_ với X là blog_id)
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if (!TGS_POS_Global_Products::table_exists($item_table)) {
            return [];
        }

        // Query từ local_ledger_item, GROUP BY sku + exp_date
        $where = ['(i.is_deleted = 0 OR i.is_deleted IS NULL)', 'i.is_tracking = 1'];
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

        $sql = "SELECT i.local_product_sku, i.exp_date, SUM(i.quantity) as total_qty
                FROM {$item_table} i
                WHERE " . implode(' AND ', $where) . "
                  AND i.local_product_sku IS NOT NULL AND TRIM(i.local_product_sku) <> ''
                GROUP BY i.local_product_sku, i.exp_date
                ORDER BY i.exp_date ASC
                LIMIT 200";

        $items = $wpdb->get_results(
            empty($params) ? $sql : $wpdb->prepare($sql, ...$params),
            ARRAY_A
        ) ?: [];

        return self::build_products_from_items($items, $blog_id, true, $hsd_filter);
    }

    private static function build_products_from_items(array $items, $blog_id, $is_tracking, $hsd_filter)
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
            $sql = "SELECT * FROM {$table} WHERE global_product_sku IN ({$placeholders}) AND (deleted_at IS NULL)";
            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];

            foreach ($rows as $row) {
                $sku = (string) ($row['global_product_sku'] ?? '');
                if ($sku !== '') {
                    $product_map[$sku] = $row;
                }
            }
        }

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
                    'total_entries' => 0,
                    'earliest_exp_date' => $is_no_hsd ? '' : $raw_exp_date,
                    'earliest_exp_date_formatted' => $exp_label,
                    'min_days_remaining' => $days_remaining,
                    'expiry_entries' => [],
                    '_expiry_index' => [],
                ];
            }

            $products[$product_id]['total_qty'] += $qty;
            if ($days_remaining !== null && ($products[$product_id]['min_days_remaining'] === null || $days_remaining < $products[$product_id]['min_days_remaining'])) {
                $products[$product_id]['min_days_remaining'] = $days_remaining;
                $products[$product_id]['earliest_exp_date'] = $raw_exp_date;
                $products[$product_id]['earliest_exp_date_formatted'] = $exp_label;
            }

            if (!isset($products[$product_id]['_expiry_index'][$exp_key])) {
                $products[$product_id]['_expiry_index'][$exp_key] = count($products[$product_id]['expiry_entries']);
                $products[$product_id]['expiry_entries'][] = [
                    'entry_type' => 'hsd',
                    'entry_id' => $exp_key,
                    'lot_id' => $exp_key,
                    'label' => $exp_label,
                    'barcode' => '',
                    'lot_code' => '',
                    'quantity' => 0,
                    'exp_date' => $exp_key,
                    'exp_date_formatted' => $exp_label,
                    'mfg_date' => '',
                    'days_remaining' => $days_remaining,
                    'child_count' => 0,
                    'child_skus' => [],
                ];
            }

            $idx = $products[$product_id]['_expiry_index'][$exp_key];
            $products[$product_id]['expiry_entries'][$idx]['quantity'] += $qty;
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

    private static function get_non_tracking_products($exp_date_limit, $hsd_filter = 'all')
    {
        global $wpdb;

        $blog_id = (int) get_current_blog_id();
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if (!TGS_POS_Global_Products::table_exists($item_table)) {
            return [];
        }

        // Query từ local_ledger_item, is_tracking = 0
        $where = ['(i.is_deleted = 0 OR i.is_deleted IS NULL)', '(i.is_tracking = 0 OR i.is_tracking IS NULL)'];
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

        $sql = "SELECT i.local_product_sku, i.exp_date, SUM(i.quantity) as total_qty
                FROM {$item_table} i
                WHERE " . implode(' AND ', $where) . "
                  AND i.local_product_sku IS NOT NULL AND TRIM(i.local_product_sku) <> ''
                GROUP BY i.local_product_sku, i.exp_date
                ORDER BY i.exp_date ASC
                LIMIT 500";

        $items = $wpdb->get_results(
            empty($params) ? $sql : $wpdb->prepare($sql, ...$params),
            ARRAY_A
        ) ?: [];

        return self::build_products_from_items($items, $blog_id, false, $hsd_filter);
    }

    private static function build_summary(array $tracking_products, array $non_tracking_products)
    {
        $tracking_qty = 0;
        $tracking_entries = 0;
        foreach ($tracking_products as $product) {
            $tracking_qty += (float) ($product['total_qty'] ?? 0);
            $tracking_entries += (int) ($product['total_entries'] ?? 0);
        }

        $non_tracking_qty = 0;
        $non_tracking_entries = 0;
        foreach ($non_tracking_products as $product) {
            $non_tracking_qty += (float) ($product['total_qty'] ?? 0);
            $non_tracking_entries += (int) ($product['total_entries'] ?? 0);
        }

        return [
            'total_products' => count($tracking_products) + count($non_tracking_products),
            'tracking_products' => count($tracking_products),
            'tracking_entries' => $tracking_entries,
            'tracking_qty' => TGS_POS_Global_Products::normalize_quantity($tracking_qty),
            'non_tracking_products' => count($non_tracking_products),
            'non_tracking_entries' => $non_tracking_entries,
            'non_tracking_qty' => TGS_POS_Global_Products::normalize_quantity($non_tracking_qty),
        ];
    }

    private static function build_legacy_products(array $tracking_products, array $non_tracking_products)
    {
        $legacy = [];
        foreach (array_merge($non_tracking_products, $tracking_products) as $product) {
            $product['lots'] = $product['expiry_entries'] ?? [];
            $product['woo_product_id'] = null;
            if (!isset($product['total_lots'])) {
                $product['total_lots'] = (int) ($product['total_entries'] ?? 0);
            }
            $legacy[] = $product;
        }

        self::sort_products($legacy);
        return $legacy;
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

    private static function build_debug_payload($exp_date_limit, array $tracking_products, array $non_tracking_products)
    {
        $lot_table = TGS_POS_Global_Products::lot_table();
        return [
            'blog_id' => (int) get_current_blog_id(),
            'days_filter' => isset($_POST['days']) ? (int) $_POST['days'] : null,
            'exp_date_limit' => $exp_date_limit,
            'has_product_table' => TGS_POS_Global_Products::table_exists(TGS_POS_Global_Products::product_table()),
            'has_lot_table' => TGS_POS_Global_Products::table_exists($lot_table),
            'tracking_products_count' => count($tracking_products),
            'non_tracking_products_count' => count($non_tracking_products),
            'tracking_first_product' => $tracking_products[0]['product_name'] ?? '',
            'non_tracking_first_product' => $non_tracking_products[0]['product_name'] ?? '',
            'db_last_error' => self::get_db_last_error(),
        ];
    }
}

TGS_POS_Expiring_Products::init();
