<?php

/**
 * LÝ DO XUẤT — vì sao phiếu này được xuất bán.
 *
 * Cùng mục đích với TGS_POS_Sale_Source (đối chiếu với phần mềm cũ), nhưng
 * khác hình dạng dữ liệu: mỗi lý do xuất có MÃ LÝ DO riêng (dùng để đối
 * chiếu với sổ sách cũ / kế toán) và một NHÃN đọc được. Vì vậy lưu theo cặp
 * {code, label} — giống hệt cách khoá `import_reason` (Lý do nhập, ghi ở màn
 * tạo phiếu nhập kho — xem class-tgs-ajax-ticket-base.php và
 * TGS_BCTK_Report::site_purchase_rows()) đã lưu, chứ không lưu chuỗi phẳng
 * như `pos_sale_source`.
 *
 * ── VÌ SAO DANH SÁCH NẰM Ở PHP ─────────────────────────────────────────────
 *
 * Giống TGS_POS_Sale_Source: giao diện đổ ra select, server chặn giá trị lạ
 * trước khi ghi sổ, một danh sách dùng chung cho cả hai.
 *
 * Muốn thêm/bớt lý do cho một shop:
 *     add_filter('tgs_pos_export_reason_options', function ($list) { … });
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Export_Reason
{
    /**
     * Mặc định "Xuất bán tại Cửa hàng" — đúng ý nghĩa của một đơn bán tại
     * quầy bình thường. Trùng với giá trị cố định 'XBA' mà báo cáo bán hàng
     * (TGS_POS_BCTK_Sales_Service, TGS_BCTK_Report) đang dùng làm fallback,
     * nên site chưa có dữ liệu Lý do xuất vẫn ra đúng số như trước.
     */
    const DEFAULT_CODE = 'XBA';
    const DEFAULT_LABEL = 'Xuất bán tại Cửa hàng';

    /** Khoá trong cột JSON `local_ledger_advance_meta`. */
    const META_KEY = 'export_reason';

    /**
     * Danh sách lý do xuất, lấy đúng theo phần mềm cũ (ảnh chụp màn hình lý
     * do xuất, 09/2026) để dữ liệu hai bên còn đối chiếu được.
     *
     * Nhãn giữ NGUYÊN VĂN cả phần mã tài khoản kế toán đứng trước (ví dụ
     * "1311-11112-Xuất bán tại Cửa hàng") — đúng như cột "Lý do" hiện trên
     * phần mềm cũ, không tự ý cắt bớt.
     *
     * Ba mã KHÔNG có nhãn trong ảnh gốc (XDC-GV, XTA1.2, XTA2) và hai mã bị
     * cắt chữ không đọc được hết (nhóm XDCKG...) — tạm bỏ khỏi danh sách chứ
     * không đoán bừa nhãn hoặc mã cho một cột dùng để đối chiếu sổ sách.
     * Cần bổ sung khi có ảnh rõ hơn.
     */
    public static function options()
    {
        $options = [
            ['code' => 'XBA', 'label' => '1311-11112-Xuất bán tại Cửa hàng'],
            ['code' => 'XBB', 'label' => '1311-Xuất bán tại Chi nhánh'],
            ['code' => 'XCK151', 'label' => '1561-Nhập kho hàng đang đi đường'],
            ['code' => 'XCKho', 'label' => '1561-1561-Xuất chuyển kho'],
            ['code' => 'XCN', 'label' => '13681-13681-Xuất bán hàng Chi nhánh khác'],
            ['code' => 'XCN3', 'label' => '33681-33681-Xuất trả hàng chi nhánh'],
            ['code' => 'XCXL', 'label' => '1381-Xuất hàng thiếu chờ xử lý'],
            ['code' => 'XDC', 'label' => '13888-Xuất điều chỉnh kho'],
            ['code' => 'XDCKGV', 'label' => '6321-Xuất điều chỉnh không áp GV'],
            ['code' => 'XDCSD', 'label' => '6322-Xuất điều chỉnh số dư'],
            ['code' => 'XDV1', 'label' => '13121-TGS xuất Hóa đơn DV, Ctr'],
            ['code' => 'XDV2', 'label' => '13121-13121-13881-TGS xuất Hóa đơn DV,Ctr'],
            ['code' => 'XHH01', 'label' => 'Xuất hủy hàng hỏng'],
            ['code' => 'XHH02', 'label' => '8115-Mất, thất thoát hàng hóa'],
            ['code' => 'XHH03', 'label' => '13881-Xuất hủy hàng Cận Date'],
            ['code' => 'XKK', 'label' => '1311-Xuất xử lý kiểm kê'],
            ['code' => 'XMKT1', 'label' => '64184-64184-64184-Xuất KH dùng thử sản phẩm'],
            ['code' => 'XNB1', 'label' => '13688-Xuất Vật tư, CCDC, TS cho CN khác'],
            ['code' => 'XNB3', 'label' => '33688-33688-Xuất trả CCDC, Vật tư cho CN khác'],
            ['code' => 'XSD1', 'label' => '64128-Xuất sử dụng Vật tư, HH cho BP BH'],
            ['code' => 'XSD2', 'label' => '64232-64232-Xuất sử dụng Vật tư cho BP QL'],
            ['code' => 'XTA', 'label' => '1311-Xuất tặng nhân viên, đối tác ghi chi phí'],
            ['code' => 'XTA3', 'label' => 'Xuất sử dụng / tặng / thưởng NV TGS'],
            ['code' => 'XTR1', 'label' => '3312-Xuất trả hàng NCC'],
            ['code' => 'XTR3', 'label' => '3312-Xuất trả hàng dẫn nhập từ Cty dọc'],
            ['code' => 'XTR9', 'label' => '3312-3312-Xuất trả hàng NCC (Ko HĐTC)'],
            ['code' => 'XTT1', 'label' => '1561-Xuất trả hàng trả thưởng'],
            ['code' => 'XTT9', 'label' => '1561-1561-Xuất trả hàng trả thưởng (Ko HĐTC)'],
        ];

        $options = apply_filters('tgs_pos_export_reason_options', $options);
        $options = is_array($options) ? array_values(array_filter($options, static function ($option) {
            return is_array($option) && isset($option['code']) && (string) $option['code'] !== '';
        })) : [];

        $options = array_map(static function ($option) {
            return [
                'code' => sanitize_text_field((string) $option['code']),
                'label' => sanitize_text_field((string) ($option['label'] ?? $option['code'])),
            ];
        }, $options);

        // Mất sạch danh sách thì vẫn phải còn đúng một lựa chọn hợp lệ.
        return $options ? $options : [['code' => self::DEFAULT_CODE, 'label' => self::DEFAULT_LABEL]];
    }

    /** Nhãn hiển thị cho một mã lý do (dùng khi ghi sổ, để lưu kèm cả nhãn). */
    public static function label_for_code($code)
    {
        $code = trim((string) $code);
        foreach (self::options() as $option) {
            if (strcasecmp($option['code'], $code) === 0) {
                return $option['label'];
            }
        }
        return self::DEFAULT_LABEL;
    }

    /**
     * Chuẩn hoá MÃ lý do nhận từ trình duyệt.
     *
     * Giá trị lạ (gõ tay qua devtool, hoặc chưa chọn) thì quy về mặc định
     * chứ KHÔNG ghi nguyên trạng — cột này dùng để đối chiếu, lẫn giá trị
     * rác là báo cáo sai mà không ai biết.
     */
    public static function sanitize($code)
    {
        $code = trim((string) $code);
        if ($code === '') {
            return self::DEFAULT_CODE;
        }

        foreach (self::options() as $option) {
            if (strcasecmp($option['code'], $code) === 0) {
                return $option['code'];
            }
        }

        return self::DEFAULT_CODE;
    }

    /**
     * Ghi lý do xuất vào cột JSON `local_ledger_advance_meta` của một phiếu.
     *
     * GỘP với dữ liệu sẵn có trong cột (pos_sale_source, pos_payment…) chứ
     * không ghi đè cả cột — nhiều luồng cùng dùng chung cột này.
     */
    public static function save_to_ledger($ledger_id, $code)
    {
        global $wpdb;

        $ledger_id = intval($ledger_id);
        if ($ledger_id <= 0) {
            return;
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';

        // Site chưa chạy migration thì bỏ qua, tuyệt đối không làm hỏng đơn
        $has_column = $wpdb->get_var($wpdb->prepare(
            "SHOW COLUMNS FROM {$ledger_table} LIKE %s",
            'local_ledger_advance_meta'
        ));
        if (!$has_column) {
            return;
        }

        $existing_raw = $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_advance_meta FROM {$ledger_table} WHERE local_ledger_id = %d",
            $ledger_id
        ));
        $existing = json_decode((string) $existing_raw, true);
        $existing = is_array($existing) ? $existing : [];

        $sanitized_code = self::sanitize($code);
        $existing[self::META_KEY] = [
            'code' => $sanitized_code,
            'label' => self::label_for_code($sanitized_code),
        ];

        $wpdb->update(
            $ledger_table,
            ['local_ledger_advance_meta' => wp_json_encode($existing, JSON_UNESCAPED_UNICODE)],
            ['local_ledger_id' => $ledger_id]
        );
    }

    /** Đọc lại mã lý do xuất của một phiếu (dùng khi xem lại bill, khi lọc). */
    public static function read_from_meta($advance_meta_raw)
    {
        $meta = is_array($advance_meta_raw)
            ? $advance_meta_raw
            : json_decode((string) $advance_meta_raw, true);

        if (!is_array($meta) || !isset($meta[self::META_KEY])) {
            return '';
        }

        $value = $meta[self::META_KEY];
        if (is_array($value)) {
            return sanitize_text_field((string) ($value['code'] ?? ''));
        }

        // Phòng khi dữ liệu cũ lỡ lưu dạng chuỗi phẳng.
        return sanitize_text_field((string) $value);
    }
}
