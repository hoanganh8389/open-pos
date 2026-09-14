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

class TGS_POS_Ajax_Adjustment_Export
{
    private const INTENT = 'shop_adjustment_export';
    private const META_PREFIX = '[TGS_POS_ADJUSTMENT_EXPORT_REASON:';
    private static $ledger_item_column_cache = [];

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_adj_export_get_context', [__CLASS__, 'get_context']);
        add_action('wp_ajax_tgs_pos_adj_export_search_products', [__CLASS__, 'search_products']);
        add_action('wp_ajax_tgs_pos_adj_export_create_request', [__CLASS__, 'create_request']);
        add_action('wp_ajax_tgs_pos_adj_export_list_requests', [__CLASS__, 'list_requests']);
        add_action('wp_ajax_tgs_pos_adj_export_get_request_detail', [__CLASS__, 'get_request_detail']);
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

    /**
     * Lý do xuất — LẤY LIVE từ HTsoft (LYDO LDTID='X') để đẩy đúng mã. Key = CODE HTsoft (XDC/XSD1…),
     * value = tên. HTsoft không sẵn sàng → fallback tối thiểu. Xem TGS_POS_HTsoft_Invoice_Push::export_reasons().
     */
    /**
     * DANH SÁCH MÃ LÝ DO shop ĐƯỢC PHÉP xuất điều chỉnh (nhóm "dùng nội bộ") — LỌC bớt khỏi 42 lý do
     * HTsoft để nhân viên không chọn nhầm lý do bán / chuyển kho / trả NCC (đẩy sai hạch toán).
     * Kế toán chỉnh qua filter 'tgs_pos_adjustment_reason_codes'. So khớp KHÔNG phân biệt hoa/thường.
     */
    private static function allowed_reason_codes()
    {
        $codes = [
            'XSD1', 'XSD2',                 // Xuất sử dụng Vật tư/HH cho BP BH/QL
            'XMKT1', 'CPMAR',               // Dùng thử KH / CP marketing
            'XTA', 'XTA1.2', 'XTA1.4', 'XTA2', 'XTA3', 'XTA_64113', 'XTA_64118', 'XTA_642', // Tặng/thưởng/ngoại giao
            'XDT_641', 'XDT_642',           // Đào tạo BP BH/QL
            'XHH01', 'XHH02', 'XHH03',      // Hủy hỏng / thất thoát / cận date
            'XKK',                          // Kiểm kê
            'XDC',                          // Điều chỉnh kho / mã
        ];
        $codes = apply_filters('tgs_pos_adjustment_reason_codes', $codes);
        $out = [];
        foreach ((array) $codes as $c) {
            $c = strtoupper(trim((string) $c));
            if ($c !== '') {
                $out[$c] = true;
            }
        }
        return $out;
    }

    private static function get_reason_options()
    {
        $allowed = self::allowed_reason_codes();
        $opts = [];
        if (class_exists('TGS_POS_HTsoft_Invoice_Push') && method_exists('TGS_POS_HTsoft_Invoice_Push', 'export_reasons')) {
            foreach ((array) TGS_POS_HTsoft_Invoice_Push::export_reasons() as $r) {
                $code = trim((string) ($r['code'] ?? ''));
                // CHỈ giữ lý do trong nhóm dùng nội bộ.
                if ($code !== '' && isset($allowed[strtoupper($code)])) {
                    $opts[$code] = trim((string) ($r['label'] ?? '')) ?: $code;
                }
            }
        }
        if (!$opts) {
            $opts = ['XSD1' => 'Xuất sử dụng', 'XMKT1' => 'Xuất Marketing / dùng thử'];
        }
        return $opts;
    }

    /** Chuẩn hoá mã lý do — GIỮ NGUYÊN CASE (mã HTsoft viết hoa: XDC/XSD1/XDC-GV). Không thuộc danh sách → mã đầu tiên. */
    private static function normalize_reason_key($reason_key)
    {
        $reason_key = preg_replace('/[^A-Za-z0-9_\-.]/', '', (string) $reason_key);
        $options = self::get_reason_options();
        if (isset($options[$reason_key])) {
            return $reason_key;
        }
        $keys = array_keys($options);
        return $keys ? $keys[0] : 'XSD1';
    }

    private static function get_reason_label($reason_key)
    {
        $options = self::get_reason_options();
        return $options[self::normalize_reason_key($reason_key)];
    }

    private static function get_current_shop_code()
    {
        // Ưu tiên MÃ CHI NHÁNH HTsoft (vd CNTES) để mã phiếu khớp HTsoft, không dính host (localhost).
        if (class_exists('TGS_POS_HTsoft_Sale_Code')) {
            $b = TGS_POS_HTsoft_Sale_Code::branch();
            $pfx = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($b['prefix'] ?? '')));
            if ($pfx !== '') {
                return $pfx;
            }
        }
        // Fallback: mã kho (tgs_site_code) rồi tới host / blog id.
        $kho = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) get_option('tgs_site_code', '')));
        if ($kho !== '') {
            return $kho;
        }
        $host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
        $first_label = ($host !== '') ? (string) (explode('.', $host)[0] ?? '') : '';
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $first_label));
        return $code !== '' && $code !== 'LOCALHOST' ? $code : ('SHOP' . (int) get_current_blog_id());
    }

    private static function generate_export_code()
    {
        $shop_code = self::get_current_shop_code();
        return 'DC' . $shop_code . '-' . gmdate('ymd', current_time('timestamp')) . '-' . substr(strtoupper(wp_generate_password(5, false, false)), 0, 5);
    }

    /**
     * Mã phiếu hiển thị ở "màn thêm": ưu tiên mã HTsoft KẾ TIẾP (DCCNTES60902 — GỐC, giống hệt HTsoft
     * cấp lúc đẩy). Tắt đẩy / không có connector → mã placeholder local (có gạch/ngày để phân biệt
     * chưa đẩy). Đẩy xong reconcile sẽ thay mã local bằng mã HTsoft ở cả sổ kho lẫn phiếu.
     */
    private static function preview_code()
    {
        if (class_exists('TGS_POS_HTsoft_Invoice_Push')
            && method_exists('TGS_POS_HTsoft_Invoice_Push', 'preview_adjustment_code')) {
            $htsoft = trim((string) TGS_POS_HTsoft_Invoice_Push::preview_adjustment_code());
            if ($htsoft !== '') {
                return $htsoft;
            }
        }
        return self::generate_export_code();
    }

    private static function build_note_payload($reason_key, $note)
    {
        $reason_key = self::normalize_reason_key($reason_key);
        $note = trim((string) $note);
        $payload = self::META_PREFIX . $reason_key . ']';

        return $note !== '' ? $payload . "\n" . $note : $payload;
    }

    private static function parse_note_payload($stored_note)
    {
        $stored_note = (string) $stored_note;
        $reason_key = 'XSD1';
        $note = $stored_note;

        // Mã lý do HTsoft VIẾT HOA + có dấu chấm (XSD1, XMKT1, XTA1.2) — regex phải nhận cả hoa/thường/./-.
        if (preg_match('/^\[TGS_POS_ADJUSTMENT_EXPORT_REASON:([A-Za-z0-9_.\-]+)\]\s*(.*)$/s', $stored_note, $matches)) {
            $reason_key = self::normalize_reason_key($matches[1]);
            $note = trim((string) $matches[2]);
        }

        return [
            'reason_key' => $reason_key,
            'reason_label' => self::get_reason_label($reason_key),
            'note' => $note,
        ];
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

    private static function has_ledger_item_column($column_name)
    {
        global $wpdb;

        $column_name = trim((string) $column_name);
        if ($column_name === '') {
            return false;
        }

        if (array_key_exists($column_name, self::$ledger_item_column_cache)) {
            return self::$ledger_item_column_cache[$column_name];
        }

        $table = $wpdb->prefix . 'local_ledger_item';
        $exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", $column_name)) === $column_name;
        self::$ledger_item_column_cache[$column_name] = $exists;

        return $exists;
    }

    private static function generate_ticket_code($prefix)
    {
        if (function_exists('tgs_shop_generate_ticket_code')) {
            return tgs_shop_generate_ticket_code($prefix);
        }

        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $blog_id = get_current_blog_id();
        $date = date('ymd');
        $like_pattern = strtoupper(trim((string) $prefix)) . $date . '%';

        $max_code = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table}
             WHERE local_ledger_code LIKE %s
             ORDER BY local_ledger_code DESC LIMIT 1",
            $like_pattern
        ));

        if ($max_code) {
            $seq = intval(substr((string) $max_code, -4)) + 1;
        } else {
            $seq = 1;
        }

        return strtoupper(trim((string) $prefix)) . $date . '_' . $blog_id . '_' . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private static function ledger_status_completed()
    {
        return defined('TGS_LEDGER_STATUS_COMPLETED') ? (int) TGS_LEDGER_STATUS_COMPLETED : 4;
    }

    private static function approver_status_approved()
    {
        return defined('TGS_APPROVER_STATUS_APPROVED') ? (int) TGS_APPROVER_STATUS_APPROVED : 1;
    }

    private static function ledger_type_sale()
    {
        return defined('TGS_LEDGER_TYPE_SALE') ? (int) TGS_LEDGER_TYPE_SALE : 2;
    }

    private static function ledger_source_pos()
    {
        return defined('TGS_LEDGER_SOURCE_POS') ? (int) TGS_LEDGER_SOURCE_POS : 1;
    }

    private static function approve_global_lots($export_ledger_id)
    {
        global $wpdb;
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $lot_table = $wpdb->base_prefix . 'global_product_lots';

        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT list_product_lots FROM {$item_table}
             WHERE local_ledger_id = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            $export_ledger_id
        ));

        $all_lot_ids = [];
        foreach ($items ?: [] as $item) {
            $lot_ids = json_decode((string) ($item->list_product_lots ?? '[]'), true);
            if (is_array($lot_ids)) {
                $all_lot_ids = array_merge($all_lot_ids, array_map('intval', $lot_ids));
            }
        }

        $all_lot_ids = array_values(array_unique(array_filter($all_lot_ids)));
        if (empty($all_lot_ids)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($all_lot_ids), '%d'));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$lot_table}
             SET global_product_lot_status = 0
             WHERE global_product_lot_id IN ({$placeholders})",
            ...$all_lot_ids
        ));
    }

    private static function create_export_ledger($po_code, $po_id, $note, $reason_label, array $items, $operator_id, $now)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $product_table = $wpdb->base_prefix . 'global_product_name';

        $export_code = $po_code !== '' ? $po_code : self::generate_ticket_code('PX');
        $export_note = trim('Phiếu xuất điều chỉnh ' . $export_code . ($reason_label !== '' ? ' | ' . $reason_label : '') . ($note !== '' ? ' | Ghi chú: ' . $note : ''));

        $wpdb->insert($ledger_table, [
            'local_ledger_code' => $export_code,
            'local_ledger_title' => 'Phiếu xuất điều chỉnh ' . $export_code,
            'local_ledger_type' => self::ledger_type_sale(),
            'local_ledger_note' => $export_note,
            'local_ledger_total_amount' => 0,
            // Xuất điều chỉnh KHÔNG có khách/person — để NULL (person_id=0 vi phạm FK tgs_fk_ll_person).
            'local_ledger_person_id' => null,
            'local_ledger_source' => self::ledger_source_pos(),
            'local_ledger_status' => self::ledger_status_completed(),
            'local_ledger_approver_status' => self::approver_status_approved(),
            'local_ledger_approver_id' => $operator_id,
            'user_id' => $operator_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $export_ledger_id = (int) $wpdb->insert_id;
        if ($export_ledger_id <= 0) {
            return new WP_Error('export_create_failed', 'Không thể tạo phiếu xuất kho.');
        }

        $item_ids = [];
        foreach ($items as $item) {
            $sku = sanitize_text_field((string) ($item['sku'] ?? ''));
            // ĐVT: quy đổi về ĐVT gốc (ratio đã tra lại ở server trong create_request).
            $ratio = (float) ($item['unit_ratio'] ?? 0);
            if ($ratio <= 0) {
                $ratio = 1.0;
            }
            $sale_qty = isset($item['unit_entered_qty'])
                ? (float) $item['unit_entered_qty']
                : (float) ($item['quantity'] ?? 0);
            $base_qty = isset($item['base_quantity'])
                ? (float) $item['base_quantity']
                : $sale_qty * $ratio;
            if ($sku === '' || $base_qty <= 0) {
                continue;
            }

            $product = TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id());
            if (!$product) {
                return new WP_Error('product_not_found', 'Không tìm thấy sản phẩm SKU ' . $sku . ' để tạo phiếu xuất.');
            }

            $product_id = (int) ($product['global_product_name_id'] ?? $product['id'] ?? 0);
            $unit_name = sanitize_text_field((string) ($item['unit'] ?? ($product['unit'] ?? '')));
            $is_tracking = (int) ($product['global_product_is_tracking'] ?? $product['is_tracking'] ?? 1);

            $item_meta = [
                'sku' => $sku,
                'unit' => $unit_name,
                'unit_ratio' => $ratio,
                'unit_quantity' => $sale_qty,
                'created_via' => 'pos_adjustment_export',
                'adjustment_po_id' => $po_id,
                'adjustment_po_code' => $po_code,
                'adjustment_reason' => $reason_label,
            ];

            $insert_data = [
                'local_ledger_id' => $export_ledger_id,
                'local_product_name_id' => $product_id,
                'global_product_name_id' => $product_id,
                'local_product_sku' => $sku,
                // quantity = ĐVT GỐC (tồn kho tính theo cột này). unit_* = view theo ĐVT bán.
                'quantity' => $base_qty,
                'price' => 0,
                'local_ledger_item_unit_quantity' => $sale_qty,
                'local_ledger_item_unit_ratio' => $ratio,
                'local_ledger_item_unit_name' => $unit_name,
                'local_ledger_item_note' => $reason_label,
                'local_ledger_item_meta' => wp_json_encode($item_meta, JSON_UNESCAPED_UNICODE),
                'local_ledger_item_type' => self::ledger_type_sale(),
                'local_ledger_item_gift_type' => 0,
                'is_tracking' => $is_tracking,
                'user_id' => $operator_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            /*
             * Phiếu xuất điều chỉnh không có tiền: giá 0, chiết khấu 0, không thuế.
             * Hai cột discount_type và discount đã NGỪNG ghi — ghi 'percent'/0 vào
             * đó chỉ tạo dữ liệu giả, không ai đọc.
             */
            if (self::has_ledger_item_column('local_ledger_item_price_after_discount')) {
                $insert_data['local_ledger_item_price_after_discount'] = 0;
            }
            if (self::has_ledger_item_column('local_ledger_item_discount_amount')) {
                $insert_data['local_ledger_item_discount_amount'] = 0;
            }

            $ok = $wpdb->insert($item_table, $insert_data);
            if ($ok === false) {
                return new WP_Error('export_item_create_failed', 'Không thể tạo dòng xuất cho SKU ' . $sku . '.');
            }

            $item_ids[] = (int) $wpdb->insert_id;
        }

        if (empty($item_ids)) {
            return new WP_Error('export_items_empty', 'Không có dòng xuất hợp lệ để ghi sổ kho.');
        }

        $wpdb->update(
            $ledger_table,
            ['local_ledger_item_id' => wp_json_encode($item_ids, JSON_UNESCAPED_UNICODE)],
            ['local_ledger_id' => $export_ledger_id]
        );

        self::approve_global_lots($export_ledger_id);

        return [
            'ledger_id' => $export_ledger_id,
            'item_ids' => $item_ids,
            'ledger_code' => $export_code,
        ];
    }

    private static function detect_source_kind($request_blog_id)
    {
        if (class_exists('TGS_POA_Helper') && method_exists('TGS_POA_Helper', 'is_warehouse')) {
            return TGS_POA_Helper::is_warehouse((int) $request_blog_id) ? 'warehouse' : 'shop';
        }

        return 'shop';
    }

    public static function get_context()
    {
        self::check();

        $current_blog_id = (int) get_current_blog_id();
        wp_send_json_success([
            'current_blog_id' => $current_blog_id,
            'current_shop_name' => self::get_blog_name_safe($current_blog_id),
            'current_shop_address' => (string) get_option('tgs_shop_address', ''),
            'shop_code' => self::get_current_shop_code(),
            'code_preview' => self::preview_code(),
            'reason_options' => self::get_reason_options(),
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
            $material_root_paths = class_exists('TGS_POS_Material_Policy')
                ? TGS_POS_Material_Policy::get_material_root_paths()
                : [];
            if (empty($material_root_paths)) {
                wp_send_json_success(['rows' => []]);
            }

            $result = TGS_POS_Global_Products::query_products([
                'parent_only' => true,
                'per_page' => $limit,
                'blog_id' => $blog_id,
                'category_path' => $material_root_paths,
                'order_by' => 'global_product_name_id',
                'order_dir' => 'DESC',
            ]);
            $products = $result['items'];
        } else {
            $material_root_paths = class_exists('TGS_POS_Material_Policy')
                ? TGS_POS_Material_Policy::get_material_root_paths()
                : [];
            if (empty($material_root_paths)) {
                wp_send_json_success(['rows' => []]);
            }

            $products = TGS_POS_Global_Products::search_products($query, $limit, [
                'parent_only' => true,
                'blog_id' => $blog_id,
                'category_path' => $material_root_paths,
            ]);
        }

        $pos_rows = TGS_POS_Global_Products::pos_rows_from_products($products, $blog_id);

        // Cấu trúc ĐVT (Lon/Lốc/Thùng…) từ bảng gốc unit_base — cho picker quy đổi về ĐVT gốc.
        $row_skus = array_values(array_unique(array_filter(array_map(static function ($r) {
            return (string) ($r['sku'] ?? '');
        }, $pos_rows))));
        $unit_structure = ($row_skus && class_exists('TGS_POS_Price_List'))
            ? TGS_POS_Price_List::structure_for_skus($row_skus)
            : [];

        $out = [];
        foreach ($pos_rows as $row) {
            $sku = (string) $row['sku'];
            $base_unit = (string) ($row['unit'] ?? '');
            $units = self::build_unit_options($unit_structure[$sku] ?? [], $base_unit);
            $out[] = [
                'product_id' => (int) $row['id'],
                'sku' => $sku,
                'name' => (string) $row['base_name'],
                'unit' => $base_unit,
                'units' => $units,
                'qty' => TGS_POS_Global_Products::normalize_quantity($row['stock_qty'] ?? 0),
            ];
        }

        wp_send_json_success(['rows' => $out]);
    }

    /**
     * Chuẩn hóa danh sách ĐVT cho picker: mỗi phần tử ['unit','ratio','is_default'].
     * ratio = số ĐVT gốc trong 1 ĐVT bán (convert_to_htsoft). Không có cấu hình -> 1 dòng ĐVT gốc (ratio 1).
     */
    private static function build_unit_options(array $structure, $base_unit)
    {
        $units = [];
        $seen = [];
        foreach ($structure as $u) {
            $name = trim((string) ($u['unit'] ?? ''));
            if ($name === '' || isset($seen[$name])) {
                continue;
            }
            $ratio = (float) ($u['ratio'] ?? 1);
            if ($ratio <= 0) {
                $ratio = 1;
            }
            $units[] = [
                'unit' => $name,
                'ratio' => $ratio,
                'is_default' => ((int) ($u['is_default_unit'] ?? 0) === 1) ? 1 : 0,
            ];
            $seen[$name] = true;
        }

        if (empty($units)) {
            $units[] = [
                'unit' => (string) $base_unit,
                'ratio' => 1.0,
                'is_default' => 1,
            ];
        }

        // Bảo đảm có đúng 1 mặc định (ưu tiên is_default; nếu không có, chọn ratio nhỏ nhất = ĐVT gốc).
        $has_default = false;
        foreach ($units as $u) {
            if (!empty($u['is_default'])) {
                $has_default = true;
                break;
            }
        }
        if (!$has_default) {
            $min_idx = 0;
            foreach ($units as $idx => $u) {
                if ($u['ratio'] < $units[$min_idx]['ratio']) {
                    $min_idx = $idx;
                }
            }
            $units[$min_idx]['is_default'] = 1;
        }

        return $units;
    }

    /**
     * Tra tỉ lệ quy đổi ĐVT bán -> ĐVT gốc theo tên ĐVT (server-side, không tin client).
     * Khớp tên trong cấu hình unit_base; không khớp thì dùng $client_ratio (nếu hợp lệ) rồi mới về 1.
     */
    private static function resolve_unit_ratio(array $structure_for_sku, $unit_name, $client_ratio = 0)
    {
        $unit_name = trim((string) $unit_name);
        if ($unit_name !== '') {
            foreach ($structure_for_sku as $u) {
                if (trim((string) ($u['unit'] ?? '')) === $unit_name) {
                    $ratio = (float) ($u['ratio'] ?? 1);
                    return $ratio > 0 ? $ratio : 1.0;
                }
            }
        }
        $client_ratio = (float) $client_ratio;
        return $client_ratio > 0 ? $client_ratio : 1.0;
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
        $reason_key = isset($_POST['reason_key']) ? self::normalize_reason_key(wp_unslash($_POST['reason_key'])) : 'XSD1';
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $items_raw = isset($_POST['items']) ? wp_unslash($_POST['items']) : '';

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

        if (class_exists('TGS_POS_Material_Policy')) {
            $validation = TGS_POS_Material_Policy::validate_adjustment_skus(array_map(static function ($item) {
                return (string) ($item['sku'] ?? '');
            }, $items));
            if (is_wp_error($validation)) {
                wp_send_json_error([
                    'message' => $validation->get_error_message(),
                    'code' => $validation->get_error_code(),
                ]);
            }
        }

        $request_blog_name = self::get_blog_name_safe($request_blog_id);
        $source_kind = self::detect_source_kind($request_blog_id);
        $skus = array_values(array_unique(array_map(static function ($row) {
            return (string) ($row['sku'] ?? '');
        }, $items)));
        $stock_map = self::get_current_stock_map($request_blog_id, $skus);
        $reason_label = self::get_reason_label($reason_key);

        // Cấu trúc ĐVT từ bảng gốc: KHÔNG tin ratio client gửi lên — tự tra lại theo (SKU, ĐVT) ở server.
        $unit_structure = class_exists('TGS_POS_Price_List')
            ? TGS_POS_Price_List::structure_for_skus($skus)
            : [];

        // Quy đổi về ĐVT gốc: tồn kho lưu theo ĐVT gốc, nên kiểm/trừ tồn PHẢI theo ĐVT gốc.
        foreach ($items as $idx => $item) {
            $sku = (string) ($item['sku'] ?? '');
            $entered_qty = (float) ($item['quantity'] ?? 0);
            $unit_name = trim((string) ($item['unit'] ?? ''));
            $ratio = self::resolve_unit_ratio($unit_structure[$sku] ?? [], $unit_name, (float) ($item['unit_ratio'] ?? 0));
            $base_qty = $entered_qty * $ratio;

            $items[$idx]['unit_ratio'] = $ratio;
            $items[$idx]['unit_entered_qty'] = $entered_qty;
            $items[$idx]['base_quantity'] = $base_qty;

            $current_stock = (float) ($stock_map[$sku] ?? 0);
            if ($base_qty > $current_stock) {
                $unit_suffix = ($unit_name !== '' && $ratio != 1.0)
                    ? sprintf(' (%s %s = %s ĐVT gốc)', TGS_POS_Global_Products::normalize_quantity($entered_qty), $unit_name, TGS_POS_Global_Products::normalize_quantity($base_qty))
                    : '';
                wp_send_json_error([
                    'message' => sprintf(
                        'SKU %s chỉ còn %s, không đủ để xuất %s%s.',
                        $sku,
                        TGS_POS_Global_Products::normalize_quantity($current_stock),
                        TGS_POS_Global_Products::normalize_quantity($base_qty),
                        $unit_suffix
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
        $export_ledger_id = 0;

        $wpdb->query('START TRANSACTION');

        try {
            for ($i = 0; $i < 5; $i++) {
                $po_code = self::generate_export_code();
                $ok = $wpdb->insert($table_header, [
                    'po_code' => $po_code,
                    'source_kind' => $source_kind,
                    'intent' => self::INTENT,
                    'request_blog_id' => $request_blog_id,
                    'request_blog_name' => $request_blog_name,
                    'transfer_blog_id' => $request_blog_id,
                    'transfer_blog_name' => $request_blog_name,
                    'receive_blog_id' => 0,
                    'receive_blog_name' => '',
                    'status' => 'approved',
                    'note' => self::build_note_payload($reason_key, $note),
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
                throw new Exception('Không thể tạo phiếu xuất điều chỉnh.');
            }

            foreach ($items as $item) {
                $sku = sanitize_text_field((string) ($item['sku'] ?? ''));
                $name = sanitize_text_field((string) ($item['name'] ?? ''));
                $unit = sanitize_text_field((string) ($item['unit'] ?? ''));
                $qty = (float) ($item['quantity'] ?? 0);

                $line_note = $unit !== '' ? 'ĐVT: ' . $unit : '';

                $ok = $wpdb->insert($table_item, [
                    'po_id' => $po_id,
                    'product_sku' => $sku,
                    'product_name' => $name,
                    'quantity' => $qty,
                    'current_stock' => (float) ($stock_map[$sku] ?? 0),
                    'min_qty' => 0,
                    'max_qty' => 0,
                    'note' => $line_note,
                    'created_at' => $now,
                ]);

                if ($ok === false) {
                    throw new Exception('Không thể lưu chi tiết phiếu xuất điều chỉnh.');
                }
            }

            $export_result = self::create_export_ledger($po_code, $po_id, $note, $reason_label, $items, $uid, $now);
            if (is_wp_error($export_result)) {
                throw new Exception($export_result->get_error_message());
            }
            $export_ledger_id = (int) ($export_result['ledger_id'] ?? 0);

            $wpdb->query('COMMIT');
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(['message' => $e->getMessage()]);
        }

        // ĐẨY HTsoft (best-effort, NON-ATOMIC): phiếu local ĐÃ trừ tồn + commit rồi. Vật tư → DIEUCHINH,
        // hàng hóa → hóa đơn 0đ. Lỗi → giữ phiếu + ghi chú (không chặn phản hồi). Tắt đẩy → null (bỏ qua).
        $push_msg = '';
        if ($export_ledger_id > 0 && class_exists('TGS_POS_HTsoft_Invoice_Push')
            && method_exists('TGS_POS_HTsoft_Invoice_Push', 'push_adjustment')) {
            $push = TGS_POS_HTsoft_Invoice_Push::push_adjustment($export_ledger_id, (string) $reason_key);
            if (is_array($push)) {
                $codes = array_filter(array_values((array) ($push['codes'] ?? [])));
                if (!empty($push['ok']) && $codes) {
                    $push_msg = ' Đã đẩy HTsoft (mã: ' . implode(', ', $codes) . ').';
                } elseif (!empty($codes)) {
                    $push_msg = ' Đẩy HTsoft một phần (mã: ' . implode(', ', $codes) . '); phần còn lại đã ghi chú để đối chiếu.';
                } else {
                    $push_msg = ' Chưa đẩy được lên HTsoft — đã ghi chú để đối chiếu sau.';
                }
            }
        }

        wp_send_json_success([
            'po_id' => $po_id,
            'po_code' => $po_code,
            'export_ledger_id' => $export_ledger_id,
            'message' => 'Đã tạo phiếu xuất điều chỉnh và trừ tồn kho thành công.' . $push_msg,
            'list_url' => home_url('pos-adjustment-export'),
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
            '(request_blog_id = %d OR transfer_blog_id = %d)',
        ];
        $args = [self::INTENT, $blog_id, $blog_id];
        $filters = json_decode(wp_unslash($_POST['column_filters'] ?? '{}'), true);
        $filters = is_array($filters) ? $filters : [];
        foreach (['code' => 'po_code'] as $key => $column) {
            $value = sanitize_text_field($filters[$key] ?? '');
            if ($value !== '') {
                $where[] = "COALESCE({$column}, '') LIKE %s";
                $args[] = '%' . $wpdb->esc_like($value) . '%';
            }
        }
        $reason_filter = sanitize_text_field($filters['reason'] ?? '');
        if ($reason_filter !== '') {
            $normalized_reason = mb_strtolower(remove_accents($reason_filter));
            $matched_reasons = array_keys(array_filter(self::get_reason_options(), static function ($label) use ($normalized_reason) {
                return mb_strpos(mb_strtolower(remove_accents($label)), $normalized_reason) !== false;
            }));
            if (!empty($matched_reasons)) {
                $reason_conditions = [];
                foreach ($matched_reasons as $reason_key) {
                    $reason_conditions[] = 'note LIKE %s';
                    $args[] = self::META_PREFIX . $reason_key . ']%';
                }
                $where[] = '(' . implode(' OR ', $reason_conditions) . ')';
            } else {
                $where[] = '1 = 0';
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

        foreach ($rows as &$row) {
            $parsed = self::parse_note_payload($row['note'] ?? '');
            $row['export_reason_key'] = $parsed['reason_key'];
            $row['export_reason_label'] = $parsed['reason_label'];
            $row['note'] = $parsed['note'];
        }
        unset($row);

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

        $header = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table_header} WHERE po_id = %d AND intent = %s",
                $po_id,
                self::INTENT
            ),
            ARRAY_A
        );
        if (!$header) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu.']);
        }

        $blog_id = (int) get_current_blog_id();
        $allow = (
            (int) ($header['request_blog_id'] ?? 0) === $blog_id
            || (int) ($header['transfer_blog_id'] ?? 0) === $blog_id
        );
        if (!$allow) {
            wp_send_json_error(['message' => 'Bạn không có quyền xem phiếu này.'], 403);
        }

        $items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT item_id, product_sku, product_name, quantity, current_stock, note
                 FROM {$table_item}
                 WHERE po_id = %d
                 ORDER BY item_id ASC",
                $po_id
            ),
            ARRAY_A
        ) ?: [];

        $parsed = self::parse_note_payload($header['note'] ?? '');
        $header['export_reason_key'] = $parsed['reason_key'];
        $header['export_reason_label'] = $parsed['reason_label'];
        $header['note'] = $parsed['note'];

        foreach ($items as &$item) {
            $line_note = (string) ($item['note'] ?? '');
            $unit = '';
            if (preg_match('/^ĐVT:\s*(.+)$/u', $line_note, $matches)) {
                $unit = trim((string) $matches[1]);
            }
            $item['unit'] = $unit;
        }
        unset($item);

        wp_send_json_success([
            'header' => $header,
            'items' => $items,
        ]);
    }
}

TGS_POS_Ajax_Adjustment_Export::init();
