<?php
// [2026-12-24 Võ Hoàng] G6 — đối soát hằng đêm của shop nguồn `local`: đơn ↔ sổ ↔ hộp thư ↔ số phiếu (đóng góp)
/**
 * ĐỐI SOÁT HẰNG ĐÊM (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G6 / G6b).
 *
 * check($date) — chỉ ĐỌC, trả báo cáo các lệch của một ngày bán:
 *  - missing_ledger : đơn gốc WP (tgs_pos_local_orders) không còn phiếu bán ở sổ (local_ledger loại 10, chưa xoá);
 *  - orphan_ledger  : phiếu bán của đơn gốc WP (bảng trạng thái entity local_order) mà không có dòng đơn;
 *  - duplicate_code : hai phiếu bán chưa xoá cùng một số trong ngày;
 *  - ketoan_code    : phiếu bán gốc WP mang số dạng kế toán BH… / TL… (ADR G0 §5 — không được có);
 *  - missing_outbox : đơn gốc WP không có dòng hộp thư đi;
 *  - outbox_stale   : dòng hộp thư chờ quá 24 giờ; outbox_dead: dòng hỏng chờ người xem;
 *  - unused_codes   : số đã cấp cho máy mà chưa đơn nào dùng (dải hết hạn / còn hạn) — báo cáo "Số bill bị thiếu", không phải lỗi.
 * run($date) chạy check, lưu báo cáo (tuỳ chọn tgs_pos_local_reconcile, giữ 30 lần), bắn `tgs_pos_local_reconcile_done` và
 * `tgs_pos_local_reconcile_bh10_sweep` (G6b: cầu nối gắn việc quét phiếu BH10 kế toán lập cho shop — việc của repo cầu nối).
 * Hẹn giờ: sự kiện WP-Cron đơn lúc 02:00 (giờ site) hằng ngày, chỉ ở shop đang `local` hoặc còn dữ liệu gốc WP.
 * REST (quản trị shop / mạng): GET /tgs-pos/v1/local-reconcile (báo cáo gần nhất), POST /tgs-pos/v1/local-reconcile/run { date? }.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Reconcile
{
    const HOOK = 'tgs_pos_local_reconcile_nightly';
    const OPTION = 'tgs_pos_local_reconcile';
    const KEEP = 30;
    const STALE_AFTER = 86400;
    const LIST_MAX = 200;

    public static function init()
    {
        add_action(self::HOOK, [__CLASS__, 'nightly']);
        add_action('init', [__CLASS__, 'ensure_scheduled'], 30);
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    /** Shop `local` (hoặc còn bảng đơn gốc) mà chưa hẹn → hẹn 02:00 kế tiếp theo giờ site. */
    public static function ensure_scheduled()
    {
        if (!class_exists('TGS_POS_Local_Api') || wp_next_scheduled(self::HOOK)) return;
        if (!TGS_POS_Local_Api::is_local()) return;
        wp_schedule_single_event(self::next_run(), self::HOOK);
    }

    /** Thời điểm 02:00 kế tiếp (giờ site) dạng Unix. */
    public static function next_run($now = null)
    {
        $tz = wp_timezone();
        $now = $now ?? time();
        $d = (new DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(2, 0);
        if ($d->getTimestamp() <= $now) $d = $d->modify('+1 day');
        return $d->getTimestamp();
    }

    public static function nightly()
    {
        $yesterday = (new DateTimeImmutable('now', wp_timezone()))->modify('-1 day')->format('Y-m-d');
        self::run($yesterday);
        if (class_exists('TGS_POS_Local_Api') && (TGS_POS_Local_Api::is_local() || TGS_POS_Local_Api::has_table('local_orders'))) {
            wp_schedule_single_event(self::next_run(), self::HOOK);
        }
    }

    /** @return array báo cáo */
    public static function check($date)
    {
        global $wpdb;
        $issues = [];
        $add = static function ($kind, array $row) use (&$issues) {
            if (count($issues[$kind] ?? []) < self::LIST_MAX) $issues[$kind][] = $row;
        };
        $counts = [];
        $p = $wpdb->prefix;
        $orders = TGS_POS_Local_Api::table('local_orders');
        $outbox = TGS_POS_Local_Api::table('outbox');
        $state = $p . 'tgs_pos_mirror';
        $has_orders = TGS_POS_Local_Api::has_table('local_orders');
        $has_state = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $state)) === $state;

        if ($has_orders) {
            $rows = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT o.order_id, o.code, o.ledger_sale_id, l.local_ledger_id, l.is_deleted, b.outbox_id
                   FROM {$orders} o
              LEFT JOIN {$p}local_ledger l ON l.local_ledger_id = o.ledger_sale_id
              LEFT JOIN {$outbox} b ON b.topic = 'pos.order' AND b.ref_id = o.order_id
                  WHERE o.business_date = %s", $date
            ), ARRAY_A);
            $counts['orders'] = count($rows);
            foreach ($rows as $r) {
                if (!$r['local_ledger_id'] || (int) $r['is_deleted'] === 1) $add('missing_ledger', ['orderId' => $r['order_id'], 'code' => $r['code']]);
                if (!$r['outbox_id']) $add('missing_outbox', ['orderId' => $r['order_id'], 'code' => $r['code']]);
            }
        }
        if ($has_state) {
            // Phiếu bán của đơn gốc WP trong ngày (ngày theo created_at của phiếu, giờ site).
            $sales = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT s.pg_id, l.local_ledger_id, l.local_ledger_code
                   FROM {$state} s JOIN {$p}local_ledger l ON l.local_ledger_id = s.ledger_id
                  WHERE s.entity = 'local_order' AND s.role = 'sale' AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                    AND l.created_at >= %s AND l.created_at < %s", $date . ' 00:00:00', gmdate('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00'
            ), ARRAY_A);
            $known = [];
            if ($has_orders && $sales) {
                $ph = implode(',', array_fill(0, count($sales), '%s'));
                $known = array_flip((array) $wpdb->get_col($wpdb->prepare("SELECT order_id FROM {$orders} WHERE order_id IN ({$ph})", array_column($sales, 'pg_id'))));
            }
            foreach ($sales as $s) {
                if (!isset($known[$s['pg_id']])) $add('orphan_ledger', ['orderId' => $s['pg_id'], 'code' => $s['local_ledger_code'], 'ledgerId' => (int) $s['local_ledger_id']]);
                if (preg_match('/^(BH|TL)\d{10}$/', strtoupper((string) $s['local_ledger_code']))) $add('ketoan_code', ['orderId' => $s['pg_id'], 'code' => $s['local_ledger_code']]);
            }
        }
        foreach ((array) $wpdb->get_results($wpdb->prepare(
            "SELECT local_ledger_code AS code, COUNT(*) AS n FROM {$p}local_ledger
              WHERE local_ledger_type = 10 AND (is_deleted = 0 OR is_deleted IS NULL) AND created_at >= %s AND created_at < %s
              GROUP BY local_ledger_code HAVING COUNT(*) > 1", $date . ' 00:00:00', gmdate('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00'
        ), ARRAY_A) as $d) {
            $add('duplicate_code', ['code' => $d['code'], 'count' => (int) $d['n']]);
        }
        if (TGS_POS_Local_Api::has_table('outbox')) {
            foreach ((array) $wpdb->get_results($wpdb->prepare(
                "SELECT outbox_id, ref_id, ref_code, status, attempts, last_error, created_at FROM {$outbox}
                  WHERE status = 'dead' OR (status IN ('pending', 'sending') AND created_at < %s) ORDER BY outbox_id", gmdate('Y-m-d H:i:s', time() - self::STALE_AFTER)
            ), ARRAY_A) as $b) {
                $add($b['status'] === 'dead' ? 'outbox_dead' : 'outbox_stale', ['outboxId' => (int) $b['outbox_id'], 'orderId' => $b['ref_id'], 'code' => $b['ref_code'], 'attempts' => (int) $b['attempts'], 'error' => (string) $b['last_error']]);
            }
        }
        $unused = class_exists('TGS_POS_Local_Sequence') && TGS_POS_Local_Api::has_table('code_ranges') ? TGS_POS_Local_Sequence::missing(5000) : [];
        $by = ['range_expired' => 0, 'reserved_unused' => 0];
        foreach ($unused as $u) $by[$u['reason']] = ($by[$u['reason']] ?? 0) + 1;
        $counts['unusedCodes'] = $by;
        foreach ($issues as $k => $list) $counts[$k] = count($list);
        $problems = array_diff_key($issues, ['unused_codes' => 1]);
        return [
            'date' => $date,
            'checkedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'ok' => !$problems,
            'counts' => $counts,
            'issues' => $issues,
            'unusedCodes' => array_slice($unused, 0, self::LIST_MAX),
            'outbox' => class_exists('TGS_POS_Local_Outbox') ? TGS_POS_Local_Outbox::stats() : null,
        ];
    }

    public static function run($date)
    {
        $report = self::check($date);
        $log = get_option(self::OPTION, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, $report);
        update_option(self::OPTION, array_slice($log, 0, self::KEEP), false);
        if (!$report['ok']) error_log('[tgs_pos_local_reconcile] shop ' . get_current_blog_id() . ' ' . $date . ': ' . wp_json_encode(array_map('count', $report['issues'])));
        do_action('tgs_pos_local_reconcile_done', $report, get_current_blog_id());
        // G6b: cầu nối quét phiếu BH10 kế toán lập cho shop (repo open-ketoan-bridge gắn vào đây).
        do_action('tgs_pos_local_reconcile_bh10_sweep', get_current_blog_id(), $date);
        return $report;
    }

    public static function routes()
    {
        $perm = ['TGS_POS_Local_Outbox', 'can_manage'];
        register_rest_route(TGS_POS_Local_Api::NS, '/local-reconcile', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_last'], 'permission_callback' => $perm,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/local-reconcile/run', [
            'methods' => 'POST', 'callback' => [__CLASS__, 'rest_run'], 'permission_callback' => $perm,
        ]);
    }

    /** @param WP_REST_Request $req */
    public static function rest_last($req)
    {
        $log = get_option(self::OPTION, []);
        return TGS_POS_Local_Api::ok(['last' => is_array($log) && $log ? $log[0] : null, 'history' => array_map(static function ($r) {
            return ['date' => $r['date'], 'checkedAt' => $r['checkedAt'], 'ok' => $r['ok']];
        }, is_array($log) ? $log : [])]);
    }

    /** @param WP_REST_Request $req */
    public static function rest_run($req)
    {
        $body = TGS_POS_Local_Api::body($req) ?? [];
        $date = TGS_POS_Local_Api::date_or_empty($body['date'] ?? '') ?: TGS_POS_Local_Api::today();
        return TGS_POS_Local_Api::ok(self::run($date));
    }
}

TGS_POS_Local_Reconcile::init();
