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
        add_action('wp_ajax_tgs_pos_internal_transfer_detail', [__CLASS__, 'ticket_detail']);
        add_action('wp_ajax_tgs_pos_internal_transfer_approve', [__CLASS__, 'approve_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_reject', [__CLASS__, 'reject_ticket']);
        add_action('wp_ajax_tgs_pos_internal_transfer_save_notes', [__CLASS__, 'save_notes']);
        // Đồng bộ phiếu chuyển kho từ HTsoft (materialize per-shop). dry=1 → chỉ xem trước.
        add_action('wp_ajax_tgs_pos_internal_transfer_sync', [__CLASS__, 'sync_from_htsoft']);
    }

    /**
     * Kéo phiếu chuyển kho từ HTsoft về cho shop hiện tại (đầu xuất auto-duyệt,
     * đầu nhập chờ duyệt). $_POST['dry']=1 → chỉ TÍNH sẽ tạo gì, KHÔNG ghi.
     */
    public static function sync_from_htsoft()
    {
        self::guard();

        if (!class_exists('TGS_POS_Transfer_Sync')) {
            wp_send_json_error(['message' => 'Thiếu module đồng bộ chuyển kho.'], 500);
        }
        $dry    = !empty($_POST['dry']);
        $result = TGS_POS_Transfer_Sync::sync_current_shop($dry);
        // Bấm đồng bộ THẬT (đã xem preview) → mở khoá auto-sync khi mở màn từ nay.
        if (!$dry && !empty($result['ok'])) {
            TGS_POS_Transfer_Sync::arm_auto_sync();
        }
        wp_send_json_success($result);
    }

    public static function list_tickets()
    {
        self::guard();

        // Tự đồng bộ phiếu chuyển kho mới từ HTsoft (throttle 60s, chỉ sau khi đã bấm đồng bộ tay 1 lần).
        $auto_synced = null;
        if (class_exists('TGS_POS_Transfer_Sync')) {
            $auto_synced = TGS_POS_Transfer_Sync::maybe_auto_sync();
        }

        $result = TGS_POS_Internal_Transfer_Service::get_list([
            'direction' => sanitize_key(wp_unslash($_POST['direction'] ?? 'all')),
            'status'    => sanitize_key(wp_unslash($_POST['status'] ?? 'all')),
            'search'    => sanitize_text_field(wp_unslash($_POST['search'] ?? '')),
            'date_from' => sanitize_text_field(wp_unslash($_POST['date_from'] ?? '')),
            'date_to'   => sanitize_text_field(wp_unslash($_POST['date_to'] ?? '')),
            'page'      => (int) ($_POST['page'] ?? 1),
            'per_page'  => (int) ($_POST['per_page'] ?? 0),
        ]);

        if (is_int($auto_synced) && $auto_synced > 0) {
            $result['auto_synced'] = $auto_synced; // client toast "đã có N phiếu mới"
        }

        wp_send_json_success($result);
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

        $result = TGS_POS_Internal_Transfer_Service::reject(
            (int) ($_POST['ledger_id'] ?? 0),
            sanitize_textarea_field(wp_unslash($_POST['reason'] ?? ''))
        );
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
