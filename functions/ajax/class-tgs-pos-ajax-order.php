<?php
/**
 * TGS POS AJAX Order Handler
 * 
 * Xử lý AJAX liên quan đến đơn hàng POS (không dùng WooCommerce)
 * 
 * @package tgs_pos
 * @subpackage Functions\AJAX
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Order
{
    /**
     * Initialize hooks
     */
    public static function init()
    {
        // Lưu đơn hàng từ POS
        add_action('wp_ajax_tgs_pos_save_order', [__CLASS__, 'save_order']);
        add_action('wp_ajax_nopriv_tgs_pos_save_order', [__CLASS__, 'save_order']);

        // Tìm kiếm khách hàng
        add_action('wp_ajax_tgs_pos_search_customer', [__CLASS__, 'search_customer']);
        add_action('wp_ajax_nopriv_tgs_pos_search_customer', [__CLASS__, 'search_customer']);

        // Lưu khách hàng mới
        add_action('wp_ajax_tgs_pos_save_customer', [__CLASS__, 'save_customer']);
        add_action('wp_ajax_nopriv_tgs_pos_save_customer', [__CLASS__, 'save_customer']);

        // Đánh dấu đã in hóa đơn
        add_action('wp_ajax_tgs_pos_mark_order_printed', [__CLASS__, 'mark_order_printed']);
        add_action('wp_ajax_nopriv_tgs_pos_mark_order_printed', [__CLASS__, 'mark_order_printed']);

        // Danh sách đơn POS gần đây
        add_action('wp_ajax_tgs_pos_list_orders', [__CLASS__, 'list_orders']);
        add_action('wp_ajax_nopriv_tgs_pos_list_orders', [__CLASS__, 'list_orders']);

        // Chi tiết đơn hàng
        add_action('wp_ajax_tgs_pos_get_order_detail', [__CLASS__, 'get_order_detail']);
        add_action('wp_ajax_nopriv_tgs_pos_get_order_detail', [__CLASS__, 'get_order_detail']);

        // Lưu cài đặt hóa đơn
        add_action('wp_ajax_tgs_pos_save_receipt_settings', [__CLASS__, 'save_receipt_settings']);
    }

    /**
     * Lưu đơn hàng từ POS
     * Tạo trực tiếp TGS sale, không tạo WooCommerce order
     */
    public static function save_order()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $items = json_decode(stripslashes($_POST['items'] ?? '[]'), true);
        $products_data = json_decode(stripslashes($_POST['products'] ?? '[]'), true);
        $total = floatval($_POST['total'] ?? 0);
        $payment_method = sanitize_text_field($_POST['payment_method'] ?? 'cash');
        $cash = floatval($_POST['cash'] ?? 0);
        $change = floatval($_POST['change'] ?? 0);
        $receipt_no = sanitize_text_field($_POST['receipt_no'] ?? '');
        $customer_id = sanitize_text_field($_POST['customer_id'] ?? '');
        $customer_phone = sanitize_text_field($_POST['customer_phone'] ?? '');
        $customer_name = sanitize_text_field($_POST['customer_name'] ?? '');
        $customer_email = sanitize_email($_POST['customer_email'] ?? '');
        $customer_address = sanitize_text_field($_POST['customer_address'] ?? '');
        $tgs_person_id = intval($_POST['tgs_person_id'] ?? 0);

        if (empty($products_data)) {
            wp_send_json_error(['message' => 'Không có sản phẩm']);
        }

        // Bỏ chặn cứng; do_action_ref_array() an toàn ngay cả khi chưa có hook

        // Chuẩn bị payload cho TGS hook
        $sale_code = !empty($receipt_no) ? $receipt_no : 'POS-' . date('YmdHis') . '-' . rand(1000, 9999);

        // Lấy thông tin khách hàng từ TGS (ưu tiên) hoặc từ form gửi lên
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 1;

        $customer_name = $customer_name ?: 'Khách lẻ';
        $customer_email = $customer_email ?: '';
        $customer_address = $customer_address ?: '';

        // Nếu có tgs_person_id hoặc customer_id dạng tgs_{id} thì lấy dữ liệu trực tiếp từ local_ledger_person
        if ($tgs_person_id <= 0 && strpos($customer_id, 'tgs_') === 0) {
            $tgs_person_id = intval(str_replace('tgs_', '', $customer_id));
        }

        if ($tgs_person_id > 0 && $wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
            $person = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $person_table 
                 WHERE local_ledger_person_id = %d 
                   AND local_ledger_person_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)",
                $tgs_person_id,
                $customer_type
            ));

            if ($person) {
                $customer_id = $tgs_person_id; // dùng ID TGS
                $customer_name = $person->local_ledger_person_name ?: $customer_name;
                $customer_phone = $person->local_ledger_person_phone ?: $customer_phone;
                $customer_email = $person->local_ledger_person_email ?: $customer_email;
                $customer_address = $person->local_ledger_person_address ?: $customer_address;
            }
        }

        // Đảm bảo hook TGS đã sẵn sàng (trường hợp load thứ tự plugin khác)
        if (!has_action('tgs_shop_create_sale_from_pos')) {
            $tgs_api_file = WP_PLUGIN_DIR . '/tgs_shop_management/functions/api/class-tgs-api-sales.php';
            if (file_exists($tgs_api_file)) {
                require_once $tgs_api_file;
                if (class_exists('TGS_API_Sales')) {
                    TGS_API_Sales::register_routes();
                }
            }
        }

        if (!has_action('tgs_shop_create_sale_from_pos')) {
            wp_send_json_error(['message' => 'Plugin TGS Shop Management chưa sẵn sàng (hook tgs_shop_create_sale_from_pos chưa đăng ký)']);
        }

        // Chuẩn bị payload
        $payload = [
            'sale_code' => $sale_code,
            'customer_id' => 0, // Sẽ được tìm/tạo trong API
            'person_name' => $customer_name,
            'person_phone' => $customer_phone,
            'person_email' => $customer_email,
            'person_address' => $customer_address,
            'source_type' => 1, // TGS_LEDGER_SOURCE_POS
            'source_id' => $receipt_no,
            'products' => $products_data,
            'total_amount' => $total,
            'discount' => 0,
            'discount_type' => 'amount',
            'collect_payment_now' => true,
            'payment_receipts' => [
                [
                    'amount' => $total,
                    'method' => self::map_payment_method($payment_method),
                    'note' => 'Thanh toán từ POS - ' . $receipt_no,
                ]
            ],
            'sale_note' => 'Đơn hàng từ POS',
            'employee_id' => get_current_user_id(),
        ];

        // Gọi hook TGS để tạo phiếu bán hàng
        $result = null;
        do_action_ref_array('tgs_shop_create_sale_from_pos', [&$payload, &$result]);

        // Kiểm tra lỗi trả về
        if (!$result) {
            wp_send_json_error(['message' => 'Không nhận được phản hồi từ hệ thống TGS']);
        }

        if (is_wp_error($result)) {
            wp_send_json_error([
                'message' => 'Lỗi khi tạo đơn hàng: ' . $result->get_error_message()
            ]);
        }

        // Nếu là WP_REST_Response thì lấy data từ đó
        if ($result instanceof WP_REST_Response) {
            $result_data = $result->get_data();
        } else {
            $result_data = is_array($result) ? $result : [];
        }

        $sale_ledger_id = intval($result_data['data']['sale_ledger_id'] ?? $result_data['sale_ledger_id'] ?? 0);
        $sale_code_res = $result_data['data']['sale_code'] ?? $result_data['sale_code'] ?? $sale_code;

        if ($sale_ledger_id <= 0) {
            wp_send_json_error(['message' => 'TGS không trả về mã phiếu bán hàng. Vui lòng kiểm tra log API.']);
        }

        // Không log đơn riêng trong bảng POS nữa, chỉ dùng hệ thống ledger của TGS
        $response_data = [
            'order_id' => $sale_ledger_id,
            'sale_code' => $sale_code_res,
            'message' => 'Đã tạo đơn hàng thành công'
        ];

        wp_send_json_success($response_data);
    }

    /**
     * Map payment method từ POS sang TGS
     */
    private static function map_payment_method($pos_method)
    {
        $mapping = [
            'cash' => 'cash',
            'transfer' => 'bank_transfer',
            'card' => 'card'
        ];

        return $mapping[$pos_method] ?? 'cash';
    }

    /**
     * Tìm kiếm khách hàng
     */
    public static function search_customer()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;
        $query = sanitize_text_field($_POST['query'] ?? '');
        $get_all = sanitize_text_field($_POST['get_all'] ?? '');

        $results = [];

        // Tìm trong TGS ledger_person (khách hàng chính thức của hệ thống kho)
        $person_table = $wpdb->prefix . 'local_ledger_person';
        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
            $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 1;

            // Nếu get_all=1 hoặc query rỗng -> lấy tất cả khách hàng (limit 50)
            if ($get_all === '1' || empty($query)) {
                $persons = $wpdb->prepare(
                    "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone,
                            local_ledger_person_email, local_ledger_person_address, local_ledger_person_code
                     FROM $person_table 
                     WHERE (is_deleted = 0 OR is_deleted IS NULL)
                     AND local_ledger_person_type = %d
                     ORDER BY local_ledger_person_id DESC
                     LIMIT 50",
                    $customer_type
                );
                $persons = $wpdb->get_results($persons);
            } elseif (strlen($query) >= 2) {
                // Tìm theo phone hoặc name
                $like = '%' . $query . '%';
                $persons = $wpdb->get_results($wpdb->prepare(
                    "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone,
                            local_ledger_person_email, local_ledger_person_address, local_ledger_person_code
                     FROM $person_table 
                     WHERE (is_deleted = 0 OR is_deleted IS NULL)
                     AND local_ledger_person_type = %d
                     AND (
                            local_ledger_person_phone LIKE %s
                            OR local_ledger_person_name LIKE %s
                         )
                     ORDER BY local_ledger_person_id DESC
                     LIMIT 10",
                    $customer_type,
                    $like,
                    $like
                ));
            } else {
                // Query quá ngắn
                wp_send_json_success([]);
                return;
            }

            foreach ($persons as $person) {
                // Kiểm tra đã có trong results chưa
                $exists = false;
                foreach ($results as $r) {
                    if ($r['phone'] === $person->local_ledger_person_phone) {
                        $exists = true;
                        break;
                    }
                }

                if (!$exists) {
                    $results[] = [
                        'id' => 'tgs_' . $person->local_ledger_person_id,
                        'name' => $person->local_ledger_person_name ?: 'Khách hàng',
                        'phone' => $person->local_ledger_person_phone ?? '',
                        'address' => $person->local_ledger_person_address ?? '',
                        'email' => $person->local_ledger_person_email ?? '',
                        'is_tgs_customer' => true,
                        'tgs_person_id' => $person->local_ledger_person_id
                    ];
                }
            }
        }

        wp_send_json_success($results);
    }

    /**
     * Lưu khách hàng mới
     */
    public static function save_customer()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $name = sanitize_text_field($_POST['name'] ?? '');
        $address = sanitize_text_field($_POST['address'] ?? '');
        $email = sanitize_email($_POST['email'] ?? '');
        $note = sanitize_textarea_field($_POST['note'] ?? '');

        if (empty($phone)) {
            wp_send_json_error(['message' => 'Số điện thoại là bắt buộc']);
        }

        $person_table = $wpdb->prefix . 'local_ledger_person';

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") !== $person_table) {
            wp_send_json_error(['message' => 'Bảng khách hàng TGS không tồn tại']);
        }

        $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 1;

        // Check if phone already exists trong local_ledger_person
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_person_id 
             FROM $person_table 
             WHERE local_ledger_person_phone = %s 
               AND local_ledger_person_type = %d
               AND is_deleted = 0",
            $phone,
            $customer_type
        ));

        $data = [
            'local_ledger_person_name' => $name ?: 'Khách hàng',
            'local_ledger_person_phone' => $phone,
            'local_ledger_person_address' => $address,
            'local_ledger_person_email' => $email,
            'local_ledger_person_type' => $customer_type,
            'local_ledger_person_status' => 1,
            'user_id' => get_current_user_id(),
            'is_deleted' => 0,
        ];

        if ($existing) {
            // Update existing customer
            $wpdb->update(
                $person_table,
                $data,
                ['local_ledger_person_id' => $existing]
            );
            $customer_id = $existing;
        } else {
            // Insert new customer
            $data['created_at'] = current_time('mysql');
            $data['updated_at'] = current_time('mysql');
            $wpdb->insert($person_table, $data);
            $customer_id = $wpdb->insert_id;

            // Tạo WordPress user liên kết với person vừa tạo
            if (!empty($email) && class_exists('TGS_WP_User_Helper')) {
                $wp_user_result = TGS_WP_User_Helper::handle_person_wp_user($customer_id, $data, true);
                // Log nếu có lỗi (không block việc tạo customer)
                if (is_wp_error($wp_user_result)) {
                    error_log('[TGS POS] WP User creation failed for customer #' . $customer_id . ': ' . $wp_user_result->get_error_message());
                }
            }
        }

        wp_send_json_success([
            'id' => $customer_id,
            'name' => $name ?: 'Khách hàng',
            'phone' => $phone,
            'address' => $address,
            'email' => $email
        ]);
    }

    /**
     * Lấy danh sách đơn POS gần đây (sale_order) từ TGS
     */
    public static function list_orders()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger không tồn tại']);
        }
        if ($wpdb->get_var("SHOW TABLES LIKE '$meta_table'") !== $meta_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger_meta không tồn tại']);
        }

        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                    m.local_ledger_meta_value
             FROM $ledger_table l
             LEFT JOIN $meta_table m ON l.local_ledger_meta_id = m.local_ledger_meta_id
             WHERE l.local_ledger_type = %d
               AND l.local_ledger_source = %d
             ORDER BY l.local_ledger_id DESC
             LIMIT 20",
            $type_sale_order,
            $source_pos
        ), ARRAY_A);

        $status_map = [
            (defined('TGS_LEDGER_STATUS_DRAFT') ? TGS_LEDGER_STATUS_DRAFT : 0) => 'Nháp',
            (defined('TGS_LEDGER_STATUS_PENDING') ? TGS_LEDGER_STATUS_PENDING : 1) => 'Chờ duyệt',
            (defined('TGS_LEDGER_STATUS_APPROVED') ? TGS_LEDGER_STATUS_APPROVED : 2) => 'Đã duyệt',
            (defined('TGS_LEDGER_STATUS_REJECTED') ? TGS_LEDGER_STATUS_REJECTED : 3) => 'Từ chối',
            (defined('TGS_LEDGER_STATUS_COMPLETED') ? TGS_LEDGER_STATUS_COMPLETED : 4) => 'Hoàn tất',
        ];

        $data = [];
        foreach ($rows as $row) {
            $status = intval($row['local_ledger_status']);
            $printed = false;
            if (!empty($row['local_ledger_meta_value'])) {
                $meta = json_decode($row['local_ledger_meta_value'], true);
                if (is_array($meta) && !empty($meta['pos_printed'])) {
                    $printed = true;
                }
            }
            $data[] = [
                'id' => intval($row['local_ledger_id']),
                'code' => $row['local_ledger_code'],
                'status' => $status_map[$status] ?? ('Trạng thái #' . $status),
                'total' => floatval($row['local_ledger_total_amount']),
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
                'printed' => $printed ? 1 : 0,
            ];
        }

        wp_send_json_success($data);
    }

    /**
     * Lấy chi tiết đơn hàng (cho modal xem chi tiết)
     */
    public static function get_order_detail()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;
        $order_id = intval($_POST['order_id'] ?? 0);

        if ($order_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu order_id']);
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';

        // Lấy thông tin đơn hàng (SALE_ORDER)
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT l.*, p.local_ledger_person_name, p.local_ledger_person_phone
             FROM $ledger_table l
             LEFT JOIN $person_table p ON l.local_ledger_person_id = p.local_ledger_person_id
             WHERE l.local_ledger_id = %d AND (l.is_deleted = 0 OR l.is_deleted IS NULL)",
            $order_id
        ));

        if (!$order) {
            wp_send_json_error(['message' => 'Không tìm thấy đơn hàng']);
        }

        // Xác định ledger chứa items
        // Đối với SALE_ORDER (type 10), items nằm ở phiếu xuất hàng ngầm (child ledger type = SALE = 12)
        $items_ledger_id = $order_id;
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;

        if (intval($order->local_ledger_type) === $type_sale_order) {
            // Tìm phiếu xuất hàng ngầm (child có parent_id = order_id và type = SALE)
            $child_ledger = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_id FROM $ledger_table 
                 WHERE local_ledger_parent_id = %d 
                 AND local_ledger_type = %d 
                 AND (is_deleted = 0 OR is_deleted IS NULL)",
                $order_id,
                $type_sale
            ));
            if ($child_ledger) {
                $items_ledger_id = intval($child_ledger->local_ledger_id);
            }
        }

        // Lấy các item của ledger (từ phiếu xuất hàng ngầm)
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT li.*, pn.local_product_name AS product_name, pn.local_product_barcode_main AS barcode_main, pn.local_product_tax AS tax
             FROM $item_table li
             LEFT JOIN $product_table pn ON li.local_product_name_id = pn.local_product_name_id
             WHERE li.local_ledger_id = %d AND (li.is_deleted = 0 OR li.is_deleted IS NULL)",
            $items_ledger_id
        ), ARRAY_A);

        $result_items = [];
        foreach ($items as $item) {
            $lot_barcodes = [];
            $lot_details = [];

            // Parse local_ledger_item_meta để lấy thông tin bổ sung
            $item_meta = [];
            if (!empty($item['local_ledger_item_meta'])) {
                $item_meta = json_decode($item['local_ledger_item_meta'], true) ?: [];
            }

            // Lấy thông tin lot từ list_product_lots (chứa JSON array các lot_id)
            // LƯU Ý: lot_id có thể là global_product_lot_id
            if (!empty($item['list_product_lots'])) {
                $lot_ids = json_decode($item['list_product_lots'], true);
                if (is_array($lot_ids) && !empty($lot_ids)) {
                    $lot_ids = array_filter(array_map('intval', $lot_ids));
                    if (!empty($lot_ids)) {
                        $lot_ids_str = implode(',', $lot_ids);
                        $lots = $wpdb->get_results(
                            "SELECT global_product_lot_barcode AS lot_barcode, lot_code, exp_date, mfg_date FROM $lot_table WHERE global_product_lot_id IN ($lot_ids_str)",
                            ARRAY_A
                        );

                        foreach ($lots as $lot) {
                            $barcode = $lot['lot_barcode'] ?? '';
                            $lot_code = $lot['lot_code'] ?? '';
                            $exp_date = !empty($lot['exp_date']) ? date('d/m/Y', strtotime($lot['exp_date'])) : null;
                            $mfg_date = !empty($lot['mfg_date']) ? date('d/m/Y', strtotime($lot['mfg_date'])) : null;
                            $lot_barcodes[] = $barcode;
                            $lot_details[] = [
                                'barcode' => $barcode,
                                'lot_code' => $lot_code,
                                'exp_date' => $exp_date,
                                'mfg_date' => $mfg_date,
                            ];
                        }
                    }
                }
            }

            $result_items[] = [
                'name' => $item['product_name'] ?? $item['local_product_name'] ?? 'Sản phẩm',
                'qty' => intval($item['quantity'] ?? 1),
                'price' => floatval($item['price'] ?? 0),
                'tax' => floatval($item['tax'] ?? 0),
                'barcode_main' => $item['barcode_main'] ?? '',
                'lot_barcodes' => $lot_barcodes,
                'lot_details' => $lot_details,
                'sku' => $item_meta['sku'] ?? '',
                'unit' => $item_meta['unit'] ?? '',
            ];
        }

        // Lấy tên thu ngân từ user_id của order
        $cashier_name = '';
        if (!empty($order->user_id)) {
            $user = get_userdata(intval($order->user_id));
            if ($user) {
                $cashier_name = $user->display_name ?: $user->user_login;
            }
        }

        wp_send_json_success([
            'id' => $order_id,
            'code' => $order->local_ledger_code ?? '',
            'customer_name' => $order->local_ledger_person_name ?? 'Khách lẻ',
            'customer_phone' => $order->local_ledger_person_phone ?? '',
            'total' => floatval($order->local_ledger_total_amount ?? 0),
            'created_at' => $order->created_at ?? '',
            'items' => $result_items,
            'cashier_name' => $cashier_name,
            'payment_method' => 'cash', // Default, có thể lấy từ meta nếu cần
            'sale_ledger_id' => $items_ledger_id,
        ]);
    }

    /**
     * Đánh dấu đơn đã in (lưu flag vào local_ledger_meta_value)
     */
    public static function mark_order_printed()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce')) {
            wp_send_json_error(['message' => 'Nonce không hợp lệ'], 403);
        }

        global $wpdb;
        $ledger_id = intval($_POST['ledger_id'] ?? 0);
        if ($ledger_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu ledger_id']);
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM $ledger_table WHERE local_ledger_id = %d AND is_deleted = 0",
            $ledger_id
        ));
        if (!$ledger) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu bán']);
        }

        $meta_id = intval($ledger->local_ledger_meta_id);
        $meta_value = [];

        if ($meta_id > 0) {
            $raw = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM $meta_table WHERE local_ledger_meta_id = %d",
                $meta_id
            ));
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $meta_value = $decoded;
            }
        }

        $meta_value['pos_printed'] = 1;
        $now = current_time('mysql');

        if ($meta_id > 0) {
            $wpdb->update(
                $meta_table,
                ['local_ledger_meta_value' => wp_json_encode($meta_value), 'updated_at' => $now],
                ['local_ledger_meta_id' => $meta_id]
            );
        } else {
            $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => wp_json_encode($meta_value),
                'user_id' => get_current_user_id(),
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now
            ]);
            $meta_id = $wpdb->insert_id;
            if ($meta_id) {
                $wpdb->update(
                    $ledger_table,
                    ['local_ledger_meta_id' => $meta_id],
                    ['local_ledger_id' => $ledger_id]
                );
            }
        }

        wp_send_json_success(['printed' => 1]);
    }

    /**
     * Lưu cài đặt hóa đơn (phone, website, hours, logo) và ngân hàng
     */
    public static function save_receipt_settings()
    {
        $nonce = $_POST['tgs_nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Nonce không hợp lệ'], 403);
        }

        // Chỉ cho phép người có quyền quản lý (có thể điều chỉnh)
        if (!current_user_can('manage_options') && !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Bạn không có quyền thực hiện thao tác này'], 403);
        }

        $store_phone = sanitize_text_field($_POST['store_phone'] ?? '');
        $store_website = sanitize_text_field($_POST['store_website'] ?? '');
        $store_hours = sanitize_text_field($_POST['store_hours'] ?? '');
        $store_logo = esc_url_raw($_POST['store_logo'] ?? '');
        $bank_id = sanitize_text_field($_POST['bank_id'] ?? '');
        $bank_account_no = sanitize_text_field($_POST['bank_account_no'] ?? '');
        $bank_account_name = sanitize_text_field($_POST['bank_account_name'] ?? '');

        update_option('tgs_shop_phone', $store_phone);
        update_option('tgs_shop_website', $store_website);
        update_option('tgs_shop_hours', $store_hours);
        update_option('tgs_shop_logo', $store_logo);
        update_option('tgs_bank_id', $bank_id);
        update_option('tgs_bank_account_no', $bank_account_no);
        update_option('tgs_bank_account_name', $bank_account_name);

        wp_send_json_success([
            'message' => 'Đã lưu cấu hình thành công',
            'store_phone' => $store_phone,
            'store_website' => $store_website,
            'store_hours' => $store_hours,
            'store_logo' => $store_logo,
            'bank_id' => $bank_id,
            'bank_account_no' => $bank_account_no,
            'bank_account_name' => $bank_account_name
        ]);
    }
}

// Initialize
TGS_POS_Ajax_Order::init();

