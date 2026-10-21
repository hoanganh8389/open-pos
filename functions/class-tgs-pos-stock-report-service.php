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

        // Cộng chuyển kho global (phiếu chuyển kho mới không ghi local_ledger); mã chỉ có chuyển kho thì thêm dòng.
        if (class_exists('TGS_Global_Transfer')) {
            $gt_net = TGS_Global_Transfer::net($blog_id);
            if ($gt_net) {
                foreach ($rows as &$row) {
                    $key = (string) $row['sku'];
                    if (isset($gt_net[$key])) {
                        $row['qty'] = (float) $row['qty'] + $gt_net[$key];
                        unset($gt_net[$key]);
                    }
                }
                unset($row);
                foreach ($gt_net as $key => $q) {
                    if (trim((string) $key) !== '') {
                        $rows[] = ['sku' => (string) $key, 'qty' => $q];
                    }
                }
                usort($rows, static function ($a, $b) {
                    return strcasecmp((string) $a['sku'], (string) $b['sku']);
                });
            }
        }

        if (empty($rows)) {
            return [];
        }

        $skus = array_values(array_unique(array_filter(array_column($rows, 'sku'))));
        $info = self::product_info($skus);
        $groups = self::strategic_groups($skus);
        $limits = self::min_max($skus, $blog_id);
        $transit = self::in_transit($blog_id);

        // ĐVT BÁN của từng mã — CÙNG nguồn với cột Tồn ở ô tìm sản phẩm màn bán
        // hàng (TGS_POS_Realtime_Inventory_Ajax::get_price_unit_map): ĐVT bán
        // chính + tỉ lệ quy đổi theo bảng giá của shop.
        $pricing = class_exists('TGS_POS_Price_List')
            ? TGS_POS_Price_List::pricing_for_skus($skus, $blog_id)
            : [];

        $out = [];

        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $product = $info[$sku] ?? [];
            $group = $groups[$sku] ?? [];
            $group_label = (string) ($group['label'] ?? '');
            $qty = (float) $row['qty'];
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
                'sale_unit' => (string) ($pricing[$sku]['sale_unit'] ?? ''),
                'sale_unit_ratio' => (float) ($pricing[$sku]['sale_unit_ratio'] ?? 0),
                'sale_qty_parts' => self::sale_unit_parts(
                    $qty,
                    (float) ($pricing[$sku]['sale_unit_ratio'] ?? 0),
                    (string) ($pricing[$sku]['sale_unit'] ?? ''),
                    (string) ($product['unit'] ?? '')
                ),
                'sale_qty_text' => self::sale_unit_qty_text(
                    $qty,
                    (float) ($pricing[$sku]['sale_unit_ratio'] ?? 0),
                    (string) ($pricing[$sku]['sale_unit'] ?? ''),
                    (string) ($product['unit'] ?? '')
                ),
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
        // Cộng chuyển kho global (không còn ghi local_ledger)
        if (class_exists('TGS_Global_Transfer')) {
            foreach (TGS_Global_Transfer::net($blog_id, $skus) as $key => $q) {
                $out[(string) $key] = ($out[(string) $key] ?? 0) + (float) $q;
            }
        }
        return $out;
    }

    /**
     * TỒN THEO ĐVT BÁN — cùng cách tính với cột Tồn ở ô tìm sản phẩm màn bán
     * hàng (formatSearchStock() trong assets/js/pos-ui.js), tách thành các PHẦN
     * để màn hình tô màu riêng số / đơn vị / phần lẻ (các chị đi kiểm kho đọc
     * nhầm khi số dính liền chữ "98Lon"):
     *
     *   tồn 100 hộp, ĐVT bán Lốc_6 (tỉ lệ 6) → n=16, u=Lốc_6, r=4, ru=Hộp
     *   tồn 96 hộp                            → n=16, u=Lốc_6
     *   mã không có ĐVT lớn (tỉ lệ ≤ 1)       → n=75, u=Lon
     *   tồn ≤ 0                               → n=0 / n=-3 u=Hộp (không chia lốc)
     *
     * $qty luôn theo ĐVT NHỎ NHẤT (cột "Số lượng").
     *
     * @return array{n:string,u:string,r:string,ru:string,neg:bool}
     */
    public static function sale_unit_parts($qty, $ratio, $sale_unit, $base_unit)
    {
        $qty = (float) $qty;
        $ratio = (float) $ratio;
        $sale_unit = trim((string) $sale_unit);
        $base_unit = trim((string) $base_unit);
        $fmt = static function ($n) {
            $n = round((float) $n, 2);
            return floor($n) == $n
                ? number_format($n, 0, ',', '.')
                : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
        };
        $out = ['n' => '', 'u' => '', 'r' => '', 'ru' => '', 'neg' => $qty < 0];

        if ($qty <= 0) {
            $out['n'] = $fmt($qty);
            if ($qty < 0) {
                $out['u'] = $ratio > 1 ? $base_unit : ($sale_unit !== '' ? $sale_unit : $base_unit);
            }
            return $out;
        }

        if ($ratio <= 1) {
            $out['n'] = $fmt($qty);
            $out['u'] = $sale_unit !== '' ? $sale_unit : $base_unit;
            return $out;
        }

        $big = floor($qty / $ratio + 1e-9);
        $rem = round($qty - $big * $ratio, 2);
        $out['n'] = $fmt($big);
        $out['u'] = $sale_unit;
        if ($rem > 0) {
            $out['r'] = $fmt($rem);
            $out['ru'] = $base_unit;
        }
        return $out;
    }

    /** Bản CHỮ của sale_unit_parts() — dùng cho Xuất Excel / tooltip: "16 - Lốc_6 (+4 Hộp lẻ)" */
    public static function sale_unit_qty_text($qty, $ratio, $sale_unit, $base_unit)
    {
        $p = self::sale_unit_parts($qty, $ratio, $sale_unit, $base_unit);
        // Số âm không dùng dấu "-" ngăn cách ("-3 - Hộp" dễ đọc nhầm)
        $text = $p['n'] . ($p['u'] !== '' ? ($p['neg'] ? ' ' : ' - ') . $p['u'] : '');
        if ($p['r'] !== '') {
            $text .= ' (+' . $p['r'] . ($p['ru'] !== '' ? ' ' . $p['ru'] : '') . ' lẻ)';
        }
        return $text;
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

    /**
     * TRA MỘT MÃ khi nhân viên quét barcode ở màn Kiểm hàng (điện thoại).
     *
     * Nhận: mã hàng, mã vạch chính, mã vạch đặc biệt, hoặc mã vạch LÔ. Trả về
     * một dòng CÙNG DẠNG get_rows() — tồn theo đúng công thức + công tắc nguồn
     * tồn 'inventory_by_item' như Báo cáo tồn, tính NGAY LÚC QUÉT (không cache).
     *
     * @return array|null  null = không nhận ra mã
     */
    public static function lookup_code($code, $blog_id = null)
    {
        global $wpdb;
        $code = trim((string) $code);
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        if ($code === '' || $blog_id <= 0) {
            return null;
        }

        $names = $wpdb->base_prefix . 'global_product_name';
        $sku = '';
        if (self::table_exists($names) === $names) {
            $sku = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT global_product_sku FROM {$names}
                  WHERE global_product_sku = %s OR global_product_barcode_main = %s OR global_product_special_barcode = %s
                  ORDER BY (global_product_sku = %s) DESC LIMIT 1",
                $code, $code, $code, $code
            ));
            if ($sku === '') {
                // Mã vạch LÔ. Bảng lô lưu id sản phẩm ở local_product_name_id (= id global,
                // xem docs global-product-flow) — global_product_name_id thường để trống.
                $lots = $wpdb->base_prefix . 'global_product_lots';
                if (self::table_exists($lots) === $lots) {
                    $sku = (string) $wpdb->get_var($wpdb->prepare(
                        "SELECT n.global_product_sku FROM {$lots} l
                           INNER JOIN {$names} n
                                   ON n.global_product_name_id = COALESCE(NULLIF(l.global_product_name_id, 0), l.local_product_name_id)
                          WHERE l.global_product_lot_barcode = %s LIMIT 1",
                        $code
                    ));
                }
            }
        }
        if ($sku === '') {
            return null;
        }

        $local = self::local_qty_for_skus([$sku], $blog_id);
        $qty = (float) ($local[$sku] ?? 0);

        $info = self::product_info([$sku]);
        $product = $info[$sku] ?? [];
        $pricing = class_exists('TGS_POS_Price_List') ? TGS_POS_Price_List::pricing_for_skus([$sku], $blog_id) : [];
        $ratio = (float) ($pricing[$sku]['sale_unit_ratio'] ?? 0);
        $sale_unit = (string) ($pricing[$sku]['sale_unit'] ?? '');
        $unit = (string) ($product['unit'] ?? '');

        return [
            'sku'            => $sku,
            'code'           => $code,
            'name'           => (string) ($product['name'] ?? ''),
            'alias'          => (string) ($product['alias'] ?? ''),
            'qty'            => $qty,
            'unit'           => $unit,
            'sale_unit'      => $sale_unit,
            'sale_qty_parts' => self::sale_unit_parts($qty, $ratio, $sale_unit, $unit),
            'sale_qty_text'  => self::sale_unit_qty_text($qty, $ratio, $sale_unit, $unit),
        ];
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

        // ĐVT NHỎ NHẤT = dòng tỉ lệ 1 của BẢNG GỐC (unit_base), không phải
        // global_product_unit — xem TGS_POS_Price_List::base_units_for_skus().
        $base_units = class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_units_for_skus')
            ? TGS_POS_Price_List::base_units_for_skus($skus)
            : [];

        $map = [];
        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $row['price'] = isset($pricing[$sku]) ? (float) $pricing[$sku]['price'] : 0.0;
            if (isset($base_units[$sku])) {
                $row['unit'] = $base_units[$sku];
            }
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

        // Phiếu chuyển kho global bên đi đã duyệt xuất, website này chưa nhận (chưa từ chối).
        if (class_exists('TGS_Global_Transfer') && TGS_Global_Transfer::ready()) {
            $gt_rows = $wpdb->get_results($wpdb->prepare(
                'SELECT i.sku, COALESCE(SUM(i.quantity), 0) AS qty
                   FROM ' . TGS_Global_Transfer::table() . ' t
                   INNER JOIN ' . TGS_Global_Transfer::item_table() . ' i ON i.transfer_id = t.transfer_id AND i.is_deleted = 0
                  WHERE t.to_blog_id = %d AND t.is_deleted = 0 AND t.export_status = 1 AND t.import_status = 0
                  GROUP BY i.sku',
                (int) $blog_id
            ), ARRAY_A) ?: [];
            foreach ($gt_rows as $row) {
                $map[(string) $row['sku']] = ($map[(string) $row['sku']] ?? 0) + (float) $row['qty'];
            }
        }
        return $map;
    }
}
