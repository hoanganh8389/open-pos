<?php

defined('ABSPATH') || exit;

/**
 * Independent stock report service for the current POS site.
 * The formulas mirror the stock report without loading tgs-bc-tk.
 */
final class TGS_POS_Stock_Report_Service
{
    private const ITEM_IMPORT = 1;
    private const ITEM_EXPORT = 2;
    private const ITEM_PURCHASE_ORDER = 9;
    private const APPROVED = 1;

    public static function get_rows($blog_id = null, $search = '')
    {
        global $wpdb;

        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        if ($blog_id <= 0) {
            return [];
        }

        $prefix = $wpdb->get_blog_prefix($blog_id);
        $items = $prefix . 'local_ledger_item';
        $ledgers = $prefix . 'local_ledger';
        if (self::table_exists($items) !== $items || self::table_exists($ledgers) !== $ledgers) {
            return [];
        }

        $where = [
            'li.local_product_sku IS NOT NULL',
            "li.local_product_sku <> ''",
            '(li.is_deleted = 0 OR li.is_deleted IS NULL)',
            '(l.is_deleted = 0 OR l.is_deleted IS NULL)',
            '(li.local_ledger_item_type IS NULL OR li.local_ledger_item_type <> %d)',
            'l.local_ledger_approver_status = %d',
        ];
        $params = [self::ITEM_PURCHASE_ORDER, self::APPROVED];

        $search = trim((string) $search);

        $sql = "SELECT li.local_product_sku AS sku,
                       COALESCE(SUM(CASE
                           WHEN li.local_ledger_item_type = %d THEN ABS(li.quantity)
                           WHEN li.local_ledger_item_type = %d THEN -ABS(li.quantity)
                           ELSE COALESCE(li.quantity, 0)
                       END), 0) AS qty
                  FROM {$items} li
                  LEFT JOIN {$ledgers} l ON l.local_ledger_id = li.local_ledger_id
                 WHERE " . implode(' AND ', $where) . '
                 GROUP BY li.local_product_sku
                 ORDER BY li.local_product_sku ASC';

        $rows = $wpdb->get_results($wpdb->prepare($sql, self::ITEM_IMPORT, self::ITEM_EXPORT, ...$params), ARRAY_A) ?: [];
        if (empty($rows)) {
            return [];
        }

        $skus = array_values(array_unique(array_filter(array_column($rows, 'sku'))));
        $info = self::product_info($skus);
        $groups = self::strategic_groups($skus);
        $limits = self::min_max($skus, $blog_id);
        $transit = self::in_transit($blog_id);

        // NGUỒN TỒN theo cấu hình module 'inventory_by_item' (Nguồn dữ liệu module): shop BẬT ĐẨY ->
        // lấy TỒN HTsoft (gốc), lỗi/tắt đẩy/chế độ local -> giữ tồn local. NULL = giữ local.
        $ht_qty = class_exists('TGS_POS_HTsoft_Invoice_Push')
            ? TGS_POS_HTsoft_Invoice_Push::stock_via_registry($skus)
            : null;

        $out = [];

        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $product = $info[$sku] ?? [];
            $group = $groups[$sku] ?? [];
            $group_label = (string) ($group['label'] ?? '');
            $qty = (is_array($ht_qty) && array_key_exists($sku, $ht_qty))
                ? (float) $ht_qty[$sku]
                : (float) $row['qty'];
            $max = array_key_exists('max', $limits[$sku] ?? []) ? (float) $limits[$sku]['max'] : null;
            $min = array_key_exists('min', $limits[$sku] ?? []) ? (float) $limits[$sku]['min'] : null;
            $out[] = [
                'sku' => $sku,
                'name' => (string) ($product['name'] ?? ''),
                'alias' => (string) ($product['alias'] ?? ''),
                'qty' => $qty,
                'price' => (float) ($product['price'] ?? 0),
                'amount' => $qty * (float) ($product['price'] ?? 0),
                'in_transit' => (float) ($transit[$sku] ?? 0),
                'max' => $max,
                'min' => $min,
                'need' => $max === null ? null : $max - $qty,
                'unit' => (string) ($product['unit'] ?? ''),
                'strategic_groups' => $group_label !== '' ? [$group_label] : [],
                'strategic_group_path' => (string) ($group['path'] ?? ''),
                'strategic_sort_order' => (int) ($group['sort_order'] ?? PHP_INT_MAX),
            ];
        }

        if ($search !== '') {
            $needle = function_exists('mb_strtolower') ? mb_strtolower($search, 'UTF-8') : strtolower($search);
            $out = array_values(array_filter($out, static function ($row) use ($needle) {
                $haystack = implode(' ', [$row['sku'], $row['name'], $row['alias']]);
                $haystack = function_exists('mb_strtolower') ? mb_strtolower($haystack, 'UTF-8') : strtolower($haystack);
                return strpos($haystack, $needle) !== false;
            }));
        }

        return $out;
    }

    /**
     * TỒN BTsoft (local ledger) của các mã — ĐÚNG công thức get_rows() của Báo cáo tồn kho
     * (loại 1 +ABS, loại 2 −ABS, loại khác cộng THEO DẤU — vd 21 điều chỉnh ±; bỏ 9 đơn đặt mua;
     * chỉ phiếu ĐÃ DUYỆT; bỏ dòng/phiếu ĐÃ XOÁ). Đơn vị NHỎ NHẤT. KHÔNG phủ tồn HTsoft.
     * Dùng cho chốt tồn khi tạo đơn (TGS_POS_Order_Handler::stock_shortages).
     * @return array<string,float> sku => qty (mã không có dòng nào → không có key = 0)
     */
    public static function local_qty_for_skus(array $skus, $blog_id = null)
    {
        global $wpdb;
        $skus = array_values(array_unique(array_filter(array_map(static function ($s) {
            return trim((string) $s);
        }, $skus))));
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        if (!$skus || $blog_id <= 0) {
            return [];
        }
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $items = $prefix . 'local_ledger_item';
        $ledgers = $prefix . 'local_ledger';
        if (self::table_exists($items) !== $items || self::table_exists($ledgers) !== $ledgers) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        $sql = "SELECT li.local_product_sku AS sku,
                       COALESCE(SUM(CASE
                           WHEN li.local_ledger_item_type = %d THEN ABS(li.quantity)
                           WHEN li.local_ledger_item_type = %d THEN -ABS(li.quantity)
                           ELSE COALESCE(li.quantity, 0)
                       END), 0) AS qty
                  FROM {$items} li
                  LEFT JOIN {$ledgers} l ON l.local_ledger_id = li.local_ledger_id
                 WHERE li.local_product_sku IN ({$ph})
                   AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                   AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                   AND (li.local_ledger_item_type IS NULL OR li.local_ledger_item_type <> %d)
                   AND l.local_ledger_approver_status = %d
                 GROUP BY li.local_product_sku";
        $rows = $wpdb->get_results($wpdb->prepare(
            $sql,
            array_merge([self::ITEM_IMPORT, self::ITEM_EXPORT], $skus, [self::ITEM_PURCHASE_ORDER, self::APPROVED])
        ), ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['sku']] = (float) $r['qty'];
        }
        return $out;
    }

    private static function strategic_groups(array $skus)
    {
        global $wpdb;

        $mapping_table = $wpdb->base_prefix . 'global_product_sci_mapping';
        $group_table = $wpdb->base_prefix . 'global_sci';
        if (
            empty($skus) ||
            self::table_exists($mapping_table) !== $mapping_table ||
            self::table_exists($group_table) !== $group_table
        ) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.sku, m.global_sci_id, s.sci_code, s.name, s.path
               FROM {$mapping_table} m
               INNER JOIN {$group_table} s ON s.id = m.global_sci_id
              WHERE m.sku IN ({$placeholders})
                AND m.global_sci_id > 0
                AND (s.is_deleted = 0 OR s.is_deleted IS NULL)",
            ...$skus
        ), ARRAY_A) ?: [];

        $group_order = [];
        foreach ($rows as $row) {
            $group_id = (int) ($row['global_sci_id'] ?? 0);
            if ($group_id > 0 && !isset($group_order[$group_id])) {
                $group_order[$group_id] = self::normalize_group_path($row['path'] ?? '');
            }
        }
        asort($group_order, SORT_STRING);
        $group_order = array_flip(array_keys($group_order));

        $map = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $group_id = (int) ($row['global_sci_id'] ?? 0);
            if ($sku === '' || $group_id <= 0 || isset($map[$sku])) {
                continue;
            }
            $name = trim((string) ($row['name'] ?? ''));
            $code = trim((string) ($row['sci_code'] ?? ''));
            $label = $name !== '' && $code !== '' ? $code . ' - ' . $name : ($name ?: ($code ?: trim((string) ($row['path'] ?? ''))));
            $map[$sku] = [
                'label' => $label,
                'path' => trim((string) ($row['path'] ?? '')),
                'sort_order' => (int) ($group_order[$group_id] ?? PHP_INT_MAX),
            ];
        }

        return $map;
    }

    private static function normalize_group_path($path)
    {
        $segments = array_values(array_filter(array_map('trim', explode('/', str_replace('\\', '/', trim((string) $path)))), 'strlen'));
        $segments = array_map(static function ($segment) {
            return function_exists('mb_strtolower') ? mb_strtolower($segment, 'UTF-8') : strtolower($segment);
        }, $segments);
        return empty($segments) ? 'zzz' : implode('/', $segments);
    }

    private static function table_exists($table)
    {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    }

    private static function product_info(array $skus)
    {
        global $wpdb;
        $table = $wpdb->base_prefix . 'global_product_name';
        if (self::table_exists($table) !== $table || empty($skus)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT global_product_sku AS sku, global_product_name AS name,
                    global_product_barcode_main AS alias, global_product_unit AS unit
               FROM {$table} WHERE global_product_sku IN ({$placeholders})",
            ...$skus
        ), ARRAY_A) ?: [];

        // Giá tồn kho tính theo BẢNG GIÁ của website (ĐVT nhỏ nhất),
        // không dùng global_product_price_after_tax nữa.
        $pricing = class_exists('TGS_POS_Price_List')
            ? TGS_POS_Price_List::pricing_for_skus($skus)
            : [];

        $map = [];
        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $row['price'] = isset($pricing[$sku]) ? (float) $pricing[$sku]['price'] : 0.0;
            $map[$sku] = $row;
        }
        return $map;
    }

    private static function min_max(array $skus, $blog_id)
    {
        global $wpdb;
        $table = $wpdb->base_prefix . 'global_sku_stock_config';
        if (self::table_exists($table) !== $table || empty($skus)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT product_sku, min_qty, max_qty FROM {$table}
              WHERE product_sku IN ({$placeholders}) AND blog_id = %d
                AND (is_deleted = 0 OR is_deleted IS NULL) AND is_active = 1",
            ...array_merge($skus, [(int) $blog_id])
        ), ARRAY_A) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['product_sku']] = [
                'min' => (float) $row['min_qty'],
                'max' => (float) $row['max_qty'],
            ];
        }
        return $map;
    }

    private static function in_transit($blog_id)
    {
        global $wpdb;
        $prefix = $wpdb->get_blog_prefix((int) $blog_id);
        $items = $prefix . 'local_ledger_item';
        $ledgers = $prefix . 'local_ledger';
        if (self::table_exists($items) !== $items || self::table_exists($ledgers) !== $ledgers) {
            return [];
        }

        $rows = $wpdb->get_results(
            "SELECT li.local_product_sku AS sku, COALESCE(SUM(ABS(li.quantity)), 0) AS qty
               FROM {$ledgers} imp
               INNER JOIN {$ledgers} parent ON parent.local_ledger_id = imp.local_ledger_parent_id
               INNER JOIN {$items} li ON li.local_ledger_id = imp.local_ledger_id
              WHERE imp.local_ledger_type = 1
                AND (imp.local_ledger_approver_status IS NULL OR imp.local_ledger_approver_status = 0)
                AND parent.local_ledger_type = 13
                AND (parent.local_ledger_approver_status IS NULL OR parent.local_ledger_approver_status = 0)
                AND (imp.is_deleted = 0 OR imp.is_deleted IS NULL)
                AND (parent.is_deleted = 0 OR parent.is_deleted IS NULL)
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                AND li.local_product_sku IS NOT NULL AND li.local_product_sku <> ''
              GROUP BY li.local_product_sku",
            ARRAY_A
        ) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['sku']] = (float) $row['qty'];
        }
        return $map;
    }
}
