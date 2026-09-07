<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Exchange_Return_Service
{
    private static function ledger_type_sale_order()
    {
        return defined('TGS_LEDGER_TYPE_SALE_ORDER') ? (int) TGS_LEDGER_TYPE_SALE_ORDER : 10;
    }

    private static function ledger_source_pos()
    {
        return defined('TGS_LEDGER_SOURCE_POS') ? (int) TGS_LEDGER_SOURCE_POS : 1;
    }

    private static function customer_type()
    {
        return defined('TGS_PERSON_TYPE_CUSTOMER') ? (int) TGS_PERSON_TYPE_CUSTOMER : 2;
    }

    private static function ensure_return_service_loaded()
    {
        if (!class_exists('TGS_POS_Return_Service')) {
            $file = TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-service.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }

        if (class_exists('TGS_POS_Return_Service')) {
            TGS_POS_Return_Service::register_hooks();
        }
    }

    private static function build_payment_plan($payment_method, $total, $split_payments = [])
    {
        $payment_method = sanitize_text_field((string) $payment_method);
        $total = (float) round((float) $total, 0);
        $split_payments = is_array($split_payments) ? $split_payments : [];

        if (!empty($split_payments)) {
            $rows = [];
            foreach ($split_payments as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $method = sanitize_text_field($row['method'] ?? 'cash');
                $amount = (float) round((float) ($row['amount'] ?? 0), 0);
                if ($amount <= 0) {
                    continue;
                }

                $rows[] = [
                    'method' => $method,
                    'amount' => $amount,
                    'label' => sanitize_text_field($row['label'] ?? strtoupper($method)),
                ];
            }

            if (!empty($rows)) {
                return [
                    'payment_method' => count($rows) > 1 ? 'split' : $rows[0]['method'],
                    'payment_method_label' => count($rows) > 1 ? 'Hỗn hợp' : $rows[0]['label'],
                    'initial_receipts' => $rows,
                    'pending_payment_receipts' => [],
                    'is_split_payment' => count($rows) > 1 ? 1 : 0,
                    'online_gateway_id' => '',
                ];
            }
        }

        $label_map = [
            'cash' => 'Tiền mặt',
            'transfer' => 'Chuyển khoản',
            'bank_transfer' => 'Chuyển khoản',
            'card' => 'Thẻ',
            'split' => 'Hỗn hợp',
        ];
        $label = $label_map[$payment_method] ?? strtoupper($payment_method);

        return [
            'payment_method' => $payment_method,
            'payment_method_label' => $label,
            'initial_receipts' => $total > 0 ? [[
                'method' => $payment_method,
                'amount' => $total,
                'label' => $label,
            ]] : [],
            'pending_payment_receipts' => [],
            'is_split_payment' => 0,
            'online_gateway_id' => '',
        ];
    }

    private static function generate_exchange_group_id()
    {
        return 'EXG-' . gmdate('YmdHis') . '-' . wp_generate_password(6, false, false);
    }

    private static function generate_sale_code()
    {
        if (function_exists('tgs_shop_generate_sale_invoice_code')) {
            $code = (string) tgs_shop_generate_sale_invoice_code();
            if ($code !== '') {
                return $code;
            }
        }

        // Cùng một cách đặt mã với phiếu bán thường — xem TGS_POS_Sale_Code.
        // Tự sinh riêng ở đây thì phiếu bán của luồng đổi trả mang dạng mã khác
        // hẳn các phiếu còn lại, và không qua được bước chống trùng.
        if (class_exists('TGS_POS_Sale_Code')) {
            $code = TGS_POS_Sale_Code::generate();
            if ($code !== '') {
                return $code;
            }
        }

        return 'HD' . get_current_blog_id() . '_' . strtoupper(wp_generate_password(5, false, false));
    }

    private static function get_return_deadline_for_sale($created_at)
    {
        if (empty($created_at)) {
            return null;
        }

        try {
            $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
            $sale_date = new DateTimeImmutable((string) $created_at, $timezone);
            $deadline = $sale_date->setTime(0, 0, 0);
            $allowed_working_days = max(1, (int) apply_filters('tgs_pos_return_allowed_working_days', 3));
            // Shop bán cả tuần, kể cả Chủ nhật (0) — hạn hoàn tính đủ 7 ngày/tuần.
            $working_weekdays = apply_filters('tgs_pos_return_working_weekdays', [0, 1, 2, 3, 4, 5, 6]);
            $working_weekdays = array_values(array_unique(array_map('intval', is_array($working_weekdays) ? $working_weekdays : [0, 1, 2, 3, 4, 5, 6])));

            $added_days = 0;
            while ($added_days < $allowed_working_days) {
                $deadline = $deadline->modify('+1 day');
                if (in_array((int) $deadline->format('w'), $working_weekdays, true)) {
                    $added_days++;
                }
            }

            return $deadline->setTime(23, 59, 59);
        } catch (Exception $e) {
            return null;
        }
    }

    private static function update_ledger_meta($ledger_id, array $updates)
    {
        global $wpdb;

        $ledger_id = (int) $ledger_id;
        if ($ledger_id <= 0 || empty($updates)) {
            return;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM {$ledger_table} WHERE local_ledger_id = %d LIMIT 1",
            $ledger_id
        ));

        $now = current_time('mysql');
        $meta_value = [];
        $meta_id = (int) ($ledger->local_ledger_meta_id ?? 0);

        if ($meta_id > 0) {
            $raw = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM {$meta_table} WHERE local_ledger_meta_id = %d LIMIT 1",
                $meta_id
            ));
            if (!empty($raw)) {
                $decoded = json_decode((string) $raw, true);
                $meta_value = is_array($decoded) ? $decoded : [];
            }
        }

        $meta_value = array_merge($meta_value, $updates);

        if ($meta_id > 0) {
            $wpdb->update(
                $meta_table,
                [
                    'local_ledger_meta_value' => wp_json_encode($meta_value, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ],
                ['local_ledger_meta_id' => $meta_id]
            );
            return;
        }

        $inserted = $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => wp_json_encode($meta_value, JSON_UNESCAPED_UNICODE),
            'user_id' => get_current_user_id(),
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inserted) {
            $wpdb->update(
                $ledger_table,
                ['local_ledger_meta_id' => (int) $wpdb->insert_id],
                ['local_ledger_id' => $ledger_id]
            );
        }
    }

    public static function list_customer_orders($customer_id)
    {
        global $wpdb;

        $customer_id = (int) $customer_id;
        if ($customer_id <= 0) {
            return new WP_Error('invalid_customer', 'Khách hàng không hợp lệ.');
        }

        $person_table = $wpdb->prefix . 'local_ledger_person';
        $ledger_table = $wpdb->prefix . 'local_ledger';

        $customer = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone
             FROM {$person_table}
             WHERE local_ledger_person_id = %d
               AND local_ledger_person_type = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $customer_id,
            self::customer_type()
        ));

        if (!$customer) {
            return new WP_Error('customer_not_found', 'Không tìm thấy khách hàng.');
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount, created_at
             FROM {$ledger_table}
             WHERE local_ledger_person_id = %d
               AND local_ledger_type = %d
               AND local_ledger_source = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
             ORDER BY local_ledger_id DESC
             LIMIT 100",
            $customer_id,
            self::ledger_type_sale_order(),
            self::ledger_source_pos()
        ));

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $timezone);
        $items = [];

        foreach ($rows as $row) {
            $deadline = self::get_return_deadline_for_sale($row->created_at ?? '');
            $can_return = $deadline ? ($now <= $deadline) : true;
            $items[] = [
                'id' => (int) $row->local_ledger_id,
                'code' => (string) $row->local_ledger_code,
                'total' => (float) $row->local_ledger_total_amount,
                'created_at' => (string) $row->created_at,
                'return_deadline' => $deadline ? $deadline->format('Y-m-d H:i:s') : '',
                'return_deadline_label' => $deadline ? $deadline->format('d/m/Y H:i') : '',
                'can_return' => $can_return ? 1 : 0,
                'return_warning' => $can_return ? '' : 'Đơn đã quá hạn hoàn 3 ngày làm việc.',
            ];
        }

        return [
            'customer' => [
                'id' => (int) $customer->local_ledger_person_id,
                'name' => (string) $customer->local_ledger_person_name,
                'phone' => (string) $customer->local_ledger_person_phone,
            ],
            'orders' => $items,
        ];
    }

    public static function prepare_sale($sale_ledger_id)
    {
        global $wpdb;

        $sale_ledger_id = (int) $sale_ledger_id;
        if ($sale_ledger_id <= 0) {
            return new WP_Error('invalid_sale', 'Đơn bán không hợp lệ.');
        }

        self::ensure_return_service_loaded();

        $prepared = null;
        TGS_POS_Return_Service::prepare($sale_ledger_id, $prepared);
        if (is_wp_error($prepared)) {
            return $prepared;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, created_at, local_ledger_total_amount
             FROM {$ledger_table}
             WHERE local_ledger_id = %d
             LIMIT 1",
            $sale_ledger_id
        ));

        $deadline = self::get_return_deadline_for_sale($sale->created_at ?? '');
        $prepared['sale_total'] = (float) ($sale->local_ledger_total_amount ?? 0);
        $prepared['created_at'] = (string) ($sale->created_at ?? '');
        $prepared['return_deadline'] = $deadline ? $deadline->format('Y-m-d H:i:s') : '';
        $prepared['return_deadline_label'] = $deadline ? $deadline->format('d/m/Y H:i') : '';

        /*
         * Phiếu liên quan để GỢI Ý cho nhân viên, không tự hoàn hộ:
         *   • Đang hoàn phiếu chính mà đơn có phiếu tách mã Z → nhắc hoàn cả quà
         *   • Đang hoàn phiếu mã Z → nhắc phiếu bán gốc
         * Hàng mã Z là mã độc lập của công ty, hoàn thiếu/hoàn thừa đều phải
         * giải trình, nên thà nhắc thừa còn hơn để sót.
         */
        $prepared['promo_split'] = self::find_related_sale_ticket($sale_ledger_id, 'child');
        $prepared['parent_sale'] = self::find_related_sale_ticket($sale_ledger_id, 'parent');

        return $prepared;
    }

    public static function commit_exchange(array $payload)
    {
        $sale_ledger_id = (int) ($payload['sale_ledger_id'] ?? 0);
        $export_ledger_id = (int) ($payload['export_ledger_id'] ?? 0);
        $return_items = is_array($payload['return_items'] ?? null) ? $payload['return_items'] : [];
        $reason = sanitize_textarea_field($payload['reason'] ?? '');
        $payment_method = sanitize_text_field($payload['payment_method'] ?? 'cash');
        $replacement_products = is_array($payload['replacement_products'] ?? null) ? $payload['replacement_products'] : [];
        $replacement_total = (float) round((float) ($payload['replacement_total'] ?? 0), 0);
        $replacement_sale_code = sanitize_text_field($payload['replacement_sale_code'] ?? '');
        $replacement_note = sanitize_textarea_field($payload['replacement_note'] ?? '');
        $customer_data = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $applied_promotions = is_array($payload['applied_promotions'] ?? null) ? $payload['applied_promotions'] : [];
        $split_payments = is_array($payload['split_payments'] ?? null) ? $payload['split_payments'] : [];

        if ($sale_ledger_id <= 0 || empty($return_items)) {
            return new WP_Error('invalid_payload', 'Thiếu dữ liệu hoàn hàng.');
        }

        self::ensure_return_service_loaded();

        $exchange_group_id = self::generate_exchange_group_id();
        $return_args = [
            'sale_ledger_id' => $sale_ledger_id,
            'export_ledger_id' => $export_ledger_id,
            'return_items' => $return_items,
            'reason' => $reason,
            'operator_id' => get_current_user_id(),
            'idempotency_key' => sanitize_text_field($payload['idempotency_key'] ?? $exchange_group_id),
            'payment_method' => $payment_method,
            'auto_complete' => true,
        ];

        $return_result = null;
        do_action_ref_array('tgs_pos_commit_return_order', [$return_args, &$return_result]);

        if (is_wp_error($return_result)) {
            return $return_result;
        }

        $return_ledger_id = (int) ($return_result['return_ledger_id'] ?? 0);
        self::update_ledger_meta($return_ledger_id, [
            'exchange_group_id' => $exchange_group_id,
            'exchange_mode' => empty($replacement_products) ? 'return_only' : 'return_and_exchange',
            // Hạ về 0 ngay khi tạo xong phiếu bán; còn 1 nghĩa là chưa tạo được
            'replacement_sale_pending' => empty($replacement_products) ? 0 : 1,
        ]);

        $response = [
            'exchange_group_id' => $exchange_group_id,
            'return_result' => $return_result,
            'replacement_result' => null,
            'partial_success' => 0,
        ];

        /*
         * ─── ĐƠN 0đ VẪN PHẢI TẠO PHIẾU BÁN ──────────────────────────────
         *
         * Ở đây từng chặn thêm `|| $replacement_total <= 0`. Nhưng hàng mã Z
         * LUÔN là 0đ — khách trả hàng có tiền rồi lấy một món quà 0đ là chuyện
         * bình thường. Con số 0 nói về TIỀN, không nói rằng không có hàng.
         *
         * Hậu quả của dòng chặn đó: phiếu hoàn được tạo, phiếu bán thì không,
         * mà `partial_success` vẫn là 0 nên POS tưởng xong xuôi và in bill cho
         * một phiếu chưa từng tồn tại. Hàng mã Z rời quầy mà kho không trừ.
         *
         * Chỉ còn chặn khi THẬT SỰ không có dòng hàng nào.
         */
        if (empty($replacement_products)) {
            return $response;
        }

        if (!class_exists('TGS_POS_Order_Handler')) {
            $file = TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-order-handler.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }

        if (!class_exists('TGS_POS_Order_Handler')) {
            $response['partial_success'] = 1;
            $response['replacement_error'] = 'Không tải được bộ xử lý tạo đơn đổi.';
            return $response;
        }

        $sale_code = $replacement_sale_code !== '' ? strtoupper($replacement_sale_code) : self::generate_sale_code();
        $payment_plan = self::build_payment_plan($payment_method, $replacement_total, $split_payments);
        $order_note = trim('Đổi hàng từ đơn ' . ($return_result['sale_code'] ?? ('#' . $sale_ledger_id)) . ($replacement_note !== '' ? ' | ' . $replacement_note : ''));

        $sale_args = [
            'sale_code' => $sale_code,
            'receipt_no' => $sale_code,
            'order_note' => $order_note,
            'customer_id' => (int) ($customer_data['id'] ?? 0),
            'customer_name' => sanitize_text_field($customer_data['name'] ?? 'Khách lẻ'),
            'customer_phone' => sanitize_text_field($customer_data['phone'] ?? ''),
            'customer_email' => sanitize_email($customer_data['email'] ?? ''),
            'customer_address' => sanitize_text_field($customer_data['address'] ?? ''),
            'tgs_person_id' => (int) ($customer_data['tgs_person_id'] ?? $customer_data['id'] ?? 0),
            'products_data' => $replacement_products,
            'total' => $replacement_total,
            'discount' => (float) round((float) ($payload['discount'] ?? 0), 0),
            'applied_promotions' => $applied_promotions,
            'payment_plan' => $payment_plan,
            'customer_cash_given' => (float) round((float) ($payload['customer_cash_given'] ?? $replacement_total), 0),
            'source_type' => self::ledger_source_pos(),
        ];

        $replacement_result = TGS_POS_Order_Handler::create_order($sale_args);
        if (is_wp_error($replacement_result)) {
            $response['partial_success'] = 1;
            $response['replacement_error'] = $replacement_result->get_error_message();
            self::update_ledger_meta($return_ledger_id, [
                'replacement_sale_pending' => 1,
                'replacement_sale_error' => $replacement_result->get_error_message(),
            ]);
            return $response;
        }

        $replacement_order_id = (int) ($replacement_result['order_id'] ?? 0);
        self::update_ledger_meta($return_ledger_id, [
            'replacement_sale_pending' => 0,
            'replacement_sale_id' => $replacement_order_id,
            'replacement_sale_code' => (string) ($replacement_result['sale_code'] ?? ''),
        ]);
        self::update_ledger_meta($replacement_order_id, [
            'exchange_group_id' => $exchange_group_id,
            'source_return_ledger_id' => $return_ledger_id,
            'source_return_code' => (string) ($return_result['return_code'] ?? ''),
            'source_sale_ledger_id' => $sale_ledger_id,
            'source_sale_code' => (string) ($return_result['sale_code'] ?? ''),
            'exchange_mode' => 'replacement_sale',
        ]);

        $response['replacement_result'] = $replacement_result;
        return $response;
    }

    /**
     * Phiếu bán liên quan: phiếu tách mã Z (child) hoặc phiếu gốc (parent).
     *
     * @return array|null
     */
    private static function find_related_sale_ticket($sale_ledger_id, $direction = 'child')
    {
        global $wpdb;

        $sale_ledger_id = (int) $sale_ledger_id;
        if ($sale_ledger_id <= 0) {
            return null;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;

        if ($direction === 'parent') {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT p.local_ledger_id, p.local_ledger_code, p.local_ledger_total_amount, p.created_at
                 FROM {$ledger_table} c
                 INNER JOIN {$ledger_table} p ON p.local_ledger_id = c.local_ledger_parent_id
                 WHERE c.local_ledger_id = %d
                   AND p.local_ledger_type = %d
                   AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
                 LIMIT 1",
                $sale_ledger_id,
                $type_sale_order
            ), ARRAY_A);
        } else {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount, created_at
                 FROM {$ledger_table}
                 WHERE local_ledger_parent_id = %d
                   AND local_ledger_type = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 ORDER BY local_ledger_id ASC
                 LIMIT 1",
                $sale_ledger_id,
                $type_sale_order
            ), ARRAY_A);
        }

        if (empty($row)) {
            return null;
        }

        return [
            'order_id' => (int) $row['local_ledger_id'],
            'sale_code' => (string) ($row['local_ledger_code'] ?? ''),
            'total' => (float) ($row['local_ledger_total_amount'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'relation' => $direction === 'parent' ? 'parent' : 'child',
        ];
    }
}
