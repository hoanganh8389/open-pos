<?php
/**
 * SỬA HÌNH THỨC THANH TOÁN CỦA PHIẾU THU — CÔNG CỤ TẠM, GIAI ĐOẠN THỬ NGHIỆM.
 *
 * ── GỠ ĐI THẾ NÀO ───────────────────────────────────────────────────────────
 *
 * Cả tính năng nằm gọn ở ba chỗ, xoá theo đúng thứ tự này là sạch:
 *   1. Xoá file này.
 *   2. Xoá khối include nó trong include/class-tmdpos-init.php (có đánh dấu
 *      "CÔNG CỤ TẠM").
 *   3. Xoá khối đánh dấu "CÔNG CỤ TẠM" trong
 *      templates/front/partials/pos-payment-history-modal.php (nút "Sửa hình
 *      thức", modal chọn hình thức và mấy hàm JS đi kèm).
 *
 * Không chỗ nào khác gọi tới, không thêm cột, không đổi cấu trúc dữ liệu.
 *
 * ── VÌ SAO CÓ ───────────────────────────────────────────────────────────────
 *
 * Phiếu thu hay bị chọn nhầm hình thức (bán một đơn voucher lại bấm tiền mặt).
 * Chữa bằng cách huỷ đơn rồi bán lại thì mất luôn dữ liệu đang cần xem. Nút
 * này sửa thẳng hình thức của MỘT phiếu thu, giữ nguyên số tiền và mọi thứ
 * còn lại.
 *
 * ── AI ĐƯỢC SỬA ─────────────────────────────────────────────────────────────
 *
 * Hiện tại: AI CŨNG ĐƯỢC, miễn đang đăng nhập vào POS. Bản đầu có hỏi mật
 * khẩu, nhưng chính shop mới là người phát hiện ra phiếu ghi nhầm và cần sửa
 * ngay tại quầy — bắt gõ mật khẩu thì hoặc là shop không sửa được, hoặc mật
 * khẩu bị truyền tay khắp nơi, còn tệ hơn. Phân quyền thật sẽ tính sau; đừng
 * thêm lại chốt mật khẩu ở đây, đó không phải phân quyền.
 *
 * ── AN TOÀN ─────────────────────────────────────────────────────────────────
 *
 * Sửa hình thức là ĐỔI SỐ CỦA BÁO CÁO: quỹ tiền mặt, doanh thu chuyển khoản,
 * ô voucher đều tính lại theo khoá này. Nên:
 *   • Không đụng vào số tiền: chỉ thay khoá hình thức và nhãn.
 *   • Mỗi lần sửa ghi lại một dòng nhật ký trong chính meta của phiếu thu
 *     (method_edit_log): ai sửa, lúc nào, từ gì sang gì. Không còn mật khẩu
 *     chặn thì đây là thứ duy nhất truy được số lệch từ đâu ra — giữ lấy.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Receipt_Method
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_update_receipt_method', [__CLASS__, 'update']);
    }

    /**
     * Danh sách hình thức cho ô chọn.
     *
     * Lấy thẳng từ danh mục chung để sau này thêm hình thức mới là tự có ở đây.
     * Danh mục có mấy khoá trùng bản chất ('transfer' và 'bank_transfer' cùng
     * là "Chuyển khoản", ghi xuống DB cùng một khoá) — hiện cả hai thì người
     * dùng phải đoán chọn cái nào, nên gộp lại, giữ khoá gặp trước.
     */
    public static function options()
    {
        if (!class_exists('TGS_POS_Payment_Method')) {
            return [
                ['key' => 'cash', 'label' => 'Tiền mặt'],
                ['key' => 'bank_transfer', 'label' => 'Chuyển khoản'],
                ['key' => 'card', 'label' => 'Thẻ'],
            ];
        }

        $options = [];
        $seen = [];

        foreach (TGS_POS_Payment_Method::catalog() as $key => $info) {
            $label = (string) ($info['label'] ?? $key);
            $receipt = (string) ($info['receipt'] ?? $key);
            $dedupe = $receipt . '|' . $label;

            if (isset($seen[$dedupe])) {
                continue;
            }
            $seen[$dedupe] = true;

            /*
             * Kèm cả khoá đã gộp: phiếu thu trong DB chỉ lưu khoá gộp
             * ('bank_transfer'), mà ô chọn lại in khoá 'transfer' — không có
             * cái này thì mở lên không biết phiếu đang là hình thức nào.
             */
            $options[] = [
                'key' => (string) $key,
                'label' => $label,
                'receipt' => $receipt,
            ];
        }

        return $options;
    }

    /** Khoá có được phép chọn không — chỉ nhận đúng những khoá đã in ra ô chọn */
    private static function is_allowed($method)
    {
        foreach (self::options() as $option) {
            if ($option['key'] === $method) {
                return true;
            }
        }

        return false;
    }

    /**
     * AJAX: đổi hình thức của một phiếu thu.
     *
     * Trả về cả đơn cha để màn lịch sử tự tải lại — chỗ gọi không phải tự đoán.
     */
    public static function update()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $receipt_id = intval($_POST['receipt_id'] ?? 0);
        $method = strtolower(trim(sanitize_text_field(wp_unslash($_POST['method'] ?? ''))));

        if ($receipt_id <= 0) {
            wp_send_json_error(['message' => 'Không xác định được phiếu thu cần sửa.']);
        }

        if (!self::is_allowed($method)) {
            wp_send_json_error(['message' => 'Hình thức thanh toán không hợp lệ.']);
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        $receipt = $wpdb->get_row($wpdb->prepare(
            "SELECT r.local_ledger_id, r.local_ledger_code, r.local_ledger_parent_id,
                    r.local_ledger_meta_id, m.local_ledger_meta_value
             FROM {$ledger_table} r
             LEFT JOIN {$meta_table} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
             WHERE r.local_ledger_id = %d
               AND r.local_ledger_type = %d
               AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
             LIMIT 1",
            $receipt_id,
            $type_receipt
        ), ARRAY_A);

        if (empty($receipt)) {
            wp_send_json_error(['message' => 'Không tìm thấy phiếu thu này.']);
        }

        $meta = json_decode((string) ($receipt['local_ledger_meta_value'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];

        $old_source = (string) ($meta['receipt_method_source']
            ?? $meta['receipt_method']
            ?? $meta['payment_method']
            ?? '');
        $old_label = (string) ($meta['payment_method_label'] ?? '');

        $stored = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::receipt_code($method)
            : $method;
        $label = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::label($method)
            : strtoupper($method);
        $group = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::group($method)
            : 'cash';

        $meta['receipt_method'] = $stored;
        $meta['receipt_method_source'] = $method;
        $meta['payment_method_label'] = $label;

        /*
         * Luồng cũ ghi khoá dưới tên `payment_method`. Còn sót lại thì mấy chỗ
         * đọc `receipt_method ?? payment_method` vẫn ra đúng, nhưng để hai khoá
         * lệch nhau trong cùng một phiếu là mời gọi nhầm lẫn về sau.
         */
        if (isset($meta['payment_method'])) {
            $meta['payment_method'] = $stored;
        }

        /*
         * Đổi sang hình thức KHÔNG phải chuyển khoản thì xoá thông tin ngân
         * hàng còn sót: bill in ra sẽ vẫn kèm "Ngân hàng / Số TK / Nội dung CK"
         * của lần quét mã trước, đọc vào tưởng khách đã chuyển khoản.
         */
        if ($group !== 'transfer') {
            foreach (['bank_id', 'bank_name', 'bank_account_number', 'bank_account_name', 'transfer_content'] as $bank_key) {
                unset($meta[$bank_key]);
            }
        }

        $user = wp_get_current_user();
        $log = isset($meta['method_edit_log']) && is_array($meta['method_edit_log'])
            ? $meta['method_edit_log']
            : [];
        $log[] = [
            'at' => current_time('mysql'),
            'user_id' => get_current_user_id(),
            'user' => $user ? ($user->display_name ?: $user->user_login) : '',
            'from' => $old_source,
            'from_label' => $old_label,
            'to' => $method,
            'to_label' => $label,
        ];
        $meta['method_edit_log'] = $log;

        $meta_id = intval($receipt['local_ledger_meta_id'] ?? 0);
        $now = current_time('mysql');

        if ($meta_id > 0) {
            $saved = $wpdb->update(
                $meta_table,
                [
                    'local_ledger_meta_value' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ],
                ['local_ledger_meta_id' => $meta_id]
            );

            if ($saved === false) {
                wp_send_json_error(['message' => 'Không lưu được hình thức mới.']);
            }
        } else {
            /*
             * Phiếu thu cũ có thể chưa có bản ghi meta nào. Tạo mới rồi trỏ
             * phiếu sang — không có đường nào khác để lưu khoá hình thức.
             */
            $inserted = $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => wp_json_encode($meta, JSON_UNESCAPED_UNICODE),
                'user_id' => get_current_user_id(),
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if (!$inserted) {
                wp_send_json_error(['message' => 'Không lưu được hình thức mới.']);
            }

            $wpdb->update(
                $ledger_table,
                ['local_ledger_meta_id' => $wpdb->insert_id, 'updated_at' => $now],
                ['local_ledger_id' => $receipt_id]
            );
        }

        wp_send_json_success([
            'message' => 'Đã đổi hình thức phiếu thu ' . (string) $receipt['local_ledger_code']
                . ' sang ' . $label . '.',
            'receipt_id' => $receipt_id,
            'order_id' => intval($receipt['local_ledger_parent_id'] ?? 0),
            'method' => $method,
            'method_label' => $label,
        ]);
    }
}

TGS_POS_Ajax_Receipt_Method::init();
