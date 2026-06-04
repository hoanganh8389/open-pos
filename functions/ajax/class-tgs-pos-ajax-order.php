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

        // Tìm kiếm khách hàng
        add_action('wp_ajax_tgs_pos_search_customer', [__CLASS__, 'search_customer']);

        // Lưu khách hàng mới
        add_action('wp_ajax_tgs_pos_save_customer', [__CLASS__, 'save_customer']);

        // Đánh dấu đã in hóa đơn
        add_action('wp_ajax_tgs_pos_mark_order_printed', [__CLASS__, 'mark_order_printed']);

        // Danh sách đơn POS gần đây
        add_action('wp_ajax_tgs_pos_list_orders', [__CLASS__, 'list_orders']);

        // Dashboard thống kê POS
        add_action('wp_ajax_tgs_pos_get_dashboard_stats', [__CLASS__, 'dashboard_stats']);

        // Xuất danh sách đơn POS theo bộ lọc hiện tại
        add_action('wp_ajax_tgs_pos_export_orders', [__CLASS__, 'export_orders']);

        // Chi tiết đơn hàng
        add_action('wp_ajax_tgs_pos_get_order_detail', [__CLASS__, 'get_order_detail']);

        // Lưu cài đặt hóa đơn
        add_action('wp_ajax_tgs_pos_save_receipt_settings', [__CLASS__, 'save_receipt_settings']);
        add_action('wp_ajax_tgs_pos_save_theme_color', [__CLASS__, 'save_theme_color']);

        // Lấy danh mục đã chọn
        add_action('wp_ajax_tgs_pos_get_selected_categories', [__CLASS__, 'get_selected_categories']);

        // WooCommerce payment gateways
        add_action('wp_ajax_tgs_pos_get_payment_gateways', [__CLASS__, 'get_payment_gateways']);
        add_action('wp_ajax_tgs_pos_check_payment_status', [__CLASS__, 'check_payment_status']);

        // Promotion/Discount handlers
        add_action('wp_ajax_tgs_pos_check_promotions', [__CLASS__, 'check_promotions']);
        add_action('wp_ajax_tgs_pos_apply_coupon', [__CLASS__, 'apply_coupon']);

        // Points redemption handlers
        add_action('wp_ajax_tgs_pos_get_customer_points', [__CLASS__, 'get_customer_points']);

        // Customer orders history
        add_action('wp_ajax_tgs_pos_get_customer_orders', [__CLASS__, 'get_customer_orders']);

        // Selling policy summary for POS screen
        add_action('wp_ajax_tgs_pos_get_selling_policies', [__CLASS__, 'get_selling_policies']);
    }

    public static function get_selling_policies()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!current_user_can('read')) {
            wp_send_json_error(['message' => 'Bạn không có quyền truy cập.']);
        }

        global $wpdb;
        $policy_table = 'wp_global_selling_policy';
        $store_id = get_current_blog_id();
        $now_ts = time();

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $policy_table)) !== $policy_table) {
            wp_send_json_success([
                'groups' => [
                    'not_direct' => [],
                    'global' => [],
                    'product_specific' => [],
                ],
                'summary' => [
                    'total' => 0,
                    'store_id' => $store_id,
                ],
            ]);
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT selling_policy_id, selling_policy_code, selling_policy_title,
                    selling_policy_type, selling_policy_status, selling_policy_priority,
                    selling_policy_start_date, selling_policy_end_date,
                    auto_apply, product_skus, apply_to_blog_ids, selling_rules
             FROM {$policy_table}
             WHERE is_deleted = 0
               AND selling_policy_status = 1
               AND (selling_policy_start_date IS NULL OR selling_policy_start_date <= %d)
               AND (selling_policy_end_date IS NULL OR selling_policy_end_date >= %d)
             ORDER BY selling_policy_priority ASC, selling_policy_id DESC",
            $now_ts,
            $now_ts
        ), ARRAY_A) ?: [];

        $all_skus = [];
        foreach ($rows as $row) {
            $rules = json_decode((string) ($row['selling_rules'] ?? '[]'), true);
            $all_skus = array_merge($all_skus, self::collect_policy_skus(is_array($rules) ? $rules : []));
            $product_skus = json_decode((string) ($row['product_skus'] ?? '[]'), true);
            if (is_array($product_skus)) {
                $all_skus = array_merge($all_skus, array_map('strval', $product_skus));
            }
        }

        $product_name_map = self::get_product_name_map(array_values(array_unique(array_filter(array_map('strval', $all_skus)))), $store_id);

        $groups = [
            'not_direct' => [],
            'global' => [],
            'product_specific' => [],
        ];

        foreach ($rows as $row) {
            $blog_ids = json_decode((string) ($row['apply_to_blog_ids'] ?? '[]'), true);
            $blog_ids = is_array($blog_ids) ? array_values(array_filter(array_map('intval', $blog_ids))) : [];
            $product_skus = json_decode((string) ($row['product_skus'] ?? '[]'), true);
            $product_skus = is_array($product_skus) ? array_values(array_filter(array_map('strval', $product_skus))) : [];
            $rules = json_decode((string) ($row['selling_rules'] ?? '[]'), true);
            $rules = is_array($rules) ? $rules : [];

            $is_global_scope = empty($blog_ids);
            $is_direct_for_store = in_array($store_id, $blog_ids, true);
            $is_product_specific = !empty($product_skus);

            $context = self::build_policy_card_context($row, $rules, $product_name_map);

            $item = [
                'id' => intval($row['selling_policy_id'] ?? 0),
                'code' => (string) ($row['selling_policy_code'] ?? ''),
                'title' => (string) ($row['selling_policy_title'] ?? ''),
                'type' => intval($row['selling_policy_type'] ?? 0),
                'priority' => intval($row['selling_policy_priority'] ?? 0),
                'auto_apply' => intval($row['auto_apply'] ?? 0),
                'start_date' => intval($row['selling_policy_start_date'] ?? 0),
                'end_date' => intval($row['selling_policy_end_date'] ?? 0),
                'blog_ids' => $blog_ids,
                'product_skus' => $product_skus,
                'product_count' => intval($context['product_count'] ?? count($product_skus)),
                'display_sections' => $context['display_sections'] ?? [],
                'sku_summary' => (string) ($context['sku_summary'] ?? ''),
                'search_text' => (string) ($context['search_text'] ?? ''),
            ];

            $item['rule_summary'] = (string) ($context['rule_summary'] ?? '');

            if (!$is_global_scope && !$is_direct_for_store) {
                $groups['not_direct'][] = $item;
                continue;
            }

            if ($is_product_specific) {
                $groups['product_specific'][] = $item;
                continue;
            }

            $groups['global'][] = $item;
        }

        wp_send_json_success([
            'groups' => $groups,
            'summary' => [
                'total' => count($rows),
                'store_id' => $store_id,
                'store_name' => get_bloginfo('name'),
            ],
        ]);
    }

    private static function collect_policy_skus(array $rules)
    {
        $skus = [];

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            foreach (['sku', 'gift_sku', 'product_sku'] as $key) {
                if (!empty($rule[$key]) && is_string($rule[$key])) {
                    $skus[] = trim((string) $rule[$key]);
                }
            }

            foreach (['buy_skus', 'product_skus', 'pool_skus'] as $key) {
                if (!empty($rule[$key]) && is_array($rule[$key])) {
                    foreach ($rule[$key] as $sku) {
                        if (is_string($sku) && trim($sku) !== '') {
                            $skus[] = trim($sku);
                        }
                    }
                }
            }

            foreach (['buy_items', 'gift_options', 'items', 'gifts'] as $key) {
                if (!empty($rule[$key]) && is_array($rule[$key])) {
                    foreach ($rule[$key] as $entry) {
                        if (is_array($entry) && !empty($entry['sku']) && is_string($entry['sku'])) {
                            $skus[] = trim((string) $entry['sku']);
                        }
                    }
                }
            }

            if (!empty($rule['buy']) && is_array($rule['buy']) && !empty($rule['buy']['sku'])) {
                $skus[] = trim((string) $rule['buy']['sku']);
            }
            if (!empty($rule['get']) && is_array($rule['get']) && !empty($rule['get']['sku'])) {
                $skus[] = trim((string) $rule['get']['sku']);
            }
        }

        return array_values(array_unique(array_filter(array_map('strval', $skus))));
    }

    private static function get_product_name_map(array $skus, $store_id = null)
    {
        global $wpdb;

        $skus = array_values(array_unique(array_filter(array_map('strval', $skus))));
        if (empty($skus)) {
            return [];
        }

        $blog_id = $store_id ? intval($store_id) : get_current_blog_id();
        $table = $wpdb->get_blog_prefix($blog_id) . 'local_product_name';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $sql = $wpdb->prepare(
            "SELECT local_product_sku, local_product_name FROM `{$table}` WHERE local_product_sku IN ($placeholders) AND (is_deleted IS NULL OR is_deleted = 0)",
            $skus
        );
        $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
        $map = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['local_product_sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $map[$sku] = trim((string) ($row['local_product_name'] ?? ''));
        }

        return $map;
    }

    private static function build_policy_card_context(array $row, array $rules, array $product_name_map)
    {
        $type = intval($row['selling_policy_type'] ?? 0);
        $display_sections = [];
        $display_tokens = [];
        $all_skus = [];

        $push_item = function (&$section_items, $sku, $qty = 1) use (&$display_tokens, &$all_skus, $product_name_map) {
            $sku = trim((string) $sku);
            if ($sku === '') {
                return;
            }
            $all_skus[] = $sku;
            $name = trim((string) ($product_name_map[$sku] ?? ''));
            $display_tokens[] = $sku;
            if ($name !== '') {
                $display_tokens[] = $name;
            }
            $section_items[] = [
                'sku' => $sku,
                'name' => $name,
                'qty' => max(1, intval($qty)),
            ];
        };

        $add_section = function (&$display_sections, $label, array $items) {
            if (!empty($items)) {
                $display_sections[] = [
                    'label' => $label,
                    'items' => $items,
                ];
            }
        };

        $rule_summary = '';
        if (class_exists('TGS_Selling_Policy_Engine') && method_exists('TGS_Selling_Policy_Engine', 'get_policy_display_meta')) {
            $meta = TGS_Selling_Policy_Engine::get_policy_display_meta($type, $rules);
            $rule_summary = (string) ($meta['summary'] ?? '');
        }

        switch ($type) {
            case 2:
                $buy_items = [];
                $gift_items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'buy_x_get_y') {
                        continue;
                    }
                    if (!empty($rule['buy_items']) && is_array($rule['buy_items'])) {
                        foreach ($rule['buy_items'] as $entry) {
                            if (!is_array($entry)) {
                                continue;
                            }
                            $push_item($buy_items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                        }
                    } elseif (!empty($rule['buy_skus']) && is_array($rule['buy_skus'])) {
                        $qty = intval($rule['buy_qty'] ?? 1);
                        foreach ($rule['buy_skus'] as $sku) {
                            $push_item($buy_items, $sku, $qty);
                        }
                    } elseif (!empty($rule['buy']) && is_array($rule['buy'])) {
                        $push_item($buy_items, $rule['buy']['sku'] ?? '', $rule['buy']['qty'] ?? 1);
                    }

                    if (!empty($rule['gift_options']) && is_array($rule['gift_options'])) {
                        foreach ($rule['gift_options'] as $entry) {
                            if (!is_array($entry)) {
                                continue;
                            }
                            $push_item($gift_items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                        }
                    } elseif (!empty($rule['get']) && is_array($rule['get'])) {
                        $push_item($gift_items, $rule['get']['sku'] ?? '', $rule['get']['qty'] ?? 1);
                    }
                }
                $add_section($display_sections, 'Mua', $buy_items);
                $add_section($display_sections, 'Quà', $gift_items);
                break;

            case 1:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'fixed_price') {
                        continue;
                    }
                    $push_item($items, $rule['sku'] ?? '', 1);
                }
                $add_section($display_sections, 'San pham', $items);
                break;

            case 3:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'combo') {
                        continue;
                    }
                    foreach ((array) ($rule['items'] ?? []) as $entry) {
                        if (is_array($entry)) {
                            $push_item($items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                        }
                    }
                }
                $add_section($display_sections, 'Combo', $items);
                break;

            case 5:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'percent_discount') {
                        continue;
                    }
                    $push_item($items, $rule['sku'] ?? '', intval($rule['min_qty'] ?? 1));
                }
                $add_section($display_sections, 'Giam %', $items);
                break;

            case 6:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'grand_opening') {
                        continue;
                    }
                    foreach ((array) ($rule['gifts'] ?? []) as $entry) {
                        if (is_array($entry)) {
                            $push_item($items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                        }
                    }
                }
                $add_section($display_sections, 'Qua tang', $items);
                break;

            case 8:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'flash_sale') {
                        continue;
                    }
                    foreach ((array) ($rule['items'] ?? []) as $entry) {
                        if (is_array($entry)) {
                            $push_item($items, $entry['sku'] ?? '', intval($entry['limit_qty'] ?? 1));
                        }
                    }
                }
                $add_section($display_sections, 'Flash sale', $items);
                break;

            case 11:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'birthday') {
                        continue;
                    }
                    foreach ((array) ($rule['gifts'] ?? []) as $entry) {
                        if (is_array($entry)) {
                            $push_item($items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                        }
                    }
                }
                $add_section($display_sections, 'Sinh nhat', $items);
                break;

            case 13:
                $items = [];
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'pool_combo_discount') {
                        continue;
                    }
                    foreach ((array) ($rule['pool_skus'] ?? []) as $sku) {
                        $push_item($items, $sku, 1);
                    }
                }
                $add_section($display_sections, 'Pool SKU', $items);
                break;
        }

        if (empty($display_sections)) {
            foreach ($all_skus as $sku) {
                $name = trim((string) ($product_name_map[$sku] ?? ''));
                $display_tokens[] = $sku;
                if ($name !== '') {
                    $display_tokens[] = $name;
                }
            }
        }

        $sku_summary = '';
        if (!empty($display_sections)) {
            $parts = [];
            foreach ($display_sections as $section) {
                $section_parts = [];
                foreach (($section['items'] ?? []) as $entry) {
                    $sku = trim((string) ($entry['sku'] ?? ''));
                    if ($sku === '') {
                        continue;
                    }
                    $name = trim((string) ($entry['name'] ?? ''));
                    $qty = max(1, intval($entry['qty'] ?? 1));
                    $label = $name !== '' ? $name . ' (SKU ' . $sku . ')' : 'SKU ' . $sku;
                    if ($qty > 1) {
                        $label .= ' x' . $qty;
                    }
                    $section_parts[] = $label;
                }
                if (!empty($section_parts)) {
                    $parts[] = ($section['label'] ?? 'SP') . ': ' . implode(', ', $section_parts);
                }
            }
            $sku_summary = implode(' | ', $parts);
        }

        $search_text_parts = array_filter([
            (string) ($row['selling_policy_code'] ?? ''),
            (string) ($row['selling_policy_title'] ?? ''),
            (string) $rule_summary,
            $sku_summary,
            implode(' ', $display_tokens),
            implode(' ', $all_skus),
        ]);

        return [
            'display_sections' => $display_sections,
            'product_count' => count(array_unique($all_skus)),
            'sku_summary' => $sku_summary,
            'search_text' => implode(' ', $search_text_parts),
            'rule_summary' => $rule_summary,
        ];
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

        // Promotion/Discount data
        $discount = floatval($_POST['discount'] ?? 0);
        $discount_type = sanitize_text_field($_POST['discount_type'] ?? 'amount');
        $applied_promotions = json_decode(stripslashes($_POST['applied_promotions'] ?? '[]'), true);
        $gift_products = json_decode(stripslashes($_POST['gift_products'] ?? '[]'), true);
        $gift_product_lots = json_decode(stripslashes($_POST['gift_product_lots'] ?? '{}'), true);

        // Points redemption data
        $points_used = intval($_POST['points_used'] ?? 0);
        $selected_rewards = json_decode(stripslashes($_POST['selected_rewards'] ?? '[]'), true);
        $split_payments = json_decode(stripslashes($_POST['split_payments'] ?? '[]'), true);

        if (empty($products_data)) {
            wp_send_json_error(['message' => 'Không có sản phẩm']);
        }

        $payment_plan = self::build_payment_plan($payment_method, $total, $split_payments);
        if (is_wp_error($payment_plan)) {
            wp_send_json_error(['message' => $payment_plan->get_error_message()]);
        }

        // Bỏ chặn cứng; do_action_ref_array() an toàn ngay cả khi chưa có hook

        // Chuẩn bị payload cho TGS hook
        $receipt_no_normalized = strtoupper(trim((string) $receipt_no));
        $is_receipt_sale_code = (bool) preg_match('/^HD\d+_[A-Z0-9]+$/', $receipt_no_normalized);
        $sale_code = $is_receipt_sale_code ? $receipt_no_normalized : self::generate_sale_code();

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

        // STEP 1: Create WooCommerce order if using WC gateway
        $is_woo_gateway = !empty($payment_plan['online_gateway_id']);
        $wc_order_id = 0;
        $qr_data = [];

        if ($is_woo_gateway && !function_exists('WC')) {
            wp_send_json_error(['message' => 'WooCommerce chưa sẵn sàng để tạo mã QR thanh toán']);
        }

        if ($is_woo_gateway && function_exists('WC')) {
            $wc_order_id = self::create_woocommerce_order([
                'items' => $items,
                'products_data' => $products_data,
                'total' => $total,
                'payment_method' => $payment_plan['online_gateway_id'],
                'customer_name' => $customer_name,
                'customer_phone' => $customer_phone,
                'customer_email' => $customer_email,
                'customer_address' => $customer_address,
                'receipt_no' => $receipt_no,
            ]);

            if (is_wp_error($wc_order_id)) {
                wp_send_json_error(['message' => 'Lỗi tạo WC order: ' . $wc_order_id->get_error_message()]);
            }

            // Get QR code from TTCK gateway
            $qr_data = self::get_qr_code_for_order($wc_order_id, $payment_plan['online_gateway_id']);
        }

        // Đóng gói toàn bộ ngữ cảnh để có thể commit ngay (cash/transfer/manual)
        // hoặc trì hoãn commit cho đến khi xác nhận thanh toán (WC online gateway).
        $sale_args = [
            'sale_code' => $sale_code,
            'receipt_no' => $receipt_no,
            'customer_id' => $customer_id,
            'customer_name' => $customer_name,
            'customer_phone' => $customer_phone,
            'customer_email' => $customer_email,
            'customer_address' => $customer_address,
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
            'wc_order_id' => $wc_order_id,
            // HTSoft import data: lưu vào đây để khi commit deferred (QR gateway)
            // vẫn có thể ghi log vào tgs_htsoft_monitor (không còn dựa vào $_POST).
            'htsoft' => empty($_POST['is_htsoft_import']) ? null : [
                'invoice_images'   => $_POST['htsoft_invoice_images']   ?? '[]',
                'map_result'       => $_POST['htsoft_map_result']        ?? '[]',
                'price_diff_items' => $_POST['htsoft_price_diff_items']  ?? '[]',
                'unmatched_skus'   => $_POST['htsoft_unmatched_skus']    ?? '[]',
                'selected_items'   => $_POST['htsoft_selected_items']    ?? '[]',
                'invoice_no'       => $_POST['htsoft_invoice_no']        ?? '',
                'invoice_datetime' => $_POST['htsoft_invoice_datetime']  ?? '',
                'import_source'    => $_POST['htsoft_import_source']     ?? 'image',
            ],
        ];

        // Đối với cổng thanh toán online (QR ngân hàng/ví) qua WooCommerce:
        // KHÔNG tạo phiếu bán trong ledger ở bước này. Chỉ tạo WC order + QR,
        // lưu payload vào meta của WC order, đợi xác nhận thanh toán mới commit.
        if ($is_woo_gateway && $wc_order_id > 0) {
            update_post_meta($wc_order_id, '_tgs_pos_pending_payload', wp_slash(wp_json_encode($sale_args)));
            update_post_meta($wc_order_id, '_tgs_pos_pending_payload_status', 'pending');

            wp_send_json_success([
                'order_id' => 0,
                'sale_code' => $sale_code,
                'wc_order_id' => $wc_order_id,
                'qr_url' => isset($qr_data['qr_url']) ? $qr_data['qr_url'] : '',
                'qr_type' => isset($qr_data['qr_type']) ? $qr_data['qr_type'] : '',
                'gateway_info' => isset($qr_data['gateway_info']) ? $qr_data['gateway_info'] : [],
                'requires_qr_payment' => true,
                'payment_method' => $payment_plan['payment_method'],
                'payment_method_label' => $payment_plan['payment_method_label'],
                'payment_receipts' => [],
                'pending_payment_receipts' => self::format_payment_receipts_for_response($payment_plan['pending_payment_receipts']),
                'is_split_payment' => 0,
                'payment_sync_status' => 'pending',
                'message' => 'Chờ khách hàng thanh toán qua QR',
            ]);
        }

        // Các phương thức khác: commit trực tiếp vào ledger
        $commit_result = self::commit_pos_sale($sale_args);

        if (is_wp_error($commit_result)) {
            wp_send_json_error(['message' => $commit_result->get_error_message()]);
        }

        wp_send_json_success($commit_result);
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
        global $wpdb;

        $sale_code = (string) ($args['sale_code'] ?? '');
        $receipt_no = (string) ($args['receipt_no'] ?? '');
        $customer_id = $args['customer_id'] ?? 0;
        $customer_name = (string) ($args['customer_name'] ?? '');
        $customer_phone = (string) ($args['customer_phone'] ?? '');
        $customer_email = (string) ($args['customer_email'] ?? '');
        $customer_address = (string) ($args['customer_address'] ?? '');
        $tgs_person_id = intval($args['tgs_person_id'] ?? 0);
        $items = is_array($args['items'] ?? null) ? $args['items'] : [];
        $products_data = is_array($args['products_data'] ?? null) ? $args['products_data'] : [];
        $total = floatval($args['total'] ?? 0);
        $discount = floatval($args['discount'] ?? 0);
        $discount_type = (string) ($args['discount_type'] ?? 'amount');
        $applied_promotions = is_array($args['applied_promotions'] ?? null) ? $args['applied_promotions'] : [];
        $gift_products = is_array($args['gift_products'] ?? null) ? $args['gift_products'] : [];
        $gift_product_lots = is_array($args['gift_product_lots'] ?? null) ? $args['gift_product_lots'] : [];
        $points_used = intval($args['points_used'] ?? 0);
        $selected_rewards = is_array($args['selected_rewards'] ?? null) ? $args['selected_rewards'] : [];
        $payment_plan = is_array($args['payment_plan'] ?? null) ? $args['payment_plan'] : [];
        $wc_order_id = intval($args['wc_order_id'] ?? 0);
        $manual_confirmed = !empty($args['manual_confirmed']);

        // Đối với cổng QR ngân hàng (WC online gateway): commit_pos_sale() chỉ được gọi
        // SAU khi xác nhận thanh toán (auto từ ngân hàng hoặc nhân viên xác nhận thủ công).
        // Lúc này phải coi pending_payment_receipts là phiếu thu thực sự để TGS tạo phiếu thu ngay.
        $is_post_payment_commit = $wc_order_id > 0
            && empty($payment_plan['initial_receipts'])
            && !empty($payment_plan['pending_payment_receipts']);
        $payload_initial_receipts = $is_post_payment_commit
            ? $payment_plan['pending_payment_receipts']
            : ($payment_plan['initial_receipts'] ?? []);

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
            return new WP_Error('tgs_hook_missing', 'Plugin TGS Shop Management chưa sẵn sàng (hook tgs_shop_create_sale_from_pos chưa đăng ký)');
        }

        $effective_applied_promotions = self::filter_effective_applied_promotions(
            $applied_promotions,
            $gift_products,
            $selected_rewards,
            $points_used
        );
        $applied_promotions = $effective_applied_promotions;

        // Chuẩn bị ghi chú khuyến mãi
        $promotion_note = '';
        if (!empty($applied_promotions)) {
            $promo_names = array_map(function ($p) {
                return $p['name'] ?? '';
            }, $applied_promotions);
            $promotion_note = ' | KM: ' . implode(', ', array_filter($promo_names));
        }

        // Ghi chú trạng thái thanh toán cho phiếu (hiển thị trong ticket-sale-detail)
        $payment_confirm_note = '';
        if ($is_post_payment_commit) {
            $payment_confirm_note = $manual_confirmed
                ? ' | Nhân viên xác nhận thủ công chuyển khoản'
                : ' | Chuyển khoản thành công';
        }

        // Thêm sản phẩm tặng vào danh sách products với giá = 0.
        // Nếu quà hết hàng thì bỏ qua quà và vẫn cho tạo đơn bán bình thường.
        if (!empty($gift_products)) {
            foreach ($gift_products as $gift) {
                if (!empty($gift['productId'])) {
                    $gift_product_id = intval($gift['productId']);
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

                    $gift_qty = !empty($lot_barcodes) ? count($lot_barcodes) : intval($gift['quantity'] ?? 1);
                    if ($gift_qty <= 0) {
                        continue;
                    }

                    $current_stock = self::get_product_stock_for_pos_order($gift_product_id);
                    if ($current_stock !== null) {
                        if ($current_stock <= 0) {
                            continue;
                        }

                        if ($gift_qty > $current_stock) {
                            $gift_qty = $current_stock;
                            if (!empty($lot_barcodes)) {
                                $lot_barcodes = array_slice($lot_barcodes, 0, $gift_qty);
                            }
                        }
                    }

                    if ($gift_qty <= 0) {
                        continue;
                    }

                    $products_data[] = [
                        'product_id' => $gift_product_id,
                        'quantity' => $gift_qty,
                        'price' => 0,
                        'tax' => 0,
                        'lot_barcodes' => $lot_barcodes,
                        'note' => 'Quà tặng KM: ' . ($gift['promoName'] ?? 'Khuyến mãi'),
                        'is_gift' => true,
                    ];
                }
            }
        }

        $payload = [
            'sale_code' => $sale_code,
            'customer_id' => 0,
            'person_name' => $customer_name,
            'person_phone' => $customer_phone,
            'person_email' => $customer_email,
            'person_address' => $customer_address,
            'source_type' => 1,
            'source_id' => $receipt_no,
            'products' => $products_data,
            'total_amount' => $total,
            'discount' => $discount,
            'discount_type' => $discount_type,
            'collect_payment_now' => !empty($payload_initial_receipts),
            'payment_receipts' => self::build_tgs_payment_receipts($payload_initial_receipts, $receipt_no, $wc_order_id),
            'sale_note' => 'Đơn hàng từ POS' . $promotion_note . $payment_confirm_note,
            'employee_id' => get_current_user_id(),
            'applied_promotions' => $applied_promotions,
            'gift_products' => $gift_products,
            'points_used' => $points_used,
            'selected_rewards' => $selected_rewards,
        ];

        $result = null;
        do_action_ref_array('tgs_shop_create_sale_from_pos', [&$payload, &$result]);

        // Kiểm tra lỗi trả về
        if (!$result) {
            return new WP_Error('tgs_no_response', 'Không nhận được phản hồi từ hệ thống TGS');
        }

        if (is_wp_error($result)) {
            return new WP_Error('tgs_create_failed', 'Lỗi khi tạo đơn hàng: ' . $result->get_error_message());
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
            return new WP_Error('tgs_missing_sale_id', 'TGS không trả về mã phiếu bán hàng. Vui lòng kiểm tra log API.');
        }

        // Sau khi đã commit thành công thì coi như online gateway cũng đã 'paid' (vì chỉ commit
        // sau khi xác nhận thanh toán). Đẩy pending receipts sang initial nếu cần.
        $effective_initial = $payload_initial_receipts;
        $effective_pending = $is_post_payment_commit ? [] : ($payment_plan['pending_payment_receipts'] ?? []);

        $payment_meta_updates = [
            'payment_method' => $payment_plan['payment_method'],
            'payment_method_label' => $payment_plan['payment_method_label'],
            'payment_receipts' => self::build_meta_payment_receipts($effective_initial, $receipt_no, $wc_order_id),
            'pending_payment_receipts' => self::build_meta_payment_receipts($effective_pending, $receipt_no, $wc_order_id),
            'is_split_payment' => !empty($payment_plan['is_split_payment']) ? 1 : 0,
            'payment_sync_status' => !empty($effective_pending) ? 'pending' : 'paid',
            'wc_order_id' => $wc_order_id,
        ];

        $payment_snapshot = self::get_payment_snapshot_from_meta($payment_meta_updates, $payment_plan['payment_method']);

        // Hook cho plugin tgs_einvoice (HĐĐT) lắng nghe — KHÔNG tự phát hành, chỉ ghi audit.
        // Nhân viên sẽ chủ động bấm "Xuất HĐĐT" trên modal receipt để mở dialog HĐĐT.
        do_action('tgs_pos_order_committed', $sale_ledger_id, $sale_code_res, $payload, [
            'applied_promotions' => is_array($applied_promotions) ? array_values($applied_promotions) : [],
            'gift_products'      => is_array($gift_products) ? array_values($gift_products) : [],
            // Truyền HTSoft data qua $extra để tgs_htsoft_monitor có thể đọc khi commit deferred (QR gateway).
            'htsoft'             => $args['htsoft'] ?? null,
        ]);

        $response_data = [
            'order_id' => $sale_ledger_id,
            'sale_code' => $sale_code_res,
            'wc_order_id' => $wc_order_id,
            'qr_url' => isset($qr_data['qr_url']) ? $qr_data['qr_url'] : '',
            'qr_type' => isset($qr_data['qr_type']) ? $qr_data['qr_type'] : '',
            'gateway_info' => isset($qr_data['gateway_info']) ? $qr_data['gateway_info'] : [],
            'applied_promotions' => is_array($applied_promotions) ? array_values($applied_promotions) : [],
            'gift_products' => is_array($gift_products) ? array_values($gift_products) : [],
            'selected_rewards' => is_array($selected_rewards) ? array_values($selected_rewards) : [],
            'points_used' => $points_used,
            'issued_vouchers' => [],
            'requires_qr_payment' => !empty($effective_pending),
            'message' => 'Đã tạo đơn hàng thành công'
        ];
        $response_data = array_merge($response_data, $payment_snapshot);

        // =========================================================================
        // LOYALTY INTEGRATION: earn/redeem via tgs_loyalty_points
        // =========================================================================
        $person_table = $wpdb->prefix . 'local_ledger_person';
        try {
            if ($tgs_person_id > 0) {
                $person_info = $wpdb->get_row($wpdb->prepare(
                    "SELECT user_wp_id, local_ledger_person_name, local_ledger_person_phone FROM $person_table WHERE local_ledger_person_id = %d",
                    $tgs_person_id
                ));

                if ($person_info && !empty($person_info->user_wp_id)) {
                    $user_wp_id = intval($person_info->user_wp_id);
                    $loyalty_warnings = [];
                    $loyalty_settings = class_exists('TGS_Loyalty_DB') ? TGS_Loyalty_DB::get_settings() : [];

                    if (class_exists('TGS_Loyalty_DB')) {
                        TGS_Loyalty_DB::ensure_wallet($user_wp_id);
                    }

                    if ($points_used > 0) {
                        if (empty($loyalty_settings['enable_pos_redeem'])) {
                            $loyalty_warnings[] = 'POS redeem loyalty đang bị tắt trong cài đặt.';
                        } elseif (function_exists('tgs_loyalty_redeem_points')) {
                            $redeem_result = tgs_loyalty_redeem_points($user_wp_id, $points_used, [
                                'reference_id' => (string) $sale_ledger_id,
                                'reference_type' => 'sale_order',
                                'description' => 'Đổi quà từ POS - ' . $sale_code_res,
                            ]);

                            if (!empty($redeem_result['success'])) {
                                $response_data['points_redeemed'] = $redeem_result['points_redeemed'] ?? $points_used;
                                $response_data['loyalty_points_before'] = $redeem_result['points_before'] ?? 0;
                                $response_data['loyalty_points_after'] = $redeem_result['points_after'] ?? 0;

                                if (function_exists('tgs_loyalty_issue_reward_vouchers') && !empty($selected_rewards)) {
                                    $issued_vouchers = tgs_loyalty_issue_reward_vouchers($user_wp_id, $selected_rewards, [
                                        'customer_id' => $tgs_person_id,
                                        'sale_ledger_id' => $sale_ledger_id,
                                        'sale_code' => $sale_code_res,
                                        'store_id' => get_current_blog_id(),
                                    ]);
                                    if (!empty($issued_vouchers)) {
                                        $response_data['issued_vouchers'] = array_values($issued_vouchers);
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
                    if (!empty($items) && is_array($items)) {
                        foreach ($items as $item) {
                            $qty = intval($item['qty'] ?? $item['quantity'] ?? 1);
                            $price = floatval($item['price'] ?? 0);
                            $is_gift = !empty($item['isGift']) || !empty($item['is_gift']) || !empty($item['gift']) || !empty($item['reward']);

                            if ($qty <= 0 || $is_gift) {
                                continue;
                            }

                            $loyalty_cart_items[] = [
                                'sku' => sanitize_text_field($item['sku'] ?? $item['product_sku'] ?? ''),
                                'qty' => $qty,
                                'price' => $price,
                            ];
                        }
                    }

                    if (empty($loyalty_settings['enable_pos_earn'])) {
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
                            $response_data['points_earned'] = $earn_result['points_earned'] ?? 0;
                            $response_data['loyalty_tier'] = $earn_result['tier'] ?? '';
                            $response_data['loyalty_points_after'] = $earn_result['points_after'] ?? ($response_data['loyalty_points_after'] ?? 0);
                        } elseif (!empty($earn_result['message']) && $earn_result['message'] !== 'Không có chính sách tích điểm phù hợp.') {
                            $loyalty_warnings[] = $earn_result['message'];
                        }
                    } else {
                        $loyalty_warnings[] = 'Plugin loyalty chưa sẵn sàng để tích điểm.';
                    }

                    if (function_exists('tgs_loyalty_consume_issued_vouchers') && !empty($applied_promotions)) {
                        $consumed_vouchers = tgs_loyalty_consume_issued_vouchers($applied_promotions, [
                            'sale_ledger_id' => $sale_ledger_id,
                            'sale_code' => $sale_code_res,
                        ]);
                        if (!empty($consumed_vouchers)) {
                            $response_data['consumed_vouchers'] = array_values($consumed_vouchers);
                        }
                    }

                    if (!empty($loyalty_warnings)) {
                        $response_data['loyalty_warnings'] = $loyalty_warnings;
                    }
                } else {
                    // Khách chưa liên kết tài khoản WP → điểm không được ghi nhận; báo về frontend
                    $response_data['loyalty_warnings'] = ['Khách hàng chưa có tài khoản liên kết, điểm tích lũy chưa được ghi nhận.'];
                }
            }
        } catch (Exception $e) {
            // error_log('[TGS POS] Loyalty Point Error: ' . $e->getMessage());
        }

        self::merge_order_meta($sale_ledger_id, array_merge($payment_meta_updates, [
            'applied_promotions' => is_array($applied_promotions) ? array_values($applied_promotions) : [],
            'selected_rewards' => $response_data['selected_rewards'] ?? [],
            'points_used' => $points_used,
            'points_redeemed' => $response_data['points_redeemed'] ?? 0,
            'points_earned' => $response_data['points_earned'] ?? 0,
            'issued_vouchers' => $response_data['issued_vouchers'] ?? [],
            'consumed_vouchers' => $response_data['consumed_vouchers'] ?? [],
            'loyalty_points_before' => $response_data['loyalty_points_before'] ?? 0,
            'loyalty_points_after' => $response_data['loyalty_points_after'] ?? 0,
            'loyalty_tier' => $response_data['loyalty_tier'] ?? '',
            'loyalty_warnings' => $response_data['loyalty_warnings'] ?? [],
        ]));

        return $response_data;
    }

    /**
     * Tạo mã bán hàng fallback theo chuẩn mới HD{blog_id}_{alnum-ngan}.
     * Nếu plugin shop đã load helper thì dùng helper để đồng bộ tuyệt đối.
     *
     * @return string
     */
    private static function generate_sale_code()
    {
        if (function_exists('tgs_shop_generate_sale_invoice_code')) {
            return tgs_shop_generate_sale_invoice_code();
        }

        $blog_id = get_current_blog_id();
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $suffix = '';
        $max = strlen($chars) - 1;

        for ($i = 0; $i < 5; $i++) {
            $suffix .= $chars[random_int(0, $max)];
        }

        return 'HD' . $blog_id . '_' . $suffix;
    }


    private static function build_payment_plan($payment_method, $total, $split_payments = [])
    {
        $payment_method = sanitize_text_field((string) $payment_method);
        $total = floatval($total);
        $split_payments = is_array($split_payments) ? $split_payments : [];

        if (!empty($split_payments)) {
            $rows = [];
            foreach ($split_payments as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $row_method = sanitize_text_field($row['method'] ?? 'cash');
                $row_amount = floatval($row['amount'] ?? 0);
                if ($row_amount <= 0) {
                    continue;
                }

                if (self::is_woo_gateway($row_method)) {
                    return new WP_Error(
                        'unsupported_split_gateway',
                        'Thanh toán hỗn hợp chưa hỗ trợ QR ngân hàng tự động. Hãy thanh toán QR ở một đơn riêng.'
                    );
                }

                $rows[] = [
                    'method' => $row_method,
                    'amount' => $row_amount,
                    'label' => sanitize_text_field($row['label'] ?? self::get_payment_method_label($row_method)),
                ];
            }

            if (empty($rows)) {
                return new WP_Error('invalid_split_payment', 'Không tìm thấy khoản thanh toán hợp lệ trong chế độ hỗn hợp.');
            }

            $split_total = array_reduce($rows, static function ($carry, $row) {
                return $carry + floatval($row['amount'] ?? 0);
            }, 0.0);
            if (abs($split_total - $total) >= 1) {
                return new WP_Error('split_payment_mismatch', 'Tổng tiền thanh toán hỗn hợp không khớp với tổng đơn hàng.');
            }

            $is_split_payment = count($rows) > 1;
            $summary_method = $is_split_payment ? 'split' : $rows[0]['method'];
            $summary_label = $is_split_payment
                ? 'Hỗn hợp'
                : sanitize_text_field($rows[0]['label'] ?? self::get_payment_method_label($rows[0]['method']));

            return [
                'payment_method' => $summary_method,
                'payment_method_label' => $summary_label,
                'initial_receipts' => $rows,
                'pending_payment_receipts' => [],
                'is_split_payment' => $is_split_payment ? 1 : 0,
                'online_gateway_id' => '',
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

        return [
            'payment_method' => $payment_method,
            'payment_method_label' => $single_label,
            'initial_receipts' => $total > 0 ? [[
                'method' => $payment_method,
                'amount' => $total,
                'label' => $single_label,
            ]] : [],
            'pending_payment_receipts' => [],
            'is_split_payment' => 0,
            'online_gateway_id' => '',
        ];
    }

    private static function build_tgs_payment_receipts($receipts, $receipt_no, $wc_order_id = 0)
    {
        $payload = [];

        foreach ((array) $receipts as $receipt) {
            $meta_receipt = self::normalize_payment_receipt_meta_row($receipt, $receipt_no, $wc_order_id);
            if (($meta_receipt['amount'] ?? 0) <= 0) {
                continue;
            }

            $payload[] = [
                'amount' => $meta_receipt['amount'],
                'method' => self::map_payment_method($meta_receipt['method']),
                'note' => $meta_receipt['note'],
            ];
        }

        return $payload;
    }

    private static function build_meta_payment_receipts($receipts, $receipt_no, $wc_order_id = 0)
    {
        $rows = [];

        foreach ((array) $receipts as $receipt) {
            $meta_receipt = self::normalize_payment_receipt_meta_row($receipt, $receipt_no, $wc_order_id);
            if (($meta_receipt['amount'] ?? 0) <= 0) {
                continue;
            }

            $rows[] = $meta_receipt;
        }

        return $rows;
    }

    private static function normalize_payment_receipt_meta_row($receipt, $receipt_no = '', $wc_order_id = 0)
    {
        $method = sanitize_text_field($receipt['method'] ?? 'cash');
        $amount = floatval($receipt['amount'] ?? 0);
        $note = sanitize_textarea_field($receipt['note'] ?? '');
        $label = sanitize_text_field($receipt['label'] ?? self::get_payment_method_label($method, $note));

        if ($note === '') {
            $note = self::build_payment_receipt_note($method, $receipt_no, $wc_order_id, $label);
        }

        return [
            'method' => $method,
            'label' => $label,
            'amount' => $amount,
            'note' => $note,
        ];
    }

    private static function build_payment_receipt_note($method, $receipt_no, $wc_order_id = 0, $label = '')
    {
        $method = sanitize_text_field((string) $method);
        $receipt_no = sanitize_text_field((string) $receipt_no);
        $label = sanitize_text_field((string) $label);

        if (self::is_woo_gateway($method)) {
            return 'QR Payment (' . self::get_gateway_title($method) . ') - WC Order #' . intval($wc_order_id);
        }

        if ($method === 'cash') {
            return 'Thanh toán tiền mặt từ POS - ' . $receipt_no;
        }

        if ($method === 'transfer' || $method === 'bank_transfer') {
            return 'Chuyển khoản từ POS - ' . $receipt_no;
        }

        if ($method === 'card') {
            return 'Thanh toán thẻ từ POS - ' . $receipt_no;
        }

        return 'Thanh toán từ POS' . ($label !== '' ? ' (' . $label . ')' : '') . ' - ' . $receipt_no;
    }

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

    private static function get_payment_snapshot_from_meta($meta, $fallback_method = 'cash')
    {
        $meta = is_array($meta) ? $meta : [];
        $payment_method = sanitize_text_field($meta['payment_method'] ?? $fallback_method);
        $payment_method_label = sanitize_text_field($meta['payment_method_label'] ?? self::get_payment_method_label($payment_method));
        $payment_receipts = self::format_payment_receipts_for_response($meta['payment_receipts'] ?? []);
        $pending_payment_receipts = self::format_payment_receipts_for_response($meta['pending_payment_receipts'] ?? []);

        return [
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'payment_receipts' => $payment_receipts,
            'pending_payment_receipts' => $pending_payment_receipts,
            'is_split_payment' => !empty($meta['is_split_payment']) ? 1 : ((count($payment_receipts) > 1 || $payment_method === 'split') ? 1 : 0),
            'payment_sync_status' => sanitize_text_field($meta['payment_sync_status'] ?? (!empty($pending_payment_receipts) ? 'pending' : 'paid')),
        ];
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
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    private static function get_product_stock_for_pos_order($product_id)
    {
        $product_id = intval($product_id);
        if ($product_id <= 0) {
            return null;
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
            "SELECT local_ledger_id, local_ledger_code, local_ledger_person_id FROM $ledger_table WHERE local_ledger_id = %d AND (is_deleted = 0 OR is_deleted IS NULL)",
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

        $meta_id = self::upsert_receipt_meta($existing_receipt_id, $receipt_method, $sale_row->local_ledger_code, $receipt_label);

        $ledger_updates = [
            'local_ledger_note' => $receipt_note,
            'local_ledger_total_amount' => $amount,
            'local_ledger_status' => defined('TGS_LEDGER_STATUS_COMPLETED') ? TGS_LEDGER_STATUS_COMPLETED : 4,
            'local_ledger_approver_status' => defined('TGS_APPROVER_STATUS_APPROVED') ? TGS_APPROVER_STATUS_APPROVED : 1,
            'local_ledger_approver_id' => $current_user_id,
            'updated_at' => $now,
        ];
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

        $receipt_code = function_exists('tgs_shop_generate_ticket_code')
            ? tgs_shop_generate_ticket_code('PT')
            : 'PT-' . gmdate('YmdHis');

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

    private static function filter_effective_applied_promotions(array $applied_promotions, array $gift_products, array $selected_rewards = [], $points_used = 0)
    {
        $filtered = [];

        foreach ($applied_promotions as $promo) {
            if (!is_array($promo)) {
                continue;
            }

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

    private static function is_woo_gateway($method)
    {
        return strpos((string) $method, 'ttck_up_') === 0;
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

    /**
     * Convert payment method id into the label shown on receipts.
     */
    private static function get_payment_method_label($method, $note = '')
    {
        $method = sanitize_text_field((string) $method);
        $note = sanitize_text_field((string) $note);

        if (!empty($note) && preg_match('/QR Payment \((.*?)\)/', $note, $matches)) {
            return strtoupper(trim($matches[1]));
        }

        if (strpos($method, 'ttck_up_') === 0) {
            return strtoupper(self::get_gateway_title($method));
        }

        $labels = [
            'cash' => 'Tiền mặt',
            'transfer' => 'Chuyển khoản',
            'bank_transfer' => 'Chuyển khoản',
            'card' => 'Thẻ',
            'qr' => 'QR CODE',
            'split' => 'Hỗn hợp',
        ];

        return $labels[$method] ?? strtoupper($method);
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
        $users_table = $wpdb->base_prefix . 'users'; // wp_users (multisite compatible)

        if ($wpdb->get_var("SHOW TABLES LIKE '$person_table'") === $person_table) {
            $customer_type = defined('TGS_PERSON_TYPE_CUSTOMER') ? TGS_PERSON_TYPE_CUSTOMER : 2;
            $supplier_type = defined('TGS_PERSON_TYPE_SUPPLIER') ? TGS_PERSON_TYPE_SUPPLIER : 1;

            $has_baby_birthdate_column = $wpdb->get_var($wpdb->prepare(
                "SHOW COLUMNS FROM $person_table LIKE %s",
                'local_ledger_person_baby_birthdate'
            )) === 'local_ledger_person_baby_birthdate';
            $baby_birthdate_select = $has_baby_birthdate_column
                ? ', p.local_ledger_person_baby_birthdate'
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
                $persons = $wpdb->prepare(
                    "SELECT p.local_ledger_person_id, p.local_ledger_person_name, p.local_ledger_person_phone,
                            p.local_ledger_person_email, p.local_ledger_person_address, p.local_ledger_person_code,
                            p.user_wp_id, u.user_login{$baby_birthdate_select}
                     FROM $person_table p
                     LEFT JOIN $users_table u ON p.user_wp_id = u.ID
                     WHERE (p.is_deleted = 0 OR p.is_deleted IS NULL)
                     AND p.local_ledger_person_type = %d
                     ORDER BY p.local_ledger_person_id DESC
                     LIMIT 50",
                    $customer_type
                );
                $persons = $wpdb->get_results($persons);
            } elseif (strlen($query) >= 2) {
                // Tìm theo phone hoặc name
                $like = '%' . $query . '%';
                $persons = $wpdb->get_results($wpdb->prepare(
                    "SELECT p.local_ledger_person_id, p.local_ledger_person_name, p.local_ledger_person_phone,
                            p.local_ledger_person_email, p.local_ledger_person_address, p.local_ledger_person_code,
                            p.user_wp_id, u.user_login{$baby_birthdate_select}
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

                    // Đếm số đơn hàng
                    $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
                    $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
                    $ledger_table = $wpdb->prefix . 'local_ledger';

                    $order_count = 0;
                    if ($wpdb->get_var("SHOW TABLES LIKE '$ledger_table'") === $ledger_table) {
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
                        'baby_birthdate' => $has_baby_birthdate_column ? ($person->local_ledger_person_baby_birthdate ?? '') : '',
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

        $has_note_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_note'
        )) === 'local_ledger_person_note';

        $has_baby_birthdate_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $person_table LIKE %s",
            'local_ledger_person_baby_birthdate'
        )) === 'local_ledger_person_baby_birthdate';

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
        $per_page = max(12, min(60, intval($_REQUEST['per_page'] ?? 18)));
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
        $rows = self::get_dashboard_order_rows($date_range['start'], $date_range['end']);
        $status_map = self::get_list_order_status_map();
        $orders = [];

        foreach ($rows as $row) {
            $orders[] = self::format_list_order_row($row, $status_map);
        }

        $summary = [
            'total_revenue' => 0,
            'total_orders' => count($orders),
            'promo_orders' => 0,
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
        $peak_hour = ['hour' => null, 'hour_label' => '', 'orders' => 0, 'revenue' => 0];
        foreach ($hourly_breakdown as $bucket) {
            if (
                $bucket['orders'] > $peak_hour['orders'] ||
                ($bucket['orders'] === $peak_hour['orders'] && $bucket['revenue'] > $peak_hour['revenue'])
            ) {
                $peak_hour = $bucket;
            }
        }

        // Trừ doanh thu hoàn hàng trong kỳ (PHH type=CUSTOMER_RETURN từ POS)
        $return_total = self::get_dashboard_return_total($date_range['start'], $date_range['end']);
        $summary['total_revenue'] -= $return_total;

        wp_send_json_success([
            'date_range' => $date_range,
            'range_label' => $date_range['label'],
            'summary' => $summary,
            'peak_hour' => $peak_hour,
            'hourly_breakdown' => array_values($hourly_breakdown),
            'top_products' => self::get_dashboard_top_products($date_range['start'], $date_range['end']),
            'gift_products' => self::get_dashboard_gift_products($date_range['start'], $date_range['end']),
        ]);
    }

    private static function get_list_order_filters_from_request()
    {
        return [
            'search' => sanitize_text_field(wp_unslash($_REQUEST['search'] ?? '')),
            'printed' => sanitize_text_field(wp_unslash($_REQUEST['printed'] ?? 'all')),
            'status' => sanitize_text_field(wp_unslash($_REQUEST['status'] ?? 'all')),
            'date_filter' => sanitize_text_field(wp_unslash($_REQUEST['date_filter'] ?? 'all')),
            'start_date' => sanitize_text_field(wp_unslash($_REQUEST['start_date'] ?? '')),
            'end_date' => sanitize_text_field(wp_unslash($_REQUEST['end_date'] ?? '')),
            'amount_filter' => sanitize_text_field(wp_unslash($_REQUEST['amount_filter'] ?? 'all')),
            'item_count_filter' => sanitize_text_field(wp_unslash($_REQUEST['item_count_filter'] ?? 'all')),
            'payment_filter' => sanitize_text_field(wp_unslash($_REQUEST['payment_filter'] ?? 'all')),
            'promotion_filter' => sanitize_text_field(wp_unslash($_REQUEST['promotion_filter'] ?? 'all')),
            'customer_filter' => sanitize_text_field(wp_unslash($_REQUEST['customer_filter'] ?? 'all')),
            'cashier_filter' => sanitize_text_field(wp_unslash($_REQUEST['cashier_filter'] ?? 'all')),
            'column_code' => sanitize_text_field(wp_unslash($_REQUEST['column_code'] ?? '')),
            'column_customer' => sanitize_text_field(wp_unslash($_REQUEST['column_customer'] ?? '')),
            'column_phone' => sanitize_text_field(wp_unslash($_REQUEST['column_phone'] ?? '')),
            'column_cashier' => sanitize_text_field(wp_unslash($_REQUEST['column_cashier'] ?? '')),
            'column_payment' => sanitize_text_field(wp_unslash($_REQUEST['column_payment'] ?? '')),
            'column_status' => sanitize_text_field(wp_unslash($_REQUEST['column_status'] ?? '')),
            'column_total' => sanitize_text_field(wp_unslash($_REQUEST['column_total'] ?? '')),
            'column_items' => sanitize_text_field(wp_unslash($_REQUEST['column_items'] ?? '')),
            'column_created' => sanitize_text_field(wp_unslash($_REQUEST['column_created'] ?? '')),
            'column_updated' => sanitize_text_field(wp_unslash($_REQUEST['column_updated'] ?? '')),
            'sort' => sanitize_text_field(wp_unslash($_REQUEST['sort'] ?? 'newest')),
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

        $has_local_item_qty_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'local_ledger_item_qty'
        )) === 'local_ledger_item_qty';
        $has_quantity_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table LIKE %s",
            'quantity'
        )) === 'quantity';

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

        $item_qty_expression = self::get_dashboard_item_qty_expression($item_table);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $sql = "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                       l.local_ledger_note, l.user_id,
                       p.local_ledger_person_name, p.local_ledger_person_phone, p.user_wp_id,
                       customer_user.user_login AS customer_user_login,
                       cashier_user.display_name AS cashier_display_name,
                       cashier_user.user_login AS cashier_user_login,
                       m.local_ledger_meta_value,
                       (
                           SELECT COALESCE(SUM($item_qty_expression), 0)
                           FROM $item_table li
                           WHERE li.local_ledger_id = COALESCE(
                               (
                                   SELECT child_l.local_ledger_id
                                   FROM $ledger_table child_l
                                   WHERE child_l.local_ledger_parent_id = l.local_ledger_id
                                   AND child_l.local_ledger_type = %d
                                   AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                                   ORDER BY child_l.local_ledger_id DESC
                                   LIMIT 1
                               ),
                               l.local_ledger_id
                           )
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
                  AND l.created_at >= %s
                  AND l.created_at < %s
                ORDER BY l.created_at ASC, l.local_ledger_id ASC";

        return $wpdb->get_results($wpdb->prepare($sql, [$type_sale, $type_sale_order, $source_pos, $start, $end]), ARRAY_A);
    }

    private static function get_dashboard_all_sold_products($start, $end, $only_gift = false)
    {
        global $wpdb;

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table = $wpdb->prefix . 'local_ledger_item';
        $product_table = $wpdb->prefix . 'local_product_name';
        $item_qty_expression = self::get_dashboard_item_qty_expression($item_table);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $type_sale = defined('TGS_LEDGER_TYPE_SALE') ? TGS_LEDGER_TYPE_SALE : 12;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

            // Safely check if local_product_id column exists (it links to WC product ID for stock lookup)
            $has_wp_product_id_col = (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'local_product_id'",
                $product_table
            ));
            $wp_product_id_select = $has_wp_product_id_col ? 'pn.local_product_id AS wp_product_id' : 'NULL AS wp_product_id';
            $has_local_stock_col = (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'local_product_quantity_no_tracking'",
                $product_table
            ));
            $local_stock_select = $has_local_stock_col ? 'pn.local_product_quantity_no_tracking AS local_product_quantity_no_tracking' : '0 AS local_product_quantity_no_tracking';
            $has_parent_sku_col = (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'local_product_parent_sku'",
                $product_table
            ));

            if ($has_parent_sku_col) {
                $group_product_select = "
                        COALESCE(parent_pn.local_product_name_id, pn.local_product_name_id) AS group_product_id,
                        COALESCE(parent_pn.local_product_name, pn.local_product_name) AS group_product_name,
                        COALESCE(parent_pn.local_product_barcode_main, pn.local_product_barcode_main) AS group_barcode_main,
                        COALESCE(parent_pn.local_product_sku, pn.local_product_sku) AS group_product_sku,";
                $group_wp_product_id_select = $has_wp_product_id_col
                    ? 'COALESCE(parent_pn.local_product_id, pn.local_product_id) AS group_wp_product_id'
                    : 'NULL AS group_wp_product_id';
                $group_local_stock_select = $has_local_stock_col
                    ? 'COALESCE(parent_pn.local_product_quantity_no_tracking, pn.local_product_quantity_no_tracking) AS group_local_stock_qty'
                    : '0 AS group_local_stock_qty';
                $parent_join_sql = "
                LEFT JOIN $product_table parent_pn
                    ON pn.local_product_parent_sku IS NOT NULL
                   AND pn.local_product_parent_sku != ''
                   AND parent_pn.local_product_sku = pn.local_product_parent_sku
                   AND (parent_pn.local_product_parent_sku IS NULL OR parent_pn.local_product_parent_sku = '')
                   AND (parent_pn.is_deleted = 0 OR parent_pn.is_deleted IS NULL)";
            } else {
                $group_product_select = "
                        pn.local_product_name_id AS group_product_id,
                        pn.local_product_name AS group_product_name,
                        pn.local_product_barcode_main AS group_barcode_main,
                        pn.local_product_sku AS group_product_sku,";
                $group_wp_product_id_select = $has_wp_product_id_col ? 'pn.local_product_id AS group_wp_product_id' : 'NULL AS group_wp_product_id';
                $group_local_stock_select = $has_local_stock_col ? 'pn.local_product_quantity_no_tracking AS group_local_stock_qty' : '0 AS group_local_stock_qty';
                $parent_join_sql = '';
            }

            $sql = "SELECT
                        parent_l.local_ledger_id AS order_id,
                        li.local_product_name_id,
                        li.local_ledger_item_meta,
                        li.local_ledger_item_note,
                        li.price AS item_price_snapshot,
                        li.local_ledger_item_price_after_discount AS item_price_after_discount,
                        li.local_ledger_item_tax_amount AS item_tax_amount,
                        $item_qty_expression AS item_qty,
                        pn.local_product_name AS product_name,
                        pn.local_product_barcode_main AS barcode_main,
                        pn.local_product_price AS local_product_price,
                        pn.local_product_price_after_tax AS local_product_price_after_tax,
                        $group_product_select
                        $group_wp_product_id_select,
                        $group_local_stock_select,
                        $local_stock_select,
                        pn.local_product_sku AS product_sku,
                        $wp_product_id_select
                FROM $ledger_table parent_l
                LEFT JOIN $item_table li ON li.local_ledger_id = COALESCE(
                    (
                        SELECT child_l.local_ledger_id
                        FROM $ledger_table child_l
                        WHERE child_l.local_ledger_parent_id = parent_l.local_ledger_id
                          AND child_l.local_ledger_type = %d
                          AND (child_l.is_deleted = 0 OR child_l.is_deleted IS NULL)
                        ORDER BY child_l.local_ledger_id DESC
                        LIMIT 1
                    ),
                    parent_l.local_ledger_id
                )
                LEFT JOIN $product_table pn ON li.local_product_name_id = pn.local_product_name_id
                                $parent_join_sql
                WHERE parent_l.local_ledger_type = %d
                  AND parent_l.local_ledger_source = %d
                  AND (parent_l.is_deleted = 0 OR parent_l.is_deleted IS NULL)
                  AND parent_l.created_at >= %s
                  AND parent_l.created_at < %s
                  AND li.local_ledger_id IS NOT NULL
                  AND (li.is_deleted = 0 OR li.is_deleted IS NULL)";

        $rows = $wpdb->get_results($wpdb->prepare($sql, [$type_sale, $type_sale_order, $source_pos, $start, $end]), ARRAY_A);
        $products = [];

        foreach ($rows as $row) {
            $item_meta = [];
            if (!empty($row['local_ledger_item_meta'])) {
                $item_meta = json_decode($row['local_ledger_item_meta'], true) ?: [];
            }

            $item_note = (string) ($row['local_ledger_item_note'] ?? '');
            $is_gift = !empty($item_meta['is_gift']) || stripos($item_note, 'Quà tặng KM') !== false;
            if ($only_gift ? !$is_gift : $is_gift) {
                continue;
            }

            $meta_product_name = '';
            if (!empty($item_meta) && is_array($item_meta)) {
                $meta_product_name = trim((string) (
                    $item_meta['product_name']
                    ?? $item_meta['name']
                    ?? $item_meta['title']
                    ?? $item_meta['product_title']
                    ?? ''
                ));

                if ($meta_product_name === '' && !empty($item_meta['product']) && is_array($item_meta['product'])) {
                    $meta_product_name = trim((string) (
                        $item_meta['product']['name']
                        ?? $item_meta['product']['title']
                        ?? ''
                    ));
                }
            }

            $group_product_id = intval($row['group_product_id'] ?? 0);
            $group_product_sku = trim((string) ($row['group_product_sku'] ?? $row['product_sku'] ?? ''));

            // Priority: grouped parent product name > current product name > item metadata > fallback ID
            $product_name = trim((string) ($row['group_product_name'] ?? $row['product_name'] ?? ''));
            // If product_name from JOIN is empty, try metadata
            if ($product_name === '') {
                $product_name = $meta_product_name;
            }
            // Last resort: use product ID
            if ($product_name === '') {
                $product_id = $group_product_id > 0 ? $group_product_id : intval($row['local_product_name_id'] ?? 0);
                $product_name = $product_id > 0 ? "Sản phẩm #$product_id" : 'Sản phẩm';
            }

            $product_key = $group_product_id > 0
                ? 'product_' . $group_product_id
                : ($group_product_sku !== '' ? 'sku_' . md5($group_product_sku) : 'name_' . md5($product_name));
            $qty_sold = max(0, intval($row['item_qty'] ?? 0));
            if ($qty_sold <= 0) {
                continue;
            }

            // Determine if this row has a valid JOIN to local_product_name
            $has_product_join = trim((string) ($row['product_name'] ?? '')) !== '';

            if ($has_product_join) {
                // Product found in local_product_name: use after-tax list price
                $unit_price = floatval($row['local_product_price_after_tax'] ?? 0);
                if ($unit_price <= 0) {
                    $unit_price = floatval($row['local_product_price'] ?? 0);
                }
                if ($unit_price <= 0) {
                    $unit_price = floatval($row['item_price_after_discount'] ?? 0);
                }
                if ($unit_price <= 0) {
                    $unit_price = floatval($row['item_price_snapshot'] ?? 0);
                }
            } else {
                // No product JOIN (product deleted or id mismatch): get price from metadata or item columns
                $unit_price = 0;
                if (!empty($item_meta) && is_array($item_meta)) {
                    $unit_price = floatval(
                        $item_meta['unit_price_after_tax']
                        ?? $item_meta['price_after_tax']
                        ?? $item_meta['unit_price_effective']
                        ?? $item_meta['unit_price_input_raw']
                        ?? $item_meta['price']
                        ?? 0
                    );
                }
                if ($unit_price <= 0) {
                    $unit_price = floatval($row['item_price_after_discount'] ?? 0);
                }
                if ($unit_price <= 0) {
                    // Calculate from snapshot + tax
                    $price_snapshot = floatval($row['item_price_snapshot'] ?? 0);
                    $tax_amount = floatval($row['item_tax_amount'] ?? 0);
                    $unit_price = $price_snapshot + $tax_amount;
                }
            }

            if (!isset($products[$product_key])) {
                $products[$product_key] = [
                    'product_id' => $group_product_id > 0 ? $group_product_id : intval($row['local_product_name_id'] ?? 0),
                    'wp_product_id' => intval($row['group_wp_product_id'] ?? $row['wp_product_id'] ?? 0),
                    'local_stock_qty' => max(0, intval($row['group_local_stock_qty'] ?? $row['local_product_quantity_no_tracking'] ?? 0)),
                    'product_sku' => sanitize_text_field($row['group_product_sku'] ?? $row['product_sku'] ?? ''),
                    'product_name' => $product_name,
                    'barcode_main' => sanitize_text_field($row['group_barcode_main'] ?? $row['barcode_main'] ?? ''),
                    'qty_sold' => 0,
                    'revenue' => 0.0,
                    'beginning_inventory' => 0,
                    'ending_inventory' => 0,
                ];
            } else {
                $existing_name = (string) ($products[$product_key]['product_name'] ?? '');
                $existing_is_placeholder = (bool) preg_match('/^Sản phẩm #\d+$/', $existing_name);
                $current_is_placeholder = (bool) preg_match('/^Sản phẩm #\d+$/', $product_name);

                if ($existing_is_placeholder && !$current_is_placeholder) {
                    $products[$product_key]['product_name'] = $product_name;
                }

                if (empty($products[$product_key]['barcode_main']) && !empty($row['group_barcode_main'])) {
                    $products[$product_key]['barcode_main'] = sanitize_text_field($row['group_barcode_main']);
                } elseif (empty($products[$product_key]['barcode_main']) && !empty($row['barcode_main'])) {
                    $products[$product_key]['barcode_main'] = sanitize_text_field($row['barcode_main']);
                }

                if (empty($products[$product_key]['product_sku']) && !empty($row['group_product_sku'])) {
                    $products[$product_key]['product_sku'] = sanitize_text_field($row['group_product_sku']);
                } elseif (empty($products[$product_key]['product_sku']) && !empty($row['product_sku'])) {
                    $products[$product_key]['product_sku'] = sanitize_text_field($row['product_sku']);
                }

                if (empty($products[$product_key]['local_stock_qty']) && !empty($row['group_local_stock_qty'])) {
                    $products[$product_key]['local_stock_qty'] = max(0, intval($row['group_local_stock_qty']));
                } elseif (empty($products[$product_key]['local_stock_qty']) && !empty($row['local_product_quantity_no_tracking'])) {
                    $products[$product_key]['local_stock_qty'] = max(0, intval($row['local_product_quantity_no_tracking']));
                }
            }

            $products[$product_key]['qty_sold'] += $qty_sold;
            $products[$product_key]['revenue'] += floatval($unit_price * $qty_sold);
        }
        
        // Ensure all products have inventory fields set for proper display
        foreach ($products as &$p) {
            if (!isset($p['beginning_inventory']) || $p['beginning_inventory'] === null) {
                $p['beginning_inventory'] = 0;
            }
            if (!isset($p['ending_inventory']) || $p['ending_inventory'] === null) {
                $p['ending_inventory'] = 0;
            }
            // Ensure revenue is a float
            $p['revenue'] = floatval($p['revenue'] ?? 0);
        }
        unset($p);

        // Trừ số lượng & doanh thu hoàn hàng khỏi qty_sold/revenue (chỉ áp dụng cho hàng bán, không áp cho hàng tặng)
        if (!$only_gift) {
            $return_map = self::get_dashboard_return_items_by_product($start, $end);
            foreach ($return_map as $key => $ret) {
                if (isset($products[$key])) {
                    $products[$key]['qty_sold'] = max(0, $products[$key]['qty_sold'] - $ret['qty']);
                    $products[$key]['revenue']  = max(0.0, $products[$key]['revenue']  - $ret['revenue']);
                }
            }
        }

        // Get WooCommerce stock data for inventory tracking
        $products = array_values($products);

        // Collect WP product IDs directly from local_product_name.local_product_id
        // and also collect SKUs for products where local_product_id is not set
        $direct_wp_ids = [];
        $skus_to_lookup = [];
        foreach ($products as $p) {
            $wp_id = intval($p['wp_product_id'] ?? 0);
            if ($wp_id > 0) {
                $direct_wp_ids[] = $wp_id;
            } else {
                $sku = trim((string) ($p['product_sku'] ?? ''));
                if ($sku !== '') {
                    $skus_to_lookup[] = $sku;
                }
            }
        }

        // Batch fetch _stock for all known WP IDs via SKU lookup fallback
        $sku_to_wp_id = [];
        if (!empty($skus_to_lookup)) {
            $placeholders = implode(',', array_fill(0, count($skus_to_lookup), '%s'));
            $sku_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT p.ID, pm.meta_value AS sku
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_sku'
                     WHERE p.post_type IN ('product','product_variation')
                       AND p.post_status != 'trash'
                       AND pm.meta_value IN ($placeholders)",
                    $skus_to_lookup
                ),
                ARRAY_A
            );
            foreach ($sku_rows as $sr) {
                $sku_to_wp_id[trim((string) $sr['sku'])] = intval($sr['ID']);
            }
        }

        // Batch fetch _stock for all WP IDs at once
        $all_wp_ids = array_unique(array_merge($direct_wp_ids, array_values($sku_to_wp_id)));
        $wp_id_to_stock = [];
        if (!empty($all_wp_ids)) {
            $id_placeholders = implode(',', array_fill(0, count($all_wp_ids), '%d'));
            $stock_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT post_id, meta_value AS stock
                     FROM {$wpdb->postmeta}
                     WHERE meta_key = '_stock'
                       AND post_id IN ($id_placeholders)",
                    $all_wp_ids
                ),
                ARRAY_A
            );
            foreach ($stock_rows as $sr) {
                $wp_id_to_stock[intval($sr['post_id'])] = max(0, intval($sr['stock']));
            }
        }

        $can_use_pos_stock_helper = class_exists('TGS_POS_Ajax_Product') && method_exists('TGS_POS_Ajax_Product', 'get_current_stock');

        foreach ($products as &$product) {
            // Prefer direct WP product ID from local_product_name table
            $wp_product_id = intval($product['wp_product_id'] ?? 0);
            if ($wp_product_id <= 0) {
                $sku = trim((string) ($product['product_sku'] ?? ''));
                $wp_product_id = $sku !== '' ? ($sku_to_wp_id[$sku] ?? 0) : 0;
            }

            if ($wp_product_id > 0 && isset($wp_id_to_stock[$wp_product_id])) {
                $ending_stock = $wp_id_to_stock[$wp_product_id];
                $product['ending_inventory'] = $ending_stock;
                $product['beginning_inventory'] = $ending_stock + intval($product['qty_sold']);
            } elseif ($can_use_pos_stock_helper && intval($product['product_id'] ?? 0) > 0) {
                // Use POS stock calculation for tracking products / child-SKU (HSD) products
                $ending_stock = max(0, intval(TGS_POS_Ajax_Product::get_current_stock(intval($product['product_id']))));
                $product['ending_inventory'] = $ending_stock;
                $product['beginning_inventory'] = $ending_stock + intval($product['qty_sold']);
            } else {
                // Fallback to local POS stock when Woo stock is unavailable or cannot be mapped
                $local_stock = max(0, intval($product['local_stock_qty'] ?? 0));
                $product['ending_inventory'] = $local_stock;
                $product['beginning_inventory'] = $local_stock + intval($product['qty_sold']);
            }
        }
        unset($product);

        // Sort by qty_sold descending
        usort($products, static function ($left, $right) {
            if (intval($left['qty_sold']) === intval($right['qty_sold'])) {
                if (floatval($left['revenue']) === floatval($right['revenue'])) {
                    return strcmp((string) $left['product_name'], (string) $right['product_name']);
                }

                return floatval($right['revenue']) <=> floatval($left['revenue']);
            }

            return intval($right['qty_sold']) <=> intval($left['qty_sold']);
        });

        // Return all products (not just top 10)
        return $products;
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

    /**
     * Tổng tiền hoàn hàng (PHH) từ POS trong khoảng thời gian.
     *
     * Tính dựa trên item nguồn (source sale item) để lấy giá incl-tax chính xác.
     * COALESCE: (src.price + src.tax/qty) × ret.qty → fallback ret.price × ret.qty
     */
    private static function get_dashboard_return_total($start, $end)
    {
        global $wpdb;
        $ledger_table = $wpdb->prefix . 'local_ledger';
        $item_table   = $wpdb->prefix . 'local_ledger_item';
        $type_return  = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
        $source_pos   = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;

        $total = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(SUM(
                 COALESCE(
                     (src.price + src.local_ledger_item_tax_amount / GREATEST(NULLIF(src.quantity, 0), 1))
                     * ret.quantity,
                     ret.price * ret.quantity
                 )
             ), 0)
             FROM {$ledger_table} phh
             INNER JOIN {$item_table} ret
                 ON ret.local_ledger_id = phh.local_ledger_id
                AND (ret.is_deleted = 0 OR ret.is_deleted IS NULL)
             LEFT JOIN {$item_table} src
                 ON src.local_ledger_item_id = CAST(
                        JSON_UNQUOTE(JSON_EXTRACT(ret.local_ledger_item_meta, '$.source_ledger_item_id'))
                        AS UNSIGNED)
                AND (src.is_deleted = 0 OR src.is_deleted IS NULL)
             WHERE phh.local_ledger_type = %d
               AND phh.local_ledger_source = %d
               AND (phh.is_deleted = 0 OR phh.is_deleted IS NULL)
               AND phh.created_at >= %s
               AND phh.created_at < %s",
            $type_return, $source_pos, $start, $end
        ));

        return floatval($total);
    }

    /**
     * Map product_key => ['qty' => int, 'revenue' => float] cho các mặt hàng đã hoàn trong kỳ.
     * Dùng để trừ khỏi qty_sold và revenue trong bảng thống kê sản phẩm.
     */
    private static function get_dashboard_return_items_by_product($start, $end)
    {
        global $wpdb;
        $ledger_table  = $wpdb->prefix . 'local_ledger';
        $item_table    = $wpdb->prefix . 'local_ledger_item';
        $product_table = $wpdb->prefix . 'local_product_name';
        $type_return   = defined('TGS_LEDGER_TYPE_CUSTOMER_RETURN') ? TGS_LEDGER_TYPE_CUSTOMER_RETURN : 11;
        $source_pos    = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $item_qty_expr = self::get_dashboard_item_qty_expression($item_table);

        $has_parent_sku_col = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'local_product_parent_sku'",
            $product_table
        ));

        if ($has_parent_sku_col) {
            $group_id_sql    = "COALESCE(parent_pn.local_product_name_id, pn.local_product_name_id)";
            $parent_join_sql = "LEFT JOIN $product_table parent_pn
                                   ON pn.local_product_parent_sku IS NOT NULL
                                  AND pn.local_product_parent_sku != ''
                                  AND parent_pn.local_product_sku = pn.local_product_parent_sku
                                  AND (parent_pn.local_product_parent_sku IS NULL OR parent_pn.local_product_parent_sku = '')
                                  AND (parent_pn.is_deleted = 0 OR parent_pn.is_deleted IS NULL)";
        } else {
            $group_id_sql    = "pn.local_product_name_id";
            $parent_join_sql = '';
        }

        $sql = "SELECT
                    $group_id_sql AS group_product_id,
                    li.local_product_name_id,
                    SUM($item_qty_expr) AS return_qty,
                    AVG(
                        COALESCE(
                            src_item.price + src_item.local_ledger_item_tax_amount / GREATEST(NULLIF(src_item.quantity, 0), 1),
                            li.price
                        )
                    ) AS item_price
                FROM $ledger_table l
                INNER JOIN $item_table li ON li.local_ledger_id = l.local_ledger_id
                    AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                LEFT JOIN $item_table src_item
                    ON src_item.local_ledger_item_id = CAST(
                           JSON_UNQUOTE(JSON_EXTRACT(li.local_ledger_item_meta, '$.source_ledger_item_id'))
                           AS UNSIGNED)
                   AND (src_item.is_deleted = 0 OR src_item.is_deleted IS NULL)
                LEFT JOIN $product_table pn ON li.local_product_name_id = pn.local_product_name_id
                $parent_join_sql
                WHERE l.local_ledger_type = %d
                  AND l.local_ledger_source = %d
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                  AND l.created_at >= %s
                  AND l.created_at < %s
                GROUP BY group_product_id, li.local_product_name_id";

        $rows = $wpdb->get_results($wpdb->prepare($sql, [$type_return, $source_pos, $start, $end]), ARRAY_A);

        $map = [];
        foreach ($rows as $row) {
            $gid = intval($row['group_product_id'] ?? 0) ?: intval($row['local_product_name_id'] ?? 0);
            if ($gid <= 0) {
                continue;
            }
            $key = 'product_' . $gid;
            $qty = max(0, intval($row['return_qty'] ?? 0));
            if (!isset($map[$key])) {
                $map[$key] = ['qty' => 0, 'revenue' => 0.0];
            }
            $map[$key]['qty']     += $qty;
            $map[$key]['revenue'] += floatval($row['item_price'] ?? 0) * $qty;
        }

        return $map;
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
        $data = [];

        foreach ($rows as $row) {
            $data[] = self::format_list_order_row($row, $status_map);
        }

        if ($search !== '' && !empty($data)) {
            self::hydrate_list_order_searchable_lot_codes($data);
        }

        $customer_options = [];
        $cashier_options = [];
        foreach ($data as $item) {
            if (!empty($item['customer_name']) && $item['customer_name'] !== 'Khách lẻ') {
                $customer_options[$item['customer_name']] = $item['customer_name'];
            }
            if (!empty($item['cashier_name'])) {
                $cashier_options[$item['cashier_name']] = $item['cashier_name'];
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

        $has_local_item_qty_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table_li LIKE %s",
            'local_ledger_item_qty'
        )) === 'local_ledger_item_qty';
        $has_quantity_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM $item_table_li LIKE %s",
            'quantity'
        )) === 'quantity';

        if ($has_local_item_qty_column && $has_quantity_column) {
            $item_qty_expression = 'COALESCE(li.local_ledger_item_qty, li.quantity)';
        } elseif ($has_local_item_qty_column) {
            $item_qty_expression = 'li.local_ledger_item_qty';
        } elseif ($has_quantity_column) {
            $item_qty_expression = 'li.quantity';
        } else {
            $item_qty_expression = '1';
        }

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

        $date_range = self::get_list_order_date_range(
            $filters['date_filter'] ?? 'all',
            $filters['start_date'] ?? '',
            $filters['end_date'] ?? ''
        );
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
        $sql = "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                       l.local_ledger_note, l.user_id,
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

        $item_qty_expression = self::get_dashboard_item_qty_expression($item_table_li);
        $type_sale_order = defined('TGS_LEDGER_TYPE_SALE_ORDER') ? TGS_LEDGER_TYPE_SALE_ORDER : 10;
        $source_pos = defined('TGS_LEDGER_SOURCE_POS') ? TGS_LEDGER_SOURCE_POS : 1;
        $id_placeholders = implode(', ', array_fill(0, count($order_ids), '%d'));
        $item_ledger_id_expression = self::get_list_order_item_ledger_id_expression('l', $ledger_table, $item_table_li);

        $sql = "SELECT l.local_ledger_id, l.local_ledger_code, l.local_ledger_status, l.local_ledger_total_amount, l.created_at, l.updated_at,
                       l.local_ledger_note, l.user_id,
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
        return "COALESCE(
            (
                SELECT child_l.local_ledger_id
                FROM $ledger_table child_l
                WHERE child_l.local_ledger_parent_id = $parent_alias.local_ledger_id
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

    private static function get_list_order_date_range($filter, $start_input = '', $end_input = '')
    {
        $filter = trim((string) $filter);
        if ($filter === '' || $filter === 'all') {
            return ['start' => null, 'end' => null];
        }

        if ($filter === 'custom') {
            $start = self::parse_list_order_date_input($start_input);
            $end = self::parse_list_order_date_input($end_input);

            if (!$start && !$end) {
                return ['start' => null, 'end' => null];
            }
            if (!$start) {
                $start = $end;
            }
            if (!$end) {
                $end = $start;
            }

            if ($end < $start) {
                $swap = $start;
                $start = $end;
                $end = $swap;
            }

            return [
                'start' => date('Y-m-d H:i:s', $start),
                'end' => date('Y-m-d H:i:s', $end + DAY_IN_SECONDS),
            ];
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

        return ['start' => null, 'end' => null];
    }

    private static function parse_list_order_date_input($value)
    {
        $value = trim((string) $value);
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $timestamp = strtotime($value . ' 00:00:00');
        if ($timestamp === false) {
            return null;
        }

        return $timestamp;
    }

    private static function format_list_order_row($row, $status_map)
    {
        $status = intval($row['local_ledger_status']);
        $printed = false;
        $discount = 0;
        $points_used = 0;
        $loyalty_points_earned = 0;
        $payment_method = 'cash';
        $payment_method_label = self::get_payment_method_label($payment_method);
        $payment_receipts = [];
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
                $payment_snapshot = self::get_payment_snapshot_from_meta($meta, 'cash');
                $payment_method = $payment_snapshot['payment_method'];
                $payment_method_label = $payment_snapshot['payment_method_label'];
                $payment_receipts = $payment_snapshot['payment_receipts'];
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

        $customer_name = sanitize_text_field($row['local_ledger_person_name'] ?? '');
        if ($customer_name === '') {
            $customer_name = 'Khách lẻ';
        }

        $cashier_name = sanitize_text_field($row['cashier_display_name'] ?? '');
        if ($cashier_name === '') {
            $cashier_name = sanitize_text_field($row['cashier_user_login'] ?? '');
        }

        return [
            'id' => intval($row['local_ledger_id']),
            'code' => $row['local_ledger_code'],
            'status' => $status_map[$status] ?? ('Trạng thái #' . $status),
            'total' => floatval($row['local_ledger_total_amount']),
            'item_count' => intval($row['item_count']),
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
            'printed' => $printed ? 1 : 0,
            'customer_name' => $customer_name,
            'customer_phone' => sanitize_text_field($row['local_ledger_person_phone'] ?? ''),
            'user_login' => sanitize_text_field($row['customer_user_login'] ?? ''),
            'customer_type' => !empty($row['user_wp_id']) ? 'member' : 'guest',
            'cashier_name' => $cashier_name,
            'payment_method' => $payment_method,
            'payment_method_label' => $payment_method_label,
            'discount' => $discount,
            'points_used' => $points_used,
            'loyalty_points_earned' => $loyalty_points_earned,
            'has_promotions' => !empty($promotion_names) ? 1 : 0,
            'promotions_count' => count($promotion_names),
            'promotion_names' => $promotion_names,
            'has_gifts' => (!empty($selected_rewards) || !empty($issued_vouchers)) ? 1 : 0,
            'gift_count' => count($selected_rewards) + count($issued_vouchers),
            'is_split_payment' => $is_split_payment ? 1 : 0,
        ];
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

        if (!self::matches_list_order_date_filter(
            $order['created_at'] ?? '',
            $filters['date_filter'] ?? 'all',
            $filters['start_date'] ?? '',
            $filters['end_date'] ?? ''
        )) {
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

        if (!self::matches_list_order_text_filter($order['code'] ?? '', $filters['column_code'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter($order['customer_name'] ?? '', $filters['column_customer'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter(implode(' ', array_filter([
            (string) ($order['customer_phone'] ?? ''),
            (string) ($order['user_login'] ?? ''),
        ])), $filters['column_phone'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter($order['cashier_name'] ?? '', $filters['column_cashier'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter(implode(' ', array_filter([
            (string) ($order['payment_method_label'] ?? ''),
            (string) ($order['payment_method'] ?? ''),
        ])), $filters['column_payment'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter(implode(' ', array_filter([
            (string) ($order['status'] ?? ''),
            intval($order['printed'] ?? 0) === 1 ? 'Đã in' : 'Chưa in',
        ])), $filters['column_status'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter(number_format(floatval($order['total'] ?? 0), 0, '.', ','), $filters['column_total'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter((string) intval($order['item_count'] ?? 0), $filters['column_items'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter(implode(' ', array_filter([
            (string) ($order['created_at'] ?? ''),
            function_exists('date_i18n') && !empty($order['created_at']) ? date_i18n('d/m/Y H:i', strtotime((string) $order['created_at'])) : '',
        ])), $filters['column_created'] ?? '')) {
            return false;
        }
        if (!self::matches_list_order_text_filter(implode(' ', array_filter([
            (string) ($order['updated_at'] ?? ''),
            function_exists('date_i18n') && !empty($order['updated_at']) ? date_i18n('d/m/Y H:i', strtotime((string) $order['updated_at'])) : '',
        ])), $filters['column_updated'] ?? '')) {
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

        return true;
    }

    private static function matches_list_order_text_filter($value, $filter)
    {
        $filter = mb_strtolower(trim((string) $filter));
        if ($filter === '') {
            return true;
        }

        $haystack = mb_strtolower(trim((string) $value));
        return mb_strpos($haystack, $filter) !== false;
    }

    private static function matches_list_order_date_filter($created_at, $filter, $start_input = '', $end_input = '')
    {
        $filter = trim((string) $filter);
        if ($filter === '' || $filter === 'all') {
            return true;
        }

        $timestamp = strtotime((string) $created_at);
        if (!$timestamp) {
            return false;
        }

        if ($filter === 'custom') {
            $order_day = strtotime(date('Y-m-d 00:00:00', $timestamp));
            $start = self::parse_list_order_date_input($start_input);
            $end = self::parse_list_order_date_input($end_input);

            if (!$start && !$end) {
                return true;
            }
            if (!$start) {
                $start = $end;
            }
            if (!$end) {
                $end = $start;
            }
            if ($end < $start) {
                $swap = $start;
                $start = $end;
                $end = $swap;
            }

            return $order_day >= $start && $order_day <= $end;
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
            "SELECT l.*, p.local_ledger_person_name, p.local_ledger_person_phone, p.user_wp_id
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
            "SELECT li.*, pn.local_product_name AS product_name, pn.local_product_barcode_main AS barcode_main,
                    pn.local_product_sku AS product_sku,
                    pn.local_product_tax AS tax, pn.local_product_price, pn.local_product_price_after_tax
             FROM $item_table li
             LEFT JOIN $product_table pn ON li.local_product_name_id = pn.local_product_name_id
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

            // Lấy giá từ local_ledger_item (giá thực tế của dòng hàng trong phiếu)
            // price = đơn giá trước thuế (cột price trong local_ledger_item)
            $price_before_tax = floatval($item['price'] ?? 0);
            // Lấy tax% từ local_ledger_item, fallback về local_product_tax nếu cột chưa có
            $tax = floatval($item['local_ledger_item_tax_percent'] ?? $item['tax'] ?? 0);
            // Tính đơn giá sau thuế từ giá trước thuế thực tế
            $price_with_tax = round($price_before_tax * (1 + $tax / 100));
            // Chiết khấu của dòng hàng
            $discount_pct = floatval($item['local_ledger_item_discount'] ?? 0);
            $discount_after_tax = floatval($item['local_ledger_item_discount_after_tax'] ?? $discount_pct);
            $discount_amount_after_tax = floatval($item['local_ledger_item_discount_amount_after_tax'] ?? 0);

            // Phân loại quà tặng theo cột local_ledger_item_gift_type (1 = quà KM)
            $is_gift = intval($item['local_ledger_item_gift_type'] ?? 0) === 1;
            $item_note = $item['local_ledger_item_note'] ?? '';

            $item_qty = intval($item['local_ledger_item_qty'] ?? $item['quantity'] ?? 1);

            if ($is_gift) {
                // Thêm vào gift_products
                $gift_products[] = [
                    'productName' => $item['product_name'] ?? $item['local_product_name'] ?? 'Sản phẩm tặng',
                    'productId' => $item['local_product_name_id'] ?? 0,
                    'quantity' => $item_qty,
                    'lotDetails' => $lot_details,
                    'note' => $item_note,
                ];
            } else {
                // Sản phẩm thường
                $result_items[] = [
                    'name' => $item['product_name'] ?? $item['local_product_name'] ?? 'Sản phẩm',
                    'qty' => $item_qty,
                    'price' => $price_with_tax,          // Đơn giá sau thuế (tính từ price thực tế trong ledger)
                    'price_before_tax' => $price_before_tax, // Đơn giá trước thuế thực tế
                    'tax' => $tax,
                    'htsoft_discount' => $discount_after_tax > 0 ? $discount_after_tax : null, // CK% cho hiển thị bill
                    'discount' => $discount_pct,
                    'discount_after_tax' => $discount_after_tax,
                    'discount_amount_after_tax' => $discount_amount_after_tax,
                    'barcode_main' => $item['barcode_main'] ?? '',
                    'lot_barcodes' => $lot_barcodes,
                    'lot_details' => $lot_details,
                    'sku' => $item_meta['sku'] ?? ($item['product_sku'] ?? ''),
                    'unit' => $item_meta['unit'] ?? '',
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
                    $loyalty_points_earned = intval($meta_data['points_earned'] ?? $loyalty_points_earned);
                    $loyalty_points_after = floatval($meta_data['loyalty_points_after'] ?? 0);
                    $payment_snapshot = self::get_payment_snapshot_from_meta($meta_data, 'cash');
                    $payment_method = $payment_snapshot['payment_method'];
                    $payment_method_label = $payment_snapshot['payment_method_label'];
                    $payment_receipts = $payment_snapshot['payment_receipts'];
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

        wp_send_json_success([
            'id' => $order_id,
            'code' => $order->local_ledger_code ?? '',
            'customer_name' => $order->local_ledger_person_name ?? 'Khách lẻ',
            'customer_phone' => $order->local_ledger_person_phone ?? '',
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

        // Chỉ cho phép người có quyền quản lý (có thể điều chỉnh)
        if (!current_user_can('manage_options') && !current_user_can('edit_posts')) {
            wp_send_json_error(['message' => 'Bạn không có quyền thực hiện thao tác này'], 403);
        }

        $store_phone = sanitize_text_field($_POST['store_phone'] ?? '');
        $store_website = sanitize_text_field($_POST['store_website'] ?? '');
        $store_hours = sanitize_text_field($_POST['store_hours'] ?? '');
        $store_logo = esc_url_raw($_POST['store_logo'] ?? '');
        $theme_color = sanitize_hex_color($_POST['theme_color'] ?? '') ?: '#2B5BA8';
        $bank_id = sanitize_text_field($_POST['bank_id'] ?? '');
        $bank_account_no = sanitize_text_field($_POST['bank_account_no'] ?? '');
        $bank_account_name = sanitize_text_field($_POST['bank_account_name'] ?? '');

        // Handle selected categories
        $selected_categories_json = $_POST['selected_categories'] ?? '[]';
        $selected_categories = json_decode(stripslashes($selected_categories_json), true);
        if (!is_array($selected_categories)) {
            $selected_categories = [];
        }
        // Sanitize each category path
        $selected_categories = array_map('sanitize_text_field', $selected_categories);

        update_option('tgs_shop_phone', $store_phone);
        update_option('tgs_shop_website', $store_website);
        update_option('tgs_shop_hours', $store_hours);
        update_option('tgs_shop_logo', $store_logo);
        update_option('tgs_pos_theme_color', $theme_color);
        update_option('tgs_bank_id', $bank_id);
        update_option('tgs_bank_account_no', $bank_account_no);
        update_option('tgs_bank_account_name', $bank_account_name);
        update_option('tgs_pos_selected_categories', $selected_categories);

        wp_send_json_success([
            'message' => 'Đã lưu cấu hình thành công',
            'theme_color' => $theme_color,
            'store_phone' => $store_phone,
            'store_website' => $store_website,
            'store_hours' => $store_hours,
            'store_logo' => $store_logo,
            'bank_id' => $bank_id,
            'bank_account_no' => $bank_account_no,
            'bank_account_name' => $bank_account_name,
            'selected_categories' => $selected_categories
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

    private static function create_woocommerce_order($data)
    {
        try {
            // [TGS] Filter tắt email "New Order" cho đơn POS đã được chuyển vào
            // Tmdpos_Init::__construct() để chạy mọi request (kể cả TTCK webhook).
            // Xem: include/class-tmdpos-init.php

            $order = wc_create_order(['status' => 'pending', 'created_via' => 'tgs_pos']);

            if (is_wp_error($order)) {
                return $order;
            }

            // Add products
            foreach ($data['products_data'] as $product_data) {
                $wc_product_id = self::get_or_create_wc_product($product_data);

                if (is_wp_error($wc_product_id)) {
                    continue; // Skip if product creation fails
                }

                $product = wc_get_product($wc_product_id);
                if (!$product) {
                    continue;
                }

                // Calculate item total with tax
                // tax is percentage (%), need to convert to amount
                $item_subtotal = $product_data['price'] * $product_data['quantity'];
                $tax_percent = $product_data['tax_percent']
                    ?? $product_data['local_ledger_item_tax_percent']
                    ?? $product_data['tax']
                    ?? 0;
                $tax_rate = floatval($tax_percent) / 100;
                $item_tax = $item_subtotal * $tax_rate;
                $item_total = $item_subtotal + $item_tax;

                $order->add_product($product, $product_data['quantity'], [
                    'subtotal' => $item_subtotal,
                    'total' => $item_total,
                ]);
            }

            // Set billing details
            $order->set_billing_first_name($data['customer_name'] ?? '');
            $order->set_billing_phone($data['customer_phone'] ?? '');
            $order->set_billing_email($data['customer_email'] ?? '');
            $order->set_billing_address_1($data['customer_address'] ?? '');

            // Set payment method
            $order->set_payment_method($data['payment_method']);
            $order->set_payment_method_title(self::get_gateway_title($data['payment_method']));

            // Add POS meta
            $order->update_meta_data('_pos_receipt_no', $data['receipt_no'] ?? '');
            $order->update_meta_data('_pos_order', 'yes');

            $order->calculate_totals();

            // Keep QR amount aligned with POS total (VAT-inclusive) when Woo rounding/mapping differs.
            $expected_total = isset($data['total']) ? floatval($data['total']) : 0;
            if ($expected_total > 0 && abs((float) $order->get_total() - $expected_total) > 0.01) {
                $order->set_total($expected_total);
            }

            $order->save();

            return $order->get_id();
        } catch (Exception $e) {
            return new WP_Error('wc_order_error', $e->getMessage());
        }
    }

    /**
     * Get or create WC product from TGS product data
     *
     * @param array $product_data Product data
     * @return int|WP_Error Product ID or error
     */
    private static function get_or_create_wc_product($product_data)
    {
        global $wpdb;

        // Try to find existing WC product linked to TGS product
        $wc_product_id = $wpdb->get_var($wpdb->prepare(
            "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_tgs_product_id' AND meta_value = %d LIMIT 1",
            $product_data['product_id']
        ));

        if ($wc_product_id) {
            return intval($wc_product_id);
        }

        // Create new virtual product
        try {
            $product = new WC_Product_Simple();
            $product->set_name($product_data['product_name'] ?? 'POS Product');
            $product->set_regular_price($product_data['price'] ?? 0);
            $product->set_virtual(true);
            $product->set_catalog_visibility('hidden');
            $product->set_status('private'); // Don't show in shop
            $product->save();

            update_post_meta($product->get_id(), '_tgs_product_id', $product_data['product_id']);

            return $product->get_id();
        } catch (Exception $e) {
            return new WP_Error('product_create_error', $e->getMessage());
        }
    }

    /**
     * Get payment gateway title
     *
     * @param string $gateway_id Gateway ID
     * @return string Gateway title
     */
    private static function get_gateway_title($gateway_id)
    {
        if (!function_exists('WC')) {
            return $gateway_id;
        }

        $payment_gateways = WC()->payment_gateways->payment_gateways();
        return isset($payment_gateways[$gateway_id]) ? $payment_gateways[$gateway_id]->title : $gateway_id;
    }

    /**
     * Generate QR code for WooCommerce order using TTCK gateway
     *
     * @param int $order_id WC Order ID
     * @param string $gateway_id Gateway ID
     * @return array QR data
     */
    private static function get_qr_code_for_order($order_id, $gateway_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return [];
        }

        $payment_gateways = WC()->payment_gateways->payment_gateways();
        if (!isset($payment_gateways[$gateway_id])) {
            return [];
        }

        $gateway = $payment_gateways[$gateway_id];

        // Get TTCK plugin settings
        if (!class_exists('TTCKPayment')) {
            return [];
        }

        $plugin_settings = TTCKPayment::get_settings();
        $bank_id = str_replace('ttck_up_', '', $gateway_id);
        $account_details = isset($plugin_settings['bank_transfer_accounts'][$bank_id]) ? $plugin_settings['bank_transfer_accounts'][$bank_id] : [];

        if (empty($account_details)) {
            return [];
        }

        // Get first account
        $account = $account_details[0];

        // Get BIN for VietQR
        $bin_list = array_flip(TTCKPayment::get_list_bin());
        $bin = isset($bin_list[$bank_id]) ? $bin_list[$bank_id] : $bank_id;

        // Build account fields for QR generation
        $transaction_prefix = isset($plugin_settings['bank_transfer']['transaction_prefix']) ? $plugin_settings['bank_transfer']['transaction_prefix'] : '';
        $content = TTCKPayment::transaction_text($transaction_prefix . $order_id, $plugin_settings);

        $account_fields = [
            'bin' => ['value' => $bin],
            'account_number' => ['value' => $account['account_number']],
            'account_name' => ['value' => $account['account_name']],
            'amount' => ['value' => number_format((float) $order->get_total(), 0, '', '')],
            'content' => ['value' => $content],
        ];

        // Use TTCK's QR generation method
        $qr = $gateway->get_qrcode_vietqr_img_url($account_fields);

        return [
            'qr_url' => isset($qr['img_url']) ? $qr['img_url'] : '',
            'qr_type' => is_numeric($bin) ? 'vietqr' : $bank_id,
            'gateway_info' => [
                'bank_name' => isset($gateway->bank_name) ? $gateway->bank_name : $bank_id,
                'account_number' => $account['account_number'],
                'account_name' => $account['account_name'],
                'amount' => $order->get_total(),
                'content' => $content,
            ],
        ];
    }

    /**
     * Get WooCommerce payment gateways (TTCK) for POS
     */
    public static function get_payment_gateways()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        // Graceful degradation if WooCommerce or TTCK not available
        if (!function_exists('WC') || !class_exists('TTCKPayment')) {
            wp_send_json_success([]);
        }

        $payment_gateways = WC()->payment_gateways->payment_gateways();
        $pos_gateways = [];

        foreach ($payment_gateways as $gateway) {
            // Filter: only TTCK gateways that are enabled
            if (strpos($gateway->id, 'ttck_up_') !== 0 || $gateway->enabled !== 'yes') {
                continue;
            }

            $bank_id = str_replace('ttck_up_', '', $gateway->id);

            $pos_gateways[] = [
                'id' => $gateway->id,
                'bank_id' => $bank_id,
                'title' => $gateway->title,
                'name' => isset($gateway->bank_name) ? $gateway->bank_name : strtoupper($bank_id),
                'icon' => isset($gateway->icon) ? $gateway->icon : '',
            ];
        }

        wp_send_json_success($pos_gateways);
    }

    /**
     * Check WooCommerce order payment status (for auto-check polling)
     */
    public static function check_payment_status()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        $wc_order_id = intval($_POST['wc_order_id'] ?? 0);
        $sale_ledger_id = intval($_POST['sale_ledger_id'] ?? 0);
        $force_commit = !empty($_POST['force_commit']);

        if ($wc_order_id <= 0) {
            wp_send_json_error(['message' => 'Invalid order ID']);
        }

        $order = wc_get_order($wc_order_id);

        if (!$order) {
            wp_send_json_error(['message' => 'Order not found']);
        }

        $order_status = $order->get_status();

        // Get paid status from TTCK settings
        $plugin_settings = TTCKPayment::get_settings();
        $paid_status = str_replace('wc-', '', $plugin_settings['order_status']['order_status_after_paid'] ?? 'completed');
        $is_paid = ($order_status === $paid_status || $order_status === 'processing' || $order_status === 'completed');

        // Nhân viên chủ động xác nhận → coi như đã thanh toán (chịu trách nhiệm thủ công)
        $effective_paid = $is_paid || $force_commit;

        $response = [
            'status' => $order_status,
            'is_paid' => $effective_paid,
            'auto_paid' => $is_paid,
            'manual_confirmed' => $force_commit && !$is_paid,
            'payment_synced' => false,
        ];

        if ($effective_paid) {
            // Nếu nhân viên xác nhận thủ công khi WC chưa nhận biến động → đánh dấu WC order đã thanh toán để
            // các báo cáo/đối soát của TTCK gateway và WooCommerce vẫn nhất quán.
            if ($force_commit && !$is_paid) {
                $order->add_order_note('POS: Nhân viên xác nhận đã thanh toán thủ công (chưa có biến động số dư từ ngân hàng).');
                $order->payment_complete();
                $order_status = $order->get_status();
                $response['status'] = $order_status;
            }

            // Đơn POS hiện đại: chưa có ledger, lúc này mới commit
            $pending_status = get_post_meta($wc_order_id, '_tgs_pos_pending_payload_status', true);
            $pending_payload_raw = get_post_meta($wc_order_id, '_tgs_pos_pending_payload', true);

            if ($sale_ledger_id <= 0 && $pending_status === 'pending' && !empty($pending_payload_raw)) {
                $pending_args = json_decode($pending_payload_raw, true);
                if (!is_array($pending_args)) {
                    wp_send_json_error(['message' => 'Không thể đọc payload đơn POS đã lưu']);
                }

                // Đảm bảo wc_order_id chính xác
                $pending_args['wc_order_id'] = $wc_order_id;
                $pending_args['manual_confirmed'] = $force_commit && !$is_paid;

                $commit_result = self::commit_pos_sale($pending_args);
                if (is_wp_error($commit_result)) {
                    wp_send_json_error(['message' => $commit_result->get_error_message()]);
                }

                update_post_meta($wc_order_id, '_tgs_pos_pending_payload_status', 'committed');
                update_post_meta($wc_order_id, '_tgs_pos_committed_sale_id', intval($commit_result['order_id'] ?? 0));

                $response = array_merge($response, $commit_result);
                $response['payment_synced'] = true;
            } elseif ($sale_ledger_id > 0) {
                // Đơn cũ: ledger đã được tạo từ trước, chỉ cần đồng bộ phiếu thu
                $sync_result = self::sync_pending_online_payment($sale_ledger_id, $wc_order_id);
                if (is_wp_error($sync_result)) {
                    wp_send_json_error(['message' => $sync_result->get_error_message()]);
                }

                $response = array_merge($response, $sync_result);
                $response['payment_synced'] = true;
            } elseif ($pending_status === 'committed') {
                // Đã commit từ lần check trước; trả về sale_id đã lưu để FE dùng tiếp
                $committed_sale_id = intval(get_post_meta($wc_order_id, '_tgs_pos_committed_sale_id', true));
                $response['order_id'] = $committed_sale_id;
                $response['payment_synced'] = true;
            }
        }

        wp_send_json_success($response);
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

            // Multisite-safe: remap gift products to current shop local_product_name.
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

    private static function normalize_promotions_for_local_shop(array $promotions): array
    {
        $normalized = [];
        foreach ($promotions as $promotion) {
            if (!is_array($promotion)) {
                continue;
            }
            $normalized[] = self::normalize_single_promotion_for_local_shop($promotion);
        }
        return $normalized;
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
            $local = $sku !== '' ? self::find_local_product_by_sku($sku) : null;
            if (!$local && !empty($opt['product_id'])) {
                $local = self::find_local_product_by_id(intval($opt['product_id']));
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
            $opt['has_children_hsd'] = !$is_tracking && self::has_local_hsd_children($resolved_sku);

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
        $local = $sku !== '' ? self::find_local_product_by_sku($sku) : null;
        if (!$local) {
            $local = self::find_local_product_by_id(intval($result[$id_field]));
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
        $result[$children_hsd_field] = !$is_tracking && self::has_local_hsd_children($resolved_sku);
        if (!isset($result[$hsd_filter_field])) {
            $result[$hsd_filter_field] = null;
        }

        return $result;
    }

    private static function find_local_product_by_sku(string $sku): ?array
    {
        global $wpdb;

        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        $table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table))) !== $table) {
            return null;
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_product_name_id, local_product_name, local_product_sku, local_product_is_tracking
             FROM {$table}
             WHERE local_product_sku = %s
               AND (is_deleted = 0 OR is_deleted IS NULL)
               AND (local_product_status IS NULL OR local_product_status != 'inactive')
             LIMIT 1",
            $sku
        ));

        if (!$row) {
            return null;
        }

        return [
            'id' => intval($row->local_product_name_id),
            'name' => (string) ($row->local_product_name ?? ''),
            'sku' => (string) ($row->local_product_sku ?? ''),
            'is_tracking' => intval($row->local_product_is_tracking ?? 0),
        ];
    }

    private static function find_local_product_by_id(int $product_id): ?array
    {
        global $wpdb;

        $product_id = intval($product_id);
        if ($product_id <= 0) {
            return null;
        }

        $table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table))) !== $table) {
            return null;
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_product_name_id, local_product_name, local_product_sku, local_product_is_tracking
             FROM {$table}
             WHERE local_product_name_id = %d
               AND (is_deleted = 0 OR is_deleted IS NULL)
               AND (local_product_status IS NULL OR local_product_status != 'inactive')
             LIMIT 1",
            $product_id
        ));

        if (!$row) {
            return null;
        }

        return [
            'id' => intval($row->local_product_name_id),
            'name' => (string) ($row->local_product_name ?? ''),
            'sku' => (string) ($row->local_product_sku ?? ''),
            'is_tracking' => intval($row->local_product_is_tracking ?? 0),
        ];
    }

    private static function has_local_hsd_children(string $sku): bool
    {
        global $wpdb;

        $sku = trim($sku);
        if ($sku === '') {
            return false;
        }

        $table = $wpdb->prefix . 'local_product_name';
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table))) !== $table) {
            return false;
        }

        $hsd_where = "
            local_product_hsd IS NOT NULL
            AND TRIM(CAST(local_product_hsd AS CHAR)) <> ''
            AND local_product_hsd <> '0000-00-00'
            AND local_product_hsd <> '0000-00-00 00:00:00'
        ";

        $has_anchor = (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1
             FROM {$table}
             WHERE local_product_sku = %s
               AND local_product_parent_sku = %s
               AND (is_deleted = 0 OR is_deleted IS NULL)
             LIMIT 1",
            $sku,
            $sku
        ));

        if (!$has_anchor) {
            return false;
        }

        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1
             FROM {$table}
             WHERE local_product_parent_sku = %s
               AND local_product_sku <> %s
               AND (is_deleted = 0 OR is_deleted IS NULL)
               AND {$hsd_where}
             LIMIT 1",
            $sku,
            $sku
        ));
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
