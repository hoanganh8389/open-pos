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
    /** Mật khẩu nút "làm sạch dữ liệu" (xóa vĩnh viễn) — KHÁC mật khẩu khóa sổ. */
    const CLEANUP_PASSWORD = 'Tgs@1234';

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_poa_get_destinations', [__CLASS__, 'get_destinations']);
        add_action('wp_ajax_tgs_pos_poa_search_products', [__CLASS__, 'search_products']);
        add_action('wp_ajax_tgs_pos_poa_create_request', [__CLASS__, 'create_request']);
        add_action('wp_ajax_tgs_pos_poa_update_request', [__CLASS__, 'update_request']);
        add_action('wp_ajax_tgs_pos_poa_list_requests', [__CLASS__, 'list_requests']);
        add_action('wp_ajax_tgs_pos_poa_get_request_detail', [__CLASS__, 'get_request_detail']);
        // Đồng bộ "Yêu-cầu-chuyển-kho (SO)" HTsoft (Đợt 1: làm sạch + đọc trạng thái)
        add_action('wp_ajax_tgs_pos_poa_delete_all_requests', [__CLASS__, 'delete_all_requests']);
        add_action('wp_ajax_tgs_pos_poa_resync_so', [__CLASS__, 'resync_so']);
        add_action('wp_ajax_tgs_pos_poa_repush_so', [__CLASS__, 'repush_so']);
        add_action('wp_ajax_tgs_pos_poa_search_customer', [__CLASS__, 'search_customer_htsoft']);
    }

    /**
     * Tìm khách cho picker trên FORM tạo phiếu SO — GIỐNG CƠ CHẾ MÀN BÁN (nhanh):
     * tra DANH BẠ toàn quốc `global_customer_directory` (MySQL/FULLTEXT, đã có sẵn
     * `customer_code` = KHCODE HTsoft) ~vài ms. Chỉ khi danh bạ không có mới fallback
     * tra thẳng HTsoft (chậm hơn, cho khách chưa từng phát sinh đơn). Trả [{code,name,phone}].
     */
    public static function search_customer_htsoft()
    {
        self::check();
        $q = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        if (mb_strlen($q) < 2) {
            wp_send_json_success(['rows' => []]);
        }

        $rows = [];
        // 1) NHANH: danh bạ toàn quốc (customer_code = KHCODE HTsoft), tối ưu FULLTEXT/index.
        if (class_exists('TGS_Global_Customer_History')
            && TGS_Global_Customer_History::table_exists(TGS_Global_Customer_History::directory_table())) {
            $res = TGS_Global_Customer_History::search_customers($q, [
                'current_blog_id' => get_current_blog_id(),
                'limit' => 20,
            ]);
            foreach ((array) ($res['customers'] ?? []) as $c) {
                $code = trim((string) ($c['customer_code'] ?? ''));
                if ($code === '') {
                    continue; // SO cần mã KH HTsoft
                }
                $rows[] = [
                    'code'  => $code,
                    'name'  => (string) ($c['name'] ?? ''),
                    'phone' => (string) ($c['phone'] ?? ''),
                ];
            }
        }

        // 2) FALLBACK: chưa có trong danh bạ -> tra thẳng HTsoft (đầy đủ nhưng chậm hơn).
        if (empty($rows) && class_exists('TGS_HTsoft_Client') && class_exists('TGS_HTsoft_Config')) {
            try {
                $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
                $rows = $client->searchCustomers($q, 20);
            } catch (\Throwable $e) {
                // bỏ qua — trả rỗng còn hơn treo
            }
        }

        wp_send_json_success(['rows' => $rows]);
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

        // Chi nhánh + kho HTsoft mà website này đang kết nối (nguồn đi của SO).
        $branch = class_exists('TGS_POS_HTsoft_Sale_Code') ? TGS_POS_HTsoft_Sale_Code::branch() : [];
        $source_branch = trim((string) ($branch['ten'] ?? ''));
        $source_kho = '';
        global $wpdb;
        $bt = $wpdb->base_prefix . 'blogs';
        if ($wpdb->get_var("SHOW COLUMNS FROM {$bt} LIKE 'tgs_site_code'")) {
            $source_kho = (string) $wpdb->get_var($wpdb->prepare("SELECT tgs_site_code FROM {$bt} WHERE blog_id=%d", $current_blog_id));
        }

        // Nhân viên HTsoft móc với user WP đang đăng nhập (SO sẽ ghi NV này).
        $nvid = method_exists('TGS_Staff_Data', 'get_htsoft_nvid')
            ? (string) TGS_Staff_Data::get_htsoft_nvid(get_current_user_id()) : '';
        $nv_name = self::htsoft_staff_name($nvid);

        wp_send_json_success([
            'current_blog_id'   => $current_blog_id,
            'current_shop_name' => self::get_blog_name_safe($current_blog_id),
            'source_branch'     => $source_branch,
            'source_kho'        => trim($source_kho),
            'nv_mapped'         => $nvid !== '',
            'nv_name'           => $nv_name,
            'branches'          => self::htsoft_branches(),
            'reasons'           => self::htsoft_reasons(),
        ]);
    }

    /** Tên nhân viên HTsoft theo NVID (NHANVIEN.TEN). '' nếu chưa map/không đọc được. */
    private static function htsoft_staff_name(string $nvid): string
    {
        $nvid = trim($nvid);
        if ($nvid === '' || !class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config')) {
            return '';
        }
        try {
            $c = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            $r = $c->queryOne("SELECT NVTEN FROM NHANVIEN WHERE NVID = ?", [$nvid]);
            return trim((string) ($r['NVTEN'] ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Danh mục LÝ DO XUẤT của HTsoft (LYDO LDTID='X') để chọn trên form — tái dùng
     * TGS_HTsoft_Invoice::exportReasons(). Trả [{code, label}].
     */
    private static function htsoft_reasons(): array
    {
        if (!class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config') || !class_exists('TGS_HTsoft_Invoice')) {
            return [];
        }
        try {
            $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
            $rows = $svc->exportReasons();
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ((array) $rows as $r) {
            $code = trim((string) ($r['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $out[] = ['code' => $code, 'label' => trim((string) ($r['label'] ?? ''))];
        }
        return $out;
    }

    /**
     * Danh mục CHI NHÁNH HTsoft đã đồng bộ (wp_htsoft_chinhanh) để chọn "Gửi tới chi nhánh".
     * TEN = mã chi nhánh (HOTGS/CNTEST/26001Plus…), GHICHU = tên. Trả [{srid, code, name}].
     * Loại chi nhánh của CHÍNH shop đang tạo (không tự gửi cho mình).
     */
    private static function htsoft_branches(): array
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'htsoft_chinhanh';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $self_srid = '';
        if (class_exists('TGS_DM_Site') && method_exists('TGS_DM_Site', 'htsoft_srid')) {
            $self_srid = strtoupper((string) TGS_DM_Site::htsoft_srid(get_current_blog_id()));
        }
        $rows = $wpdb->get_results("SELECT SRID, TEN, GHICHU FROM {$t} ORDER BY TEN", ARRAY_A);
        $out = [];
        foreach ((array) $rows as $r) {
            $srid = (string) ($r['SRID'] ?? '');
            if ($srid === '' || ($self_srid !== '' && strtoupper($srid) === $self_srid)) {
                continue;
            }
            $out[] = [
                'srid' => $srid,
                'code' => (string) ($r['TEN'] ?? ''),
                'name' => (string) ($r['GHICHU'] ?? ''),
            ];
        }
        return $out;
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
                'barcode_main' => (string) ($row['barcode_main'] ?? ''),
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

        // Chi nhánh NHẬN chọn từ danh mục HTsoft (cụ thể hơn shop; gồm cả kho tổng không phải shop).
        $htsoft_srid_to = isset($_POST['htsoft_srid_to']) ? sanitize_text_field(wp_unslash($_POST['htsoft_srid_to'])) : '';
        $branch_to_code = isset($_POST['htsoft_branch_to_code']) ? sanitize_text_field(wp_unslash($_POST['htsoft_branch_to_code'])) : '';
        $branch_to_name = isset($_POST['htsoft_branch_to_name']) ? sanitize_text_field(wp_unslash($_POST['htsoft_branch_to_name'])) : '';

        // KH + Lý do chọn TRÊN FORM (không cấu hình chung nữa).
        $kh_code     = isset($_POST['htsoft_kh_code']) ? sanitize_text_field(wp_unslash($_POST['htsoft_kh_code'])) : '';
        $kh_name     = isset($_POST['htsoft_kh_name']) ? sanitize_text_field(wp_unslash($_POST['htsoft_kh_name'])) : '';
        $reason_code = isset($_POST['htsoft_reason_code']) ? sanitize_text_field(wp_unslash($_POST['htsoft_reason_code'])) : '';
        if ($reason_code === '') {
            $reason_code = 'XCKho';
        }

        // Đích = CHI NHÁNH HTsoft (đại diện, gồm cả kho tổng). Bắt buộc.
        if ($htsoft_srid_to === '') {
            wp_send_json_error(['message' => 'Vui lòng chọn chi nhánh HTsoft nhận.']);
        }
        if ($kh_code === '') {
            wp_send_json_error(['message' => 'Vui lòng chọn Khách hàng (HTsoft).']);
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

        foreach ($items as $index => $item) {
            $lot_no = sanitize_text_field((string) ($item['lot_no'] ?? ''));
            $exp_raw = trim((string) ($item['exp_date'] ?? ''));
            $exp_date = self::normalize_exp_date($exp_raw);
            if ($exp_raw !== '' && $exp_date === null) {
                wp_send_json_error(['message' => 'Dòng ' . ($index + 1) . ': Hạn dùng phải theo định dạng dd/mm/yyyy hoặc yyyy-mm-dd.']);
            }
            $items[$index]['lot_no'] = $lot_no;
            $items[$index]['exp_date'] = $exp_date;
        }

        $request_blog_name = self::get_blog_name_safe($request_blog_id);
        $receive_blog_name = $receive_blog_id > 0
            ? self::get_blog_name_safe($receive_blog_id)
            : trim($branch_to_code . ' - ' . $branch_to_name, ' -');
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
                'htsoft_srid_to' => $htsoft_srid_to ?: null,
                'htsoft_branch_to_code' => $branch_to_code ?: null,
                'htsoft_branch_to_name' => $branch_to_name ?: null,
                'htsoft_kh_code' => $kh_code ?: null,
                'htsoft_kh_name' => $kh_name ?: null,
                'htsoft_reason_code' => $reason_code ?: null,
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
                'lot_no' => sanitize_text_field((string) ($item['lot_no'] ?? '')),
                'exp_date' => self::normalize_exp_date((string) ($item['exp_date'] ?? '')),
                'created_at' => $now,
            ]);
        }

        // ĐỢT 2: nếu shop BẬT đẩy SO -> đẩy ngược sang HTsoft thành "Yêu-cầu-chuyển-kho (SO)"
        // (Chờ duyệt). Đẩy lỗi KHÔNG chặn việc lưu local — phiếu vẫn còn để "Đẩy lại SO".
        $so_push = null;
        if (class_exists('TGS_POS_Transfer_SO_Config') && TGS_POS_Transfer_SO_Config::is_enabled()) {
            $so_push = self::push_so_for_po($po_id);
        }

        $resp = [
            'po_id' => $po_id,
            'po_code' => $po_code,
            'message' => 'Đã tạo phiếu đề nghị điều chuyển thành công.',
            'list_url' => home_url('pos-transfer-request'),
            'detail_url' => admin_url('admin.php?page=tgs-shop-management&view=poa-detail&po_id=' . $po_id),
        ];
        if ($so_push !== null) {
            $resp['so_push'] = $so_push;
            if (!empty($so_push['ok'])) {
                $resp['message'] .= ' Đã đẩy SO ' . (string) ($so_push['so_phieu'] ?? '') . ' sang HTsoft (Chờ duyệt).';
            } else {
                $resp['message'] .= ' (Chưa đẩy được SO: ' . (string) ($so_push['error'] ?? '') . ')';
            }
        }
        wp_send_json_success($resp);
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
            'to_shop' => "CONCAT_WS(' ', receive_blog_name, htsoft_branch_to_code, htsoft_branch_to_name)",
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
        $created_from = sanitize_text_field($_POST['created_from'] ?? '');
        $created_to = sanitize_text_field($_POST['created_to'] ?? '');
        foreach (['created_from' => $created_from, 'created_to' => $created_to] as $key => $value) {
            $date_parts = $value !== '' ? explode('-', $value) : [];
            if ($value !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
                || !checkdate((int) ($date_parts[1] ?? 0), (int) ($date_parts[2] ?? 0), (int) ($date_parts[0] ?? 0)))) {
                wp_send_json_error(['message' => 'Ngày tạo không hợp lệ.'], 400);
            }
        }
        if ($created_from !== '' && $created_to !== '' && $created_from > $created_to) {
            wp_send_json_error(['message' => 'Khoảng ngày tạo không hợp lệ.'], 400);
        }
        if ($created_from !== '') {
            $where[] = 'created_at >= %s';
            $args[] = $created_from . ' 00:00:00';
        }
        if ($created_to !== '') {
            $where[] = 'created_at < %s';
            $args[] = date('Y-m-d', strtotime($created_to . ' +1 day')) . ' 00:00:00';
        }
        $where_sql = implode(' AND ', $where);
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table_header} WHERE {$where_sql}",
            $args
        ));
        $query_args = array_merge($args, [$per_page, $offset]);
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT po_id, po_code, status, intent, source_kind,
                        request_blog_id, request_blog_name,
                        transfer_blog_id, transfer_blog_name,
                        receive_blog_id, receive_blog_name,
                        htsoft_branch_to_code, htsoft_branch_to_name,
                        total_items, total_quantity,
                        note, created_at, updated_at,
                        htsoft_mdcode, htsoft_mdid, htsoft_status, htsoft_approved,
                        htsoft_submited_date, htsoft_synced_at
                 FROM {$table_header}
                 WHERE {$where_sql}
                 ORDER BY created_at DESC, po_id DESC
                 LIMIT %d OFFSET %d",
                $query_args
            ),
            ARRAY_A
        ) ?: [];
        foreach ($rows as &$row) {
            $row['editable'] = self::is_editable_request($row, $blog_id);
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
        $header['editable'] = self::is_editable_request($header, $blog_id);

        // Bổ sung nhãn hiển thị cho phần thông tin phiếu. Các giá trị gốc vẫn
        // được giữ nguyên để không làm thay đổi luồng tạo/sửa/đẩy SO.
        $created_by = (int) ($header['created_by'] ?? 0);
        $created_user = $created_by > 0 ? get_userdata($created_by) : false;
        $header['created_by_name'] = $created_user ? (string) $created_user->display_name : '';

        $staff_id = ($created_by > 0 && method_exists('TGS_Staff_Data', 'get_htsoft_nvid'))
            ? trim((string) TGS_Staff_Data::get_htsoft_nvid($created_by))
            : '';
        $header['htsoft_staff_id'] = $staff_id;
        $header['htsoft_staff_name'] = $staff_id !== '' ? self::htsoft_staff_name($staff_id) : '';

        $reason_code = trim((string) ($header['htsoft_reason_code'] ?? ''));
        $header['htsoft_reason_label'] = '';
        if ($reason_code !== '') {
            foreach (self::htsoft_reasons() as $reason) {
                if ((string) ($reason['code'] ?? '') === $reason_code) {
                    $header['htsoft_reason_label'] = (string) ($reason['label'] ?? '');
                    break;
                }
            }
            if ($header['htsoft_reason_label'] === '' && $reason_code === 'XCKho') {
                $header['htsoft_reason_label'] = 'Xuất chuyển kho';
            }
        }

        $items = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT item_id, product_sku, product_name, quantity, current_stock, min_qty, max_qty, note, lot_no, exp_date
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
            $product_map = TGS_POS_Global_Products::get_products_by_skus(
                $skus,
                $stock_blog_id > 0 ? $stock_blog_id : $blog_id
            );
            foreach ($items as &$item) {
                $sku = (string) ($item['product_sku'] ?? '');
                if ($sku !== '' && array_key_exists($sku, $stock_map)) {
                    $item['current_stock'] = $stock_map[$sku];
                }
                // ĐVT nhỏ nhất theo Bảng gốc (tồn tính theo đơn vị này)
                $item['unit'] = class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_unit_for_sku')
                    ? TGS_POS_Price_List::base_unit_for_sku($sku, (string) ($product_map[$sku]['global_product_unit'] ?? ''))
                    : (string) ($product_map[$sku]['global_product_unit'] ?? '');
            }
            unset($item);
        }

        wp_send_json_success([
            'header' => $header,
            'items' => $items,
        ]);
    }

    /** Quyền sửa chỉ thuộc shop lập/xuất, phiếu local lập hôm nay và còn chờ duyệt.
     * Phiếu chưa đẩy SO vẫn được sửa local để hoàn thiện trước khi đẩy HTsoft.
     */
    private static function is_editable_request(array $header, int $blog_id): bool
    {
        $created = substr((string) ($header['created_at'] ?? ''), 0, 10);
        return (int) ($header['request_blog_id'] ?? 0) === $blog_id
            && (string) ($header['intent'] ?? '') === 'shop_transfer_to_shop'
            && (string) ($header['status'] ?? '') === 'pending'
            && empty($header['htsoft_approved'])
            && $created === current_time('Y-m-d');
    }

    /** Sửa phiếu trong ngày: phiếu đã đẩy cập nhật SO trước; phiếu chưa đẩy chỉ cập nhật local. */
    public static function update_request()
    {
        self::check();
        global $wpdb;
        $po_id = (int) ($_POST['po_id'] ?? 0);
        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        $table_item = $wpdb->base_prefix . 'global_po_adjustment_item';
        $header = $po_id > 0 ? $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_header} WHERE po_id=%d", $po_id), ARRAY_A) : null;
        if (!$header || !self::is_editable_request($header, (int) get_current_blog_id())) {
            wp_send_json_error(['message' => 'Chỉ sửa được phiếu của shop lập hôm nay và đang chờ duyệt.'], 403);
        }
        $items = json_decode(wp_unslash($_POST['items'] ?? '[]'), true);
        $items = is_array($items) ? array_values(array_filter($items, static function ($item) {
            return trim((string) ($item['sku'] ?? '')) !== '' && (float) ($item['quantity'] ?? 0) > 0;
        })) : [];
        if (!$items) wp_send_json_error(['message' => 'Phiếu chưa có dòng sản phẩm hợp lệ.']);
        foreach ($items as $index => $item) {
            $raw_exp = trim((string) ($item['exp_date'] ?? ''));
            if ($raw_exp !== '' && self::normalize_exp_date($raw_exp) === null) {
                wp_send_json_error(['message' => 'Dòng ' . ($index + 1) . ': Hạn dùng không hợp lệ.']);
            }
            $items[$index]['lot_no'] = sanitize_text_field((string) ($item['lot_no'] ?? ''));
            $items[$index]['exp_date'] = self::normalize_exp_date($raw_exp);
            $items[$index]['note'] = sanitize_text_field((string) ($item['note'] ?? ''));
            $items[$index]['sku'] = sanitize_text_field((string) ($item['sku'] ?? ''));
            $items[$index]['name'] = sanitize_text_field((string) ($item['name'] ?? ''));
        }
        $blog_id = (int) get_current_blog_id();
        $stock_map = self::get_current_stock_map($blog_id, array_unique(array_column($items, 'sku')));
        $requested = [];
        foreach ($items as $item) $requested[$item['sku']] = ($requested[$item['sku']] ?? 0) + (float) $item['quantity'];
        foreach ($requested as $sku => $qty) {
            if ($qty > (float) ($stock_map[$sku] ?? 0)) {
                wp_send_json_error(['message' => sprintf('%s chỉ còn %s, không thể điều chuyển %s.', $sku, $stock_map[$sku] ?? 0, $qty)]);
            }
        }
        $updated = $header;
        $updated['htsoft_srid_to'] = sanitize_text_field((string) ($_POST['htsoft_srid_to'] ?? ''));
        $updated['htsoft_branch_to_code'] = sanitize_text_field((string) ($_POST['htsoft_branch_to_code'] ?? ''));
        $updated['htsoft_branch_to_name'] = sanitize_text_field((string) ($_POST['htsoft_branch_to_name'] ?? ''));
        $updated['htsoft_kh_code'] = sanitize_text_field((string) ($_POST['htsoft_kh_code'] ?? ''));
        $updated['htsoft_kh_name'] = sanitize_text_field((string) ($_POST['htsoft_kh_name'] ?? ''));
        $updated['htsoft_reason_code'] = sanitize_text_field((string) ($_POST['htsoft_reason_code'] ?? '')) ?: 'XCKho';
        $updated['note'] = sanitize_textarea_field((string) ($_POST['note'] ?? ''));
        if ($updated['htsoft_srid_to'] === '' || $updated['htsoft_kh_code'] === '') wp_send_json_error(['message' => 'Vui lòng chọn chi nhánh nhận và khách hàng HTsoft.']);
        $has_remote_so = trim((string) ($header['htsoft_mdcode'] ?? '')) !== ''
            && trim((string) ($header['htsoft_mdid'] ?? '')) !== '';
        if ($has_remote_so) {
            if (!class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config') || !class_exists('TGS_HTsoft_Invoice')) {
                wp_send_json_error(['message' => 'Chưa bật kết nối HTsoft, không thể đồng bộ sửa phiếu.']);
            }
            $prepared = self::build_transfer_so_payload($updated, $items);
            if (empty($prepared['ok'])) wp_send_json_error(['message' => (string) $prepared['error']]);
            try {
                $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
                $remote = $svc->updateTransferOrder(array_merge($prepared['payload'], [
                    'mdid' => (string) $header['htsoft_mdid'], 'so_phieu' => (string) $header['htsoft_mdcode'],
                ]), false);
            } catch (\Throwable $e) { $remote = ['ok' => false, 'error' => $e->getMessage()]; }
            if (empty($remote['ok'])) {
                // Chi tiết ODBC/SQL chỉ ghi server log; không trả thẳng cấu trúc DB ra giao diện POS.
                error_log(sprintf(
                    '[TGS_POS_POA] Cập nhật SO HTsoft thất bại. po_id=%d, so_phieu=%s, error=%s',
                    $po_id,
                    (string) $header['htsoft_mdcode'],
                    (string) ($remote['error'] ?? 'unknown')
                ));
                wp_send_json_error(['message' => 'Cập nhật SO HTsoft thất bại.']);
            }
        }
        $now = current_time('mysql');
        $total_qty = array_sum(array_map(static function ($item) { return (float) $item['quantity']; }, $items));
        $config_map = self::get_stock_config_map($blog_id);
        $wpdb->query('START TRANSACTION');
        try {
            $header_data = [
                'htsoft_srid_to' => $updated['htsoft_srid_to'], 'htsoft_branch_to_code' => $updated['htsoft_branch_to_code'],
                'htsoft_branch_to_name' => $updated['htsoft_branch_to_name'], 'htsoft_kh_code' => $updated['htsoft_kh_code'],
                'htsoft_kh_name' => $updated['htsoft_kh_name'], 'htsoft_reason_code' => $updated['htsoft_reason_code'],
                'note' => $updated['note'], 'total_items' => count($items), 'total_quantity' => $total_qty,
                'updated_at' => $now,
            ];
            if ($has_remote_so) {
                $header_data['htsoft_synced_at'] = $now;
            }
            $ok = $wpdb->update($table_header, $header_data, ['po_id' => $po_id]);
            if ($ok === false || $wpdb->delete($table_item, ['po_id' => $po_id]) === false) throw new \RuntimeException('Không lưu được dữ liệu local.');
            foreach ($items as $item) {
                if ($wpdb->insert($table_item, ['po_id' => $po_id, 'product_sku' => $item['sku'], 'product_name' => $item['name'],
                    'quantity' => (float) $item['quantity'], 'current_stock' => (float) ($stock_map[$item['sku']] ?? 0),
                    'min_qty' => (int) (($config_map[$item['sku']]['min'] ?? 0)), 'max_qty' => (int) (($config_map[$item['sku']]['max'] ?? 0)),
                    'note' => $item['note'], 'lot_no' => $item['lot_no'], 'exp_date' => $item['exp_date'], 'created_at' => $now]) === false) throw new \RuntimeException('Không lưu được dòng hàng local.');
            }
            $wpdb->query('COMMIT');
        } catch (\Throwable $e) {
            $wpdb->query('ROLLBACK');
            error_log(sprintf('[TGS_POS_POA] Lưu phiếu điều chuyển thất bại. po_id=%d, error=%s', $po_id, $e->getMessage()));
            wp_send_json_error(['message' => 'Cập nhật phiếu thất bại.']);
        }
        wp_send_json_success(['message' => $has_remote_so
            ? ('Đã cập nhật phiếu và đồng bộ SO ' . $header['htsoft_mdcode'] . ' trên HTsoft.')
            : 'Đã cập nhật phiếu. Phiếu chưa được đẩy lên HTsoft.']);
    }

    /* =========================================================================
     * ĐỒNG BỘ "Yêu-cầu-chuyển-kho (SO)" HTsoft — ĐỢT 1 (làm sạch + đọc trạng thái)
     * ========================================================================= */

    /**
     * Bản đồ blog ↔ SRID (chi nhánh HTsoft) từ wp_sitemeta (1 option network,
     * KHÔNG switch_to_blog). Trả [blog_to_srid, srid_to_blog, blog_to_name].
     */
    private static function srid_blog_maps()
    {
        $blog_to_srid = [];
        $srid_to_blog = [];
        $blog_to_name = [];
        if (class_exists('TGS_Hierarchy_Data') && method_exists('TGS_Hierarchy_Data', 'get_sites_info')) {
            $sites = TGS_Hierarchy_Data::get_sites_info();
            if (is_array($sites)) {
                foreach ($sites as $bid => $info) {
                    $bid = (int) $bid;
                    $srid = isset($info['htsoft_srid']) ? strtoupper(trim((string) $info['htsoft_srid'])) : '';
                    $blog_to_srid[$bid] = $srid;
                    $blog_to_name[$bid] = (string) ($info['name'] ?? '');
                    if ($srid !== '') {
                        $srid_to_blog[$srid] = $bid;
                    }
                }
            }
        }
        return [$blog_to_srid, $srid_to_blog, $blog_to_name];
    }

    /** Chuẩn hoá datetime từ sqlsrv ('...HH:ii:ss.mmm') về 'Y-m-d H:i:s' hoặc null. */
    private static function norm_dt($v)
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $dot = strpos($v, '.');
        if ($dot !== false) {
            $v = substr($v, 0, $dot);
        }
        $ts = strtotime($v);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    /** Chuẩn hóa HSD của dòng hàng sang DATE local/HTsoft; không đoán định dạng mơ hồ. */
    private static function normalize_exp_date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') return null;
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }
        return null;
    }

    /**
     * Kéo dòng hàng của 1 phiếu SO (MUACTDON) về bảng item local + cập nhật
     * total_items/total_quantity ở header. Xóa dòng cũ rồi ghi mới (idempotent).
     */
    private static function sync_so_items($client, $po_id, $mdid)
    {
        global $wpdb;
        $po_id = (int) $po_id;
        $mdid  = trim((string) $mdid);
        if ($po_id <= 0 || $mdid === '' || !is_object($client)
            || !method_exists($client, 'loadPurchaseOrderItemsByMdid')) {
            return;
        }

        try {
            $lines = $client->loadPurchaseOrderItemsByMdid($mdid);
        } catch (\Throwable $e) {
            return; // best-effort: lỗi đọc item không làm hỏng đồng bộ header
        }

        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        $table_item   = $wpdb->base_prefix . 'global_po_adjustment_item';
        if (!self::table_exists($table_item)) {
            return;
        }

        // Xóa cứng dòng cũ (bản ghi mirror, không cần soft-delete).
        $wpdb->delete($table_item, ['po_id' => $po_id]);

        $now = current_time('mysql');
        $total_items = 0;
        $total_qty = 0.0;
        foreach ((array) $lines as $ln) {
            $sku = sanitize_text_field((string) ($ln['sku'] ?? ''));
            $name = sanitize_text_field((string) ($ln['name'] ?? ''));
            $qty = (float) ($ln['qty'] ?? 0);
            $note = sanitize_text_field((string) ($ln['note'] ?? ''));
            $lot_no = sanitize_text_field((string) ($ln['lot_no'] ?? ''));
            $exp_date = self::normalize_exp_date((string) ($ln['exp_date'] ?? ''));
            if ($sku === '' && $name === '' && $qty == 0) {
                continue;
            }
            $wpdb->insert($table_item, [
                'po_id'        => $po_id,
                'product_sku'  => $sku,
                'product_name' => $name,
                'quantity'     => $qty,
                'current_stock' => 0,
                'min_qty'      => 0,
                'max_qty'      => 0,
                'note'         => $note,
                'lot_no'       => $lot_no,
                'exp_date'     => $exp_date,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $total_items++;
            $total_qty += $qty;
        }

        $wpdb->update(
            $table_header,
            ['total_items' => $total_items, 'total_quantity' => $total_qty, 'updated_at' => $now],
            ['po_id' => $po_id]
        );
    }

    /**
     * Map SKU -> đơn giá bán (giá HTsoft) theo ĐVT GỐC, dùng nguồn giá POS (TGS_POS_Price_List).
     * Ưu tiên giá ĐVT có ratio=1 (gốc); thiếu thì suy từ ĐVT khác chia ratio. Thiếu hẳn -> 0.
     */
    private static function sale_price_map(array $skus, $blog_id)
    {
        $out = [];
        if (!class_exists('TGS_POS_Price_List') || empty($skus)) {
            return $out;
        }
        $cfgs = TGS_POS_Price_List::configs_for_skus($skus, $blog_id);
        foreach ((array) $cfgs as $sku => $list) {
            $base = null;
            $fallback = null;
            foreach ((array) $list as $c) {
                $p = $c['unit_price'] ?? null;
                if ($p === null || $p === '') {
                    continue;
                }
                $ratio = (float) ($c['ratio'] ?? 1);
                if ($ratio == 1.0 && $base === null) {
                    $base = (float) $p;
                }
                if ($fallback === null && $ratio > 0) {
                    $fallback = (float) $p / $ratio;
                }
            }
            $out[$sku] = $base !== null ? $base : ($fallback !== null ? $fallback : 0.0);
        }
        return $out;
    }

    /** Tạo payload HTsoft từ header/dòng local, dùng chung cho tạo mới và cập nhật SO. */
    private static function build_transfer_so_payload(array $po, array $items): array
    {
        global $wpdb;
        $custCode = trim((string) ($po['htsoft_kh_code'] ?? ''));
        if ($custCode === '') return ['ok' => false, 'error' => 'Phiếu chưa chọn Khách hàng (HTsoft) để đẩy SO.'];
        $blog_id = (int) get_current_blog_id();
        list($blog_to_srid, , ) = self::srid_blog_maps();
        $sridFrom = (string) ($blog_to_srid[$blog_id] ?? '');
        if ($sridFrom === '') return ['ok' => false, 'error' => 'Shop chưa map chi nhánh HTsoft (SRID).'];
        $sridTo = strtoupper(trim((string) ($po['htsoft_srid_to'] ?? '')));
        if ($sridTo === '') {
            $sridTo = (string) ($blog_to_srid[(int) ($po['receive_blog_id'] ?? 0)] ?? '');
        }
        if ($sridTo === '') return ['ok' => false, 'error' => 'Chưa xác định chi nhánh nhận (SRID).'];
        $branch = class_exists('TGS_POS_HTsoft_Sale_Code') ? TGS_POS_HTsoft_Sale_Code::branch() : [];
        $prefix = (string) ($branch['prefix'] ?? '');
        $prefixLen = (int) ($branch['prefix_len'] ?? 5);
        $blogs = $wpdb->base_prefix . 'blogs';
        $kho = $wpdb->get_var("SHOW COLUMNS FROM {$blogs} LIKE 'tgs_site_code'")
            ? (string) $wpdb->get_var($wpdb->prepare("SELECT tgs_site_code FROM {$blogs} WHERE blog_id=%d", $blog_id)) : '';
        if ($prefix === '' || trim($kho) === '') return ['ok' => false, 'error' => 'Shop chưa gán chi nhánh/kho HTsoft.'];
        $skus = array_values(array_unique(array_filter(array_map(static function ($item) {
            return (string) ($item['product_sku'] ?? $item['sku'] ?? '');
        }, $items))));
        $prices = self::sale_price_map($skus, $blog_id);
        $lines = [];
        foreach ($items as $item) {
            $sku = trim((string) ($item['product_sku'] ?? $item['sku'] ?? ''));
            $qty = (float) ($item['quantity'] ?? 0);
            if ($sku === '' || $qty <= 0) continue;
            $lines[] = ['mhcode' => $sku, 'soluong' => $qty, 'giaban' => (float) ($prices[$sku] ?? 0),
                'ghi_chu' => (string) ($item['note'] ?? ''), 'lot_no' => sanitize_text_field((string) ($item['lot_no'] ?? '')),
                'exp_date' => self::normalize_exp_date((string) ($item['exp_date'] ?? ''))];
        }
        if (!$lines) return ['ok' => false, 'error' => 'Không có dòng hàng hợp lệ.'];
        return ['ok' => true, 'payload' => [
            'branch' => ['srid' => $sridFrom, 'code_prefix' => $prefix, 'code_prefix_len' => $prefixLen,
                'kho_code' => trim($kho), 'nvid' => method_exists('TGS_Staff_Data', 'get_htsoft_nvid') ? (string) TGS_Staff_Data::get_htsoft_nvid(get_current_user_id()) : ''],
            'srid_to' => $sridTo, 'khach' => ['ma' => $custCode],
            'ldx_code' => trim((string) ($po['htsoft_reason_code'] ?? '')) ?: 'XCKho',
            'ca_ten' => ((int) date('G') < 12) ? 'Ca sáng' : 'Ca chiều',
            'ghi_chu' => (string) ($po['note'] ?? '') ?: ('Đề nghị điều chuyển ' . (string) ($po['po_code'] ?? '')),
            'lines' => $lines,
        ]];
    }

    /**
     * ĐẨY 1 phiếu đề nghị điều chuyển sang HTsoft thành "Yêu-cầu-chuyển-kho (SO)" (Chờ duyệt).
     * Idempotent: phiếu đã có htsoft_mdcode -> trả 'already'. Gate công tắc riêng theo shop
     * (TGS_POS_Transfer_SO_Config). Đẩy OK -> lưu htsoft_mdid/mdcode + trạng thái vào header local.
     */
    private static function push_so_for_po($po_id)
    {
        global $wpdb;
        $po_id = (int) $po_id;
        if ($po_id <= 0) {
            return ['ok' => false, 'error' => 'Thiếu phiếu.'];
        }
        if (!class_exists('TGS_POS_Transfer_SO_Config') || !TGS_POS_Transfer_SO_Config::is_enabled()) {
            return ['ok' => false, 'error' => 'Shop chưa bật đẩy SO.', 'disabled' => true];
        }
        if (!class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config') || !class_exists('TGS_HTsoft_Invoice')) {
            return ['ok' => false, 'error' => 'Chưa bật kết nối HTsoft (connector).'];
        }

        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        $table_item   = $wpdb->base_prefix . 'global_po_adjustment_item';
        $po = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table_header} WHERE po_id=%d", $po_id), ARRAY_A);
        if (!$po) {
            return ['ok' => false, 'error' => 'Không tìm thấy phiếu.'];
        }
        if (!empty($po['htsoft_mdcode'])) {
            return ['ok' => true, 'already' => true, 'so_phieu' => (string) $po['htsoft_mdcode']];
        }

        // KH + lý do lấy TỪ PHIẾU (chọn trên form tạo phiếu).
        $custCode = trim((string) ($po['htsoft_kh_code'] ?? ''));
        if ($custCode === '') {
            return ['ok' => false, 'error' => 'Phiếu chưa chọn Khách hàng (HTsoft) để đẩy SO.'];
        }
        $reasonCode = trim((string) ($po['htsoft_reason_code'] ?? '')) ?: 'XCKho';

        $blog_id = (int) get_current_blog_id();
        list($blog_to_srid, , ) = self::srid_blog_maps();
        $sridFrom = (string) ($blog_to_srid[$blog_id] ?? '');
        if ($sridFrom === '') {
            return ['ok' => false, 'error' => 'Shop chưa map chi nhánh HTsoft (SRID).'];
        }
        // Ưu tiên chi nhánh HTsoft chọn trực tiếp (cụ thể hơn, gồm cả kho tổng); fallback shop nhận→SRID.
        $sridTo = strtoupper(trim((string) ($po['htsoft_srid_to'] ?? '')));
        if ($sridTo === '') {
            $recvBlog = (int) ($po['receive_blog_id'] ?? 0);
            $sridTo = (string) ($blog_to_srid[$recvBlog] ?? '');
        }
        if ($sridTo === '') {
            return ['ok' => false, 'error' => 'Chưa xác định chi nhánh nhận (SRID) — chọn chi nhánh HTsoft hoặc shop nhận đã map.'];
        }

        $branch = class_exists('TGS_POS_HTsoft_Sale_Code') ? TGS_POS_HTsoft_Sale_Code::branch() : [];
        $prefix = (string) ($branch['prefix'] ?? '');
        $prefixLen = (int) ($branch['prefix_len'] ?? 5);
        $kho = '';
        $bt = $wpdb->base_prefix . 'blogs';
        if ($wpdb->get_var("SHOW COLUMNS FROM {$bt} LIKE 'tgs_site_code'")) {
            $kho = (string) $wpdb->get_var($wpdb->prepare("SELECT tgs_site_code FROM {$bt} WHERE blog_id=%d", $blog_id));
        }
        if ($prefix === '' || trim($kho) === '') {
            return ['ok' => false, 'error' => 'Shop chưa gán chi nhánh/kho HTsoft.'];
        }
        $nvid = method_exists('TGS_Staff_Data', 'get_htsoft_nvid')
            ? (string) TGS_Staff_Data::get_htsoft_nvid(get_current_user_id()) : '';

        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT product_sku, quantity, note, lot_no, exp_date FROM {$table_item} WHERE po_id=%d ORDER BY item_id",
            $po_id
        ), ARRAY_A);
        if (!$items) {
            return ['ok' => false, 'error' => 'Phiếu không có dòng hàng.'];
        }
        $skus = array_values(array_unique(array_filter(array_map(static function ($r) {
            return (string) ($r['product_sku'] ?? '');
        }, $items))));
        $price = self::sale_price_map($skus, $blog_id);

        $lines = [];
        foreach ($items as $it) {
            $sku = (string) ($it['product_sku'] ?? '');
            $qty = (float) ($it['quantity'] ?? 0);
            if ($sku === '' || $qty <= 0) {
                continue;
            }
            $lines[] = [
                'mhcode'  => $sku,
                'soluong' => $qty,
                'giaban'  => (float) ($price[$sku] ?? 0),
                'ghi_chu' => (string) ($it['note'] ?? ''),
                'lot_no'  => sanitize_text_field((string) ($it['lot_no'] ?? '')),
                'exp_date' => self::normalize_exp_date((string) ($it['exp_date'] ?? '')),
            ];
        }
        if (!$lines) {
            return ['ok' => false, 'error' => 'Không có dòng hàng hợp lệ.'];
        }

        $ca = ((int) date('G') < 12) ? 'Ca sáng' : 'Ca chiều';
        $payload = [
            'branch' => [
                'srid' => $sridFrom, 'code_prefix' => $prefix, 'code_prefix_len' => $prefixLen,
                'kho_code' => trim($kho), 'nvid' => trim($nvid),
            ],
            'srid_to' => $sridTo,
            'khach'   => ['ma' => $custCode],
            'ldx_code' => $reasonCode,
            'ca_ten'  => $ca,
            'ghi_chu' => (string) ($po['note'] ?? '') ?: ('Đề nghị điều chuyển ' . (string) $po['po_code']),
            'lines'   => $lines,
        ];

        try {
            $svc = new TGS_HTsoft_Invoice(new TGS_HTsoft_Client(TGS_HTsoft_Config::db()));
            $res = $svc->createTransferOrder($payload, false);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Lỗi đẩy SO: ' . $e->getMessage()];
        }
        if (empty($res['ok'])) {
            return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Đẩy SO thất bại.')];
        }

        $now = current_time('mysql');
        $wpdb->update($table_header, [
            'htsoft_mdcode'        => (string) $res['so_phieu'],
            'htsoft_mdid'          => strtoupper((string) $res['mdid']),
            'htsoft_status'        => 0,
            'htsoft_approved'      => 0,
            'htsoft_submited_date' => $now,
            'htsoft_synced_at'     => $now,
            'status'               => 'pending',
            'updated_at'           => $now,
        ], ['po_id' => $po_id]);

        return ['ok' => true, 'so_phieu' => (string) $res['so_phieu'], 'mdid' => (string) $res['mdid']];
    }

    /**
     * AJAX "Đẩy lại SO": đẩy 1 phiếu local (chưa có htsoft_mdcode) sang HTsoft.
     */
    public static function repush_so()
    {
        self::check();
        $po_id = isset($_POST['po_id']) ? (int) $_POST['po_id'] : 0;
        if ($po_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã phiếu.']);
        }
        $res = self::push_so_for_po($po_id);
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => (string) ($res['error'] ?? 'Đẩy SO thất bại.')]);
        }
        wp_send_json_success([
            'message' => !empty($res['already'])
                ? ('Phiếu đã có SO ' . (string) ($res['so_phieu'] ?? '') . '.')
                : ('Đã đẩy SO ' . (string) ($res['so_phieu'] ?? '') . ' sang HTsoft (Chờ duyệt).'),
            'so_phieu' => (string) ($res['so_phieu'] ?? ''),
        ]);
    }

    /**
     * Nút "🗑 Xóa toàn bộ (làm sạch)": XÓA VĨNH VIỄN mọi phiếu đề nghị điều chuyển
     * do shop này KHỞI TẠO (request/transfer = shop này). Không đụng phiếu shop khác
     * gửi đến. Yêu cầu mật khẩu Tgs@1234.
     */
    public static function delete_all_requests()
    {
        self::check();

        $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
        if (!hash_equals(self::CLEANUP_PASSWORD, $password)) {
            wp_send_json_error(['message' => 'Mật khẩu không đúng.'], 403);
        }

        global $wpdb;
        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        $table_item   = $wpdb->base_prefix . 'global_po_adjustment_item';
        if (!self::table_exists($table_header)) {
            wp_send_json_error(['message' => 'Thiếu bảng PO Adjustment.']);
        }

        $blog_id = (int) get_current_blog_id();
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT po_id FROM {$table_header}
             WHERE intent = %s AND (request_blog_id = %d OR transfer_blog_id = %d)",
            'shop_transfer_to_shop',
            $blog_id,
            $blog_id
        ));
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));

        $deleted_headers = 0;
        $deleted_items = 0;
        if (!empty($ids)) {
            $in = implode(',', $ids); // đã intval → an toàn
            if (self::table_exists($table_item)) {
                $deleted_items = (int) $wpdb->query("DELETE FROM {$table_item} WHERE po_id IN ({$in})");
            }
            $deleted_headers = (int) $wpdb->query("DELETE FROM {$table_header} WHERE po_id IN ({$in})");
        }

        wp_send_json_success([
            'message' => sprintf('Đã xóa vĩnh viễn %d phiếu (%d dòng sản phẩm).', $deleted_headers, $deleted_items),
            'deleted_headers' => $deleted_headers,
            'deleted_items' => $deleted_items,
        ]);
    }

    /**
     * Nút "↻ Đồng bộ lại SO" (+ tự chạy khi vào trang): đọc "Yêu-cầu-chuyển-kho (SO)"
     * HTsoft cho chi nhánh shop hiện tại (MUADON ISPO=0, SRIDFROM = SRID shop) →
     * UPSERT trạng thái vào local (theo htsoft_mdcode). SO chưa có local → tạo bản
     * ghi mirror để list hiển thị trạng thái (đã duyệt chưa / ngày submit).
     */
    public static function resync_so()
    {
        self::check();

        global $wpdb;
        $table_header = $wpdb->base_prefix . 'global_po_adjustment';
        if (!self::table_exists($table_header)) {
            wp_send_json_error(['message' => 'Thiếu bảng PO Adjustment.']);
        }
        if (!class_exists('TGS_HTsoft_Client') || !class_exists('TGS_HTsoft_Config')) {
            wp_send_json_error(['message' => 'Chưa bật kết nối HTsoft (connector).']);
        }

        $blog_id = (int) get_current_blog_id();
        list($blog_to_srid, $srid_to_blog, $blog_to_name) = self::srid_blog_maps();
        $srid = isset($blog_to_srid[$blog_id]) ? (string) $blog_to_srid[$blog_id] : '';
        if ($srid === '') {
            wp_send_json_error(['message' => 'Shop chưa được map chi nhánh HTsoft (SRID). Thiết lập ở Cấu trúc Multisite.']);
        }

        try {
            $client = new TGS_HTsoft_Client(TGS_HTsoft_Config::db());
            $rows = $client->loadPurchaseOrdersBySrid($srid, 500);
        } catch (\Throwable $e) {
            wp_send_json_error(['message' => 'Lỗi đọc SO từ HTsoft: ' . $e->getMessage()]);
        }

        $now = current_time('mysql');
        $uid = (int) get_current_user_id();
        $request_blog_name = self::get_blog_name_safe($blog_id);
        $updated = 0;
        $created = 0;

        foreach ($rows as $r) {
            $mdcode = trim((string) ($r['MDCODE'] ?? ''));
            if ($mdcode === '') {
                continue;
            }
            $mdid       = strtoupper(trim((string) ($r['MDID'] ?? '')));
            $status_int = (isset($r['STATUS']) && $r['STATUS'] !== null) ? (int) $r['STATUS'] : null;
            $approved   = !empty($r['APPROVED']) ? 1 : 0;
            $submited   = self::norm_dt($r['SUBMITEDDATE'] ?? null);
            $diengiai   = (string) ($r['DIENGIAI'] ?? '');
            $approvedBy = trim((string) ($r['APPROVEDBY'] ?? ''));
            $approvedAt = self::norm_dt($r['APPROVEDDATE'] ?? null);
            $srid_to    = strtoupper(trim((string) ($r['SRIDTO'] ?? '')));
            $recv_blog  = isset($srid_to_blog[$srid_to]) ? (int) $srid_to_blog[$srid_to] : $blog_id;
            $recv_name  = (isset($blog_to_name[$recv_blog]) && $blog_to_name[$recv_blog] !== '')
                ? (string) $blog_to_name[$recv_blog]
                : self::get_blog_name_safe($recv_blog);
            $local_status = $approved ? 'approved' : 'pending';

            $htsoft_fields = [
                'htsoft_mdcode'        => $mdcode,
                'htsoft_mdid'          => $mdid,
                'htsoft_status'        => $status_int,
                'htsoft_approved'      => $approved,
                'htsoft_submited_date' => $submited,
                'htsoft_synced_at'     => $now,
                // Cập nhật ngược từ HTsoft mỗi lần quét: ghi chú (kế toán sửa) + người/ngày duyệt.
                'htsoft_note'          => mb_substr($diengiai, 0, 500),
                'htsoft_approved_by'   => $approvedBy ?: null,
                'htsoft_approved_date' => $approvedAt,
            ];

            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT po_id, htsoft_submited_date, total_items FROM {$table_header} WHERE htsoft_mdcode = %s LIMIT 1",
                $mdcode
            ), ARRAY_A);

            if ($existing) {
                $po_id = (int) $existing['po_id'];
                $data = $htsoft_fields;
                $data['status'] = $local_status;
                $data['updated_at'] = $now;
                $wpdb->update($table_header, $data, ['po_id' => $po_id]);
                $updated++;
                // Kéo lại dòng hàng khi phiếu vừa đổi (ngày submit khác) HOẶC header chưa có dòng
                // nào (chưa từng kéo) — tránh N+1 với phiếu không đổi đã có item.
                $submited_changed = (string) ($existing['htsoft_submited_date'] ?? '') !== (string) $submited;
                if ($submited_changed || (int) ($existing['total_items'] ?? 0) === 0) {
                    self::sync_so_items($client, $po_id, $mdid);
                }
            } else {
                $wpdb->insert($table_header, array_merge($htsoft_fields, [
                    'po_code'            => $mdcode,
                    'source_kind'        => 'htsoft_so',
                    'intent'             => 'shop_transfer_to_shop',
                    'request_blog_id'    => $blog_id,
                    'request_blog_name'  => $request_blog_name,
                    'transfer_blog_id'   => $blog_id,
                    'transfer_blog_name' => $request_blog_name,
                    'receive_blog_id'    => $recv_blog,
                    'receive_blog_name'  => $recv_name,
                    'status'             => $local_status,
                    'note'               => $diengiai,
                    'total_items'        => 0,
                    'total_quantity'     => 0,
                    'created_by'         => $uid ?: null,
                    'created_at'         => $submited ?: $now,
                    'updated_at'         => $now,
                ]));
                $new_id = (int) $wpdb->insert_id;
                $created++;
                if ($new_id > 0) {
                    self::sync_so_items($client, $new_id, $mdid);
                }
            }
        }

        wp_send_json_success([
            'message' => sprintf(
                'Đồng bộ SO xong: %d cập nhật, %d tạo mới (đọc %d phiếu SO từ HTsoft).',
                $updated,
                $created,
                count($rows)
            ),
            'updated' => $updated,
            'created' => $created,
            'total'   => count($rows),
        ]);
    }
}

TGS_POS_Ajax_PO_Request::init();
