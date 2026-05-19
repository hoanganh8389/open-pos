<?php
if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Ajax_Policy_Stats')) {
    final class TGS_POS_Ajax_Policy_Stats
    {
        private const GIFT_TYPES = [2, 6];

        public static function init()
        {
            add_action('wp_ajax_tgs_pos_get_policy_stats', [__CLASS__, 'get_policy_stats']);
            add_action('wp_ajax_tgs_pos_get_policy_orders', [__CLASS__, 'get_policy_orders']);
        }

        public static function get_policy_orders()
        {
            check_ajax_referer('tmd_pos_nonce', 'nonce');

            global $wpdb;

            $policy_id = intval(wp_unslash($_REQUEST['policy_id'] ?? 0));
            if ($policy_id <= 0) {
                wp_send_json_error(['message' => 'Thiếu policy_id']);
                return;
            }

            $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
            $date_range = self::get_date_range_from_request($timezone);

            $ledger_table = $wpdb->prefix . 'local_ledger';
            $product_table = $wpdb->prefix . 'local_product_name';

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

            $stats = self::build_policy_stats($ledger_table, $product_table, [$policy_id], $date_range['start'], $date_range['end']);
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
            check_ajax_referer('tmd_pos_nonce', 'nonce');

            global $wpdb;

            $current_blog_id = get_current_blog_id();
            $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone(wp_timezone_string() ?: 'Asia/Ho_Chi_Minh');
            $date_range = self::get_date_range_from_request($timezone);

            $search = sanitize_text_field(wp_unslash($_REQUEST['search'] ?? ''));
            $type = sanitize_text_field(wp_unslash($_REQUEST['policy_type'] ?? ''));
            $status = sanitize_text_field(wp_unslash($_REQUEST['status'] ?? ''));

            $policy_table = $wpdb->prefix . 'global_selling_policy';
            $ledger_table = $wpdb->prefix . 'local_ledger';
            $product_table = $wpdb->prefix . 'local_product_name';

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

            $stats = self::build_policy_stats($ledger_table, $product_table, $policy_ids, $date_range['start'], $date_range['end']);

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

        private static function build_policy_stats($ledger_table, $product_table, array $policy_ids, $start, $end)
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
                        $gift_meta = self::normalize_gift_item($gift_item, $product_table, $product_cache);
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
                return ['name' => 'Khách lẻ', 'phone' => ''];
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
                'name' => trim((string) ($person['local_ledger_person_name'] ?? '')) ?: 'Khách lẻ',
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
                'status_label' => intval($row['selling_policy_status'] ?? 0) === 1 ? 'Đang hoạt động' : 'Tạm dừng',
                'priority' => intval($row['selling_policy_priority'] ?? 0),
                'auto_apply' => intval($row['auto_apply'] ?? 0),
            ];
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
                2 => 'Mua tặng',
                3 => 'Combo',
                5 => 'Giảm %',
                6 => 'Quà tặng',
                8 => 'Flash sale',
                11 => 'Sinh nhật',
                13 => 'Pool combo',
            ];

            return $labels[intval($type)] ?? ('Loại ' . intval($type));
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

        private static function normalize_gift_item(array $gift_item, $product_table, array &$product_cache)
        {
            global $wpdb;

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

            $row = null;
            if ($gift_id > 0) {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT local_product_name_id, local_product_name, local_product_sku, COALESCE(local_product_price_after_tax, local_product_price, 0) AS product_price
                     FROM {$product_table}
                     WHERE is_deleted = 0 AND local_product_name_id = %d
                     LIMIT 1",
                    $gift_id
                ), ARRAY_A);
            } elseif ($gift_sku !== '') {
                $row = $wpdb->get_row($wpdb->prepare(
                    "SELECT local_product_name_id, local_product_name, local_product_sku, COALESCE(local_product_price_after_tax, local_product_price, 0) AS product_price
                     FROM {$product_table}
                     WHERE is_deleted = 0 AND local_product_sku = %s
                     LIMIT 1",
                    $gift_sku
                ), ARRAY_A);
            }

            if (is_array($row) && !empty($row)) {
                $resolved = [
                    'id' => intval($row['local_product_name_id'] ?? 0),
                    'sku' => trim((string) ($row['local_product_sku'] ?? $gift_sku)),
                    'name' => trim((string) ($row['local_product_name'] ?? $gift_name)),
                    'price' => floatval($row['product_price'] ?? 0),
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