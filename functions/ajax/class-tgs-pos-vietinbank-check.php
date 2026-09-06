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
 *      - TGS<ID> duy nhất + amount khớp → settle + return success
 *      - bill_code + amount chỉ là fallback khi ngân hàng bỏ token và thời
 *        điểm GD không trước lúc tạo QR.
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

        // [TGS-VTB] DEBUG: bắt đầu 1 tick polling
        $t0 = microtime(true);
        self::vtb_log(sprintf(
            'TICK start | payment_id=%d bill_code=%s expected_amount=%d user=%d',
            $payment_id, $bill_code, $expected_amount, get_current_user_id()
        ));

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
            self::vtb_log('TICK stop | reason=payment_not_found | elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_success(['status' => 'stop', 'reason' => 'payment_not_found']);
        }
        if (!empty($payment['is_paid']) || (isset($payment['status']) && $payment['status'] === 'paid')) {
            self::vtb_log('TICK stop | reason=already_paid | elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_success(['status' => 'stop', 'reason' => 'already_paid']);
        }
        if (!empty($payment['is_expired']) || (isset($payment['status']) && in_array($payment['status'], ['expired', 'cancelled'], true))) {
            self::vtb_log('TICK stop | reason=expired_or_cancelled | elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_success(['status' => 'stop', 'reason' => 'expired_or_cancelled']);
        }

        // Browser không quyết định mã match. QR mới có TGS<ID> trong nội dung,
        // là token duy nhất của lần cấp QR; QR cũ không có token sẽ không tự
        // settle chỉ dựa vào bill_code dùng chung.
        $bill_code = (string) ($payment['bill_code'] ?? $bill_code);
        // POS có thể được deploy trước plugin TTCK. Không gọi trực tiếp method
        // mới của TTCK ở đây, nếu không deployment lệch phiên bản sẽ fatal 500.
        $payment_token = self::payment_match_token($payment);
        $has_unique_token = $payment_token !== '' && self::description_has_token((string) ($payment['content'] ?? ''), $payment_token);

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
         * 3. Lấy token — helper tự động login khi cache miss/sắp hết hạn.
         *    Cache dùng chung key với tab admin (TTCK_VietinBank_API::TOKEN_TRANSIENT),
         *    nên tick poll ở POS và Test tab admin cùng dùng 1 token.
         */
        $token = TTCK_VietinBank_API::get_token($settings);
        if (is_wp_error($token)) {
            self::vtb_log('TICK fail | token_error=' . $token->get_error_code() . ' elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_error(['message' => $token->get_error_message()]);
        }
        self::vtb_log('token OK | preview=' . substr((string) $token, 0, 12) . '…');

        /*
         * 4. Search GD hôm nay. Lấy 50 dòng mới nhất (mặc định API sort theo
         *    tranTime desc) — đủ cho lượng GD của 1 shop trong 1 ngày.
         *
         *    Retry-on-401: nếu cached token thực sự expired (VietinBank TTL
         *    ngắn hơn expires_at dự đoán) → xoá cache + login lại + retry.
         */
        $today = date('d/m/Y');
        $api = new TTCK_VietinBank_API();
        $search_args = [
            'token'       => $token,
            'client_id'   => $settings['vietinbank_client_id'],
            'merchant_id' => $settings['vietinbank_merchant_id'],
            'start_date'  => $today,
            'end_date'    => $today,
            'search_type' => '1',
            'page'        => 0,
            'size'        => 50,
            'sort'        => 'tranTime,desc',
            'language'    => TTCK_VietinBank_API::DEFAULT_LANGUAGE,
        ];
        self::vtb_log('API CALL search_transactions | date=' . $today . ' size=50 sort=tranTime,desc');
        $api_t0 = microtime(true);
        $search = $api->search_transactions($search_args);
        $api_dt = self::vtb_elapsed($api_t0);
        self::vtb_log(sprintf(
            'API RESP search_transactions | ok=%s status=%d rows=%d elapsed=%ss',
            $search['ok'] ? 'true' : 'false',
            (int) $search['status'],
            self::vtb_count_rows($search),
            $api_dt
        ));

        if (!$search['ok'] && (int) $search['status'] === 401) {
            self::vtb_log('API 401 → clear_token + retry');
            TTCK_VietinBank_API::clear_token();
            $new_token = TTCK_VietinBank_API::get_token($settings);
            if (!is_wp_error($new_token)) {
                $search_args['token'] = $new_token;
                $api_t1 = microtime(true);
                $search = $api->search_transactions($search_args);
                self::vtb_log(sprintf(
                    'API RESP (retry) | ok=%s status=%d rows=%d elapsed=%ss',
                    $search['ok'] ? 'true' : 'false',
                    (int) $search['status'],
                    self::vtb_count_rows($search),
                    self::vtb_elapsed($api_t1)
                ));
            } else {
                self::vtb_log('API retry token fail | ' . $new_token->get_error_code());
            }
        }

        if (!$search['ok']) {
            self::vtb_log('TICK fail | search_error=' . ($search['error'] ?? 'unknown') . ' elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_error(['message' => 'VietinBank search fail: ' . ($search['error'] ?? 'unknown')]);
        }

        $list = self::extract_transaction_list($search['data'] ?? null);

        if (empty($list)) {
            self::vtb_log('TICK continue | list=[] (0 rows) | elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_success(['status' => 'continue', 'count' => 0]);
        }

        /*
         * 5. So khớp. Ưu tiên case 1 (cả bill_code + amount khớp) trước.
         */
        $best_match = null;        // lưu GD match amount-only (case 3) để trả warning
        $best_mismatch = null;    // lưu GD gần amount nhất (case 4)
        $best_bill_mismatch = null;
        $best_diff = PHP_INT_MAX;
        $match_decisions = [];    // [TGS-VTB] DEBUG: log từng row

        foreach ($list as $idx => $txn) {
            if (!is_array($txn)) continue;
            $txn_amount = isset($txn['amount']) ? intval($txn['amount']) : 0;
            if ($txn_amount <= 0) continue;

            if (!self::is_successful_credit($txn)) continue;

            $desc = self::transaction_description($txn);
            $has_token = $has_unique_token && self::description_has_token($desc, $payment_token);
            $has_bill = $bill_code !== '' && $desc !== '' && self::description_has_token($desc, $bill_code);
            $amount_ok = ($txn_amount === $expected_amount);
            $diff = abs($txn_amount - $expected_amount);

            // [TGS-VTB] DEBUG: log từng candidate (giới hạn 5 để tránh spam)
            if (count($match_decisions) < 5) {
                $match_decisions[] = sprintf(
                    'idx=%d amount=%d has_token=%s has_bill=%s amount_ok=%s desc=%s',
                    $idx,
                    $txn_amount,
                    $has_token ? 'y' : 'n',
                    $has_bill ? 'y' : 'n',
                    $amount_ok ? 'y' : 'n',
                    substr($desc, 0, 60)
                );
            }

            // Token là tiêu chuẩn cho QR mới. Nếu ngân hàng rút gọn nội dung
            // liên ngân hàng và làm mất token, chỉ chấp nhận bill_code khi
            // thời điểm giao dịch không trước lúc cấp QR.
            $has_safe_bill = $has_bill && self::transaction_happened_after_payment($txn, $payment);
            if (($has_token || $has_safe_bill) && $amount_ok) {
                self::vtb_log('TICK MATCH | idx=' . $idx . ' | candidates=' . self::vtb_log_arr($match_decisions) . ' | elapsed=' . self::vtb_elapsed($t0) . 's');
                return self::settle_and_reply($payment_id, $txn, 'success', 'payment_token+amount_match');
            }

            // Không return ngay: dòng sau có thể mới là giao dịch đúng.
            if (($has_token || $has_safe_bill) && !$amount_ok && $best_bill_mismatch === null) {
                $best_bill_mismatch = [$txn, $desc];
            }

            if (!$has_bill && $amount_ok && $best_match === null) {
                $best_match = $txn;
            }

            if (!$amount_ok && $diff < self::NEAR_MATCH_TOLERANCE && $diff < $best_diff) {
                $best_diff = $diff;
                $best_mismatch = $txn;
            }
        }

        if ($best_bill_mismatch !== null) {
            self::vtb_log('TICK amount_mismatch | total_rows=' . count($list) . ' | elapsed=' . self::vtb_elapsed($t0) . 's');
            return self::reply_amount_mismatch($best_bill_mismatch[0], $expected_amount, $bill_code, $best_bill_mismatch[1]);
        }

        if ($best_match !== null) {
            /*
             * Chỉ khớp amount — KHÔNG settle (theo yêu cầu: chờ staff bấm
             * thủ công). Trả warning để frontend thông báo.
             */
            self::vtb_log('TICK warning amount_only | total_rows=' . count($list) . ' | elapsed=' . self::vtb_elapsed($t0) . 's');
            return self::reply_warning_amount_only($best_match, $expected_amount, $bill_code);
        }

        if ($best_mismatch !== null) {
            self::vtb_log('TICK warning near_match | total_rows=' . count($list) . ' | elapsed=' . self::vtb_elapsed($t0) . 's');
            return self::reply_warning_near_match($best_mismatch, $expected_amount);
        }

        self::vtb_log('TICK continue | total_rows=' . count($list) . ' no_match | elapsed=' . self::vtb_elapsed($t0) . 's');
        wp_send_json_success(['status' => 'continue', 'count' => count($list)]);
    }

    /*
     * --------------------------------------------------------------
     * [TGS-VTB] Helper ghi log debug — ghi vào error_log + (nếu bật)
     * WP_DEBUG_DISPLAY thì cũng echo ra response header để trace AJAX.
     * Prefix [TGS-VTB] để lọc nhanh bằng `grep '\[TGS-VTB\]' debug.log`.
     * --------------------------------------------------------------
     */
    private static function vtb_log($msg)
    {
        error_log('[TGS-VTB] ' . $msg);
    }

    private static function vtb_elapsed($t0)
    {
        return number_format(microtime(true) - $t0, 3, '.', '');
    }

    private static function vtb_count_rows($search)
    {
        return count(self::extract_transaction_list($search['data'] ?? null));
    }

    private static function vtb_log_arr(array $arr)
    {
        return implode(' || ', array_slice($arr, 0, 3));
    }

    private static function transaction_description(array $txn)
    {
        foreach (['transactionDescription', 'description', 'content'] as $key) {
            if (!empty($txn[$key])) return (string) $txn[$key];
        }
        return '';
    }

    private static function description_has_token($description, $token)
    {
        $description = strtoupper(trim((string) $description));
        $token = strtoupper(trim((string) $token));
        return $description !== '' && $token !== '' && strpos($description, $token) !== false;
    }

    private static function payment_match_token(array $payment)
    {
        if (is_callable(['TTCK_API', 'payment_match_token'])) {
            return (string) TTCK_API::payment_match_token($payment);
        }

        $id = (int) ($payment['id'] ?? 0);
        return $id > 0 ? 'TGS' . $id : '';
    }

    /** searchType=1 lọc ghi có; nếu API trả status thì chỉ nhận mã thành công. */
    private static function is_successful_credit(array $txn)
    {
        $status = strtoupper(trim((string) ($txn['status'] ?? $txn['responseCode'] ?? '')));
        return $status === '' || in_array($status, ['00', 'SUCCESS', 'SUCCESSFUL', 'COMPLETED', 'PAID'], true);
    }

    /** VietinBank có thể trả list ở data.list hoặc các lớp wrapper khác. */
    private static function extract_transaction_list($data)
    {
        if (!is_array($data)) return [];

        $preferred = ['list', 'content', 'data', 'transactions', 'paymentTransactions', 'items', 'records', 'rows'];
        $queue = [$data];
        while (!empty($queue)) {
            $node = array_shift($queue);
            if (!is_array($node)) continue;

            foreach ($preferred as $key) {
                if (!empty($node[$key]) && is_array($node[$key]) && isset($node[$key][0]) && is_array($node[$key][0])) {
                    return $node[$key];
                }
            }
            foreach ($node as $value) {
                if (is_array($value) && !empty($value) && array_keys($value) !== range(0, count($value) - 1)) {
                    $queue[] = $value;
                }
            }
        }

        return [];
    }

    /** Không để giao dịch cũ cùng bill_code xác nhận QR vừa tạo lại. */
    private static function transaction_happened_after_payment(array $txn, array $payment)
    {
        $txn_time = trim((string) ($txn['tranTime'] ?? $txn['transactionTime'] ?? ''));
        $created_at = trim((string) ($payment['created_at'] ?? ''));
        if ($txn_time === '' || $created_at === '') return false;

        $timezone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $txn_at = DateTimeImmutable::createFromFormat('d/m/Y H:i:s', $txn_time, $timezone);
        $created = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $created_at, $timezone);
        if (!$txn_at || !$created) return false;

        // Chấp nhận sai số đồng hồ/trễ ghi nhận tối đa một phút, nhưng không
        // cho phép giao dịch cũ trong ngày được dùng cho QR tạo lại.
        return $txn_at->getTimestamp() >= ($created->getTimestamp() - MINUTE_IN_SECONDS);
    }

    /**
     * Settle + trả success.
     */
    private static function settle_and_reply($payment_id, $txn, $status, $reason)
    {
        $settle = TTCK_Payments::settle($payment_id, intval($txn['amount']), [
            'description' => self::transaction_description($txn),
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
