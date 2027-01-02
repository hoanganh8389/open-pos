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
 *  - outbox_forbidden : (31/12) dòng hỏng vì kế toán trả 403 thiếu quyền (lỗi đầu FORBIDDEN:) — sửa quyền rồi gửi lại;
 *  - outbox_period_locked : (chốt 24/12) dòng chờ quá 24 giờ vì kế toán báo kỳ đã khoá (PERIOD_LOCKED) — kế toán phải mở lại kỳ;
 *  - unused_codes   : số đã cấp cho máy mà chưa đơn nào dùng (dải hết hạn / còn hạn) — báo cáo "Số bill bị thiếu", không phải lỗi;
 *  - code_no_order  : (30/12) số đã ghi cho một id đơn (code_uses, ngày của ngày đối soát) mà đơn không ghi được (vd hết lượt / hết hạn mức
 *    khuyến mại ở bước cuối, lỗi sổ) và máy không gửi lại cùng đơn — số bỏ trống, cùng loại báo cáo "Số bill bị thiếu", không phải lỗi;
 *  - code_mismatch  : (chốt 24/12 mục D) dòng đã gửi mà biên nhận kế toán báo codeMatch = false hoặc số kế toán ≠ số WP (nháp mang
 *    codeSource "wp", open-ketoan NT-BH-140 giữ số WP) — báo, không tự sửa;
 *  - promo_limit_gap / promo_limit_over / promo_use_missing : (G7) sổ hạn mức khuyến mãi tại chỗ của shop — số đã dùng ở WP khác số kế toán
 *    lần kéo gần nhất; đã dùng vượt mức (phiếu BH10 / lúc WP sập); đơn gốc WP có dòng khuyến mại mà sổ không có lượt trừ. Chỉ báo, không sửa.
 *  - promo_quota_gap / promo_quota_over : (G7, 30/12) hạn mức LƯỢT theo shop (NT-BH-025) — lượt WP đếm khác số kế toán đếm lần kéo gần nhất
 *    (khi chưa có đơn WP mới sau lần kéo); lượt đã dùng vượt hạn mức (đơn mất mạng gửi bù / phiếu BH10). Chỉ báo, không sửa.
 *  - promo_customer_over / promo_customer_unchecked : (G7, 30/12) lượt theo KHÁCH (hạn mức `@khach`, NT-BH-049) — khách đã dùng vượt lượt
 *    (đơn mất mạng gửi bù); khách chỉ đếm được đơn WP vì lúc bán không hỏi được kế toán theo SĐT. Chỉ báo, không sửa.
 *  - fallback_missing_outbox : (chốt 24/12 ý 4) đơn dự phòng (POST /fallback-orders, bảng trạng thái entity fallback_order) còn ở sổ của
 *    shop mà không có dòng hộp thư đi — kế toán sẽ không bao giờ nhận. Quét MỌI ngày (đơn dự phòng có thể từ trước), không chỉ ngày đối soát.
 *    run() sửa: ghi một dòng hộp thư (pos.order, id đơn) trạng thái dead + lỗi FALLBACK_NO_PAYLOAD (sổ không giữ thân đơn để dựng lại nháp
 *    gửi kế toán) — người quản trị thấy ở màn hộp thư / báo cáo, đối chiếu tay; máy bán gửi lại đơn dự phòng đó (/fallback-orders) thì dòng
 *    được thay thân đơn và tự về chờ gửi. Khoá (topic, ref_id) nên chạy lại nhiều lần vẫn một dòng.
 *  - offline_flag_rejected : (G9a, 27/12) đơn mang offlineCreatedAt mà máy không mất kết nối lúc đó (hoặc quá 7 ngày / trước khi có dải số) — đã kiểm chặt
 *    như đơn có mạng và BỊ TỪ CHỐI (422, outcome rejected); xem TGS_POS_Local_Heartbeat.
 *  - offline_flag_ignored : (31/12, UAT) cùng trường hợp trên mà đơn vẫn khớp nên website NHẬN như đơn có mạng (outcome accepted) — thường là
 *    mất mạng thật dưới 2 phút. Chỉ báo tin, không phải lỗi (không làm ok = false).
 *  - offline_review : (G9a, 26/12) đơn bán lúc máy mất mạng gửi bù mà lệch (giá / quyền / khuyến mại / hạn mức / tồn / số) — website đã nhận
 *    theo tiền đã thu, chờ quản lý xem (biên nhận pending_approval, lý do ở order.offlineReview). Chỉ báo, không sửa.
 *  - bh10_oversold : (G6b, 31/12) phiếu BH10 kế toán lập (bán lúc website sập) chép về shop mà bán quá tồn website — cầu nối vẫn ghi (tồn âm),
 *    gắn cờ và thêm dòng "chờ xem" ở {prefix}tgs_pos_stock_review (open-ketoan-bridge TGS_Acc_Bh10_Oversold). Đối soát liệt kê MỌI dòng còn chờ
 *    xem (không theo ngày) của phiếu chưa huỷ: mã hàng, kho, số bán, số còn. Quản lý bấm "đã xem" (REST bên dưới) thì thôi báo. Chỉ đọc bảng —
 *    cầu nối tắt / chưa có bảng → không có mục.
 *  - einvoice_queue_period / einvoice_date_rejected : (G9c, 02/01/2027) hàng chờ hoá đơn khi mất mạng (TGS_POS_Einvoice_Queue) — hoá đơn còn chờ
 *    mà ngày bán đã qua mốc cuối tháng / quý; nhà cung cấp từ chối vì ngày lập sớm hơn hoá đơn trước. Chỉ báo, không tự xử lý.
 * run($date) bắn `tgs_pos_local_reconcile_bh10_sweep` TRƯỚC (G6b: cầu nối quét phiếu BH10 kế toán lập cho shop — việc của repo cầu nối; từ 31/12
 * quét trước để phiếu BH10 quá tồn của lần quét này vào ngay báo cáo), rồi chạy check, lưu báo cáo (tuỳ chọn tgs_pos_local_reconcile, giữ 30
 * lần), bắn `tgs_pos_local_reconcile_done`.
 * Hẹn giờ: sự kiện WP-Cron đơn lúc 02:00 (giờ site) hằng ngày, chỉ ở shop đang `local` hoặc còn dữ liệu gốc WP.
 * REST (quản trị shop / mạng): GET /tgs-pos/v1/local-reconcile (báo cáo gần nhất), POST /tgs-pos/v1/local-reconcile/run { date? };
 * (31/12) GET /tgs-pos/v1/local-reconcile/reviews?status=pending|seen (hàng chờ xem quá tồn BH10), POST /local-reconcile/reviews/{id}/seen.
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
    /** Mã chỉ báo tin — có dòng vẫn ok (đối soát không hỏng). [2026-12-31 Võ Hoàng] thêm offline_flag_ignored (UAT 3.5) (đóng góp) */
    const INFO_KINDS = ['unused_codes', 'code_no_order', 'offline_flag_ignored'];

    /** Mã này có làm đối soát hỏng (ok = false) không. */
    public static function is_problem($kind)
    {
        return !in_array((string) $kind, self::INFO_KINDS, true);
    }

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
                "SELECT o.order_id, o.code, o.ledger_sale_id, o.status, l.local_ledger_id, l.is_deleted, b.outbox_id
                   FROM {$orders} o
              LEFT JOIN {$p}local_ledger l ON l.local_ledger_id = o.ledger_sale_id
              LEFT JOIN {$outbox} b ON b.topic IN ('pos.order', 'pos.exchange') AND b.ref_id = o.order_id
                  WHERE o.business_date = %s", $date
            ), ARRAY_A);
            $counts['orders'] = count($rows);
            foreach ($rows as $r) {
                // [2026-12-25 Võ Hoàng] G8: đơn QR đã huỷ thì phiếu bán đã xoá (đảo) — không phải thiếu sổ (đóng góp)
                $cancelled = ($r['status'] ?? '') === 'cancelled';
                if (!$cancelled && (!$r['local_ledger_id'] || (int) $r['is_deleted'] === 1)) $add('missing_ledger', ['orderId' => $r['order_id'], 'code' => $r['code']]);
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
                // [2026-12-24 Võ Hoàng] chờ quá 24 giờ vì kỳ kế toán đã khoá → mã riêng, để kế toán biết phải mở lại kỳ (chốt 24/12) (đóng góp)
                // [2026-12-31 Võ Hoàng] hỏng vì kế toán trả 403 (thiếu quyền) → mã riêng outbox_forbidden (đóng góp)
                $kind = $b['status'] === 'dead' ? (strpos((string) $b['last_error'], 'FORBIDDEN: ') === 0 ? 'outbox_forbidden' : 'outbox_dead')
                    : (strpos((string) $b['last_error'], 'PERIOD_LOCKED: ') === 0 ? 'outbox_period_locked' : 'outbox_stale');
                $add($kind, ['outboxId' => (int) $b['outbox_id'], 'orderId' => $b['ref_id'], 'code' => $b['ref_code'], 'attempts' => (int) $b['attempts'], 'error' => (string) $b['last_error']]);
            }
        }
        // [2026-12-26 Võ Hoàng] G9a — đơn bán lúc mất mạng website nhận nhưng lệch: chờ quản lý xem (đóng góp)
        if ($has_orders) {
            foreach (self::offline_reviews($date) as $r) $add('offline_review', $r);
        }
        // [2026-12-27 Võ Hoàng] G9a — đơn gắn dấu bán mất mạng lúc máy vẫn gọi WP được: đã kiểm chặt (nhận nếu khớp, từ chối nếu lệch) (đóng góp)
        // [2026-12-31 Võ Hoàng] UAT 3.5: đơn vẫn được nhận (accepted) → offline_flag_ignored (báo tin); chỉ đơn bị từ chối mới là offline_flag_rejected (đóng góp)
        if (class_exists('TGS_POS_Local_Heartbeat')) {
            foreach (TGS_POS_Local_Heartbeat::flags($date) as $r) $add(($r['outcome'] ?? '') === 'accepted' ? 'offline_flag_ignored' : 'offline_flag_rejected', $r);
        }
        // [2026-12-31 Võ Hoàng] G6b — phiếu BH10 về shop bán quá tồn website: dòng chờ xem cầu nối ghi, còn chờ (không theo ngày) (đóng góp)
        foreach (self::stock_reviews() as $r) $add('bh10_oversold', $r);
        // [2026-12-24 Võ Hoàng] G6 — số kế toán ghi khác số WP (chốt 24/12 mục D) (đóng góp)
        foreach (self::code_mismatches() as $m) $add('code_mismatch', $m);
        // [2026-12-24 Võ Hoàng] G6 — đơn dự phòng còn ở sổ mà không có dòng hộp thư (chốt 24/12 ý 4) (đóng góp)
        // Chỉ shop đang `local`: shop `ketoan` thì máy bán tự gửi đơn dự phòng lên kế toán (D4), không qua hộp thư.
        if (TGS_POS_Local_Api::is_local()) {
            foreach (self::fallback_without_outbox() as $f) $add('fallback_missing_outbox', $f);
        }
        // [2026-12-25 Võ Hoàng] G7 — sổ hạn mức khuyến mãi tại chỗ: số WP khác số kế toán, vượt mức, đơn có khuyến mại mà chưa trừ hạn mức (đóng góp)
        if (TGS_POS_Local_Api::is_local() && class_exists('TGS_POS_Promo_Store')) {
            $rep = TGS_POS_Promo_Store::reconcile(TGS_POS_Local_Api::branch_code(), $has_orders ? self::promo_orders($date) : []);
            foreach ($rep as $kind => $rows) foreach ($rows as $row) $add($kind, $row);
        }
        // [2026-12-25 Võ Hoàng] G8 — đơn QR còn chờ tiền / xác nhận tay mà không khớp sao kê (chốt anh Hoàng 25/12 ý 2) (đóng góp)
        if (class_exists('TGS_POS_Local_Qr') && $has_orders) {
            foreach (TGS_POS_Local_Qr::reconcile($date) as $kind => $list) {
                foreach ($list as $row) $add($kind, $row);
            }
        }
        // [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn: còn chờ qua mốc cuối tháng / quý; nhà cung cấp từ chối vì ngày lập (chỉ báo) (đóng góp)
        if (class_exists('TGS_POS_Einvoice_Queue')) {
            foreach (TGS_POS_Einvoice_Queue::reconcile($date) as $kind => $list) {
                foreach ($list as $row) $add($kind, $row);
            }
        }
        // [2026-12-30 Võ Hoàng] G7 — số đã ghi cho id đơn mà đơn bị từ chối ở bước cuối (giao dịch ghi đơn huỷ) và máy không gửi lại: số bỏ trống (đóng góp)
        if ($has_orders && TGS_POS_Local_Api::has_table('code_uses')) {
            foreach ((array) $wpdb->get_results($wpdb->prepare(
                "SELECT u.code, u.order_id, u.device_id, u.used_at FROM " . TGS_POS_Local_Api::table('code_uses') . " u
              LEFT JOIN {$orders} o ON o.order_id = u.order_id
                  WHERE u.kind = 'sale' AND o.order_id IS NULL AND u.used_at >= %s AND u.used_at < %s ORDER BY u.code LIMIT %d",
                $date . ' 00:00:00', gmdate('Y-m-d', strtotime($date . ' +1 day')) . ' 00:00:00', self::LIST_MAX
            ), ARRAY_A) as $u) {
                $add('code_no_order', ['code' => (string) $u['code'], 'orderId' => (string) $u['order_id'], 'deviceId' => (string) $u['device_id'], 'usedAt' => (string) $u['used_at']]);
            }
        }
        $unused = class_exists('TGS_POS_Local_Sequence') && TGS_POS_Local_Api::has_table('code_ranges') ? TGS_POS_Local_Sequence::missing(5000) : [];
        $by = ['range_expired' => 0, 'reserved_unused' => 0];
        foreach ($unused as $u) $by[$u['reason']] = ($by[$u['reason']] ?? 0) + 1;
        $counts['unusedCodes'] = $by;
        foreach ($issues as $k => $list) $counts[$k] = count($list);
        $problems = array_diff_key($issues, array_fill_keys(self::INFO_KINDS, 1));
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

    /** G9a: đơn mất mạng của ngày bán đã nhận mà chờ quản lý xem — id, số, giờ bán trên máy, mã lý do. */
    public static function offline_reviews($date, $limit = self::LIST_MAX)
    {
        global $wpdb;
        $orders = TGS_POS_Local_Api::table('local_orders');
        if (!$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM ' . $orders . ' LIKE %s', 'review'))) return [];
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT order_id, code, offline_at, response FROM {$orders} WHERE business_date = %s AND review = 'pending_approval' ORDER BY offline_at LIMIT %d", $date, (int) $limit
        ), ARRAY_A);
        return array_map(static function ($r) {
            $resp = json_decode((string) $r['response'], true);
            $reasons = (array) ($resp['order']['offlineReview']['reasons'] ?? []);
            return ['orderId' => $r['order_id'], 'code' => $r['code'], 'offlineAt' => TGS_POS_Local_Api::iso_utc((string) $r['offline_at']),
                'reasons' => array_values(array_unique(array_map(static function ($x) { return (string) ($x['reason'] ?? ''); }, $reasons)))];
        }, $rows);
    }

    /** Bảng hàng chờ xem tồn ({prefix}tgs_pos_stock_review) do cầu nối tạo; '' nếu chưa có. */
    public static function review_table()
    {
        global $wpdb;
        $t = $wpdb->prefix . 'tgs_pos_stock_review';
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t ? $t : '';
    }

    /**
     * [2026-12-31 Võ Hoàng] G6b — dòng chờ xem phiếu BH10 bán quá tồn (cầu nối ghi) của phiếu chưa huỷ; $status pending | seen | '' (cả hai).
     * Chỉ đọc. @return list<array{reviewId:int, code:string, ledgerId:int, sku:string, productName:string, warehouse:string, sold:float,
     *   available:float, stockAfter:float, status:string, detectedAt:string, seenAt:?string, seenBy:int}> (đóng góp)
     */
    public static function stock_reviews($status = 'pending', $limit = self::LIST_MAX)
    {
        global $wpdb;
        $t = self::review_table();
        if ($t === '') return [];
        $p = $wpdb->prefix;
        $where = in_array($status, ['pending', 'seen'], true) ? $wpdb->prepare(' AND r.status = %s', $status) : '';
        $pt = $wpdb->base_prefix . 'global_product_name';
        $has_pt = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pt)) === $pt;
        $name_sql = $has_pt ? "(SELECT g.global_product_name FROM {$pt} g WHERE g.global_product_sku = r.sku AND (g.is_deleted = 0 OR g.is_deleted IS NULL) ORDER BY g.global_product_name_id LIMIT 1)" : "''";
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT r.review_id, r.doc_code, r.ledger_id, r.sku, r.warehouse, r.qty_sold, r.qty_available, r.stock_after, r.status, r.detected_at, r.seen_at, r.seen_by,
                    {$name_sql} AS product_name
               FROM {$t} r LEFT JOIN {$p}local_ledger l ON l.local_ledger_id = r.ledger_id
              WHERE r.kind = 'bh10_oversold' AND (r.ledger_id = 0 OR (l.local_ledger_id IS NOT NULL AND (l.is_deleted = 0 OR l.is_deleted IS NULL))){$where}
              ORDER BY r.review_id DESC LIMIT %d", max(1, (int) $limit)
        ), ARRAY_A);
        return array_map(static function ($r) {
            return ['reviewId' => (int) $r['review_id'], 'code' => (string) $r['doc_code'], 'ledgerId' => (int) $r['ledger_id'], 'sku' => (string) $r['sku'],
                'productName' => (string) ($r['product_name'] ?? ''), 'warehouse' => (string) $r['warehouse'], 'sold' => (float) $r['qty_sold'],
                'available' => (float) $r['qty_available'], 'stockAfter' => (float) $r['stock_after'], 'status' => (string) $r['status'],
                'detectedAt' => (string) $r['detected_at'], 'seenAt' => $r['seen_at'] ? (string) $r['seen_at'] : null, 'seenBy' => (int) ($r['seen_by'] ?? 0)];
        }, $rows);
    }

    /** Đánh dấu đã xem một dòng chờ xem (người, giờ). @return bool đổi được (dòng có và đang chờ) */
    public static function mark_review_seen($id, $user_id)
    {
        global $wpdb;
        $t = self::review_table();
        if ($t === '' || (int) $id <= 0) return false;
        return (int) $wpdb->query($wpdb->prepare("UPDATE {$t} SET status = 'seen', seen_at = %s, seen_by = %d WHERE review_id = %d AND status = 'pending'",
            current_time('mysql'), (int) $user_id, (int) $id)) === 1;
    }

    /** G7: đơn gốc WP trong ngày có dòng khuyến mại theo chương trình (id đơn → dòng) — đối soát trừ hạn mức. */
    private static function promo_orders($date)
    {
        global $wpdb;
        $out = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT order_id, code, response FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE business_date = %s AND status <> \'cancelled\'', $date), ARRAY_A) as $r) { // G8: đơn huỷ đã trả lượt
            $resp = json_decode((string) $r['response'], true);
            $lines = array_values(array_filter(array_merge((array) ($resp['order']['lines'] ?? []), (array) ($resp['order']['zBill']['lines'] ?? [])), static function ($l) { // G7: + dòng bill Z
                return is_array($l) && !empty($l['policyRef']['key']) && (!empty($l['isGift']) || (float) ($l['promoDiscount'] ?? 0) > 0);
            }));
            if ($lines) $out[(string) $r['order_id']] = ['code' => (string) $r['code'], 'lines' => $lines];
        }
        return $out;
    }

    /**
     * Đơn dự phòng (bảng trạng thái entity fallback_order, phiếu bán chưa xoá) không có dòng hộp thư đi pos.order. Chỉ đọc.
     * @return array<int, array{orderId:string, code:string, ledgerId:int, total:float, createdAt:string}>
     */
    public static function fallback_without_outbox($limit = self::LIST_MAX)
    {
        global $wpdb;
        $p = $wpdb->prefix;
        $state = $p . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $state)) !== $state) return [];
        $join = TGS_POS_Local_Api::has_table('outbox')
            ? 'LEFT JOIN ' . TGS_POS_Local_Api::table('outbox') . " b ON b.topic = 'pos.order' AND b.ref_id = s.pg_id" : '';
        $miss = $join ? ' AND b.outbox_id IS NULL' : '';
        // Chỉ đơn dự phòng ghi từ lúc shop sang `local` (nhật ký đổi nguồn): đơn dự phòng thời `ketoan` máy đã tự phát lại lên kế toán.
        // Nhật ký không còn dòng của shop (đã quá LOG_KEEP) → quét hết (thà gắn cờ thừa để người xem còn hơn sót đơn).
        $since = self::local_since((int) get_current_blog_id());
        $from = $since !== '' ? $wpdb->prepare(' AND l.created_at >= %s', $since) : '';
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT s.pg_id, l.local_ledger_id, l.local_ledger_code, l.local_ledger_total_amount, l.created_at
               FROM {$state} s JOIN {$p}local_ledger l ON l.local_ledger_id = s.ledger_id {$join}
              WHERE s.entity = 'fallback_order' AND s.role = 'sale' AND (l.is_deleted = 0 OR l.is_deleted IS NULL){$miss}{$from}
              ORDER BY l.local_ledger_id LIMIT %d", max(1, (int) $limit)
        ), ARRAY_A);
        return array_map(static function ($r) {
            return ['orderId' => (string) $r['pg_id'], 'code' => (string) $r['local_ledger_code'], 'ledgerId' => (int) $r['local_ledger_id'],
                'total' => (float) $r['local_ledger_total_amount'], 'createdAt' => (string) $r['created_at']];
        }, $rows);
    }

    /** Số kế toán ghi trên biên nhận (receipt) — các khuôn đường gửi có thể trả; '' = biên nhận không nói. Hàm thuần. */
    public static function receipt_code($receipt)
    {
        if (!is_array($receipt)) return '';
        foreach ([['code'], ['orderCode'], ['order', 'code'], ['data', 'order', 'code']] as $path) {
            $v = $receipt;
            foreach ($path as $k) $v = is_array($v) && array_key_exists($k, $v) ? $v[$k] : null;
            if (is_scalar($v) && (string) $v !== '') return (string) $v;
        }
        return '';
    }

    /**
     * Dòng hộp thư đã gửi mà kế toán ghi số khác số WP (chốt 24/12 mục D): biên nhận `codeMatch === false`, hoặc số trên biên nhận ≠ số WP
     * (ref_code, tức reservedCode của nháp). Quét mọi ngày (biên nhận về muộn được). Chỉ đọc.
     * @return list<array{outboxId:int, orderId:string, code:string, ketoanCode:string, codeMatch:bool|null}>
     */
    public static function code_mismatches($limit = self::LIST_MAX)
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('outbox')) return [];
        $out = [];
        $rows = (array) $wpdb->get_results(
            'SELECT outbox_id, ref_id, ref_code, receipt FROM ' . TGS_POS_Local_Api::table('outbox')
            . " WHERE topic = 'pos.order' AND status = 'sent' AND receipt IS NOT NULL AND receipt <> '' ORDER BY outbox_id", ARRAY_A
        );
        foreach ($rows as $r) {
            $rc = json_decode((string) $r['receipt'], true);
            if (!is_array($rc)) continue;
            $match = array_key_exists('codeMatch', $rc) ? (bool) $rc['codeMatch'] : null;
            $kt = self::receipt_code($rc);
            $wp = (string) $r['ref_code'];
            if ($match === false || ($kt !== '' && $wp !== '' && strtoupper($kt) !== strtoupper($wp))) {
                $out[] = ['outboxId' => (int) $r['outbox_id'], 'orderId' => (string) $r['ref_id'], 'code' => $wp, 'ketoanCode' => $kt, 'codeMatch' => $match];
                if (count($out) >= $limit) break;
            }
        }
        return $out;
    }

    /** Lúc shop sang nguồn `local` lần gần nhất (giờ site, theo nhật ký TGS_POS_Source_Mode); '' = không thấy trong nhật ký. */
    public static function local_since($blog_id)
    {
        if (!class_exists('TGS_POS_Source_Mode')) return '';
        foreach (TGS_POS_Source_Mode::log() as $e) {
            if ((int) ($e['blog'] ?? 0) === (int) $blog_id && ($e['to'] ?? '') === TGS_POS_Source_Mode::LOCAL) return (string) ($e['at'] ?? '');
        }
        return '';
    }

    /**
     * Đánh dấu các đơn dự phòng chưa có dòng hộp thư (shop `local`): một dòng pos.order trạng thái dead + FALLBACK_NO_PAYLOAD mỗi đơn.
     * INSERT IGNORE trên khoá (topic, ref_id): chạy lại không thêm dòng. @return int số dòng mới
     */
    public static function flag_fallbacks(array $list)
    {
        global $wpdb;
        if (!$list) return 0;
        TGS_POS_Local_Api::ensure_schema();
        $t = TGS_POS_Local_Api::table('outbox');
        $now = gmdate('Y-m-d H:i:s');
        $n = 0;
        foreach ($list as $f) {
            $payload = (string) wp_json_encode(['draft' => null, 'origin' => 'fallback', 'needsReview' => true, 'orderId' => $f['orderId'], 'code' => $f['code'],
                'ledgerIds' => ['sale' => $f['ledgerId']], 'total' => $f['total'], 'ledgerCreatedAt' => $f['createdAt']]);
            $n += (int) $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$t} (topic, ref_id, ref_code, payload, status, attempts, next_at, created_at, last_error) VALUES (%s, %s, %s, %s, 'dead', 0, %s, %s, %s)",
                'pos.order', $f['orderId'], $f['code'], $payload, $now, $now,
                TGS_POS_Local_Outbox::FALLBACK_NO_PAYLOAD . ': đơn dự phòng ở sổ chưa có dòng hộp thư đi, sổ không giữ thân đơn — đối chiếu tay hoặc để máy bán gửi lại đơn dự phòng'
            ));
        }
        return $n;
    }

    public static function run($date)
    {
        // G6b: cầu nối quét phiếu BH10 kế toán lập cho shop (repo open-ketoan-bridge gắn vào đây). [2026-12-31 Võ Hoàng] quét TRƯỚC khi
        // kiểm để phiếu BH10 quá tồn vừa kéo về có ngay trong báo cáo đêm nay (bh10_oversold) (đóng góp)
        do_action('tgs_pos_local_reconcile_bh10_sweep', get_current_blog_id(), $date);
        $report = self::check($date);
        // Sửa (chỉ shop `local` — shop `ketoan` thì máy bán tự gửi đơn dự phòng lên kế toán như cũ): đánh dấu vào hộp thư.
        $fb = $report['issues']['fallback_missing_outbox'] ?? [];
        $report['repaired'] = ['fallbackFlagged' => $fb && class_exists('TGS_POS_Local_Outbox') ? self::flag_fallbacks($fb) : 0];
        $log = get_option(self::OPTION, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, $report);
        update_option(self::OPTION, array_slice($log, 0, self::KEEP), false);
        if (!$report['ok']) error_log('[tgs_pos_local_reconcile] shop ' . get_current_blog_id() . ' ' . $date . ': ' . wp_json_encode(array_map('count', $report['issues'])));
        do_action('tgs_pos_local_reconcile_done', $report, get_current_blog_id());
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
        // [2026-12-31 Võ Hoàng] G6b — hàng chờ xem phiếu BH10 bán quá tồn: xem + đánh dấu đã xem (quản trị shop / mạng) (đóng góp)
        register_rest_route(TGS_POS_Local_Api::NS, '/local-reconcile/reviews', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_reviews'], 'permission_callback' => $perm,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/local-reconcile/reviews/(?P<id>\d+)/seen', [
            'methods' => 'POST', 'callback' => [__CLASS__, 'rest_review_seen'], 'permission_callback' => $perm,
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
    public static function rest_reviews($req)
    {
        $status = (string) $req->get_param('status');
        $status = in_array($status, ['pending', 'seen', 'all'], true) ? $status : 'pending';
        return TGS_POS_Local_Api::ok(['items' => self::stock_reviews($status === 'all' ? '' : $status), 'available' => self::review_table() !== '']);
    }

    /** @param WP_REST_Request $req */
    public static function rest_review_seen($req)
    {
        return self::mark_review_seen((int) $req['id'], get_current_user_id())
            ? TGS_POS_Local_Api::ok(['id' => (int) $req['id'], 'status' => 'seen'])
            : TGS_POS_Local_Api::fail('POS_REVIEW_NOT_FOUND', 'Không có dòng chờ xem với mã này (hoặc đã xem).', 404);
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
