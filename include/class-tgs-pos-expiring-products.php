<?php

/**
 * TGS POS Expiring Products Handler
 * 
 * Quản lý sản phẩm sắp hết hạn trong POS
 * 
 * @package tgs_pos
 * @subpackage Integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Expiring_Products
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // AJAX endpoint để lấy danh sách sản phẩm sắp hết hạn
        add_action('wp_ajax_tgs_pos_get_expiring_products', [__CLASS__, 'ajax_get_expiring_products']);
    }

    /**
     * AJAX: Lấy danh sách sản phẩm sắp hết hạn
     * Sử dụng bảng wp_global_product_lots
     * 
     * @param int $days Số ngày (mặc định 30)
     * @return array
     */
    public static function ajax_get_expiring_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $days = intval($_POST['days'] ?? 0);
        $days = max(0, min(365, $days)); // 0 = không giới hạn ngưỡng cảnh báo
        $hsd_filter = sanitize_key($_POST['hsd_filter'] ?? 'all');
        $tracking_filter = sanitize_key($_POST['tracking_filter'] ?? 'all');
        if (!in_array($hsd_filter, ['all', 'has_hsd'], true)) {
            $hsd_filter = 'all';
        }
        if (!in_array($tracking_filter, ['all', 'tracking', 'non_tracking'], true)) {
            $tracking_filter = 'all';
        }
        $debug_enabled = self::is_debug_requested();

        $payload = self::build_date_monitor_payload($days, $debug_enabled, $hsd_filter, $tracking_filter);
        if (is_wp_error($payload)) {
            $error_data = ['message' => $payload->get_error_message()];
            if ($debug_enabled) {
                $error_data['debug'] = [
                    'days_filter' => $days,
                    'hsd_filter' => $hsd_filter,
                    'tracking_filter' => $tracking_filter,
                    'db_last_error' => self::get_db_last_error(),
                ];
            }
            wp_send_json_error($error_data);
            return;
        }

        wp_send_json_success($payload);
        return;
    }

    /**
     * Lấy danh sách sản phẩm sắp hết hạn (PHP function, không qua AJAX)
     * Sử dụng bảng wp_global_product_lots
     * 
     * @param int $days Số ngày
     * @return array
     */
    public static function get_expiring_products($days = 30)
    {
        return self::build_date_monitor_payload(max(0, min(365, intval($days))), false, 'all', 'all');
    }

    private static function build_date_monitor_payload($days, $debug_enabled = false, $hsd_filter = 'all', $tracking_filter = 'all')
    {
        global $wpdb;

        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $product_table = $wpdb->prefix . 'local_product_name';
        $blog_id = get_current_blog_id();
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        if ($wpdb->get_var("SHOW TABLES LIKE '$product_table'") !== $product_table) {
            return new WP_Error('missing_product_table', 'Bảng sản phẩm không tồn tại');
        }

        $exp_date_limit = $days > 0
            ? date('Y-m-d', strtotime("+{$days} days"))
            : null;

        $tracking_products = self::get_tracking_products($lot_table, $product_table, $blog_id, $active_status, $exp_date_limit, $hsd_filter);
        $non_tracking_products = self::get_non_tracking_products($product_table, $exp_date_limit, $hsd_filter);

        if ($tracking_filter === 'tracking') {
            $non_tracking_products = [];
        } elseif ($tracking_filter === 'non_tracking') {
            $tracking_products = [];
        }

        $debug_payload = null;
        if ($debug_enabled) {
            $debug_payload = self::build_debug_payload(
                $lot_table,
                $product_table,
                $blog_id,
                $active_status,
                $exp_date_limit,
                $tracking_products,
                $non_tracking_products
            );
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

        if ($debug_payload !== null) {
            $payload['debug'] = $debug_payload;
        }

        return $payload;
    }

    private static function get_tracking_products($lot_table, $product_table, $blog_id, $active_status, $exp_date_limit, $hsd_filter = 'all')
    {
        global $wpdb;

        $sql = "SELECT
                p.local_product_name_id AS product_id,
                p.local_product_name AS product_name,
                p.local_product_barcode_main AS barcode_main,
                p.local_product_sku AS sku,
                p.local_product_thumbnail AS image,
                COALESCE(p.local_product_price_after_tax, p.local_product_price, 0) AS sale_price,
                l.global_product_lot_id AS lot_id,
                l.exp_date
             FROM $lot_table l
             INNER JOIN $product_table p ON l.local_product_name_id = p.local_product_name_id
             WHERE l.is_deleted = 0
               AND p.is_deleted = 0
               AND COALESCE(p.local_product_is_tracking, 0) = 1
               AND l.to_blog_id = %d
               AND l.local_product_lot_is_active = %d";

        $params = [$blog_id, $active_status];

        if (!empty($exp_date_limit)) {
            if ($hsd_filter === 'has_hsd') {
                $sql .= " AND l.exp_date IS NOT NULL
                          AND TRIM(CAST(l.exp_date AS CHAR)) != ''
                          AND l.exp_date <= %s";
                $params[] = $exp_date_limit;
            } else {
                $sql .= " AND (
                            l.exp_date IS NULL
                            OR TRIM(CAST(l.exp_date AS CHAR)) = ''
                            OR l.exp_date <= %s
                          )";
                $params[] = $exp_date_limit;
            }
        }

        $sql .= " ORDER BY p.local_product_name ASC, l.exp_date ASC, l.global_product_lot_id DESC
                  LIMIT 5000";

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params)) ?: [];

        $products = [];
        foreach ($rows as $row) {
            $product_id = intval($row->product_id);
            $raw_exp_date = trim((string) ($row->exp_date ?? ''));
            $is_no_hsd = $raw_exp_date === '' || $raw_exp_date === '0000-00-00';
            if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
                continue;
            }

            $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
            $exp_label = $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date);
            $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);

            if (!isset($products[$product_id])) {
                $products[$product_id] = [
                    'product_id' => $product_id,
                    'product_name' => (string) $row->product_name,
                    'barcode_main' => (string) ($row->barcode_main ?? ''),
                    'sku' => (string) ($row->sku ?? ''),
                    'image' => !empty($row->image) ? $row->image : TMDPOS_PLUGIN_URL . 'assets/images/default.png',
                    'sale_price' => floatval($row->sale_price ?? 0),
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
            if (
                $days_remaining !== null
                && (
                    $products[$product_id]['min_days_remaining'] === null
                    || $days_remaining < $products[$product_id]['min_days_remaining']
                )
            ) {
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

            $entry_index = $products[$product_id]['_expiry_index'][$exp_key];
            $products[$product_id]['expiry_entries'][$entry_index]['quantity'] += 1;
        }

        foreach ($products as &$product) {
            $product['total_entries'] = count($product['expiry_entries']);
            $product['total_lots'] = $product['total_entries'];
            if ($product['min_days_remaining'] === null && !empty($product['expiry_entries'])) {
                $product['earliest_exp_date'] = '';
                $product['earliest_exp_date_formatted'] = 'Không HSD';
            }
            unset($product['_expiry_index']);
        }
        unset($product);

        // Chỉ giữ sản phẩm có số lượng > 0
        $products = array_values(array_filter($products, static function ($product) {
            return intval($product['total_qty'] ?? 0) > 0;
        }));

        self::sort_products($products);

        return $products;
    }

    private static function get_non_tracking_products($product_table, $exp_date_limit, $hsd_filter = 'all')
    {
        global $wpdb;

        $parent_rows = $wpdb->get_results(
            "SELECT
                local_product_name_id AS product_id,
                local_product_name AS product_name,
                local_product_barcode_main AS barcode_main,
                local_product_sku AS sku,
                local_product_thumbnail AS image,
                local_product_hsd AS parent_hsd,
                COALESCE(local_product_price_after_tax, local_product_price, 0) AS sale_price,
                COALESCE(local_product_quantity_no_tracking, 0) AS own_quantity
             FROM $product_table
             WHERE is_deleted = 0
               AND COALESCE(local_product_is_tracking, 0) = 0
               AND (local_product_status != 'inactive' OR local_product_status IS NULL)
               AND (local_product_parent_sku IS NULL OR local_product_parent_sku = '')"
        ) ?: [];

        if (empty($parent_rows)) {
            return [];
        }

        $products = [];
        $parents_by_sku = [];
        $parent_skus = [];

        foreach ($parent_rows as $parent) {
            $product_id = intval($parent->product_id);
            $sku = (string) ($parent->sku ?? '');

            $products[$product_id] = [
                'product_id' => $product_id,
                'product_name' => (string) $parent->product_name,
                'barcode_main' => (string) ($parent->barcode_main ?? ''),
                'sku' => $sku,
                'image' => !empty($parent->image) ? $parent->image : TMDPOS_PLUGIN_URL . 'assets/images/default.png',
                'sale_price' => floatval($parent->sale_price ?? 0),
                'is_tracking' => false,
                'total_qty' => 0,
                'total_entries' => 0,
                'earliest_exp_date' => '',
                'earliest_exp_date_formatted' => 'Không HSD',
                'min_days_remaining' => null,
                'expiry_entries' => [],
                '_expiry_index' => [],
                '_has_children' => false,
                '_own_hsd' => (string) ($parent->parent_hsd ?? ''),
                '_own_quantity' => intval($parent->own_quantity ?? 0),
            ];

            if ($sku !== '') {
                $parents_by_sku[$sku] = $product_id;
                $parent_skus[] = $sku;
            }
        }

        $parent_skus = array_values(array_unique($parent_skus));
        $child_rows = [];

        if (!empty($parent_skus)) {
            $placeholders = implode(', ', array_fill(0, count($parent_skus), '%s'));
            $child_sql = "SELECT
                    local_product_parent_sku AS parent_sku,
                    local_product_sku AS child_sku,
                    local_product_hsd AS exp_date,
                    COALESCE(local_product_quantity_no_tracking, 0) AS quantity
                 FROM $product_table
                 WHERE is_deleted = 0
                   AND local_product_parent_sku IN ($placeholders)
                   AND (local_product_status != 'inactive' OR local_product_status IS NULL)";

            $child_params = $parent_skus;

            if (!empty($exp_date_limit)) {
                if ($hsd_filter === 'has_hsd') {
                    $child_sql .= " AND local_product_hsd IS NOT NULL
                                    AND TRIM(CAST(local_product_hsd AS CHAR)) != ''
                                    AND local_product_hsd != '0000-00-00'
                                    AND local_product_hsd <= %s";
                    $child_params[] = $exp_date_limit;
                } else {
                    $child_sql .= " AND (
                        local_product_hsd IS NULL
                        OR TRIM(CAST(local_product_hsd AS CHAR)) = ''
                        OR local_product_hsd = '0000-00-00'
                        OR local_product_hsd <= %s
                    )";
                    $child_params[] = $exp_date_limit;
                }
            }

            $child_rows = $wpdb->get_results($wpdb->prepare($child_sql, ...$child_params)) ?: [];
        }

        foreach ($child_rows as $child) {
            $parent_sku = (string) ($child->parent_sku ?? '');
            if ($parent_sku === '' || !isset($parents_by_sku[$parent_sku])) {
                continue;
            }

            $product_id = $parents_by_sku[$parent_sku];
            $raw_exp_date = trim((string) ($child->exp_date ?? ''));
            $is_no_hsd = $raw_exp_date === '' || $raw_exp_date === '0000-00-00';
            if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
                continue;
            }

            $qty = intval($child->quantity ?? 0);
            if ($qty <= 0) {
                continue;
            }

            $products[$product_id]['_has_children'] = true;
            $products[$product_id]['total_qty'] += $qty;

            $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
            $exp_label = $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date);
            $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);

            if (
                $days_remaining !== null
                && (
                    $products[$product_id]['min_days_remaining'] === null
                    || $days_remaining < $products[$product_id]['min_days_remaining']
                )
            ) {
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

            $entry_index = $products[$product_id]['_expiry_index'][$exp_key];
            $products[$product_id]['expiry_entries'][$entry_index]['quantity'] += $qty;
            $products[$product_id]['expiry_entries'][$entry_index]['child_count']++;
            if (!empty($child->child_sku)) {
                $products[$product_id]['expiry_entries'][$entry_index]['child_skus'][] = (string) $child->child_sku;
            }
        }

        // Nếu parent không có con HSD thì dùng số lượng trực tiếp trên parent.
        foreach ($products as &$product) {
            if ($product['_has_children']) {
                continue;
            }

            $own_qty = intval($product['_own_quantity'] ?? 0);
            if ($own_qty <= 0) {
                continue;
            }

            $raw_exp_date = trim((string) ($product['_own_hsd'] ?? ''));
            $is_no_hsd = $raw_exp_date === '' || $raw_exp_date === '0000-00-00';
            if ($hsd_filter === 'has_hsd' && $is_no_hsd) {
                continue;
            }

            if (!empty($exp_date_limit) && !$is_no_hsd) {
                $timestamp = strtotime($raw_exp_date);
                if ($timestamp !== false && strtotime($exp_date_limit) !== false && $timestamp > strtotime($exp_date_limit)) {
                    continue;
                }
            }

            $product['total_qty'] = $own_qty;
            $exp_key = $is_no_hsd ? '__NO_HSD__' : $raw_exp_date;
            $exp_label = $is_no_hsd ? 'Không HSD' : self::format_date($raw_exp_date);
            $days_remaining = $is_no_hsd ? null : self::calculate_days_remaining($raw_exp_date);
            $product['min_days_remaining'] = $days_remaining;
            $product['earliest_exp_date'] = $is_no_hsd ? '' : $raw_exp_date;
            $product['earliest_exp_date_formatted'] = $exp_label;
            $product['_expiry_index'][$exp_key] = 0;
            $product['expiry_entries'][] = [
                'entry_type' => 'hsd',
                'entry_id' => $exp_key,
                'lot_id' => $exp_key,
                'label' => $exp_label,
                'barcode' => '',
                'lot_code' => '',
                'quantity' => $own_qty,
                'exp_date' => $exp_key,
                'exp_date_formatted' => $exp_label,
                'mfg_date' => '',
                'days_remaining' => $days_remaining,
                'child_count' => 0,
                'child_skus' => [],
            ];
        }
        unset($product);

        foreach ($products as &$product) {
            foreach ($product['expiry_entries'] as &$entry) {
                $entry['child_skus'] = array_values(array_unique($entry['child_skus']));
            }
            unset($entry);

            $product['total_entries'] = count($product['expiry_entries']);
            $product['total_lots'] = $product['total_entries'];

            if ($product['min_days_remaining'] === null && !empty($product['expiry_entries'])) {
                $product['earliest_exp_date'] = '';
                $product['earliest_exp_date_formatted'] = 'Không HSD';
            }

            unset($product['_expiry_index'], $product['_has_children'], $product['_own_hsd'], $product['_own_quantity']);
        }
        unset($product);

        // Chỉ giữ sản phẩm có số lượng > 0
        $products = array_values(array_filter($products, static function ($product) {
            return intval($product['total_qty'] ?? 0) > 0;
        }));

        self::sort_products($products);

        return $products;
    }

    private static function build_summary(array $tracking_products, array $non_tracking_products)
    {
        $tracking_qty = 0;
        $tracking_entries = 0;
        foreach ($tracking_products as $product) {
            $tracking_qty += intval($product['total_qty'] ?? 0);
            $tracking_entries += intval($product['total_entries'] ?? 0);
        }

        $non_tracking_qty = 0;
        $non_tracking_entries = 0;
        foreach ($non_tracking_products as $product) {
            $non_tracking_qty += intval($product['total_qty'] ?? 0);
            $non_tracking_entries += intval($product['total_entries'] ?? 0);
        }

        return [
            'total_products' => count($tracking_products) + count($non_tracking_products),
            'tracking_products' => count($tracking_products),
            'tracking_entries' => $tracking_entries,
            'tracking_qty' => $tracking_qty,
            'non_tracking_products' => count($non_tracking_products),
            'non_tracking_entries' => $non_tracking_entries,
            'non_tracking_qty' => $non_tracking_qty,
        ];
    }

    private static function build_legacy_products(array $tracking_products, array $non_tracking_products)
    {
        $legacy_products = [];

        foreach (array_merge($non_tracking_products, $tracking_products) as $product) {
            $product['lots'] = $product['expiry_entries'] ?? [];
            $product['woo_product_id'] = null;
            if (!isset($product['total_lots'])) {
                $product['total_lots'] = intval($product['total_entries'] ?? 0);
            }
            $legacy_products[] = $product;
        }

        self::sort_products($legacy_products);

        return $legacy_products;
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
        $interval = $today->diff($exp_date);

        return (int) $interval->format('%r%a');
    }

    private static function format_date($date_value)
    {
        if (empty($date_value)) {
            return '';
        }

        $timestamp = strtotime((string) $date_value);
        if ($timestamp === false) {
            return '';
        }

        return date('d/m/Y', $timestamp);
    }

    private static function sort_products(array &$products)
    {
        usort($products, static function ($left, $right) {
            $days_compare = intval($left['min_days_remaining'] ?? PHP_INT_MAX) <=> intval($right['min_days_remaining'] ?? PHP_INT_MAX);
            if ($days_compare !== 0) {
                return $days_compare;
            }

            return strcasecmp((string) ($left['product_name'] ?? ''), (string) ($right['product_name'] ?? ''));
        });
    }

    private static function is_debug_requested()
    {
        return isset($_POST['debug']) && strval($_POST['debug']) === '1';
    }

    private static function get_db_last_error()
    {
        global $wpdb;
        return !empty($wpdb->last_error) ? $wpdb->last_error : '';
    }

    private static function build_debug_payload($lot_table, $product_table, $blog_id, $active_status, $exp_date_limit, array $tracking_products, array $non_tracking_products)
    {
        global $wpdb;

        $has_lot_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lot_table)) === $lot_table;
        $has_product_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $product_table)) === $product_table;

        $tracking_sql = "SELECT COUNT(*)
                         FROM $lot_table l
                         INNER JOIN $product_table p ON l.local_product_name_id = p.local_product_name_id
                         WHERE l.is_deleted = 0
                           AND p.is_deleted = 0
                           AND l.to_blog_id = %d
                           AND l.local_product_lot_is_active = %d
                           AND l.exp_date IS NOT NULL
                           AND TRIM(CAST(l.exp_date AS CHAR)) != ''";
        $tracking_params = [$blog_id, $active_status];
        if (!empty($exp_date_limit)) {
            $tracking_sql .= ' AND l.exp_date <= %s';
            $tracking_params[] = $exp_date_limit;
        }

        $non_tracking_sql = "SELECT COUNT(*)
                             FROM $product_table child
                             INNER JOIN $product_table parent
                                ON parent.local_product_sku = child.local_product_parent_sku
                               AND parent.is_deleted = 0
                               AND parent.local_product_sku IS NOT NULL
                               AND parent.local_product_sku != ''
                             WHERE child.is_deleted = 0
                               AND child.local_product_status != 'inactive'
                               AND child.local_product_parent_sku IS NOT NULL
                               AND child.local_product_parent_sku != ''
                               AND (
                                    child.local_product_hsd IS NULL
                                    OR child.local_product_hsd = '0000-00-00'
                                    OR TRIM(CAST(child.local_product_hsd AS CHAR)) = ''
                                    OR child.local_product_hsd >= '1900-01-01'
                               )";
        $non_tracking_params = [];
        if (!empty($exp_date_limit)) {
            $non_tracking_sql .= " AND (
                child.local_product_hsd IS NULL
                OR child.local_product_hsd = '0000-00-00'
                OR TRIM(CAST(child.local_product_hsd AS CHAR)) = ''
                OR child.local_product_hsd <= %s
            )";
            $non_tracking_params[] = $exp_date_limit;
        }

        $tracking_row_count = 0;
        $non_tracking_row_count = 0;

        if ($has_lot_table && $has_product_table) {
            $tracking_row_count = intval($wpdb->get_var($wpdb->prepare($tracking_sql, ...$tracking_params)));
        }
        if ($has_product_table) {
            if (!empty($non_tracking_params)) {
                $non_tracking_row_count = intval($wpdb->get_var($wpdb->prepare($non_tracking_sql, ...$non_tracking_params)));
            } else {
                $non_tracking_row_count = intval($wpdb->get_var($non_tracking_sql));
            }
        }

        return [
            'blog_id' => intval($blog_id),
            'days_filter' => isset($_POST['days']) ? intval($_POST['days']) : null,
            'exp_date_limit' => $exp_date_limit,
            'has_product_table' => $has_product_table,
            'has_lot_table' => $has_lot_table,
            'tracking_sql_row_count' => $tracking_row_count,
            'non_tracking_sql_row_count' => $non_tracking_row_count,
            'tracking_products_count' => count($tracking_products),
            'non_tracking_products_count' => count($non_tracking_products),
            'tracking_first_product' => $tracking_products[0]['product_name'] ?? '',
            'non_tracking_first_product' => $non_tracking_products[0]['product_name'] ?? '',
            'db_last_error' => self::get_db_last_error(),
        ];
    }
}

// Initialize
TGS_POS_Expiring_Products::init();
