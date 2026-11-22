<?php

/**
 * TGS POS AJAX Return Handler
 *
 * Xử lý AJAX hoàn hàng từ POS:
 *   - tgs_pos_prepare_return_order  : Lấy danh sách item còn được hoàn.
 *   - tgs_pos_commit_return_order   : Ghi phiếu hoàn + cộng tồn kho.
 *
 * Mọi logic nghiệp vụ (ledger, stock) đều nằm trong tgs_shop_management.
 * File này chỉ làm nhiệm vụ nhận POST, validate nonce/quyền, và chuyển sang hook.
 *
 * @package tgs_pos
 * @subpackage Functions\AJAX
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $tgs_pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($tgs_pos_global_products_file)) {
        require_once $tgs_pos_global_products_file;
    }
}

class TGS_POS_Ajax_Return
{
    private static function bootstrap_requested_blog_context()
    {
        if (!is_multisite()) {
            return;
        }

        $requested_blog_id = intval($_REQUEST['blog_id'] ?? 0);
        if ($requested_blog_id <= 0 || $requested_blog_id === get_current_blog_id()) {
            return;
        }

        if (TGS_POS_Site::details($requested_blog_id)) {
            TGS_POS_Site::switch_to($requested_blog_id);
        }
    }

    private static function current_user_can_access_pos()
    {
        if (class_exists('TGS_POS_Permission')) {
            return TGS_POS_Permission::current_user_can_use_pos();
        }

        return is_user_logged_in() && current_user_can('read');
    }

    private static function normalize_money_amount($amount)
    {
        return (float) round((float) $amount, 0);
    }

    private static function normalize_return_items_prices($items)
    {
        if (!is_array($items)) {
            return $items;
        }

        foreach ($items as &$item) {
            if (is_array($item) && array_key_exists('price', $item)) {
                $item['price'] = self::normalize_money_amount($item['price']);
            }
        }

        unset($item);

        return $items;
    }

    private static function get_sale_ledger_row($sale_ledger_id)
    {
        global $wpdb;

        $ledger_tbl = $wpdb->prefix . 'local_ledger';

        return $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, created_at
             FROM {$ledger_tbl}
             WHERE local_ledger_id = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $sale_ledger_id
        ));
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

    private static function validate_return_time_window($sale_ledger_id)
    {
        $sale = self::get_sale_ledger_row($sale_ledger_id);
        if (!$sale) {
            return new WP_Error('sale_not_found', 'Không tìm thấy đơn bán cần hoàn.');
        }

        $deadline = self::get_return_deadline_for_sale($sale->created_at ?? '');
        if (!$deadline) {
            return true;
        }

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $timezone);

        if ($now > $deadline) {
            $allowed_working_days = max(1, (int) apply_filters('tgs_pos_return_allowed_working_days', 3));
            return new WP_Error(
                'return_window_expired',
                sprintf(
                    'Đơn %s đã quá hạn hoàn hàng. Chỉ được hoàn trong vòng %d ngày làm việc, đến hết %s.',
                    (string) ($sale->local_ledger_code ?: ('#' . (int) $sale->local_ledger_id)),
                    $allowed_working_days,
                    $deadline->format('d/m/Y')
                )
            );
        }

        return true;
    }

    /**
     * Đăng ký AJAX hooks.
     */
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_prepare_return_order', [__CLASS__, 'prepare_return_order']);
        add_action('wp_ajax_tgs_pos_commit_return_order',  [__CLASS__, 'commit_return_order']);
        add_action('wp_ajax_tgs_pos_list_return_orders',    [__CLASS__, 'list_return_orders']);
        add_action('wp_ajax_tgs_pos_get_return_detail',     [__CLASS__, 'get_return_detail']);
    }

    // =========================================================================
    // PREPARE — Lấy danh sách item có thể hoàn
    // =========================================================================

    /**
     * AJAX: tgs_pos_prepare_return_order
     *
     * POST params:
     *   nonce          string   (tmd_pos_nonce)
     *   sale_ledger_id int      local_ledger_id của đơn bán gốc
     *
     * Response:
     *   {
     *     sale_ledger_id:   int,
     *     export_ledger_id: int,
     *     sale_code:        string,
     *     customer_id:      int,
     *     items: [
     *       {
     *         source_item_id:        int,
     *         local_product_name_id: int,
     *         product_name:          string,
     *         product_sku:           string,
     *         price:                 float,
     *         sold_qty:              float,
     *         returned_qty:          float,
     *         remaining_qty:         float,
     *         is_tracking:           int,
     *         list_product_lots:     int[],
     *         exp_date:              string|null,
     *       }, ...
     *     ]
     *   }
     */
    public static function prepare_return_order()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        // Mở modal "Hoàn hàng (không đổi trả)": chức vụ Nhân viên bị chặn ngay
        // lúc bấm nút (luồng kết hợp đổi trả gửi mode=offset, không chặn).
        if (($_POST['mode'] ?? '') === 'plain' && class_exists('TGS_POS_Return_Permission')) {
            TGS_POS_Return_Permission::guard_ajax();
        }

        $sale_ledger_id = intval($_POST['sale_ledger_id'] ?? 0);

        if ($sale_ledger_id <= 0) {
            wp_send_json_error(['message' => 'sale_ledger_id không hợp lệ.'], 400);
        }

        $window_check = self::validate_return_time_window($sale_ledger_id);
        if (is_wp_error($window_check)) {
            wp_send_json_error(['message' => $window_check->get_error_message()], 400);
        }

        // Đảm bảo class handler của shop management đã load
        self::ensure_return_api_loaded();

        if (!has_action('tgs_pos_prepare_return_order')) {
            wp_send_json_error(['message' => 'Plugin TGS Shop Management chưa sẵn sàng (hook prepare_return_order chưa đăng ký).'], 500);
        }

        $result = null;
        do_action_ref_array('tgs_pos_prepare_return_order', [$sale_ledger_id, &$result]);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        if (!is_array($result)) {
            wp_send_json_error(['message' => 'Không thể lấy thông tin đơn hoàn.'], 500);
        }

        if (isset($result['items'])) {
            $result['items'] = self::normalize_return_items_prices($result['items']);
        }

        /*
         * Phiếu liên quan để NHẮC nhân viên, không tự hoàn hộ:
         *   • Đang hoàn phiếu chính mà đơn có phiếu tách mã Z → nhắc hoàn cả quà
         *   • Đang hoàn phiếu mã Z → nhắc phiếu bán gốc
         * Hàng mã Z là mã riêng của công ty, hoàn sót là phải giải trình.
         */
        $result['promo_split'] = self::find_related_sale_ticket($sale_ledger_id, 'child');
        $result['parent_sale'] = self::find_related_sale_ticket($sale_ledger_id, 'parent');

        wp_send_json_success($result);
    }

    // =========================================================================
    // COMMIT — Ghi phiếu hoàn
    // =========================================================================

    /**
     * AJAX: tgs_pos_commit_return_order
     *
     * POST params:
     *   nonce             string   (tmd_pos_nonce)
     *   sale_ledger_id    int      local_ledger_id của đơn bán gốc
     *   export_ledger_id  int      local_ledger_id của phiếu xuất gốc (optional, tự tra nếu thiếu)
     *   return_items      JSON     Mảng dòng hoàn:
     *     [
     *       {
     *         source_item_id:        int,
     *         local_product_name_id: int,
     *         return_qty:            float,
     *         price:                 float,
     *         is_tracking:           int,       // 1 hoặc 0
     *         lot_ids_to_return:     int[],     // Chỉ khi is_tracking=1
     *         exp_date:              string,    // optional
     *       }, ...
     *     ]
     *   reason            string   Lý do hoàn hàng
     *   idempotency_key   string   Key chống double-submit (do frontend tạo, giữ nguyên khi retry)
     *
     * Response:
     *   {
     *     return_ledger_id:    int,
     *     return_code:         string,
     *     sale_code:           string,
     *     total_return_amount: float,
     *     created_item_ids:    int[],
     *     message:             string,
     *   }
     */
    public static function commit_return_order()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        // Endpoint này CHỈ phục vụ "Hoàn hàng (không đổi trả)" → chức vụ
        // Nhân viên không được ghi phiếu hoàn (includes/class-tgs-pos-return-permission.php).
        if (class_exists('TGS_POS_Return_Permission')) {
            TGS_POS_Return_Permission::guard_ajax();
        }

        $sale_ledger_id    = intval($_POST['sale_ledger_id']    ?? 0);
        $export_ledger_id  = intval($_POST['export_ledger_id']  ?? 0);
        $return_items_raw  = stripslashes($_POST['return_items'] ?? '[]');
        $reason            = sanitize_textarea_field($_POST['reason']           ?? '');
        $idempotency_key   = sanitize_text_field($_POST['idempotency_key']      ?? '');
        $payment_method    = sanitize_text_field($_POST['payment_method']       ?? 'cash');

        if ($sale_ledger_id <= 0) {
            wp_send_json_error(['message' => 'sale_ledger_id không hợp lệ.'], 400);
        }

        $window_check = self::validate_return_time_window($sale_ledger_id);
        if (is_wp_error($window_check)) {
            wp_send_json_error(['message' => $window_check->get_error_message()], 400);
        }

        $return_items = json_decode($return_items_raw, true);
        if (!is_array($return_items) || empty($return_items)) {
            wp_send_json_error(['message' => 'Danh sách dòng hoàn không hợp lệ hoặc rỗng.'], 400);
        }

        // Sanitize từng dòng hoàn
        $sanitized_items = [];
        foreach ($return_items as $ri) {
            $source_item_id = intval($ri['source_item_id'] ?? 0);
            $product_id     = intval($ri['local_product_name_id'] ?? 0);
            $return_qty     = floatval($ri['return_qty'] ?? 0);
            $price          = floatval($ri['price'] ?? 0);
            $is_tracking    = intval($ri['is_tracking'] ?? 1);
            $exp_date       = !empty($ri['exp_date']) ? sanitize_text_field($ri['exp_date']) : null;

            // Sanitize lot IDs: chỉ cho phép integer
            $lot_ids_raw = is_array($ri['lot_ids_to_return'] ?? null) ? $ri['lot_ids_to_return'] : [];
            $lot_ids     = array_values(array_filter(array_map('intval', $lot_ids_raw)));

            if ($source_item_id <= 0 || $return_qty <= 0) {
                continue; // Bỏ qua dòng không hợp lệ
            }

            // Validation: tracking phải có lot_ids
            if ($is_tracking === 1 && empty($lot_ids)) {
                wp_send_json_error([
                    'message' => "Dòng hàng #{$source_item_id} có is_tracking=1 nhưng không có lot_ids_to_return.",
                ], 400);
            }

            // Validation: số lượng lot phải khớp return_qty khi tracking
            if ($is_tracking === 1 && count($lot_ids) !== intval($return_qty)) {
                wp_send_json_error([
                    'message' => "Dòng hàng #{$source_item_id}: số lot (" . count($lot_ids) . ") không khớp với return_qty ({$return_qty}).",
                ], 400);
            }

            $sanitized_items[] = [
                'source_item_id'        => $source_item_id,
                'local_product_name_id' => $product_id,
                'return_qty'            => $return_qty,
                'price'                 => self::normalize_money_amount($price),
                'is_tracking'           => $is_tracking,
                'lot_ids_to_return'     => $lot_ids,
                'exp_date'              => $exp_date,
            ];
        }

        if (empty($sanitized_items)) {
            wp_send_json_error(['message' => 'Không có dòng hoàn hợp lệ sau khi validate.'], 400);
        }

        // Đảm bảo class handler của shop management đã load
        self::ensure_return_api_loaded();

        if (!has_action('tgs_pos_commit_return_order')) {
            wp_send_json_error(['message' => 'Plugin TGS Shop Management chưa sẵn sàng (hook commit_return_order chưa đăng ký).'], 500);
        }

        $args = [
            'sale_ledger_id'   => $sale_ledger_id,
            'export_ledger_id' => $export_ledger_id,
            'return_items'     => $sanitized_items,
            'reason'           => $reason,
            'operator_id'      => get_current_user_id(),
            'idempotency_key'  => $idempotency_key,
            'payment_method'   => $payment_method,
            'auto_complete'    => true, // POS return: hoàn thành luôn, không cần duyệt thủ công
        ];

        $result = null;
        do_action_ref_array('tgs_pos_commit_return_order', [$args, &$result]);

        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        if (!is_array($result)) {
            wp_send_json_error(['message' => 'Lỗi không xác định khi tạo phiếu hoàn.'], 500);
        }

        if (class_exists('TGS_POS_Ajax_Order')) {
            TGS_POS_Ajax_Order::invalidate_dashboard_cache();
        }

        /*
         * ─── GHI NHẬT KÝ + BẮN ZALO (plugin tgs_audit_log, nếu có) ─────────
         *
         * CHỈ luồng "Hoàn hàng (không đổi trả)" — trả hàng, trả tiền khách,
         * kết thúc. Hay dùng khi đơn xuất bán kèm quà tặng có tiền (đã lên
         * thuế) rồi hoàn lại cho khách. Luồng "kết hợp đổi trả" KHÔNG đi qua
         * handler này (nó gọi thẳng do_action từ commit_pos_sale) nên không
         * dính log ở đây — đúng yêu cầu chưa đụng tới luồng đó.
         *
         * Bỏ qua idempotent replay (double-submit) để không log/bắn Zalo 2 lần.
         */
        if (class_exists('TGS_Audit_Log') && empty($result['idempotent_replay'])) {
            self::record_plain_return_audit($result, [
                'sale_ledger_id' => $sale_ledger_id,
                'reason'         => $reason,
                'payment_method' => $payment_method,
                'line_count'     => count($sanitized_items),
            ]);
        }

        wp_send_json_success($result);
    }

    /**
     * Dựng và ghi bản ghi nhật ký cho một lần "Hoàn hàng (không đổi trả)".
     *
     * Người thao tác (nhân viên hoàn) do TGS_Audit_Log::record() tự lấy từ
     * wp_get_current_user(). Ghi chú phiếu hoàn ($reason) đưa thẳng vào tóm
     * tắt để hiện luôn trong tin Zalo.
     */
    private static function record_plain_return_audit(array $result, array $ctx)
    {
        global $wpdb;

        $shop_blog_id = get_current_blog_id();
        $shop_code = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT tgs_site_code FROM {$wpdb->base_prefix}blogs WHERE blog_id = %d",
            $shop_blog_id
        ));

        $sale_code   = (string) ($result['sale_code'] ?? '');
        $return_code = (string) ($result['return_code'] ?? '');
        $return_id   = (int) ($result['return_ledger_id'] ?? 0);
        $amount      = round((float) ($result['total_return_amount'] ?? 0));
        $reason      = trim((string) ($ctx['reason'] ?? ''));

        $method_map = ['cash' => 'Tiền mặt', 'bank_transfer' => 'QR VTB CT', 'card' => 'Thẻ'];
        $method_label = $method_map[$ctx['payment_method'] ?? 'cash'] ?? (string) ($ctx['payment_method'] ?? 'Tiền mặt');

        $summary = sprintf(
            'Hoàn hàng (không đổi trả) phiếu %s → phiếu hoàn %s · %d dòng · trả khách %sđ (%s)%s',
            $sale_code !== '' ? $sale_code : ('#' . (int) $ctx['sale_ledger_id']),
            $return_code !== '' ? $return_code : ('#' . $return_id),
            (int) ($ctx['line_count'] ?? 0),
            number_format($amount, 0, ',', '.'),
            $method_label,
            $reason !== '' ? ' · Ghi chú: ' . $reason : ''
        );

        TGS_Audit_Log::record([
            'channel'      => 'pos_order',
            'action'       => 'return_created',
            'action_label' => 'Hoàn hàng (không đổi trả)',
            'severity'     => 'sensitive',
            'site'         => [
                'blog_id' => $shop_blog_id,
                'code'    => $shop_code,
                'name'    => get_bloginfo('name'),
            ],
            'target' => [
                'type' => 'phieu_hoan',
                'id'   => $return_id,
                'code' => $return_code,
                'shop' => $shop_code,
            ],
            'summary' => $summary,
            'changes' => [
                'sale_code'      => $sale_code,
                'return_code'    => $return_code,
                'refund_amount'  => $amount,
                'payment_method' => $method_label,
                'line_count'     => (int) ($ctx['line_count'] ?? 0),
                'note'           => $reason,
            ],
        ]);
    }

    // =========================================================================
    // LIST — Danh sách phiếu hoàn hàng
    // =========================================================================

    public static function list_return_orders()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        global $wpdb;
        $blog_id    = get_current_blog_id();
        $ledger_tbl = $wpdb->prefix . 'local_ledger';
        $person_tbl = $wpdb->prefix . 'local_ledger_person';
        $return_type = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;

        $page = max(1, intval($_POST['page'] ?? 1));
        $per_page = 50;
        $offset = ($page - 1) * $per_page;
        $where = [
            'l.local_ledger_type = %d',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
        ];
        $args = [$return_type];
        $start_date = sanitize_text_field(wp_unslash($_POST['start_date'] ?? ''));
        $end_date = sanitize_text_field(wp_unslash($_POST['end_date'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date)) {
            $where[] = 'DATE(l.created_at) >= %s';
            $args[] = $start_date;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
            $where[] = 'DATE(l.created_at) <= %s';
            $args[] = $end_date;
        }
        $column_filters = json_decode(wp_unslash($_POST['column_filters'] ?? '{}'), true);
        $column_filters = is_array($column_filters) ? $column_filters : [];
        $text_columns = [
            'code' => 'l.local_ledger_code',
            'sale_code' => 'parent.local_ledger_code',
            'customer' => 'p.local_ledger_person_name',
            'phone' => 'p.local_ledger_person_phone',
            'reason' => 'l.local_ledger_note',
        ];
        foreach ($text_columns as $key => $column) {
            $value = sanitize_text_field($column_filters[$key] ?? '');
            if ($value !== '') {
                $where[] = "COALESCE({$column}, '') LIKE %s";
                $args[] = '%' . $wpdb->esc_like($value) . '%';
            }
        }
        foreach (['total' => 'l.local_ledger_total_amount', 'items' => 'item_count'] as $key => $column) {
            $raw_value = trim((string) ($column_filters[$key] ?? ''));
            $value = preg_replace('/\D+/', '', $raw_value);
            if ($value !== '') {
                if ($key === 'items') {
                    $where[] = "CAST((SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger_item ri WHERE ri.local_ledger_id = l.local_ledger_id AND (ri.is_deleted = 0 OR ri.is_deleted IS NULL)) AS CHAR) LIKE %s";
                } else {
                    $where[] = "CAST({$column} AS CHAR) LIKE %s";
                }
                $args[] = '%' . $wpdb->esc_like($value) . '%';
            } elseif ($raw_value !== '') {
                $where[] = '1 = 0';
            }
        }
        $created_filter = sanitize_text_field($column_filters['created'] ?? '');
        if ($created_filter !== '') {
            if (preg_match('/^(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?$/', $created_filter, $date_match)) {
                $created_filter = !empty($date_match[3])
                    ? sprintf('%04d-%02d-%02d', $date_match[3], $date_match[2], $date_match[1])
                    : sprintf('-%02d-%02d', $date_match[2], $date_match[1]);
            }
            $where[] = 'CAST(l.created_at AS CHAR) LIKE %s';
            $args[] = '%' . $wpdb->esc_like($created_filter) . '%';
        }
        $where_sql = implode(' AND ', $where);
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$ledger_tbl} l
             LEFT JOIN {$person_tbl} p ON l.local_ledger_person_id = p.local_ledger_person_id
             LEFT JOIN {$ledger_tbl} parent ON l.local_ledger_parent_id = parent.local_ledger_id
             WHERE {$where_sql}",
            $args
        ));

        $query_args = array_merge($args, [$per_page, $offset]);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_title,
                    l.local_ledger_total_amount, l.local_ledger_note, l.created_at,
                    l.local_ledger_parent_id, l.local_ledger_person_id, l.user_id,
                    p.local_ledger_person_name AS customer_name,
                    p.local_ledger_person_phone AS customer_phone,
                    parent.local_ledger_code AS sale_code,
                    (SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger_item ri
                     WHERE ri.local_ledger_id = l.local_ledger_id
                       AND (ri.is_deleted = 0 OR ri.is_deleted IS NULL)) AS item_count
               FROM {$ledger_tbl} l
               LEFT JOIN {$person_tbl} p ON l.local_ledger_person_id = p.local_ledger_person_id
               LEFT JOIN {$ledger_tbl} parent ON l.local_ledger_parent_id = parent.local_ledger_id
              WHERE {$where_sql}
              ORDER BY l.local_ledger_id DESC
              LIMIT %d OFFSET %d",
            $query_args
        ));

        $items = [];
        foreach ($rows as $r) {
            // Lấy tên thu ngân
            $cashier_name = '';
            if (!empty($r->user_id)) {
                $user = get_userdata(intval($r->user_id));
                $cashier_name = $user ? ($user->display_name ?: $user->user_login) : '';
            }

            $items[] = [
                'id'               => intval($r->local_ledger_id),
                'code'             => (string) $r->local_ledger_code,
                'title'            => (string) $r->local_ledger_title,
                'total_amount'     => floatval($r->local_ledger_total_amount),
                'reason'           => (string) $r->local_ledger_note,
                'created_at'       => (string) $r->created_at,
                'sale_ledger_id'   => intval($r->local_ledger_parent_id),
                'sale_code'        => (string) ($r->sale_code ?? ''),
                'customer_name'    => (string) ($r->customer_name ?: 'Khách lẻ'),
                'customer_phone'   => (string) ($r->customer_phone ?: ''),
                'cashier_name'     => $cashier_name,
                'item_count'       => (int) ($r->item_count ?? 0),
            ];
        }

        wp_send_json_success([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $per_page,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $per_page)),
            ],
        ]);
    }

    // =========================================================================
    // DETAIL — Chi tiết phiếu hoàn
    // =========================================================================

    public static function get_return_detail()
    {
        self::bootstrap_requested_blog_context();
        check_ajax_referer('tmd_pos_nonce', 'nonce');
        if (!self::current_user_can_access_pos()) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.'], 403);
        }

        $return_id = intval($_POST['return_id'] ?? 0);
        if ($return_id <= 0) {
            wp_send_json_error(['message' => 'return_id không hợp lệ.'], 400);
        }

        global $wpdb;
        $ledger_tbl    = $wpdb->prefix . 'local_ledger';
        $item_tbl      = $wpdb->prefix . 'local_ledger_item';
        $person_tbl    = $wpdb->prefix . 'local_ledger_person';

        $header = $wpdb->get_row($wpdb->prepare(
            "SELECT l.*, p.local_ledger_person_name AS customer_name,
                    p.local_ledger_person_phone AS customer_phone
               FROM {$ledger_tbl} l
               LEFT JOIN {$person_tbl} p ON l.local_ledger_person_id = p.local_ledger_person_id
              WHERE l.local_ledger_id = %d
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)",
            $return_id
        ));

        if (!$header) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu hoàn.'], 404);
        }

        // Mã đơn bán gốc
        $sale_code = '';
        if (!empty($header->local_ledger_parent_id)) {
            $sale_code = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_code FROM {$ledger_tbl}
                  WHERE local_ledger_id = %d",
                intval($header->local_ledger_parent_id)
            )) ?: '';
        }

        // Tên thu ngân
        $cashier_name = '';
        if (!empty($header->user_id)) {
            $user = get_userdata(intval($header->user_id));
            $cashier_name = $user ? ($user->display_name ?: $user->user_login) : '';
        }

        // Items
        $item_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT li.*
               FROM {$item_tbl} li
              WHERE li.local_ledger_id = %d
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
              ORDER BY li.local_ledger_item_id ASC",
            $return_id
        ));

        $items = [];
        foreach ($item_rows as $it) {
            $qty = floatval($it->quantity);
            if (!class_exists('TGS_POS_Money')) {
                $money_file = TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-money.php';
                if (file_exists($money_file)) {
                    require_once $money_file;
                }
            }

            $item_meta = [];
            if (!empty($it->local_ledger_item_meta)) {
                $decoded_meta = json_decode((string) $it->local_ledger_item_meta, true);
                $item_meta = is_array($decoded_meta) ? $decoded_meta : [];
            }

            $price_before_tax = floatval($it->price);
            $money_line = class_exists('TGS_POS_Money') ? TGS_POS_Money::from_item($it) : [];
            $line_total_after_tax = floatval($money_line['thanh_tien'] ?? 0);
            $unit_price_after_tax = $qty > 0 ? $line_total_after_tax / $qty : 0;

            $meta_unit_price_after_tax = floatval($item_meta['unit_price_after_tax'] ?? $item_meta['price_after_tax'] ?? 0);
            if ($meta_unit_price_after_tax > 0) {
                $unit_price_after_tax = $meta_unit_price_after_tax;
                $line_total_after_tax = $unit_price_after_tax * $qty;
            }
            $unit_ratio = max(1.0, floatval($it->local_ledger_item_unit_ratio ?? ($item_meta['unit_ratio'] ?? 1)));
            $unit_name = trim((string) ($it->local_ledger_item_unit_name ?? ($item_meta['unit_name'] ?? $item_meta['unit'] ?? '')));
            $display_qty = floatval($it->local_ledger_item_unit_quantity ?? ($item_meta['unit_quantity'] ?? 0));
            if ($display_qty <= 0) {
                $display_qty = $unit_ratio > 0 ? $qty / $unit_ratio : $qty;
            }
            $display_unit_price_after_tax = $display_qty > 0
                ? $line_total_after_tax / $display_qty
                : $unit_price_after_tax * $unit_ratio;

            $product = null;
            $sku = trim((string) ($it->local_product_sku ?? ''));
            if (class_exists('TGS_POS_Global_Products')) {
                if ($sku !== '') {
                    $product = TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id());
                }
                if (!$product) {
                    $product_id = intval($it->global_product_name_id ?? $it->local_product_name_id ?? 0);
                    if ($product_id > 0) {
                        $product = TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id());
                    }
                }
            }

            $product_name = is_array($product)
                ? trim((string) ($product['global_product_name'] ?? ''))
                : '';
            $product_sku = is_array($product)
                ? trim((string) ($product['global_product_sku'] ?? $sku))
                : $sku;

            $items[] = [
                'item_id'     => intval($it->local_ledger_item_id),
                'product_name' => $product_name !== '' ? $product_name : 'Sản phẩm',
                'product_sku'  => $product_sku,
                'quantity'    => $qty,
                'display_quantity' => $display_qty,
                'unit_quantity' => $display_qty,
                'unit_ratio' => $unit_ratio,
                'unit_name' => $unit_name,
                'price'       => $price_before_tax,
                'unit_price_after_tax' => $unit_price_after_tax,
                'display_unit_price_after_tax' => $display_unit_price_after_tax,
                'line_total_after_tax' => $line_total_after_tax,
                'is_tracking' => intval($it->is_tracking ?? 1),
            ];
        }

        wp_send_json_success([
            'header' => [
                'id'             => intval($header->local_ledger_id),
                'code'           => (string) $header->local_ledger_code,
                'title'          => (string) $header->local_ledger_title,
                'total_amount'   => floatval($header->local_ledger_total_amount),
                'reason'         => (string) $header->local_ledger_note,
                'created_at'     => (string) $header->created_at,
                'sale_ledger_id' => intval($header->local_ledger_parent_id),
                'sale_code'      => $sale_code,
                'customer_name'  => (string) ($header->customer_name ?: 'Khách lẻ'),
                'customer_phone' => (string) ($header->customer_phone ?: ''),
                'cashier_name'   => $cashier_name,
                'item_count'     => count($items),
            ],
            'items' => $items,
        ]);
    }

    // =========================================================================
    // HELPER
    // =========================================================================

    /**
     * Load service hoàn hàng nội bộ của POS và ưu tiên hook của POS.
     */
    private static function ensure_return_api_loaded()
    {
        if (!class_exists('TGS_POS_Return_Service')) {
            $file = TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-service.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }

        if (class_exists('TGS_POS_Return_Service')) {
            TGS_POS_Return_Service::register_hooks();
            return;
        }

        $fallback_file = WP_PLUGIN_DIR . '/tgs_shop_management/functions/api/class-tgs-api-return.php';
        if (file_exists($fallback_file)) {
            require_once $fallback_file;
        }
    }

    /**
     * Phiếu bán liên quan: phiếu tách mã Z (child) hoặc phiếu gốc (parent).
     *
     * @return array|null
     */
    private static function find_related_sale_ticket($sale_ledger_id, $direction = 'child')
    {
        global $wpdb;

        $sale_ledger_id = intval($sale_ledger_id);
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
            'order_id' => intval($row['local_ledger_id']),
            'sale_code' => (string) ($row['local_ledger_code'] ?? ''),
            'total' => floatval($row['local_ledger_total_amount'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'relation' => $direction === 'parent' ? 'parent' : 'child',
        ];
    }
}

// Khởi động AJAX hooks
TGS_POS_Ajax_Return::init();
