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
    /** Khoá đặc biệt của lựa chọn "Đa HTTT" ở ô chọn hình thức mới. */
    const MULTI_KEY = '__multi__';

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_update_receipt_method', [__CLASS__, 'update']);
        add_action('wp_ajax_tgs_pos_split_receipt_method', [__CLASS__, 'split']);
    }

    /**
     * GATE KHÓA SỔ: phiếu bán CHA tạo trước-hoặc-bằng mốc khóa sổ -> không cho sửa/tách
     * hình thức phiếu thu. Trả LỜI NHẮN sạch (không lộ SQL); '' nếu OK / class chưa nạp.
     */
    private static function book_close_block_receipt($order_id)
    {
        $order_id = (int) $order_id;
        if (!class_exists('TGS_Book_Close') || $order_id <= 0) {
            return '';
        }
        global $wpdb;
        $created = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT created_at FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id=%d",
            $order_id
        ));
        return TGS_Book_Close::is_locked($created) ? TGS_Book_Close::locked_message() : '';
    }

    /**
     * Danh sách hình thức cho ô chọn.
     *
     * Lấy thẳng từ danh mục chung để sau này thêm hình thức mới là tự có ở đây.
     * Danh mục có mấy khoá trùng bản chất ('transfer' và 'bank_transfer' cùng
     * là "Chuyển khoản", ghi xuống DB cùng một khoá) — hiện cả hai thì người
     * dùng phải đoán chọn cái nào, nên gộp lại, giữ khoá gặp trước.
     *
     * Riêng NHÓM CHUYỂN KHOẢN không dừng ở nhãn chung "Chuyển khoản"/"QR CODE"
     * nữa — nhãn chung không nói được tiền vào tài khoản nào. Thay bằng TỪNG
     * cổng QR shop đã cấu hình thật (đúng danh sách đang hiện ở Đa hình thức
     * thanh toán, xem gateway_options()): chọn đích danh cổng nào thì phiếu
     * thu ghi rõ đúng ngân hàng đó (xem update()).
     */
    public static function options()
    {
        if (!class_exists('TGS_POS_Payment_Method')) {
            return [
                ['key' => 'cash', 'label' => 'Tiền mặt', 'receipt' => 'cash'],
                ['key' => 'bank_transfer', 'label' => 'QR VTB CT', 'receipt' => 'bank_transfer'],
                ['key' => 'card', 'label' => 'Thẻ', 'receipt' => 'card'],
            ];
        }

        // Các khoá của danh mục chung chỉ mang nhãn GỘP cho nhóm chuyển khoản —
        // thay nguyên cụm này (giữ đúng vị trí gặp đầu tiên) bằng danh sách cổng
        // QR thật, hoặc một lựa chọn chung nếu shop chưa cấu hình cổng nào.
        $collapsed_transfer_keys = ['transfer', 'bank_transfer', 'qr'];
        $gateway_rows = self::gateway_options();

        $options = [];
        $seen = [];
        $transfer_slot_used = false;

        foreach (TGS_POS_Payment_Method::catalog() as $key => $info) {
            $rows = [];

            if (in_array($key, $collapsed_transfer_keys, true)) {
                if ($transfer_slot_used) {
                    continue;
                }
                $transfer_slot_used = true;

                $rows = !empty($gateway_rows) ? $gateway_rows : [[
                    'key' => 'bank_transfer',
                    'label' => (string) ($info['label'] ?? 'QR VTB CT'),
                    'receipt' => (string) ($info['receipt'] ?? 'bank_transfer'),
                ]];
            } else {
                $rows = [[
                    'key' => (string) $key,
                    'label' => (string) ($info['label'] ?? $key),
                    'receipt' => (string) ($info['receipt'] ?? $key),
                ]];
            }

            foreach ($rows as $row) {
                $dedupe = $row['receipt'] . '|' . $row['label'];
                if (isset($seen[$dedupe])) {
                    continue;
                }
                $seen[$dedupe] = true;
                $options[] = $row;
            }
        }

        return $options;
    }

    /**
     * Từng cổng QR shop đã cấu hình — cùng nguồn dữ liệu với menu HÌNH THỨC TT
     * chính và Đa hình thức thanh toán (TTCK_API::get_banks()).
     */
    private static function gateway_options()
    {
        if (!class_exists('TTCK_API')) {
            return [];
        }

        $options = [];
        foreach (TTCK_API::get_banks() as $bank) {
            if (empty($bank['supports_qr'])) {
                continue;
            }

            $options[] = [
                'key' => (string) $bank['id'],
                'label' => (string) $bank['title'],
                'receipt' => 'bank_transfer',
            ];
        }

        return $options;
    }

    /** Khoá có được phép chọn không — chỉ nhận đúng những khoá đã in ra ô chọn */
    private static function is_allowed($method)
    {
        // Base LUÔN hợp lệ: dropdown/panel rút gọn dùng 'bank_transfer' làm Chuyển khoản
        // chung, nhưng options() thay slot này bằng cổng QR khi shop có cổng -> phải chấp
        // nhận thẳng, kẻo báo "bank_transfer không hợp lệ".
        if ($method === 'cash' || $method === 'bank_transfer') {
            return true;
        }
        foreach (self::options() as $option) {
            if ($option['key'] === $method) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nhét khoá hình thức $method vào meta phiếu thu: khoá gộp (receipt_method),
     * khoá chi tiết (receipt_method_source), nhãn, và thông tin ngân hàng nếu là
     * cổng QR — hoặc xoá thông tin ngân hàng còn sót nếu đổi sang hình thức
     * khác. Dùng chung cho update() (một phiếu) và split() (từng dòng tách).
     *
     * @return array{meta: array, label: string, stored: string, group: string}
     */
    private static function apply_method_to_meta(array $meta, $method, $override_label = '')
    {
        // Hình thức đồng bộ từ danh mục HTsoft ('httt_<HTTTID>'): local coi như 'QR VTB CT'
        // (nhóm transfer cho quỹ/báo cáo), giữ nhãn HTTT thật + khoá chi tiết để đẩy đúng HTsoft.
        if (stripos((string) $method, 'httt_') === 0) {
            // Nhãn + nhóm lấy từ danh mục (vd "Chuyển khoản" → nhóm chuyển khoản; tên có "voucher" → voucher).
            $h = class_exists('TGS_POS_Payment_Method') && method_exists('TGS_POS_Payment_Method', 'httt')
                ? TGS_POS_Payment_Method::httt($method) : null;
            $stored = $h['receipt'] ?? 'bank_transfer';
            $label = $override_label !== '' ? $override_label : (($h['label'] ?? '') !== '' ? $h['label'] : 'QR VTB CT');
            $meta['receipt_method'] = $stored;
            $meta['receipt_method_source'] = $method;
            $meta['payment_method_label'] = $label;
            if (isset($meta['payment_method'])) {
                $meta['payment_method'] = $stored;
            }
            foreach (['bank_id', 'bank_name', 'bank_account_number', 'bank_account_name', 'transfer_content'] as $bank_key) {
                unset($meta[$bank_key]);
            }
            return ['meta' => $meta, 'label' => $label, 'stored' => $stored, 'group' => $h['group'] ?? 'transfer'];
        }

        $gateway_prefix = class_exists('TGS_POS_Payment_Method') ? TGS_POS_Payment_Method::GATEWAY_PREFIX : 'ttck_up_';
        $is_gateway = strpos($method, $gateway_prefix) === 0;
        $gateway = ($is_gateway && class_exists('TTCK_API')) ? TTCK_API::get_bank($method) : null;

        $stored = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::receipt_code($method)
            : $method;
        $label = $gateway
            ? (string) $gateway['title']
            : (class_exists('TGS_POS_Payment_Method') ? TGS_POS_Payment_Method::label($method) : strtoupper($method));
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

        if ($gateway) {
            // Chọn đích danh cổng nào thì ghi rõ ngân hàng đó — đúng thông tin
            // hiện trên bill lúc bán/thu thêm qua QR, không phải nhãn chung chung.
            $meta['bank_id'] = (string) $gateway['bank_id'];
            $meta['bank_name'] = (string) $gateway['name'];
            $meta['bank_account_number'] = (string) $gateway['account_number'];
            $meta['bank_account_name'] = (string) $gateway['account_name'];
        } elseif ($group !== 'transfer') {
            /*
             * Đổi sang hình thức KHÔNG phải chuyển khoản thì xoá thông tin ngân
             * hàng còn sót: bill in ra sẽ vẫn kèm "Ngân hàng / Số TK / Nội dung CK"
             * của lần quét mã trước, đọc vào tưởng khách đã chuyển khoản.
             */
            foreach (['bank_id', 'bank_name', 'bank_account_number', 'bank_account_name', 'transfer_content'] as $bank_key) {
                unset($meta[$bank_key]);
            }
        }

        return ['meta' => $meta, 'label' => $label, 'stored' => $stored, 'group' => $group];
    }

    /**
     * NHÃN ĐẠI DIỆN CỦA ĐƠN — tính lại từ các phiếu thu ĐANG CÓ rồi ghi vào meta phiếu bán.
     *
     * Vì sao cần: meta phiếu bán giữ `payment_method_label` chụp lúc bán. Trang Đơn hàng
     * tính nhãn trực tiếp từ phiếu thu nên luôn đúng, còn MỌI báo cáo (tổng hợp bán hàng
     * POS, tgs-bc-tk, VAT…) đọc thẳng nhãn chụp đó — sửa/tách hình thức phiếu thu mà không
     * ghi lại thì báo cáo vẫn hiện hình thức cũ ("Tiền mặt" dù đã đổi sang QR).
     *
     * Quy tắc (cùng quy tắc với HTTT đại diện header bên HTsoft):
     *   • mọi phiếu thu cùng một hình thức → nhãn hình thức đó;
     *   • từ hai hình thức khác nhau       → "Hỗn hợp" (nhãn HTsoft: "Đa HTTT").
     *
     * `payment_method_label_htsoft` (báo cáo ƯU TIÊN đọc) do push_receipt_replace() ghi khi
     * đẩy HTsoft THÀNH CÔNG. $htsoft_synced = false (HTsoft tắt / lỗi / mất kết nối) thì
     * nhãn đó còn là hình thức cũ và sẽ đè nhãn mới trên báo cáo → ghi lại bằng ĐÚNG tên HTTT
     * mà mình truyền sang HTsoft (TGS_POS_HTsoft_Invoice_Push::httt_label_from_local_receipts).
     * Đơn đổi trả có đối trừ ("Đối trừ công nợ" / "Đa HTTT" theo luật riêng) → giữ nguyên.
     *
     * $dry_run = true: chỉ tính và trả nhãn, không ghi (tools/fix-nhan-httt-don.php dùng để rà trước).
     *
     * @return string Nhãn đại diện mới ('' nếu không tính được, không ghi gì).
     */
    public static function refresh_sale_payment_label($order_id, $htsoft_synced = false, $dry_run = false)
    {
        global $wpdb;

        $order_id = (int) $order_id;
        if ($order_id <= 0) {
            return '';
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        // Cùng điều kiện với trang Đơn hàng (get_payment_snapshots_from_receipts_by_order_ids).
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.local_ledger_meta_value
             FROM {$ledger_table} r
             LEFT JOIN {$meta_table} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
             WHERE r.local_ledger_type = %d
               AND r.local_ledger_parent_id = %d
               AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
             ORDER BY r.local_ledger_id ASC",
            $type_receipt,
            $order_id
        ), ARRAY_A);

        $labels = [];
        $methods = [];
        foreach ((array) $rows as $row) {
            $rm = json_decode((string) ($row['local_ledger_meta_value'] ?? ''), true);
            $rm = is_array($rm) ? $rm : [];
            $method = (string) ($rm['receipt_method'] ?? $rm['payment_method'] ?? '');
            if ($method === '') {
                continue;
            }
            $label = trim((string) ($rm['payment_method_label'] ?? ''));
            if ($label === '') {
                $label = class_exists('TGS_POS_Payment_Method') ? TGS_POS_Payment_Method::label($method) : $method;
            }
            $labels[$label] = true;
            $methods[$method] = true;
        }
        if (empty($labels)) {
            return ''; // đơn chưa có phiếu thu (ghi nợ) → giữ nguyên nhãn lúc bán
        }

        $is_multi = count($labels) > 1;
        $label = $is_multi ? 'Hỗn hợp' : (string) array_key_first($labels);
        $method = ($is_multi || count($methods) > 1) ? 'split' : (string) array_key_first($methods);

        $sale_meta_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_id FROM {$ledger_table} WHERE local_ledger_id = %d",
            $order_id
        ));
        if ($sale_meta_id <= 0) {
            return '';
        }
        $sale_meta = json_decode((string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_meta_value FROM {$meta_table} WHERE local_ledger_meta_id = %d",
            $sale_meta_id
        )), true);
        $sale_meta = is_array($sale_meta) ? $sale_meta : [];

        $before = $sale_meta;
        $sale_meta['payment_method_label'] = $label;
        $sale_meta['payment_method'] = $method;

        // Nhãn HTsoft: lấy ĐÚNG tên HTTT mà mình truyền sang HTsoft (cùng phép quy đổi lúc đẩy),
        // không dùng nhãn local. Hàm trả '' cho đơn đổi trả có đối trừ → giữ nguyên nhãn đang có.
        $htsoft_label = trim((string) ($sale_meta['payment_method_label_htsoft'] ?? ''));
        if (!$htsoft_synced && $htsoft_label !== ''
            && class_exists('TGS_POS_HTsoft_Invoice_Push')
            && method_exists('TGS_POS_HTsoft_Invoice_Push', 'httt_label_from_local_receipts')) {
            $pushed_name = TGS_POS_HTsoft_Invoice_Push::httt_label_from_local_receipts($order_id);
            if ($pushed_name !== '') {
                $sale_meta['payment_method_label_htsoft'] = $pushed_name;
            }
        }

        if (!$dry_run && $sale_meta !== $before) {
            $wpdb->update(
                $meta_table,
                [
                    'local_ledger_meta_value' => wp_json_encode($sale_meta, JSON_UNESCAPED_UNICODE),
                    'updated_at' => current_time('mysql'),
                ],
                ['local_ledger_meta_id' => $sale_meta_id]
            );
        }

        return $label;
    }

    /** Mệnh giá voucher — khớp TGS_POS_Split_Payment SPLIT_VOUCHER_DENOMS. */
    private static function voucher_denom($method)
    {
        $denoms = ['voucher_20k' => 20000, 'voucher_37k' => 37000];

        return $denoms[strtolower(trim((string) $method))] ?? 0;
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
                    r.local_ledger_total_amount, r.local_ledger_meta_id, m.local_ledger_meta_value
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

        // KHÓA SỔ: phiếu bán cha tạo trước-hoặc-bằng mốc khóa sổ -> KHÔNG cho sửa hình thức TT.
        if ($blk = self::book_close_block_receipt((int) ($receipt['local_ledger_parent_id'] ?? 0))) {
            wp_send_json_error(['message' => $blk, 'book_closed' => true]);
        }

        $meta = json_decode((string) ($receipt['local_ledger_meta_value'] ?? ''), true);
        $meta = is_array($meta) ? $meta : [];

        $old_source = (string) ($meta['receipt_method_source']
            ?? $meta['receipt_method']
            ?? $meta['payment_method']
            ?? '');
        $old_label = (string) ($meta['payment_method_label'] ?? '');

        $applied = self::apply_method_to_meta($meta, $method);
        $meta = $applied['meta'];
        $label = $applied['label'];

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

        /*
         * ─── GHI NHẬT KÝ + BẮN ZALO (plugin tgs_audit_log, nếu có) ─────────
         *
         * Đúng như ghi chú đầu file: không còn mật khẩu chặn, method_edit_log
         * trong meta là thứ duy nhất truy vết — giờ có thêm dòng nhật ký
         * trung tâm + Zalo cho nhóm triển khai biết NGAY khi số báo cáo (quỹ
         * tiền mặt/chuyển khoản/voucher) bị đổi ở một phiếu đã có sẵn.
         */
        if (class_exists('TGS_Audit_Log')) {
            $shop_blog_id = get_current_blog_id();
            $shop_code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$wpdb->base_prefix}blogs WHERE blog_id = %d",
                $shop_blog_id
            ));

            TGS_Audit_Log::record([
                'channel'      => 'pos_order',
                'action'       => 'receipt_method_changed',
                'action_label' => 'Sửa hình thức thanh toán phiếu thu',
                'severity'     => 'sensitive',
                'site'         => [
                    'blog_id' => $shop_blog_id,
                    'code'    => $shop_code,
                    'name'    => get_bloginfo('name'),
                ],
                'target' => [
                    'type' => 'phieu_thu',
                    'id'   => $receipt_id,
                    'code' => (string) $receipt['local_ledger_code'],
                    'shop' => $shop_code,
                ],
                'summary' => sprintf(
                    'Đổi hình thức thanh toán phiếu %s: %s → %s',
                    (string) $receipt['local_ledger_code'],
                    $old_label !== '' ? $old_label : ($old_source !== '' ? $old_source : '(chưa rõ)'),
                    $label
                ),
                'changes' => [
                    'payment_method' => [
                        'before' => $old_label !== '' ? $old_label : $old_source,
                        'after'  => $label,
                    ],
                    'order_id' => (int) ($receipt['local_ledger_parent_id'] ?? 0),
                ],
            ]);
        }

        // Đẩy đổi hình thức vào HTsoft: THAY phiếu thu (xóa BANPTT cũ + tạo mới), giữ số tiền.
        // Lỗi -> cảnh báo, KHÔNG chặn (đã lưu local). Phiếu/đơn chưa đẩy -> bỏ qua.
        $htsoft_warning = '';
        $order_id = intval($receipt['local_ledger_parent_id'] ?? 0);
        if ($order_id > 0 && class_exists('TGS_POS_HTsoft_Invoice_Push') && TGS_POS_HTsoft_Invoice_Push::ready()) {
            $hs = TGS_POS_HTsoft_Invoice_Push::push_receipt_replace(
                $order_id,
                [(string) $receipt['local_ledger_code']],
                [[
                    'local_receipt_id' => $receipt_id,
                    'method'           => $method,
                    'amount'           => (float) ($receipt['local_ledger_total_amount'] ?? 0),
                    'label'            => $label,
                ]]
            );
            if (is_array($hs) && empty($hs['ok'])) {
                $htsoft_warning = (string) ($hs['error'] ?? 'Đẩy đổi hình thức vào HTsoft chưa xong.');
            }
            $htsoft_synced = is_array($hs) && !empty($hs['ok']) && empty($hs['skipped']);
        }

        // Nhãn đại diện của ĐƠN (báo cáo đọc từ meta phiếu bán) phải đổi theo phiếu thu vừa sửa.
        self::refresh_sale_payment_label($order_id, !empty($htsoft_synced));

        $resp = [
            'message' => 'Đã đổi hình thức phiếu thu ' . (string) $receipt['local_ledger_code']
                . ' sang ' . $label . '.',
            'receipt_id' => $receipt_id,
            'order_id' => $order_id,
            'method' => $method,
            'method_label' => $label,
        ];
        if ($htsoft_warning !== '') {
            $resp['htsoft_warning'] = $htsoft_warning;
        }
        wp_send_json_success($resp);
    }

    /**
     * AJAX: TÁCH một phiếu thu thành nhiều hình thức ("Đa HTTT").
     *
     * Nhận `lines` = [{method, amount}, ...]. Tổng các dòng phải ĐÚNG BẰNG số
     * tiền phiếu thu gốc — không tạo/mất tiền, chỉ chia lại theo hình thức để
     * quỹ tiền mặt / doanh thu chuyển khoản / ô voucher tính đúng.
     *
     * Không ra QR động: dòng chuyển khoản cũng chỉ lưu khoá + nhãn, giống hệt
     * "Sửa hình thức" một phiếu.
     *
     * Kết quả: phiếu thu gốc GIỮ LẠI mang dòng đầu; các dòng còn lại là phiếu
     * thu type 7 mới, cùng phiếu bán cha, cùng trạng thái duyệt.
     */
    public static function split()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        global $wpdb;

        $receipt_id = intval($_POST['receipt_id'] ?? 0);
        $lines_raw = json_decode((string) wp_unslash($_POST['lines'] ?? ''), true);

        if ($receipt_id <= 0) {
            wp_send_json_error(['message' => 'Không xác định được phiếu thu cần tách.']);
        }
        if (!is_array($lines_raw) || count($lines_raw) < 1) {
            wp_send_json_error(['message' => 'Đa HTTT cần ít nhất 1 hình thức.']);
        }

        // Chuẩn hoá + kiểm tra từng dòng
        $lines = [];
        $seen = [];
        $sum = 0;
        foreach ($lines_raw as $line) {
            $raw = trim(sanitize_text_field((string) ($line['method'] ?? '')));
            $is_httt = stripos($raw, 'httt_') === 0; // hình thức đồng bộ danh mục HTsoft
            $m = $is_httt ? $raw : strtolower($raw);
            $amount = (int) round((float) ($line['amount'] ?? 0));
            $lbl = sanitize_text_field((string) ($line['label'] ?? ''));

            if ($m === '' || $m === self::MULTI_KEY || (!self::is_allowed($m) && !$is_httt)) {
                wp_send_json_error(['message' => 'Hình thức "' . $m . '" không hợp lệ.']);
            }
            if (isset($seen[$m])) {
                wp_send_json_error(['message' => 'Hình thức bị chọn trùng ở hai dòng.']);
            }
            if ($amount <= 0) {
                wp_send_json_error(['message' => 'Mỗi hình thức phải có số tiền lớn hơn 0.']);
            }
            $denom = self::voucher_denom($m);
            if ($denom > 0 && $amount % $denom !== 0) {
                wp_send_json_error(['message' => 'Số tiền voucher phải là bội số của ' . number_format($denom, 0, ',', '.') . 'đ.']);
            }

            $seen[$m] = true;
            $sum += $amount;
            $lines[] = ['method' => $m, 'amount' => $amount, 'label' => $lbl];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;

        $receipt = $wpdb->get_row($wpdb->prepare(
            "SELECT r.*, m.local_ledger_meta_value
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

        // KHÓA SỔ: phiếu bán cha tạo trước-hoặc-bằng mốc khóa sổ -> KHÔNG cho tách hình thức TT.
        if ($blk = self::book_close_block_receipt((int) ($receipt['local_ledger_parent_id'] ?? 0))) {
            wp_send_json_error(['message' => $blk, 'book_closed' => true]);
        }

        $original_amount = (int) round((float) ($receipt['local_ledger_total_amount'] ?? 0));
        if ($original_amount <= 0) {
            wp_send_json_error(['message' => 'Phiếu thu 0đ không tách được.']);
        }
        if ($sum !== $original_amount) {
            wp_send_json_error(['message' => sprintf(
                'Tổng các hình thức (%sđ) phải đúng bằng số tiền phiếu thu (%sđ).',
                number_format($sum, 0, ',', '.'),
                number_format($original_amount, 0, ',', '.')
            )]);
        }

        $base_meta = json_decode((string) ($receipt['local_ledger_meta_value'] ?? ''), true);
        $base_meta = is_array($base_meta) ? $base_meta : [];

        $old_source = (string) ($base_meta['receipt_method_source']
            ?? $base_meta['receipt_method']
            ?? $base_meta['payment_method']
            ?? '');
        $old_label = (string) ($base_meta['payment_method_label'] ?? '');

        $user = wp_get_current_user();
        $user_name = $user ? ($user->display_name ?: $user->user_login) : '';
        $now = current_time('mysql');
        $order_id = intval($receipt['local_ledger_parent_id'] ?? 0);
        $order_code = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table} WHERE local_ledger_id = %d",
            $order_id
        ));

        $split_group = 'split_' . $receipt_id . '_' . time();
        $log_entry = function ($from, $from_label, $to_method, $to_label) use ($user_name, $now, $split_group) {
            return [
                'at' => $now,
                'user_id' => get_current_user_id(),
                'user' => $user_name,
                'action' => 'split_multi',
                'split_group' => $split_group,
                'from' => $from,
                'from_label' => $from_label,
                'to' => $to_method,
                'to_label' => $to_label,
            ];
        };

        $wpdb->query('START TRANSACTION');

        // ── Dòng 1: sửa thẳng phiếu thu gốc ──
        $first = $lines[0];
        $applied = self::apply_method_to_meta($base_meta, $first['method'], (string) ($first['label'] ?? ''));
        $first_meta = $applied['meta'];
        $first_label = $applied['label'];

        $log = isset($first_meta['method_edit_log']) && is_array($first_meta['method_edit_log'])
            ? $first_meta['method_edit_log']
            : [];
        $log[] = $log_entry($old_source, $old_label, $first['method'], $first_label);
        $first_meta['method_edit_log'] = $log;
        $first_meta['split_multi_group'] = $split_group;

        $meta_id = intval($receipt['local_ledger_meta_id'] ?? 0);
        $ok = true;

        if ($meta_id > 0) {
            $ok = $wpdb->update(
                $meta_table,
                ['local_ledger_meta_value' => wp_json_encode($first_meta, JSON_UNESCAPED_UNICODE), 'updated_at' => $now],
                ['local_ledger_meta_id' => $meta_id]
            ) !== false;
        } else {
            $ok = (bool) $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => wp_json_encode($first_meta, JSON_UNESCAPED_UNICODE),
                'user_id' => get_current_user_id(),
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($ok) {
                $meta_id = intval($wpdb->insert_id);
                $ok = $wpdb->update(
                    $ledger_table,
                    ['local_ledger_meta_id' => $meta_id, 'updated_at' => $now],
                    ['local_ledger_id' => $receipt_id]
                ) !== false;
            }
        }

        if ($ok) {
            $ok = $wpdb->update(
                $ledger_table,
                ['local_ledger_total_amount' => $first['amount'], 'updated_at' => $now],
                ['local_ledger_id' => $receipt_id]
            ) !== false;
        }

        // ── Dòng 2..N: phiếu thu type 7 mới, cùng phiếu bán cha ──
        $new_receipt_ids = [];
        for ($i = 1; $i < count($lines) && $ok; $i++) {
            $line = $lines[$i];

            $line_meta = [
                'sale_code' => (string) $order_code,
                'created_via' => 'pos_split_multi',
                'split_multi_group' => $split_group,
                'split_multi_parent_receipt_id' => $receipt_id,
            ];
            if (!empty($base_meta['is_extra_payment'])) {
                $line_meta['is_extra_payment'] = 1;
            }
            $line_applied = self::apply_method_to_meta($line_meta, $line['method'], (string) ($line['label'] ?? ''));
            $line_meta = $line_applied['meta'];
            $line_meta['method_edit_log'] = [
                $log_entry($old_source, $old_label, $line['method'], $line_applied['label']),
            ];

            $meta_inserted = $wpdb->insert($meta_table, [
                'local_ledger_meta_value' => wp_json_encode($line_meta, JSON_UNESCAPED_UNICODE),
                'user_id' => get_current_user_id(),
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if (!$meta_inserted) {
                $ok = false;
                break;
            }
            $line_meta_id = intval($wpdb->insert_id);

            $new_code = class_exists('TGS_POS_Order_Handler')
                ? (string) TGS_POS_Order_Handler::generate_public_ticket_code('PT')
                : 'PT' . strtoupper(wp_generate_password(6, false, false));

            /*
             * Đúng bộ cột với phiếu thu bổ sung ("thu thêm") — bộ tối thiểu này
             * chạy được trên mọi site, kể cả site schema local_ledger còn thiếu
             * cột local_ledger_source / local_ledger_software_source.
             */
            $line_inserted = $wpdb->insert($ledger_table, [
                'local_ledger_code' => $new_code,
                'local_ledger_title' => 'Phiếu thu ' . $new_code . ' (tách Đa HTTT từ ' . (string) $receipt['local_ledger_code'] . ')',
                'local_ledger_type' => $type_receipt,
                'local_ledger_note' => 'Tách Đa HTTT từ phiếu thu ' . (string) $receipt['local_ledger_code'],
                'local_ledger_total_amount' => $line['amount'],
                'local_ledger_item_id' => $receipt['local_ledger_item_id'] ?? null,
                'local_ledger_person_id' => $receipt['local_ledger_person_id'] ?? null,
                'local_ledger_parent_id' => $order_id,
                'local_ledger_meta_id' => $line_meta_id,
                'local_ledger_status' => $receipt['local_ledger_status'] ?? 4,
                'local_ledger_approver_status' => $receipt['local_ledger_approver_status'] ?? 1,
                'local_ledger_approver_id' => $receipt['local_ledger_approver_id'] ?? get_current_user_id(),
                'user_id' => get_current_user_id(),
                'is_deleted' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if (!$line_inserted) {
                $ok = false;
                break;
            }
            $new_receipt_ids[] = intval($wpdb->insert_id);
        }

        if (!$ok) {
            $wpdb->query('ROLLBACK');
            wp_send_json_error(['message' => 'Không lưu được tách Đa HTTT — đã hoàn tác.']);
        }

        $wpdb->query('COMMIT');

        if (class_exists('TGS_Audit_Log')) {
            $shop_blog_id = get_current_blog_id();
            $shop_code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$wpdb->base_prefix}blogs WHERE blog_id = %d",
                $shop_blog_id
            ));
            $summary_parts = [];
            foreach ($lines as $ln) {
                $summary_parts[] = (class_exists('TGS_POS_Payment_Method')
                    ? TGS_POS_Payment_Method::label($ln['method'])
                    : $ln['method']) . ' ' . number_format($ln['amount'], 0, ',', '.') . 'đ';
            }

            /*
             * Dùng CHUNG channel/action với "Sửa hình thức" một phiếu
             * (pos_order/receipt_method_changed) để đi đúng luật bắn Zalo mà
             * shop đã bật sẵn — không phải khai thêm action mới ở panel Cấu
             * hình nhật ký. action_label chỉ để hiển thị, luật Zalo tra theo
             * action.
             */
            TGS_Audit_Log::record([
                'channel'      => 'pos_order',
                'action'       => 'receipt_method_changed',
                'action_label' => 'Tách phiếu thu thành Đa HTTT',
                'severity'     => 'sensitive',
                'site'         => [
                    'blog_id' => $shop_blog_id,
                    'code'    => $shop_code,
                    'name'    => get_bloginfo('name'),
                ],
                'target' => [
                    'type' => 'phieu_thu',
                    'id'   => $receipt_id,
                    'code' => (string) $receipt['local_ledger_code'],
                    'shop' => $shop_code,
                ],
                'summary' => sprintf(
                    'Tách Đa HTTT phiếu %s (%sđ): %s',
                    (string) $receipt['local_ledger_code'],
                    number_format($original_amount, 0, ',', '.'),
                    implode(' + ', $summary_parts)
                ),
                'changes' => [
                    'payment_method' => [
                        'before' => $old_label !== '' ? $old_label : $old_source,
                        'after'  => implode(' + ', $summary_parts),
                    ],
                    'order_id' => $order_id,
                    'new_receipt_ids' => $new_receipt_ids,
                ],
            ]);
        }

        // Đẩy TÁCH vào HTsoft: thay 1 BANPTT gốc bằng N BANPTT (giữ tổng). Lỗi -> cảnh báo, không chặn.
        $htsoft_warning = '';
        if ($order_id > 0 && class_exists('TGS_POS_HTsoft_Invoice_Push') && TGS_POS_HTsoft_Invoice_Push::ready()) {
            $new_receipts = [[
                'local_receipt_id' => $receipt_id, // phiếu gốc (giữ dòng 1)
                'method'           => $lines[0]['method'],
                'amount'           => $lines[0]['amount'],
                'label'            => (string) ($lines[0]['label'] ?? ''),
            ]];
            for ($i = 1; $i < count($lines); $i++) {
                $new_receipts[] = [
                    'local_receipt_id' => (int) ($new_receipt_ids[$i - 1] ?? 0),
                    'method'           => $lines[$i]['method'],
                    'amount'           => $lines[$i]['amount'],
                    'label'            => (string) ($lines[$i]['label'] ?? ''),
                ];
            }
            $hs = TGS_POS_HTsoft_Invoice_Push::push_receipt_replace(
                $order_id,
                [(string) $receipt['local_ledger_code']],
                $new_receipts
            );
            if (is_array($hs) && empty($hs['ok'])) {
                $htsoft_warning = (string) ($hs['error'] ?? 'Đẩy tách hình thức vào HTsoft chưa xong.');
            }
            $htsoft_synced = is_array($hs) && !empty($hs['ok']) && empty($hs['skipped']);
        }

        // Nhãn đại diện của ĐƠN (báo cáo đọc từ meta phiếu bán) phải đổi theo các phiếu thu vừa tách.
        self::refresh_sale_payment_label($order_id, !empty($htsoft_synced));

        $resp = [
            'message' => 'Đã tách phiếu thu ' . (string) $receipt['local_ledger_code'] . ' thành ' . count($lines) . ' hình thức.',
            'receipt_id' => $receipt_id,
            'order_id' => $order_id,
            'new_receipt_ids' => $new_receipt_ids,
        ];
        if ($htsoft_warning !== '') {
            $resp['htsoft_warning'] = $htsoft_warning;
        }
        wp_send_json_success($resp);
    }
}

TGS_POS_Ajax_Receipt_Method::init();
