<?php

defined('ABSPATH') || exit;

/**
 * Read-only BC_TK sales services for the current POS shop.
 * This intentionally does not load tgs-bc-tk or TGS_Money.
 */
final class TGS_POS_BCTK_Sales_Service
{
    private const APPROVED = 1;

    /**
     * Stock ledger for the current POS shop only.
     * The classification mirrors bctk-ledger but does not load tgs-bc-tk.
     */
    public static function ledger($from, $to, $search = '')
    {
        global $wpdb;

        $tables = self::tables();
        if (!$tables) return [];

        [$from, $to] = self::dates($from, $to);
        $date_from = $from . ' 00:00:00';
        $date_to = $to . ' 23:59:59';
        $item_import = 1;
        $item_export = 2;
        $item_return = 3;
        $item_purchase_order = 9;
        $item_adjustment = 21;
        $delta = "CASE
                    WHEN li.local_ledger_item_type = {$item_import} THEN ABS(li.quantity)
                    WHEN li.local_ledger_item_type = {$item_export} THEN -ABS(li.quantity)
                    ELSE COALESCE(li.quantity, 0)
                  END";
        $in_range = 'li.created_at BETWEEN %s AND %s';

        $sql = "SELECT li.local_product_sku AS sku,
                       COALESCE(SUM(CASE WHEN {$in_range} THEN {$delta} ELSE 0 END), 0) AS net_period,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_import}
                           AND l.local_ledger_parent_id IS NULL
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS nhap,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_return}
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS nhap_lai,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_import}
                           AND p.local_ledger_type = 13
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS nhap_nb,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_export}
                           AND p.local_ledger_type = 10
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS xuat_ban,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_export}
                           AND p.local_ledger_type = 12
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS xuat_nb,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_export}
                           AND p.local_ledger_type = 16
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS xuat_tra,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_export}
                           AND l.local_ledger_parent_id IS NULL
                           THEN ABS(li.quantity) ELSE 0 END), 0) AS xuat_dc,
                       COALESCE(SUM(CASE WHEN {$in_range}
                           AND li.local_ledger_item_type = {$item_adjustment}
                           THEN COALESCE(li.quantity, 0) ELSE 0 END), 0) AS dc_signed,
                       COALESCE(SUM(CASE WHEN li.created_at <= %s THEN {$delta} ELSE 0 END), 0) AS ton_cuoi
                  FROM {$tables['item']} li
                  LEFT JOIN {$tables['ledger']} l ON l.local_ledger_id = li.local_ledger_id
                  LEFT JOIN {$tables['ledger']} p ON p.local_ledger_id = l.local_ledger_parent_id
                 WHERE li.local_product_sku IS NOT NULL
                   AND li.local_product_sku <> ''
                   AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                   AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                   AND (li.local_ledger_item_type IS NULL OR li.local_ledger_item_type <> {$item_purchase_order})
                   AND l.local_ledger_approver_status = %d
                 GROUP BY li.local_product_sku
                 ORDER BY li.local_product_sku ASC";

        $params = [];
        for ($index = 0; $index < 9; $index++) {
            $params[] = $date_from;
            $params[] = $date_to;
        }
        $params[] = $date_to;
        $params[] = self::APPROVED;
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
        $rows = self::merge_global_transfer_ledger($rows, $from, $to);
        $products = self::product_info(array_column($rows, 'sku'));
        $out = [];

        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $ton_cuoi = (float) $row['ton_cuoi'];
            $net = (float) $row['net_period'];
            $classified = (float) $row['nhap'] + (float) $row['nhap_lai'] + (float) $row['nhap_nb']
                - (float) $row['xuat_nb'] - (float) $row['xuat_ban'] - (float) $row['xuat_tra']
                - (float) $row['xuat_dc'] + (float) $row['dc_signed'];
            $product = $products[$sku] ?? [];
            $out[] = [
                'sku' => $sku,
                'ten' => (string) ($product['name'] ?? ''),
                'ton_dau' => $ton_cuoi - $net,
                'nhap' => (float) $row['nhap'],
                'nhap_lai' => (float) $row['nhap_lai'],
                'nhap_nb' => (float) $row['nhap_nb'],
                'xuat_nb' => (float) $row['xuat_nb'],
                'xuat_ban' => (float) $row['xuat_ban'],
                'xuat_tra' => (float) $row['xuat_tra'],
                'xuat_dc' => (float) $row['xuat_dc'],
                'dc_signed' => (float) $row['dc_signed'],
                'khac' => $net - $classified,
                'ton_cuoi' => $ton_cuoi,
                'dvt' => (string) ($product['unit'] ?? ''),
            ];
        }

        usort($out, static function ($left, $right) {
            $by_sku = strcasecmp((string) ($left['sku'] ?? ''), (string) ($right['sku'] ?? ''));
            return $by_sku !== 0
                ? $by_sku
                : strcasecmp((string) ($left['ten'] ?? ''), (string) ($right['ten'] ?? ''));
        });
        return self::filter($out, $search, ['sku', 'ten', 'dvt']);
    }

    /**
     * MÃ HÀNG CÓ PHÁT SINH trong kỳ — dùng cho nút "Kiểm đặc biệt" ở Báo cáo tồn kho.
     *
     * "Có phát sinh" = có ÍT NHẤT MỘT dòng phiếu (đã duyệt, chưa xoá, không phải
     * đơn đặt mua) trong kỳ — tức mọi cột nằm giữa Tồn đầu và Tồn cuối của màn
     * "Sổ kho theo mặt hàng" (ledger()). KHÔNG xét "tồn cuối khác tồn đầu": bán 1
     * rồi khách trả lại 1 thì tồn không đổi nhưng hàng đã qua tay → vẫn phải kiểm.
     *
     * @return array<string,array> sku => ['lines' => số dòng phiếu, 'summary' => "Bán 3 · Nhập 10 · ĐC +2", 'ton_dau','ton_cuoi']
     */
    public static function moved_skus($from, $to)
    {
        global $wpdb;
        $tables = self::tables();
        if (!$tables) return [];
        [$from, $to] = self::dates($from, $to);

        $counts = $wpdb->get_results($wpdb->prepare(
            "SELECT li.local_product_sku AS sku, COUNT(*) AS n
               FROM {$tables['item']} li
               LEFT JOIN {$tables['ledger']} l ON l.local_ledger_id = li.local_ledger_id
              WHERE li.local_product_sku IS NOT NULL AND li.local_product_sku <> ''
                AND li.created_at BETWEEN %s AND %s
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND (li.local_ledger_item_type IS NULL OR li.local_ledger_item_type <> 9)
                AND l.local_ledger_approver_status = %d
              GROUP BY li.local_product_sku",
            $from . ' 00:00:00',
            $to . ' 23:59:59',
            self::APPROVED
        ), ARRAY_A) ?: [];
        // Dòng chuyển kho global trong kỳ (không còn ghi local_ledger_item) cũng là phát sinh
        if (class_exists('TGS_Global_Transfer')) {
            $gt_counts = $wpdb->get_results($wpdb->prepare(
                "SELECT m.sku, COUNT(*) AS n FROM (" . TGS_Global_Transfer::movements_sql(get_current_blog_id()) . ") m
                  WHERE m.sku IS NOT NULL AND m.sku <> '' AND m.move_date BETWEEN %s AND %s
                  GROUP BY m.sku",
                $from,
                $to
            ), ARRAY_A) ?: [];
            $count_index = [];
            foreach ($counts as $i => $c) {
                $count_index[(string) $c['sku']] = $i;
            }
            foreach ($gt_counts as $c) {
                $sku = (string) $c['sku'];
                if (isset($count_index[$sku])) {
                    $counts[$count_index[$sku]]['n'] = (int) $counts[$count_index[$sku]]['n'] + (int) $c['n'];
                } else {
                    $counts[] = ['sku' => $sku, 'n' => (int) $c['n']];
                }
            }
        }
        if (!$counts) return [];

        $ledger = [];
        foreach (self::ledger($from, $to) as $row) {
            $ledger[(string) $row['sku']] = $row;
        }
        $labels = [
            'nhap' => 'Nhập', 'nhap_lai' => 'Nhập lại', 'nhap_nb' => 'Nhập NB',
            'xuat_nb' => 'Xuất NB', 'xuat_ban' => 'Bán', 'xuat_tra' => 'Xuất trả',
            'xuat_dc' => 'Xuất ĐC', 'dc_signed' => 'ĐC', 'khac' => 'Khác',
        ];
        $fmt = static function ($n) {
            $n = round((float) $n, 2);
            return floor($n) == $n ? number_format($n, 0, ',', '.') : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
        };

        $out = [];
        foreach ($counts as $c) {
            $sku = (string) $c['sku'];
            $r = $ledger[$sku] ?? [];
            $parts = [];
            foreach ($labels as $k => $label) {
                $v = (float) ($r[$k] ?? 0);
                if (abs($v) < 0.0001) continue;
                $parts[] = $label . ' ' . (in_array($k, ['dc_signed', 'khac'], true) && $v > 0 ? '+' : '') . $fmt($v);
            }
            $out[$sku] = [
                'lines'    => (int) $c['n'],
                // Mọi cột bù trừ về 0 (vd điều chỉnh +1 rồi −1) vẫn là có phát sinh
                'summary'  => $parts ? implode(' · ', $parts) : ((int) $c['n'] . ' dòng phiếu, bù trừ về 0'),
                'ton_dau'  => (float) ($r['ton_dau'] ?? 0),
                'ton_cuoi' => (float) ($r['ton_cuoi'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * THẺ KHO CHI TIẾT 1 mã hàng: từng giao dịch nhập/xuất (bán, nội bộ, điều chỉnh, hoàn…) trong kỳ,
     * kèm phiếu (ưu tiên phiếu cha) + tồn lũy kế. Công thức tồn KHỚP get_inventory_for_skus (BTsoft chuẩn):
     * item_type 1/3/21 CỘNG, 2 TRỪ; chỉ phiếu APPROVED; loại type 9 (đơn đặt).
     * Trả ['ton_dau','ton_cuoi','rows'=>[...],'product'=>['sku','ten','dvt']].
     */
    public static function stock_card($sku, $from, $to)
    {
        global $wpdb;
        $sku = trim((string) $sku);
        $tables = self::tables();
        if (!$tables || $sku === '') {
            return ['ton_dau' => 0, 'ton_cuoi' => 0, 'rows' => [], 'product' => null];
        }

        [$from, $to] = self::dates($from, $to);
        $date_from = $from . ' 00:00:00';
        $date_to = $to . ' 23:59:59';

        // Lấy MỌI giao dịch của mã <= hết kỳ (để tính tồn đầu từ phần trước kỳ), sắp theo thời gian.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT li.local_ledger_item_id AS item_id, li.created_at AS ngay,
                    li.local_ledger_item_type AS item_type, li.quantity AS qty,
                    COALESCE(li.price, 0) AS price, li.local_ledger_item_unit_name AS dvt_ban,
                    l.local_ledger_id AS ledger_id, l.local_ledger_code AS ledger_code,
                    l.local_ledger_type AS ledger_type, l.local_ledger_note AS ledger_note,
                    l.local_ledger_code_source AS code_source, l.local_ledger_parent_id AS parent_id,
                    p.local_ledger_id AS p_id, p.local_ledger_code AS p_code, p.local_ledger_type AS p_type
               FROM {$tables['item']} li
               LEFT JOIN {$tables['ledger']} l ON l.local_ledger_id = li.local_ledger_id
               LEFT JOIN {$tables['ledger']} p ON p.local_ledger_id = l.local_ledger_parent_id
              WHERE li.local_product_sku = %s
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND li.local_ledger_item_type IN (1,2,3,21)
                AND l.local_ledger_approver_status = %d
                AND li.created_at <= %s
              ORDER BY li.created_at ASC, li.local_ledger_item_id ASC",
            $sku, self::APPROVED, $date_to
        ), ARRAY_A) ?: [];

        // Chuyển kho global (không còn ghi local_ledger_item): xuất theo ngày phiếu, nhập theo lúc duyệt nhận.
        if (class_exists('TGS_Global_Transfer')) {
            $gt_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT m.item_id, m.kind, m.qty, m.price, m.move_date, t.transfer_code, t.import_approved_at
                   FROM (" . TGS_Global_Transfer::movements_sql(get_current_blog_id()) . ") m
                   JOIN " . TGS_Global_Transfer::table() . " t ON t.transfer_id = m.transfer_id
                  WHERE m.sku = %s AND m.move_date <= %s",
                $sku, $to
            ), ARRAY_A) ?: [];
            foreach ($gt_rows as $g) {
                $is_in = (string) $g['kind'] === 'transfer_in';
                $rows[] = [
                    'item_id' => 0, 'ngay' => $is_in && !empty($g['import_approved_at']) ? (string) $g['import_approved_at'] : $g['move_date'] . ' 00:00:00',
                    'item_type' => $is_in ? 1 : 2, 'qty' => abs((float) $g['qty']), 'price' => (float) $g['price'], 'dvt_ban' => '',
                    'ledger_id' => 0, 'ledger_code' => (string) $g['transfer_code'], 'ledger_type' => null, 'ledger_note' => '',
                    'code_source' => '', 'parent_id' => 0, 'p_id' => 0, 'p_code' => '', 'p_type' => null,
                    'gt_label' => $is_in ? 'Nhập chuyển kho' : 'Xuất chuyển kho',
                ];
            }
            if ($gt_rows) {
                usort($rows, static function ($a, $b) {
                    return strcmp((string) $a['ngay'], (string) $b['ngay']) ?: ((int) $a['item_id'] <=> (int) $b['item_id']);
                });
            }
        }

        // Tồn đầu = cộng dồn phần TRƯỚC kỳ.
        $ton_dau = 0.0;
        foreach ($rows as $r) {
            if ((string) $r['ngay'] < $date_from) {
                $ton_dau += self::stock_delta((int) $r['item_type'], (float) $r['qty']);
            }
        }

        $running = $ton_dau;
        $out = [];
        foreach ($rows as $r) {
            if ((string) $r['ngay'] < $date_from) {
                continue;
            }
            $delta = self::stock_delta((int) $r['item_type'], (float) $r['qty']);
            $running += $delta;

            $has_parent = (int) ($r['parent_id'] ?? 0) > 0;
            $dien_giai = isset($r['gt_label']) ? $r['gt_label'] : self::txn_label($r);
            // Xuất điều chỉnh: đính kèm lý do (parse từ note) để dễ đối chiếu.
            if ((int) $r['item_type'] === 2 && !$has_parent) {
                $reason = self::parse_adjustment_reason((string) $r['ledger_note']);
                if ($reason !== '') {
                    $dien_giai .= ' · ' . $reason;
                }
            }

            $out[] = [
                'ngay'        => (string) $r['ngay'],
                'phieu'       => (string) ($has_parent ? $r['p_code'] : $r['ledger_code']),
                'phieu_id'    => (int) ($has_parent ? $r['p_id'] : $r['ledger_id']),
                'code_source' => (string) ($r['code_source'] ?? ''),
                'dien_giai'   => $dien_giai,
                'nhap'        => $delta > 0 ? $delta : 0,
                'xuat'        => $delta < 0 ? -$delta : 0,
                'don_gia'     => (float) $r['price'],
                'ton_luy_ke'  => $running,
            ];
        }

        $product = self::product_info([$sku]);
        $p = $product[$sku] ?? [];
        return [
            'ton_dau'  => $ton_dau,
            'ton_cuoi' => $running,
            'rows'     => $out,
            'product'  => ['sku' => $sku, 'ten' => (string) ($p['name'] ?? ''), 'dvt' => (string) ($p['unit'] ?? '')],
        ];
    }

    /** Chi tiết 1 phiếu (cha) để review nhanh ý nghĩa: loại phiếu, khách, ghi chú, mã HTsoft + dòng hàng. */
    public static function doc_detail($ledger_id)
    {
        global $wpdb;
        $ledger_id = (int) $ledger_id;
        $tables = self::tables();
        if (!$tables || $ledger_id <= 0) {
            return null;
        }

        $person_join = $tables['person']
            ? "LEFT JOIN {$tables['person']} pe ON pe.local_ledger_person_id = l.local_ledger_person_id" : '';
        $person_cols = $tables['person']
            ? "COALESCE(pe.local_ledger_person_code,'') AS kh_ma, COALESCE(pe.local_ledger_person_name,'') AS kh_ten, COALESCE(pe.local_ledger_person_phone,'') AS kh_dt,"
            : "'' AS kh_ma, '' AS kh_ten, '' AS kh_dt,";

        $l = $wpdb->get_row($wpdb->prepare(
            "SELECT l.local_ledger_id AS id, l.local_ledger_code AS code, l.local_ledger_type AS type,
                    l.local_ledger_note AS note, l.local_ledger_code_source AS code_source,
                    l.local_ledger_total_amount AS total, l.created_at AS ngay,
                    {$person_cols} pcode.local_ledger_code AS parent_code
               FROM {$tables['ledger']} l
               {$person_join}
               LEFT JOIN {$tables['ledger']} pcode ON pcode.local_ledger_id = l.local_ledger_parent_id
              WHERE l.local_ledger_id = %d",
            $ledger_id
        ), ARRAY_A);
        if (!$l) {
            return null;
        }

        // Dòng hàng: phiếu tự có (xuất điều chỉnh) HOẶC nằm ở ledger CON (bán/chuyển kho — item gắn vào con).
        $items = $wpdb->get_results($wpdb->prepare(
            "SELECT li.local_product_sku AS sku, li.local_ledger_item_unit_name AS dvt, li.quantity AS qty,
                    COALESCE(li.price,0) AS price, li.local_ledger_item_type AS item_type
               FROM {$tables['item']} li
               JOIN {$tables['ledger']} l ON l.local_ledger_id = li.local_ledger_id
              WHERE (li.local_ledger_id = %d OR l.local_ledger_parent_id = %d)
                AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND li.local_ledger_item_type IN (1,2,3,21)
              ORDER BY li.local_ledger_item_id ASC",
            $ledger_id, $ledger_id
        ), ARRAY_A) ?: [];
        $info = self::product_info(array_column($items, 'sku'));
        foreach ($items as &$it) {
            $it['ten'] = (string) ($info[(string) $it['sku']]['name'] ?? '');
            $it['qty'] = (float) $it['qty'];
            $it['price'] = (float) $it['price'];
        }
        unset($it);

        return [
            'code'        => (string) $l['code'],
            'type_label'  => self::ledger_type_label((int) $l['type']),
            'ngay'        => (string) $l['ngay'],
            'code_source' => (string) ($l['code_source'] ?? ''),
            'note'        => self::clean_reason_note((string) ($l['note'] ?? '')),
            'total'       => (float) $l['total'],
            'khach'       => ['ma' => (string) $l['kh_ma'], 'ten' => (string) $l['kh_ten'], 'dt' => (string) $l['kh_dt']],
            'items'       => $items,
        ];
    }

    /**
     * Cộng chuyển kho global (wp_global_transfer — không còn ghi local_ledger) vào sổ kho theo mặt hàng: nhận = Nhập NB,
     * xuất = Xuất NB trong kỳ, tồn cuối cộng số ròng đến hết kỳ; mã chỉ có chuyển kho thì thêm dòng mới.
     */
    private static function merge_global_transfer_ledger(array $rows, $from, $to)
    {
        if (!class_exists('TGS_Global_Transfer')) {
            return $rows;
        }
        $blog_id = get_current_blog_id();
        $gt_io = TGS_Global_Transfer::in_out($blog_id, $from, $to);
        $gt_end = TGS_Global_Transfer::net($blog_id, [], 'sku', $to);
        if (!$gt_io && !$gt_end) {
            return $rows;
        }
        $index = [];
        foreach ($rows as $i => $row) {
            $index[(string) $row['sku']] = $i;
        }
        $zero = ['net_period' => 0, 'nhap' => 0, 'nhap_lai' => 0, 'nhap_nb' => 0, 'xuat_ban' => 0, 'xuat_nb' => 0, 'xuat_tra' => 0, 'xuat_dc' => 0, 'dc_signed' => 0, 'ton_cuoi' => 0];
        foreach (array_unique(array_merge(array_map('strval', array_keys($gt_io)), array_map('strval', array_keys($gt_end)))) as $sku) {
            if (trim($sku) === '') {
                continue;
            }
            if (!isset($index[$sku])) {
                $index[$sku] = count($rows);
                $rows[] = ['sku' => $sku] + $zero;
            }
            $i = $index[$sku];
            $in = (float) ($gt_io[$sku]['in'] ?? 0);
            $out = (float) ($gt_io[$sku]['out'] ?? 0);
            $rows[$i]['nhap_nb'] = (float) $rows[$i]['nhap_nb'] + $in;
            $rows[$i]['xuat_nb'] = (float) $rows[$i]['xuat_nb'] + $out;
            $rows[$i]['net_period'] = (float) $rows[$i]['net_period'] + $in - $out;
            $rows[$i]['ton_cuoi'] = (float) $rows[$i]['ton_cuoi'] + (float) ($gt_end[$sku] ?? 0);
        }
        return $rows;
    }

    /** Delta tồn theo item_type — KHỚP get_inventory_for_skus: 1/3/21 cộng, 2 trừ. */
    private static function stock_delta($item_type, $qty)
    {
        $qty = (float) $qty;
        return ((int) $item_type === 2) ? -$qty : $qty;
    }

    /** Nhãn giao dịch cho thẻ kho (dựa item_type + loại phiếu cha). */
    private static function txn_label(array $r)
    {
        $it = (int) $r['item_type'];
        $pt = ($r['p_type'] === null || $r['p_type'] === '') ? null : (int) $r['p_type'];
        $has_parent = (int) ($r['parent_id'] ?? 0) > 0;

        if ($it === 1) {
            return $pt === 13 ? 'Nhập nội bộ' : 'Nhập (mua)';
        }
        if ($it === 3) {
            return 'Nhập lại (hoàn)';
        }
        if ($it === 21) {
            return 'Điều chỉnh SL';
        }
        if ($it === 2) {
            if ($pt === 10) return 'Xuất bán';
            if ($pt === 12) return 'Xuất nội bộ';
            if ($pt === 16) return 'Xuất trả NCC';
            if (!$has_parent) return 'Xuất điều chỉnh';
            return 'Xuất (khác)';
        }
        return 'Khác';
    }

    /** Nhãn loại phiếu (cho modal review). */
    private static function ledger_type_label($type)
    {
        $map = [
            1 => 'Nhập mua', 2 => 'Xuất kho', 3 => 'Nhập lại (hoàn)',
            10 => 'Hóa đơn bán', 12 => 'Xuất chuyển kho nội bộ', 13 => 'Nhập chuyển kho nội bộ',
            16 => 'Xuất trả nhà cung cấp',
        ];
        return $map[(int) $type] ?? ('Phiếu loại #' . (int) $type);
    }

    /** Lấy mã lý do xuất điều chỉnh từ note (regex marker). '' nếu không có. */
    private static function parse_adjustment_reason($note)
    {
        if (preg_match('/\[TGS_POS_ADJUSTMENT_EXPORT_REASON:([A-Za-z0-9_.\-]+)\]/', (string) $note, $m)) {
            return trim((string) $m[1]);
        }
        return '';
    }

    /** Bỏ marker lý do khỏi note khi hiển thị cho người dùng. */
    private static function clean_reason_note($note)
    {
        return trim((string) preg_replace('/\[TGS_POS_ADJUSTMENT_EXPORT_REASON:[A-Za-z0-9_.\-]+\]\s*/', '', (string) $note));
    }

    public static function cskh($from, $to, $search = '')
    {
        global $wpdb;
        $tables = self::tables();
        if (!$tables) return [];

        $person_join = $tables['person'] ? "LEFT JOIN {$tables['person']} pe ON pe.local_ledger_person_id = p.local_ledger_person_id" : '';
        $person_fields = $tables['person']
            ? "COALESCE(pe.local_ledger_person_code, '') AS kh_ma,
                       COALESCE(pe.local_ledger_person_name, '') AS kh_ten,
                       COALESCE(pe.local_ledger_person_phone, '') AS kh_dt,
                       COALESCE(pe.local_ledger_person_address, '') AS kh_dchi,
                       pe.local_ledger_person_baby_birthdate AS kh_ns"
            : "'' AS kh_ma, '' AS kh_ten, '' AS kh_dt, '' AS kh_dchi, '' AS kh_ns";

        [$from, $to] = self::dates($from, $to);
        $sql = "SELECT p.local_ledger_id AS sale_ledger_id, p.local_ledger_code AS pbh,
                       p.created_at AS ngay, li.local_product_sku AS sku,
                       li.quantity AS qty, COALESCE(p.local_ledger_note, '') AS ghi_chu,
                       COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.htsoft.bhdcode')), ''),
                                JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.htsoft.bhtcode'))) AS ma_htsoft,
                       {$person_fields}
                  FROM {$tables['item']} li
                  JOIN {$tables['ledger']} l ON l.local_ledger_id = li.local_ledger_id
                  JOIN {$tables['ledger']} p ON p.local_ledger_id = l.local_ledger_parent_id
                  {$person_join}
                 WHERE li.local_ledger_item_type = 2
                   AND p.local_ledger_type = 10
                   AND l.local_ledger_approver_status = %d
                   AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                   AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                   AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
                   AND p.created_at BETWEEN %s AND %s
                 ORDER BY p.created_at DESC, p.local_ledger_code";
        $rows = $wpdb->get_results($wpdb->prepare($sql, self::APPROVED, $from . ' 00:00:00', $to . ' 23:59:59'), ARRAY_A) ?: [];
        $info = self::product_info(array_column($rows, 'sku'));
        $units = self::base_units(array_column($rows, 'sku'));
        $out = [];
        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $product = $info[$sku] ?? [];
            $out[] = [
                'sale_ledger_id' => (int) $row['sale_ledger_id'],
                'pbh' => (string) $row['pbh'], 'ma_htsoft' => (string) ($row['ma_htsoft'] ?? ''),
                'ngay' => (string) $row['ngay'], 'sku' => $sku,
                'ten' => (string) ($product['name'] ?? ''), 'qty' => (float) $row['qty'],
                'dvt' => (string) ($units[$sku] ?? ($product['unit'] ?? '')),
                'kh_ma' => (string) $row['kh_ma'], 'kh_ten' => (string) $row['kh_ten'],
                'kh_dt' => (string) $row['kh_dt'], 'kh_dchi' => (string) $row['kh_dchi'],
                'kh_ns' => (string) ($row['kh_ns'] ?? ''), 'ghi_chu' => self::note($row['ghi_chu']),
            ];
        }
        return self::filter($out, $search, ['pbh', 'sku', 'ten', 'kh_ma', 'kh_ten', 'kh_dt']);
    }

    public static function sales_summary($from, $to, $kind = 'sale', $search = '')
    {
        global $wpdb;
        $tables = self::tables();
        if (!$tables) return [];
        [$from, $to] = self::dates($from, $to);
        $kind = in_array($kind, ['sale', 'return', 'all'], true) ? $kind : 'sale';
        $type = $kind === 'return' ? '11' : ($kind === 'all' ? '10,11' : '10');
        $person_join = $tables['person'] ? "LEFT JOIN {$tables['person']} pe ON pe.local_ledger_person_id = d.local_ledger_person_id" : '';
        $person_fields = $tables['person']
            ? "COALESCE(pe.local_ledger_person_code, '') AS kh_ma,
                       COALESCE(pe.local_ledger_person_name, '') AS kh_ten,
                       COALESCE(pe.local_ledger_person_phone, '') AS kh_dt"
            : "'' AS kh_ma, '' AS kh_ten, '' AS kh_dt";
        $meta_join = $tables['meta'] ? "LEFT JOIN {$tables['meta']} mt ON mt.local_ledger_meta_id = d.local_ledger_meta_id" : '';
        $payment_field = $tables['meta']
            ? "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(mt.local_ledger_meta_value, '$.payment_method_label_htsoft')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(mt.local_ledger_meta_value, '$.payment_method_label'))) AS httt"
            : "'' AS httt";
        $sql = "SELECT d.local_ledger_id AS ledger_id, d.local_ledger_parent_id AS parent_ledger_id,
                       d.local_ledger_code AS pbh,
                       d.local_ledger_type AS lt, d.created_at AS ngay,
                       COALESCE(d.local_ledger_total_amount, 0) AS tong_tien, d.user_id AS nv_id,
                       COALESCE(u.display_name, '') AS nv_ten, COALESCE(u.user_login, '') AS nv_ma,
                       {$person_fields},
                       COALESCE(d.local_ledger_note, '') AS ghi_chu,
                       {$payment_field},
                       JSON_UNQUOTE(JSON_EXTRACT(d.local_ledger_advance_meta, '$.pos_sale_source')) AS kenh_dyn,
                       JSON_UNQUOTE(JSON_EXTRACT(d.local_ledger_advance_meta, '$.export_reason.code')) AS ly_do_dyn,
                       COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(d.local_ledger_advance_meta, '$.htsoft.bhdcode')), ''),
                                JSON_UNQUOTE(JSON_EXTRACT(d.local_ledger_advance_meta, '$.htsoft.bhtcode'))) AS ma_htsoft,
                       EXISTS (
                           SELECT 1
                             FROM {$tables['ledger']} promo_ledger
                             JOIN {$tables['item']} promo_item
                               ON promo_item.local_ledger_id = promo_ledger.local_ledger_id
                            WHERE promo_ledger.local_ledger_parent_id = CASE
                                      WHEN d.local_ledger_type = 11 AND d.local_ledger_parent_id > 0
                                      THEN d.local_ledger_parent_id
                                      ELSE d.local_ledger_id
                                  END
                              AND (promo_ledger.is_deleted = 0 OR promo_ledger.is_deleted IS NULL)
                              AND (promo_item.is_deleted = 0 OR promo_item.is_deleted IS NULL)
                              AND (
                                  promo_item.local_ledger_item_meta LIKE '%\"manual_promotion\"%'
                                  OR promo_item.local_ledger_item_meta LIKE '%\"is_manual_gift_pending\":1%'
                                  OR promo_item.local_ledger_item_note LIKE 'Quà tặng ngoài%'
                              )
                       ) AS km_thu_cong,
                       (SELECT COALESCE(SUM(ch.local_ledger_total_amount), 0)
                          FROM {$tables['ledger']} ch
                         WHERE ch.local_ledger_parent_id = d.local_ledger_id
                           AND ch.local_ledger_type IN (7, 8)
                           AND ch.local_ledger_approver_status = %d
                           AND (ch.is_deleted = 0 OR ch.is_deleted IS NULL)) AS da_tra
                  FROM {$tables['ledger']} d
                  {$person_join}
                  {$meta_join}
                  LEFT JOIN {$wpdb->users} u ON u.ID = d.user_id
                 WHERE d.local_ledger_type IN ({$type})
                   AND d.local_ledger_approver_status = %d
                   AND (d.is_deleted = 0 OR d.is_deleted IS NULL)
                   AND d.created_at BETWEEN %s AND %s
                 ORDER BY d.created_at DESC, d.local_ledger_code";
        $rows = $wpdb->get_results($wpdb->prepare($sql, self::APPROVED, self::APPROVED, $from . ' 00:00:00', $to . ' 23:59:59'), ARRAY_A) ?: [];
        // Phiếu hoàn ĐÃ ĐỐI TRỪ (đổi trả) không còn nợ khách: trừ phần đối trừ khỏi Còn nợ.
        $return_ids = [];
        foreach ($rows as $row) {
            if ((string) $row['lt'] === '11') {
                $return_ids[] = (int) $row['ledger_id'];
            }
        }
        $offsets = ($return_ids && class_exists('TGS_POS_Return_Payment'))
            ? TGS_POS_Return_Payment::offset_map($return_ids, date('Y-m-d H:i:s', strtotime($from . ' 00:00:00') - DAY_IN_SECONDS))
            : [];
        $out = [];
        foreach ($rows as $row) {
            // Báo cáo doanh số LÀM TRÒN VỀ ĐỒNG — kế toán không nhận số thập
            // phân, và nhân viên đối chiếu tiền mặt thấy 429.999,67 là tưởng
            // lệch quỹ. Xem mo-hinh-tien-va-bang-local-ledger-item.md.
            $total = round((float) $row['tong_tien']);
            $paid = round((float) $row['da_tra']);
            $return = (string) $row['lt'] === '11';
            $report_total = $return ? -abs($total) : $total;
            /*
             * Kênh (nguồn bán) và Lý do xuất: LẤY ĐỘNG từ local_ledger_advance_meta
             * nếu phiếu có ghi (do màn bán hàng lưu — xem TGS_POS_Sale_Source và
             * TGS_POS_Export_Reason), còn không có thì mới lấy cố định như trước.
             *
             * Chỉ áp dụng cho dòng BÁN — phiếu hoàn không có nguồn bán/lý do xuất
             * riêng, giữ nguyên 'Tại shop'/'NTH1' như cũ.
             */
            $kenh_dyn = $return ? '' : trim((string) ($row['kenh_dyn'] ?? ''));
            $ly_do_dyn = $return ? '' : trim((string) ($row['ly_do_dyn'] ?? ''));
            $out[] = [
                'sale_ledger_id' => $return && (int) $row['parent_ledger_id'] > 0
                    ? (int) $row['parent_ledger_id']
                    : (int) $row['ledger_id'],
                'pbh' => (string) $row['pbh'], 'ngay' => (string) $row['ngay'],
                'ma_htsoft' => (string) ($row['ma_htsoft'] ?? ''), // mã HTsoft đã mapping (bhdcode/bhtcode) — '' nếu chưa đẩy
                'ly_do' => $return ? 'NTH1' : ($ly_do_dyn !== '' ? $ly_do_dyn : 'XBA'), 'tra_lai' => $return,
                'km_thu_cong' => !empty($row['km_thu_cong']) ? 'Có' : '',
                'kh_ma' => (string) $row['kh_ma'], 'kh_ten' => (string) $row['kh_ten'],
                'kh_dt' => (string) $row['kh_dt'], 'nv_ten' => (string) $row['nv_ten'],
                'nv_ma' => (string) $row['nv_ma'], 'httt' => (string) ($row['httt'] ?? ''),
                'tong' => $report_total, 'doanh_thu' => $return ? -abs($total) : $total,
                'da_tra' => $paid,
                'doi_tru' => $return ? (float) ($offsets[(int) $row['ledger_id']] ?? 0) : 0,
                'con_no' => $return
                    ? max(0, $total - $paid - (float) ($offsets[(int) $row['ledger_id']] ?? 0))
                    : $total - $paid,
                // Id phiếu hoàn — nút "Trả lại tiền" ở cột Còn nợ dùng.
                'return_ledger_id' => $return ? (int) $row['ledger_id'] : 0,
                'ghi_chu' => self::note($row['ghi_chu']),
                'kenh' => $kenh_dyn !== '' ? $kenh_dyn : 'Tại shop',
            ];
        }
        return self::filter($out, $search, ['pbh', 'ly_do', 'km_thu_cong', 'kh_ma', 'kh_ten', 'kh_dt', 'nv_ten', 'nv_ma', 'httt']);
    }

    public static function sales($from, $to, $kind = 'sale', $search = '')
    {
        global $wpdb;
        $tables = self::tables();
        if (!$tables) return [];
        [$from, $to] = self::dates($from, $to);
        $kind = in_array($kind, ['sale', 'return', 'all'], true) ? $kind : 'sale';
        $type = $kind === 'return' ? '3' : ($kind === 'all' ? '2,3' : '2');
        $person_join = $tables['person'] ? "LEFT JOIN {$tables['person']} pe ON pe.local_ledger_person_id = p.local_ledger_person_id" : '';
        $person_fields = $tables['person']
            ? "COALESCE(pe.local_ledger_person_code, '') AS kh_ma,
                       COALESCE(pe.local_ledger_person_name, '') AS kh_ten,
                       COALESCE(pe.local_ledger_person_phone, '') AS kh_dt"
            : "'' AS kh_ma, '' AS kh_ten, '' AS kh_dt";
        $meta_join = $tables['meta'] ? "LEFT JOIN {$tables['meta']} mt ON mt.local_ledger_meta_id = p.local_ledger_meta_id" : '';
        $payment_field = $tables['meta']
            ? "COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(mt.local_ledger_meta_value, '$.payment_method_label_htsoft')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(mt.local_ledger_meta_value, '$.payment_method_label'))) AS httt"
            : "'' AS httt";
        $product_join = $tables['local_product'] ? "LEFT JOIN {$tables['local_product']} pn ON pn.local_product_name_id = li.local_product_name_id" : '';
        $product_unit = $tables['local_product'] ? "COALESCE(pn.local_product_unit, '')" : "''";
        /*
         * NGÀY của dòng:
         *   - Dòng BÁN (item_type 2): p = phiếu bán gốc → p.created_at.
         *   - Dòng TRẢ (item_type 3): p = phiếu bán gốc (khác ngày!), l = phiếu
         *     hoàn (type 11) tạo ĐÚNG lúc bấm hoàn → phải lấy l.created_at.
         * Trước đây cả hai đều lấy p.created_at nên hàng bán ngày này, hoàn ngày
         * khác thì report lọc/hiển thị theo ngày BÁN — lệch hẳn với sổ kho
         * (cột "Nhập lại" đã tính theo li.created_at).
         */
        $ngay_expr = "CASE WHEN li.local_ledger_item_type = 3 THEN l.created_at ELSE p.created_at END";
        $sql = "SELECT p.local_ledger_id AS sale_ledger_id, li.local_ledger_item_type AS it,
                       li.local_product_sku AS sku, p.local_ledger_code AS pbh,
                       {$ngay_expr} AS ngay, li.quantity AS qty, li.price AS gia,
                       COALESCE(li.local_ledger_item_tax_percent, 0) AS thue_pct,
                       COALESCE(li.local_ledger_item_unit_ratio, 1) AS ratio,
                       COALESCE(li.local_ledger_item_discount_amount, 0) AS chiet_khau,
                       COALESCE(li.local_ledger_item_tax_amount, 0) AS thue,
                       COALESCE(li.local_ledger_item_unit_name, '') AS dvt_ban,
                       COALESCE(li.local_ledger_item_unit_quantity, 0) AS sl_dvmr,
                       COALESCE(li.lot_code, '') AS so_lo, li.exp_date AS exp_date,
                       COALESCE(li.local_ledger_item_note, '') AS ghi_chu,
                       COALESCE(u.display_name, '') AS nv_ten, COALESCE(u.user_login, '') AS nv_ma,
                       {$person_fields},
                       {$product_unit} AS dvcb_local,
                       {$payment_field},
                       JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.pos_sale_source')) AS kenh_dyn,
                       JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.export_reason.code')) AS ly_do_dyn,
                       COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.htsoft.bhdcode')), ''),
                                JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.htsoft.bhtcode'))) AS ma_htsoft
                  FROM {$tables['item']} li
                  JOIN {$tables['ledger']} l ON l.local_ledger_id = li.local_ledger_id
                  JOIN {$tables['ledger']} p ON p.local_ledger_id = l.local_ledger_parent_id
                  {$person_join}
                  {$meta_join}
                  {$product_join}
                  LEFT JOIN {$wpdb->users} u ON u.ID = li.user_id
                 WHERE li.local_ledger_item_type IN ({$type})
                   AND p.local_ledger_type = 10
                   AND l.local_ledger_approver_status = %d
                   AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                   AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                   AND (p.is_deleted = 0 OR p.is_deleted IS NULL)
                   AND ({$ngay_expr}) BETWEEN %s AND %s
                 ORDER BY ngay DESC, p.local_ledger_code";
        $rows = $wpdb->get_results($wpdb->prepare($sql, self::APPROVED, $from . ' 00:00:00', $to . ' 23:59:59'), ARRAY_A) ?: [];
        $skus = array_column($rows, 'sku');
        $info = self::product_info($skus);
        $groups = self::product_groups($skus);
        $units = self::base_units($skus);
        $out = [];
        foreach ($rows as $row) {
            $sku = (string) $row['sku'];
            $product = $info[$sku] ?? [];
            $group = $groups[$sku] ?? [];
            $qty = (float) $row['qty'];
            $ratio = max(1, (float) $row['ratio']);
            $line = class_exists('TGS_POS_Money')
                ? TGS_POS_Money::line($qty, (float) $row['gia'], (float) $row['chiet_khau'], (float) $row['thue_pct'])
                : ['tien_hang_truoc_ck' => $qty * (float) $row['gia'], 'tien_hang_sau_ck' => ($qty * (float) $row['gia']) - (float) $row['chiet_khau']];
            /*
             * ─── BÁO CÁO LÀM TRÒN VỀ ĐỒNG, THEO ĐÚNG CÁCH POS CHỐT TIỀN ─────
             *
             * Thứ tự làm tròn quan trọng, làm sai là dòng không cộng được:
             *   1. Thành tiền  — chốt trước, vì đây là tiền THẬT khách trả
             *   2. Đơn giá     — làm tròn từ tiền hàng gốc
             *   3. Chiết khấu  — SUY RA sau cùng = đơn giá × SL − thành tiền
             * Xem mo-hinh-tien-va-bang-local-ledger-item.md.
             */
            // Thành tiền = ĐÚNG số bán hàng chốt (làm tròn ở ĐVT bán) — KHỚP eVAT/HTsoft/
            // bc-tk. Thuế = Thành tiền − chưa thuế (không lấy tiền thuế lưu độc lập) để không
            // lệch 1đ khi giá gồm thuế không chia chẵn cho (1+thuế%).
            $bctk_consumer = round((float) $row['gia'] * $qty - (float) $row['chiet_khau'] + (float) $row['thue']);
            $bctk_dg_sale  = round((float) $row['gia'] * $ratio * (1 + (float) $row['thue_pct'] / 100));
            $bctk_sale_qty = $ratio != 0 ? $qty / $ratio : $qty;
            $bctk_ck_sale  = max(0.0, round($bctk_dg_sale * $bctk_sale_qty - $bctk_consumer));
            $total = (int) max(0, round($bctk_dg_sale * $bctk_sale_qty - $bctk_ck_sale));
            if ((float) $row['thue_pct'] > 0) {
                // KHỚP eVAT: tách chưa-thuế/thuế BẰNG CHÍNH hàm api_line_amounts (làm tròn ĐƠN GIÁ 2 số
                // lẻ × SL) — GIỐNG lúc phát hành hóa đơn. Trước đây report làm round(tổng chưa-thuế) → lệch
                // 1đ với eVAT (vd 255.556 vs 255.555). Input đúng như issuance: SL gốc + đơn giá pre-tax gốc
                // + thành tiền (số khách trả). Thiếu class (tắt viettel) → fallback cách cũ.
                if (class_exists('TGS_Viettel_Invoice_Flow_Service')
                    && method_exists('TGS_Viettel_Invoice_Flow_Service', 'api_line_amounts')) {
                    // Đơn giá pre-tax SAU CK (don_gia_gui_thue) — đúng input eVAT, xử lý cả dòng chiết khấu.
                    $al = TGS_Viettel_Invoice_Flow_Service::api_line_amounts($qty, (float) ($line['don_gia_gui_thue'] ?? $row['gia']), $total, (float) $row['thue_pct']);
                    $truoc_thue = (int) max(0, round((float) ($al['without_tax'] ?? 0)));
                    $tax        = (int) max(0, $total - $truoc_thue);
                } else {
                    $truoc_thue = (int) max(0, round((float) $line['tien_hang_sau_ck']));
                    $tax        = max(0, $total - $truoc_thue);
                }
            } else {
                $truoc_thue = $total;
                $tax        = 0;
            }
            $gross = round((float) $line['tien_hang_truoc_ck'] * (1 + (float) $row['thue_pct'] / 100));
            $unit_price = self::rounded_unit_price($gross, $qty, $total);
            $discount = max(0, $unit_price * $qty - $total);
            $return = (string) $row['it'] === '3';
            // Kênh/Lý do xuất động cho dòng bán — xem chú thích ở sales_summary().
            $kenh_dyn = $return ? '' : trim((string) ($row['kenh_dyn'] ?? ''));
            $ly_do_dyn = $return ? '' : trim((string) ($row['ly_do_dyn'] ?? ''));
            $out[] = [
                'sale_ledger_id' => (int) $row['sale_ledger_id'],
                'sku' => $sku, 'ten' => (string) ($product['name'] ?? ''), 'nhom' => (string) ($group['nhom'] ?? ''),
                'ngay' => (string) $row['ngay'], 'pbh' => (string) $row['pbh'],
                'ma_htsoft' => (string) ($row['ma_htsoft'] ?? ''), // mã HTsoft đã mapping — '' nếu chưa đẩy
                'ly_do' => $return ? 'NTH1' : ($ly_do_dyn !== '' ? $ly_do_dyn : 'XBA'),
                'tra_lai' => $return, 'qty' => $qty,
                'dvt_cb' => (string) ($units[$sku] ?? ($group['dvcb'] ?? ($product['unit'] ?? $row['dvcb_local']))),
                'gia' => $unit_price,
                'gia_dvt' => round($unit_price * $ratio), 'ck' => $discount,
                'tien' => $total, 'doanh_thu' => $return ? -$total : $total, 'thue' => $tax,
                'truoc_thue' => $truoc_thue, 'gia_von' => '',
                'nv_ten' => (string) $row['nv_ten'], 'nv_ma' => (string) $row['nv_ma'],
                'kh_ten' => (string) $row['kh_ten'], 'kh_ma' => (string) $row['kh_ma'], 'kh_dt' => (string) $row['kh_dt'],
                'ghi_chu' => self::note($row['ghi_chu']), 'dvt' => (string) ($row['dvt_ban'] ?: ($units[$sku] ?? ($group['dvcb'] ?? ($product['unit'] ?? $row['dvcb_local'])))),
                'sl_dvmr' => (float) $row['sl_dvmr'] ?: $qty / $ratio, 'httt' => (string) ($row['httt'] ?? ''),
                'so_lo' => (string) $row['so_lo'], 'exp' => (string) ($row['exp_date'] ?? ''),
                'kenh' => $kenh_dyn !== '' ? $kenh_dyn : 'Tại shop',
            ];
        }
        return self::filter($out, $search, ['sku', 'ten', 'nhom', 'pbh', 'ly_do', 'nv_ten', 'kh_ten', 'kh_dt', 'httt', 'so_lo']);
    }

    private static function tables()
    {
        global $wpdb;
        $prefix = $wpdb->get_blog_prefix(get_current_blog_id());
        $tables = ['ledger' => $prefix . 'local_ledger', 'item' => $prefix . 'local_ledger_item', 'person' => $prefix . 'local_ledger_person', 'meta' => $prefix . 'local_ledger_meta', 'local_product' => $prefix . 'local_product_name'];
        foreach (['ledger', 'item'] as $key) {
            if (self::exists($tables[$key]) !== $tables[$key]) return [];
        }
        foreach (['person', 'meta', 'local_product'] as $key) {
            if (self::exists($tables[$key]) !== $tables[$key]) $tables[$key] = '';
        }
        return $tables;
    }

    private static function exists($table)
    {
        global $wpdb;
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
    }

    private static function dates($from, $to)
    {
        $today = current_time('Y-m-d');
        $valid = static function ($value) use ($today) {
            $value = sanitize_text_field((string) $value);
            $date = DateTime::createFromFormat('Y-m-d', $value);
            return $date && $date->format('Y-m-d') === $value ? $value : $today;
        };
        $from = $valid($from); $to = $valid($to);
        return $from <= $to ? [$from, $to] : [$to, $from];
    }

    private static function product_info(array $skus)
    {
        global $wpdb;
        $skus = array_values(array_unique(array_filter($skus)));
        $table = $wpdb->base_prefix . 'global_product_name';
        if (!$skus || self::exists($table) !== $table) return [];
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT global_product_sku AS sku, global_product_name AS name, global_product_unit AS unit FROM {$table} WHERE global_product_sku IN ({$ph})", ...$skus), ARRAY_A) ?: [];
        // ĐVT = đơn vị nhỏ nhất theo BẢNG GỐC (tỉ lệ 1), không tin global_product_unit
        $base = self::base_units($skus);
        $map = []; foreach ($rows as $row) { if (isset($base[(string) $row['sku']])) $row['unit'] = $base[(string) $row['sku']]; $map[(string) $row['sku']] = $row; } return $map;
    }

    private static function product_groups(array $skus)
    {
        global $wpdb;
        $skus = array_values(array_unique(array_filter($skus))); $table = $wpdb->base_prefix . 'global_product_name';
        if (!$skus || self::exists($table) !== $table) return [];
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT global_product_sku AS sku, global_product_category_path AS nhom, global_product_unit AS dvcb FROM {$table} WHERE global_product_sku IN ({$ph})", ...$skus), ARRAY_A) ?: [];
        $base = self::base_units($skus);
        $map = []; foreach ($rows as $row) { if (isset($base[(string) $row['sku']])) $row['dvcb'] = $base[(string) $row['sku']]; $map[(string) $row['sku']] = $row; } return $map;
    }

    /**
     * ĐVT NHỎ NHẤT theo BẢNG GỐC (unit_base, tỉ lệ 1) — nguồn chuẩn. Mã chưa có
     * trong Bảng gốc mới lùi về dòng tỉ lệ 1 của bảng giá website (cách cũ).
     */
    private static function base_units(array $skus)
    {
        global $wpdb;
        $skus = array_values(array_unique(array_filter($skus)));
        $base = (class_exists('TGS_POS_Price_List') && method_exists('TGS_POS_Price_List', 'base_units_for_skus'))
            ? TGS_POS_Price_List::base_units_for_skus($skus) : [];
        $skus = array_values(array_diff($skus, array_keys($base)));
        if (!$skus) return $base;
        $table = $wpdb->base_prefix . 'global_htsoft_stock_convert';
        if (self::exists($table) !== $table) return $base;
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        // Cột tỷ lệ tên là convert_to_htsoft (trước đây viết nhầm convert_ratio →
        // query lỗi, hàm này luôn trả rỗng). Đồng thời giới hạn theo BẢNG GIÁ
        // của website để không lẫn ĐVT của bảng giá khác.
        $list_where = class_exists('TGS_POS_Price_List') ? TGS_POS_Price_List::where_clause('') : '';
        $rows = $wpdb->get_results($wpdb->prepare("SELECT global_product_sku AS sku, convert_unit AS unit FROM {$table} WHERE global_product_sku IN ({$ph}) AND convert_to_htsoft = 1 AND (is_deleted = 0 OR is_deleted IS NULL) {$list_where} ORDER BY global_htsoft_stock_convert_id ASC", ...$skus), ARRAY_A) ?: [];
        $map = $base; foreach ($rows as $row) if (!isset($map[(string) $row['sku']])) $map[(string) $row['sku']] = $row['unit']; return $map;
    }

    private static function note($note)
    {
        $note = (string) $note;
        return preg_replace('/^.*?Ghi chú:\s*/u', '', $note) ?: $note;
    }

    private static function rounded_unit_price($gross, $qty, $total)
    {
        $gross = (float) $gross;
        $qty = (float) $qty;
        $total = (float) $total;
        if ($qty <= 0) return 0;
        // Báo cáo: đơn giá cũng là số nguyên — nhân với SL phải ra đúng con số
        // trên giấy, không để người đọc thấy 87.962,963.
        $price = round($gross / $qty);
        if ($price * $qty < $total) $price = (int) ceil($total / $qty);
        return $price;
    }

    private static function filter(array $rows, $search, array $fields)
    {
        $search = trim((string) $search);
        if ($search === '') return $rows;
        $needle = function_exists('mb_strtolower') ? mb_strtolower($search, 'UTF-8') : strtolower($search);
        return array_values(array_filter($rows, static function ($row) use ($needle, $fields) {
            $value = ''; foreach ($fields as $field) $value .= ' ' . (string) ($row[$field] ?? '');
            $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
            return strpos($value, $needle) !== false;
        }));
    }
}
