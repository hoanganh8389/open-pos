<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Stock
{
    private const LEDGER_TYPE_IMPORT = 1;
    private const LEDGER_TYPE_EXPORT = 2;
    private const LEDGER_STATUS_COMPLETED = 4;
    private const APPROVER_STATUS_APPROVED = 1;
    private const LOT_STATUS_INACTIVE = 0;
    private const LOT_STATUS_ACTIVE = 1;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_stock_get_context', [__CLASS__, 'get_context']);
        add_action('wp_ajax_tgs_pos_stock_save_ticket', [__CLASS__, 'save_ticket']);
        add_action('wp_ajax_tgs_pos_stock_check_skus', [__CLASS__, 'check_skus']);
        add_action('wp_ajax_tgs_pos_stock_create_missing_products', [__CLASS__, 'create_missing_products']);
        add_action('wp_ajax_tgs_pos_stock_export_template', [__CLASS__, 'export_template']);
        add_action('wp_ajax_tgs_pos_stock_purchase_search', [__CLASS__, 'purchase_search']);
        add_action('wp_ajax_tgs_pos_stock_purchase_detail', [__CLASS__, 'purchase_detail']);
    }

    public static function get_context()
    {
        self::verify_nonce();

        $mode = self::sanitize_mode($_POST['mode'] ?? '');
        $prefix = $mode === 'stock_in' ? 'NK' : 'XK';

        wp_send_json_success([
            'ticket_code' => self::generate_ticket_code($prefix),
            'today' => current_time('Y-m-d'),
            'blog_id' => get_current_blog_id(),
            'blog_name' => get_bloginfo('name'),
        ]);
    }

    public static function save_ticket()
    {
        self::verify_nonce();

        global $wpdb;

        $mode = self::sanitize_mode($_POST['mode'] ?? '');
        $ticket_code = sanitize_text_field(wp_unslash($_POST['ticket_code'] ?? ''));
        $ticket_date = self::normalize_date($_POST['ticket_date'] ?? '');
        $ticket_note = sanitize_textarea_field(wp_unslash($_POST['ticket_note'] ?? ''));
        $code_source = sanitize_text_field(wp_unslash($_POST['code_source'] ?? ''));
        $warehouse_zone = sanitize_text_field(wp_unslash($_POST['warehouse_zone'] ?? ''));
        $supplier_id = max(0, (int) ($_POST['supplier_id'] ?? 0));
        $purchase_ref_id = max(0, (int) ($_POST['purchase_ref_id'] ?? 0));
        $purchase_ref_code = sanitize_text_field(wp_unslash($_POST['purchase_ref_code'] ?? ''));
        $items = json_decode(wp_unslash($_POST['items'] ?? '[]'), true);

        if ($ticket_code === '') {
            wp_send_json_error(['message' => 'Thiếu mã phiếu.']);
        }
        if ($ticket_date === '') {
            $ticket_date = current_time('Y-m-d');
        }
        if (!is_array($items) || empty($items)) {
            wp_send_json_error(['message' => 'Phiếu phải có ít nhất 1 dòng sản phẩm.']);
        }

        $items = array_values(array_filter(array_map([__CLASS__, 'normalize_item_payload'], $items), static function ($item) {
            return !empty($item['product_id']) && (float) $item['quantity'] > 0;
        }));

        if (empty($items)) {
            wp_send_json_error(['message' => 'Không có dòng sản phẩm hợp lệ để lưu.']);
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $now = current_time('mysql');
        $user_id = get_current_user_id();
        $ledger_type = $mode === 'stock_in' ? self::LEDGER_TYPE_IMPORT : self::LEDGER_TYPE_EXPORT;
        $title = $mode === 'stock_in' ? 'Phiếu nhập kho ' : 'Phiếu xuất kho ';
        $note_prefix = $mode === 'stock_in' ? 'POS stock in ' : 'POS stock out ';

        $total_amount = 0;
        foreach ($items as $item) {
            $total_amount += ((float) $item['price']) * ((float) $item['quantity']);
        }

        $meta_payload = [
            'source' => 'pos_stock',
            'mode' => $mode,
            'purchase_ref_id' => $purchase_ref_id > 0 ? $purchase_ref_id : null,
            'purchase_ref_code' => $purchase_ref_code !== '' ? $purchase_ref_code : null,
            'code_source' => $code_source !== '' ? $code_source : null,
        ];

        $wpdb->query('START TRANSACTION');

        try {
            $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => wp_json_encode($meta_payload, JSON_UNESCAPED_UNICODE),
                'user_id' => $user_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $meta_id = (int) $wpdb->insert_id;

            $wpdb->insert($ledger_table, [
                'local_ledger_code' => $ticket_code,
                'local_ledger_title' => $title . $ticket_code,
                'local_ledger_type' => $ledger_type,
                'local_ledger_note' => $ticket_note !== '' ? $ticket_note : $note_prefix . $ticket_code,
                'local_ledger_total_amount' => $total_amount,
                'local_ledger_ticket_date' => $ticket_date,
                'local_ledger_code_source' => $code_source !== '' ? $code_source : null,
                'local_ledger_meta_id' => $meta_id > 0 ? $meta_id : null,
                'local_ledger_source' => 1,
                'local_ledger_software_source' => wp_json_encode(['pos', $mode], JSON_UNESCAPED_UNICODE),
                'supplier_id' => $supplier_id > 0 ? $supplier_id : null,
                'local_ledger_status' => self::LEDGER_STATUS_COMPLETED,
                'local_ledger_approver_status' => self::APPROVER_STATUS_APPROVED,
                'local_ledger_approver_id' => $user_id,
                'user_id' => $user_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $ledger_id = (int) $wpdb->insert_id;
            if ($ledger_id <= 0) {
                throw new Exception('Không thể tạo phiếu kho.');
            }

            $item_ids = [];
            foreach ($items as $item) {
                $product = self::get_product_row((int) $item['product_id']);
                if (!$product) {
                    throw new Exception('Không tìm thấy sản phẩm ID ' . (int) $item['product_id']);
                }

                $quantity = (float) $item['quantity'];
                $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
                $list_product_lots = null;

                if ($mode === 'stock_in' && $is_tracking) {
                    $lot_ids = self::create_import_lots($product, $item, $supplier_id, $user_id, $now);
                    $list_product_lots = !empty($lot_ids) ? wp_json_encode($lot_ids, JSON_UNESCAPED_UNICODE) : null;
                }

                if ($mode === 'stock_out' && $is_tracking) {
                    $lot_ids = self::resolve_export_lot_ids($product, $item, $quantity);
                    if (count($lot_ids) < (int) round($quantity)) {
                        throw new Exception('Không đủ lot để xuất cho SKU ' . ($product['global_product_sku'] ?? ''));
                    }
                    self::mark_lots_inactive($lot_ids, $now);
                    $list_product_lots = wp_json_encode($lot_ids, JSON_UNESCAPED_UNICODE);
                }

                $line_meta = [
                    'sku' => $item['sku'],
                    'mode' => $mode,
                    'selected_lot_barcodes' => array_values(array_filter(array_map(static function ($lot) {
                        return sanitize_text_field($lot['barcode'] ?? '');
                    }, (array) ($item['selected_lots'] ?? [])))),
                ];

                $wpdb->insert($item_table, [
                    'local_ledger_id' => $ledger_id,
                    'local_product_name_id' => (int) $product['global_product_name_id'],
                    'global_product_name_id' => (int) $product['global_product_name_id'],
                    'local_product_sku' => $product['global_product_sku'] ?? null,
                    'quantity' => $quantity,
                    'price' => (float) $item['price'],
                    'local_ledger_item_note' => $item['note'] !== '' ? $item['note'] : null,
                    'local_ledger_item_meta' => wp_json_encode($line_meta, JSON_UNESCAPED_UNICODE),
                    'local_ledger_item_type' => $ledger_type,
                    'local_ledger_item_unit_quantity' => $item['unit_quantity'],
                    'local_ledger_item_unit_ratio' => $item['unit_ratio'],
                    'local_ledger_item_unit_name' => $item['unit_name'] !== '' ? $item['unit_name'] : null,
                    'local_ledger_item_total_weight_kg' => $item['total_weight_kg'],
                    'local_ledger_item_doc_quantity' => $item['doc_quantity'],
                    'local_ledger_item_warehouse_zone' => $item['warehouse_zone'] !== '' ? $item['warehouse_zone'] : ($warehouse_zone !== '' ? $warehouse_zone : null),
                    'is_tracking' => $is_tracking ? 1 : 0,
                    'lot_code' => $item['lot_code'] !== '' ? $item['lot_code'] : null,
                    'exp_date' => $item['exp_date'] !== '' ? $item['exp_date'] : null,
                    'supplier_id' => $supplier_id > 0 ? $supplier_id : null,
                    'list_product_lots' => $list_product_lots,
                    'user_id' => $user_id,
                    'is_deleted' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $item_id = (int) $wpdb->insert_id;
                if ($item_id <= 0) {
                    throw new Exception('Không thể lưu dòng sản phẩm cho SKU ' . ($product['global_product_sku'] ?? ''));
                }

                $item_ids[] = $item_id;
            }

            $wpdb->update($ledger_table, [
                'local_ledger_item_id' => wp_json_encode($item_ids, JSON_UNESCAPED_UNICODE),
                'updated_at' => $now,
            ], [
                'local_ledger_id' => $ledger_id,
            ]);

            $wpdb->query('COMMIT');

            wp_send_json_success([
                'ledger_id' => $ledger_id,
                'ledger_code' => $ticket_code,
                'item_ids' => $item_ids,
                'message' => $mode === 'stock_in' ? 'Đã tạo phiếu nhập kho.' : 'Đã tạo phiếu xuất kho.',
            ]);
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }

    public static function check_skus()
    {
        self::verify_nonce();

        $skus = json_decode(wp_unslash($_POST['skus'] ?? '[]'), true);
        if (!is_array($skus)) {
            $skus = [];
        }

        $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
            return sanitize_text_field(trim((string) $sku));
        }, $skus))));

        $products = [];
        foreach ($skus as $sku) {
            $product = TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id());
            if ($product) {
                $products[$sku] = TGS_POS_Global_Products::product_to_pos($product);
            }
        }

        $missing = array_values(array_diff($skus, array_keys($products)));

        wp_send_json_success([
            'products' => $products,
            'missing_skus' => $missing,
            'all_exist' => empty($missing),
        ]);
    }

    public static function create_missing_products()
    {
        self::verify_nonce();

        global $wpdb;

        $rows = json_decode(wp_unslash($_POST['rows'] ?? '[]'), true);
        if (!is_array($rows) || empty($rows)) {
            wp_send_json_error(['message' => 'Không có SKU để tạo nhanh.']);
        }

        $product_table = $wpdb->base_prefix . 'global_product_name';
        $now = current_time('mysql');
        $user_id = get_current_user_id();
        $created = [];

        foreach ($rows as $row) {
            $sku = sanitize_text_field(trim((string) ($row['sku'] ?? '')));
            if ($sku === '') {
                continue;
            }

            $exists = $wpdb->get_var($wpdb->prepare(
                "SELECT global_product_name_id FROM {$product_table} WHERE global_product_sku = %s AND (is_deleted = 0 OR is_deleted IS NULL) LIMIT 1",
                $sku
            ));
            if ($exists) {
                $product = TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id());
                if ($product) {
                    $created[$sku] = TGS_POS_Global_Products::product_to_pos($product);
                }
                continue;
            }

            $name = sanitize_text_field(trim((string) ($row['name'] ?? $sku)));
            $unit = sanitize_text_field(trim((string) ($row['unit'] ?? 'cái')));

            $wpdb->insert($product_table, [
                'global_blog_id' => get_current_blog_id(),
                'global_product_name' => $name !== '' ? $name : $sku,
                'global_product_category_path' => 'Danh mục không xác định',
                'global_product_status' => '1',
                'global_product_price' => 0,
                'global_product_tax' => 0,
                'global_product_price_after_tax' => 0,
                'global_product_meta' => wp_json_encode([
                    'sku' => $sku,
                    'unit' => $unit,
                ], JSON_UNESCAPED_UNICODE),
                'global_product_point' => 0,
                'global_product_barcode_main' => '',
                'global_product_is_tracking' => 0,
                'global_product_sku' => $sku,
                'global_product_unit' => $unit !== '' ? $unit : 'cái',
                'user_id' => $user_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $product = TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id());
            if ($product) {
                $created[$sku] = TGS_POS_Global_Products::product_to_pos($product);
            }
        }

        wp_send_json_success([
            'products' => $created,
            'message' => 'Đã tạo nhanh SKU thiếu.',
        ]);
    }

    public static function export_template()
    {
        self::verify_nonce();

        wp_send_json_success([
            'headers' => [
                'Mã hàng (SKU)',
                'Tên hàng',
                'Phân kho',
                'Số lượng',
                'Đơn vị',
                'Mã lô',
                'Hạn sử dụng',
                'Ghi chú',
            ],
            'sample' => [
                ['SP001', 'Sữa tươi 1L', '08-NH', 5, 'hộp', 'LOT-001', '31/12/2026', 'Nhập thử'],
                ['SP002', 'Bánh quy 200g', '08-NH', 3, 'gói', '', '', ''],
            ],
        ]);
    }

    public static function purchase_search()
    {
        self::verify_nonce();

        global $wpdb;

        $search = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $limit = max(1, min(20, (int) ($_POST['limit'] ?? 10)));
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $supplier_table = $wpdb->base_prefix . 'global_supplier';

        $where = [
            'l.local_ledger_type = %d',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
        ];
        $params = [9];

        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = '(l.local_ledger_code LIKE %s OR l.local_ledger_code_source LIKE %s OR l.local_ledger_note LIKE %s OR s.supplier_name LIKE %s OR s.supplier_code LIKE %s)';
            array_push($params, $like, $like, $like, $like, $like);
        }

        $sql = "
            SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_code_source, l.local_ledger_ticket_date,
                   l.local_ledger_total_amount, s.supplier_id, s.supplier_name, s.supplier_code
            FROM {$ledger_table} l
            LEFT JOIN {$supplier_table} s ON s.supplier_id = l.supplier_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY l.local_ledger_id DESC
            LIMIT %d
        ";
        $params[] = $limit;

        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A);
        wp_send_json_success([
            'items' => array_map(static function ($row) {
                return [
                    'id' => (int) ($row['local_ledger_id'] ?? 0),
                    'code' => (string) ($row['local_ledger_code'] ?? ''),
                    'code_source' => (string) ($row['local_ledger_code_source'] ?? ''),
                    'ticket_date' => (string) ($row['local_ledger_ticket_date'] ?? ''),
                    'supplier_id' => (int) ($row['supplier_id'] ?? 0),
                    'supplier_name' => (string) ($row['supplier_name'] ?? ''),
                    'supplier_code' => (string) ($row['supplier_code'] ?? ''),
                    'total_amount' => (float) ($row['local_ledger_total_amount'] ?? 0),
                ];
            }, $rows ?: []),
        ]);
    }

    public static function purchase_detail()
    {
        self::verify_nonce();

        global $wpdb;

        $purchase_id = max(0, (int) ($_POST['purchase_id'] ?? 0));
        if ($purchase_id <= 0) {
            wp_send_json_error(['message' => 'Phiếu mua không hợp lệ.']);
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $supplier_table = $wpdb->base_prefix . 'global_supplier';

        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT l.*, s.supplier_name, s.supplier_code
             FROM {$ledger_table} l
             LEFT JOIN {$supplier_table} s ON s.supplier_id = l.supplier_id
             WHERE l.local_ledger_id = %d AND l.local_ledger_type = %d AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
             LIMIT 1",
            $purchase_id,
            9
        ), ARRAY_A);

        if (!$ledger) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu mua.']);
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$item_table} WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL) ORDER BY local_ledger_item_id ASC",
            $purchase_id
        ), ARRAY_A);

        $items = [];
        foreach ($rows ?: [] as $row) {
            $product_id = (int) ($row['global_product_name_id'] ?: $row['local_product_name_id']);
            $product = $product_id > 0 ? TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id()) : null;
            $items[] = [
                'product_id' => $product_id,
                'sku' => (string) ($row['local_product_sku'] ?: ($product['sku'] ?? '')),
                'name' => (string) (($product['name'] ?? '') !== '' ? $product['name'] : ($row['local_product_sku'] ?? 'Sản phẩm')),
                'unit' => (string) (($row['local_ledger_item_unit_name'] ?? '') !== '' ? $row['local_ledger_item_unit_name'] : ($product['unit'] ?? '')),
                'quantity' => (float) ($row['quantity'] ?? 0),
                'price' => (float) ($row['price'] ?? 0),
                'note' => (string) ($row['local_ledger_item_note'] ?? ''),
                'lot_code' => (string) ($row['lot_code'] ?? ''),
                'exp_date' => (string) ($row['exp_date'] ?? ''),
                'is_tracking' => (int) ($row['is_tracking'] ?? ($product['is_tracking'] ?? 0)),
            ];
        }

        wp_send_json_success([
            'purchase' => [
                'id' => (int) ($ledger['local_ledger_id'] ?? 0),
                'code' => (string) ($ledger['local_ledger_code'] ?? ''),
                'code_source' => (string) ($ledger['local_ledger_code_source'] ?? ''),
                'ticket_date' => (string) ($ledger['local_ledger_ticket_date'] ?? ''),
                'supplier_id' => (int) ($ledger['supplier_id'] ?? 0),
                'supplier_name' => (string) ($ledger['supplier_name'] ?? ''),
                'supplier_code' => (string) ($ledger['supplier_code'] ?? ''),
            ],
            'items' => $items,
        ]);
    }

    private static function verify_nonce()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');
    }

    private static function sanitize_mode($mode)
    {
        $mode = sanitize_text_field(wp_unslash($mode));
        return $mode === 'stock_out' ? 'stock_out' : 'stock_in';
    }

    private static function normalize_date($value)
    {
        $value = sanitize_text_field(wp_unslash($value));
        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return '';
    }

    private static function normalize_item_payload($item)
    {
        $selected_lots = [];
        foreach ((array) ($item['selected_lots'] ?? []) as $lot) {
            if (!is_array($lot)) {
                continue;
            }
            $selected_lots[] = [
                'lot_id' => (int) ($lot['lot_id'] ?? 0),
                'barcode' => sanitize_text_field($lot['barcode'] ?? ''),
                'lot_code' => sanitize_text_field($lot['lot_code'] ?? ''),
                'exp_date' => self::normalize_date($lot['exp_date'] ?? ''),
            ];
        }

        return [
            'product_id' => (int) ($item['product_id'] ?? 0),
            'sku' => sanitize_text_field($item['sku'] ?? ''),
            'quantity' => (float) ($item['quantity'] ?? 0),
            'price' => (float) ($item['price'] ?? 0),
            'unit_name' => sanitize_text_field($item['unit_name'] ?? ($item['unit'] ?? '')),
            'unit_ratio' => (float) (($item['unit_ratio'] ?? 1) ?: 1),
            'unit_quantity' => isset($item['unit_quantity']) && $item['unit_quantity'] !== '' ? (float) $item['unit_quantity'] : null,
            'total_weight_kg' => isset($item['total_weight_kg']) && $item['total_weight_kg'] !== '' ? (float) $item['total_weight_kg'] : null,
            'doc_quantity' => isset($item['doc_quantity']) && $item['doc_quantity'] !== '' ? (float) $item['doc_quantity'] : null,
            'note' => sanitize_textarea_field($item['note'] ?? ''),
            'warehouse_zone' => sanitize_text_field($item['warehouse_zone'] ?? ''),
            'lot_code' => sanitize_text_field($item['lot_code'] ?? ''),
            'exp_date' => self::normalize_date($item['exp_date'] ?? ''),
            'selected_lots' => $selected_lots,
        ];
    }

    private static function get_product_row($product_id)
    {
        global $wpdb;

        return $wpdb->get_row($wpdb->prepare(
            "SELECT global_product_name_id, global_product_sku, global_product_name, global_product_unit, global_product_price, global_product_is_tracking, global_product_barcode_main
             FROM {$wpdb->base_prefix}global_product_name
             WHERE global_product_name_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $product_id
        ), ARRAY_A);
    }

    private static function create_import_lots(array $product, array $item, $supplier_id, $user_id, $now)
    {
        global $wpdb;

        $lot_table = $wpdb->base_prefix . 'global_product_lots';
        $qty = max(0, (int) round((float) $item['quantity']));
        $lot_ids = [];
        $blog_id = get_current_blog_id();

        for ($i = 0; $i < $qty; $i++) {
            $barcode = self::generate_lot_barcode((string) ($product['global_product_sku'] ?? 'LOT'));
            $wpdb->insert($lot_table, [
                'global_product_lot_barcode' => $barcode,
                'local_product_name_id' => (int) $product['global_product_name_id'],
                'global_product_name_id' => (int) $product['global_product_name_id'],
                'global_product_lot_price' => (float) $item['price'],
                'global_product_lot_condition' => '0',
                'source_blog_id' => null,
                'to_blog_id' => $blog_id,
                'global_product_lot_is_active' => self::LOT_STATUS_ACTIVE,
                'local_product_lot_is_active' => self::LOT_STATUS_ACTIVE,
                'lot_code' => $item['lot_code'] !== '' ? $item['lot_code'] : null,
                'exp_date' => $item['exp_date'] !== '' ? $item['exp_date'] : null,
                'supplier_id' => $supplier_id > 0 ? $supplier_id : null,
                'local_product_barcode_main' => $product['global_product_barcode_main'] ?: null,
                'local_product_sku' => $product['global_product_sku'] ?: null,
                'user_id' => $user_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $lot_id = (int) $wpdb->insert_id;
            if ($lot_id > 0) {
                $lot_ids[] = $lot_id;
            }
        }

        return $lot_ids;
    }

    private static function resolve_export_lot_ids(array $product, array $item, $quantity)
    {
        global $wpdb;

        $lot_table = $wpdb->base_prefix . 'global_product_lots';
        $product_id = (int) $product['global_product_name_id'];
        $needed = max(0, (int) round((float) $quantity));
        $selected = [];

        foreach ((array) ($item['selected_lots'] ?? []) as $lot) {
            $lot_id = (int) ($lot['lot_id'] ?? 0);
            if ($lot_id > 0) {
                $selected[] = $lot_id;
            }
        }
        $selected = array_values(array_unique($selected));

        if (count($selected) >= $needed) {
            return array_slice($selected, 0, $needed);
        }

        $exclude_sql = '';
        $params = [$product_id, get_current_blog_id(), self::LOT_STATUS_ACTIVE];
        if (!empty($selected)) {
            $exclude_sql = 'AND global_product_lot_id NOT IN (' . implode(',', array_fill(0, count($selected), '%d')) . ')';
            $params = array_merge($params, $selected);
        }
        $params[] = max(0, $needed - count($selected));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT global_product_lot_id
             FROM {$lot_table}
             WHERE local_product_name_id = %d
               AND to_blog_id = %d
               AND local_product_lot_is_active = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
               {$exclude_sql}
             ORDER BY CASE WHEN exp_date IS NULL OR exp_date = '' THEN 1 ELSE 0 END ASC, exp_date ASC, global_product_lot_id ASC
             LIMIT %d",
            ...$params
        ), ARRAY_A);

        foreach ($rows ?: [] as $row) {
            $selected[] = (int) ($row['global_product_lot_id'] ?? 0);
        }

        return array_values(array_unique(array_filter($selected)));
    }

    private static function mark_lots_inactive(array $lot_ids, $now)
    {
        global $wpdb;

        if (empty($lot_ids)) {
            return;
        }

        $lot_table = $wpdb->base_prefix . 'global_product_lots';
        $placeholders = implode(',', array_fill(0, count($lot_ids), '%d'));

        $wpdb->query($wpdb->prepare(
            "UPDATE {$lot_table}
             SET global_product_lot_is_active = %d,
                 local_product_lot_is_active = %d,
                 updated_at = %s
             WHERE global_product_lot_id IN ({$placeholders})",
            self::LOT_STATUS_INACTIVE,
            self::LOT_STATUS_INACTIVE,
            $now,
            ...$lot_ids
        ));
    }

    private static function generate_ticket_code($prefix)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $date = date('ymd');
        $blog_id = get_current_blog_id();
        $like = $prefix . $date . '_' . $blog_id . '_%';

        $last_code = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table} WHERE local_ledger_code LIKE %s ORDER BY local_ledger_id DESC LIMIT 1",
            $like
        ));

        $seq = 1;
        if ($last_code && preg_match('/_(\d{4})$/', (string) $last_code, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        return sprintf('%s%s_%d_%04d', $prefix, $date, $blog_id, $seq);
    }

    private static function generate_lot_barcode($sku)
    {
        $sku = preg_replace('/[^A-Z0-9]/', '', strtoupper($sku));
        if ($sku === '') {
            $sku = 'LOT';
        }

        return sprintf(
            '%s%s%04d',
            substr($sku, 0, 8),
            date('ymdHis'),
            random_int(0, 9999)
        );
    }
}

TGS_POS_Ajax_Stock::init();
