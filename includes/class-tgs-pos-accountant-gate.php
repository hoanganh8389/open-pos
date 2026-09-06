<?php

/**
 * Cổng "chờ kế toán duyệt" cho quà tặng ngoài thêm thủ công ở giỏ hàng POS.
 *
 * KHÔNG có bảng DB riêng — chỉ một `option` của CHÍNH site shop đó (không
 * phải site_option), khoá theo mã phiếu (tab.meta.invoiceCode, đã sinh sẵn từ
 * lúc mở tab, KHÔNG cần ghi local_ledger). Đúng khuôn
 * TGS_POS_Recon_Gate::draft_option_key() đang dùng cho giải trình đối chiếu
 * tồn kho — xem includes/class-tgs-pos-recon-gate.php.
 *
 * Vòng đời: composing (đang soạn, chưa gửi) → pending (đã "Chốt gửi kế toán
 * duyệt", giỏ khoá cứng) → approved | rejected. KHÔNG có hàng chờ vô hạn —
 * nhân viên không được duyệt cứ đóng tab là xong, chưa từng ghi gì vào DB.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Accountant_Gate
{
    const STATUS_PENDING  = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';

    /** Khoá option — theo mã phiếu, không phải mã hàng như bên Recon_Gate */
    public static function option_key($sale_code)
    {
        return 'tgs_pos_accountant_gate_' . substr(md5((string) $sale_code), 0, 20);
    }

    public static function get_status($sale_code)
    {
        $sale_code = trim((string) $sale_code);
        if ($sale_code === '') {
            return null;
        }
        $data = get_option(self::option_key($sale_code), null);
        return is_array($data) ? $data : null;
    }

    public static function is_approved($sale_code)
    {
        $data = self::get_status($sale_code);
        return is_array($data) && ($data['status'] ?? '') === self::STATUS_APPROVED;
    }

    /**
     * Ghi nhận đã gửi kế toán duyệt. Gọi từ
     * TGS_POS_Ajax_Gift_Approval::submit_for_approval().
     *
     * @param string $sale_code
     * @param array  $meta { entry_id, entry_channel, accountant_name, submitted_by, submitted_at }
     */
    public static function mark_pending($sale_code, array $meta = [])
    {
        $sale_code = trim((string) $sale_code);
        if ($sale_code === '') {
            return false;
        }
        $data = array_merge([
            'status'       => self::STATUS_PENDING,
            'sale_code'    => $sale_code,
            'submitted_at' => current_time('mysql'),
        ], $meta);

        return update_option(self::option_key($sale_code), $data, false);
    }

    /**
     * Kế toán bấm Duyệt. Gọi TỪ site của chính shop đó — bên tgs_audit_log
     * (chạy trên site trung tâm) phải switch_to_blog() trước khi gọi hàm này.
     *
     * @param array $approver { user_id, name }
     */
    public static function approve($sale_code, array $approver = [])
    {
        $sale_code = trim((string) $sale_code);
        if ($sale_code === '') {
            return false;
        }
        $data = self::get_status($sale_code) ?: ['sale_code' => $sale_code];
        $data['status']      = self::STATUS_APPROVED;
        $data['approved_by'] = (int) ($approver['user_id'] ?? 0);
        $data['approved_name'] = (string) ($approver['name'] ?? '');
        $data['approved_at'] = current_time('mysql');

        return update_option(self::option_key($sale_code), $data, false);
    }

    /**
     * SHOP BẬT "TỰ ĐỘNG DUYỆT" (cấu hình bên tgs_audit_log theo blog_id) —
     * đánh dấu luôn approved ngay lúc nhân viên "Chốt gửi kế toán duyệt", để
     * cổng thanh toán (is_approved) cho qua, không phải chờ ai bấm.
     *
     * Vẫn ghi status = approved (TGS_POS_Gift_Order_Gate chỉ soi đúng nhãn này)
     * kèm cờ `auto` = true để hạ nguồn phân biệt "máy tự duyệt" với "kế toán duyệt".
     */
    public static function mark_auto_approved($sale_code, array $meta = [])
    {
        $sale_code = trim((string) $sale_code);
        if ($sale_code === '') {
            return false;
        }
        $now = current_time('mysql');
        $data = array_merge([
            'status'        => self::STATUS_APPROVED,
            'auto'          => true,
            'sale_code'     => $sale_code,
            'submitted_at'  => $now,
            'approved_at'   => $now,
            'approved_by'   => 0,
            'approved_name' => 'Tự động duyệt',
        ], $meta);

        return update_option(self::option_key($sale_code), $data, false);
    }

    /** Kế toán bấm Từ chối — nhẹ, chỉ đổi nhãn, KHÔNG bắt buộc dùng ở v1 */
    public static function reject($sale_code, array $rejecter = [], $reason = '')
    {
        $sale_code = trim((string) $sale_code);
        if ($sale_code === '') {
            return false;
        }
        $data = self::get_status($sale_code) ?: ['sale_code' => $sale_code];
        $data['status']        = self::STATUS_REJECTED;
        $data['rejected_by']   = (int) ($rejecter['user_id'] ?? 0);
        $data['rejected_name'] = (string) ($rejecter['name'] ?? '');
        $data['rejected_at']   = current_time('mysql');
        $data['reject_reason'] = sanitize_text_field((string) $reason);

        return update_option(self::option_key($sale_code), $data, false);
    }

    /** Dọn cổng sau khi đơn thật đã lên (không bắt buộc gọi — option nhẹ, để lại cũng không sao) */
    public static function clear($sale_code)
    {
        $sale_code = trim((string) $sale_code);
        if ($sale_code === '') {
            return false;
        }
        return delete_option(self::option_key($sale_code));
    }
}
