<?php
/**
 * Nhận sự kiện máy bán từ phần mềm kế toán (app Core `tgs-wp`, webhook ký HMAC) → ghi BẢN SAO một chiều vào local_ledger
 * của đúng shop (D17: kế toán là nơi ghi duy nhất; WP chỉ giữ bản sao cho báo cáo shop, tồn, hoá đơn điện tử).
 *
 * `POST /wp-json/tgs-pos/v1/ketoan-events` — thân là phong bì sự kiện của Core (BIZCITY-EVENT §7a):
 *   { id, type, version, tenantId, occurredAt, subject, actor, data }
 * Header:
 *   - Bizcity-Signature: t=<giây>,v1=<hex HMAC-SHA256(bí mật, "<t>.<thân>")>; lệch quá 5 phút thì từ chối.
 *   - Idempotency-Key: id sự kiện (Core giao lại tối đa 10 lần) — sự kiện đã ghi thì trả lại kết quả cũ.
 * Bí mật: TGS_KETOAN_WEBHOOK_SECRET (wp-config) = `webhookSecret` Core trả MỘT LẦN khi kết nối app `tgs-wp` ở đơn vị.
 *
 * Loại sự kiện:
 *   - pos.order.recorded  → TGS_POS_Order_Mapper::to_mirror + TGS_POS_Ledger_Mirror::apply (bản số = data.version, khoá pg:<id đơn>;
 *     đơn đổi sau khi lập — xác nhận QR, người mua hoá đơn — phát lại với số lớn hơn, ghi đè cùng local_ledger_id).
 *   - pos.order.cancelled → cùng đơn, bản số = data.version, `deleted: true` (xoá mềm các phiếu đã ghi); đơn chưa có bản sao thì bỏ qua.
 *   - pos.return.recorded → chưa có bộ ánh xạ phiếu trả: lưu hàng chờ (trạng thái `queued`) để ghi sau.
 *   - pos.einvoice.requested → NT-BH-110: kế toán bấm Phát hành hoá đơn của đơn chờ (công tắc BH17 invoiceHold) → phát hành Viettel
 *     từ bản sao đơn (phải đã ghi bản số ≥ data.version) rồi báo kết quả POST /api/v1/m/pos/einvoice-holds/{orderId}/result.
 * Shop nhận: shop bật POS React có mã chi nhánh (TGS_POS_React_Shell::branch_code) = data.branchCode.
 *
 * G2 (23/12/2026, KE-HOACH-DOC-LAP-KE-TOAN): khoá pg:<id> của phiếu kế toán lập (manual_sale / manual_return) → từ chối ('refused'),
 * mọi chế độ. Shop `tgs_pos_source_mode = local` (TGS_POS_Source_Mode): pos.order.* / pos.return.recorded chỉ cập nhật biên nhận
 * ('receipted', TGS_POS_Ketoan_Guard), huỷ → 'refused', chứng từ chưa có → 'held' (chờ xem, REST /ketoan-hold duyệt hoặc bỏ —
 * chỉ quản trị mạng); pos.einvoice.requested → 'refused' (chốt 23/12). Chống chéo nguồn chạy mọi shop (quyết định anh Hoàng 23/12).
 * Mọi sự kiện ghi vào bảng {base_prefix}tgs_pos_ketoan_inbox (id sự kiện, loại, shop, trạng thái, lỗi) để tra và đối soát.
 * Lỗi ghi bản sao → trả 5xx: Core thử lại, hết lượt thì "dead" (xem ở Hệ thống → Sự kiện, phát lại sau khi sửa).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Ketoan_Events
{
    const ROUTE_NS = 'tgs-pos/v1';
    const MAX_SKEW = 300;
    const TYPES = ['pos.order.recorded', 'pos.order.cancelled', 'pos.return.recorded', 'pos.einvoice.requested'];
    /** Mã phương thức thanh toán của kế toán → mã POS WP (mapper, phiếu thu). Mã khác giữ nguyên. */
    const METHODS = ['TM' => 'cash', 'CK' => 'transfer', 'THE' => 'card'];
    const METHOD_NAMES = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'card' => 'Thẻ'];

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        // G2: hàng chờ xem của shop local — cookie + nonce wp_rest, quyền quản trị mạng / quản trị đúng shop.
        register_rest_route(self::ROUTE_NS, '/ketoan-hold', [
            ['methods' => 'GET', 'callback' => static function (WP_REST_Request $r) {
                return rest_ensure_response(self::held((int) $r->get_param('blogId')));
            }, 'permission_callback' => [__CLASS__, 'hold_permission']],
            ['methods' => 'POST', 'callback' => static function (WP_REST_Request $r) {
                $res = self::decide_held((string) $r->get_param('eventId'), (string) $r->get_param('action'));
                return is_wp_error($res) ? $res : rest_ensure_response($res);
            }, 'permission_callback' => [__CLASS__, 'hold_permission']],
        ]);
        register_rest_route(self::ROUTE_NS, '/ketoan-events', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'handle'],
            'permission_callback' => [__CLASS__, 'verify'],
        ]);
    }

    /** Đăng nhập + nonce wp_rest; quyền (chỉ quản trị mạng, TGS_POS_Source_Mode::can_change) kiểm thêm ở decide_held. */
    public static function hold_permission(WP_REST_Request $r)
    {
        if (!is_user_logged_in() || !class_exists('TGS_POS_Source_Mode')) return new WP_Error('rest_forbidden', 'Cần đăng nhập', ['status' => 401]);
        $nonce = (string) $r->get_header('x_wp_nonce');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) return new WP_Error('rest_cookie_invalid_nonce', 'Thiếu hoặc sai nonce', ['status' => 403]);
        if ($r->get_method() === 'GET') {
            $b = (int) $r->get_param('blogId');
            return $b > 0 ? TGS_POS_Source_Mode::can_change($b) : is_super_admin();
        }
        return true;
    }

    public static function secret()
    {
        return defined('TGS_KETOAN_WEBHOOK_SECRET') ? (string) TGS_KETOAN_WEBHOOK_SECRET : '';
    }

    /** Chữ ký như Core: `t=<giây>,v1=<hex>`. */
    public static function sign($timestamp, $body, $secret = null)
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret ?? self::secret());
    }

    /** @param WP_REST_Request $request */
    public static function verify($request)
    {
        $secret = self::secret();
        if ($secret === '') {
            return new WP_Error('tgs_ketoan_no_secret', 'Chưa cấu hình TGS_KETOAN_WEBHOOK_SECRET', ['status' => 503]);
        }
        $parts = [];
        foreach (explode(',', (string) $request->get_header('bizcity_signature')) as $kv) {
            $p = explode('=', trim($kv), 2);
            if (count($p) === 2) $parts[$p[0]] = $p[1];
        }
        $ts = (string) ($parts['t'] ?? '');
        $v1 = strtolower((string) ($parts['v1'] ?? ''));
        if (!ctype_digit($ts) || $v1 === '') {
            return new WP_Error('tgs_ketoan_unsigned', 'Thiếu chữ ký', ['status' => 401]);
        }
        if (abs(time() - (int) $ts) > self::MAX_SKEW) {
            return new WP_Error('tgs_ketoan_expired', 'Chữ ký quá hạn (lệch giờ > 5 phút)', ['status' => 401]);
        }
        if (!hash_equals(hash_hmac('sha256', $ts . '.' . $request->get_body(), $secret), $v1)) {
            return new WP_Error('tgs_ketoan_bad_signature', 'Sai chữ ký', ['status' => 401]);
        }
        return true;
    }

    /** @param WP_REST_Request $request */
    public static function handle($request)
    {
        $evt = json_decode($request->get_body(), true);
        if (!is_array($evt) || !is_string($evt['id'] ?? null) || !is_string($evt['type'] ?? null) || !is_array($evt['data'] ?? null)) {
            return new WP_Error('tgs_ketoan_bad_body', 'Thân không phải sự kiện', ['status' => 422]);
        }
        $id = substr($evt['id'], 0, 64);
        self::ensure_inbox();
        $done = self::inbox_get($id);
        // G2: receipted / refused / held / ignored cũng là "đã xử lý" — gửi lại cùng id không ghi thêm.
        if ($done && in_array($done->status, ['applied', 'skipped', 'queued', 'receipted', 'refused', 'held', 'ignored'], true)) {
            return rest_ensure_response(['eventId' => $id, 'status' => $done->status, 'replayed' => true]);
        }
        $result = self::process($evt);
        $status = is_wp_error($result) ? 'failed' : $result['status'];
        self::inbox_put($id, $evt, $status, is_wp_error($result) ? $result->get_error_message() : null, is_wp_error($result) ? null : ($result['blog_id'] ?? null));
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            $code = is_array($data) && isset($data['status']) ? (int) $data['status'] : 500;
            // Lỗi dữ liệu (mã hàng lạ, shop chưa nối…) vẫn trả 5xx để Core giữ sự kiện ở dead → sửa xong phát lại được.
            return new WP_Error($result->get_error_code(), $result->get_error_message(), ['status' => $code >= 500 ? $code : 500, 'cause' => $code]);
        }
        return rest_ensure_response(['eventId' => $id] + $result);
    }

    /** @return array{status: string, blog_id?: int, ledgerIds?: array}|WP_Error */
    public static function process(array $evt, array $opts = [])
    {
        $type = (string) $evt['type'];
        $data = (array) $evt['data'];
        if (!in_array($type, self::TYPES, true)) {
            return ['status' => 'skipped', 'reason' => 'Loại sự kiện không xử lý: ' . $type];
        }
        $blog_id = self::blog_for_branch((string) ($data['branchCode'] ?? ''));
        if ($blog_id <= 0) {
            return new WP_Error('tgs_ketoan_no_shop', 'Không có shop bật POS React mang mã chi nhánh ' . ($data['branchCode'] ?? '?'), ['status' => 409]);
        }
        $local = class_exists('TGS_POS_Source_Mode') && TGS_POS_Source_Mode::is_local($blog_id) && empty($opts['release']);
        if ($type === 'pos.return.recorded' && $local) {
            // G2: shop local — kế toán không nâng bộ đếm, không ghi phiếu trả; phiếu trả POS đã có → biên nhận, chưa có → chờ xem.
            return self::local_receipt($evt, $blog_id, (string) ($data['returnId'] ?? ($data['return']['id'] ?? '')), (string) ($data['code'] ?? ''), false, null);
        }
        if ($type === 'pos.return.recorded') {
            // [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: chưa ghi bản sao phiếu trả nhưng vẫn nâng bộ đếm hoàn 'bt' của website (đóng góp)
            self::raise_bt_code($blog_id, (string) ($data['code'] ?? ''));
            return ['status' => 'queued', 'blog_id' => $blog_id, 'reason' => 'Phiếu trả chưa có bộ ánh xạ bản sao — chờ ghi sau'];
        }
        if ($type === 'pos.einvoice.requested' && $local) {
            // [2026-12-23 Nguyễn Văn Thủy] G2 — chốt anh Hoàng 23/12: shop ghi gốc ở POS thì hoá đơn đơn POS phát hành từ POS; kế toán
            // không kích được (hàng chờ hoá đơn lúc mất mạng đi đường G9c riêng). Shop ketoan giữ NT-BH-110 như cũ (đóng góp)
            TGS_POS_Ketoan_Guard::warn($blog_id, TGS_POS_Ketoan_Guard::R_EINVOICE, (string) ($data['code'] ?? ''), (string) ($data['orderId'] ?? ''), ['einvoice'], (string) ($evt['id'] ?? ''));
            return ['status' => 'refused', 'blog_id' => $blog_id, 'reason' => 'Shop ghi gốc ở POS: hoá đơn đơn POS phát hành từ POS, kế toán không kích phát hành'];
        }
        if ($type === 'pos.einvoice.requested') {
            return self::einvoice_requested($data, $blog_id);
        }
        $order = is_array($data['order'] ?? null) ? $data['order'] : null;
        if (!$order) {
            return new WP_Error('tgs_ketoan_bad_body', 'Sự kiện thiếu bản chụp đơn', ['status' => 422]);
        }
        $cancel = $type === 'pos.order.cancelled';
        // [2026-12-23 Nguyễn Văn Thủy] G2 — sự kiện máy bán không bao giờ ghi lên khoá pg:<id> của phiếu kế toán lập (BH10/BH11),
        // cả hai chế độ; shop local thì chỉ biên nhận (đóng góp)
        $order_id = (string) ($order['id'] ?? '');
        $owner = class_exists('TGS_POS_Ketoan_Guard') ? TGS_POS_Ketoan_Guard::owner($blog_id, $order_id) : '';
        if ($owner !== '' && TGS_POS_Ketoan_Guard::group($owner) !== 'pos') {
            TGS_POS_Ketoan_Guard::warn($blog_id, TGS_POS_Ketoan_Guard::R_CROSS, (string) ($order['code'] ?? ''), $order_id, ['entity'], (string) ($evt['id'] ?? ''));
            return ['status' => 'refused', 'blog_id' => $blog_id, 'reason' => 'Khoá pg:<id> thuộc phiếu kế toán lập — sự kiện máy bán không ghi lên'];
        }
        if ($local) {
            return self::local_receipt($evt, $blog_id, $order_id, (string) ($order['code'] ?? ''), $cancel, $order);
        }
        if ($cancel && !self::has_mirror($blog_id, (string) $order['id'])) {
            return ['status' => 'skipped', 'blog_id' => $blog_id, 'reason' => 'Đơn chưa có bản sao — không có gì để xoá'];
        }
        if ($cancel) $order['status'] = 'completed';
        $order['payment'] = self::wp_payment((array) ($order['payment'] ?? []));

        $switched = is_multisite() && get_current_blog_id() !== $blog_id;
        if ($switched) switch_to_blog($blog_id);
        try {
            $doc = TGS_POS_Order_Mapper::to_mirror($order, [
                'blog_id' => $blog_id,
                'user_id' => self::cashier_id((string) ($data['cashier']['name'] ?? '')),
                'sale_source_name' => (string) ($order['saleSource'] ?? ''),
                'payment_names' => self::METHOD_NAMES,
                'entity' => 'order',
                // [2026-12-26 Võ Hoàng] Nhiều kho: kho bán của chi nhánh (cài đặt BH17 đã kéo) ghi lên dòng bán không mang kho (đóng góp)
                'sale_warehouse' => class_exists('TGS_POS_Doc_Lap_Rest') && method_exists('TGS_POS_Doc_Lap_Rest', 'sale_warehouse') ? TGS_POS_Doc_Lap_Rest::sale_warehouse() : '',
                // Phiên bản đơn ở kế toán (tăng khi xác nhận QR, lưu người mua hoá đơn, huỷ): bản cũ đến sau thì apply() bỏ qua.
                'version' => max(1, (int) ($data['version'] ?? ($cancel ? 2 : 1))),
            ]);
        } finally {
            if ($switched) restore_current_blog();
        }
        if (is_wp_error($doc)) return $doc;
        if ($cancel) $doc['deleted'] = true;
        $res = TGS_POS_Ledger_Mirror::apply($doc);
        if (is_wp_error($res)) return $res;
        return ['status' => $res['skipped'] ? 'skipped' : 'applied', 'blog_id' => $blog_id, 'ledgerIds' => $res['ledger_ids']];
    }

    /* ---------------- G2: shop local — biên nhận, không ghi sổ ---------------- */

    /**
     * Shop `local`: chứng từ POS đã có → chỉ cập nhật biên nhận (docKey, số bản, lúc nhận), so nội dung, lệch thì cảnh báo; huỷ → từ chối;
     * chưa có → chờ xem (hàng nhận trạng thái held, giữ thân để duyệt sau). Không gọi Order_Mapper (không nâng bộ đếm, không ghi gì vào sổ).
     */
    private static function local_receipt(array $evt, $blog_id, $pg_id, $ref, $cancel, $order)
    {
        $eid = substr((string) ($evt['id'] ?? ''), 0, 64);
        $data = (array) $evt['data'];
        $owner = $pg_id !== '' ? TGS_POS_Ketoan_Guard::owner($blog_id, $pg_id) : '';
        if ($owner === '') {
            TGS_POS_Ketoan_Guard::warn($blog_id, TGS_POS_Ketoan_Guard::R_UNKNOWN, $ref, $pg_id, [], $eid);
            self::ensure_inbox();
            self::inbox_put($eid, $evt, 'held', TGS_POS_Ketoan_Guard::R_UNKNOWN, $blog_id);
            return ['status' => 'held', 'blog_id' => $blog_id, 'reason' => 'Shop ghi gốc ở POS: website chưa có chứng từ này — chờ xem, không ghi'];
        }
        if (TGS_POS_Ketoan_Guard::group($owner) !== 'pos') {
            TGS_POS_Ketoan_Guard::warn($blog_id, TGS_POS_Ketoan_Guard::R_CROSS, $ref, $pg_id, ['entity'], $eid);
            return ['status' => 'refused', 'blog_id' => $blog_id, 'reason' => 'Khoá pg:<id> thuộc phiếu kế toán lập'];
        }
        $receipt = ['doc_key' => (string) ($data['docKey'] ?? ''), 'version' => (int) ($data['version'] ?? 0), 'event_id' => $eid];
        if ($cancel) {
            TGS_POS_Ketoan_Guard::warn($blog_id, TGS_POS_Ketoan_Guard::R_CANCEL_POS, $ref, $pg_id, ['deleted'], $eid);
            TGS_POS_Ketoan_Guard::receipt($blog_id, $pg_id, $receipt + ['status' => 'cancel_refused', 'mismatch' => ['deleted']]);
            return ['status' => 'refused', 'blog_id' => $blog_id, 'reason' => 'Shop ghi gốc ở POS: kế toán không huỷ / xoá được chứng từ POS'];
        }
        $diff = is_array($order) ? TGS_POS_Ketoan_Guard::diff_order($blog_id, $pg_id, $order) : [];
        if ($diff) {
            TGS_POS_Ketoan_Guard::warn($blog_id, TGS_POS_Ketoan_Guard::R_MISMATCH, $ref, $pg_id, $diff, $eid);
        }
        TGS_POS_Ketoan_Guard::receipt($blog_id, $pg_id, $receipt + ['status' => 'recorded', 'mismatch' => $diff]);
        return ['status' => 'receipted', 'blog_id' => $blog_id, 'mismatch' => $diff, 'reason' => 'Shop ghi gốc ở POS: chỉ cập nhật biên nhận'];
    }

    /** Hàng "chờ xem" của shop local (sự kiện kế toán nhắm chứng từ POS website chưa có). */
    public static function held($blog_id = 0, $limit = 100)
    {
        global $wpdb;
        self::ensure_inbox();
        $sql = 'SELECT event_id, type, subject, blog_id, error, updated_at FROM ' . self::inbox_table() . " WHERE status = 'held'";
        if ($blog_id > 0) $sql .= $wpdb->prepare(' AND blog_id = %d', (int) $blog_id);
        return (array) $wpdb->get_results($sql . $wpdb->prepare(' ORDER BY updated_at DESC LIMIT %d', max(1, (int) $limit)), ARRAY_A);
    }

    /**
     * Duyệt / bỏ một sự kiện chờ xem. approve = ghi như chế độ ketoan (vẫn qua luật chống chéo nguồn); ignore = bỏ.
     * Quyền: quản trị mạng hoặc quản trị đúng shop (TGS_POS_Source_Mode::can_change) — gọi từ REST đã kiểm nonce.
     * @return array|WP_Error
     */
    public static function decide_held($event_id, $action, $user_id = null)
    {
        global $wpdb;
        self::ensure_inbox();
        $row = $wpdb->get_row($wpdb->prepare('SELECT body, blog_id, status FROM ' . self::inbox_table() . ' WHERE event_id = %s', (string) $event_id));
        if (!$row || $row->status !== 'held') {
            return new WP_Error('tgs_ketoan_hold_missing', 'Không có sự kiện chờ xem này', ['status' => 404]);
        }
        if (!TGS_POS_Source_Mode::can_change((int) $row->blog_id, $user_id)) {
            return new WP_Error('tgs_ketoan_hold_forbidden', 'Chỉ quản trị mạng', ['status' => 403]);
        }
        $evt = json_decode((string) $row->body, true);
        $uid = $user_id === null ? get_current_user_id() : (int) $user_id;
        if ($action === 'ignore') {
            self::inbox_put((string) $event_id, $evt, 'ignored', 'Bỏ qua bởi người dùng ' . $uid, (int) $row->blog_id);
            return ['status' => 'ignored'];
        }
        if ($action !== 'approve' || !is_array($evt)) {
            return new WP_Error('tgs_ketoan_hold_bad', 'action chỉ nhận approve | ignore', ['status' => 422]);
        }
        $r = self::process($evt, ['release' => true]);
        if (is_wp_error($r)) return $r;
        self::inbox_put((string) $event_id, $evt, (string) $r['status'], 'Duyệt từ chờ xem bởi người dùng ' . $uid, (int) $row->blog_id);
        return $r;
    }

    /* ---------------- NT-BH-110: hoá đơn đơn chờ kế toán phát hành ---------------- */

    // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110: kế toán bấm Phát hành ở open-ketoan → website phát hành Viettel từ bản sao đơn
    // rồi báo kết quả về; bản sao chưa tới đúng bản số thì trả lỗi để Core phát lại, không phát hành từ bản cũ (đóng góp)
    /**
     * data: { orderId, code, branchCode, version, buyer?: { name?, taxCode?, address?, email?, noInvoice? }, requestedBy }.
     * - Bản sao đơn (bảng tgs_pos_mirror) chưa có / bản số < data.version / còn là bản dự phòng → 409 (Core phát lại sau).
     * - GET_LOCK theo shop + đơn: hai yêu cầu cùng đơn không phát hành song song; đơn đã có hoá đơn → báo lại số cũ, không phát hành lại.
     * - Báo kết quả lỗi mạng → 503 (Core phát lại; phát hành lại an toàn vì đã có hoá đơn thì chỉ báo số). 409 details.stale
     *   (kế toán đã gửi yêu cầu mới hơn) → bỏ qua.
     *
     * @return array|WP_Error
     */
    private static function einvoice_requested(array $data, $blog_id)
    {
        $order_id = (string) ($data['orderId'] ?? '');
        $version = (int) ($data['version'] ?? 0);
        if (!preg_match('/^[0-9a-f-]{8,64}$/i', $order_id) || $version <= 0) {
            return new WP_Error('tgs_ketoan_bad_body', 'Sự kiện phát hành hoá đơn thiếu orderId / version', ['status' => 422]);
        }
        global $wpdb;
        $switched = is_multisite() && get_current_blog_id() !== (int) $blog_id;
        if ($switched) switch_to_blog((int) $blog_id);
        $lock = 'tgs_pos_einv_hold_' . md5($blog_id . ':' . $order_id);
        try {
            if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, 10)) !== 1) {
                return new WP_Error('tgs_ketoan_einvoice_busy', 'Đơn đang được phát hành ở một yêu cầu khác — phát lại sau', ['status' => 409]);
            }
            try {
                $res = self::einvoice_issue_locked($order_id, $version, $data);
            } finally {
                $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        } finally {
            if ($switched) restore_current_blog();
        }
        if (is_wp_error($res)) return $res;
        return $res + ['blog_id' => (int) $blog_id];
    }

    /** Chạy trong blog của shop, đã giữ khoá đơn. @return array|WP_Error */
    private static function einvoice_issue_locked($order_id, $version, array $data)
    {
        global $wpdb;
        $state = $wpdb->prefix . 'tgs_pos_mirror';
        $rows = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $state)) === $state
            ? (array) $wpdb->get_results($wpdb->prepare("SELECT role, ledger_id, version, entity FROM {$state} WHERE pg_id = %s", $order_id))
            : [];
        $sale = 0;
        $mirror_version = 0;
        $fallback = false;
        foreach ($rows as $r) {
            if ((string) $r->role === 'sale') $sale = (int) $r->ledger_id;
            $mirror_version = max($mirror_version, (int) $r->version);
            if ((string) $r->entity === 'fallback_order') $fallback = true;
        }
        if ($sale <= 0 || $fallback || $mirror_version < $version) {
            return new WP_Error('tgs_ketoan_mirror_not_ready', sprintf(
                'Bản sao đơn %s chưa tới bản số %d (website đang có %s) — chờ pos.order.recorded rồi phát lại',
                (string) ($data['code'] ?? $order_id), $version, $sale > 0 ? ($fallback ? 'bản dự phòng' : 'bản ' . $mirror_version) : 'chưa có'
            ), ['status' => 409]);
        }
        $deleted = (int) $wpdb->get_var($wpdb->prepare("SELECT is_deleted FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d", $sale));
        if ($deleted) {
            return self::einvoice_report($order_id, $version, ['ok' => false, 'message' => 'Đơn đã huỷ ở website — không phát hành hoá đơn.']);
        }

        // Đã phát hành (lần trước báo kết quả hụt, hoặc thu ngân đã phát hành tay) → chỉ báo lại số.
        $issued = self::einvoice_issued_no($sale);
        if ($issued !== '') {
            return self::einvoice_report($order_id, $version, ['ok' => true, 'invoiceNo' => $issued, 'lookupCode' => self::einvoice_lookup_code($order_id)]);
        }
        if (!class_exists('TGS_Viettel_Invoice_Pos_Service') || !method_exists('TGS_Viettel_Invoice_Pos_Service', 'issue')) {
            return self::einvoice_report($order_id, $version, ['ok' => false, 'message' => 'Website chưa bật plugin hoá đơn điện tử Viettel (tgs-viettel-invoice) — chưa phát hành được.']);
        }

        // Lõi Viettel đòi người dùng máy bán (current_user_can_use_pos): chạy dưới tên thu ngân của phiếu, không có thì quản trị shop.
        $prev_user = get_current_user_id();
        $actor = self::einvoice_actor($sale);
        if ($actor <= 0) {
            return self::einvoice_report($order_id, $version, ['ok' => false, 'message' => 'Website không có người dùng nào của cửa hàng để phát hành hoá đơn.']);
        }
        wp_set_current_user($actor);
        try {
            // [2026-12-16 03:00 PM Võ Hoàng] NGHIEM-THU — NT-BH-129: dòng thu ngân bỏ ở màn Khách xuất hoá đơn (máy bán gửi kèm excludedItemIds) — kế toán phát hành đúng dòng đó (đóng góp)
            $excluded = array_values(array_filter(array_map('intval', (array) (((array) ($data['buyer'] ?? []))['excludedItemIds'] ?? []))));
            $opts = ['customer_override' => self::einvoice_buyer((array) ($data['buyer'] ?? [])), 'excluded_item_ids' => $excluded, 'force_under24' => true];
            $res = TGS_Viettel_Invoice_Pos_Service::issue($sale, $opts);
            // Lần trước dở dang (lỗi giữa chừng) → gửi lại như máy bán (không tạo hoá đơn trùng).
            if (is_wp_error($res) && !empty(((array) $res->get_error_data())['details']['requires_retry']) && method_exists('TGS_Viettel_Invoice_Pos_Service', 'retry')) {
                $res = TGS_Viettel_Invoice_Pos_Service::retry($sale, ['customer_override' => $opts['customer_override'], 'excluded_item_ids' => $excluded]);
            }
            if (!is_wp_error($res) && self::einvoice_issued_no($sale) === '' && method_exists('TGS_Viettel_Invoice_Pos_Service', 'recover_invoice_no')) {
                TGS_Viettel_Invoice_Pos_Service::recover_invoice_no($sale); // Viettel cấp số chậm: tra lại theo transactionUuid
            }
        } finally {
            wp_set_current_user($prev_user);
        }
        if (is_wp_error($res)) {
            if ($res->get_error_code() !== 'tgs_viettel_invoice_failed') {
                return new WP_Error($res->get_error_code(), $res->get_error_message(), ['status' => 503]); // plugin chưa sẵn sàng → phát lại
            }
            return self::einvoice_report($order_id, $version, ['ok' => false, 'message' => $res->get_error_message()]);
        }
        if (!empty($res['nothing_to_send'])) {
            return self::einvoice_report($order_id, $version, ['ok' => false, 'message' => (string) ($res['message'] ?? 'Đơn không có dòng nào phải gửi thuế — không phát hành hoá đơn.')]);
        }
        $no = self::einvoice_issued_no($sale) ?: (string) ($res['invoice_no'] ?? '');
        if ($no === '') {
            // Đã phát hành nhưng chưa có số: lần phát lại sau chỉ đọc số (không phát hành lại).
            return new WP_Error('tgs_ketoan_einvoice_no_number', 'Đã phát hành nhưng Viettel chưa trả số hoá đơn — phát lại sau để báo số', ['status' => 503]);
        }
        return self::einvoice_report($order_id, $version, ['ok' => true, 'invoiceNo' => $no, 'lookupCode' => self::einvoice_lookup_code($order_id)]);
    }

    /** Số hoá đơn đã phát hành của phiếu bán ('' = chưa). */
    private static function einvoice_issued_no($sale_ledger_id)
    {
        if (!class_exists('TGS_POS_Einvoice_Gateway')) return '';
        $inv = TGS_POS_Einvoice_Gateway::sale_invoice((int) $sale_ledger_id);
        return $inv && $inv['invoiceNo'] !== '' && ($inv['issued'] || $inv['state'] === 'done') ? (string) $inv['invoiceNo'] : '';
    }

    /** Mã tra hoá đơn của khách (trang /hoa-don/?d=<mã> của plugin Viettel): id đơn bỏ gạch, chữ thường — như QR trên bill. */
    private static function einvoice_lookup_code($order_id)
    {
        return strtolower(str_replace('-', '', (string) $order_id));
    }

    /** Người mua kế toán khai → customer_override của plugin (rỗng = như đơn khách lẻ ở quầy). */
    private static function einvoice_buyer(array $b)
    {
        if (!empty($b['noInvoice'])) {
            return ['customer_name' => 'Người mua không lấy hoá đơn'];
        }
        // [2026-12-16 03:00 PM Võ Hoàng] NGHIEM-THU — NT-BH-129: giữ đúng TÊN CÔNG TY và SĐT thu ngân / kế toán điền (trước: có MST thì lấy tên người mua
        //   làm tên đơn vị, bỏ tên công ty; bỏ SĐT) — cùng cách máy bán phát hành ngay (customerOverrideOf) (đóng góp)
        $out = [];
        $name = trim((string) ($b['name'] ?? ''));
        $company = trim((string) ($b['companyName'] ?? ''));
        $tax = trim((string) ($b['taxCode'] ?? ''));
        if ($name !== '') $out['customer_name'] = $name;
        if ($tax !== '') {
            $out['customer_tax_code'] = $tax;
            $unit = $company !== '' ? $company : $name; // có MST: tên đơn vị mua = tên công ty, chưa điền thì tên người mua (như cũ)
            if ($unit !== '') $out['customer_company_name'] = $unit;
        } elseif ($company !== '') {
            $out['customer_company_name'] = $company;
        }
        if (trim((string) ($b['address'] ?? '')) !== '') $out['customer_address'] = trim((string) $b['address']);
        if (trim((string) ($b['phone'] ?? '')) !== '') $out['customer_phone'] = trim((string) $b['phone']);
        if (trim((string) ($b['email'] ?? '')) !== '') $out['customer_email'] = trim((string) $b['email']);
        return $out;
    }

    /** Người dùng chạy lõi Viettel: thu ngân của phiếu (còn thuộc shop), không thì quản trị shop, không nữa thì quản trị mạng. */
    private static function einvoice_actor($sale_ledger_id)
    {
        global $wpdb;
        $blog = get_current_blog_id();
        $uid = (int) $wpdb->get_var($wpdb->prepare("SELECT user_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d", (int) $sale_ledger_id));
        if ($uid > 0 && get_userdata($uid) && (!is_multisite() || is_user_member_of_blog($uid, $blog))) return $uid;
        $admins = get_users(['blog_id' => $blog, 'role' => 'administrator', 'fields' => 'ID', 'number' => 1, 'orderby' => 'ID']);
        if ($admins) return (int) $admins[0];
        if (is_multisite()) {
            foreach (get_super_admins() as $login) {
                $u = get_user_by('login', $login);
                if ($u) return (int) $u->ID;
            }
        }
        return 0;
    }

    /**
     * Báo kết quả về open-ketoan. Lỗi mạng / máy chủ → WP_Error 503 (Core phát lại sự kiện). 409 details.stale → bỏ qua
     * (đã có yêu cầu mới hơn, kết quả này không còn giá trị).
     *
     * @return array|WP_Error
     */
    private static function einvoice_report($order_id, $version, array $result)
    {
        if (!class_exists('TGS_Acc_Api_Client')) {
            return new WP_Error('tgs_ketoan_no_bridge', 'Chưa bật Cổng kế toán (open-ketoan-bridge) — không báo được kết quả phát hành', ['status' => 503]);
        }
        $client = method_exists('TGS_Acc_Api_Client', 'for_blog') ? TGS_Acc_Api_Client::for_blog(get_current_blog_id()) : new TGS_Acc_Api_Client();
        $body = ['version' => (int) $version, 'ok' => !empty($result['ok'])];
        foreach (['invoiceNo', 'lookupCode'] as $k) {
            if (!empty($result['ok']) && isset($result[$k]) && $result[$k] !== '') $body[$k] = substr((string) $result[$k], 0, $k === 'invoiceNo' ? 64 : 128);
        }
        if (empty($result['ok'])) $body['message'] = mb_substr((string) ($result['message'] ?? 'Website báo lỗi phát hành'), 0, 1000);
        $res = $client->post_json('/api/v1/m/pos/einvoice-holds/' . rawurlencode($order_id) . '/result', $body);
        $what = !empty($result['ok']) ? 'đã phát hành số ' . $body['invoiceNo'] : 'lỗi phát hành: ' . $body['message'];
        if (is_wp_error($res)) {
            $err = (array) $res->get_error_data();
            // Máy chủ báo yêu cầu cũ bằng details.stale = true (client cầu nối ghép details vào câu lỗi dạng JSON).
            if ((int) ($err['status'] ?? 0) === 409 && strpos($res->get_error_message(), '"stale":true') !== false) {
                error_log('[tgs_pos] NT-BH-110 bỏ kết quả cũ đơn ' . $order_id . ' bản ' . $version . ': ' . $res->get_error_message());
                return ['status' => 'skipped', 'reason' => 'Kế toán đã có yêu cầu phát hành mới hơn — bỏ kết quả bản ' . $version . ' (' . $what . ')'];
            }
            return new WP_Error('tgs_ketoan_einvoice_report', 'Chưa báo được kết quả phát hành (' . $what . ') về phần mềm kế toán: ' . $res->get_error_message(), ['status' => 503]);
        }
        return ['status' => 'applied', 'reason' => 'Đơn ' . $order_id . ' ' . $what];
    }

    /** Nâng bộ đếm 'bt' của shop lên ≥ số của mã phiếu React (NT-BH-027) — chỉ nâng, mã khác dãy bỏ qua. */
    private static function raise_bt_code($blog_id, $code)
    {
        if ($code === '' || !class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'raise_bt_from_code')) {
            return;
        }
        $switched = is_multisite() && get_current_blog_id() !== (int) $blog_id;
        if ($switched) switch_to_blog((int) $blog_id);
        try {
            TGS_POS_Sale_Code::raise_bt_from_code($code);
        } finally {
            if ($switched) restore_current_blog();
        }
    }

    /** Shop bật React có mã chi nhánh trùng (không phân biệt hoa thường). */
    public static function blog_for_branch($code)
    {
        $code = strtoupper(trim($code));
        if ($code === '') return 0;
        $blogs = is_multisite() ? array_map('intval', get_sites(['fields' => 'ids', 'number' => 0])) : [get_current_blog_id()];
        foreach ($blogs as $b) {
            if (!TGS_POS_React_Shell::is_react($b)) continue;
            if (strtoupper((string) TGS_POS_React_Shell::branch_code($b)) === $code) return $b;
        }
        return 0;
    }

    /** Thu ngân: người dùng của shop có tên hiển thị (hoặc tên đăng nhập) đúng tên trên vé — một người duy nhất, không thì 0. */
    private static function cashier_id($name)
    {
        $name = trim($name);
        if ($name === '') return 0;
        foreach (['display_name', 'user_login'] as $col) {
            $ids = get_users(['blog_id' => get_current_blog_id(), 'search' => $name, 'search_columns' => [$col === 'display_name' ? 'display_name' : 'user_login'], 'fields' => 'ID', 'number' => 2]);
            if (count($ids) === 1) return (int) $ids[0];
        }
        return 0;
    }

    private static function wp_payment(array $p)
    {
        $m = static function ($x) { return self::METHODS[$x] ?? $x; };
        if (isset($p['mode']) && $p['mode'] !== 'split') $p['mode'] = $m((string) $p['mode']);
        if (isset($p['parts']) && is_array($p['parts'])) {
            foreach ($p['parts'] as $i => $part) {
                if (is_array($part) && isset($part['method'])) $p['parts'][$i]['method'] = $m((string) $part['method']);
            }
        }
        return $p;
    }

    private static function has_mirror($blog_id, $pg_id)
    {
        global $wpdb;
        $t = $wpdb->get_blog_prefix($blog_id) . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return false;
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE pg_id = %s LIMIT 1", $pg_id));
    }

    /* ---------------- Hàng nhận ---------------- */

    private static function inbox_table()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'tgs_pos_ketoan_inbox';
    }

    private static function ensure_inbox()
    {
        global $wpdb;
        static $ok = false;
        if ($ok) return;
        $t = self::inbox_table();
        $wpdb->query("CREATE TABLE IF NOT EXISTS {$t} (
            event_id VARCHAR(64) NOT NULL PRIMARY KEY,
            type VARCHAR(64) NOT NULL,
            subject VARCHAR(128) NULL,
            blog_id BIGINT NULL,
            status VARCHAR(16) NOT NULL,
            error TEXT NULL,
            body LONGTEXT NOT NULL,
            attempts INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY status_type (status, type)
        ) {$wpdb->get_charset_collate()}");
        $ok = true;
    }

    private static function inbox_get($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT status FROM ' . self::inbox_table() . ' WHERE event_id = %s', $id));
    }

    private static function inbox_put($id, array $evt, $status, $error, $blog_id)
    {
        global $wpdb;
        $now = current_time('mysql');
        $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . self::inbox_table() . ' (event_id, type, subject, blog_id, status, error, body, attempts, created_at, updated_at)
             VALUES (%s, %s, %s, %d, %s, %s, %s, 1, %s, %s)
             ON DUPLICATE KEY UPDATE status = VALUES(status), error = VALUES(error), blog_id = VALUES(blog_id), attempts = attempts + 1, updated_at = VALUES(updated_at)',
            $id, (string) $evt['type'], substr((string) ($evt['subject'] ?? ''), 0, 128), (int) $blog_id, $status, (string) $error,
            wp_json_encode($evt, JSON_UNESCAPED_UNICODE), $now, $now
        ));
    }
}

TGS_POS_Ketoan_Events::init();
