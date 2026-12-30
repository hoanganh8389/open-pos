<?php
// [2026-12-24 Võ Hoàng] G6 — hộp thư đi của shop nguồn `local`: gửi chứng từ gốc WP sang kế toán, thử lại có giãn cách, biên nhận (đóng góp)
/**
 * HỘP THƯ ĐI (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G6; ADR G0: POS là nơi gốc, kế toán nhận qua hộp thư và chỉ trả biên nhận).
 *
 * Dòng hộp thư (bảng {prefix}tgs_pos_outbox) được ghi CÙNG giao dịch với sổ khi WP ghi gốc đơn (TGS_POS_Local_Orders). Lớp này:
 *  - run(): lấy các dòng đến hạn (pending, next_at ≤ bây giờ), nhận việc từng dòng (UPDATE … status = 'sending' — hai tiến trình không gửi
 *    trùng một dòng), gọi đường gửi, ghi kết quả:
 *      ok        → 'sent' + biên nhận (receipt) + sent_at;
 *      chưa tới được kế toán (chốt anh Hoàng 24/12, mục B: không đường gửi / lỗi mạng / quá giờ / 5xx / 401 / 403 / chưa nối — xem
 *                  unreachable()) → 'pending', KHÔNG tính vào attempts (waits + 1), next_at giãn cách BACKOFF theo waits (tối đa 1 giờ):
 *                  kế toán sập bao lâu dòng cũng chờ, không thành 'dead';
 *      kỳ kế toán đã khoá (PERIOD_LOCKED, chốt 24/12) → như trên: chờ, không tính lần thử, không dead; lỗi ghi đầu 'PERIOD_LOCKED: ';
 *      kế toán trả HTML / không phải JSON (ketoan_bad_response) → chưa tới được kế toán;
 *      lỗi tạm   → (kế toán đã trả lời mà chưa nhận, vd. 409 / 429 / 422 không chắc chắn) 'pending', attempts + 1, giãn cách BACKOFF;
 *                  quá MAX_ATTEMPTS → 'dead';
 *      lỗi hẳn   → 'dead' (permanent: kế toán từ chối nội dung; người quản trị xem lại rồi gửi lại);
 *      chưa có đường gửi (cầu nối chưa cài / chưa có hàm gửi) → giữ 'pending', không tính lần thử, hẹn 1 giờ.
 *    Dòng 'sending' quá 10 phút (tiến trình chết giữa chừng) được trả về 'pending'.
 *  - Đường gửi: bộ lọc `tgs_pos_local_outbox_transport` trả callable($topic, array $payload, array $row): array{ok:bool, receipt?:array,
 *    permanent?:bool, error?:string} | WP_Error. Cầu nối open-ketoan-bridge (G6b, repo cầu nối) gắn đường gửi POST /m/pos/orders
 *    (offlineCreatedAt) — tgs_pos KHÔNG tự gọi kế toán (P-0: cầu nối / kế toán tắt thì chứng từ nằm chờ, bán không dừng).
 *  - Hẹn giờ: sự kiện WP-Cron đơn (wp_schedule_single_event) sau mỗi đơn mới và sau mỗi lượt còn dòng chờ.
 *  - REST (quản trị shop / quản trị mạng): GET /tgs-pos/v1/local-outbox (?status=), POST /tgs-pos/v1/local-outbox/{id}/replay,
 *    POST /tgs-pos/v1/local-outbox/run.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Outbox
{
    const HOOK = 'tgs_pos_local_outbox_tick';
    const BATCH = 20;
    const MAX_ATTEMPTS = 30;
    const STUCK_AFTER = 600;
    const NO_TRANSPORT_WAIT = 3600;
    /** Giây chờ trước lần thử thứ n (1-based); quá mảng → phần tử cuối. */
    const BACKOFF = [10, 30, 60, 300, 900, 1800, 3600];
    const STATUSES = ['pending', 'sending', 'sent', 'dead'];
    /** Đầu lỗi của dòng chờ vì kỳ kế toán đã khoá (đối soát đọc để báo outbox_period_locked). */
    const PERIOD_LOCKED_PREFIX = 'PERIOD_LOCKED: ';
    /** Mã HTTP coi là "chưa tới được kế toán" (ngoài 5xx): 0 = không có trả lời, 401 = vé hết hạn, 408 = quá giờ.
     *  [2026-12-31 Võ Hoàng] bỏ 403 (chốt Hoàng 31/12): 403 = kế toán từ chối vì thiếu quyền → forbidden(), dòng hỏng ngay (đóng góp) */
    const UNREACHABLE_HTTP = [0, 401, 408];
    /** Đầu lỗi của dòng hỏng vì kế toán trả 403 (thiếu quyền) — đối soát đọc để báo outbox_forbidden, màn hộp thư đọc để ghi câu tiếng Việt. */
    const FORBIDDEN_PREFIX = 'FORBIDDEN: ';
    /** Lỗi "chưa nối" (kế toán chưa biết / chưa nối blog, cầu nối chưa cấu hình) — chờ, kể cả khi đi kèm 403. */
    const NOT_LINKED_RE = '/NO_TRANSPORT|NOT_CONNECTED|ACC_NOT_READY|KETOAN_NOT_CONFIGURED|BLOG_NOT_LINKED|BLOG_UNKNOWN/i';

    /**
     * [2026-12-31 Võ Hoàng] Kế toán trả 403 = tài khoản / vé gửi đơn thiếu quyền (vd chi nhánh ngoài phạm vi). Thử lại không bao giờ được
     * nên không chờ mãi: dòng hỏng ngay, người quản trị sửa quyền rồi bấm Gửi lại. 403 kèm lỗi "chưa nối" vẫn là chờ. `permanent` / ok
     * → không. Hàm thuần. (đóng góp)
     */
    public static function forbidden($res)
    {
        if (is_array($res) && (!empty($res['ok']) || !empty($res['permanent']))) return false;
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : null;
            $text = $res->get_error_code() . ' ' . $res->get_error_message() . ' ' . (is_array($data) ? (string) ($data['reason'] ?? '') : '');
        } elseif (is_array($res)) {
            $status = isset($res['status']) && is_numeric($res['status']) ? (int) $res['status'] : null;
            $text = (string) ($res['code'] ?? '') . ' ' . (string) ($res['error'] ?? '') . ' ' . (string) ($res['reason'] ?? '');
            if ($status === null && preg_match('/\bHTTP (\d{3})\b/', $text, $m)) $status = (int) $m[1];
        } else {
            return false;
        }
        return $status === 403 && !preg_match(self::NOT_LINKED_RE, $text);
    }

    public static function init()
    {
        add_action(self::HOOK, [__CLASS__, 'tick']);
        add_action('tgs_pos_local_order_created', [__CLASS__, 'soon']);
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    /** Giây chờ trước lần thử thứ $attempt (hàm thuần). */
    public static function backoff($attempt)
    {
        $i = max(1, (int) $attempt) - 1;
        return self::BACKOFF[min($i, count(self::BACKOFF) - 1)];
    }

    /** Hẹn một lượt gửi sau $delay giây (không hẹn trùng). */
    public static function soon($delay = 10)
    {
        $delay = is_numeric($delay) ? max(1, (int) $delay) : 10;
        $at = wp_next_scheduled(self::HOOK);
        if ($at && $at <= time() + $delay) return;
        if ($at) wp_unschedule_event($at, self::HOOK);
        wp_schedule_single_event(time() + $delay, self::HOOK);
    }

    public static function tick()
    {
        if (!class_exists('TGS_POS_Local_Api') || !TGS_POS_Local_Api::has_table('outbox')) return;
        self::run();
        // Còn dòng chờ (kể cả shop đã về ketoan: chứng từ gốc WP vẫn phải tới kế toán) → hẹn lượt sau đúng lúc dòng sớm nhất đến hạn.
        global $wpdb;
        $next = $wpdb->get_var("SELECT MIN(next_at) FROM " . TGS_POS_Local_Api::table('outbox') . " WHERE status = 'pending'");
        if ($next) self::soon(max(10, strtotime($next . ' UTC') - time()));
    }

    /** Đường gửi đang gắn (callable) hoặc null. */
    public static function transport()
    {
        $t = apply_filters('tgs_pos_local_outbox_transport', null);
        return is_callable($t) ? $t : null;
    }

    /**
     * Một lượt gửi. @return array{sent:int, retry:int, dead:int, waiting:int, released:int}  (waiting = chưa có đường gửi / chưa tới được kế toán)
     */
    public static function run($limit = self::BATCH)
    {
        global $wpdb;
        $out = ['sent' => 0, 'retry' => 0, 'dead' => 0, 'waiting' => 0, 'released' => 0];
        if (!TGS_POS_Local_Api::has_table('outbox')) return $out;
        TGS_POS_Local_Api::ensure_schema(); // bảng cũ thêm cột waits (dbDelta, một lần theo SCHEMA_VERSION)
        $t = TGS_POS_Local_Api::table('outbox');
        $now = gmdate('Y-m-d H:i:s');
        $out['released'] = (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET status = 'pending', next_at = %s WHERE status = 'sending' AND next_at < %s",
            $now, gmdate('Y-m-d H:i:s', time() - self::STUCK_AFTER)
        ));
        $send = self::transport();
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$t} WHERE status = 'pending' AND next_at <= %s ORDER BY outbox_id LIMIT %d", $now, max(1, (int) $limit)
        ), ARRAY_A);
        foreach ($rows as $row) {
            $id = (int) $row['outbox_id'];
            if (!$send) {
                $wpdb->update($t, ['next_at' => gmdate('Y-m-d H:i:s', time() + self::NO_TRANSPORT_WAIT), 'last_error' => 'NO_TRANSPORT: chưa có đường gửi kế toán (cầu nối G6b)'], ['outbox_id' => $id, 'status' => 'pending']);
                $out['waiting']++;
                continue;
            }
            // Nhận việc: next_at = lúc nhận (để nhận ra dòng kẹt).
            $claimed = $wpdb->query($wpdb->prepare("UPDATE {$t} SET status = 'sending', next_at = %s WHERE outbox_id = %d AND status = 'pending'", gmdate('Y-m-d H:i:s'), $id));
            if ($claimed !== 1) continue;
            // [2026-12-25 Võ Hoàng] G8: đọc lại thân SAU khi nhận việc — dòng khách (pos.customer) được gộp trường khi còn chờ, bản đọc trước
            // lúc nhận có thể đã cũ (đóng góp)
            $fresh = $wpdb->get_var($wpdb->prepare("SELECT payload FROM {$t} WHERE outbox_id = %d", $id));
            if (is_string($fresh)) $row['payload'] = $fresh;
            $payload = json_decode((string) $row['payload'], true);
            try {
                $res = call_user_func($send, (string) $row['topic'], is_array($payload) ? $payload : [], $row);
            } catch (Throwable $e) {
                $res = new WP_Error('POS_OUTBOX_TRANSPORT', $e->getMessage());
            }
            $out[self::record($id, (int) $row['attempts'], $res, (int) ($row['waits'] ?? 0))]++;
        }
        return $out;
    }

    /**
     * Kết quả gửi thuộc loại "chưa tới được kế toán" (chốt 24/12 mục B) — không tính vào MAX_ATTEMPTS. Hàm thuần.
     * Đường gửi trả `unreachable: true`, hoặc `status` (mã HTTP; hoặc "HTTP nnn" trong error như cầu nối ghi) 0 / 401 / 403 / 408 / 5xx,
     * hoặc WP_Error (lỗi mạng của WP HTTP, lỗi trong đường gửi) không mang mã HTTP 4xx khác, hoặc lỗi chưa nối / mạng / quá giờ (xem regex).
     * `permanent` luôn thắng. 404 tính lần thử (cầu nối coi 404 là lỗi hẳn).
     */
    public static function unreachable($res)
    {
        if (is_array($res) && !empty($res['permanent'])) return false;
        if (is_array($res) && !empty($res['ok'])) return false;
        if (self::forbidden($res)) return false;
        $status = null;
        $text = '';
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $status = is_array($data) && isset($data['status']) ? (int) $data['status'] : null;
            $text = $res->get_error_code() . ' ' . $res->get_error_message();
            if ($status === null) return true;
        } elseif (is_array($res)) {
            if (!empty($res['unreachable'])) return true;
            $status = isset($res['status']) && is_numeric($res['status']) ? (int) $res['status'] : null;
            $text = (string) ($res['code'] ?? '') . ' ' . (string) ($res['error'] ?? '');
            // Cầu nối open-ketoan-bridge (TGS_Acc_Pos_Local::classify) không trả `status` mà ghi "… HTTP 503 …" trong error.
            if ($status === null && preg_match('/\bHTTP (\d{3})\b/', $text, $m)) $status = (int) $m[1];
        } else {
            return false;
        }
        if ($status !== null && ($status >= 500 || in_array($status, self::UNREACHABLE_HTTP, true))) return true;
        // Chưa nối — kế toán chưa biết / chưa nối blog (BLOG_NOT_LINKED / BLOG_UNKNOWN, mã HTTP nào cũng vậy), cầu nối chưa khai URL / khoá.
        // [2026-12-24 Võ Hoàng] chốt 24/12 (câu mở): kế toán trả HTML / không phải JSON (ketoan_bad_response — proxy, trang lỗi) cũng là
        // chưa tới được kế toán (đóng góp)
        if (preg_match('/NO_TRANSPORT|NOT_CONNECTED|ACC_NOT_READY|KETOAN_NOT_CONFIGURED|BLOG_NOT_LINKED|BLOG_UNKNOWN|ketoan_bad_response/i', $text)) return true;
        if ($status !== null && $status !== 0) return false; // kế toán đã trả lời mã khác (409, 422, 429, 404 …) → tính lần thử
        // Lỗi mạng, quá giờ, chưa đổi được vé lấy phiên (KETOAN_SESSION_*); cầu nối ghi "(không tới được kế toán)" khi không có mã HTTP.
        return (bool) preg_match('/KETOAN_SESSION_|http_request_failed|timed? ?out|cURL error|ECONNREFUSED|Could not resolve|không tới được kế toán/iu', $text);
    }

    /**
     * [2026-12-24 Võ Hoàng] Kỳ kế toán đã khoá (PERIOD_LOCKED) — chốt 24/12 (câu mở): chờ, không tính lần thử, không bao giờ dead; kế toán
     * mở lại kỳ thì dòng tự gửi được. Đối soát đêm báo riêng (outbox_period_locked) khi chờ quá 24 giờ. `permanent` vẫn thắng. Hàm thuần. (đóng góp)
     */
    public static function period_locked($res)
    {
        if (is_array($res) && (!empty($res['permanent']) || !empty($res['ok']))) return false;
        if (is_wp_error($res)) {
            $data = $res->get_error_data();
            $text = $res->get_error_code() . ' ' . $res->get_error_message() . ' ' . (is_array($data) ? (string) ($data['reason'] ?? '') : '');
        } elseif (is_array($res)) {
            $text = (string) ($res['code'] ?? '') . ' ' . (string) ($res['error'] ?? '') . ' ' . (string) ($res['reason'] ?? '');
        } else {
            return false;
        }
        return strpos($text, 'PERIOD_LOCKED') !== false;
    }

    /** Ghi kết quả một lần gửi. @return string 'sent' | 'retry' | 'dead' */
    private static function record($id, $attempts, $res, $waits = 0)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('outbox');
        $n = $attempts + 1;
        if (is_array($res) && !empty($res['ok'])) {
            $wpdb->update($t, ['status' => 'sent', 'attempts' => $n, 'waits' => (int) $waits, 'sent_at' => gmdate('Y-m-d H:i:s'), 'last_error' => null,
                'receipt' => (string) wp_json_encode(isset($res['receipt']) ? $res['receipt'] : new stdClass(), JSON_UNESCAPED_UNICODE)], ['outbox_id' => $id]);
            do_action('tgs_pos_local_outbox_sent', $id, $res['receipt'] ?? null);
            return 'sent';
        }
        $error = is_wp_error($res) ? $res->get_error_code() . ': ' . $res->get_error_message() : (is_array($res) ? (string) ($res['error'] ?? 'lỗi không rõ') : 'đường gửi trả kết quả lạ');
        // [2026-12-31 Võ Hoàng] 403 thiếu quyền → hỏng ngay, lý do rõ (chốt Hoàng 31/12) (đóng góp)
        if (self::forbidden($res)) {
            $error = self::FORBIDDEN_PREFIX . 'kế toán từ chối vì thiếu quyền (HTTP 403) — kiểm quyền gửi đơn / phạm vi chi nhánh của tài khoản cầu nối rồi bấm Gửi lại. ' . $error;
            $wpdb->update($t, ['status' => 'dead', 'attempts' => $n, 'last_error' => mb_substr($error, 0, 2000), 'next_at' => gmdate('Y-m-d H:i:s')], ['outbox_id' => $id]);
            do_action('tgs_pos_local_outbox_dead', $id, $error);
            return 'dead';
        }
        $locked = self::period_locked($res);
        if ($locked || self::unreachable($res)) {
            // Chưa tới được kế toán: chờ, không tính lần thử (chốt 24/12 mục B). Giãn cách theo số lượt chờ, tối đa 1 giờ.
            $w = (int) $waits + 1;
            $wpdb->update($t, [
                'status' => 'pending', 'waits' => $w, 'last_error' => mb_substr(($locked ? self::PERIOD_LOCKED_PREFIX : 'UNREACHABLE: ') . $error, 0, 2000),
                'next_at' => gmdate('Y-m-d H:i:s', time() + self::backoff($w)),
            ], ['outbox_id' => $id]);
            return 'waiting';
        }
        $dead = (is_array($res) && !empty($res['permanent'])) || $n >= self::MAX_ATTEMPTS;
        $wpdb->update($t, [
            'status' => $dead ? 'dead' : 'pending', 'attempts' => $n, 'last_error' => mb_substr($error, 0, 2000),
            'next_at' => gmdate('Y-m-d H:i:s', time() + self::backoff($n)),
        ], ['outbox_id' => $id]);
        if ($dead) do_action('tgs_pos_local_outbox_dead', $id, $error);
        return $dead ? 'dead' : 'retry';
    }

    /* ------------------------------------------------------------------ */
    /* Đơn dự phòng của shop `local` (G6, chốt 24/12 ý 4)                   */
    /* ------------------------------------------------------------------ */

    // [2026-12-24 Võ Hoàng] G6 — đơn dự phòng (POST /fallback-orders) ở shop nguồn `local` cũng phải tới kế toán qua hộp thư đi (đóng góp)
    /** Lý do của dòng đánh dấu (đơn dự phòng không còn thân đơn để gửi): người quản trị xem / đối chiếu tay. */
    const FALLBACK_NO_PAYLOAD = 'FALLBACK_NO_PAYLOAD';

    /**
     * Nháp đơn (khuôn OrderDraft gửi POST /m/pos/orders) dựng lại từ đơn hoàn tất (khuôn Order) của đơn dự phòng — hàm thuần.
     * Dòng bill Z gộp lại kèm cờ zBill; giá máy = đơn giá đã bán; số = số trên bill; offlineCreatedAt = giờ lập đơn trên máy.
     */
    public static function draft_from_order(array $order)
    {
        $lines = [];
        $z = isset($order['zBill']['lines']) && is_array($order['zBill']['lines']) ? $order['zBill']['lines'] : [];
        foreach ([[(array) ($order['lines'] ?? []), false], [$z, true]] as [$list, $in_z]) {
            foreach ($list as $l) {
                if (!is_array($l)) continue;
                $line = [
                    'lineId' => (string) ($l['lineId'] ?? ''),
                    'productId' => (string) ($l['productId'] ?? ($l['sku'] ?? '')),
                    'sku' => (string) ($l['sku'] ?? ''),
                    'unitName' => (string) ($l['unitName'] ?? ''),
                    'unitQty' => isset($l['unitQty']) && is_numeric($l['unitQty']) ? $l['unitQty'] + 0 : 0,
                    'clientUnitPrice' => (int) ($l['clientUnitPrice'] ?? ($l['unitPrice'] ?? 0)),
                ];
                foreach (['isGift', 'giftKey', 'promotionId', 'policyRef', 'manualDiscount', 'manualReason', 'note', 'warehouseCode'] as $k) {
                    if (isset($l[$k])) $line[$k] = $l[$k];
                }
                if (!isset($l['manualDiscount']) && isset($l['promoDiscount']) && (int) $l['promoDiscount'] > 0) $line['promoDiscount'] = (int) $l['promoDiscount'];
                if ($in_z) $line['zBill'] = true;
                $lines[] = $line;
            }
        }
        $c = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        if ((string) ($c['phone'] ?? '') !== '') $customer = ['phone' => (string) $c['phone'], 'name' => (string) ($c['name'] ?? '')];
        elseif ((string) ($c['id'] ?? '') !== '') $customer = ['partnerId' => (string) $c['id']];
        else $customer = ['retail' => true];
        $p = is_array($order['payment'] ?? null) ? $order['payment'] : ['mode' => 'cash', 'cashGiven' => (int) ($order['total'] ?? 0)];
        if (($p['mode'] ?? '') === 'cash') {
            $payment = ['mode' => 'cash', 'cashGiven' => (int) ($p['cashGiven'] ?? 0)];
            if (!empty($p['debt'])) $payment['debt'] = (int) $p['debt'];
        } else {
            $payment = $p;
            unset($payment['change']);
        }
        $branch = is_array($order['branch'] ?? null) ? (string) ($order['branch']['code'] ?? '') : (string) ($order['branchCode'] ?? '');
        $draft = [
            'id' => (string) ($order['id'] ?? ''),
            'businessDate' => (string) ($order['businessDate'] ?? ''),
            'shiftId' => (string) ($order['shiftId'] ?? ''),
            'exportReasonCode' => 'XBA',
            'customer' => $customer,
            'lines' => $lines,
            'promotionSelections' => [],
            'payment' => $payment,
            'clientTotal' => (int) ($order['total'] ?? 0),
            'coreVersion' => '',
            'promotionsVersion' => '',
            'reservedCode' => (string) ($order['code'] ?? ''),
            'offlineCreatedAt' => (string) ($order['createdAt'] ?? ''),
            // Số do WP cấp (ADR G0): kế toán giữ đúng số này khi nháp mang codeSource "wp" (open-ketoan NT-BH-140).
            'codeSource' => 'wp',
        ];
        if ($branch === '' && class_exists('TGS_POS_Local_Api')) $branch = TGS_POS_Local_Api::branch_code();
        if ($branch !== '') $draft['branchCode'] = $branch;
        if (!empty($order['saleSource'])) $draft['saleSource'] = (string) $order['saleSource'];
        if (!empty($order['policyRefs']) && is_array($order['policyRefs'])) $draft['policyRefs'] = array_values($order['policyRefs']);
        if (isset($order['note']) && is_scalar($order['note']) && $order['note'] !== '') $draft['note'] = (string) $order['note'];
        return $draft;
    }

    /**
     * Ghi / cập nhật dòng hộp thư của một đơn dự phòng (GỌI TRONG GIAO DỊCH GHI SỔ). Khoá (topic, ref_id) = (pos.order, id đơn) nên gửi lại
     * không thêm dòng; dòng đã gửi (sent) giữ nguyên; dòng đánh dấu FALLBACK_NO_PAYLOAD (đối soát đêm) được thay thân đơn và trả về chờ gửi.
     * @return true|WP_Error
     */
    public static function enqueue_fallback(array $order, array $ledger_ids)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('outbox');
        $now = gmdate('Y-m-d H:i:s');
        $payload = (string) wp_json_encode(['draft' => self::draft_from_order($order), 'order' => $order, 'ledgerIds' => $ledger_ids, 'origin' => 'fallback']);
        $topic = TGS_POS_Local_Orders::TOPIC;
        $id = (string) $order['id'];
        $code = (string) ($order['code'] ?? '');
        $row = $wpdb->get_row($wpdb->prepare("SELECT outbox_id, status, last_error FROM {$t} WHERE topic = %s AND ref_id = %s FOR UPDATE", $topic, $id), ARRAY_A);
        if (!$row) {
            $ok = $wpdb->insert($t, ['topic' => $topic, 'ref_id' => $id, 'ref_code' => $code, 'payload' => $payload, 'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'created_at' => $now]);
        } elseif ($row['status'] === 'sent') {
            $ok = true; // kế toán đã nhận: không gửi lại, không đổi thân.
        } elseif ($row['status'] === 'dead' && strpos((string) $row['last_error'], self::FALLBACK_NO_PAYLOAD) === 0) {
            $ok = $wpdb->update($t, ['payload' => $payload, 'ref_code' => $code, 'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'last_error' => null], ['outbox_id' => (int) $row['outbox_id']]);
        } else {
            $ok = $wpdb->update($t, ['payload' => $payload, 'ref_code' => $code], ['outbox_id' => (int) $row['outbox_id']]);
        }
        if ($ok === false) return new WP_Error('POS_OUTBOX_DB', 'Không ghi được hộp thư đi: ' . $wpdb->last_error, ['status' => 500]);
        return true;
    }

    /** Gửi lại một dòng (dead / pending) ngay. @return bool */
    public static function replay($id)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('outbox')) return false;
        $n = $wpdb->query($wpdb->prepare(
            'UPDATE ' . TGS_POS_Local_Api::table('outbox') . " SET status = 'pending', attempts = 0, waits = 0, next_at = %s WHERE outbox_id = %d AND status IN ('dead', 'pending')",
            gmdate('Y-m-d H:i:s'), (int) $id
        ));
        if ($n === 1) self::soon(5);
        return $n === 1;
    }

    /** Đếm theo trạng thái + dòng chờ lâu nhất (đối soát, màn quản trị). */
    public static function stats()
    {
        global $wpdb;
        $out = array_fill_keys(self::STATUSES, 0) + ['oldestPending' => null];
        if (!TGS_POS_Local_Api::has_table('outbox')) return $out;
        $t = TGS_POS_Local_Api::table('outbox');
        foreach ((array) $wpdb->get_results("SELECT status, COUNT(*) AS n FROM {$t} GROUP BY status", ARRAY_A) as $r) $out[$r['status']] = (int) $r['n'];
        $old = $wpdb->get_var("SELECT MIN(created_at) FROM {$t} WHERE status IN ('pending', 'sending')");
        $out['oldestPending'] = $old ? TGS_POS_Local_Api::iso_utc($old) : null;
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* REST quản trị                                                       */
    /* ------------------------------------------------------------------ */

    public static function routes()
    {
        $perm = [__CLASS__, 'can_manage'];
        register_rest_route(TGS_POS_Local_Api::NS, '/local-outbox', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_list'], 'permission_callback' => $perm,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/local-outbox/run', [
            'methods' => 'POST', 'callback' => [__CLASS__, 'rest_run'], 'permission_callback' => $perm,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/local-outbox/(?P<id>\d+)/replay', [
            'methods' => 'POST', 'callback' => [__CLASS__, 'rest_replay'], 'permission_callback' => $perm,
        ]);
    }

    /** Đăng nhập + nonce + quyền POS của site + quản trị shop (manage_options) hoặc quản trị mạng. Không đòi shop đang `local`. */
    public static function can_manage($req)
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        $nonce = is_object($req) && method_exists($req, 'get_header') ? (string) $req->get_header('x_wp_nonce') : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) return new WP_Error('rest_cookie_invalid_nonce', 'Thiếu hoặc sai nonce.', ['status' => 403]);
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied;
        if (!current_user_can('manage_options') && !is_super_admin()) return new WP_Error('rest_forbidden', 'Chỉ quản trị cửa hàng.', ['status' => 403]);
        return true;
    }

    /** @param WP_REST_Request $req */
    public static function rest_list($req)
    {
        global $wpdb;
        $status = (string) $req->get_param('status');
        $rows = [];
        if (TGS_POS_Local_Api::has_table('outbox')) {
            TGS_POS_Local_Api::ensure_schema();
            $where = in_array($status, self::STATUSES, true) ? $wpdb->prepare(' WHERE status = %s', $status) : '';
            $rows = (array) $wpdb->get_results('SELECT outbox_id, topic, ref_id, ref_code, status, attempts, waits, next_at, last_error, created_at, sent_at FROM '
                . TGS_POS_Local_Api::table('outbox') . $where . ' ORDER BY outbox_id DESC LIMIT 200', ARRAY_A);
        }
        $items = array_map(static function ($r) {
            return [
                'id' => (int) $r['outbox_id'], 'topic' => $r['topic'], 'refId' => $r['ref_id'], 'refCode' => $r['ref_code'], 'status' => $r['status'],
                'attempts' => (int) $r['attempts'], 'waits' => (int) ($r['waits'] ?? 0), 'nextAt' => TGS_POS_Local_Api::iso_utc($r['next_at']), 'lastError' => $r['last_error'],
                'createdAt' => TGS_POS_Local_Api::iso_utc($r['created_at']), 'sentAt' => $r['sent_at'] ? TGS_POS_Local_Api::iso_utc($r['sent_at']) : null,
            ];
        }, $rows);
        return TGS_POS_Local_Api::ok(['stats' => self::stats(), 'transport' => self::transport() !== null, 'items' => $items]);
    }

    /** @param WP_REST_Request $req */
    public static function rest_run($req)
    {
        return TGS_POS_Local_Api::ok(self::run());
    }

    /** @param WP_REST_Request $req */
    public static function rest_replay($req)
    {
        return self::replay((int) $req['id'])
            ? TGS_POS_Local_Api::ok(['id' => (int) $req['id'], 'status' => 'pending'])
            : TGS_POS_Local_Api::fail('POS_OUTBOX_NOT_FOUND', 'Không có dòng chờ / hỏng với mã này.', 404);
    }
}

TGS_POS_Local_Outbox::init();
