<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($pos_global_products_file)) {
        require_once $pos_global_products_file;
    }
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
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === (string) $table_name;
    }

    private static function get_blog_name_safe($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0) {
            return '';
        }

        $details = get_blog_details($blog_id);
        return ($details && !empty($details->blogname)) ? (string) $details->blogname : 'Blog #' . $blog_id;
    }

    private static function get_receive_shop_options()
    {
        $current_blog_id = (int) get_current_blog_id();
        $shops = [];
        $sites_info = [];
        if (class_exists('TGS_Hierarchy_Data') && method_exists('TGS_Hierarchy_Data', 'get_sites_info')) {
            $sites_info = TGS_Hierarchy_Data::get_sites_info();
            $sites_info = is_array($sites_info) ? $sites_info : [];
        }

        $children_map = [];
        if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'get_children_count_map')) {
            $children_map = TGS_POA_Helper::get_children_count_map();
            $children_map = is_array($children_map) ? $children_map : [];
        }

        $sites = get_sites([
            'number' => 0,
            'archived' => 0,
            'deleted' => 0,
            'spam' => 0,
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
                $is_warehouse = (string) $sites_info[$blog_id]['type'] === 'warehouse';
            }
            if ($is_warehouse) {
                continue;
            }

            $name = (string) ($sites_info[$blog_id]['name'] ?? '');
            if ($name === '') {
                $name = self::get_blog_name_safe($blog_id);
            }

            switch_to_blog($blog_id);
            $address = (string) get_option('tgs_shop_address', '');
            restore_current_blog();

            $shops[] = [
                'id' => $blog_id,
                'name' => $name,
                'address' => trim($address),
            ];
        }

        usort($shops, static function ($a, $b) {
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        return $shops;
    }

    public static function get_destinations()
    {
        self::check();

        $current_blog_id = (int) get_current_blog_id();
        wp_send_json_success([
            'current_blog_id' => $current_blog_id,
            'current_shop_name' => self::get_blog_name_safe($current_blog_id),
            'current_shop_address' => (string) get_option('tgs_shop_address', ''),
            'shops' => self::get_receive_shop_options(),
        ]);
    }

    public static function search_products()
    {
        self::check();

        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            wp_send_json_success(['rows' => []]);
        }

        $blog_id = (int) get_current_blog_id();
        $query = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        $limit = isset($_POST['limit']) ? (int) $_POST['limit'] : 30;
        $limit = max(1, min(100, $limit));

        if (trim($query) === '') {
            $result = TGS_POS_Global_Products::query_products([
                'parent_only' => true,
                'per_page' => $limit,
                'blog_id' => $blog_id,
                'order_by' => 'global_product_name_id',
                'order_dir' => 'DESC',
            ]);
            $products = $result['items'];
        } else {
            $products = TGS_POS_Global_Products::search_products($query, $limit, [
                'parent_only' => true,
                'blog_id' => $blog_id,
            ]);
        }

        $pos_rows = TGS_POS_Global_Products::pos_rows_from_products($products, $blog_id);
        $out = [];
        foreach ($pos_rows as $row) {
            $out[] = [
                'product_id' => (int) $row['id'],
                'sku' => (string) $row['sku'],
                'name' => (string) $row['base_name'],
                'unit' => (string) ($row['unit'] ?? ''),
                'unit_price' => (float) $row['price'],
                'qty' => TGS_POS_Global_Products::normalize_quantity($row['stock_qty'] ?? 0),
                'is_tracking' => !empty($row['is_tracking']) ? 1 : 0,
            ];
        }

        wp_send_json_success(['rows' => $out]);
    }

    private static function gen_po_code($intent)
    {
        $prefix = $intent === 'shop_transfer_to_shop' ? 'PCSH' : 'POA';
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
        $stocks = [];
        $request_blog_id = (int) $request_blog_id;
        $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
            return trim((string) $sku);
        }, (array) $skus))));

        if ($request_blog_id <= 0 || empty($skus) || !class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return $stocks;
        }

        $products = TGS_POS_Global_Products::get_products_by_skus($skus, $request_blog_id);
        $children_by_parent = TGS_POS_Global_Products::get_children_by_parent_skus($skus, $request_blog_id);

        foreach ($skus as $sku) {
            $product = $products[$sku] ?? null;
            if (!$product) {
                $stocks[$sku] = 0;
                continue;
            }

            $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
            if (!$is_tracking && !empty($children_by_parent[$sku])) {
                $sum = 0;
                foreach ($children_by_parent[$sku] as $child) {
                    $sum += (float) ($child['actual_stock'] ?? 0);
                }
                $stocks[$sku] = TGS_POS_Global_Products::normalize_quantity($sum);
                continue;
            }

            $stocks[$sku] = TGS_POS_Global_Products::actual_stock($product);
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
        $table_item = $wpdb->base_prefix . 'global_po_adjustment_item';
        if (!self::table_exists($table_header) || !self::table_exists($table_item)) {
            wp_send_json_error(['message' => 'Thiếu bảng PO Adjustment. Vui lòng kích hoạt plugin tgs_po_adjustment trước.']);
        }

        $request_blog_id = (int) get_current_blog_id();
        $receive_blog_id = isset($_POST['receive_blog_id']) ? (int) $_POST['receive_blog_id'] : 0;
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $items_raw = isset($_POST['items']) ? wp_unslash($_POST['items']) : '';

        if ($receive_blog_id <= 0) {
            wp_send_json_error(['message' => 'Vui lòng chọn shop nhận.']);
        }
        if ($receive_blog_id === $request_blog_id) {
            wp_send_json_error(['message' => 'Shop nhận phải khác shop hiện tại.']);
        }

        $items = is_string($items_raw) ? json_decode($items_raw, true) : (array) $items_raw;
        $items = is_array($items) ? $items : [];
        $items = array_values(array_filter($items, static function ($item) {
            $sku = isset($item['sku']) ? trim((string) $item['sku']) : '';
            $qty = isset($item['quantity']) ? (float) $item['quantity'] : 0;
            return $sku !== '' && $qty > 0;
        }));

        if (empty($items)) {
            wp_send_json_error(['message' => 'Phiếu chưa có dòng sản phẩm hợp lệ.']);
        }

        $request_blog_name = self::get_blog_name_safe($request_blog_id);
        $receive_blog_name = self::get_blog_name_safe($receive_blog_id);
        $intent = 'shop_transfer_to_shop';
        $source_kind = self::detect_source_kind($request_blog_id);

        $skus = array_values(array_unique(array_map(static function ($row) {
            return (string) ($row['sku'] ?? '');
        }, $items)));
        $stock_map = self::get_current_stock_map($request_blog_id, $skus);
        $config_map = self::get_stock_config_map($request_blog_id);

        // Re-check on the server because the stock may change after the search response.
        $requested_by_sku = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['sku'] ?? ''));
            $requested_by_sku[$sku] = ($requested_by_sku[$sku] ?? 0) + (float) ($item['quantity'] ?? 0);
        }
        foreach ($requested_by_sku as $sku => $requested_qty) {
            $available_qty = (float) ($stock_map[$sku] ?? 0);
            if ($requested_qty > $available_qty) {
                wp_send_json_error([
                    'message' => sprintf(
                        'Sản phẩm %s chỉ còn %s, không thể điều chuyển %s.',
                        $sku,
                        TGS_POS_Global_Products::normalize_quantity($available_qty),
                        TGS_POS_Global_Products::normalize_quantity($requested_qty)
                    ),
                ]);
            }
        }

        $total_quantity = 0;
        foreach ($items as $item) {
            $total_quantity += (float) ($item['quantity'] ?? 0);
        }

        $now = current_time('mysql');
        $uid = (int) get_current_user_id();
        $po_id = 0;
        $po_code = '';

        for ($i = 0; $i < 5; $i++) {
            $po_code = self::gen_po_code($intent);
            $ok = $wpdb->insert($table_header, [
                'po_code' => $po_code,
                'source_kind' => $source_kind,
                'intent' => $intent,
                'request_blog_id' => $request_blog_id,
                'request_blog_name' => $request_blog_name,
                'transfer_blog_id' => $request_blog_id,
                'transfer_blog_name' => $request_blog_name,
                'receive_blog_id' => $receive_blog_id,
                'receive_blog_name' => $receive_blog_name,
                'status' => 'pending',
                'note' => $note,
                'total_items' => count($items),
                'total_quantity' => $total_quantity,
                'created_by' => $uid ?: null,
                'created_at' => $now,
                'updated_at' => $now,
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
                'po_id' => $po_id,
                'product_sku' => $sku,
                'product_name' => $name,
                'quantity' => $qty,
                'current_stock' => (float) ($stock_map[$sku] ?? 0),
                'min_qty' => (int) ($cfg['min'] ?? 0),
                'max_qty' => (int) ($cfg['max'] ?? 0),
                'note' => $line_note,
                'created_at' => $now,
            ]);
        }

        wp_send_json_success([
            'po_id' => $po_id,
            'po_code' => $po_code,
            'message' => 'Đã tạo phiếu đề nghị điều chuyển thành công.',
            'list_url' => home_url('pos-transfer-request'),
            'detail_url' => admin_url('admin.php?page=tgs-shop-management&view=poa-detail&po_id=' . $po_id),
        ]);
    }

    public static function list_requests()
    {
        self::check();

        global $wpdb;
        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        if (!self::table_exists($table_header)) {
            wp_send_json_success([
                'rows' => [],
                'pagination' => ['page' => 1, 'per_page' => 50, 'total' => 0, 'total_pages' => 1],
            ]);
        }

        $blog_id = (int) get_current_blog_id();
        $page = max(1, intval($_POST['page'] ?? 1));
        $per_page = 50;
        $offset = ($page - 1) * $per_page;
        $where = [
            'intent = %s',
            '(request_blog_id = %d OR transfer_blog_id = %d OR receive_blog_id = %d)',
        ];
        $args = ['shop_transfer_to_shop', $blog_id, $blog_id, $blog_id];
        $filters = json_decode(wp_unslash($_POST['column_filters'] ?? '{}'), true);
        $filters = is_array($filters) ? $filters : [];
        $text_columns = [
            'code' => 'po_code',
            'from_shop' => "CONCAT_WS(' ', transfer_blog_name, request_blog_name)",
            'to_shop' => 'receive_blog_name',
        ];
        foreach ($text_columns as $key => $column) {
            $value = sanitize_text_field($filters[$key] ?? '');
            if ($value !== '') {
                $where[] = "COALESCE({$column}, '') LIKE %s";
                $args[] = '%' . $wpdb->esc_like($value) . '%';
            }
        }
        $status_filter = sanitize_text_field($filters['status'] ?? '');
        if ($status_filter !== '') {
            $normalized_status = mb_strtolower(remove_accents($status_filter));
            $status_labels = [
                'draft' => 'nhap', 'pending' => 'cho duyet', 'approved' => 'da duyet',
                'rejected' => 'tu choi', 'cancelled' => 'da huy', 'converted' => 'da chuyen doi',
            ];
            $matched_statuses = array_keys(array_filter($status_labels, static function ($label) use ($normalized_status) {
                return mb_strpos($label, $normalized_status) !== false;
            }));
            if (!empty($matched_statuses)) {
                $where[] = 'status IN (' . implode(',', array_fill(0, count($matched_statuses), '%s')) . ')';
                $args = array_merge($args, $matched_statuses);
            } else {
                $where[] = 'status LIKE %s';
                $args[] = '%' . $wpdb->esc_like($status_filter) . '%';
            }
        }
        foreach (['items' => 'total_items', 'quantity' => 'total_quantity'] as $key => $column) {
            $raw_value = trim((string) ($filters[$key] ?? ''));
            $value = preg_replace('/\D+/', '', $raw_value);
            if ($value !== '') {
                $where[] = "CAST({$column} AS CHAR) LIKE %s";
                $args[] = '%' . $wpdb->esc_like($value) . '%';
            } elseif ($raw_value !== '') {
                $where[] = '1 = 0';
            }
        }
        $created_filter = sanitize_text_field($filters['created'] ?? '');
        if ($created_filter !== '') {
            if (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?$/', $created_filter, $match)) {
                $created_filter = !empty($match[3])
                    ? sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1])
                    : sprintf('-%02d-%02d', $match[2], $match[1]);
            }
            $where[] = 'CAST(created_at AS CHAR) LIKE %s';
            $args[] = '%' . $wpdb->esc_like($created_filter) . '%';
        }
        $where_sql = implode(' AND ', $where);
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_header} WHERE {$where_sql}",
            $args
        ));
        $query_args = array_merge($args, [$per_page, $offset]);
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT po_id, po_code, status, intent,
                        request_blog_id, request_blog_name,
                        transfer_blog_id, transfer_blog_name,
                        receive_blog_id, receive_blog_name,
                        total_items, total_quantity,
                        note, created_at, updated_at
                 FROM {$table_header}
                 WHERE {$where_sql}
                 ORDER BY po_id DESC
                 LIMIT %d OFFSET %d",
                $query_args
            ),
            ARRAY_A
        ) ?: [];

        wp_send_json_success([
            'rows' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $per_page,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $per_page)),
            ],
        ]);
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

        $header = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_header} WHERE po_id = %d", $po_id), ARRAY_A);
        if (!$header) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu.']);
        }

        $blog_id = (int) get_current_blog_id();
        $allow = (
            (int) ($header['request_blog_id'] ?? 0) === $blog_id
            || (int) ($header['transfer_blog_id'] ?? 0) === $blog_id
            || (int) ($header['receive_blog_id'] ?? 0) === $blog_id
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

        $skus = array_values(array_unique(array_filter(array_map(static function ($item) {
            return (string) ($item['product_sku'] ?? '');
        }, $items))));

        if (!empty($skus)) {
            $stock_blog_id = (int) ($header['transfer_blog_id'] ?? $blog_id);
            $stock_map = self::get_current_stock_map($stock_blog_id > 0 ? $stock_blog_id : $blog_id, $skus);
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
