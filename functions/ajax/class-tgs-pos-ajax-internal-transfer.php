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
        // Poll NỀN toàn POS (mọi trang, kể cả bán hàng): tự đồng bộ (throttle 60s) → báo phiếu mới.
        add_action('wp_ajax_tgs_pos_transfer_check', [__CLASS__, 'transfer_check']);
    }

    /**
     * Poll nền: chạy auto-sync (đã throttle 60s) rồi trả số phiếu vừa tạo/sửa để
     * client hiện modal cảnh báo — dùng trên MỌI trang POS, không chỉ màn "Phiếu nội bộ".
     */
    public static function transfer_check()
    {
        self::guard();
        // KIỂM SOÁT PER-SHOP: chỉ QUERY HTsoft khi shop này được BẬT ở trang cấu hình
        // (Quản trị → Quét chuyển kho HTsoft). Mặc định TẮT -> trả 0/0, KHÔNG chạm HTsoft.
        if (class_exists('TGS_POS_Transfer_Poll') && !TGS_POS_Transfer_Poll::is_enabled()) {
            wp_send_json_success(['created' => 0, 'updated' => 0, 'skipped' => 'disabled']);
        }
        $auto = class_exists('TGS_POS_Transfer_Sync') ? TGS_POS_Transfer_Sync::maybe_auto_sync() : null;
        wp_send_json_success([
            'created' => is_array($auto) ? (int) ($auto['created'] ?? 0) : 0,
            'updated' => is_array($auto) ? (int) ($auto['updated'] ?? 0) : 0,
        ]);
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

        if (is_array($auto_synced) && ((int) ($auto_synced['created'] ?? 0) + (int) ($auto_synced['updated'] ?? 0)) > 0) {
            $result['auto_sync'] = $auto_synced; // {created, updated} → client hiện modal toàn trang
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
