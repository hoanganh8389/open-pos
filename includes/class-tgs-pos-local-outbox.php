<?php
// [2026-12-24 Võ Hoàng] G6 — hộp thư đi của shop nguồn `local`: gửi chứng từ gốc WP sang kế toán, thử lại có giãn cách, biên nhận (đóng góp)
/**
 * HỘP THƯ ĐI (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G6; ADR G0: POS là nơi gốc, kế toán nhận qua hộp thư và chỉ trả biên nhận).
 *
 * Dòng hộp thư (bảng {prefix}tgs_pos_outbox) được ghi CÙNG giao dịch với sổ khi WP ghi gốc đơn (TGS_POS_Local_Orders). Lớp này:
 *  - run(): lấy các dòng đến hạn (pending, next_at ≤ bây giờ), nhận việc từng dòng (UPDATE … status = 'sending' — hai tiến trình không gửi
 *    trùng một dòng), gọi đường gửi, ghi kết quả:
 *      ok        → 'sent' + biên nhận (receipt) + sent_at;
 *      lỗi tạm   → 'pending', attempts + 1, next_at giãn cách BACKOFF (10 giây → 1 giờ); quá MAX_ATTEMPTS → 'dead';
 *      lỗi hẳn   → 'dead' (kế toán từ chối nội dung; người quản trị xem lại rồi gửi lại);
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
     * Một lượt gửi. @return array{sent:int, retry:int, dead:int, waiting:int, released:int}
     */
    public static function run($limit = self::BATCH)
    {
        global $wpdb;
        $out = ['sent' => 0, 'retry' => 0, 'dead' => 0, 'waiting' => 0, 'released' => 0];
        if (!TGS_POS_Local_Api::has_table('outbox')) return $out;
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
            $payload = json_decode((string) $row['payload'], true);
            try {
                $res = call_user_func($send, (string) $row['topic'], is_array($payload) ? $payload : [], $row);
            } catch (Throwable $e) {
                $res = new WP_Error('POS_OUTBOX_TRANSPORT', $e->getMessage());
            }
            $out[self::record($id, (int) $row['attempts'], $res)]++;
        }
        return $out;
    }

    /** Ghi kết quả một lần gửi. @return string 'sent' | 'retry' | 'dead' */
    private static function record($id, $attempts, $res)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('outbox');
        $n = $attempts + 1;
        if (is_array($res) && !empty($res['ok'])) {
            $wpdb->update($t, ['status' => 'sent', 'attempts' => $n, 'sent_at' => gmdate('Y-m-d H:i:s'), 'last_error' => null,
                'receipt' => (string) wp_json_encode(isset($res['receipt']) ? $res['receipt'] : new stdClass(), JSON_UNESCAPED_UNICODE)], ['outbox_id' => $id]);
            do_action('tgs_pos_local_outbox_sent', $id, $res['receipt'] ?? null);
            return 'sent';
        }
        $error = is_wp_error($res) ? $res->get_error_code() . ': ' . $res->get_error_message() : (is_array($res) ? (string) ($res['error'] ?? 'lỗi không rõ') : 'đường gửi trả kết quả lạ');
        $dead = (is_array($res) && !empty($res['permanent'])) || $n >= self::MAX_ATTEMPTS;
        $wpdb->update($t, [
            'status' => $dead ? 'dead' : 'pending', 'attempts' => $n, 'last_error' => mb_substr($error, 0, 2000),
            'next_at' => gmdate('Y-m-d H:i:s', time() + self::backoff($n)),
        ], ['outbox_id' => $id]);
        if ($dead) do_action('tgs_pos_local_outbox_dead', $id, $error);
        return $dead ? 'dead' : 'retry';
    }

    /** Gửi lại một dòng (dead / pending) ngay. @return bool */
    public static function replay($id)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('outbox')) return false;
        $n = $wpdb->query($wpdb->prepare(
            'UPDATE ' . TGS_POS_Local_Api::table('outbox') . " SET status = 'pending', attempts = 0, next_at = %s WHERE outbox_id = %d AND status IN ('dead', 'pending')",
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
            $where = in_array($status, self::STATUSES, true) ? $wpdb->prepare(' WHERE status = %s', $status) : '';
            $rows = (array) $wpdb->get_results('SELECT outbox_id, topic, ref_id, ref_code, status, attempts, next_at, last_error, created_at, sent_at FROM '
                . TGS_POS_Local_Api::table('outbox') . $where . ' ORDER BY outbox_id DESC LIMIT 200', ARRAY_A);
        }
        $items = array_map(static function ($r) {
            return [
                'id' => (int) $r['outbox_id'], 'topic' => $r['topic'], 'refId' => $r['ref_id'], 'refCode' => $r['ref_code'], 'status' => $r['status'],
                'attempts' => (int) $r['attempts'], 'nextAt' => TGS_POS_Local_Api::iso_utc($r['next_at']), 'lastError' => $r['last_error'],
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
