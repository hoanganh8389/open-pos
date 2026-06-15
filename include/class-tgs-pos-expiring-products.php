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

        $lot_table = TGS_POS_Global_Products::lot_table();
        if (!TGS_POS_Global_Products::table_exists($lot_table)) {
            return [];
        }

        $blog_id = (int) get_current_blog_id();
        $active_status = TGS_POS_Global_Products::active_lot_status();
        $where = [
            '(is_deleted = 0 OR is_deleted IS NULL)',
            'to_blog_id = %d',
            'local_product_lot_is_active = %d',
        ];
        $params = [$blog_id, $active_status];

        if (!empty($exp_date_limit)) {
            if ($hsd_filter === 'has_hsd') {
                $where[] = "exp_date IS NOT NULL AND TRIM(CAST(exp_date AS CHAR)) <> '' AND exp_date <> '0000-00-00' AND exp_date <= %s";
                $params[] = $exp_date_limit;
            } else {
                $where[] = "(exp_date IS NULL OR TRIM(CAST(exp_date AS CHAR)) = '' OR exp_date = '0000-00-00' OR exp_date <= %s)";
                $params[] = $exp_date_limit;
            }
        }

        $lots = $wpdb->get_results($wpdb->prepare(
            "SELECT *
             FROM {$lot_table}
             WHERE " . implode(' AND ', $where) . "
             ORDER BY exp_date ASC, global_product_lot_id DESC
             LIMIT 5000",
            ...$params
        ), ARRAY_A) ?: [];

        $products = [];
        foreach ($lots as $lot) {
            $product = TGS_POS_Global_Products::product_from_lot($lot, $blog_id);
            if (!$product || (int) ($product['global_product_is_tracking'] ?? 0) !== 1) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($product);
            $product_id = (int) $pos['id'];
            $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($lot['exp_date'] ?? '');
            $is_no_hsd = empty($raw_exp_date);
            if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
                continue;
            }

            $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
            $exp_label = $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date);
            $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);

            if (!isset($products[$product_id])) {
                $products[$product_id] = [
                    'product_id' => $product_id,
                    'product_name' => (string) $pos['base_name'],
                    'barcode_main' => (string) $pos['barcode_main'],
                    'sku' => (string) $pos['sku'],
                    'image' => (string) $pos['image'],
                    'sale_price' => (float) $pos['price'],
                    'is_tracking' => true,
                    'total_qty' => 0,
                    'total_entries' => 0,
                    'earliest_exp_date' => $is_no_hsd ? '' : $raw_exp_date,
                    'earliest_exp_date_formatted' => $is_no_hsd ? 'Không HSD' : $exp_label,
                    'min_days_remaining' => $days_remaining,
                    'expiry_entries' => [],
                    '_expiry_index' => [],
                ];
            }

            $products[$product_id]['total_qty'] += 1;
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
            $products[$product_id]['expiry_entries'][$idx]['quantity'] += 1;
        }

        foreach ($products as &$product) {
            $product['total_entries'] = count($product['expiry_entries']);
            $product['total_lots'] = $product['total_entries'];
            unset($product['_expiry_index']);
        }
        unset($product);

        $products = array_values(array_filter($products, static function ($product) {
            return (int) ($product['total_qty'] ?? 0) > 0;
        }));

        self::sort_products($products);
        return $products;
    }

    private static function get_non_tracking_products($exp_date_limit, $hsd_filter = 'all')
    {
        $blog_id = get_current_blog_id();
        $base_query = [
            'tracking_filter' => 'no-tracking',
            'parent_only' => true,
            'per_page' => 1000,
            'blog_id' => $blog_id,
            'order_by' => 'global_product_name',
            'order_dir' => 'ASC',
        ];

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

        if (empty($all_items)) {
            return [];
        }

        $products = [];
        $parent_skus = [];
        foreach ($all_items as $parent) {
            $sku = trim((string) ($parent['global_product_sku'] ?? ''));
            if ($sku !== '') {
                $parent_skus[] = $sku;
            }
        }

        $children_by_parent = TGS_POS_Global_Products::get_children_by_parent_skus($parent_skus, $blog_id);

        foreach ($all_items as $parent) {
            $pos = TGS_POS_Global_Products::product_to_pos($parent);
            $product_id = (int) $pos['id'];
            $sku = (string) $pos['sku'];
            $children = $children_by_parent[$sku] ?? [];

            $product = [
                'product_id' => $product_id,
                'product_name' => (string) $pos['base_name'],
                'barcode_main' => (string) $pos['barcode_main'],
                'sku' => $sku,
                'image' => (string) $pos['image'],
                'sale_price' => (float) $pos['price'],
                'is_tracking' => false,
                'total_qty' => 0,
                'total_entries' => 0,
                'earliest_exp_date' => '',
                'earliest_exp_date_formatted' => 'Không HSD',
                'min_days_remaining' => null,
                'expiry_entries' => [],
                '_expiry_index' => [],
            ];

            if (!empty($children)) {
                foreach ($children as $child) {
                    self::add_non_tracking_entry($product, $child, $exp_date_limit, $hsd_filter);
                }
            } else {
                self::add_non_tracking_entry($product, $parent, $exp_date_limit, $hsd_filter);
            }

            unset($product['_expiry_index']);
            if ((int) $product['total_qty'] > 0) {
                $product['total_entries'] = count($product['expiry_entries']);
                $product['total_lots'] = $product['total_entries'];
                $products[] = $product;
            }
        }

        self::sort_products($products);
        return $products;
    }

    private static function add_non_tracking_entry(array &$product, array $source_product, $exp_date_limit, $hsd_filter)
    {
        $raw_exp_date = TGS_POS_Global_Products::normalize_empty_date($source_product['global_product_hsd'] ?? '');
        $is_no_hsd = empty($raw_exp_date);
        if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
            return;
        }

        if (!empty($exp_date_limit) && !$is_no_hsd) {
            $timestamp = strtotime($raw_exp_date);
            if ($timestamp !== false && strtotime($exp_date_limit) !== false && $timestamp > strtotime($exp_date_limit)) {
                return;
            }
        }

        $qty = TGS_POS_Global_Products::actual_stock($source_product);
        if ((float) $qty <= 0) {
            return;
        }

        $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
        $exp_label = $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date);
        $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);
        $product['total_qty'] += (float) $qty;

        if ($days_remaining !== null && ($product['min_days_remaining'] === null || $days_remaining < $product['min_days_remaining'])) {
            $product['min_days_remaining'] = $days_remaining;
            $product['earliest_exp_date'] = $raw_exp_date;
            $product['earliest_exp_date_formatted'] = $exp_label;
        }

        if (!isset($product['_expiry_index'][$exp_key])) {
            $product['_expiry_index'][$exp_key] = count($product['expiry_entries']);
            $product['expiry_entries'][] = [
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

        $idx = $product['_expiry_index'][$exp_key];
        $product['expiry_entries'][$idx]['quantity'] += (float) $qty;
        $product['expiry_entries'][$idx]['child_count']++;
        $child_sku = trim((string) ($source_product['global_product_sku'] ?? ''));
        if ($child_sku !== '') {
            $product['expiry_entries'][$idx]['child_skus'][] = $child_sku;
            $product['expiry_entries'][$idx]['child_skus'] = array_values(array_unique($product['expiry_entries'][$idx]['child_skus']));
        }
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
