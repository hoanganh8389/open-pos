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
        [$from, $to] = self::dates($from, $to);
        $local = static function () use ($from, $to, $search) {
            return self::ledger_local($from, $to, $search);
        };
        if (!class_exists('TGS_Data_Source')) {
            return $local();
        }

        return TGS_Data_Source::run(
            'stock_ledger',
            static function () use ($from, $to, $search) {
                if (!class_exists('TGS_POS_HTsoft_Invoice_Push')) {
                    throw new \RuntimeException('HTsoft connector chua san sang.');
                }
                $rows = TGS_POS_HTsoft_Invoice_Push::htsoft_stock_ledger($from, $to);
                if ($rows === null) {
                    throw new \RuntimeException('Khong doc duoc so kho HTsoft.');
                }
                return self::ledger_from_htsoft($rows, $search);
            },
            $local
        );
    }

    private static function ledger_local($from, $to, $search = '')
    {
        global $wpdb;

        $tables = self::tables();
        if (!$tables) return [];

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
                 GROUP BY li.local_product_sku";

        $params = [];
        for ($index = 0; $index < 9; $index++) {
            $params[] = $date_from;
            $params[] = $date_to;
        }
        $params[] = $date_to;
        $params[] = self::APPROVED;
        $rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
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
            return $right['ton_cuoi'] <=> $left['ton_cuoi'];
        });
        return self::filter($out, $search, ['sku', 'ten', 'dvt']);
    }

    private static function ledger_from_htsoft(array $rows, $search = '')
    {
        $skus = array_values(array_unique(array_filter(array_map(static function ($row) {
            return trim((string) ($row['MHCODE'] ?? ''));
        }, $rows), 'strlen')));
        $products = self::product_info($skus);
        $out = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['MHCODE'] ?? ''));
            if ($sku === '') continue;
            $product = $products[$sku] ?? [];
            $opening = (float) ($row['SLTONDAU'] ?? 0);
            $import = (float) ($row['SLMUA'] ?? 0);
            $returnImport = (float) ($row['SLMUATRALAI'] ?? 0);
            $internalImport = (float) ($row['SLNHAPNOIBO'] ?? 0);
            $internalExport = (float) ($row['SLXUATNOIBO'] ?? 0);
            $sale = (float) ($row['SLBAN'] ?? 0);
            $returnExport = (float) ($row['SLBANTRALAI'] ?? 0);
            $closing = (float) ($row['SLTONCUOI'] ?? 0);
            $knownClosing = $opening + $import + $returnImport + $internalImport
                - $internalExport - $sale - $returnExport;
            $out[] = [
                'sku' => $sku,
                'ten' => trim((string) ($row['MHTEN'] ?? '')) ?: (string) ($product['name'] ?? ''),
                'ton_dau' => $opening,
                'nhap' => $import,
                'nhap_lai' => $returnImport,
                'nhap_nb' => $internalImport,
                'xuat_nb' => $internalExport,
                'xuat_ban' => $sale,
                'xuat_tra' => $returnExport,
                'xuat_dc' => 0.0,
                'dc_signed' => 0.0,
                'khac' => $closing - $knownClosing,
                'ton_cuoi' => $closing,
                'dvt' => (string) ($product['unit'] ?? ''),
            ];
        }
        usort($out, static function ($left, $right) {
            return $right['ton_cuoi'] <=> $left['ton_cuoi'];
        });
        return self::filter($out, $search, ['sku', 'ten', 'dvt']);
    }

    public static function cskh($from, $to, $search = '')
    {
        [$from, $to] = self::dates($from, $to);
        $local = static function () use ($from, $to, $search) {
            return self::cskh_local($from, $to, $search);
        };
        if (!class_exists('TGS_Data_Source')) return $local();
        return TGS_Data_Source::run(
            'customer_care_ledger',
            static function () use ($from, $to, $search) {
                $rows = class_exists('TGS_POS_HTsoft_Invoice_Push')
                    ? TGS_POS_HTsoft_Invoice_Push::htsoft_customer_care($from, $to)
                    : null;
                if ($rows === null) throw new \RuntimeException('Khong doc duoc so CSKH HTsoft.');
                return self::cskh_from_htsoft($rows, $search);
            },
            $local
        );
    }

    private static function cskh_local($from, $to, $search = '')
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

        $sql = "SELECT p.local_ledger_id AS sale_ledger_id, p.local_ledger_code AS pbh,
                       p.created_at AS ngay, li.local_product_sku AS sku,
                       li.quantity AS qty, COALESCE(p.local_ledger_note, '') AS ghi_chu,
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
                'pbh' => (string) $row['pbh'], 'ngay' => (string) $row['ngay'], 'sku' => $sku,
                'ten' => (string) ($product['name'] ?? ''), 'qty' => (float) $row['qty'],
                'dvt' => (string) ($units[$sku] ?? ($product['unit'] ?? '')),
                'kh_ma' => (string) $row['kh_ma'], 'kh_ten' => (string) $row['kh_ten'],
                'kh_dt' => (string) $row['kh_dt'], 'kh_dchi' => (string) $row['kh_dchi'],
                'kh_ns' => (string) ($row['kh_ns'] ?? ''), 'ghi_chu' => self::note($row['ghi_chu']),
            ];
        }
        return self::filter($out, $search, ['pbh', 'sku', 'ten', 'kh_ma', 'kh_ten', 'kh_dt']);
    }

    private static function cskh_from_htsoft(array $rows, $search = '')
    {
        $skus = array_values(array_unique(array_filter(array_map(static function ($row) {
            return trim((string) ($row['MHCODE'] ?? ''));
        }, $rows), 'strlen')));
        $products = self::product_info($skus);
        $units = self::base_units($skus);
        $out = [];
        foreach ($rows as $row) {
            $sku = trim((string) ($row['MHCODE'] ?? ''));
            $product = $products[$sku] ?? [];
            $mobile = trim((string) ($row['DIDONG'] ?? ''));
            $phone = trim((string) ($row['DIENTHOAI'] ?? ''));
            $out[] = [
                'sale_ledger_id' => 0,
                'pbh' => trim((string) ($row['BHDCODE'] ?? '')),
                'ngay' => (string) ($row['NGAYHD'] ?? ''),
                'sku' => $sku,
                'ten' => trim((string) ($row['MHTEN'] ?? '')) ?: (string) ($product['name'] ?? ''),
                'qty' => (float) ($row['SOLUONG'] ?? 0),
                'dvt' => (string) ($units[$sku] ?? ($product['unit'] ?? '')),
                'kh_ma' => trim((string) ($row['KHCODE'] ?? '')),
                'kh_ten' => trim((string) ($row['KHTEN'] ?? '')),
                'kh_dt' => $mobile !== '' ? $mobile : $phone,
                'kh_dchi' => trim((string) ($row['DIACHI'] ?? '')),
                'kh_ns' => (string) ($row['NGAYSINH'] ?? ''),
                'ghi_chu' => self::note((string) ($row['DIENGIAI'] ?? '')),
            ];
        }
        return self::filter($out, $search, ['pbh', 'sku', 'ten', 'kh_ma', 'kh_ten', 'kh_dt']);
    }

    public static function sales_summary($from, $to, $kind = 'sale', $search = '')
    {
        [$from, $to] = self::dates($from, $to);
        $kind = in_array($kind, ['sale', 'return', 'all'], true) ? $kind : 'sale';
        $local = static function () use ($from, $to, $kind, $search) {
            return self::sales_summary_local($from, $to, $kind, $search);
        };
        if (!class_exists('TGS_Data_Source')) return $local();
        return TGS_Data_Source::run(
            'sales_summary',
            static function () use ($from, $to, $kind, $search) {
                $rows = class_exists('TGS_POS_HTsoft_Invoice_Push')
                    ? TGS_POS_HTsoft_Invoice_Push::htsoft_sales_report($from, $to, $kind)
                    : null;
                if ($rows === null) throw new \RuntimeException('Khong doc duoc tong hop ban hang HTsoft.');
                return self::sales_summary_from_htsoft($rows, $search);
            },
            $local
        );
    }

    private static function sales_summary_local($from, $to, $kind = 'sale', $search = '')
    {
        global $wpdb;
        $tables = self::tables();
        if (!$tables) return [];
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
        $out = [];
        foreach ($rows as $row) {
            // Báo cáo doanh số LÀM TRÒN VỀ ĐỒNG — kế toán không nhận số thập
            // phân, và nhân viên đối chiếu tiền mặt thấy 429.999,67 là tưởng
            // lệch quỹ. Xem mo-hinh-tien-va-bang-local-ledger-item.md.
            $total = round((float) $row['tong_tien']);
            $paid = round((float) $row['da_tra']);
            $return = (string) $row['lt'] === '11';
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
                'ly_do' => $return ? 'NTH1' : ($ly_do_dyn !== '' ? $ly_do_dyn : 'XBA'), 'tra_lai' => $return,
                'kh_ma' => (string) $row['kh_ma'], 'kh_ten' => (string) $row['kh_ten'],
                'kh_dt' => (string) $row['kh_dt'], 'nv_ten' => (string) $row['nv_ten'],
                'nv_ma' => (string) $row['nv_ma'], 'httt' => (string) ($row['httt'] ?? ''),
                'tong' => $total, 'doanh_thu' => $return ? -$total : $total,
                'da_tra' => $paid, 'con_no' => $total - $paid,
                'ghi_chu' => self::note($row['ghi_chu']),
                'kenh' => $kenh_dyn !== '' ? $kenh_dyn : 'Tại shop',
            ];
        }
        return self::filter($out, $search, ['pbh', 'ly_do', 'kh_ma', 'kh_ten', 'kh_dt', 'nv_ten', 'nv_ma', 'httt']);
    }

    public static function sales($from, $to, $kind = 'sale', $search = '')
    {
        [$from, $to] = self::dates($from, $to);
        $kind = in_array($kind, ['sale', 'return', 'all'], true) ? $kind : 'sale';
        $local = static function () use ($from, $to, $kind, $search) {
            return self::sales_local($from, $to, $kind, $search);
        };
        if (!class_exists('TGS_Data_Source')) return $local();
        return TGS_Data_Source::run(
            'sales_report',
            static function () use ($from, $to, $kind, $search) {
                $rows = class_exists('TGS_POS_HTsoft_Invoice_Push')
                    ? TGS_POS_HTsoft_Invoice_Push::htsoft_sales_report($from, $to, $kind)
                    : null;
                if ($rows === null) throw new \RuntimeException('Khong doc duoc bao cao ban hang HTsoft.');
                return self::sales_from_htsoft($rows, $search);
            },
            $local
        );
    }

    private static function sales_local($from, $to, $kind = 'sale', $search = '')
    {
        global $wpdb;
        $tables = self::tables();
        if (!$tables) return [];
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
                       JSON_UNQUOTE(JSON_EXTRACT(p.local_ledger_advance_meta, '$.export_reason.code')) AS ly_do_dyn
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
            $tax = round((float) $row['thue']);
            $total = round((float) $line['tien_hang_sau_ck'] + $tax);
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
                'ly_do' => $return ? 'NTH1' : ($ly_do_dyn !== '' ? $ly_do_dyn : 'XBA'),
                'tra_lai' => $return, 'qty' => $qty, 'gia' => $unit_price,
                'gia_dvt' => round($unit_price * $ratio), 'ck' => $discount,
                'tien' => $total, 'doanh_thu' => $return ? -$total : $total, 'thue' => $tax,
                'truoc_thue' => $total - $tax, 'gia_von' => '',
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

    private static function sales_from_htsoft(array $rows, $search = '')
    {
        $out = [];
        foreach ($rows as $row) {
            $return = !empty($row['ISTRALAI']);
            $qty = (float) ($row['SOLUONG'] ?? 0);
            $total = round((float) ($row['THANHTIEN'] ?? 0));
            $tax = round((float) ($row['THUE'] ?? 0));
            $out[] = [
                'sale_ledger_id' => 0,
                'sku' => trim((string) ($row['MHCODE'] ?? '')),
                'ten' => trim((string) ($row['MHTEN'] ?? '')),
                'nhom' => trim((string) ($row['PATH'] ?? '')),
                'ngay' => (string) ($row['NGAYHD'] ?? ''),
                'pbh' => trim((string) ($row['BHDCODE'] ?? '')),
                'ly_do' => trim((string) ($row['CODE'] ?? '')),
                'tra_lai' => $return,
                'qty' => $qty,
                'gia' => round((float) ($row['DONGIA'] ?? 0)),
                'gia_dvt' => round((float) ($row['DONGIA'] ?? 0)),
                'ck' => round((float) ($row['CHIETKHAU'] ?? 0)),
                'tien' => $total,
                'doanh_thu' => $return ? -$total : $total,
                'thue' => $tax,
                'truoc_thue' => round((float) ($row['THANHTIENTRUOCTHUE'] ?? ($total - $tax))),
                'gia_von' => round((float) ($row['GIAVON'] ?? 0)),
                'nv_ten' => trim((string) ($row['NVTEN'] ?? '')),
                'nv_ma' => trim((string) ($row['USERID'] ?? '')),
                'kh_ten' => trim((string) ($row['KHTEN'] ?? '')),
                'kh_ma' => trim((string) ($row['KHCODE'] ?? '')),
                'kh_dt' => '',
                'ghi_chu' => self::note($row['GHICHU'] ?? ''),
                'dvt' => trim((string) ($row['DVT'] ?? '')),
                'sl_dvmr' => $qty,
                'httt' => trim((string) ($row['HTTTTEN'] ?? '')),
                'so_lo' => '', 'exp' => '',
                'kenh' => trim((string) ($row['SRTEN'] ?? '')),
            ];
        }
        return self::filter($out, $search, ['sku', 'ten', 'nhom', 'pbh', 'ly_do', 'nv_ten', 'kh_ten', 'httt']);
    }

    private static function sales_summary_from_htsoft(array $rows, $search = '')
    {
        $grouped = [];
        foreach ($rows as $row) {
            $return = !empty($row['ISTRALAI']);
            $code = trim((string) ($row['BHDCODE'] ?? ''));
            if ($code === '') continue;
            $key = ($return ? 'return:' : 'sale:') . $code;
            if (!isset($grouped[$key])) {
                $total = round((float) ($row['HEADER_TOTAL'] ?? 0));
                $paid = round((float) ($row['HEADER_PAID'] ?? 0) + (float) ($row['HEADER_OFFSET'] ?? 0));
                $grouped[$key] = [
                    'sale_ledger_id' => 0,
                    'pbh' => $code, 'ngay' => (string) ($row['NGAYHD'] ?? ''),
                    'ly_do' => trim((string) ($row['CODE'] ?? '')), 'tra_lai' => $return,
                    'kh_ma' => trim((string) ($row['KHCODE'] ?? '')),
                    'kh_ten' => trim((string) ($row['KHTEN'] ?? '')), 'kh_dt' => '',
                    'nv_ten' => trim((string) ($row['NVTEN'] ?? '')),
                    'nv_ma' => trim((string) ($row['USERID'] ?? '')),
                    'httt' => trim((string) ($row['HTTTTEN'] ?? '')),
                    'tong' => $total, 'doanh_thu' => $return ? -$total : $total,
                    'da_tra' => $paid, 'con_no' => $total - $paid,
                    'ghi_chu' => self::note($row['GHICHU'] ?? ''),
                    'kenh' => trim((string) ($row['SRTEN'] ?? '')),
                ];
            }
        }
        $out = array_values($grouped);
        usort($out, static function ($left, $right) { return strcmp($right['ngay'], $left['ngay']); });
        return self::filter($out, $search, ['pbh', 'ly_do', 'kh_ma', 'kh_ten', 'nv_ten', 'nv_ma', 'httt']);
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
        $map = []; foreach ($rows as $row) $map[(string) $row['sku']] = $row; return $map;
    }

    private static function product_groups(array $skus)
    {
        global $wpdb;
        $skus = array_values(array_unique(array_filter($skus))); $table = $wpdb->base_prefix . 'global_product_name';
        if (!$skus || self::exists($table) !== $table) return [];
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT global_product_sku AS sku, global_product_category_path AS nhom, global_product_unit AS dvcb FROM {$table} WHERE global_product_sku IN ({$ph})", ...$skus), ARRAY_A) ?: [];
        $map = []; foreach ($rows as $row) $map[(string) $row['sku']] = $row; return $map;
    }

    private static function base_units(array $skus)
    {
        global $wpdb;
        $skus = array_values(array_unique(array_filter($skus))); $table = $wpdb->base_prefix . 'global_htsoft_stock_convert';
        if (!$skus || self::exists($table) !== $table) return [];
        $ph = implode(',', array_fill(0, count($skus), '%s'));
        // Cột tỷ lệ tên là convert_to_htsoft (trước đây viết nhầm convert_ratio →
        // query lỗi, hàm này luôn trả rỗng). Đồng thời giới hạn theo BẢNG GIÁ
        // của website để không lẫn ĐVT của bảng giá khác.
        $list_where = class_exists('TGS_POS_Price_List') ? TGS_POS_Price_List::where_clause('') : '';
        $rows = $wpdb->get_results($wpdb->prepare("SELECT global_product_sku AS sku, convert_unit AS unit FROM {$table} WHERE global_product_sku IN ({$ph}) AND convert_to_htsoft = 1 AND (is_deleted = 0 OR is_deleted IS NULL) {$list_where} ORDER BY global_htsoft_stock_convert_id ASC", ...$skus), ARRAY_A) ?: [];
        $map = []; foreach ($rows as $row) if (!isset($map[(string) $row['sku']])) $map[(string) $row['sku']] = $row['unit']; return $map;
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
