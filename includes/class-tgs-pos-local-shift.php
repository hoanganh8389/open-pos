<?php
// [2026-12-24 Võ Hoàng] G5 — ca bán ở WP cho shop nguồn `local`: mở ca, ca đang mở, chốt ca (chốt anh Hoàng 24/12 ý 5) (đóng góp)
/**
 * CA BÁN CỦA SHOP NGUỒN `local` (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.3; chốt 24/12 ý 5: shop `local` chốt ca ở WP).
 *
 *   GET  /wp-json/tgs-pos/v1/pos/shifts/current   ca đang mở + số liệu tới lúc này (ShiftSummary); không có ca → 404 SHIFT_NOT_FOUND
 *   POST /wp-json/tgs-pos/v1/pos/shifts/open      { openingCash }                    → 201 ShiftRef; đã có ca mở → 409 SHIFT_ALREADY_OPEN
 *   POST /wp-json/tgs-pos/v1/pos/shifts/close     { shiftId, countedCash, force?, note? } → ShiftReport
 *
 * Cùng đường dẫn / khuôn với module pos của kế toán. Một ca mở / shop (khoá duy nhất open_slot). Số liệu ca đọc từ đơn gốc WP
 * (tgs_pos_local_orders) — trước G8 chỉ tiền mặt, chưa có hoàn hàng ở `local` nên returnCount / cashRefunds = 0.
 * Đổi nguồn chứng từ của shop (TGS_POS_Source_Mode::set) bị từ chối khi has_open() — chốt 24/12 ý 5.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Shift
{
    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $perm = ['TGS_POS_Local_Api', 'can_sell'];
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/shifts/current', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_current'], 'permission_callback' => $perm,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/shifts/open', [
            'methods' => 'POST', 'callback' => [__CLASS__, 'rest_open'], 'permission_callback' => $perm,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/shifts/close', [
            'methods' => 'POST', 'callback' => [__CLASS__, 'rest_close'], 'permission_callback' => $perm,
        ]);
    }

    /** Ca đang mở của blog đang đứng (mảng dòng) hoặc null. Không dựng bảng. */
    public static function current()
    {
        global $wpdb;
        if (!TGS_POS_Local_Api::has_table('shifts')) return null;
        $row = $wpdb->get_row("SELECT * FROM " . TGS_POS_Local_Api::table('shifts') . " WHERE open_slot = 1 LIMIT 1", ARRAY_A);
        return $row ?: null;
    }

    /** Shop có ca WP đang mở (dùng khi đổi nguồn chứng từ). */
    public static function has_open($blog_id = null)
    {
        $switched = $blog_id && is_multisite() && (int) $blog_id !== (int) get_current_blog_id();
        if ($switched) switch_to_blog((int) $blog_id);
        $open = self::current() !== null;
        if ($switched) restore_current_blog();
        return $open;
    }

    /** ShiftRef của ca đang mở (bootstrap.openShift) hoặc null. */
    public static function ref(array $row = null)
    {
        $row = $row ?? self::current();
        return $row ? ['id' => (string) $row['shift_id'], 'openedAt' => TGS_POS_Local_Api::iso_utc($row['opened_at'])] : null;
    }

    /** Hình thức tiền mặt của shop (mã + tên) — byPayment, phiếu thu. */
    public static function cash_method()
    {
        if (class_exists('TGS_POS_Doc_Lap_Rest')) {
            foreach ((array) TGS_POS_Doc_Lap_Rest::payment_methods() as $m) {
                if (($m['kind'] ?? '') === 'cash') return ['code' => (string) $m['code'], 'name' => (string) $m['name']];
            }
        }
        return ['code' => 'TM', 'name' => 'Tiền mặt'];
    }

    /** ShiftSummary của một ca (dòng bảng). */
    public static function summary(array $row)
    {
        global $wpdb;
        $o = TGS_POS_Local_Api::table('local_orders');
        // [2026-12-25 Võ Hoàng] G8: bỏ đơn QR đã huỷ; tiền theo từng hình thức (cột payments); đơn QR còn chờ tiền chặn chốt ca như kế toán (đóng góp)
        $agg = TGS_POS_Local_Api::has_table('local_orders')
            ? $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total, COALESCE(SUM(cash_in), 0) AS cash FROM {$o} WHERE shift_id = %s AND status <> 'cancelled'", $row['shift_id']), ARRAY_A)
            : ['n' => 0, 'total' => 0, 'cash' => 0];
        $cash = (int) $agg['cash'];
        $m = self::cash_method();
        $by = [];
        $blockers = [];
        $debt = 0;
        $debt_n = 0;
        if (TGS_POS_Local_Api::has_table('local_orders')) {
            $off = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM ' . $o . ' LIKE %s', 'offset_in')) ? 'offset_in' : '0 AS offset_in';
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT code, status, total, payments, cash_in, {$off} FROM {$o} WHERE shift_id = %s AND status <> 'cancelled'", $row['shift_id']), ARRAY_A) as $r) {
                if ($r['status'] === 'awaiting_payment') $blockers[] = ['kind' => 'awaiting_payment', 'ref' => (string) $r['code'], 'message' => 'Đơn ' . $r['code'] . ' còn chờ trả tiền'];
                $pay = $r['payments'] === null ? [$m['code'] => (int) $r['cash_in']] : json_decode((string) $r['payments'], true); // đơn ghi trước G8: chỉ tiền mặt
                foreach (is_array($pay) ? $pay : [] as $code => $amt) $by[(string) $code] = ($by[(string) $code] ?? 0) + (int) $amt;
                // G8: đơn đã xong mà tiền thu < tổng = phần ghi nợ (công tắc BH17 sellOnCredit).
                // G8: phần đối trừ của đơn đổi hàng (offset_in) không phải nợ.
                $left = $r['status'] === 'completed' && is_array($pay) ? (int) $r['total'] - (int) array_sum(array_map('intval', $pay)) - (int) $r['offset_in'] : 0;
                if ($left > 0) { $debt += $left; $debt_n++; }
            }
        }
        $names = class_exists('TGS_POS_Local_Orders') ? TGS_POS_Local_Orders::payment_names($m) : [$m['code'] => $m['name']];
        $by_payment = [];
        foreach ($by as $code => $amt) {
            if ($amt > 0) $by_payment[] = ['method' => (string) $code, 'name' => (string) ($names[$code] ?? $code), 'amount' => (int) $amt];
        }
        // [2026-12-25 Võ Hoàng] G8 — phiếu trả gốc WP trong ca: số phiếu, tiền mặt hoàn khách (trừ vào tiền mặt phải có, như kế toán) (đóng góp)
        $ret = TGS_POS_Local_Api::has_table('local_returns')
            ? $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(refund_cash), 0) AS cash FROM ' . TGS_POS_Local_Api::table('local_returns') . ' WHERE shift_id = %s', $row['shift_id']), ARRAY_A)
            : ['n' => 0, 'cash' => 0];
        $refunds = (int) $ret['cash'];
        $opening = (int) $row['opening_cash'];
        return [
            'id' => (string) $row['shift_id'],
            'openedAt' => TGS_POS_Local_Api::iso_utc($row['opened_at']),
            'cashier' => (string) $row['cashier'],
            'openingCash' => $opening,
            'orderCount' => (int) $agg['n'],
            'total' => (int) $agg['total'],
            'byPayment' => $by_payment,
            'cashSales' => $cash,
            'returnCount' => (int) $ret['n'],
            'cashRefunds' => $refunds,
            'expectedCash' => $opening + $cash - $refunds,
            'debtSales' => $debt,
            'debtOrderCount' => $debt_n,
            'debtCollected' => [],
            'cashDebtCollected' => 0,
            'shipCollected' => 0,
            'blockers' => $blockers,
        ];
    }

    /** Số tiền VND nguyên ≥ 0 hoặc null. */
    private static function vnd($v)
    {
        return is_int($v) && $v >= 0 ? $v : (is_float($v) && $v >= 0 && floor($v) === $v ? (int) $v : null);
    }

    /** @param WP_REST_Request $req */
    public static function rest_current($req)
    {
        $row = self::current();
        if (!$row) return TGS_POS_Local_Api::fail('SHIFT_NOT_FOUND', 'Chưa mở ca.', 404);
        return TGS_POS_Local_Api::ok(self::summary($row));
    }

    /** @param WP_REST_Request $req */
    public static function rest_open($req)
    {
        global $wpdb;
        $body = TGS_POS_Local_Api::body($req) ?? [];
        $cash = self::vnd($body['openingCash'] ?? null);
        if ($cash === null) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Tiền đầu ca phải là số đồng ≥ 0.', 422, ['field' => 'openingCash']);
        TGS_POS_Local_Api::ensure_schema();
        $u = wp_get_current_user();
        $now = gmdate('Y-m-d H:i:s');
        $id = 'ca-' . wp_generate_uuid4();
        $wpdb->suppress_errors(true);
        $ok = $wpdb->insert(TGS_POS_Local_Api::table('shifts'), [
            'shift_id' => $id, 'status' => 'open', 'open_slot' => 1, 'user_id' => (int) $u->ID, 'cashier' => (string) $u->display_name,
            'business_date' => TGS_POS_Local_Api::today(), 'opened_at' => $now, 'opening_cash' => $cash,
        ]);
        $wpdb->suppress_errors(false);
        if (!$ok) {
            $open = self::current();
            if ($open) return TGS_POS_Local_Api::fail('SHIFT_ALREADY_OPEN', 'Đã có ca đang mở (' . $open['cashier'] . ').', 409, ['shift' => self::ref($open)]);
            return TGS_POS_Local_Api::fail('POS_SHIFT_DB', 'Không ghi được ca.', 500);
        }
        do_action('tgs_pos_local_shift_opened', $id, (int) $u->ID);
        return TGS_POS_Local_Api::ok(['id' => $id, 'openedAt' => TGS_POS_Local_Api::iso_utc($now)], 201);
    }

    /** @param WP_REST_Request $req */
    public static function rest_close($req)
    {
        global $wpdb;
        $body = TGS_POS_Local_Api::body($req) ?? [];
        $counted = self::vnd($body['countedCash'] ?? null);
        if ($counted === null) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Tiền đếm được phải là số đồng ≥ 0.', 422, ['field' => 'countedCash']);
        $row = self::current();
        if (!$row) return TGS_POS_Local_Api::fail('SHIFT_NOT_FOUND', 'Không có ca đang mở.', 404);
        if ((string) ($body['shiftId'] ?? '') !== (string) $row['shift_id']) {
            return TGS_POS_Local_Api::fail('SHIFT_MISMATCH', 'Ca gửi lên không phải ca đang mở.', 409, ['shift' => self::ref($row)]);
        }
        $force = !empty($body['force']);
        $note = sanitize_textarea_field((string) ($body['note'] ?? ''));
        $sum = self::summary($row);
        if ($sum['blockers'] && (!$force || $note === '')) {
            return TGS_POS_Local_Api::fail('SHIFT_BLOCKED', 'Còn việc chưa xong trong ca — chốt bằng force kèm lý do.', 409, ['blockers' => $sum['blockers']]);
        }
        $now = gmdate('Y-m-d H:i:s');
        $report = $sum + ['closedAt' => TGS_POS_Local_Api::iso_utc($now), 'countedCash' => $counted, 'difference' => $counted - $sum['expectedCash'], 'forced' => $force];
        if ($note !== '') $report['note'] = $note;
        $n = $wpdb->update(TGS_POS_Local_Api::table('shifts'), [
            'status' => 'closed', 'open_slot' => null, 'closed_at' => $now, 'closed_by' => get_current_user_id(), 'counted_cash' => $counted,
            'expected_cash' => $sum['expectedCash'], 'forced' => $force ? 1 : 0, 'note' => $note, 'report' => wp_json_encode($report),
        ], ['shift_id' => $row['shift_id'], 'open_slot' => 1]);
        if ($n !== 1) return TGS_POS_Local_Api::fail('SHIFT_NOT_FOUND', 'Ca vừa được chốt ở máy khác.', 409);
        do_action('tgs_pos_local_shift_closed', (string) $row['shift_id'], $report);
        return TGS_POS_Local_Api::ok($report);
    }
}

TGS_POS_Local_Shift::init();
