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

class TGS_POS_Ajax_Product
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_search_by_lot_barcode', [__CLASS__, 'search_by_lot_barcode']);
        add_action('wp_ajax_tgs_pos_search_products', [__CLASS__, 'search_products']);
        add_action('wp_ajax_tgs_pos_get_product_info', [__CLASS__, 'get_product_info']);
        add_action('wp_ajax_tgs_pos_get_product_lots', [__CLASS__, 'get_product_lots']);
        add_action('wp_ajax_tgs_pos_get_hsd_children', [__CLASS__, 'get_hsd_children']);
        add_action('wp_ajax_tgs_pos_get_categories', [__CLASS__, 'get_categories']);
        add_action('wp_ajax_tgs_pos_get_products_by_category', [__CLASS__, 'get_products_by_category']);
        add_action('wp_ajax_tgs_pos_get_all_products', [__CLASS__, 'get_all_products']);
    }

    public static function search_by_lot_barcode()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $barcode = sanitize_text_field(wp_unslash($_POST['barcode'] ?? ''));
        if ($barcode === '') {
            wp_send_json_error(['message' => 'Barcode không được để trống']);
        }

        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            wp_send_json_error(['message' => 'Nguồn sản phẩm global chưa sẵn sàng']);
        }

        $blog_id = get_current_blog_id();
        $lot = TGS_POS_Global_Products::find_lot_by_barcode($barcode, $blog_id);

        if (!$lot) {
            $child_product = TGS_POS_Global_Products::find_by_special_barcode($barcode, true, $blog_id);
            if ($child_product) {
                $parent_product_id = 0;
                $parent_is_under24 = (int) ($child_product['is_under_24m'] ?? 0);
                $parent_sku = (string) ($child_product['global_product_parent_sku'] ?? '');

                if ($parent_sku !== '') {
                    $parent = TGS_POS_Global_Products::get_product($parent_sku, 'sku', $blog_id);
                    if ($parent) {
                        $parent_product_id = (int) ($parent['global_product_name_id'] ?? 0);
                        $parent_is_under24 = (int) ($parent['is_under_24m'] ?? $parent_is_under24);
                    }
                }

                if (class_exists('TGS_POS_Material_Policy')
                    && !TGS_POS_Material_Policy::is_retail_sellable_product($child_product)) {
                    wp_send_json_error([
                        'message' => 'Mặt hàng này hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh).',
                        'error_code' => 'material_not_retail_sellable',
                    ]);
                }

                $payload = TGS_POS_Global_Products::product_to_pos($child_product, [
                    'append_hsd' => true,
                    'parent_product_id' => $parent_product_id,
                    'is_under_24m' => (int) ($child_product['is_under_24m'] ?? $parent_is_under24),
                ]);
                $payload['lot_barcode'] = null;
                $payload['is_tracking'] = false;
                $payload['is_hsd_child'] = true;

                wp_send_json_success($payload);
            }

            wp_send_json_error([
                'message' => 'Không tìm thấy lot với barcode: ' . $barcode,
                'error_code' => 'lot_not_found',
            ]);
        }

        $product = TGS_POS_Global_Products::product_from_lot($lot, $blog_id);
        if (!$product) {
            wp_send_json_error([
                'message' => 'Không tìm thấy sản phẩm global của lot này.',
                'error_code' => 'product_not_found',
            ]);
        }

        if (class_exists('TGS_POS_Material_Policy')
            && !TGS_POS_Material_Policy::is_retail_sellable_product($product)) {
            wp_send_json_error([
                'message' => 'Mặt hàng này hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh).',
                'error_code' => 'material_not_retail_sellable',
            ]);
        }

        if ((int) ($product['global_product_is_tracking'] ?? 0) !== 1) {
            wp_send_json_error([
                'message' => 'Mã này không thuộc sản phẩm theo dõi lot.',
                'error_code' => 'lot_invalid_product',
            ]);
        }

        $active_status = TGS_POS_Global_Products::active_lot_status();
        $lot_status = (int) ($lot['local_product_lot_is_active'] ?? 0);
        if ($lot_status !== (int) $active_status) {
            $message = 'Lot này không còn hoạt động';
            $error_code = 'lot_inactive';
            if ($lot_status === 0) {
                $message = 'Mã này đã được bán, không thể bán lại';
                $error_code = 'lot_sold';
            } elseif ($lot_status === 100) {
                $message = 'Mã này đang ở trạng thái trống, chưa định danh';
                $error_code = 'lot_blank';
            }

            wp_send_json_error([
                'message' => $message,
                'error_code' => $error_code,
                'lot_status' => $lot_status,
            ]);
        }

        $exp_date_raw = TGS_POS_Global_Products::normalize_empty_date($lot['exp_date'] ?? null);
        $mfg_date_raw = TGS_POS_Global_Products::normalize_empty_date($lot['mfg_date'] ?? null);
        $payload = TGS_POS_Global_Products::product_to_pos($product);
        $payload['lot_id'] = (int) ($lot['global_product_lot_id'] ?? 0);
        $payload['lot_barcode'] = (string) ($lot['global_product_lot_barcode'] ?? '');
        $payload['lot_code'] = (string) ($lot['lot_code'] ?? '');
        $payload['mfg_date'] = $mfg_date_raw ? date('d/m/Y', strtotime($mfg_date_raw)) : null;
        $payload['exp_date'] = $exp_date_raw ? date('d/m/Y', strtotime($exp_date_raw)) : null;
        $payload['days_remaining'] = $exp_date_raw ? TGS_POS_Global_Products::days_remaining($exp_date_raw) : null;

        wp_send_json_success($payload);
    }

    public static function search_products()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $query = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));
        $limit = max(1, min(100, (int) ($_POST['limit'] ?? 50)));
        if ($query === '') {
            wp_send_json_success(['products' => []]);
        }

        $products = TGS_POS_Global_Products::search_products($query, $limit, [
            'parent_only' => true,
            'blog_id' => get_current_blog_id(),
            'include_projected_stock' => false,
            'retail_only' => true,
        ]);

        wp_send_json_success([
            'products' => TGS_POS_Global_Products::pos_rows_from_products($products, get_current_blog_id()),
        ]);
    }

    public static function get_product_info()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $product_id = (int) ($_POST['product_id'] ?? 0);
        if ($product_id <= 0) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        $product = TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id());
        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm']);
        }

        if (class_exists('TGS_POS_Material_Policy')
            && !TGS_POS_Material_Policy::is_retail_sellable_product($product)) {
            wp_send_json_error([
                'message' => 'Mặt hàng này hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh).',
                'error_code' => 'material_not_retail_sellable',
            ]);
        }

        wp_send_json_success(TGS_POS_Global_Products::product_to_pos($product));
    }

    public static function get_product_lots()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $product_id = (int) ($_POST['product_id'] ?? 0);
        $quantity = (int) ($_POST['quantity'] ?? 1);
        $lot_code_filter = sanitize_text_field(wp_unslash($_POST['lot_code'] ?? ''));
        $exp_date_filter = sanitize_text_field(wp_unslash($_POST['exp_date'] ?? ''));
        $search_filter = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));

        if ($product_id <= 0) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        $product = TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id());
        if (!$product) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm']);
        }

        if (class_exists('TGS_POS_Material_Policy')
            && !TGS_POS_Material_Policy::is_retail_sellable_product($product)) {
            wp_send_json_error([
                'message' => 'Mặt hàng này hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh).',
                'error_code' => 'material_not_retail_sellable',
            ]);
        }

        $is_tracking = (int) ($product['global_product_is_tracking'] ?? 0) === 1;
        if (!$is_tracking) {
            wp_send_json_success([
                'is_tracking' => false,
                'max_quantity' => self::get_current_stock($product_id),
                'lots' => [],
                'total' => 0,
            ]);
            return;
        }

        $lots = TGS_POS_Global_Products::get_lots_for_product($product, [
            'lot_code' => $lot_code_filter,
            'exp_date' => self::normalize_date_string($exp_date_filter),
            'search' => $search_filter,
        ], get_current_blog_id());

        $active_status = TGS_POS_Global_Products::active_lot_status();
        $lot_list = [];
        foreach ($lots as $lot) {
            $exp_date = TGS_POS_Global_Products::normalize_empty_date($lot['exp_date'] ?? null);
            $mfg_date = TGS_POS_Global_Products::normalize_empty_date($lot['mfg_date'] ?? null);
            $lot_list[] = [
                'lot_id' => (int) ($lot['global_product_lot_id'] ?? 0),
                'barcode' => (string) ($lot['global_product_lot_barcode'] ?? ''),
                'lot_code' => (string) ($lot['lot_code'] ?? ''),
                'mfg_date' => $mfg_date ? date('d/m/Y', strtotime($mfg_date)) : '—',
                'exp_date' => $exp_date ? date('d/m/Y', strtotime($exp_date)) : '—',
                'days_remaining' => $exp_date ? TGS_POS_Global_Products::days_remaining($exp_date) : null,
                'is_active' => (int) ($lot['local_product_lot_is_active'] ?? 0) === (int) $active_status,
            ];
        }

        wp_send_json_success([
            'is_tracking' => true,
            'lots' => $lot_list,
            'total' => count($lot_list),
            'requested_quantity' => $quantity,
        ]);
    }

    public static function get_current_stock($tgs_product_id)
    {
        return TGS_POS_Global_Products::get_current_stock((int) $tgs_product_id, 'id', get_current_blog_id());
    }

    private static function normalize_date_string($value)
    {
        return TGS_POS_Global_Products::normalize_date_for_sql($value);
    }

    public static function get_categories()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }

        $maps = TGS_POS_Global_Products::category_product_maps();

        // Build category tree from global_product_category_path
        wp_send_json_success(self::build_category_tree_from_paths($maps['category_product_counts']));
    }

    private static function build_category_tree_from_paths(array $category_product_counts)
    {
        $root = [];
        foreach ($category_product_counts as $path => $count) {
            $parts = array_values(array_filter(explode('\\', (string) $path), static function ($part) {
                return trim((string) $part) !== '';
            }));
            $current_path = '';
            $ref =& $root;
            $last_index = count($parts) - 1;

            foreach ($parts as $index => $part) {
                $current_path = $current_path === '' ? $part : $current_path . '\\' . $part;
                if (!isset($ref[$part])) {
                    $ref[$part] = [
                        'id' => crc32($current_path),
                        'code' => $part,
                        'name' => $part,
                        'path' => $current_path,
                        'is_virtual' => false,
                        'has_children' => false,
                        'children' => [],
                        'has_products_in_subtree' => true,
                        'product_count' => 0,
                        'total_product_count' => 0,
                    ];
                }

                // Cả nhánh tính dồn: mã hàng nằm ở cấp con vẫn đếm cho cấp cha.
                $ref[$part]['total_product_count'] += (int) $count;

                /*
                 * `product_count` chỉ đếm mã hàng nằm ĐÚNG ở cấp này, nên chỉ
                 * cộng ở cấp cuối của đường dẫn.
                 *
                 * Trước đây phần này là một vòng lặp RIÊNG đi lại từ gốc:
                 *
                 *     $leaf =& $root;
                 *     foreach ($parts as $part) { $leaf =& $leaf[$part]; }
                 *
                 * Vòng đó quên đi xuống qua `['children']`, nên từ cấp thứ hai
                 * trở đi nó dò vào khoá không tồn tại — PHP tự tạo phần tử rỗng
                 * rồi kêu "Undefined array key product_count". Danh mục sâu 3–5
                 * cấp nên mỗi lần mở trang là hàng trăm dòng cảnh báo, và
                 * `product_count` của mọi cấp từ 2 trở xuống KHÔNG BAO GIỜ được
                 * cộng — luôn bằng 0.
                 *
                 * Cộng ngay trong vòng lặp này thì không cần đi lại lần nữa.
                 */
                if ($index === $last_index) {
                    $ref[$part]['product_count'] += (int) $count;
                }

                $ref =& $ref[$part]['children'];
            }
            unset($ref);
        }

        $normalize = static function ($nodes) use (&$normalize) {
            $out = [];
            foreach ($nodes as $node) {
                $node['children'] = $normalize($node['children']);
                $node['has_children'] = !empty($node['children']);
                $out[] = $node;
            }
            usort($out, static function ($a, $b) {
                return strcasecmp((string) $a['name'], (string) $b['name']);
            });
            return $out;
        };

        return $normalize($root);
    }

    private static function format_category_tree_for_pos($tree, $categories_with_products = [], $category_product_counts = [], $category_total_counts = [])
    {
        $result = [];
        foreach ($tree as $node) {
            $cat_path = (string) ($node['path'] ?? '');
            $has_products = empty($categories_with_products) ? true : isset($categories_with_products[$cat_path]);
            $direct_count = (int) ($category_product_counts[$cat_path] ?? 0);

            $formatted = [
                'id' => (int) ($node['id'] ?? 0),
                'code' => (string) ($node['code'] ?? ''),
                'name' => (string) ($node['code'] ?? $node['name'] ?? ''),
                'path' => $cat_path,
                'is_virtual' => !empty($node['is_virtual']),
                'has_children' => !empty($node['children']),
                'children' => [],
                'has_products_in_subtree' => $has_products,
                'product_count' => $direct_count,
                'total_product_count' => (int) ($category_total_counts[$cat_path] ?? $direct_count),
            ];

            if (!empty($node['children'])) {
                $formatted['children'] = self::format_category_tree_for_pos($node['children'], $categories_with_products, $category_product_counts, $category_total_counts);
                foreach ($formatted['children'] as $child) {
                    if (!$formatted['has_products_in_subtree'] && !empty($child['has_products_in_subtree'])) {
                        $formatted['has_products_in_subtree'] = true;
                    }
                }
            }

            $result[] = $formatted;
        }

        return $result;
    }

    private static function normalize_category_path($category_path)
    {
        return str_replace('\\\\', chr(92), (string) $category_path);
    }

    private static function get_sales_item_qty_expression($item_table)
    {
        global $wpdb;

        $has_local_item_qty_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $item_table LIKE %s", 'local_ledger_item_qty')) === 'local_ledger_item_qty';
        $has_quantity_column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $item_table LIKE %s", 'quantity')) === 'quantity';

        if ($has_local_item_qty_column && $has_quantity_column) {
            return 'COALESCE(li.local_ledger_item_qty, li.quantity)';
        }
        if ($has_local_item_qty_column) {
            return 'li.local_ledger_item_qty';
        }
        if ($has_quantity_column) {
            return 'li.quantity';
        }
        return '1';
    }

    /**
     * Bộ khoảng thời gian cho danh sách hàng bán chạy.
     *
     * Khai một chỗ vì cả PHP lẫn dải lọc trên màn bán hàng phải nói CÙNG một
     * bộ mã: nơi nào tự chế thêm một mã là nơi đó âm thầm rơi về mặc định 30
     * ngày, mà nhìn màn thì vẫn thấy đang chọn đúng nút.
     *
     * Mốc đầu luôn là 00:00 của một ngày, không phải "giờ này của N ngày
     * trước". "7 ngày gần nhất" mà bắt đầu từ 14h37 thì hôm đầu tiên chỉ tính
     * nửa ngày — số hôm đó thấp hơn thực tế, và thấp khác nhau tuỳ lúc mở màn.
     */
    private static function get_best_selling_period_days()
    {
        return [
            'today'  => 0,
            '3days'  => 2,
            '7days'  => 6,
            '30days' => 29,
        ];
    }

    /**
     * Bộ mốc cho danh sách HÀNG TỒN LÂU — còn tồn mà bằng ấy ngày không bán.
     *
     * Mã phải khác hẳn bộ bán chạy ('idle*' chứ không phải '3days'): hai danh
     * sách này đi cùng một tham số `period` trên đường truyền, mà chúng trả lời
     * hai câu hỏi ngược nhau. Trùng mã là có ngày bấm "3 ngày" ở nhóm này lại
     * ra kết quả của nhóm kia.
     */
    private static function get_idle_period_days()
    {
        return [
            'idle3' => 3,
            'idle7' => 7,
        ];
    }

    /**
     * Tra ngược lịch sử bán tối đa bằng ngần này ngày.
     *
     * Phải có trần: không có thì câu MAX(created_at) quét toàn bộ lịch sử bán
     * của shop, mỗi lần mở màn bán hàng. Mã không bán suốt nửa năm thì hiện
     * "Chưa bán 180+ ngày" — với người đứng quầy, 180 ngày hay 400 ngày cũng
     * dẫn tới cùng một việc phải làm.
     */
    const IDLE_LOOKBACK_DAYS = 180;

    /**
     * Số mã đem ra soi, lấy từ đầu danh sách tồn nhiều nhất.
     *
     * "Tồn lâu" chỉ có nghĩa khi CÒN HÀNG, và hàng tồn 1 lon nằm im thì không
     * đáng gọi ai ra xử lý. Soi 400 mã tồn nhiều nhất là đủ chạm tới mọi thứ
     * đang thật sự đọng vốn, mà không phải nắn giá cho cả nghìn mã.
     */
    const IDLE_CANDIDATES = 400;

    /**
     * Bản đồ mã hàng → lần bán gần nhất (chuỗi ngày giờ), trong IDLE_LOOKBACK_DAYS.
     *
     * Dùng ĐÚNG hình dạng truy vấn của danh sách bán chạy — cùng cách lần từ
     * phiếu bán sang phiếu con, cùng bộ điều kiện xoá/nguồn. Hai danh sách phải
     * hiểu chữ "đã bán" y như nhau, không thì một mã có thể vừa nằm trong "bán
     * chạy hôm nay" vừa nằm trong "3 ngày chưa bán".
     *
     * CHỈ HỎI ĐÚNG MẤY MÃ ĐANG SOI. Bản đầu gom lần-bán-gần-nhất của TOÀN BỘ mã
     * hàng trong shop rồi vứt đi hơn chín phần mười — mà danh sách cần tra chỉ
     * có tối đa IDLE_CANDIDATES mã. Kẹp bằng mệnh đề IN thì MySQL còn dùng được
     * chỉ mục trên cột mã hàng thay vì gom nhóm cả bảng.
     *
     * @param string[] $skus Mã hàng cần tra. Rỗng ⇒ trả về mảng rỗng.
     */
    private static function get_last_sold_map(array $skus)
    {
        global $wpdb;

        $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
            return trim((string) $sku);
        }, $skus))));

        if (empty($skus)) {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if (!TGS_POS_Global_Products::table_exists($ledger_table) || !TGS_POS_Global_Products::table_exists($item_table)) {
            return [];
        }

        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $timezone = wp_timezone();
        $floor = (new DateTimeImmutable('today', $timezone))
            ->sub(new DateInterval('P' . self::IDLE_LOOKBACK_DAYS . 'D'));

        $sku_placeholders = implode(',', array_fill(0, count($skus), '%s'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT li.local_product_sku AS sku, MAX(parent_l.created_at) AS last_sold
             FROM {$ledger_table} parent_l
             LEFT JOIN {$item_table} li ON li.local_ledger_id = COALESCE(
                (
                    SELECT child_l.local_ledger_id
                    FROM {$ledger_table} child_l
                    WHERE child_l.local_ledger_parent_id = parent_l.local_ledger_id
                      AND child_l.local_ledger_type = %d
                      AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                    ORDER BY child_l.local_ledger_id DESC
                    LIMIT 1
                ),
                parent_l.local_ledger_id
             )
             WHERE parent_l.local_ledger_type = %d
               AND parent_l.local_ledger_source = %d
               AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
               AND parent_l.created_at >= %s
               AND li.local_ledger_id IS NOT NULL
               AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
               AND li.local_product_sku IN ({$sku_placeholders})
             GROUP BY li.local_product_sku",
            array_merge(
                [$type_sale_order, $type_sale, $source_pos, $floor->format('Y-m-d H:i:s')],
                $skus
            )
        ), ARRAY_A) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            if ($sku !== '') {
                $map[$sku] = (string) ($row['last_sold'] ?? '');
            }
        }

        return $map;
    }

    /**
     * Hàng CÒN TỒN mà đã $idle_days ngày không bán được món nào.
     *
     * ── XẾP THEO GIÁ TRỊ TỒN, KHÔNG THEO SỐ NGÀY ────────────────────────────
     *
     * Xếp theo số ngày nằm im thì đầu bảng toàn mã lạ chưa bán lần nào, mỗi mã
     * đúng một hai cái — đọc xong không làm gì được. Thứ người ta cần thấy
     * trước là chỗ ĐỌNG VỐN NHIỀU NHẤT: hai chục hộp sữa 900g nằm ba ngày đáng
     * gọi ra xử lý hơn một cái bình sữa nằm nửa năm.
     *
     * Giá trị tính bằng tồn (đơn vị nhỏ) × giá đơn vị nhỏ — KHÔNG lấy
     * large_unit_price, vì giá đó tính cho cả lốc/thùng, nhân với số lẻ là thổi
     * phồng lên vài lần.
     *
     * @param string $period idle3 | idle7 (xem get_idle_period_days)
     */
    private static function get_idle_stock_products($category_path, $cat_id, $period)
    {
        $period_days = self::get_idle_period_days();
        $idle_days = $period_days[$period] ?? $period_days['idle7'];

        $blog_id = get_current_blog_id();
        $timezone = wp_timezone();
        $today = new DateTimeImmutable('today', $timezone);
        $cutoff = $today->sub(new DateInterval('P' . $idle_days . 'D'));

        $candidates = self::query_products_ordered_by_stock(
            $category_path,
            'all',
            1,
            self::IDLE_CANDIDATES,
            $blog_id
        );

        /*
         * Gom mã CÒN TỒN trước, rồi mới đi hỏi lần bán gần nhất của đúng mấy mã
         * đó — xem chú thích get_last_sold_map(). Mã hết tồn thì không phải
         * "hàng nằm im", hỏi ngày bán của nó là hỏi thừa.
         */
        $candidate_skus = [];
        foreach (($candidates['items'] ?? []) as $row) {
            if ((float) ($row['actual_stock'] ?? 0) <= 0) {
                continue;
            }

            $sku = trim((string) ($row['global_product_sku'] ?? ''));
            if ($sku !== '') {
                $candidate_skus[$sku] = true;
            }
        }

        if (empty($candidate_skus)) {
            return [];
        }

        $last_sold = self::get_last_sold_map(array_keys($candidate_skus));

        /*
         * Lọc TRƯỚC khi tra giá.
         *
         * Bước tra giá + tồn (get_products_by_skus) là bước đắt nhất còn lại.
         * Loại hết mã vừa bán ngay từ dữ liệu thô thì thường chỉ còn vài chục mã
         * phải nắn, thay vì cả 400.
         */
        $keep = [];
        foreach (array_keys($candidate_skus) as $sku) {
            $sold_at = $last_sold[$sku] ?? '';
            if ($sold_at !== '') {
                $sold_ts = strtotime($sold_at);
                if ($sold_ts && $sold_ts >= $cutoff->getTimestamp()) {
                    continue; // vừa bán trong kỳ — không phải hàng nằm im
                }
            }

            $keep[$sku] = $sold_at;
        }

        if (empty($keep)) {
            return [];
        }

        $rows = TGS_POS_Global_Products::get_products_by_skus(array_keys($keep), $blog_id);
        $products = [];

        foreach ($keep as $sku => $sold_at) {
            $product = $rows[$sku] ?? null;
            if (!$product) {
                continue;
            }

            if (!self::category_matches((string) ($product['global_product_category_path'] ?? ''), $category_path, $cat_id)) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($product);
            $stock = (float) ($pos['stock_qty'] ?? 0);
            if ($stock <= 0) {
                continue;
            }

            /*
             * Đếm ngày theo MỐC 00:00, không theo số giờ chia 24.
             *
             * Bán lúc 21h hôm qua mà giờ là 8h sáng nay thì chia giờ ra 0 ngày —
             * người bán đọc "0 ngày chưa bán" là tưởng vừa bán xong sáng nay.
             */
            $idle = null;
            if ($sold_at !== '') {
                $sold_ts = strtotime($sold_at);
                if ($sold_ts) {
                    $sold_midnight = strtotime(date('Y-m-d 00:00:00', $sold_ts));
                    $idle = max(0, (int) floor(($today->getTimestamp() - $sold_midnight) / 86400));
                }
            }

            $products[] = array_merge($pos, [
                'stock_qty' => TGS_POS_Global_Products::normalize_quantity($stock),
                'idle_days' => $idle,   // null = không bán lần nào trong kỳ tra ngược
                'idle_lookback_days' => self::IDLE_LOOKBACK_DAYS,
                'stock_value' => $stock * (float) ($pos['price'] ?? 0),
            ]);
        }

        usort($products, static function ($left, $right) {
            if ((float) $left['stock_value'] !== (float) $right['stock_value']) {
                return (float) $right['stock_value'] <=> (float) $left['stock_value'];
            }
            // Cùng giá trị thì mã nằm im lâu hơn lên trước; chưa bán lần nào là lâu nhất.
            $left_idle  = $left['idle_days']  === null ? PHP_INT_MAX : (int) $left['idle_days'];
            $right_idle = $right['idle_days'] === null ? PHP_INT_MAX : (int) $right['idle_days'];
            if ($left_idle !== $right_idle) {
                return $right_idle <=> $left_idle;
            }
            return strcmp((string) $left['name'], (string) $right['name']);
        });

        return $products;
    }

    /**
     * @param string $period today | 7days | 30days (xem get_best_selling_period_days)
     */
    private static function get_best_selling_products_by_category($category_path, $cat_id, $period = '30days')
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if (!TGS_POS_Global_Products::table_exists($ledger_table) || !TGS_POS_Global_Products::table_exists($item_table)) {
            return [];
        }

        $item_qty_expression = self::get_sales_item_qty_expression($item_table);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $period_days = self::get_best_selling_period_days();
        $back_days = $period_days[$period] ?? $period_days['30days'];

        $timezone = wp_timezone();
        $end_date = new DateTimeImmutable('now', $timezone);
        $start_date = (new DateTimeImmutable('today', $timezone))->sub(new DateInterval('P' . $back_days . 'D'));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                li.local_product_name_id,
                li.global_product_name_id,
                li.local_product_sku,
                li.local_ledger_item_meta,
                li.local_ledger_item_note,
                li.price AS item_price_snapshot,
                li.local_ledger_item_price_after_discount AS item_price_after_discount,
                {$item_qty_expression} AS item_qty
             FROM {$ledger_table} parent_l
             LEFT JOIN {$item_table} li ON li.local_ledger_id = COALESCE(
                (
                    SELECT child_l.local_ledger_id
                    FROM {$ledger_table} child_l
                    WHERE child_l.local_ledger_parent_id = parent_l.local_ledger_id
                      AND child_l.local_ledger_type = %d
                      AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                    ORDER BY child_l.local_ledger_id DESC
                    LIMIT 1
                ),
                parent_l.local_ledger_id
             )
             WHERE parent_l.local_ledger_type = %d
               AND parent_l.local_ledger_source = %d
               AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
               AND parent_l.created_at >= %s
               AND parent_l.created_at < %s
               AND li.local_ledger_id IS NOT NULL
               AND (li.is_deleted = 0 OR li.is_deleted IS NULL)",
            $type_sale,
            $type_sale_order,
            $source_pos,
            $start_date->format('Y-m-d H:i:s'),
            $end_date->format('Y-m-d H:i:s')
        ), ARRAY_A) ?: [];

        $products = [];
        foreach ($rows as $row) {
            $meta = [];
            if (!empty($row['local_ledger_item_meta'])) {
                $meta = json_decode((string) $row['local_ledger_item_meta'], true) ?: [];
            }
            $note = (string) ($row['local_ledger_item_note'] ?? '');
            if (!empty($meta['is_gift']) || stripos($note, 'Quà tặng KM') !== false) {
                continue;
            }

            $qty_sold = max(0, (int) ($row['item_qty'] ?? 0));
            if ($qty_sold <= 0) {
                continue;
            }

            $sku = trim((string) ($row['local_product_sku'] ?? ''));
            $product = $sku !== '' ? TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id()) : null;
            if (!$product) {
                $product_id = (int) ($row['global_product_name_id'] ?: $row['local_product_name_id']);
                $product = $product_id > 0 ? TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id()) : null;
            }
            if (!$product) {
                continue;
            }

            $parent_sku = trim((string) ($product['global_product_parent_sku'] ?? ''));
            if ($parent_sku !== '') {
                $parent = TGS_POS_Global_Products::get_product($parent_sku, 'sku', get_current_blog_id());
                if ($parent) {
                    $product = $parent;
                }
            }

            if (!self::category_matches((string) ($product['global_product_category_path'] ?? ''), $category_path, $cat_id)) {
                continue;
            }

            $pos = TGS_POS_Global_Products::product_to_pos($product);
            $key = !empty($pos['sku']) ? 'sku_' . md5($pos['sku']) : 'product_' . $pos['id'];
            if (!isset($products[$key])) {
                /*
                 * ─── GIỮ NGUYÊN CẢ GÓI product_to_pos ────────────────────
                 *
                 * Bản trước chép tay 13 khoá rồi bỏ phần còn lại. Nó đủ để BÀY
                 * ra màn, nhưng mấy ô này bấm vào là THÊM THẲNG VÀO GIỎ, và
                 * đúng những khoá bị bỏ mới là thứ luồng bán cần:
                 *
                 *   unit / large_unit / large_unit_price / large_unit_ratio
                 *       — thiếu thì đơn vị tính hiện ra "Đơn vị", và giá bày
                 *         là giá đơn vị nhỏ trong khi hàng bán theo Lốc/Thùng.
                 *   tax_missing — mã chưa khai thuế suất phải bị chặn tại dòng
                 *         hàng; thiếu cờ thì nó lọt qua như hàng bình thường.
                 *   is_kct — không chịu thuế là trạng thái riêng, không phải
                 *         mức 0%; mất nó là hoá đơn điện tử kê khai sai.
                 *   hsd / parent_sku / has_children_hsd — đường vào chọn lô.
                 *
                 * Lấy trọn gói thì mặt hàng ở lưới bán chạy giống hệt mặt hàng
                 * ra từ ô tìm, không còn "cùng một mã mà hai máy ra hai kiểu".
                 *
                 * Chỉ đè lại stock_qty: $pos lấy tồn từ chính bản ghi vừa đọc
                 * (thường bằng 0 vì truy vấn này không hỏi tồn), còn ở đây phải
                 * là tồn hiện tại.
                 */
                $products[$key] = array_merge($pos, [
                    'stock_qty' => (int) self::get_current_stock((int) $pos['id']),
                    'qty_sold' => 0,
                    'revenue' => 0,
                ]);
            }

            $unit_price = (float) ($pos['price'] ?: ($row['item_price_after_discount'] ?? $row['item_price_snapshot'] ?? 0));
            $products[$key]['qty_sold'] += $qty_sold;
            $products[$key]['revenue'] += $unit_price * $qty_sold;
        }

        $products = array_values($products);
        $default_img = TGS_POS_Global_Products::default_image();
        usort($products, static function ($left, $right) use ($default_img) {
            if ((int) $left['qty_sold'] !== (int) $right['qty_sold']) {
                return (int) $right['qty_sold'] <=> (int) $left['qty_sold'];
            }
            $left_has_img  = !empty($left['image'])  && $left['image']  !== $default_img;
            $right_has_img = !empty($right['image']) && $right['image'] !== $default_img;
            if ($left_has_img !== $right_has_img) {
                return $right_has_img ? 1 : -1;
            }
            if ((float) $left['revenue'] !== (float) $right['revenue']) {
                return (float) $right['revenue'] <=> (float) $left['revenue'];
            }
            return strcmp((string) $left['name'], (string) $right['name']);
        });

        return $products;
    }

    private static function category_matches($product_category_path, $category_path, $cat_id = 0)
    {
        $category_path = trim((string) $category_path);
        if ($category_path === '') {
            return true;
        }

        $paths = array_map('trim', explode('|', (string) $product_category_path));
        foreach ($paths as $path) {
            if ($path === '') {
                continue;
            }
            if ($path === $category_path || strpos($path, $category_path . '\\') === 0) {
                return true;
            }
        }

        return false;
    }

    private static function query_all_products(array $query_args)
    {
        $base_query = array_merge([
            'per_page' => 1000,
        ], $query_args);

        $all_items = [];
        $page = 1;
        $total_pages = 1;
        $max_items = max(0, (int) ($base_query['max_items'] ?? 0));
        unset($base_query['max_items']);

        do {
            $page_result = TGS_POS_Global_Products::query_products(array_merge($base_query, [
                'page' => $page,
            ]));

            $page_items = $page_result['items'] ?? [];
            if (empty($page_items)) {
                break;
            }

            $all_items = array_merge($all_items, $page_items);
            if ($max_items > 0 && count($all_items) >= $max_items) {
                $all_items = array_slice($all_items, 0, $max_items);
                break;
            }
            $total_pages = max(1, (int) ($page_result['total_pages'] ?? 1));
            $page++;
        } while ($page <= $total_pages);

        return $all_items;
    }

    private static function sort_pos_rows_by_stock_priority(array $rows)
    {
        usort($rows, static function ($left, $right) {
            $left_in_stock = (float) ($left['stock_qty'] ?? 0) > 0 ? 1 : 0;
            $right_in_stock = (float) ($right['stock_qty'] ?? 0) > 0 ? 1 : 0;

            if ($left_in_stock !== $right_in_stock) {
                return $right_in_stock <=> $left_in_stock;
            }

            return strcmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
        });

        return $rows;
    }

    private static function build_product_filter_parts($table_alias, $category_path, $tracking_filter)
    {
        global $wpdb;

        $where_clauses = [];
        $where_values = [];

        if (!empty($category_path)) {
            $where_clauses[] = "{$table_alias}.global_product_category_path LIKE %s";
            $where_values[] = '%' . $wpdb->esc_like($category_path) . '%';
        }

        if ($tracking_filter === 'tracking') {
            $where_clauses[] = "{$table_alias}.global_product_is_tracking = 1";
        } elseif ($tracking_filter === 'under-24m') {
            $under24_table = $wpdb->base_prefix . 'global_milk_under24m';
            if (self::table_exists($under24_table)) {
                $where_clauses[] = "EXISTS (SELECT 1 FROM {$under24_table} u WHERE u.global_product_sku = {$table_alias}.global_product_sku)";
            } else {
                $where_clauses[] = '1=0';
            }
        }

        $where_clauses[] = "({$table_alias}.global_product_parent_sku = '' OR {$table_alias}.global_product_parent_sku IS NULL)";

        return [
            'clauses' => $where_clauses,
            'values' => $where_values,
        ];
    }

    private static function query_products_ordered_by_stock($category_path, $tracking_filter, $page, $per_page, $blog_id)
    {
        global $wpdb;

        // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — bảng danh mục theo cờ của blog (tgs_catalog_table)
        $global_table = tgs_catalog_table('product', $blog_id);
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $item_table = $prefix . 'local_ledger_item';
        $ledger_table = $prefix . 'local_ledger';
        $item_qty_expression = self::get_sales_item_qty_expression($item_table);
        
        if (!self::table_exists($item_table) || !self::table_exists($ledger_table)) {
            return TGS_POS_Global_Products::query_products([
                'category_path' => $category_path,
                'tracking_filter' => $tracking_filter,
                'parent_only' => true,
                'order_by' => 'global_product_name',
                'order_dir' => 'ASC',
                'blog_id' => $blog_id,
                'page' => $page,
                'per_page' => $per_page,
            ]);
        }
        
        $outer_filter = self::build_product_filter_parts('p', $category_path, $tracking_filter);
        $stock_filter = self::build_product_filter_parts('sp', $category_path, $tracking_filter);
        $where_sql = 'WHERE ' . implode(' AND ', $outer_filter['clauses']);
        $stock_where_sql = 'WHERE ' . implode(' AND ', array_merge([
            '(li.is_deleted = 0 OR li.is_deleted IS NULL)',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
        ], $stock_filter['clauses']));
        
        $offset = ($page - 1) * $per_page;
        
        $count_sql = "SELECT COUNT(*) FROM {$global_table} p {$where_sql}";
        if (!empty($outer_filter['values'])) {
            $count_sql = $wpdb->prepare($count_sql, ...$outer_filter['values']);
        }
        $total_count = (int) $wpdb->get_var($count_sql);
        
        $gt_union = self::global_transfer_stock_union($blog_id);
        $sql = "
            SELECT p.*, COALESCE(stock.actual_stock, 0) AS actual_stock
            FROM {$global_table} p
            LEFT JOIN (
                SELECT u.local_product_sku, SUM(u.actual_stock) AS actual_stock
                FROM (
                SELECT li.local_product_sku,
                       SUM(CASE 
                           WHEN l.local_ledger_approver_status = 1 THEN 
                               CASE 
                                    WHEN li.local_ledger_item_type = 1 THEN ABS({$item_qty_expression})
                                    WHEN li.local_ledger_item_type = 2 THEN -ABS({$item_qty_expression})
                                    ELSE COALESCE({$item_qty_expression}, 0)
                                END
                           ELSE 0 
                       END) AS actual_stock
                FROM {$item_table} li
                LEFT JOIN {$ledger_table} l ON l.local_ledger_id = li.local_ledger_id
                INNER JOIN {$global_table} sp ON sp.global_product_sku = li.local_product_sku
                {$stock_where_sql}
                GROUP BY li.local_product_sku
                {$gt_union}
                ) u
                GROUP BY u.local_product_sku
            ) stock ON stock.local_product_sku = p.global_product_sku
            {$where_sql}
            ORDER BY COALESCE(stock.actual_stock, 0) DESC, p.global_product_name ASC
            LIMIT %d OFFSET %d
        ";
        
        $sql_values = array_merge($stock_filter['values'], $outer_filter['values'], [$per_page, $offset]);
        $sql = $wpdb->prepare($sql, ...$sql_values);
        
        $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
        
        $items = [];
        foreach ($rows as $row) {
            $row['actual_stock'] = (float) ($row['actual_stock'] ?? 0);
            $items[] = $row;
        }
        
        return [
            'items' => $items,
            'total_count' => $total_count,
            'total_pages' => max(1, (int) ceil($total_count / $per_page)),
            'strategy' => 'optimized_category_scoped_stock',
        ];
    }

    private static function query_products_ordered_by_stock_legacy($category_path, $tracking_filter, $page, $per_page, $blog_id)
    {
        global $wpdb;

        // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — bảng danh mục theo cờ của blog (tgs_catalog_table)
        $global_table = tgs_catalog_table('product', $blog_id);
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $item_table = $prefix . 'local_ledger_item';
        $ledger_table = $prefix . 'local_ledger';
        $item_qty_expression = self::get_sales_item_qty_expression($item_table);

        if (!self::table_exists($item_table) || !self::table_exists($ledger_table)) {
            return TGS_POS_Global_Products::query_products([
                'category_path' => $category_path,
                'tracking_filter' => $tracking_filter,
                'parent_only' => true,
                'order_by' => 'global_product_name',
                'order_dir' => 'ASC',
                'blog_id' => $blog_id,
                'page' => $page,
                'per_page' => $per_page,
            ]);
        }

        $where_clauses = [];
        $where_values = [];

        if (!empty($category_path)) {
            $where_clauses[] = "p.global_product_category_path LIKE %s";
            $where_values[] = '%' . $wpdb->esc_like($category_path) . '%';
        }

        if ($tracking_filter === 'tracking') {
            $where_clauses[] = "p.global_product_is_tracking = 1";
        } elseif ($tracking_filter === 'under-24m') {
            $under24_table = $wpdb->base_prefix . 'global_milk_under24m';
            if (self::table_exists($under24_table)) {
                $where_clauses[] = "EXISTS (SELECT 1 FROM {$under24_table} u WHERE u.global_product_sku = p.global_product_sku)";
            } else {
                return ['items' => [], 'total_count' => 0, 'total_pages' => 1, 'strategy' => 'legacy_missing_under24_table'];
            }
        }

        $where_clauses[] = "(p.global_product_parent_sku = '' OR p.global_product_parent_sku IS NULL)";
        $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);

        $offset = ($page - 1) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM {$global_table} p {$where_sql}";
        if (!empty($where_values)) {
            $count_sql = $wpdb->prepare($count_sql, ...$where_values);
        }
        $total_count = (int) $wpdb->get_var($count_sql);

        $gt_union = self::global_transfer_stock_union($blog_id);
        $sql = "
            SELECT p.*, COALESCE(stock.actual_stock, 0) AS actual_stock
            FROM {$global_table} p
            LEFT JOIN (
                SELECT u.local_product_sku, SUM(u.actual_stock) AS actual_stock
                FROM (
                SELECT li.local_product_sku,
                       SUM(CASE 
                           WHEN l.local_ledger_approver_status = 1 THEN 
                               CASE 
                                   WHEN li.local_ledger_item_type = 1 THEN ABS({$item_qty_expression})
                                   WHEN li.local_ledger_item_type = 2 THEN -ABS({$item_qty_expression})
                                   ELSE COALESCE({$item_qty_expression}, 0)
                               END
                           ELSE 0 
                       END) AS actual_stock
                FROM {$item_table} li
                LEFT JOIN {$ledger_table} l ON l.local_ledger_id = li.local_ledger_id
                WHERE (li.is_deleted = 0 OR li.is_deleted IS NULL)
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                GROUP BY li.local_product_sku
                {$gt_union}
                ) u
                GROUP BY u.local_product_sku
            ) stock ON stock.local_product_sku = p.global_product_sku
            {$where_sql}
            ORDER BY COALESCE(stock.actual_stock, 0) DESC, p.global_product_name ASC
            LIMIT %d OFFSET %d
        ";

        $sql_values = array_merge($where_values, [$per_page, $offset]);
        $sql = $wpdb->prepare($sql, ...$sql_values);

        $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
        $items = [];
        foreach ($rows as $row) {
            $row['actual_stock'] = (float) ($row['actual_stock'] ?? 0);
            $items[] = $row;
        }

        return [
            'items' => $items,
            'total_count' => $total_count,
            'total_pages' => max(1, (int) ceil($total_count / $per_page)),
            'strategy' => 'legacy_full_stock_scan',
        ];
    }

    /**
     * Nhánh UNION ALL cộng tồn từ chuyển kho global (phiếu chuyển kho mới không ghi local_ledger_item) vào bảng tồn
     * tạm [local_product_sku, actual_stock]. Không có lớp TGS_Global_Transfer thì trả ''.
     */
    private static function global_transfer_stock_union($blog_id)
    {
        if (!class_exists('TGS_Global_Transfer')) {
            return '';
        }
        return 'UNION ALL SELECT gt.sku AS local_product_sku, SUM(gt.qty) AS actual_stock FROM ('
            . TGS_Global_Transfer::movements_sql((int) $blog_id) . ') gt GROUP BY gt.sku';
    }

    private static function table_exists($table_name)
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
    }

    public static function get_products_by_category()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }

        $category_path = self::normalize_category_path(sanitize_text_field(wp_unslash($_POST['category_path'] ?? '')));
        $cat_id = (int) ($_POST['cat_id'] ?? 0);
        $product_filter = sanitize_key($_POST['product_filter'] ?? 'strategic');
        $page = max(1, (int) ($_POST['page'] ?? 1));
        $per_page = min(200, max(1, (int) ($_POST['per_page'] ?? 24)));

        if (!in_array($product_filter, ['strategic', 'under_24m', 'all', 'best_selling', 'idle_stock'], true)) {
            $product_filter = 'strategic';
        }

        if ($product_filter === 'best_selling' || $product_filter === 'idle_stock') {
            /*
             * ─── HAI DANH SÁCH, MỘT ĐƯỜNG ────────────────────────────────
             *
             * "Bán chạy" và "tồn lâu" trả lời hai câu ngược nhau nhưng đi chung
             * đường: cùng nhận `period`, cùng cache, cùng khuôn kết quả. Tách
             * làm hai nhánh riêng thì phần cache sớm muộn lệch nhau — sửa TTL ở
             * một chỗ rồi quên chỗ kia.
             */
            $is_idle = $product_filter === 'idle_stock';
            $periods = $is_idle
                ? self::get_idle_period_days()
                : self::get_best_selling_period_days();

            /*
             * Mặc định 30days để mọi nơi gọi cũ (bảng danh mục của máy bàn) giữ
             * nguyên hành vi. Màn bán hàng truyền mốc cụ thể.
             */
            $default_period = $is_idle ? 'idle7' : '30days';
            $period = sanitize_key($_POST['period'] ?? $default_period);
            if (!isset($periods[$period])) {
                $period = $default_period;
            }

            /*
             * ─── CACHE NGẮN ──────────────────────────────────────────────
             *
             * Truy vấn này quét cả tháng bảng phiếu rồi tra danh mục cho từng
             * mã hàng — nặng. Trước đây nó chỉ chạy khi người dùng chủ động mở
             * bảng danh mục; nay màn bán hàng gọi nó mỗi lần ô tìm trống, tức
             * là gần như liên tục ở quầy vắng.
             *
             * 60 giây cho "hôm nay" — số còn đang chạy, nhìn lệch một phút là
             * chấp nhận được với một khối xem nhanh. 5 phút cho 7/30 ngày: cộng
             * thêm một đơn vào con số của cả tháng thì không đổi thứ hạng.
             */
            $cache_ttl = $period === 'today' ? 60 : 300;
            // 'v2' đổi khoá khi khuôn dữ liệu đổi — bản cũ trong transient bị bỏ
            // luôn thay vì sống thêm 5 phút và bày ra một khuôn đã hết hạn.
            $cache_key = 'tgs_pos_topsell_v2_' . md5(implode('|', [
                get_current_blog_id(),
                $category_path,
                (string) $cat_id,
                $product_filter,
                $period,
            ]));

            /*
             * refresh=1: bỏ qua bản đã cất, đọc lại từ sổ.
             *
             * Màn bán hàng đặt cờ này đúng hai lúc — bấm nút "lấy lại số" và
             * vừa ra đơn xong. Cả hai đều là lúc người dùng ĐANG CHỜ một con số
             * mới, nên trả về bản cũ là trả lời sai câu hỏi. Vẫn ghi đè cache
             * sau khi đọc, nên lượt kế tiếp lại nhanh như thường.
             */
            $skip_cache = !empty($_POST['refresh']);

            $all_products = $skip_cache ? false : get_transient($cache_key);
            if (!is_array($all_products)) {
                $all_products = $is_idle
                    ? self::get_idle_stock_products($category_path, $cat_id, $period)
                    : self::get_best_selling_products_by_category($category_path, $cat_id, $period);

                /*
                 * Cắt còn 200 mặt trước khi cất.
                 *
                 * Đây là danh sách BÁN CHẠY: mặt hàng thứ 201 không còn nói lên
                 * điều gì, mà giữ cả nghìn dòng trong transient thì mỗi lần đọc
                 * là một cục dữ liệu to đi qua bộ nhớ đệm.
                 */
                $all_products = array_slice($all_products, 0, 200);
                set_transient($cache_key, $all_products, $cache_ttl);
            }

            if (class_exists('TGS_POS_Material_Policy')) {
                $all_products = TGS_POS_Material_Policy::filter_retail_rows($all_products);
            }

            $total_count = count($all_products);
            $total_pages = max(1, (int) ceil($total_count / $per_page));
            wp_send_json_success([
                'products' => array_slice($all_products, ($page - 1) * $per_page, $per_page),
                'total_count' => $total_count,
                'total_pages' => $total_pages,
                'page' => $page,
                'per_page' => $per_page,
                'period' => $period,
            ]);
        }

        $tracking_filter = 'all';
        if ($product_filter === 'strategic') {
            $tracking_filter = 'tracking';
        } elseif ($product_filter === 'under_24m') {
            $tracking_filter = 'under-24m';
        }

        $query_started_at = microtime(true);
        $result = self::query_products_ordered_by_stock(
            $category_path,
            $tracking_filter,
            $page,
            $per_page,
            get_current_blog_id()
        );

        $fallback_used = false;
        if ($page === 1 && empty($result['items']) && (int) ($result['total_count'] ?? 0) === 0) {
            $legacy_result = self::query_products_ordered_by_stock_legacy(
                $category_path,
                $tracking_filter,
                $page,
                $per_page,
                get_current_blog_id()
            );
            if (!empty($legacy_result['items']) || (int) ($legacy_result['total_count'] ?? 0) > 0) {
                $result = $legacy_result;
                $fallback_used = true;
            }
        }

        if ($product_filter === 'all' && $page === 1 && empty($result['items']) && (int) ($result['total_count'] ?? 0) === 0) {
            $all_items = self::query_all_products([
                'category_path' => $category_path,
                'parent_only' => true,
                'blog_id' => get_current_blog_id(),
                'order_by' => 'global_product_name',
                'order_dir' => 'ASC',
                'max_items' => 1000,
            ]);

            $fallback_rows = TGS_POS_Global_Products::pos_rows_from_products($all_items, get_current_blog_id());
            if (class_exists('TGS_POS_Material_Policy')) {
                $fallback_rows = TGS_POS_Material_Policy::filter_retail_rows($fallback_rows);
            }
            $fallback_rows = self::sort_pos_rows_by_stock_priority($fallback_rows);

            $result = [
                'items' => [],
                'total_count' => count($fallback_rows),
                'total_pages' => max(1, (int) ceil(count($fallback_rows) / $per_page)),
                'strategy' => 'all_products_first_1000_php_sort',
            ];
            $rows = array_slice($fallback_rows, ($page - 1) * $per_page, $per_page);

            wp_send_json_success([
                'products' => $rows,
                'total_count' => $result['total_count'],
                'total_pages' => $result['total_pages'],
                'page' => $page,
                'per_page' => $per_page,
                'debug' => [
                    'strategy' => 'all_products_first_1000_php_sort',
                    'fallback_used' => true,
                    'elapsed_ms' => (int) round((microtime(true) - $query_started_at) * 1000),
                    'raw_item_count' => $result['total_count'],
                ],
            ]);
        }

        $items = $result['items'] ?? [];
        $total_count = (int) ($result['total_count'] ?? 0);
        $total_pages = max(1, (int) ($result['total_pages'] ?? 1));

        $rows = TGS_POS_Global_Products::pos_rows_from_products($items, get_current_blog_id());
        if (class_exists('TGS_POS_Material_Policy')) {
            $rows = TGS_POS_Material_Policy::filter_retail_rows($rows);
        }

        wp_send_json_success([
            'products' => $rows,
            'total_count' => $total_count,
            'total_pages' => $total_pages,
            'page' => $page,
            'per_page' => $per_page,
            'debug' => [
                'strategy' => (string) ($result['strategy'] ?? 'unknown'),
                'fallback_used' => $fallback_used,
                'elapsed_ms' => (int) round((microtime(true) - $query_started_at) * 1000),
                'raw_item_count' => count($items),
            ],
        ]);
    }

    public static function get_hsd_children()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        $parent_product_id = (int) ($_POST['product_id'] ?? 0);
        if ($parent_product_id <= 0) {
            wp_send_json_error(['message' => 'Product ID không hợp lệ']);
        }

        $parent = TGS_POS_Global_Products::get_product($parent_product_id, 'id', get_current_blog_id());
        if (!$parent) {
            wp_send_json_error(['message' => 'Không tìm thấy sản phẩm cha']);
        }

        $parent_sku = (string) ($parent['global_product_sku'] ?? '');
        if ($parent_sku === '') {
            wp_send_json_error(['message' => 'Sản phẩm cha không có SKU']);
        }

        $children_map = TGS_POS_Global_Products::get_children_by_parent_skus([$parent_sku], get_current_blog_id());
        $children = $children_map[$parent_sku] ?? [];
        $child_list = [];
        $total_stock = 0;
        $parent_pos = TGS_POS_Global_Products::product_to_pos($parent);

        foreach ($children as $child) {
            $child_stock = TGS_POS_Global_Products::actual_stock($child);
            $total_stock += (float) $child_stock;
            $child_pos = TGS_POS_Global_Products::product_to_pos($child, [
                'append_hsd' => true,
                'parent_product_id' => $parent_product_id,
                'is_under_24m' => (int) ($child['is_under_24m'] ?? $parent['is_under_24m'] ?? 0),
            ]);
            $child_pos['display_name'] = $parent_pos['name'] . (!empty($child_pos['hsd_short']) ? ' (HSD: ' . $child_pos['hsd_short'] . ')' : '');
            $child_pos['stock_qty'] = $child_stock;
            $child_pos['is_tracking'] = false;
            $child_pos['is_hsd_child'] = true;
            $child_list[] = $child_pos;
        }

        wp_send_json_success([
            'parent' => [
                'id' => (int) $parent_pos['id'],
                'name' => (string) $parent_pos['name'],
                'sku' => (string) $parent_pos['sku'],
                'image' => (string) $parent_pos['image'],
            ],
            'children' => $child_list,
            'total_stock' => TGS_POS_Global_Products::normalize_quantity($total_stock),
            'total_children' => count($child_list),
        ]);
    }

    public static function get_all_products()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ'], 403);
        }

        // Bật gzip cho payload lớn (20k+ SP) — giảm ~5-6 lần dung lượng truyền,
        // tải lần đầu nhanh hơn hẳn. Chỉ bật nếu client hỗ trợ và chưa có nén sẵn.
        if (
            !headers_sent()
            && !ob_get_level()
            && !ini_get('zlib.output_compression')
            && isset($_SERVER['HTTP_ACCEPT_ENCODING'])
            && strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false
        ) {
            ob_start('ob_gzhandler');
        }

        $products = TGS_POS_Global_Products::get_all_products_for_search(get_current_blog_id());

        wp_send_json_success([
            'products' => $products,
            'total' => count($products),
        ]);
    }
}

TGS_POS_Ajax_Product::init();
