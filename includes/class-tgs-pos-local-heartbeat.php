<?php
if (!defined('ABSPATH')) exit;
// [2026-12-27 Võ Hoàng] G9a — chặn lạm dụng dấu bán mất mạng (offlineCreatedAt) ở shop nguồn `local` (đóng góp)
/**
 * Nhịp kết nối của từng máy bán + điều kiện để WP coi một đơn là "bán lúc mất mạng" (chỉ đơn đó mới được nới kiểm giá / KM / hạn mức /
 * tồn và ghi chờ duyệt — TGS_POS_Local_Orders G9a).
 *
 * Nhịp: mỗi lần máy gọi thành công một đường /tgs-pos/v1/pos/* (mã HTTP < 400, có X-Device-Id / deviceId) → một dòng (máy, ô 30 giây) ở
 * bảng device_seen. Riêng lệnh gửi bù đơn mang offlineCreatedAt KHÔNG tính (gửi bù là việc của lúc có mạng lại, không phải lúc bán).
 * Giữ KEEP_DAYS ngày.
 *
 * Đơn có offlineCreatedAt = T chỉ được coi là bán lúc mất mạng khi đủ cả:
 *  - T không ở tương lai quá 10 phút (TGS_POS_Local_Orders::offline_at đã chặn, trả 400) và không cũ hơn MAX_AGE (7 ngày = hạn dải số);
 *  - máy đã từng được WP cấp dải số trước T (trừ dung sai SKEW): chưa có dải thì không thể có bill số thật;
 *  - máy KHÔNG có lần gọi WP thành công nào trong [T − SKEW, T + SKEW] (SKEW = 2 phút, dung sai lệch đồng hồ máy).
 * Không đủ → đơn kiểm chặt như đơn có mạng (lệch giá / KM → 422 như cũ), ghi một dòng offline_flags; đối soát đêm báo offline_flag_rejected (đơn bị từ chối) / offline_flag_ignored (đơn vẫn nhận — chỉ báo tin).
 *
 * Giới hạn đã biết: mất mạng ngắn dưới ~2 phút (bán xong là có mạng ngay, máy kịp gọi WP trong 2 phút sau giờ bán) thì đơn kiểm chặt —
 * không lệch thì vẫn nhận bình thường, lệch thì đơn ở lại hàng đợi máy chờ xử lý tay (như đơn bị từ chối hẳn).
 */
final class TGS_POS_Local_Heartbeat
{
    const BUCKET = 30;
    const SKEW = 120;
    const MAX_AGE = 604800; // 7 ngày
    const KEEP_DAYS = 8;

    public static function init()
    {
        add_filter('rest_post_dispatch', [__CLASS__, 'on_dispatch'], 30, 3);
    }

    /** Ô 30 giây của một thời điểm unix. */
    public static function bucket($ts)
    {
        return (int) floor(((int) $ts) / self::BUCKET);
    }

    /**
     * rest_post_dispatch: ghi nhịp khi máy gọi thành công một đường /tgs-pos/v1/pos/* (chỉ shop nguồn `local`). Không đổi phản hồi.
     * @param WP_HTTP_Response|mixed $res
     */
    public static function on_dispatch($res, $server, $req)
    {
        try {
            if (!($req instanceof WP_REST_Request) || !($res instanceof WP_HTTP_Response)) return $res;
            if (strpos((string) $req->get_route(), '/tgs-pos/v1/pos/') !== 0 || (int) $res->get_status() >= 400) return $res;
            if (!class_exists('TGS_POS_Local_Api') || !TGS_POS_Local_Api::is_local()) return $res;
            $body = TGS_POS_Local_Api::body($req);
            // Gửi bù đơn mất mạng không phải nhịp của lúc bán.
            if (is_array($body) && !empty($body['offlineCreatedAt'])) return $res;
            $device = TGS_POS_Local_Api::device_id($req, $body);
            if ($device !== '') self::touch($device);
        } catch (\Throwable $e) {
            // nuot-loi: ghi nhịp không được chặn phản hồi bán hàng
        }
        return $res;
    }

    /** Ghi nhịp của máy tại thời điểm $ts (mặc định bây giờ). Thỉnh thoảng dọn dòng cũ hơn KEEP_DAYS ngày. */
    public static function touch($device, $ts = null)
    {
        global $wpdb;
        static $ready = [];
        $bid = get_current_blog_id();
        if (!isset($ready[$bid])) $ready[$bid] = TGS_POS_Local_Api::has_table('device_seen');
        if (!$ready[$bid]) return;
        $t = TGS_POS_Local_Api::table('device_seen');
        $b = self::bucket($ts === null ? time() : $ts);
        $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t} (device_id, bucket) VALUES (%s, %d)", (string) $device, $b));
        if ($b % 240 === 0) $wpdb->query($wpdb->prepare("DELETE FROM {$t} WHERE bucket < %d", $b - (int) (self::KEEP_DAYS * 86400 / self::BUCKET)));
    }

    /** Máy có lần gọi WP thành công nào trong [from, to] (unix)? */
    public static function seen_between($device, $from, $to)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('device_seen')) return false;
        $t = TGS_POS_Local_Api::table('device_seen');
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM {$t} WHERE device_id = %s AND bucket BETWEEN %d AND %d LIMIT 1", (string) $device, self::bucket($from), self::bucket($to)
        ));
    }

    /** Lần đầu WP cấp dải số bán cho máy (unix) hoặc 0. */
    public static function first_range_at($device)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('code_ranges')) return 0;
        $at = $wpdb->get_var($wpdb->prepare('SELECT MIN(issued_at) FROM ' . TGS_POS_Local_Api::table('code_ranges') . " WHERE device_id = %s AND kind = 'sale'", (string) $device));
        $ts = $at ? strtotime($at . ' UTC') : false;
        return $ts ? (int) $ts : 0;
    }

    /**
     * Đơn có offlineCreatedAt (ISO UTC đã chuẩn hoá) có được coi là bán lúc mất mạng không: '' = được; không → mã lý do
     * NO_DEVICE | TOO_OLD | NO_RANGE | BEFORE_RANGE | ONLINE_AT_SALE.
     */
    public static function check($device, $offline_iso, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $t = strtotime((string) $offline_iso);
        if ($t === false) return 'TOO_OLD';
        if ((string) $device === '') return 'NO_DEVICE';
        if ($t < $now - self::MAX_AGE) return 'TOO_OLD';
        $first = self::first_range_at($device);
        if (!$first) return 'NO_RANGE';
        if ($t < $first - self::SKEW) return 'BEFORE_RANGE';
        if (self::seen_between($device, $t - self::SKEW, $t + self::SKEW)) return 'ONLINE_AT_SALE';
        return '';
    }

    /** Ghi một lần đơn gắn dấu mất mạng bị kiểm chặt ($outcome: accepted | rejected — kết quả kiểm chặt). */
    public static function flag($order_id, $device, $offline_iso, $reason, $outcome)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('offline_flags')) return;
        $ts = strtotime((string) $offline_iso);
        $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . TGS_POS_Local_Api::table('offline_flags') . ' (order_id, device_id, user_id, offline_at, reason, outcome, created_at) VALUES (%s, %s, %d, %s, %s, %s, %s)
             ON DUPLICATE KEY UPDATE outcome = VALUES(outcome), created_at = VALUES(created_at)',
            (string) $order_id, (string) $device, get_current_user_id(), gmdate('Y-m-d H:i:s', $ts ?: time()), (string) $reason, (string) $outcome, gmdate('Y-m-d H:i:s')
        ));
        // [2026-12-31 Võ Hoàng] nhật ký ghi đúng mã đối soát: đơn vẫn nhận → offline_flag_ignored, bị từ chối → offline_flag_rejected (đóng góp)
        if (function_exists('error_log')) error_log('[tgs_pos G9a] ' . ($outcome === 'accepted' ? 'offline_flag_ignored' : 'offline_flag_rejected') . ' order=' . $order_id . ' device=' . $device . ' reason=' . $reason . ' outcome=' . $outcome); // nhật ký máy chủ
    }

    /** Đối soát: các lần bị kiểm chặt ghi trong ngày (giờ site) — [{ orderId, deviceId, offlineAt, reason, outcome }]. */
    public static function flags($date, $limit = 200)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('offline_flags')) return [];
        $from = get_gmt_from_date($date . ' 00:00:00');
        $to = get_gmt_from_date($date . ' 23:59:59');
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            'SELECT order_id, device_id, offline_at, reason, outcome FROM ' . TGS_POS_Local_Api::table('offline_flags') . ' WHERE created_at BETWEEN %s AND %s ORDER BY flag_id LIMIT %d',
            $from, $to, (int) $limit
        ), ARRAY_A);
        return array_map(static function ($r) {
            return ['orderId' => $r['order_id'], 'deviceId' => $r['device_id'], 'offlineAt' => TGS_POS_Local_Api::iso_utc((string) $r['offline_at']), 'reason' => $r['reason'], 'outcome' => $r['outcome']];
        }, $rows);
    }
}

TGS_POS_Local_Heartbeat::init();
