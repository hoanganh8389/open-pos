<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Money_Transfer_Service')) {
    $service_file = dirname(__DIR__) . '/class-tgs-pos-money-transfer-service.php';
    if (file_exists($service_file)) {
        require_once $service_file;
    }
}

class TGS_POS_Ajax_Money_Transfer
{
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_money_transfer_list', [__CLASS__, 'list_transfers']);
        add_action('wp_ajax_tgs_pos_money_transfer_bootstrap', [__CLASS__, 'bootstrap']);
        add_action('wp_ajax_tgs_pos_money_transfer_search_user', [__CLASS__, 'search_user']);
        add_action('wp_ajax_tgs_pos_money_transfer_save', [__CLASS__, 'save']);
    }

    private static function check()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Vui lòng đăng nhập trước.'], 401);
        }

        check_ajax_referer('tmd_pos_nonce', 'nonce');
    }

    public static function bootstrap()
    {
        self::check();

        $voucher_id = isset($_POST['voucher_id']) ? (int) $_POST['voucher_id'] : 0;
        $data = TGS_POS_Money_Transfer_Service::get_bootstrap($voucher_id);
        if (is_wp_error($data)) {
            wp_send_json_error(['message' => $data->get_error_message()], 400);
        }

        wp_send_json_success($data);
    }

    public static function list_transfers()
    {
        self::check();

        $page = max(1, intval($_POST['page'] ?? 1));
        $per_page = 50;
        $total = 0;
        $filters = json_decode(wp_unslash($_POST['column_filters'] ?? '{}'), true);
        $filters = is_array($filters) ? $filters : [];
        $rows = TGS_POS_Money_Transfer_Service::list_transfers($per_page, ($page - 1) * $per_page, $total, $filters);
        if (is_wp_error($rows)) {
            wp_send_json_error(['message' => $rows->get_error_message()], 400);
        }

        wp_send_json_success([
            'rows' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $per_page,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $per_page)),
            ],
        ]);
    }

    public static function search_user()
    {
        self::check();

        $query = isset($_POST['q']) ? wp_unslash($_POST['q']) : '';
        $blog_id = isset($_POST['blog_id']) ? (int) $_POST['blog_id'] : 0;

        $rows = TGS_POS_Money_Transfer_Service::search_users($query, $blog_id);
        if (is_wp_error($rows)) {
            wp_send_json_error(['message' => $rows->get_error_message()], 400);
        }

        wp_send_json_success(['rows' => $rows]);
    }

    public static function save()
    {
        self::check();

        $payload = [
            'voucher_id' => isset($_POST['voucher_id']) ? (int) $_POST['voucher_id'] : 0,
            'status' => isset($_POST['status']) ? (int) $_POST['status'] : 0,
            'from_fund_type' => isset($_POST['from_fund_type']) ? (int) $_POST['from_fund_type'] : 1,
            'to_fund_type' => isset($_POST['to_fund_type']) ? (int) $_POST['to_fund_type'] : 2,
            'from_bank_id' => isset($_POST['from_bank_id']) ? (int) $_POST['from_bank_id'] : 0,
            'to_bank_id' => isset($_POST['to_bank_id']) ? (int) $_POST['to_bank_id'] : 0,
            'from_blog_id' => isset($_POST['from_blog_id']) ? (int) $_POST['from_blog_id'] : 0,
            'to_blog_id' => isset($_POST['to_blog_id']) ? (int) $_POST['to_blog_id'] : 0,
            'reason_out_id' => isset($_POST['reason_out_id']) ? (int) $_POST['reason_out_id'] : 0,
            'reason_in_id' => isset($_POST['reason_in_id']) ? (int) $_POST['reason_in_id'] : 0,
            'reason_out_account_code' => isset($_POST['reason_out_account_code']) ? wp_unslash($_POST['reason_out_account_code']) : '',
            'reason_in_account_code' => isset($_POST['reason_in_account_code']) ? wp_unslash($_POST['reason_in_account_code']) : '',
            'to_user_id' => isset($_POST['to_user_id']) ? (int) $_POST['to_user_id'] : 0,
            'amount' => isset($_POST['amount']) ? (float) $_POST['amount'] : 0,
            'voucher_date' => isset($_POST['voucher_date']) ? wp_unslash($_POST['voucher_date']) : '',
            'shift_code' => isset($_POST['shift_code']) ? wp_unslash($_POST['shift_code']) : '',
            'reference_code' => isset($_POST['reference_code']) ? wp_unslash($_POST['reference_code']) : '',
            'description' => isset($_POST['description']) ? wp_unslash($_POST['description']) : '',
            'note' => isset($_POST['note']) ? wp_unslash($_POST['note']) : '',
        ];

        $result = TGS_POS_Money_Transfer_Service::save_transfer($payload);
        if (is_wp_error($result)) {
            wp_send_json_error(['message' => $result->get_error_message()], 400);
        }

        wp_send_json_success($result);
    }
}

TGS_POS_Ajax_Money_Transfer::init();
