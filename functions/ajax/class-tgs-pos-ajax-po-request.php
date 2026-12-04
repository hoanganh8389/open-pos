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
        add_action('wp_ajax_tgs_pos_poa_delete_all_requests', [__CLASS__, 'delete_all_requests']);
        add_action('wp_ajax_tgs_pos_poa_search_customer', [__CLASS__, 'search_customer']);
    }

    /**
     * Tìm khách cho picker trên FORM tạo phiếu — tra DANH BẠ toàn quốc `global_customer_directory`
     * (bảng multisite, có sẵn `customer_code`). Trả [{code,name,phone}].
     * (Từ 20/10/2026 không còn tra thẳng HTsoft.)
     */
    public static function search_customer()
    {
        self::check();
        $q = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        if (mb_strlen($q) < 2) {
            wp_send_json_success(['rows' => []]);
        }

        $rows = [];
        if (class_exists('TGS_Global_Customer_History')
            && TGS_Global_Customer_History::table_exists(TGS_Global_Customer_History::directory_table())) {
            $res = TGS_Global_Customer_History::search_customers($q, [
                'current_blog_id' => get_current_blog_id(),
                'limit' => 20,
            ]);
            foreach ((array) ($res['customers'] ?? []) as $c) {
                $code = trim((string) ($c['customer_code'] ?? ''));
                if ($code === '') {
                    continue; // phiếu cần mã khách
                }
                $rows[] = [
                    'code'  => $code,
                    'name'  => (string) ($c['name'] ?? ''),
                    'phone' => (string) ($c['phone'] ?? ''),
                ];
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

        $details = TGS_POS_Site::details($blog_id);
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

        $sites = TGS_POS_Site::sites([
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

            TGS_POS_Site::switch_to($blog_id);
            $address = (string) get_option('tgs_shop_address', '');
            TGS_POS_Site::restore();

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

        // Chi nhánh của website (đọc danh mục chi nhánh đã lưu trong multisite).
        $branch = class_exists('TGS_POS_HTsoft_Sale_Code') ? TGS_POS_HTsoft_Sale_Code::branch() : [];
        $source_branch = trim((string) ($branch['ten'] ?? ''));
        $source_kho = '';
        global $wpdb;
        $bt = $wpdb->base_prefix . 'blogs';
        if ($wpdb->get_var("SHOW COLUMNS FROM {$bt} LIKE 'tgs_site_code'")) {
            $source_kho = (string) $wpdb->get_var($wpdb->prepare("SELECT tgs_site_code FROM {$bt} WHERE blog_id=%d", $current_blog_id));
        }

        // Nhân viên gắn với user WP đang đăng nhập.
        $nvid = method_exists('TGS_Staff_Data', 'get_htsoft_nvid')
            ? (string) TGS_Staff_Data::get_htsoft_nvid(get_current_user_id()) : '';
        $nv_name = self::staff_name($nvid);

        // [2026-11-26 Võ Hoàng] Chi nhánh nhận: shop POS React lấy theo cơ cấu kế toán (cùng cha + chi nhánh cha); kế toán không trả
        // lời / POS cũ → danh mục chi nhánh multisite như cũ. branches_source = 'ketoan' | 'website' (đóng góp)
        $branches_source = 'website';
        $branches_note = '';
        $branches = null;
        if (class_exists('TGS_POS_De_Nghi_Ketoan') && TGS_POS_De_Nghi_Ketoan::active($current_blog_id)) {
            $acc = TGS_POS_De_Nghi_Ketoan::branches();
            if (is_wp_error($acc)) {
                $branches_note = 'Không đọc được cơ cấu chi nhánh bên kế toán (' . $acc->get_error_message() . ') — đang dùng danh mục chi nhánh của website.';
            } else {
                $branches = $acc;
                $branches_source = 'ketoan';
            }
        }
        if ($branches === null) {
            $branches = self::branches();
        }

        wp_send_json_success([
            'current_blog_id'   => $current_blog_id,
            'current_shop_name' => self::get_blog_name_safe($current_blog_id),
            'source_branch'     => $source_branch,
            'source_kho'        => trim($source_kho),
            'nv_mapped'         => $nvid !== '',
            'nv_name'           => $nv_name,
            'branches'          => $branches,
            'branches_source'   => $branches_source,
            'branches_note'     => $branches_note,
            'stock_source'      => (class_exists('TGS_POS_De_Nghi_Ketoan') && TGS_POS_De_Nghi_Ketoan::active($current_blog_id)) ? 'ketoan' : 'website',
            'reasons'           => self::reasons(),
        ]);
    }

    /** Tên nhân viên theo NVID — đọc bảng nhân viên đã lưu trong multisite (wp_htsoft_nhanvien). */
    private static function staff_name(string $nvid): string
    {
        $nvid = trim($nvid);
        if ($nvid === '' || !class_exists('TGS_POS_HTsoft_Reader')) {
            return '';
        }
        $nv = TGS_POS_HTsoft_Reader::employee($nvid);
        return is_array($nv) ? trim((string) ($nv['name'] ?? '')) : '';
    }

    /**
     * Lý do xuất chọn trên form. Danh sách cố định (bổ sung qua filter 'tgs_pos_poa_reasons').
     * Trả [{code, label}].
     */
    private static function reasons(): array
    {
        $rows = apply_filters('tgs_pos_poa_reasons', [
            ['code' => 'XCKho', 'label' => 'Xuất chuyển kho'],
        ]);
        $out = [];
        foreach ((array) $rows as $r) {
            $code = trim((string) ($r['code'] ?? ''));
            if ($code !== '') {
                $out[] = ['code' => $code, 'label' => trim((string) ($r['label'] ?? ''))];
            }
        }
        return $out;
    }

    /**
     * Danh mục CHI NHÁNH đã lưu trong multisite (wp_htsoft_chinhanh) để chọn "Gửi tới chi nhánh".
     * TEN = mã chi nhánh (HOTGS/CNTEST/26001Plus…), GHICHU = tên. Trả [{srid, code, name, blog_id}].
     * Loại chi nhánh của CHÍNH shop đang tạo (không tự gửi cho mình).
     * [2026-11-26 Võ Hoàng] blog_id = website nối chi nhánh đó ở Cấu hình phân cấp multisite (0 = không phải website) (đóng góp)
     */
    private static function branches(): array
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'htsoft_chinhanh';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $current = (int) get_current_blog_id();
        $self_srid = '';
        if (class_exists('TGS_DM_Site') && method_exists('TGS_DM_Site', 'htsoft_srid')) {
            $self_srid = strtoupper((string) TGS_DM_Site::htsoft_srid($current));
        }
        $blogs = class_exists('TGS_POS_De_Nghi_Ketoan') ? TGS_POS_De_Nghi_Ketoan::blog_by_srid() : [];
        // Bảng chi nhánh tạo tay (máy thử) có thể thiếu cột GHICHU: khi đó tên để trống.
        $name_col = $wpdb->get_var("SHOW COLUMNS FROM {$t} LIKE 'GHICHU'") ? 'GHICHU' : "'' AS GHICHU";
        $rows = $wpdb->get_results("SELECT SRID, TEN, {$name_col} FROM {$t} ORDER BY TEN", ARRAY_A);
        $out = [];
        foreach ((array) $rows as $r) {
            $srid = (string) ($r['SRID'] ?? '');
            if ($srid === '' || ($self_srid !== '' && strtoupper($srid) === $self_srid)) {
                continue;
            }
            $blog_id = (int) ($blogs[strtoupper($srid)] ?? 0);
            $out[] = [
                'srid' => $srid,
                'code' => (string) ($r['TEN'] ?? ''),
                'name' => (string) ($r['GHICHU'] ?? ''),
                'blog_id' => $blog_id !== $current ? $blog_id : 0,
            ];
        }
        return $out;
    }

    /**
     * [2026-11-26 Võ Hoàng] Tồn dùng để KIỂM LẠI khi tạo / sửa phiếu (đóng góp): shop POS React (TGS_POS_De_Nghi_Ketoan::active) = tồn kế
     * toán của kho bán (như màn bán); kế toán không trả lời → WP_Error (người gọi báo lỗi, không lưu — không lùi về tồn website).
     * POS cũ = tồn website như trước.
     * @return array<string,float>|WP_Error
     */
    private static function stock_for_save($request_blog_id, $skus)
    {
        if (class_exists('TGS_POS_De_Nghi_Ketoan') && TGS_POS_De_Nghi_Ketoan::active((int) $request_blog_id)) {
            return TGS_POS_De_Nghi_Ketoan::stock_map((array) $skus);
        }
        return self::get_current_stock_map($request_blog_id, $skus);
    }

    /** Câu lỗi khi không đọc được tồn kế toán (tạo / sửa / tìm hàng). */
    private static function ketoan_stock_error(WP_Error $e)
    {
        wp_send_json_error(['message' => 'Không đọc được tồn kho bên kế toán, chưa lưu phiếu. ' . $e->get_error_message()], 503);
    }

    /** Website nhận (blog_id) gửi lên: phải là site khác shop đang lập và còn tồn tại; không thì 0. */
    private static function receive_blog($raw, $request_blog_id)
    {
        $id = (int) $raw;
        if ($id <= 0 || $id === (int) $request_blog_id) {
            return 0;
        }
        return TGS_POS_Site::details($id) ? $id : 0;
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
        // [2026-11-27 Võ Hoàng] Ưu tiên hàng còn tồn: lấy rộng tới 100 mã khớp, gắn tồn, xếp còn tồn lên trước rồi mới cắt theo limit —
        // trước đây cắt 20 mã đầu theo tên rồi mới gắn tồn, hàng có tồn nằm sau vị trí 20 không bao giờ hiện (đóng góp)
        $fetch = 100;

        if (trim($query) === '') {
            $result = TGS_POS_Global_Products::query_products([
                'parent_only' => true,
                'per_page' => $fetch,
                'blog_id' => $blog_id,
                'order_by' => 'global_product_name_id',
                'order_dir' => 'DESC',
            ]);
            $products = $result['items'];
        } else {
            $products = TGS_POS_Global_Products::search_products($query, $fetch, [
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

        // [2026-11-26 Võ Hoàng] Shop POS React: cột Tồn = tồn kế toán kho bán (như màn bán), không dùng tồn website (đóng góp)
        if ($out && class_exists('TGS_POS_De_Nghi_Ketoan') && TGS_POS_De_Nghi_Ketoan::active($blog_id)) {
            $stocks = TGS_POS_De_Nghi_Ketoan::stock_map(array_column($out, 'sku'));
            if (is_wp_error($stocks)) {
                wp_send_json_error(['message' => 'Không đọc được tồn kho bên kế toán. ' . $stocks->get_error_message()], 503);
            }
            foreach ($out as &$o) {
                $o['qty'] = TGS_POS_Global_Products::normalize_quantity($stocks[$o['sku']] ?? 0);
            }
            unset($o);
        }

        wp_send_json_success(['rows' => self::stock_first($out, $limit)]);
    }

    /**
     * Hàng còn tồn lên trước (tồn nhiều trước), hàng hết tồn giữ thứ tự khớp tìm kiếm ở sau; cắt còn $limit dòng.
     * @param array<int, array{qty: mixed}> $rows
     */
    public static function stock_first(array $rows, $limit)
    {
        $i = 0;
        foreach ($rows as &$r) {
            $r['__i'] = $i++;
        }
        unset($r);
        usort($rows, static function ($a, $b) {
            $qa = (float) $a['qty'];
            $qb = (float) $b['qty'];
            $ha = $qa > 0 ? 1 : 0;
            $hb = $qb > 0 ? 1 : 0;
            if ($ha !== $hb) {
                return $hb - $ha;
            }
            if ($ha && $qa !== $qb) {
                return $qb <=> $qa;
            }
            return $a['__i'] <=> $b['__i'];
        });
        $rows = array_slice($rows, 0, max(1, (int) $limit));
        foreach ($rows as &$r) {
            unset($r['__i']);
        }
        unset($r);
        return $rows;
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
        $receive_blog_id = self::receive_blog($_POST['receive_blog_id'] ?? 0, $request_blog_id);
        $note = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
        $items_raw = isset($_POST['items']) ? wp_unslash($_POST['items']) : '';

        // Chi nhánh NHẬN chọn từ danh mục chi nhánh (cụ thể hơn shop; gồm cả kho tổng không phải shop).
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

        // Đích = CHI NHÁNH nhận (đại diện, gồm cả kho tổng). Bắt buộc.
        if ($htsoft_srid_to === '') {
            wp_send_json_error(['message' => 'Vui lòng chọn chi nhánh nhận.']);
        }
        // [2026-11-26 Võ Hoàng] Khách hàng không bắt buộc (chốt 26/11) — có chọn thì vẫn lưu (đóng góp)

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
        $stock_map = self::stock_for_save($request_blog_id, $skus);
        if (is_wp_error($stock_map)) {
            self::ketoan_stock_error($stock_map);
        }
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

        $resp = [
            'po_id' => $po_id,
            'po_code' => $po_code,
            'message' => 'Đã tạo phiếu đề nghị điều chuyển thành công.',
            'list_url' => home_url('pos-transfer-request'),
            'detail_url' => admin_url('admin.php?page=tgs-shop-management&view=poa-detail&po_id=' . $po_id),
        ];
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
                        note, created_at, updated_at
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

        // Bổ sung nhãn hiển thị cho phần thông tin phiếu.
        $created_by = (int) ($header['created_by'] ?? 0);
        $created_user = $created_by > 0 ? get_userdata($created_by) : false;
        $header['created_by_name'] = $created_user ? (string) $created_user->display_name : '';

        $staff_id = ($created_by > 0 && method_exists('TGS_Staff_Data', 'get_htsoft_nvid'))
            ? trim((string) TGS_Staff_Data::get_htsoft_nvid($created_by))
            : '';
        $header['htsoft_staff_id'] = $staff_id;
        $header['htsoft_staff_name'] = $staff_id !== '' ? self::staff_name($staff_id) : '';

        $reason_code = trim((string) ($header['htsoft_reason_code'] ?? ''));
        $header['htsoft_reason_label'] = '';
        if ($reason_code !== '') {
            foreach (self::reasons() as $reason) {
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

        // [2026-12-04 04:56 PM Võ Hoàng] Mỗi shop chỉ thấy tồn của chính mình: shop nhận (hoặc shop khác) xem phiếu thì không gửi tồn shop gửi
        // (cả tồn ghi lúc tạo lẫn tồn hiện tại); chỉ shop giữ hàng (bên xuất) nhận cột tồn (đóng góp)
        $stock_blog_id = (int) ($header['transfer_blog_id'] ?? $blog_id);
        $own_stock = ($stock_blog_id > 0 ? $stock_blog_id : $blog_id) === $blog_id;
        if (!$own_stock) {
            foreach ($items as &$item) {
                unset($item['current_stock']);
            }
            unset($item);
        }

        if (!empty($skus)) {
            $stock_map = $own_stock ? self::get_current_stock_map($blog_id, $skus) : [];
            $product_map = TGS_POS_Global_Products::get_products_by_skus(
                $skus,
                $stock_blog_id > 0 ? $stock_blog_id : $blog_id
            );
            foreach ($items as &$item) {
                $sku = (string) ($item['product_sku'] ?? '');
                if ($own_stock && $sku !== '' && array_key_exists($sku, $stock_map)) {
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

    /** Quyền sửa chỉ thuộc shop lập/xuất, phiếu lập hôm nay và còn chờ duyệt. */
    private static function is_editable_request(array $header, int $blog_id): bool
    {
        $created = substr((string) ($header['created_at'] ?? ''), 0, 10);
        return (int) ($header['request_blog_id'] ?? 0) === $blog_id
            && (string) ($header['intent'] ?? '') === 'shop_transfer_to_shop'
            && (string) ($header['status'] ?? '') === 'pending'
            && empty($header['htsoft_approved'])
            && $created === current_time('Y-m-d');
    }

    /** Sửa phiếu trong ngày (chỉ bảng multisite). */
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
        $stock_map = self::stock_for_save($blog_id, array_unique(array_column($items, 'sku')));
        if (is_wp_error($stock_map)) {
            self::ketoan_stock_error($stock_map);
        }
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
        // [2026-11-26 Võ Hoàng] Khách hàng không bắt buộc (chốt 26/11); website nhận đổi theo chi nhánh nhận mới (đóng góp)
        if ($updated['htsoft_srid_to'] === '') wp_send_json_error(['message' => 'Vui lòng chọn chi nhánh nhận.']);
        // Trang cũ không gửi receive_blog_id → giữ website nhận đang lưu.
        $receive_blog_id = isset($_POST['receive_blog_id'])
            ? self::receive_blog($_POST['receive_blog_id'], $blog_id)
            : (int) ($header['receive_blog_id'] ?? 0);
        $receive_blog_name = $receive_blog_id > 0
            ? self::get_blog_name_safe($receive_blog_id)
            : trim($updated['htsoft_branch_to_code'] . ' - ' . $updated['htsoft_branch_to_name'], ' -');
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
                'receive_blog_id' => $receive_blog_id, 'receive_blog_name' => $receive_blog_name,
                'updated_at' => $now,
            ];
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
        wp_send_json_success(['message' => 'Đã cập nhật phiếu.']);
    }

    /** Chuẩn hóa HSD của dòng hàng sang DATE; không đoán định dạng mơ hồ. */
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
}

TGS_POS_Ajax_PO_Request::init();
