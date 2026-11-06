<?php

defined('ABSPATH') || exit;

/**
 * Polling VietinBank — kiểm tra giao dịch ngay sau khi QR hiện.
 *
 * Luồng:
 *   1. Frontend gọi mỗi 3 giây trong cửa sổ 5 phút QR (frontend tự quản lý interval).
 *   2. AJAX đọc config VietinBank từ wp_options['ttck'].
 *   3. Login (cache transient 50') + search GD ngày hiện tại.
 *   4. So khớp GD với payment_id đang chờ:
 *      - mã phiếu hiển thị trong payment.bill_code + amount khớp → settle + return success
 *      - QR cũ: token trong payment.content + amount khớp → settle + return success
 *      - mã thanh toán khớp nhưng lệch amount → cảnh báo, không settle
 *      - không khớp gì → continue
 *   5. Trả JSON để frontend tự quyết định stop / continue / show toast.
 *
 * KHÔNG dùng cron. KHÔNG tự settle khi chỉ match amount — staff phải bấm
 * "Đã thanh toán" thủ công cho trường hợp này.
 */
final class TGS_POS_VietinBank_Check
{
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

        $payment_id = isset($_POST['payment_id']) ? intval($_POST['payment_id']) : 0;

        // [TGS-VTB] DEBUG: bắt đầu 1 tick polling
        $t0 = microtime(true);
        self::vtb_log(sprintf(
            'TICK start | payment_id=%d user=%d',
            $payment_id, get_current_user_id()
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
            // Payment có thể đã được webhook/app ngân hàng settle trước tick này.
            // Báo frontend tiếp tục đồng bộ/commit POS thay vì dừng im lặng.
            wp_send_json_success(['status' => 'already_paid', 'reason' => 'already_paid']);
        }
        if (!empty($payment['is_expired']) || (isset($payment['status']) && in_array($payment['status'], ['expired', 'cancelled'], true))) {
            self::vtb_log('TICK stop | reason=expired_or_cancelled | elapsed=' . self::vtb_elapsed($t0) . 's');
            wp_send_json_success(['status' => 'stop', 'reason' => 'expired_or_cancelled']);
        }

        // Frontend chỉ gửi payment_id; mã đối soát và số tiền luôn lấy từ bản
        // ghi server. QR mới ưu tiên bill_code = đúng Số phiếu xuất đang hiển
        // thị. Token trong content được giữ làm fallback cho QR cũ đã phát.
        $payment_codes = self::payment_match_codes($payment);
        $expected_amount = intval($payment['amount'] ?? 0);
        if (empty($payment_codes) || $expected_amount <= 0) {
            wp_send_json_error(['message' => 'Payment thiếu mã thanh toán hoặc số tiền đối soát.']);
        }

        /*
         * 2. Đọc config VietinBank từ wp_options['ttck'].
         */
        $settings = TTCKPayment::get_settings();
        foreach (['vietinbank_client_id', 'vietinbank_signature', 'vietinbank_password_hash', 'vietinbank_merchant_id'] as $required) {
            if (empty($settings[$required])) {
                wp_send_json_error(['message' => 'Chưa cấu hình VietinBank.']);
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
        $today = function_exists('wp_date') ? wp_date('d/m/Y') : date('d/m/Y');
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

        // Chỉ quan tâm giao dịch có đúng mã thanh toán. Không cảnh báo các giao
        // dịch cùng/gần số tiền vì chúng có thể thuộc hóa đơn khác.
        $amount_mismatch = null;

        foreach ($list as $idx => $txn) {
            if (!is_array($txn)) continue;
            $txn_amount = isset($txn['amount']) ? intval($txn['amount']) : 0;
            if ($txn_amount <= 0) continue;

            if (!self::is_successful_credit($txn)) continue;

            $desc = self::transaction_description($txn);
            $matched_payment_code = '';
            if ($desc !== '') {
                foreach ($payment_codes as $candidate) {
                    if (self::description_has_token($desc, $candidate)) {
                        $matched_payment_code = $candidate;
                        break;
                    }
                }
            }
            if ($matched_payment_code === '') continue;

            if ($txn_amount === $expected_amount) {
                self::vtb_log('TICK match | payment_code=' . $matched_payment_code . ' amount=' . $txn_amount . ' idx=' . $idx . ' elapsed=' . self::vtb_elapsed($t0) . 's');
                return self::settle_and_reply($payment_id, $txn, 'payment_code+amount_match');
            }

            if ($amount_mismatch === null) {
                $amount_mismatch = [
                    'txn' => $txn,
                    'payment_code' => $matched_payment_code,
                ];
            }
        }

        if ($amount_mismatch !== null) {
            self::vtb_log('TICK amount_mismatch | total_rows=' . count($list) . ' | elapsed=' . self::vtb_elapsed($t0) . 's');
            return self::reply_amount_mismatch(
                $amount_mismatch['txn'],
                $expected_amount,
                $amount_mismatch['payment_code']
            );
        }

        self::vtb_log('TICK continue | total_rows=' . count($list) . ' no_match | elapsed=' . self::vtb_elapsed($t0) . 's');
        wp_send_json_success(['status' => 'continue', 'count' => count($list)]);
    }

    /**
     * Sao kê ghi có hôm nay của tài khoản merchant (50 dòng mới nhất), dùng chung cho cổng QR của POS React
     * (TGS_POS_Qr_Gateway gom mỗi shop một lần / 3 giây). Cùng cách gọi với check_payment: token cache, 401 thì
     * đăng nhập lại một lần.
     *
     * @return array{ok: bool, list: array, error?: string}
     */
    public static function search_today()
    {
        if (!class_exists('TTCKPayment') || !class_exists('TTCK_VietinBank_API')) {
            return ['ok' => false, 'list' => [], 'error' => 'Plugin thanh toán QR chưa sẵn sàng.'];
        }
        $settings = TTCKPayment::get_settings();
        foreach (['vietinbank_client_id', 'vietinbank_signature', 'vietinbank_password_hash', 'vietinbank_merchant_id'] as $required) {
            if (empty($settings[$required])) {
                return ['ok' => false, 'list' => [], 'error' => 'Chưa cấu hình VietinBank.'];
            }
        }
        $token = TTCK_VietinBank_API::get_token($settings);
        if (is_wp_error($token)) {
            return ['ok' => false, 'list' => [], 'error' => $token->get_error_message()];
        }
        $today = function_exists('wp_date') ? wp_date('d/m/Y') : date('d/m/Y');
        $args = [
            'token' => $token, 'client_id' => $settings['vietinbank_client_id'], 'merchant_id' => $settings['vietinbank_merchant_id'],
            'start_date' => $today, 'end_date' => $today, 'search_type' => '1', 'page' => 0, 'size' => 50,
            'sort' => 'tranTime,desc', 'language' => TTCK_VietinBank_API::DEFAULT_LANGUAGE,
        ];
        $api = new TTCK_VietinBank_API();
        $search = $api->search_transactions($args);
        if (!$search['ok'] && (int) $search['status'] === 401) {
            TTCK_VietinBank_API::clear_token();
            $token = TTCK_VietinBank_API::get_token($settings);
            if (!is_wp_error($token)) {
                $args['token'] = $token;
                $search = $api->search_transactions($args);
            }
        }
        if (!$search['ok']) {
            return ['ok' => false, 'list' => [], 'error' => 'VietinBank search fail: ' . ($search['error'] ?? 'unknown')];
        }
        return ['ok' => true, 'list' => self::extract_transaction_list($search['data'] ?? null)];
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

    public static function transaction_description(array $txn)
    {
        foreach (['transactionDescription', 'description', 'content'] as $key) {
            if (!empty($txn[$key])) return (string) $txn[$key];
        }
        return '';
    }

    /**
     * Mã phải xuất hiện trên sao kê.
     *
     * QR hiện tại lưu bill_code đúng bằng Số phiếu xuất đang hiển thị, nên mã
     * đó là ứng viên ưu tiên. Đồng thời giữ token <SHOP>QRxxxxx lấy từ content
     * làm ứng viên thứ hai để QR cũ đã phát vẫn tự đối soát được.
     */
    private static function payment_match_codes(array $payment)
    {
        $codes = [];

        // QR mới: đúng mã phiếu xuất hiển thị đã được lưu vào bill_code.
        $bill = strtoupper(trim((string) ($payment['bill_code'] ?? '')));
        if ($bill !== '') {
            $codes[] = $bill;
        }

        // QR cũ: token ngẫu nhiên nằm đầu content; bill_code khi đó có thể là
        // mã local khác hẳn nội dung khách thực sự chuyển khoản.
        $content = strtoupper(trim((string) ($payment['content'] ?? '')));
        if (preg_match('/^([A-Z0-9]+QR[23456789ABCDEFGHJKLMNPQRSTUVWXYZ]{5})(?=$|[^A-Z0-9])/', $content, $matches)) {
            $codes[] = $matches[1];
        }

        return array_values(array_unique($codes));
    }

    /** Giữ helper cũ cho các test/reflection bên ngoài đang gọi tên này. */
    private static function payment_match_code(array $payment)
    {
        $codes = self::payment_match_codes($payment);
        return $codes[0] ?? '';
    }

    public static function description_has_token($description, $token)
    {
        $description = strtoupper(trim((string) $description));
        $token = strtoupper(trim((string) $token));
        if ($description === '' || $token === '') {
            return false;
        }

        // Mã phiếu/token QR đều chỉ gồm chữ-số. Chuẩn hoá riêng mã cần tìm,
        // nhưng KHÔNG xoá dấu phân cách của mô tả: xoá hết rồi strpos() có thể
        // nhận nhầm mã nằm giữa một chuỗi chữ-số dài hơn.
        $token_norm = preg_replace('/[^A-Z0-9]/', '', $token);
        if ($token_norm === '') return false;

        // Chấp nhận khoảng trắng/dấu gạch quanh mã do ngân hàng định dạng lại,
        // nhưng từ chối khi trước/sau mã vẫn là chữ-số.
        return preg_match(
            '/(?<![A-Z0-9])' . preg_quote($token_norm, '/') . '(?![A-Z0-9])/',
            $description
        ) === 1;
    }

    /** searchType=1 lọc ghi có; nếu API trả status thì chỉ nhận mã thành công. */
    public static function is_successful_credit(array $txn)
    {
        $status = strtoupper(trim((string) ($txn['status'] ?? $txn['responseCode'] ?? '')));
        if ($status !== '' && !in_array($status, ['00', 'SUCCESS', 'SUCCESSFUL', 'COMPLETED', 'PAID'], true)) {
            return false;
        }

        $direction = strtoupper(trim((string) ($txn['direction'] ?? $txn['transactionType'] ?? $txn['type'] ?? '')));
        return $direction === '' || in_array($direction, ['CREDIT', 'IN', 'INBOUND', 'CR', 'C'], true);
    }

    /** VietinBank có thể trả list ở data.list hoặc các lớp wrapper khác. */
    public static function extract_transaction_list($data)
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

    /**
     * Settle + trả success.
     */
    private static function settle_and_reply($payment_id, $txn, $reason)
    {
        $settle = TTCK_Payments::settle($payment_id, intval($txn['amount']), [
            'description' => self::transaction_description($txn),
            'account'     => (string) ($txn['reqCardNo'] ?? ''),
        ]);

        if (is_wp_error($settle)) {
            // Có thể payment vừa được settle bởi webhook/worker khác → coi như success luôn.
            if ($settle->get_error_code() === 'ttck_already_paid') {
                wp_send_json_success([
                    'status' => 'already_paid',
                    'reason' => 'already_paid_by_other_worker',
                    'txn'    => self::txn_for_response($txn),
                ]);
            }
            wp_send_json_error(['message' => 'Settle fail: ' . $settle->get_error_message()]);
        }

        if (($settle['status'] ?? '') !== 'paid' || empty($settle['is_paid'])) {
            wp_send_json_success([
                'status'   => 'amount_mismatch',
                'reason'   => 'bill_code_match_amount_off',
                'txn'      => self::txn_for_response($txn),
                'expected' => intval($settle['amount'] ?? 0),
            ]);
        }

        wp_send_json_success([
            'status' => 'success',
            'reason' => $reason,
            'txn'    => self::txn_for_response($txn),
        ]);
    }

    private static function reply_amount_mismatch($txn, $expected, $payment_code)
    {
        wp_send_json_success([
            'status'   => 'amount_mismatch',
            'reason'   => 'payment_code_match_amount_off',
            'txn'      => self::txn_for_response($txn),
            'expected' => $expected,
            'payment_code' => $payment_code,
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
