<?php

/**
 * Đầu vào AJAX cho màn hình "Phiếu nội bộ" của POS.
 *
 * Lớp này chỉ lo nonce + làm sạch tham số rồi giao cho
 * TGS_POS_Internal_Transfer_Service. Toàn bộ nghiệp vụ nằm ở service.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_Internal_Transfer
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_internal_transfer_list', [__CLASS__, 'list_tickets']);
        add_action('wp_ajax_tgs_pos_internal_transfer_report', [__CLASS__, 'report']);
        add_action('wp_ajax_tgs_pos_internal_transfer_detail', [__CLASS__, 'ticket_detail']);
        add_action('wp_ajax_tgs_pos_internal_transfer_approve', [__CLASS__, 'approve_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_reject', [__CLASS__, 'reject_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_restore', [__CLASS__, 'restore_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_unapprove', [__CLASS__, 'unapprove_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_save_notes', [__CLASS__, 'save_notes']);
        // [2026-12-02 Võ Hoàng] ot-chuong: bỏ hẳn Nhật ký thay đổi chuyển kho (đường đọc) (đóng góp); phiếu vẫn GHI kênh JSONL 'transfer' (TGS_POS_Internal_Transfer_Service::jsonl_log) để tra lỗi.
    }

    public static function list_tickets()
    {
        self::guard();

        $result = TGS_POS_Internal_Transfer_Service::get_list([
            'direction' => sanitize_key(wp_unslash($_POST['direction'] ?? 'all')),
            'status'    => sanitize_key(wp_unslash($_POST['status'] ?? 'all')),
            'search'    => sanitize_text_field(wp_unslash($_POST['search'] ?? '')),
            'date_from' => sanitize_text_field(wp_unslash($_POST['date_from'] ?? '')),
            'date_to'   => sanitize_text_field(wp_unslash($_POST['date_to'] ?? '')),
            'page'      => (int) ($_POST['page'] ?? 1),
            'per_page'  => (int) ($_POST['per_page'] ?? 0),
        ]);

        wp_send_json_success($result);
    }

    /** Báo cáo dòng hàng chỉ đọc dữ liệu BTSoft đã materialize tại POS. */
    public static function report()
    {
        self::guard();
        $result = TGS_POS_Internal_Transfer_Service::get_report([
            'direction' => sanitize_key(wp_unslash($_POST['direction'] ?? 'all')),
            'status' => sanitize_key(wp_unslash($_POST['status'] ?? 'all')),
            'search' => sanitize_text_field(wp_unslash($_POST['search'] ?? '')),
            'date_from' => sanitize_text_field(wp_unslash($_POST['date_from'] ?? '')),
            'date_to' => sanitize_text_field(wp_unslash($_POST['date_to'] ?? '')),
            'page' => (int) ($_POST['page'] ?? 1),
            'per_page' => (int) ($_POST['per_page'] ?? 50),
        ]);
        self::reply($result);
    }

    public static function ticket_detail()
    {
        self::guard();

        $result = TGS_POS_Internal_Transfer_Service::get_detail((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function approve_ticket()
    {
        self::guard();

        $result = TGS_POS_Internal_Transfer_Service::approve(
            (int) ($_POST['ledger_id'] ?? 0),
            sanitize_textarea_field(wp_unslash($_POST['note'] ?? ''))
        );
        self::reply($result);
    }

    public static function reject_ticket()
    {
        self::guard();

        // Cổng MẬT KHẨU: hủy phiếu (kể cả đang chờ duyệt HAY đã duyệt) phải nhập đúng
        // mật khẩu Thuy!@# — tránh lỡ tay đảo tồn kho.
        $password = (string) wp_unslash($_POST['password'] ?? '');
        if ($password !== 'Thuy!@#') {
            wp_send_json_error(['message' => 'Sai mật khẩu hủy phiếu. Nhập đúng mật khẩu để hủy.'], 403);
        }

        $reason = sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Hủy phiếu (xác nhận bằng mật khẩu)';
        }

        $result = TGS_POS_Internal_Transfer_Service::reject(
            (int) ($_POST['ledger_id'] ?? 0),
            $reason
        );
        self::reply($result);
    }

    public static function restore_ticket()
    {
        self::guard();

        // Cổng MẬT KHẨU: khôi phục = đổi cha+con về ĐÃ DUYỆT (đảo tồn) → phải nhập đúng Thuy!@#.
        $password = (string) wp_unslash($_POST['password'] ?? '');
        if ($password !== 'Thuy!@#') {
            wp_send_json_error(['message' => 'Sai mật khẩu khôi phục. Nhập đúng mật khẩu để khôi phục phiếu.'], 403);
        }

        $result = TGS_POS_Internal_Transfer_Service::restore((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function unapprove_ticket()
    {
        self::guard();

        // Cổng MẬT KHẨU: quay phiếu đã duyệt về chờ duyệt (đảo tồn) → phải nhập đúng Thuy!@#.
        $password = (string) wp_unslash($_POST['password'] ?? '');
        if ($password !== 'Thuy!@#') {
            wp_send_json_error(['message' => 'Sai mật khẩu. Nhập đúng mật khẩu để quay lại chờ duyệt.'], 403);
        }

        $result = TGS_POS_Internal_Transfer_Service::unapprove((int) ($_POST['ledger_id'] ?? 0));
        self::reply($result);
    }

    public static function save_notes()
    {
        self::guard();

        $ledger_id = (int) ($_POST['ledger_id'] ?? 0);

        $note = null;
        if (isset($_POST['note'])) {
            $note = sanitize_textarea_field(wp_unslash($_POST['note']));
        }

        // item_notes gửi lên dạng JSON {item_id: "ghi chú"}.
        $item_notes = [];
        if (!empty($_POST['item_notes'])) {
            $decoded = json_decode(wp_unslash($_POST['item_notes']), true);
            if (is_array($decoded)) {
                foreach ($decoded as $item_id => $value) {
                    $item_notes[(int) $item_id] = sanitize_textarea_field((string) $value);
                }
            }
        }

        $result = TGS_POS_Internal_Transfer_Service::save_notes($ledger_id, $note, $item_notes);
        self::reply($result);
    }

    private static function guard()
    {
        check_ajax_referer('tmd_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Phiên đăng nhập đã hết hạn. Đăng nhập lại giúp em.'], 401);
        }

        if (!class_exists('TGS_POS_Internal_Transfer_Service')) {
            wp_send_json_error(['message' => 'Thiếu module phiếu nội bộ của POS.'], 500);
        }
    }

    /** Đổi kết quả service (mảng | WP_Error) thành phản hồi JSON. */
    private static function reply($result)
    {
        if (is_wp_error($result)) {
            $data   = $result->get_error_data();
            $status = is_array($data) && !empty($data['status']) ? (int) $data['status'] : 400;
            wp_send_json_error(['message' => $result->get_error_message()], $status);
        }

        wp_send_json_success($result);
    }
}

TGS_POS_Ajax_Internal_Transfer::init();
