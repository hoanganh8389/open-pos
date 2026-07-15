<?php
/**
 * TGS POS Realtime Inventory
 *
 * Query tồn kho realtime từ wp_global_daily_rollup (độc lập, không phụ thuộc tgs_json_rollup)
 * Logic: Snapshot gần nhất (ngày trước hôm nay) + Movements từ sau đó đến hiện tại
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Realtime_Inventory {

    private static $cache = [];
    private const CACHE_TTL = 30; // 30 giây cache trong PHP

    /**
     * Lấy tồn kho realtime của tất cả SKU trong shop
     *
     * @param int $blog_id
     * @return array ['SKU001' => ['qty' => 100, 'value' => 5000000, 'avg_cost' => 50000], ...]
     */
    public static function get_all_inventory(int $blog_id = 0): array {
        global $wpdb;

        if ($blog_id <= 0) {
            $blog_id = get_current_blog_id();
        }

        $cache_key = "inventory_all_{$blog_id}";
        if (isset(self::$cache[$cache_key])) {
            $cached = self::$cache[$cache_key];
            if ($cached['time'] > time() - self::CACHE_TTL) {
                return $cached['data'];
            }
        }

        // 1. Lấy snapshot gần nhất (ngày trước hôm nay)
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $rollup_table = 'wp_global_daily_rollup';

        $snapshot_row = $wpdb->get_row($wpdb->prepare(
            "SELECT rollup_date, rollup_snapshot
             FROM {$rollup_table}
             WHERE blog_id = %d AND rollup_date <= %s
             ORDER BY rollup_date DESC
             LIMIT 1",
            $blog_id,
            $yesterday
        ), ARRAY_A);

        $inventory = [];
        $snapshot_date = null;

        if ($snapshot_row) {
            $snapshot_date = $snapshot_row['rollup_date'];
            $snapshot_data = json_decode($snapshot_row['rollup_snapshot'], true);

            if (json_last_error() === JSON_ERROR_NONE && isset($snapshot_data['inventory'])) {
                $inventory = $snapshot_data['inventory'];
            }
        }

        // 2. Lấy movements từ ngày sau snapshot đến hôm nay
        $from_date = $snapshot_date ? date('Y-m-d', strtotime('+1 day', strtotime($snapshot_date))) : '2020-01-01';
        $to_date = date('Y-m-d');

        if ($from_date <= $to_date) {
            $movements = self::get_movements_range($blog_id, $from_date, $to_date);

            foreach ($movements as $sku => $movement) {
                if (!isset($inventory[$sku])) {
                    $inventory[$sku] = ['qty' => 0, 'value' => 0, 'avg_cost' => 0];
                }

                $old_qty = $inventory[$sku]['qty'];
                $old_value = $inventory[$sku]['value'];
                $movement_qty = $movement['qty'];
                $movement_value = $movement['value'];

                $new_qty = $old_qty + $movement_qty;
                $new_value = $old_value + $movement_value;

                $inventory[$sku]['qty'] = $new_qty;
                $inventory[$sku]['value'] = $new_value;

                // Tính lại avg_cost khi có nhập hàng
                if ($movement_qty > 0 && $movement_value > 0) {
                    $total_cost = $old_value + $movement_value;
                    $total_qty = $old_qty + $movement_qty;
                    if ($total_qty > 0) {
                        $inventory[$sku]['avg_cost'] = $total_cost / $total_qty;
                    }
                } else {
                    if ($new_qty > 0 && $new_value > 0) {
                        $inventory[$sku]['avg_cost'] = $new_value / $new_qty;
                    } else {
                        $inventory[$sku]['avg_cost'] = $inventory[$sku]['avg_cost'] ?? 0;
                    }
                }
            }
        }

        // Lọc chỉ giữ SKU có tồn > 0
        $inventory = array_filter($inventory, function($item) {
            return $item['qty'] > 0 || $item['value'] > 0;
        });

        self::$cache[$cache_key] = [
            'time' => time(),
            'data' => $inventory
        ];

        return $inventory;
    }

    /**
     * Lấy tồn kho realtime của 1 SKU
     *
     * @param string $sku
     * @param int $blog_id
     * @return array ['qty' => 100, 'value' => 5000000, 'avg_cost' => 50000]
     */
    public static function get_sku_inventory(string $sku, int $blog_id = 0): array {
        if ($blog_id <= 0) {
            $blog_id = get_current_blog_id();
        }

        $all_inventory = self::get_all_inventory($blog_id);
        return $all_inventory[$sku] ?? ['qty' => 0, 'value' => 0, 'avg_cost' => 0];
    }

    /**
     * Lấy movements trong khoảng thời gian
     *
     * @param int $blog_id
     * @param string $from_date Y-m-d
     * @param string $to_date Y-m-d
     * @return array ['SKU001' => ['qty' => 10, 'value' => 500000], ...]
     */
    private static function get_movements_range(int $blog_id, string $from_date, string $to_date): array {
        global $wpdb;

        $prefix = $wpdb->get_blog_prefix($blog_id);
        $item_table = $prefix . 'local_ledger_item';
        $ledger_table = $prefix . 'local_ledger';

        // Kiểm tra bảng có tồn tại không
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$item_table}'") === $item_table;
        if (!$table_exists) {
            return [];
        }

        $day_start = $from_date . ' 00:00:00';
        $day_end = date('Y-m-d H:i:s', strtotime($to_date . ' +1 day'));

        $query = "
            SELECT
                li.local_product_sku,
                SUM(
                    CASE
                        WHEN li.local_ledger_item_type = 1 THEN li.quantity
                        WHEN li.local_ledger_item_type = 2 THEN -li.quantity
                        WHEN li.local_ledger_item_type = 21 THEN li.quantity
                        ELSE 0
                    END
                ) as total_qty,
                SUM(
                    CASE
                        WHEN li.local_ledger_item_type = 1 THEN (li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 2 THEN -(li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 21 THEN (li.quantity * COALESCE(li.price, 0))
                        ELSE 0
                    END
                ) as total_value
            FROM {$item_table} li
            INNER JOIN {$ledger_table} l ON li.local_ledger_id = l.local_ledger_id
            WHERE l.local_ledger_approver_status = 1
                AND l.created_at >= %s
                AND l.created_at < %s
                AND li.local_ledger_item_type IN (1, 2, 21)
            GROUP BY li.local_product_sku
        ";

        $results = $wpdb->get_results($wpdb->prepare($query, $day_start, $day_end));

        $movements = [];
        foreach ($results as $row) {
            $sku = trim($row->local_product_sku ?? '');
            if ($sku === '') {
                continue;
            }

            $movements[$sku] = [
                'qty' => floatval($row->total_qty),
                'value' => floatval($row->total_value),
            ];
        }

        return $movements;
    }

    /**
     * Invalidate cache (dùng khi có thay đổi tồn kho)
     */
    public static function clear_cache(int $blog_id = 0): void {
        if ($blog_id <= 0) {
            $blog_id = get_current_blog_id();
        }

        $cache_key = "inventory_all_{$blog_id}";
        unset(self::$cache[$cache_key]);
    }

    /**
     * Lấy metadata của snapshot gần nhất
     *
     * @param int $blog_id
     * @return array|null ['rollup_date' => '2026-07-15', 'total_skus' => 1210, ...]
     */
    public static function get_snapshot_metadata(int $blog_id = 0): ?array {
        global $wpdb;

        if ($blog_id <= 0) {
            $blog_id = get_current_blog_id();
        }

        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $rollup_table = 'wp_global_daily_rollup';

        $snapshot_row = $wpdb->get_row($wpdb->prepare(
            "SELECT rollup_date, rollup_snapshot
             FROM {$rollup_table}
             WHERE blog_id = %d AND rollup_date <= %s
             ORDER BY rollup_date DESC
             LIMIT 1",
            $blog_id,
            $yesterday
        ), ARRAY_A);

        if (!$snapshot_row) {
            return null;
        }

        $snapshot_data = json_decode($snapshot_row['rollup_snapshot'], true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        return [
            'rollup_date' => $snapshot_row['rollup_date'],
            'total_skus' => $snapshot_data['metadata']['total_skus'] ?? 0,
            'rollup_version' => $snapshot_data['metadata']['rollup_version'] ?? '1.0',
        ];
    }
}
