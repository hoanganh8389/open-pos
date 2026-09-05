<?php

defined('ABSPATH') || exit;

/**
 * Polling polling VTB VTBPoller — kiểm tra VietinBank API ngay sau khi QR hiện.
 *
 * Luồng:
 *   1. Frontend gọi mỗi 3 giây trong cửa sổ 5 phút QR (frontend tự quản lý interval).
 *   2. AJAX đọc config VietinBank từ wp_options['ttck'].
 *   3. Login (cache transient 50') + search GD ngày hiện tại.
 *   4. So khớp GD với payment_id đang chờ:
 *      - bill_code có trong description + amount khớp → settle + return success
 *      - bill_code có + amount lệch               → return amount_mismatch
 *      - chỉ amount khớp                          → return warning (KHÔNG settle)
 *      - không khớp gì                            → continue
 *   5. Trả JSON để frontend tự quyết định stop / continue / show toast.
 *
 * KHÔNG dùng cron. KHÔNG tự settle khi chỉ match amount — staff phải bấm
 * "Đã thanh toán" thủ công cho trường hợp này.
 */
final class TGS_POS_VietinBank_Check
{
    /**
     * Khoảng cách amount tối đa (VND) để vẫn coi là "có GD lân cận, cần
     * kiểm tra". Ngoài khoảng này thì bỏ qua.
     */
    const NEAR_MATCH_TOLERANCE = 50000;

    public static function init()
    {
        add_action('wp_ajax_tgs_pos_vtb_check_payment', [__CLASS__, 'check_payment']);
    }

    public static function check_payment()
    {
        check_ajax_referer('tgs_pos_vtb_check_payment', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.'], 403);
        }

        $payment_id     = isset($_POST['payment_id']) ? intval($_POST['payment_id']) : 0;
        $bill_code      = isset($_POST['bill_code']) ? sanitize_text_field(wp_unslash($_POST['bill_code'])) : '';
        $expected_amount = isset($_POST['expected_amount']) ? intval($_POST['expected_amount']) : 0;

        if ($payment_id <= 0) {
            wp_send_json_error(['message' => 'Thiếu payment_id.']);
        }

        /*
         * 1. Tìm payment — nếu đã settled/expired/cancelled thì dừng polling.
         */
        if (!class_exists('TTCK_API')) {
            wp_send_json_error(['message' => 'Plugin thanh toán QR chưa sẵn sàng.']);
        }

        $payment = TTCK_API::get_payment($payment_id);
        if (!$payment) {
            wp_send_json_success(['status' => 'stop', 'reason' => 'payment_not_found']);
        }
        if (!empty($payment['is_paid']) || (isset($payment['status']) && $payment['status'] === 'paid')) {
            wp_send_json_success(['status' => 'stop', 'reason' => 'already_paid']);
        }
        if (!empty($payment['is_expired']) || (isset($payment['status']) && in_array($payment['status'], ['expired', 'cancelled'], true))) {
            wp_send_json_success(['status' => 'stop', 'reason' => 'expired_or_cancelled']);
        }

        /*
         * 2. Đọc config VietinBank từ wp_options['ttck'].
         */
        $settings = TTCKPayment::get_settings();
        foreach (['vietinbank_client_id', 'vietinbank_signature', 'vietinbank_password_hash', 'vietinbank_merchant_id'] as $required) {
            if (empty($settings[$required])) {
                wp_send_json_error(['message' => 'Chưa cấu hình VietinBank (' . $required . ').']);
            }
        }

        /*
         * 3. Login (cache transient 50'). Refresh nếu lần trước fail hoặc gần hết.
         */
        $token = get_transient('tgs_pos_vtb_token');
        if (!$token) {
            $api = new TTCK_VietinBank_API();
            $login = $api->login([
                'client_id'     => $settings['vietinbank_client_id'],
                'signature'     => $settings['vietinbank_signature'],
                'username'      => $settings['vietinbank_username'],
                'password_hash' => $settings['vietinbank_password_hash'],
                'language'      => TTCK_VietinBank_API::DEFAULT_LANGUAGE,
            ]);
            if (!$login['ok'] || empty($login['data'])) {
                wp_send_json_error(['message' => 'VietinBank login fail: ' . ($login['error'] ?? 'unknown')]);
            }
            $access = '';
            foreach (['accessToken', 'access_token', 'id_token'] as $k) {
                if (!empty($login['data'][$k])) { $access = $login['data'][$k]; break; }
            }
            if ($access === '') {
                wp_send_json_error(['message' => 'VietinBank login trả 200 nhưng không có access token.']);
            }
            $token = $access;
            set_transient('tgs_pos_vtb_token', $token, 50 * MINUTE_IN_SECONDS);
        }

        /*
         * 4. Search GD hôm nay. Lấy 50 dòng mới nhất (mặc định API sort theo
         *    tranTime desc) — đủ cho lượng GD của 1 shop trong 1 ngày.
         */
        $today = date('d/m/Y');
        $api = new TTCK_VietinBank_API();
        $search = $api->search_transactions([
            'token'       => $token,
            'client_id'   => $settings['vietinbank_client_id'],
            'merchant_id' => $settings['vietinbank_merchant_id'],
            'start_date'  => $today,
            'end_date'    => $today,
            'page'        => 0,
            'size'        => 50,
            'sort'        => 'tranTime,desc',
            'language'    => TTCK_VietinBank_API::DEFAULT_LANGUAGE,
        ]);

        if (!$search['ok']) {
            /*
             * 401 → token có thể đã hết hạn giữa phiên, xoá transient để lần
             * tick sau login lại.
             */
            if ((int) $search['status'] === 401) {
                delete_transient('tgs_pos_vtb_token');
            }
            wp_send_json_error(['message' => 'VietinBank search fail: ' . ($search['error'] ?? 'unknown')]);
        }

        $list = [];
        if (is_array($search['data'])) {
            foreach (['list', 'content', 'data'] as $key) {
                if (!empty($search['data'][$key]) && is_array($search['data'][$key])) {
                    $list = $search['data'][$key];
                    break;
                }
            }
        }

        if (empty($list)) {
            wp_send_json_success(['status' => 'continue', 'count' => 0]);
        }

        /*
         * 5. So khớp. Ưu tiên case 1 (cả bill_code + amount khớp) trước.
         */
        $best_match = null;        // lưu GD match amount-only (case 3) để trả warning
        $best_mismatch = null;    // lưu GD gần amount nhất (case 4)
        $best_diff = PHP_INT_MAX;

        foreach ($list as $txn) {
            if (!is_array($txn)) continue;
            $txn_amount = isset($txn['amount']) ? intval($txn['amount']) : 0;
            if ($txn_amount <= 0) continue;

            $desc = (string) ($txn['transactionDescription'] ?? '');
            $has_bill = $bill_code !== '' && $desc !== '' && strpos($desc, $bill_code) !== false;
            $amount_ok = ($txn_amount === $expected_amount);
            $diff = abs($txn_amount - $expected_amount);

            if ($has_bill && $amount_ok) {
                return self::settle_and_reply($payment_id, $txn, 'success', 'bill_code+amount_match');
            }

            if ($has_bill && !$amount_ok) {
                return self::reply_amount_mismatch($txn, $expected_amount, $bill_code, $desc);
            }

            if (!$has_bill && $amount_ok && $best_match === null) {
                $best_match = $txn;
            }

            if (!$amount_ok && $diff < self::NEAR_MATCH_TOLERANCE && $diff < $best_diff) {
                $best_diff = $diff;
                $best_mismatch = $txn;
            }
        }

        if ($best_match !== null) {
            /*
             * Chỉ khớp amount — KHÔNG settle (theo yêu cầu: chờ staff bấm
             * thủ công). Trả warning để frontend thông báo.
             */
            return self::reply_warning_amount_only($best_match, $expected_amount, $bill_code);
        }

        if ($best_mismatch !== null) {
            return self::reply_warning_near_match($best_mismatch, $expected_amount);
        }

        wp_send_json_success(['status' => 'continue', 'count' => count($list)]);
    }

    /**
     * Settle + trả success.
     */
    private static function settle_and_reply($payment_id, $txn, $status, $reason)
    {
        $settle = TTCK_Payments::settle($payment_id, intval($txn['amount']), [
            'description' => (string) ($txn['transactionDescription'] ?? ''),
            'account'     => (string) ($txn['reqCardNo'] ?? ''),
        ]);

        if (is_wp_error($settle)) {
            // Có thể payment vừa được settle bởi webhook/worker khác → coi như success luôn.
            if ($settle->get_error_code() === 'ttck_already_paid') {
                wp_send_json_success([
                    'status' => 'stop',
                    'reason' => 'already_paid_by_other_worker',
                    'txn'    => self::txn_for_response($txn),
                ]);
            }
            wp_send_json_error(['message' => 'Settle fail: ' . $settle->get_error_message()]);
        }

        wp_send_json_success([
            'status' => 'success',
            'reason' => $reason,
            'txn'    => self::txn_for_response($txn),
        ]);
    }

    private static function reply_amount_mismatch($txn, $expected, $bill_code, $desc)
    {
        wp_send_json_success([
            'status'   => 'amount_mismatch',
            'reason'   => 'bill_code_match_amount_off',
            'txn'      => self::txn_for_response($txn),
            'expected' => $expected,
            'bill_code' => $bill_code,
            'description' => $desc,
        ]);
    }

    private static function reply_warning_amount_only($txn, $expected, $bill_code)
    {
        wp_send_json_success([
            'status'   => 'warning',
            'reason'   => 'amount_only_no_bill',
            'txn'      => self::txn_for_response($txn),
            'expected' => $expected,
            'bill_code' => $bill_code,
            'message'  => 'Có GD cùng amount nhưng description không chứa bill_code — không tự settle, staff kiểm tra thủ công.',
        ]);
    }

    private static function reply_warning_near_match($txn, $expected)
    {
        wp_send_json_success([
            'status'   => 'warning',
            'reason'   => 'near_amount_only',
            'txn'      => self::txn_for_response($txn),
            'expected' => $expected,
            'message'  => 'Có GD gần amount nhưng lệch — kiểm tra thủ công.',
        ]);
    }

    /**
     * Chỉ trả về các field cần cho UI — không dump toàn bộ response VietinBank
     * ra client.
     */
    private static function txn_for_response($txn)
    {
        return [
            'id'                    => (string) ($txn['id'] ?? ''),
            'tranTime'              => (string) ($txn['tranTime'] ?? ''),
            'amount'                => (int) ($txn['amount'] ?? 0),
            'transactionNumber'     => (string) ($txn['transactionNumber'] ?? ''),
            'reqCardName'           => (string) ($txn['reqCardName'] ?? ''),
            'reqCardNo'             => (string) ($txn['reqCardNo'] ?? ''),
            'transactionDescription' => (string) ($txn['transactionDescription'] ?? ''),
            'bankBranch'            => (string) ($txn['bankBranch'] ?? ''),
            'txnReference'          => (string) ($txn['txnReference'] ?? ''),
        ];
    }
}

TGS_POS_VietinBank_Check::init();