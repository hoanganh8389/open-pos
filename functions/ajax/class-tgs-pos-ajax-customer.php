<?php

/**
 * TGS POS AJAX Customer Handler
 * 
 * Xử lý AJAX liên quan đến khách hàng POS
 * 
 * @package tgs_pos
 * @subpackage Functions\AJAX
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Customer
{
    private static function ensure_person_optional_columns($person_table)
    {
        global $wpdb;

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") !== $person_table) {
            return;
        }

        $has_tax_code_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_tax_code'
        )) === 'local_ledger_person_tax_code';

        if (!$has_tax_code_column) {
            $wpdb->query("ALTER TABLE `$person_table` ADD COLUMN `local_ledger_person_tax_code` varchar(191) NULL DEFAULT NULL");
        }

        foreach ([
            'local_ledger_person_note' => 'TEXT NULL',
            'local_ledger_person_baby_birthdate' => 'DATE NULL',
        ] as $column => $definition) {
            $exists = $wpdb->get_var($wpdb->prepare(
                "SHOW COLUMNS FROM `$person_table` LIKE %s",
                $column
            ));
            if ($exists !== $column) {
                $wpdb->query("ALTER TABLE `$person_table` ADD COLUMN `$column` {$definition}");
            }
        }
    }

    /**
     * Initialize hooks
     */
    public static function init()
    {
        // Tìm kiếm khách hàng
        add_action('wp_ajax_tgs_pos_search_customer', [__CLASS__, 'search_customer']);

        // Lưu khách hàng mới
        add_action('wp_ajax_tgs_pos_save_customer', [__CLASS__, 'save_customer']);

        // Lấy điểm tích lũy của khách hàng
        add_action('wp_ajax_tgs_pos_get_customer_points', [__CLASS__, 'get_customer_points']);

        // Lấy lịch sử đơn hàng của khách hàng
        add_action('wp_ajax_tgs_pos_get_customer_orders', [__CLASS__, 'get_customer_orders']);
    }

    /**
     * Tìm kiếm khách hàng
     */
    public static function search_customer()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $query = sanitize_text_field($_POST['query'] ?? '');
        $get_all = intval($_POST['get_all'] ?? 0) === 1;
        $person_table = $wpdb->prefix . 'local_ledger_person';

        $results = [];

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
            self::ensure_person_optional_columns($person_table);
            $persons = [];

            if ($get_all) {
                // Lấy toàn bộ khách hàng cho trang /pos-customers/
                $persons = $wpdb->get_results(
                    "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone,
                            local_ledger_person_email, local_ledger_person_address, local_ledger_person_tax_code, user_wp_id
                     FROM $person_table
                     WHERE local_ledger_person_type = 0
                       AND (is_deleted = 0 OR is_deleted IS NULL)
                     ORDER BY local_ledger_person_id DESC"
                );
            } elseif (strlen($query) >= 3) {
                // Tìm theo tên hoặc số điện thoại
                $persons = $wpdb->get_results($wpdb->prepare(
                    "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone, 
                            local_ledger_person_email, local_ledger_person_address, local_ledger_person_tax_code, user_wp_id
                     FROM $person_table
                     WHERE local_ledger_person_type = 0
                       AND (is_deleted = 0 OR is_deleted IS NULL)
                       AND (local_ledger_person_name LIKE %s OR local_ledger_person_phone LIKE %s)
                     ORDER BY local_ledger_person_id DESC
                     LIMIT 20",
                    '%' . $wpdb->esc_like($query) . '%',
                    '%' . $wpdb->esc_like($query) . '%'
                ));
            } else {
                // Query quá ngắn
                wp_send_json_success([]);
                return;
            }

            // Tối ưu: đếm số đơn theo từng khách bằng 1 query GROUP BY thay vì query lặp theo từng dòng.
            $order_count_map = [];
            $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
            $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
            $ledger_table = $wpdb->prefix . 'local_ledger';

            if (!empty($persons) && $wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") === $ledger_table) {
                $person_ids = array_values(array_unique(array_map(static function ($person) {
                    return intval($person->local_ledger_person_id ?? 0);
                }, $persons)));
                $person_ids = array_filter($person_ids, static function ($id) {
                    return $id > 0;
                });

                if (!empty($person_ids)) {
                    $ids_sql = implode(',', $person_ids);
                    $counts = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT local_ledger_person_id, COUNT(*) AS order_count
                             FROM $ledger_table
                             WHERE local_ledger_type = %d
                               AND local_ledger_source = %d
                               AND local_ledger_person_id IN ($ids_sql)
                             GROUP BY local_ledger_person_id",
                            $type_sale_order,
                            $source_pos
                        )
                    );

                    foreach ($counts as $count_row) {
                        $person_id = intval($count_row->local_ledger_person_id ?? 0);
                        if ($person_id > 0) {
                            $order_count_map[$person_id] = intval($count_row->order_count ?? 0);
                        }
                    }
                }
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
                    // Lấy điểm tích lũy nếu có user_wp_id
                    $loyalty_points = 0;
                    if ($person->user_wp_id) {
                        if (class_exists('TGS_Loyalty_DB')) {
                            $loyalty_points = intval(TGS_Loyalty_DB::get_balance($person->user_wp_id));
                        }
                    }

                    $order_count = intval($order_count_map[intval($person->local_ledger_person_id)] ?? 0);

                    $results[] = [
                        'id' => 'tgs_' . $person->local_ledger_person_id,
                        'name' => $person->local_ledger_person_name ?: 'Khách hàng',
                        'phone' => $person->local_ledger_person_phone ?? '',
                        'address' => $person->local_ledger_person_address ?? '',
                        'email' => $person->local_ledger_person_email ?? '',
                        'tax_code' => $person->local_ledger_person_tax_code ?? '',
                        'is_tgs_customer' => true,
                        'tgs_person_id' => $person->local_ledger_person_id,
                        'user_wp_id' => $person->user_wp_id ?? null,
                        'user_login' => $person->user_login ?? '',
                        'loyalty_points' => $loyalty_points,
                        'order_count' => $order_count
                    ];
                }
            }
        }

        wp_send_json_success($results);
    }

    /**
     * Lưu khách hàng mới
     * POS: Phone bắt buộc, Email optional
     * - Check LOCAL phone unique trước
     * - Nếu phone tồn tại GLOBAL → link WP user, auto-fill email
     */
    public static function save_customer()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $name = sanitize_text_field($_POST['name'] ?? '');
        $address = sanitize_text_field($_POST['address'] ?? '');
        $email = sanitize_email($_POST['email'] ?? '');
        $tax_code = sanitize_text_field($_POST['tax_code'] ?? '');
        $note = sanitize_textarea_field($_POST['note'] ?? '');
        $baby_birthdate = sanitize_text_field($_POST['baby_birthdate'] ?? '');

        if (empty($phone)) {
            wp_send_json_error(['message' => 'Số điện thoại là bắt buộc']);
        }

        if (empty($name)) {
            wp_send_json_error(['message' => 'Tên khách hàng là bắt buộc']);
        }

        if (!empty($email) && !is_email($email)) {
            wp_send_json_error(['message' => 'Email không hợp lệ']);
        }

        $person_table = $wpdb->prefix . 'local_ledger_person';
        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") !== $person_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger_person không tồn tại']);
        }

        // 1. Check LOCAL: phone đã tồn tại chưa (type=0 customer)
        self::ensure_person_optional_columns($person_table);

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_person_id, user_wp_id, local_ledger_person_name,
                    local_ledger_person_phone, local_ledger_person_email, local_ledger_person_address,
                    local_ledger_person_tax_code, local_ledger_person_note, local_ledger_person_baby_birthdate
             FROM $person_table 
             WHERE local_ledger_person_phone = %s 
               AND local_ledger_person_type = 0
               AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $phone
        ));

        if ($existing) {
            wp_send_json_success([
                'id' => 'tgs_' . $existing->local_ledger_person_id,
                'name' => $existing->local_ledger_person_name ?: $name,
                'phone' => $existing->local_ledger_person_phone ?: $phone,
                'address' => $existing->local_ledger_person_address ?? '',
                'email' => $existing->local_ledger_person_email ?? '',
                'tax_code' => $existing->local_ledger_person_tax_code ?? '',
                'note' => $existing->local_ledger_person_note ?? '',
                'baby_birthdate' => $existing->local_ledger_person_baby_birthdate ?? '',
                'existing' => true,
                'message' => 'Khách hàng đã tồn tại'
            ]);
            return;
        }

        // 2. Check GLOBAL: phone có trong users không?
        $wp_user = get_user_by('login', $phone);
        $user_wp_id = null;

        if ($wp_user) {
            $user_wp_id = $wp_user->ID;
            $tgs_person_id = get_user_meta($user_wp_id, 'tgs_person_id', true);

            // Nếu user đã có tgs_person_id → link luôn
            if ($tgs_person_id) {
                $linked = $wpdb->get_row($wpdb->prepare(
                    "SELECT local_ledger_person_id FROM $person_table WHERE local_ledger_person_id = %d",
                    $tgs_person_id
                ));
                if ($linked) {
                    wp_send_json_success([
                        'id' => 'tgs_' . $linked->local_ledger_person_id,
                        'name' => $name,
                        'phone' => $phone,
                        'email' => $email,
                        'tax_code' => $tax_code,
                        'existing' => true,
                        'message' => 'Khách hàng đã được liên kết với tài khoản WordPress'
                    ]);
                    return;
                }
            }
        } else {
            // Nếu không có WP user, check phone trong user_meta
            $user_by_meta = $wpdb->get_var($wpdb->prepare(
                "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = 'billing_phone' AND meta_value = %s LIMIT 1",
                $phone
            ));
            if ($user_by_meta) {
                $user_wp_id = intval($user_by_meta);
            }
        }

        // 3. Tạo mới local_ledger_person
        $created_by = get_current_user_id();
        $now = current_time('mysql');

        $inserted = $wpdb->insert($person_table, [
            'local_ledger_person_name' => $name,
            'local_ledger_person_phone' => $phone,
            'local_ledger_person_address' => $address,
            'local_ledger_person_email' => $email,
            'local_ledger_person_tax_code' => $tax_code ?: null,
            'local_ledger_person_note' => $note,
            'local_ledger_person_baby_birthdate' => $baby_birthdate ?: null,
            'local_ledger_person_type' => 0, // Customer
            'user_wp_id' => $user_wp_id,
            'created_by' => $created_by,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (!$inserted) {
            wp_send_json_error(['message' => 'Không thể tạo khách hàng: ' . $wpdb->last_error]);
        }

        $new_id = $wpdb->insert_id;

        // 4. Nếu có user_wp_id → update tgs_person_id
        if ($user_wp_id && is_wp_error($user_wp_id) === false) {
            update_user_meta($user_wp_id, 'tgs_person_id', $new_id);
        }

        // 5. Lấy thông tin user_login nếu có
        $user_login = '';
        if ($user_wp_id) {
            $user_info = get_user_by('ID', $user_wp_id);
            if ($user_info) {
                $user_login = $user_info->user_login;
            }
        }

        wp_send_json_success([
            'id' => 'tgs_' . $new_id,
            'name' => $name,
            'phone' => $phone,
            'address' => $address,
            'email' => $email,
            'tax_code' => $tax_code,
            'note' => $note,
            'baby_birthdate' => $baby_birthdate,
            'user_wp_id' => $user_wp_id,
            'user_login' => $user_login,
            'message' => 'Tạo khách hàng thành công'
        ]);
    }

    /**
     * Lấy điểm tích lũy của khách hàng
     */
    public static function get_customer_points()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        try {
            global $wpdb;
            $customer_tgs_id = intval($_POST['customer_id'] ?? 0);

            if ($customer_tgs_id <= 0) {
                wp_send_json_success(['points' => 0, 'message' => 'Invalid customer ID']);
                return;
            }

            // 1. Lấy user_wp_id từ TGS person
            $person_table = $wpdb->prefix . 'local_ledger_person';
            $user_wp_id = $wpdb->get_var($wpdb->prepare(
                "SELECT user_wp_id FROM $person_table WHERE local_ledger_person_id = %d",
                $customer_tgs_id
            ));

            // Nếu không tìm thấy mapping hoặc người dùng chưa link tk
            if (!$user_wp_id) {
                wp_send_json_success(['points' => 0, 'message' => 'Customer not linked to WP user']);
                return;
            }

            // 2. Lấy điểm từ ví (WP User ID)
            $points = 0;

            if (class_exists('TGS_Loyalty_DB')) {
                $points = floatval(TGS_Loyalty_DB::get_balance($user_wp_id));
            } else {
                $points = intval(get_user_meta($user_wp_id, 'tgs_loyalty_points', true));
            }

            wp_send_json_success([
                'points' => $points,
                'customer_id' => $customer_tgs_id,
                'user_wp_id' => $user_wp_id
            ]);
        } catch (Exception $e) {
            wp_send_json_error(['message' => 'Lỗi lấy điểm: ' . $e->getMessage()]);
        }
    }

    /**
     * Lấy lịch sử đơn hàng của khách hàng
     */
    public static function get_customer_orders()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;
        $customer_id = intval($_POST['customer_id'] ?? 0);

        if ($customer_id <= 0) {
            wp_send_json_error(['message' => 'ID khách hàng không hợp lệ']);
        }

        $person_table = $wpdb->prefix . 'local_ledger_person';
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger không tồn tại']);
        }

        // Lấy thông tin khách hàng
        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone, user_wp_id
             FROM $person_table
             WHERE local_ledger_person_id = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            $customer_id
        ));

        if (!$customer) {
            wp_send_json_error(['message' => 'Không tìm thấy khách hàng']);
        }

        // Lấy điểm tích lũy nếu có user_wp_id
        $loyalty_points = 0;
        if ($customer->user_wp_id) {
            if (class_exists('TGS_Loyalty_DB')) {
                $loyalty_points = intval(TGS_Loyalty_DB::get_balance($customer->user_wp_id));
            }
        }

        // Lấy danh sách đơn hàng
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        // Thử query theo person_id trước
        $orders = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, 
                    l.local_ledger_total_amount, l.created_at, l.local_ledger_person_id,
                    m.local_ledger_meta_value
             FROM $ledger_table l
             LEFT JOIN $meta_table m ON l.local_ledger_meta_id = m.local_ledger_meta_id
             WHERE l.local_ledger_type = %d
               AND l.local_ledger_source = %d
               AND l.local_ledger_person_id = %d
             ORDER BY l.local_ledger_id DESC
             LIMIT 50",
            $type_sale_order,
            $source_pos,
            $customer_id
        ), ARRAY_A);

        // Debug: Log query info
        error_log('[TGS POS] get_customer_orders - customer_id: ' . $customer_id);
        error_log('[TGS POS] get_customer_orders - type_sale_order: ' . $type_sale_order);
        error_log('[TGS POS] get_customer_orders - source_pos: ' . $source_pos);
        error_log('[TGS POS] get_customer_orders - orders found: ' . count($orders));

        $data = [];
        foreach ($orders as $order) {
            $printed = false;
            if (!empty($order['local_ledger_meta_value'])) {
                $meta = json_decode($order['local_ledger_meta_value'], true);
                if (is_array($meta) && !empty($meta['pos_printed'])) {
                    $printed = true;
                }
            }

            $data[] = [
                'id' => intval($order['local_ledger_id']),
                'code' => $order['local_ledger_code'],
                'total' => floatval($order['local_ledger_total_amount']),
                'created_at' => $order['created_at'],
                'printed' => $printed ? 1 : 0,
            ];
        }

        wp_send_json_success([
            'data' => $data,
            'customer' => [
                'id' => $customer->local_ledger_person_id,
                'name' => $customer->local_ledger_person_name,
                'phone' => $customer->local_ledger_person_phone,
                'loyalty_points' => $loyalty_points,
                'order_count' => count($data)
            ],
            'debug' => [
                'customer_id' => $customer_id,
                'type_sale_order' => $type_sale_order,
                'source_pos' => $source_pos,
                'query_result_count' => count($orders)
            ]
        ]);
    }
}

// Initialize
TGS_POS_Ajax_Customer::init();
