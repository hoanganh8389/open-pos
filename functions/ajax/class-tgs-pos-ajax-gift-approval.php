<?php

/**
 * AJAX cho luồng "Quà tặng ngoài chờ kế toán duyệt" (giỏ hàng POS).
 *
 * KHÔNG ghi gì vào local_ledger — chỉ:
 *   1. Đánh dấu cổng duyệt của site này (TGS_POS_Accountant_Gate, một
 *      `option` khoá theo mã phiếu).
 *   2. Nếu có plugin tgs_audit_log (guard class_exists, KHÔNG bắt buộc) —
 *      ghi một dòng JSONL + tự bắn Zalo cho sự kiện nhạy cảm, y hệt cách
 *      tgs-bc-tk đang tận dụng nhật ký chung.
 *
 * Gọi trực tiếp TGS_Audit_Log::record() (không qua do_action như tgs-bc-tk)
 * vì cần lấy ngay entry_id/entry_url để trả về cho client hiện toast + link.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Gift_Approval
{
    const NONCE = 'tmd_pos_nonce';

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_gift_submit_for_approval', [__CLASS__, 'submit_for_approval']);
        add_action('wp_ajax_tgs_pos_gift_check_approval', [__CLASS__, 'check_approval']);
    }

    private static function guard()
    {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Bạn cần đăng nhập.']);
        }
    }

    /** Mã shop (tgs_site_code) + tên site hiện tại — không switch_to_blog, đọc thẳng wp_blogs */
    private static function current_shop_meta()
    {
        global $wpdb;
        $blog_id = get_current_blog_id();
        $code = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT tgs_site_code FROM {$wpdb->base_prefix}blogs WHERE blog_id = %d",
            $blog_id
        ));
        return [
            'blog_id' => $blog_id,
            'code'    => $code,
            'name'    => get_bloginfo('name'),
        ];
    }

    /**
     * Nhân viên bấm "Chốt gửi kế toán duyệt" — ghi cổng pending + log + Zalo.
     */
    public static function submit_for_approval()
    {
        self::guard();

        $sale_code = sanitize_text_field((string) wp_unslash($_POST['sale_code'] ?? ''));
        if ($sale_code === '') {
            wp_send_json_error(['message' => 'Thiếu mã phiếu.']);
        }

        $cart = json_decode((string) wp_unslash($_POST['cart'] ?? '[]'), true);
        if (!is_array($cart)) {
            $cart = [];
        }
        $customer = json_decode((string) wp_unslash($_POST['customer'] ?? '{}'), true);
        if (!is_array($customer)) {
            $customer = [];
        }
        $note = sanitize_textarea_field((string) wp_unslash($_POST['note'] ?? ''));
        $accountant_name = sanitize_text_field((string) wp_unslash($_POST['accountant_name'] ?? ''));

        /*
         * Dòng ĐÃ TÍNH SẴN (CK, thành tiền...) — client gửi kèm để modal xem
         * duyệt hiện đủ như bảng giỏ hàng thật, không tự suy lại công thức ở
         * đây (dễ lệch khuyến mãi/làm tròn với số nhân viên đang thấy).
         */
        $cart_rows_raw = json_decode((string) wp_unslash($_POST['cart_rows'] ?? '[]'), true);
        $cart_rows = [];
        if (is_array($cart_rows_raw)) {
            foreach ($cart_rows_raw as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $cart_rows[] = [
                    'sku'     => sanitize_text_field((string) ($row['sku'] ?? '')),
                    'name'    => sanitize_text_field((string) ($row['name'] ?? '')),
                    'unit'    => sanitize_text_field((string) ($row['unit'] ?? '')),
                    'qty'     => (float) ($row['qty'] ?? 0),
                    'price'   => (float) ($row['price'] ?? 0),
                    'discount' => (float) ($row['discount'] ?? 0),
                    'lineTotal' => (float) ($row['lineTotal'] ?? 0),
                    'note'    => sanitize_text_field((string) ($row['note'] ?? '')),
                    'isGift'  => !empty($row['isGift']),
                    'tgsPosGiftPending' => !empty($row['tgsPosGiftPending']),
                ];
            }
        }
        $totals_raw = json_decode((string) wp_unslash($_POST['totals'] ?? '{}'), true);
        $totals = [
            'subtotal'   => (float) ($totals_raw['subtotal'] ?? 0),
            'discount'   => (float) ($totals_raw['discount'] ?? 0),
            'grandTotal' => (float) ($totals_raw['grandTotal'] ?? 0),
        ];

        $gift_lines = [];
        $other_lines = 0;
        $gift_qty_total = 0.0;
        foreach ($cart as $line) {
            if (!is_array($line)) {
                continue;
            }
            if (!empty($line['tgsPosGiftPending'])) {
                $gift_lines[] = [
                    'sku'   => (string) ($line['sku'] ?? ''),
                    'name'  => (string) ($line['name'] ?? ''),
                    'qty'   => (float) ($line['qty'] ?? 0),
                    'unit'  => (string) ($line['selectedSaleUnit'] ?? $line['baseSaleUnit'] ?? ''),
                    'note'  => (string) ($line['note'] ?? ''),
                ];
                $gift_qty_total += (float) ($line['qty'] ?? 0);
            } else {
                $other_lines++;
            }
        }

        if (empty($gift_lines)) {
            wp_send_json_error(['message' => 'Giỏ hàng chưa có dòng quà tặng ngoài nào để gửi duyệt.']);
        }

        $shop = self::current_shop_meta();
        $user = wp_get_current_user();

        // Shop có bật "tự động duyệt" không? Cấu hình bên tgs_audit_log giữ ở
        // site_option CẢ MẠNG (map { blog_id => 1 }) nên đọc thẳng được từ site
        // shop, không cần class của plugin kia phải nạp ở đây.
        $auto_map = get_site_option('tgs_audit_pos_gift_auto_blogs', []);
        $auto_approve = is_array($auto_map) && !empty($auto_map[$shop['blog_id']]);

        $gate_meta = [
            'submitted_by'      => (int) $user->ID,
            'submitted_by_name' => (string) ($user->display_name ?: $user->user_login),
            'accountant_name'   => $accountant_name,
            'gift_lines'        => count($gift_lines),
        ];
        if ($auto_approve) {
            TGS_POS_Accountant_Gate::mark_auto_approved($sale_code, $gate_meta);
        } else {
            TGS_POS_Accountant_Gate::mark_pending($sale_code, $gate_meta);
        }

        $entry_id  = null;
        $entry_url = '';
        if (class_exists('TGS_Audit_Log')) {
            $names = wp_list_pluck($gift_lines, 'name');
            $summary = sprintf(
                'Gửi duyệt %d dòng quà tặng ngoài (SL %s) — %s',
                count($gift_lines),
                rtrim(rtrim(number_format($gift_qty_total, 2), '0'), '.'),
                implode(', ', array_slice(array_filter($names), 0, 3)) . (count($names) > 3 ? '…' : '')
            );

            /*
             * KHÔNG tự dựng $zalo_text ở đây — truyền 'zalo_text' cho record()
             * là ghi đè TOÀN BỘ nội dung mặc định (mất luôn link nhật ký, vì
             * link chỉ được TGS_Audit_Zalo::build_message() tự nối khi KHÔNG
             * có override). Để record() tự gọi build_message(), đã được sửa
             * để nhận diện channel='pos_gift' và tự liệt kê từng dòng quà +
             * nhắc tên kế toán từ changes.accountant_name — xem
             * tgs_audit_log/includes/class-tgs-audit-zalo.php.
             */
            // Auto: bản ghi ghi thẳng approval = approved + cờ auto. Vẫn để
            // action = 'gift_pending_approval' để đi đúng luật bắn Zalo mà shop
            // đã bật sẵn (build_message tự đổi lời văn khi thấy approval.auto).
            $approval_change = $auto_approve
                ? [
                    'status' => 'approved',
                    'auto'   => true,
                    'by'     => 'Tự động duyệt',
                    'at'     => current_time('mysql'),
                ]
                : ['status' => 'pending'];

            $entry_id = TGS_Audit_Log::record([
                'channel'      => 'pos_gift',
                'action'       => 'gift_pending_approval',
                'action_label' => $auto_approve
                    ? 'Quà tặng ngoài — tự động duyệt'
                    : 'Gửi quà tặng ngoài chờ kế toán duyệt',
                'severity'     => 'sensitive',
                'site'         => $shop,
                'target'       => [
                    'type' => 'gio_hang_cho_duyet',
                    'id'   => 0,
                    'code' => $sale_code,
                    'shop' => $shop['code'],
                ],
                'summary'      => $summary,
                'changes'      => [
                    'cart_snapshot'   => [
                        'cart'     => $cart,
                        // Dòng đã tính sẵn CK/thành tiền + tổng cuối — modal xem duyệt
                        // ưu tiên đọc từ đây (xem pos-gift-modal.js renderLines()).
                        'rows'     => $cart_rows,
                        'totals'   => $totals,
                        'customer' => $customer,
                        'note'     => $note,
                    ],
                    'gift_lines'      => $gift_lines,
                    'other_lines'     => $other_lines,
                    'accountant_name' => $accountant_name,
                    'approval'        => $approval_change,
                ],
            ]);

            if ($entry_id) {
                // Truyền cả channel — entry_url() cần nó để trỏ đúng màn "Nhật ký
                // chờ kế toán duyệt" (khác trang nhật ký chung). Chỉ đưa chuỗi id
                // trần sẽ rơi về link mặc định sai màn.
                $entry_url = TGS_Audit_Log::entry_url(['id' => $entry_id, 'channel' => 'pos_gift']);
            }
        }

        wp_send_json_success([
            'status'    => $auto_approve ? 'auto_approved' : 'pending',
            'auto'      => $auto_approve,
            'entry_id'  => $entry_id,
            'entry_url' => $entry_url,
            'message'   => $auto_approve
                ? 'Shop đang bật tự động duyệt — đơn đã được duyệt luôn, bấm Thanh toán được ngay. (Đã gửi Zalo cho kế toán biết.)'
                : 'Đã gửi kế toán duyệt. Hoá đơn tạm khoá cho tới khi được duyệt.',
        ]);
    }

    /**
     * Kiểm tra lại trạng thái duyệt — gọi từ đầu submitOrder() lúc bấm
     * "Thanh toán", KHÔNG tin cache client vì kế toán có thể duyệt bất cứ lúc
     * nào mà không báo ngược lại tab.
     */
    public static function check_approval()
    {
        self::guard();

        $sale_code = sanitize_text_field((string) wp_unslash($_POST['sale_code'] ?? ''));
        if ($sale_code === '') {
            wp_send_json_error(['message' => 'Thiếu mã phiếu.']);
        }

        $data = TGS_POS_Accountant_Gate::get_status($sale_code);
        wp_send_json_success([
            'status' => $data['status'] ?? 'none',
            'data'   => $data ?: null,
        ]);
    }
}

TGS_POS_Ajax_Gift_Approval::init();
