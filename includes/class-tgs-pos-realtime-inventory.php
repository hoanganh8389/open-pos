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
     * TẠM THỜI: Tính trực tiếp từ ledger items, không dùng snapshot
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

        $prefix = $wpdb->get_blog_prefix($blog_id);
        $item_table = $prefix . 'local_ledger_item';
        $ledger_table = $prefix . 'local_ledger';

        // Kiểm tra bảng có tồn tại không
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$item_table}'") === $item_table;
        if (!$table_exists) {
            return [];
        }

        // Tính tồn trực tiếp từ ledger items
        // Type 1 = NHẬP (+), Type 2 = XUẤT (-), Type 3 = HOÀN HÀNG (+), Type 21 = ĐIỀU CHỈNH (dấu theo quantity)
        $query = "
            SELECT
                li.local_product_sku,
                SUM(
                    CASE
                        WHEN li.local_ledger_item_type = 1 THEN li.quantity
                        WHEN li.local_ledger_item_type = 2 THEN -li.quantity
                        WHEN li.local_ledger_item_type = 3 THEN li.quantity
                        WHEN li.local_ledger_item_type = 21 THEN li.quantity
                        ELSE 0
                    END
                ) as total_qty,
                SUM(
                    CASE
                        WHEN li.local_ledger_item_type = 1 THEN (li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 2 THEN -(li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 3 THEN (li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 21 THEN (li.quantity * COALESCE(li.price, 0))
                        ELSE 0
                    END
                ) as total_value
            FROM {$item_table} li
            INNER JOIN {$ledger_table} l ON li.local_ledger_id = l.local_ledger_id
            WHERE l.local_ledger_approver_status = 1
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND li.local_ledger_item_type IN (1, 2, 3, 21)
            GROUP BY li.local_product_sku
        ";

        $results = $wpdb->get_results($query);

        $inventory = [];
        foreach ($results as $row) {
            $sku = trim($row->local_product_sku ?? '');
            if ($sku === '') {
                continue;
            }

            $qty = floatval($row->total_qty);
            $value = floatval($row->total_value);
            $avg_cost = ($qty > 0 && $value > 0) ? $value / $qty : 0;

            $inventory[$sku] = [
                'qty' => $qty,
                'value' => $value,
                'avg_cost' => $avg_cost,
            ];
        }

        // Cộng chuyển kho global (phiếu chuyển kho mới không ghi local_ledger)
        self::add_global_transfer($inventory, $blog_id);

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

        $map = self::get_inventory_for_skus([$sku], $blog_id);
        return $map[$sku] ?? ['qty' => 0, 'value' => 0, 'avg_cost' => 0];
    }

    /**
     * Lấy tồn realtime CHỈ cho một danh sách SKU (WHERE IN) — NHẸ hơn nhiều
     * so với get_all_inventory() (tính cả 20k SKU). Dùng cho tìm kiếm.
     *
     * @param string[] $skus
     * @param int $blog_id
     * @return array [sku => ['qty'=>..,'value'=>..,'avg_cost'=>..]]
     */
    public static function get_inventory_for_skus(array $skus, int $blog_id = 0): array {
        global $wpdb;

        if ($blog_id <= 0) {
            $blog_id = get_current_blog_id();
        }

        $skus = array_values(array_unique(array_filter(array_map(static function ($s) {
            return trim((string) $s);
        }, $skus))));
        if (empty($skus)) {
            return [];
        }

        $prefix = $wpdb->get_blog_prefix($blog_id);
        $item_table = $prefix . 'local_ledger_item';
        $ledger_table = $prefix . 'local_ledger';

        if ($wpdb->get_var("SHOW TABLES LIKE '{$item_table}'") !== $item_table) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $query = "
            SELECT
                li.local_product_sku,
                SUM(CASE
                        WHEN li.local_ledger_item_type = 1 THEN li.quantity
                        WHEN li.local_ledger_item_type = 2 THEN -li.quantity
                        WHEN li.local_ledger_item_type = 3 THEN li.quantity
                        WHEN li.local_ledger_item_type = 21 THEN li.quantity
                        ELSE 0
                    END) as total_qty,
                SUM(CASE
                        WHEN li.local_ledger_item_type = 1 THEN (li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 2 THEN -(li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 3 THEN (li.quantity * COALESCE(li.price, 0))
                        WHEN li.local_ledger_item_type = 21 THEN (li.quantity * COALESCE(li.price, 0))
                        ELSE 0
                    END) as total_value
            FROM {$item_table} li
            INNER JOIN {$ledger_table} l ON li.local_ledger_id = l.local_ledger_id
            WHERE l.local_ledger_approver_status = 1
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND li.local_ledger_item_type IN (1, 2, 3, 21)
                AND li.local_product_sku IN ({$placeholders})
            GROUP BY li.local_product_sku
        ";

        $results = $wpdb->get_results($wpdb->prepare($query, ...$skus));

        $inventory = [];
        foreach ($results as $row) {
            $sku = trim($row->local_product_sku ?? '');
            if ($sku === '') {
                continue;
            }
            $qty = floatval($row->total_qty);
            $value = floatval($row->total_value);
            $inventory[$sku] = [
                'qty' => $qty,
                'value' => $value,
                'avg_cost' => ($qty > 0 && $value > 0) ? $value / $qty : 0,
            ];
        }

        self::add_global_transfer($inventory, $blog_id, $skus);

        return $inventory;
    }

    /**
     * Cộng số lượng / giá trị ra vào kho từ chuyển kho global (wp_global_transfer) vào map tồn [sku => qty/value/avg_cost].
     *
     * @param array    $inventory
     * @param int      $blog_id
     * @param string[] $skus  rỗng = mọi mã
     */
    private static function add_global_transfer(array &$inventory, int $blog_id, array $skus = []): void {
        global $wpdb;
        if (!class_exists('TGS_Global_Transfer')) {
            return;
        }
        $sql = 'SELECT m.sku, SUM(m.qty) AS q, SUM(m.qty * COALESCE(m.price, 0)) AS v FROM (' . TGS_Global_Transfer::movements_sql($blog_id) . ') m';
        if ($skus) {
            $sql = $wpdb->prepare($sql . ' WHERE m.sku IN (' . implode(',', array_fill(0, count($skus), '%s')) . ')', ...$skus);
        }
        foreach ((array) $wpdb->get_results($sql . ' GROUP BY m.sku') as $row) {
            $sku = trim((string) $row->sku);
            if ($sku === '') {
                continue;
            }
            $qty = ($inventory[$sku]['qty'] ?? 0) + (float) $row->q;
            $value = ($inventory[$sku]['value'] ?? 0) + (float) $row->v;
            $inventory[$sku] = [
                'qty' => $qty,
                'value' => $value,
                'avg_cost' => ($qty > 0 && $value > 0) ? $value / $qty : 0,
            ];
        }
    }

    /**
     * Lấy movements trong khoảng thời gian
     * DEPRECATED - không còn dùng sau khi chuyển sang tính trực tiếp từ ledger
     *
     * @param int $blog_id
     * @param string $from_date Y-m-d
     * @param string $to_date Y-m-d
     * @return array ['SKU001' => ['qty' => 10, 'value' => 500000], ...]
     */
    private static function get_movements_range(int $blog_id, string $from_date, string $to_date): array {
        return [];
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
     * TẠM THỜI: Không dùng snapshot
     *
     * @param int $blog_id
     * @return array|null
     */
    public static function get_snapshot_metadata(int $blog_id = 0): ?array {
        return null;
    }
}
