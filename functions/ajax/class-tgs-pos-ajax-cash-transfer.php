<?php
/**
 * AJAX cho CHUYỂN QUỸ đồng bộ HTsoft (CHUYENTIENSHOWROOM).
 * Actions: list / bootstrap / resync / save. Nonce dùng chung 'tmd_pos_nonce'.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Cash_Transfer_Service')) {
    $f = dirname(__DIR__) . '/class-tgs-pos-cash-transfer-service.php';
    if (file_exists($f)) {
        require_once $f;
    }
}

class TGS_POS_Ajax_Cash_Transfer
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_ct_list', [__CLASS__, 'list_transfers']);
        add_action('wp_ajax_tgs_pos_ct_bootstrap', [__CLASS__, 'bootstrap']);
        add_action('wp_ajax_tgs_pos_ct_resync', [__CLASS__, 'resync']);
        add_action('wp_ajax_tgs_pos_ct_save', [__CLASS__, 'save']);
        add_action('wp_ajax_tgs_pos_ct_update', [__CLASS__, 'update']);
        add_action('wp_ajax_tgs_pos_ct_repush', [__CLASS__, 'repush']);
    }

    private static function check()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Vui lòng đăng nhập trước.'], 401);
        }
        check_ajax_referer('tmd_pos_nonce', 'nonce');
    }

    public static function list_transfers()
    {
        self::check();
        $filters = json_decode(wp_unslash($_POST['column_filters'] ?? '{}'), true);
        $filters = is_array($filters) ? $filters : [];
        $total = 0;
        $rows = TGS_POS_Cash_Transfer_Service::list_transfers($filters, 500, 0, $total);
        wp_send_json_success(['rows' => $rows, 'total' => $total]);
    }

    public static function bootstrap()
    {
        self::check();
        wp_send_json_success(TGS_POS_Cash_Transfer_Service::bootstrap());
    }

    public static function resync()
    {
        self::check();
        $res = TGS_POS_Cash_Transfer_Service::resync(500);
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => $res['message'] ?? 'Đồng bộ thất bại.'], 400);
        }
        wp_send_json_success($res);
    }

    public static function save()
    {
        self::check();
        $payload = [
            'from_srid'        => sanitize_text_field(wp_unslash($_POST['from_srid'] ?? '')),
            'from_code'        => sanitize_text_field(wp_unslash($_POST['from_code'] ?? '')),
            'to_srid'          => sanitize_text_field(wp_unslash($_POST['to_srid'] ?? '')),
            'to_code'          => sanitize_text_field(wp_unslash($_POST['to_code'] ?? '')),
            'from_bank_id'     => sanitize_text_field(wp_unslash($_POST['from_bank_id'] ?? '')),
            'to_bank_id'       => sanitize_text_field(wp_unslash($_POST['to_bank_id'] ?? '')),
            'reason_code'      => sanitize_text_field(wp_unslash($_POST['reason_code'] ?? '')),
            'recv_reason_code' => sanitize_text_field(wp_unslash($_POST['recv_reason_code'] ?? '')),
            'amount'           => (float) ($_POST['amount'] ?? 0),
            'transfer_date'    => sanitize_text_field(wp_unslash($_POST['transfer_date'] ?? '')),
            'shift'            => sanitize_text_field(wp_unslash($_POST['shift'] ?? '')),
            'description'      => sanitize_text_field(wp_unslash($_POST['description'] ?? '')),
        ];
        $res = TGS_POS_Cash_Transfer_Service::save_transfer($payload);
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => $res['message'] ?? 'Lưu thất bại.'], 400);
        }
        wp_send_json_success($res);
    }

    public static function update()
    {
        self::check();
        $ct_id = (int) ($_POST['ct_id'] ?? 0);
        if ($ct_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã phiếu cần sửa.'], 400);
        }
        $payload = [
            'from_srid' => sanitize_text_field(wp_unslash($_POST['from_srid'] ?? '')),
            'from_code' => sanitize_text_field(wp_unslash($_POST['from_code'] ?? '')),
            'to_srid' => sanitize_text_field(wp_unslash($_POST['to_srid'] ?? '')),
            'to_code' => sanitize_text_field(wp_unslash($_POST['to_code'] ?? '')),
            'from_bank_id' => sanitize_text_field(wp_unslash($_POST['from_bank_id'] ?? '')),
            'to_bank_id' => sanitize_text_field(wp_unslash($_POST['to_bank_id'] ?? '')),
            'reason_code' => sanitize_text_field(wp_unslash($_POST['reason_code'] ?? '')),
            'recv_reason_code' => sanitize_text_field(wp_unslash($_POST['recv_reason_code'] ?? '')),
            'amount' => (float) ($_POST['amount'] ?? 0),
            'shift' => sanitize_text_field(wp_unslash($_POST['shift'] ?? '')),
            'description' => sanitize_text_field(wp_unslash($_POST['description'] ?? '')),
        ];
        $res = TGS_POS_Cash_Transfer_Service::update_transfer($ct_id, $payload);
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => $res['message'] ?? 'Cập nhật thất bại.'], 400);
        }
        wp_send_json_success($res);
    }

    public static function repush()
    {
        self::check();
        $ct_id = (int) ($_POST['ct_id'] ?? 0);
        if ($ct_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu mã phiếu.'], 400);
        }
        $res = TGS_POS_Cash_Transfer_Service::push_to_htsoft($ct_id);
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => $res['message'] ?? 'Đẩy lại thất bại.'], 400);
        }
        wp_send_json_success($res);
    }
}

TGS_POS_Ajax_Cash_Transfer::init();
