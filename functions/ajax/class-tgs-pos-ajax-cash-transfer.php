<?php
/**
 * AJAX cho CHUYỂN QUỸ (phiếu chuyển tiền giữa chi nhánh) — độc lập, danh mục từ phần mềm kế toán, không dùng HTsoft.
 * Actions: list / bootstrap / save / update. Nonce dùng chung 'tmd_pos_nonce'.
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
        add_action('wp_ajax_tgs_pos_ct_save', [__CLASS__, 'save']);
        add_action('wp_ajax_tgs_pos_ct_update', [__CLASS__, 'update']);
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

    /**
     * [2026-11-25 Võ Hoàng] Dữ liệu form phiếu chuyển tiền đưa vào TGS_POS_Cash_Transfer_Service::save_transfer() /
     * update_transfer() — dùng chung cho AJAX này và REST tgs-pos/v1/cash-transfers của màn React (TGS_POS_Quy_Rest).
     * $src là dữ liệu đã bỏ gạch chéo (AJAX truyền wp_unslash($_POST); REST truyền tham số yêu cầu). Phiếu sửa không nhận ngày.
     */
    public static function payload(array $src, bool $with_date = true): array
    {
        $text = static function ($key) use ($src) {
            return sanitize_text_field((string) ($src[$key] ?? ''));
        };
        $payload = [
            'from_srid'        => $text('from_srid'),
            'from_code'        => $text('from_code'),
            'to_srid'          => $text('to_srid'),
            'to_code'          => $text('to_code'),
            'from_bank_id'     => $text('from_bank_id'),
            'to_bank_id'       => $text('to_bank_id'),
            'reason_code'      => $text('reason_code'),
            'recv_reason_code' => $text('recv_reason_code'),
            'amount'           => (float) ($src['amount'] ?? 0),
        ];
        if ($with_date) {
            $payload['transfer_date'] = $text('transfer_date');
        }
        $payload['shift'] = $text('shift');
        $payload['description'] = $text('description');
        return $payload;
    }

    public static function save()
    {
        self::check();
        $res = TGS_POS_Cash_Transfer_Service::save_transfer(self::payload(wp_unslash($_POST)));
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
        $res = TGS_POS_Cash_Transfer_Service::update_transfer($ct_id, self::payload(wp_unslash($_POST), false));
        if (empty($res['ok'])) {
            wp_send_json_error(['message' => $res['message'] ?? 'Cập nhật thất bại.'], 400);
        }
        wp_send_json_success($res);
    }
}

TGS_POS_Ajax_Cash_Transfer::init();
