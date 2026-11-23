<?php

defined('ABSPATH') || exit;

/**
 * Báo cáo bán hàng theo cây danh mục, chỉ đọc dữ liệu của shop hiện tại.
 */
final class TGS_POS_Category_Sales_Service
{
    public static function categories()
    {
        global $wpdb;
        $table = tgs_catalog_table('cat'); // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — bảng danh mục theo cờ của blog (tgs_catalog_table)
        if (self::exists($table) !== $table) return [];

        $rows = $wpdb->get_results(
            "SELECT global_product_cat_id AS id,
                    global_product_cat_name AS name,
                    global_product_cat_path AS path
             FROM {$table}
             WHERE is_deleted = 0
               AND global_product_cat_status = 1
             ORDER BY global_product_cat_path ASC",
            ARRAY_A
        ) ?: [];

        $path_map = [];
        foreach ($rows as $row) {
            $path = (string) ($row['path'] ?? '');
            if ($path === '') continue;
            $parts = array_values(array_filter(explode(chr(92), $path), static function ($part) {
                return trim($part) !== '';
            }));
            if (!$parts) continue;

            foreach ($parts as $index => $part) {
                $current_path = implode(chr(92), array_slice($parts, 0, $index + 1));
                if (isset($path_map[$current_path])) continue;
                $path_map[$current_path] = [
                    'id' => 0,
                    'name' => (string) $part,
                    'path' => $current_path,
                    'depth' => $index,
                ];
            }

            // Dùng tên/id chính thức khi node có bản ghi trong bảng danh mục.
            if (isset($path_map[$path])) {
                $path_map[$path]['id']   = (int) ($row['id'] ?? 0);
                $path_map[$path]['name'] = (string) ($row['name'] ?? end($parts));
            }
        }

        uasort($path_map, static function ($left, $right) {
            $lp = isset($left['path']) ? (string) $left['path'] : '';
            $rp = isset($right['path']) ? (string) $right['path'] : '';
            return strnatcasecmp($lp, $rp);
        });
        return array_values($path_map);
    }

    public static function report($from, $to, array $selected = [], array $excluded = [], $display = 'all')
    {
        if (!class_exists('TGS_POS_BCTK_Sales_Service')) return [];

        $display = in_array($display, ['qty', 'revenue', 'all'], true) ? $display : 'all';
        $selected = self::clean_paths($selected);
        $excluded = self::clean_paths($excluded);
        $rows = TGS_POS_BCTK_Sales_Service::sales($from, $to, 'all', '');
        $grouped = [];

        foreach ($rows as $row) {
            $category = (string) ($row['nhom'] ?? '');
            if (!self::matches($category, $selected, $excluded)) continue;

            $sku = (string) ($row['sku'] ?? '');
            if ($sku === '') continue;
            if (!isset($grouped[$sku])) {
                $grouped[$sku] = [
                    'sku' => $sku,
                    'ten' => (string) ($row['ten'] ?? ''),
                    'qty' => 0,
                    'doanh_thu' => 0,
                ];
            }
            $sign = !empty($row['tra_lai']) ? -1 : 1;
            $grouped[$sku]['qty'] += $sign * abs((float) ($row['qty'] ?? 0));
            $grouped[$sku]['doanh_thu'] += (float) ($row['doanh_thu'] ?? 0);
        }

        $out = array_values($grouped);
        usort($out, static function ($left, $right) {
            $sku_compare = strnatcasecmp((string) $left['sku'], (string) $right['sku']);
            return $sku_compare !== 0
                ? $sku_compare
                : strnatcasecmp((string) $left['ten'], (string) $right['ten']);
        });
        return $out;
    }

    public static function daily_report($from, $to, array $selected = [], array $excluded = [])
    {
        if (!class_exists('TGS_POS_BCTK_Sales_Service')) return [];

        $selected = self::clean_paths($selected);
        $excluded = self::clean_paths($excluded);
        $today = current_time('Y-m-d');
        if ($from > $today) return [];
        if (substr($today, 0, 7) === substr($from, 0, 7) && $to > $today) $to = $today;
        $sales = TGS_POS_BCTK_Sales_Service::sales($from, $to, 'all', '');
        $grouped = [];
        $date = new DateTime($from);
        $end = new DateTime($to);
        while ($date <= $end) {
            $key = $date->format('Y-m-d');
            $grouped[$key] = ['date' => $key, 'qty' => 0, 'doanh_thu' => 0];
            $date->modify('+1 day');
        }

        foreach ($sales as $row) {
            if (!self::matches((string) ($row['nhom'] ?? ''), $selected, $excluded)) continue;
            $day = substr((string) ($row['ngay'] ?? ''), 0, 10);
            if (!isset($grouped[$day])) continue;
            $row_qty = (float) ($row['qty'] ?? 0);
            $grouped[$day]['qty'] += !empty($row['tra_lai']) ? -abs($row_qty) : $row_qty;
            $grouped[$day]['doanh_thu'] += (float) ($row['doanh_thu'] ?? 0);
        }

        return array_values($grouped);
    }

    private static function clean_paths(array $paths)
    {
        return array_values(array_unique(array_filter(array_map(static function ($path) {
            return trim(sanitize_text_field((string) $path));
        }, $paths))));
    }

    private static function matches($product_paths, array $selected, array $excluded)
    {
        $product_paths = array_values(array_filter(array_map('trim', explode('|', (string) $product_paths))));
        if (!$selected) return true;

        foreach ($product_paths as $product_path) {
            $included = false;
            foreach ($selected as $path) {
                if ($product_path === $path || strpos($product_path, $path . chr(92)) === 0) {
                    $included = true;
                    break;
                }
            }
            if (!$included) continue;

            $blocked = false;
            foreach ($excluded as $path) {
                if ($product_path === $path || strpos($product_path, $path . chr(92)) === 0) {
                    $blocked = true;
                    break;
                }
            }
            if (!$blocked) return true;
        }
        return false;
    }

    private static function exists($table)
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    }
}
