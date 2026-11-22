<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Global_Products')) {
    $tgs_pos_global_products_file = dirname(__DIR__) . '/class-tgs-pos-global-products.php';
    if (file_exists($tgs_pos_global_products_file)) {
        require_once $tgs_pos_global_products_file;
    }
}

if (!class_exists('TGS_POS_Ajax_Policy_Stats')) {
    final class TGS_POS_Ajax_Policy_Stats
    {
        private const GIFT_TYPES = [2, 6];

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

        public static function init()
        {
            add_action('wp_ajax_tgs_pos_get_selling_policies', [__CLASS__, 'get_selling_policies']);
            add_action('wp_ajax_tgs_pos_get_policy_stats', [__CLASS__, 'get_policy_stats']);
            add_action('wp_ajax_tgs_pos_get_policy_orders', [__CLASS__, 'get_policy_orders']);
        }

        public static function get_selling_policies()
        {
            self::bootstrap_requested_blog_context();
            check_ajax_referer('tmd_pos_nonce', 'nonce');

            if (!self::current_user_can_access_pos()) {
                wp_send_json_error(['message' => 'Báº¡n khÃ´ng cÃ³ quyá»n truy cáº­p.'], 403);
            }

            global $wpdb;

            $policy_table = class_exists('TGS_POS_Global_Products')
                ? TGS_POS_Global_Products::policy_table()
                : 'wp_global_selling_policy';
            $store_id = get_current_blog_id();
            $now_ts = time();
            $policy_table_exists = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $policy_table)) === (string) $policy_table;

            if (!$policy_table_exists) {
                wp_send_json_success([
                    'policies' => [],
                    'groups' => [
                        'not_direct' => [],
                        'global' => [],
                        'product_specific' => [],
                    ],
                    'summary' => [
                        'total' => 0,
                        'active' => 0,
                        'stopped' => 0,
                        'store_id' => $store_id,
                        'store_name' => get_bloginfo('name'),
                    ],
                ]);
            }

            $rows_sql = "SELECT selling_policy_id, selling_policy_code, selling_policy_title,
                                selling_policy_type, selling_policy_status, selling_policy_priority,
                                selling_policy_start_date, selling_policy_end_date, created_at,
                                auto_apply, apply_to_blog_ids, apply_to_org_level,
                                apply_to_batch_ids, source_blog_id, user_id
                         FROM {$policy_table}
                         WHERE is_deleted = 0
                         ORDER BY selling_policy_priority ASC, selling_policy_id DESC";
            $rows = $wpdb->get_results($rows_sql, ARRAY_A) ?: [];

            if (!empty($rows)) {
                $policy_ids = array_values(array_filter(array_map(static function ($row) {
                    return intval($row['selling_policy_id'] ?? 0);
                }, $rows)));

                if (!empty($policy_ids)) {
                    $placeholders = implode(',', array_fill(0, count($policy_ids), '%d'));
                    $detail_sql = $wpdb->prepare(
                        "SELECT selling_policy_id, selling_rules, product_skus, selling_policy_meta
                         FROM {$policy_table}
                         WHERE selling_policy_id IN ($placeholders)",
                        ...$policy_ids
                    );
                    $detail_rows = $wpdb->get_results($detail_sql, ARRAY_A) ?: [];
                    $detail_map = [];
                    foreach ($detail_rows as $detail_row) {
                        $detail_map[intval($detail_row['selling_policy_id'] ?? 0)] = $detail_row;
                    }

                    foreach ($rows as &$row) {
                        $policy_id = intval($row['selling_policy_id'] ?? 0);
                        $detail = $detail_map[$policy_id] ?? [];
                        $row['selling_rules'] = $detail['selling_rules'] ?? '[]';
                        $row['product_skus'] = $detail['product_skus'] ?? '[]';
                        $row['selling_policy_meta'] = $detail['selling_policy_meta'] ?? '{}';
                    }
                    unset($row);
                }
            }

            $all_skus = [];
            foreach ($rows as $row) {
                $rules = json_decode((string) ($row['selling_rules'] ?? '[]'), true);
                $all_skus = array_merge($all_skus, self::collect_policy_skus(is_array($rules) ? $rules : []));

                $product_skus = json_decode((string) ($row['product_skus'] ?? '[]'), true);
                if (is_array($product_skus)) {
                    $all_skus = array_merge($all_skus, array_map('strval', $product_skus));
                }
            }

            $product_name_map = self::get_product_name_map(
                array_values(array_unique(array_filter(array_map('strval', $all_skus)))),
                $store_id
            );

            $policies = [];
            $groups = [
                'not_direct' => [],
                'global' => [],
                'product_specific' => [],
            ];
            $active_count = 0;
            $stopped_count = 0;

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
                $meta = self::decode_policy_meta($row['selling_policy_meta'] ?? '{}');
                $detail = self::build_policy_detail_payload(
                    $row,
                    $rules,
                    $meta,
                    $blog_ids,
                    $product_skus,
                    $context,
                    $product_name_map,
                    $now_ts
                );

                if (!$is_global_scope && !$is_direct_for_store) {
                    continue;
                }

                if (empty($detail['is_currently_active'])) {
                    continue;
                }

                $item = [
                    'id' => intval($row['selling_policy_id'] ?? 0),
                    'code' => (string) ($row['selling_policy_code'] ?? ''),
                    'title' => (string) ($row['selling_policy_title'] ?? ''),
                    'type' => intval($row['selling_policy_type'] ?? 0),
                    'type_label' => (string) ($detail['type_label'] ?? self::get_type_label($row['selling_policy_type'] ?? 0)),
                    'priority' => intval($row['selling_policy_priority'] ?? 0),
                    'auto_apply' => intval($row['auto_apply'] ?? 0),
                    'start_date' => intval($row['selling_policy_start_date'] ?? 0),
                    'end_date' => intval($row['selling_policy_end_date'] ?? 0),
                    'created_at' => (string) ($detail['created_at'] ?? ''),
                    'created_by' => (string) ($detail['created_by'] ?? ''),
                    'description' => (string) ($detail['description'] ?? ''),
                    'status' => intval($detail['status'] ?? 0),
                    'status_label' => (string) ($detail['status_label'] ?? ''),
                    'is_stopped' => !empty($detail['is_stopped']) ? 1 : 0,
                    'is_currently_active' => !empty($detail['is_currently_active']) ? 1 : 0,
                    'blog_ids' => $blog_ids,
                    'branch_names' => $detail['branch_names'] ?? [],
                    'product_skus' => $product_skus,
                    'product_count' => intval($context['product_count'] ?? count($product_skus)),
                    'display_sections' => $context['display_sections'] ?? [],
                    'detail_blocks' => $detail['detail_blocks'] ?? [],
                    'detail_tables' => $detail['detail_tables'] ?? [],
                    'sku_summary' => (string) ($context['sku_summary'] ?? ''),
                    'search_text' => (string) ($detail['search_text'] ?? $context['search_text'] ?? ''),
                    'rule_summary' => (string) ($context['rule_summary'] ?? ''),
                    'schedule_summary' => (string) ($detail['schedule_summary'] ?? ''),
                    'flags' => $detail['flags'] ?? [],
                    'min_order_total' => floatval($detail['min_order_total'] ?? 0),
                ];

                $policies[] = $item;
                if (!empty($item['is_stopped'])) {
                    $stopped_count++;
                }
                if (!empty($item['is_currently_active'])) {
                    $active_count++;
                }

                if ($is_product_specific) {
                    $groups['product_specific'][] = $item;
                    continue;
                }

                $groups['global'][] = $item;
            }

            usort($policies, static function ($a, $b) {
                $stopped_compare = intval($a['is_stopped'] ?? 0) <=> intval($b['is_stopped'] ?? 0);
                if ($stopped_compare !== 0) {
                    return $stopped_compare;
                }

                $active_compare = intval($b['is_currently_active'] ?? 0) <=> intval($a['is_currently_active'] ?? 0);
                if ($active_compare !== 0) {
                    return $active_compare;
                }

                $priority_compare = intval($a['priority'] ?? 0) <=> intval($b['priority'] ?? 0);
                if ($priority_compare !== 0) {
                    return $priority_compare;
                }

                return intval($b['id'] ?? 0) <=> intval($a['id'] ?? 0);
            });

            wp_send_json_success([
                'policies' => $policies,
                'groups' => $groups,
                'summary' => [
                    'total' => count($policies),
                    'active' => $active_count,
                    'stopped' => $stopped_count,
                    'store_id' => $store_id,
                    'store_name' => get_bloginfo('name'),
                ],
            ]);
        }
        public static function get_policy_orders()
        {
            self::bootstrap_requested_blog_context();
            check_ajax_referer('tmd_pos_nonce', 'nonce');

            if (!self::current_user_can_access_pos()) {
                wp_send_json_error(['message' => 'Báº¡n khÃ´ng cÃ³ quyá»n truy cáº­p.'], 403);
            }

            global $wpdb;

            $policy_id = intval(wp_unslash($_REQUEST['policy_id'] ?? 0));
            if ($policy_id <= 0) {
                wp_send_json_error(['message' => 'Thiáº¿u policy_id']);
                return;
            }

            $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
            $date_range = self::get_date_range_from_request($timezone);

            $ledger_table = $wpdb->prefix . 'local_ledger';

            if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger_table))) {
                wp_send_json_success([
                    'policy_id' => $policy_id,
                    'date_range' => $date_range,
                    'summary' => [
                        'total_orders' => 0,
                        'total_revenue' => 0,
                        'total_gifts' => 0,
                        'total_gift_value' => 0,
                        'total_discount' => 0,
                    ],
                    'orders' => [],
                ]);
                return;
            }

            $stats = self::build_policy_stats($ledger_table, [$policy_id], $date_range['start'], $date_range['end']);
            $row = $stats[$policy_id] ?? self::empty_policy_stats();

            wp_send_json_success([
                'policy_id' => $policy_id,
                'date_range' => $date_range,
                'summary' => [
                    'total_orders' => $row['order_count'],
                    'total_revenue' => $row['total_revenue'],
                    'total_gifts' => $row['total_gifts'],
                    'total_gift_value' => $row['total_gift_value'],
                    'total_discount' => $row['total_discount'],
                ],
                'orders' => $row['orders'],
            ]);
        }

        public static function get_policy_stats()
        {
            self::bootstrap_requested_blog_context();
            check_ajax_referer('tmd_pos_nonce', 'nonce');

            if (!self::current_user_can_access_pos()) {
                wp_send_json_error(['message' => 'Báº¡n khÃ´ng cÃ³ quyá»n truy cáº­p.'], 403);
            }

            global $wpdb;

            $current_blog_id = get_current_blog_id();
            $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
            $date_range = self::get_date_range_from_request($timezone);

            $search = sanitize_text_field(wp_unslash($_REQUEST['search'] ?? ''));
            $type = sanitize_text_field(wp_unslash($_REQUEST['policy_type'] ?? ''));
            $status = sanitize_text_field(wp_unslash($_REQUEST['status'] ?? ''));

            $policy_table = class_exists('TGS_POS_Global_Products')
                ? TGS_POS_Global_Products::policy_table()
                : 'wp_global_selling_policy';
            $ledger_table = $wpdb->prefix . 'local_ledger';

            $policy_exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $policy_table));
            $ledger_exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $ledger_table));

            if (!$policy_exists || !$ledger_exists) {
                wp_send_json_success([
                    'date_range' => $date_range,
                    'current_blog' => [
                        'id' => $current_blog_id,
                        'name' => get_bloginfo('name'),
                    ],
                    'summary' => [
                        'total_policies' => 0,
                        'total_orders' => 0,
                        'total_revenue' => 0,
                        'total_discount' => 0,
                        'total_gifts' => 0,
                        'total_gift_value' => 0,
                    ],
                    'policies' => [],
                ]);
            }

            $sql = "SELECT selling_policy_id, selling_policy_code, selling_policy_title, selling_policy_type,
                           selling_policy_status, selling_policy_priority, auto_apply,
                           selling_rules, product_skus, apply_to_blog_ids, source_blog_id
                    FROM {$policy_table}
                    WHERE is_deleted = 0
                    ORDER BY selling_policy_priority ASC, selling_policy_id DESC";
            $policy_rows = $wpdb->get_results($sql, ARRAY_A);

            $policies = [];
            foreach ($policy_rows as $row) {
                if (!self::is_policy_in_scope($row, $current_blog_id)) {
                    continue;
                }

                if ($type !== '' && intval($row['selling_policy_type'] ?? 0) !== intval($type)) {
                    continue;
                }

                if ($status !== '' && intval($row['selling_policy_status'] ?? 0) !== intval($status)) {
                    continue;
                }

                $policy_id = intval($row['selling_policy_id'] ?? 0);
                if ($policy_id <= 0) {
                    continue;
                }

                $policies[$policy_id] = self::normalize_policy_row($row);
            }

            $policy_ids = array_keys($policies);
            if (empty($policy_ids)) {
                $filtered = [];
                if ($search !== '') {
                    $search = mb_strtolower($search);
                }

                wp_send_json_success([
                    'date_range' => $date_range,
                    'current_blog' => [
                        'id' => $current_blog_id,
                        'name' => get_bloginfo('name'),
                    ],
                    'summary' => [
                        'total_policies' => 0,
                        'total_orders' => 0,
                        'total_revenue' => 0,
                        'total_discount' => 0,
                        'total_gifts' => 0,
                        'total_gift_value' => 0,
                    ],
                    'policies' => $filtered,
                ]);
            }

            $stats = self::build_policy_stats($ledger_table, $policy_ids, $date_range['start'], $date_range['end']);

            $rows = [];
            $summary = [
                'total_policies' => 0,
                'total_orders' => 0,
                'total_revenue' => 0,
                'total_discount' => 0,
                'total_gifts' => 0,
                'total_gift_value' => 0,
            ];

            foreach ($policies as $policy_id => $policy) {
                $row_stats = $stats[$policy_id] ?? self::empty_policy_stats();
                if (intval($row_stats['order_count'] ?? 0) <= 0) {
                    continue;
                }
                $gift_summary = self::build_gift_summary($row_stats['gift_items']);
                $policy_search = mb_strtolower(implode(' ', array_filter([
                    $policy['code'],
                    $policy['title'],
                    $policy['type_label'],
                    $gift_summary,
                    implode(' ', array_map(static function ($item) {
                        return trim((string) ($item['name'] ?? ''));
                    }, $row_stats['gift_items'])),
                ])));

                if ($search !== '' && mb_stripos($policy_search, mb_strtolower($search)) === false) {
                    continue;
                }

                $row = array_merge($policy, $row_stats, [
                    'gift_summary' => $gift_summary,
                    'search_text' => $policy_search,
                    'metric_focus' => self::is_gift_type(intval($policy['type'] ?? 0)) ? 'gift' : 'discount',
                ]);

                $rows[] = $row;
                $summary['total_policies']++;
                $summary['total_orders'] += intval($row['order_count']);
                $summary['total_revenue'] += floatval($row['total_revenue']);
                $summary['total_discount'] += floatval($row['total_discount']);
                $summary['total_gifts'] += intval($row['total_gifts']);
                $summary['total_gift_value'] += floatval($row['total_gift_value']);
            }

            usort($rows, static function ($a, $b) {
                $orderCompare = intval($b['order_count'] ?? 0) <=> intval($a['order_count'] ?? 0);
                if ($orderCompare !== 0) {
                    return $orderCompare;
                }
                $priorityCompare = intval($a['priority'] ?? 0) <=> intval($b['priority'] ?? 0);
                if ($priorityCompare !== 0) {
                    return $priorityCompare;
                }
                return intval($b['id'] ?? 0) <=> intval($a['id'] ?? 0);
            });

            wp_send_json_success([
                'date_range' => $date_range,
                'current_blog' => [
                    'id' => $current_blog_id,
                    'name' => get_bloginfo('name'),
                ],
                'summary' => $summary,
                'policies' => $rows,
            ]);
        }

        private static function build_policy_stats($ledger_table, array $policy_ids, $start, $end)
        {
            global $wpdb;

            $person_table = $wpdb->prefix . 'local_ledger_person';
            $person_table_exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $person_table));

            $stats = [];
            foreach ($policy_ids as $policy_id) {
                $stats[intval($policy_id)] = self::empty_policy_stats();
            }

            if (empty($policy_ids)) {
                return $stats;
            }

            $sql = $wpdb->prepare(
                "SELECT local_ledger_id, local_ledger_code, local_ledger_total_amount, created_at,
                        local_ledger_applied_policies_meta,
                                                local_ledger_person_id
                 FROM {$ledger_table}
                 WHERE is_deleted = 0
                   AND created_at >= %s
                   AND created_at < %s
                   AND local_ledger_applied_policies_meta IS NOT NULL
                   AND local_ledger_applied_policies_meta <> ''",
                $start,
                $end
            );

            $orders = $wpdb->get_results($sql, ARRAY_A);
            $product_cache = [];
            $person_cache = [];

            foreach ($orders as $order) {
                $total = floatval($order['local_ledger_total_amount'] ?? 0);
                $promos = json_decode((string) ($order['local_ledger_applied_policies_meta'] ?? '[]'), true);
                if (!is_array($promos) || empty($promos)) {
                    continue;
                }

                $seen_policy_ids = [];
                foreach ($promos as $promo) {
                    if (!is_array($promo)) {
                        continue;
                    }

                    $policy_id = intval($promo['id'] ?? $promo['policy_id'] ?? 0);
                    if ($policy_id <= 0 || !isset($stats[$policy_id])) {
                        continue;
                    }

                    if (isset($seen_policy_ids[$policy_id])) {
                        continue;
                    }
                    $seen_policy_ids[$policy_id] = true;

                    $calc = is_array($promo['calculated_result'] ?? null) ? $promo['calculated_result'] : [];
                    $discount = self::extract_discount_amount($calc);
                    $order_gift_qty = 0;
                    $order_gift_value = 0;

                    $gift_items = self::extract_gift_items($calc);
                    foreach ($gift_items as $gift_item) {
                        $gift_meta = self::normalize_gift_item($gift_item, $product_cache);
                        if (empty($gift_meta['qty']) && empty($gift_meta['value'])) {
                            continue;
                        }

                        $qty = max(1, intval($gift_meta['qty']));
                        $value = floatval($gift_meta['value']);
                        $resolved_value = $value > 0 ? $value : 0;

                        $order_gift_qty += $qty;
                        $order_gift_value += $resolved_value;

                        $stats[$policy_id]['total_gifts'] += $qty;
                        $stats[$policy_id]['total_gift_value'] += $resolved_value;
                        $stats[$policy_id]['gift_items'][] = [
                            'id' => intval($gift_meta['id']),
                            'name' => $gift_meta['name'],
                            'sku' => $gift_meta['sku'],
                            'qty' => $qty,
                            'value' => $resolved_value,
                        ];
                    }

                    $stats[$policy_id]['order_count']++;
                    $stats[$policy_id]['total_revenue'] += $total;
                    $stats[$policy_id]['total_discount'] += $discount;

                    $person = self::resolve_customer_from_order(
                        $person_table_exists,
                        $person_table,
                        intval($order['local_ledger_person_id'] ?? 0),
                        $person_cache
                    );

                    $stats[$policy_id]['orders'][] = [
                        'ledger_id' => intval($order['local_ledger_id'] ?? 0),
                        'ledger_code' => trim((string) ($order['local_ledger_code'] ?? '')),
                        'created_at' => trim((string) ($order['created_at'] ?? '')),
                        'total_amount' => $total,
                        'discount_amount' => $discount,
                        'gift_qty' => $order_gift_qty,
                        'gift_value' => $order_gift_value,
                        'customer_name' => $person['name'],
                        'customer_phone' => $person['phone'],
                    ];
                }
            }

            foreach ($stats as $policy_id => $row) {
                $stats[$policy_id]['avg_order_value'] = $row['order_count'] > 0
                    ? round($row['total_revenue'] / $row['order_count'], 2)
                    : 0;
                $stats[$policy_id]['gift_items'] = self::merge_gift_items($row['gift_items']);
                if (!empty($row['orders'])) {
                    usort($row['orders'], static function ($a, $b) {
                        return strtotime((string) ($b['created_at'] ?? '')) <=> strtotime((string) ($a['created_at'] ?? ''));
                    });
                }
                $stats[$policy_id]['orders'] = !empty($row['orders']) ? array_slice($row['orders'], 0, 300) : [];
            }

            return $stats;
        }

        private static function resolve_customer_from_order($person_table_exists, $person_table, $person_id, array &$person_cache)
        {
            global $wpdb;

            $person_id = intval($person_id);
            if (!$person_table_exists || $person_id <= 0) {
                return ['name' => 'KhÃ¡ch láº»', 'phone' => ''];
            }

            if (isset($person_cache[$person_id])) {
                return $person_cache[$person_id];
            }

            $person = $wpdb->get_row($wpdb->prepare(
                "SELECT local_ledger_person_name, local_ledger_person_phone
                 FROM {$person_table}
                 WHERE local_ledger_person_id = %d
                   AND is_deleted = 0
                 LIMIT 1",
                $person_id
            ), ARRAY_A);

            $resolved = [
                'name' => trim((string) ($person['local_ledger_person_name'] ?? '')) ?: 'KhÃ¡ch láº»',
                'phone' => trim((string) ($person['local_ledger_person_phone'] ?? '')),
            ];

            $person_cache[$person_id] = $resolved;
            return $resolved;
        }

        private static function normalize_policy_row(array $row)
        {
            $type = intval($row['selling_policy_type'] ?? 0);
            return [
                'id' => intval($row['selling_policy_id'] ?? 0),
                'code' => trim((string) ($row['selling_policy_code'] ?? '')),
                'title' => trim((string) ($row['selling_policy_title'] ?? '')),
                'type' => $type,
                'type_label' => self::get_type_label($type),
                'status' => intval($row['selling_policy_status'] ?? 0),
                'status_label' => intval($row['selling_policy_status'] ?? 0) === 1 ? 'Äang hoáº¡t Ä‘á»™ng' : 'Táº¡m dá»«ng',
                'priority' => intval($row['selling_policy_priority'] ?? 0),
                'auto_apply' => intval($row['auto_apply'] ?? 0),
            ];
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
                                $skus[] = trim((string) $sku);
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

            $map = [];

            if (class_exists('TGS_POS_Global_Products')) {
                $global_table = TGS_POS_Global_Products::product_table();
                if ((string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $global_table)) === (string) $global_table) {
                    $placeholders = implode(',', array_fill(0, count($skus), '%s'));
                    $global_sql = $wpdb->prepare(
                        "SELECT global_product_sku, global_product_name
                         FROM {$global_table}
                         WHERE global_product_sku IN ($placeholders)
                           AND (deleted_at IS NULL)",
                        ...$skus
                    );
                    $global_rows = $wpdb->get_results($global_sql, ARRAY_A) ?: [];
                    foreach ($global_rows as $row) {
                        $sku = trim((string) ($row['global_product_sku'] ?? ''));
                        if ($sku === '') {
                            continue;
                        }
                        $map[$sku] = trim((string) ($row['global_product_name'] ?? ''));
                    }
                }
            }

            $missing_skus = array_values(array_filter($skus, static function ($sku) use ($map) {
                return !array_key_exists($sku, $map);
            }));

            if (empty($missing_skus)) {
                return $map;
            }

            $blog_id = $store_id ? intval($store_id) : get_current_blog_id();
            $table = $wpdb->get_blog_prefix($blog_id) . 'local_product_name';
            if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
                return $map;
            }

            $placeholders = implode(',', array_fill(0, count($missing_skus), '%s'));
            $sql = $wpdb->prepare(
                "SELECT local_product_sku, local_product_name
                 FROM `{$table}`
                 WHERE local_product_sku IN ($placeholders)
                   AND (is_deleted IS NULL OR is_deleted = 0)",
                $missing_skus
            );

            $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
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
                                if (is_array($entry)) {
                                    $push_item($buy_items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                                }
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
                                if (is_array($entry)) {
                                    $push_item($gift_items, $entry['sku'] ?? '', $entry['qty'] ?? 1);
                                }
                            }
                        } elseif (!empty($rule['get']) && is_array($rule['get'])) {
                            $push_item($gift_items, $rule['get']['sku'] ?? '', $rule['get']['qty'] ?? 1);
                        }
                    }
                    $add_section($display_sections, 'Mua', $buy_items);
                    $add_section($display_sections, 'QuÃ ', $gift_items);
                    break;

                case 1:
                    $items = [];
                    foreach ($rules as $rule) {
                        if (is_array($rule) && ($rule['type'] ?? '') === 'fixed_price') {
                            $push_item($items, $rule['sku'] ?? '', 1);
                        }
                    }
                    $add_section($display_sections, 'Sáº£n pháº©m', $items);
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
                        if (is_array($rule) && ($rule['type'] ?? '') === 'percent_discount') {
                            $push_item($items, $rule['sku'] ?? '', intval($rule['min_qty'] ?? 1));
                        }
                    }
                    $add_section($display_sections, 'Giáº£m %', $items);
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
                    $add_section($display_sections, 'QuÃ  táº·ng', $items);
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
                    $add_section($display_sections, 'Sinh nháº­t', $items);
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

            $sku_summary = '';
            if (!empty($display_sections)) {
                $parts = [];
                foreach ($display_sections as $section) {
                    $section_parts = [];
                    foreach ((array) ($section['items'] ?? []) as $entry) {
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

        private static function decode_policy_meta($raw_meta)
        {
            if (is_array($raw_meta)) {
                return $raw_meta;
            }

            $decoded = json_decode((string) $raw_meta, true);
            return is_array($decoded) ? $decoded : [];
        }

        private static function resolve_creator_name($user_id)
        {
            static $cache = [];

            $user_id = intval($user_id);
            if ($user_id <= 0) {
                return '';
            }

            if (array_key_exists($user_id, $cache)) {
                return $cache[$user_id];
            }

            $user = get_userdata($user_id);
            if (!$user) {
                $cache[$user_id] = '';
                return '';
            }

            $name = trim((string) $user->display_name);
            if ($name === '') {
                $name = trim((string) $user->user_nicename);
            }
            if ($name === '') {
                $name = trim((string) $user->user_login);
            }

            $cache[$user_id] = $name;
            return $name;
        }

        private static function resolve_branch_names(array $blog_ids)
        {
            $names = [];
            foreach ($blog_ids as $blog_id) {
                $blog_id = intval($blog_id);
                if ($blog_id <= 0) {
                    continue;
                }

                $blog = TGS_POS_Site::details($blog_id);
                if ($blog && !empty($blog->blogname)) {
                    $names[] = (string) $blog->blogname;
                } else {
                    $names[] = 'CN #' . $blog_id;
                }
            }

            return array_values(array_unique(array_filter(array_map('strval', $names))));
        }

        private static function format_policy_ts($ts)
        {
            $ts = intval($ts);
            if ($ts <= 0) {
                return '';
            }

            return wp_date('d/m/Y', $ts);
        }

        private static function format_policy_money($amount)
        {
            $amount = floatval($amount);
            if ($amount <= 0) {
                return '';
            }

            return number_format($amount, 0, ',', '.') . 'Ä‘';
        }

        private static function build_policy_detail_payload(array $row, array $rules, array $meta, array $blog_ids, array $product_skus, array $context, array $product_name_map, $now_ts)
        {
            $type = intval($row['selling_policy_type'] ?? 0);
            $status = intval($row['selling_policy_status'] ?? 0);
            $start_date = intval($row['selling_policy_start_date'] ?? 0);
            $end_date = intval($row['selling_policy_end_date'] ?? 0);

            $stacking = is_array($meta['stacking'] ?? null) ? $meta['stacking'] : [];
            $schedule = is_array($meta['schedule'] ?? null) ? $meta['schedule'] : [];
            $general = is_array($meta['general'] ?? null) ? $meta['general'] : [];
            $conditions = is_array($meta['conditions'] ?? null) ? $meta['conditions'] : [];
            $weekday_values = [];
            if (!empty($schedule['weekdays']) && is_array($schedule['weekdays'])) {
                foreach ($schedule['weekdays'] as $weekday) {
                    $day = intval($weekday);
                    if ($day >= 1 && $day <= 7) {
                        $weekday_values[] = $day;
                    }
                }
            }

            $weekday_labels = [
                1 => 'Thá»© 2',
                2 => 'Thá»© 3',
                3 => 'Thá»© 4',
                4 => 'Thá»© 5',
                5 => 'Thá»© 6',
                6 => 'Thá»© 7',
                7 => 'Chá»§ nháº­t',
            ];
            $weekday_names = [];
            foreach ($weekday_values as $weekday) {
                if (isset($weekday_labels[$weekday])) {
                    $weekday_names[] = $weekday_labels[$weekday];
                }
            }

            $description = trim((string) ($general['description'] ?? ''));
            $allow_stack = intval($stacking['allow_with_other_policies'] ?? 0) === 1;
            $date_enabled = $start_date > 0 || $end_date > 0;
            $time_enabled = intval($schedule['time_range_enabled'] ?? 0) === 1;
            $weekday_enabled = intval($schedule['weekdays_enabled'] ?? 0) === 1 && !empty($weekday_names);
            $limited_branches = !empty($blog_ids);
            $stopped = $status === 2;
            $min_order_total = max(0, floatval($conditions['min_order_total'] ?? 0));
            $is_currently_active = $status === 1
                && ($start_date <= 0 || $start_date <= $now_ts)
                && ($end_date <= 0 || $end_date >= $now_ts);

            $branch_names = self::resolve_branch_names($blog_ids);
            $created_at = trim((string) ($row['created_at'] ?? ''));
            $created_by = self::resolve_creator_name($row['user_id'] ?? 0);
            $schedule_parts = [];
            if ($date_enabled) {
                $schedule_parts[] = 'NgÃ y: ' . (self::format_policy_ts($start_date) ?: 'KhÃ´ng giá»›i háº¡n') . ' - ' . (self::format_policy_ts($end_date) ?: 'KhÃ´ng giá»›i háº¡n');
            }
            if ($time_enabled) {
                $schedule_parts[] = 'Giá»: ' . trim((string) ($schedule['time_start'] ?? '')) . ' - ' . trim((string) ($schedule['time_end'] ?? ''));
            }
            if ($weekday_enabled) {
                $schedule_parts[] = 'NgÃ y Ã¡p dá»¥ng: ' . implode(', ', $weekday_names);
            }

            $detail_blocks = [];
            $detail_blocks[] = [
                'label' => 'ThÃ´ng tin chung',
                'items' => array_values(array_filter([
                    'Loáº¡i: ' . self::get_type_label($type),
                    'Tráº¡ng thÃ¡i: ' . ($status === 1 ? 'Hoáº¡t Ä‘á»™ng' : ($status === 2 ? 'Dá»«ng' : 'Soáº¡n')),
                    $description !== '' ? 'Ghi chÃº: ' . $description : '',
                    $created_at !== '' ? 'NgÃ y táº¡o: ' . $created_at : '',
                    $created_by !== '' ? 'NgÆ°á»i táº¡o: ' . $created_by : '',
                ])),
            ];

            if (!empty($schedule_parts)) {
                $detail_blocks[] = [
                    'label' => 'Lá»‹ch Ã¡p dá»¥ng',
                    'items' => $schedule_parts,
                ];
            }

            if (!empty($branch_names)) {
                $detail_blocks[] = [
                    'label' => 'Chi nhÃ¡nh Ã¡p dá»¥ng',
                    'items' => $branch_names,
                ];
            }

            if (!empty($context['display_sections'])) {
                foreach ((array) $context['display_sections'] as $section) {
                    $entries = [];
                    foreach ((array) ($section['items'] ?? []) as $entry) {
                        $sku = trim((string) ($entry['sku'] ?? ''));
                        if ($sku === '') {
                            continue;
                        }
                        $name = trim((string) ($entry['name'] ?? ($product_name_map[$sku] ?? '')));
                        $qty = max(1, intval($entry['qty'] ?? 1));
                        $label = $name !== '' ? $name . ' (SKU ' . $sku . ')' : 'SKU ' . $sku;
                        if ($qty > 1) {
                            $label .= ' x' . $qty;
                        }
                        $entries[] = $label;
                    }
                    if (!empty($entries)) {
                        $detail_blocks[] = [
                            'label' => (string) ($section['label'] ?? 'Chi tiáº¿t'),
                            'items' => $entries,
                        ];
                    }
                }
            } elseif (!empty($product_skus)) {
                $entries = [];
                foreach ($product_skus as $sku) {
                    $sku = trim((string) $sku);
                    if ($sku === '') {
                        continue;
                    }
                    $name = trim((string) ($product_name_map[$sku] ?? ''));
                    $entries[] = $name !== '' ? $name . ' (SKU ' . $sku . ')' : 'SKU ' . $sku;
                }
                if (!empty($entries)) {
                    $detail_blocks[] = [
                        'label' => 'Sáº£n pháº©m Ã¡p dá»¥ng',
                        'items' => $entries,
                    ];
                }
            }

            if (!empty($context['rule_summary'])) {
                $detail_blocks[] = [
                    'label' => 'MÃ´ táº£ cÆ¡ cháº¿',
                    'items' => [(string) $context['rule_summary']],
                ];
            }

            $search_text = implode(' ', array_filter([
                (string) ($row['selling_policy_code'] ?? ''),
                (string) ($row['selling_policy_title'] ?? ''),
                $description,
                implode(' ', $branch_names),
                implode(' ', $weekday_names),
                (string) ($context['search_text'] ?? ''),
                (string) ($context['rule_summary'] ?? ''),
            ]));

            return [
                'type_label' => self::get_type_label($type),
                'status' => $status,
                'status_label' => $status === 1 ? 'Hoáº¡t Ä‘á»™ng' : ($status === 2 ? 'Dá»«ng' : 'Soáº¡n'),
                'description' => $description,
                'created_at' => $created_at,
                'created_by' => $created_by,
                'min_order_total' => $min_order_total,
                'schedule_summary' => implode(' | ', $schedule_parts),
                'branch_names' => $branch_names,
                'is_stopped' => $stopped,
                'is_currently_active' => $is_currently_active,
                'search_text' => $search_text,
                'flags' => [
                    'allow_stack' => $allow_stack ? 1 : 0,
                    'date_enabled' => $date_enabled ? 1 : 0,
                    'time_enabled' => $time_enabled ? 1 : 0,
                    'weekday_enabled' => $weekday_enabled ? 1 : 0,
                    'limited_branches' => $limited_branches ? 1 : 0,
                    'stopped' => $stopped ? 1 : 0,
                ],
                'detail_blocks' => $detail_blocks,
                'detail_tables' => self::build_policy_detail_tables($type, $rules, $product_name_map, $context),
            ];
        }

        private static function build_policy_detail_tables($type, array $rules, array $product_name_map, array $context = [])
        {
            $type = intval($type);
            $tables = [];
            $product_label = static function ($sku) use ($product_name_map) {
                $sku = trim((string) $sku);
                $name = trim((string) ($product_name_map[$sku] ?? ''));
                return [
                    'sku' => $sku,
                    'name' => $name,
                ];
            };
            $money = static function ($value) {
                $value = floatval($value);
                return $value > 0 ? number_format($value, 0, ',', '.') . 'đ' : '';
            };

            if ($type === 5) {
                $rows = [];
                $stt = 1;
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'percent_discount') {
                        continue;
                    }
                    $product = $product_label($rule['sku'] ?? '');
                    $rows[] = [
                        $stt++,
                        $product['sku'],
                        $product['name'],
                        max(1, intval($rule['min_qty'] ?? 1)),
                        isset($rule['discount_percent']) ? rtrim(rtrim(number_format((float) $rule['discount_percent'], 2, '.', ''), '0'), '.') . '%' : '',
                        $money($rule['discount_amount'] ?? 0),
                        $money($rule['max_discount'] ?? 0),
                    ];
                }
                if (!empty($rows)) {
                    $tables[] = [
                        'label' => 'Chi tiết chiết khấu',
                        'columns' => ['STT', 'SKU', 'Tên sản phẩm', 'Từ SL', 'CK %', 'CK tiền', 'Tối đa'],
                        'rows' => $rows,
                    ];
                }
            } elseif ($type === 1) {
                $rows = [];
                $stt = 1;
                foreach ($rules as $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'fixed_price') {
                        continue;
                    }
                    $product = $product_label($rule['sku'] ?? '');
                    $rows[] = [
                        $stt++,
                        $product['sku'],
                        $product['name'],
                        max(1, intval($rule['min_qty'] ?? 1)),
                        $money($rule['new_price'] ?? ($rule['fixed_price'] ?? 0)),
                    ];
                }
                if (!empty($rows)) {
                    $tables[] = [
                        'label' => 'Chi tiết giá cố định',
                        'columns' => ['STT', 'SKU', 'Tên sản phẩm', 'Từ SL', 'Giá cố định'],
                        'rows' => $rows,
                    ];
                }
            } elseif ($type === 2) {
                $rows = [];
                $stt = 1;
                foreach ($rules as $groupIndex => $rule) {
                    if (!is_array($rule) || ($rule['type'] ?? '') !== 'buy_x_get_y') {
                        continue;
                    }
                    $rows[] = ['##GROUP##' . ($groupIndex + 1)];
                    $condition = '';
                    if (($rule['condition_mode'] ?? '') === 'order_amount' && !empty($rule['min_order_amount'])) {
                        $condition = 'Hóa đơn từ ' . $money($rule['min_order_amount']);
                    }
                    $buyItems = [];
                    if (!empty($rule['buy_items']) && is_array($rule['buy_items'])) {
                        $buyItems = $rule['buy_items'];
                    } elseif (!empty($rule['buy_skus']) && is_array($rule['buy_skus'])) {
                        foreach ($rule['buy_skus'] as $sku) {
                            $buyItems[] = ['sku' => $sku, 'qty' => intval($rule['buy_qty'] ?? 1)];
                        }
                    } elseif (!empty($rule['buy']) && is_array($rule['buy'])) {
                        $buyItems[] = $rule['buy'];
                    }

                    foreach ($buyItems as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        $product = $product_label($entry['sku'] ?? '');
                        $rows[] = [
                            $stt++,
                            'Mua',
                            $product['sku'],
                            $product['name'],
                            max(1, intval($entry['qty'] ?? 1)),
                            $condition,
                        ];
                    }

                    foreach ((array) ($rule['gift_options'] ?? []) as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        $product = $product_label($entry['sku'] ?? '');
                        $rows[] = [
                            $stt++,
                            'Tặng',
                            $product['sku'],
                            $product['name'],
                            max(1, intval($entry['qty'] ?? 1)),
                            $condition,
                        ];
                    }
                }
                if (!empty($rows)) {
                    $tables[] = [
                        'label' => 'Chi tiết mua X tặng Y',
                        'columns' => ['STT', 'Loại', 'SKU', 'Tên sản phẩm', 'SL', 'Điều kiện'],
                        'rows' => $rows,
                    ];
                }
            } else {
                $rows = [];
                $stt = 1;
                foreach ((array) ($context['display_sections'] ?? []) as $section) {
                    foreach ((array) ($section['items'] ?? []) as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        $product = $product_label($entry['sku'] ?? '');
                        if ($product['sku'] === '') {
                            continue;
                        }
                        $rows[] = [
                            $stt++,
                            (string) ($section['label'] ?? 'Chi tiết'),
                            $product['sku'],
                            $product['name'],
                            max(1, intval($entry['qty'] ?? 1)),
                        ];
                    }
                }
                if (!empty($rows)) {
                    $tables[] = [
                        'label' => 'Danh sách sản phẩm',
                        'columns' => ['STT', 'Nhóm', 'SKU', 'Tên sản phẩm', 'SL'],
                        'rows' => $rows,
                    ];
                }
            }

            return $tables;
        }
        private static function empty_policy_stats()
        {
            return [
                'order_count' => 0,
                'total_discount' => 0,
                'total_gifts' => 0,
                'total_gift_value' => 0,
                'total_revenue' => 0,
                'avg_order_value' => 0,
                'gift_items' => [],
                'orders' => [],
            ];
        }

        private static function is_gift_type($type)
        {
            return in_array(intval($type), self::GIFT_TYPES, true);
        }

        private static function is_policy_in_scope(array $policy, $current_blog_id)
        {
            if (intval($policy['source_blog_id'] ?? 0) === intval($current_blog_id)) {
                return true;
            }

            $blog_ids = json_decode((string) ($policy['apply_to_blog_ids'] ?? '[]'), true);
            if (!is_array($blog_ids) || empty($blog_ids)) {
                return true;
            }

            return in_array(intval($current_blog_id), array_map('intval', $blog_ids), true);
        }

        private static function get_type_label($type)
        {
            $labels = [
                1 => 'Fixed price',
                2 => 'Mua táº·ng',
                3 => 'Combo',
                5 => 'Giáº£m %',
                6 => 'QuÃ  táº·ng',
                8 => 'Flash sale',
                11 => 'Sinh nháº­t',
                13 => 'Pool combo',
            ];

            return $labels[intval($type)] ?? ('Loáº¡i ' . intval($type));
        }

        private static function get_date_range_from_request(DateTimeZone $timezone)
        {
            $start_input = sanitize_text_field(wp_unslash($_REQUEST['start_date'] ?? ''));
            $end_input = sanitize_text_field(wp_unslash($_REQUEST['end_date'] ?? ''));

            $start_date = self::parse_date_input($start_input, $timezone);
            $end_date = self::parse_date_input($end_input, $timezone);

            if (!$start_date || !$end_date) {
                $end_date = new DateTime('today', $timezone);
                $start_date = (clone $end_date)->modify('-29 days');
            }

            if ($end_date < $start_date) {
                $end_date = clone $start_date;
            }

            $range_end = (clone $end_date)->modify('+1 day');

            return [
                'start_date' => $start_date->format('Y-m-d'),
                'end_date' => $end_date->format('Y-m-d'),
                'start' => $start_date->format('Y-m-d 00:00:00'),
                'end' => $range_end->format('Y-m-d 00:00:00'),
            ];
        }

        private static function parse_date_input($value, DateTimeZone $timezone)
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

        private static function extract_discount_amount(array $calc)
        {
            foreach (['discount_amount', 'discount', 'discount_value', 'amount_discount', 'total_discount'] as $key) {
                if (isset($calc[$key]) && is_numeric($calc[$key])) {
                    return max(0, floatval($calc[$key]));
                }
            }

            return 0;
        }

        private static function extract_gift_items(array $calc)
        {
            $items = [];

            $push = static function (&$items, array $entry) {
                $items[] = $entry;
            };

            if (!empty($calc['free_product_id']) || !empty($calc['gift_product_id'])) {
                $push($items, [
                    'id' => intval($calc['free_product_id'] ?? $calc['gift_product_id'] ?? 0),
                    'sku' => (string) ($calc['free_sku'] ?? $calc['gift_sku'] ?? ''),
                    'name' => (string) ($calc['free_product_name'] ?? $calc['gift_product_name'] ?? ''),
                    'qty' => intval($calc['free_qty'] ?? $calc['gift_qty'] ?? 1),
                    'price' => floatval($calc['free_product_price'] ?? $calc['gift_price'] ?? 0),
                ]);
            }

            foreach (['free_items', 'gifts', 'gift_items', 'gift_options'] as $key) {
                if (empty($calc[$key]) || !is_array($calc[$key])) {
                    continue;
                }

                foreach ($calc[$key] as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }

                    $push($items, [
                        'id' => intval($entry['product_id'] ?? $entry['gift_product_id'] ?? $entry['free_product_id'] ?? 0),
                        'sku' => (string) ($entry['sku'] ?? $entry['gift_sku'] ?? $entry['free_sku'] ?? ''),
                        'name' => (string) ($entry['name'] ?? $entry['gift_name'] ?? $entry['free_product_name'] ?? ''),
                        'qty' => intval($entry['qty'] ?? $entry['quantity'] ?? 1),
                        'price' => floatval($entry['price'] ?? $entry['gift_price'] ?? $entry['free_product_price'] ?? 0),
                    ]);
                }
            }

            return $items;
        }

        private static function normalize_gift_item(array $gift_item, array &$product_cache)
        {
            $gift_id = intval($gift_item['id'] ?? 0);
            $gift_sku = trim((string) ($gift_item['sku'] ?? ''));
            $gift_name = trim((string) ($gift_item['name'] ?? ''));
            $qty = max(1, intval($gift_item['qty'] ?? 1));
            $value = floatval($gift_item['price'] ?? 0);

            if ($gift_id > 0 && isset($product_cache['id'][$gift_id])) {
                $cached = $product_cache['id'][$gift_id];
                $gift_sku = $gift_sku !== '' ? $gift_sku : (string) ($cached['sku'] ?? '');
                $gift_name = $gift_name !== '' ? $gift_name : (string) ($cached['name'] ?? '');
                if ($value <= 0) {
                    $value = floatval($cached['price'] ?? 0);
                }
                return [
                    'id' => $gift_id,
                    'sku' => $gift_sku,
                    'name' => $gift_name,
                    'qty' => $qty,
                    'value' => $value,
                ];
            }

            if ($gift_sku !== '' && isset($product_cache['sku'][$gift_sku])) {
                $cached = $product_cache['sku'][$gift_sku];
                $gift_id = $gift_id > 0 ? $gift_id : intval($cached['id'] ?? 0);
                $gift_name = $gift_name !== '' ? $gift_name : (string) ($cached['name'] ?? '');
                if ($value <= 0) {
                    $value = floatval($cached['price'] ?? 0);
                }
                return [
                    'id' => $gift_id,
                    'sku' => $gift_sku,
                    'name' => $gift_name,
                    'qty' => $qty,
                    'value' => $value,
                ];
            }

            $product = null;
            if (class_exists('TGS_POS_Global_Products')) {
                if ($gift_sku !== '') {
                    $product = TGS_POS_Global_Products::get_product($gift_sku, 'sku', get_current_blog_id());
                }
                if (!$product && $gift_id > 0) {
                    $product = TGS_POS_Global_Products::get_product($gift_id, 'id', get_current_blog_id());
                }
            }

            if (is_array($product) && !empty($product)) {
                // Giá quà tặng cũng lấy theo BẢNG GIÁ của website (ĐVT nhỏ nhất),
                // không dùng giá bảng sản phẩm global. Chưa khai ⇒ 0.
                $resolved_sku = trim((string) ($product['global_product_sku'] ?? $gift_sku));
                $list_price = ($resolved_sku !== '' && class_exists('TGS_POS_Price_List'))
                    ? TGS_POS_Price_List::pricing_for_sku($resolved_sku)
                    : null;
                $price = $list_price ? (float) $list_price['price'] : 0.0;
                $resolved = [
                    'id' => intval($product['global_product_name_id'] ?? $gift_id),
                    'sku' => trim((string) ($product['global_product_sku'] ?? $gift_sku)),
                    'name' => trim((string) ($product['global_product_name'] ?? $gift_name)),
                    'price' => $price,
                ];
                if ($resolved['id'] > 0) {
                    $product_cache['id'][$resolved['id']] = $resolved;
                }
                if ($resolved['sku'] !== '') {
                    $product_cache['sku'][$resolved['sku']] = $resolved;
                }

                $gift_id = $resolved['id'];
                $gift_sku = $resolved['sku'];
                $gift_name = $gift_name !== '' ? $gift_name : $resolved['name'];
                if ($value <= 0) {
                    $value = $resolved['price'];
                }
            }

            return [
                'id' => $gift_id,
                'sku' => $gift_sku,
                'name' => $gift_name,
                'qty' => $qty,
                'value' => $value,
            ];
        }

        private static function merge_gift_items(array $items)
        {
            $merged = [];

            foreach ($items as $item) {
                $sku = trim((string) ($item['sku'] ?? ''));
                $name = trim((string) ($item['name'] ?? ''));
                $key = $sku !== '' ? $sku : ($name !== '' ? $name : ('gift_' . intval($item['id'] ?? 0)));

                if (!isset($merged[$key])) {
                    $merged[$key] = [
                        'id' => intval($item['id'] ?? 0),
                        'sku' => $sku,
                        'name' => $name,
                        'qty' => 0,
                        'value' => 0,
                    ];
                }

                $merged[$key]['qty'] += max(1, intval($item['qty'] ?? 1));
                $merged[$key]['value'] += floatval($item['value'] ?? 0);
            }

            return array_values($merged);
        }

        private static function build_gift_summary(array $gift_items)
        {
            if (empty($gift_items)) {
                return '';
            }

            $parts = [];
            foreach ($gift_items as $gift_item) {
                $label = trim((string) ($gift_item['name'] ?? ''));
                $sku = trim((string) ($gift_item['sku'] ?? ''));
                if ($label === '' && $sku === '') {
                    continue;
                }

                if ($label === '') {
                    $label = $sku;
                } elseif ($sku !== '') {
                    $label .= ' (SKU ' . $sku . ')';
                }

                $qty = max(1, intval($gift_item['qty'] ?? 1));
                if ($qty > 1) {
                    $label .= ' x' . $qty;
                }

                $parts[] = $label;
                if (count($parts) >= 5) {
                    break;
                }
            }

            return implode(', ', $parts);
        }
    }

    TGS_POS_Ajax_Policy_Stats::init();
}




