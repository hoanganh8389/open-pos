<?php

/**
 * TGS POS AJAX PO Request Handler
 *
 * Create transfer request from POS and save to PO Adjustment global tables.
 *
 * @package tgs_pos
 * @subpackage Functions\AJAX
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_PO_Request
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_poa_get_destinations', [__CLASS__, 'get_destinations']);
        add_action('wp_ajax_tgs_pos_poa_search_products', [__CLASS__, 'search_products']);
        add_action('wp_ajax_tgs_pos_poa_create_request', [__CLASS__, 'create_request']);
        add_action('wp_ajax_tgs_pos_poa_list_requests', [__CLASS__, 'list_requests']);
        add_action('wp_ajax_tgs_pos_poa_get_request_detail', [__CLASS__, 'get_request_detail']);
    }

    private static function check()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Vui lòng đăng nhập trước.'], 401);
        }

        check_ajax_referer('tmd_pos_nonce', 'nonce');
    }

    private static function table_exists($table_name)
    {
        global $wpdb;
        return ((string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name);
    }

    private static function get_blog_name_safe($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0) {
            return '';
        }

        $details = get_blog_details($blog_id);
        if ($details && !empty($details->blogname)) {
            return (string) $details->blogname;
        }

        return 'Blog #' . $blog_id;
    }

    private static function get_receive_shop_options()
    {
        $current_blog_id = (int) get_current_blog_id();
        $shops = [];

        $sites_info = [];
        if (class_exists('TGS_Hierarchy_Data') && method_exists('TGS_Hierarchy_Data', 'get_sites_info')) {
            $sites_info = TGS_Hierarchy_Data::get_sites_info();
            if (!is_array($sites_info)) {
                $sites_info = [];
            }
        }

        $children_map = [];
        if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'get_children_count_map')) {
            $children_map = TGS_POA_Helper::get_children_count_map();
            if (!is_array($children_map)) {
                $children_map = [];
            }
        }

        $sites = get_sites([
            'number'   => 0,
            'archived' => 0,
            'deleted'  => 0,
            'spam'     => 0,
        ]);

        foreach ($sites as $site) {
            $blog_id = (int) $site->blog_id;
            if ($blog_id <= 0 || $blog_id === $current_blog_id) {
                continue;
            }

            $is_warehouse = false;
            if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'is_warehouse')) {
                $is_warehouse = (bool) TGS_POA_Helper::is_warehouse($blog_id, $sites_info, $children_map);
            } elseif (!empty($sites_info[$blog_id]['type'])) {
                $is_warehouse = ((string) $sites_info[$blog_id]['type'] === 'warehouse');
            }

            if ($is_warehouse) {
                continue;
            }

            $name = '';
            if (!empty($sites_info[$blog_id]['name'])) {
                $name = (string) $sites_info[$blog_id]['name'];
            }
            if ($name === '') {
                $name = self::get_blog_name_safe($blog_id);
            }

            $address = '';
            switch_to_blog($blog_id);
            $address = (string) get_option('tgs_shop_address', '');
            restore_current_blog();

            $shops[] = [
                'id'      => $blog_id,
                'name'    => $name,
                'address' => trim($address),
            ];
        }

        usort($shops, function ($a, $b) {
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        return $shops;
    }

    public static function get_destinations()
    {
        self::check();

        $current_blog_id = (int) get_current_blog_id();
        wp_send_json_success([
            'current_blog_id'      => $current_blog_id,
            'current_shop_name'    => self::get_blog_name_safe($current_blog_id),
            'current_shop_address' => (string) get_option('tgs_shop_address', ''),
            'shops'                => self::get_receive_shop_options(),
        ]);
    }

    public static function search_products()
    {
        self::check();

        global $wpdb;

        $blog_id = (int) get_current_blog_id();
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 30;
        $limit = max(1, min(100, $limit));

        $table = $wpdb->prefix . 'local_product_name';
        if (!self::table_exists($table)) {
            wp_send_json_success(['rows' => []]);
        }

        $base_sql = "SELECT local_product_name_id AS product_id,
                            local_product_sku AS sku,
                            local_product_name AS name,
                            COALESCE(local_product_unit, '') AS unit,
                            COALESCE(local_product_price_after_tax, local_product_price, 0) AS unit_price,
                            COALESCE(local_product_is_tracking, 0) AS is_tracking,
                            COALESCE(local_product_quantity_no_tracking, 0) AS own_qty
                     FROM {$table}
                     WHERE (is_deleted = 0 OR is_deleted IS NULL)
                       AND (local_product_status != 'inactive' OR local_product_status IS NULL)
                       AND (local_product_parent_sku IS NULL OR local_product_parent_sku = '')";

        $query = trim($query);
        $rows = [];
        if ($query === '') {
            $sql = $base_sql . ' ORDER BY local_product_name_id DESC LIMIT %d';
            $rows = $wpdb->get_results($wpdb->prepare($sql, $limit), ARRAY_A) ?: [];
        } else {
            $tokens = array_values(array_filter(
                preg_split('/\s+/u', $query) ?: [],
                function ($token) {
                    return trim($token) !== '';
                }
            ));
            if (count($tokens) > 5) {
                $tokens = array_slice($tokens, 0, 5);
            }

            $conditions = [];
            $args = [];
            foreach ($tokens as $token) {
                $conditions[] = "CONCAT_WS(' ', local_product_sku, local_product_name) LIKE %s";
                $args[] = '%' . $wpdb->esc_like($token) . '%';
            }

            $sql = $base_sql
                . ' AND ' . implode(' AND ', $conditions)
                . ' ORDER BY (local_product_sku LIKE %s) DESC, local_product_name_id DESC LIMIT %d';

            $args[] = $tokens[0] . '%';
            $args[] = $limit;

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$args), ARRAY_A) ?: [];
        }

        if (empty($rows)) {
            wp_send_json_success(['rows' => []]);
        }

        $tracking_ids = [];
        $parent_skus = [];
        foreach ($rows as $row) {
            $is_tracking = intval($row['is_tracking'] ?? 0) === 1;
            if ($is_tracking) {
                $pid = intval($row['product_id'] ?? 0);
                if ($pid > 0) {
                    $tracking_ids[] = $pid;
                }
                continue;
            }

            $sku = (string) ($row['sku'] ?? '');
            if ($sku !== '') {
                $parent_skus[] = $sku;
            }
        }

        $tracking_ids = array_values(array_unique($tracking_ids));
        $parent_skus = array_values(array_unique($parent_skus));

        $tracking_map = [];
        if (!empty($tracking_ids) && self::table_exists($lot_table)) {
            $ph = implode(',', array_fill(0, count($tracking_ids), '%d'));
            $tracking_sql = "SELECT local_product_name_id AS product_id, COUNT(*) AS qty
                             FROM {$lot_table}
                             WHERE is_deleted = 0
                               AND to_blog_id = %d
                               AND local_product_lot_is_active = %d
                               AND local_product_name_id IN ({$ph})
                             GROUP BY local_product_name_id";

            $tracking_params = array_merge([$blog_id, $active_status], $tracking_ids);
            $tracking_rows = $wpdb->get_results($wpdb->prepare($tracking_sql, ...$tracking_params), ARRAY_A) ?: [];
            foreach ($tracking_rows as $tr) {
                $tracking_map[intval($tr['product_id'] ?? 0)] = intval($tr['qty'] ?? 0);
            }
        }

        $child_map = [];
        if (!empty($parent_skus)) {
            $ph = implode(',', array_fill(0, count($parent_skus), '%s'));
            $child_sql = "SELECT local_product_parent_sku AS parent_sku,
                                 COUNT(*) AS child_count,
                                 COALESCE(SUM(COALESCE(local_product_quantity_no_tracking, 0)), 0) AS qty
                          FROM {$table}
                          WHERE is_deleted = 0
                            AND (local_product_status != 'inactive' OR local_product_status IS NULL)
                            AND local_product_parent_sku IN ({$ph})
                          GROUP BY local_product_parent_sku";

            $child_rows = $wpdb->get_results($wpdb->prepare($child_sql, ...$parent_skus), ARRAY_A) ?: [];
            foreach ($child_rows as $child) {
                $parent_sku = (string) ($child['parent_sku'] ?? '');
                if ($parent_sku === '') {
                    continue;
                }
                $child_map[$parent_sku] = [
                    'child_count' => intval($child['child_count'] ?? 0),
                    'qty' => intval(round(floatval($child['qty'] ?? 0))),
                ];
            }
        }

        $out = [];
        foreach ($rows as $row) {
            $product_id = intval($row['product_id'] ?? 0);
            $sku = (string) ($row['sku'] ?? '');
            $is_tracking = intval($row['is_tracking'] ?? 0) === 1;

            $qty = 0;
            if ($is_tracking) {
                $qty = intval($tracking_map[$product_id] ?? 0);
            } else {
                $child_info = $child_map[$sku] ?? null;
                if ($child_info && intval($child_info['child_count']) > 0) {
                    $qty = intval($child_info['qty'] ?? 0);
                } else {
                    $qty = intval(round(floatval($row['own_qty'] ?? 0)));
                }
            }

            $out[] = [
                'product_id' => $product_id,
                'sku' => $sku,
                'name' => (string) ($row['name'] ?? ''),
                'unit' => (string) ($row['unit'] ?? ''),
                'unit_price' => floatval($row['unit_price'] ?? 0),
                'qty' => $qty,
                'is_tracking' => $is_tracking ? 1 : 0,
            ];
        }

        wp_send_json_success(['rows' => $out]);
    }

    private static function gen_po_code($intent)
    {
        $prefix = 'POA';
        if ($intent === 'shop_transfer_to_shop') {
            $prefix = 'PCSH';
        }

        return $prefix . '-' . gmdate('ymd', current_time('timestamp')) . '-' . substr(strtoupper(wp_generate_password(5, false, false)), 0, 5);
    }

    private static function get_stock_config_map($request_blog_id)
    {
        if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'get_stock_configs')) {
            $configs = TGS_POA_Helper::get_stock_configs((int) $request_blog_id);
            return is_array($configs) ? $configs : [];
        }

        return [];
    }

    private static function get_current_stock_map($request_blog_id, $skus)
    {
        if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'get_current_stock_map')) {
            $stocks = TGS_POA_Helper::get_current_stock_map((int) $request_blog_id, $skus);
            return is_array($stocks) ? $stocks : [];
        }

        global $wpdb;

        $stocks = [];
        $table = $wpdb->get_blog_prefix((int) $request_blog_id) . 'local_product_name';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : $wpdb->base_prefix . 'global_product_lots';
        $blog_id = (int) $request_blog_id;
        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;

        $skus = array_values(array_unique(array_filter(array_map('trim', (array) $skus), function ($sku) {
            return $sku !== '';
        })));

        if (!self::table_exists($table) || empty($skus)) {
            return $stocks;
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $sql = "SELECT local_product_name_id AS product_id,
                       local_product_sku AS sku,
                       COALESCE(local_product_is_tracking, 0) AS is_tracking,
                       COALESCE(local_product_quantity_no_tracking, 0) AS own_qty
                FROM {$table}
                WHERE local_product_sku IN ({$placeholders})
                  AND is_deleted = 0";

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];
        $tracking_ids = [];
        foreach ($rows as $row) {
            if (intval($row['is_tracking'] ?? 0) === 1) {
                $tracking_ids[] = intval($row['product_id'] ?? 0);
            }
        }

        $tracking_ids = array_values(array_unique(array_filter($tracking_ids)));
        $tracking_map = [];
        if (!empty($tracking_ids) && self::table_exists($lot_table)) {
            $ph = implode(',', array_fill(0, count($tracking_ids), '%d'));
            $tracking_sql = "SELECT local_product_name_id AS product_id, COUNT(*) AS qty
                             FROM {$lot_table}
                             WHERE local_product_name_id IN ({$ph})
                               AND to_blog_id = %d
                               AND is_deleted = 0
                               AND local_product_lot_is_active = %d
                             GROUP BY local_product_name_id";
            $tracking_rows = $wpdb->get_results($wpdb->prepare($tracking_sql, ...array_merge($tracking_ids, [$blog_id, $active_status])), ARRAY_A) ?: [];
            foreach ($tracking_rows as $tr) {
                $tracking_map[intval($tr['product_id'] ?? 0)] = intval($tr['qty'] ?? 0);
            }
        }

        foreach ($rows as $row) {
            $sku = (string) ($row['sku'] ?? '');
            if ($sku === '') {
                continue;
            }

            $is_tracking = intval($row['is_tracking'] ?? 0) === 1;
            if ($is_tracking) {
                $stocks[$sku] = (float) ($tracking_map[intval($row['product_id'] ?? 0)] ?? 0);
                continue;
            }

            $own_qty = intval(round(floatval($row['own_qty'] ?? 0)));
            $children_sum = $wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(local_product_quantity_no_tracking), 0)
                 FROM {$table}
                 WHERE local_product_parent_sku = %s
                   AND is_deleted = 0",
                $sku
            ));

            $child_count = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$table}
                 WHERE local_product_parent_sku = %s
                   AND is_deleted = 0",
                $sku
            ));

            if (intval($child_count) > 0) {
                $stocks[$sku] = (float) ($children_sum ?: 0);
                continue;
            }

            $stocks[$sku] = (float) $own_qty;
        }

        return $stocks;
    }

    private static function detect_source_kind($request_blog_id)
    {
        if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'is_warehouse')) {
            return TGS_POA_Helper::is_warehouse((int) $request_blog_id) ? 'warehouse' : 'shop';
        }

        return 'shop';
        }
    
    public static function create_request()
    {
        self::check();

        global $wpdb;

        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        $table_item   = $wpdb->base_prefix . 'global_po_adjustment_item';

        if (!self::table_exists($table_header) || !self::table_exists($table_item)) {
            wp_send_json_error([
                'message' => 'Thiếu bảng PO Adjustment. Vui lòng kích hoạt plugin tgs_po_adjustment trước.',
            ]);
        }

        $request_blog_id = (int) get_current_blog_id();
        $receive_blog_id = isset($_POST['receive_blog_id']) ? (int) $_POST['receive_blog_id'] : 0;
        $note            = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $items_raw       = isset($_POST['items']) ? wp_unslash($_POST['items']) : '';

        if ($receive_blog_id <= 0) {
            wp_send_json_error(['message' => 'Vui lòng chọn shop nhận.']);
        }
        if ($receive_blog_id === $request_blog_id) {
            wp_send_json_error(['message' => 'Shop nhận phải khác shop hiện tại.']);
        }

        $items = is_string($items_raw) ? json_decode($items_raw, true) : (array) $items_raw;
        if (!is_array($items) || empty($items)) {
            wp_send_json_error(['message' => 'Phiếu chưa có dòng sản phẩm nào.']);
        }

        $items = array_values(array_filter($items, function ($item) {
            $sku = isset($item['sku']) ? trim((string) $item['sku']) : '';
            $qty = isset($item['quantity']) ? (float) $item['quantity'] : 0;
            return $sku !== '' && $qty > 0;
        }));

        if (empty($items)) {
            wp_send_json_error(['message' => 'Tất cả dòng không hợp lệ (thiếu SKU hoặc số lượng <= 0).']);
        }

        $request_blog_name  = self::get_blog_name_safe($request_blog_id);
        $transfer_blog_id   = $request_blog_id;

        $transfer_blog_name = $request_blog_name;
        $receive_blog_name  = self::get_blog_name_safe($receive_blog_id);

        $intent = 'shop_transfer_to_shop';
        $source_kind = self::detect_source_kind($request_blog_id);

        $skus = array_values(array_unique(array_map(function ($row) {
            return (string) ($row['sku'] ?? '');
        }, $items)));

        $stock_map = self::get_current_stock_map($request_blog_id, $skus);
        $config_map = self::get_stock_config_map($request_blog_id);

        $total_items = count($items);
        $total_quantity = 0;
        foreach ($items as $item) {
            $total_quantity += (float) ($item['quantity'] ?? 0);
        }

        $final_note = $note;

        $now = current_time('mysql');
        $uid = (int) get_current_user_id();

        $po_id = 0;
        $po_code = '';
        $max_tries = 5;

        for ($i = 0; $i < $max_tries; $i++) {
            $po_code = self::gen_po_code($intent);
            $ok = $wpdb->insert($table_header, [
                'po_code'            => $po_code,
                'source_kind'        => $source_kind,
                'intent'             => $intent,
                'request_blog_id'    => $request_blog_id,
                'request_blog_name'  => $request_blog_name,
                'transfer_blog_id'   => $transfer_blog_id,
                'transfer_blog_name' => $transfer_blog_name,
                'receive_blog_id'    => $receive_blog_id,
                'receive_blog_name'  => $receive_blog_name,
                'status'             => 'pending',
                'note'               => $final_note,
                'total_items'        => $total_items,
                'total_quantity'     => $total_quantity,
                'created_by'         => $uid ?: null,
                'created_at'         => $now,
                'updated_at'         => $now,
            ]);

            if ($ok !== false) {
                $po_id = (int) $wpdb->insert_id;
                break;
            }

            $last_error = (string) $wpdb->last_error;
            if (stripos($last_error, 'Duplicate entry') === false && stripos($last_error, '1062') === false) {
                break;
            }
        }

        if ($po_id <= 0) {
            wp_send_json_error(['message' => 'Không thể tạo phiếu PO.']);
        }

        foreach ($items as $item) {
            $sku = sanitize_text_field((string) ($item['sku'] ?? ''));
            $name = sanitize_text_field((string) ($item['name'] ?? ''));
            $line_note = sanitize_text_field((string) ($item['note'] ?? ''));
            $qty = (float) ($item['quantity'] ?? 0);

            $cfg = $config_map[$sku] ?? [];
            if ($name === '' && !empty($cfg['name'])) {
                $name = sanitize_text_field((string) $cfg['name']);
            }

            $wpdb->insert($table_item, [
                'po_id'         => $po_id,
                'product_sku'   => $sku,
                'product_name'  => $name,
                'quantity'      => $qty,
                'current_stock' => (float) ($stock_map[$sku] ?? 0),
                'min_qty'       => (int) ($cfg['min'] ?? 0),
                'max_qty'       => (int) ($cfg['max'] ?? 0),
                'note'          => $line_note,
                'created_at'    => $now,
            ]);
        }

        wp_send_json_success([
            'po_id'      => $po_id,
            'po_code'    => $po_code,
            'message'    => 'Đã tạo phiếu đề nghị điều chuyển thành công.',
            'list_url'   => home_url('pos-transfer-request'),
            'detail_url' => admin_url('admin.php?page=tgs-shop-management&view=poa-detail&po_id=' . $po_id),
        ]);
    }

    public static function list_requests()
    {
        self::check();

        global $wpdb;

        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        if (!self::table_exists($table_header)) {
            wp_send_json_success(['rows' => []]);
        }

        $blog_id = (int) get_current_blog_id();
        $sql = "SELECT po_id, po_code, status, intent,
                       request_blog_id, request_blog_name,
                       transfer_blog_id, transfer_blog_name,
                       receive_blog_id, receive_blog_name,
                       total_items, total_quantity,
                       note, created_at, updated_at
                FROM {$table_header}
                WHERE intent = %s
                  AND (request_blog_id = %d OR transfer_blog_id = %d OR receive_blog_id = %d)
                ORDER BY po_id DESC
                LIMIT 500";

        $rows = $wpdb->get_results(
            $wpdb->prepare($sql, 'shop_transfer_to_shop', $blog_id, $blog_id, $blog_id),
            ARRAY_A
        ) ?: [];

        wp_send_json_success(['rows' => $rows]);
    }

    public static function get_request_detail()
    {
        self::check();

        global $wpdb;

        $po_id = isset($_POST['po_id']) ? (int) $_POST['po_id'] : 0;
        if ($po_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã phiếu.']);
        }

        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        $table_item = $wpdb->base_prefix . 'global_po_adjustment_item';
        if (!self::table_exists($table_header) || !self::table_exists($table_item)) {
            wp_send_json_error(['message' => 'Thiếu bảng dữ liệu PO.']);
        }

        $header = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM {$table_header} WHERE po_id = %d", $po_id),
            ARRAY_A
        );
        if (!$header) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu.']);
        }

        $blog_id = (int) get_current_blog_id();
        $allow = (
            intval($header['request_blog_id'] ?? 0) === $blog_id
            || intval($header['transfer_blog_id'] ?? 0) === $blog_id
            || intval($header['receive_blog_id'] ?? 0) === $blog_id
        );
        if (!$allow) {
            wp_send_json_error(['message' => 'Bạn không có quyền xem phiếu này.'], 403);
        }

        $items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT item_id, product_sku, product_name, quantity, current_stock, min_qty, max_qty, note
                 FROM {$table_item}
                 WHERE po_id = %d
                 ORDER BY item_id ASC",
                $po_id
            ),
            ARRAY_A
        ) ?: [];

        $skus = array_values(array_unique(array_filter(array_map(function ($item) {
            return (string) ($item['product_sku'] ?? '');
        }, $items))));
        if (!empty($skus)) {
            $stock_blog_id = intval($header['transfer_blog_id'] ?? 0);
            if ($stock_blog_id <= 0) {
                $stock_blog_id = $blog_id;
            }

            $stock_map = self::get_current_stock_map($stock_blog_id, $skus);
            foreach ($items as &$item) {
                $sku = (string) ($item['product_sku'] ?? '');
                if ($sku !== '' && array_key_exists($sku, $stock_map)) {
                    $item['current_stock'] = $stock_map[$sku];
                }
            }
            unset($item);
        }

        wp_send_json_success([
            'header' => $header,
            'items' => $items,
        ]);
    }
}

TGS_POS_Ajax_PO_Request::init();
