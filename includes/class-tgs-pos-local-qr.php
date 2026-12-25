<?php
// [2026-12-25 Võ Hoàng] G8 — đơn QR chờ tiền ở shop nguồn `local`: WP tự xác nhận khi khớp sao kê, xác nhận tay như hôm nay, huỷ, tạo mã mới (đóng góp)
/**
 * ĐƠN QR CHỜ TIỀN CỦA SHOP NGUỒN `local` (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G8, chốt anh Hoàng 25/12 ý 2).
 *
 * Đơn có phần QR (trả hết bằng QR hoặc phần QR trong chia tiền — TGS_POS_Local_Orders, luật TGS_POS_Order_Rules qrMethods) ghi ở WP với
 * trạng thái awaiting_payment: sổ có phiếu bán + phiếu xuất + phiếu thu của phần đã thu ngay; phần QR chưa có phiếu thu (như kế toán
 * NT-BH-057). Các đường cùng hợp đồng module pos của kế toán (máy bán gọi y như shop `ketoan`, api/client.ts localRoute):
 *
 *   POST /tgs-pos/v1/pos/orders/<id>/qr/confirm  { source: bank | manual, amount, paymentRef?, paidAt?, note? }
 *        như kế toán pos.order.qr-confirm: đơn đã hoàn tất → trả đơn; đã huỷ → 409 ORDER_CANCELLED; tiền khác phần QR → 422
 *        PAYMENT_MISMATCH; bấm tay sau ngày bán → 409 QR_EXPIRED (ngân hàng báo có vẫn nhận). Nguồn `bank`: WP TỰ kiểm cổng QR của
 *        mình đã thấy tiền về (TTCK + sao kê VietinBank, TGS_POS_Qr_Gateway) — chưa thấy → 409 QR_NOT_PAID (máy không tự khai "đã về").
 *        Nguồn `manual`: giữ ĐÚNG như hôm nay (chốt 25/12): người dùng máy bán của shop, trong ngày bán, ghi người bấm / giờ / ghi chú.
 *   POST /tgs-pos/v1/pos/orders/<id>/qr/renew    như pos.order.qr-renew: dời hạn 5 phút, chỉ trong ngày bán.
 *   POST /tgs-pos/v1/pos/orders/<id>/cancel      như pos.order.cancel: đơn chờ → huỷ (sổ xoá phiếu, nhả tồn); đã hoàn tất → 409
 *        CANCEL_COMPLETED.
 *
 * WP TỰ XÁC NHẬN: cổng QR (TGS_POS_Qr_Gateway::status) thấy sao kê khớp mã + tiền → bộ lọc `tgs_pos_qr_notify_pre` → lớp này xác nhận
 * đơn (nguồn bank) ngay ở WP, không cần máy bán hay kế toán. Máy bán đã đóng thì việc canh `tgs_pos_local_qr_watch` (5 phút) hỏi cổng
 * cho các đơn còn chờ trong 2 ngày.
 *
 * Xác nhận / huỷ ghi sổ (bản sao phiên bản sau của đơn) + dòng hộp thư CÙNG giao dịch: `pos.qr` (thân như máy gửi kế toán) / `pos.cancel`.
 * Cầu nối gửi sau khi dòng `pos.order` của đơn đã tới kế toán. Đối soát đêm (TGS_POS_Local_Reconcile) báo: đơn QR còn chờ tiền
 * (qr_waiting), đơn xác nhận tay chưa đối chiếu sao kê (qr_manual).
 *
 * P-0: không gọi kế toán / cầu nối. I-0 (ngoại lệ G5–G10): chỉ shop `local` (TGS_POS_Local_Api::can_sell).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Qr
{
    const TOPIC_CONFIRM = 'pos.qr';
    const TOPIC_CANCEL = 'pos.cancel';
    const HOOK = 'tgs_pos_local_qr_watch';
    const WATCH_DAYS = 2;
    const ID = '(?P<id>[0-9a-fA-F-]{8,64})';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_filter('tgs_pos_qr_notify_pre', [__CLASS__, 'notify_pre'], 5, 2);
        add_filter('cron_schedules', [__CLASS__, 'schedules']);
        add_action(self::HOOK, [__CLASS__, 'watch']);
        add_action('init', [__CLASS__, 'schedule']);
    }

    public static function routes()
    {
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/orders/' . self::ID . '/qr/confirm', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_confirm'],
            'permission_callback' => ['TGS_POS_Local_Api', 'can_sell'],
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/orders/' . self::ID . '/qr/renew', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_renew'],
            'permission_callback' => ['TGS_POS_Local_Api', 'can_sell'],
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/orders/' . self::ID . '/cancel', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_cancel'],
            'permission_callback' => ['TGS_POS_Local_Api', 'can_sell'],
        ]);
    }

    public static function schedules($s)
    {
        $s['tgs_pos_5min'] = ['interval' => 300, 'display' => 'Mỗi 5 phút (POS)'];
        return $s;
    }

    /** Hẹn việc canh chỉ cho shop `local` (shop `ketoan` không có đơn QR ở WP). */
    public static function schedule()
    {
        if (!class_exists('TGS_POS_Local_Api') || !TGS_POS_Local_Api::is_local()) return;
        if (!wp_next_scheduled(self::HOOK)) wp_schedule_event(time() + 300, 'tgs_pos_5min', self::HOOK);
    }

    /* ------------------------------------------------------------------ */
    /* REST                                                               */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $req */
    public static function rest_confirm($req)
    {
        $b = TGS_POS_Local_Api::body($req);
        $source = (string) ($b['source'] ?? '');
        if (!in_array($source, ['bank', 'manual'], true)) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Nguồn xác nhận phải là bank hoặc manual.', 400, ['field' => 'source']);
        if (!isset($b['amount']) || !is_numeric($b['amount']) || $b['amount'] < 0) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Thiếu số tiền.', 400, ['field' => 'amount']);
        $u = wp_get_current_user();
        return self::confirm((string) $req['id'], $source, $b['amount'] + 0, [
            'paymentRef' => mb_substr(trim((string) ($b['paymentRef'] ?? '')), 0, 100),
            'paidAt' => mb_substr(trim((string) ($b['paidAt'] ?? '')), 0, 40),
            'note' => mb_substr(trim(sanitize_textarea_field((string) ($b['note'] ?? ''))), 0, 500),
            'by' => (string) ($u->display_name ?: $u->user_login),
        ]);
    }

    /** @param WP_REST_Request $req */
    public static function rest_renew($req)
    {
        return self::locked((string) $req['id'], static function ($row, $order) {
            if ($order['status'] === 'completed') return TGS_POS_Local_Api::ok($order);
            if ($order['status'] === 'cancelled') return self::cancelled($order);
            if ((string) $row['business_date'] !== self::today()) {
                return TGS_POS_Local_Api::fail('QR_EXPIRED', sprintf('Đơn %s bán ngày %s — không tạo mã mới sau ngày bán, huỷ đơn và bán lại', $order['code'], $row['business_date']), 409, ['reason' => 'POS_QR_EXPIRED', 'businessDate' => (string) $row['business_date']]);
            }
            $order['qr']['status'] = 'waiting';
            $order['qr']['expiresAt'] = gmdate('Y-m-d\TH:i:s\Z', time() + TGS_POS_Local_Orders::QR_HOLD);
            global $wpdb;
            $wpdb->update(TGS_POS_Local_Api::table('local_orders'), ['response' => self::response_with($row, $order)], ['order_id' => $row['order_id']]);
            return TGS_POS_Local_Api::ok($order);
        });
    }

    /** @param WP_REST_Request $req */
    public static function rest_cancel($req)
    {
        $b = TGS_POS_Local_Api::body($req);
        $reason = mb_substr(trim(sanitize_textarea_field((string) ($b['reason'] ?? ''))), 0, 500);
        return self::cancel((string) $req['id'], $reason !== '' ? $reason : 'Huỷ đơn chờ thanh toán từ máy bán');
    }

    /* ------------------------------------------------------------------ */
    /* Nghiệp vụ                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Xác nhận đơn QR đã nhận tiền. @param array $meta {paymentRef, paidAt, note, by}
     * @return WP_REST_Response
     */
    public static function confirm($id, $source, $amount, array $meta)
    {
        return self::locked($id, static function ($row, $order) use ($source, $amount, $meta) {
            if ($order['status'] === 'completed') return TGS_POS_Local_Api::ok($order);
            if ($order['status'] === 'cancelled') return self::cancelled($order, 'tiền về thì kế toán hoàn tay');
            $qr = (array) ($order['qr'] ?? []);
            if (!$qr || (float) $amount !== (float) ($qr['amount'] ?? -1)) {
                return TGS_POS_Local_Api::fail('PAYMENT_MISMATCH', sprintf('Số tiền %s khác phần QR của đơn (%s)', $amount, (int) ($qr['amount'] ?? 0)), 422,
                    ['reason' => 'POS_PAYMENT_MISMATCH', 'expected' => (int) ($qr['amount'] ?? 0), 'amount' => $amount]);
            }
            if ($source === 'manual' && (string) $row['business_date'] !== self::today()) {
                return TGS_POS_Local_Api::fail('QR_EXPIRED', sprintf('Đơn %s bán ngày %s — không xác nhận tay sau ngày bán', $order['code'], $row['business_date']), 409,
                    ['reason' => 'POS_QR_EXPIRED', 'businessDate' => (string) $row['business_date']]);
            }
            if ($source === 'bank' && !self::bank_paid((string) $row['order_id'], (int) $qr['amount'])) {
                return TGS_POS_Local_Api::fail('QR_NOT_PAID', 'Chưa thấy tiền về ở sao kê ngân hàng của cửa hàng — chờ ngân hàng báo có, hoặc thu ngân xác nhận tay.', 409, ['reason' => 'POS_QR_NOT_PAID']);
            }
            $at = gmdate('Y-m-d\TH:i:s\Z');
            $paid_at = $meta['paidAt'] !== '' && strtotime($meta['paidAt']) ? gmdate('Y-m-d\TH:i:s\Z', strtotime($meta['paidAt'])) : $at;
            $order['status'] = 'completed';
            $order['qr'] = array_merge($qr, ['status' => 'paid', 'paidAt' => $paid_at, 'source' => $source], $meta['paymentRef'] !== '' ? ['paymentRef' => $meta['paymentRef']] : [],
                $source === 'manual' ? ['manual' => array_merge(['by' => $meta['by'], 'at' => $at], $meta['note'] !== '' ? ['note' => $meta['note']] : [])] : []);
            $cash = TGS_POS_Local_Shift::cash_method();
            $received = TGS_POS_Local_Orders::received($order, $cash['code'], true);
            $payload = array_filter(['orderId' => (string) $row['order_id'], 'code' => (string) $order['code'], 'source' => $source, 'amount' => (int) $qr['amount'],
                'paymentRef' => $meta['paymentRef'], 'paidAt' => $paid_at, 'note' => $meta['note']], static function ($v) { return $v !== ''; });
            $set = ['status' => 'completed', 'payments' => (string) wp_json_encode($received), 'cash_in' => (int) ($received[$cash['code']] ?? 0)];
            $r = self::rewrite($row, $order, false, $set, self::TOPIC_CONFIRM, $payload);
            if ($r !== true) return $r;
            do_action('tgs_pos_local_order_paid', $order);
            return TGS_POS_Local_Api::ok($order);
        });
    }

    /** Huỷ đơn chờ thanh toán. @return WP_REST_Response */
    public static function cancel($id, $reason)
    {
        return self::locked($id, static function ($row, $order) use ($reason) {
            if ($order['status'] === 'cancelled') return TGS_POS_Local_Api::ok($order);
            if ($order['status'] === 'completed') {
                return TGS_POS_Local_Api::fail('CANCEL_COMPLETED', 'Đơn đã thu tiền xong không huỷ được — khách trả hàng thì lập phiếu trả hàng', 409, ['reason' => 'POS_CANCEL_COMPLETED', 'code' => (string) $order['code']]);
            }
            $order['status'] = 'cancelled';
            $set = ['status' => 'cancelled', 'payments' => '{}', 'cash_in' => 0];
            $r = self::rewrite($row, $order, true, $set, self::TOPIC_CANCEL, ['orderId' => (string) $row['order_id'], 'code' => (string) $order['code'], 'reason' => $reason]);
            if ($r !== true) return $r;
            do_action('tgs_pos_local_order_cancelled', $order, $reason);
            return TGS_POS_Local_Api::ok($order);
        });
    }

    /**
     * Ghi lại đơn vào sổ (phiên bản kế tiếp: xác nhận → thêm phiếu thu QR; huỷ → xoá phiếu) + cập nhật dòng đơn + dòng hộp thư, MỘT giao
     * dịch (TGS_POS_Ledger_Mirror::apply on_write). @return true|WP_REST_Response
     */
    private static function rewrite(array $row, array $order, $deleted, array $set, $topic, array $payload)
    {
        global $wpdb;
        $cash = TGS_POS_Local_Shift::cash_method();
        $doc = TGS_POS_Order_Mapper::to_mirror($order, [
            'blog_id' => get_current_blog_id(),
            'user_id' => (int) $row['user_id'],
            'sale_source_name' => (string) ($order['saleSourceName'] ?? ''),
            'payment_names' => TGS_POS_Local_Orders::payment_names($cash),
            'entity' => 'local_order',
            'allow_awaiting' => true,
            'version' => self::mirror_version((string) $row['order_id']) + 1,
        ]);
        if (is_wp_error($doc)) return TGS_POS_Local_Api::fail($doc->get_error_code(), $doc->get_error_message(), 422);
        if ($deleted) $doc['deleted'] = true;
        $now = gmdate('Y-m-d H:i:s');
        $set['response'] = self::response_with($row, $order);
        $doc['on_write'] = static function () use ($wpdb, $row, $set, $topic, $payload, $now, $order) {
            if ($wpdb->update(TGS_POS_Local_Api::table('local_orders'), $set, ['order_id' => $row['order_id']]) === false) {
                return new WP_Error('POS_LOCAL_ORDER_DB', 'Không ghi được đơn: ' . $wpdb->last_error, ['status' => 500]);
            }
            $ok = $wpdb->insert(TGS_POS_Local_Api::table('outbox'), ['topic' => $topic, 'ref_id' => (string) $row['order_id'], 'ref_code' => (string) $order['code'],
                'payload' => (string) wp_json_encode($payload, JSON_UNESCAPED_UNICODE), 'status' => 'pending', 'attempts' => 0, 'next_at' => $now, 'created_at' => $now]);
            if (!$ok) return new WP_Error('POS_OUTBOX_DB', 'Không ghi được hộp thư đi: ' . $wpdb->last_error, ['status' => 500]);
            // Huỷ → trả lượt hạn mức khuyến mại đã trừ lúc bán (G7), như releaseUses của Core.
            if ($topic === self::TOPIC_CANCEL && class_exists('TGS_POS_Promo_Store')) TGS_POS_Promo_Store::release('pos:' . $row['order_id']);
            return true;
        };
        $r = TGS_POS_Ledger_Mirror::apply($doc);
        if (is_wp_error($r)) {
            $d = $r->get_error_data();
            return TGS_POS_Local_Api::fail($r->get_error_code(), $r->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 500);
        }
        if (!empty($r['skipped'])) return TGS_POS_Local_Api::fail('POS_ORDER_CONFLICT', 'Sổ không nhận phiên bản mới của đơn — cần đối chiếu.', 409);
        if (class_exists('TGS_POS_Local_Outbox')) TGS_POS_Local_Outbox::soon();
        return true;
    }

    /** Khoá theo id đơn (cùng khoá với ghi đơn) rồi chạy $fn(dòng đơn, order). */
    private static function locked($id, callable $fn)
    {
        global $wpdb;
        if (!preg_match('/^[0-9a-f-]{8,64}$/i', $id)) return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Id đơn không hợp lệ.', 400, ['field' => 'id']);
        TGS_POS_Local_Api::ensure_schema();
        $lock = 'tgs_pos_order_' . get_current_blog_id() . '_' . md5($id);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, TGS_POS_Local_Orders::LOCK_WAIT)) !== 1) {
            return TGS_POS_Local_Api::fail('IN_PROGRESS', 'Đơn đang được ghi ở yêu cầu khác — thử lại sau giây lát.', 409);
        }
        try {
            $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $id), ARRAY_A);
            if (!$row) return TGS_POS_Local_Api::fail('NOT_FOUND', 'Không có đơn ' . $id . ' ở cửa hàng.', 404);
            $resp = json_decode((string) $row['response'], true);
            $order = is_array($resp['order'] ?? null) ? $resp['order'] : null;
            if (!$order) return TGS_POS_Local_Api::fail('POS_ORDER_CONFLICT', 'Đơn hỏng dữ liệu — cần đối chiếu.', 409);
            $order['status'] = (string) ($row['status'] ?: ($order['status'] ?? 'completed'));
            return $fn($row, $order);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function cancelled(array $order, $tail = '')
    {
        return TGS_POS_Local_Api::fail('ORDER_CANCELLED', sprintf('Đơn %s đã huỷ', $order['code']) . ($tail !== '' ? ' — ' . $tail : ''), 409, ['reason' => 'POS_ORDER_CANCELLED', 'code' => (string) $order['code']]);
    }

    private static function response_with(array $row, array $order)
    {
        $resp = json_decode((string) $row['response'], true);
        $resp = is_array($resp) ? $resp : [];
        $resp['order'] = $order;
        return (string) wp_json_encode($resp);
    }

    private static function mirror_version($id)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'tgs_pos_mirror';
        return (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(version) FROM {$t} WHERE pg_id = %s", $id));
    }

    /** Ngày bán hôm nay theo giờ site (như kế toán todayVn). */
    public static function today()
    {
        return TGS_POS_Local_Api::today();
    }

    /**
     * Cổng QR của WP đã thấy tiền về đúng đơn + đúng số (TTCK: mã QR của đơn ở trạng thái đã trả). Bộ lọc `tgs_pos_local_qr_bank_paid`
     * (bài kiểm / cổng khác) trả bool thì dùng kết quả đó.
     */
    public static function bank_paid($order_id, $amount)
    {
        $f = apply_filters('tgs_pos_local_qr_bank_paid', null, $order_id, $amount);
        if (is_bool($f)) return $f;
        if (!class_exists('TTCK_API') || !method_exists('TTCK_API', 'find_payment_by_source') || !class_exists('TGS_POS_Qr_Gateway')) return false;
        $p = TTCK_API::find_payment_by_source(TGS_POS_Qr_Gateway::SOURCE, (string) $order_id);
        return is_array($p) && ($p['status'] ?? '') === 'paid' && (int) round((float) ($p['amount'] ?? 0)) === (int) $amount;
    }

    /* ------------------------------------------------------------------ */
    /* WP tự xác nhận                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Bộ lọc của cổng QR khi mã đã trả (ngân hàng báo có, hoặc xác nhận tay KHÔNG qua máy bán): đơn gốc WP của shop `local` → xác nhận
     * ngay ở WP, không báo module pos. Đơn không phải của WP → để cổng chạy như cũ.
     */
    public static function notify_pre($pre, $body)
    {
        if (is_array($pre) || !is_array($body) || !class_exists('TGS_POS_Local_Api') || !TGS_POS_Local_Api::is_local() || !TGS_POS_Local_Api::has_table('local_orders')) return $pre;
        global $wpdb;
        $id = (string) ($body['orderId'] ?? '');
        if ($id === '' || !$wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $id))) return $pre;
        $manual = is_array($body['manual'] ?? null) ? $body['manual'] : null;
        $res = self::confirm($id, $manual ? 'manual' : 'bank', (int) ($body['amount'] ?? 0), [
            'paymentRef' => mb_substr((string) ($body['paymentRef'] ?? ''), 0, 100),
            'paidAt' => (string) ($body['paidAt'] ?? ''),
            'note' => $manual ? mb_substr((string) ($manual['note'] ?? ''), 0, 500) : '',
            'by' => $manual ? (string) ($manual['by'] ?? 'Cổng QR') : 'Ngân hàng',
        ]);
        $data = $res instanceof WP_REST_Response ? $res->get_data() : [];
        if (!empty($data['ok'])) return ['state' => 'done', 'message' => ''];
        return ['state' => 'rejected', 'message' => (string) ($data['message'] ?? 'WP không xác nhận được đơn')];
    }

    /** Việc canh 5 phút: hỏi cổng QR cho đơn còn chờ (cổng thấy sao kê khớp → notify_pre xác nhận). */
    public static function watch()
    {
        if (!class_exists('TGS_POS_Local_Api') || !TGS_POS_Local_Api::is_local() || !TGS_POS_Local_Api::has_table('local_orders') || !class_exists('TGS_POS_Qr_Gateway')) return 0;
        if (!class_exists('TTCK_API')) return 0;
        global $wpdb;
        $ids = (array) $wpdb->get_col($wpdb->prepare('SELECT order_id FROM ' . TGS_POS_Local_Api::table('local_orders') . " WHERE status = 'awaiting_payment' AND business_date >= %s ORDER BY created_at LIMIT 50",
            wp_date('Y-m-d', time() - self::WATCH_DAYS * DAY_IN_SECONDS)));
        foreach ($ids as $id) {
            $r = new WP_REST_Request('GET', '/tgs-pos/v1/qr/' . $id);
            $r->set_url_params(['orderId' => $id]);
            $r->set_param('orderId', $id);
            TGS_POS_Qr_Gateway::status($r);
        }
        return count($ids);
    }

    /* ------------------------------------------------------------------ */
    /* Đối soát đêm                                                        */
    /* ------------------------------------------------------------------ */

    /** @return array{qr_waiting: array, qr_manual: array} */
    public static function reconcile($date)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('local_orders');
        $out = ['qr_waiting' => [], 'qr_manual' => []];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT order_id, code, total, business_date FROM {$t} WHERE status = 'awaiting_payment' AND business_date <= %s ORDER BY created_at LIMIT 200", $date), ARRAY_A) as $r) {
            $out['qr_waiting'][] = ['orderId' => $r['order_id'], 'code' => $r['code'], 'businessDate' => $r['business_date'], 'total' => (int) $r['total']];
        }
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT order_id, code, response FROM {$t} WHERE status = 'completed' AND business_date = %s AND response LIKE %s LIMIT 500", $date, '%"source":"manual"%'), ARRAY_A) as $r) {
            $resp = json_decode((string) $r['response'], true);
            $qr = (array) ($resp['order']['qr'] ?? []);
            if (($qr['source'] ?? '') !== 'manual') continue;
            $out['qr_manual'][] = ['orderId' => $r['order_id'], 'code' => $r['code'], 'amount' => (int) ($qr['amount'] ?? 0), 'by' => (string) ($qr['manual']['by'] ?? ''), 'at' => (string) ($qr['manual']['at'] ?? '')];
        }
        return array_filter($out);
    }
}

TGS_POS_Local_Qr::init();
