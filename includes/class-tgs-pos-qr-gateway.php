<?php
/**
 * Cổng thanh toán QR cho POS React (docs/ke-hoach-react-api/10 Q2 = B; việc C2).
 *
 * Máy bán (React) gọi bằng cookie đăng nhập WP + nonce `wp_rest`. WP giữ nguyên logic đang chạy:
 * - mã QR: plugin thanh-toan-chuyen-khoan (VietQR động theo tài khoản của shop, nội dung "TT QR <mã phiếu> TGS<SHOP>");
 * - kiểm tiền: sao kê trang merchant VietinBank (TGS_POS_VietinBank_Check::search_today), khớp ĐÚNG mã phiếu + đúng tiền.
 *   Mỗi shop hỏi ngân hàng tối đa một lần / 3 giây, kết quả dùng chung cho mọi máy đang chờ QR của shop;
 * - Báo kế toán đã nhận tiền: máy bán gọi POST /pos/orders/:id/qr/confirm (NT-BH-009). Chỉ khi khai TGS_POS_API_URL thì WP
 *   tự báo thêm (POST {TGS_POS_API_URL}/pos/payments/qr/notify, ký HMAC như ledger-mirror).
 *
 * Bấm "Đã thanh toán" (thu ngân tự xem tài khoản merchant): báo module pos TRƯỚC (kèm người bấm, giờ, đã chờ bao lâu,
 * ngân hàng đã thấy tiền chưa, ghi chú); module pos nhận thì mới đánh dấu đã trả ở TTCK + phát sự kiện
 * tgs_pos_qr_manual_confirmed (Zalo, như POS cũ). Mã đã hết hạn vẫn bấm được: module pos tự kiểm trong ngày + còn hàng.
 *
 * Ngân hàng báo có mà không báo được module pos (mạng / chưa cấu hình): vẫn ghi đã trả ở TTCK (tiền đã về thật), đưa vào
 * hàng đợi báo lại (lần hỏi trạng thái sau + cron mỗi phút).
 *
 * Routes (tgs-pos/v1):
 *   POST   /qr                      {orderId, code, amount, expiresAt}  tạo / lấy lại mã
 *   GET    /qr/{orderId}            trạng thái (+ kiểm ngân hàng)
 *   POST   /qr/{orderId}/confirm    {note, relayed?}  relayed = máy bán đã xác nhận với kế toán
 *   POST   /qr/{orderId}/regenerate {expiresAt}
 *   DELETE /qr/{orderId}
 *   GET    /qr/bill?code=&amount=    NT-BH-137: chuỗi VietQR in trên bill đơn ship ghi nợ (chỉ đọc, không hạn, không tạo thanh toán TTCK)
 * Trả về QrSession (tgs_pos_react/src/api/qrGateway.ts); /qr/bill trả BillQr.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Qr_Gateway
{
    const NS = 'tgs-pos/v1';
    const SOURCE = 'pos_react';
    const BANK_EVERY = 3;
    const QUEUE_OPTION = 'tgs_pos_qr_notify_queue';
    const RETRY_HOOK = 'tgs_pos_qr_notify_retry';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action(self::RETRY_HOOK, [__CLASS__, 'retry_queue']);
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        $id = '(?P<orderId>[A-Za-z0-9-]{8,64})';
        // [2026-11-25 Võ Hoàng] máy bán hỏi trước khi tạo đơn chờ chuyển khoản: shop chưa khai tài khoản QR thì không tạo đơn treo (đóng góp)
        register_rest_route(self::NS, '/qr/ready', ['methods' => 'GET', 'callback' => [__CLASS__, 'ready'], 'permission_callback' => static function () {
            return is_user_logged_in() ? true : new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        }]);
        register_rest_route(self::NS, '/qr', ['methods' => 'POST', 'callback' => [__CLASS__, 'open'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, '/qr/' . $id, [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'status'], 'permission_callback' => $perm],
            ['methods' => 'DELETE', 'callback' => [__CLASS__, 'cancel'], 'permission_callback' => $perm],
        ]);
        register_rest_route(self::NS, '/qr/' . $id . '/confirm', ['methods' => 'POST', 'callback' => [__CLASS__, 'confirm'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, '/qr/' . $id . '/regenerate', ['methods' => 'POST', 'callback' => [__CLASS__, 'regenerate'], 'permission_callback' => $perm]);
        // [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: QR chuyển khoản trên bill đơn ship ghi nợ — chỉ đọc (đóng góp)
        register_rest_route(self::NS, '/qr/bill', ['methods' => 'GET', 'callback' => [__CLASS__, 'bill'], 'permission_callback' => $perm]);
    }

    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (!class_exists('TTCK_API')) return new WP_Error('ttck_missing', 'Plugin thanh toán QR chưa bật.', ['status' => 503]);
        return true;
    }

    // ---------------------------------------------------------------- routes

    /** GET /qr/ready — cổng QR dùng được không: plugin TTCK bật và có tài khoản nhận hỗ trợ QR (cùng luật với lúc tạo mã). */
    public static function ready()
    {
        if (!class_exists('TTCK_API')) return rest_ensure_response(['ready' => false, 'message' => 'Plugin thanh toán QR chưa bật.']);
        $gateway = self::gateway();
        if (is_wp_error($gateway)) return rest_ensure_response(['ready' => false, 'message' => $gateway->get_error_message()]);
        return rest_ensure_response(['ready' => true]);
    }

    /**
     * GET /qr/bill?code=<mã đơn>&amount=<số còn nợ của đơn> — NT-BH-137 (chốt 23/12 1b-A, 1c-A; 24/12 2a): chuỗi VietQR (EMVCo) để máy bán
     * vẽ trên bill đơn ship ghi nợ. Nội dung "TT <mã đơn>" (khác "TT QR … TGS<SHOP>" của QR chờ tiền). Không hạn, không tạo bản ghi thanh toán
     * TTCK, không kiểm sao kê: tiền về thì thu ngân bấm Thu nợ. Tài khoản = tài khoản nhận QR đầu tiên của shop có BIN (cùng nguồn QR chờ tiền).
     * Dựng chuỗi bằng TTCK_Banks::vietqr_payload (một nguồn EMVCo); plugin thiếu / bản cũ chưa có hàm → 409, bill in như cũ không QR.
     *
     * @param WP_REST_Request $r
     */
    public static function bill($r)
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) $r->get_param('code')));
        $amount = (int) $r->get_param('amount');
        if ($code === '' || strlen($code) > 32 || $amount <= 0) return self::err(422, 'invalid', 'Thiếu mã đơn hoặc số tiền.');
        if (!class_exists('TTCK_Banks') || !method_exists('TTCK_Banks', 'vietqr_payload')) {
            return self::err(409, 'no_account', 'Plugin thanh toán QR chưa có bộ dựng VietQR.');
        }
        $bank = null;
        foreach (TTCK_API::get_banks() as $b) {
            if (!empty($b['supports_qr']) && (string) ($b['bin'] ?? '') !== '') { $bank = $b; break; }
        }
        if (!$bank) return self::err(409, 'no_account', 'Shop chưa khai tài khoản nhận QR.');
        $content = 'TT ' . $code;
        $payload = (string) TTCK_Banks::vietqr_payload($bank['bin'], (string) $bank['account_number'], $amount, $content);
        if ($payload === '') return self::err(409, 'no_account', 'Shop chưa khai tài khoản nhận QR.');
        return rest_ensure_response([
            'payload' => $payload,
            'content' => $content,
            'amount' => $amount,
            'bankName' => (string) ($bank['name'] ?? ''),
            'accountNo' => (string) $bank['account_number'],
            'accountName' => (string) ($bank['account_name'] ?? ''),
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function open($r)
    {
        $order_id = sanitize_text_field((string) $r->get_param('orderId'));
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $r->get_param('code')));
        $amount = (int) $r->get_param('amount');
        $expires_ts = self::ts($r->get_param('expiresAt'));
        if ($order_id === '' || $code === '' || $amount <= 0 || !$expires_ts) {
            return self::err(422, 'invalid', 'Thiếu mã đơn, số phiếu, số tiền hoặc hạn.');
        }

        $cur = TTCK_API::find_payment_by_source(self::SOURCE, $order_id);
        if ($cur && ($cur['status'] ?? '') === 'paid') return self::session($cur);
        if ($cur && ($cur['status'] ?? '') === 'pending' && (int) $cur['amount'] === $amount
            && abs((int) ($cur['expires_at_ts'] ?? 0) - self::local_ts($expires_ts)) <= 2) {
            return self::session($cur); // mở lại hộp: cùng hạn → cùng mã
        }
        if ($cur && ($cur['status'] ?? '') === 'pending') TTCK_API::cancel_payment((int) $cur['id'], 'POS React mở mã mới.');

        $gateway = self::gateway();
        if (is_wp_error($gateway)) return self::err(409, 'no_account', $gateway->get_error_message());
        $payment = TTCK_API::create_payment([
            'bank_id' => $gateway,
            'amount' => $amount,
            'source' => self::SOURCE,
            'source_ref' => $order_id,
            'bill_code' => $code,
            'expires_in' => max(30, $expires_ts - time()),
            'payload' => ['order_id' => $order_id, 'code' => $code, 'notify' => '', 'message' => ''],
            'note' => 'POS React ' . $code,
        ]);
        if (is_wp_error($payment)) return self::err(409, 'ttck', $payment->get_error_message());
        return self::session($payment);
    }

    /** @param WP_REST_Request $r */
    public static function status($r)
    {
        $p = self::find($r);
        if (is_wp_error($p)) return $p;
        $state = self::payload($p);
        if (($p['status'] ?? '') === 'paid') {
            if (($state['notify'] ?? '') === 'pending') self::notify_and_store($p, null, null);
            return self::session(TTCK_API::get_payment((int) $p['id']));
        }
        if (!in_array($p['status'] ?? '', ['pending', 'expired'], true)) return self::session($p);

        // Ngân hàng báo có đúng mã + đúng tiền: luôn nhận, kể cả mã đã hết hạn (khách đã trả tiền thật).
        $match = self::bank_match($p);
        if ($match['state'] === 'match') {
            $desc = TGS_POS_VietinBank_Check::transaction_description($match['txn']);
            $settle = TTCK_Payments::settle((int) $p['id'], (int) $match['txn']['amount'], [
                'description' => $desc,
                'account' => (string) ($match['txn']['reqCardNo'] ?? ''),
            ]);
            // TTCK không settle mã đã hết hạn; tiền đã về thật nên vẫn ghi đã trả, kèm giao dịch để đối soát.
            if (is_wp_error($settle) && $settle->get_error_code() === 'ttck_expired') {
                $settle = TTCK_API::mark_paid_manually((int) $p['id'], 'Ngân hàng báo có sau khi mã hết hạn: ' . $desc);
            }
            if (is_wp_error($settle) && $settle->get_error_code() !== 'ttck_already_paid') {
                return self::err(500, 'settle', $settle->get_error_message());
            }
            $fresh = TTCK_API::get_payment((int) $p['id']);
            self::notify_and_store($fresh, $match['txn'], null);
            return self::session(TTCK_API::get_payment((int) $p['id']));
        }
        $extra = $match['state'] === 'mismatch' ? ['status' => 'amount_mismatch', 'message' => 'Có giao dịch đúng mã phiếu nhưng sai số tiền'] : [];
        if ($match['state'] === 'error') $extra['message'] = $match['error'];
        return self::session($p, $extra);
    }

    /** @param WP_REST_Request $r */
    public static function confirm($r)
    {
        $p = self::find($r);
        if (is_wp_error($p)) return $p;
        if (($p['status'] ?? '') === 'paid') return self::session($p);
        if (($p['status'] ?? '') === 'cancelled') return self::err(409, 'cancelled', 'Mã QR đã huỷ. Mở lại mã của đơn rồi bấm lại.');

        $note = sanitize_textarea_field((string) $r->get_param('note'));
        // [2026-11-28 Võ Hoàng] máy bán đã xác nhận với kế toán (POST /pos/orders/:id/qr/confirm, NT-BH-009) rồi mới gọi đây:
        // website chỉ ghi đã trả ở TTCK + người bấm, không báo lại module pos (đóng góp)
        $relayed = rest_sanitize_boolean($r->get_param('relayed'));
        $paid_before = self::bank_match($p)['state'] === 'match';
        $user = wp_get_current_user();
        $created = strtotime((string) ($p['created_at'] ?? '')) ?: self::local_ts(time());
        $manual = array_filter([
            'by' => ['id' => (string) $user->ID, 'name' => $user->display_name ?: $user->user_login],
            'at' => gmdate('c'),
            'waitedSeconds' => max(0, self::local_ts(time()) - $created),
            'bankSawPayment' => $paid_before,
            'note' => $note !== '' ? $note : null,
        ], static function ($v) { return $v !== null; });

        $res = $relayed ? ['state' => 'relay', 'message' => ''] : self::notify($p, null, $manual);
        if ($res['state'] === 'rejected') return self::err(409, 'rejected', $res['message']);
        if ($res['state'] !== 'done' && $res['state'] !== 'relay') return self::err(503, 'pos_unreachable', 'Không báo được máy chủ bán hàng: ' . $res['message'] . '. Thử lại.');

        TTCK_API::mark_paid_manually((int) $p['id'], trim('POS React — ' . $manual['by']['name'] . ($note !== '' ? ': ' . $note : '')));
        self::store($p, $res['state'], '');
        if (class_exists('TGS_POS_QR_Manual_Confirm')) {
            TGS_POS_QR_Manual_Confirm::fire(['source' => 'sale', 'payment_id' => (int) $p['id'], 'paid_before' => $paid_before, 'order_id' => 0, 'amount' => (float) $p['amount']]);
        }
        return self::session(TTCK_API::get_payment((int) $p['id']));
    }

    /** @param WP_REST_Request $r */
    public static function regenerate($r)
    {
        $p = self::find($r);
        if (is_wp_error($p)) return $p;
        $expires_ts = self::ts($r->get_param('expiresAt'));
        if (!$expires_ts) return self::err(422, 'invalid', 'Thiếu hạn mã mới.');
        $new = TTCK_API::replace_payment((int) $p['id'], ['expires_in' => max(30, $expires_ts - time())]);
        if (is_wp_error($new)) return self::err(409, $new->get_error_code(), $new->get_error_message());
        return self::session($new);
    }

    /** @param WP_REST_Request $r */
    public static function cancel($r)
    {
        $p = self::find($r);
        if (is_wp_error($p)) return $p;
        if (($p['status'] ?? '') === 'pending') TTCK_API::cancel_payment((int) $p['id'], 'POS React huỷ đơn.');
        return self::session(TTCK_API::get_payment((int) $p['id']));
    }

    // ---------------------------------------------------------------- ngân hàng

    /**
     * Khớp yêu cầu thanh toán với sao kê hôm nay của shop. Sao kê dùng chung: mỗi shop hỏi ngân hàng tối đa một lần /
     * BANK_EVERY giây (khoá MySQL theo blog; máy khác đang hỏi thì dùng bản gần nhất).
     *
     * @return array{state: string, txn?: array, error?: string} state: match | mismatch | none | error
     */
    public static function bank_match(array $p)
    {
        $list = self::bank_list();
        if (isset($list['error'])) return ['state' => 'error', 'error' => $list['error']];
        $code = strtoupper(trim((string) ($p['bill_code'] ?? '')));
        $mismatch = false;
        foreach ($list['list'] as $txn) {
            if (!is_array($txn) || (int) ($txn['amount'] ?? 0) <= 0 || !TGS_POS_VietinBank_Check::is_successful_credit($txn)) continue;
            if (!TGS_POS_VietinBank_Check::description_has_token(TGS_POS_VietinBank_Check::transaction_description($txn), $code)) continue;
            if ((int) $txn['amount'] === (int) round((float) $p['amount'])) return ['state' => 'match', 'txn' => $txn];
            $mismatch = true;
        }
        return ['state' => $mismatch ? 'mismatch' : 'none'];
    }

    /** @return array{list: array, at?: int, error?: string} */
    private static function bank_list()
    {
        $key = 'tgs_pos_qr_bank_' . get_current_blog_id();
        $cached = get_transient($key);
        if (is_array($cached) && time() - (int) $cached['at'] < self::BANK_EVERY) return $cached;

        global $wpdb;
        $lock = $key;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) {
            return is_array($cached) ? $cached : ['list' => [], 'at' => 0];
        }
        try {
            $list = apply_filters('tgs_pos_qr_bank_search', null);
            if ($list === null) {
                if (!class_exists('TGS_POS_VietinBank_Check')) include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-vietinbank-check.php';
                $list = TGS_POS_VietinBank_Check::search_today();
            }
            if (empty($list['ok'])) return ['list' => [], 'error' => (string) ($list['error'] ?? 'Không đọc được sao kê')];
            $value = ['list' => (array) $list['list'], 'at' => time()];
            set_transient($key, $value, 60);
            return $value;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    // ---------------------------------------------------------------- báo module pos

    /**
     * POST {TGS_POS_API_URL}/pos/payments/qr/notify, ký HMAC "<timestamp>.<body>" bằng secret của ledger-mirror.
     * @return array{state: string, message: string} done | rejected (module pos trả 4xx) | pending (mạng / 5xx)
     *         | relay (chưa khai TGS_POS_API_URL — máy bán chuyển tiếp xác nhận sang kế toán)
     */
    public static function notify(array $p, $txn, $manual)
    {
        $state = self::payload($p);
        $body = array_filter([
            'orderId' => (string) ($state['order_id'] ?? $p['source_ref']),
            'paymentRef' => (string) $p['id'],
            'amount' => (int) round((float) $p['amount']),
            'paidAt' => gmdate('c'),
            'bankTxn' => $txn ? array_filter([
                'id' => (string) ($txn['id'] ?? $txn['transactionNumber'] ?? ''),
                'time' => (string) ($txn['tranTime'] ?? ''),
                'description' => TGS_POS_VietinBank_Check::transaction_description($txn),
            ]) : null,
            'manual' => $manual ?: null,
        ], static function ($v) { return $v !== null; });

        $pre = apply_filters('tgs_pos_qr_notify_pre', null, $body); // test / môi trường không có module pos
        if (is_array($pre)) return $pre;

        $base = defined('TGS_POS_API_URL') ? rtrim((string) TGS_POS_API_URL, '/') : '';
        // [2026-11-28 Võ Hoàng] module pos ở kế toán không có cửa nhận từ website (khoá app chỉ có quyền Core, NT-BH-009):
        // không khai TGS_POS_API_URL = máy bán chuyển tiếp xác nhận (relay) — không treo hàng đợi, không báo lỗi thu ngân (đóng góp)
        if ($base === '') return ['state' => 'relay', 'message' => ''];
        $json = wp_json_encode($body, JSON_UNESCAPED_UNICODE);
        $ts = (string) time();
        $res = wp_remote_post($base . '/pos/payments/qr/notify', [
            'timeout' => 8,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-TGS-Timestamp' => $ts,
                'X-TGS-Signature' => TGS_POS_Ledger_Mirror::sign($ts, $json),
            ],
            'body' => $json,
        ]);
        if (is_wp_error($res)) return ['state' => 'pending', 'message' => $res->get_error_message()];
        $code = (int) wp_remote_retrieve_response_code($res);
        $out = json_decode((string) wp_remote_retrieve_body($res), true);
        if ($code >= 200 && $code < 300) return ['state' => 'done', 'message' => ''];
        $msg = (string) ($out['error']['message'] ?? ('HTTP ' . $code));
        return ['state' => $code >= 400 && $code < 500 && $code !== 401 ? 'rejected' : 'pending', 'message' => $msg];
    }

    /** Báo module pos cho mã đã trả (ngân hàng báo có), ghi kết quả; lỗi tạm thì vào hàng đợi. */
    private static function notify_and_store(array $p, $txn, $manual)
    {
        $res = self::notify($p, $txn, $manual);
        self::store($p, $res['state'], $res['message']);
        if ($res['state'] === 'pending') self::enqueue((int) $p['id']);
        if ($res['state'] === 'rejected') {
            error_log('[tgs_pos_qr] module pos từ chối mã ' . $p['id'] . ': ' . $res['message'] . ' — tiền đã về, xử lý tay');
        }
        return $res;
    }

    private static function enqueue($payment_id)
    {
        $q = get_option(self::QUEUE_OPTION, []);
        $q = is_array($q) ? $q : [];
        $q[$payment_id] = (int) ($q[$payment_id] ?? 0) + 1;
        update_option(self::QUEUE_OPTION, $q, false);
        if (!wp_next_scheduled(self::RETRY_HOOK)) wp_schedule_single_event(time() + 60, self::RETRY_HOOK);
    }

    public static function retry_queue()
    {
        $q = get_option(self::QUEUE_OPTION, []);
        foreach ((array) $q as $id => $tries) {
            $p = TTCK_API::get_payment((int) $id);
            if (!$p || ($p['status'] ?? '') !== 'paid' || (self::payload($p)['notify'] ?? '') !== 'pending' || $tries > 200) {
                unset($q[$id]);
                continue;
            }
            $res = self::notify($p, null, null);
            self::store($p, $res['state'], $res['message']);
            if ($res['state'] === 'pending') $q[$id] = $tries + 1;
            else unset($q[$id]);
        }
        update_option(self::QUEUE_OPTION, $q, false);
        if ($q && !wp_next_scheduled(self::RETRY_HOOK)) wp_schedule_single_event(time() + 60, self::RETRY_HOOK);
    }

    // ---------------------------------------------------------------- tiện ích

    /** Tài khoản nhận QR đầu tiên của shop (data/bank-accounts.json của TTCK, như POS cũ). */
    private static function gateway()
    {
        foreach (TTCK_API::get_banks() as $bank) {
            if (!empty($bank['supports_qr'])) return (string) ($bank['id'] ?? $bank['bank_id'] ?? '');
        }
        return new WP_Error('no_account', 'Shop chưa cấu hình tài khoản nhận chuyển khoản có hỗ trợ QR.');
    }

    /** @param WP_REST_Request $r */
    private static function find($r)
    {
        $p = TTCK_API::find_payment_by_source(self::SOURCE, sanitize_text_field((string) $r['orderId']));
        return $p ?: self::err(404, 'not_found', 'Chưa có mã QR cho đơn này.');
    }

    private static function payload(array $p)
    {
        $v = TTCK_API::get_payload((int) $p['id']);
        return is_array($v) ? $v : [];
    }

    private static function store(array $p, $notify, $message)
    {
        $state = self::payload($p);
        $state['notify'] = $notify;
        $state['message'] = $message;
        TTCK_API::set_payload((int) $p['id'], $state, $notify === 'done' ? 'committed' : 'pending');
    }

    /** Hình dạng QrSession (tgs_pos_react/src/api/qrGateway.ts). */
    private static function session($p, array $extra = [])
    {
        $p = is_array($p) ? $p : [];
        $state = $p ? self::payload($p) : [];
        $status = ($p['status'] ?? '') === 'paid' ? 'paid'
            : (($p['status'] ?? '') === 'cancelled' ? 'cancelled'
            : (!empty($p['is_expired']) ? 'expired' : 'waiting'));
        $gi = (array) ($p['gateway_info'] ?? []);
        $out = [
            'orderId' => (string) ($state['order_id'] ?? $p['source_ref'] ?? ''),
            'paymentId' => (string) ($p['id'] ?? ''),
            'status' => $status,
            'amount' => (int) round((float) ($p['amount'] ?? 0)),
            'content' => (string) ($gi['content'] ?? $p['content'] ?? ''),
            'imageUrl' => (string) ($p['qr_url'] ?? ''),
            'bankName' => (string) ($p['bank_label'] ?? $gi['bank_name'] ?? ''),
            'accountNo' => (string) ($p['account_number'] ?? ''),
            'accountName' => (string) ($p['account_name'] ?? ''),
            'expiresAt' => !empty($p['expires_at_ts']) ? gmdate('c', self::gmt_ts((int) $p['expires_at_ts'])) : '',
        ];
        if (!empty($state['notify'])) $out['notify'] = $state['notify'];
        if (!empty($state['message'])) $out['message'] = $state['message'];
        return rest_ensure_response(array_merge($out, $extra));
    }

    private static function err($status, $code, $message)
    {
        return new WP_Error($code, $message, ['status' => $status]);
    }

    /** ISO 8601 → giây Unix (UTC), false nếu sai. */
    private static function ts($iso)
    {
        $t = is_string($iso) ? strtotime($iso) : false;
        return $t ?: false;
    }

    /** TTCK lưu giờ theo giờ local của site; đổi qua lại với Unix UTC. */
    private static function local_ts($utc_ts)
    {
        return $utc_ts + (int) round(((float) get_option('gmt_offset', 0)) * HOUR_IN_SECONDS);
    }

    private static function gmt_ts($local_ts)
    {
        return $local_ts - (int) round(((float) get_option('gmt_offset', 0)) * HOUR_IN_SECONDS);
    }
}

TGS_POS_Qr_Gateway::init();
