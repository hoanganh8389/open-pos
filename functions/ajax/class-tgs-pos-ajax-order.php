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

if (!class_exists('TGS_POS_Global_Products')) {
    $pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($pos_global_products_file)) {
        require_once $pos_global_products_file;
    }
}

if (!class_exists('TGS_POS_Order_Handler')) {
    $order_handler_file = dirname(__DIR__) . '/class-tgs-pos-order-handler.php';
    if (file_exists($order_handler_file)) {
        require_once $order_handler_file;
    }
}

class TGS_POS_Ajax_Order
{
    private const DASHBOARD_CACHE_VERSION_OPTION = 'tgs_pos_dashboard_cache_version';

    /**
     * Cache stats uses this token in its key, so old entries are bypassed as
     * soon as a sale, payment, or return changes dashboard data. 
     */
    public static function get_dashboard_cache_version()
    {
        $version = get_option(self::DASHBOARD_CACHE_VERSION_OPTION, '1');

        return is_scalar($version) && $version !== '' ? (string) $version : '1';
    }

    public static function invalidate_dashboard_cache()
    {
        $version = sprintf('%.6F-%s', microtime(true), wp_generate_uuid4());
        update_option(self::DASHBOARD_CACHE_VERSION_OPTION, $version, false);

        return $version;
    }

    private static function normalize_money_amount($amount)
    {
        return (float) round((float) $amount, 0);
    }

    /**
     * GATE KHÓA SỔ cho thao tác TRÊN 1 PHIẾU đã tạo (thu thêm, sửa HTTT...). Phiếu tạo
     * trước-hoặc-bằng mốc khóa sổ của website -> trả LỜI NHẮN sạch (không lộ SQL); '' nếu OK.
     * Class chưa nạp / không rõ giờ tạo -> cho qua.
     */
    private static function book_close_block_order($order_id)
    {
        $order_id = (int) $order_id;
        if (!class_exists('TGS_Book_Close') || $order_id <= 0) {
            return '';
        }
        global $wpdb;
        $created = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT created_at FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id=%d",
            $order_id
        ));
        return TGS_Book_Close::is_locked($created) ? TGS_Book_Close::locked_message() : '';
    }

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
    }

    /**
     * Initialize hooks
     */
    public static function init()
    {
        // Lưu đơn hàng từ POS
        add_action('wp_ajax_tgs_pos_save_order', [__CLASS__, 'save_order']);

        // Tìm kiếm khách hàng
        add_action('wp_ajax_tgs_pos_search_customer', [__CLASS__, 'search_customer']);

        // Lưu khách hàng mới
        add_action('wp_ajax_tgs_pos_save_customer', [__CLASS__, 'save_customer']);

        // Đánh dấu đã in hóa đơn
        add_action('wp_ajax_tgs_pos_mark_order_printed', [__CLASS__, 'mark_order_printed']);

        // Lịch sử thanh toán của một đơn + thu thêm phần còn thiếu
        add_action('wp_ajax_tgs_pos_get_order_payments', [__CLASS__, 'get_order_payments']);
        add_action('wp_ajax_tgs_pos_create_order_payment_qr', [__CLASS__, 'create_order_payment_qr']);
        add_action('wp_ajax_tgs_pos_add_order_payment', [__CLASS__, 'add_order_payment']);
        add_action('wp_ajax_tgs_pos_add_order_payment_multi', [__CLASS__, 'add_order_payment_multi']);

        // Danh sách đơn POS gần đây
        add_action('wp_ajax_tgs_pos_list_orders', [__CLASS__, 'list_orders']);

        // Dashboard thống kê POS
        add_action('wp_ajax_tgs_pos_get_dashboard_stats', [__CLASS__, 'dashboard_stats']);
        add_action('wp_ajax_tgs_pos_get_dashboard_version', [__CLASS__, 'dashboard_version']);

        // Xuất danh sách đơn POS theo bộ lọc hiện tại
        add_action('wp_ajax_tgs_pos_export_orders', [__CLASS__, 'export_orders']);

        // Chi tiết đơn hàng
        add_action('wp_ajax_tgs_pos_get_order_detail', [__CLASS__, 'get_order_detail']);

        // Bổ sung / sửa ghi chú tổng của phiếu bán đã lên đơn
        add_action('wp_ajax_tgs_pos_update_order_note', [__CLASS__, 'update_order_note']);

        // Lưu cài đặt hóa đơn
        add_action('wp_ajax_tgs_pos_save_receipt_settings', [__CLASS__, 'save_receipt_settings']);
        add_action('wp_ajax_tgs_pos_save_theme_color', [__CLASS__, 'save_theme_color']);

        // Lấy danh mục đã chọn
        add_action('wp_ajax_tgs_pos_get_selected_categories', [__CLASS__, 'get_selected_categories']);

        // WooCommerce payment gateways
        add_action('wp_ajax_tgs_pos_get_payment_gateways', [__CLASS__, 'get_payment_gateways']);
        add_action('wp_ajax_tgs_pos_get_next_sale_code', [__CLASS__, 'get_next_sale_code']);
        add_action('wp_ajax_tgs_pos_check_payment_status', [__CLASS__, 'check_payment_status']);
        // "Tạo mã mới" khi mã QR động đã hết hạn 5 phút
        add_action('wp_ajax_tgs_pos_regenerate_payment_qr', [__CLASS__, 'regenerate_payment_qr']);

        // Promotion/Discount handlers
        add_action('wp_ajax_tgs_pos_check_promotions', [__CLASS__, 'check_promotions']);
        add_action('wp_ajax_tgs_pos_apply_coupon', [__CLASS__, 'apply_coupon']);

        // Points redemption handlers
        add_action('wp_ajax_tgs_pos_get_customer_points', [__CLASS__, 'get_customer_points']);

        // Customer orders history
        add_action('wp_ajax_tgs_pos_get_customer_orders', [__CLASS__, 'get_customer_orders']);
        add_action('wp_ajax_tgs_pos_get_today_customers', [__CLASS__, 'get_today_customers']);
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
        $total = self::normalize_money_amount($_POST['total'] ?? 0);
        $payment_method = sanitize_text_field($_POST['payment_method'] ?? 'cash');
        $cash = self::normalize_money_amount($_POST['cash'] ?? 0);
        $change = self::normalize_money_amount($_POST['change'] ?? 0);
        $customer_cash_given = self::normalize_money_amount($_POST['customer_cash_given'] ?? 0);
        // Tiền trả lại khách do nhân viên chốt ở modal thu tiền
        $customer_cash_change = self::normalize_money_amount($_POST['customer_cash_change'] ?? 0);
        $receipt_no = sanitize_text_field($_POST['receipt_no'] ?? '');
        $order_note = sanitize_textarea_field($_POST['order_note'] ?? '');
        $customer_id = sanitize_text_field($_POST['customer_id'] ?? '');
        $customer_phone = sanitize_text_field($_POST['customer_phone'] ?? '');
        $customer_name = sanitize_text_field($_POST['customer_name'] ?? '');
        $customer_email = sanitize_email($_POST['customer_email'] ?? '');
        $customer_address = sanitize_text_field($_POST['customer_address'] ?? '');
        $customer_tax_code = sanitize_text_field($_POST['customer_tax_code'] ?? '');
        $tgs_person_id = intval($_POST['tgs_person_id'] ?? 0);
        $delivery_method = sanitize_text_field($_POST['delivery_method'] ?? 'Tại chỗ');
        /*
         * NGUỒN BÁN — thay ô "Hình thức GH" ở giao diện.
         *
         * Chuẩn hoá NGAY TẠI CỬA: giá trị lạ (bản POS cũ trên máy chưa tải lại
         * còn gửi delivery_method, hoặc ai đó sửa tay qua devtool) bị quy về mặc
         * định. Cột này sinh ra để lọc và đối chiếu — lẫn vài giá trị rác là báo
         * cáo sai mà không ai biết.
         */
        $sale_source = class_exists('TGS_POS_Sale_Source')
            ? TGS_POS_Sale_Source::sanitize($_POST['sale_source'] ?? '')
            : sanitize_text_field((string) ($_POST['sale_source'] ?? ''));

        // LÝ DO XUẤT — cùng lý do tồn tại và cách chuẩn hoá với Nguồn bán ở trên.
        $export_reason = class_exists('TGS_POS_Export_Reason')
            ? TGS_POS_Export_Reason::sanitize($_POST['export_reason'] ?? '')
            : sanitize_text_field((string) ($_POST['export_reason'] ?? ''));

        // Promotion/Discount data
        $discount = self::normalize_money_amount($_POST['discount'] ?? 0);
        $discount_type = sanitize_text_field($_POST['discount_type'] ?? 'amount');
        $applied_promotions = json_decode(stripslashes($_POST['applied_promotions'] ?? '[]'), true);
        $gift_products = json_decode(stripslashes($_POST['gift_products'] ?? '[]'), true);
        $gift_product_lots = json_decode(stripslashes($_POST['gift_product_lots'] ?? '{}'), true);

        $applied_promotions = is_array($applied_promotions) ? $applied_promotions : [];
        $gift_products = is_array($gift_products) ? $gift_products : [];
        // Points redemption data
        $points_used = intval($_POST['points_used'] ?? 0);
        $selected_rewards = json_decode(stripslashes($_POST['selected_rewards'] ?? '[]'), true);
        $split_payments = json_decode(stripslashes($_POST['split_payments'] ?? '[]'), true);
        $checkout_token = self::normalize_checkout_token($_POST['checkout_token'] ?? '');

        /*
         * ─── GHI PHIẾU — THU TIỀN SAU (bán nợ) ──────────────────────────────
         *
         * Nút "Ghi (thu sau)" ở khu thanh toán: đơn vẫn tạo như thường, NHƯNG
         * KHÔNG sinh phiếu thu nào (coi như bán nợ). Thu tiền của khách sau qua
         * "Lịch sử thanh toán → thu thêm". Dùng
         * cho lúc lỗi/khách chưa trả. Bắn Zalo cảnh báo sau khi tạo xong.
         */
        $credit_sale = !empty($_POST['credit_sale']);

        /*
         * ─── HOÀN HÀNG KẾT HỢP ĐỔI TRẢ ───────────────────────────────────────
         *
         * Đơn này còn kèm một phiếu hoàn CHƯA TỒN TẠI (tạo ở commit_pos_sale(),
         * xem đó). $products_data ở đây là hàng của PHIẾU BÁN MỚI — vẫn đi hết
         * đường thẩm định thuế/giá bình thường bên dưới, không có gì khác biệt
         * cho tới payment plan.
         */
        $pending_exchange_raw = json_decode(stripslashes($_POST['pending_exchange'] ?? ''), true);
        $pending_exchange = (is_array($pending_exchange_raw)
            && !empty($pending_exchange_raw['sale_ledger_id'])
            && !empty($pending_exchange_raw['return_items']))
            ? [
                'sale_ledger_id' => intval($pending_exchange_raw['sale_ledger_id']),
                'export_ledger_id' => intval($pending_exchange_raw['export_ledger_id'] ?? 0),
                'return_items' => is_array($pending_exchange_raw['return_items']) ? $pending_exchange_raw['return_items'] : [],
                'reason' => sanitize_textarea_field((string) ($pending_exchange_raw['reason'] ?? '')),
                // Chỉ để ĐỊNH KÍCH THƯỚC mã QR/Đa HTTT cho phần chênh trước khi
                // phiếu hoàn thật tồn tại — số ghi sổ cuối cùng luôn lấy từ
                // chính phiếu hoàn (xem apply_exchange_netting_leg()).
                'quoted_refund' => self::normalize_money_amount($pending_exchange_raw['quoted_refund'] ?? 0),
            ]
            : null;

        if (empty($products_data)) {
            wp_send_json_error(['message' => 'Không có sản phẩm']);
        }

        /*
         * ─── KHUNG GIỜ BÁN + BÁN TRÊN DI ĐỘNG ────────────────────────────────
         * Chặn TRƯỚC mọi thẩm định / kiểm tồn / ghi sổ. Mặc định 06:30–22:15,
         * di động được bán; cấu hình theo shop ở tgs_audit_log. Xem
         * includes/class-tgs-pos-sale-guard.php.
         */
        if (class_exists('TGS_POS_Sale_Guard')) {
            $guard = TGS_POS_Sale_Guard::check([
                'total'  => $total,
                'lines'  => is_array($products_data) ? count($products_data) : 0,
                'credit' => !empty($_POST['credit_sale']),
            ]);
            if (is_wp_error($guard)) {
                wp_send_json_error([
                    'message' => $guard->get_error_message(),
                    'code'    => $guard->get_error_code(),
                ]);
            }
        }

        $products_data = apply_filters('tgs_pos_validate_order_products', $products_data, $items);
        if (is_wp_error($products_data)) {
            wp_send_json_error([
                'message' => $products_data->get_error_message(),
                'code' => $products_data->get_error_code(),
            ]);
        }

        /*
         * Hàng mã Z về 0đ trước mọi việc khác: tổng đơn, phiếu thu và việc tách
         * phiếu đều đọc từ danh sách này, nên phải sửa ở đây chứ không phải sửa
         * ở từng nơi. Xem force_promo_split_lines_free().
         */
        $products_data = self::force_promo_split_lines_free($products_data);

        /*
         * ĐVT theo BẢNG GỐC quy đổi (không theo global_product_unit): giỏ có lúc lùi về ĐVT sản phẩm global ("túi")
         * trong khi Bảng gốc là "Túi" — đưa tên về đúng Bảng gốc trước khi ghi phiếu. Xem TGS_POS_Unit_Normalizer.
         */
        if (is_array($products_data) && class_exists('TGS_POS_Unit_Normalizer')) {
            $products_data = TGS_POS_Unit_Normalizer::normalize_units($products_data);
        }

        /*
         * ─── CỔNG THUẾ: KHÔNG CÓ THUẾ SUẤT THÌ KHÔNG RA ĐƠN ─────────────────
         *
         * Thuế suất chỉ có một nguồn: `global_product_tax` của catalog. Chặn
         * NGAY TẠI ĐÂY, trước khi tạo bất kỳ phiếu nào — báo lỗi sạch cho thu
         * ngân, thay vì để rơi xuống transaction rồi rollback nửa chừng.
         *
         * Vì sao phải chặn thay vì đoán 8%: thuế suất theo từng mã hàng (dữ
         * liệu thật có cả 8%, 0% và chưa khai). Đoán sai là số sai đi thẳng vào
         * phiếu bán, báo cáo doanh thu và hoá đơn điện tử — hoá đơn phát hành
         * rồi thì không sửa được.
         */
        $catalog_tax_map = self::get_catalog_tax_map($products_data);
        $tax_blockers = self::find_products_missing_catalog_tax($products_data, $catalog_tax_map);
        if (!empty($tax_blockers)) {
            wp_send_json_error([
                'message' => 'Chưa khai thuế suất cho ' . count($tax_blockers) . ' mã hàng nên không lưu được đơn: '
                    . implode(', ', array_map(static function ($blocker) {
                        return $blocker['sku'] . ' (' . $blocker['reason'] . ')';
                    }, $tax_blockers))
                    . '. Vào danh mục sản phẩm khai thuế suất rồi bán lại.',
                'code' => 'missing_product_tax',
                'missing_tax_items' => $tax_blockers,
            ]);
        }

        /*
         * Không tin tổng tiền do trình duyệt gửi lên. Dựng lại từ đúng các
         * dòng sẽ được lưu vào phiếu xuất: giá/CK đều trước thuế, tax_amount là
         * tiền thuế sau CK của cả dòng. Quà tặng luôn đóng góp 0đ dù client có
         * vô tình (hoặc cố ý) gửi kèm giá bán trong bảng giá.
         *
         * Đây cũng là nguồn dùng để tạo payment plan/phiếu thu, nhờ đó tổng
         * phiếu bán, phiếu thu và tổng các dòng không thể lệch nhau.
         */
        $client_total = $total;
        $total = self::calculate_order_total_from_products($products_data, $catalog_tax_map);
        if ($total === null) {
            wp_send_json_error(['message' => 'Không tính được tổng tiền từ danh sách sản phẩm']);
        }

        $gift_pool_error = self::validate_shared_gift_pool_quantities(
            $applied_promotions,
            $gift_products,
            $items,
            $total,
            $customer_id
        );
        if (is_wp_error($gift_pool_error)) {
            wp_send_json_error([
                'message' => $gift_pool_error->get_error_message(),
                'code' => $gift_pool_error->get_error_code(),
            ]);
            return;
        }
        $applied_promotions = self::resolve_gift_discount_conflicts($applied_promotions, $gift_products);
        $discount = self::calculate_applied_promotion_discount_total($applied_promotions);

        if (abs($client_total - $total) >= 1) {
            error_log(sprintf(
                '[TGS POS] Corrected client order total from %.2f to %.2f before payment plan.',
                $client_total,
                $total
            ));
        }

        /*
         * Tiền mặt thực nhận = khách đưa − tiền trả lại, đúng như nhân viên đã
         * chốt ở modal thu tiền. Không nhập gì (bấm thẳng Thanh toán) thì coi
         * như thu đủ theo hoá đơn.
         */
        $cash_received_for_plan = null;
        if (self::is_cash_method($payment_method) && $customer_cash_given > 0) {
            $cash_received_for_plan = max(0.0, $customer_cash_given - $customer_cash_change);
        }

        /*
         * Đơn đối trừ: dòng đối trừ (tiền mặt, đúng bằng phiếu hoàn) KHÔNG đi
         * qua build_payment_plan() — nó được chèn thẳng vào payment_plan ở
         * commit_pos_sale() SAU KHI phiếu hoàn thật đã tạo, vì số tiền hoàn
         * chính xác chỉ biết được lúc đó. Ở đây chỉ build payment plan cho
         * đúng PHẦN CHÊNH (khách trả thêm) — build theo $total (cả đơn) sẽ
         * bắt QR/Đa HTTT thu nhầm số, thừa hẳn phần đã đối trừ.
         *
         * Đối trừ cũng không có khái niệm "khách đưa dư / thối lại": luôn coi
         * như thu đủ đúng phần chênh.
         */
        $payment_plan_total = $total;
        if ($pending_exchange) {
            $payment_plan_total = max(0.0, round($total - $pending_exchange['quoted_refund'], 0));
            $cash_received_for_plan = null;
        }

        $payment_plan = self::build_payment_plan(
            $payment_method,
            $payment_plan_total,
            $split_payments,
            $cash_received_for_plan
        );
        if (is_wp_error($payment_plan)) {
            wp_send_json_error(['message' => $payment_plan->get_error_message()]);
        }

        /*
         * BÁN NỢ: bỏ MỌI phiếu thu (kể cả cổng QR) — chỉ tạo đơn + đẩy hóa đơn.
         * Giữ nhãn "Ghi nợ (thu sau)" để bill/lịch sử hiển thị rõ; đơn thành công
         * nợ 100%, thu tiền sau qua Lịch sử thanh toán.
         */
        if ($credit_sale) {
            $payment_plan['initial_receipts'] = [];
            $payment_plan['pending_payment_receipts'] = [];
            $payment_plan['is_split_payment'] = 0;
            $payment_plan['online_gateway_id'] = '';
            $payment_plan['payment_method'] = 'debt';
            $payment_plan['payment_method_label'] = 'Ghi nợ (thu sau)';
            $payment_plan['credit_sale'] = 1;
        }

        if ($checkout_token !== '') {
            $existing_order = self::find_sale_by_checkout_token($checkout_token);
            if (!empty($existing_order)) {
                $existing_order['idempotent_replay'] = true;
                wp_send_json_success($existing_order);
            }

            /*
             * ─── MÃ QR CŨ CHỈ ĐƯỢC DÙNG LẠI KHI ĐƠN Y NGUYÊN ────────────────
             *
             * Chốt đơn hai lần với cùng một checkout_token thì lần sau phải trả
             * lại đúng yêu cầu thanh toán của lần đầu — nếu không, bấm hai lần
             * là khách nhận hai mã QR cho cùng một đơn.
             *
             * NHƯNG: nhân viên bấm Huỷ ở màn QR rồi chia lại tiền (22.222 tiền
             * mặt + 427.778 quét mã → 45.000 + 405.000) cũng đi đúng đường này.
             * Trả lại mã cũ thì màn hình hiện 427.778 trong khi bill sắp ghi
             * 405.000 — khách quét và trả sai số tiền, không ai thấy cho tới
             * lúc đối soát.
             *
             * Nên so lại: yêu cầu đang treo có còn khớp đơn hiện tại không.
             * Khớp thì phát lại như cũ; khác đi thì HUỶ nó rồi tạo mã mới —
             * yêu cầu cũ để nguyên là khách vẫn quét được vào mã đã bỏ.
             */
            $pending_ctx = self::find_pending_payment_by_checkout_token($checkout_token);
            if (!empty($pending_ctx)) {
                if (self::pending_payment_matches_order($pending_ctx['payload'], $payment_plan, $total)) {
                    $existing_pending = self::find_pending_wc_order_by_checkout_token($checkout_token);
                    if (!empty($existing_pending)) {
                        $existing_pending['idempotent_replay'] = true;
                        wp_send_json_success($existing_pending);
                    }
                } elseif (class_exists('TTCK_API')) {
                    TTCK_API::cancel_payment(
                        intval($pending_ctx['payment']['id'] ?? 0),
                        'POS đổi số tiền hoặc hình thức thanh toán trước khi khách quét'
                    );
                }
            }
        }

        // Bỏ chặn cứng; do_action_ref_array() an toàn ngay cả khi chưa có hook

        // Chuẩn bị payload cho TGS hook
        $receipt_no_normalized = strtoupper(trim((string) $receipt_no));
        /*
         * KHÔNG CHỐT SỐ Ở ĐÂY NỮA (09/10/2026).
         *
         * Trước đây số phiếu bị tiêu ngay tại dòng này — trước khi kiểm tra giá,
         * tạo QR, kiểm tồn, ghi sổ. Đơn không thành là mất số (Bảo Hà: 20514 →
         * 20516, mất 20515 vì một mã QR bị bỏ). Nay ở đây chỉ lấy mã DỰ KIẾN (số
         * kế tiếp đang hiện, không tăng bộ đếm) để in vào nội dung QR; số thật
         * được chốt ở bước cuối trong create_order(), lúc đơn ghi vào sổ.
         */
        $sale_code = '';
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'final_sale_code')) {
            TGS_POS_Sale_Code::set_claim_owner($checkout_token);
            $sale_code = strtoupper(trim((string) TGS_POS_Sale_Code::peek()));
            self::$sale_code_reassigned_from = ($sale_code !== '' && $receipt_no_normalized !== ''
                && $receipt_no_normalized !== $sale_code) ? $receipt_no_normalized : null;
        }
        if ($sale_code === '') {
            $sale_code = self::claim_or_issue_sale_code($receipt_no_normalized);
        }
        if ($sale_code === '') {
            wp_send_json_error(['message' => 'Khong the cap ma hoa don']);
        }

        // Lấy thông tin khách hàng từ TGS (ưu tiên) hoặc từ form gửi lên
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 2;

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
                $customer_tax_code = $person->local_ledger_person_tax_code ?: $customer_tax_code;
            }
        }


        // STEP 1: Tạo yêu cầu thanh toán + QR động qua plugin thanh-toan-chuyen-khoan.
        // $wc_order_id giữ nguyên tên biến (JS và meta phiếu thu đang dùng) nhưng nay
        // là ID yêu cầu thanh toán của TTCK, không còn là đơn hàng WooCommerce.
        $is_woo_gateway = !empty($payment_plan['online_gateway_id']);
        $wc_order_id = 0;
        $qr_data = [];

        if ($is_woo_gateway && !class_exists('TTCK_API')) {
            wp_send_json_error(['message' => 'Plugin thanh toán QR chưa sẵn sàng để tạo mã QR thanh toán']);
        }

        if ($is_woo_gateway) {
            $pending_gateway_total = array_reduce(
                is_array($payment_plan['pending_payment_receipts'] ?? null) ? $payment_plan['pending_payment_receipts'] : [],
                static function ($carry, $row) {
                    return $carry + floatval($row['amount'] ?? 0);
                },
                0.0
            );

            /*
             * Nội dung QR phải bám đúng SỐ PHIẾU XUẤT đang hiển thị trên tab POS.
             *
             * $sale_code ở đây có thể đã bị claim_or_issue_sale_code() đổi thành mã
             * local BT... để làm placeholder trong lúc chờ HTsoft. Nếu dùng mã đó làm
             * bill_code thì khách quét QR sẽ chuyển khoản với nội dung khác mã nhân
             * viên đang nhìn trên màn hình. Giữ $sale_code cho payload/commit local,
             * còn QR dùng nguyên receipt_no đã chuẩn hoá từ invoiceCode của tab.
             */
            $qr_bill_code = $receipt_no_normalized !== '' ? $receipt_no_normalized : $sale_code;
            /*
             * Mã vừa chốt thuộc dãy của chính shop (không phải placeholder chờ
             * HTsoft cấp số) thì nó LÀ mã phiếu cuối cùng → QR dùng đúng mã này,
             * kể cả khi máy khác vừa lấy mất số đang hiện trên tab.
             */
            if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'own_series_seq')
                && TGS_POS_Sale_Code::own_series_seq($sale_code) > 0) {
                $qr_bill_code = $sale_code;
            }

            $payment = TTCK_API::create_payment([
                'bank_id' => $payment_plan['online_gateway_id'],
                'amount' => $pending_gateway_total > 0 ? $pending_gateway_total : $total,
                'source' => 'pos',
                'source_ref' => $checkout_token !== '' ? $checkout_token : $sale_code,
                // Nội dung CK = đúng mã phiếu đang hiển thị + hậu tố cửa hàng.
                'bill_code' => $qr_bill_code,
                // Mã QR sống 5 phút; hết hạn thì server từ chối đối soát/commit.
                'expires_in' => 300,
                'note' => 'POS ' . $sale_code . ($qr_bill_code !== $sale_code ? ' / ' . $qr_bill_code : ''),
            ]);

            if (is_wp_error($payment)) {
                wp_send_json_error(['message' => 'Lỗi tạo mã QR: ' . $payment->get_error_message()]);
            }

            $wc_order_id = intval($payment['id']);
            $qr_data = [
                'qr_url' => $payment['qr_url'],
                'qr_type' => $payment['qr_type'],
                'gateway_info' => $payment['gateway_info'],
                'qr_expires_at_ts' => intval($payment['expires_at_ts'] ?? 0) ?: (time() + 300),
                'qr_server_now_ts' => intval($payment['server_now_ts'] ?? 0) ?: time(),
            ];

            // [TGS-VTB-SAVE] DEBUG: xác định nguyên nhân expires_ts=0 nếu có
            error_log(sprintf(
                '[TGS-VTB-SAVE] payment_id=%d expires_at="%s" expires_at_ts=%d server_now_ts=%d qr_expires_at_ts=%d',
                $wc_order_id,
                (string) ($payment['expires_at'] ?? ''),
                (int) ($payment['expires_at_ts'] ?? 0),
                (int) ($payment['server_now_ts'] ?? 0),
                (int) ($qr_data['qr_expires_at_ts'] ?? 0)
            ));
        }

        // Đóng gói toàn bộ ngữ cảnh để có thể commit ngay (cash/transfer/manual)
        // hoặc trì hoãn commit cho đến khi xác nhận thanh toán (WC online gateway).
        $sale_args = [
            'sale_code' => $sale_code,
            'receipt_no' => $receipt_no,
            'order_note' => $order_note,
            'delivery_method' => $delivery_method,
            'sale_source' => $sale_source,
            'export_reason' => $export_reason,
            'customer_id' => $customer_id,
            'customer_name' => $customer_name,
            'customer_phone' => $customer_phone,
            'customer_email' => $customer_email,
            'customer_address' => $customer_address,
            'customer_tax_code' => $customer_tax_code,
            'tgs_person_id' => $tgs_person_id,
            'items' => $items,
            'products_data' => $products_data,
            'total' => $total,
            'discount' => $discount,
            'discount_type' => $discount_type,
            'applied_promotions' => $applied_promotions,
            'gift_products' => $gift_products,
            'gift_product_lots' => $gift_product_lots,
            'points_used' => $points_used,
            'selected_rewards' => $selected_rewards,
            'payment_plan' => $payment_plan,
            'customer_cash_given' => $customer_cash_given,
            // Số khách đưa / tiền thối đúng như màn thu tiền đã hiện, để lưu
            // lại nguyên trạng chứ không dựng lại bằng công thức lúc in bill.
            'cash' => $cash,
            'change' => $change,
            'customer_cash_change' => $customer_cash_change,
            'wc_order_id' => $wc_order_id,
            'checkout_token' => $checkout_token,
            'pending_exchange' => $pending_exchange,
            'credit_sale' => $credit_sale ? 1 : 0,
        ];

        // Đối với cổng thanh toán online (QR ngân hàng/ví):
        // KHÔNG tạo phiếu bán trong ledger ở bước này. Chỉ tạo yêu cầu thanh toán + QR,
        // gửi kèm payload cho TTCK giữ hộ, đợi xác nhận thanh toán mới commit.
        $should_defer_sale_commit = $is_woo_gateway
            && $wc_order_id > 0
            && !empty($payment_plan['pending_payment_receipts']);

        if ($should_defer_sale_commit) {
            TTCK_API::set_payload($wc_order_id, $sale_args, 'pending');
            $next_sale_code = self::peek_next_sale_code();

            wp_send_json_success([
                'order_id' => 0,
                'sale_code' => $sale_code,
                'code_reassigned' => self::$sale_code_reassigned_from,
                'next_sale_code' => $next_sale_code,
                'wc_order_id' => $wc_order_id,
                'qr_url' => isset($qr_data['qr_url']) ? $qr_data['qr_url'] : '',
                'qr_type' => isset($qr_data['qr_type']) ? $qr_data['qr_type'] : '',
                'gateway_info' => isset($qr_data['gateway_info']) ? $qr_data['gateway_info'] : [],
                'qr_expires_at_ts' => isset($qr_data['qr_expires_at_ts']) ? $qr_data['qr_expires_at_ts'] : (time() + 300),
                'qr_server_now_ts' => isset($qr_data['qr_server_now_ts']) ? $qr_data['qr_server_now_ts'] : time(),
                'requires_qr_payment' => true,
                'payment_method' => $payment_plan['payment_method'],
                'payment_method_label' => $payment_plan['payment_method_label'],
                'payment_receipts' => [],
                'pending_payment_receipts' => self::format_payment_receipts_for_response($payment_plan['pending_payment_receipts']),
                'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
                'payment_sync_status' => 'pending',
                'delivery_method' => $delivery_method,
                'message' => 'Chờ khách hàng thanh toán qua QR',
            ]);
        }

        // Các phương thức khác (tiền mặt / chuyển khoản thủ công): commit trực tiếp vào ledger.
        $commit_result = self::commit_pos_sale($sale_args);

        if (is_wp_error($commit_result)) {
            // Đơn KHÔNG lưu được → trả lại số vừa chốt (nếu chưa máy nào lấy số
            // sau đó) để dãy mã phiếu không thủng. Xem release_sale_sequence().
            if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'release_sale_sequence')) {
                $failed_seq = TGS_POS_Sale_Code::own_series_seq($sale_code);
                if ($failed_seq > 0) {
                    TGS_POS_Sale_Code::release_sale_sequence($failed_seq);
                }
            }
            wp_send_json_error(['message' => $commit_result->get_error_message()]);
        }

        $commit_result['next_sale_code'] = self::peek_next_sale_code();
        if (empty($commit_result['code_reassigned'])) {
            $commit_result['code_reassigned'] = self::$sale_code_reassigned_from;
        }

        /*
         * ─── TRẢ LUÔN ẢNH CHỤP THANH TOÁN CHO BILL VỪA BÁN ──────────────────
         *
         * Bill ưu tiên đọc payment_snapshot (TỔNG THANH TOÁN / KHÁCH THANH TOÁN
         * / TIỀN TRẢ LẠI), không có thì mới dựng ngược bằng "khách đưa − tổng
         * đơn". Trước đây phản hồi lúc bán KHÔNG kèm khoá này, nên riêng tờ bill
         * hiện ngay sau khi thanh toán phải đi đường dựng ngược:
         *
         *   hoá đơn 0đ, khách đưa 100.000, nhân viên trả lại 10.000
         *   -> bill in "Tiền trả lại khách 100.000" (100.000 − 0)
         *      trong khi dòng "Tiền mặt" lại ghi 90.000 thực nhận — hai dòng đá nhau.
         *
         * Mở lại bill đó từ màn Đơn hàng thì đúng, vì get_order_detail có trả
         * snapshot. Nay trả ngay tại đây để hai lần xem cùng một tờ bill.
         */
        if (!empty($commit_result['order_id'])) {
            $commit_result['payment_snapshot'] = self::get_payment_snapshot((int) $commit_result['order_id']);
        }

        /*
         * BÁN NỢ (Ghi thu sau) đã tạo xong → bắn Zalo cảnh báo shop cần xử lý thu
         * tiền sau (qua tgs_audit_log). Best-effort, KHÔNG để lỗi log chặn phản hồi.
         */
        if ($credit_sale && !empty($commit_result['order_id'])) {
            $commit_result['credit_sale'] = 1;
            try {
                do_action('tgs_pos_credit_sale_written', [
                    'blog_id'        => get_current_blog_id(),
                    'sale_ledger_id' => (int) $commit_result['order_id'],
                    'sale_code'      => (string) ($commit_result['sale_code'] ?? $sale_code),
                    'total'          => (float) $total,
                    'customer_name'  => (string) $customer_name,
                    'admin_blog'     => get_current_blog_id(),
                ]);
            } catch (\Throwable $e) {
                error_log('[TGS POS] credit_sale do_action loi: ' . $e->getMessage());
            }
        }
        if ($is_woo_gateway && $wc_order_id > 0) {
            $commit_result['wc_order_id'] = $wc_order_id;
            $commit_result['qr_url'] = isset($qr_data['qr_url']) ? $qr_data['qr_url'] : '';
            $commit_result['qr_type'] = isset($qr_data['qr_type']) ? $qr_data['qr_type'] : '';
            $commit_result['gateway_info'] = isset($qr_data['gateway_info']) ? $qr_data['gateway_info'] : [];
            $commit_result['qr_expires_at_ts'] = isset($qr_data['qr_expires_at_ts']) ? $qr_data['qr_expires_at_ts'] : (time() + 300);
            $commit_result['qr_server_now_ts'] = isset($qr_data['qr_server_now_ts']) ? $qr_data['qr_server_now_ts'] : time();
            $commit_result['requires_qr_payment'] = true;
            $commit_result['payment_method'] = $payment_plan['payment_method'];
            $commit_result['payment_method_label'] = $payment_plan['payment_method_label'];
            $commit_result['pending_payment_receipts'] = self::format_payment_receipts_for_response($payment_plan['pending_payment_receipts']);
            $commit_result['is_split_payment'] = !empty($payment_plan['is_split_payment']) ? 1 : 0;
            $commit_result['payment_sync_status'] = 'pending';
        }
        wp_send_json_success($commit_result);
    }

    public static function get_next_sale_code()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        // Số phiếu kế tiếp theo bộ đếm của chính shop (TGS_POS_Sale_Code) — chỉ hiển thị, chốt lúc lưu.
        $sale_code = self::next_sale_code_for_display();

        if ($sale_code === '') {
            wp_send_json_error(['message' => 'Khong the cap ma hoa don moi']);
        }

        wp_send_json_success(['sale_code' => $sale_code]);
    }

    public static function reserve_prefetched_sale_codes($count = 1)
    {
        /*
         * Không còn "đặt trước" nhiều mã khác nhau: chỉ bơm MỘT số kế tiếp (giữ
         * cấu trúc mảng để JS không phải sửa). Các tab dùng chung số; chống trùng
         * dồn về lúc lưu. Nguồn: bộ đếm của shop (peek).
         */
        $peek = self::next_sale_code_for_display();
        if ($peek !== '') {
            return [$peek];
        }

        $count = max(1, min(20, intval($count)));
        $codes = [];

        for ($i = 0; $i < $count; $i++) {
            $sale_code = self::issue_reserved_sale_code();
            if ($sale_code === '') {
                break;
            }
            $codes[] = $sale_code;
        }

        return $codes;
    }

    /**
     * Tạo phiếu bán TGS + chạy loyalty + cập nhật meta.
     * Tách ra để có thể gọi lại sau khi xác nhận thanh toán QR ngân hàng.
     *
     * @param array $args Các tham số gồm: sale_code, customer_*, items, products_data,
     *                    total, discount, applied_promotions, gift_products, gift_product_lots,
     *                    points_used, selected_rewards, payment_plan, wc_order_id, tgs_person_id...
     * @return array|WP_Error Trả về response_data nếu thành công, WP_Error nếu lỗi.
     */
    private static function commit_pos_sale(array $args)
    {
        $sale_code = (string) ($args['sale_code'] ?? '');
        $products_data = is_array($args['products_data'] ?? null) ? $args['products_data'] : [];
        $gift_products = is_array($args['gift_products'] ?? null) ? $args['gift_products'] : [];
        $gift_product_lots = is_array($args['gift_product_lots'] ?? null) ? $args['gift_product_lots'] : [];
        $payment_plan = is_array($args['payment_plan'] ?? null) ? $args['payment_plan'] : [];

        /*
         * ─── HOÀN HÀNG KẾT HỢP ĐỔI TRẢ: TẠO PHIẾU HOÀN NGAY TRƯỚC PHIẾU BÁN ──
         *
         * Đây là ĐIỂM CHỐT DUY NHẤT tạo phiếu bán — đường tiền mặt gọi thẳng từ
         * save_order(), đường QR gọi lại đúng hàm này từ check_payment_status()
         * SAU KHI tiền phần chênh đã về. Chèn phiếu hoàn ở đây thì cả hai đường
         * đều tạo cặp phiếu hoàn + phiếu bán cùng lúc, không viết hai lần — và
         * trước khi tới đây, cửa hàng CHƯA hoàn gì cả (đúng yêu cầu chờ thanh
         * toán phần chênh xong mới ghi sổ, không có nửa chừng).
         */
        $pending_exchange = is_array($args['pending_exchange'] ?? null) ? $args['pending_exchange'] : null;
        if ($pending_exchange) {
            $return_committed = self::commit_pending_exchange_return($pending_exchange, (string) ($args['checkout_token'] ?? ''));
            if (is_wp_error($return_committed)) {
                return $return_committed;
            }

            $payment_plan = self::apply_exchange_netting_leg($payment_plan, $return_committed);
            $args['payment_plan'] = $payment_plan;
            $args['exchange_return_code'] = $return_committed['return_code'];
            $args['exchange_tax_adjustment'] = $return_committed['tax_adjustment'] ?? null;
        }

        $initial_receipts = self::format_payment_receipts_for_response($payment_plan['initial_receipts'] ?? []);
        $pending_payment_receipts = self::format_payment_receipts_for_response($payment_plan['pending_payment_receipts'] ?? []);

        // Thêm gift products vào products_data
        if (!empty($gift_products)) {
            foreach ($gift_products as $gift) {
                if (!empty($gift['productId'])) {
                    $gift_product_id = intval($gift['productId']);
                    $gift_scope_value = strtolower(trim((string) ($gift['giftScope'] ?? $gift['gift_scope'] ?? '')));
                    $gift_parent_cart_key = sanitize_text_field((string) (
                        $gift['sourceCartKey'] ?? $gift['parentCartKey'] ?? ''
                    ));
                    $gift_parent_product_id = intval($gift['parentProductId'] ?? $gift['parent_product_id'] ?? 0);
                    $gift_parent_sku = sanitize_text_field((string) (
                        $gift['parentSku'] ?? $gift['parent_sku'] ?? $gift['buySku'] ?? ''
                    ));
                    $gift_parent_resolution = sanitize_key((string) (
                        $gift['parentResolution'] ?? $gift['parent_resolution'] ??
                        ($gift_parent_cart_key
                            ? 'source_cart_key'
                            : ($gift_parent_sku ? 'buy_sku' : 'ambiguous'))
                    ));
                    $gift_scope = $gift_scope_value === 'line'
                        ? 'line'
                        : ($gift_scope_value === 'order'
                            ? 'order'
                            : ($gift_parent_cart_key || $gift_parent_product_id > 0 || $gift_parent_sku
                                ? 'line' : 'order'));
                    if ($gift_scope === 'order' && $gift_parent_resolution === 'buy_sku') {
                        $gift_parent_resolution = 'order';
                    }
                    $gift_promotion_id = sanitize_text_field((string) ($gift['promoId'] ?? ''));
                    $existing_gift_index = null;
                    foreach ($products_data as $existing_index => $existing_product) {
                        $existing_product_id = intval($existing_product['tgs_product_id'] ?? $existing_product['product_id'] ?? 0);
                        $existing_is_gift = !empty($existing_product['is_gift']);
                        /*
                         * "Quà tặng ngoài — chờ kế toán duyệt" (is_manual_gift_pending)
                         * là DÒNG RIÊNG do nhân viên tự thêm, KHÔNG phải bản sao
                         * của quà khuyến mãi. Nó có thể trùng mã hàng với quà KM
                         * (mã đuôi Z) — trước đây vòng lặp này bắt trúng nó rồi
                         * `continue`, làm MẤT hẳn dòng quà khuyến mãi khi lưu đơn
                         * (bill Z chỉ còn 1 dòng). Bỏ qua dòng pending khi dò
                         * trùng để hai dòng cùng tồn tại.
                         */
                        $existing_promotion_id = sanitize_text_field((string) ($existing_product['promotion_id'] ?? ''));
                        $existing_scope = strtolower((string) ($existing_product['gift_scope'] ?? '')) === 'line'
                            ? 'line'
                            : 'order';
                        $existing_parent_key = sanitize_text_field((string) ($existing_product['gift_parent_cart_key'] ?? ''));
                        $can_dedupe_gift = $gift_scope === 'order' || $gift_parent_cart_key !== '';
                        if ($can_dedupe_gift
                            && $existing_is_gift
                           
                            && empty($existing_product['is_manual_gift_pending'])
                            && $existing_product_id === $gift_product_id
                            && $existing_promotion_id === $gift_promotion_id
                            && $existing_scope === $gift_scope
                            && $existing_parent_key === $gift_parent_cart_key) {
                            $existing_gift_index = $existing_index;
                            break;
                        }
                    }

                    if ($existing_gift_index !== null) {
                        continue;
                    }

                    $key = ($gift['promoId'] ?? '') . '_' . $gift['productId'];
                    $raw_lots = isset($gift_product_lots[$key]) && is_array($gift_product_lots[$key])
                        ? $gift_product_lots[$key]
                        : [];

                    $lot_barcodes = [];
                    foreach ($raw_lots as $lot) {
                        if (is_string($lot)) {
                            $lot_barcodes[] = $lot;
                        } elseif (is_array($lot) && isset($lot['barcode'])) {
                            $lot_barcodes[] = $lot['barcode'];
                        }
                    }

                    /*
                     * ─── QUÀ TẶNG CŨNG CÓ ĐƠN VỊ TÍNH ──────────────────────
                     *
                     * Bản trước chỉ lấy `quantity` rồi ghi thẳng vào cột
                     * `quantity` của sổ kho, không mang theo ĐVT lẫn tỉ lệ.
                     * Hai hậu quả:
                     *
                     *   1. Hoá đơn thuế khai "4 Hộp" trong khi màn bán hàng
                     *      ghi "4 Lốc_4" — ĐVT rỗng nên rơi về đơn vị gốc.
                     *   2. Nặng hơn: TRỪ TỒN THIẾU. Phía client, số lượng dòng
                     *      quà đếm theo ĐVT BÁN (4 Lốc_4), hàng ra kho là
                     *      4 × 4 = 16 Hộp. Ghi thẳng 4 vào `quantity` là kho
                     *      chỉ trừ 4.
                     *
                     * Luật ở docs/GIA_VA_DON_VI_TINH.md §7.1:
                     *   quantity (đơn vị nhỏ nhất) = unit_quantity × unit_ratio
                     *
                     * Mã lô thì đếm theo ĐƠN VỊ NHỎ NHẤT (client dựng đúng
                     * item.qty mã lô), nên đường có lô suy ngược ra số ĐVT bán.
                     */
                    $gift_unit_ratio = (float) ($gift['unitRatio'] ?? $gift['unit_ratio'] ?? 1);
                    if ($gift_unit_ratio <= 0) {
                        $gift_unit_ratio = 1.0;
                    }
                    $gift_unit_name = sanitize_text_field((string) (
                        $gift['unitName'] ?? $gift['unit_name'] ?? $gift['unit'] ?? ''
                    ));

                    if (!empty($lot_barcodes)) {
                        $gift_base_qty = count($lot_barcodes);
                        $gift_sale_qty = $gift_base_qty / $gift_unit_ratio;
                    } else {
                        $gift_sale_qty = max(0, intval($gift['quantity'] ?? 1));
                        $gift_base_qty = (int) round($gift_sale_qty * $gift_unit_ratio);
                    }

                    if ($gift_base_qty <= 0) {
                        continue;
                    }

                    /*
                     * Tồn đếm theo ĐƠN VỊ NHỎ NHẤT — phải so với $gift_base_qty,
                     * không phải số ĐVT bán. So nhầm là tặng vượt tồn.
                     */
                    $current_stock = self::get_product_stock_for_pos_order($gift_product_id);
                    /*
                     * TRỪ phần CÙNG MÃ đã nằm ở các dòng trước của đơn (dòng bán
                     * hoặc quà khác). Trước đây so quà với TOÀN BỘ tồn: bán 8 vỉ
                     * (32 hộp) + tặng 2 hộp cùng mã, tồn 33 → mỗi dòng tự "đủ",
                     * cộng lại xuất âm 1 hộp (vụ 211132001 Phố Lu).
                     */
                    if ($current_stock !== null) {
                        $gift_sku_now = trim((string) ($gift['sku'] ?? ''));
                        foreach ($products_data as $prev_line) {
                            $same = ((int) ($prev_line['tgs_product_id'] ?? $prev_line['product_id'] ?? 0) === (int) $gift_product_id)
                                || ($gift_sku_now !== '' && trim((string) ($prev_line['sku'] ?? '')) === $gift_sku_now);
                            if ($same) {
                                $current_stock -= (float) ($prev_line['quantity'] ?? 0);
                            }
                        }
                    }
                    if ($current_stock !== null && $current_stock <= 0) {
                        continue;
                    }
                    if ($current_stock !== null && $gift_base_qty > $current_stock) {
                        $gift_base_qty = (int) $current_stock;
                        $gift_sale_qty = $gift_base_qty / $gift_unit_ratio;
                        if (!empty($lot_barcodes)) {
                            $lot_barcodes = array_slice($lot_barcodes, 0, $gift_base_qty);
                        }
                    }

                    // Thêm vào products_data
                    $products_data[] = [
                        'product_id' => $gift_product_id,
                        'tgs_product_id' => $gift_product_id,
                        // quantity = ĐƠN VỊ NHỎ NHẤT (xem §7.1 của doc ĐVT)
                        'quantity' => $gift_base_qty,
                        'price' => 0,
                        'lot_barcodes' => $lot_barcodes,
                        'is_gift' => true,
                        'sku' => $gift['sku'] ?? '',
                        'unit' => $gift_unit_name,
                        // Bộ ba ĐVT bán — hoá đơn thuế khai theo đây, không
                        // phải theo đơn vị nhỏ nhất.
                        'unit_name' => $gift_unit_name,
                        'unit_ratio' => $gift_unit_ratio,
                        'unit_quantity' => $gift_sale_qty,
                        'gift_scope' => $gift_scope,
                        'gift_parent_cart_key' => $gift_scope === 'line' ? $gift_parent_cart_key : '',
                        'gift_parent_product_id' => $gift_scope === 'line' ? $gift_parent_product_id : 0,
                        'gift_parent_sku' => $gift_scope === 'line' ? $gift_parent_sku : '',
                        'gift_parent_resolution' => $gift_parent_resolution,
                        'promotion_id' => $gift_promotion_id,
                        'promotion_type' => sanitize_key((string) ($gift['promoType'] ?? $gift['promotionType'] ?? '')),
                    ];
                }
            }
        }

        // Quà tặng khuyến mãi được ghép vào $products_data ở phía trên, sau
        // cổng validate của save_order. Kiểm tra lại toàn bộ payload ngay trước
        // khi tạo phiếu bán để vật tư không thể lọt vào hóa đơn qua nhánh quà.
        if (class_exists('TGS_POS_Material_Policy')) {
            $material_validation = TGS_POS_Material_Policy::validate_retail_order_products($products_data);
            if (is_wp_error($material_validation)) {
                return $material_validation;
            }
        }

        // Gọi TGS_POS_Order_Handler để tạo đơn
        if (!class_exists('TGS_POS_Order_Handler')) {
            return new WP_Error('handler_missing', 'TGS_POS_Order_Handler class không tồn tại');
        }

        // Giữ lượt mã voucher CTKM (type 10) TRƯỚC khi ghi phiếu, kiểm giới hạn trong khoá của mã: hai quầy cùng áp
        // lượt cuối thì quầy sau bị chặn ở đây (màn bán chỉ kiểm lúc áp mã). Ghi phiếu lỗi thì trả lại lượt.
        $voucher_context = [
            'customer_id' => intval($args['tgs_person_id'] ?? 0),
            'store_id' => get_current_blog_id(),
        ];
        $claimed_vouchers = [];
        if (function_exists('tgs_selling_policy_claim_voucher_usage') && !empty($args['applied_promotions'])) {
            $claimed_vouchers = tgs_selling_policy_claim_voucher_usage($args['applied_promotions'], $voucher_context);
            if (is_wp_error($claimed_vouchers)) {
                return $claimed_vouchers;
            }
        }

        $result = TGS_POS_Order_Handler::create_order(array_merge($args, [
            'products_data' => $products_data,
        ]));

        if (is_wp_error($result)) {
            if ($claimed_vouchers && function_exists('tgs_selling_policy_release_voucher_usage')) {
                tgs_selling_policy_release_voucher_usage($claimed_vouchers, $voucher_context);
            }
            return $result;
        }

        self::release_reserved_sale_code($sale_code);
        self::invalidate_dashboard_cache();

        $sale_person_id = intval($result['customer_id'] ?? 0) ?: intval($args['tgs_person_id'] ?? 0);
        $loyalty_data = self::apply_loyalty_after_sale(
            intval($result['order_id']),
            (string) $result['sale_code'],
            $sale_person_id,
            $args
        );

        // Plugin CTKM bản cũ (chưa có claim_voucher_usage): ghi lượt sau khi lưu như trước.
        if (!function_exists('tgs_selling_policy_claim_voucher_usage') && function_exists('tgs_selling_policy_record_voucher_usage') && !empty($args['applied_promotions'])) {
            tgs_selling_policy_record_voucher_usage($args['applied_promotions'], [
                'customer_id' => $sale_person_id,
                'store_id' => get_current_blog_id(),
            ]);
        }

        /*
         * Phiếu tách hàng mã Z (nếu có) phải đi kèm phản hồi: màn review thuế
         * và bước in bill cần biết đơn này ra MẤY phiếu, mã nào.
         */
        $promo_split = is_array($result['promo_split'] ?? null) ? $result['promo_split'] : null;

        // Format response
        return array_merge([
            'order_id' => $result['order_id'],
            'sale_code' => $result['sale_code'],
            // Mã khách gửi lên bị trùng nên hệ thống đã đổi — JS báo nhân viên.
            // Ưu tiên mã bị đổi ở bước tạo phiếu (create_order), rồi tới bước
            // chốt mã (claim_or_issue_sale_code).
            'code_reassigned' => $result['code_reassigned'] ?? self::$sale_code_reassigned_from,
            'promo_split' => $promo_split,
            'has_promo_split' => $promo_split ? 1 : 0,
            // Quà dùng mã còn gửi thuế (chế độ cảnh báo): JS hiện cho nhân viên.
            'gift_tax_warning' => (string) ($result['gift_tax_warning'] ?? ''),
            // Trả về để màn hình hóa đơn biết đơn đã có ghi chú hay chưa —
            // this.orderNote phía POS đã bị xóa cùng giỏ hàng ở bước này.
            'order_note' => (string) ($args['order_note'] ?? ''),
            'delivery_method' => sanitize_text_field((string) ($args['delivery_method'] ?? 'Tại chỗ')),
            'wc_order_id' => $args['wc_order_id'] ?? 0,
            'payment_method' => sanitize_text_field((string) ($payment_plan['payment_method'] ?? 'cash')),
            'payment_method_label' => sanitize_text_field((string) ($payment_plan['payment_method_label'] ?? self::get_payment_method_label('cash'))),
            'payment_receipts' => $initial_receipts,
            'pending_payment_receipts' => $pending_payment_receipts,
            'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
            'payment_sync_status' => !empty($pending_payment_receipts) ? 'pending' : 'completed',
            'exchange_return_code' => (string) ($args['exchange_return_code'] ?? ''),
            /*
             * Tờ hoá đơn ĐIỀU CHỈNH GIẢM của phiếu hoàn trong đơn đối trừ. Quầy
             * mở nó TRƯỚC review phiếu bán (xem openPaidReceiptWithViettelReview
             * trong assets/js/pos-payment.js) — hai hoá đơn độc lập, cái này
             * hỏng không chặn cái kia.
             */
            'exchange_tax_adjustment' => is_array($args['exchange_tax_adjustment'] ?? null)
                ? $args['exchange_tax_adjustment']
                : null,
            'message' => !empty($args['exchange_return_code'])
                ? 'Đã tạo phiếu hoàn ' . $args['exchange_return_code'] . ' và phiếu bán ' . $result['sale_code']
                : 'Đơn hàng đã được tạo thành công',
        ], $loyalty_data);
    }

    /**
     * Tích điểm / trừ điểm / phát + tiêu voucher đổi điểm sau khi phiếu bán đã ghi sổ.
     *
     * Khối này nằm trong save_order trước khi tách sang TGS_POS_Order_Handler
     * (commit 3fa55f9) và bị rơi mất lúc tách — POS chỉ còn preview điểm.
     * Đặt ở commit_pos_sale để cả đường tiền mặt lẫn đường QR (commit sau khi
     * tiền về) đều chạy đúng một lần. Lỗi loyalty không làm hỏng đơn đã ghi.
     *
     * @return array Các trường loyalty gộp vào response (points_earned, issued_vouchers, loyalty_warnings…)
     */
    private static function apply_loyalty_after_sale($sale_ledger_id, $sale_code, $person_id, array $args)
    {
        global $wpdb;

        $points_used = intval($args['points_used'] ?? 0);
        $selected_rewards = is_array($args['selected_rewards'] ?? null) ? array_values($args['selected_rewards']) : [];
        $applied_promotions = is_array($args['applied_promotions'] ?? null) ? array_values($args['applied_promotions']) : [];
        $items = is_array($args['items'] ?? null) ? $args['items'] : [];
        $total = floatval($args['total'] ?? 0);

        $data = [
            'points_used' => $points_used,
            'issued_vouchers' => [],
        ];

        if ($sale_ledger_id <= 0 || $person_id <= 0) {
            return $data;
        }

        try {
            $person_table = $wpdb->prefix . 'local_ledger_person';
            $person_info = $wpdb->get_row($wpdb->prepare(
                "SELECT user_wp_id, local_ledger_person_name, local_ledger_person_phone FROM $person_table WHERE local_ledger_person_id = %d",
                $person_id
            ));

            if (!$person_info || empty($person_info->user_wp_id)) {
                // Khách chưa liên kết tài khoản WP → điểm không được ghi nhận; báo về frontend
                $data['loyalty_warnings'] = ['Khách hàng chưa có tài khoản liên kết, điểm tích lũy chưa được ghi nhận.'];
                self::merge_order_meta($sale_ledger_id, $data);
                return $data;
            }

            $user_wp_id = intval($person_info->user_wp_id);
            $loyalty_warnings = [];
            $loyalty_settings = class_exists('TGS_Loyalty_DB') ? TGS_Loyalty_DB::get_settings() : [];

            if (class_exists('TGS_Loyalty_DB')) {
                TGS_Loyalty_DB::ensure_wallet($user_wp_id);
            }

            // Engine loyalty không tự chống ghi trùng — chặn theo log của phiếu này.
            $log_table = $wpdb->prefix . 'global_loyalty_log';
            $logged_types = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT log_type FROM $log_table WHERE reference_type = 'sale_order' AND reference_id = %s",
                (string) $sale_ledger_id
            ));
            $logged_types = is_array($logged_types) ? $logged_types : [];

            if ($points_used > 0 && !in_array('redeem', $logged_types, true)) {
                if (empty($loyalty_settings['enable_pos_redeem'])) {
                    $loyalty_warnings[] = 'POS redeem loyalty đang bị tắt trong cài đặt.';
                } elseif (function_exists('tgs_loyalty_redeem_points')) {
                    $redeem_result = tgs_loyalty_redeem_points($user_wp_id, $points_used, [
                        'reference_id' => (string) $sale_ledger_id,
                        'reference_type' => 'sale_order',
                        'description' => 'Đổi quà từ POS - ' . $sale_code,
                    ]);

                    if (!empty($redeem_result['success'])) {
                        $data['points_redeemed'] = $redeem_result['points_redeemed'] ?? $points_used;
                        $data['loyalty_points_before'] = $redeem_result['points_before'] ?? 0;
                        $data['loyalty_points_after'] = $redeem_result['points_after'] ?? 0;

                        if (function_exists('tgs_loyalty_issue_reward_vouchers') && !empty($selected_rewards)) {
                            $issued_vouchers = tgs_loyalty_issue_reward_vouchers($user_wp_id, $selected_rewards, [
                                'customer_id' => $person_id,
                                'sale_ledger_id' => $sale_ledger_id,
                                'sale_code' => $sale_code,
                                'store_id' => get_current_blog_id(),
                            ]);
                            if (!empty($issued_vouchers)) {
                                $data['issued_vouchers'] = array_values($issued_vouchers);
                            }
                        }
                    } else {
                        $loyalty_warnings[] = $redeem_result['message'] ?? 'Không thể trừ điểm loyalty.';
                    }
                } else {
                    $loyalty_warnings[] = 'Plugin loyalty chưa sẵn sàng để trừ điểm.';
                }
            }

            $loyalty_cart_items = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $qty = intval($item['qty'] ?? $item['quantity'] ?? 1);
                $is_gift = !empty($item['isGift']) || !empty($item['is_gift']) || !empty($item['gift']) || !empty($item['reward']);
                if ($qty <= 0 || $is_gift) {
                    continue;
                }
                $loyalty_cart_items[] = [
                    'sku' => sanitize_text_field($item['sku'] ?? $item['product_sku'] ?? ''),
                    'qty' => $qty,
                    'price' => floatval($item['price'] ?? 0),
                ];
            }

            if (in_array('earn', $logged_types, true)) {
                // Đã tích cho phiếu này rồi (gọi lại) — không cộng lần hai.
            } elseif (empty($loyalty_settings['enable_pos_earn'])) {
                $loyalty_warnings[] = 'POS earn loyalty đang bị tắt trong cài đặt.';
            } elseif (function_exists('tgs_loyalty_earn_points')) {
                $earn_result = tgs_loyalty_earn_points($user_wp_id, $total, [
                    'store_id' => get_current_blog_id(),
                    'reference_id' => (string) $sale_ledger_id,
                    'reference_type' => 'sale_order',
                    'cart_items' => $loyalty_cart_items,
                    'customer_name' => $person_info->local_ledger_person_name,
                    'customer_phone' => $person_info->local_ledger_person_phone,
                ]);

                if (!empty($earn_result['success'])) {
                    $data['points_earned'] = $earn_result['points_earned'] ?? 0;
                    $data['loyalty_tier'] = $earn_result['tier'] ?? '';
                    $data['loyalty_points_after'] = $earn_result['points_after'] ?? ($data['loyalty_points_after'] ?? 0);
                } elseif (!empty($earn_result['message']) && $earn_result['message'] !== 'Không có chính sách tích điểm phù hợp.') {
                    $loyalty_warnings[] = $earn_result['message'];
                }
            } else {
                $loyalty_warnings[] = 'Plugin loyalty chưa sẵn sàng để tích điểm.';
            }

            if (function_exists('tgs_loyalty_consume_issued_vouchers') && !empty($applied_promotions)) {
                $consumed_vouchers = tgs_loyalty_consume_issued_vouchers($applied_promotions, [
                    'sale_ledger_id' => $sale_ledger_id,
                    'sale_code' => $sale_code,
                ]);
                if (!empty($consumed_vouchers)) {
                    $data['consumed_vouchers'] = array_values($consumed_vouchers);
                }
            }

            if (!empty($loyalty_warnings)) {
                $data['loyalty_warnings'] = $loyalty_warnings;
            }
        } catch (Exception $e) {
            $data['loyalty_warnings'] = ['Lỗi tích điểm: ' . $e->getMessage()];
        }

        self::merge_order_meta($sale_ledger_id, [
            'selected_rewards' => $selected_rewards,
            'points_used' => $points_used,
            'points_redeemed' => $data['points_redeemed'] ?? 0,
            'points_earned' => $data['points_earned'] ?? 0,
            'issued_vouchers' => $data['issued_vouchers'] ?? [],
            'consumed_vouchers' => $data['consumed_vouchers'] ?? [],
            'loyalty_points_before' => $data['loyalty_points_before'] ?? 0,
            'loyalty_points_after' => $data['loyalty_points_after'] ?? 0,
            'loyalty_tier' => $data['loyalty_tier'] ?? '',
            'loyalty_warnings' => $data['loyalty_warnings'] ?? [],
        ]);

        return $data;
    }

    /**
     * Tạo phiếu hoàn cho luồng "Hoàn hàng kết hợp đổi trả".
     *
     * Gọi ĐÚNG hook `tgs_pos_commit_return_order` mà màn Đơn hàng dùng cho
     * hoàn thường (TGS_POS_Return_Service::commit()) — một luật hoàn duy
     * nhất, không viết lại việc trừ kho/tính tiền hoàn ở đây.
     *
     * @return array|WP_Error ['return_code','return_ledger_id','refund_total']
     */
    private static function commit_pending_exchange_return(array $pending_exchange, $idempotency_key = '')
    {
        $sale_ledger_id = intval($pending_exchange['sale_ledger_id'] ?? 0);
        $return_items = is_array($pending_exchange['return_items'] ?? null) ? $pending_exchange['return_items'] : [];

        if ($sale_ledger_id <= 0 || empty($return_items)) {
            return new WP_Error('invalid_exchange_return', 'Thiếu dữ liệu phiếu hoàn cho đơn đối trừ.');
        }

        if (!class_exists('TGS_POS_Return_Service')) {
            $file = TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-service.php';
            if (file_exists($file)) {
                require_once $file;
            }
        }
        if (class_exists('TGS_POS_Return_Service')) {
            TGS_POS_Return_Service::register_hooks();
        }

        $idempotency_key = $idempotency_key !== '' ? $idempotency_key : sanitize_text_field((string) ($pending_exchange['idempotency_key'] ?? ''));

        $return_args = [
            'sale_ledger_id' => $sale_ledger_id,
            'export_ledger_id' => intval($pending_exchange['export_ledger_id'] ?? 0),
            'return_items' => $return_items,
            'reason' => sanitize_textarea_field((string) ($pending_exchange['reason'] ?? '')),
            'operator_id' => get_current_user_id(),
            'idempotency_key' => $idempotency_key,
            // Đối trừ luôn chi tiền mặt cho phiếu hoàn — phiếu đối trừ bên
            // phiếu bán mới thu lại đúng bấy nhiêu, cũng tiền mặt.
            'payment_method' => 'cash',
            'auto_complete' => true,
            // Đánh dấu hoàn KÈM ĐỔI TRẢ (đối trừ với phiếu bán mới).
            'is_exchange' => true,
        ];

        $return_result = null;
        do_action_ref_array('tgs_pos_commit_return_order', [$return_args, &$return_result]);

        if (is_wp_error($return_result)) {
            return $return_result;
        }
        if (!is_array($return_result) || empty($return_result['return_code'])) {
            return new WP_Error('exchange_return_failed', 'Không tạo được phiếu hoàn cho đơn đối trừ.');
        }

        $refund_total = round((float) ($return_result['total_return_amount'] ?? 0), 0);

        $quoted_refund = round((float) ($pending_exchange['quoted_refund'] ?? 0), 0);
        if ($quoted_refund > 0 && abs($quoted_refund - $refund_total) >= 1) {
            /*
             * Không chặn: tiền hoàn đã chi đúng theo số THẬT vừa tính (dùng
             * ngay dưới cho phiếu đối trừ). quoted_refund chỉ từng dùng để
             * định kích thước mã QR/Đa HTTT của phần chênh — lệch ở đây nghĩa
             * là công thức tính hoàn phía client và server đang khác nhau,
             * đáng để soát, nhưng không phải lý do dừng một giao dịch đã chi
             * tiền hoàn cho khách.
             */
            error_log(sprintf(
                '[TGS POS] Exchange refund mismatch: quoted %.2f, actual %.2f (return %s, sale %d).',
                $quoted_refund,
                $refund_total,
                $return_result['return_code'],
                $sale_ledger_id
            ));
        }

        return [
            'return_code' => (string) $return_result['return_code'],
            'return_ledger_id' => intval($return_result['return_ledger_id'] ?? 0),
            'refund_total' => $refund_total,
            /*
             * ─── PHIẾU ĐIỀU CHỈNH GIẢM PHẢI THEO RA TỚI QUẦY ────────────────
             *
             * Hook thuế (TGS_Viettel_Invoice_Return_Adjustment::on_return_committed)
             * đã dựng sẵn payload + hàng đợi và gắn vào $return_result. Bản
             * trước hàm này chỉ lấy 3 trường đầu, nên tờ hoá đơn điều chỉnh
             * không bao giờ tới được màn bán — nhân viên đổi trả xong chỉ thấy
             * review phiếu bán, còn phần điều chỉnh nằm im ở màn Gửi thuế.
             *
             * Đây chỉ là ĐƯỜNG DẪN dữ liệu ra: gửi hay không vẫn do người ở
             * quầy bấm, và gửi lỗi cũng không chặn bước sau.
             * Xem docs/hoan-hang-va-hoa-don-dieu-chinh.md
             */
            'tax_adjustment' => is_array($return_result['tax_adjustment'] ?? null)
                ? $return_result['tax_adjustment']
                : ['status' => 'not_required'],
        ];
    }

    /**
     * Chèn dòng phiếu thu "đối trừ" (tiền mặt, đúng số phiếu hoàn) vào ĐẦU
     * initial_receipts, và gắn ghi chú "Phiếu thu đối trừ cho phiếu hoàn ..."
     * lên MỌI dòng phiếu thu của phiếu bán mới.
     *
     * Gọi sau khi prepare_payment_plan_for_immediate_commit() (nếu có) đã
     * chạy — tới đây pending_payment_receipts luôn rỗng vì:
     *   - Đường tiền mặt/không cổng: chưa từng có dòng nào ở đó.
     *   - Đường QR: check_payment_status() đã gộp nó vào initial_receipts
     *     trước khi gọi commit_pos_sale() (xem prepare_payment_plan_for_immediate_commit()).
     * Vẫn gộp phòng hờ nếu còn sót, để không bao giờ ÂM THẦM mất một dòng
     * tiền thật.
     */
    private static function apply_exchange_netting_leg(array $payment_plan, array $return_committed)
    {
        $note = 'Phiếu thu đối trừ cho phiếu hoàn ' . $return_committed['return_code'];
        $refund_total = (float) $return_committed['refund_total'];

        $extra_rows = is_array($payment_plan['initial_receipts'] ?? null) ? $payment_plan['initial_receipts'] : [];
        $leftover_pending = is_array($payment_plan['pending_payment_receipts'] ?? null) ? $payment_plan['pending_payment_receipts'] : [];
        if (!empty($leftover_pending)) {
            $extra_rows = array_merge($extra_rows, $leftover_pending);
        }

        /*
         * MỌI phiếu thu của đơn đối trừ đều gắn hậu tố "(đối trừ)" vào nhãn —
         * dòng tiền mặt đối trừ lẫn dòng phần chênh (QR/thẻ/voucher...). Nhân
         * viên xem lịch sử thanh toán hay bill là thấy ngay đơn này khác đơn
         * bán thường, không phải mở ghi chú mới biết. Không tự sinh khoá
         * (`method`) mới nào — chỉ đổi CHỮ hiển thị, báo cáo theo method vẫn
         * gộp đúng nhóm như cũ.
         */
        foreach ($extra_rows as &$row) {
            $row['note'] = $note;
            $base_label = trim((string) ($row['label'] ?? ''));
            if ($base_label === '') {
                $base_label = self::get_payment_method_label((string) ($row['method'] ?? 'cash'));
            }
            // mb_substr(): "(đối trừ)" có ký tự tiếng Việt nhiều byte, substr()
            // thường cắt theo byte sẽ lệch, dò sai và cộng dồn hậu tố nhiều lần.
            if (mb_substr($base_label, -9, null, 'UTF-8') !== '(đối trừ)') {
                $row['label'] = $base_label . ' (đối trừ)';
            }
        }
        unset($row);

        if ($refund_total > 0) {
            $netting_leg = [
                // KHÔNG phải tiền thật mà là phần ĐỐI TRỪ với phiếu hoàn (trên HTsoft là
                // BANHOANTRADOITRU, không sinh phiếu thu). Method 'doi_tru' = nhóm non-cash
                // -> quỹ tiền mặt KHÔNG đếm (nếu để 'cash' + bỏ phiếu chi thì quỹ dôi tiền).
                'method' => 'doi_tru',
                'amount' => $refund_total,
                'label' => 'Đối trừ công nợ',
                'note' => $note,
                // Đánh dấu: đây là dòng ĐỐI TRỪ (=đúng tiền hoàn), KHÔNG phải tiền thật khách
                // trả. Local vẫn ghi (để phiếu bán hiện đã thu đủ), nhưng khi ĐẨY HTsoft thì
                // bỏ qua (đối trừ ở sổ công nợ với phiếu hoàn) — xem payments_of().
                'offset_netting' => 1,
                // Phiếu hoàn được đối trừ -> để push_order đẩy BANHOANTRADOITRU (link phiếu
                // hoàn ↔ phiếu bán mới) sau khi cả hai đã lên HTsoft.
                'offset_return_ledger_id' => (int) ($return_committed['return_ledger_id'] ?? 0),
            ];
            $extra_rows = array_merge([$netting_leg], $extra_rows);
        }

        $payment_plan['initial_receipts'] = $extra_rows;
        $payment_plan['pending_payment_receipts'] = [];

        if (count($extra_rows) > 1) {
            $payment_plan['is_split_payment'] = 1;
            $payment_plan['payment_method'] = 'split';
            $payment_plan['payment_method_label'] = 'Hỗn hợp';
        } elseif (count($extra_rows) === 1) {
            $payment_plan['payment_method'] = (string) ($extra_rows[0]['method'] ?? 'cash');
            $payment_plan['payment_method_label'] = (string) ($extra_rows[0]['label'] ?? 'Tiền mặt');
        }

        return $payment_plan;
    }

    /**
     * Build payment plan từ payment method và split payments
     * (from main branch)
     */
    /**
     * @param float      $total          Số phải thu của đơn
     * @param array      $split_payments Các dòng thanh toán hỗn hợp
     * @param float|null $cash_received  Tiền mặt THỰC NHẬN (khách đưa − trả lại).
     *                                   null = không phải thu tiền mặt tại quầy.
     */
    private static function build_payment_plan($payment_method, $total, $split_payments = [], $cash_received = null)
    {
        $payment_method = sanitize_text_field((string) $payment_method);
        $total = floatval($total);
        $split_payments = is_array($split_payments) ? $split_payments : [];

        if (!empty($split_payments)) {
            $rows = [];
            $gateway_rows = [];
            foreach ($split_payments as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $row_method = sanitize_text_field($row['method'] ?? 'cash');
                $row_amount = floatval($row['amount'] ?? 0);
                if ($row_amount <= 0) {
                    continue;
                }

                $normalized_row = [
                    'method' => $row_method,
                    'amount' => $row_amount,
                    'label' => sanitize_text_field($row['label'] ?? self::get_payment_method_label($row_method)),
                ];

                $rows[] = $normalized_row;

                if (self::is_woo_gateway($row_method)) {
                    $gateway_rows[] = $normalized_row;
                }
            }

            if (empty($rows)) {
                return new WP_Error('invalid_split_payment', 'Không tìm thấy khoản thanh toán hợp lệ trong chế độ hỗn hợp.');
            }

            if (count($gateway_rows) > 1) {
                return new WP_Error(
                    'multiple_split_gateways',
                    'Chỉ được có 1 dòng ngân hàng trong thanh toán kết hợp.'
                );
            }

            $split_total = array_reduce($rows, static function ($carry, $row) {
                return $carry + floatval($row['amount'] ?? 0);
            }, 0.0);
            if (abs($split_total - $total) >= 1) {
                return new WP_Error('split_payment_mismatch', 'Tổng tiền thanh toán hỗn hợp không khớp với tổng đơn hàng.');
            }

            $is_split_payment = count($rows) > 1;
            $summary_method = $is_split_payment ? 'split' : $rows[0]['method'];
            $initial_receipts = [];
            $pending_payment_receipts = [];
            foreach ($rows as $row) {
                if (self::is_woo_gateway($row['method'] ?? '')) {
                    $pending_payment_receipts[] = $row;
                } else {
                    $initial_receipts[] = $row;
                }
            }

            $online_gateway_id = '';
            if (count($gateway_rows) === 1) {
                $online_gateway_id = $gateway_rows[0]['method'];
            }
            if (count($rows) === 1 && !empty($gateway_rows)) {
                $initial_receipts = [];
                $pending_payment_receipts = $rows;
            }
            $summary_label = $is_split_payment
                ? 'Hỗn hợp'
                : sanitize_text_field($rows[0]['label'] ?? self::get_payment_method_label($rows[0]['method']));

            return [
                'payment_method' => $summary_method,
                'payment_method_label' => $summary_label,
                'initial_receipts' => $initial_receipts,
                'pending_payment_receipts' => $pending_payment_receipts,
                'is_split_payment' => $is_split_payment ? 1 : 0,
                'online_gateway_id' => $online_gateway_id,
            ];
        }

        if (self::is_woo_gateway($payment_method)) {
            return [
                'payment_method' => $payment_method,
                'payment_method_label' => self::get_payment_method_label($payment_method),
                'initial_receipts' => [],
                'pending_payment_receipts' => $total > 0 ? [[
                    'method' => $payment_method,
                    'amount' => $total,
                    'label' => self::get_payment_method_label($payment_method),
                ]] : [],
                'is_split_payment' => 0,
                'online_gateway_id' => $payment_method,
            ];
        }

        $single_label = self::get_payment_method_label($payment_method);

        /*
         * ─── PHIẾU THU GHI THEO TIỀN THẬT VÀO KÉT ───────────────────────────
         *
         * Trước đây luôn ghi bằng tổng đơn, bất kể nhân viên gõ gì ở màn thu
         * tiền. Hậu quả: hoá đơn 345.222 mà khách đưa 346.000 thì quỹ vẫn ghi
         * 345.222 — sổ không bao giờ khớp két; khách trả thiếu thì hệ thống
         * tưởng đã thu đủ, không sinh công nợ.
         *
         * Nay tiền mặt tại quầy ghi ĐÚNG số thực nhận (khách đưa − trả lại).
         * Chênh dương là phần công ty hưởng do làm tròn, chênh âm là khách còn
         * nợ — cả hai đều hiện ra ở báo cáo thay vì bị giấu đi.
         *
         * Chuyển khoản/thẻ/QR giữ nguyên tổng đơn: khách trả đúng số, không có
         * chuyện đưa thừa rồi thối lại.
         */
        $receipt_amount = $total;
        if ($cash_received !== null && self::is_cash_method($payment_method)) {
            $receipt_amount = max(0.0, (float) $cash_received);
        }

        return [
            'payment_method' => $payment_method,
            'payment_method_label' => $single_label,
            'initial_receipts' => $receipt_amount > 0 ? [[
                'method' => $payment_method,
                'amount' => $receipt_amount,
                'label' => $single_label,
            ]] : [],
            'pending_payment_receipts' => [],
            'is_split_payment' => 0,
            'online_gateway_id' => '',
        ];
    }

    /** Hình thức thanh toán có phải tiền mặt tại quầy không */
    private static function is_cash_method($payment_method)
    {
        $method = strtolower(trim((string) $payment_method));

        return $method === '' || $method === 'cash' || $method === 'tien_mat';
    }

    /**
     * Check if payment method is WooCommerce gateway
     */
    private static function is_woo_gateway($method)
    {
        return strpos((string) $method, 'ttck_up_') === 0;
    }

    /** Cờ đánh dấu mã khách gửi lên đã bị đổi (trùng) khi chốt đơn. */
    private static $sale_code_reassigned_from = null;

    /**
     * Generate sale code — dạng tuần tự {mã shop}AA{số} (xem TGS_POS_Sale_Code).
     */
    private static function generate_sale_code()
    {
        /*
         * Dạng đang dùng, tối đa 12 ký tự: {mã shop}AA{số tuần tự} — 2001AA000641.
         * Xem TGS_POS_Sale_Code để biết quy luật và cách chống trùng.
         */
        if (class_exists('TGS_POS_Sale_Code')) {
            return TGS_POS_Sale_Code::generate();
        }

        if (function_exists('tgs_shop_generate_sale_invoice_code')) {
            return tgs_shop_generate_sale_invoice_code();
        }

        $blog_id = get_current_blog_id();

        /*
         * ─── KHÔNG CÓ CHỮ Z TRONG MÃ NGẪU NHIÊN ─────────────────────────────
         *
         * Phiếu tách hàng khuyến mãi được đặt mã bằng cách nối thêm "Z" vào mã
         * phiếu gốc. Nếu mã ngẫu nhiên tự nó kết thúc bằng Z (HD98_9SGEZ,
         * HD98_KTMXZ — có thật) thì hệ thống tưởng đó là phiếu tách và chặn
         * không cho gửi thuế, dù trong đơn không có mã hàng nào đuôi Z.
         *
         * Bỏ hẳn Z khỏi bộ ký tự là hết đường trùng. Mất một ký tự trong 32 ký
         * tự không đáng gì so với việc shop không xuất được hoá đơn.
         */
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXY23456789';
        $suffix = '';
        $max = strlen($chars) - 1;

        for ($i = 0; $i < 5; $i++) {
            $suffix .= $chars[random_int(0, $max)];
        }

        return 'HD' . $blog_id . '_' . $suffix;
    }

    /**
     * Mã phiếu có đang trùng quy ước phiếu tách (đuôi Z) không.
     *
     * Dùng để LOẠI mã đó ngay lúc cấp phát. Đọc hậu tố từ chính POS Order
     * Handler để hai bên không bao giờ hiểu khác nhau.
     */
    private static function sale_code_looks_like_promo_split($sale_code)
    {
        $sale_code = strtoupper(trim((string) $sale_code));
        if ($sale_code === '') {
            return false;
        }

        $suffix = class_exists('TGS_POS_Order_Handler')
            ? strtoupper((string) TGS_POS_Order_Handler::promo_split_code_suffix())
            : 'Z';

        return $suffix !== '' && substr($sale_code, -strlen($suffix)) === $suffix;
    }

    /**
     * Nhận CẢ dạng mới lẫn dạng cũ.
     *
     * Sổ đang có hàng nghìn phiếu mã HD1_A4K9Q. Chỉ nhận dạng mới thì mọi chỗ
     * kiểm tra sẽ coi đơn cũ là mã hỏng — mở lại bill, hoàn hàng, gửi thuế
     * hỏng theo.
     */
    private static function is_valid_sale_code($sale_code)
    {
        if (class_exists('TGS_POS_Sale_Code')) {
            return TGS_POS_Sale_Code::is_valid($sale_code);
        }

        $sale_code = strtoupper(trim((string) $sale_code));

        // Dạng mới {mã shop}{chữ}{số} lẫn dạng cũ {mã shop}AA{5 số} cùng khớp
        // mẫu đầu; mẫu sau là dạng cũ hơn nữa HD{blog_id}_{chuỗi}.
        return (bool) preg_match('/^[A-Z0-9]+[A-Z]\d{3,}Z?$/', $sale_code)
            || (bool) preg_match('/^HD\d+_[A-Z0-9]+$/', $sale_code);
    }

    private static function get_sale_code_reservation_key($sale_code)
    {
        return 'tgs_pos_reserved_sale_code_' . md5(get_current_blog_id() . '|' . strtoupper(trim((string) $sale_code)));
    }

    private static function get_sale_code_reservation_ttl()
    {
        return 30 * MINUTE_IN_SECONDS;
    }

    private static function is_sale_code_already_used($sale_code)
    {
        global $wpdb;

        $sale_code = strtoupper(trim((string) $sale_code));
        if ($sale_code === '') {
            return false;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $existing_id = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id FROM $ledger_table
             WHERE local_ledger_code = %s
             AND local_ledger_type = 10
             AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $sale_code
        ));

        // Chỉ so với PHIẾU BÁN (loại 10): phiếu thu ngày trước mang mã HTsoft cùng dạng
        // (26001AA20500…) không được chiếm số của phiếu bán — xem TGS_POS_Sale_Code.
        return !empty($existing_id);
    }

    private static function get_sale_code_reservation($sale_code)
    {
        if (!self::is_valid_sale_code($sale_code)) {
            return null;
        }

        $reservation = get_transient(self::get_sale_code_reservation_key($sale_code));
        return is_array($reservation) ? $reservation : null;
    }

    private static function reserve_sale_code($sale_code, $user_id = 0)
    {
        $sale_code = strtoupper(trim((string) $sale_code));
        if (!self::is_valid_sale_code($sale_code) || self::is_sale_code_already_used($sale_code)) {
            return false;
        }

        $reservation = [
            'sale_code' => $sale_code,
            'user_id' => max(0, intval($user_id ?: get_current_user_id())),
            'blog_id' => get_current_blog_id(),
            'reserved_at' => time(),
        ];

        return set_transient(
            self::get_sale_code_reservation_key($sale_code),
            $reservation,
            self::get_sale_code_reservation_ttl()
        );
    }

    private static function release_reserved_sale_code($sale_code)
    {
        if (!self::is_valid_sale_code($sale_code)) {
            return;
        }

        delete_transient(self::get_sale_code_reservation_key($sale_code));
    }

    private static function is_sale_code_reserved_for_current_user($sale_code)
    {
        $reservation = self::get_sale_code_reservation($sale_code);
        if (!$reservation) {
            return false;
        }

        return intval($reservation['blog_id'] ?? 0) === get_current_blog_id()
            && intval($reservation['user_id'] ?? 0) === get_current_user_id();
    }

    /**
     * Số phiếu bán kế tiếp để HIỂN THỊ (không tăng bộ đếm). Rơi về
     * issue_reserved_sale_code() nếu lớp cấp mã chưa nạp.
     */
    private static function peek_next_sale_code()
    {
        return self::next_sale_code_for_display();
    }

    /**
     * SỐ PHIẾU KẾ TIẾP để HIỂN THỊ (mở tab mới / gợi ý tab sau khi lưu): bộ đếm của shop là gốc
     * (số cuối đã lưu + 1). KHÔNG chốt số ở đây — chốt là việc của lúc lưu hóa đơn.
     */
    private static function next_sale_code_for_display()
    {
        if (class_exists('TGS_POS_Sale_Code')) {
            $peek = TGS_POS_Sale_Code::peek();
            if ($peek !== '') {
                return $peek;
            }
        }

        return self::issue_reserved_sale_code();
    }

    /**
     * Cấp một mã phiếu bán MỚI, đã tăng bộ đếm nguyên tử + kiểm tra sổ.
     *
     * TGS_POS_Sale_Code::generate() đã lo compare-and-swap và dò trùng trong
     * local_ledger — đó là nguồn sự thật duy nhất.
     *
     * ─── MỖI VÒNG LẶP Ở ĐÂY LÀ MỘT SỐ PHIẾU BỊ ĐỐT ──────────────────────────
     *
     * Bản cũ còn hỏi thêm transient "mã này có ai đặt trước chưa" và quay lại
     * generate() khi có — mà generate() thì tăng bộ đếm thật. Nhân viên bấm gần
     * nhau vài giây là sổ thủng vài số (13, 31–34… mất hẳn) dù chẳng phiếu nào
     * được lưu. Nay gọi ĐÚNG MỘT LẦN: mã sạch thì nhận, hỏng thì trả '' cho
     * caller báo lỗi. Transient chỉ còn là ghi chú mềm, không được phép loại mã.
     */
    private static function issue_reserved_sale_code()
    {
        $sale_code = strtoupper(trim((string) self::generate_sale_code()));

        if ($sale_code === '' || !self::is_valid_sale_code($sale_code)) {
            return '';
        }

        // Mã phiếu bán dạng mới không bao giờ đuôi Z; guard cho chắc.
        if (self::sale_code_looks_like_promo_split($sale_code)) {
            return '';
        }

        if (self::is_sale_code_already_used($sale_code)) {
            return '';
        }

        self::reserve_sale_code($sale_code);

        return $sale_code;
    }

    /**
     * Chốt mã phiếu bán lúc THANH TOÁN.
     *
     * Nhiều tab POS cùng hiển thị một số (peek). Tab nào bấm thanh toán trước
     * thì "nhận" số đó; tab sau tự nhảy sang số kế tiếp và ghi cờ
     * $sale_code_reassigned_from để JS báo cho nhân viên.
     *
     * ─── SỐ PHIẾU KHÔNG ĐƯỢC CHẠY LÙI ───────────────────────────────────────
     *
     * Trước đây điều kiện nhận mã khách gửi lên chỉ là "chưa có trong sổ". Một
     * tab mở lúc 8h00 (peek ra số 14) rồi 8h38 mới bấm thanh toán vẫn được nhận
     * số 14, dù các tab khác đã bán tới 18 — số phiếu chạy lùi 18 → 14, và số
     * 13 thì mất hẳn. Đây chính là hiện tượng lệch mã đã thấy ở shop.
     *
     * Nay mã khách gửi lên chỉ được nhận khi CHỐT ĐƯỢC số chạy đó bằng
     * compare-and-swap (TGS_POS_Sale_Code::claim_sale_sequence) — tức số đó
     * đúng là số kế tiếp NGAY LÚC NÀY. Mã cũ / mã nhảy cóc / thua tranh chấp
     * đều bị bỏ, cấp mã mới bằng issue_sale(). Chốt xong bộ đếm nhảy ngay tại
     * chỗ này, không đợi lưu sổ, nên hai máy bấm cùng giây không thể giữ chung
     * một số.
     */
    private static function claim_or_issue_sale_code($requested_sale_code = '')
    {
        self::$sale_code_reassigned_from = null;
        $requested_sale_code = strtoupper(trim((string) $requested_sale_code));

        if (
            $requested_sale_code !== ''
            && self::is_valid_sale_code($requested_sale_code)
            && !self::sale_code_looks_like_promo_split($requested_sale_code)
            && !self::is_sale_code_already_used($requested_sale_code)
            && self::requested_sale_code_holds_its_turn($requested_sale_code)
        ) {
            return $requested_sale_code;
        }

        $fresh = self::issue_reserved_sale_code();

        if (
            $fresh !== ''
            && $requested_sale_code !== ''
            && $fresh !== $requested_sale_code
        ) {
            self::$sale_code_reassigned_from = $requested_sale_code;
        }

        return $fresh;
    }

    /**
     * Mã khách gửi lên có đúng là "số kế tiếp ngay lúc này" không — và chốt luôn
     * số đó nếu đúng.
     *
     * Trả false (⇒ cấp mã mới) khi:
     *   - mã không phải dạng tuần tự mới, hoặc là mã bill Z;
     *   - mã của SHOP KHÁC (tab mở nhầm site, đồng bộ chéo);
     *   - số chạy đã bị vượt qua (tab để lâu) hoặc nhảy cóc;
     *   - tab khác vừa chốt đúng số đó trước.
     *
     * Lớp cấp mã chưa nạp thì giữ hành vi cũ (nhận mã) — không chặn bán hàng.
     */
    private static function requested_sale_code_holds_its_turn($requested_sale_code)
    {
        if (!class_exists('TGS_POS_Sale_Code')) {
            return true;
        }

        // Chỉ mã thuộc ĐÚNG dãy đang dùng của shop (mã shop + mốc của chế độ
        // đang bật, không phải bill Z) mới được chốt — xem own_series_seq().
        $seq = TGS_POS_Sale_Code::own_series_seq($requested_sale_code);
        if ($seq <= 0) {
            return false;
        }

        return TGS_POS_Sale_Code::claim_sale_sequence($seq);
    }

    /** Mã khách gửi lên có bị đổi ở lần chốt gần nhất không (để trả về JS). */
    public static function last_reassigned_sale_code_from()
    {
        return self::$sale_code_reassigned_from;
    }

    /**
     * Get product stock for POS order
     */
    private static function get_product_stock_for_pos_order($product_id)
    {
        $product_id = intval($product_id);
        if ($product_id <= 0) {
            return null;
        }

        // Đợt chuẩn hoá quà tặng đã lấy tồn gộp một lượt rồi (prime_gift_lookup_cache)
        if (self::$gift_lookup_cache !== null && array_key_exists($product_id, self::$gift_lookup_cache['stock'])) {
            return self::$gift_lookup_cache['stock'][$product_id];
        }

        if (!class_exists('TGS_POS_Ajax_Product')) {
            $product_ajax_file = WP_PLUGIN_DIR . '/tgs_pos/functions/ajax/class-tgs-pos-ajax-product.php';
            if (file_exists($product_ajax_file)) {
                require_once $product_ajax_file;
            }
        }

        if (class_exists('TGS_POS_Ajax_Product') && method_exists('TGS_POS_Ajax_Product', 'get_current_stock')) {
            return max(0, intval(TGS_POS_Ajax_Product::get_current_stock($product_id)));
        }

        return null;
    }

    private static function has_matching_payment_receipt($receipts, $candidate)
    {
        $candidate = self::normalize_payment_receipt_meta_row($candidate);

        foreach ((array) $receipts as $receipt) {
            $normalized = self::normalize_payment_receipt_meta_row($receipt);

            if (
                $normalized['method'] === $candidate['method']
                && abs(((float) $normalized['amount']) - ((float) $candidate['amount'])) < 0.01
                && $normalized['note'] === $candidate['note']
            ) {
                return true;
            }
        }

        return false;
    }

    private static function prepare_payment_plan_for_immediate_commit($payment_plan, $sale_code = '', $wc_order_id = 0)
    {
        $payment_plan = is_array($payment_plan) ? $payment_plan : [];
        $initial_receipts = is_array($payment_plan['initial_receipts'] ?? null)
            ? $payment_plan['initial_receipts']
            : [];
        $pending_receipts = is_array($payment_plan['pending_payment_receipts'] ?? null)
            ? $payment_plan['pending_payment_receipts']
            : [];
        if (empty($pending_receipts)) {
            return $payment_plan;
        }

        $normalized_initial_receipts = [];
        foreach (array_merge($initial_receipts, $pending_receipts) as $receipt) {
            if (!is_array($receipt)) {
                continue;
            }

            $method = sanitize_text_field($receipt['method'] ?? '');
            $amount = floatval($receipt['amount'] ?? 0);
            if ($method === '' || $amount <= 0) {
                continue;
            }

            $normalized_initial_receipts[] = [
                'method' => $method,
                'amount' => $amount,
                'label' => sanitize_text_field($receipt['label'] ?? self::get_payment_method_label($method)),
                'note' => sanitize_textarea_field($receipt['note'] ?? ''),
            ];
        }

        if (empty($normalized_initial_receipts)) {
            return $payment_plan;
        }

        $payment_plan['initial_receipts'] = $normalized_initial_receipts;
        $payment_plan['pending_payment_receipts'] = [];
        $payment_plan['online_gateway_id'] = '';

        if (count($normalized_initial_receipts) > 1) {
            $payment_plan['payment_method'] = 'split';
            $payment_plan['payment_method_label'] = self::get_payment_method_label('split');
            $payment_plan['is_split_payment'] = 1;
        } else {
            $summary_method = sanitize_text_field($normalized_initial_receipts[0]['method']);
            $payment_plan['payment_method'] = $summary_method;
            $payment_plan['payment_method_label'] = sanitize_text_field(
                $normalized_initial_receipts[0]['label'] ?? self::get_payment_method_label($summary_method)
            );
            $payment_plan['is_split_payment'] = 0;
        }

        return $payment_plan;
    }

    private static function sync_pending_online_payment($sale_ledger_id, $wc_order_id)
    {
        global $wpdb;

        $sale_ledger_id = intval($sale_ledger_id);
        $wc_order_id = intval($wc_order_id);
        if ($sale_ledger_id <= 0) {
            return new WP_Error('invalid_sale_ledger', 'Thiếu phiếu bán hàng để đồng bộ thanh toán.');
        }

        $meta = self::get_order_meta($sale_ledger_id);
        $stored_wc_order_id = intval($meta['wc_order_id'] ?? 0);
        if ($stored_wc_order_id > 0 && $wc_order_id > 0 && $stored_wc_order_id !== $wc_order_id) {
            return new WP_Error('payment_order_mismatch', 'Đơn WooCommerce không khớp với phiếu POS cần đồng bộ.');
        }

        $pending_receipts = is_array($meta['pending_payment_receipts'] ?? null)
            ? $meta['pending_payment_receipts']
            : [];
        if (empty($pending_receipts)) {
            $snapshot = self::get_payment_snapshot_from_meta($meta, $meta['payment_method'] ?? 'cash');
            $snapshot['payment_synced'] = true;
            return $snapshot;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $sale_row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_item_id, local_ledger_person_id FROM $ledger_table WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
            $sale_ledger_id
        ));

        if (!$sale_row) {
            return new WP_Error('sale_ledger_not_found', 'Không tìm thấy phiếu bán hàng POS để đồng bộ thanh toán.');
        }

        $existing_receipts = is_array($meta['payment_receipts'] ?? null)
            ? $meta['payment_receipts']
            : [];

        foreach ($pending_receipts as $index => $pending_receipt) {
            $normalized_receipt = self::normalize_payment_receipt_meta_row(
                $pending_receipt,
                $sale_row->local_ledger_code,
                $stored_wc_order_id ?: $wc_order_id
            );

            if (($normalized_receipt['amount'] ?? 0) <= 0 || self::has_matching_payment_receipt($existing_receipts, $normalized_receipt)) {
                continue;
            }

            $placeholder_receipt_id = ($index === 0 && empty($existing_receipts) && count($pending_receipts) === 1)
                ? self::find_placeholder_receipt_id($sale_ledger_id)
                : 0;

            $receipt_result = self::upsert_sale_receipt($sale_row, $normalized_receipt, $placeholder_receipt_id);
            if (is_wp_error($receipt_result)) {
                return $receipt_result;
            }

            $existing_receipts[] = $normalized_receipt;
        }

        $meta_updates = [
            'payment_receipts' => array_values($existing_receipts),
            'pending_payment_receipts' => [],
            'payment_sync_status' => 'paid',
            'payment_paid_at' => current_time('mysql'),
        ];
        self::merge_order_meta($sale_ledger_id, $meta_updates);
        self::invalidate_dashboard_cache();

        $snapshot = self::get_payment_snapshot_from_meta(array_merge($meta, $meta_updates), $meta['payment_method'] ?? 'cash');
        $snapshot['payment_synced'] = true;

        return $snapshot;
    }

    private static function find_placeholder_receipt_id($sale_ledger_id)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $receipt_type = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        return intval($wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_id
             FROM $ledger_table
             WHERE local_ledger_parent_id = %d
               AND local_ledger_type = %d
               AND local_ledger_total_amount <= 0
               AND (is_deleted = 0 OR is_deleted IS NULL)
             ORDER BY local_ledger_id ASC
             LIMIT 1",
            $sale_ledger_id,
            $receipt_type
        )));
    }

    private static function upsert_sale_receipt($sale_row, $receipt_data, $existing_receipt_id = 0)
    {
        global $wpdb;

        $amount = floatval($receipt_data['amount'] ?? 0);
        if ($amount <= 0) {
            return new WP_Error('invalid_receipt_amount', 'Số tiền phiếu thu phải lớn hơn 0.');
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $now = current_time('mysql');
        $current_user_id = get_current_user_id();
        $receipt_method = self::map_payment_method($receipt_data['method'] ?? 'cash');
        $receipt_label = sanitize_text_field($receipt_data['label'] ?? self::get_payment_method_label($receipt_data['method'] ?? 'cash'));
        $receipt_note = sanitize_textarea_field($receipt_data['note'] ?? '');
        $sale_items_json = !empty($sale_row->local_ledger_item_id) ? (string) $sale_row->local_ledger_item_id : null;

        $meta_id = self::upsert_receipt_meta($existing_receipt_id, $receipt_method, $sale_row->local_ledger_code, $receipt_label);

        $ledger_updates = [
            'local_ledger_note' => $receipt_note,
            'local_ledger_total_amount' => $amount,
            'local_ledger_status' => defined('TGS_LEDGER_STATUS_COMPLETED') ? TGS_LEDGER_STATUS_COMPLETED : 4,
            'local_ledger_approver_status' => defined('TGS_APPROVER_STATUS_APPROVED') ? TGS_APPROVER_STATUS_APPROVED : 1,
            'local_ledger_approver_id' => $current_user_id,
            'updated_at' => $now,
        ];
        if ($sale_items_json !== null) {
            $ledger_updates['local_ledger_item_id'] = $sale_items_json;
        }
        if ($meta_id > 0) {
            $ledger_updates['local_ledger_meta_id'] = $meta_id;
        }

        if ($existing_receipt_id > 0) {
            $updated = $wpdb->update(
                $ledger_table,
                $ledger_updates,
                ['local_ledger_id' => intval($existing_receipt_id)]
            );

            if ($updated === false) {
                return new WP_Error('update_receipt_failed', 'Không thể cập nhật phiếu thu QR.');
            }

            if (class_exists('TGS_Shop_Ticket_Helper')) {
                TGS_Shop_Ticket_Helper::add_ticket_log($existing_receipt_id, 'approve', [
                    'approver_id' => $current_user_id,
                    'note' => 'Đồng bộ thanh toán QR từ WooCommerce',
                ], 'Xác nhận thu tiền QR từ POS');
            }

            return intval($existing_receipt_id);
        }

        $receipt_code = self::generate_pos_ticket_code('PT');

        $inserted = $wpdb->insert($ledger_table, array_merge($ledger_updates, [
            'local_ledger_code' => $receipt_code,
            'local_ledger_title' => 'Phiếu thu ' . $receipt_code . ' (Thu tiền từ ' . $sale_row->local_ledger_code . ')',
            'local_ledger_type' => defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7,
            'local_ledger_person_id' => intval($sale_row->local_ledger_person_id ?? 0),
            'local_ledger_parent_id' => intval($sale_row->local_ledger_id ?? 0),
            'user_id' => $current_user_id,
            'is_deleted' => 0,
            'created_at' => $now,
        ]));

        if (!$inserted) {
            return new WP_Error('create_receipt_failed', 'Không thể tạo phiếu thu QR.');
        }

        $receipt_id = intval($wpdb->insert_id);
        if (class_exists('TGS_Shop_Ticket_Helper')) {
            TGS_Shop_Ticket_Helper::add_ticket_log($receipt_id, 'approve', [
                'approver_id' => $current_user_id,
                'note' => 'Đồng bộ thanh toán QR từ WooCommerce',
            ], 'Tự động duyệt phiếu thu QR từ POS');
        }

        return $receipt_id;
    }

    private static function upsert_receipt_meta($receipt_ledger_id, $receipt_method, $sale_code, $receipt_label = '')
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $now = current_time('mysql');

        $meta_payload = [
            'receipt_method' => sanitize_text_field($receipt_method ?: 'cash'),
            'sale_code' => sanitize_text_field($sale_code),
        ];
        if ($receipt_label !== '') {
            $meta_payload['payment_method_label'] = sanitize_text_field($receipt_label);
        }

        $existing_meta_id = 0;
        if ($receipt_ledger_id > 0) {
            $existing_meta_id = intval($wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_id FROM $ledger_table WHERE local_ledger_id = %d",
                intval($receipt_ledger_id)
            )));
        }

        if ($existing_meta_id > 0) {
            $updated = $wpdb->update(
                $meta_table,
                [
                    'local_ledger_meta_value' => wp_json_encode($meta_payload),
                    'updated_at' => $now,
                ],
                ['local_ledger_meta_id' => $existing_meta_id]
            );

            return $updated === false ? 0 : $existing_meta_id;
        }

        $inserted = $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => wp_json_encode($meta_payload),
            'user_id' => get_current_user_id(),
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $inserted ? intval($wpdb->insert_id) : 0;
    }

    private static function has_effective_gift_for_promo(array $promo, array $gift_products)
    {
        $promo_id = (string) ($promo['id'] ?? '');
        if ($promo_id === '') {
            return false;
        }

        foreach ($gift_products as $gift) {
            $gift_promo_id = (string) ($gift['promoId'] ?? '');
            if ($gift_promo_id === '') {
                continue;
            }

            if ($gift_promo_id === $promo_id || strpos($gift_promo_id, $promo_id . '_') === 0) {
                if (intval($gift['quantity'] ?? 0) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function resolve_gift_discount_conflicts(array $applied_promotions, array $gift_products)
    {
        $normalized = [];
        $selected_gift_promotions = [];

        foreach ($applied_promotions as $promo) {
            if (is_array($promo) && self::has_effective_gift_for_promo($promo, $gift_products)) {
                $selected_gift_promotions[] = $promo;
            }
        }

        foreach ($applied_promotions as $promo) {
            if (!is_array($promo)) {
                continue;
            }

            $has_selected_gift = self::has_effective_gift_for_promo($promo, $gift_products);
            $conflicts_with_selected_gift = false;
            foreach ($selected_gift_promotions as $gift_promo) {
                if ((string) ($gift_promo['id'] ?? '') === (string) ($promo['id'] ?? '')) {
                    continue;
                }

                if (self::promotion_allows_stacking($gift_promo) && self::promotion_allows_stacking($promo)) {
                    continue;
                }

                if (self::promotions_conflict_by_sku($gift_promo, $promo)) {
                    $conflicts_with_selected_gift = true;
                    break;
                }
            }

            if (!$has_selected_gift && !$conflicts_with_selected_gift) {
                $normalized[] = $promo;
                continue;
            }

            $result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
            $discount_amount = floatval($result['discount_amount'] ?? 0);

            if ($discount_amount <= 0) {
                $normalized[] = $promo;
                continue;
            }

            $result['discount_amount'] = 0;
            $promo['calculated_result'] = $result;
            $promo['discount_amount'] = 0;
            $promo['gift_discount_resolved'] = 1;
            $normalized[] = $promo;
        }

        return $normalized;
    }

    /**
     * Chặn quà vượt shared pool ngay tại backend.
     *
     * Type 14 cung cấp gift_pool metadata trong calculated_result. POS gửi
     * giftPoolKey trên từng dòng quà, kể cả các dòng Type 2 được chia
     * chung pool. Không im lặng cắt quà: nếu payload vượt giới hạn thì
     * từ chối lưu đơn để thu ngân biết cách sửa.
     */
    private static function validate_shared_gift_pool_quantities(
        array $applied_promotions,
        array $gift_products,
        array $cart_items = [],
        $authoritative_total = 0,
        $customer_id = 0
    )
    {
        global $wpdb;

        /*
         * Dựng lại entitlement từ policy/cart ở server. Không dùng
         * gift_pool_max hoặc gift_entitlement do DevTools gửi lên làm nguồn
         * sự thật, vì cả hai đều nằm trong applied_promotions của client.
         */
        $sale_cart_items = [];
        $sale_item_indexes = [];
        foreach ($cart_items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $is_gift = !empty($item['gift_type'])
                || !empty($item['is_gift'])
                || !empty($item['promotionGiftShadow'])
                || !empty($item['lowestGiftPromotion']);
            if ($is_gift) {
                continue;
            }
            $sale_item_indexes[(string) ($item['cartKey'] ?? $item['displayKey'] ?? '')] = count($sale_cart_items);
            $sale_cart_items[] = $item;
        }

        // Type 15 tách một phần qty khỏi dòng bán. Khôi phục phần đó trước
        // khi gọi engine để entitlement server giống cart trước khi tách quà.
        foreach ($cart_items as $item) {
            if (!is_array($item) || empty($item['lowestGiftPromotion'])) {
                continue;
            }
            $source_key = (string) ($item['promotionGiftSourceCartKey'] ?? $item['sourceCartKey'] ?? '');
            if ($source_key === '' || !isset($sale_item_indexes[$source_key])) {
                continue;
            }
            $index = $sale_item_indexes[$source_key];
            $restore_qty = max(0, intval($item['qty'] ?? 0));
            if ($restore_qty <= 0) {
                continue;
            }
            $sale_cart_items[$index]['qty'] = intval($sale_cart_items[$index]['qty'] ?? 0) + $restore_qty;
            if (is_array($sale_cart_items[$index]['lotBarcodes'] ?? null)) {
                for ($i = 0; $i < $restore_qty; $i++) {
                    $sale_cart_items[$index]['lotBarcodes'][] = 'SERVER_RESTORE_' . $i;
                }
            }
        }

        $authoritative_promotions = [];
        if (function_exists('tgs_selling_policy_get_applicable_promotions') && !empty($sale_cart_items)) {
            $product_ids = [];
            $total_quantity = 0;
            foreach ($sale_cart_items as $item) {
                $product_id = intval($item['tgsProductId'] ?? $item['productId'] ?? 0);
                if ($product_id > 0) {
                    $product_ids[] = $product_id;
                }
                $total_quantity += max(0, intval($item['qty'] ?? 0));
            }
            try {
                $authoritative_promotions = tgs_selling_policy_get_applicable_promotions([
                    'store_id' => get_current_blog_id(),
                    'cart_total' => max(0, floatval($authoritative_total)),
                    'quantity' => $total_quantity,
                    'order_type' => 'retail',
                    'product_ids' => array_values(array_unique($product_ids)),
                    'category_ids' => [],
                    'customer_id' => intval($customer_id),
                    'cart_items' => $sale_cart_items,
                ]);
                $authoritative_promotions = is_array($authoritative_promotions) ? $authoritative_promotions : [];
            } catch (Throwable $e) {
                $authoritative_promotions = [];
            }
        }

        $authoritative_by_id = [];
        foreach ($authoritative_promotions as $promo) {
            if (is_array($promo) && intval($promo['id'] ?? 0) > 0) {
                $authoritative_by_id[intval($promo['id'])] = $promo;
            }
        }

        $policy_ids = [];
        foreach ($applied_promotions as $promo) {
            $id = intval(is_array($promo) ? ($promo['id'] ?? 0) : 0);
            if ($id > 0) {
                $policy_ids[$id] = $id;
            }
        }
        $policy_rows = [];
        if (!empty($policy_ids)) {
            $table = $wpdb->base_prefix . 'global_selling_policy';
            $placeholders = implode(',', array_fill(0, count($policy_ids), '%d'));
            $sql = "SELECT selling_policy_id, selling_policy_type, selling_rules, selling_policy_meta
                FROM {$table} WHERE selling_policy_id IN ({$placeholders})";
            $prepared = call_user_func_array([$wpdb, 'prepare'], array_merge([$sql], array_values($policy_ids)));
            foreach ((array) $wpdb->get_results($prepared) as $row) {
                $policy_rows[intval($row->selling_policy_id)] = $row;
            }
        }

        $pool_by_promo = [];
        foreach ($applied_promotions as $promo) {
            if (!is_array($promo)) {
                continue;
            }

            $promo_id = intval($promo['id'] ?? 0);
            $authoritative = $authoritative_by_id[$promo_id] ?? null;
            $has_authoritative = is_array($authoritative);
            $result = $has_authoritative && is_array($authoritative['calculated_result'] ?? null)
                ? $authoritative['calculated_result']
                : [];
            $stored = $policy_rows[$promo_id] ?? null;
            $stored_meta = $stored ? json_decode((string) ($stored->selling_policy_meta ?? '{}'), true) : [];
            $stored_meta = is_array($stored_meta) ? $stored_meta : [];
            $combination = is_array($stored_meta['gift_combination'] ?? null) ? $stored_meta['gift_combination'] : [];
            $stored_type = intval($stored->selling_policy_type ?? 0);
            $mode = $has_authoritative
                ? sanitize_key((string) ($result['gift_pool_mode'] ?? ''))
                : sanitize_key((string) ($combination['mode'] ?? ''));
            $key = $has_authoritative
                ? sanitize_key((string) ($result['gift_pool_key'] ?? ''))
                : sanitize_key((string) ($combination['pool_key'] ?? ''));
            if ($mode === '' && $stored_type === 14) {
                $mode = 'shared';
            }
            if ($key === '' && $stored_type === 14) {
                $key = 'order_total_gift';
            }
            $entitlement = max(0, intval($result['gift_entitlement'] ?? 0));
            if ($entitlement <= 0 && !$has_authoritative) {
                $client_result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
                $entitlement = max(0, intval($client_result['gift_entitlement'] ?? 0));
            }
            if ($mode !== 'shared' || $key === '') {
                continue;
            }

            $pool_by_promo[$promo_id] = [
                'key' => $key,
                'entitlement' => $entitlement,
                'result' => $result,
            ];
        }

        if (empty($pool_by_promo)) {
            return true;
        }

        $resource_error = self::validate_shared_gift_resource_budget(
            $gift_products,
            $sale_cart_items,
            $pool_by_promo,
            $authoritative_by_id,
            $authoritative_total
        );
        if (is_wp_error($resource_error)) {
            return $resource_error;
        }

        return true;
    }

    /**
     * Kiểm tra tài nguyên thật của các quà trong shared pool.
     *
     * Không dùng max_gifts làm trần tổng nữa. Một quà mua theo dòng tiêu thụ
     * buy_qty_required / gift_qty_per_time đơn vị hàng bán; quà theo bill tiêu
     * thụ một bậc gift_threshold. Nhờ đó cùng một giỏ có thể chia quyền lợi
     * giữa CT mua-hàng-tặng-quà và CT theo doanh thu mà không tạo thêm quyền.
     */
    private static function validate_shared_gift_resource_budget(
        array $gift_products,
        array $sale_cart_items,
        array $pool_by_promo,
        array $authoritative_by_id,
        $authoritative_total
    )
    {
        $source_items = [];
        $source_by_key = [];
        foreach ($sale_cart_items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $cart_key = trim((string) ($item['cartKey'] ?? $item['displayKey'] ?? ''));
            $sku = trim((string) ($item['sku'] ?? $item['product_sku'] ?? ''));
            $qty = max(0, floatval($item['qty'] ?? 0));
            if ($qty <= 0) {
                continue;
            }
            $ratio = max(1, floatval($item['selectedSaleUnitRatio'] ?? $item['unit_ratio'] ?? 1));
            $display_price = floatval($item['price'] ?? $item['db_price_after_tax'] ?? $item['regularPrice'] ?? 0);
            $unit_price = $ratio > 0 ? $display_price / $ratio : $display_price;
            $source = [
                'key' => $cart_key !== '' ? $cart_key : ('source_' . $index),
                'sku' => $sku,
                'qty' => $qty,
                'unit_price' => max(0, $unit_price),
            ];
            $source_items[] = $source;
            $source_by_key[$source['key']] = count($source_items) - 1;
        }

        $source_used = [];
        $used_by_promo = [];
        $total_resource_cost = 0.0;

        $root_promo_id = static function (array $gift): int {
            $parent_id = intval($gift['parentPromoId'] ?? $gift['parent_promo_id'] ?? 0);
            if ($parent_id > 0) {
                return $parent_id;
            }
            preg_match('/^(\d+)/', (string) ($gift['promoId'] ?? ''), $matches);
            return intval($matches[1] ?? 0);
        };

        $resolve_result_group = static function (array $result, array $gift): array {
            $group = $result;
            $promo_key = (string) ($gift['promoId'] ?? '');
            if (preg_match('/_eg(\d+)/', $promo_key, $matches)) {
                $extra_index = intval($matches[1]);
                $extras = is_array($result['extra_gifts'] ?? null) ? $result['extra_gifts'] : [];
                if (isset($extras[$extra_index]) && is_array($extras[$extra_index])) {
                    $group = $extras[$extra_index];
                }
            }
            if (preg_match('/_opt(\d+)/', $promo_key, $matches)) {
                $option_index = intval($matches[1]);
                $options = is_array($group['gift_options'] ?? null) ? $group['gift_options'] : [];
                if (isset($options[$option_index]) && is_array($options[$option_index])) {
                    $group['_selected_option'] = $options[$option_index];
                }
            }
            return $group;
        };

        foreach ($gift_products as $gift) {
            if (!is_array($gift)) {
                continue;
            }
            $promo_id = $root_promo_id($gift);
            $pool = $pool_by_promo[$promo_id] ?? null;
            if (!is_array($pool)) {
                continue;
            }

            $client_pool_key = sanitize_key((string) ($gift['giftPoolKey'] ?? $gift['gift_pool_key'] ?? ''));
            if ($client_pool_key !== '' && $client_pool_key !== $pool['key']) {
                return new WP_Error(
                    'gift_pool_tampered',
                    'Dòng quà có mã nhóm không khớp với chính sách đã lưu.'
                );
            }

            $quantity = max(0, floatval($gift['quantity'] ?? $gift['qty'] ?? 0));
            if ($quantity <= 0) {
                continue;
            }

            $entitlement = max(0, intval($pool['entitlement'] ?? 0));
            $used_by_promo[$promo_id] = ($used_by_promo[$promo_id] ?? 0) + $quantity;
            if ($entitlement > 0 && $used_by_promo[$promo_id] > $entitlement + 1e-9) {
                return new WP_Error(
                    'gift_entitlement_exceeded',
                    'Số lượng quà đã chọn vượt quyền lợi của chương trình.'
                );
            }

            $authoritative = $authoritative_by_id[$promo_id] ?? [];
            $result = is_array($authoritative['calculated_result'] ?? null)
                ? $authoritative['calculated_result']
                : (is_array($pool['result'] ?? null) ? $pool['result'] : []);
            $group = $resolve_result_group($result, $gift);
            $option = is_array($group['_selected_option'] ?? null) ? $group['_selected_option'] : [];

            $scope = strtolower((string) ($group['gift_scope'] ?? $result['gift_scope'] ?? ''));
            $threshold = max(0, floatval($group['gift_threshold'] ?? $result['gift_threshold'] ?? 0));
            $buy_qty = max(0, floatval($group['buy_qty_required'] ?? $result['buy_qty_required'] ?? 0));
            $gift_qty_per_time = max(0, floatval(
                $option['qty']
                ?? $group['gift_qty_per_time']
                ?? $result['gift_qty_per_time']
                ?? $gift['giftQtyPerTime']
                ?? 0
            ));

            if ($scope === 'order' || $threshold > 0) {
                $total_resource_cost += $threshold * $quantity;
                continue;
            }

            if ($buy_qty <= 0 || $gift_qty_per_time <= 0) {
                // Policy cũ không có metadata tài nguyên: entitlement vẫn được
                // kiểm tra, nhưng không đoán bừa chi phí để tránh chặn đơn hợp lệ.
                continue;
            }

            $source_key = trim((string) (
                $gift['sourceCartKey']
                ?? $gift['source_cart_key']
                ?? $gift['parentCartKey']
                ?? $gift['parent_cart_key']
                ?? ''
            ));
            $source_index = $source_key !== '' && isset($source_by_key[$source_key])
                ? $source_by_key[$source_key]
                : null;
            if ($source_index === null) {
                $buy_sku = trim((string) (
                    $gift['giftParentSku']
                    ?? $gift['gift_parent_sku']
                    ?? $gift['buySku']
                    ?? $gift['buy_sku']
                    ?? $group['buy_sku']
                    ?? ''
                ));
                $matches = [];
                foreach ($source_items as $candidate_index => $candidate) {
                    if ($buy_sku !== '' && $candidate['sku'] === $buy_sku) {
                        $matches[] = $candidate_index;
                    }
                }
                if (count($matches) === 1) {
                    $source_index = $matches[0];
                }
            }

            if ($source_index === null || !isset($source_items[$source_index])) {
                return new WP_Error(
                    'gift_source_missing',
                    'Không xác định được hàng bán gắn với quà khuyến mãi.'
                );
            }

            $source = $source_items[$source_index];
            $units_per_gift = $buy_qty / $gift_qty_per_time;
            $source_used[$source_index] = ($source_used[$source_index] ?? 0) + ($units_per_gift * $quantity);
            if ($source_used[$source_index] > $source['qty'] + 1e-9) {
                return new WP_Error(
                    'gift_source_exceeded',
                    'Số lượng quà đã chọn vượt số hàng bán đủ điều kiện.'
                );
            }
            $total_resource_cost += $source['unit_price'] * $units_per_gift * $quantity;
        }

        $available_total = max(0, floatval($authoritative_total));
        if ($total_resource_cost > $available_total + 1e-9) {
            return new WP_Error(
                'gift_resource_exceeded',
                'Tổng quyền lợi quà đã chọn vượt giá trị hàng/đơn hàng đủ điều kiện.'
            );
        }

        return true;
    }

    private static function extract_promotion_sku_scope(array $promo)
    {
        $result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
        $sku_set = [];
        $collect = static function ($values) use (&$sku_set) {
            $items = is_array($values) ? $values : [$values];
            foreach ($items as $raw_value) {
                $sku = trim((string) $raw_value);
                if ($sku !== '') {
                    $sku_set[$sku] = true;
                }
            }
        };

        $collect($result['buy_skus'] ?? []);
        $collect($result['matched_skus'] ?? []);
        $collect($result['buy_sku'] ?? '');

        return array_keys($sku_set);
    }

    private static function promotions_conflict_by_sku(array $left_promo, array $right_promo)
    {
        // Type 14 (quà theo tổng giá trị đơn) là promotion cấp bill, nên
        // không có SKU mua cụ thể để so giao nhau. Khi không cho stack,
        // promotion cấp bill xung đột với mọi policy khác.
        if (self::promotion_is_order_level_gift($left_promo)
            || self::promotion_is_order_level_gift($right_promo)) {
            return true;
        }

        $left_skus = self::extract_promotion_sku_scope($left_promo);
        $right_skus = self::extract_promotion_sku_scope($right_promo);

        if (empty($left_skus) || empty($right_skus)) {
            return false;
        }

        return !empty(array_intersect($left_skus, $right_skus));
    }

    private static function promotion_is_order_level_gift(array $promo)
    {
        $type = sanitize_key((string) ($promo['type'] ?? ''));
        $result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
        $gift_scope = strtolower(trim((string) (
            $promo['gift_scope'] ?? $promo['giftScope'] ?? $result['gift_scope'] ?? ''
        )));

        return $type === 'order_total_gift' || $gift_scope === 'order';
    }

    private static function promotion_allows_stacking(array $promo)
    {
        if (!empty($promo['allow_with_other_policies'])) {
            return true;
        }

        $result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
        return !empty($result['allow_with_other_policies']);
    }

    private static function calculate_applied_promotion_discount_total(array $applied_promotions)
    {
        $total = 0.0;

        foreach ($applied_promotions as $promo) {
            if (!is_array($promo)) {
                continue;
            }

            if (($promo['type'] ?? '') === 'loyalty_points') {
                continue;
            }

            $result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
            $total += floatval($result['discount_amount'] ?? 0);
        }

        return max(0, floor($total));
    }

    private static function filter_effective_applied_promotions(array $applied_promotions, array $gift_products, array $selected_rewards = [], $points_used = 0)
    {
        $filtered = [];

        foreach ($applied_promotions as $promo) {
            if (!is_array($promo)) {
                continue;
            }

            $promo = self::resolve_gift_discount_conflicts([$promo], $gift_products)[0] ?? $promo;
            $type = (string) ($promo['type'] ?? '');
            $result = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
            $discount_amount = floatval($result['discount_amount'] ?? 0);
            $points_earned = intval($result['points_earned'] ?? 0);
            $promo_points_used = intval($promo['points_used'] ?? ($result['points_used'] ?? 0));
            $gift_quantity = intval($result['gift_quantity'] ?? 0);

            $has_effect = false;

            if ($type === 'buy_x_get_y') {
                $has_effect = self::has_effective_gift_for_promo($promo, $gift_products);
            } elseif ($type === 'points_redemption') {
                $has_effect = !empty($selected_rewards) || $promo_points_used > 0 || intval($points_used) > 0;
            } else {
                $has_effect = $discount_amount > 0 || $points_earned > 0 || $promo_points_used > 0 || $gift_quantity > 0;
                if (!$has_effect && !empty($result['gift_product_id'])) {
                    $has_effect = true;
                }
                if (!$has_effect && !empty($result['redeemed'])) {
                    $has_effect = true;
                }
            }

            if ($has_effect) {
                $filtered[] = $promo;
            }
        }

        return $filtered;
    }


    /**
     * Map payment method từ POS sang TGS
     */
    private static function map_payment_method($pos_method)
    {
        if (self::is_woo_gateway($pos_method)) {
            return 'bank_transfer';
        }

        $mapping = [
            'cash' => 'cash',
            'transfer' => 'bank_transfer',
            'bank_transfer' => 'bank_transfer',
            'card' => 'card'
        ];

        return $mapping[$pos_method] ?? 'cash';
    }

    private static function generate_pos_ticket_code($prefix)
    {
        global $wpdb;

        $prefix = strtoupper(trim((string) $prefix));
        if ($prefix === '') {
            $prefix = 'PT';
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $blog_id = get_current_blog_id();
        $date = current_time('ymd');
        $like_pattern = $prefix . $date . '_' . $blog_id . '_%';

        $max_code = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_code
             FROM $ledger_table
             WHERE local_ledger_code LIKE %s
             ORDER BY local_ledger_code DESC
             LIMIT 1",
            $like_pattern
        ));

        $seq = $max_code ? intval(substr((string) $max_code, -4)) + 1 : 1;

        return $prefix . $date . '_' . $blog_id . '_' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Convert payment method id into the label shown on receipts.
     */
    private static function get_payment_method_label($method, $note = '')
    {
        $method = sanitize_text_field((string) $method);
        $note = sanitize_text_field((string) $note);

        if (!empty($note) && preg_match('/QR Payment \((.*?)\)/', $note, $matches)) {
            return self::format_payment_gateway_label($matches[1]);
        }

        if (strpos($method, 'ttck_up_') === 0) {
            return self::format_payment_gateway_label(self::get_gateway_title($method));
        }

        // 'split' không phải một hình thức, nó là "đơn có nhiều hình thức"
        if ($method === 'split') {
            return 'Hỗn hợp';
        }

        if (class_exists('TGS_POS_Payment_Method')) {
            return TGS_POS_Payment_Method::label($method);
        }

        $labels = [
            'cash' => 'Tiền mặt',
            'transfer' => 'QR VTB CT',
            'bank_transfer' => 'QR VTB CT',
            'card' => 'Thẻ',
            'qr' => 'QR CODE',
        ];

        return $labels[$method] ?? strtoupper($method);
    }

    private static function format_payment_gateway_label($label)
    {
        $label = trim((string) $label);
        if ($label === '') {
            return '';
        }
        // THỐNG NHẤT: mọi cổng QR động (ttck_up_* — "QR Đi Bidb", "Quét Mã Đi"…) đều hiện "QR VTB CT",
        // khớp nút chính ở POS và hình thức phiếu thu đẩy HTsoft. Tắt bằng filter nếu cần tên cổng thật.
        if (apply_filters('tgs_pos_unify_qr_gateway_label', true, $label)) {
            return 'QR VTB CT';
        }

        $normalized = preg_replace('/\s+/u', ' ', mb_strtolower($label, 'UTF-8'));
        if ($normalized === null || $normalized === '') {
            return $label;
        }

        if (preg_match('/^quét mã\s+(.+)$/u', $normalized, $matches)) {
            return 'QR ' . mb_convert_case(trim($matches[1]), MB_CASE_TITLE, 'UTF-8');
        }

        return mb_convert_case($normalized, MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * Format payment receipts for response
     * (from main branch)
     */
    private static function format_payment_receipts_for_response($receipts)
    {
        $rows = [];

        foreach ((array) $receipts as $receipt) {
            if (!is_array($receipt)) {
                continue;
            }

            $method = sanitize_text_field($receipt['method'] ?? 'cash');
            $note = sanitize_textarea_field($receipt['note'] ?? '');
            $rows[] = [
                'method' => $method,
                'label' => sanitize_text_field($receipt['label'] ?? self::get_payment_method_label($method, $note)),
                'amount' => floatval($receipt['amount'] ?? 0),
                'note' => $note,
            ];
        }

        return $rows;
    }

    /**
     * Normalize one stored/payment-plan receipt row into a stable shape for sync/comparison.
     */
    private static function normalize_payment_receipt_meta_row($receipt, $sale_code = '', $wc_order_id = 0)
    {
        $receipt = is_array($receipt) ? $receipt : [];

        $method = sanitize_text_field(
            $receipt['method']
            ?? $receipt['payment_method']
            ?? $receipt['receipt_method']
            ?? 'cash'
        );
        $note = sanitize_textarea_field($receipt['note'] ?? '');
        $amount = floatval($receipt['amount'] ?? 0);
        $label = sanitize_text_field($receipt['label'] ?? self::get_payment_method_label($method, $note));

        return [
            'method' => $method,
            'payment_method' => $method,
            'receipt_method' => self::map_payment_method($method),
            'label' => $label,
            'amount' => $amount,
            'note' => $note,
            'sale_code' => sanitize_text_field($receipt['sale_code'] ?? $sale_code),
            'wc_order_id' => intval($receipt['wc_order_id'] ?? $wc_order_id),
        ];
    }

    /**
     * Extract payment snapshot from meta for display
     * (from main branch - giống 100% code gốc)
     */
    private static function get_payment_snapshot_from_meta($meta, $fallback_method = 'cash')
    {
        $meta = is_array($meta) ? $meta : [];
        $raw_payment_method = sanitize_text_field($meta['payment_method'] ?? '');
        $payment_method = $raw_payment_method !== '' ? $raw_payment_method : sanitize_text_field($fallback_method);
        $payment_method_label = sanitize_text_field($meta['payment_method_label'] ?? self::get_payment_method_label($payment_method));
        $payment_receipts = self::format_payment_receipts_for_response($meta['payment_receipts'] ?? []);
        $pending_payment_receipts = self::format_payment_receipts_for_response($meta['pending_payment_receipts'] ?? []);
        $is_split_payment = !empty($meta['is_split_payment']) ? 1 : ((count($payment_receipts) > 1 || $payment_method === 'split') ? 1 : 0);

        if (empty($payment_receipts) && empty($pending_payment_receipts) && $raw_payment_method === '') {
            $payment_method = sanitize_text_field($fallback_method);
            $payment_method_label = self::get_payment_method_label($payment_method);
        } elseif (count($payment_receipts) > 1) {
            $payment_method = 'split';
            $payment_method_label = self::get_payment_method_label('split');
            $is_split_payment = 1;
        } elseif ($raw_payment_method === '' && !empty($payment_receipts[0]['method'])) {
            $payment_method = sanitize_text_field($payment_receipts[0]['method']);
            $payment_method_label = sanitize_text_field($payment_receipts[0]['label'] ?? self::get_payment_method_label($payment_method));
        } elseif ($payment_method_label === '') {
            $payment_method_label = self::get_payment_method_label($payment_method);
        }

        return [
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'payment_receipts' => $payment_receipts,
            'pending_payment_receipts' => $pending_payment_receipts,
            'is_split_payment' => $is_split_payment,
            'payment_sync_status' => sanitize_text_field($meta['payment_sync_status'] ?? (!empty($pending_payment_receipts) ? 'pending' : 'paid')),
        ];
    }

    /**
     * Tổng tiền THẬT đã thu của một đơn — cộng mọi phiếu thu đã ghi nhận.
     *
     * Không dùng tổng đơn: từ nay phiếu thu ghi đúng số vào két, nên chỉ có
     * cộng phiếu thu mới ra được con số đối chiếu với tiền trong ngăn kéo.
     */
    private static function sum_order_paid_amount($payment_receipts)
    {
        $total = 0.0;

        foreach ((array) $payment_receipts as $receipt) {
            if (!is_array($receipt)) {
                continue;
            }
            $total += floatval($receipt['amount'] ?? 0);
        }

        return $total;
    }

    private static function build_payment_snapshot_from_receipt_rows(array $receipt_rows)
    {
        $payment_receipts = [];

        foreach ($receipt_rows as $receipt_row) {
            if (!is_array($receipt_row)) {
                continue;
            }

            $receipt_meta = [];
            if (!empty($receipt_row['receipt_meta_value'])) {
                $decoded_meta = json_decode((string) $receipt_row['receipt_meta_value'], true);
                if (is_array($decoded_meta)) {
                    $receipt_meta = $decoded_meta;
                }
            }

            $method = sanitize_text_field($receipt_meta['receipt_method'] ?? $receipt_meta['payment_method'] ?? '');
            if ($method === '') {
                continue;
            }

            $note = sanitize_textarea_field($receipt_row['local_ledger_note'] ?? '');
            $payment_receipts[] = [
                'method' => $method,
                'label' => sanitize_text_field($receipt_meta['payment_method_label'] ?? self::get_payment_method_label($method, $note)),
                'amount' => floatval($receipt_row['local_ledger_total_amount'] ?? 0),
                'note' => $note,
            ];
        }

        if (empty($payment_receipts)) {
            return [];
        }

        if (count($payment_receipts) > 1) {
            return [
                'payment_method' => 'split',
                'payment_method_label' => self::get_payment_method_label('split'),
                'payment_receipts' => $payment_receipts,
                'pending_payment_receipts' => [],
                'is_split_payment' => 1,
                'payment_sync_status' => 'paid',
            ];
        }

        $payment_method = sanitize_text_field($payment_receipts[0]['method'] ?? 'cash');

        return [
            'payment_method' => $payment_method,
            'payment_method_label' => sanitize_text_field($payment_receipts[0]['label'] ?? self::get_payment_method_label($payment_method)),
            'payment_receipts' => $payment_receipts,
            'pending_payment_receipts' => [],
            'is_split_payment' => 0,
            'payment_sync_status' => 'paid',
        ];
    }

    private static function get_payment_snapshots_from_receipts_by_order_ids(array $order_ids)
    {
        global $wpdb;

        $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
        if (empty($order_ids)) {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $receipt_type = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;
        $placeholders = implode(', ', array_fill(0, count($order_ids), '%d'));

        $sql = "SELECT r.local_ledger_parent_id,
                       r.local_ledger_note,
                       r.local_ledger_total_amount,
                       m.local_ledger_meta_value AS receipt_meta_value
                FROM $ledger_table r
                LEFT JOIN $meta_table m ON r.local_ledger_meta_id = m.local_ledger_meta_id
                WHERE r.local_ledger_type = %d
                  AND r.local_ledger_parent_id IN ($placeholders)
                  AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
                ORDER BY r.local_ledger_parent_id ASC, r.local_ledger_id ASC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, array_merge([$receipt_type], $order_ids)), ARRAY_A);
        if (empty($rows)) {
            return [];
        }

        $grouped_rows = [];
        foreach ($rows as $row) {
            $parent_id = intval($row['local_ledger_parent_id'] ?? 0);
            if ($parent_id <= 0) {
                continue;
            }

            if (!isset($grouped_rows[$parent_id])) {
                $grouped_rows[$parent_id] = [];
            }

            $grouped_rows[$parent_id][] = $row;
        }

        $snapshots = [];
        foreach ($grouped_rows as $parent_id => $receipt_rows) {
            $snapshot = self::build_payment_snapshot_from_receipt_rows($receipt_rows);
            if (!empty($snapshot)) {
                $snapshots[$parent_id] = $snapshot;
            }
        }

        return $snapshots;
    }

    private static function merge_order_meta($ledger_id, $meta_updates)
    {
        global $wpdb;

        $ledger_id = intval($ledger_id);
        $meta_updates = is_array($meta_updates) ? $meta_updates : [];
        if ($ledger_id <= 0 || empty($meta_updates)) {
            return false;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM $ledger_table WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
            $ledger_id
        ));
        if (!$ledger) {
            return false;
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

        foreach ($meta_updates as $key => $value) {
            $meta_value[$key] = $value;
        }

        $now = current_time('mysql');
        if ($meta_id > 0) {
            $wpdb->update(
                $meta_table,
                ['local_ledger_meta_value' => wp_json_encode($meta_value), 'updated_at' => $now],
                ['local_ledger_meta_id' => $meta_id]
            );
            return true;
        }

        $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => wp_json_encode($meta_value),
            'user_id' => get_current_user_id(),
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $meta_id = intval($wpdb->insert_id);
        if ($meta_id <= 0) {
            return false;
        }

        $wpdb->update(
            $ledger_table,
            ['local_ledger_meta_id' => $meta_id],
            ['local_ledger_id' => $ledger_id]
        );

        return true;
    }

    private static function get_order_meta($ledger_id)
    {
        global $wpdb;

        $ledger_id = intval($ledger_id);
        if ($ledger_id <= 0) {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM $ledger_table WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
            $ledger_id
        ));
        if (!$ledger || empty($ledger->local_ledger_meta_id)) {
            return [];
        }

        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM $meta_table WHERE local_ledger_meta_id = %d",
            intval($ledger->local_ledger_meta_id)
        ));
        if (!$raw) {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function normalize_checkout_token($token)
    {
        $token = strtoupper(trim(sanitize_text_field((string) $token)));
        $token = preg_replace('/[^A-Z0-9_:-]/', '', $token);
        $token = is_string($token) ? substr($token, 0, 120) : '';

        return strlen($token) >= 12 ? $token : '';
    }

    private static function find_sale_by_checkout_token($checkout_token)
    {
        global $wpdb;

        $checkout_token = self::normalize_checkout_token($checkout_token);
        if ($checkout_token === '') {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $needle = '%"checkout_token":"' . $wpdb->esc_like($checkout_token) . '"%';

        $sale_row = $wpdb->get_row($wpdb->prepare(
            "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_total_amount
             FROM $ledger_table l
             INNER JOIN $meta_table m ON m.local_ledger_meta_id = l.local_ledger_meta_id
             WHERE l.local_ledger_type = 10
               AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
               AND m.local_ledger_meta_value LIKE %s
             ORDER BY l.local_ledger_id DESC
             LIMIT 1",
            $needle
        ));

        if (!$sale_row) {
            return [];
        }

        $meta = self::get_order_meta(intval($sale_row->local_ledger_id));
        $snapshot = self::get_payment_snapshot_from_meta($meta, $meta['payment_method'] ?? 'cash');

        return [
            'order_id' => intval($sale_row->local_ledger_id),
            'sale_code' => sanitize_text_field($sale_row->local_ledger_code),
            'total' => floatval($sale_row->local_ledger_total_amount),
            'payment_method' => $snapshot['payment_method'] ?? 'cash',
            'payment_method_label' => $snapshot['payment_method_label'] ?? self::get_payment_method_label('cash'),
            'payment_receipts' => $snapshot['payment_receipts'] ?? [],
            'pending_payment_receipts' => $snapshot['pending_payment_receipts'] ?? [],
            'is_split_payment' => !empty($snapshot['is_split_payment']) ? 1 : 0,
            'payment_sync_status' => $snapshot['payment_sync_status'] ?? 'completed',
            'delivery_method' => sanitize_text_field((string) ($meta['delivery_method'] ?? 'Tại chỗ')),
            'checkout_token' => $checkout_token,
            'message' => 'Don da duoc ghi nhan truoc do',
        ];
    }

    /**
     * Yêu cầu thanh toán còn treo của checkout_token này (bản ghi + payload).
     *
     * Tách riêng khỏi find_pending_wc_order_by_checkout_token() vì chỗ gọi cần
     * NGÓ VÀO payload để so với đơn hiện tại, chứ không chỉ cần cái response đã
     * đóng gói sẵn.
     *
     * @return array{payment: array, payload: array}|array Rỗng nếu không có.
     */
    private static function find_pending_payment_by_checkout_token($checkout_token)
    {
        $checkout_token = self::normalize_checkout_token($checkout_token);
        if ($checkout_token === '' || !class_exists('TTCK_API')) {
            return [];
        }

        $payment = TTCK_API::find_payment_by_source('pos', $checkout_token);
        if (!$payment || ($payment['status'] ?? '') !== 'pending' || !empty($payment['is_expired'])) {
            return [];
        }

        $payload = TTCK_API::get_payload(intval($payment['id']));
        if (($payment['payload_status'] ?? '') !== 'pending' || !is_array($payload)) {
            return [];
        }

        return ['payment' => $payment, 'payload' => $payload];
    }

    /**
     * Yêu cầu thanh toán đang treo có còn đúng với đơn đang chốt không.
     *
     * So hai thứ, thiếu một là không dùng lại được:
     *
     *   • Tổng đơn — giỏ hàng đổi thì mã QR cũ ghi sai số tiền.
     *   • Cách chia tiền — cùng tổng nhưng chia lại (45.000 tiền mặt + 405.000
     *     quét mã thay vì 22.222 + 427.778) thì số tiền trên mã QR cũng khác.
     *
     * So bằng "vân tay" chứ không so nguyên mảng: mảng payment_plan còn mang cả
     * nhãn hiển thị, thứ tự khoá cũng có thể khác nhau giữa hai lần dựng.
     */
    private static function pending_payment_matches_order($payload, $payment_plan, $total)
    {
        $payload = is_array($payload) ? $payload : [];

        $old_total = round(floatval($payload['total'] ?? 0), 2);
        $new_total = round(floatval($total), 2);
        if (abs($old_total - $new_total) >= 0.01) {
            return false;
        }

        return self::payment_plan_fingerprint($payload['payment_plan'] ?? [])
            === self::payment_plan_fingerprint($payment_plan);
    }

    /** Chuỗi rút gọn của cách chia tiền: cổng nào, mỗi dòng bao nhiêu. */
    private static function payment_plan_fingerprint($plan)
    {
        $plan = is_array($plan) ? $plan : [];

        $rows = [];
        foreach (['initial_receipts', 'pending_payment_receipts'] as $key) {
            $list = is_array($plan[$key] ?? null) ? $plan[$key] : [];
            foreach ($list as $row) {
                $rows[] = strtolower(trim((string) ($row['method'] ?? '')))
                    . ':' . number_format(floatval($row['amount'] ?? 0), 2, '.', '');
            }
        }
        sort($rows);

        return strtolower(trim((string) ($plan['payment_method'] ?? '')))
            . '|' . strtolower(trim((string) ($plan['online_gateway_id'] ?? '')))
            . '|' . implode(',', $rows);
    }

    private static function find_pending_wc_order_by_checkout_token($checkout_token)
    {
        $checkout_token = self::normalize_checkout_token($checkout_token);
        if ($checkout_token === '' || !class_exists('TTCK_API')) {
            return [];
        }

        $payment = TTCK_API::find_payment_by_source('pos', $checkout_token);
        if (!$payment || ($payment['status'] ?? '') !== 'pending' || !empty($payment['is_expired'])) {
            return [];
        }

        $wc_order_id = intval($payment['id']);
        $pending_args = TTCK_API::get_payload($wc_order_id);
        if ($payment['payload_status'] !== 'pending' || !is_array($pending_args)) {
            return [];
        }

        $payment_plan = is_array($pending_args['payment_plan'] ?? null) ? $pending_args['payment_plan'] : [];
        $qr_data = [
            'qr_url' => $payment['qr_url'],
            'qr_type' => $payment['qr_type'],
            'gateway_info' => $payment['gateway_info'],
        ];

        return [
            'order_id' => 0,
            'sale_code' => sanitize_text_field((string) ($pending_args['sale_code'] ?? '')),
            'wc_order_id' => $wc_order_id,
            'qr_url' => isset($qr_data['qr_url']) ? $qr_data['qr_url'] : '',
            'qr_type' => isset($qr_data['qr_type']) ? $qr_data['qr_type'] : '',
            'gateway_info' => isset($qr_data['gateway_info']) ? $qr_data['gateway_info'] : [],
            'qr_expires_at_ts' => intval($payment['expires_at_ts'] ?? 0),
            'qr_server_now_ts' => intval($payment['server_now_ts'] ?? 0) ?: time(),
            'requires_qr_payment' => true,
            'payment_method' => sanitize_text_field((string) ($payment_plan['payment_method'] ?? 'cash')),
            'payment_method_label' => sanitize_text_field((string) ($payment_plan['payment_method_label'] ?? self::get_payment_method_label('cash'))),
            'payment_receipts' => [],
            'pending_payment_receipts' => self::format_payment_receipts_for_response($payment_plan['pending_payment_receipts'] ?? []),
            'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
            'payment_sync_status' => 'pending',
            'delivery_method' => sanitize_text_field((string) ($pending_args['delivery_method'] ?? 'Tại chỗ')),
            'checkout_token' => $checkout_token,
            'message' => 'Don QR dang cho xac nhan thanh toan',
        ];
    }

    private static function acquire_runtime_lock($key, $ttl = 120)
    {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            return false;
        }

        $option_name = '_tgs_pos_runtime_lock_' . $key;
        $expires_at = intval(get_option($option_name, 0));
        if ($expires_at > 0 && $expires_at < time()) {
            delete_option($option_name);
        }

        return add_option($option_name, time() + max(10, intval($ttl)), '', 'no');
    }

    private static function release_runtime_lock($key)
    {
        $key = sanitize_key((string) $key);
        if ($key === '') {
            return;
        }

        delete_option('_tgs_pos_runtime_lock_' . $key);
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
        $include_stats = sanitize_text_field($_POST['include_stats'] ?? '') === '1';
        $page = max(1, intval($_POST['page'] ?? 1));
        $per_page = max(10, min(200, intval($_POST['per_page'] ?? 25)));
        $column_filters = json_decode(wp_unslash($_POST['column_filters'] ?? '{}'), true);
        $column_filters = is_array($column_filters) ? $column_filters : [];

        $results = [];
        $response_pagination = null;
        $response_stats = null;

        // Tìm trong TGS ledger_person (khách hàng chính thức của hệ thống kho)
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $users_table = $wpdb->base_prefix . 'users'; // wp_users (multisite compatible)

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
            self::ensure_person_optional_columns($person_table);
            $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 2;
            $supplier_type = defined('TGS_PERSON_TYPE_SUPPLIER') ? TGS_PERSON_TYPE_SUPPLIER : 1;
            $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
            $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
            $ledger_table = $wpdb->prefix . 'local_ledger';

            $has_baby_birthdate_column = $wpdb->get_var($wpdb->prepare(
                "SHOW COLUMNS FROM $person_table LIKE %s",
                'local_ledger_person_baby_birthdate'
            )) === 'local_ledger_person_baby_birthdate';
            $baby_birthdate_select = $has_baby_birthdate_column
                ? ', p.local_ledger_person_baby_birthdate'
                : '';

            $has_tax_code_column = $wpdb->get_var($wpdb->prepare(
                "SHOW COLUMNS FROM $person_table LIKE %s",
                'local_ledger_person_tax_code'
            )) === 'local_ledger_person_tax_code';
            $tax_code_select = $has_tax_code_column
                ? ', p.local_ledger_person_tax_code'
                : '';

            // KIỂM TRA: Nếu đang validate phone (query không rỗng), check xem SĐT có thuộc NCC không
            if (!empty($query) && strlen($query) >= 9) {
                $supplier = $wpdb->get_row($wpdb->prepare(
                    "SELECT local_ledger_person_name, local_ledger_person_phone
                     FROM $person_table
                     WHERE (is_deleted = 0 OR is_deleted IS NULL)
                     AND local_ledger_person_type = %d
                     AND local_ledger_person_phone = %s
                     LIMIT 1",
                    $supplier_type,
                    $query
                ));

                if ($supplier) {
                    // SĐT này thuộc về NCC → Trả về error
                    wp_send_json_error([
                        'message' => 'Số điện thoại của "' . $supplier->local_ledger_person_name . '", vui lòng nhập SĐT khác'
                    ]);
                    return;
                }
            }

            // Nếu get_all=1 hoặc query rỗng -> lấy tất cả khách hàng (limit 50)
            if ($get_all === '1' || empty($query)) {
                $where = [
                    '(p.is_deleted = 0 OR p.is_deleted IS NULL)',
                    'p.local_ledger_person_type = %d',
                    "TRIM(COALESCE(p.local_ledger_person_phone, '')) <> ''",
                ];
                $params = [$customer_type];
                $summary_join = '';
                $summary_select = '0 AS order_count, 0 AS total_spent, NULL AS first_purchase_at';
                $summary_order_by = 'p.local_ledger_person_id DESC';

                if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") === $ledger_table) {
                    $summary_join = $wpdb->prepare(
                        " LEFT JOIN (
                            SELECT local_ledger_person_id,
                                   COUNT(*) AS order_count,
                                   COALESCE(SUM(local_ledger_total_amount), 0) AS total_spent,
                                   MIN(CASE
                                       WHEN is_deleted = 0 OR is_deleted IS NULL THEN created_at
                                       ELSE NULL
                                   END) AS first_purchase_at
                            FROM $ledger_table
                            WHERE local_ledger_type = %d
                              AND local_ledger_source = %d
                            GROUP BY local_ledger_person_id
                        ) ls ON ls.local_ledger_person_id = p.local_ledger_person_id ",
                        $type_sale_order,
                        $source_pos
                    );
                    $summary_select = 'COALESCE(ls.order_count, 0) AS order_count, COALESCE(ls.total_spent, 0) AS total_spent, ls.first_purchase_at';
                    $summary_order_by = 'COALESCE(ls.total_spent, 0) DESC, p.local_ledger_person_id DESC';

                    if ($include_stats) {
                        $timezone = function_exists('wp_timezone')
                            ? wp_timezone()
                            : new DateTimeZone(
                                (function_exists('wp_timezone_string') ? wp_timezone_string() : get_option('timezone_string'))
                                ?: 'Asia/Ho_Chi_Minh'
                            );
                        $month_start = current_time('Y-m-01 00:00:00');
                        $month_end = (new DateTimeImmutable($month_start, $timezone))
                            ->modify('+1 month')
                            ->format('Y-m-d H:i:s');
                        $new_customers_current_month = intval($wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*)
                             FROM $person_table p
                             INNER JOIN (
                                 SELECT local_ledger_person_id, MIN(created_at) AS first_purchase_at
                                 FROM $ledger_table
                                 WHERE local_ledger_type = %d
                                   AND local_ledger_source = %d
                                   AND (is_deleted = 0 OR is_deleted IS NULL)
                                 GROUP BY local_ledger_person_id
                             ) first_sale ON first_sale.local_ledger_person_id = p.local_ledger_person_id
                             WHERE (p.is_deleted = 0 OR p.is_deleted IS NULL)
                               AND p.local_ledger_person_type = %d
                               AND TRIM(COALESCE(p.local_ledger_person_phone, '')) <> ''
                               AND first_sale.first_purchase_at >= %s
                               AND first_sale.first_purchase_at < %s",
                            $type_sale_order,
                            $source_pos,
                            $customer_type,
                            $month_start,
                            $month_end
                        )));
                        $response_stats = [
                            'new_customers_current_month' => $new_customers_current_month,
                        ];
                    }
                }

                $filter_name = sanitize_text_field($column_filters['name'] ?? '');
                if ($filter_name !== '') {
                    $where[] = 'p.local_ledger_person_name LIKE %s';
                    $params[] = '%' . $wpdb->esc_like($filter_name) . '%';
                }

                $filter_phone = sanitize_text_field($column_filters['phone'] ?? '');
                if ($filter_phone !== '') {
                    $where[] = 'p.local_ledger_person_phone LIKE %s';
                    $params[] = '%' . $wpdb->esc_like($filter_phone) . '%';
                }

                $filter_email = sanitize_text_field($column_filters['email'] ?? '');
                if ($filter_email !== '') {
                    $where[] = 'p.local_ledger_person_email LIKE %s';
                    $params[] = '%' . $wpdb->esc_like($filter_email) . '%';
                }

                $filter_address = sanitize_text_field($column_filters['address'] ?? '');
                if ($filter_address !== '') {
                    $where[] = 'p.local_ledger_person_address LIKE %s';
                    $params[] = '%' . $wpdb->esc_like($filter_address) . '%';
                }

                $filter_orders = sanitize_text_field($column_filters['orders'] ?? '');
                if ($filter_orders !== '' && $summary_join !== '') {
                    $where[] = 'CAST(COALESCE(ls.order_count, 0) AS CHAR) LIKE %s';
                    $params[] = '%' . $wpdb->esc_like($filter_orders) . '%';
                }

                $filter_total = sanitize_text_field($column_filters['total'] ?? '');
                if ($filter_total !== '' && $summary_join !== '') {
                    $normalized_total = preg_replace('/[^\d]/', '', $filter_total);
                    if ($normalized_total !== '') {
                        $where[] = 'CAST(ROUND(COALESCE(ls.total_spent, 0), 0) AS CHAR) LIKE %s';
                        $params[] = '%' . $wpdb->esc_like($normalized_total) . '%';
                    }
                }

                $filter_first_purchase = sanitize_text_field($column_filters['first_purchase'] ?? '');
                if ($filter_first_purchase !== '' && $summary_join !== '') {
                    $where[] = "(DATE_FORMAT(ls.first_purchase_at, '%%d/%%m/%%Y') LIKE %s
                                OR DATE_FORMAT(ls.first_purchase_at, '%%Y-%%m-%%d') LIKE %s)";
                    $first_purchase_like = '%' . $wpdb->esc_like($filter_first_purchase) . '%';
                    array_push($params, $first_purchase_like, $first_purchase_like);
                }

                if ($query !== '') {
                    $like = '%' . $wpdb->esc_like($query) . '%';
                    $where[] = '(p.local_ledger_person_phone LIKE %s OR p.local_ledger_person_name LIKE %s OR p.local_ledger_person_email LIKE %s OR p.local_ledger_person_address LIKE %s)';
                    array_push($params, $like, $like, $like, $like);
                }

                $where_sql = implode(' AND ', $where);
                $total_sql = "SELECT COUNT(*)
                              FROM $person_table p
                              $summary_join
                              WHERE $where_sql";
                $total_items = intval($wpdb->get_var($wpdb->prepare($total_sql, $params)));
                $total_pages = max(1, (int) ceil($total_items / $per_page));
                $page = min($page, $total_pages);
                $offset = ($page - 1) * $per_page;

                $persons_sql = "SELECT p.local_ledger_person_id, p.local_ledger_person_name, p.local_ledger_person_phone,
                                       p.local_ledger_person_email, p.local_ledger_person_address, p.local_ledger_person_code,
                                       p.user_wp_id, u.user_login{$baby_birthdate_select}{$tax_code_select},
                                       $summary_select
                                FROM $person_table p
                                LEFT JOIN $users_table u ON p.user_wp_id = u.ID
                                $summary_join
                                WHERE $where_sql
                                ORDER BY $summary_order_by
                                LIMIT %d OFFSET %d";
                $persons = $wpdb->get_results($wpdb->prepare($persons_sql, array_merge($params, [$per_page, $offset])));
                $response_pagination = [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total_items' => $total_items,
                    'total_pages' => $total_pages,
                ];
            } elseif (strlen($query) >= 2) {
                // Tìm theo phone hoặc name
                $like = '%' . $query . '%';
                $persons = $wpdb->get_results($wpdb->prepare(
                    "SELECT p.local_ledger_person_id, p.local_ledger_person_name, p.local_ledger_person_phone,
                            p.local_ledger_person_email, p.local_ledger_person_address, p.local_ledger_person_code,
                            p.user_wp_id, u.user_login{$baby_birthdate_select}{$tax_code_select}
                     FROM $person_table p
                     LEFT JOIN $users_table u ON p.user_wp_id = u.ID
                     WHERE (p.is_deleted = 0 OR p.is_deleted IS NULL)
                     AND p.local_ledger_person_type = %d
                     AND (
                            p.local_ledger_person_phone LIKE %s
                            OR p.local_ledger_person_name LIKE %s
                         )
                     ORDER BY p.local_ledger_person_id DESC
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
                if ($get_all !== '1') {
                    foreach ($results as $r) {
                        if ($r['phone'] === $person->local_ledger_person_phone) {
                            $exists = true;
                            break;
                        }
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

                    // Đếm số đơn hàng
                    $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
                    $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
                    $ledger_table = $wpdb->prefix . 'local_ledger';

                    $order_count = $get_all === '1'
                        ? intval($person->order_count ?? 0)
                        : 0;
                    $total_spent = $get_all === '1'
                        ? floatval($person->total_spent ?? 0)
                        : 0;
                    $first_purchase_at = $get_all === '1'
                        ? (string) ($person->first_purchase_at ?? '')
                        : '';
                    if ($get_all !== '1' && $wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") === $ledger_table) {
                        $order_count = intval($wpdb->get_var($wpdb->prepare(
                            "SELECT COUNT(*) FROM $ledger_table
                             WHERE local_ledger_type = %d
                               AND local_ledger_source = %d
                               AND local_ledger_person_id = %d",
                            $type_sale_order,
                            $source_pos,
                            $person->local_ledger_person_id
                        )));
                    }

                    $results[] = [
                        'id' => 'tgs_' . $person->local_ledger_person_id,
                        'name' => $person->local_ledger_person_name ?: 'Khách hàng',
                        'phone' => $person->local_ledger_person_phone ?? '',
                        'address' => $person->local_ledger_person_address ?? '',
                        'email' => $person->local_ledger_person_email ?? '',
                        'tax_code' => $has_tax_code_column ? ($person->local_ledger_person_tax_code ?? '') : '',
                        'baby_birthdate' => $has_baby_birthdate_column ? ($person->local_ledger_person_baby_birthdate ?? '') : '',
                        'is_tgs_customer' => true,
                        'tgs_person_id' => $person->local_ledger_person_id,
                        'user_wp_id' => $person->user_wp_id ?? null,
                        'user_login' => $person->user_login ?? '',
                        'loyalty_points' => $loyalty_points,
                        'order_count' => $order_count,
                        'total_spent' => $total_spent,
                        'first_purchase_at' => $first_purchase_at,
                    ];
                }
            }
        }

        if (is_array($response_pagination)) {
            $points_filter = sanitize_text_field($column_filters['points'] ?? '');
            $orders_filter = sanitize_text_field($column_filters['orders'] ?? '');

            if ($points_filter !== '' || $orders_filter !== '') {
                $results = array_values(array_filter($results, static function ($row) use ($points_filter, $orders_filter) {
                    if ($points_filter !== '' && strpos((string) intval($row['loyalty_points'] ?? 0), $points_filter) === false) {
                        return false;
                    }
                    if ($orders_filter !== '' && strpos((string) intval($row['order_count'] ?? 0), $orders_filter) === false) {
                        return false;
                    }
                    return true;
                }));
            }

            wp_send_json_success([
                'items' => $results,
                'pagination' => $response_pagination,
                'stats' => $response_stats,
            ]);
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
        $baby_birthdate_raw = sanitize_text_field($_POST['baby_birthdate'] ?? '');
        $baby_birthdate = '';
        if ($baby_birthdate_raw !== '') {
            // Chỉ chấp nhận YYYY-MM-DD; ngày không hợp lệ → coi như rỗng (optional field).
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $baby_birthdate_raw, $m)
                && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $baby_birthdate = $baby_birthdate_raw;
            } else {
                wp_send_json_error(['message' => 'Ngày sinh em bé không hợp lệ (định dạng YYYY-MM-DD)']);
            }
        }
        $customer_id = intval($_POST['customer_id'] ?? 0);

        // Phone bắt buộc
        if (empty($phone)) {
            wp_send_json_error(['message' => 'Số điện thoại là bắt buộc']);
        }

        // Validate phone format
        if (!preg_match('/^(0|\+84)[0-9]{9,10}$/', $phone)) {
            wp_send_json_error(['message' => 'Số điện thoại không hợp lệ']);
        }

        // Email optional, nhưng nếu có thì phải valid
        if ($email && !is_email($email)) {
            wp_send_json_error(['message' => 'Email không hợp lệ']);
        }

        $person_table = $wpdb->prefix . 'local_ledger_person';

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") !== $person_table) {
            wp_send_json_error(['message' => 'Bảng khách hàng TGS không tồn tại']);
        }

        self::ensure_person_optional_columns($person_table);

        $has_note_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_note'
        )) === 'local_ledger_person_note';

        $has_baby_birthdate_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_baby_birthdate'
        )) === 'local_ledger_person_baby_birthdate';

        $has_tax_code_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_tax_code'
        )) === 'local_ledger_person_tax_code';

        $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 2;

        if ($customer_id > 0) {
            $existing_customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $person_table
                 WHERE local_ledger_person_id = %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 LIMIT 1",
                $customer_id
            ));

            if (!$existing_customer) {
                wp_send_json_error(['message' => 'Không tìm thấy khách hàng cần cập nhật']);
            }

            $conflict_customer = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $person_table
                 WHERE local_ledger_person_phone = %s
                   AND local_ledger_person_id != %d
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 LIMIT 1",
                $phone,
                $customer_id
            ));

            if ($conflict_customer) {
                wp_send_json_error(['message' => 'Số điện thoại này đã thuộc về một khách hàng khác']);
            }

            $update_data = [
                'local_ledger_person_name' => $name ?: ($existing_customer->local_ledger_person_name ?: 'Khách hàng'),
                'local_ledger_person_phone' => $phone ?: ($existing_customer->local_ledger_person_phone ?? ''),
                'local_ledger_person_address' => $address,
                'local_ledger_person_email' => $email ?: null,
                'updated_at' => current_time('mysql'),
            ];

            if ($has_note_column) {
                $update_data['local_ledger_person_note'] = $note;
            }

            if ($has_baby_birthdate_column) {
                // Cho phép xóa bằng cách gửi rỗng → NULL.
                $update_data['local_ledger_person_baby_birthdate'] = $baby_birthdate !== '' ? $baby_birthdate : null;
            }

            if ($has_tax_code_column) {
                $update_data['local_ledger_person_tax_code'] = $tax_code ?: null;
            }

            $updated = $wpdb->update(
                $person_table,
                $update_data,
                ['local_ledger_person_id' => $customer_id]
            );

            if ($updated === false) {
                wp_send_json_error(['message' => 'Không thể cập nhật khách hàng']);
            }

            $user_wp_id = intval($existing_customer->user_wp_id ?? 0);
            $user_login = '';

            if ($user_wp_id) {
                $wp_user = get_user_by('ID', $user_wp_id);
                if ($wp_user) {
                    $user_login = $wp_user->user_login;
                }
            }

            wp_send_json_success([
                'id' => $customer_id,
                'name' => $update_data['local_ledger_person_name'],
                'phone' => $update_data['local_ledger_person_phone'],
                'address' => $update_data['local_ledger_person_address'],
                'email' => $update_data['local_ledger_person_email'] ?? '',
                'tax_code' => $has_tax_code_column ? $tax_code : '',
                'note' => $has_note_column ? $note : '',
                'baby_birthdate' => $has_baby_birthdate_column ? $baby_birthdate : '',
                'user_wp_id' => $user_wp_id,
                'user_login' => $user_login,
                'updated' => true,
                'message' => 'Cập nhật khách hàng thành công'
            ]);
            return;
        }

        // ========== CHECK LOCAL PHONE UNIQUENESS FIRST ==========
        $existing_local = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $person_table 
             WHERE local_ledger_person_phone = %s 
               AND is_deleted = 0",
            $phone
        ));

        if ($existing_local) {
            // Đã tồn tại trong LOCAL → trả về khách hàng hiện tại
            wp_send_json_success([
                'id' => $existing_local->local_ledger_person_id,
                'name' => $existing_local->local_ledger_person_name ?: 'Khách hàng',
                'phone' => $phone,
                'address' => $existing_local->local_ledger_person_address ?? $address,
                'email' => $existing_local->local_ledger_person_email ?? '',
                'tax_code' => $has_tax_code_column ? ($existing_local->local_ledger_person_tax_code ?? '') : '',
                'note' => $has_note_column ? ($existing_local->local_ledger_person_note ?? '') : '',
                'baby_birthdate' => $has_baby_birthdate_column ? ($existing_local->local_ledger_person_baby_birthdate ?? '') : '',
                'existing' => true,
                'message' => 'Số điện thoại đã tồn tại trong hệ thống'
            ]);
            return;
        }

        // ========== CHECK GLOBAL WP USER BY PHONE ==========
        $existing_wp_user_id = null;
        $existing_wp_email = '';

        if (class_exists('TGS_WP_User_Helper')) {
            $phone_check = TGS_WP_User_Helper::validate_phone_unique($phone);

            if ($phone_check['exists']) {
                // SĐT đã tồn tại trong WP user global → sẽ link tới user này
                $existing_wp_user_id = $phone_check['user_id'];
                $existing_user = get_user_by('ID', $existing_wp_user_id);
                $existing_wp_email = $existing_user ? $existing_user->user_email : '';

                // Lấy billing_first_name nếu có
                $billing_first_name = get_user_meta($existing_wp_user_id, 'billing_first_name', true);
                if ($billing_first_name && !$name) {
                    $name = $billing_first_name;
                }

                // Loại bỏ dummy email @pos.local
                if ($existing_wp_email && strpos($existing_wp_email, '@pos.local') !== false) {
                    $existing_wp_email = '';
                }

                // Nếu user đã có email, bắt buộc dùng email đó
                if ($existing_wp_email && $email && strtolower($email) !== strtolower($existing_wp_email)) {
                    wp_send_json_error(['message' => 'SĐT này đã liên kết với email: ' . $existing_wp_email . '. Vui lòng sử dụng email đó.']);
                }

                // Sử dụng email của WP user nếu có
                if ($existing_wp_email) {
                    $email = $existing_wp_email;
                }
            } else {
                // SĐT chưa tồn tại global - check email unique nếu có nhập email
                if ($email) {
                    $email_check = TGS_WP_User_Helper::validate_email_unique($email);
                    if ($email_check['exists']) {
                        $email_user_id = $email_check['user_id'];
                        $linked_phone = get_user_meta($email_user_id, 'billing_phone', true);
                        wp_send_json_error(['message' => 'Email đã được đăng ký với SĐT: ' . ($linked_phone ?: 'Chưa có')]);
                    }
                }
            }
        }

        // ========== INSERT NEW LOCAL CUSTOMER ==========
        $data = [
            'local_ledger_person_name' => $name ?: 'Khách hàng',
            'local_ledger_person_phone' => $phone,
            'local_ledger_person_address' => $address,
            'local_ledger_person_email' => $email ?: null,
            'local_ledger_person_type' => $customer_type,
            'local_ledger_person_status' => 1,
            'user_id' => get_current_user_id(),
            'is_deleted' => 0,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];

        // Nếu đã có WP user → set user_wp_id
        if ($existing_wp_user_id) {
            $data['user_wp_id'] = $existing_wp_user_id;
        }

        if ($has_note_column) {
            $data['local_ledger_person_note'] = $note;
        }

        if ($has_baby_birthdate_column && $baby_birthdate !== '') {
            $data['local_ledger_person_baby_birthdate'] = $baby_birthdate;
        }

        if ($has_tax_code_column && $tax_code !== '') {
            $data['local_ledger_person_tax_code'] = $tax_code;
        }

        $wpdb->insert($person_table, $data);
        $customer_id = $wpdb->insert_id;

        if (!$customer_id) {
            wp_send_json_error(['message' => 'Không thể tạo khách hàng']);
        }

        // Tạo WordPress user liên kết với person (chỉ khi chưa có WP user)
        $wp_user_id = $existing_wp_user_id;
        if (class_exists('TGS_WP_User_Helper') && !$existing_wp_user_id) {
            $wp_user_result = TGS_WP_User_Helper::handle_person_wp_user($customer_id, $data, true);
            if (is_wp_error($wp_user_result)) {
                error_log('[TGS POS] WP User creation failed for customer #' . $customer_id . ': ' . $wp_user_result->get_error_message());
            } elseif (is_int($wp_user_result) && $wp_user_result > 0) {
                // Lấy user_wp_id từ kết quả tạo WP user
                $wp_user_id = $wp_user_result;
            }
        }

        // Lấy user_login từ user_wp_id hoặc từ person vừa tạo
        $user_login = '';
        if (!$wp_user_id) {
            // Có thể đã được set qua TGS_WP_User_Helper, lấy lại từ DB
            $updated_person = $wpdb->get_row($wpdb->prepare(
                "SELECT user_wp_id FROM $person_table WHERE local_ledger_person_id = %d",
                $customer_id
            ));
            if ($updated_person && $updated_person->user_wp_id) {
                $wp_user_id = intval($updated_person->user_wp_id);
            }
        }

        if ($wp_user_id) {
            $wp_user = get_user_by('ID', $wp_user_id);
            if ($wp_user) {
                $user_login = $wp_user->user_login;
            }
        }

        wp_send_json_success([
            'id' => $customer_id,
            'name' => $name ?: 'Khách hàng',
            'phone' => $phone,
            'address' => $address,
            'email' => $email,
            'tax_code' => $has_tax_code_column ? $tax_code : '',
            'note' => $has_note_column ? $note : '',
            'baby_birthdate' => $has_baby_birthdate_column ? $baby_birthdate : '',
            'user_wp_id' => $wp_user_id,
            'user_login' => $user_login
        ]);
    }

    /**
     * Lấy danh sách đơn POS gần đây (sale_order) từ TGS
     */
    public static function list_orders()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        $page = max(1, intval($_REQUEST['page'] ?? 1));
        $per_page = max(1, intval($_REQUEST['per_page'] ?? 500));
        $filters = self::get_list_order_filters_from_request();
        $prepared_data = self::prepare_list_order_collection($filters);
        $filtered_data = $prepared_data['items'];

        $filtered_total = count($filtered_data);
        $total_pages = max(1, (int) ceil($filtered_total / $per_page));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $per_page;
        $paged_items = array_slice($filtered_data, $offset, $per_page);

        $summary_total = array_reduce($filtered_data, static function ($sum, $order) {
            return $sum + floatval($order['total'] ?? 0);
        }, 0.0);
        $summary_unprinted = count(array_filter($filtered_data, static function ($order) {
            return intval($order['printed'] ?? 0) !== 1;
        }));

        wp_send_json_success([
            'items' => $paged_items,
            'summary' => [
                'total_orders' => $filtered_total,
                'total_revenue' => $summary_total,
                'average_order_value' => $filtered_total > 0 ? ($summary_total / $filtered_total) : 0,
                'unprinted_orders' => $summary_unprinted,
            ],
            'pagination' => [
                'page' => $page,
                'per_page' => $per_page,
                'total_items' => $filtered_total,
                'total_pages' => $total_pages,
                'has_prev' => $page > 1,
                'has_next' => $page < $total_pages,
            ],
            'filter_options' => $prepared_data['filter_options'],
        ]);
    }

    public static function export_orders()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        $format = sanitize_key($_REQUEST['format'] ?? 'csv');
        if (!in_array($format, ['csv', 'excel'], true)) {
            $format = 'csv';
        }

        $filters = self::get_list_order_filters_from_request();
        $prepared_data = self::prepare_list_order_collection($filters);
        $orders = $prepared_data['items'];
        $filename = 'pos-orders-' . gmdate('Ymd-His', current_time('timestamp'));

        if ($format === 'excel') {
            self::stream_list_order_excel_export($orders, $filename . '.xls');
        }

        self::stream_list_order_csv_export($orders, $filename . '.csv');
    }

    public static function dashboard_stats()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        $date_range = self::get_dashboard_date_range_from_request();
        $cache_version = self::get_dashboard_cache_version();
        if (class_exists('TGS_POS_Index_Helper')) {
            TGS_POS_Index_Helper::ensure_dashboard_indexes();
        }

        $cache_key = 'tgs_pos_dashboard_stats_' . md5(implode('|', [
            get_current_blog_id(),
            (string) ($date_range['start'] ?? ''),
            (string) ($date_range['end'] ?? ''),
            $cache_version,
            'v7', // bump: chuẩn hoá nhãn "QR Đi" -> "Chuyển khoản"
        ]));
        $cached_payload = get_transient($cache_key);
        if (is_array($cached_payload)) {
            wp_send_json_success($cached_payload);
        }

        $rows = self::get_dashboard_order_rows($date_range['start'], $date_range['end']);
        $receipt_summary = self::get_dashboard_receipt_summary($date_range['start'], $date_range['end']);
        $return_summary = self::get_dashboard_return_summary($date_range['start'], $date_range['end']);
        $refund_summary = self::get_dashboard_refund_summary($date_range['start'], $date_range['end']);
        $status_map = self::get_list_order_status_map();
        $receipt_payment_snapshots = self::get_payment_snapshots_from_receipts_by_order_ids(array_map(static function ($row) {
            return intval($row['local_ledger_id'] ?? 0);
        }, $rows));
        $orders = [];

        foreach ($rows as $row) {
            $orders[] = self::format_list_order_row($row, $status_map, $receipt_payment_snapshots);
        }

        $summary = [
            'total_revenue' => 0,
            'cash_revenue' => floatval($receipt_summary['cash'] ?? 0),
            'transfer_revenue' => floatval($receipt_summary['transfer'] ?? 0),
            'voucher_revenue' => floatval($receipt_summary['voucher'] ?? 0),
            // Đối trừ của đơn đổi trả là thanh toán công nợ, không phải voucher
            // và cũng không phải tiền thực thu vào két/tài khoản.
            'offset_revenue' => floatval($receipt_summary['offset'] ?? 0),
            /*
             * Chia nhỏ để màn thống kê hiện ngay trong ô: trong 64.555đ voucher
             * có bao nhiêu là 20K, bao nhiêu là 37K. Gộp lại một con số thì
             * muốn biết phải đi mở từng đơn.
             */
            'transfer_breakdown' => array_values($receipt_summary['breakdown']['transfer'] ?? []),
            'voucher_breakdown' => array_values($receipt_summary['breakdown']['voucher'] ?? []),
            /*
             * Hai con số phải tách bạch, trước đây bị lẫn làm một:
             *   orders_amount    — tiền hàng của các đơn (số PHẢI thu)
             *   collected_amount — tiền THẬT đã thu, cộng từ phiếu thu
             *   collected_diff   — chênh: dương là thu dôi (làm tròn, khách bo),
             *                      âm là đang có đơn khách còn nợ
             */
            'orders_amount' => 0,
            'collected_amount' => 0,
            'collected_diff' => 0,
            'total_orders' => count($orders),
            'promo_orders' => 0,
            'return_orders' => intval($return_summary['return_orders'] ?? 0),
            'return_amount' => floatval($return_summary['return_amount'] ?? 0),
            // Phiếu chi hoàn tiền, tính theo ngày tạo phiếu chi.
            'refund_count' => intval($refund_summary['refund_count'] ?? 0),
            'refund_amount' => floatval($refund_summary['refund_amount'] ?? 0),
            'refund_cash' => floatval($refund_summary['refund_cash'] ?? 0),
            'refund_transfer' => floatval($refund_summary['refund_transfer'] ?? 0),
            'net_revenue' => 0,
        ];

        $hourly_breakdown = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $hourly_breakdown[$hour] = [
                'hour' => $hour,
                'hour_label' => sprintf('%02d:00', $hour),
                'orders' => 0,
                'revenue' => 0,
            ];
        }

        foreach ($orders as $order) {
            $summary['total_revenue'] += floatval($order['total'] ?? 0);
            $summary['orders_amount'] += floatval($order['total'] ?? 0);
            $summary['promo_orders'] += intval($order['has_promotions'] ?? 0) === 1 ? 1 : 0;
            $timestamp = strtotime((string) ($order['created_at'] ?? ''));
            if ($timestamp !== false) {
                $hour_key = intval(date('G', $timestamp));
                if (!isset($hourly_breakdown[$hour_key])) {
                    $hourly_breakdown[$hour_key] = [
                        'hour' => $hour_key,
                        'hour_label' => sprintf('%02d:00', $hour_key),
                        'orders' => 0,
                        'revenue' => 0,
                    ];
                }
                $hourly_breakdown[$hour_key]['orders']++;
                $hourly_breakdown[$hour_key]['revenue'] += floatval($order['total'] ?? 0);
            }
        }

        $summary['total_revenue'] = max(0, $summary['total_revenue'] - $summary['return_amount']);

        // Dòng tiền chỉ gồm tiền thật vào/ra: tiền mặt + ngân hàng - phiếu chi.
        // Voucher và đối trừ công nợ là phương tiện tất toán, không phải tiền
        // đi vào két hoặc tài khoản nên tuyệt đối không cộng vào đây.
        $summary['net_revenue'] = $summary['cash_revenue']
            + $summary['transfer_revenue'] - $summary['refund_amount'];

        // Đối chiếu số phải thu của đơn bằng toàn bộ hình thức thanh toán. Voucher
        // và đối trừ không phải dòng tiền, nhưng vẫn làm giảm công nợ của đơn.
        $summary['collected_amount'] = $summary['cash_revenue']
            + $summary['transfer_revenue']
            + ($summary['voucher_revenue'] ?? 0)
            + ($summary['offset_revenue'] ?? 0);
        $summary['collected_diff'] = $summary['collected_amount'] - $summary['orders_amount'];

        $peak_hour = ['hour' => null, 'hour_label' => '', 'orders' => 0, 'revenue' => 0];
        foreach ($hourly_breakdown as $bucket) {
            if (
                $bucket['orders'] > $peak_hour['orders'] ||
                ($bucket['orders'] === $peak_hour['orders'] && $bucket['revenue'] > $peak_hour['revenue'])
            ) {
                $peak_hour = $bucket;
            }
        }

        $payload = [
            'data_version' => $cache_version,
            'date_range' => $date_range,
            'range_label' => $date_range['label'],
            'summary' => $summary,
            'peak_hour' => $peak_hour,
            'hourly_breakdown' => array_values($hourly_breakdown),
            'top_products' => self::get_dashboard_top_products($date_range['start'], $date_range['end']),
            'gift_products' => self::get_dashboard_gift_products($date_range['start'], $date_range['end']),
        ];

        set_transient($cache_key, $payload, 60);
        wp_send_json_success($payload);
    }

    /**
     * Endpoint nhỏ cho dashboard đang mở kiểm tra có dữ liệu mới hay không.
     */
    public static function dashboard_version()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        wp_send_json_success([
            'data_version' => self::get_dashboard_cache_version(),
        ]);
    }

    /**
     * Đọc thuế suất trong catalog cho đúng các mã hàng của đơn.
     *
     * Một truy vấn cho cả đơn, chứ không hỏi từng dòng: quầy đông thì mỗi lần
     * ra đơn thêm chục truy vấn là thấy ngay.
     *
     * @return array [product_id => ['sku' => string, 'tax' => float|null]]
     *               `tax === null` nghĩa là CHƯA KHAI (khác hẳn thuế suất 0%).
     */
    private static function get_catalog_tax_map(array $products_data)
    {
        global $wpdb;

        $ids = [];
        foreach ($products_data as $product) {
            if (!is_array($product)) {
                continue;
            }
            $id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-10 — D002-7: chỉ đổi tên bảng qua tgs_catalog_table() (cờ global = bảng mạng như cũ; chủ chốt 23/11 sửa đường thanh toán).
                "SELECT global_product_name_id, global_product_sku, global_product_tax
                 FROM " . tgs_catalog_table('product') . "
                 WHERE global_product_name_id IN ({$placeholders})",
                ...array_values($ids)
            ),
            ARRAY_A
        );

        $map = [];
        foreach ((array) $rows as $row) {
            $raw_tax = $row['global_product_tax'] ?? null;
            $map[intval($row['global_product_name_id'])] = [
                'sku' => (string) ($row['global_product_sku'] ?? ''),
                'tax' => ($raw_tax === null || $raw_tax === '')
                    ? null
                    : max(0.0, min(100.0, (float) $raw_tax)),
            ];
        }

        return $map;
    }

    /**
     * Những dòng KHÔNG được phép ra đơn: mã không có trong catalog, hoặc có
     * nhưng chưa khai thuế suất.
     *
     * Mã không có trong catalog cũng phải chặn: Order Handler bỏ qua dòng đó
     * (`continue`), nên đơn vẫn lưu nhưng thiếu hàng — khách trả tiền một đằng,
     * phiếu ghi một nẻo.
     */
    private static function find_products_missing_catalog_tax(array $products_data, array $catalog_tax_map)
    {
        $blockers = [];

        foreach ($products_data as $product) {
            if (!is_array($product)) {
                continue;
            }

            $id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            $qty = floatval($product['quantity'] ?? 0);
            if ($id <= 0 || $qty <= 0) {
                continue;
            }

            $sku = (string) ($product['sku'] ?? '');

            if (!array_key_exists($id, $catalog_tax_map)) {
                $blockers[$id] = [
                    'product_id' => $id,
                    'sku' => $sku !== '' ? $sku : ('#' . $id),
                    'reason' => 'không có trong danh mục sản phẩm',
                ];
                continue;
            }

            if ($catalog_tax_map[$id]['tax'] === null) {
                $blockers[$id] = [
                    'product_id' => $id,
                    'sku' => $catalog_tax_map[$id]['sku'] !== '' ? $catalog_tax_map[$id]['sku'] : ($sku !== '' ? $sku : ('#' . $id)),
                    'reason' => 'chưa khai thuế suất',
                ];
            }
        }

        return array_values($blockers);
    }

    /**
     * Tính số phải thu từ payload dòng hàng đã chuẩn hóa cho Order Handler.
     *
     * ⚠️ LÀM TRÒN TỪNG DÒNG RỒI MỚI CỘNG — xem TGS_POS_Money::lam_tron_dong().
     * Bản cũ cộng thô cả phiếu rồi mới làm tròn một lần: `price` gửi lên là giá
     * trước thuế CÒN THẬP PHÂN (21.296,2963), trong khi `discount_amount` và
     * `tax_amount` lại được tính từ tiền hàng ĐÃ LÀM TRÒN, nên mỗi dòng dôi/hụt
     * dưới 0,5đ. Bốn dòng cộng lại vượt 0,5 là tổng đội lên 1đ so với tổng các
     * dòng in trên bill → khách trả đủ mà phiếu vẫn treo "chưa thanh toán 1đ".
     *
     * @return float|null Tổng làm tròn tới đồng, hoặc null nếu không có dòng
     *                    hàng hợp lệ để tạo đơn.
     */
    /**
     * HÀNG MÃ Z LUÔN LÀ 0đ — ép về 0 ngay khi nhận payload.
     *
     * ── VÌ SAO CẦN ─────────────────────────────────────────────────────────
     * Công ty không cho bán hàng đuôi Z lấy tiền: nó là hàng tặng, xuất nội bộ,
     * và không bao giờ được lên hoá đơn thuế — nên mới phải tách sang phiếu
     * riêng. Nhưng bảng giá vẫn có thể trả về một mức giá cho mã đó, và chỉ cần
     * MỘT dòng Z mang giá là hỏng cả dây chuyền:
     *
     *   tiền hàng mã Z > 0
     *     -> TGS_POS_Order_Handler bỏ qua việc tách phiếu (điều kiện $promo_total <= 0)
     *     -> phiếu bán lẫn cả hàng Z
     *     -> màn gửi thuế chặn nguyên đơn, shop không xuất được hoá đơn nào
     *
     * Đơn HD1_RU7RT đã dính đúng vệt này: dòng Q00120119Z giá 74.074 (80.000 đã
     * gồm thuế), gift_type = 0, nên đơn không tách và kẹt luôn ở bước gửi thuế.
     *
     * Chuẩn hoá đặt Ở ĐÂY, trước cổng thuế và trước khi tính tổng, để mọi thứ
     * phía sau (tổng đơn, phiếu thu, phiếu xuất, tách phiếu) đều nhìn thấy đúng
     * một sự thật: dòng Z bằng 0đ.
     */
    private static function force_promo_split_lines_free(array $products_data)
    {
        if (!class_exists('TGS_POS_Order_Handler')) {
            return $products_data;
        }

        foreach ($products_data as $index => $product) {
            if (!is_array($product)) {
                continue;
            }

            if (!TGS_Item_Variant::is_internal($product['sku'] ?? '')) {
                continue;
            }

            $old_price = floatval($product['price'] ?? 0);
            $had_price = $old_price > 0 || floatval($product['discount_amount'] ?? 0) > 0;

            $product['price'] = 0;
            $product['price_before_tax'] = 0;
            $product['discount_value'] = 0;
            $product['discount_amount'] = 0;
            $product['tax_amount'] = 0;
            // Đánh dấu quà để mọi chỗ đọc payload đều hiểu dòng này không thu tiền
            $product['is_gift'] = 1;
            $product['gift_type'] = 1;

            $products_data[$index] = $product;

            if ($had_price) {
                error_log(sprintf(
                    '[TGS POS] Ep hang ma Z ve 0d: SKU %s (client gui gia %s).',
                    (string) ($product['sku'] ?? ''),
                    (string) $old_price
                ));
            }
        }

        return $products_data;
    }

    private static function calculate_order_total_from_products(array $products_data, array $catalog_tax_map = [])
    {
        $total = 0.0;
        $valid_lines = 0;

        foreach ($products_data as $product) {
            if (!is_array($product)) {
                continue;
            }

            $product_id = intval($product['tgs_product_id'] ?? $product['product_id'] ?? 0);
            $quantity = floatval($product['quantity'] ?? 0);
            if ($product_id <= 0 || $quantity <= 0) {
                continue;
            }

            $valid_lines++;

            if (!empty($product['is_gift']) || intval($product['gift_type'] ?? 0) === 1) {
                continue;
            }

            $price = max(0.0, floatval($product['price'] ?? 0));
            $discount_amount = max(0.0, floatval($product['discount_amount'] ?? 0));

            if ($discount_amount <= 0 && floatval($product['discount_value'] ?? 0) > 0) {
                $discount_amount = TGS_POS_Money::discount_to_amount(
                    $quantity,
                    $price,
                    floatval($product['discount_value']),
                    sanitize_text_field($product['discount_type'] ?? 'percent')
                );
            }

            // CK không được vượt tiền hàng, nếu không dòng ra tiền âm và kéo
            // tụt tổng phiếu.
            $discount_amount = min($discount_amount, $price * $quantity);

            /*
             * Thuế suất phải lấy Y HỆT Order Handler (catalog trước, payload
             * chỉ để đối chiếu). Hai bên tính bằng hai thuế suất khác nhau thì
             * tổng phiếu không còn bằng tổng các dòng đã lưu.
             */
            $catalog_tax = $catalog_tax_map[$product_id]['tax'] ?? null;
            $payload_tax = $product['tax_percent'] ?? null;
            $tax_percent = $catalog_tax !== null
                ? $catalog_tax
                : max(0.0, min(100.0, floatval($payload_tax ?? 0)));

            $line = TGS_POS_Money::line($quantity, $price, $discount_amount, $tax_percent);

            // Chỉ nhận tiền thuế client gửi kèm khi thuế suất của nó khớp
            // catalog; lệch nhau là tính lại theo mô hình tiền.
            $payload_tax_matches = $payload_tax !== null && $payload_tax !== ''
                && abs(floatval($payload_tax) - $tax_percent) < 0.00001;
            $tax_amount = (array_key_exists('tax_amount', $product) && $payload_tax_matches)
                ? max(0.0, floatval($product['tax_amount']))
                : $line['thue'];

            $total += TGS_POS_Money::lam_tron_dong($line['tien_hang_sau_ck'] + $tax_amount);
        }

        return $valid_lines > 0 ? self::normalize_money_amount($total) : null;
    }

    private static function get_list_order_filters_from_request()
    {
        $column_filters = json_decode(wp_unslash($_REQUEST['column_filters'] ?? '{}'), true);
        return [
            'search' => sanitize_text_field(wp_unslash($_REQUEST['search'] ?? '')),
            'printed' => sanitize_text_field(wp_unslash($_REQUEST['printed'] ?? 'all')),
            'status' => sanitize_text_field(wp_unslash($_REQUEST['status'] ?? 'all')),
            'date_filter' => sanitize_text_field(wp_unslash($_REQUEST['date_filter'] ?? 'all')),
            'amount_filter' => sanitize_text_field(wp_unslash($_REQUEST['amount_filter'] ?? 'all')),
            'item_count_filter' => sanitize_text_field(wp_unslash($_REQUEST['item_count_filter'] ?? 'all')),
            'payment_filter' => sanitize_text_field(wp_unslash($_REQUEST['payment_filter'] ?? 'all')),
            'promotion_filter' => sanitize_text_field(wp_unslash($_REQUEST['promotion_filter'] ?? 'all')),
            'customer_filter' => sanitize_text_field(wp_unslash($_REQUEST['customer_filter'] ?? 'all')),
            'cashier_filter' => sanitize_text_field(wp_unslash($_REQUEST['cashier_filter'] ?? 'all')),
            'sort' => sanitize_text_field(wp_unslash($_REQUEST['sort'] ?? 'newest')),
            'column_filters' => is_array($column_filters) ? $column_filters : [],
        ];
    }

    private static function get_dashboard_date_range_from_request()
    {
        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
        $preset = sanitize_text_field(wp_unslash($_REQUEST['preset'] ?? 'today'));
        $start_input = sanitize_text_field(wp_unslash($_REQUEST['start_date'] ?? ''));
        $end_input = sanitize_text_field(wp_unslash($_REQUEST['end_date'] ?? ''));

        $start_date = self::parse_dashboard_date_input($start_input, $timezone);
        $end_date = self::parse_dashboard_date_input($end_input, $timezone);

        if (!$start_date || !$end_date) {
            $today = new DateTime('today', $timezone);
            $start_date = clone $today;
            $end_date = clone $today;

            if ($preset === 'yesterday') {
                $start_date->modify('-1 day');
                $end_date->modify('-1 day');
            } elseif ($preset === '7days') {
                $start_date->modify('-6 days');
            } elseif ($preset === 'month') {
                $start_date->modify('first day of this month');
            } else {
                $preset = 'today';
            }
        }

        if ($end_date < $start_date) {
            $end_date = clone $start_date;
        }

        $range_end = clone $end_date;
        $range_end->modify('+1 day');

        $start_label = $start_date->format('d/m/Y');
        $end_label = $end_date->format('d/m/Y');
        $label = $start_label === $end_label
            ? 'Đang hiển thị dữ liệu ngày ' . $start_label . '.'
            : 'Đang hiển thị dữ liệu từ ' . $start_label . ' đến ' . $end_label . '.';

        return [
            'preset' => $preset,
            'start' => $start_date->format('Y-m-d 00:00:00'),
            'end' => $range_end->format('Y-m-d 00:00:00'),
            'start_date' => $start_date->format('Y-m-d'),
            'end_date' => $end_date->format('Y-m-d'),
            'label' => $label,
        ];
    }

    private static function parse_dashboard_date_input($value, DateTimeZone $timezone)
    {
        $value = trim((string) $value);
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = DateTime::createFromFormat('!Y-m-d', $value, $timezone);
        if (!$date || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }

    private static function get_dashboard_item_qty_expression($item_table)
    {
        global $wpdb;

        static $column_cache = [];

        if (!isset($column_cache[$item_table])) {
            $column_cache[$item_table] = [
                'local_ledger_item_qty' => $wpdb->get_var($wpdb->prepare(
                    "SHOW COLUMNS FROM $item_table LIKE %s",
                    'local_ledger_item_qty'
                )) === 'local_ledger_item_qty',
                'quantity' => $wpdb->get_var($wpdb->prepare(
                    "SHOW COLUMNS FROM $item_table LIKE %s",
                    'quantity'
                )) === 'quantity',
            ];
        }

        $has_local_item_qty_column = !empty($column_cache[$item_table]['local_ledger_item_qty']);
        $has_quantity_column = !empty($column_cache[$item_table]['quantity']);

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

    private static function get_list_order_item_count_expression($item_table)
    {
        global $wpdb;

        $has_unit_quantity_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'local_ledger_item_unit_quantity'
        )) === 'local_ledger_item_unit_quantity';
        $has_unit_ratio_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'local_ledger_item_unit_ratio'
        )) === 'local_ledger_item_unit_ratio';
        $has_local_item_qty_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'local_ledger_item_qty'
        )) === 'local_ledger_item_qty';
        $has_quantity_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'quantity'
        )) === 'quantity';

        if ($has_local_item_qty_column && $has_quantity_column) {
            $base_qty_expression = 'COALESCE(li.local_ledger_item_qty, li.quantity)';
        } elseif ($has_local_item_qty_column) {
            $base_qty_expression = 'li.local_ledger_item_qty';
        } elseif ($has_quantity_column) {
            $base_qty_expression = 'li.quantity';
        } else {
            $base_qty_expression = '1';
        }

        if ($has_unit_quantity_column) {
            $unit_qty_expression = 'NULLIF(li.local_ledger_item_unit_quantity, 0)';
            $fallback_expression = $base_qty_expression !== '1'
                ? "COALESCE($unit_qty_expression, $base_qty_expression)"
                : "COALESCE($unit_qty_expression, 1)";

            if ($has_unit_ratio_column && $base_qty_expression !== '1') {
                return "CASE
                    WHEN $unit_qty_expression IS NOT NULL
                     AND li.local_ledger_item_unit_quantity > 0
                     AND li.local_ledger_item_unit_quantity < 1
                     AND COALESCE(li.local_ledger_item_unit_ratio, 0) > 0
                     AND ($base_qty_expression / li.local_ledger_item_unit_ratio) > li.local_ledger_item_unit_quantity
                    THEN $base_qty_expression / li.local_ledger_item_unit_ratio
                    ELSE $fallback_expression
                END";
            }

            return $fallback_expression;
        }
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

    private static function get_dashboard_order_rows($start, $end)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $users_table = $wpdb->users;
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger không tồn tại']);
        }

        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $sql = "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                       l.local_ledger_note, l.local_ledger_parent_id, l.user_id,
                       p.local_ledger_person_name, p.local_ledger_person_phone, p.user_wp_id,
                       customer_user.user_login AS customer_user_login,
                       cashier_user.display_name AS cashier_display_name,
                       cashier_user.user_login AS cashier_user_login,
                       m.local_ledger_meta_value
                FROM $ledger_table l
                LEFT JOIN $person_table p ON l.local_ledger_person_id = p.local_ledger_person_id
                LEFT JOIN $users_table customer_user ON p.user_wp_id = customer_user.ID
                LEFT JOIN $users_table cashier_user ON l.user_id = cashier_user.ID
                LEFT JOIN $meta_table m ON l.local_ledger_meta_id = m.local_ledger_meta_id
                WHERE l.local_ledger_type = %d
                  AND l.local_ledger_source = %d
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                  AND l.created_at >= %s
                  AND l.created_at < %s
                ORDER BY l.created_at ASC, l.local_ledger_id ASC";

        $rows = $wpdb->get_results($wpdb->prepare($sql, [
            $type_sale_order,
            $source_pos,
            $start,
            $end
        ]), ARRAY_A) ?: [];

        return self::attach_dashboard_order_item_aggregates($rows, $ledger_table, $item_table);
    }

    private static function attach_dashboard_order_item_aggregates(array $rows, $ledger_table, $item_table)
    {
        global $wpdb;

        if (empty($rows)) {
            return [];
        }

        $order_ids = array_values(array_unique(array_filter(array_map(static function ($row) {
            return intval($row['local_ledger_id'] ?? 0);
        }, $rows))));
        if (empty($order_ids)) {
            return $rows;
        }

        $item_qty_expression = self::get_dashboard_item_qty_expression($item_table);
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 2;
        $placeholders = implode(', ', array_fill(0, count($order_ids), '%d'));

        $child_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT parent_l.local_ledger_id AS order_id,
                    COALESCE(MAX(child_l.local_ledger_id), parent_l.local_ledger_id) AS item_ledger_id
             FROM $ledger_table parent_l
             LEFT JOIN $ledger_table child_l
               ON child_l.local_ledger_parent_id = parent_l.local_ledger_id
              AND child_l.local_ledger_type = %d
              AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
             WHERE parent_l.local_ledger_id IN ($placeholders)
             GROUP BY parent_l.local_ledger_id",
            ...array_merge([$type_sale], $order_ids)
        ), ARRAY_A) ?: [];

        $item_ledger_map = [];
        $item_ledger_ids = [];
        foreach ($child_rows as $child_row) {
            $order_id = intval($child_row['order_id'] ?? 0);
            $item_ledger_id = intval($child_row['item_ledger_id'] ?? 0);
            if ($order_id <= 0 || $item_ledger_id <= 0) {
                continue;
            }
            $item_ledger_map[$order_id] = $item_ledger_id;
            $item_ledger_ids[$item_ledger_id] = $item_ledger_id;
        }

        if (empty($item_ledger_ids)) {
            foreach ($rows as &$row) {
                $row['item_count'] = 0;
                $row['gift_item_count'] = 0;
            }
            unset($row);

            return $rows;
        }

        $gift_note_like = '%Quà tặng KM%';
        $gift_meta_true_like = '%"is_gift":true%';
        $gift_meta_one_like = '%"is_gift":1%';
        $item_ledger_placeholders = implode(', ', array_fill(0, count($item_ledger_ids), '%d'));

        $aggregate_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT li.local_ledger_id AS item_ledger_id,
                    COALESCE(SUM($item_qty_expression), 0) AS item_count,
                    SUM(
                        CASE
                            WHEN COALESCE(li.local_ledger_item_gift_type, 0) = 1
                              OR li.local_ledger_item_note LIKE %s
                              OR li.local_ledger_item_meta LIKE %s
                              OR li.local_ledger_item_meta LIKE %s
                            THEN 1
                            ELSE 0
                        END
                    ) AS gift_item_count
             FROM $item_table li
             WHERE li.local_ledger_id IN ($item_ledger_placeholders)
               AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
             GROUP BY li.local_ledger_id",
            ...array_merge([$gift_note_like, $gift_meta_true_like, $gift_meta_one_like], array_values($item_ledger_ids))
        ), ARRAY_A) ?: [];

        $aggregate_map = [];
        foreach ($aggregate_rows as $aggregate_row) {
            $aggregate_map[intval($aggregate_row['item_ledger_id'] ?? 0)] = [
                'item_count' => floatval($aggregate_row['item_count'] ?? 0),
                'gift_item_count' => intval($aggregate_row['gift_item_count'] ?? 0),
            ];
        }

        foreach ($rows as &$row) {
            $order_id = intval($row['local_ledger_id'] ?? 0);
            $item_ledger_id = intval($item_ledger_map[$order_id] ?? $order_id);
            $aggregate = $aggregate_map[$item_ledger_id] ?? ['item_count' => 0, 'gift_item_count' => 0];
            $row['item_count'] = $aggregate['item_count'];
            $row['gift_item_count'] = $aggregate['gift_item_count'];
        }
        unset($row);

        return $rows;
    }

    /** Tổng tiền thực thu trong kỳ, lọc theo ngày tạo phiếu thu. */
    private static function get_dashboard_receipt_summary($start, $end)
    {
        global $wpdb;

        $summary = [
            'cash' => 0,
            'transfer' => 0,
            'voucher' => 0,
            'offset' => 0,
            // Chia nhỏ trong từng nhóm: nhóm => [khoá hình thức => [label, amount]]
            'breakdown' => [],
        ];
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        if (
            $wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table
            || $wpdb->get_var("SHOW TABLES LIKE '$meta_table'") !== $meta_table
        ) {
            return $summary;
        }

        $receipt_type = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;
        $sale_type = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.local_ledger_total_amount, r.local_ledger_note,
                    m.local_ledger_meta_value
             FROM $ledger_table r
             INNER JOIN $ledger_table sale
                ON sale.local_ledger_id = r.local_ledger_parent_id
             LEFT JOIN $meta_table m
                ON m.local_ledger_meta_id = r.local_ledger_meta_id
             WHERE r.local_ledger_type = %d
               AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
               AND sale.local_ledger_type = %d
               AND sale.local_ledger_source = %d
               AND (sale.is_deleted = 0 OR sale.is_deleted IS NULL)
               AND r.created_at >= %s
               AND r.created_at < %s",
            $receipt_type,
            $sale_type,
            $source_pos,
            $start,
            $end
        ), ARRAY_A) ?: [];

        foreach ($rows as $row) {
            $amount = floatval($row['local_ledger_total_amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $meta = json_decode((string) ($row['local_ledger_meta_value'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];

            /*
             * Hình thức GỐC (voucher_20k, ttck_up_mb…) để chia nhỏ trong nhóm.
             * Phiếu cũ chưa có khoá này thì chỉ còn khoá đã gộp — vẫn xếp đúng
             * nhóm, chỉ là không tách ra được, hiện dưới tên chung của nó.
             */
            $source_method = $meta['receipt_method_source']
                ?? $meta['receipt_method']
                ?? $meta['payment_method']
                ?? 'cash';

            $method = self::normalize_list_order_payment_method(
                $meta['receipt_method'] ?? $meta['payment_method'] ?? 'cash'
            );

            // Phiếu thu kỹ thuật của đơn đổi trả chỉ dùng để khép công nợ giữa
            // phiếu hoàn và đơn bán mới. Không xếp nó vào Voucher hay tiền thu.
            if ($method === 'doi_tru' || !empty($meta['offset_netting'])) {
                $summary['offset'] += $amount;
                continue;
            }

            /*
             * Xếp theo NHÓM của danh mục chung, không liệt kê tay từng khoá.
             *
             * Bản trước liệt kê tay nên khoản nào không thuộc hai danh sách đó
             * (voucher chẳng hạn) rơi ra ngoài luôn: doanh thu cuối ngày thiếu
             * đúng bằng số đó mà không ô nào hiện ra.
             */
            $group = class_exists('TGS_POS_Payment_Method')
                ? TGS_POS_Payment_Method::group($method)
                : ($method === 'cash' ? 'cash' : 'transfer');

            if (!isset($summary[$group])) {
                $group = 'transfer';
            }
            $summary[$group] += $amount;

            $label = trim((string) ($meta['payment_method_label'] ?? ''));

            /*
             * Khoá gom nhóm cho phần chia nhỏ.
             *
             * Phiếu MỚI có hình thức gốc thì gom theo nó. Phiếu CŨ chỉ còn khoá
             * đã gộp — cả hai loại voucher đều là 'voucher' — nhưng mỗi phiếu
             * vẫn giữ NHÃN riêng lúc bán ("Voucher 20K - TGS Dokma"). Gom theo
             * nhãn thì mấy đơn cũ vẫn tách ra được, thay vì dồn hết vào một
             * dòng chung chung.
             */
            if ($label === '') {
                $label = class_exists('TGS_POS_Payment_Method')
                    ? TGS_POS_Payment_Method::label($source_method)
                    : strtoupper((string) $source_method);
            }

            /*
             * CHUẨN HOÁ nhãn cổng QR ngân hàng -> "Chuyển khoản" cho NHẤT QUÁN.
             * Đơn cũ lưu nhãn "QR Đi" (ttck_up_vietinbank/mbbank…), đơn mới đã là
             * "Chuyển khoản" -> gom về một tên. Giữ hậu tố "(đối trừ)" nếu có. POS
             * AGR CT / POS VTB CN (thẻ) và voucher KHÔNG đụng (nhãn riêng, giữ tách).
             */
            if (stripos((string) $source_method, 'ttck_up_') === 0 || mb_stripos($label, 'qr đi') !== false) {
                $label = 'QR VTB CT' . ((mb_stripos($label, 'đối trừ') !== false) ? ' (đối trừ)' : '');
            }

            /*
             * Gom theo NHÃN HIỂN THỊ, không theo khoá gốc.
             *
             * Cùng "Chuyển khoản" nhưng khác nguồn (bank_transfer vs cổng QR
             * ttck_up_*) trước đây ra HAI dòng "Chuyển khoản" trùng tên. Gom theo
             * nhãn thì gộp làm một; còn HTTT đồng bộ (POS AGR CT, POS VTB CN…) và
             * từng loại voucher vẫn tách vì nhãn khác nhau -> thống kê đủ hình thức.
             */
            $key = 'label:' . mb_strtolower($label);

            if (!isset($summary['breakdown'][$group][$key])) {
                $summary['breakdown'][$group][$key] = ['label' => $label, 'amount' => 0];
            }
            $summary['breakdown'][$group][$key]['amount'] += $amount;
        }

        return $summary;
    }

    /**
     * Tổng phiếu chi hoàn tiền cho khách trong kỳ.
     *
     * Khác get_dashboard_return_summary(): ở đây lọc theo created_at của CHÍNH
     * phiếu chi (thời điểm bấm tạo phiếu, lưu vào DB), không phải ngày của
     * phiếu hoàn cha. Hai mốc này lệch nhau khi phiếu hoàn được lập hôm trước
     * mà tiền tới hôm sau mới chi.
     */
    private static function get_dashboard_refund_summary($start, $end)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        $summary = [
            'refund_count' => 0,
            'refund_amount' => 0,
            'refund_cash' => 0,
            'refund_transfer' => 0,
        ];

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            return $summary;
        }

        $payment_type = defined('TGS_LEDGER_TYPE_PAYMENT') ? TGS_LEDGER_TYPE_PAYMENT : 8;
        $return_type = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $has_meta = $wpdb->get_var("SHOW TABLES LIKE '$meta_table'") === $meta_table;
        $meta_select = $has_meta ? 'm.local_ledger_meta_value' : 'NULL AS local_ledger_meta_value';
        $meta_join = $has_meta
            ? "LEFT JOIN $meta_table m ON m.local_ledger_meta_id = p.local_ledger_meta_id"
            : '';

        // INNER JOIN sang phiếu hoàn để chỉ lấy phiếu chi sinh ra từ hoàn hàng,
        // không dính các phiếu chi khác cùng type.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.local_ledger_total_amount, $meta_select
             FROM $ledger_table p
             INNER JOIN $ledger_table r
                ON r.local_ledger_id = p.local_ledger_parent_id
             $meta_join
             WHERE p.local_ledger_type = %d
               AND p.local_ledger_source = %d
               AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
               AND r.local_ledger_type = %d
               AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
               AND p.created_at >= %s
               AND p.created_at < %s",
            $payment_type,
            $source_pos,
            $return_type,
            $start,
            $end
        ), ARRAY_A);

        foreach ((array) $rows as $row) {
            $amount = floatval($row['local_ledger_total_amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $summary['refund_count']++;
            $summary['refund_amount'] += $amount;

            $meta = [];
            if (!empty($row['local_ledger_meta_value'])) {
                $decoded = json_decode((string) $row['local_ledger_meta_value'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            $method = self::normalize_list_order_payment_method(
                $meta['receipt_method'] ?? $meta['payment_method'] ?? 'cash'
            );

            if ($method === 'transfer') {
                $summary['refund_transfer'] += $amount;
            } else {
                $summary['refund_cash'] += $amount;
            }
        }

        return $summary;
    }

    private static function get_dashboard_return_summary($start, $end)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $return_type = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            return [
                'return_orders' => 0,
                'return_amount' => 0,
                'cash_amount' => 0,
                'transfer_amount' => 0,
            ];
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS return_orders,
                    COALESCE(SUM(local_ledger_total_amount), 0) AS return_amount
             FROM $ledger_table
             WHERE local_ledger_type = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
               AND created_at >= %s
               AND created_at < %s",
            $return_type,
            $start,
            $end
        ), ARRAY_A);

        $summary = [
            'return_orders' => intval($row['return_orders'] ?? 0),
            'return_amount' => floatval($row['return_amount'] ?? 0),
            'cash_amount' => 0,
            'transfer_amount' => 0,
        ];

        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        if ($wpdb->get_var("SHOW TABLES LIKE '$meta_table'") !== $meta_table) {
            return $summary;
        }

        $payment_type = defined('TGS_LEDGER_TYPE_PAYMENT') ? TGS_LEDGER_TYPE_PAYMENT : 8;
        $payment_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.local_ledger_total_amount, m.local_ledger_meta_value
             FROM $ledger_table p
             INNER JOIN $ledger_table r
                ON r.local_ledger_id = p.local_ledger_parent_id
             LEFT JOIN $meta_table m
                ON m.local_ledger_meta_id = p.local_ledger_meta_id
             WHERE p.local_ledger_type = %d
               AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
               AND r.local_ledger_type = %d
               AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
               AND r.created_at >= %s
               AND r.created_at < %s",
            $payment_type,
            $return_type,
            $start,
            $end
        ), ARRAY_A);

        foreach ($payment_rows as $payment_row) {
            $amount = floatval($payment_row['local_ledger_total_amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $meta = [];
            if (!empty($payment_row['local_ledger_meta_value'])) {
                $decoded = json_decode((string) $payment_row['local_ledger_meta_value'], true);
                if (is_array($decoded)) {
                    $meta = $decoded;
                }
            }

            $method = self::normalize_list_order_payment_method($meta['receipt_method'] ?? $meta['payment_method'] ?? 'cash');
            if ($method === 'transfer') {
                $summary['transfer_amount'] += $amount;
            } elseif ($method === 'cash') {
                $summary['cash_amount'] += $amount;
            }
        }

        return $summary;
    }

    private static function resolve_global_product_for_ledger_item(array $row)
    {
        if (!class_exists('TGS_POS_Global_Products')) {
            return null;
        }

        if (!TGS_POS_Global_Products::ensure_source()) {
            return null;
        }

        static $sku_cache = [];
        static $id_cache = [];

        $sku = trim((string) ($row['local_product_sku'] ?? $row['product_sku'] ?? $row['sku'] ?? ''));

        if ($sku !== '') {
            $sku_cache_key = get_current_blog_id() . '|sku|' . $sku;
            if (array_key_exists($sku_cache_key, $sku_cache)) {
                return $sku_cache[$sku_cache_key];
            }

            $product = TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id());
            $sku_cache[$sku_cache_key] = $product ?: null;
            if ($product) {
                return $product;
            }
        }

        $product_id = intval($row['global_product_name_id'] ?? 0);
        if ($product_id <= 0) {
            $product_id = intval($row['local_product_name_id'] ?? $row['product_id'] ?? 0);
        }

        if ($product_id <= 0) {
            return null;
        }

        $id_cache_key = get_current_blog_id() . '|id|' . $product_id;
        if (!array_key_exists($id_cache_key, $id_cache)) {
            $id_cache[$id_cache_key] = TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id()) ?: null;
        }

        return $id_cache[$id_cache_key];
    }

    private static function is_dashboard_gift_item(array $row, array $item_meta = [])
    {
        $item_note = (string) ($row['local_ledger_item_note'] ?? '');

        return !empty($item_meta['is_gift'])
            || intval($row['local_ledger_item_gift_type'] ?? 0) === 1
            || stripos($item_note, 'Quà tặng KM') !== false;
    }

    private static function get_dashboard_item_meta(array $row)
    {
        if (empty($row['local_ledger_item_meta'])) {
            return [];
        }

        $decoded = json_decode((string) ($row['local_ledger_item_meta'] ?? ''), true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function get_dashboard_line_revenue(array $row, int $qty, array $item_meta = [])
    {
        $qty = max(0, $qty);
        if ($qty <= 0) {
            return 0.0;
        }

        $line_price_after_discount = floatval($row['item_price_after_discount'] ?? 0);
        $using_after_tax_meta = false;

        if ($line_price_after_discount <= 0) {
            $line_price_after_discount = floatval(
                $item_meta['unit_price_after_tax']
                ?? $item_meta['price_after_tax']
                ?? 0
            );
            $using_after_tax_meta = $line_price_after_discount > 0;
        }

        if ($line_price_after_discount <= 0) {
            $line_price_after_discount = floatval($row['item_price_snapshot'] ?? 0);
        }

        $line_tax_amount = max(0, floatval($row['item_tax_amount'] ?? 0));

        if ($using_after_tax_meta) {
            return max(0, $line_price_after_discount * $qty);
        }

        return max(0, ($line_price_after_discount * $qty) + $line_tax_amount);
    }

    private static function get_dashboard_all_sold_products_global($start, $end, $only_gift = false)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger_table)) !== $ledger_table) {
            return [];
        }
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $item_table)) !== $item_table) {
            return [];
        }

        $raw_data = self::get_dashboard_sold_product_raw_data($start, $end, $ledger_table, $item_table);
        $sale_rows = $raw_data['sale_rows'];
        $return_rows = $raw_data['return_rows'];
        $source_item_map = $raw_data['source_item_map'];

        $products = [];
        $stock_delta_totals = [];
        $apply_product_delta = static function (array $row, int $qty_delta, float $revenue_delta) use (&$products) {
            $product = self::resolve_global_product_for_ledger_item($row);
            if (!$product) {
                return;
            }

            $parent_sku = trim((string) ($product['global_product_parent_sku'] ?? ''));
            if ($parent_sku !== '') {
                $parent_product = TGS_POS_Global_Products::get_product($parent_sku, 'sku', get_current_blog_id());
                if ($parent_product) {
                    $product = $parent_product;
                }
            }

            $pos = TGS_POS_Global_Products::product_to_pos($product);
            $product_key = !empty($pos['sku']) ? 'sku_' . md5((string) $pos['sku']) : 'product_' . intval($pos['id']);

            if (!isset($products[$product_key])) {
                $ending_stock = TGS_POS_Global_Products::get_current_stock((int) $pos['id'], 'id', get_current_blog_id());
                $products[$product_key] = [
                    'product_id' => (int) $pos['id'],
                    'wp_product_id' => 0,
                    'local_stock_qty' => $ending_stock,
                    'product_sku' => (string) $pos['sku'],
                    'product_name' => (string) ($pos['base_name'] ?: $pos['name']),
                    'barcode_main' => (string) $pos['barcode_main'],
                    '_dashboard_key' => $product_key,
                    'qty_sold' => 0,
                    'revenue' => 0.0,
                    'beginning_inventory' => 0,
                    'ending_inventory' => $ending_stock,
                ];
            }

            $products[$product_key]['qty_sold'] += $qty_delta;
            $products[$product_key]['revenue'] += $revenue_delta;
        };
        $accumulate_stock_delta = static function (array $row, int $qty_delta) use (&$stock_delta_totals) {
            $product = self::resolve_global_product_for_ledger_item($row);
            if (!$product) {
                return;
            }

            $parent_sku = trim((string) ($product['global_product_parent_sku'] ?? ''));
            if ($parent_sku !== '') {
                $parent_product = TGS_POS_Global_Products::get_product($parent_sku, 'sku', get_current_blog_id());
                if ($parent_product) {
                    $product = $parent_product;
                }
            }

            $pos = TGS_POS_Global_Products::product_to_pos($product);
            $product_key = !empty($pos['sku']) ? 'sku_' . md5((string) $pos['sku']) : 'product_' . intval($pos['id']);
            $stock_delta_totals[$product_key] = intval($stock_delta_totals[$product_key] ?? 0) + $qty_delta;
        };

        foreach ($sale_rows as $row) {
            $item_meta = self::get_dashboard_item_meta($row);

            $qty_sold = max(0, intval($row['item_qty'] ?? 0));
            if ($qty_sold <= 0) {
                continue;
            }

            $accumulate_stock_delta($row, $qty_sold);

            $is_gift = self::is_dashboard_gift_item($row, $item_meta);
            if ($only_gift ? !$is_gift : $is_gift) {
                continue;
            }
            $line_revenue = self::get_dashboard_line_revenue($row, $qty_sold, $item_meta);
            $apply_product_delta($row, $qty_sold, $line_revenue);
        }

        foreach ($return_rows as $row) {
            $item_meta = self::get_dashboard_item_meta($row);

            $source_item_id = intval($item_meta['source_ledger_item_id'] ?? 0);
            $source_row = $source_item_id > 0 ? ($source_item_map[$source_item_id] ?? null) : null;
            $source_item_meta = is_array($source_row) ? self::get_dashboard_item_meta($source_row) : [];

            $qty_returned = max(0, intval($row['item_qty'] ?? 0));
            if ($qty_returned <= 0) {
                continue;
            }

            $stock_row = is_array($source_row) ? $source_row : $row;
            $accumulate_stock_delta($stock_row, -$qty_returned);

            $is_gift = $source_row
                ? self::is_dashboard_gift_item($source_row, $source_item_meta)
                : self::is_dashboard_gift_item($row, $item_meta);
            if ($only_gift ? !$is_gift : $is_gift) {
                continue;
            }

            $revenue_row = is_array($source_row) ? $source_row : $row;
            $revenue_meta = is_array($source_row) ? $source_item_meta : $item_meta;
            $line_revenue = self::get_dashboard_line_revenue($revenue_row, $qty_returned, $revenue_meta);

            $apply_product_delta($row, -$qty_returned, -$line_revenue);
        }

        $strategic_map = self::get_dashboard_strategic_mapping_for_skus(array_values(array_filter(array_map(static function ($product) {
            return trim((string) ($product['product_sku'] ?? ''));
        }, $products))));

        $products = array_values($products);
        foreach ($products as &$product) {
            $ending_stock = intval($product['ending_inventory'] ?? 0);
            $product_key = (string) ($product['_dashboard_key'] ?? '');
            $product['ending_inventory'] = $ending_stock;
            $product['beginning_inventory'] = $ending_stock + intval($stock_delta_totals[$product_key] ?? 0);
            $product['revenue'] = floatval($product['revenue'] ?? 0);
            $strategic_info = $strategic_map[trim((string) ($product['product_sku'] ?? ''))] ?? self::get_empty_dashboard_strategic_mapping();
            $strategic_group_label = (string) ($strategic_info['group_label'] ?? '');
            $product['strategic_group_id'] = (int) ($strategic_info['group_id'] ?? 0);
            $product['strategic_group_code'] = (string) ($strategic_info['group_code'] ?? '');
            $product['strategic_group_name'] = (string) ($strategic_info['group_name'] ?? '');
            $product['strategic_group_path'] = (string) ($strategic_info['group_path'] ?? '');
            $product['strategic_group_label'] = $strategic_group_label;
            $product['strategic_sort_order'] = (int) ($strategic_info['sort_order'] ?? PHP_INT_MAX);
            $product['strategic_groups'] = $strategic_group_label !== '' ? [$strategic_group_label] : [];
            $product['primary_strategic_group'] = $strategic_group_label;
            $product['is_strategic_group'] = !empty($product['strategic_groups']);
            unset($product['_dashboard_key']);
        }
        unset($product);

        $products = array_values(array_filter($products, static function ($product) {
            return intval($product['qty_sold'] ?? 0) !== 0;
        }));

        usort($products, static function ($left, $right) {
            $left_strategic = !empty($left['is_strategic_group']) ? 0 : 1;
            $right_strategic = !empty($right['is_strategic_group']) ? 0 : 1;
            if ($left_strategic !== $right_strategic) {
                return $left_strategic <=> $right_strategic;
            }

            $left_order = (int) ($left['strategic_sort_order'] ?? PHP_INT_MAX);
            $right_order = (int) ($right['strategic_sort_order'] ?? PHP_INT_MAX);
            if ($left_order !== $right_order) {
                return $left_order <=> $right_order;
            }

            $left_qty = abs(intval($left['qty_sold'] ?? 0));
            $right_qty = abs(intval($right['qty_sold'] ?? 0));

            if ($left_qty === $right_qty) {
                $left_revenue = abs(floatval($left['revenue'] ?? 0));
                $right_revenue = abs(floatval($right['revenue'] ?? 0));

                if ($left_revenue === $right_revenue) {
                    return strcmp((string) $left['product_name'], (string) $right['product_name']);
                }

                return $right_revenue <=> $left_revenue;
            }

            return $right_qty <=> $left_qty;
        });

        return $products;
    }

    private static function get_dashboard_sold_product_raw_data($start, $end, $ledger_table, $item_table)
    {
        global $wpdb;

        static $raw_data_cache = [];

        $cache_key = implode('|', [$ledger_table, $item_table, (string) $start, (string) $end]);
        if (isset($raw_data_cache[$cache_key])) {
            return $raw_data_cache[$cache_key];
        }

        $item_qty_expression = self::get_dashboard_item_qty_expression($item_table);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 2;
        $type_customer_return = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $sale_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                parent_l.local_ledger_id AS order_id,
                li.local_product_name_id,
                li.global_product_name_id,
                li.local_product_sku,
                li.local_ledger_item_meta,
                li.local_ledger_item_gift_type,
                li.local_ledger_item_note,
                li.price AS item_price_snapshot,
                li.local_ledger_item_price_after_discount AS item_price_after_discount,
                li.local_ledger_item_tax_amount AS item_tax_amount,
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
            $start,
            $end
        ), ARRAY_A) ?: [];

        $return_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                l.local_ledger_id AS return_ledger_id,
                li.local_ledger_item_id,
                li.local_product_name_id,
                li.global_product_name_id,
                li.local_product_sku,
                li.local_ledger_item_meta,
                li.local_ledger_item_gift_type,
                li.local_ledger_item_note,
                li.price AS item_price_snapshot,
                li.local_ledger_item_price_after_discount AS item_price_after_discount,
                li.local_ledger_item_tax_amount AS item_tax_amount,
                {$item_qty_expression} AS item_qty
             FROM {$ledger_table} l
             INNER JOIN {$item_table} li ON li.local_ledger_id = l.local_ledger_id
             WHERE l.local_ledger_type = %d
               AND l.local_ledger_source = %d
               AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
               AND l.created_at >= %s
               AND l.created_at < %s
               AND (li.is_deleted = 0 OR li.is_deleted IS NULL)",
            $type_customer_return,
            $source_pos,
            $start,
            $end
        ), ARRAY_A) ?: [];

        $source_item_ids = [];
        foreach ($return_rows as $row) {
            $item_meta = self::get_dashboard_item_meta($row);
            $source_item_id = intval($item_meta['source_ledger_item_id'] ?? 0);
            if ($source_item_id > 0) {
                $source_item_ids[$source_item_id] = $source_item_id;
            }
        }

        $source_item_map = [];
        if (!empty($source_item_ids)) {
            $placeholders = implode(',', array_fill(0, count($source_item_ids), '%d'));
            $source_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        local_ledger_item_id,
                        price AS item_price_snapshot,
                        local_ledger_item_price_after_discount AS item_price_after_discount,
                        local_ledger_item_tax_amount AS item_tax_amount,
                        local_ledger_item_meta,
                        local_ledger_item_gift_type,
                        local_ledger_item_note
                     FROM {$item_table}
                     WHERE local_ledger_item_id IN ({$placeholders})
                       AND (is_deleted = 0 OR is_deleted IS NULL)",
                    ...array_values($source_item_ids)
                ),
                ARRAY_A
            ) ?: [];

            foreach ($source_rows as $source_row) {
                $source_item_map[intval($source_row['local_ledger_item_id'] ?? 0)] = $source_row;
            }
        }

        $raw_data_cache[$cache_key] = [
            'sale_rows' => $sale_rows,
            'return_rows' => $return_rows,
            'source_item_map' => $source_item_map,
        ];

        return $raw_data_cache[$cache_key];
    }

    private static function get_dashboard_strategic_mapping_for_skus(array $skus)
    {
        global $wpdb;

        $skus = array_values(array_unique(array_filter(array_map(static function ($sku) {
            return trim((string) $sku);
        }, $skus))));
        if (empty($skus)) {
            return [];
        }

        $mapping_table = $wpdb->base_prefix . 'global_product_sci_mapping';
        $hcl_table = $wpdb->base_prefix . 'global_sci';
        if (
            $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $mapping_table)) !== $mapping_table ||
            $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hcl_table)) !== $hcl_table
        ) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $sql = "SELECT
                    m.sku,
                    m.global_sci_id,
                    s.sci_code,
                    s.name,
                    s.path
                FROM {$mapping_table} m
                INNER JOIN {$hcl_table} s ON s.id = m.global_sci_id
                WHERE m.sku IN ({$placeholders})
                  AND m.global_sci_id > 0
                  AND (s.is_deleted = 0 OR s.is_deleted IS NULL)";
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$skus), ARRAY_A) ?: [];

        if (empty($rows)) {
            return [];
        }

        $nodes = [];
        foreach ($rows as $row) {
            $group_id = (int) ($row['global_sci_id'] ?? 0);
            if ($group_id <= 0 || isset($nodes[$group_id])) {
                continue;
            }

            $nodes[$group_id] = [
                'group_id' => $group_id,
                'path_sort_key' => self::normalize_dashboard_strategic_path($row['path'] ?? ''),
            ];
        }

        uasort($nodes, static function ($left, $right) {
            $path_compare = strcmp((string) ($left['path_sort_key'] ?? ''), (string) ($right['path_sort_key'] ?? ''));
            if ($path_compare !== 0) {
                return $path_compare;
            }

            return ((int) ($left['group_id'] ?? 0)) <=> ((int) ($right['group_id'] ?? 0));
        });

        $sort_order_map = [];
        $sort_index = 0;
        foreach ($nodes as $group_id => $node) {
            $sort_order_map[(int) $group_id] = $sort_index++;
        }

        $mapping = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $group_id = (int) ($row['global_sci_id'] ?? 0);
            if ($sku === '' || $group_id <= 0 || isset($mapping[$sku])) {
                continue;
            }

            $mapping[$sku] = [
                'group_id' => $group_id,
                'group_code' => trim((string) ($row['sci_code'] ?? '')),
                'group_name' => trim((string) ($row['name'] ?? '')),
                'group_path' => trim((string) ($row['path'] ?? '')),
                'group_label' => self::build_dashboard_strategic_group_label($row),
                'sort_order' => (int) ($sort_order_map[$group_id] ?? PHP_INT_MAX),
            ];
        }

        return $mapping;
    }

    private static function build_dashboard_strategic_group_label(array $row)
    {
        $name = trim((string) ($row['name'] ?? ''));
        $code = trim((string) ($row['sci_code'] ?? ''));

        if ($name !== '' && $code !== '') {
            return $code . ' - ' . $name;
        }

        if ($name !== '') {
            return $name;
        }

        if ($code !== '') {
            return $code;
        }

        return trim((string) ($row['path'] ?? ''));
    }

    private static function normalize_dashboard_strategic_path($path)
    {
        $normalized = str_replace('\\', '/', trim((string) $path));
        $segments = array_values(array_filter(array_map('trim', explode('/', $normalized)), 'strlen'));
        if (empty($segments)) {
            return 'zzz';
        }

        $lowered = array_map(static function ($segment) {
            return function_exists('mb_strtolower') ? mb_strtolower($segment, 'UTF-8') : strtolower($segment);
        }, $segments);

        return implode('/', $lowered);
    }

    private static function get_empty_dashboard_strategic_mapping()
    {
        return [
            'group_id' => 0,
            'group_code' => '',
            'group_name' => '',
            'group_path' => '',
            'group_label' => '',
            'sort_order' => PHP_INT_MAX,
        ];
    }

    private static function get_dashboard_all_sold_products($start, $end, $only_gift = false)
    {
        return self::get_dashboard_all_sold_products_global($start, $end, $only_gift);
    }
    private static function get_dashboard_top_products($start, $end)
    {
        // Return all sold products (for inventory tracking purposes)
        return self::get_dashboard_all_sold_products($start, $end);
    }

    private static function get_dashboard_gift_products($start, $end)
    {
        // Return all gifted products in period
        return self::get_dashboard_all_sold_products($start, $end, true);
    }

    private static function get_list_order_status_map()
    {
        return [
            (defined('TGS_LEDGER_STATUS_DRAFT') ? TGS_LEDGER_STATUS_DRAFT : 0) => 'Nháp',
            (defined('TGS_LEDGER_STATUS_PENDING') ? TGS_LEDGER_STATUS_PENDING : 1) => 'Chờ duyệt',
            (defined('TGS_LEDGER_STATUS_APPROVED') ? TGS_LEDGER_STATUS_APPROVED : 2) => 'Đã duyệt',
            (defined('TGS_LEDGER_STATUS_REJECTED') ? TGS_LEDGER_STATUS_REJECTED : 3) => 'Từ chối',
            (defined('TGS_LEDGER_STATUS_COMPLETED') ? TGS_LEDGER_STATUS_COMPLETED : 4) => 'Hoàn tất',
        ];
    }

    private static function prepare_list_order_collection($filters)
    {
        $rows = self::get_list_order_rows($filters);
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $row_map = [];
            foreach ($rows as $row) {
                $order_id = intval($row['local_ledger_id'] ?? 0);
                if ($order_id > 0) {
                    $row_map[$order_id] = $row;
                }
            }

            $identifier_order_ids = self::get_list_order_matching_lot_code_order_ids($search);
            if (!empty($identifier_order_ids)) {
                $missing_order_ids = array_values(array_diff($identifier_order_ids, array_keys($row_map)));
                if (!empty($missing_order_ids)) {
                    foreach (self::get_list_order_rows_by_ids($missing_order_ids) as $extra_row) {
                        $order_id = intval($extra_row['local_ledger_id'] ?? 0);
                        if ($order_id > 0) {
                            $row_map[$order_id] = $extra_row;
                        }
                    }
                }

                if (!empty($row_map)) {
                    $rows = array_values($row_map);
                }
            }
        }

        $status_map = self::get_list_order_status_map();
        $receipt_payment_snapshots = self::get_payment_snapshots_from_receipts_by_order_ids(array_map(static function ($row) {
            return intval($row['local_ledger_id'] ?? 0);
        }, $rows));
        $data = [];

        foreach ($rows as $row) {
            $data[] = self::format_list_order_row($row, $status_map, $receipt_payment_snapshots);
        }

        if ($search !== '' && !empty($data)) {
            self::hydrate_list_order_searchable_lot_codes($data);
        }

        $customer_options = [];
        $cashier_options = [];
        $payment_options = [];
        foreach ($data as $item) {
            if (!empty($item['customer_name']) && $item['customer_name'] !== 'Khách lẻ') {
                $customer_options[$item['customer_name']] = $item['customer_name'];
            }
            if (!empty($item['cashier_name'])) {
                $cashier_options[$item['cashier_name']] = $item['cashier_name'];
            }
            $payment_label = trim((string) ($item['payment_display_text'] ?? $item['payment_method_label'] ?? ''));
            if ($payment_label !== '') {
                $payment_options[$payment_label] = $payment_label;
            }
        }

        $filtered_data = array_values(array_filter($data, function ($order) use ($filters) {
            return self::matches_list_order_filters($order, $filters);
        }));

        self::sort_list_orders_data($filtered_data, $filters['sort']);

        return [
            'items' => $filtered_data,
            'filter_options' => [
                'customers' => array_values($customer_options),
                'cashiers' => array_values($cashier_options),
                'payments' => array_values($payment_options),
            ],
        ];
    }

    private static function get_list_order_rows($filters)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $users_table = $wpdb->users;
        $item_table_li = $wpdb->prefix . 'local_ledger_item';

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger không tồn tại']);
        }
        if ($wpdb->get_var("SHOW TABLES LIKE '$meta_table'") !== $meta_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger_meta không tồn tại']);
        }

        $item_qty_expression = self::get_list_order_item_count_expression($item_table_li);

        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $status_map = self::get_list_order_status_map();
        $status_to_code = array_flip($status_map);
        $item_ledger_id_expression = self::get_list_order_item_ledger_id_expression('l', $ledger_table, $item_table_li);

        $where = [
            'l.local_ledger_type = %d',
            'l.local_ledger_source = %d',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
        ];
        $params = [$type_sale_order, $source_pos];

        if (($filters['printed'] ?? 'all') === 'printed') {
            $where[] = "m.local_ledger_meta_value LIKE %s";
            $params[] = '%"pos_printed":1%';
        } elseif (($filters['printed'] ?? 'all') === 'unprinted') {
            $where[] = "(m.local_ledger_meta_value IS NULL OR m.local_ledger_meta_value NOT LIKE %s)";
            $params[] = '%"pos_printed":1%';
        }

        $status_filter = (string) ($filters['status'] ?? 'all');
        if ($status_filter !== '' && $status_filter !== 'all' && isset($status_to_code[$status_filter])) {
            $where[] = 'l.local_ledger_status = %d';
            $params[] = intval($status_to_code[$status_filter]);
        }

        $date_range = self::get_list_order_date_range($filters['date_filter'] ?? 'all');
        if (!empty($date_range['start'])) {
            $where[] = 'l.created_at >= %s';
            $params[] = $date_range['start'];
        }
        if (!empty($date_range['end'])) {
            $where[] = 'l.created_at < %s';
            $params[] = $date_range['end'];
        }

        $customer_filter = (string) ($filters['customer_filter'] ?? 'all');
        if ($customer_filter === '__guest__') {
            $where[] = '(p.user_wp_id IS NULL OR p.user_wp_id = 0)';
        } elseif ($customer_filter === '__member__') {
            $where[] = '(p.user_wp_id IS NOT NULL AND p.user_wp_id > 0)';
        } elseif ($customer_filter !== '' && $customer_filter !== 'all') {
            $where[] = 'p.local_ledger_person_name = %s';
            $params[] = $customer_filter;
        }

        $cashier_filter = (string) ($filters['cashier_filter'] ?? 'all');
        if ($cashier_filter !== '' && $cashier_filter !== 'all') {
            $where[] = "COALESCE(NULLIF(cashier_user.display_name, ''), cashier_user.user_login, '') = %s";
            $params[] = $cashier_filter;
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $where[] = "(
                l.local_ledger_code LIKE %s
                OR l.local_ledger_note LIKE %s
                OR p.local_ledger_person_name LIKE %s
                OR p.local_ledger_person_phone LIKE %s
                OR customer_user.user_login LIKE %s
                OR cashier_user.display_name LIKE %s
                OR cashier_user.user_login LIKE %s
            )";
            array_push($params, $like, $like, $like, $like, $like, $like, $like);
        }

        $order_by = self::get_list_order_sql_order_by($filters['sort'] ?? 'newest');
        $advance_meta_select = self::ledger_has_advance_meta_column()
            ? 'l.local_ledger_advance_meta, '
            : '';
        $sql = "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                       l.local_ledger_note, l.local_ledger_parent_id, l.user_id, {$advance_meta_select}
                       p.local_ledger_person_name, p.local_ledger_person_phone, p.user_wp_id,
                       customer_user.user_login AS customer_user_login,
                       cashier_user.display_name AS cashier_display_name,
                       cashier_user.user_login AS cashier_user_login,
                       m.local_ledger_meta_value,
                       (
                           SELECT COALESCE(SUM($item_qty_expression), 0)
                           FROM $item_table_li li
                           WHERE li.local_ledger_id = $item_ledger_id_expression
                           AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                       ) AS item_count
                FROM $ledger_table l
                LEFT JOIN $person_table p ON l.local_ledger_person_id = p.local_ledger_person_id
                LEFT JOIN $users_table customer_user ON p.user_wp_id = customer_user.ID
                LEFT JOIN $users_table cashier_user ON l.user_id = cashier_user.ID
                LEFT JOIN $meta_table m ON l.local_ledger_meta_id = m.local_ledger_meta_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY $order_by";

        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    }

    private static function get_list_order_rows_by_ids($order_ids)
    {
        global $wpdb;

        $order_ids = array_values(array_unique(array_filter(array_map('intval', (array) $order_ids))));
        if (empty($order_ids)) {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $users_table = $wpdb->users;
        $item_table_li = $wpdb->prefix . 'local_ledger_item';

        $item_qty_expression = self::get_list_order_item_count_expression($item_table_li);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $id_placeholders = implode(', ', array_fill(0, count($order_ids), '%d'));
        $item_ledger_id_expression = self::get_list_order_item_ledger_id_expression('l', $ledger_table, $item_table_li);
        $advance_meta_select = self::ledger_has_advance_meta_column()
            ? 'l.local_ledger_advance_meta, '
            : '';

        $sql = "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                       l.local_ledger_note, l.local_ledger_parent_id, l.user_id, {$advance_meta_select}
                       p.local_ledger_person_name, p.local_ledger_person_phone, p.user_wp_id,
                       customer_user.user_login AS customer_user_login,
                       cashier_user.display_name AS cashier_display_name,
                       cashier_user.user_login AS cashier_user_login,
                       m.local_ledger_meta_value,
                       (
                           SELECT COALESCE(SUM($item_qty_expression), 0)
                           FROM $item_table_li li
                           WHERE li.local_ledger_id = $item_ledger_id_expression
                           AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                       ) AS item_count
                FROM $ledger_table l
                LEFT JOIN $person_table p ON l.local_ledger_person_id = p.local_ledger_person_id
                LEFT JOIN $users_table customer_user ON p.user_wp_id = customer_user.ID
                LEFT JOIN $users_table cashier_user ON l.user_id = cashier_user.ID
                LEFT JOIN $meta_table m ON l.local_ledger_meta_id = m.local_ledger_meta_id
                WHERE l.local_ledger_type = %d
                  AND l.local_ledger_source = %d
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                  AND l.local_ledger_id IN ($id_placeholders)";

        $params = array_merge([$type_sale_order, $source_pos], $order_ids);
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
    }

    private static function get_list_order_item_ledger_id_expression($parent_alias, $ledger_table, $item_table)
    {
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? intval(TGS_LEDGER_TYPE_SALE) : 2;

        return "COALESCE(
            (
                SELECT child_l.local_ledger_id
                FROM $ledger_table child_l
                WHERE child_l.local_ledger_parent_id = $parent_alias.local_ledger_id
                  AND child_l.local_ledger_type = {$type_sale}
                  AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                  AND EXISTS (
                      SELECT 1
                      FROM $item_table child_li
                      WHERE child_li.local_ledger_id = child_l.local_ledger_id
                        AND (child_li.is_deleted = 0 OR child_li.is_deleted IS NULL)
                  )
                ORDER BY child_l.local_ledger_id DESC
                LIMIT 1
            ),
            $parent_alias.local_ledger_id
        )";
    }

    private static function get_list_order_matching_lot_code_order_ids($search)
    {
        global $wpdb;

        $search = trim((string) $search);
        if ($search === '') {
            return [];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $return_type = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $item_ledger_id_expression = self::get_list_order_item_ledger_id_expression('parent_l', $ledger_table, $item_table);
        if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") !== $lot_table) {
            return [];
        }

        $sql = "SELECT parent_l.local_ledger_id AS order_id, li.list_product_lots
                FROM $ledger_table parent_l
                INNER JOIN $item_table li ON li.local_ledger_id = $item_ledger_id_expression
                WHERE parent_l.local_ledger_type = %d
                  AND parent_l.local_ledger_source = %d
                  AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
                  AND li.local_ledger_id IS NOT NULL
                  AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                  AND li.list_product_lots IS NOT NULL
                  AND li.list_product_lots <> ''";

        $rows = $wpdb->get_results($wpdb->prepare($sql, [$type_sale_order, $source_pos]), ARRAY_A);
        if (empty($rows)) {
            return [];
        }

        $lot_ids_by_order = [];
        $all_lot_ids = [];

        foreach ($rows as $row) {
            $order_id = intval($row['order_id'] ?? 0);
            if ($order_id <= 0) {
                continue;
            }

            $lot_ids = self::parse_list_order_lot_ids($row['list_product_lots'] ?? '');
            if (empty($lot_ids)) {
                continue;
            }

            if (!isset($lot_ids_by_order[$order_id])) {
                $lot_ids_by_order[$order_id] = [];
            }

            foreach ($lot_ids as $lot_id) {
                $lot_ids_by_order[$order_id][$lot_id] = $lot_id;
                $all_lot_ids[$lot_id] = $lot_id;
            }
        }

        if (empty($all_lot_ids)) {
            return [];
        }

        $lot_identifier_map = self::get_list_order_lot_code_map(array_values($all_lot_ids), $search);
        if (empty($lot_identifier_map)) {
            return [];
        }

        $matched_lot_ids = array_fill_keys(array_keys($lot_identifier_map), true);
        $order_ids = [];
        foreach ($lot_ids_by_order as $order_id => $lot_ids) {
            foreach ($lot_ids as $lot_id) {
                if (isset($matched_lot_ids[$lot_id])) {
                    $order_ids[] = $order_id;
                    break;
                }
            }
        }

        return array_values(array_unique($order_ids));
    }

    private static function get_list_order_sql_order_by($sort)
    {
        if ($sort === 'oldest') {
            return 'l.created_at ASC, l.local_ledger_id ASC';
        }
        if ($sort === 'total_desc') {
            return 'l.local_ledger_total_amount DESC, l.local_ledger_id DESC';
        }
        if ($sort === 'total_asc') {
            return 'l.local_ledger_total_amount ASC, l.local_ledger_id ASC';
        }
        if ($sort === 'items_desc') {
            return 'item_count DESC, l.local_ledger_id DESC';
        }

        return 'l.created_at DESC, l.local_ledger_id DESC';
    }

    private static function get_list_order_date_range($filter)
    {
        $filter = trim((string) $filter);
        if ($filter === '' || $filter === 'all') {
            return ['start' => null, 'end' => null];
        }

        $now = current_time('timestamp');
        $today_start = strtotime(date('Y-m-d 00:00:00', $now));
        $tomorrow_start = $today_start + DAY_IN_SECONDS;

        if ($filter === 'today') {
            return [
                'start' => date('Y-m-d H:i:s', $today_start),
                'end' => date('Y-m-d H:i:s', $tomorrow_start),
            ];
        }

        if ($filter === 'yesterday') {
            return [
                'start' => date('Y-m-d H:i:s', $today_start - DAY_IN_SECONDS),
                'end' => date('Y-m-d H:i:s', $today_start),
            ];
        }

        if ($filter === '7days') {
            return [
                'start' => date('Y-m-d H:i:s', $today_start - (6 * DAY_IN_SECONDS)),
                'end' => date('Y-m-d H:i:s', $tomorrow_start),
            ];
        }

        if ($filter === 'month') {
            $month_start = strtotime(date('Y-m-01 00:00:00', $now));
            $next_month_start = strtotime('+1 month', $month_start);

            return [
                'start' => date('Y-m-d H:i:s', $month_start),
                'end' => date('Y-m-d H:i:s', $next_month_start),
            ];
        }

        if ($filter === 'custom') {
            $start_input = sanitize_text_field(wp_unslash($_REQUEST['start_date'] ?? ''));
            $end_input = sanitize_text_field(wp_unslash($_REQUEST['end_date'] ?? ''));

            $start_ts = strtotime($start_input);
            $end_ts = strtotime($end_input);

            if ($start_ts && $end_ts) {
                $start_day = strtotime(date('Y-m-d 00:00:00', $start_ts));
                $end_day_next = strtotime('+1 day', strtotime(date('Y-m-d 00:00:00', $end_ts)));

                return [
                    'start' => date('Y-m-d H:i:s', $start_day),
                    'end' => date('Y-m-d H:i:s', $end_day_next),
                ];
            }

            return ['start' => null, 'end' => null];
        }

        return ['start' => null, 'end' => null];
    }

    /*
     * ═══════════════════════════════════════════════════════════════════════
     * LỊCH SỬ THANH TOÁN & THU THÊM
     * ═══════════════════════════════════════════════════════════════════════
     *
     * Một đơn có thể có nhiều phiếu thu: tiền mặt lúc bán, chuyển khoản/thẻ,
     * rồi thu bổ sung phần còn thiếu. Muốn biết đơn đã thu đủ chưa thì phải
     * CỘNG HẾT các phiếu thu đó, không nhìn mỗi tổng đơn.
     */

    /** Danh sách phiếu thu của một đơn bán + số liệu đối chiếu */
    private static function collect_order_payments($order_id)
    {
        global $wpdb;

        $order_id = intval($order_id);
        if ($order_id <= 0) {
            return null;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount,
                    local_ledger_item_id, local_ledger_person_id, created_at
             FROM {$ledger_table}
             WHERE local_ledger_id = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $order_id
        ), ARRAY_A);

        if (empty($sale)) {
            return null;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.local_ledger_id, r.local_ledger_code, r.local_ledger_total_amount,
                    r.local_ledger_note, r.created_at, r.user_id,
                    m.local_ledger_meta_value AS receipt_meta_value
             FROM {$ledger_table} r
             LEFT JOIN {$meta_table} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
             WHERE r.local_ledger_parent_id = %d
               AND r.local_ledger_type = %d
               AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
             ORDER BY r.local_ledger_id ASC",
            $order_id,
            $type_receipt
        ), ARRAY_A) ?: [];

        $payments = [];
        $paid_total = 0.0;

        foreach ($rows as $row) {
            $meta = json_decode((string) ($row['receipt_meta_value'] ?? ''), true);
            $meta = is_array($meta) ? $meta : [];
            $method = sanitize_text_field($meta['receipt_method'] ?? $meta['payment_method'] ?? 'cash');
            $amount = floatval($row['local_ledger_total_amount'] ?? 0);
            $paid_total += $amount;

            $cashier = '';
            if (!empty($row['user_id'])) {
                $user = get_userdata(intval($row['user_id']));
                $cashier = $user ? ($user->display_name ?: $user->user_login) : '';
            }

            $payments[] = [
                'receipt_id' => intval($row['local_ledger_id']),
                'code' => (string) ($row['local_ledger_code'] ?? ''),
                'amount' => $amount,
                'method' => $method,
                // Khoá CHI TIẾT lúc thu (cổng QR cụ thể, loại voucher cụ thể...) —
                // "Sửa hình thức" dùng để chọn sẵn đúng dòng, không chỉ đoán theo
                // nhóm gộp. Không có thì rơi về khoá gộp, giữ hành vi cũ.
                'method_source' => sanitize_text_field((string) ($meta['receipt_method_source'] ?? $method)),
                'bank_id' => sanitize_text_field((string) ($meta['bank_id'] ?? '')),
                // Phiếu cũ lưu tên cổng QR ("QR Đi Bidb") → hiện thống nhất "QR VTB CT".
                'method_label' => (stripos((string) ($meta['receipt_method_source'] ?? ''), 'ttck_up_') === 0)
                    ? 'QR VTB CT'
                    : self::format_list_order_payment_label(
                        $meta['payment_method_label'] ?? self::get_payment_method_label($method)
                    ),
                'note' => sanitize_textarea_field($row['local_ledger_note'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'cashier_name' => $cashier,
                'is_extra' => !empty($meta['is_extra_payment']) ? 1 : 0,
            ];
        }

        $order_total = floatval($sale['local_ledger_total_amount'] ?? 0);

        return [
            'order_id' => $order_id,
            'sale_code' => (string) ($sale['local_ledger_code'] ?? ''),
            'local_ledger_item_id' => (string) ($sale['local_ledger_item_id'] ?? ''),
            'customer_id' => intval($sale['local_ledger_person_id'] ?? 0),
            'order_total' => $order_total,
            'paid_total' => $paid_total,
            'debt_total' => $order_total - $paid_total,
            'payments' => $payments,
        ];
    }

    /** AJAX: xem lịch sử thanh toán của đơn */
    public static function get_order_payments()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        $result = self::collect_order_payments(intval($_POST['order_id'] ?? 0));
        if ($result === null) {
            wp_send_json_error(['message' => 'Không tìm thấy đơn hàng.']);
        }

        wp_send_json_success($result);
    }

    /** AJAX: tạo yêu cầu QR động cho phần công nợ, chưa ghi phiếu thu. */
    public static function create_order_payment_qr()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!class_exists('TTCK_API')) {
            wp_send_json_error(['message' => 'Plugin thanh toán chuyển khoản chưa sẵn sàng.']);
        }

        $order_id = intval($_POST['order_id'] ?? 0);
        $amount = self::normalize_money_amount($_POST['amount'] ?? 0);
        $request_key = sanitize_key(wp_unslash($_POST['request_key'] ?? ''));
        $gateway_id = sanitize_text_field(wp_unslash($_POST['gateway_id'] ?? ''));
        $current = self::collect_order_payments($order_id);

        if ($current === null) {
            wp_send_json_error(['message' => 'Không tìm thấy đơn hàng.']);
        }

        if ($amount <= 0 || $amount - floatval($current['debt_total']) >= 1) {
            wp_send_json_error(['message' => 'Số tiền chuyển khoản không hợp lệ hoặc vượt quá công nợ hiện tại.']);
        }

        $gateways = array_values(array_filter(TTCK_API::get_banks(), static function ($bank) {
            return !empty($bank['supports_qr']);
        }));
        if (empty($gateways)) {
            wp_send_json_error(['message' => 'Shop chưa cấu hình tài khoản nhận chuyển khoản có hỗ trợ QR.']);
        }

        $gateway = null;
        foreach ($gateways as $candidate) {
            if ($gateway_id !== '' && (string) ($candidate['id'] ?? '') === $gateway_id) {
                $gateway = $candidate;
                break;
            }
        }
        if ($gateway === null) {
            $gateway = $gateways[0];
        }

        if ($request_key === '') {
            $request_key = 'extra_' . $order_id . '_' . str_replace('-', '', wp_generate_uuid4());
        }

        $payment = TTCK_API::find_payment_by_source('pos_extra_payment', $request_key);
        if ($payment) {
            $existing_payload = TTCK_API::get_payload(intval($payment['id']));
            if (
                intval($existing_payload['order_id'] ?? 0) !== $order_id
                || abs(floatval($payment['amount'] ?? 0) - $amount) >= 1
            ) {
                wp_send_json_error(['message' => 'Yêu cầu QR cũ không khớp hóa đơn hiện tại. Vui lòng tạo lại.']);
            }
        } else {
            $payment = TTCK_API::create_payment([
                'bank_id' => (string) ($gateway['id'] ?? $gateway['bank_id'] ?? ''),
                'amount' => $amount,
                'source' => 'pos_extra_payment',
                'source_ref' => $request_key,
                'bill_code' => (string) $current['sale_code'],
                'expires_in' => 300,
                'payload' => [
                    'order_id' => $order_id,
                    'sale_code' => (string) $current['sale_code'],
                    'amount' => $amount,
                    'method' => 'bank_transfer',
                    'request_key' => $request_key,
                ],
                'note' => 'Thu thêm công nợ POS ' . $current['sale_code'],
            ]);
        }

        if (is_wp_error($payment)) {
            wp_send_json_error(['message' => 'Không tạo được mã QR: ' . $payment->get_error_message()]);
        }

        wp_send_json_success([
            'payment_id' => intval($payment['id'] ?? 0),
            'request_key' => $request_key,
            'amount' => floatval($payment['amount'] ?? $amount),
            'qr_url' => esc_url_raw($payment['qr_url'] ?? ''),
            'qr_type' => sanitize_text_field($payment['qr_type'] ?? ''),
            'gateway_info' => is_array($payment['gateway_info'] ?? null) ? $payment['gateway_info'] : [],
            'qr_expires_at_ts' => intval($payment['expires_at_ts'] ?? 0) ?: (time() + 300),
            'qr_server_now_ts' => intval($payment['server_now_ts'] ?? 0) ?: time(),
        ]);
    }

    /**
     * AJAX: thu thêm phần còn thiếu của đơn.
     *
     * Tạo một phiếu thu con của phiếu bán, tự duyệt như phiếu thu lúc bán.
     * Luôn kiểm tra lại TOÀN BỘ phiếu thu đã có trước khi cho thu.
     */
    public static function add_order_payment()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $order_id = intval($_POST['order_id'] ?? 0);
        $amount = self::normalize_money_amount($_POST['amount'] ?? 0);
        $method = sanitize_text_field($_POST['method'] ?? 'cash');
        $note = sanitize_textarea_field($_POST['note'] ?? '');
        $payment_request_id = intval($_POST['payment_request_id'] ?? 0);
        $request_key = sanitize_key(wp_unslash($_POST['request_key'] ?? ''));

        if ($blk = self::book_close_block_order($order_id)) {
            wp_send_json_error(['message' => $blk, 'book_closed' => true]);
        }

        /*
         * "Hình thức" ở Thu thêm giờ hiển thị đủ danh mục như Đa hình thức
         * thanh toán: cash/card, TỪNG cổng QR shop đã cấu hình (ttck_up_<bank_id>,
         * khớp TGS_POS_Payment_Method::GATEWAY_PREFIX), và các loại voucher.
         * 'bank_transfer' giữ lại để tương thích ngược (shop chưa cấu hình cổng
         * QR nào thì Thu thêm vẫn rơi về lựa chọn chung này).
         */
        $is_gateway_method = strpos($method, 'ttck_up_') === 0;
        $voucher_keys = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::keys_in_group(TGS_POS_Payment_Method::GROUP_VOUCHER)
            : ['voucher'];
        $allowed_methods = array_merge(['cash', 'bank_transfer', 'card'], $voucher_keys);
        $method_is_allowed = in_array($method, $allowed_methods, true)
            || ($is_gateway_method && class_exists('TTCK_API') && TTCK_API::get_bank($method));

        if (!$method_is_allowed) {
            wp_send_json_error(['message' => 'Hình thức thanh toán không hợp lệ.']);
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        // A repeated QR confirmation must return the original result, never add another receipt.
        if ($payment_request_id > 0) {
            $receipt_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT r.local_ledger_id, m.local_ledger_meta_value
                 FROM {$ledger_table} r
                 LEFT JOIN {$meta_table} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
                 WHERE r.local_ledger_parent_id = %d
                   AND r.local_ledger_type = %d
                   AND (r.is_deleted = 0 OR r.is_deleted IS NULL)",
                $order_id,
                $type_receipt
            ), ARRAY_A) ?: [];

            foreach ($receipt_rows as $receipt_row) {
                $saved_meta = json_decode((string) ($receipt_row['local_ledger_meta_value'] ?? ''), true);
                if (intval($saved_meta['payment_request_id'] ?? 0) === $payment_request_id) {
                    wp_send_json_success([
                        'message' => 'Khoản chuyển khoản này đã được ghi nhận trước đó.',
                        'receipt_id' => intval($receipt_row['local_ledger_id']),
                        'payments' => self::collect_order_payments($order_id),
                    ]);
                }
            }
        }

        $current = self::collect_order_payments($order_id);
        if ($current === null) {
            wp_send_json_error(['message' => 'Không tìm thấy đơn hàng.']);
        }

        if ($amount <= 0) {
            wp_send_json_error(['message' => 'Số tiền thu thêm phải lớn hơn 0.']);
        }

        // Voucher mệnh giá cố định: số tiền phải là bội số, giống luật ở Đa hình thức thanh toán.
        if (class_exists('TGS_POS_Payment_Method')) {
            $voucher_denom = TGS_POS_Payment_Method::voucher_denom($method);
            if ($voucher_denom > 0 && intval(round($amount)) % $voucher_denom !== 0) {
                wp_send_json_error([
                    'message' => sprintf(
                        '%s phải là bội số của %sđ.',
                        self::get_payment_method_label($method),
                        number_format($voucher_denom, 0, ',', '.')
                    ),
                ]);
            }
        }

        $debt = $current['debt_total'];
        if ($debt <= 0) {
            wp_send_json_error([
                'message' => 'Đơn ' . $current['sale_code'] . ' đã thu đủ, không cần thu thêm.',
                'payments' => $current,
            ]);
        }

        if ($amount - $debt >= 1) {
            wp_send_json_error([
                'message' => sprintf(
                    'Đơn chỉ còn thiếu %sđ, không thu quá số này.',
                    number_format($debt, 0, ',', '.')
                ),
                'payments' => $current,
            ]);
        }

        $qr_payment = null;
        $qr_gateway_info = [];
        if ($method === 'bank_transfer' || $is_gateway_method) {
            if ($payment_request_id <= 0 || !class_exists('TTCK_API')) {
                wp_send_json_error(['message' => 'Chưa có yêu cầu QR hợp lệ để xác nhận chuyển khoản.']);
            }

            $qr_payment = TTCK_API::get_payment($payment_request_id);
            $qr_payload = TTCK_API::get_payload($payment_request_id);
            if (
                !$qr_payment
                || !is_array($qr_payload)
                || (string) ($qr_payment['source'] ?? '') !== 'pos_extra_payment'
                || intval($qr_payload['order_id'] ?? 0) !== $order_id
                || abs(floatval($qr_payment['amount'] ?? 0) - $amount) >= 1
                || ($request_key !== '' && (string) ($qr_payload['request_key'] ?? '') !== $request_key)
            ) {
                wp_send_json_error(['message' => 'QR không khớp hóa đơn hoặc số tiền cần thu. Vui lòng tạo lại QR.']);
            }

            // Đã chọn đích danh một cổng thì QR phải đúng cổng đó — không nhận nhầm QR của cổng khác.
            if ($is_gateway_method && ('ttck_up_' . (string) ($qr_payment['bank_id'] ?? '')) !== $method) {
                wp_send_json_error(['message' => 'QR không khớp cổng chuyển khoản đã chọn. Vui lòng tạo lại QR.']);
            }

            // Mã QR quá hạn 5 phút thì không xác nhận thu thêm được nữa.
            if (
                empty($qr_payment['is_paid'])
                && (!empty($qr_payment['is_expired'])
                    || in_array((string) ($qr_payment['status'] ?? ''), ['expired', 'cancelled'], true))
            ) {
                wp_send_json_error([
                    'message' => 'Mã QR đã hết hạn. Bấm "Tạo mã mới" để thu thêm.',
                    'expired' => true,
                ]);
            }
            $qr_gateway_info = is_array($qr_payment['gateway_info'] ?? null)
                ? $qr_payment['gateway_info']
                : [];
        }

        $now = current_time('mysql');
        $employee_id = get_current_user_id();

        $receipt_code = class_exists('TGS_POS_Order_Handler')
            ? TGS_POS_Order_Handler::generate_public_ticket_code('PT')
            : 'PT' . strtoupper(wp_generate_password(6, false, false));

        /*
         * "Chuẩn" theo đúng quy ước TGS_POS_Payment_Method (xem includes/class-tgs-pos-payment-method.php):
         * receipt_method LUÔN là khoá đã gộp nhóm (cash/bank_transfer/card/voucher) để quỹ và
         * báo cáo tổng hợp đọc đúng; receipt_method_source giữ khoá CHI TIẾT vừa chọn (cổng QR cụ
         * thể ttck_up_<bank_id>, hoặc voucher_20k/voucher_37k) để sau này lọc/báo cáo theo đúng
         * hình thức cụ thể vẫn tra được — cùng quy ước với "Sửa hình thức" bên dưới.
         */
        $receipt_meta = [
            'receipt_method' => class_exists('TGS_POS_Payment_Method')
                ? TGS_POS_Payment_Method::receipt_code($method)
                : $method,
            'receipt_method_source' => $method,
            'payment_method_label' => self::get_payment_method_label($method),
            'sale_code' => $current['sale_code'],
            // Cờ này để lịch sử thanh toán phân biệt được khoản thu bổ sung
            'is_extra_payment' => 1,
            'created_via' => 'pos_extra_payment',
        ];

        if ($qr_payment) {
            // Nhãn hiển thị GIỮ "Chuyển khoản" cho thống nhất (không đổi thành "Quét mã <ngân hàng>").
            // Thông tin ngân hàng vẫn lưu ở bank_id/bank_name bên dưới để in QR/bill.
            $receipt_meta['payment_request_id'] = $payment_request_id;
            $receipt_meta['payment_request_key'] = $request_key;
            $receipt_meta['transfer_content'] = sanitize_text_field($qr_gateway_info['content'] ?? '');
            $receipt_meta['bank_id'] = sanitize_text_field($qr_gateway_info['bank_id'] ?? '');
            $receipt_meta['bank_name'] = sanitize_text_field($qr_gateway_info['bank_name'] ?? '');
            $receipt_meta['bank_account_number'] = sanitize_text_field($qr_gateway_info['account_number'] ?? '');
            $receipt_meta['bank_account_name'] = sanitize_text_field($qr_gateway_info['account_name'] ?? '');
        }

        $wpdb->query('START TRANSACTION');

        $meta_inserted = $wpdb->insert($meta_table, [
            'local_ledger_meta_value' => wp_json_encode($receipt_meta, JSON_UNESCAPED_UNICODE),
            'user_id' => $employee_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $meta_id = $wpdb->insert_id;

        if (!$meta_inserted) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(['message' => 'Không lưu được thông tin phiếu thu bổ sung.']);
        }

        $inserted = $wpdb->insert($ledger_table, [
            'local_ledger_code' => $receipt_code,
            'local_ledger_title' => 'Phiếu thu ' . $receipt_code . ' (Thu thêm cho ' . $current['sale_code'] . ')',
            'local_ledger_type' => $type_receipt,
            'local_ledger_note' => $note !== '' ? $note : ('Thu thêm cho đơn ' . $current['sale_code']),
            'local_ledger_total_amount' => $amount,
            'local_ledger_item_id' => !empty($current['local_ledger_item_id'])
                ? (string) $current['local_ledger_item_id']
                : null,
            'local_ledger_person_id' => $current['customer_id'],
            'local_ledger_parent_id' => $order_id,
            'local_ledger_meta_id' => $meta_id,
            'local_ledger_status' => 4,
            'local_ledger_approver_status' => 1,
            'local_ledger_approver_id' => $employee_id,
            'user_id' => $employee_id,
            'is_deleted' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (!$inserted) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(['message' => 'Không tạo được phiếu thu bổ sung.']);
        }

        $receipt_id = intval($wpdb->insert_id);
        if ($qr_payment) {
            $confirmed = TTCK_API::mark_paid_manually(
                $payment_request_id,
                'POS: Nhân viên xác nhận đã nhận khoản thu thêm cho ' . $current['sale_code'] . '.'
            );
            if (is_wp_error($confirmed)) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(['message' => 'Không xác nhận được giao dịch QR: ' . $confirmed->get_error_message()]);
            }

            if (!TTCK_API::mark_payload_committed($payment_request_id, $receipt_id)) {
                $wpdb->query('ROLLBACK');
                wp_send_json_error(['message' => 'Không chốt được liên kết giữa giao dịch QR và phiếu thu.']);
            }
        }

        $wpdb->query('COMMIT');

        self::invalidate_dashboard_cache();

        if ($qr_payment && class_exists('TGS_POS_QR_Manual_Confirm')) {
            TGS_POS_QR_Manual_Confirm::fire([
                'source'      => 'extra',
                'payment_id'  => $payment_request_id,
                'paid_before' => !empty($qr_payment['is_paid']),
                'order_id'    => $order_id,
                'amount'      => $amount,
            ]);
        }

        $resp = [
            'message' => sprintf(
                'Đã thu thêm %sđ cho đơn %s.',
                number_format($amount, 0, ',', '.'),
                $current['sale_code']
            ),
            'receipt_id' => $receipt_id,
            'payments' => self::collect_order_payments($order_id),
        ];
        wp_send_json_success($resp);
    }

    /**
     * AJAX: thu thêm phần còn thiếu bằng NHIỀU hình thức cùng lúc ("Đa HTTT").
     *
     * Khác add_order_payment() ở chỗ tạo NHIỀU phiếu thu type 7 một lần — mỗi
     * hình thức một phiếu — tổng đúng bằng số tiền thu thêm.
     *
     * Nhận `lines` = [{method, amount}, …] (≥ 2 dòng). Guard công nợ y như
     * add_order_payment(): tổng các dòng phải > 0, không vượt phần còn thiếu,
     * voucher mệnh giá cố định phải là bội số.
     *
     * DÒNG "Chuyển khoản" (bank_transfer): tiền thật của khách đang vào — nên
     * VẪN đi qua QR động như thu thêm một hình thức. Client tạo QR trước
     * (tgs_pos_create_order_payment_qr, số tiền = ĐÚNG dòng CK), khách quét xong
     * mới gọi hàm này kèm `payment_request_id` + `request_key`; ở đây xác minh QR
     * khớp đơn + đúng số tiền dòng CK rồi mới chốt (mark_paid_manually +
     * mark_payload_committed cho phiếu thu của dòng CK). Các dòng khác (tiền mặt,
     * thẻ, voucher) ghi thẳng.
     */
    public static function add_order_payment_multi()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $order_id = intval($_POST['order_id'] ?? 0);
        $note = sanitize_textarea_field($_POST['note'] ?? '');
        $lines_raw = json_decode((string) wp_unslash($_POST['lines'] ?? ''), true);
        $payment_request_id = intval($_POST['payment_request_id'] ?? 0);
        $request_key = sanitize_key(wp_unslash($_POST['request_key'] ?? ''));

        if ($blk = self::book_close_block_order($order_id)) {
            wp_send_json_error(['message' => $blk, 'book_closed' => true]);
        }

        if (!is_array($lines_raw) || count($lines_raw) < 1) {
            wp_send_json_error(['message' => 'Đa HTTT cần ít nhất 1 hình thức.']);
        }

        /*
         * Cùng danh mục với Thu thêm một hình thức, TRỪ các cổng QR đích danh
         * (ttck_up_*): panel Đa HTTT chỉ có "Chuyển khoản" chung — QR của nó dùng
         * cổng mặc định, giống thu thêm một hình thức khi chọn "Chuyển khoản".
         */
        $voucher_keys = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::keys_in_group(TGS_POS_Payment_Method::GROUP_VOUCHER)
            : ['voucher'];
        $allowed_methods = array_merge(['cash', 'bank_transfer', 'card'], $voucher_keys);

        $lines = [];
        $seen = [];
        $sum = 0;
        $transfer_amount = 0;
        foreach ($lines_raw as $line) {
            $raw = trim(sanitize_text_field((string) ($line['method'] ?? '')));
            // Hình thức đồng bộ từ danh mục HTsoft: 'httt_<HTTTID>' (giữ nguyên hoa/thường của GUID).
            $is_httt = stripos($raw, 'httt_') === 0;
            $m = $is_httt ? $raw : strtolower($raw);
            $amt = (int) round((float) ($line['amount'] ?? 0));
            $lbl = sanitize_text_field((string) ($line['label'] ?? ''));

            if ($m === '' || (!in_array($m, $allowed_methods, true) && !$is_httt)) {
                wp_send_json_error(['message' => 'Hình thức "' . $m . '" không hợp lệ cho Đa HTTT.']);
            }
            if (isset($seen[$m])) {
                wp_send_json_error(['message' => 'Hình thức bị chọn trùng ở hai dòng.']);
            }
            if ($amt <= 0) {
                wp_send_json_error(['message' => 'Mỗi hình thức phải có số tiền lớn hơn 0.']);
            }
            if (class_exists('TGS_POS_Payment_Method')) {
                $denom = TGS_POS_Payment_Method::voucher_denom($m);
                if ($denom > 0 && $amt % $denom !== 0) {
                    wp_send_json_error([
                        'message' => sprintf(
                            '%s phải là bội số của %sđ.',
                            self::get_payment_method_label($m),
                            number_format($denom, 0, ',', '.')
                        ),
                    ]);
                }
            }

            if ($m === 'bank_transfer') {
                $transfer_amount = $amt;
            }

            $seen[$m] = true;
            $sum += $amt;
            $lines[] = ['method' => $m, 'amount' => $amt, 'label' => $lbl];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        /*
         * Xác nhận QR lặp lại (khách bấm "Đã thanh toán" hai lần) → trả kết quả
         * cũ, KHÔNG tạo thêm cả cụm phiếu. Nhận diện bằng extra_multi_group đã
         * gắn payment_request_id.
         */
        if ($payment_request_id > 0) {
            $done = $wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$ledger_table} r
                 LEFT JOIN {$meta_table} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
                 WHERE r.local_ledger_parent_id = %d AND r.local_ledger_type = %d
                   AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
                   AND m.local_ledger_meta_value LIKE %s
                 LIMIT 1",
                $order_id,
                $type_receipt,
                '%"payment_request_id":' . $payment_request_id . '%'
            ));
            if ($done) {
                wp_send_json_success([
                    'message' => 'Khoản thu thêm Đa HTTT này đã được ghi nhận trước đó.',
                    'payments' => self::collect_order_payments($order_id),
                ]);
            }
        }

        $current = self::collect_order_payments($order_id);
        if ($current === null) {
            wp_send_json_error(['message' => 'Không tìm thấy đơn hàng.']);
        }

        $debt = (int) round((float) $current['debt_total']);
        if ($debt <= 0) {
            wp_send_json_error([
                'message' => 'Đơn ' . $current['sale_code'] . ' đã thu đủ, không cần thu thêm.',
                'payments' => $current,
            ]);
        }
        if ($sum - $debt >= 1) {
            wp_send_json_error([
                'message' => sprintf(
                    'Đơn chỉ còn thiếu %sđ, không thu quá số này.',
                    number_format($debt, 0, ',', '.')
                ),
                'payments' => $current,
            ]);
        }

        /*
         * ─── XÁC MINH QR CHO DÒNG CHUYỂN KHOẢN ───────────────────────────────
         * Có dòng CK thì bắt buộc phải kèm QR đã tạo trước + đã khách quét, số
         * tiền QR khớp ĐÚNG dòng CK (không phải tổng thu thêm).
         */
        $qr_payment = null;
        $qr_gateway_info = [];
        if ($transfer_amount > 0) {
            if ($payment_request_id <= 0 || $request_key === '' || !class_exists('TTCK_API')) {
                wp_send_json_error(['message' => 'Chưa có yêu cầu QR hợp lệ cho dòng chuyển khoản.']);
            }

            $qr_payment = TTCK_API::get_payment($payment_request_id);
            $qr_payload = TTCK_API::get_payload($payment_request_id);
            if (
                !$qr_payment
                || !is_array($qr_payload)
                || (string) ($qr_payment['source'] ?? '') !== 'pos_extra_payment'
                || intval($qr_payload['order_id'] ?? 0) !== $order_id
                || abs(floatval($qr_payment['amount'] ?? 0) - $transfer_amount) >= 1
                || (string) ($qr_payload['request_key'] ?? '') !== $request_key
            ) {
                wp_send_json_error(['message' => 'QR không khớp hóa đơn hoặc số tiền dòng chuyển khoản. Vui lòng tạo lại QR.']);
            }
            if (
                empty($qr_payment['is_paid'])
                && (!empty($qr_payment['is_expired'])
                    || in_array((string) ($qr_payment['status'] ?? ''), ['expired', 'cancelled'], true))
            ) {
                wp_send_json_error([
                    'message' => 'Mã QR đã hết hạn. Bấm "Tạo mã mới" để thu thêm.',
                    'expired' => true,
                ]);
            }
            $qr_gateway_info = is_array($qr_payment['gateway_info'] ?? null) ? $qr_payment['gateway_info'] : [];
        }

        $now = current_time('mysql');
        $employee_id = get_current_user_id();
        $multi_group = 'extra_multi_' . $order_id . '_' . time();

        $wpdb->query('START TRANSACTION');

        $new_receipt_ids = [];
        $transfer_receipt_id = 0;
        $ok = true;

        foreach ($lines as $line) {
            $method = $line['method'];
            $amount = $line['amount'];
            $is_transfer = ($method === 'bank_transfer');

            $line_label = (string) ($line['label'] ?? '');
            $receipt_meta = [
                'receipt_method' => class_exists('TGS_POS_Payment_Method')
                    ? TGS_POS_Payment_Method::receipt_code($method)
                    : $method,
                'receipt_method_source' => $method,
                'payment_method_label' => $line_label !== '' ? $line_label : self::get_payment_method_label($method),
                'sale_code' => $current['sale_code'],
                'is_extra_payment' => 1,
                'created_via' => 'pos_extra_payment_multi',
                'extra_multi_group' => $multi_group,
            ];

            if ($is_transfer && $qr_payment) {
                // Nhãn GIỮ "Chuyển khoản" cho thống nhất (không đổi thành "Quét mã <ngân hàng>").
                $receipt_meta['payment_request_id'] = $payment_request_id;
                $receipt_meta['payment_request_key'] = $request_key;
                $receipt_meta['transfer_content'] = sanitize_text_field($qr_gateway_info['content'] ?? '');
                $receipt_meta['bank_id'] = sanitize_text_field($qr_gateway_info['bank_id'] ?? '');
                $receipt_meta['bank_name'] = sanitize_text_field($qr_gateway_info['bank_name'] ?? '');
                $receipt_meta['bank_account_number'] = sanitize_text_field($qr_gateway_info['account_number'] ?? '');
                $receipt_meta['bank_account_name'] = sanitize_text_field($qr_gateway_info['account_name'] ?? '');
            }

            $meta_inserted = $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => wp_json_encode($receipt_meta, JSON_UNESCAPED_UNICODE),
                'user_id' => $employee_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if (!$meta_inserted) {
                $ok = false;
                break;
            }
            $meta_id = intval($wpdb->insert_id);

            $receipt_code = class_exists('TGS_POS_Order_Handler')
                ? TGS_POS_Order_Handler::generate_public_ticket_code('PT')
                : 'PT' . strtoupper(wp_generate_password(6, false, false));

            /*
             * Bộ cột tối thiểu — giống hệt add_order_payment() và split() — chạy
             * được cả trên site local_ledger còn thiếu cột
             * local_ledger_source / local_ledger_software_source.
             */
            $inserted = $wpdb->insert($ledger_table, [
                'local_ledger_code' => $receipt_code,
                'local_ledger_title' => 'Phiếu thu ' . $receipt_code . ' (Thu thêm Đa HTTT cho ' . $current['sale_code'] . ')',
                'local_ledger_type' => $type_receipt,
                'local_ledger_note' => $note !== '' ? $note : ('Thu thêm (Đa HTTT) cho đơn ' . $current['sale_code']),
                'local_ledger_total_amount' => $amount,
                'local_ledger_item_id' => !empty($current['local_ledger_item_id'])
                    ? (string) $current['local_ledger_item_id']
                    : null,
                'local_ledger_person_id' => $current['customer_id'],
                'local_ledger_parent_id' => $order_id,
                'local_ledger_meta_id' => $meta_id,
                'local_ledger_status' => 4,
                'local_ledger_approver_status' => 1,
                'local_ledger_approver_id' => $employee_id,
                'user_id' => $employee_id,
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if (!$inserted) {
                $ok = false;
                break;
            }
            $rid = intval($wpdb->insert_id);
            $new_receipt_ids[] = $rid;
            if ($is_transfer) {
                $transfer_receipt_id = $rid;
            }
        }

        if ($ok && $qr_payment && $transfer_receipt_id > 0) {
            $confirmed = TTCK_API::mark_paid_manually(
                $payment_request_id,
                'POS: Nhân viên xác nhận đã nhận khoản CK (Đa HTTT) cho ' . $current['sale_code'] . '.'
            );
            if (is_wp_error($confirmed)) {
                $ok = false;
            } elseif (!TTCK_API::mark_payload_committed($payment_request_id, $transfer_receipt_id)) {
                $ok = false;
            }
        }

        if (!$ok) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(['message' => 'Không tạo được phiếu thu Đa HTTT — đã hoàn tác.']);
        }

        $wpdb->query('COMMIT');

        self::invalidate_dashboard_cache();

        if ($qr_payment && $transfer_receipt_id > 0 && class_exists('TGS_POS_QR_Manual_Confirm')) {
            TGS_POS_QR_Manual_Confirm::fire([
                'source'      => 'extra_multi',
                'payment_id'  => $payment_request_id,
                'paid_before' => !empty($qr_payment['is_paid']),
                'order_id'    => $order_id,
                'amount'      => $transfer_amount,
            ]);
        }

        $resp = [
            'message' => sprintf(
                'Đã thu thêm %sđ cho đơn %s bằng %d hình thức.',
                number_format($sum, 0, ',', '.'),
                $current['sale_code'],
                count($lines)
            ),
            'new_receipt_ids' => $new_receipt_ids,
            'payments' => self::collect_order_payments($order_id),
        ];
        wp_send_json_success($resp);
    }

    /**
     * Cột JSON local_ledger_advance_meta có tồn tại không.
     *
     * Một số site chưa chạy migration bổ sung cột nên không được SELECT thẳng
     * cột này trong truy vấn — chọn thiếu thì nguyên màn Đơn hàng gãy "unknown
     * column". TGS_POS_Sale_Source::save_to_ledger() cũng tự soi cột trước khi
     * ghi vì cùng lý do. Kết quả nhớ trong static để mỗi request chỉ hỏi một lần.
     */
    private static function ledger_has_advance_meta_column()
    {
        static $has_advance_meta = null;
        if ($has_advance_meta !== null) {
            return $has_advance_meta;
        }

        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM {$ledger_table} LIKE %s",
            'local_ledger_advance_meta'
        ));

        $has_advance_meta = ($column === 'local_ledger_advance_meta');
        return $has_advance_meta;
    }

    /**
     * Mã phiếu HTsoft đã mapping, đọc từ cột JSON local_ledger_advance_meta.
     * bhdcode = hoá đơn bán; bhtcode = phiếu hoàn. '' nếu chưa đẩy/đồng bộ.
     */
    private static function read_htsoft_code_from_meta($advance_meta_json)
    {
        $adv = json_decode((string) $advance_meta_json, true);
        if (is_array($adv) && isset($adv['htsoft']) && is_array($adv['htsoft'])) {
            return (string) ($adv['htsoft']['bhdcode'] ?? ($adv['htsoft']['bhtcode'] ?? ''));
        }
        return '';
    }

    /**
     * Mã phiếu HTsoft để HIỂN THỊ cho một phiếu bán.
     *
     * Phiếu thường/hoàn: đọc thẳng meta của chính phiếu (bhdcode/bhtcode).
     * PHIẾU Z (mã …Z): AddIn tạo hóa đơn thứ hai mã = <mã chính>+'Z', và lưu
     * bhdcode_z vào meta PHIẾU CHA (không lưu riêng trên phiếu Z). Nên phiếu Z
     * lấy mã HTsoft của nó từ advance_meta.htsoft.bhdcode_z của phiếu cha.
     */
    private static function resolve_htsoft_display_code($advance_meta_json, $order_code, $parent_id)
    {
        $code = self::read_htsoft_code_from_meta($advance_meta_json);
        if ($code !== '') {
            return $code;
        }
        $parent_id = (int) $parent_id;
        if ($parent_id > 0 && self::sale_code_looks_like_promo_split((string) $order_code)) {
            global $wpdb;
            $pz = $wpdb->get_var($wpdb->prepare(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(local_ledger_advance_meta, '$.htsoft.bhdcode_z'))
                   FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
                $parent_id
            ));
            if ($pz !== null && $pz !== '' && $pz !== 'null') {
                return (string) $pz;
            }
        }
        return '';
    }

    private static function format_list_order_row($row, $status_map, $receipt_payment_snapshots = [])
    {
        $order_id = intval($row['local_ledger_id'] ?? 0);
        $status = intval($row['local_ledger_status']);
        $printed = false;
        $discount = 0;
        $points_used = 0;
        $loyalty_points_earned = 0;
        $delivery_method = 'Tại chỗ';
        // Nguồn bán nằm trong cột JSON local_ledger_advance_meta (khoá pos_sale_source).
        $sale_source = class_exists('TGS_POS_Sale_Source')
            ? TGS_POS_Sale_Source::read_from_meta($row['local_ledger_advance_meta'] ?? '')
            : '';
        // Lý do xuất — cùng cột, khoá export_reason.
        $export_reason = class_exists('TGS_POS_Export_Reason')
            ? TGS_POS_Export_Reason::read_from_meta($row['local_ledger_advance_meta'] ?? '')
            : '';
        // Bill Z (phiếu con tách KM) không mang nguồn bán / lý do riêng — THỪA HƯỞNG từ
        // phiếu cha, giống HTsoft copy BDCODE sang bill Z. Fallback đọc meta phiếu cha.
        $parent_id = intval($row['local_ledger_parent_id'] ?? 0);
        if ($parent_id > 0 && ($sale_source === '' || $export_reason === '')) {
            global $wpdb;
            $padv = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_advance_meta FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d",
                $parent_id
            ));
            if ($padv) {
                if ($sale_source === '' && class_exists('TGS_POS_Sale_Source')) {
                    $sale_source = TGS_POS_Sale_Source::read_from_meta($padv);
                }
                if ($export_reason === '' && class_exists('TGS_POS_Export_Reason')) {
                    $export_reason = TGS_POS_Export_Reason::read_from_meta($padv);
                }
            }
        }
        $payment_method = 'cash';
        $payment_method_label = self::get_payment_method_label($payment_method);
        $payment_receipts = [];
        $printed = 0;
        $pending_payment_receipts = [];
        $customer_cash_given = 0;
        $is_split_payment = false;
        $applied_promotions = [];
        $selected_rewards = [];
        $issued_vouchers = [];

        if (!empty($row['local_ledger_meta_value'])) {
            $meta = json_decode($row['local_ledger_meta_value'], true);
            if (is_array($meta)) {
                if (!empty($meta['pos_printed'])) {
                    $printed = true;
                }

                $discount = floatval($meta['discount'] ?? 0);
                $points_used = intval($meta['points_used'] ?? 0);
                $applied_promotions = is_array($meta['applied_promotions'] ?? null)
                    ? $meta['applied_promotions']
                    : [];
                $selected_rewards = is_array($meta['selected_rewards'] ?? null)
                    ? $meta['selected_rewards']
                    : [];
                $issued_vouchers = is_array($meta['issued_vouchers'] ?? null)
                    ? $meta['issued_vouchers']
                    : [];
                $delivery_method = sanitize_text_field($meta['delivery_method'] ?? $delivery_method);
                $payment_snapshot = self::get_payment_snapshot_from_meta($meta, 'cash');
                $payment_method = $payment_snapshot['payment_method'];
                $payment_method_label = $payment_snapshot['payment_method_label'];
                $payment_receipts = $payment_snapshot['payment_receipts'];
                $pending_payment_receipts = $payment_snapshot['pending_payment_receipts'];
                $is_split_payment = !empty($payment_snapshot['is_split_payment']);

                $loyalty_points_earned = intval($meta['points_earned'] ?? 0);
                if ($loyalty_points_earned <= 0 && !empty($applied_promotions)) {
                    foreach ($applied_promotions as $promo) {
                        if (($promo['type'] ?? '') === 'loyalty_points') {
                            $loyalty_points_earned += intval(
                                $promo['points_earned']
                                    ?? ($promo['calculated_result']['points_earned'] ?? 0)
                            );
                        }
                    }
                }
            }
        }

        if ($order_id > 0 && !empty($receipt_payment_snapshots[$order_id])) {
            $payment_snapshot = $receipt_payment_snapshots[$order_id];
            $payment_receipts = $payment_snapshot['payment_receipts'];
            if (!$is_split_payment && empty($pending_payment_receipts)) {
                $payment_method = $payment_snapshot['payment_method'];
                $payment_method_label = $payment_snapshot['payment_method_label'];
                $is_split_payment = !empty($payment_snapshot['is_split_payment']);
            } elseif (!empty($payment_snapshot['is_split_payment'])) {
                $payment_method = $payment_snapshot['payment_method'];
                $payment_method_label = $payment_snapshot['payment_method_label'];
                $is_split_payment = true;
            }
        }

        if (!empty($row['local_ledger_note']) && strpos($row['local_ledger_note'], 'KM:') !== false) {
            if (preg_match('/\|\s*KM:\s*(.+)$/u', $row['local_ledger_note'], $matches)) {
                $promo_names = array_filter(array_map('trim', preg_split('/\s*,\s*/u', $matches[1])));
                foreach ($promo_names as $index => $promo_name) {
                    if ($promo_name === '') {
                        continue;
                    }

                    $normalized_name = mb_strtolower(trim((string) $promo_name));
                    $exists = false;
                    foreach ($applied_promotions as $promo) {
                        $current_name = mb_strtolower(trim((string) ($promo['name'] ?? '')));
                        if ($current_name === $normalized_name) {
                            $exists = true;
                            break;
                        }
                    }

                    if (!$exists) {
                        $applied_promotions[] = [
                            'id' => 'note_promo_' . $index,
                            'name' => $promo_name,
                            'source' => 'sale_note',
                        ];
                    }
                }
            }
        }

        $promotion_names = array_values(array_filter(array_map(static function ($promo) {
            return trim((string) ($promo['name'] ?? ''));
        }, $applied_promotions)));

        if (count($payment_receipts) > 1) {
            $payment_method = 'split';
            $payment_method_label = 'Hỗn hợp';
            $is_split_payment = true;
        }

        $payment_display_text = self::build_list_order_payment_display_text(
            $payment_method_label,
            $payment_receipts,
            $pending_payment_receipts
        );

        $customer_name = sanitize_text_field($row['local_ledger_person_name'] ?? '');
        if ($customer_name === '') {
            $customer_name = 'Khách lẻ';
        }

        $cashier_name = sanitize_text_field($row['cashier_display_name'] ?? '');
        if ($cashier_name === '') {
            $cashier_name = sanitize_text_field($row['cashier_user_login'] ?? '');
        }
        $order_note = self::extract_order_note($row['local_ledger_note'] ?? '');

        $gift_item_count = intval($row['gift_item_count'] ?? 0);
        $has_gifts = $gift_item_count > 0 || !empty($selected_rewards) || !empty($issued_vouchers);
        $has_promotions = self::order_has_promotion_effects([
            'discount' => $discount,
            'points_used' => $points_used,
            'loyalty_points_earned' => $loyalty_points_earned,
            'promotion_names' => $promotion_names,
            'gift_item_count' => $gift_item_count,
            'selected_rewards' => $selected_rewards,
            'issued_vouchers' => $issued_vouchers,
        ]);

        // Mã phiếu HTsoft đã mapping (AddIn/connector trả về, lưu ở advance_meta.htsoft).
        // Phiếu Z lấy bhdcode_z từ meta phiếu cha.
        $ma_htsoft = self::resolve_htsoft_display_code(
            $row['local_ledger_advance_meta'] ?? '',
            $row['local_ledger_code'] ?? '',
            $parent_id
        );

        return [
            'id' => $order_id,
            'code' => $row['local_ledger_code'],
            'ma_htsoft' => $ma_htsoft,
            'is_promo_split' => !empty($row['local_ledger_parent_id'])
                && self::sale_code_looks_like_promo_split($row['local_ledger_code'] ?? ''),
            'status' => $status_map[$status] ?? ('Trạng thái #' . $status),
            'total' => floatval($row['local_ledger_total_amount']),
            /*
             * Ba con số để nhân viên đối chiếu quỹ:
             *   total      — tiền hàng của đơn (số phải thu)
             *   paid_total — tiền THẬT đã thu, cộng từ toàn bộ phiếu thu của đơn
             *                (tiền mặt + chuyển khoản + thẻ + thu bổ sung)
             *   debt_total — còn thiếu. Âm nghĩa là thu dôi (làm tròn/khách bo).
             */
            'paid_total' => self::sum_order_paid_amount($payment_receipts),
            'debt_total' => floatval($row['local_ledger_total_amount'])
                - self::sum_order_paid_amount($payment_receipts),
            'item_count' => floatval($row['item_count']),
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'printed' => $printed ? 1 : 0,
            'customer_name' => $customer_name,
            'customer_phone' => sanitize_text_field($row['local_ledger_person_phone'] ?? ''),
            'user_login' => sanitize_text_field($row['customer_user_login'] ?? ''),
            'customer_type' => !empty($row['user_wp_id']) ? 'member' : 'guest',
            'cashier_name' => $cashier_name,
            'order_note' => $order_note,
            'delivery_method' => $delivery_method,
            'sale_source' => $sale_source,
            'export_reason' => $export_reason,
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'payment_display_text' => $payment_display_text,
            'payment_receipts' => $payment_receipts,
            'pending_payment_receipts' => $pending_payment_receipts,
            'discount' => $discount,
            'points_used' => $points_used,
            'loyalty_points_earned' => $loyalty_points_earned,
            'has_promotions' => $has_promotions ? 1 : 0,
            'promotions_count' => count($promotion_names),
            'promotion_names' => $promotion_names,
            'has_gifts' => $has_gifts ? 1 : 0,
            'gift_count' => max($gift_item_count, count($selected_rewards) + count($issued_vouchers)),
            'is_split_payment' => $is_split_payment ? 1 : 0,
        ];
    }

    private static function order_has_promotion_effects(array $order)
    {
        $promotion_names = is_array($order['promotion_names'] ?? null) ? $order['promotion_names'] : [];
        $selected_rewards = is_array($order['selected_rewards'] ?? null) ? $order['selected_rewards'] : [];
        $issued_vouchers = is_array($order['issued_vouchers'] ?? null) ? $order['issued_vouchers'] : [];

        if (!empty($promotion_names)) {
            return true;
        }

        if (floatval($order['discount'] ?? 0) > 0) {
            return true;
        }

        if (intval($order['points_used'] ?? 0) > 0) {
            return true;
        }

        if (intval($order['loyalty_points_earned'] ?? 0) > 0) {
            return true;
        }

        if (intval($order['gift_item_count'] ?? 0) > 0) {
            return true;
        }

        if (!empty($selected_rewards) || !empty($issued_vouchers)) {
            return true;
        }

        return false;
    }

    private static function hydrate_list_order_searchable_lot_codes(array &$orders)
    {
        global $wpdb;

        $order_ids = array_values(array_unique(array_filter(array_map(static function ($order) {
            return intval($order['id'] ?? 0);
        }, $orders))));

        if (empty($order_ids)) {
            return;
        }

            $ledger_table = $wpdb->prefix . 'local_ledger';
            $item_table = $wpdb->prefix . 'local_ledger_item';
            $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $id_placeholders = implode(', ', array_fill(0, count($order_ids), '%d'));
            $item_ledger_id_expression = self::get_list_order_item_ledger_id_expression('parent_l', $ledger_table, $item_table);
        $sql = "SELECT parent_l.local_ledger_id AS order_id, li.list_product_lots, li.local_ledger_item_meta
                FROM $ledger_table parent_l
                INNER JOIN $item_table li ON li.local_ledger_id = $item_ledger_id_expression
                WHERE parent_l.local_ledger_type = %d
                  AND parent_l.local_ledger_source = %d
                  AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
                  AND parent_l.local_ledger_id IN ($id_placeholders)
                  AND li.local_ledger_id IS NOT NULL
                  AND (li.is_deleted = 0 OR li.is_deleted IS NULL)";

            $params = array_merge([$type_sale_order, $source_pos], $order_ids);
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        $tokens_by_order = [];
        $lot_ids_by_order = [];
        $all_lot_ids = [];

        foreach ($rows as $row) {
            $order_id = intval($row['order_id'] ?? 0);
            if ($order_id <= 0) {
                continue;
            }

            if (!isset($tokens_by_order[$order_id])) {
                $tokens_by_order[$order_id] = [];
            }

            $lot_ids = self::parse_list_order_lot_ids($row['list_product_lots'] ?? '');
            if (!empty($lot_ids)) {
                if (!isset($lot_ids_by_order[$order_id])) {
                    $lot_ids_by_order[$order_id] = [];
                }

                foreach ($lot_ids as $lot_id) {
                    $lot_ids_by_order[$order_id][$lot_id] = $lot_id;
                    $all_lot_ids[$lot_id] = $lot_id;
                }
            }

            $item_meta = !empty($row['local_ledger_item_meta'])
                ? (json_decode($row['local_ledger_item_meta'], true) ?: [])
                : [];
            self::append_list_order_searchable_lot_codes_from_item_meta($tokens_by_order[$order_id], $item_meta);
        }

        if (!empty($all_lot_ids)) {
            $lot_code_map = self::get_list_order_lot_code_map(array_values($all_lot_ids));
            foreach ($lot_ids_by_order as $order_id => $lot_ids) {
                foreach ($lot_ids as $lot_id) {
                    self::append_list_order_searchable_code($tokens_by_order[$order_id], $lot_code_map[$lot_id] ?? '');
                }
            }
        }

        foreach ($orders as &$order) {
            $order_id = intval($order['id'] ?? 0);
            $order['searchable_item_codes'] = array_values($tokens_by_order[$order_id] ?? []);
        }
        unset($order);
    }

    private static function append_list_order_searchable_lot_codes_from_item_meta(array &$tokens, $item_meta)
    {
        if (!is_array($item_meta)) {
            return;
        }

        self::append_list_order_searchable_code($tokens, self::get_list_order_preferred_lot_identifier(
            $item_meta['lot_code'] ?? '',
            $item_meta['barcode'] ?? ''
        ));

        $lot_barcodes = $item_meta['lot_barcodes'] ?? [];
        if (is_array($lot_barcodes)) {
            foreach ($lot_barcodes as $lot_barcode) {
                if (is_array($lot_barcode)) {
                    self::append_list_order_searchable_code($tokens, self::get_list_order_preferred_lot_identifier(
                        $lot_barcode['lot_code'] ?? '',
                        $lot_barcode['barcode'] ?? ''
                    ));
                } elseif (is_string($lot_barcode)) {
                    self::append_list_order_searchable_code($tokens, $lot_barcode);
                }
            }
        }

        $lot_details = $item_meta['lot_details'] ?? [];
        if (is_array($lot_details)) {
            foreach ($lot_details as $lot_detail) {
                if (!is_array($lot_detail)) {
                    continue;
                }

                self::append_list_order_searchable_code($tokens, self::get_list_order_preferred_lot_identifier(
                    $lot_detail['lot_code'] ?? '',
                    $lot_detail['barcode'] ?? ''
                ));
            }
        }
    }

    private static function get_list_order_preferred_lot_identifier($lot_code, $lot_barcode = '')
    {
        $lot_code = sanitize_text_field((string) $lot_code);
        if ($lot_code !== '') {
            return $lot_code;
        }

        return sanitize_text_field((string) $lot_barcode);
    }

    private static function parse_list_order_lot_ids($raw_lot_ids)
    {
        $lot_ids = is_array($raw_lot_ids)
            ? $raw_lot_ids
            : json_decode((string) $raw_lot_ids, true);

        if (!is_array($lot_ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $lot_ids))));
    }

    private static function get_list_order_lot_code_map($lot_ids, $search = '')
    {
        global $wpdb;

        $lot_ids = array_values(array_unique(array_filter(array_map('intval', (array) $lot_ids))));
        if (empty($lot_ids)) {
            return [];
        }

        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        if ($wpdb->get_var("SHOW TABLES LIKE '$lot_table'") !== $lot_table) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($lot_ids), '%d'));
        $sql = "SELECT global_product_lot_id, lot_code, global_product_lot_barcode
                FROM $lot_table
                WHERE global_product_lot_id IN ($placeholders)";
        $rows = $wpdb->get_results($wpdb->prepare($sql, $lot_ids), ARRAY_A);
        $lot_code_map = [];
        $normalized_search = mb_strtolower(trim((string) $search));

        foreach ($rows as $row) {
            $lot_id = intval($row['global_product_lot_id'] ?? 0);
            $lot_identifier = self::get_list_order_preferred_lot_identifier(
                $row['lot_code'] ?? '',
                $row['global_product_lot_barcode'] ?? ''
            );
            if ($lot_id <= 0 || $lot_identifier === '') {
                continue;
            }

            if ($normalized_search !== '' && mb_strpos(mb_strtolower($lot_identifier), $normalized_search) === false) {
                continue;
            }

            $lot_code_map[$lot_id] = $lot_identifier;
        }

        return $lot_code_map;
    }

    private static function append_list_order_searchable_code(array &$tokens, $value)
    {
        $value = sanitize_text_field((string) $value);
        if ($value === '') {
            return;
        }

        $tokens[$value] = $value;
    }

    private static function get_list_order_export_rows($orders)
    {
        $rows = [[
            'Mã đơn',
            'Trạng thái',
            'Đã in',
            'Khách hàng',
            'SĐT',
            'User login',
            'Thu ngân',
            'Thanh toán',
            'Tổng tiền',
            'Giảm giá',
            'Số món',
            'Điểm đã dùng',
            'Điểm tích lũy',
            'Khuyến mãi',
            'Có quà/voucher',
            'Tạo lúc',
            'Cập nhật',
        ]];

        foreach ($orders as $order) {
            $rows[] = [
                (string) ($order['code'] ?? ''),
                (string) ($order['status'] ?? ''),
                intval($order['printed'] ?? 0) === 1 ? 'Đã in' : 'Chưa in',
                (string) ($order['customer_name'] ?? ''),
                (string) ($order['customer_phone'] ?? ''),
                (string) ($order['user_login'] ?? ''),
                (string) ($order['cashier_name'] ?? ''),
                (string) ($order['payment_method_label'] ?? ''),
                (string) floatval($order['total'] ?? 0),
                (string) floatval($order['discount'] ?? 0),
                (string) intval($order['item_count'] ?? 0),
                (string) intval($order['points_used'] ?? 0),
                (string) intval($order['loyalty_points_earned'] ?? 0),
                implode(', ', is_array($order['promotion_names'] ?? null) ? $order['promotion_names'] : []),
                intval($order['has_gifts'] ?? 0) === 1 ? 'Có' : 'Không',
                (string) ($order['created_at'] ?? ''),
                (string) ($order['updated_at'] ?? ''),
            ];
        }

        return $rows;
    }

    private static function stream_list_order_csv_export($orders, $filename)
    {
        if (ob_get_length()) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        foreach (self::get_list_order_export_rows($orders) as $row) {
            fputcsv($output, $row);
        }
        fclose($output);
        exit;
    }

    private static function stream_list_order_excel_export($orders, $filename)
    {
        if (ob_get_length()) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);

        $rows = self::get_list_order_export_rows($orders);
        echo '<html><head><meta charset="utf-8"></head><body><table border="1">';
        foreach ($rows as $row_index => $row) {
            echo '<tr>';
            foreach ($row as $cell) {
                $tag = $row_index === 0 ? 'th' : 'td';
                echo '<' . $tag . '>' . esc_html((string) $cell) . '</' . $tag . '>';
            }
            echo '</tr>';
        }
        echo '</table></body></html>';
        exit;
    }

    private static function matches_list_order_filters($order, $filters)
    {
        $printed_filter = $filters['printed'] ?? 'all';
        if ($printed_filter === 'printed' && intval($order['printed'] ?? 0) !== 1) {
            return false;
        }
        if ($printed_filter === 'unprinted' && intval($order['printed'] ?? 0) === 1) {
            return false;
        }

        $status_filter = trim((string) ($filters['status'] ?? 'all'));
        if ($status_filter !== '' && $status_filter !== 'all' && (string) ($order['status'] ?? '') !== $status_filter) {
            return false;
        }

        if (!self::matches_list_order_date_filter($order['created_at'] ?? '', $filters['date_filter'] ?? 'all')) {
            return false;
        }

        if (!self::matches_list_order_amount_filter(floatval($order['total'] ?? 0), $filters['amount_filter'] ?? 'all')) {
            return false;
        }

        if (!self::matches_list_order_item_count_filter(intval($order['item_count'] ?? 0), $filters['item_count_filter'] ?? 'all')) {
            return false;
        }

        if (!self::matches_list_order_payment_filter($order, $filters['payment_filter'] ?? 'all')) {
            return false;
        }

        if (!self::matches_list_order_promotion_filter($order, $filters['promotion_filter'] ?? 'all')) {
            return false;
        }

        if (!self::matches_list_order_customer_filter($order, $filters['customer_filter'] ?? 'all')) {
            return false;
        }

        if (!self::matches_list_order_cashier_filter($order, $filters['cashier_filter'] ?? 'all')) {
            return false;
        }

        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        if ($search !== '') {
            $promotion_names = is_array($order['promotion_names'] ?? null) ? implode(' ', $order['promotion_names']) : '';
            $searchable_item_codes = is_array($order['searchable_item_codes'] ?? null) ? implode(' ', $order['searchable_item_codes']) : '';
            $haystack = mb_strtolower(implode(' ', [
                (string) ($order['code'] ?? ''),
                (string) ($order['status'] ?? ''),
                (string) ($order['customer_name'] ?? ''),
                (string) ($order['customer_phone'] ?? ''),
                (string) ($order['user_login'] ?? ''),
                (string) ($order['cashier_name'] ?? ''),
                (string) ($order['payment_method_label'] ?? ''),
                $promotion_names,
                $searchable_item_codes,
            ]));
            if (mb_strpos($haystack, $search) === false) {
                return false;
            }
        }

        $column_filters = is_array($filters['column_filters'] ?? null) ? $filters['column_filters'] : [];
        $column_values = [
            'code' => (string) ($order['code'] ?? ''),
            'customer' => (string) ($order['customer_name'] ?? 'Khách lẻ'),
            'phone' => trim((string) ($order['customer_phone'] ?? '') . ' ' . (string) ($order['user_login'] ?? '')),
            'note' => (string) ($order['order_note'] ?? ''),
            'payment' => trim((string) ($order['payment_display_text'] ?? '') . ' ' . (string) ($order['payment_method_label'] ?? '') . ' ' . (string) ($order['payment_method'] ?? '')),
            'total' => number_format((float) ($order['total'] ?? 0), 0, ',', '.') . 'đ',
            'items' => (string) ($order['item_count'] ?? 0),
            'created' => ($timestamp = strtotime((string) ($order['created_at'] ?? ''))) ? wp_date('d/m/Y H:i', $timestamp) : (string) ($order['created_at'] ?? ''),
        ];
        foreach ($column_filters as $key => $needle) {
            if (($key === 'total' || $key === 'items') && array_key_exists($key, $column_values)) {
                $numeric_needle = preg_replace('/\D+/', '', (string) $needle);
                $numeric_value = preg_replace('/\D+/', '', (string) $column_values[$key]);
                if (trim((string) $needle) !== '' && ($numeric_needle === '' || strpos($numeric_value, $numeric_needle) === false)) {
                    return false;
                }
                continue;
            }
            $needle = mb_strtolower(remove_accents(trim((string) $needle)));
            if ($needle === '' || !array_key_exists($key, $column_values)) {
                continue;
            }
            $haystack = mb_strtolower(remove_accents((string) $column_values[$key]));
            if (mb_strpos($haystack, $needle) === false) {
                return false;
            }
        }

        return true;
    }

    private static function matches_list_order_date_filter($created_at, $filter)
    {
        $filter = trim((string) $filter);
        if ($filter === '' || $filter === 'all') {
            return true;
        }

        $timestamp = strtotime((string) $created_at);
        if (!$timestamp) {
            return false;
        }

        $now = current_time('timestamp');
        $today_start = strtotime(date('Y-m-d 00:00:00', $now));
        $order_day = strtotime(date('Y-m-d 00:00:00', $timestamp));
        $diff_days = (int) floor(($today_start - $order_day) / DAY_IN_SECONDS);

        if ($filter === 'today') {
            return $diff_days === 0;
        }
        if ($filter === 'yesterday') {
            return $diff_days === 1;
        }
        if ($filter === '7days') {
            return $diff_days >= 0 && $diff_days < 7;
        }
        if ($filter === 'month') {
            return date('Y-m', $timestamp) === date('Y-m', $now);
        }

        return true;
    }

    private static function matches_list_order_amount_filter($total, $filter)
    {
        if ($filter === 'under_200') {
            return $total < 200000;
        }
        if ($filter === '200_500') {
            return $total >= 200000 && $total < 500000;
        }
        if ($filter === '500_1000') {
            return $total >= 500000 && $total < 1000000;
        }
        if ($filter === 'above_1000') {
            return $total >= 1000000;
        }

        return true;
    }

    private static function matches_list_order_item_count_filter($item_count, $filter)
    {
        if ($filter === 'single') {
            return $item_count === 1;
        }
        if ($filter === 'few') {
            return $item_count >= 2 && $item_count <= 5;
        }
        if ($filter === 'bulk') {
            return $item_count > 5;
        }

        return true;
    }

    private static function normalize_list_order_payment_method($method)
    {
        $method = strtolower(trim((string) $method));
        if ($method === 'split') {
            return 'split';
        }
        if ($method === 'transfer' || $method === 'bank_transfer' || strpos($method, 'ttck_up_') === 0) {
            return 'transfer';
        }
        if (in_array($method, ['cash', 'qr', 'card'], true)) {
            return $method;
        }

        return $method ?: 'cash';
    }

    private static function build_list_order_payment_display_text($payment_method_label, $payment_receipts = [], $pending_payment_receipts = [])
    {
        $payment_method_label = trim((string) $payment_method_label);
        $payment_receipts = is_array($payment_receipts) ? $payment_receipts : [];
        $pending_payment_receipts = is_array($pending_payment_receipts) ? $pending_payment_receipts : [];

        $rows = array_merge($payment_receipts, $pending_payment_receipts);
        $rows = array_values(array_filter($rows, static function ($row) {
            return is_array($row) && floatval($row['amount'] ?? 0) > 0;
        }));

        if (count($rows) <= 1) {
            if (!empty($rows[0]['label'])) {
                return self::format_list_order_payment_label($rows[0]['label']);
            }

            $label = self::format_list_order_payment_label($payment_method_label);
            return $label !== '' ? $label : 'Tiền mặt';
        }

        $parts = [];
        foreach ($rows as $row) {
            $label = sanitize_text_field((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $label = self::format_list_order_payment_label($label);

            $amount = 0;
            $parts[] = sprintf(
                '%s %sđ',
                $label,
                number_format(round($amount), 0, ',', '.')
            );
            $parts[count($parts) - 1] = $label;
        }

        if (empty($parts)) {
            $label = self::format_list_order_payment_label($payment_method_label);
            return $label !== '' ? $label : 'Tiền mặt';
        }

        return implode(' + ', $parts);
    }

    private static function format_list_order_payment_label($label)
    {
        $label = sanitize_text_field((string) $label);
        if (preg_match('/^Quét\s+Mã\s+(.+)$/iu', $label, $matches)) {
            $label = 'QR ' . trim((string) ($matches[1] ?? ''));
        }

        /*
         * CHUẨN HOÁ nhãn cổng QR chuyển khoản ("QR Đi" / "Quét Mã Đi") -> "Chuyển khoản"
         * cho NHẤT QUÁN với dashboard & báo cáo (xem chỗ chuẩn hoá ở get_dashboard...).
         * Giữ hậu tố "(đối trừ)" nếu có. Các QR khác (POS AGR CT / POS VTB CN — thẻ) và
         * voucher KHÔNG dính vì không mang chữ "Đi".
         */
        if (mb_stripos($label, 'qr đi') !== false) {
            $label = 'QR VTB CT' . ((mb_stripos($label, 'đối trừ') !== false) ? ' (đối trừ)' : '');
        }

        return $label;
    }

    private static function get_dashboard_order_payment_breakdown($order)
    {
        $breakdown = [
            'cash' => 0,
            'transfer' => 0,
        ];

        $payment_receipts = is_array($order['payment_receipts'] ?? null) ? $order['payment_receipts'] : [];
        if (!empty($payment_receipts)) {
            foreach ($payment_receipts as $receipt) {
                $method = self::normalize_list_order_payment_method($receipt['method'] ?? '');
                $amount = floatval($receipt['amount'] ?? 0);
                if ($amount <= 0) {
                    continue;
                }

                if ($method === 'cash') {
                    $breakdown['cash'] += $amount;
                } elseif (in_array($method, ['transfer', 'card'], true)) {
                    $breakdown['transfer'] += $amount;
                }
            }

            return $breakdown;
        }

        $order_total = floatval($order['total'] ?? 0);
        $method = self::normalize_list_order_payment_method($order['payment_method'] ?? 'cash');
        if (in_array($method, ['transfer', 'card'], true)) {
            $breakdown['transfer'] = $order_total;
        } elseif ($method === 'cash') {
            $breakdown['cash'] = $order_total;
        }

        return $breakdown;
    }

    private static function matches_list_order_payment_filter($order, $filter)
    {
        if ($filter === '' || $filter === 'all') {
            return true;
        }

        return self::normalize_list_order_payment_method($order['payment_method'] ?? 'cash') === $filter;
    }

    private static function matches_list_order_promotion_filter($order, $filter)
    {
        if ($filter === '' || $filter === 'all') {
            return true;
        }

        if ($filter === 'with_promo') {
            return intval($order['has_promotions'] ?? 0) === 1;
        }
        if ($filter === 'without_promo') {
            return intval($order['has_promotions'] ?? 0) !== 1;
        }
        if ($filter === 'with_points') {
            return intval($order['points_used'] ?? 0) > 0 || intval($order['loyalty_points_earned'] ?? 0) > 0;
        }
        if ($filter === 'with_gifts') {
            return intval($order['has_gifts'] ?? 0) === 1;
        }

        return true;
    }

    private static function matches_list_order_customer_filter($order, $filter)
    {
        if ($filter === '' || $filter === 'all') {
            return true;
        }
        if ($filter === '__guest__') {
            return ($order['customer_type'] ?? 'guest') === 'guest';
        }
        if ($filter === '__member__') {
            return ($order['customer_type'] ?? 'guest') === 'member';
        }

        return (string) ($order['customer_name'] ?? '') === $filter;
    }

    private static function matches_list_order_cashier_filter($order, $filter)
    {
        if ($filter === '' || $filter === 'all') {
            return true;
        }

        return (string) ($order['cashier_name'] ?? '') === $filter;
    }

    private static function sort_list_orders_data(&$orders, $sort)
    {
        usort($orders, static function ($left, $right) use ($sort) {
            $left_created = strtotime((string) ($left['created_at'] ?? '')) ?: 0;
            $right_created = strtotime((string) ($right['created_at'] ?? '')) ?: 0;

            if ($sort === 'oldest') {
                return $left_created <=> $right_created;
            }
            if ($sort === 'total_desc') {
                return floatval($right['total'] ?? 0) <=> floatval($left['total'] ?? 0);
            }
            if ($sort === 'total_asc') {
                return floatval($left['total'] ?? 0) <=> floatval($right['total'] ?? 0);
            }
            if ($sort === 'items_desc') {
                return intval($right['item_count'] ?? 0) <=> intval($left['item_count'] ?? 0);
            }

            return $right_created <=> $left_created;
        });
    }

    /**
     * Lấy chi tiết đơn hàng (cho modal xem chi tiết)
     */
    public static function get_order_detail()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        $order_id = intval($_POST['order_id'] ?? 0);

        if ($order_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu order_id']);
        }

        $data = self::get_order_receipt_data($order_id);

        if (is_wp_error($data)) {
            wp_send_json_error(['message' => $data->get_error_message()]);
        }

        wp_send_json_success($data);
    }

    /**
     * DỮ LIỆU DỰNG BILL — MỘT NGUỒN DUY NHẤT.
     *
     * Tách khỏi get_order_detail() để chỗ khác gọi lại được, không phải chép
     * công thức tiền sang nơi thứ hai. Đang có hai nơi dùng:
     *
     *   1. Màn Đơn hàng của POS (in lại bill) — qua get_order_detail().
     *   2. Trang tra cứu hóa đơn điện tử công khai (plugin
     *      tra-cuu-hoa-don-dien-tu) — gọi thẳng hàm này sau switch_to_blog().
     *
     * Vì sao phải dùng chung: bill khách cầm ở quầy và bill khách tự tra trên
     * mạng phải ra CÙNG một con số. Chép công thức làm tròn sang nơi thứ hai là
     * sớm muộn hai bên lệch nhau 1đ, mà lúc đó không ai biết bên nào đúng.
     *
     * @param int $order_id local_ledger_id của phiếu bán (type SALE_ORDER).
     * @return array|WP_Error Mảng đúng dạng TGSReceiptTemplate.generate() cần.
     */
    public static function get_order_receipt_data($order_id)
    {
        global $wpdb;

        $order_id = intval($order_id);
        if ($order_id <= 0) {
            return new WP_Error('missing_order_id', 'Thiếu order_id');
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $person_table = $wpdb->prefix . 'local_ledger_person';
        $lot_table = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';

        /*
         * Cột mã số thuế được thêm sau nên shop cũ có thể chưa có — thiếu cột
         * mà SELECT thẳng là vỡ cả câu, không in được bill.
         */
        $receipt_tax_code_select = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM `{$person_table}` LIKE %s",
            'local_ledger_person_tax_code'
        )) === 'local_ledger_person_tax_code'
            ? 'p.local_ledger_person_tax_code'
            : "'' AS local_ledger_person_tax_code";

        // Lấy thông tin đơn hàng (SALE_ORDER)
        $order = $wpdb->get_row($wpdb->prepare(
            "SELECT l.*, p.local_ledger_person_name, p.local_ledger_person_phone, p.user_wp_id,
                    $receipt_tax_code_select
             FROM $ledger_table l
             LEFT JOIN $person_table p ON l.local_ledger_person_id = p.local_ledger_person_id
             WHERE l.local_ledger_id = %d AND (l.is_deleted = 0 OR l.is_deleted IS NULL)",
            $order_id
        ));

        if (!$order) {
            return new WP_Error('order_not_found', 'Không tìm thấy đơn hàng');
        }

        // Xác định ledger chứa items
        // Đối với SALE_ORDER (type 10), items nằm ở phiếu xuất hàng ngầm (child ledger type = SALE = 12)
        $items_ledger_id = $order_id;
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 2;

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
            "SELECT li.*
             FROM $item_table li
             WHERE li.local_ledger_id = %d AND (li.is_deleted = 0 OR li.is_deleted IS NULL)",
            $items_ledger_id
        ), ARRAY_A);
        $result_items = [];
        $gift_products = [];

        foreach ($items as $item) {
            $lot_barcodes = [];
            $lot_details = [];

            // Parse local_ledger_item_meta để lấy thông tin bổ sung
            $item_meta = [];
            if (!empty($item['local_ledger_item_meta'])) {
                $item_meta = json_decode($item['local_ledger_item_meta'], true) ?: [];
            }

            $product = self::resolve_global_product_for_ledger_item($item);
            $product_pos = $product ? TGS_POS_Global_Products::product_to_pos($product) : [];
            $product_name = (string) (
                $product_pos['base_name']
                ?? $item_meta['product_name']
                ?? $item_meta['name']
                ?? 'Sản phẩm'
            );
            $product_sku = (string) (
                $product_pos['sku']
                ?? $item_meta['sku']
                ?? $item['local_product_sku']
                ?? ''
            );
            $barcode_main = (string) ($product_pos['barcode_main'] ?? '');
            $tax = floatval($item['local_ledger_item_tax_percent'] ?? ($product_pos['tax'] ?? 0));
            $base_price_before_tax = floatval($item['price'] ?? 0);
            if ($base_price_before_tax <= 0) {
                $base_price_before_tax = floatval($item_meta['unit_price_effective'] ?? ($product_pos['price_before_tax'] ?? 0));
            }
            $base_price_after_discount_before_tax = floatval($item['local_ledger_item_price_after_discount'] ?? 0);
            if ($base_price_after_discount_before_tax <= 0) {
                $base_price_after_discount_before_tax = $base_price_before_tax;
            }
            $unit_ratio = floatval($item['local_ledger_item_unit_ratio'] ?? ($item_meta['unit_ratio'] ?? 1));
            if ($unit_ratio <= 0) {
                $unit_ratio = 1;
            }
            $unit_quantity = floatval($item['local_ledger_item_unit_quantity'] ?? ($item_meta['unit_quantity'] ?? 0));
            $selected_unit_name = (string) ($item['local_ledger_item_unit_name'] ?? ($item_meta['unit_name'] ?? $item_meta['unit'] ?? ''));
            $price_before_tax = round($base_price_after_discount_before_tax * $unit_ratio);
            $price_after_tax = $tax > 0
                ? round($price_before_tax * (1 + ($tax / 100)))
                : $price_before_tax;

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

            // Lấy giá từ product table (giống như pos-tailwind.js)
            // local_product_price = giá trước thuế
            // local_product_price_after_tax = giá sau thuế

            // Kiểm tra xem có phải quà tặng không
            // Cách 1: Check is_gift trong meta
            // Cách 2: Check note có chứa "Quà tặng KM"
            // Cách 3: Check cờ local_ledger_item_gift_type (luồng lưu hiện tại)
            $is_gift = false;
            $item_note = $item['local_ledger_item_note'] ?? '';

            if (!empty($item_meta['is_gift'])) {
                $is_gift = true;
            }
            if (intval($item['local_ledger_item_gift_type'] ?? 0) === 1) {
                $is_gift = true;
            }
            if (stripos($item_note, 'Quà tặng KM') !== false) {
                $is_gift = true;
            }

            $item_qty = floatval($item['local_ledger_item_qty'] ?? $item['quantity'] ?? 1);

            if ($is_gift) {
                // Thêm vào gift_products
                $gift_products[] = [
                    'productName' => $product_name ?: 'Sản phẩm tặng',
                    'productId' => $item['local_product_name_id'] ?? 0,
                    'sku' => $product_sku,
                    'product_sku' => $product_sku,
                    'quantity' => $unit_quantity > 0 ? $unit_quantity : $item_qty,
                    'unit' => $selected_unit_name,
                    'unit_name' => $selected_unit_name,
                    'unit_ratio' => $unit_ratio,
                    'display_price_after_tax' => 0,
                    'display_line_total' => 0,
                    'lotDetails' => $lot_details,
                    'note' => $item_note,
                ];
            } else {
                // Sản phẩm thường
                $display_qty = $unit_quantity > 0 ? $unit_quantity : $item_qty;

                // Tiền của dòng lấy từ SỐ TIỀN ĐÃ LƯU, không dựng lại bằng
                // công thức giá x thuế.
                //
                // Lý do: tiền hàng sau CK (trước thuế) + tiền thuế = đúng số
                // đã thu của khách, luôn đúng kể cả với những đơn cũ bị lưu
                // sai phần tách thuế/giá (xem chú thích ở pos-order.js). Còn
                // dựng lại bằng price_after_discount x (1 + thuế%) thì đơn cũ
                // ra sai — ví dụ đơn thu 980.000 in lại thành 760.000, lệch
                // hẳn tổng tiền của chính hóa đơn đó.
                $stored_line_tax = floatval($item['local_ledger_item_tax_amount'] ?? 0);
                $stored_line_total = round(
                    ($base_price_after_discount_before_tax * $item_qty) + $stored_line_tax
                );

                $display_line_total = $stored_line_total > 0
                    ? $stored_line_total
                    : round($display_qty * $price_after_tax);

                // Tiền hàng của dòng TRƯỚC chiết khấu, để suy ra CK từng dòng.
                // DB có lưu chiết khấu theo dòng nhưng chỉ phần trước thuế, còn
                // bill làm việc bằng tiền sau thuế — nên lấy hiệu của hai con số
                // tiền cho chắc.
                //
                // Thuế trước CK KHÔNG đọc cột local_ledger_item_tax_amount_before_discount
                // nữa (cột đã bỏ): nó luôn đúng bằng tiền hàng gốc x thuế suất,
                // đã đối chiếu với dữ liệu đơn cũ nên tính lại cho ra cùng số.
                $gross_before_tax = $base_price_before_tax * $item_qty;
                $gross_line_total = round($gross_before_tax * (1 + ($tax / 100)));

                // Tiền đã thu là con số chốt: tiền hàng gốc không bao giờ được
                // thấp hơn nó. Chặn ở đây để những đơn cũ lưu sai phần tách
                // thuế không kéo đơn giá tụt xuống (vd đơn thu 980.000 từng
                // dựng ra 760.000).
                $gross_line_total = max($gross_line_total, $display_line_total);

                // Đơn giá in trên bill là giá GỐC (trước CK) để đọc được:
                // đơn giá x SL - CK = thành tiền.
                $display_unit_price = $display_qty > 0
                    ? round($gross_line_total / $display_qty)
                    : $price_after_tax;

                // Chốt lại tiền hàng của dòng theo ĐƠN GIÁ ĐÃ LÀM TRÒN, rồi
                // mới suy ra CK. Nếu không, khách nhân đơn giá với số lượng
                // trên giấy sẽ lệch 1đ so với dòng thành tiền — phần lẻ do làm
                // tròn được dồn vào CK cho kín.
                $gross_line_total = $display_qty > 0
                    ? max((float) round($display_unit_price * $display_qty), (float) $display_line_total)
                    : $gross_line_total;
                $line_discount_amount = max(0, $gross_line_total - $display_line_total);

                $result_items[] = [
                    'name' => $product_name ?: 'Sản phẩm',
                    'qty' => $item_qty,
                    'unit_quantity' => $display_qty,
                    'unit_ratio' => $unit_ratio,
                    'unit_name' => $selected_unit_name,
                    'selectedSaleUnit' => $selected_unit_name,
                    'selectedSaleUnitRatio' => $unit_ratio,
                    'price' => $display_unit_price, // Giá sau thuế theo ĐVT đã bán
                    'display_price_after_tax' => $display_unit_price,
                    'unit_price_after_tax' => $display_unit_price,
                    'display_line_total' => $display_line_total,
                    'display_gross_line_total' => $gross_line_total,
                    'display_discount_amount' => $line_discount_amount,
                    'price_before_tax' => $price_before_tax, // Giá trước thuế (từ local_product_price)
                    'tax' => $tax,
                    'barcode_main' => $barcode_main,
                    'lot_barcodes' => $lot_barcodes,
                    'lot_details' => $lot_details,
                    'sku' => $product_sku,
                    'unit' => $selected_unit_name ?: ($item_meta['unit'] ?? ''),
                ];
            }
        }

        // Lấy tên thu ngân từ user_id của order
        $cashier_name = '';
        if (!empty($order->user_id)) {
            $user = get_userdata(intval($order->user_id));
            if ($user) {
                $cashier_name = $user->display_name ?: $user->user_login;
            }
        }

        // Lấy user_login của khách hàng từ user_wp_id
        $customer_user_login = '';
        if (!empty($order->user_wp_id)) {
            $customer_user = get_userdata(intval($order->user_wp_id));
            if ($customer_user) {
                $customer_user_login = $customer_user->user_login;
            }
        }

        // Lấy thông tin từ ledger_meta (applied_promotions, loyalty_points, etc.)
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $applied_promotions = [];
        $loyalty_points_earned = 0;
        $discount = 0;
        $points_used = 0;
        $selected_rewards = [];
        $issued_vouchers = [];
        $loyalty_points_after = 0;
        $delivery_method = 'Tại chỗ';
        $payment_method = 'cash';
        $payment_method_label = self::get_payment_method_label($payment_method);
        $payment_receipts = [];

        if (!empty($order->local_ledger_meta_id)) {
            $meta_value = $wpdb->get_var($wpdb->prepare(
                "SELECT local_ledger_meta_value FROM $meta_table WHERE local_ledger_meta_id = %d",
                intval($order->local_ledger_meta_id)
            ));

            if ($meta_value) {
                $meta_data = json_decode($meta_value, true);
                if (is_array($meta_data)) {
                    $applied_promotions = $meta_data['applied_promotions'] ?? [];
                    $discount = floatval($meta_data['discount'] ?? 0);
                    $points_used = intval($meta_data['points_used'] ?? 0);
                    $selected_rewards = is_array($meta_data['selected_rewards'] ?? null)
                        ? $meta_data['selected_rewards']
                        : [];
                    $issued_vouchers = is_array($meta_data['issued_vouchers'] ?? null)
                        ? $meta_data['issued_vouchers']
                        : [];
                    $delivery_method = sanitize_text_field($meta_data['delivery_method'] ?? $delivery_method);
                    $loyalty_points_earned = intval($meta_data['points_earned'] ?? $loyalty_points_earned);
                    $loyalty_points_after = floatval($meta_data['loyalty_points_after'] ?? 0);
                    $payment_snapshot = self::get_payment_snapshot_from_meta($meta_data, 'cash');
                    $payment_method = $payment_snapshot['payment_method'];
                    $payment_method_label = $payment_snapshot['payment_method_label'];
                    $payment_receipts = $payment_snapshot['payment_receipts'];
                    $printed = intval($meta_data['pos_printed'] ?? 0);
                    $customer_cash_given = floatval($meta_data['customer_cash_given'] ?? 0);

                    // Tính tổng điểm tích lũy từ applied_promotions
                    if ($loyalty_points_earned <= 0) {
                        foreach ($applied_promotions as $promo) {
                            if (($promo['type'] ?? '') === 'loyalty_points') {
                                $loyalty_points_earned += intval(
                                    $promo['points_earned']
                                        ?? ($promo['calculated_result']['points_earned'] ?? 0)
                                );
                            }
                        }
                    }
                }
            }
        }

        // Fallback cho pos-orders: nhiều đơn POS cũ/chuẩn hiện tại không giữ applied_promotions
        // trong local_ledger_meta vì meta này bị ghi đè ở bước đóng phiếu. Tuy nhiên tên chính sách
        // vẫn được append vào local_ledger_note theo dạng "| KM: A, B, C" khi tạo đơn.
        $receipt_payment_snapshots = self::get_payment_snapshots_from_receipts_by_order_ids([$order_id]);
        if (!empty($receipt_payment_snapshots[$order_id])) {
            $payment_snapshot = $receipt_payment_snapshots[$order_id];
            $payment_method = $payment_snapshot['payment_method'];
            $payment_method_label = $payment_snapshot['payment_method_label'];
            $payment_receipts = $payment_snapshot['payment_receipts'];
        }

        if (!empty($order->local_ledger_note) && strpos($order->local_ledger_note, 'KM:') !== false) {
            $note_promotions = [];
            if (preg_match('/\|\s*KM:\s*(.+)$/u', $order->local_ledger_note, $matches)) {
                $promo_names = array_filter(array_map('trim', preg_split('/\s*,\s*/u', $matches[1])));
                foreach ($promo_names as $index => $promo_name) {
                    if ($promo_name === '') {
                        continue;
                    }

                    $note_promotions[] = [
                        'id' => 'note_promo_' . $index,
                        'name' => $promo_name,
                        'source' => 'sale_note',
                    ];
                }
            }

            if (!empty($note_promotions)) {
                if (empty($applied_promotions)) {
                    $applied_promotions = $note_promotions;
                } else {
                    $existing_names = array_map(static function ($promo) {
                        return mb_strtolower(trim((string) ($promo['name'] ?? '')));
                    }, $applied_promotions);

                    foreach ($note_promotions as $note_promo) {
                        $normalized_name = mb_strtolower(trim((string) $note_promo['name']));
                        if (!in_array($normalized_name, $existing_names, true)) {
                            $applied_promotions[] = $note_promo;
                        }
                    }
                }
            }
        }

        // Loại phiếu hoàn phải khai ngay tại đây: trước đó câu đếm dùng biến
        // chưa tồn tại trong hàm này -> NULL -> đơn nào cũng ra 0 phiếu hoàn.
        $return_type = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;

        $return_count = intval($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM $ledger_table
             WHERE local_ledger_parent_id = %d
               AND local_ledger_type = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)",
            $order_id,
            $return_type
        )));

        /*
         * Số khách đưa lấy từ ảnh chụp lúc bán nếu có. Meta cũ vẫn giữ nguyên
         * làm nguồn dự phòng cho những đơn bán trước khi có snapshot.
         */
        $payment_snapshot = self::get_payment_snapshot($order_id);
        if ($payment_snapshot && $payment_snapshot['customer_paid'] > 0) {
            $customer_cash_given = $payment_snapshot['customer_paid'];
        }

        return [
            'id' => $order_id,
            'code' => $order->local_ledger_code ?? '',
            'customer_name' => $order->local_ledger_person_name ?? 'Khách lẻ',
            'customer_phone' => $order->local_ledger_person_phone ?? '',
            /*
             * Bill cần mã số thuế để biết có phải khách lẻ hay không:
             * có MST ⇒ không phải khách lẻ, dù tên là gì.
             * Xem assets/js/tgs-retail-buyer.js
             */
            'customer_tax_code' => $order->local_ledger_person_tax_code ?? '',
            'user_login' => $customer_user_login,
            'total' => floatval($order->local_ledger_total_amount ?? 0),
            'discount' => $discount,
            'created_at' => $order->created_at ?? '',
            'items' => $result_items,
            'gift_products' => $gift_products,
            'applied_promotions' => $applied_promotions,
            'loyalty_points_earned' => $loyalty_points_earned,
            'points_used' => $points_used,
            'selected_rewards' => $selected_rewards,
            'issued_vouchers' => $issued_vouchers,
            'loyalty_points_after' => $loyalty_points_after,
            'cashier_name' => $cashier_name,
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'payment_receipts' => $payment_receipts,
            'customer_cash_given' => $customer_cash_given,
            'sale_ledger_id' => $items_ledger_id,
            'order_note' => self::extract_order_note($order->local_ledger_note ?? ''),
            'delivery_method' => $delivery_method,
            // Nguồn bán nằm ở cột JSON local_ledger_advance_meta, không phải cột riêng
            'sale_source' => class_exists('TGS_POS_Sale_Source')
                ? TGS_POS_Sale_Source::read_from_meta($order->local_ledger_advance_meta ?? '')
                : '',
            // Lý do xuất — cùng cột, khoá export_reason.
            'export_reason' => class_exists('TGS_POS_Export_Reason')
                ? TGS_POS_Export_Reason::read_from_meta($order->local_ledger_advance_meta ?? '')
                : '',
            // Mã phiếu HTsoft đã mapping (bhdcode bán / bhtcode hoàn; phiếu Z -> bhdcode_z
            // của phiếu cha). '' nếu chưa đẩy.
            'ma_htsoft' => self::resolve_htsoft_display_code(
                $order->local_ledger_advance_meta ?? '',
                $order->local_ledger_code ?? '',
                intval($order->local_ledger_parent_id ?? 0)
            ),
            'has_return' => $return_count > 0 ? 1 : 0,
            'return_count' => $return_count,
            'printed' => $printed,
            /*
             * Quan hệ phiếu cha ↔ phiếu tách (mã Z). Màn hoàn hàng dựa vào đây
             * để nhắc nhân viên: hoàn ở phiếu chính thì thường phải hoàn cả quà
             * kèm theo, và ngược lại. Chỉ GỢI Ý, không tự động hoàn hộ.
             */
            'promo_split' => self::get_promo_split_link($order_id, 'child'),
            'parent_sale' => self::get_promo_split_link($order_id, 'parent'),
            /*
             * Ảnh chụp phần thanh toán lúc bán (TỔNG THANH TOÁN / KHÁCH THANH
             * TOÁN / TIỀN TRẢ LẠI). In lại bill thì đọc thẳng ba số này, không
             * dựng ngược từ tổng đơn — bản in lại phải giống hệt tờ khách cầm.
             */
            'payment_snapshot' => $payment_snapshot,
        ];
    }

    /**
     * Đọc ảnh chụp thanh toán đã lưu ở `local_ledger_advance_meta.pos_payment`.
     *
     * @return array|null null khi đơn cũ chưa có snapshot — nơi gọi tự dựng lại
     *                    như trước để bill đơn cũ vẫn in được.
     */
    private static function get_payment_snapshot($order_id)
    {
        global $wpdb;

        $order_id = intval($order_id);
        if ($order_id <= 0) {
            return null;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $has_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM {$ledger_table} LIKE %s",
            'local_ledger_advance_meta'
        ));
        if (!$has_column) {
            return null;
        }

        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_advance_meta FROM {$ledger_table} WHERE local_ledger_id = %d",
            $order_id
        ));
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded) || !is_array($decoded['pos_payment'] ?? null)) {
            return null;
        }

        $snapshot = $decoded['pos_payment'];

        return [
            'total_amount' => floatval($snapshot['total_amount'] ?? 0),
            'customer_paid' => floatval($snapshot['customer_paid'] ?? 0),
            'change_amount' => floatval($snapshot['change_amount'] ?? 0),
            'payment_method' => (string) ($snapshot['payment_method'] ?? ''),
            'payment_method_label' => (string) ($snapshot['payment_method_label'] ?? ''),
            'is_split_payment' => !empty($snapshot['is_split_payment']) ? 1 : 0,
            'receipts' => is_array($snapshot['receipts'] ?? null) ? $snapshot['receipts'] : [],
            'captured_at' => (string) ($snapshot['captured_at'] ?? ''),
        ];
    }

    /**
     * Phiếu liên quan của một phiếu bán: phiếu tách con (mã Z) hoặc phiếu cha.
     *
     * @param string $direction 'child' | 'parent'
     * @return array|null
     */
    private static function get_promo_split_link($order_id, $direction = 'child')
    {
        global $wpdb;

        $order_id = intval($order_id);
        if ($order_id <= 0) {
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
                $order_id,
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
                $order_id,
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

    /**
     * Lấy ghi chú NVBH từ local_ledger_note.
     *
     * Phiếu MỚI: local_ledger_note CHÍNH LÀ ghi chú (không bọc gì).
     * Phiếu CŨ: "Đơn POS {mã} | Ghi chú: {ghi chú}" — bóc lấy phần sau; nếu chỉ
     * có "Đơn POS {mã}" (chưa từng có ghi chú) thì trả rỗng.
     */
    private static function extract_order_note($raw_ledger_note)
    {
        $raw = trim((string) $raw_ledger_note);
        if ($raw === '') {
            return '';
        }

        // Phiếu CŨ có ghi chú
        if (preg_match('/\|\s*Ghi chú:\s*(.+)$/us', $raw, $matches)) {
            return trim((string) ($matches[1] ?? ''));
        }

        // Phiếu CŨ chỉ có tiêu đề "Đơn POS ..." — coi như chưa có ghi chú
        if (strpos($raw, 'Đơn POS ') === 0) {
            return '';
        }

        // Phiếu MỚI: cả chuỗi là ghi chú
        return $raw;
    }

    /**
     * Dựng local_ledger_note khi sửa ghi chú: LƯU THẲNG chữ NVBH nhập, không
     * bọc "Đơn POS {mã}" nữa (mã đơn đã có ở local_ledger_code).
     *
     * $raw_ledger_note / $sale_code giữ trong chữ ký cho tương thích, không dùng.
     * Sửa ghi chú của phiếu CŨ là dịp để dọn luôn về khuôn mới.
     */
    private static function build_ledger_note($raw_ledger_note, $sale_code, $order_note)
    {
        unset($raw_ledger_note, $sale_code);
        return trim((string) $order_note);
    }

    /**
     * Bổ sung / sửa ghi chú tổng cho phiếu bán đã lên đơn.
     *
     * Chỉ ghi vào đúng cột local_ledger_note của phiếu đó, không đụng tới
     * bất kỳ cột nào khác (tổng tiền, trạng thái, meta...).
     */
    public static function update_order_note()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce')) {
            wp_send_json_error(['message' => 'Nonce không hợp lệ'], 403);
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn'], 403);
        }

        global $wpdb;
        $ledger_id = intval($_POST['ledger_id'] ?? 0);
        if ($ledger_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu ledger_id']);
        }

        if ($blk = self::book_close_block_order($ledger_id)) {
            wp_send_json_error(['message' => $blk, 'book_closed' => true]);
        }

        $order_note = sanitize_textarea_field(wp_unslash($_POST['order_note'] ?? ''));
        $order_note = trim($order_note);

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;

        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT local_ledger_id, local_ledger_code, local_ledger_note, local_ledger_type
             FROM $ledger_table
             WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
            $ledger_id
        ));

        if (!$ledger) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu bán']);
        }

        if (intval($ledger->local_ledger_type) !== $type_sale_order) {
            wp_send_json_error(['message' => 'Phiếu này không phải phiếu bán hàng']);
        }

        $new_ledger_note = self::build_ledger_note(
            $ledger->local_ledger_note,
            $ledger->local_ledger_code,
            $order_note
        );

        if ($new_ledger_note === trim((string) $ledger->local_ledger_note)) {
            wp_send_json_success([
                'ledger_id' => $ledger_id,
                'order_note' => $order_note,
                'unchanged' => true,
            ]);
        }

        $updated = $wpdb->update(
            $ledger_table,
            ['local_ledger_note' => $new_ledger_note],
            ['local_ledger_id' => $ledger_id],
            ['%s'],
            ['%d']
        );

        if ($updated === false) {
            wp_send_json_error(['message' => 'Không lưu được ghi chú']);
        }

        // ─── NHẬT KÝ + ZALO (plugin tgs_audit_log, nếu có) ───
        if (class_exists('TGS_Audit_Log')) {
            $shop_blog_id = get_current_blog_id();
            $shop_code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$wpdb->base_prefix}blogs WHERE blog_id = %d",
                $shop_blog_id
            ));
            $before_note = self::extract_order_note($ledger->local_ledger_note);
            $short = static function ($s) {
                $s = trim(preg_replace('/\s+/', ' ', (string) $s));
                return $s === '' ? '(trống)' : (mb_strlen($s) > 60 ? mb_substr($s, 0, 60) . '…' : $s);
            };

            TGS_Audit_Log::record([
                'channel'      => 'pos_order',
                'action'       => 'order_note_changed',
                'action_label' => 'Sửa ghi chú đơn hàng (Lịch sử đơn hàng)',
                'severity'     => 'sensitive',
                'site'         => [
                    'blog_id' => $shop_blog_id,
                    'code'    => $shop_code,
                    'name'    => get_bloginfo('name'),
                ],
                'target' => [
                    'type' => 'phieu_ban',
                    'id'   => $ledger_id,
                    'code' => (string) $ledger->local_ledger_code,
                    'shop' => $shop_code,
                ],
                'summary' => 'Ghi chú: "' . $short($before_note) . '" → "' . $short($order_note) . '"',
                'changes' => [
                    'note' => ['before' => $before_note, 'after' => $order_note],
                ],
            ]);
        }

        wp_send_json_success([
            'ledger_id' => $ledger_id,
            'order_note' => self::extract_order_note($new_ledger_note),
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
     * Create WooCommerce order from POS data
     *
     * @param array $data Order data
     * @return int|WP_Error Order ID or error
     */
    public static function save_receipt_settings()
    {
        $nonce = $_POST['tgs_nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Nonce không hợp lệ'], 403);
        }

        /*
         * Tài khoản nào đăng nhập dùng được POS thì được sửa "Thông tin cửa
         * hàng" — không riêng quyền quản trị. Dùng đúng cổng kiểm tra quyền
         * vào POS (TGS_POS_Permission::current_user_can_use_pos()) thay vì tự
         * đặt điều kiện riêng, để nhất quán với chỗ chặn/cho vào màn POS.
         */
        if (
            class_exists('TGS_POS_Permission')
                ? !TGS_POS_Permission::current_user_can_use_pos()
                : !is_user_logged_in()
        ) {
            wp_send_json_error(['message' => 'Bạn không có quyền thực hiện thao tác này'], 403);
        }

        $store_name = sanitize_text_field($_POST['store_name'] ?? '');
        $store_phone = sanitize_text_field($_POST['store_phone'] ?? '');
        $store_website = sanitize_text_field($_POST['store_website'] ?? '');
        $store_hours = sanitize_text_field($_POST['store_hours'] ?? '');
        $store_logo = esc_url_raw($_POST['store_logo'] ?? '');

        update_option('tgs_shop_name', $store_name);
        update_option('tgs_shop_phone', $store_phone);
        update_option('tgs_shop_website', $store_website);
        update_option('tgs_shop_hours', $store_hours);
        update_option('tgs_shop_logo', $store_logo);

        /*
         * Trang Cài đặt giờ chỉ còn "Cấu hình hóa đơn" nên KHÔNG còn gửi các
         * nhóm cấu hình khác. Chỉ lưu khi được gửi kèm — nếu không, một lần bấm
         * "Lưu cấu hình" sẽ xóa sạch màu chủ đạo, tài khoản QR, danh mục hiển
         * thị và thông tin xuất hóa đơn Viettel của shop.
         */
        if (isset($_POST['theme_color'])) {
            update_option(
                'tgs_pos_theme_color',
                sanitize_hex_color($_POST['theme_color']) ?: '#2B5BA8'
            );
        }

        if (
            isset($_POST['bank_id']) ||
            isset($_POST['bank_account_no']) ||
            isset($_POST['bank_account_name'])
        ) {
            update_option('tgs_bank_id', sanitize_text_field($_POST['bank_id'] ?? ''));
            update_option('tgs_bank_account_no', sanitize_text_field($_POST['bank_account_no'] ?? ''));
            update_option('tgs_bank_account_name', sanitize_text_field($_POST['bank_account_name'] ?? ''));
        }

        if (isset($_POST['selected_categories'])) {
            $selected_categories_json = $_POST['selected_categories'];
            $selected_categories = json_decode(stripslashes($selected_categories_json), true);
            if (!is_array($selected_categories)) {
                $selected_categories = [];
            }
            // Sanitize each category path
            $selected_categories = array_map('sanitize_text_field', $selected_categories);
            update_option('tgs_pos_selected_categories', $selected_categories);
        }

        // Lưu thông tin xuất hóa đơn Viettel
        if (isset($_POST['vi_company_name'])) {
            $vi_company_name = sanitize_text_field($_POST['vi_company_name']);
            $vi_supplier_tax_code = sanitize_text_field($_POST['vi_supplier_tax_code'] ?? '');
            $vi_company_address = sanitize_text_field($_POST['vi_company_address'] ?? '');
            $vi_company_phone = sanitize_text_field($_POST['vi_company_phone'] ?? '');
            if (defined('TGS_VIETTEL_INVOICE_VERSION')) {
                $vi_option_key = 'tgs_viettel_invoice_settings';
                $vi_settings = get_option($vi_option_key, []);
                if (!is_array($vi_settings)) {
                    $vi_settings = [];
                }
                $vi_settings['company_name'] = $vi_company_name;
                $vi_settings['supplier_tax_code'] = $vi_supplier_tax_code;
                $vi_settings['company_address'] = $vi_company_address;
                $vi_settings['company_phone'] = $vi_company_phone;
                update_option($vi_option_key, $vi_settings, false);
            }
        }

        wp_send_json_success([
            'message' => 'Đã lưu cấu hình thành công',
            'store_name' => $store_name,
            'store_phone' => $store_phone,
            'store_website' => $store_website,
            'store_hours' => $store_hours,
            'store_logo' => $store_logo,
        ]);
    }

    public static function save_theme_color()
    {
        $nonce = $_POST['tgs_nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Nonce không hợp lệ'], 403);
        }

        if (!current_user_can('manage_options') && !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Bạn không có quyền thực hiện thao tác này'], 403);
        }

        $theme_color = sanitize_hex_color($_POST['theme_color'] ?? '') ?: '#2B5BA8';

        update_option('tgs_pos_theme_color', $theme_color);

        wp_send_json_success([
            'message' => 'Đã cập nhật màu chủ đạo',
            'theme_color' => $theme_color,
        ]);
    }

    /**
     * Get selected categories for POS display
     */
    public static function get_selected_categories()
    {
        $nonce = $_POST['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'tgs_pos_nonce')) {
            wp_send_json_error(['message' => 'Nonce không hợp lệ'], 403);
        }

        $selected_categories = get_option('tgs_pos_selected_categories', []);

        // Ensure it's an array
        if (!is_array($selected_categories)) {
            $selected_categories = [];
        }

        wp_send_json_success($selected_categories);
    }

    /**
     * Get payment gateway title
     *
     * @param string $gateway_id Gateway ID
     * @return string Gateway title
     */
    private static function get_gateway_title($gateway_id)
    {
        if (!class_exists('TTCK_API')) {
            return $gateway_id;
        }

        $bank = TTCK_API::get_bank($gateway_id);

        return $bank ? $bank['title'] : $gateway_id;
    }

    /**
     * ID phiếu bán đã ghi nhận cho một yêu cầu thanh toán QR.
     *
     * @param int $payment_id ID yêu cầu thanh toán của plugin thanh-toan-chuyen-khoan.
     * @return int
     */
    private static function get_committed_sale_id($payment_id)
    {
        if (!class_exists('TTCK_API')) {
            return 0;
        }

        return intval(TTCK_API::get_committed_ref($payment_id));
    }

    /**
     * Danh sách cổng QR (do plugin thanh-toan-chuyen-khoan cấu hình) cho POS.
     */
    public static function get_payment_gateways()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        // Không có plugin thanh toán QR thì POS vẫn chạy, chỉ là không có cổng nào.
        if (!class_exists('TTCK_API')) {
            wp_send_json_success([]);
        }

        $pos_gateways = [];

        foreach (TTCK_API::get_banks() as $bank) {
            if (!$bank['supports_qr']) {
                continue;
            }

            $pos_gateways[] = [
                'id' => $bank['id'],
                'bank_id' => $bank['bank_id'],
                'title' => $bank['title'],
                'name' => $bank['name'],
                'icon' => $bank['icon'],
            ];
        }

        wp_send_json_success($pos_gateways);
    }

    /**
     * Kiểm tra trạng thái yêu cầu thanh toán QR (vòng lặp poll của POS).
     *
     * Tham số `wc_order_id` giữ nguyên tên cho tương thích FE nhưng mang ID
     * yêu cầu thanh toán của plugin thanh-toan-chuyen-khoan.
     */
    public static function check_payment_status()
    {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        $nonce_valid = wp_verify_nonce($nonce, 'tmd_pos_nonce');

        // QR polling có thể chạy trên trang POS đang mở lâu hoặc qua HTML cache/service worker,
        // khiến nonce FE bị cũ dù người dùng vẫn còn đăng nhập hợp lệ.
        // Trong trường hợp đó vẫn cho phép poll/check trạng thái nếu user đang đăng nhập.
        if (!$nonce_valid && !is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], 401);
        }

        $wc_order_id = intval($_POST['wc_order_id'] ?? 0);
        $sale_ledger_id = intval($_POST['sale_ledger_id'] ?? 0);
        $force_commit = !empty($_POST['force_commit']);

        if ($wc_order_id <= 0) {
            wp_send_json_error(['message' => 'Invalid order ID']);
        }

        if (!class_exists('TTCK_API')) {
            wp_send_json_error(['message' => 'Plugin thanh toán QR chưa sẵn sàng']);
        }

        $payment = TTCK_API::get_status($wc_order_id);

        if (!$payment) {
            wp_send_json_error(['message' => 'Order not found']);
        }

        $order_status = $payment['status'];
        $is_paid = !empty($payment['is_paid']);

        /*
         * Mã QR đã hết hạn (đồng hồ 5 phút về 0): KHÔNG cho commit nữa, kể cả
         * khi nhân viên bấm "Đã thanh toán". Phải bấm "Tạo mã mới" để có mã còn
         * hiệu lực. Đã trả tiền thật trước khi hết hạn thì $is_paid vẫn true và
         * đi tiếp bình thường.
         */
        if (!$is_paid && (!empty($payment['is_expired']) || $order_status === 'expired' || $order_status === 'cancelled')) {
            wp_send_json_error([
                'message' => 'Mã QR đã hết hạn. Bấm "Tạo mã mới" để khách quét lại.',
                'expired' => true,
                'status' => $order_status,
            ]);
        }

        // Nhân viên chủ động xác nhận → coi như đã thanh toán (chịu trách nhiệm thủ công)
        $effective_paid = $is_paid || $force_commit;

        /*
         * Nhân viên bấm "Đã thanh toán" → báo nhóm Zalo của shop (nếu bật).
         * $is_paid đọc TRƯỚC mark_paid_manually(): lúc bấm tiền đã về hay chưa.
         * Chỉ gọi khi xác nhận xong (payment_synced), không gọi ở vòng poll tự động.
         */
        $notify_manual = static function (array $resp) use ($force_commit, $is_paid, $wc_order_id, $sale_ledger_id) {
            if (!$force_commit || empty($resp['payment_synced']) || !class_exists('TGS_POS_QR_Manual_Confirm')) {
                return;
            }
            TGS_POS_QR_Manual_Confirm::fire([
                'source'      => 'sale',
                'payment_id'  => $wc_order_id,
                'paid_before' => $is_paid,
                'order_id'    => (int) ($resp['order_id'] ?? 0) ?: $sale_ledger_id,
            ]);
        };

        $response = [
            'status' => $order_status,
            'is_paid' => $effective_paid,
            'auto_paid' => $is_paid,
            'manual_confirmed' => $force_commit && !$is_paid,
            'payment_synced' => false,
            'nonce_valid' => (bool) $nonce_valid,
        ];

        if ($effective_paid) {
            // Nếu nhân viên xác nhận thủ công khi chưa có biến động số dư → đánh dấu
            // yêu cầu thanh toán đã trả để đối soát trong plugin QR vẫn nhất quán.
            if ($force_commit && !$is_paid) {
                TTCK_API::mark_paid_manually(
                    $wc_order_id,
                    'POS: Nhân viên xác nhận đã thanh toán thủ công (chưa có biến động số dư từ ngân hàng).'
                );
                $payment = TTCK_API::get_status($wc_order_id);
                $order_status = $payment ? $payment['status'] : $order_status;
                $response['status'] = $order_status;
            }

            // Đơn POS hiện đại: chưa có ledger, lúc này mới commit
            $pending_status = TTCK_API::get_payload_status($wc_order_id);
            $pending_args = TTCK_API::get_payload($wc_order_id);

            if ($sale_ledger_id <= 0 && $pending_status === 'pending' && !empty($pending_args)) {
                $commit_lock_key = 'qr_commit_' . $wc_order_id;
                if (!self::acquire_runtime_lock($commit_lock_key, 120)) {
                    wp_send_json_error(['message' => 'Don QR dang duoc dong bo, vui long doi vai giay roi thu lai.']);
                }

                $pending_status = TTCK_API::get_payload_status($wc_order_id);
                if ($pending_status !== 'pending') {
                    self::release_runtime_lock($commit_lock_key);
                    $committed_sale_id = self::get_committed_sale_id($wc_order_id);
                    $response['order_id'] = $committed_sale_id;
                    $response['payment_synced'] = $committed_sale_id > 0;
                    $notify_manual($response);
                    wp_send_json_success($response);
                }

                $pending_args = TTCK_API::get_payload($wc_order_id);
                if (!is_array($pending_args)) {
                    self::release_runtime_lock($commit_lock_key);
                    wp_send_json_error(['message' => 'Không thể đọc payload đơn POS đã lưu']);
                }

                // Đảm bảo wc_order_id chính xác
                $pending_args['wc_order_id'] = $wc_order_id;
                $pending_args['manual_confirmed'] = $force_commit && !$is_paid;

                $pending_args['payment_plan'] = self::prepare_payment_plan_for_immediate_commit(
                    $pending_args['payment_plan'] ?? [],
                    (string) ($pending_args['sale_code'] ?? ''),
                    $wc_order_id
                );

                $commit_result = self::commit_pos_sale($pending_args);
                if (is_wp_error($commit_result)) {
                    self::release_runtime_lock($commit_lock_key);
                    wp_send_json_error(['message' => $commit_result->get_error_message()]);
                }

                TTCK_API::mark_payload_committed($wc_order_id, intval($commit_result['order_id'] ?? 0));

                $response = array_merge($response, $commit_result);
                $response['next_sale_code'] = self::peek_next_sale_code();

                $new_sale_ledger_id = intval($commit_result['order_id'] ?? 0);
                $commit_snapshot = self::get_payment_snapshot_from_meta(
                    self::get_order_meta($new_sale_ledger_id),
                    $pending_args['payment_plan']['payment_method'] ?? 'cash'
                );

                if (!empty($commit_snapshot['pending_payment_receipts'])) {
                    $sync_result = self::sync_pending_online_payment($new_sale_ledger_id, $wc_order_id);
                    if (is_wp_error($sync_result)) {
                        self::release_runtime_lock($commit_lock_key);
                        wp_send_json_error(['message' => $sync_result->get_error_message()]);
                    }

                    $response = array_merge($response, $sync_result);
                }

                $response['payment_synced'] = true;
                self::release_runtime_lock($commit_lock_key);
            } elseif ($sale_ledger_id > 0) {
                // Đơn cũ: ledger đã được tạo từ trước, chỉ cần đồng bộ phiếu thu
                $sync_result = self::sync_pending_online_payment($sale_ledger_id, $wc_order_id);
                if (is_wp_error($sync_result)) {
                    wp_send_json_error(['message' => $sync_result->get_error_message()]);
                }

                $response = array_merge($response, $sync_result);
                $response['payment_synced'] = true;
            } elseif ($pending_status === 'committed') {
                // Đã commit từ lần check trước. Nếu vẫn còn pending QR thì tiếp tục sync receipt
                // để tránh trường hợp click đầu commit sale thành công nhưng lỗi trước khi tạo phiếu thu QR.
                $committed_sale_id = self::get_committed_sale_id($wc_order_id);
                $response['order_id'] = $committed_sale_id;

                if ($committed_sale_id > 0) {
                    $sync_result = self::sync_pending_online_payment($committed_sale_id, $wc_order_id);
                    if (is_wp_error($sync_result)) {
                        wp_send_json_error(['message' => $sync_result->get_error_message()]);
                    }

                    $response = array_merge($response, $sync_result);
                }

                $response['payment_synced'] = true;
            }
        }

        $notify_manual($response);
        wp_send_json_success($response);
    }

    /**
     * "Tạo mã mới": mã QR động cũ đã hết hạn 5 phút → huỷ nó và sinh mã mới cho
     * cùng đơn (giữ nguyên số tiền / ngân hàng / nội dung / payload).
     *
     * Tham số `wc_order_id` giữ tên cũ cho FE nhưng là ID yêu cầu thanh toán
     * của plugin thanh-toan-chuyen-khoan.
     */
    public static function regenerate_payment_qr()
    {
        $nonce = sanitize_text_field(wp_unslash($_POST['nonce'] ?? ''));
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce') && !is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], 401);
        }

        if (!class_exists('TTCK_API')) {
            wp_send_json_error(['message' => 'Plugin thanh toán QR chưa sẵn sàng.']);
        }

        $old_id = intval($_POST['wc_order_id'] ?? 0);
        if ($old_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã yêu cầu thanh toán cần tạo lại.']);
        }

        $payment = TTCK_API::replace_payment($old_id, ['expires_in' => 300]);
        if (is_wp_error($payment)) {
            wp_send_json_error(['message' => 'Không tạo được mã QR mới: ' . $payment->get_error_message()]);
        }

        wp_send_json_success([
            'wc_order_id' => intval($payment['id'] ?? 0),
            'qr_url' => esc_url_raw($payment['qr_url'] ?? ''),
            'qr_type' => sanitize_text_field($payment['qr_type'] ?? ''),
            'gateway_info' => is_array($payment['gateway_info'] ?? null) ? $payment['gateway_info'] : [],
            'qr_expires_at_ts' => intval($payment['expires_at_ts'] ?? 0) ?: (time() + 300),
            'qr_server_now_ts' => intval($payment['server_now_ts'] ?? 0) ?: time(),
        ]);
    }

    /**
     * Kiểm tra các chính sách bán áp dụng được cho cart hiện tại
     */
    public static function check_promotions()
    {
        try {
            // Verify nonce - return JSON error instead of die
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'tmd_pos_nonce')) {
                wp_send_json_error(['message' => 'Invalid security token']);
                return;
            }

            global $wpdb;

            $cart_items = json_decode(stripslashes($_POST['cart_items'] ?? '[]'), true);
            $cart_total = floatval($_POST['cart_total'] ?? 0);
            $extra_discount_total = floatval($_POST['extra_discount_total'] ?? 0);
            $customer_id = intval($_POST['customer_id'] ?? 0);
            $store_id = get_current_blog_id();
            $include_rewards = isset($_POST['include_rewards']) && $_POST['include_rewards'] === 'true';

            // Tính tổng số lượng sản phẩm trong cart
            $total_quantity = 0;
            $product_ids = [];
            $category_ids = [];

            if (is_array($cart_items)) {
                foreach ($cart_items as $item) {
                    $qty = isset($item['lotBarcodes']) && is_array($item['lotBarcodes'])
                        ? count($item['lotBarcodes'])
                        : (intval($item['qty'] ?? 1));
                    $total_quantity += $qty;

                    // Lấy product ID
                    $product_id = $item['tgsProductId'] ?? $item['productId'] ?? 0;
                    if ($product_id) {
                        $product_ids[] = $product_id;
                    }

                    // Lấy category ID nếu có
                    if (!empty($item['categoryId'])) {
                        $category_ids[] = $item['categoryId'];
                    }
                }
            }

            // Chuẩn bị context cho policy check
            $context = [
                'store_id' => $store_id,
                'cart_total' => $cart_total,
                'quantity' => $total_quantity,
                'order_type' => 'retail',
                'product_ids' => array_unique($product_ids),
                'category_ids' => array_unique($category_ids),
                'customer_id' => $customer_id,
                'cart_items' => $cart_items,
            ];

            // Nếu yêu cầu include_rewards, trả về danh sách quà đổi điểm
            if ($include_rewards) {
                $rewards_data = self::get_rewards_for_customer($customer_id, $cart_total, $cart_items);
                wp_send_json_success(['rewards_data' => $rewards_data]);
                return;
            }

            // Gọi helper từ plugin tgs_selling_policy
            if (function_exists('tgs_selling_policy_get_applicable_promotions')) {
                $promotions = tgs_selling_policy_get_applicable_promotions($context);
                $promotions = is_array($promotions) ? $promotions : [];
            } else {
                $promotions = [];
            }

            // Multisite-safe: remap gift products to current shop global product catalog.
            // Gifts unavailable in this shop must not block POS checkout.
            $promotions = self::normalize_promotions_for_local_shop($promotions);

            $promotion_discount_total = max(0, $extra_discount_total);
            foreach ($promotions as $promotion) {
                if (($promotion['type'] ?? '') === 'loyalty_points') {
                    continue;
                }

                $promotion_discount_total += floatval($promotion['calculated_result']['discount_amount'] ?? 0);
            }

            $loyalty_preview_total = max(0, $cart_total - $promotion_discount_total);

            // Loyalty points preview: tính điểm sẽ nhận được từ loyalty_points plugin
            if (function_exists('tgs_loyalty_calculate_earn_points') && $customer_id > 0) {
                $earn_ctx = [
                    'store_id'    => $store_id,
                    'order_total' => $loyalty_preview_total,
                    'wp_user_id'  => 0,
                    'cart_items'  => [],
                ];

                // Map tgs_person_id → wp_user_id
                $person_table = $wpdb->prefix . 'local_ledger_person';
                if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
                    $wp_uid = $wpdb->get_var($wpdb->prepare(
                        "SELECT user_wp_id FROM $person_table WHERE local_ledger_person_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
                        $customer_id
                    ));
                    if ($wp_uid) {
                        $earn_ctx['wp_user_id'] = intval($wp_uid);
                    }
                }

                // Build cart_items cho loyalty engine
                if (is_array($cart_items)) {
                    foreach ($cart_items as $ci) {
                        $earn_ctx['cart_items'][] = [
                            'sku'   => sanitize_text_field($ci['sku'] ?? $ci['product_sku'] ?? ''),
                            'qty'   => intval($ci['qty'] ?? 1),
                            'price' => floatval($ci['price'] ?? 0),
                        ];
                    }
                }

                $earn_preview = tgs_loyalty_calculate_earn_points($earn_ctx);
                if (!empty($earn_preview['total_points']) && $earn_preview['total_points'] > 0) {
                    $details_text = [];
                    foreach ($earn_preview['details'] as $d) {
                        $details_text[] = $d['policy_title'] . ': +' . $d['points'];
                    }

                    $promotions[] = [
                        'id'                => 'loyalty_earn_preview',
                        'name'              => 'Tích điểm Loyalty',
                        'type'              => 'loyalty_points',
                        'priority'          => 999,
                        'calculated_result' => [
                            'points_earned' => $earn_preview['total_points'],
                            'multiplier'    => $earn_preview['multiplier'] ?? 1,
                            'point_type'    => 'loyalty',
                            'details'       => implode('; ', $details_text),
                        ],
                    ];
                }
            }

            wp_send_json_success(['promotions' => array_values($promotions)]);
        } catch (Exception $e) {
            wp_send_json_error(['message' => 'Lỗi kiểm tra khuyến mãi: ' . $e->getMessage()]);
        }
    }

    /**
     * Bộ nhớ tạm CHỈ SỐNG TRONG MỘT REQUEST cho khâu chuẩn hoá quà tặng.
     *
     * Không phải cache dữ liệu: mỗi lần POS hỏi khuyến mãi là một request mới,
     * bộ nhớ này dựng lại từ đầu nên tồn/giá vẫn realtime. Nó chỉ để một đợt
     * chuẩn hoá không hỏi đi hỏi lại cùng một mã hàng.
     *
     * @var array|null ['by_sku'=>[], 'by_id'=>[], 'stock'=>[], 'has_hsd'=>[]]
     */
    private static $gift_lookup_cache = null;

    private static function normalize_promotions_for_local_shop(array $promotions): array
    {
        self::prime_gift_lookup_cache($promotions);

        $normalized = [];
        foreach ($promotions as $promotion) {
            if (!is_array($promotion)) {
                continue;
            }
            $normalized[] = self::normalize_single_promotion_for_local_shop($promotion);
        }
        return $normalized;
    }

    /**
     * NẠP TRƯỚC MỘT LƯỢT cho toàn bộ quà tặng của mọi chương trình.
     *
     * Trước đây mỗi dòng quà tự đi hỏi riêng: 1 lượt tra sản phẩm theo SKU
     * (kèm luôn tồn + bảng giá), 1 lượt tra lại chính sản phẩm đó để lấy tồn,
     * 1 lượt nữa hỏi hàng con HSD. Một chương trình 13 dòng quà là hơn trăm
     * câu lệnh — đó là lý do bảng khuyến mãi mở ra chậm.
     *
     * Ở đây gom hết SKU / id của mọi dòng quà rồi hỏi GỘP đúng hai lượt:
     * một lượt lấy sản phẩm + tồn, một lượt lấy hàng con theo HSD.
     *
     * Tra sót thì không sao: hàm tra lẻ bên dưới vẫn tự đi hỏi như cũ.
     */
    private static function prime_gift_lookup_cache(array $promotions): void
    {
        self::$gift_lookup_cache = [
            'by_sku'  => [],
            'by_id'   => [],
            'stock'   => [],
            'has_hsd' => [],
        ];

        if (!class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return;
        }

        [$skus, $ids] = self::collect_gift_lookup_keys($promotions);
        if (empty($skus) && empty($ids)) {
            return;
        }

        $blog_id = get_current_blog_id();

        $rows_by_sku = !empty($skus)
            ? TGS_POS_Global_Products::get_products_by_skus($skus, $blog_id)
            : [];

        // Chỉ hỏi theo id những mã KHÔNG tra được bằng SKU (quà cũ chỉ lưu id)
        $unresolved_ids = [];
        foreach ($ids as $id) {
            $unresolved_ids[$id] = true;
        }
        foreach ($rows_by_sku as $row) {
            unset($unresolved_ids[(int) ($row['global_product_name_id'] ?? 0)]);
        }
        $rows_by_id = !empty($unresolved_ids) && method_exists('TGS_POS_Global_Products', 'get_products_by_ids')
            ? TGS_POS_Global_Products::get_products_by_ids(array_keys($unresolved_ids), $blog_id)
            : [];

        $all_rows = array_merge(array_values($rows_by_sku), array_values($rows_by_id));

        foreach ($rows_by_sku as $sku => $row) {
            self::$gift_lookup_cache['by_sku'][(string) $sku] = self::product_to_policy_row($row);
        }
        foreach ($rows_by_id as $id => $row) {
            self::$gift_lookup_cache['by_id'][(int) $id] = self::product_to_policy_row($row);
        }

        /*
         * Hàng KHÔNG theo dõi HSD thì tồn nằm ở các hàng con (từng lô). Lấy
         * gộp con của mọi mã cha một lượt — dùng chung cho cả việc tính tồn và
         * việc trả lời "mã này có hàng con HSD không".
         */
        $parent_skus = [];
        foreach ($all_rows as $row) {
            $sku = trim((string) ($row['global_product_sku'] ?? ''));
            if ($sku !== '' && (int) ($row['global_product_is_tracking'] ?? 0) !== 1) {
                $parent_skus[] = $sku;
            }
        }
        $children_map = !empty($parent_skus)
            ? TGS_POS_Global_Products::get_children_by_parent_skus($parent_skus, $blog_id)
            : [];

        foreach ($all_rows as $row) {
            $sku = trim((string) ($row['global_product_sku'] ?? ''));
            $product_id = (int) ($row['global_product_name_id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $children = $sku !== '' ? ($children_map[$sku] ?? []) : [];
            if ($sku !== '') {
                self::$gift_lookup_cache['has_hsd'][$sku] = !empty($children);
            }

            // Giữ đúng cách tính của TGS_POS_Global_Products::get_current_stock()
            if (!empty($children)) {
                $sum = 0;
                foreach ($children as $child) {
                    $sum += (float) ($child['actual_stock'] ?? 0);
                }
                $stock = max(0, $sum);
            } else {
                $stock = TGS_POS_Global_Products::actual_stock($row);
            }

            self::$gift_lookup_cache['stock'][$product_id] = max(0, (int) $stock);
        }
    }

    /** Gom mọi SKU / id quà tặng xuất hiện trong danh sách khuyến mãi */
    private static function collect_gift_lookup_keys(array $promotions): array
    {
        $skus = [];
        $ids = [];

        $push = static function ($sku, $id) use (&$skus, &$ids) {
            $sku = trim((string) $sku);
            if ($sku !== '') {
                $skus[$sku] = true;
            }
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = true;
            }
        };

        // Cùng bộ trường mà normalize_single_gift_result_for_local_shop() xử lý
        $scan_result = static function (array $result) use ($push) {
            $push($result['free_product_sku'] ?? '', $result['free_product_id'] ?? 0);
            $push($result['gift_sku'] ?? '', $result['gift_product_id'] ?? 0);
            $push($result['gift_sku'] ?? '', $result['gift_id'] ?? 0);

            foreach ((array) ($result['gift_options'] ?? []) as $opt) {
                if (is_array($opt)) {
                    $push($opt['sku'] ?? '', $opt['product_id'] ?? 0);
                }
            }
        };

        foreach ($promotions as $promotion) {
            if (!is_array($promotion) || !is_array($promotion['calculated_result'] ?? null)) {
                continue;
            }

            $result = $promotion['calculated_result'];
            $scan_result($result);

            foreach ((array) ($result['extra_gifts'] ?? []) as $extra_gift) {
                if (is_array($extra_gift)) {
                    $scan_result($extra_gift);
                }
            }
        }

        return [array_keys($skus), array_keys($ids)];
    }

    private static function normalize_single_promotion_for_local_shop(array $promotion): array
    {
        if (empty($promotion['calculated_result']) || !is_array($promotion['calculated_result'])) {
            return $promotion;
        }

        $result = $promotion['calculated_result'];

        $result = self::normalize_pending_choice_result_for_local_shop($result);
        $result = self::normalize_single_gift_result_for_local_shop($result, 'free_product_id', 'free_product_name', 'free_product_sku', 'is_tracking', 'stock_qty', 'has_children_hsd', 'hsd_filter');
        $result = self::normalize_single_gift_result_for_local_shop($result, 'gift_product_id', 'gift_product_name', 'gift_sku', 'gift_is_tracking', 'gift_stock_qty', 'gift_has_children_hsd', 'gift_hsd_filter');
        $result = self::normalize_single_gift_result_for_local_shop($result, 'gift_id', 'gift_name', 'gift_sku', 'gift_is_tracking', 'gift_stock_qty', 'gift_has_children_hsd', 'gift_hsd_filter');

        if (!empty($result['extra_gifts']) && is_array($result['extra_gifts'])) {
            $extra = [];
            foreach ($result['extra_gifts'] as $eg) {
                if (!is_array($eg)) {
                    continue;
                }
                $eg = self::normalize_pending_choice_result_for_local_shop($eg);
                $eg = self::normalize_single_gift_result_for_local_shop($eg, 'free_product_id', 'free_product_name', 'free_product_sku', 'is_tracking', 'stock_qty', 'has_children_hsd', 'hsd_filter');
                $extra[] = $eg;
            }
            $result['extra_gifts'] = $extra;
        }

        $promotion['calculated_result'] = $result;
        return $promotion;
    }

    private static function normalize_pending_choice_result_for_local_shop(array $result): array
    {
        if (empty($result['pending_gift_choice']) || !is_array($result['gift_options'])) {
            return $result;
        }

        $normalized_options = [];
        foreach ($result['gift_options'] as $opt) {
            if (!is_array($opt)) {
                continue;
            }

            $sku = trim((string) ($opt['sku'] ?? ''));
            $local = $sku !== '' ? self::find_global_product_by_sku($sku) : null;
            if (!$local && !empty($opt['product_id'])) {
                $local = self::find_global_product_by_id(intval($opt['product_id']));
            }

            if (!$local) {
                continue;
            }

            $product_id = intval($local['id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $stock_qty = self::get_product_stock_for_pos_order($product_id);
            $stock_qty = $stock_qty === null ? 0 : max(0, intval($stock_qty));

            $is_tracking = intval($local['is_tracking'] ?? 0) === 1;
            $resolved_sku = trim((string) ($local['sku'] ?? $sku));

            $opt['product_id'] = $product_id;
            $opt['product_name'] = (string) ($local['name'] ?? ($opt['product_name'] ?? $resolved_sku));
            $opt['sku'] = $resolved_sku;
            $opt['is_tracking'] = $is_tracking;
            $opt['stock_qty'] = $stock_qty;
            $opt['has_children_hsd'] = !$is_tracking && self::has_global_hsd_children($resolved_sku);

            $normalized_options[] = $opt;
        }

        $result['gift_options'] = array_values($normalized_options);
        if (empty($result['gift_options'])) {
            $result['pending_gift_choice'] = false;
            $result['times'] = 0;
        }

        return $result;
    }

    private static function normalize_single_gift_result_for_local_shop(
        array $result,
        string $id_field,
        string $name_field,
        string $sku_field,
        string $tracking_field,
        string $stock_field,
        string $children_hsd_field,
        string $hsd_filter_field
    ): array {
        if (empty($result[$id_field])) {
            return $result;
        }

        $sku = trim((string) ($result[$sku_field] ?? ''));
        $local = $sku !== '' ? self::find_global_product_by_sku($sku) : null;
        if (!$local) {
            $local = self::find_global_product_by_id(intval($result[$id_field]));
        }

        if (!$local) {
            $result[$id_field] = 0;
            $result[$tracking_field] = false;
            $result[$stock_field] = 0;
            $result[$children_hsd_field] = false;
            if (!isset($result[$hsd_filter_field])) {
                $result[$hsd_filter_field] = null;
            }
            return $result;
        }

        $product_id = intval($local['id'] ?? 0);
        if ($product_id <= 0) {
            $result[$id_field] = 0;
            $result[$tracking_field] = false;
            $result[$stock_field] = 0;
            $result[$children_hsd_field] = false;
            return $result;
        }

        $resolved_sku = trim((string) ($local['sku'] ?? $sku));
        $is_tracking = intval($local['is_tracking'] ?? 0) === 1;
        $stock_qty = self::get_product_stock_for_pos_order($product_id);
        $stock_qty = $stock_qty === null ? 0 : max(0, intval($stock_qty));

        $result[$id_field] = $product_id;
        $result[$name_field] = (string) ($local['name'] ?? ($result[$name_field] ?? $resolved_sku));
        $result[$sku_field] = $resolved_sku;
        $result[$tracking_field] = $is_tracking;
        $result[$stock_field] = $stock_qty;
        $result[$children_hsd_field] = !$is_tracking && self::has_global_hsd_children($resolved_sku);
        if (!isset($result[$hsd_filter_field])) {
            $result[$hsd_filter_field] = null;
        }

        return $result;
    }

    private static function product_to_policy_row($product): ?array
    {
        if (!is_array($product) || empty($product)) {
            return null;
        }

        return [
            'id' => intval($product['global_product_name_id'] ?? 0),
            'name' => (string) ($product['global_product_name'] ?? ''),
            'sku' => (string) ($product['global_product_sku'] ?? ''),
            'is_tracking' => intval($product['global_product_is_tracking'] ?? 0),
        ];
    }

    private static function find_global_product_by_sku(string $sku): ?array
    {
        $sku = trim($sku);
        if ($sku === '' || !class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return null;
        }

        if (self::$gift_lookup_cache !== null && array_key_exists($sku, self::$gift_lookup_cache['by_sku'])) {
            return self::$gift_lookup_cache['by_sku'][$sku];
        }

        $row = self::product_to_policy_row(TGS_POS_Global_Products::get_product($sku, 'sku', get_current_blog_id()));
        if (self::$gift_lookup_cache !== null) {
            self::$gift_lookup_cache['by_sku'][$sku] = $row;
        }

        return $row;
    }

    private static function find_global_product_by_id(int $product_id): ?array
    {
        $product_id = intval($product_id);
        if ($product_id <= 0 || !class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return null;
        }

        if (self::$gift_lookup_cache !== null && array_key_exists($product_id, self::$gift_lookup_cache['by_id'])) {
            return self::$gift_lookup_cache['by_id'][$product_id];
        }

        $row = self::product_to_policy_row(TGS_POS_Global_Products::get_product($product_id, 'id', get_current_blog_id()));
        if (self::$gift_lookup_cache !== null) {
            self::$gift_lookup_cache['by_id'][$product_id] = $row;
        }

        return $row;
    }

    private static function has_global_hsd_children(string $sku): bool
    {
        $sku = trim($sku);
        if ($sku === '' || !class_exists('TGS_POS_Global_Products') || !TGS_POS_Global_Products::ensure_source()) {
            return false;
        }

        if (self::$gift_lookup_cache !== null && array_key_exists($sku, self::$gift_lookup_cache['has_hsd'])) {
            return self::$gift_lookup_cache['has_hsd'][$sku];
        }

        $has_children = TGS_POS_Global_Products::has_hsd_children($sku, get_current_blog_id());
        if (self::$gift_lookup_cache !== null) {
            self::$gift_lookup_cache['has_hsd'][$sku] = $has_children;
        }

        return $has_children;
    }
    /**
     * Áp dụng mã coupon/voucher theo chính sách bán
     */
    public static function apply_coupon()
    {
        try {
            // Verify nonce - return JSON error instead of die
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'tmd_pos_nonce')) {
                wp_send_json_error(['message' => 'Invalid security token']);
                return;
            }

            $coupon_code = sanitize_text_field($_POST['coupon_code'] ?? '');
            $cart_total = floatval($_POST['cart_total'] ?? 0);
            $cart_items = json_decode(stripslashes($_POST['cart_items'] ?? '[]'), true);
            $customer_id = intval($_POST['customer_id'] ?? 0);

            if (empty($coupon_code)) {
                wp_send_json_error(['message' => 'Vui lòng nhập mã giảm giá']);
                return;
            }

            if (!function_exists('tgs_selling_policy_apply_coupon')) {
                wp_send_json_error(['message' => 'Plugin chính sách bán chưa được kích hoạt']);
                return;
            }

            // Tính tổng số lượng sản phẩm trong cart
            $total_quantity = 0;
            $product_ids = [];
            if (is_array($cart_items)) {
                foreach ($cart_items as $item) {
                    $qty = isset($item['lotBarcodes']) && is_array($item['lotBarcodes'])
                        ? count($item['lotBarcodes'])
                        : (intval($item['qty'] ?? 1));
                    $total_quantity += $qty;

                    // Lấy product ID
                    $product_id = $item['tgsProductId'] ?? $item['productId'] ?? 0;
                    if ($product_id) {
                        $product_ids[] = $product_id;
                    }
                }
            }

            $context = [
                'cart_total' => $cart_total,
                'cart_items' => $cart_items,
                'quantity' => $total_quantity,
                'product_ids' => array_unique($product_ids),
                'store_id' => get_current_blog_id(),
                'customer_id' => $customer_id,
            ];

            $matched_promotion = null;

            if (function_exists('tgs_loyalty_apply_issued_voucher')) {
                $matched_promotion = tgs_loyalty_apply_issued_voucher($coupon_code, $context);
                if (is_wp_error($matched_promotion) && $matched_promotion->get_error_code() === 'not_found') {
                    $matched_promotion = null;
                }
            }

            if (!$matched_promotion) {
                $matched_promotion = tgs_selling_policy_apply_coupon($coupon_code, $context);
            }

            if (is_wp_error($matched_promotion)) {
                wp_send_json_error([
                    'message' => $matched_promotion->get_error_message()
                ]);
                return;
            }

            if (!empty($matched_promotion) && is_array($matched_promotion)) {
                wp_send_json_success([
                    'promotion' => $matched_promotion,
                    'message' => 'Đã áp dụng mã giảm giá thành công'
                ]);
            } else {
                wp_send_json_error(['message' => 'Mã giảm giá không hợp lệ hoặc đã hết hạn']);
            }
        } catch (Exception $e) {
            wp_send_json_error(['message' => 'Lỗi áp dụng mã: ' . $e->getMessage()]);
        }
    }

    /**
     * Lấy điểm tích lũy của khách hàng
     */
    public static function get_customer_points()
    {
        try {
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'tmd_pos_nonce')) {
                wp_send_json_error(['message' => 'Invalid security token']);
                return;
            }

            global $wpdb;

            // Đây là local_ledger_person_id từ bảng tgs_local_ledger_person
            $customer_tgs_id = intval($_POST['customer_id'] ?? 0);

            if (empty($customer_tgs_id)) {
                wp_send_json_success(['points' => 0]);
                return;
            }

            $user_wp_id = 0;

            // 1. Map từ TGS person ID sang WP user ID
            $person_table = $wpdb->prefix . 'local_ledger_person';
            if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
                $user_id = $wpdb->get_var($wpdb->prepare(
                    "SELECT user_wp_id FROM $person_table WHERE local_ledger_person_id = %d",
                    $customer_tgs_id
                ));
                if ($user_id) {
                    $user_wp_id = intval($user_id);
                }
            }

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
            "SELECT local_ledger_person_id, local_ledger_person_name, local_ledger_person_phone, local_ledger_person_code, user_wp_id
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
                    l.local_ledger_note, l.local_ledger_parent_id, l.user_id,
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
        $branch_name = get_bloginfo('name');

        foreach ($orders as $order) {
            $printed = false;
            $delivery_method = 'Tại chỗ';
            if (!empty($order['local_ledger_meta_value'])) {
                $meta = json_decode($order['local_ledger_meta_value'], true);
                if (is_array($meta)) {
                    if (!empty($meta['pos_printed'])) {
                        $printed = true;
                    }
                    $delivery_method = sanitize_text_field($meta['delivery_method'] ?? $delivery_method);
                }
            }

            $cashier_name = '';
            $user_id = intval($order['user_id'] ?? 0);
            if ($user_id > 0) {
                $user = get_userdata($user_id);
                if ($user) {
                    $cashier_name = $user->display_name ?: $user->user_login;
                }
            }

            $order_note = self::extract_order_note($order['local_ledger_note'] ?? '');

            $data[] = [
                'id' => intval($order['local_ledger_id']),
                'code' => $order['local_ledger_code'],
                'is_promo_split' => !empty($order['local_ledger_parent_id'])
                    && self::sale_code_looks_like_promo_split($order['local_ledger_code'] ?? ''),
                'customer_code' => (string) ($customer->local_ledger_person_code ?? ''),
                'customer_name' => (string) ($customer->local_ledger_person_name ?? ''),
                'cashier_name' => $cashier_name,
                'note' => $order_note,
                'delivery_method' => $delivery_method,
                'branch_name' => $branch_name,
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

    public static function get_today_customers()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $person_table = $wpdb->prefix . 'local_ledger_person';
        $ledger_table = $wpdb->prefix . 'local_ledger';

        if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") !== $ledger_table) {
            wp_send_json_error(['message' => 'Bảng local_ledger không tồn tại']);
        }

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") !== $person_table) {
            wp_send_json_success([]);
        }

        self::ensure_person_optional_columns($person_table);

        $has_tax_code_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_tax_code'
        )) === 'local_ledger_person_tax_code';
        $tax_code_select = $has_tax_code_column ? ', p.local_ledger_person_tax_code' : '';

        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 2;

        $today_start = current_time('Y-m-d 00:00:00');
        $tomorrow_start = gmdate('Y-m-d 00:00:00', current_time('timestamp') + DAY_IN_SECONDS);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT
                p.local_ledger_person_id,
                p.local_ledger_person_name,
                p.local_ledger_person_phone,
                p.local_ledger_person_address,
                p.local_ledger_person_email,
                p.local_ledger_person_code
                {$tax_code_select},
                COUNT(l.local_ledger_id) AS order_count,
                COALESCE(SUM(l.local_ledger_total_amount), 0) AS total_spent,
                MAX(l.created_at) AS last_order_at
             FROM $ledger_table l
             INNER JOIN $person_table p ON p.local_ledger_person_id = l.local_ledger_person_id
             WHERE l.local_ledger_type = %d
               AND l.local_ledger_source = %d
               AND l.created_at >= %s
               AND l.created_at < %s
               AND l.local_ledger_person_id > 0
               AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
               AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
               AND p.local_ledger_person_type = %d
             GROUP BY
                p.local_ledger_person_id,
                p.local_ledger_person_name,
                p.local_ledger_person_phone,
                p.local_ledger_person_address,
                p.local_ledger_person_email,
                p.local_ledger_person_code" . ($has_tax_code_column ? ",
                p.local_ledger_person_tax_code" : "") . "
             ORDER BY MAX(l.created_at) DESC, p.local_ledger_person_id DESC
             LIMIT 200",
            $type_sale_order,
            $source_pos,
            $today_start,
            $tomorrow_start,
            $customer_type
        ), ARRAY_A);

        $customers = [];
        foreach ($rows ?: [] as $row) {
            $customers[] = [
                'id' => 'tgs_' . intval($row['local_ledger_person_id'] ?? 0),
                'tgs_person_id' => intval($row['local_ledger_person_id'] ?? 0),
                'name' => (string) ($row['local_ledger_person_name'] ?? 'Khách hàng'),
                'phone' => (string) ($row['local_ledger_person_phone'] ?? ''),
                'address' => (string) ($row['local_ledger_person_address'] ?? ''),
                'email' => (string) ($row['local_ledger_person_email'] ?? ''),
                'tax_code' => $has_tax_code_column ? (string) ($row['local_ledger_person_tax_code'] ?? '') : '',
                'user_login' => (string) ($row['local_ledger_person_code'] ?? ''),
                'order_count' => intval($row['order_count'] ?? 0),
                'total_spent' => floatval($row['total_spent'] ?? 0),
                'last_order_at' => (string) ($row['last_order_at'] ?? ''),
            ];
        }

        wp_send_json_success($customers);
    }

    /**
     * Lấy danh sách quà đổi điểm cho khách hàng
     * 
     * @param int $customer_id ID của khách hàng
     * @param float $cart_total Tổng giá trị giỏ hàng
     * @param array $cart_items Danh sách sản phẩm trong giỏ
     * @return array ['available_rewards' => array, 'customer_points' => int]
     */
    private static function get_rewards_for_customer($customer_id, $cart_total, $cart_items)
    {
        if (function_exists('tgs_loyalty_get_rewards_for_customer')) {
            $rewards = tgs_loyalty_get_rewards_for_customer($customer_id, [
                'store_id' => get_current_blog_id(),
                'order_total' => $cart_total,
                'cart_items' => $cart_items,
            ]);
            if (is_array($rewards)) {
                $rewards['available_rewards'] = is_array($rewards['available_rewards'] ?? null) ? $rewards['available_rewards'] : [];
                $rewards['customer_points'] = floatval($rewards['customer_points'] ?? 0);
                return $rewards;
            }
        }

        if (function_exists('tgs_selling_policy_get_rewards_for_customer')) {
            $rewards = tgs_selling_policy_get_rewards_for_customer($customer_id, $cart_total, $cart_items);
            if (is_array($rewards)) {
                $rewards['available_rewards'] = is_array($rewards['available_rewards'] ?? null) ? $rewards['available_rewards'] : [];
                $rewards['customer_points'] = floatval($rewards['customer_points'] ?? 0);
                return $rewards;
            }
        }

        return [
            'available_rewards' => [],
            'customer_points' => 0,
        ];
    }
}

// Initialize
TGS_POS_Ajax_Order::init();
