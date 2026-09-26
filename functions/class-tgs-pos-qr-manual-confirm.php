<?php

/**
 * NHÂN VIÊN BẤM "ĐÃ THANH TOÁN" TRÊN MODAL QR CHUYỂN KHOẢN → phát sự kiện.
 *
 * Để kế toán kiểm soát: hệ thống vẫn tự dò biến động số dư (VTBPoller), nhưng
 * nhân viên có thể bấm "Đã thanh toán" trước khi tiền về thật. Mỗi lần bấm
 * đều được báo, kèm câu trả lời quan trọng nhất: LÚC BẤM NGÂN HÀNG ĐÃ BÁO TIỀN
 * VỀ CHƯA ($paid_before — đọc TRƯỚC khi mark_paid_manually()).
 *
 * Gọi từ cả ba đường xác nhận QR ở máy chủ (class-tgs-pos-ajax-order.php):
 *   sale        check_payment_status(force_commit=1) — màn bán hàng, đối trừ
 *               phiếu hoàn, chia nhiều hình thức lúc bán
 *   extra       add_order_payment()        — thu thêm / thu nợ bằng QR
 *   extra_multi add_order_payment_multi()  — thu thêm đa hình thức có dòng QR
 *
 * Chỉ phát do_action('tgs_pos_qr_manual_confirmed'); gửi Zalo cho nhóm nào do
 * tgs_audit_log quyết (menu Gửi Zalo theo sự kiện). Không có plugin đó / shop
 * chưa bật = không đọc gì thêm. Mọi lỗi ở đây nuốt im — không được làm hỏng
 * việc thu tiền.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_QR_Manual_Confirm
{
    const SOURCES = [
        'sale'        => 'Màn bán hàng — thanh toán đơn',
        'extra'       => 'Lịch sử thanh toán — thu thêm',
        'extra_multi' => 'Lịch sử thanh toán — thu thêm đa hình thức',
    ];

    /**
     * @param array $a {
     *   @type string $source       sale | extra | extra_multi
     *   @type int    $payment_id   id yêu cầu thanh toán QR (TTCK)
     *   @type bool   $paid_before  ngân hàng đã báo tiền về TRƯỚC lúc bấm chưa
     *   @type int    $order_id     local_ledger_id phiếu bán
     *   @type float  $amount       số tiền của mã QR (thiếu thì đọc từ TTCK)
     * }
     */
    public static function fire(array $a)
    {
        try {
            $blog_id = get_current_blog_id();
            if (!has_action('tgs_pos_qr_manual_confirmed')
                || !apply_filters('tgs_pos_qr_confirm_zalo_wanted', false, $blog_id)) {
                return;
            }

            $payment_id = (int) ($a['payment_id'] ?? 0);
            if ($payment_id <= 0) {
                return;
            }
            // Một mã QR chỉ báo một lần (bấm 2 lần / mạng chập chờn gọi lại)
            $key = 'tgs_pos_qrmc_' . $payment_id;
            if (get_transient($key)) {
                return;
            }
            set_transient($key, 1, 2 * DAY_IN_SECONDS);

            $p = class_exists('TTCK_API') ? (array) TTCK_API::get_payment($payment_id) : [];
            $gi = is_array($p['gateway_info'] ?? null) ? $p['gateway_info'] : [];

            global $wpdb;
            $order_id = (int) ($a['order_id'] ?? 0);
            $order = $order_id > 0 ? $wpdb->get_row($wpdb->prepare(
                "SELECT l.local_ledger_code, l.local_ledger_total_amount, pp.local_ledger_person_name, pp.local_ledger_person_phone
                 FROM {$wpdb->prefix}local_ledger l
                 LEFT JOIN {$wpdb->prefix}local_ledger_person pp ON pp.local_ledger_person_id = l.local_ledger_person_id
                 WHERE l.local_ledger_id = %d",
                $order_id
            ), ARRAY_A) : null;

            $code = (string) ($order['local_ledger_code'] ?? '');
            $created = (string) ($p['created_at'] ?? '');
            $now = current_time('mysql');

            $ctx = [
                'blog_id'      => $blog_id,
                'source'       => (string) ($a['source'] ?? 'sale'),
                'source_label' => self::SOURCES[$a['source'] ?? 'sale'] ?? (string) ($a['source'] ?? ''),
                'payment_id'   => $payment_id,
                'ref_code'     => (string) ($p['ref_code'] ?? ''),
                'paid_before'  => !empty($a['paid_before']),
                'amount'       => (float) ($a['amount'] ?? ($p['amount'] ?? 0)),
                'bank_name'    => (string) ($gi['bank_name'] ?? ($p['bank_name'] ?? '')),
                'account'      => (string) ($gi['account_number'] ?? ''),
                'content'      => (string) ($gi['content'] ?? ($p['bill_code'] ?? '')),
                'qr_created'   => $created,
                'confirmed_at' => $now,
                'wait_seconds' => ($created !== '' && strtotime($created)) ? max(0, strtotime($now) - strtotime($created)) : null,
                'order_id'     => $order_id,
                'sale_code'    => $code,
                'order_total'  => (float) ($order['local_ledger_total_amount'] ?? 0),
                'customer'     => (string) ($order['local_ledger_person_name'] ?? ''),
                'cashier'      => class_exists('TGS_POS_Ajax_Sale_Bill_Zalo')
                    ? TGS_POS_Ajax_Sale_Bill_Zalo::cashier_label_for_user(get_current_user_id())
                    : (string) wp_get_current_user()->display_name,
                'lookup_url'   => $code !== '' ? add_query_arg([
                    'order_code' => $code,
                    'blog_id'    => $blog_id,
                ], home_url('/tra-cuu-hoa-don-dien-tu/')) : '',
            ];

            do_action('tgs_pos_qr_manual_confirmed', $ctx);
        } catch (\Throwable $e) {
            error_log('[TGS POS] báo "Đã thanh toán" QR lỗi: ' . $e->getMessage());
        }
    }
}
